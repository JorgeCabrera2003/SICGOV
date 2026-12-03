<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use App\Models\Security\Rol;
use PDO;
use PDOStatement;
use PDOException;
use Exception;

class RolTest extends TestCase
{
    /**
     * Crea un mock parcial de Rol para aislar completamente la base de datos.
     * Sobrescribe 'LlamarConexion' y 'DestruirConexion'.
     */
    private function createRolMock(PDO&MockObject $mockPdo): Rol&MockObject
    {
        $mock = $this->getMockBuilder(Rol::class)
            ->onlyMethods(['LlamarConexion', 'DestruirConexion'])
            ->getMock();

        $mock->method('LlamarConexion')->willReturn($mockPdo);
        $mock->method('DestruirConexion')->willReturn(null);

        return $mock;
    }

    /**
     * Asigna datos válidos a una instancia de Rol para pruebas de persistencia.
     */
    private function poblarRolValido(Rol $rol): void
    {
        $rol->setId('ROL0120260101120000');
        $rol->setNombre('Administrador');
    }

    // =========================================================================
    // 1. SETTERS, GETTERS Y VALIDACIONES DE FORMATO
    // =========================================================================

    /**
     * Prueba que los setters rechacen valores inválidos o fuera del formato permitido.
     */
    public function test_setters_con_datos_invalidos_lanzan_excepcion(): void
    {
        $rol = new Rol();

        // 1. ID con caracteres no permitidos
        try {
            $rol->setId('rol-invalido-!');
            $this->fail("Se esperaba Exception por ID con caracteres especiales.");
        } catch (Exception $e) {
            $this->assertEquals('ID no válido.', $e->getMessage());
        }

        // 2. ID con minúsculas rechazado por RegexHelper
        try {
            $rol->setId('rol0120260101120000');
            $this->fail("Se esperaba Exception por ID con minúsculas.");
        } catch (Exception $e) {
            $this->assertEquals('ID no válido.', $e->getMessage());
        }

        // 3. Nombre con caracteres numéricos o símbolos
        try {
            $rol->setNombre('Admin$$$123');
            $this->fail("Se esperaba Exception por nombre con símbolos y números.");
        } catch (Exception $e) {
            $this->assertEquals('Nombre no válido. Debe tener al menos entre 3 a 150 carácteres', $e->getMessage());
        }

        // 4. Nombre menor a 3 caracteres
        try {
            $rol->setNombre('AB');
            $this->fail("Se esperaba Exception por nombre menor a 3 caracteres.");
        } catch (Exception $e) {
            $this->assertEquals('Nombre no válido. Debe tener al menos entre 3 a 150 carácteres', $e->getMessage());
        }

        // 5. Nombre vacío o de puros espacios en blanco
        try {
            $rol->setNombre('   ');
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
        $rol = new Rol();
        $this->poblarRolValido($rol);

        $this->assertEquals('ROL0120260101120000', $rol->getId());
        $this->assertEquals('Administrador', $rol->getNombre());

        $rol->setNombre('Mesero de Barra');
        $this->assertEquals('Mesero de Barra', $rol->getNombre());
    }

    // =========================================================================
    // 2. DISPATCHER DE TRANSACCIÓN
    // =========================================================================

    /**
     * Prueba que una petición inválida o vacía en Transaccion retorne error 400.
     */
    public function test_transaccion_con_peticion_invalida_retorna_400(): void
    {
        $rol = new Rol();

        $resultado = $rol->Transaccion(['peticion' => 'operacion_inexistente']);
        $this->assertEquals(400, $resultado['response']['resultado']);
        $this->assertEquals(400, $resultado['HTTP_STATUS']['codigo']);
        $this->assertEquals('Envió solicitud no válida', $resultado['response']['mensaje']);
    }

    // =========================================================================
    // 3. MÉTODO: ConsultarRol (Transacción 'consultar')
    // =========================================================================

    /**
     * Prueba la consulta general de roles activos retornando arreglo estructurado.
     */
    public function test_consultar_roles_activos_retorna_lista_exitosa(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmt = $this->createMock(PDOStatement::class);

        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('commit')->willReturn(true);
        $mockPdo->expects($this->once())->method('prepare')->willReturn($mockStmt);

        $mockStmt->expects($this->once())->method('execute')->willReturn(true);
        $mockStmt->expects($this->once())->method('rowCount')->willReturn(2);
        $mockStmt->expects($this->once())->method('fetchAll')->willReturn([
            ['id_rol' => 'ROL001', 'nombre_rol' => 'Administrador', 'estatus' => 1],
            ['id_rol' => 'ROL002', 'nombre_rol' => 'Mesero', 'estatus' => 1]
        ]);

        $rolMock = $this->createRolMock($mockPdo);
        $resultado = $rolMock->Transaccion(['peticion' => 'consultar']);

        $this->assertEquals(1, $resultado['estado']);
        $this->assertEquals(200, $resultado['response']['resultado']);
        $this->assertCount(2, $resultado['response']['datos']);
    }

    /**
     * Prueba que un fallo interno en la base de datos al consultar active rollback y retorne 500.
     */
    public function test_consultar_roles_con_error_bd_hace_rollback_y_retorna_500(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('prepare')->willThrowException(new PDOException("Error de conexión a la base de seguridad"));
        $mockPdo->expects($this->once())->method('rollBack')->willReturn(true);

        $rolMock = $this->createRolMock($mockPdo);
        $resultado = $rolMock->Transaccion(['peticion' => 'consultar']);

        $this->assertEquals(-1, $resultado['estado']);
        $this->assertEquals(500, $resultado['response']['resultado']);
        $this->assertEmpty($resultado['response']['datos']);
    }

    // =========================================================================
    // 4. MÉTODO: RegistrarRol (Transacción 'registrar')
    // =========================================================================

    /**
     * Prueba el registro exitoso de un nuevo rol cuando no existe previamente.
     */
    public function test_registrar_rol_con_datos_correctos_registra_exitosamente(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmtValidar = $this->createMock(PDOStatement::class);
        $mockStmtInsert = $this->createMock(PDOStatement::class);

        // 1. Verificación previa: ValidarRol() inicial retorna bool 0 (no existe)
        $mockStmtValidar->method('execute')->willReturn(true);
        $mockStmtValidar->method('rowCount')->willReturn(0);
        $mockStmtValidar->method('fetch')->willReturn(false);

        // 2. Inserción exitosa
        $mockStmtInsert->method('execute')->willReturn(true);

        $mockPdo->method('prepare')->willReturnCallback(function (string $sql) use ($mockStmtValidar, $mockStmtInsert) {
            if (str_contains($sql, 'SELECT * FROM rol')) {
                return $mockStmtValidar;
            }
            return $mockStmtInsert;
        });

        $mockPdo->expects($this->exactly(3))->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->exactly(3))->method('commit')->willReturn(true);
        $mockPdo->expects($this->never())->method('rollBack');

        $rolMock = $this->createRolMock($mockPdo);
        $rolMock->setId('ROL0012026010112');
        $rolMock->setNombre('Bartender');

        $resultado = $rolMock->Transaccion(['peticion' => 'registrar']);

        $this->assertEquals(1, $resultado['estado']);
        $this->assertEquals(201, $resultado['response']['resultado']);
        $this->assertEquals('Rol registrado exitosamente', $resultado['response']['mensaje']);
    }

