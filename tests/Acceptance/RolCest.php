<?php

declare(strict_types=1);

namespace Tests\Acceptance;

use Tests\Support\AcceptanceTester;

/**
 * Pruebas E2E de Interfaz (UI) — Módulo de Roles y Permisos (/?page=Rol, RNF-11 / RNF-12)
 */
final class RolCest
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
     * CP-FUNC-ROL-01: Listar Roles y Acciones (RNF-12)
     */
    public function listarRoles(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Rol');
        $I->waitForElementVisible('#tablaRol', 15);
        $I->wait(2);
        $I->seeElement('#btnNuevoRol');
        $I->makeScreenshot('leizer_ui/rol_01_listado_general');

        $I->executeJS("$('#tablaRol tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/rol_01_acciones_datatable');
    }

    /**
     * CP-FUNC-ROL-02: Registrar Rol y Asignar Permisos en Acordeón (RNF-11 / RNF-12)
     */
    public function registrarRolPermisos(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Rol');
        $I->waitForElementVisible('#tablaRol', 15);
        $I->wait(2);

        $nombre = "Rol Prueba " . ucfirst($this->uniqueLetters());
        $I->click('#btnNuevoRol');
        $I->waitForElementVisible('#modalRol', 10);
        $I->wait(1);

        $I->fillField('#nombre', $nombre);
        $I->executeJS("
            $('#nombre').trigger('keyup');
            $('#accordionPermisos .accordion-button:first').click();
            $('#accordionPermisos .permission-checkbox:first').prop('checked', true).trigger('change');
        ");
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/rol_02_modal_permisos');

        $I->click('#btnRolForm');
        $this->confirmSweetAlertAndCloseSuccess($I, 'leizer_ui/rol_02_alerta_registrado');

        $I->executeJS("$('#tablaRol').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(2);
        $I->see($nombre, '#tablaRol');
        $I->makeScreenshot('leizer_ui/rol_02_en_datatable');

        $I->executeJS("$('#tablaRol tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaRol tbody tr:first .btn-eliminar').click();");
        $I->waitForElementVisible('#modalRol', 10);
        $I->wait(1);
        $I->click('#btnRolForm');
        $this->confirmSweetAlertAndCloseSuccess($I);
    }

    /**
     * CP-FUNC-ROL-03: Modificar Rol y Matriz de Permisos (RNF-11 / RNF-12)
     */
    public function modificarRolPermisos(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Rol');
        $I->waitForElementVisible('#tablaRol', 15);
        $I->wait(2);

        $suf = ucfirst($this->uniqueLetters());
        $nombre = "Rol Beta " . $suf;
        $editado = "Rol Editado " . $suf;

        $I->click('#btnNuevoRol');
        $I->waitForElementVisible('#modalRol', 10);
        $I->wait(1);
        $I->fillField('#nombre', $nombre);
        $I->executeJS("
            $('#nombre').trigger('keyup');
            $('#accordionPermisos .permission-checkbox:first').prop('checked', true).trigger('change');
        ");
        $I->wait(1);
        $I->click('#btnRolForm');
        $this->confirmSweetAlertAndCloseSuccess($I);

        $I->executeJS("$('#tablaRol').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(1);
        $I->executeJS("$('#tablaRol tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaRol tbody tr:first .btn-editar').click();");
        $I->waitForElementVisible('#modalRol', 10);
        $I->wait(2);

        $I->fillField('#nombre', $editado);
        $I->executeJS("
            $('#nombre').trigger('keyup');
            $('#accordionPermisos .accordion-button:first').click();
            $('#accordionPermisos .permission-checkbox:eq(1)').prop('checked', true).trigger('change');
        ");
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/rol_03_modal_modificar');

        $I->click('#btnRolForm');
        $this->confirmSweetAlertAndCloseSuccess($I, 'leizer_ui/rol_03_alerta_modificado');

        $I->executeJS("$('#tablaRol').DataTable().search(" . json_encode($editado) . ").draw();");
        $I->wait(2);
        $I->see($editado, '#tablaRol');
        $I->makeScreenshot('leizer_ui/rol_03_modificado_tabla');

        $I->executeJS("$('#tablaRol tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaRol tbody tr:first .btn-eliminar').click();");
        $I->waitForElementVisible('#modalRol', 10);
        $I->wait(1);
        $I->click('#btnRolForm');
        $this->confirmSweetAlertAndCloseSuccess($I);
    }

    /**
     * CP-FUNC-ROL-04: Eliminar Rol (RNF-12)
     */
    public function eliminarRol(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Rol');
        $I->waitForElementVisible('#tablaRol', 15);
        $I->wait(2);

        $nombre = "Rol Del " . ucfirst($this->uniqueLetters());
        $I->click('#btnNuevoRol');
        $I->waitForElementVisible('#modalRol', 10);
        $I->wait(1);
        $I->fillField('#nombre', $nombre);
        $I->executeJS("
            $('#nombre').trigger('keyup');
            $('#accordionPermisos .permission-checkbox:first').prop('checked', true).trigger('change');
        ");
        $I->wait(1);
        $I->click('#btnRolForm');
        $this->confirmSweetAlertAndCloseSuccess($I);

        $I->executeJS("$('#tablaRol').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(1);
        $I->executeJS("$('#tablaRol tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaRol tbody tr:first .btn-eliminar').click();");
        $I->waitForElementVisible('#modalRol', 10);
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/rol_04_modal_eliminar');

        $I->click('#btnRolForm');
        $this->confirmSweetAlertAndCloseSuccess($I, 'leizer_ui/rol_04_alerta_eliminado');

        $I->executeJS("$('#tablaRol').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(2);
        $I->dontSee($nombre, '#tablaRol tbody');
        $I->makeScreenshot('leizer_ui/rol_04_eliminado_datatable');
    }
}
