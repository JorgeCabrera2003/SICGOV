<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use App\Models\Security\Bitacora;
use ReflectionProperty;
use PDO;
use PDOStatement;
use PDOException;
use Exception;

class BitacoraTest extends TestCase
{
    /**
     * Crea un mock parcial de Bitacora para aislar completamente la base de datos.
     * Sobrescribe 'LlamarConexion' y 'DestruirConexion'.
     */
    private function createBitacoraMock(PDO&MockObject $mockPdo): Bitacora&MockObject
    {
        $mock = $this->getMockBuilder(Bitacora::class)
            ->onlyMethods(['LlamarConexion', 'DestruirConexion'])
            ->getMock();

        $mock->method('LlamarConexion')->willReturn($mockPdo);
        $mock->method('DestruirConexion')->willReturn(null);

        return $mock;
    }

    /**
     * Obtiene el valor de una propiedad privada para verificar la normalización interna.
     */
    private function getPrivateProperty(object $object, string $propertyName)
    {
        $ref = new ReflectionProperty($object, $propertyName);
        $ref->setAccessible(true);
        return $ref->getValue($object);
    }

    /**
     * Asigna un conjunto de datos válidos a una instancia de Bitacora.
     */
    private function poblarBitacoraValida(Bitacora $bitacora): void
    {
        $bitacora->setIdBitacora('BITA0012026010112000000');
        $bitacora->set_cedula('V-12345678');
        $bitacora->set_modulo('Seguridad');
        $bitacora->set_accion('REGISTRAR USUARIO');
        $bitacora->set_detalle('Creación de usuario cajero general');
        $bitacora->set_ip_address('192.168.1.150');
        $bitacora->set_anteriores(null);
        $bitacora->set_nuevos(json_encode(['usuario' => 'cajero1', 'rol' => 'Cajero']));
        $bitacora->set_fecha('2026-11-20 10:30:00');
    }

    // =========================================================================
    // 1. SETTERS, GETTERS Y VALIDACIONES DE FORMATO
    // =========================================================================

    /**
     * Prueba que los setters rechacen valores inválidos o con formato incorrecto.
     */
    public function test_setters_con_datos_invalidos_lanzan_excepcion(): void
    {
        $bitacora = new Bitacora();

        // 1. Cédula con caracteres no válidos
        try {
            $bitacora->set_cedula('XYZ-INV-000');
            $this->fail("Se esperaba Exception por cédula inválida.");
        } catch (Exception $e) {
            $this->assertStringContainsString("La cédula en bitácora no tiene un formato válido", $e->getMessage());
        }

        // 2. Módulo con caracteres peligrosos o formato incorrecto
        try {
            $bitacora->set_modulo('<script>alert(1)</script>');
            $this->fail("Se esperaba Exception por nombre de módulo inválido.");
        } catch (Exception $e) {
            $this->assertEquals("El nombre del módulo no es válido.", $e->getMessage());
        }

        // 3. Acción con caracteres numéricos o no permitidos
        try {
            $bitacora->set_accion('$$$ACCION_HACK$$$');
            $this->fail("Se esperaba Exception por acción inválida.");
        } catch (Exception $e) {
            $this->assertEquals("La acción no cumple con el formato permitido.", $e->getMessage());
        }

        // 4. ID de bitácora con formato incorrecto
        try {
            $bitacora->setIdBitacora('123-id-falso');
            $this->fail("Se esperaba Exception por ID de bitácora inválido.");
        } catch (Exception $e) {
            $this->assertEquals("El ID de bitácora no tiene un formato válido.", $e->getMessage());
        }
    }