    /**
     * Prueba que intentar registrar un rol duplicado omite inserción y retorna arreglo vacío.
     */
    public function test_registrar_rol_duplicado_omite_insercion_y_retorna_vacio(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmtValidar = $this->createMock(PDOStatement::class);

        $mockStmtValidar->method('execute')->willReturn(true);
        $mockStmtValidar->method('rowCount')->willReturn(1);
        $mockStmtValidar->method('fetch')->willReturn(['id_rol' => 'ROL001', 'nombre_rol' => 'Administrador']);

        $mockPdo->method('prepare')->willReturn($mockStmtValidar);
        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('commit')->willReturn(true);

        $rolMock = $this->createRolMock($mockPdo);
        $rolMock->setId('ROL0012026010112');
        $rolMock->setNombre('Administrador');

        $resultado = $rolMock->Transaccion(['peticion' => 'registrar']);
        $this->assertEmpty($resultado);
    }

    /**
     * Prueba que ante un error en la inserción SQL se active rollback y se retorne código 500.
     */
    public function test_registrar_rol_con_error_bd_hace_rollback_y_retorna_500(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmtValidar = $this->createMock(PDOStatement::class);
        $mockStmtInsert = $this->createMock(PDOStatement::class);

        $mockStmtValidar->method('execute')->willReturn(true);
        $mockStmtValidar->method('rowCount')->willReturn(0);

        $mockStmtInsert->method('execute')->willThrowException(new PDOException("Error de restricción o fallo de disco"));

        $mockPdo->method('prepare')->willReturnCallback(function (string $sql) use ($mockStmtValidar, $mockStmtInsert) {
            if (str_contains($sql, 'SELECT * FROM rol')) {
                return $mockStmtValidar;
            }
            return $mockStmtInsert;
        });

        $mockPdo->expects($this->exactly(2))->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('rollBack')->willReturn(true);

        $rolMock = $this->createRolMock($mockPdo);
        $rolMock->setId('ROL0012026010112');
        $rolMock->setNombre('Cajero General');

        $resultado = $rolMock->Transaccion(['peticion' => 'registrar']);

        $this->assertEquals(-1, $resultado['estado']);
        $this->assertEquals(500, $resultado['response']['resultado']);
    }

