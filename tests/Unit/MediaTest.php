<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use App\Models\Security\Media;
use ReflectionProperty;
use PDO;
use PDOStatement;
use PDOException;

class MediaTest extends TestCase
{
    /**
     * Inyecta mocks de PDO en las propiedades privadas db_security y db_business del modelo Media.
     */
    private function configurarMediaConMocks(PDO&MockObject $mockSec, PDO&MockObject $mockBus): Media
    {
        $media = new Media();

        $refSec = new ReflectionProperty(Media::class, 'db_security');
        $refSec->setAccessible(true);
        $refSec->setValue($media, $mockSec);

        $refBus = new ReflectionProperty(Media::class, 'db_business');
        $refBus->setAccessible(true);
        $refBus->setValue($media, $mockBus);

        return $media;
    }

    /**
     * Asigna un directorio base temporal a la propiedad base_img_path para pruebas de archivos físicos.
     */
    private function configurarDirectorioTemporal(Media $media, string $tempDir): void
    {
        $refPath = new ReflectionProperty(Media::class, 'base_img_path');
        $refPath->setAccessible(true);
        $refPath->setValue($media, rtrim($tempDir, '/\\') . '/');
    }

    // =========================================================================
    // 1. INSTANCIACIÓN Y LISTADO DE ARCHIVOS DE GALERÍA
    // =========================================================================

    /**
     * Prueba que el modelo Media se instancie correctamente y retorne un array al listar archivos.
     */
    public function test_instanciacion_y_listar_archivos_general(): void
    {
        $media = new Media();
        $this->assertInstanceOf(Media::class, $media);

        $archivos = $media->listarArchivos();
        $this->assertIsArray($archivos);
    }

    /**
     * Prueba el listado filtrado por subcarpeta específica (ej. 'noticias').
     */
    public function test_listar_archivos_por_subcarpeta_especifica(): void
    {
        $media = new Media();
        $archivosNoticias = $media->listarArchivos('noticias');

        $this->assertIsArray($archivosNoticias);

        // Si existen archivos reales, validar su estructura
        foreach ($archivosNoticias as $archivo) {
            $this->assertArrayHasKey('nombre', $archivo);
            $this->assertArrayHasKey('directorio', $archivo);
            $this->assertArrayHasKey('ruta', $archivo);
            $this->assertArrayHasKey('size', $archivo);
            $this->assertArrayHasKey('fecha', $archivo);
            $this->assertArrayHasKey('tipo', $archivo);
            $this->assertEquals('noticias', $archivo['directorio']);
            $this->assertContains($archivo['tipo'], ['jpg', 'jpeg', 'png', 'gif', 'webp', 'jfif']);
        }
    }

    /**
     * Prueba que listarArchivos ignore archivos con extensiones no permitidas (.php, .exe, .txt).
     */
    public function test_listar_archivos_ignora_extensiones_no_permitidas(): void
    {
        $media = new Media();
        $tempDir = sys_get_temp_dir() . '/sicgov_media_test_' . uniqid();
        $carpetaNoticias = $tempDir . '/noticias';
        mkdir($carpetaNoticias, 0777, true);

        // Crear archivos válidos e inválidos
        file_put_contents($carpetaNoticias . '/foto_valida.jpg', 'fake-image-bytes');
        file_put_contents($carpetaNoticias . '/banner_valido.png', 'fake-image-bytes');
        file_put_contents($carpetaNoticias . '/script_malicioso.php', '<?php echo 1;');
        file_put_contents($carpetaNoticias . '/ejecutable.exe', 'binary');
        file_put_contents($carpetaNoticias . '/documento.txt', 'texto');

        $this->configurarDirectorioTemporal($media, $tempDir);

        $archivos = $media->listarArchivos('noticias');

        $nombres = array_column($archivos, 'nombre');
        $this->assertContains('foto_valida.jpg', $nombres);
        $this->assertContains('banner_valido.png', $nombres);
        $this->assertNotContains('script_malicioso.php', $nombres);
        $this->assertNotContains('ejecutable.exe', $nombres);
        $this->assertNotContains('documento.txt', $nombres);

        // Limpieza de directorio temporal
        unlink($carpetaNoticias . '/foto_valida.jpg');
        unlink($carpetaNoticias . '/banner_valido.png');
        unlink($carpetaNoticias . '/script_malicioso.php');
        unlink($carpetaNoticias . '/ejecutable.exe');
        unlink($carpetaNoticias . '/documento.txt');
        rmdir($carpetaNoticias);
        rmdir($tempDir);
    }

