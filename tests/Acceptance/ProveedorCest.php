<?php

declare(strict_types=1);

namespace Tests\Acceptance;

use Tests\Support\AcceptanceTester;

/**
 * Pruebas E2E de Interfaz (UI) — Módulo de Proveedores (RF-14)
 * Captura evidencias visuales de Listar, Registrar, Modificar y Eliminar en #tablaProveedor.
 */
final class ProveedorCest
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

    private function openProveedorPage(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Proveedor');
        $I->waitForElementVisible('#tablaProveedor', 15);
        $I->wait(2);
    }

    private function uniqueLetters(int $len = 6): string
    {
        return substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, $len);
    }

    private function uniqueDocNumber(): string
    {
        return '40' . substr(str_replace('.', '', (string) microtime(true)), -7);
    }

    private function fillAndSubmitCreate(AcceptanceTester $I, string $docNum, string $nombre, string $tel, string $correo, string $dir): void
    {
        $I->click('#btnNuevoProveedor');
        $I->waitForElementVisible('#modalProveedor', 10);
        $I->wait(1);

        $I->selectOption('#tipo_doc', 'J');
        $I->fillField('#documento_legal', $docNum);
        $I->fillField('#nombre', $nombre);
        $I->selectOption('#prefijo_telefono', '0414');
        $I->fillField('#telefono', $tel);
        $I->fillField('#correo', $correo);
        $I->fillField('#direccion', $dir);

        $I->executeJS("
            $('#tipo_doc, #prefijo_telefono').trigger('change');
            $('#documento_legal, #nombre, #telefono, #correo, #direccion').trigger('keyup');
        ");
        $I->wait(1);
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

    private function deleteBySearchName(AcceptanceTester $I, string $nombre, bool $captureScreenshots = false): void
    {
        $I->executeJS("$('#tablaProveedor').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(1);
        $I->executeJS("$('#tablaProveedor tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaProveedor tbody tr:first .btn-eliminar').click();");
        $I->waitForElementVisible('#modalProveedor', 10);
        $I->wait(1);

        if ($captureScreenshots) {
            $I->makeScreenshot('leizer_ui/prov_04_modal_eliminar');
        }

        $I->click('#btnProveedorForm');
        $this->confirmSweetAlertAndCloseSuccess($I, $captureScreenshots ? 'leizer_ui/prov_04_alerta_eliminado' : null);
    }

    /**
     * CP-FUNC-PROV-01: Listar Proveedores (RF-14.2)
     */
    public function listarProveedores(AcceptanceTester $I): void
    {
        $this->openProveedorPage($I);
        $I->see('Proveedores');
        $I->seeElement('#btnNuevoProveedor');
        $I->seeElement('#tablaProveedor');
        $I->makeScreenshot('leizer_ui/prov_01_listado_general');

        $I->executeJS("$('#tablaProveedor tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/prov_01_acciones_datatable');
    }

    /**
     * CP-FUNC-PROV-02: Registrar Nuevo Proveedor (RF-14.1 / RF-14.1.1)
     */
    public function registrarProveedor(AcceptanceTester $I): void
    {
        $this->openProveedorPage($I);
        $suf = $this->uniqueLetters();
        $docNum = $this->uniqueDocNumber();
        $nombre = "Distribuidora Alfa " . ucfirst($suf);
        $tel = substr($docNum, -7);
        $correo = "ventas_" . $suf . "@distribuidora.com";
        $dir = "Av Principal Las Mercedes Edif Alfa " . ucfirst($suf);

        $this->fillAndSubmitCreate($I, $docNum, $nombre, $tel, $correo, $dir);
        $I->makeScreenshot('leizer_ui/prov_02_modal_lleno');

        $I->click('#btnProveedorForm');
        $this->confirmSweetAlertAndCloseSuccess($I, 'leizer_ui/prov_02_alerta_registrado');

        $I->executeJS("$('#tablaProveedor').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(2);
        $I->see($nombre, '#tablaProveedor');
        $I->makeScreenshot('leizer_ui/prov_02_en_datatable');

        $this->deleteBySearchName($I, $nombre, false);
    }

    /**
     * CP-FUNC-PROV-03: Modificar Proveedor Existente (RF-14.2.2)
     */
    public function modificarProveedor(AcceptanceTester $I): void
    {
        $this->openProveedorPage($I);
        $suf = $this->uniqueLetters();
        $docNum = $this->uniqueDocNumber();
        $nombre = "Distribuidora Beta " . ucfirst($suf);
        $nombreEditado = "Distribuidora Beta Editada " . ucfirst($suf);
        $tel = substr($docNum, -7);

        $this->fillAndSubmitCreate(
            $I,
            $docNum,
            $nombre,
            $tel,
            "beta_" . $suf . "@test.com",
            "Calle Comercio Local Dos " . ucfirst($suf)
        );
        $I->click('#btnProveedorForm');
        $this->confirmSweetAlertAndCloseSuccess($I);

        $I->executeJS("$('#tablaProveedor').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(1);
        $I->executeJS("$('#tablaProveedor tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaProveedor tbody tr:first .btn-editar').click();");
        $I->waitForElementVisible('#modalProveedor', 10);
        $I->wait(1);

        $I->fillField('#nombre', $nombreEditado);
        $I->fillField('#direccion', "Av Libertador Torre Empresarial " . ucfirst($suf));
        $I->executeJS("$('#nombre, #direccion').trigger('keyup');");
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/prov_03_modal_modificar');

        $I->click('#btnProveedorForm');
        $this->confirmSweetAlertAndCloseSuccess($I, 'leizer_ui/prov_03_alerta_modificado');

        $I->executeJS("$('#tablaProveedor').DataTable().search(" . json_encode($nombreEditado) . ").draw();");
        $I->wait(2);
        $I->see($nombreEditado, '#tablaProveedor');
        $I->makeScreenshot('leizer_ui/prov_03_modificado_tabla');

        $this->deleteBySearchName($I, $nombreEditado, false);
    }

    /**
     * CP-FUNC-PROV-04: Eliminar Proveedor (RF-14.2.3)
     */
    public function eliminarProveedor(AcceptanceTester $I): void
    {
        $this->openProveedorPage($I);
        $suf = $this->uniqueLetters();
        $docNum = $this->uniqueDocNumber();
        $nombre = "Distribuidora Gamma " . ucfirst($suf);
        $tel = substr($docNum, -7);

        $this->fillAndSubmitCreate(
            $I,
            $docNum,
            $nombre,
            $tel,
            "gamma_" . $suf . "@test.com",
            "Zona Industrial Norte Galpon Tres " . ucfirst($suf)
        );
        $I->click('#btnProveedorForm');
        $this->confirmSweetAlertAndCloseSuccess($I);

        $this->deleteBySearchName($I, $nombre, true);

        $I->executeJS("$('#tablaProveedor').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(2);
        $I->dontSee($nombre, '#tablaProveedor tbody');
        $I->makeScreenshot('leizer_ui/prov_04_eliminado_datatable');
    }
}