    // =========================================================================
    // 5. MÉTODO: ModificarRol (Transacción 'actualizar' / 'modificar')
    // =========================================================================

    /**
     * Prueba la modificación exitosa del nombre de un rol existente.
     */
    public function test_modificar_rol_con_datos_correctos_modifica_exitosamente(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmtSelect = $this->createMock(PDOStatement::class);
        $mockStmtUpdate = $this->createMock(PDOStatement::class);

        $mockStmtSelect->method('execute')->willReturn(true);
        $mockStmtSelect->method('rowCount')->willReturn(1);
        $mockStmtSelect->method('fetch')->willReturn([
            'id_rol' => 'ROL0012026010112',
            'nombre_rol' => 'Supervisor de Sala'
        ]);

        $mockStmtUpdate->method('execute')->willReturn(true);

        $mockPdo->method('prepare')->willReturnCallback(function (string $sql) use ($mockStmtSelect, $mockStmtUpdate) {
            if (str_contains($sql, 'SELECT * FROM rol')) {
                return $mockStmtSelect;
            }
            return $mockStmtUpdate;
        });

        $mockPdo->expects($this->exactly(3))->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->exactly(3))->method('commit')->willReturn(true);

        $rolMock = $this->createRolMock($mockPdo);
        $rolMock->setId('ROL0012026010112');
        $rolMock->setNombre('Supervisor General');

        $resultado = $rolMock->Transaccion(['peticion' => 'actualizar']);

