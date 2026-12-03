<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use App\Models\Security\ModuloSistema;
use PDO;
use PDOStatement;
use PDOException;
use Exception;

class ModuloSistemaTest extends TestCase
{
    /**
     * Crea un mock parcial de ModuloSistema para aislar completamente la base de datos.
     * Sobrescribe 'LlamarConexion' y 'DestruirConexion'.
     */
    private function createModuloMock(PDO&MockObject $mockPdo): ModuloSistema&MockObject
    {
        $mock = $this->getMockBuilder(ModuloSistema::class)
            ->onlyMethods(['LlamarConexion', 'DestruirConexion'])
            ->getMock();

        $mock->method('LlamarConexion')->willReturn($mockPdo);
        $mock->method('DestruirConexion')->willReturn(null);

        return $mock;
    }

    /**
     * Asigna valores válidos a una instancia de ModuloSistema.
     */
    private function poblarModuloValido(ModuloSistema $modulo): void
    {
        $modulo->setId('MOD01202601011200');
        $modulo->setNombre('Usuarios del Sistema');
    }

    // =========================================================================
    // 1. SETTERS, GETTERS Y VALIDACIONES DE FORMATO
    // =========================================================================

    /**
     * Prueba que los setters rechacen valores inválidos o con formato incorrecto.
     */
    public function test_setters_con_datos_invalidos_lanzan_excepcion(): void
    {
        $modulo = new ModuloSistema();

        // 1. ID con formato inválido
        try {
            $modulo->setId('mod-falso!');
            $this->fail("Se esperaba Exception por ID inválido.");
        } catch (Exception $e) {
            $this->assertEquals('ID no válido.', $e->getMessage());
        }

        // 2. Nombre con caracteres no permitidos
        try {
            $modulo->setNombre('$$$HACK_MODULO$$$');
            $this->fail("Se esperaba Exception por nombre con caracteres no permitidos.");
        } catch (Exception $e) {
            $this->assertEquals('Nombre no válido. Debe tener al menos entre 3 a 150 carácteres', $e->getMessage());
        }

        // 3. Nombre menor a 3 caracteres
        try {
            $modulo->setNombre('AB');
            $this->fail("Se esperaba Exception por nombre menor a 3 caracteres.");
        } catch (Exception $e) {
            $this->assertEquals('Nombre no válido. Debe tener al menos entre 3 a 150 carácteres', $e->getMessage());
        }

        // 4. Nombre vacío
        try {
            $modulo->setNombre('   ');
            $this->fail("Se esperaba Exception por nombre vacío.");
        } catch (Exception $e) {
            $this->assertEquals('Nombre no válido. Debe tener al menos entre 3 a 150 carácteres', $e->getMessage());
        }
    }

    /**
     * Prueba que los setters y getters conserven fielmente los datos asignados.
     */
    public function test_setters_y_getters_con_datos_validos(): void
    {
        $modulo = new ModuloSistema();
        $this->poblarModuloValido($modulo);

        $this->assertEquals('MOD01202601011200', $modulo->getId());
        $this->assertEquals('Usuarios del Sistema', $modulo->getNombre());

        $modulo->setNombre('Bitácora y Auditoría');
        $this->assertEquals('Bitácora y Auditoría', $modulo->getNombre());
    }

    // =========================================================================
    // 2. DISPATCHER DE TRANSACCIÓN
    // =========================================================================

    /**
     * Prueba que una petición no soportada en Transaccion retorne error 400.
     */
    public function test_transaccion_con_peticion_invalida_retorna_400(): void
    {
        $modulo = new ModuloSistema();

        $resultado = $modulo->Transaccion(['peticion' => 'operacion_inexistente']);
        $this->assertEquals(400, $resultado['response']['resultado']);
        $this->assertEquals(400, $resultado['HTTP_STATUS']['codigo']);
        $this->assertEquals('Envió solicitud no válida', $resultado['response']['mensaje']);
    }

    // =========================================================================
    // 3. MÉTODO: ConsultarModuloSistema (Transacción 'consultar')
    // =========================================================================

    /**
     * Prueba la consulta general de módulos activos retornando lista de registros.
     */
    public function test_consultar_modulos_activos_retorna_lista_exitosa(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmt = $this->createMock(PDOStatement::class);

        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('commit')->willReturn(true);

        $mockStmt->expects($this->once())->method('execute')->willReturn(true);
        $mockStmt->expects($this->once())->method('fetchAll')->willReturn([
            ['id_modulo' => 'MOD01', 'nombre' => 'Usuarios', 'estatus' => 1],
            ['id_modulo' => 'MOD02', 'nombre' => 'Clientes', 'estatus' => 1]
        ]);

        $mockPdo->expects($this->once())->method('prepare')->willReturn($mockStmt);

        $moduloMock = $this->createModuloMock($mockPdo);
        $res = $moduloMock->Transaccion(['peticion' => 'consultar']);

        $this->assertEquals(1, $res['estado']);
        $this->assertEquals(200, $res['response']['resultado']);
        $this->assertCount(2, $res['response']['datos']);
    }

