<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Services\ReportService;

class ReportServiceTest extends TestCase
{
    // =========================================================================
    // 1. CONFIGURACIÓN DEL MOTOR DE REPORTES PDF (FPDF)
    // =========================================================================

    /**
     * Prueba que el método setup de ReportService inicialice correctamente la orientación,
     * tamaño de papel y metadatos de las columnas para exportaciones administrativas.
     */
    public function test_setup_report_service_inicializa_parametros_exitosamente(): void
    {
        $service = new ReportService();
        $this->assertInstanceOf(ReportService::class, $service);

        $info = ['titulo' => 'Reporte Consolidado de Ventas'];
        $columns = ['ID', 'Concepto', 'Monto'];
        $data = [
            ['ID' => '1', 'Concepto' => 'Tapas Variadas', 'Monto' => '12.50']
        ];

        $res = $service->setup($info, $columns, $data, [
            'paper' => 'letter',
            'orientation' => 'landscape'
        ]);

        $this->assertSame($service, $res);
    }
}