    /**
     * Prueba que el listado de archivos se ordene de forma cronológica descendente (más reciente primero).
     */
    public function test_listar_archivos_ordena_por_fecha_descendente(): void
    {
        $media = new Media();
        $tempDir = sys_get_temp_dir() . '/sicgov_media_sort_' . uniqid();
        $carpetaUploads = $tempDir . '/uploads';
        mkdir($carpetaUploads, 0777, true);

        $archivoViejo = $carpetaUploads . '/img_vieja.jpg';
        $archivoNuevo = $carpetaUploads . '/img_nueva.jpg';

        file_put_contents($archivoViejo, 'viejo');
        touch($archivoViejo, time() - 3600); // 1 hora atrás

        file_put_contents($archivoNuevo, 'nuevo');
        touch($archivoNuevo, time()); // ahora

        $this->configurarDirectorioTemporal($media, $tempDir);

        $archivos = $media->listarArchivos('uploads');

        $this->assertCount(2, $archivos);
        $this->assertEquals('img_nueva.jpg', $archivos[0]['nombre']);
        $this->assertEquals('img_vieja.jpg', $archivos[1]['nombre']);

        unlink($archivoViejo);
        unlink($archivoNuevo);
        rmdir($carpetaUploads);
        rmdir($tempDir);
    }

    // =========================================================================
    // 2. MÉTODO: obtenerVinculaciones (Consultas a esquemas relacionales)
    // =========================================================================

    /**
     * Prueba la detección de vinculaciones en la tabla polimórfica 'imagen' (esquema seguridad).
     */
    public function test_obtener_vinculaciones_en_tabla_imagen_polimorfica(): void
    {
        $mockSec = $this->createMock(PDO::class);
        $mockBus = $this->createMock(PDO::class);
        $mockStmtSec = $this->createMock(PDOStatement::class);
        $mockStmtBus = $this->createMock(PDOStatement::class);

        // 1. Simulación en base de datos Security (tabla imagen)
        $mockStmtSec->expects($this->once())->method('execute')->willReturn(true);
        $mockStmtSec->expects($this->once())->method('fetchAll')->willReturn([
            ['entidad_tipo' => 'NOTICIA', 'entidad_id' => 'NOTC001202610221200']
        ]);
        $mockSec->expects($this->once())->method('prepare')->willReturn($mockStmtSec);

        // 2. Simulación en base de datos Business (tabla producto vacía)
        $mockStmtBus->expects($this->once())->method('execute')->willReturn(true);
        $mockStmtBus->expects($this->once())->method('fetchAll')->willReturn([]);
        $mockBus->expects($this->once())->method('prepare')->willReturn($mockStmtBus);

        $media = $this->configurarMediaConMocks($mockSec, $mockBus);

        $vinculos = $media->obtenerVinculaciones('/assets/img/noticias/inauguracion.jpg');

        $this->assertIsArray($vinculos);
        $this->assertCount(1, $vinculos);
        $this->assertEquals('NOTICIA', $vinculos[0]['tipo']);
        $this->assertEquals('NOTC001202610221200', $vinculos[0]['id']);
        $this->assertEquals('Tabla Imagen', $vinculos[0]['origen']);
    }

    /**
     * Prueba la detección de vinculaciones en la tabla 'producto' (esquema de negocio).
     */
    public function test_obtener_vinculaciones_en_tabla_producto_negocio(): void
    {
        $mockSec = $this->createMock(PDO::class);
        $mockBus = $this->createMock(PDO::class);
        $mockStmtSec = $this->createMock(PDOStatement::class);
        $mockStmtBus = $this->createMock(PDOStatement::class);

        // 1. Security no tiene vínculos
        $mockStmtSec->expects($this->once())->method('execute')->willReturn(true);
        $mockStmtSec->expects($this->once())->method('fetchAll')->willReturn([]);
        $mockSec->expects($this->once())->method('prepare')->willReturn($mockStmtSec);

        // 2. Business tiene el producto asociado
        $mockStmtBus->expects($this->once())->method('execute')->willReturn(true);
        $mockStmtBus->expects($this->once())->method('fetchAll')->willReturn([
            ['id_producto' => 'PROD001', 'nombre_producto' => 'Hamburguesa Especial']
        ]);
        $mockBus->expects($this->once())->method('prepare')->willReturn($mockStmtBus);

        $media = $this->configurarMediaConMocks($mockSec, $mockBus);

        $vinculos = $media->obtenerVinculaciones('/assets/img/productos/burger.jpg');

        $this->assertIsArray($vinculos);
        $this->assertCount(1, $vinculos);
        $this->assertEquals('PRODUCTO', $vinculos[0]['tipo']);
        $this->assertEquals('PROD001', $vinculos[0]['id']);
        $this->assertEquals('Hamburguesa Especial', $vinculos[0]['nombre']);
        $this->assertEquals('Tabla Producto', $vinculos[0]['origen']);
    }

