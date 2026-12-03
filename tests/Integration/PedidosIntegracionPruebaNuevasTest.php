<?php

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Test;
use App\Models\System\Pedido;
use App\Models\System\PedidoPublico;
use App\Core\Database;
use PDO;


class PedidosIntegracionPruebaNuevasTest extends TestCase
{
    private PDO $dbBusiness;
    private PDO $dbSecurity;
    private Pedido $pedidoModel;
    private PedidoPublico $pedidoWebModel;
    private string $cedulaClienteTest = 'V-55443322';
    private string $idPedidoTest = 'PEDTESTPOS001';

    protected function setUp(): void
    {
        parent::setUp();
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }

        // Simular sesión de Administrador
        $_SESSION['user'] = [
            'cedula' => 'V-00000000',
            'username' => 'admin_test',
            'id_rol' => 'ADMIN00120251001',
            'rol' => 'Administrador',
            'estatus_clave' => 1
        ];

        $this->dbBusiness = Database::getConnection('business');
        $this->dbSecurity = Database::getConnection('security');
        $this->pedidoModel = new Pedido();
        $this->pedidoWebModel = new PedidoPublico();

        $this->limpiarDatosPrueba();
    }

    protected function tearDown(): void
    {
        $this->limpiarDatosPrueba();
        parent::tearDown();
    }

    private function limpiarDatosPrueba(): void
    {
        $this->dbBusiness->exec("DELETE FROM detalle_pedido WHERE id_pedido = '{$this->idPedidoTest}' OR id_pedido LIKE 'PEDTEST%' OR id_pedido IN (SELECT id_pedido FROM pedido WHERE cedula_cliente = '{$this->cedulaClienteTest}')");
        $this->dbBusiness->exec("DELETE FROM pago WHERE id_pedido = '{$this->idPedidoTest}' OR id_pedido LIKE 'PEDTEST%' OR id_pedido IN (SELECT id_pedido FROM pedido WHERE cedula_cliente = '{$this->cedulaClienteTest}')");
        $this->dbBusiness->exec("DELETE FROM pedido WHERE id_pedido = '{$this->idPedidoTest}' OR id_pedido LIKE 'PEDTEST%' OR cedula_cliente = '{$this->cedulaClienteTest}'");
        $this->dbBusiness->exec("DELETE FROM cliente WHERE cedula = '{$this->cedulaClienteTest}'");
        $this->dbBusiness->exec("DELETE FROM persona WHERE cedula = '{$this->cedulaClienteTest}'");
    }

    private function obtenerProductoConInsumo(): ?array
    {
        $sql = "SELECT pr.id_producto, pr.tipo_producto, p.id_insumo, p.cantidad AS cantidad_receta,
                       i.stock_actual, i.nombre_insumo,
                       COALESCE(up.abreviatura, 'u') AS abrev_req,
                       COALESCE(ui.abreviatura, 'u') AS abrev_stock
                FROM producto pr
                JOIN preparacion p ON pr.id_producto = p.id_producto
                JOIN insumo i ON p.id_insumo = i.id_insumo
                LEFT JOIN unidad_medida up ON p.id_unidad_medida = up.id_unidad
                LEFT JOIN unidad_medida ui ON i.id_unidad_medida = ui.id_unidad
                WHERE pr.estatus = 1 AND i.estatus = 1 AND p.prioridad_insumo = 1
                LIMIT 1";
        $row = $this->dbBusiness->query($sql)->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    #[Test]
    public function testCaso1_CrearPedidoValidoYDescontarStock(): void
    {
        $prodData = $this->obtenerProductoConInsumo();
        $idMetodo = $this->dbBusiness->query("SELECT id_metodo_pago FROM metodo_pago WHERE estatus = 1 LIMIT 1")->fetchColumn();

        $this->assertNotNull($prodData, 'Debe existir al menos un producto activo con receta e insumo en BD');
        $this->assertNotEmpty($idMetodo, 'Debe existir al menos un método de pago activo');

        $idProd = $prodData['id_producto'];
        $idInsumo = $prodData['id_insumo'];
        $stockAntes = (float)$prodData['stock_actual'];
        if ($stockAntes < 10) {
            $this->dbBusiness->prepare("UPDATE insumo SET stock_actual = 50 WHERE id_insumo = ?")->execute([$idInsumo]);
            $stockAntes = 50.0;
        }

        $datosCliente = [
            'cedula' => $this->cedulaClienteTest,
            'nombre' => 'Cliente Caso Uno',
            'telefono' => '0414-1112233',
            'direccion' => 'Barquisimeto',
            'tipo_pedido' => 'LLEVAR',
            'id_mesa' => null,
            'observacion' => 'CP1 - Crear pedido valido y descontar stock'
        ];
        $carrito = [
            'total' => 15.00,
            'items' => [
                [
                    'id_producto' => $idProd,
                    'nombre' => 'Producto Test CP1',
                    'precio_unitario' => 15.00,
                    'cantidad' => 1,
                    'tipo_producto' => 'BEBIDA'
                ]
            ]
        ];

        $datosPago = [
            'id_metodo_pago' => $idMetodo,
            'referencia' => 'REF-CP1-001'
        ];

        $res = $this->pedidoModel->Transaccion([
            'peticion' => 'crear_pos',
            'datosCliente' => $datosCliente,
            'carrito' => $carrito,
            'datosPago' => $datosPago
        ]);

        $this->assertTrue($res['success'], $res['message'] ?? 'El pedido válido debió crearse exitosamente');
        $idPedido = $res['id_pedido'];

        $stmtStock = $this->dbBusiness->prepare("SELECT stock_actual FROM insumo WHERE id_insumo = ?");
        $stmtStock->execute([$idInsumo]);
        $stockDespues = (float)$stmtStock->fetchColumn();

        $this->assertLessThan($stockAntes, $stockDespues, 'El stock_actual del insumo debió descontarse tras crear el pedido');

        $stmtMov = $this->dbBusiness->prepare("SELECT COUNT(*) FROM movimiento_insumo mi JOIN detalle_pedido dp ON mi.id_detalle = dp.id_detalle WHERE dp.id_pedido = ? AND mi.tipo = 'SALIDA'");
        $stmtMov->execute([$idPedido]);
        $this->assertGreaterThan(0, (int)$stmtMov->fetchColumn(), 'Debe existir un movimiento de inventario tipo SALIDA');

        $this->dbBusiness->exec("DELETE FROM movimiento_insumo WHERE id_detalle IN (SELECT id_detalle FROM detalle_pedido WHERE id_pedido = '{$idPedido}')");
        $this->dbBusiness->exec("DELETE FROM detalle_pedido WHERE id_pedido = '{$idPedido}'");
        $this->dbBusiness->exec("DELETE FROM pago WHERE id_pedido = '{$idPedido}'");
        $this->dbBusiness->exec("DELETE FROM pedido WHERE id_pedido = '{$idPedido}'");
        $this->dbBusiness->prepare("UPDATE insumo SET stock_actual = ? WHERE id_insumo = ?")->execute([$stockAntes, $idInsumo]);
    }


    #[Test]
    public function testCaso2_CancelarPedidoPorStockInsuficiente(): void
    {
        $prodData = $this->obtenerProductoConInsumo();
        $idMetodo = $this->dbBusiness->query("SELECT id_metodo_pago FROM metodo_pago WHERE estatus = 1 LIMIT 1")->fetchColumn();

        $this->assertNotNull($prodData);
        $idProd = $prodData['id_producto'];
        $idInsumo = $prodData['id_insumo'];
        $stockOriginal = (float)$prodData['stock_actual'];

        try {
            $this->dbBusiness->prepare("UPDATE insumo SET stock_actual = 0 WHERE id_insumo = ?")->execute([$idInsumo]);

            $datosCliente = [
                'cedula' => $this->cedulaClienteTest,
                'nombre' => 'Cliente Sin Stock',
                'telefono' => '0414-2223344',
                'direccion' => 'Barquisimeto',
                'tipo_pedido' => 'LLEVAR',
                'id_mesa' => null,
                'observacion' => 'CP2 - Rechazo por stock insuficiente'
            ];

            $carrito = [
                'total' => 25.00,
                'items' => [
                    [
                        'id_producto' => $idProd,
                        'nombre' => 'Producto Sin Stock',
                        'precio_unitario' => 25.00,
                        'cantidad' => 5,
                        'tipo_producto' => 'BEBIDA'
                    ]
                ]
            ];

            $datosPago = [
                'id_metodo_pago' => $idMetodo,
                'referencia' => 'REF-CP2-002'
            ];

            $res = $this->pedidoModel->Transaccion([
                'peticion' => 'crear_pos',
                'datosCliente' => $datosCliente,
                'carrito' => $carrito,
                'datosPago' => $datosPago
            ]);

            $this->assertFalse($res['success'], 'El sistema no debe permitir registrar un pedido si hay stock insuficiente');
            $this->assertStringContainsStringIgnoringCase('Stock insuficiente', $res['message']);

            $stmtCheck = $this->dbBusiness->prepare("SELECT COUNT(*) FROM pedido WHERE cedula_cliente = ?");
            $stmtCheck->execute([$this->cedulaClienteTest]);
            $this->assertEquals(0, (int)$stmtCheck->fetchColumn(), 'La transacción debió revertirse (rollBack) sin guardar el pedido');
        } finally {

            $this->dbBusiness->prepare("UPDATE insumo SET stock_actual = ? WHERE id_insumo = ?")->execute([$stockOriginal, $idInsumo]);
        }
    }

    #[Test]
    public function testCaso3_CancelarPedidoConfirmadoYRestaurarStock(): void
    {
        $prodData = $this->obtenerProductoConInsumo();
        $idMetodo = $this->dbBusiness->query("SELECT id_metodo_pago FROM metodo_pago WHERE estatus = 1 LIMIT 1")->fetchColumn();

        $this->assertNotNull($prodData);
        $idProd = $prodData['id_producto'];
        $idInsumo = $prodData['id_insumo'];
        $stockInicial = (float)$prodData['stock_actual'];

        if ($stockInicial < 10) {
            $this->dbBusiness->prepare("UPDATE insumo SET stock_actual = 50 WHERE id_insumo = ?")->execute([$idInsumo]);
            $stockInicial = 50.0;
        }

        $datosCliente = [
            'cedula' => $this->cedulaClienteTest,
            'nombre' => 'Cliente Cancelacion',
            'telefono' => '0414-3334455',
            'direccion' => 'Barquisimeto',
            'tipo_pedido' => 'LLEVAR',
            'id_mesa' => null,
            'observacion' => 'CP3 - Confirmar y cancelar restaurando stock'
        ];

        $carrito = [
            'total' => 30.00,
            'items' => [
                [
                    'id_producto' => $idProd,
                    'nombre' => 'Producto Cocina CP3',
                    'precio_unitario' => 30.00,
                    'cantidad' => 2,
                    'tipo_producto' => 'COCINA'
                ]
            ]
        ];

        $resCrear = $this->pedidoModel->Transaccion([
            'peticion' => 'crear_pos',
            'datosCliente' => $datosCliente,
            'carrito' => $carrito,
            'datosPago' => ['id_metodo_pago' => $idMetodo, 'referencia' => 'REF-CP3-003']
        ]);

        $this->assertTrue($resCrear['success']);
        $idPedido = $resCrear['id_pedido'];

        $resConfirmar = $this->pedidoModel->Transaccion([
            'peticion' => 'cambiar_estado',
            'id_pedido' => $idPedido,
            'estado' => 'CONFIRMADO'
        ]);
        $this->assertTrue($resConfirmar['success'], 'Debe permitir pasar de PENDIENTE a CONFIRMADO');

        $resListo = $this->pedidoModel->Transaccion([
            'peticion' => 'cambiar_estado',
            'id_pedido' => $idPedido,
            'estado' => 'LISTO'
        ]);
        $this->assertTrue($resListo['success'], 'Debe permitir pasar de CONFIRMADO a LISTO');

        $stmtStock = $this->dbBusiness->prepare("SELECT stock_actual FROM insumo WHERE id_insumo = ?");
        $stmtStock->execute([$idInsumo]);
        $stockTrasConfirmarYPreparar = (float)$stmtStock->fetchColumn();
        $this->assertLessThan($stockInicial, $stockTrasConfirmarYPreparar, 'El stock debió descontarse antes de cancelar');

        $resCancelar = $this->pedidoModel->Transaccion([
            'peticion' => 'cambiar_estado',
            'id_pedido' => $idPedido,
            'estado' => 'CANCELADO'
        ]);
        $this->assertTrue($resCancelar['success'], 'Debe permitir cancelar el pedido');

        $stmtStock->execute([$idInsumo]);
        $stockFinal = (float)$stmtStock->fetchColumn();
        $this->assertEqualsWithDelta($stockInicial, $stockFinal, 0.01, 'El stock debe restaurarse exactamente al valor inicial tras cancelar');

        $stmtPed = $this->dbBusiness->prepare("SELECT estado FROM pedido WHERE id_pedido = ?");
        $stmtPed->execute([$idPedido]);
        $this->assertEquals('CANCELADO', $stmtPed->fetchColumn());

        $stmtMovEntrada = $this->dbBusiness->prepare("SELECT COUNT(*) FROM movimiento_insumo mi JOIN detalle_pedido dp ON mi.id_detalle = dp.id_detalle WHERE dp.id_pedido = ? AND mi.tipo = 'ENTRADA'");
        $stmtMovEntrada->execute([$idPedido]);
        $this->assertGreaterThan(0, (int)$stmtMovEntrada->fetchColumn(), 'Debe registrarse un movimiento tipo ENTRADA al restaurar stock');

        $this->dbBusiness->exec("DELETE FROM movimiento_insumo WHERE id_detalle IN (SELECT id_detalle FROM detalle_pedido WHERE id_pedido = '{$idPedido}')");
        $this->dbBusiness->exec("DELETE FROM detalle_pedido WHERE id_pedido = '{$idPedido}'");
        $this->dbBusiness->exec("DELETE FROM pago WHERE id_pedido = '{$idPedido}'");
        $this->dbBusiness->exec("DELETE FROM pedido WHERE id_pedido = '{$idPedido}'");
    }
}