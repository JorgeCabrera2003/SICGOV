<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Helpers\BackupHelper;
use ReflectionMethod;

class BackupHelperTest extends TestCase
{
    /**
     * Accede a un método privado o protegido de BackupHelper para validación unitaria.
     */
    private function callPrivateStaticMethod(string $methodName, array $args = [])
    {
        $ref = new ReflectionMethod(BackupHelper::class, $methodName);
        $ref->setAccessible(true);
        return $ref->invokeArgs(null, $args);
    }

    // =========================================================================
    // 1. CONFIGURACIÓN Y BASES DE DATOS PERMITIDAS
    // =========================================================================

    /**
     * Prueba que el método getAllowedDbs retorne las bases de datos autorizadas por defecto.
     */
    public function test_get_allowed_dbs_retorna_bases_definidas_y_del_entorno(): void
    {
        $dbs = BackupHelper::getAllowedDbs();

        $this->assertIsArray($dbs);
        $this->assertNotEmpty($dbs);
        $this->assertContains('good_vibes', $dbs);
        $this->assertContains('goobv-sistema', $dbs);
        $this->assertContains('goobv-usuarios', $dbs);
    }

    /**
     * Prueba que el método getAllowedDbs incorpore nombres de bases dinámicas desde variables $_ENV.
     */
    public function test_get_allowed_dbs_con_variables_de_entorno_personalizadas(): void
    {
        $originalSystem = $_ENV['DB_NAME_SYSTEM'] ?? null;
        $originalUser = $_ENV['DB_NAME_USER'] ?? null;

        $_ENV['DB_NAME_SYSTEM'] = 'goobv-sistema-custom';
        $_ENV['DB_NAME_USER'] = 'goobv-usuarios-custom';

        $dbs = BackupHelper::getAllowedDbs();

        $this->assertContains('goobv-sistema-custom', $dbs);
        $this->assertContains('goobv-usuarios-custom', $dbs);

        // Restaurar estado
        if ($originalSystem !== null) {
            $_ENV['DB_NAME_SYSTEM'] = $originalSystem;
        } else {
            unset($_ENV['DB_NAME_SYSTEM']);
        }

        if ($originalUser !== null) {
            $_ENV['DB_NAME_USER'] = $originalUser;
        } else {
            unset($_ENV['DB_NAME_USER']);
        }
    }

    // =========================================================================
    // 2. VALIDACIÓN DE SEGURIDAD EN GENERACIÓN DE RESPALDOS
    // =========================================================================

    /**
     * Prueba que se rechace tajantemente cualquier solicitud de respaldo sobre bases de datos no permitidas.
     */
    public function test_generar_respaldo_con_base_no_permitida_retorna_error(): void
    {
        $res = BackupHelper::generarRespaldo('base_falsa_hack');

        $this->assertIsArray($res);
        $this->assertFalse($res['success']);
        $this->assertStringContainsString('no permitida', $res['message']);
    }

    /**
     * Prueba que se rechacen nombres con intentos de inyección de comandos o paths maliciosos.
     */
    public function test_generar_respaldo_con_inyeccion_retorna_error(): void
    {
        $res = BackupHelper::generarRespaldo('goobv-sistema; rm -rf /');

        $this->assertFalse($res['success']);
        $this->assertStringContainsString('no permitida', $res['message']);
    }

    // =========================================================================
    // 3. GESTIÓN Y LISTADO DE RESPALDOS
    // =========================================================================

    /**
     * Prueba que el listado de respaldos retorne un arreglo indexado de archivos existentes.
     */
    public function test_listar_respaldos_retorna_array(): void
    {
        $respaldos = BackupHelper::listarRespaldos();
        $this->assertIsArray($respaldos);

        // Si existen archivos en storage/backups, comprobar sus claves estructurales
        if (!empty($respaldos)) {
            $primerArchivo = $respaldos[0];
            $this->assertArrayHasKey('filename', $primerArchivo);
            $this->assertArrayHasKey('filepath', $primerArchivo);
            $this->assertArrayHasKey('size', $primerArchivo);
            $this->assertArrayHasKey('fecha', $primerArchivo);
        }
    }

    /**
     * Prueba que el formateo de bytes convierta magnitudes numéricas a unidades legibles (B, KB, MB, GB).
     */
    public function test_formatear_bytes_calcula_correctamente_escalas(): void
    {
        $ceroBytes = $this->callPrivateStaticMethod('formatearBytes', [0]);
        $this->assertEquals('0 B', $ceroBytes);

        $unKb = $this->callPrivateStaticMethod('formatearBytes', [1024]);
        $this->assertEquals('1.00 KB', $unKb);

        $unMb = $this->callPrivateStaticMethod('formatearBytes', [1048576]);
        $this->assertEquals('1.00 MB', $unMb);

        $cincoMb = $this->callPrivateStaticMethod('formatearBytes', [5242880]);
        $this->assertEquals('5.00 MB', $cincoMb);
    }

    // =========================================================================
    // 4. VALIDACIÓN DE ARCHIVOS PARA ELIMINACIÓN Y SUBIDA
    // =========================================================================

    /**
     * Prueba que intentar eliminar un archivo con nombre inválido o path traversal sea rechazado.
     */
    public function test_eliminar_respaldo_con_nombre_invalido_retorna_error(): void
    {
        // 1. Nombre sin prefijo 'backup_'
        $res1 = BackupHelper::eliminarRespaldo('archivo_cualquiera.sql');
        $this->assertFalse($res1['success']);
        $this->assertEquals('Nombre de archivo inválido.', $res1['message']);

        // 2. Intento de Directory Traversal
        $res2 = BackupHelper::eliminarRespaldo('../../etc/passwd.sql');
        $this->assertFalse($res2['success']);
        $this->assertEquals('Nombre de archivo inválido.', $res2['message']);

        // 3. Extensión no permitida
        $res3 = BackupHelper::eliminarRespaldo('backup_sistema.php');
        $this->assertFalse($res3['success']);
        $this->assertEquals('Nombre de archivo inválido.', $res3['message']);
    }

    /**
     * Prueba que la subida de respaldos rechace archivos con extensiones distintas a .sql.
     */
    public function test_subir_respaldo_con_extension_invalida_retorna_error(): void
    {
        $file = [
            'name' => 'malware.exe',
            'type' => 'application/octet-stream',
            'tmp_name' => sys_get_temp_dir() . '/temp_test.exe',
            'error' => UPLOAD_ERR_OK,
            'size' => 1024
        ];

        $res = BackupHelper::subirRespaldo($file);
        $this->assertFalse($res['success']);
        $this->assertStringContainsString('Solo se permiten archivos con extensión .sql', $res['message']);
    }

    /**
     * Prueba que la subida maneje los códigos estándar de error de PHP (UPLOAD_ERR_*).
     */
    public function test_subir_respaldo_con_error_de_carga_retorna_mensaje_apropiado(): void
    {
        $fileSinArchivo = [
            'name' => '',
            'error' => UPLOAD_ERR_NO_FILE
        ];

        $res = BackupHelper::subirRespaldo($fileSinArchivo);
        $this->assertFalse($res['success']);
        $this->assertStringContainsString('No se seleccionó ningún archivo', $res['message']);

        $fileExcedeTamano = [
            'name' => 'dump.sql',
            'error' => UPLOAD_ERR_INI_SIZE
        ];

        $res2 = BackupHelper::subirRespaldo($fileExcedeTamano);
        $this->assertFalse($res2['success']);
        $this->assertStringContainsString('excede el tamaño máximo permitido', $res2['message']);
    }
}
