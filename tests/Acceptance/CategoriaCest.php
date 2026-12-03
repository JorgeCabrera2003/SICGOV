<?php

namespace Tests\Acceptance;

use Tests\Support\AcceptanceTester;

/**
 * Suite de Aceptación / Interfaz (Selenium WebDriver) para RF-06: Categorías de Menú.
 * Ciclo CRUD completo: Listar (RF-06.2) -> Registrar (RF-06.1) -> Modificar (RF-06.2.1) -> Eliminar (RF-06.2.2).
 */
class CategoriaCest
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

    public function probarFlujoCRUDCompletoCategoria(AcceptanceTester $I): void
    {
        $I->amOnPage('/');
        if (!empty($this->cookieSession)) {
            $I->setCookie('PHPSESSID', $this->cookieSession);
        }

        // 1. LISTAR (RF-06.2)
        $I->amOnPage('/?page=Categoria');
        $I->waitForElementVisible('#tablaCategoria', 10);
        $I->see('Categorías');
        $I->wait(1);
        $I->makeScreenshot('cat_1_listar_tabla');

        $sufijo = substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 5);
        $nombreCat = 'Categoria Prueba ' . ucfirst($sufijo);
        $nombreCatEdit = $nombreCat . ' Editada';

        // 2. REGISTRAR (RF-06.1) - Paso 1: Modal abierto
        $I->click('#btnNuevaCategoria');
        $I->waitForElementVisible('#modalCategoria', 5);
        $I->waitForElementVisible('#nombre_categoria', 5);
        $I->makeScreenshot('cat_2_modal_abierto');

        // Paso 2: Modal lleno y envío
        $I->fillField('#nombre_categoria', $nombreCat);
        $I->makeScreenshot('cat_3_modal_lleno');
        $I->click('#btnGuardarCategoria');
        $I->wait(1);
        // Confirmar SweetAlert2 de pregunta y luego éxito
        $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
        $I->wait(2);
        $I->makeScreenshot('cat_4_alerta_registrada');
        $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
        $I->wait(1);

        // Verificar en DataTable
        $I->executeJS("
            var inp = document.querySelector('#tablaCategoria_filter input, input[type=\"search\"]');
            if(inp) { inp.value = '$nombreCat'; inp.dispatchEvent(new Event('keyup', {bubbles:true})); inp.dispatchEvent(new Event('input', {bubbles:true})); }
        ");
        $I->wait(1);
        $I->see($nombreCat);
        $I->makeScreenshot('cat_5_en_datatable');

        // 3. MODIFICAR (RF-06.2.1)
        $I->executeJS("
            var rows = document.querySelectorAll('#tablaCategoria tbody tr');
            for (var r of rows) {
                if (r.innerText.toLowerCase().includes('$nombreCat'.toLowerCase())) {
                    var toggle = r.querySelector('.dropdown-toggle');
                    if (toggle) toggle.click();
                    var links = r.querySelectorAll('a');
                    for (var a of links) { if (a.innerText.includes('Editar')) { a.click(); break; } }
                    break;
                }
            }
        ");
        $I->waitForElementVisible('#modalCategoria', 5);
        $I->wait(1);
        $I->fillField('#nombre_categoria', $nombreCatEdit);
        $I->makeScreenshot('cat_6_modal_modificar');
        $I->click('#btnGuardarCategoria');
        $I->wait(1);
        $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
        $I->wait(2);
        $I->makeScreenshot('cat_7_alerta_modificada');
        $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
        $I->wait(1);

        // 4. ELIMINAR (RF-06.2.2) - Limpieza
        $I->executeJS("
            var inp = document.querySelector('#tablaCategoria_filter input, input[type=\"search\"]');
            if(inp) { inp.value = '$nombreCatEdit'; inp.dispatchEvent(new Event('keyup', {bubbles:true})); inp.dispatchEvent(new Event('input', {bubbles:true})); }
        ");
        $I->wait(1);
        $I->executeJS("
            var rows = document.querySelectorAll('#tablaCategoria tbody tr');
            for (var r of rows) {
                if (r.innerText.toLowerCase().includes('$nombreCatEdit'.toLowerCase())) {
                    var toggle = r.querySelector('.dropdown-toggle');
                    if (toggle) toggle.click();
                    var links = r.querySelectorAll('a');
                    for (var a of links) { if (a.innerText.includes('Eliminar')) { a.click(); break; } }
                    break;
                }
            }
        ");
        $I->wait(1);
        $I->makeScreenshot('cat_8_confirmar_eliminar');
        $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
        $I->wait(2);
        $I->makeScreenshot('cat_9_alerta_eliminada');
        $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
    }
}
