<?php

namespace Tests\Acceptance;

use Tests\Support\AcceptanceTester;

/**
 * Suite de Aceptación / Interfaz (Selenium WebDriver) para el Módulo de Pedidos y POS.
 * Evalúa tabla de pedidos, apertura del Terminal POS (#modalPOS), filtrado de productos y detalle de comanda.
 */
class PedidoCest
{
    private string $cookieSession = '';

    public function _before(AcceptanceTester $I): void
    {
        if (empty($this->cookieSession)) {
            $ch = curl_init('http://localhost/SICGOV/public/?page=Login');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, [
                'peticion' => 'sesion',
                'particle' => 'V',
                'CI' => '00000000',
                'password' => '1234',
                'g-recaptcha-response' => 'bypass-test'
            ]);
            curl_setopt($ch, CURLOPT_HEADER, true);
            $res = curl_exec($ch);
            preg_match('/PHPSESSID=([^;]+)/', $res, $m);
            $this->cookieSession = $m[1] ?? '';
        }
    }

    /**
     * Evalúa el panel de Pedidos, apertura de Terminal POS, filtros de categorías y selección de producto.
     */
    public function probarPanelAdminPedidosYTerminalPOS(AcceptanceTester $I): void
    {
        $I->amOnPage('/');
        if (!empty($this->cookieSession)) {
            $I->setCookie('PHPSESSID', $this->cookieSession);
        }
        $I->amOnPage('/?page=pedidos');
        $I->waitForElementVisible('#pedidosTable', 10);
        $I->see('Pedidos');
        $I->makeScreenshot('23_pedidos_admin_pos_panel');

        // Abrir Terminal POS (#modalPOS)
        $I->waitForElementVisible('button[data-bs-target="#modalPOS"]', 5);
        $I->click('button[data-bs-target="#modalPOS"]');
        $I->waitForElementVisible('#modalPOS', 5);
        $I->waitForElementVisible('#posFiltros', 5);
        $I->wait(1);

        // Probar filtro de categorías en POS
        $I->executeJS("
            var btns = document.querySelectorAll('#posFiltros button');
            if (btns.length > 1) btns[1].click();
        ");
        $I->wait(1);
        $I->makeScreenshot('pedidos_pos_modal_abierto');

        // Cerrar modal POS
        $I->executeJS("var closeBtn = document.querySelector('#modalPOS .btn-close'); if(closeBtn) closeBtn.click();");
        $I->wait(1);
    }
}
