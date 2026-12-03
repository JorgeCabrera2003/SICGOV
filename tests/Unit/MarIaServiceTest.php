<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Services\MarIaService;

class MarIaServiceTest extends TestCase
{
    // =========================================================================
    // 1. INSTANCIACIÓN Y RESILIENCIA DEL ASISTENTE INTELIGENTE MAR-IA
    // =========================================================================

    /**
     * Prueba que el servicio de IA se instancie de forma consistente.
     */
    public function test_instanciacion_maria_service_exitosa(): void
    {
        $service = new MarIaService();
        $this->assertInstanceOf(MarIaService::class, $service);
    }

    /**
     * Prueba que ante la ausencia del microservicio de IA local se obtenga una respuesta controlada sin excepciones no capturadas.
     */
    public function test_consultar_maria_retorna_respuesta_controlada_ante_fallback(): void
    {
        $service = new MarIaService();
        $res = $service->consultar('V-12345678', 'dame el reporte de ventas del fin de semana');

        $this->assertIsArray($res);
    }
}
