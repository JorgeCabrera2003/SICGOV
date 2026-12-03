<?php

namespace Tests\Acceptance;

use Tests\Support\AcceptanceTester;

/**
 * Suite de Aceptación / Interfaz (Selenium WebDriver) para RF-08.3: Áreas de Mesas y RF-08: Mesas.
 */
class MesaAreaCest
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

        $I->amOnPage('/');
        if (!empty($this->cookieSession)) {
            $I->setCookie('PHPSESSID', $this->cookieSession);
        }
    }

    /**
     * Ciclo CRUD completo en Áreas de Mesas (RF-08.3.1, RF-08.3.2, RF-08.3.2.1, RF-08.3.2.2)
     */
    public function probarFlujoCRUDCompletoAreas(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Areas');
        $I->waitForElementVisible('#tablaAreas', 10);
        $I->wait(1);
        $I->makeScreenshot('area_1_listar_tabla');

        $nombreArea = 'Area Test ' . date('His');
        $nombreAreaEdit = $nombreArea . ' Edit';

        // REGISTRAR (RF-08.3.1)
        $I->click('#btnNuevaArea');
        $I->waitForElementVisible('#modalArea', 5);
        $I->waitForElementVisible('#nombre', 5);
        $I->makeScreenshot('area_2_modal_abierto');

        $I->fillField('#nombre', $nombreArea);
        $I->makeScreenshot('area_3_modal_lleno');
        $I->click('#btnGuardarArea');
        $I->wait(2);
        $I->makeScreenshot('area_4_alerta_registrada');
        $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
        $I->wait(1);

        // Filtrar y verificar en DataTable (RF-08.3.2)
        $I->executeJS("
            var inp = document.querySelector('#tablaAreas_filter input, input[type=\"search\"]');
            if(inp) { inp.value = '$nombreArea'; inp.dispatchEvent(new Event('keyup', {bubbles:true})); inp.dispatchEvent(new Event('input', {bubbles:true})); }
        ");
        $I->wait(1);
        $I->see($nombreArea);
        $I->makeScreenshot('area_5_en_datatable');

        // MODIFICAR (RF-08.3.2.1)
        $I->executeJS("
            var rows = document.querySelectorAll('#tablaAreas tbody tr');
            for (var r of rows) {
                if (r.innerText.toLowerCase().includes('$nombreArea'.toLowerCase())) {
                    var btn = r.querySelector('.btn-editar');
                    if (btn) { btn.click(); break; }
                }
            }
        ");
        $I->waitForElementVisible('#modalArea', 5);
        $I->wait(1);
        $I->fillField('#nombre', $nombreAreaEdit);
        $I->makeScreenshot('area_6_modal_modificar');
        $I->click('#btnGuardarArea');
        $I->wait(2);
        $I->makeScreenshot('area_7_alerta_modificada');
        $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
        $I->wait(1);

        // ELIMINAR (RF-08.3.2.2) - Limpieza
        $I->executeJS("
            var inp = document.querySelector('#tablaAreas_filter input, input[type=\"search\"]');
            if(inp) { inp.value = '$nombreAreaEdit'; inp.dispatchEvent(new Event('keyup', {bubbles:true})); inp.dispatchEvent(new Event('input', {bubbles:true})); }
        ");
        $I->wait(1);
        $I->executeJS("
            var rows = document.querySelectorAll('#tablaAreas tbody tr');
            for (var r of rows) {
                if (r.innerText.toLowerCase().includes('$nombreAreaEdit'.toLowerCase())) {
                    var btn = r.querySelector('.btn-eliminar');
                    if (btn) { btn.click(); break; }
                }
            }
        ");
        $I->waitForElementVisible('#modalEliminarArea', 5);
        $I->makeScreenshot('area_8_modal_eliminar');
        $I->click('#btnConfirmarEliminar');
        $I->wait(2);
        $I->makeScreenshot('area_9_alerta_eliminada');
        $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
    }

    public function capturarModuloMesas(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Mesas');
        $I->waitForElementVisible('body', 5);
        $I->wait(2);
        $I->makeScreenshot('33_mesas_panel_distribucion');
    }
}