    /**
     * Prueba que la lógica de normalización de cédulas y asignación válida funcione correctamente.
     */
    public function test_setters_y_normalizacion_de_cedula_correcta(): void
    {
        $bitacora = new Bitacora();

        // 1. Cédula con solo números agrega prefijo 'V-'
        $bitacora->set_cedula('12345678');
        $this->assertEquals('V-12345678', $this->getPrivateProperty($bitacora, 'cedula'));

        // 2. Cédula con letra en minúscula sin guion agrega guion y mayúscula
        $bitacora->set_cedula('e87654321');
        $this->assertEquals('E-87654321', $this->getPrivateProperty($bitacora, 'cedula'));

        // 3. Permite usuario especial 'Sistema'
        $bitacora->set_cedula('Sistema');
        $this->assertEquals('Sistema', $this->getPrivateProperty($bitacora, 'cedula'));

        // 4. Módulo y acción válidos
        $bitacora->set_modulo('Usuarios del Sistema');
        $this->assertEquals('Usuarios del Sistema', $this->getPrivateProperty($bitacora, 'modulo'));

        $bitacora->set_accion('MODIFICAR ROL');
        $this->assertEquals('MODIFICAR ROL', $this->getPrivateProperty($bitacora, 'accion'));

        // 5. ID de bitácora con formato regex válido
        $bitacora->setIdBitacora('BITA0012026010112000000');
        $this->assertEquals('BITA0012026010112000000', $this->getPrivateProperty($bitacora, 'id_bitacora'));
    }

    // =========================================================================
    // 2. DISPATCHER DE TRANSACCIÓN
    // =========================================================================

    /**
     * Prueba que una petición no soportada en Transaccion retorne false.
     */
    public function test_transaccion_con_peticion_invalida_retorna_false(): void
    {
        $bitacora = new Bitacora();

        $resultado = $bitacora->Transaccion(['peticion' => 'hack_desconocido']);
        $this->assertFalse($resultado);
    }

    // =========================================================================
    // 3. MÉTODO: Registrar (Transacción 'registrar')
    // =========================================================================

    /**
     * Prueba el registro exitoso de una traza en la bitácora con commit transaccional.
     */
    public function test_registrar_bitacora_con_datos_completos_exitoso(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmt = $this->createMock(PDOStatement::class);

        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('commit')->willReturn(true);
        $mockPdo->expects($this->never())->method('rollBack');

        $mockStmt->expects($this->once())->method('execute')->willReturn(true);
        $mockPdo->expects($this->once())->method('prepare')->willReturn($mockStmt);

        $bitacoraMock = $this->createBitacoraMock($mockPdo);
        $this->poblarBitacoraValida($bitacoraMock);

        $resultado = $bitacoraMock->Transaccion(['peticion' => 'registrar']);
        $this->assertTrue($resultado);
    }

    /**
     * Prueba que ante un error en base de datos al registrar se ejecute rollback y retorne false.
     */
    public function test_registrar_bitacora_con_error_bd_hace_rollback_y_retorna_false(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('prepare')->willThrowException(new PDOException("Error de inserción en bitácora"));
        $mockPdo->expects($this->once())->method('rollBack')->willReturn(true);

        $bitacoraMock = $this->createBitacoraMock($mockPdo);
        $this->poblarBitacoraValida($bitacoraMock);

        $resultado = $bitacoraMock->Transaccion(['peticion' => 'registrar']);
        $this->assertFalse($resultado);
    }

    // =========================================================================
    // 4. MÉTODO: ListarBitacora (Transacción 'listar')
    // =========================================================================

    /**
     * Prueba la consulta general de registros de auditoría sin filtros.
     */
    public function test_listar_bitacora_sin_filtros_retorna_arreglo(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmt = $this->createMock(PDOStatement::class);

        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('commit')->willReturn(true);

        $mockStmt->expects($this->once())->method('execute')->willReturn(true);
        $mockStmt->expects($this->once())->method('fetchAll')->willReturn([
            [
                'id_bitacora' => 'BITA001',
                'modulo' => 'Seguridad',
                'accion' => 'LOGIN',
                'detalle' => 'Inicio de sesión exitoso',
                'ip_address' => '127.0.0.1',
                'fecha' => '2026-11-20 08:00:00',
                'valores_anteriores' => null,
                'valores_nuevos' => null,
                'username' => 'admin',
                'cedula' => 'V-12345678',
                'rol' => 'SuperUsuario'
            ]
        ]);
        $mockPdo->expects($this->once())->method('prepare')->willReturn($mockStmt);

        $bitacoraMock = $this->createBitacoraMock($mockPdo);
        $resultado = $bitacoraMock->Transaccion(['peticion' => 'listar']);

        $this->assertIsArray($resultado);
        $this->assertCount(1, $resultado);
        $this->assertEquals('BITA001', $resultado[0]['id_bitacora']);
        $this->assertEquals('SuperUsuario', $resultado[0]['rol']);
    }

