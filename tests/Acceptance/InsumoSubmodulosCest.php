<?php

declare(strict_types=1);

namespace Tests\Acceptance;

use Tests\Support\AcceptanceTester;

/**
 * Pruebas E2E de Interfaz (UI) — Submódulos de Insumos:
 * 1) Categorías de Insumos (RF-05.2.3 / RF-05.2.3.1 / RF-05.3.2.2.*)
 * 2) Asociar Proveedores a Insumo (#modalAsociar)
 * 3) Suministrar Insumo Individual (#modalSuministrarInsumo) y por Lote (#modalSuministrarLote)
 * 4) Movimientos de Entradas y Salidas / Kardex (#modalMovimientoInsumo y tab #movimientos)
 */
final class InsumoSubmodulosCest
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

    private function createTempInsumo(AcceptanceTester $I, string $nombre): void
    {
        $I->amOnPage('/?page=Insumo');
        $I->waitForElementVisible('#tablaInsumo', 15);
        $I->wait(2);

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
        $I->fillField('#costo_unitario', '12.50');
        $I->fillField('#stock_inicial', '10.00');
        $I->fillField('#stock_minimo', '2.00');
        $I->fillField('#stock_maximo', '250.00');
        $I->executeJS("$('#nombre, #costo_unitario, #stock_inicial, #stock_minimo, #stock_maximo').trigger('keyup').trigger('blur');");
        $I->wait(1);

        $I->click('#btnInsumoForm');
        $this->confirmSweetAlertAndCloseSuccess($I);
    }

    private function deleteTempInsumo(AcceptanceTester $I, string $nombre): void
    {
        $I->executeJS("$('#tablaInsumo').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(1);
        $I->executeJS("$('#tablaInsumo tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaInsumo tbody tr:first .btn-eliminar').click();");
        $I->waitForElementVisible('#modalInsumo', 10);
        $I->wait(1);
        $I->click('#btnInsumoForm');
        $this->confirmSweetAlertAndCloseSuccess($I);
    }

    // ------------------------------------------------------------------
    // SUBMÓDULO 1: CATEGORÍAS DE INSUMOS (CRUD COMPLETO + MODAL INTEGRADO)
    // ------------------------------------------------------------------

    /**
     * CP-FUNC-CATI-01: Listar Categorías de Insumos y Modal Integrado en Insumos (RF-05.3.2.2)
     */
    public function listarCategoriasInsumo(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=CategoriaInsumo');
        $I->waitForElementVisible('#tablaCategoria', 15);
        $I->wait(2);
        $I->seeElement('#btnNuevaCategoria');
        $I->makeScreenshot('leizer_ui/cati_01_vista_independiente');

        $I->amOnPage('/?page=Insumo');
        $I->waitForElementVisible('#btn-ModalCategorias', 15);
        $I->wait(2);
        $I->click('#btn-ModalCategorias');
        $I->waitForElementVisible('#modalCategoria', 10);
        $I->wait(2);
        $I->seeElement('#tablaCategoria');
        $I->makeScreenshot('leizer_ui/cati_01_modal_desde_insumo');
    }

    /**
     * CP-FUNC-CATI-02: Registrar Categoría de Insumo (RF-05.2.3.1 / RF-05.2.3.1.1)
     */
    public function registrarCategoriaInsumo(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=CategoriaInsumo');
        $I->waitForElementVisible('#tablaCategoria', 15);
        $I->wait(2);

        $nombre = "Categoria Alfa " . ucfirst($this->uniqueLetters());
        $I->click('#btnNuevaCategoria');
        $I->waitForElementVisible('#modal-formcategoria', 10);
        $I->wait(1);
        $I->fillField('#categoria-nombre', $nombre);
        $I->executeJS("$('#categoria-nombre').trigger('keyup');");
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/cati_02_modal_lleno');

        $I->click('#btn-CategoriaForm');
        $this->confirmSweetAlertAndCloseSuccess($I, 'leizer_ui/cati_02_alerta_registrada');

        $I->executeJS("$('#tablaCategoria').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(2);
        $I->see($nombre, '#tablaCategoria');
        $I->makeScreenshot('leizer_ui/cati_02_en_datatable');

        // Cleanup
        $I->executeJS("$('#tablaCategoria tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaCategoria tbody tr:first .btn-eliminar').click();");
        $I->waitForElementVisible('#modal-formcategoria', 10);
        $I->wait(1);
        $I->click('#btn-CategoriaForm');
        $this->confirmSweetAlertAndCloseSuccess($I);
    }

    /**
     * CP-FUNC-CATI-03: Modificar Categoría de Insumo (RF-05.3.2.2.1)
     */
    public function modificarCategoriaInsumo(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=CategoriaInsumo');
        $I->waitForElementVisible('#tablaCategoria', 15);
        $I->wait(2);

        $suf = ucfirst($this->uniqueLetters());
        $nombre = "Categoria Beta " . $suf;
        $editado = "Categoria Beta Edit " . $suf;

        $I->click('#btnNuevaCategoria');
        $I->waitForElementVisible('#modal-formcategoria', 10);
        $I->wait(1);
        $I->fillField('#categoria-nombre', $nombre);
        $I->executeJS("$('#categoria-nombre').trigger('keyup');");
        $I->wait(1);
        $I->click('#btn-CategoriaForm');
        $this->confirmSweetAlertAndCloseSuccess($I);

        $I->executeJS("$('#tablaCategoria').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(1);
        $I->executeJS("$('#tablaCategoria tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaCategoria tbody tr:first .btn-editar').click();");
        $I->waitForElementVisible('#modal-formcategoria', 10);
        $I->wait(1);

        $I->fillField('#categoria-nombre', $editado);
        $I->executeJS("$('#categoria-nombre').trigger('keyup');");
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/cati_03_modal_modificar');

        $I->click('#btn-CategoriaForm');
        $this->confirmSweetAlertAndCloseSuccess($I, 'leizer_ui/cati_03_alerta_modificada');

        $I->executeJS("$('#tablaCategoria').DataTable().search(" . json_encode($editado) . ").draw();");
        $I->wait(2);
        $I->see($editado, '#tablaCategoria');
        $I->makeScreenshot('leizer_ui/cati_03_modificada_tabla');

        // Cleanup
        $I->executeJS("$('#tablaCategoria tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaCategoria tbody tr:first .btn-eliminar').click();");
        $I->waitForElementVisible('#modal-formcategoria', 10);
        $I->wait(1);
        $I->click('#btn-CategoriaForm');
        $this->confirmSweetAlertAndCloseSuccess($I);
    }

    /**
     * CP-FUNC-CATI-04: Eliminar Categoría de Insumo (RF-05.3.2.2.2)
     */
    public function eliminarCategoriaInsumo(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=CategoriaInsumo');
        $I->waitForElementVisible('#tablaCategoria', 15);
        $I->wait(2);

        $nombre = "Categoria Gamma " . ucfirst($this->uniqueLetters());
        $I->click('#btnNuevaCategoria');
        $I->waitForElementVisible('#modal-formcategoria', 10);
        $I->wait(1);
        $I->fillField('#categoria-nombre', $nombre);
        $I->executeJS("$('#categoria-nombre').trigger('keyup');");
        $I->wait(1);
        $I->click('#btn-CategoriaForm');
        $this->confirmSweetAlertAndCloseSuccess($I);

        $I->executeJS("$('#tablaCategoria').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(1);
        $I->executeJS("$('#tablaCategoria tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaCategoria tbody tr:first .btn-eliminar').click();");
        $I->waitForElementVisible('#modal-formcategoria', 10);
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/cati_04_modal_eliminar');

        $I->click('#btn-CategoriaForm');
        $this->confirmSweetAlertAndCloseSuccess($I, 'leizer_ui/cati_04_alerta_eliminada');

        $I->executeJS("$('#tablaCategoria').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(2);
        $I->dontSee($nombre, '#tablaCategoria tbody');
        $I->makeScreenshot('leizer_ui/cati_04_eliminada_datatable');
    }

    // ------------------------------------------------------------------
    // SUBMÓDULO 2: ASOCIAR PROVEEDORES A INSUMO
    // ------------------------------------------------------------------

    /**
     * CP-FUNC-INSSUB-01: Asociar Proveedores a Insumo (#modalAsociar)
     */
    public function asociarProveedorInsumo(AcceptanceTester $I): void
    {
        $nombre = "Insumo Asoc " . ucfirst($this->uniqueLetters());
        $this->createTempInsumo($I, $nombre);
        $I->wait(2);

        $I->executeJS("$('#tablaInsumo').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->waitForText($nombre, 10, '#tablaInsumo');
        $I->executeJS("$('#tablaInsumo tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaInsumo tbody tr:first .btn-asociar').click();");
        $I->waitForElementVisible('#modalAsociar', 10);
        $I->wait(2);

        $I->seeInField('#entrada-nombreInsumo', $nombre);
        $I->makeScreenshot('leizer_ui/sub_asoc_01_modal_inicial');

        // Intentar agregar una nueva fila de proveedor disponible
        $I->click('#btn-agregarProveedor');
        $I->waitForElement('#tablaAsociar .select-proveedor option:nth-child(2)', 10);
        $hasOption = $I->executeJS("
            const s = $('#tablaAsociar .select-proveedor:last');
            if (s.length && s.find('option').length > 1) {
                s.val(s.find('option:eq(1)').val()).trigger('change');
                return true;
            }
            return false;
        ");
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/sub_asoc_02_fila_proveedor');

        if ($hasOption) {
            $I->click('#btnAsociarForm');
            $this->confirmSweetAlertAndCloseSuccess($I, 'leizer_ui/sub_asoc_03_confirmado');
        }
        $I->executeJS("if ($('#modalAsociar').is(':visible')) $('#modalAsociar').modal('hide');");
        $I->wait(1);

        $this->deleteTempInsumo($I, $nombre);
    }

    // ------------------------------------------------------------------
    // SUBMÓDULO 3: SUMINISTRAR INSUMO INDIVIDUAL Y SUMINISTRAR LOTE
    // ------------------------------------------------------------------

    /**
     * CP-FUNC-INSSUB-02: Suministrar Insumo Individual y por Lote (#modalSuministrarInsumo / #modalSuministrarLote)
     */
    public function suministrarInsumoIndividualYLote(AcceptanceTester $I): void
    {
        $nombre = "Insumo Sum " . ucfirst($this->uniqueLetters());
        $this->createTempInsumo($I, $nombre);

        // 1) Suministro Individual
        $I->executeJS("$('#tablaInsumo').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(1);
        $I->executeJS("$('#tablaInsumo tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaInsumo tbody tr:first .btn-suministrar').click();");
        $I->waitForElementVisible('#modalSuministrarInsumo', 10);
        $I->wait(2);

        $I->executeJS("
            const p = $('#suministrar-entrada');
            if (p.find('option').length > 1) p.val(p.find('option:eq(1)').val()).trigger('change');
            const u = $('#suministrar-unidad');
            let um = null;
            u.find('option').each(function(){ const v=$(this).val(); if(v && v!=='default' && !um) um=v; });
            if (um) u.val(um).trigger('change');
        ");
        $I->fillField('#suministrar-stock', '5.00');
        $I->executeJS("$('#suministrar-stock').trigger('keyup').trigger('blur');");
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/sub_sum_01_modal_individual');

        $I->click('#btnSuministrarInsumoForm');
        $this->confirmSweetAlertAndCloseSuccess($I);

        // 2) Suministro por Lote (#modalSuministrarLote)
        $I->click('#btnSuministrarLote');
        $I->waitForElementVisible('#modalSuministrarLote', 10);
        $I->wait(2);
        $I->click('#btn-agregarInsumo');
        $I->wait(2);

        $I->executeJS("
            const sIns = $('#tablaSuministrarLote .select-insumo:last');
            let targetVal = null;
            sIns.find('option').each(function(){
                if ($(this).text().indexOf(" . json_encode($nombre) . ") !== -1) targetVal = $(this).val();
            });
            if (targetVal) sIns.val(targetVal).trigger('change');
        ");
        $I->wait(2);

        $I->executeJS("
            const row = $('#tablaSuministrarLote tbody tr:last');
            const sUm = row.find('.select-unidad_medida');
            if (sUm.find('option').length > 1) sUm.val(sUm.find('option:eq(1)').val()).trigger('change');
            const sPr = row.find('.select-proveedor_lote');
            if (sPr.find('option').length > 1) sPr.val(sPr.find('option:eq(1)').val()).trigger('change');
            row.find('.input-cantidad').val('3.00').trigger('keyup').trigger('blur');
        ");
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/sub_sum_02_modal_lote');

        $I->click('#btnSuministrarLoteForm');
        $this->confirmSweetAlertAndCloseSuccess($I, 'leizer_ui/sub_sum_03_lote_confirmado');

        $I->executeJS("$('#tablaInsumo').DataTable().search(" . json_encode($nombre) . ").draw();");
        $I->wait(2);
        $I->see($nombre, '#tablaInsumo');
        $I->makeScreenshot('leizer_ui/sub_sum_04_stock_actualizado');

        $this->deleteTempInsumo($I, $nombre);
    }

    // ------------------------------------------------------------------
    // SUBMÓDULO 4: MOVIMIENTOS DE ENTRADAS Y SALIDAS (KARDEX)
    // ------------------------------------------------------------------

    /**
     * CP-FUNC-INSSUB-03: Consultar Movimientos Kardex (Modal por Insumo + Pestaña Historial Entradas y Salidas)
     */
    public function consultarMovimientosKardex(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Insumo');
        $I->waitForElementVisible('#tablaInsumo', 15);
        $I->wait(2);

        // 1) Abrir Modal Movimientos de un insumo existente
        $I->executeJS("$('#tablaInsumo tbody tr:first .dropdown-toggle').click();");
        $I->wait(1);
        $I->executeJS("$('#tablaInsumo tbody tr:first .btn-movimiento').click();");
        $I->waitForElementVisible('#modalMovimientoInsumo', 10);
        $I->wait(2);
        $I->seeElement('#tablaEntrada');
        $I->makeScreenshot('leizer_ui/sub_mov_01_modal_kardex');

        $I->executeJS("$('#modalMovimientoInsumo').modal('hide');");
        $I->wait(1);

        // 2) Cambiar al Tab Historial de Movimientos (#movimientos)
        $I->click('a[href="#movimientos"]');
        $I->waitForElementVisible('#tablaEntradas', 10);
        $I->wait(2);
        $I->click('#btnRecargarHistorial');
        $I->wait(2);
        $I->seeElement('#tablaEntradas');
        $I->seeElement('#tablaSalidas');
        $I->makeScreenshot('leizer_ui/sub_mov_02_tab_historial');
    }
}
