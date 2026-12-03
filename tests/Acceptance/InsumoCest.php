<?php

declare(strict_types=1);

namespace Tests\Acceptance;

use Tests\Support\AcceptanceTester;

/**
 * Pruebas E2E de Interfaz (UI) — Módulo Principal de Insumos (RF-05)
 * Captura evidencias visuales de Listar, Registrar, Modificar y Eliminar en #tablaInsumo.
 */
final class InsumoCest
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

    private function openInsumoPage(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Insumo');
        $I->waitForElementVisible('#tablaInsumo', 15);
        $I->wait(2);
    }

    private function uniqueLetters(int $len = 6): string
    {
        return substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, $len);
    }

    private function fillInsumoCreateModal(AcceptanceTester $I, string $nombre, string $costo = '14.50', string $stockIni = '25.00', string $stockMin = '5.00', string $stockMax = '120.00'): void
    {
        $I->click('#btnNuevoInsumo');
        $I->waitForElementVisible('#modalInsumo', 10);
        $I->wait(2);

        $I->executeJS("
            const selCat = $('#clave_categoria');
            if (selCat.find('option').length > 1) selCat.val(selCat.find('option:eq(1)').val()).trigger('change');
            const selUm = $('#unidad_medida');
            let pickedUm = null;
            selUm.find('option').each(function(){
                const v = $(this).val();
                if (v && v !== 'default' && v !== 'MEDIAUN23220260519200547232' && !pickedUm) pickedUm = v;
            });
            if (!pickedUm && selUm.find('option').length > 1) pickedUm = selUm.find('option:eq(1)').val();
            if (pickedUm) selUm.val(pickedUm).trigger('change');
            const selProv = $('#id_proveedor');
            if (selProv.find('option').length > 1) selProv.val(selProv.find('option:eq(1)').val()).trigger('change');
        ");
        $I->wait(1);

        $I->fillField('#nombre', $nombre);
        $I->fillField('#costo_unitario', $costo);
        $I->fillField('#stock_inicial', $stockIni);
        $I->fillField('#stock_minimo', $stockMin);
        $I->fillField('#stock_maximo', $stockMax);

        $I->executeJS("
            $('#nombre, #costo_unitario, #stock_inicial, #stock_minimo, #stock_maximo').trigger('keyup').trigger('blur');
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

    private function deleteInsumoByName(AcceptanceTester $I, string $nombre, bool $captureScreenshots = false): void
    {
        $I->executeJS("$('#tablaInsumo').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(1);
        $I->executeJS("$('#tablaInsumo tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaInsumo tbody tr:first .btn-eliminar').click();");
        $I->waitForElementVisible('#modalInsumo', 10);
        $I->wait(1);

        if ($captureScreenshots) {
            $I->makeScreenshot('leizer_ui/ins_04_modal_eliminar');
        }

        $I->click('#btnInsumoForm');
        $this->confirmSweetAlertAndCloseSuccess($I, $captureScreenshots ? 'leizer_ui/ins_04_alerta_eliminado' : null);
    }

    /**
     * CP-FUNC-INS-01: Listar Insumos en Inventario (RF-05.2)
     */
    public function listarInsumos(AcceptanceTester $I): void
    {
        $this->openInsumoPage($I);
        $I->seeElement('#btnNuevoInsumo');
        $I->seeElement('#btn-ModalCategorias');
        $I->seeElement('#btnSuministrarLote');
        $I->seeElement('#tablaInsumo');
        $I->makeScreenshot('leizer_ui/ins_01_listado_inventario');

        $I->executeJS("$('#tablaInsumo tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/ins_01_menu_acciones');
    }

    /**
     * CP-FUNC-INS-02: Registrar Nuevo Insumo (RF-05.1 / RF-05.1.1)
     */
    public function registrarInsumo(AcceptanceTester $I): void
    {
        $this->openInsumoPage($I);
        $nombre = "Insumo Prueba " . ucfirst($this->uniqueLetters());

        $this->fillInsumoCreateModal($I, $nombre, '14.50', '25.00', '5.00', '120.00');
        $I->makeScreenshot('leizer_ui/ins_02_modal_lleno');

        $I->click('#btnInsumoForm');
        $this->confirmSweetAlertAndCloseSuccess($I, 'leizer_ui/ins_02_alerta_registrado');

        $I->executeJS("$('#tablaInsumo').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(2);
        $I->see($nombre, '#tablaInsumo');
        $I->makeScreenshot('leizer_ui/ins_02_en_datatable');

        $this->deleteInsumoByName($I, $nombre, false);
    }

    /**
     * CP-FUNC-INS-03: Modificar Insumo Existente (RF-05.2.1)
     */
    public function modificarInsumo(AcceptanceTester $I): void
    {
        $this->openInsumoPage($I);
        $suf = ucfirst($this->uniqueLetters());
        $nombre = "Insumo Mod " . $suf;
        $nombreEditado = "Insumo Editado " . $suf;

        $this->fillInsumoCreateModal($I, $nombre, '10.00', '20.00', '4.00', '90.00');
        $I->click('#btnInsumoForm');
        $this->confirmSweetAlertAndCloseSuccess($I);

        $I->executeJS("$('#tablaInsumo').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(1);
        $I->executeJS("$('#tablaInsumo tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaInsumo tbody tr:first .btn-editar').click();");
        $I->waitForElementVisible('#modalInsumo', 10);
        $I->wait(2);

        $I->fillField('#nombre', $nombreEditado);
        $I->fillField('#costo_unitario', '19.75');
        $I->executeJS("$('#nombre, #costo_unitario').trigger('keyup').trigger('blur');");
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/ins_03_modal_modificar');

        $I->click('#btnInsumoForm');
        $this->confirmSweetAlertAndCloseSuccess($I, 'leizer_ui/ins_03_alerta_modificado');

        $I->executeJS("$('#tablaInsumo').DataTable().search(" . json_encode($nombreEditado) . ").draw();");
        $I->wait(2);
        $I->see($nombreEditado, '#tablaInsumo');
        $I->makeScreenshot('leizer_ui/ins_03_modificado_tabla');

        $this->deleteInsumoByName($I, $nombreEditado, false);
    }

    /**
     * CP-FUNC-INS-04: Eliminar Insumo (RF-05.2.2)
     */
    public function eliminarInsumo(AcceptanceTester $I): void
    {
        $this->openInsumoPage($I);
        $nombre = "Insumo Del " . ucfirst($this->uniqueLetters());

        $this->fillInsumoCreateModal($I, $nombre, '11.20', '15.00', '3.00', '80.00');
        $I->click('#btnInsumoForm');
        $this->confirmSweetAlertAndCloseSuccess($I);

        $this->deleteInsumoByName($I, $nombre, true);

        $I->executeJS("$('#tablaInsumo').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(2);
        $I->dontSee($nombre, '#tablaInsumo tbody');
        $I->makeScreenshot('leizer_ui/ins_04_eliminado_datatable');
    }
}
