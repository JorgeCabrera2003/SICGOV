<?php

namespace Tests\Acceptance;

use Tests\Support\AcceptanceTester;

class NoticiaCest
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

    public function verificarPortalPublicoNoticias(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Noticia&type=publico');
        $I->see('Todas las Noticias');
        $I->seeElement('.news-top-bar');
        $I->seeElement('.date-now');
        $I->seeElement('a[href*="page=login"]');
        $I->makeScreenshot('not_pub_1_portal');
    }

    public function probarFlujoCRUDCompletoNoticias(AcceptanceTester $I): void
    {
        $I->amOnPage('/');
        if (!empty($this->cookieSession)) {
            $I->setCookie('PHPSESSID', $this->cookieSession);
        }

        $I->amOnPage('/?page=Noticia');
        $I->waitForElementVisible('#tablaNoticias', 10);
        $I->waitForElementVisible('#btnNuevaNoticia', 5);

        $tituloPrueba = 'Noticia Selenium E2E ' . date('His');
        $tituloEditado = $tituloPrueba . ' Editada';

        // 1. CREATE - Paso 1: Modal abierto vacío
        $I->click('#btnNuevaNoticia');
        $I->waitForElementVisible('#modalNoticia', 5);
        $I->waitForElementVisible('#titulo', 5);
        $I->wait(1);
        $I->makeScreenshot('not_reg_1_modal_abierto');

        // 1. CREATE - Paso 2: Modal lleno
        $I->fillField('#titulo', $tituloPrueba);
        $I->fillField('#subtitulo', 'Subtítulo de prueba funcional automatizada');
        $I->fillField('#contenido', 'Contenido detallado generado por la prueba Selenium WebDriver para verificar el flujo CRUD de Noticias.');
        $I->wait(1);
        $I->makeScreenshot('not_reg_2_modal_lleno');

        // 1. CREATE - Paso 3: Guardar y capturar mensaje de éxito SweetAlert2
        $I->click('#btnGuardarNoticia');
        $I->wait(2);
        $I->makeScreenshot('not_reg_3_alerta_exito');
        $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
        $I->wait(1);

        // 2. READ - Paso 4: Buscar y capturar registro en DataTable
        $I->amOnPage('/?page=Noticia');
        $I->waitForElementVisible('#tablaNoticias', 10);
        $I->wait(1);
        $I->executeJS("
            var input = document.querySelector('#tablaNoticias_filter input, input[type=\"search\"]');
            if(input) {
                input.value = '$tituloPrueba';
                input.dispatchEvent(new Event('keyup', { bubbles: true }));
                input.dispatchEvent(new Event('input', { bubbles: true }));
            }
        ");
        $I->wait(1);
        $I->see($tituloPrueba);
        $I->makeScreenshot('not_reg_4_en_datatable');

        // 3. UPDATE - Paso 1: Abrir edición con datos precargados y modificar
        $I->executeJS("
            var rows = document.querySelectorAll('#tablaNoticias tbody tr');
            for (var r of rows) {
                if (r.innerText.toLowerCase().includes('$tituloPrueba'.toLowerCase())) {
                    var toggle = r.querySelector('.dropdown-toggle');
                    if (toggle) toggle.click();
                    var editBtn = r.querySelector('.btn-editar');
                    if (editBtn) { editBtn.click(); break; }
                }
            }
        ");
        $I->waitForElementVisible('#modalNoticia', 5);
        $I->wait(1);
        $I->fillField('#titulo', $tituloEditado);
        $I->wait(1);
        $I->makeScreenshot('not_mod_1_modal_editado');

        // 3. UPDATE - Paso 2: Guardar y capturar alerta de modificación
        $I->click('#btnGuardarNoticia');
        $I->wait(2);
        $I->makeScreenshot('not_mod_2_alerta_exito');
        $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
        $I->wait(1);

        // 3. UPDATE - Paso 3: Verificar cambio en DataTable
        $I->amOnPage('/?page=Noticia');
        $I->waitForElementVisible('#tablaNoticias', 10);
        $I->wait(1);
        $I->see('Editada');
        $I->makeScreenshot('not_mod_3_en_datatable');

        // 4. DELETE - Paso 1: Clic en eliminar y capturar diálogo de confirmación
        $I->executeJS("
            var rows = document.querySelectorAll('#tablaNoticias tbody tr');
            for (var r of rows) {
                if (r.innerText.toLowerCase().includes('$tituloEditado'.toLowerCase())) {
                    var toggle = r.querySelector('.dropdown-toggle');
                    if (toggle) toggle.click();
                    var delBtn = r.querySelector('.btn-eliminar');
                    if (delBtn) { delBtn.click(); break; }
                }
            }
        ");
        $I->wait(1);
        $I->makeScreenshot('not_del_1_confirmacion_swal');
        $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
        $I->wait(2);
        $I->makeScreenshot('not_del_2_eliminada_exito');
        $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
    }
}