    /**
     * Prueba que una imagen sin uso en ningún esquema retorne array vacío de vinculaciones.
     */
    public function test_obtener_vinculaciones_retorna_vacio_si_no_esta_en_uso(): void
    {
        $mockSec = $this->createMock(PDO::class);
        $mockBus = $this->createMock(PDO::class);
        $mockStmtSec = $this->createMock(PDOStatement::class);
        $mockStmtBus = $this->createMock(PDOStatement::class);

        $mockStmtSec->method('execute')->willReturn(true);
        $mockStmtSec->method('fetchAll')->willReturn([]);
        $mockSec->method('prepare')->willReturn($mockStmtSec);

        $mockStmtBus->method('execute')->willReturn(true);
        $mockStmtBus->method('fetchAll')->willReturn([]);
        $mockBus->method('prepare')->willReturn($mockStmtBus);

        $media = $this->configurarMediaConMocks($mockSec, $mockBus);

        $vinculos = $media->obtenerVinculaciones('/assets/img/uploads/huerfana.jpg');

        $this->assertIsArray($vinculos);
        $this->assertEmpty($vinculos);
    }

    // =========================================================================
    // 3. MÉTODO: eliminarArchivo (Protección de integridad y borrado forzado)
    // =========================================================================

    /**
     * Prueba que eliminarArchivo impida el borrado de una imagen vinculada si no se usa forzar=true.
     */
    public function test_eliminar_archivo_bloquea_borrado_de_imagen_vinculada_sin_forzar(): void
    {
        $mockSec = $this->createMock(PDO::class);
        $mockBus = $this->createMock(PDO::class);
        $mockStmtSec = $this->createMock(PDOStatement::class);
        $mockStmtBus = $this->createMock(PDOStatement::class);

        // Simula que la imagen está en uso por una noticia
        $mockStmtSec->method('execute')->willReturn(true);
        $mockStmtSec->method('fetchAll')->willReturn([
            ['entidad_tipo' => 'NOTICIA', 'entidad_id' => 'NOTC001']
        ]);
        $mockSec->method('prepare')->willReturn($mockStmtSec);

        $mockStmtBus->method('execute')->willReturn(true);
        $mockStmtBus->method('fetchAll')->willReturn([]);
        $mockBus->method('prepare')->willReturn($mockStmtBus);

        $media = $this->configurarMediaConMocks($mockSec, $mockBus);

        $res = $media->eliminarArchivo('/assets/img/noticias/noticia_activa.jpg', false);

        $this->assertFalse($res['success']);
        $this->assertStringContainsString('está vinculado a registros en la base de datos', $res['message']);
    }

    /**
     * Prueba que eliminarArchivo retorne false si el archivo físico no existe en disco.
     */
    public function test_eliminar_archivo_inexistente_retorna_error(): void
    {
        $mockSec = $this->createMock(PDO::class);
        $mockBus = $this->createMock(PDO::class);
        $mockStmtSec = $this->createMock(PDOStatement::class);
        $mockStmtBus = $this->createMock(PDOStatement::class);

        $mockStmtSec->method('execute')->willReturn(true);
        $mockStmtSec->method('fetchAll')->willReturn([]);
        $mockSec->method('prepare')->willReturn($mockStmtSec);

        $mockStmtBus->method('execute')->willReturn(true);
        $mockStmtBus->method('fetchAll')->willReturn([]);
        $mockBus->method('prepare')->willReturn($mockStmtBus);

        $media = $this->configurarMediaConMocks($mockSec, $mockBus);

        $res = $media->eliminarArchivo('/assets/img/uploads/fantasma_inexistente.jpg', false);

        $this->assertFalse($res['success']);
        $this->assertStringContainsString('No se pudo encontrar o eliminar', $res['message']);
    }

    /**
     * Prueba que eliminarArchivo elimine exitosamente un archivo físico cuando no está vinculado o cuando se fuerza.
     */
    public function test_eliminar_archivo_fisico_exitoso_con_forzar(): void
    {
        $mockSec = $this->createMock(PDO::class);
        $mockBus = $this->createMock(PDO::class);

        // Al usar $forzar = true, no se consulta la BD para validar vínculos
        $media = $this->configurarMediaConMocks($mockSec, $mockBus);

        // Crear archivo temporal físico dentro de la ruta pública
        $tempPath = BASE_PATH . '/public/assets/img/uploads/test_eliminar_' . uniqid() . '.jpg';
        if (!is_dir(dirname($tempPath))) {
            mkdir(dirname($tempPath), 0777, true);
        }
        file_put_contents($tempPath, 'bytes-to-delete');

        $relPath = '/assets/img/uploads/' . basename($tempPath);

        $res = $media->eliminarArchivo($relPath, true);

        $this->assertTrue($res['success']);
        $this->assertEquals('Archivo eliminado correctamente.', $res['message']);
        $this->assertFileDoesNotExist($tempPath);
    }
}
