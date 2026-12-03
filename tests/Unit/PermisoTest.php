<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use App\Models\Security\Permiso;
use PDO;
use PDOStatement;
use PDOException;
use Exception;

class PermisoTest extends TestCase
{
    /**
     * Crea un mock parcial de Permiso para aislar completamente la base de datos.
     * Sobrescribe 'LlamarConexion' y 'DestruirConexion'.
     */
    private function createPermisoMock(PDO&MockObject $mockPdo): Permiso&MockObject
    {
        $mock = $this->getMockBuilder(Permiso::class)
            ->onlyMethods(['LlamarConexion', 'DestruirConexion'])
            ->getMock();

        $mock->method('LlamarConexion')->willReturn($mockPdo);
        $mock->method('DestruirConexion')->willReturn(null);

        return $mock;
    }

    /**
     * Asigna datos válidos a una instancia de Permiso para pruebas de persistencia.
     */
    private function poblarPermisoValido(Permiso $permiso): void
    {
        $permiso->setId('PERM0012026010112');
        $permiso->setIdRol('ROL01202601011200');
        $permiso->setIdModulo('MOD01202601011200');
        $permiso->setAccion('CREAR');
        $permiso->setEstado('1');
    }

    // =========================================================================
    // 1. SETTERS, GETTERS Y VALIDACIONES DE FORMATO
    // =========================================================================

    /**
     * Prueba que los setters rechacen valores inválidos o con formato incorrecto.
     */
    public function test_setters_con_datos_invalidos_lanzan_excepcion(): void
    {
        $permiso = new Permiso();

        // 1. ID de permiso con formato no permitido
        try {
            $permiso->setId('id-invalido-bad!');
            $this->fail("Se esperaba Exception por ID de permiso inválido.");
        } catch (Exception $e) {
            $this->assertEquals('ID no válido.', $e->getMessage());
        }

        // 2. ID de rol con formato no permitido
        try {
            $permiso->setIdRol('rol-invalido');
            $this->fail("Se esperaba Exception por ID de rol inválido.");
        } catch (Exception $e) {
            $this->assertEquals('ID no válido.', $e->getMessage());
        }

        // 3. ID de módulo con formato no permitido
        try {
            $permiso->setIdModulo('modulo-erroneo');
            $this->fail("Se esperaba Exception por ID de módulo inválido.");
        } catch (Exception $e) {
            $this->assertEquals('ID no válido.', $e->getMessage());
        }

        // 4. Acción con caracteres numéricos o no permitidos
        try {
            $permiso->setAccion('HACK_123$$$');
            $this->fail("Se esperaba Exception por acción inválida.");
        } catch (Exception $e) {
            $this->assertEquals('Acción no válida.', $e->getMessage());
        }

        // 5. Estado distinto de 0 o 1
        try {
            $permiso->setEstado('9');
            $this->fail("Se esperaba Exception por estado fuera de rango.");
        } catch (Exception $e) {
            $this->assertEquals('Estado no válidao.', $e->getMessage());
        }
    }

    /**
     * Prueba que los setters y getters conserven fielmente los datos asignados.
     */
    public function test_setters_y_getters_con_datos_validos(): void
    {
        $permiso = new Permiso();
        $this->poblarPermisoValido($permiso);

        $this->assertEquals('PERM0012026010112', $permiso->getId());
        $this->assertEquals('ROL01202601011200', $permiso->getIdRol());
        $this->assertEquals('MOD01202601011200', $permiso->getIdModulo());
        $this->assertEquals('CREAR', $permiso->getAccion());
        $this->assertEquals('1', $permiso->getEstado());
    }

    // =========================================================================
    // 2. DISPATCHER DE TRANSACCIÓN
    // =========================================================================

    /**
     * Prueba que una petición inválida o vacía en Transaccion retorne error 400.
     */
    public function test_transaccion_con_peticion_invalida_retorna_400(): void
    {
        $permiso = new Permiso();

        $resultado = $permiso->Transaccion(['peticion' => 'operacion_fantasma']);
        $this->assertEquals(400, $resultado['response']['resultado']);
        $this->assertEquals(400, $resultado['HTTP_STATUS']['codigo']);
        $this->assertEquals('Envió solicitud no válida', $resultado['response']['mensaje']);
    }

    // =========================================================================
    // 3. MÉTODO: FiltrarPermiso (Transacción 'filtrar')
    // =========================================================================

    /**
     * Prueba el filtrado de permisos por nombre de módulo exitoso.
     */
    public function test_filtrar_permisos_por_nombre_modulo_exitoso(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmt = $this->createMock(PDOStatement::class);

        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('commit')->willReturn(true);
        $mockPdo->expects($this->once())->method('prepare')->willReturn($mockStmt);

        $mockStmt->expects($this->once())->method('execute')->willReturn(true);
        $mockStmt->expects($this->once())->method('fetchAll')->willReturn([
            [
                'id_permiso' => 'PERM001',
                'id_rol' => 'ROL01202601011200',
                'id_modulo' => 'MOD01',
                'accion' => 'CREAR',
                'estatus' => 1,
                'nombre' => 'Usuarios'
            ],
            [
                'id_permiso' => 'PERM002',
                'id_rol' => 'ROL01202601011200',
                'id_modulo' => 'MOD01',
                'accion' => 'ELIMINAR',
                'estatus' => 0,
                'nombre' => 'Usuarios'
            ]
        ]);

        $permisoMock = $this->createPermisoMock($mockPdo);
        $permisoMock->setIdRol('ROL01202601011200');

        $resultado = $permisoMock->Transaccion([
            'peticion' => 'filtrar',
            'parametro' => 'nombre_modulo',
            'modulo' => 'Usuarios'
        ]);

        $this->assertEquals(200, $resultado['response']['resultado']);
        $this->assertArrayHasKey('Usuarios', $resultado['response']['permiso']);
        $this->assertEquals(1, $resultado['response']['permiso']['Usuarios']['CREAR']);
        $this->assertEquals(0, $resultado['response']['permiso']['Usuarios']['ELIMINAR']);
    }