        $this->assertEquals(1, $resultado['estado']);
        $this->assertEquals(200, $resultado['response']['resultado']);
        $this->assertEquals('Rol actualizado exitosamente', $resultado['response']['mensaje']);
    }

    /**
     * Prueba que ante un error en la actualización SQL se active rollback y se retorne código 500.
     */
    public function test_modificar_rol_con_error_bd_hace_rollback_y_retorna_500(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmtSelect = $this->createMock(PDOStatement::class);

        $mockStmtSelect->method('execute')->willReturn(true);
        $mockStmtSelect->method('rowCount')->willReturn(1);

        $mockPdo->method('prepare')->willReturnCallback(function (string $sql) use ($mockStmtSelect) {
            if (str_contains($sql, 'SELECT * FROM rol')) {
                return $mockStmtSelect;
            }
            throw new PDOException("Error de bloqueo en tabla rol");
        });

        $mockPdo->expects($this->exactly(2))->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('rollBack')->willReturn(true);

        $rolMock = $this->createRolMock($mockPdo);
        $rolMock->setId('ROL0012026010112');
        $rolMock->setNombre('Gerente Nocturno');

        $resultado = $rolMock->Transaccion(['peticion' => 'modificar']);

        $this->assertEquals(-1, $resultado['estado']);
        $this->assertEquals(500, $resultado['response']['resultado']);
    }

    // =========================================================================
    // 6. MÉTODO: EliminarRol (Transacción 'eliminar' -> Soft delete)
    // =========================================================================

    /**
     * Prueba el borrado lógico exitoso (estatus = 0) de un rol existente.
     */
    public function test_eliminar_rol_existente_realiza_soft_delete_exitoso(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmtSelect = $this->createMock(PDOStatement::class);
        $mockStmtDelete = $this->createMock(PDOStatement::class);

        // 1. ValidarRol() encuentra el registro (bool = 1)
        $mockStmtSelect->method('execute')->willReturn(true);
        $mockStmtSelect->method('rowCount')->willReturn(1);
        $mockStmtSelect->method('fetch')->willReturn([
            'id_rol' => 'ROL0012026010112',
            'nombre_rol' => 'Rol Temporal'
        ]);

        // 2. Ejecución del UPDATE estatus = 0
        $mockStmtDelete->method('execute')->willReturn(true);

        $mockPdo->method('prepare')->willReturnCallback(function (string $sql) use ($mockStmtSelect, $mockStmtDelete) {
            if (str_contains($sql, 'SELECT * FROM rol')) {
                return $mockStmtSelect;
            }
            return $mockStmtDelete;
        });

        $mockPdo->expects($this->exactly(2))->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->exactly(2))->method('commit')->willReturn(true);

        $rolMock = $this->createRolMock($mockPdo);
        $rolMock->setId('ROL0012026010112');

        $resultado = $rolMock->Transaccion(['peticion' => 'eliminar']);

        $this->assertEquals(1, $resultado['estado']);
        $this->assertEquals(200, $resultado['response']['resultado']);
        $this->assertEquals('Rol eliminado exitosamente', $resultado['response']['mensaje']);
    }

    /**
     * Prueba que intentar eliminar un rol inexistente retorne código 404 No Encontrado.
     */
    public function test_eliminar_rol_inexistente_retorna_404(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmtSelect = $this->createMock(PDOStatement::class);

        // ValidarRol() no encuentra el registro (bool = 0)
        $mockStmtSelect->method('execute')->willReturn(true);
        $mockStmtSelect->method('rowCount')->willReturn(0);

        $mockPdo->method('prepare')->willReturn($mockStmtSelect);
        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('commit')->willReturn(true);

        $rolMock = $this->createRolMock($mockPdo);
        $rolMock->setId('ROL9999999999999');

        $resultado = $rolMock->Transaccion(['peticion' => 'eliminar']);

        $this->assertEquals(-1, $resultado['estado']);
        $this->assertEquals(404, $resultado['response']['resultado']);
        $this->assertEquals('Registro no encontrado', $resultado['response']['mensaje']);
    }

    /**
     * Prueba que ante un error SQL durante la eliminación retorne código 500.
     */
    public function test_eliminar_rol_con_error_bd_retorna_500(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmtSelect = $this->createMock(PDOStatement::class);

        $mockStmtSelect->method('execute')->willReturn(true);
        $mockStmtSelect->method('rowCount')->willReturn(1);

        $mockPdo->method('prepare')->willReturnCallback(function (string $sql) use ($mockStmtSelect) {
            if (str_contains($sql, 'SELECT * FROM rol')) {
                return $mockStmtSelect;
            }
            throw new PDOException("Error de restricción foránea en eliminación");
        });

        $mockPdo->expects($this->exactly(2))->method('beginTransaction')->willReturn(true);

        $rolMock = $this->createRolMock($mockPdo);
        $rolMock->setId('ROL0012026010112');

        $resultado = $rolMock->Transaccion(['peticion' => 'eliminar']);

        $this->assertEquals(-1, $resultado['estado']);
        $this->assertEquals(500, $resultado['response']['resultado']);
    }

    // =========================================================================
    // 7. MÉTODO: ValidarRol (Transacción 'validar')
    // =========================================================================

    /**
     * Prueba que la validación de un rol existente retorne bandera bool = 1.
     */
    public function test_validar_rol_existente_retorna_bool_1(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmt = $this->createMock(PDOStatement::class);

        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('commit')->willReturn(true);
        $mockPdo->expects($this->once())->method('prepare')->willReturn($mockStmt);

        $mockStmt->expects($this->once())->method('execute')->willReturn(true);
        $mockStmt->expects($this->once())->method('rowCount')->willReturn(1);
        $mockStmt->expects($this->once())->method('fetch')->willReturn([
            'id_rol' => 'ROL0012026010112',
            'nombre_rol' => 'Administrador'
        ]);

        $rolMock = $this->createRolMock($mockPdo);
        $rolMock->setId('ROL0012026010112');

        $resultado = $rolMock->Transaccion(['peticion' => 'validar']);

        $this->assertEquals(1, $resultado['bool']);
        $this->assertEquals(1, $resultado['estado']);
        $this->assertEquals(200, $resultado['response']['resultado']);
    }

    /**
     * Prueba que la validación de un rol inexistente retorne bandera bool = 0.
     */
    public function test_validar_rol_inexistente_retorna_bool_0(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockStmt = $this->createMock(PDOStatement::class);

        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('commit')->willReturn(true);
        $mockPdo->expects($this->once())->method('prepare')->willReturn($mockStmt);

        $mockStmt->expects($this->once())->method('execute')->willReturn(true);
        $mockStmt->expects($this->once())->method('rowCount')->willReturn(0);

        $rolMock = $this->createRolMock($mockPdo);
        $rolMock->setId('ROL9999999999999');

        $resultado = $rolMock->Transaccion(['peticion' => 'validar']);

        $this->assertEquals(0, $resultado['bool']);
        $this->assertEquals(1, $resultado['estado']);
    }

    /**
     * Prueba que un fallo SQL en la validación retorne bool = -1 y código 500 con rollback.
     */
    public function test_validar_rol_con_error_bd_hace_rollback_y_retorna_500(): void
    {
        $mockPdo = $this->createMock(PDO::class);
        $mockPdo->expects($this->once())->method('beginTransaction')->willReturn(true);
        $mockPdo->expects($this->once())->method('prepare')->willThrowException(new PDOException("Error de conexión"));
        $mockPdo->expects($this->once())->method('rollBack')->willReturn(true);

        $rolMock = $this->createRolMock($mockPdo);
        $rolMock->setId('ROL0012026010112');

        $resultado = $rolMock->Transaccion(['peticion' => 'validar']);

        $this->assertEquals(-1, $resultado['bool']);
        $this->assertEquals(-1, $resultado['estado']);
        $this->assertEquals(500, $resultado['response']['resultado']);
    }
}