    /**
     * Prueba el listado con filtros combinados por módulo, fecha desde y fecha hasta.
     */
    public function test_listar_bitacora_con_filtros_multicriterio_exitoso(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmt = $this->createMock(PDOStatement::class);

        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('commit')->willReturn(true);

        $filtros = [
            'modulo' => 'Seguridad',
            'desde' => '2026-11-01',
            'hasta' => '2026-11-20'
        ];

        $mockStmt->expects($this->once())->method('execute')->with($this->callback(function ($params) {
            return isset($params['modulo']) && $params['modulo'] === 'Seguridad'
                && isset($params['desde']) && str_starts_with($params['desde'], '2026-11-01')
                && isset($params['hasta']) && str_starts_with($params['hasta'], '2026-11-20');
        }))->willReturn(true);

        $mockStmt->expects($this->once())->method('fetchAll')->willReturn([
            ['id_bitacora' => 'BITA002', 'modulo' => 'Seguridad', 'accion' => 'MODIFICAR']
        ]);

        $mockPdo->expects($this->once())->method('prepare')->willReturn($mockStmt);

        $bitacoraMock = $this->createBitacoraMock($mockPdo);
        $resultado = $bitacoraMock->Transaccion(['peticion' => 'listar', 'filtros' => $filtros]);

        $this->assertIsArray($resultado);
        $this->assertCount(1, $resultado);
    }

    /**
     * Prueba que ante un error en base de datos al listar retorne arreglo vacío y haga rollback.
     */
    public function test_listar_bitacora_con_error_bd_hace_rollback_y_retorna_arreglo_vacio(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('prepare')->willThrowException(new PDOException("Error de tabla bitacora"));
        $mockPdo->expects($this->once())->method('rollBack')->willReturn(true);

        $bitacoraMock = $this->createBitacoraMock($mockPdo);
        $resultado = $bitacoraMock->Transaccion(['peticion' => 'listar']);

        $this->assertIsArray($resultado);
        $this->assertEmpty($resultado);
    }

    // =========================================================================
    // 5. MÉTODO: BuscarPorId (Transacción 'buscar')
    // =========================================================================

    /**
     * Prueba la búsqueda de un registro individual de auditoría por su ID.
     */
    public function test_buscar_bitacora_por_id_exitoso(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmt = $this->createMock(PDOStatement::class);

        $mockStmt->expects($this->once())->method('execute')->willReturn(true);
        $mockStmt->expects($this->once())->method('fetch')->willReturn([
            'id_bitacora' => 'BITA0012026010112000000',
            'modulo' => 'Seguridad',
            'accion' => 'REGISTRAR USUARIO',
            'detalle' => 'Creación de cajero'
        ]);

        $mockPdo->expects($this->once())->method('prepare')->willReturn($mockStmt);

        $bitacoraMock = $this->createBitacoraMock($mockPdo);
        $resultado = $bitacoraMock->Transaccion([
            'peticion' => 'buscar',
            'id' => 'BITA0012026010112000000'
        ]);

        $this->assertIsArray($resultado);
        $this->assertEquals('BITA0012026010112000000', $resultado['id_bitacora']);
        $this->assertEquals('REGISTRAR USUARIO', $resultado['accion']);
    }

    /**
     * Prueba que buscar con ID vacío o no proporcionado retorne null.
     */
    public function test_buscar_bitacora_con_id_vacio_retorna_null(): void
    {
        $bitacora = new Bitacora();
        $resultado = $bitacora->Transaccion(['peticion' => 'buscar', 'id' => '']);
        $this->assertNull($resultado);
    }

    /**
     * Prueba que ante un error en base de datos al buscar por ID retorne null.
     */
    public function test_buscar_bitacora_con_error_bd_retorna_null(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockPdo->expects($this->once())->method('prepare')->willThrowException(new PDOException("Error de conexión"));

        $bitacoraMock = $this->createBitacoraMock($mockPdo);
        $resultado = $bitacoraMock->Transaccion([
            'peticion' => 'buscar',
            'id' => 'BITA0012026010112000000'
        ]);

        $this->assertNull($resultado);
    }
}
