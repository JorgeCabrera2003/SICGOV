<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use App\Models\Security\LoginSettings;

class LoginSettingsTest extends TestCase
{
    // =========================================================================
    // 1. CONFIGURACIÓN Y LLAVES CRIPTOGRÁFICAS DE RECAPTCHA
    // =========================================================================

    /**
     * Prueba que los métodos de LoginSettings retornen llaves válidas con prefijo '6L' según el estándar de Google reCAPTCHA.
     */
    public function test_get_recaptcha_keys_retorna_claves_con_formato_correcto(): void
    {
        $settings = new LoginSettings();

        // 1. Clave pública del sitio (site key)
        $siteKey = $settings->get_recaptcha_sitekey();
        $this->assertIsString($siteKey);
        $this->assertNotEmpty($siteKey);
        $this->assertStringStartsWith('6L', $siteKey);

        // 2. Clave secreta de validación en backend (secret key)
        $secretKey = $settings->get_recaptcha_secret();
        $this->assertIsString($secretKey);
        $this->assertNotEmpty($secretKey);
        $this->assertStringStartsWith('6L', $secretKey);
    }
}