    /**
     * Prueba que ante un error de base de datos al consultar se active rollback y retorne 500.
     */
    public function test_consultar_modulos_con_error_bd_hace_rollback_y_retorna_500(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('prepare')->willThrowException(new PDOException("Error de tabla modulo"));
        $mockPdo->expects($this->once())->method('rollBack')->willReturn(true);

        $moduloMock = $this->createModuloMock($mockPdo);
        $res = $moduloMock->Transaccion(['peticion' => 'consultar']);

        $this->assertEquals(-1, $res['estado']);
        $this->assertEquals(500, $res['response']['resultado']);
        $this->assertEmpty($res['response']['datos']);
    }

    // =========================================================================
    // 4. MÉTODO: ComprobarModuloSistema (Transacción 'comprobar')
    // =========================================================================

    /**
     * Prueba la detección de discrepancias cuando el catálogo relacional no coincide con MODULOS.
     */
    public function test_comprobar_modulos_integridad_con_discrepancia(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmt = $this->createMock(PDOStatement::class);

        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('commit')->willReturn(true);

        // Retornamos lista incompleta (1 módulo en vez de los 20 requeridos)
        $mockStmt->expects($this->once())->method('execute')->willReturn(true);
        $mockStmt->expects($this->once())->method('fetchAll')->willReturn([
            ['id_modulo' => 'MOD01', 'nombre' => 'Usuarios', 'estatus' => 1]
        ]);

        $mockPdo->expects($this->once())->method('prepare')->willReturn($mockStmt);

        $moduloMock = $this->createModuloMock($mockPdo);
        $res = $moduloMock->Transaccion(['peticion' => 'comprobar']);

        $this->assertEquals(1, $res['estado']);
        $this->assertEquals(200, $res['response']['resultado']);
        $this->assertFalse($res['response']['verificacion']);
        $this->assertStringContainsKeyOrSub('Discrepancia detectada', $res['response']['mensaje']);
    }

    /**
     * Prueba que ante un error en base de datos al comprobar módulos se active rollback y retorne 500.
     */
    public function test_comprobar_modulos_con_error_bd_hace_rollback_y_retorna_500(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('prepare')->willThrowException(new PDOException("Error de conexión"));
        $mockPdo->expects($this->once())->method('rollBack')->willReturn(true);

        $moduloMock = $this->createModuloMock($mockPdo);
        $res = $moduloMock->Transaccion(['peticion' => 'comprobar']);

        $this->assertEquals(-1, $res['estado']);
        $this->assertEquals(500, $res['response']['resultado']);
    }

    // =========================================================================
    // 5. MÉTODO: ValidarModuloSistema (Transacción 'validar')
    // =========================================================================

    /**
     * Prueba que validar un módulo existente retorne bool = 1.
     */
    public function test_validar_modulo_existente_retorna_bool_1(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmt = $this->createMock(PDOStatement::class);

        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('commit')->willReturn(true);

        $mockStmt->expects($this->once())->method('execute')->willReturn(true);
        $mockStmt->expects($this->once())->method('rowCount')->willReturn(1);
        $mockStmt->expects($this->once())->method('fetch')->willReturn([
            'id_modulo' => 'MOD01202601011200',
            'nombre' => 'Usuarios'
        ]);

        $mockPdo->expects($this->once())->method('prepare')->willReturn($mockStmt);

        $moduloMock = $this->createModuloMock($mockPdo);
        $moduloMock->setId('MOD01202601011200');

        $res = $moduloMock->Transaccion(['peticion' => 'validar']);

        $this->assertEquals(1, $res['bool']);
        $this->assertEquals(1, $res['estado']);
        $this->assertEquals(200, $res['response']['resultado']);
    }

    /**
     * Prueba que validar un módulo inexistente retorne bool = 0.
     */
    public function test_validar_modulo_inexistente_retorna_bool_0(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmt = $this->createMock(PDOStatement::class);

        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('commit')->willReturn(true);

        $mockStmt->expects($this->once())->method('execute')->willReturn(true);
        $mockStmt->expects($this->once())->method('rowCount')->willReturn(0);

        $mockPdo->expects($this->once())->method('prepare')->willReturn($mockStmt);

        $moduloMock = $this->createModuloMock($mockPdo);
        $moduloMock->setId('MOD9999999999999');

        $res = $moduloMock->Transaccion(['peticion' => 'validar']);

        $this->assertEquals(0, $res['bool']);
        $this->assertEquals(1, $res['estado']);
    }

    /**
     * Helper de aserción para verificar substrings en mensajes de respuesta.
     */
    private function assertStringContainsKeyOrSub(string $needle, string $haystack): void
    {
        $this->assertTrue(str_contains($haystack, $needle), "Se esperaba encontrar '$needle' en '$haystack'");
    }
}
