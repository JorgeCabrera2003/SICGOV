<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Models\System\Estadistica;

class EstadisticaTest extends TestCase
{
    // =========================================================================
    // 1. MÉTRICAS GENERALES Y ESTRUCTURA DEL DASHBOARD
    // =========================================================================

    /**
     * Prueba que el método ObtenerDatosDashboard retorne el árbol completo de métricas,
     * incluyendo KPIs, catálogos, estados de reservaciones y productos más vendidos.
     */
    public function test_obtener_datos_dashboard_retorna_estructura_completa(): void
    {
        $estadistica = new Estadistica();
        $datos = $estadistica->ObtenerDatosDashboard([]);

        $this->assertIsArray($datos);

        // 1. Claves principales de primer nivel
        $this->assertArrayHasKey('kpis', $datos);
        $this->assertArrayHasKey('catalogs', $datos);
        $this->assertArrayHasKey('reservacionesEstado', $datos);
        $this->assertArrayHasKey('reservacionesMes', $datos);
        $this->assertArrayHasKey('productosCategoria', $datos);
        $this->assertArrayHasKey('asistenciasEstado', $datos);
        $this->assertArrayHasKey('bitacoraActividad', $datos);
        $this->assertArrayHasKey('topProductos', $datos);
        $this->assertArrayHasKey('metodosPago', $datos);
        $this->assertArrayHasKey('mesasPopularidad', $datos);
        $this->assertArrayHasKey('ingredientesAlerta', $datos);

        // 2. Subestructuras de KPIs ejecutivos
        $this->assertArrayHasKey('totalReservaciones', $datos['kpis']);
        $this->assertArrayHasKey('totalClientes', $datos['kpis']);
        $this->assertArrayHasKey('totalProductos', $datos['kpis']);
        $this->assertArrayHasKey('gananciasTotales', $datos['kpis']);
        $this->assertArrayHasKey('totalPedidos', $datos['kpis']);

        // 3. Subestructuras de catálogos
        $this->assertArrayHasKey('mesas', $datos['catalogs']);
        $this->assertArrayHasKey('empleados', $datos['catalogs']);
        $this->assertArrayHasKey('categorias', $datos['catalogs']);
        $this->assertArrayHasKey('metodosPago', $datos['catalogs']);
    }

    // =========================================================================
    // 2. FILTRADO TEMPORAL Y SEGURIDAD CONTRA INYECCIONES
    // =========================================================================

    /**
     * Prueba que el cálculo de KPIs respete rangos de fechas válidos.
     */
    public function test_obtener_datos_dashboard_con_filtro_fechas_calcula_kpis(): void
    {
        $estadistica = new Estadistica();
        $filtros = [
            'fecha_desde' => '2026-01-01',
            'fecha_hasta' => '2026-12-31',
            'pedido_tipo' => 'POS'
        ];

        $datos = $estadistica->ObtenerDatosDashboard($filtros);

        $this->assertIsArray($datos);
        $this->assertArrayHasKey('kpis', $datos);
        $this->assertArrayHasKey('gananciasTotales', $datos['kpis']);
        $this->assertArrayHasKey('totalPedidos', $datos['kpis']);
    }

    /**
     * Prueba que ante parámetros anómalos o fechas invertidas no se produzcan excepciones no controladas.
     */
    public function test_obtener_datos_dashboard_con_filtros_incompatibles_retorna_estructura_segura(): void
    {
        $estadistica = new Estadistica();
        $filtros = [
            'fecha_desde' => '2030-01-01',
            'fecha_hasta' => '2020-01-01',
            'bitacora_modulo' => "MODULO_FANTASMA' OR 1=1--"
        ];

        $datos = $estadistica->ObtenerDatosDashboard($filtros);

        $this->assertIsArray($datos);
        $this->assertArrayHasKey('kpis', $datos);
        $this->assertArrayHasKey('topProductos', $datos);
    }
}