    /**
     * Prueba el filtrado de permisos por id de módulo exitoso retornando estado e ID.
     */
    public function test_filtrar_permisos_por_id_modulo_exitoso(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmt = $this->createMock(PDOStatement::class);

        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('commit')->willReturn(true);
        $mockPdo->expects($this->once())->method('prepare')->willReturn($mockStmt);

        $mockStmt->expects($this->once())->method('execute')->willReturn(true);
        $mockStmt->expects($this->once())->method('fetchAll')->willReturn([
            [
                'id_permiso' => 'PERM001',
                'id_rol' => 'ROL01202601011200',
                'id_modulo' => 'MOD01',
                'accion' => 'CONSULTAR',
                'estatus' => 1,
                'nombre' => 'Usuarios'
            ]
        ]);

        $permisoMock = $this->createPermisoMock($mockPdo);
        $permisoMock->setIdRol('ROL01202601011200');

        $resultado = $permisoMock->Transaccion([
            'peticion' => 'filtrar',
            'parametro' => 'id_modulo',
            'modulo' => 'MOD01'
        ]);

        $this->assertEquals(200, $resultado['response']['resultado']);
        $this->assertArrayHasKey('MOD01', $resultado['response']['permiso']);
        $this->assertEquals(1, $resultado['response']['permiso']['MOD01']['CONSULTAR']['estado']);
        $this->assertEquals('PERM001', $resultado['response']['permiso']['MOD01']['CONSULTAR']['id']);
    }

    /**
     * Prueba que ante un error en la base de datos al filtrar permisos se ejecute rollback y retorne código 500.
     */
    public function test_filtrar_permisos_con_error_bd_hace_rollback_y_retorna_500(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('prepare')->willThrowException(new PDOException("Error de tabla relacional permiso"));
        $mockPdo->expects($this->once())->method('rollBack')->willReturn(true);

        $permisoMock = $this->createPermisoMock($mockPdo);
        $permisoMock->setIdRol('ROL01202601011200');

        $resultado = $permisoMock->Transaccion([
            'peticion' => 'filtrar',
            'parametro' => 'nombre_modulo',
            'modulo' => 'Seguridad'
        ]);

        $this->assertEquals(500, $resultado['response']['resultado']);
        $this->assertEmpty($resultado['response']['permiso']);
    }

    // =========================================================================
    // 4. MÉTODO: CargarPermiso (Transacción 'cargar')
    // =========================================================================

    /**
     * Prueba la carga masiva y actualización de permisos en la matriz modular.
     */
    public function test_cargar_permisos_matriz_exitoso(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmt = $this->createMock(PDOStatement::class);

        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('commit')->willReturn(true);
        $mockPdo->expects($this->once())->method('prepare')->willReturn($mockStmt);

        // 2 llamadas execute por los dos permisos en la matriz
        $mockStmt->expects($this->exactly(2))->method('execute')->willReturn(true);

        $permisoMock = $this->createPermisoMock($mockPdo);
        $permisoMock->setIdRol('ROL01202601011200');

        $matriz = [
            [
                'modulo' => 'MOD01202601011200',
                'permisos' => [
                    ['id' => 'PERM001', 'accion' => 'CREAR', 'estado' => 1],
                    ['id' => 'PERM002', 'accion' => 'ELIMINAR', 'estado' => 0]
                ]
            ]
        ];

        $resultado = $permisoMock->Transaccion([
            'peticion' => 'cargar',
            'permisos' => $matriz
        ]);

        $this->assertEquals(1, $resultado['estado']);
        $this->assertEquals(200, $resultado['response']['resultado']);
        $this->assertEquals('Permisos subidos exitosamente', $resultado['response']['mensaje']);
    }

    /**
     * Prueba que ante un error en la inserción/actualización de la matriz se active rollback y retorne 500.
     */
    public function test_cargar_permisos_con_error_bd_hace_rollback_y_retorna_500(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmt = $this->createMock(PDOStatement::class);

        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('prepare')->willReturn($mockStmt);
        $mockStmt->expects($this->once())->method('execute')->willThrowException(new PDOException("Deadlock al actualizar permisos"));
        $mockPdo->expects($this->once())->method('rollBack')->willReturn(true);

        $permisoMock = $this->createPermisoMock($mockPdo);
        $permisoMock->setIdRol('ROL01202601011200');

        $matriz = [
            [
                'modulo' => 'MOD01202601011200',
                'permisos' => [
                    ['id' => 'PERM001', 'accion' => 'CREAR', 'estado' => 1]
                ]
            ]
        ];

        $resultado = $permisoMock->Transaccion([
            'peticion' => 'cargar',
            'permisos' => $matriz
        ]);

        $this->assertEquals(-1, $resultado['estado']);
        $this->assertEquals(500, $resultado['response']['resultado']);
    }
}
