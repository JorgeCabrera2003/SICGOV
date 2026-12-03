<?php

declare(strict_types=1);

namespace Tests\Acceptance;

use Tests\Support\AcceptanceTester;

/**
 * Pruebas E2E de Interfaz (UI) — Módulo de Cargos (/?page=Cargo)
 */
final class CargoCest
{
    private ?string $cookieSession = null;

    public function _before(AcceptanceTester $I): void
    {
        if (!is_dir(__DIR__ . '/../_output/leizer_ui')) {
            mkdir(__DIR__ . '/../_output/leizer_ui', 0777, true);
        }

        if ($this->cookieSession === null) {
            $ch = curl_init('http://localhost/SICGOV/public/?page=Login');
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
                'peticion' => 'sesion',
                'particle' => 'V',
                'CI' => '00000000',
                'password' => '1234',
                'g-recaptcha-response' => 'bypass-test',
            ]));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HEADER, true);
            $response = curl_exec($ch);
            curl_close($ch);

            if (preg_match('/PHPSESSID=([^;]+)/', (string) $response, $matches)) {
                $this->cookieSession = $matches[1];
            }
        }

        $I->amOnPage('/');
        $I->setCookie('PHPSESSID', (string) $this->cookieSession);
        $I->resizeWindow(1366, 900);
    }

    private function uniqueLetters(int $len = 6): string
    {
        return substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, $len);
    }

    private function confirmSweetAlertAndCloseSuccess(AcceptanceTester $I, ?string $screenshotOnSuccess = null): void
    {
        $I->waitForElementVisible('.swal2-confirm', 10);
        $I->click('.swal2-confirm');
        $I->wait(2);
        if ($screenshotOnSuccess !== null) {
            $I->makeScreenshot($screenshotOnSuccess);
        }
        $I->executeJS("if ($('.swal2-confirm').is(':visible')) { $('.swal2-confirm').click(); }");
        $I->wait(1);
    }

    /**
     * CP-FUNC-CRG-01: Listar Cargos
     */
    public function listarCargos(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Cargo');
        $I->waitForElementVisible('#tablaCargo', 15);
        $I->wait(2);
        $I->seeElement('#btnNuevoCargo');
        $I->makeScreenshot('leizer_ui/crg_01_listado_general');

        $I->executeJS("$('#tablaCargo tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/crg_01_acciones_datatable');
    }

    /**
     * CP-FUNC-CRG-02: Registrar Cargo
     */
    public function registrarCargo(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Cargo');
        $I->waitForElementVisible('#tablaCargo', 15);
        $I->wait(2);

        $nombre = "Cargo Prueba " . ucfirst($this->uniqueLetters());
        $I->click('#btnNuevoCargo');
        $I->waitForElementVisible('#modal-formcargo', 10);
        $I->wait(1);
        $I->fillField('#cargo-nombre', $nombre);
        $I->executeJS("$('#cargo-nombre').trigger('keyup');");
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/crg_02_modal_lleno');

        $I->click('#btn-CargoForm');
        $this->confirmSweetAlertAndCloseSuccess($I, 'leizer_ui/crg_02_alerta_registrado');

        $I->executeJS("$('#tablaCargo').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(2);
        $I->see($nombre, '#tablaCargo');
        $I->makeScreenshot('leizer_ui/crg_02_en_datatable');

        $I->executeJS("$('#tablaCargo tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaCargo tbody tr:first .btn-eliminar').click();");
        $I->waitForElementVisible('#modal-formcargo', 10);
        $I->wait(1);
        $I->click('#btn-CargoForm');
        $this->confirmSweetAlertAndCloseSuccess($I);
    }

    /**
     * CP-FUNC-CRG-03: Modificar Cargo
     */
    public function modificarCargo(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Cargo');
        $I->waitForElementVisible('#tablaCargo', 15);
        $I->wait(2);

        $suf = ucfirst($this->uniqueLetters());
        $nombre = "Cargo Beta " . $suf;
        $editado = "Cargo Editado " . $suf;

        $I->click('#btnNuevoCargo');
        $I->waitForElementVisible('#modal-formcargo', 10);
        $I->wait(1);
        $I->fillField('#cargo-nombre', $nombre);
        $I->executeJS("$('#cargo-nombre').trigger('keyup');");
        $I->wait(1);
        $I->click('#btn-CargoForm');
        $this->confirmSweetAlertAndCloseSuccess($I);

        $I->executeJS("$('#tablaCargo').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(1);
        $I->executeJS("$('#tablaCargo tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaCargo tbody tr:first .btn-editar').click();");
        $I->waitForElementVisible('#modal-formcargo', 10);
        $I->wait(1);

        $I->fillField('#cargo-nombre', $editado);
        $I->executeJS("$('#cargo-nombre').trigger('keyup');");
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/crg_03_modal_modificar');

        $I->click('#btn-CargoForm');
        $this->confirmSweetAlertAndCloseSuccess($I, 'leizer_ui/crg_03_alerta_modificado');

        $I->executeJS("$('#tablaCargo').DataTable().search(" . json_encode($editado) . ").draw();");
        $I->wait(2);
        $I->see($editado, '#tablaCargo');
        $I->makeScreenshot('leizer_ui/crg_03_modificado_tabla');

        $I->executeJS("$('#tablaCargo tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaCargo tbody tr:first .btn-eliminar').click();");
        $I->waitForElementVisible('#modal-formcargo', 10);
        $I->wait(1);
        $I->click('#btn-CargoForm');
        $this->confirmSweetAlertAndCloseSuccess($I);
    }

    /**
     * CP-FUNC-CRG-04: Eliminar Cargo
     */
    public function eliminarCargo(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Cargo');
        $I->waitForElementVisible('#tablaCargo', 15);
        $I->wait(2);

        $nombre = "Cargo Del " . ucfirst($this->uniqueLetters());
        $I->click('#btnNuevoCargo');
        $I->waitForElementVisible('#modal-formcargo', 10);
        $I->wait(1);
        $I->fillField('#cargo-nombre', $nombre);
        $I->executeJS("$('#cargo-nombre').trigger('keyup');");
        $I->wait(1);
        $I->click('#btn-CargoForm');
        $this->confirmSweetAlertAndCloseSuccess($I);

        $I->executeJS("$('#tablaCargo').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(1);
        $I->executeJS("$('#tablaCargo tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaCargo tbody tr:first .btn-eliminar').click();");
        $I->waitForElementVisible('#modal-formcargo', 10);
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/crg_04_modal_eliminar');

        $I->click('#btn-CargoForm');
        $this->confirmSweetAlertAndCloseSuccess($I, 'leizer_ui/crg_04_alerta_eliminado');

        $I->executeJS("$('#tablaCargo').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(2);
        $I->dontSee($nombre, '#tablaCargo tbody');
        $I->makeScreenshot('leizer_ui/crg_04_eliminado_datatable');
    }
}
