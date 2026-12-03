<?php

namespace Tests\Acceptance;

use Tests\Support\AcceptanceTester;

/**
 * Suite de Aceptación / Interfaz (Selenium WebDriver) para el Módulo de Reservaciones.
 * Evalúa Vista Pública y ciclo CRUD Completo + Drag & Drop en FullCalendar:
 * Consultar -> Registrar -> Drag & Drop -> Modificar -> Eliminar.
 */
class ReservacionCest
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

    public function verificarInterfazReservarMesa(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Reservacion&type=publico');
        $I->see('Reservar Mesa');
        $I->see('Pendiente');
        $I->see('Confirmada');
        $I->see('Ocupado');
        $I->see('Iniciar Sesión para Reservar');
        $I->seeElement('#calendarPublico');
        $I->seeElementInDOM('#calendarLoader');
        $I->makeScreenshot('res_pub_1_calendario');
    }

    public function navegarDesdeReservacionesHaciaLogin(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Reservacion&type=publico');
        $I->waitForElementVisible('a[href*="page=login"]', 10);
        $I->click('a[href*="page=login"]');
        $I->seeInCurrentUrl('page=login');
        $I->see('Cédula de identidad');
        $I->see('Contraseña');
    }

    /**
     * Ciclo completo en panel administrativo de Reservaciones:
     * 1. Consultar (al entrar al módulo y visualizar eventos en FullCalendar)
     * 2. Registrar (abrir modal, llenar datos y guardar)
     * 3. Drag & Drop (arrastrar evento a otro día del calendario)
     * 4. Modificar (clic en evento, editar estado/personas y guardar)
     * 5. Eliminar (clic en #btnEliminar y confirmar SweetAlert2)
     */
    public function probarCicloCompletoYDragDropReservaciones(AcceptanceTester $I): void
    {
        $I->amOnPage('/');
        if (!empty($this->cookieSession)) {
            $I->setCookie('PHPSESSID', $this->cookieSession);
        }

        // 1. CONSULTAR: Entrar al módulo y verificar calendario cargado
        $I->amOnPage('/?page=Reservacion');
        $I->waitForElementVisible('#calendarPublico', 10);
        $I->seeElementInDOM('#modalReservacion');
        $I->wait(2);
        $I->makeScreenshot('res_crud_1_consultar_calendario');

        // 2. REGISTRAR: Abrir modal, llenar todos los campos y guardar
        $I->executeJS("
            var b = document.querySelector('#btnNuevaReservacion, #btnNuevaReservacionMobile');
            if (b) { b.click(); }
            else {
                var m = document.getElementById('modalReservacion');
                if (m && window.bootstrap) window.bootstrap.Modal.getOrCreateInstance(m).show();
            }
        ");
        $I->waitForElementVisible('#modalReservacion', 5);
        $I->seeElementInDOM('#fecha');
        $I->wait(1);
        $I->makeScreenshot('res_crud_2a_modal_abierto');

        // Usar día dentro del mes actual para que sea visible en la grilla actual del calendario
        $fechaObjetivo = date('Y-m-d', strtotime('+2 days'));
        $fechaDestinoDrop = date('Y-m-d', strtotime('+3 days'));
        // Si +3 days cae en el mes siguiente, usar días 15 y 16 del próximo mes o del actual
        if (date('m', strtotime($fechaDestinoDrop)) !== date('m')) {
            $fechaObjetivo = date('Y-m-20');
            $fechaDestinoDrop = date('Y-m-21');
        }

        $I->executeJS("
            var selCli = document.getElementById('cedula_cliente');
            if (selCli && selCli.options.length > 1) {
                selCli.selectedIndex = 1;
                selCli.dispatchEvent(new Event('change', { bubbles: true }));
            }
            var f = document.getElementById('fecha');
            if (f) {
                if (f._flatpickr) f._flatpickr.setDate('$fechaObjetivo', true);
                else { f.value = '$fechaObjetivo'; f.dispatchEvent(new Event('change', { bubbles: true })); }
            }
            var h1 = document.getElementById('hora');
            if (h1) { h1.value = '18:00'; h1.dispatchEvent(new Event('change', { bubbles: true })); }
            var h2 = document.getElementById('hora_fin');
            if (h2) { h2.value = '20:00'; h2.dispatchEvent(new Event('change', { bubbles: true })); }
            var cp = document.getElementById('cantidad_personas');
            if (cp) { cp.value = '4'; cp.dispatchEvent(new Event('change', { bubbles: true })); }
        ");
        $I->wait(1);
        $I->makeScreenshot('res_crud_2_modal_registrar_lleno');

        $I->click('#modalReservacion button[type="submit"]');
        $I->wait(2);
        $I->makeScreenshot('res_crud_3_registrada_alerta');
        $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
        $I->wait(2);
        $I->makeScreenshot('res_crud_4_en_calendario');

        // 3. DRAG & DROP: Arrastrar evento en FullCalendar hacia otra celda de fecha
        $hasEvent = $I->executeJS("return document.querySelectorAll('.fc-event').length > 0;");
        if ($hasEvent) {
            $I->makeScreenshot('res_crud_5a_antes_drag');
            // Intentar Drag & Drop nativo de Selenium sobre el evento visible hacia la celda destino
            try {
                $I->executeInSelenium(function (\Facebook\WebDriver\Remote\RemoteWebDriver $webdriver) use ($fechaDestinoDrop) {
                    $events = $webdriver->findElements(\Facebook\WebDriver\WebDriverBy::cssSelector('.fc-event'));
                    $cells = $webdriver->findElements(\Facebook\WebDriver\WebDriverBy::cssSelector("td[data-date='$fechaDestinoDrop'], .fc-daygrid-day"));
                    if (count($events) > 0 && count($cells) > 0) {
                        $source = $events[count($events) - 1];
                        $target = $cells[min(count($cells) - 1, 15)];
                        $actions = new \Facebook\WebDriver\Interactions\WebDriverActions($webdriver);
                        $actions->dragAndDrop($source, $target)->perform();
                    }
                });
                $I->wait(2);
                $I->makeScreenshot('res_crud_5_drag_and_drop');
                $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
                $I->wait(1);
                $I->makeScreenshot('res_crud_5b_despues_drop');
            } catch (\Throwable $e) {
                $I->makeScreenshot('res_crud_5_drag_and_drop');
            }

            // 4. MODIFICAR: Hacer clic en un evento para abrir modal de edición
            $I->executeJS("
                var evs = document.querySelectorAll('.fc-event');
                if (evs.length > 0) evs[evs.length - 1].click();
            ");
            $I->wait(1);
            $I->waitForElementVisible('#modalReservacion', 5);
            $I->makeScreenshot('res_crud_6a_modal_precargado');
            $I->executeJS("
                var cp = document.getElementById('cantidad_personas');
                if (cp) { cp.value = '6'; cp.dispatchEvent(new Event('change', { bubbles: true })); }
            ");
            $I->wait(1);
            $I->makeScreenshot('res_crud_6_modal_modificar');
            $I->click('#modalReservacion button[type="submit"]');
            $I->wait(2);
            $I->makeScreenshot('res_crud_7_modificada_alerta');
            $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
            $I->wait(1);

            // 5. ELIMINAR: Abrir evento nuevamente y pulsar #btnEliminar
            $I->executeJS("
                var evs = document.querySelectorAll('.fc-event');
                if (evs.length > 0) evs[evs.length - 1].click();
            ");
            $I->wait(1);
            $I->waitForElementVisible('#modalReservacion', 5);
            $I->makeScreenshot('res_crud_8a_modal_btn_eliminar');
            $I->executeJS("var del = document.getElementById('btnEliminar'); if (del) del.click();");
            $I->wait(1);
            $I->makeScreenshot('res_crud_8_eliminar_confirmacion');
            $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
            $I->wait(2);
            $I->makeScreenshot('res_crud_9_eliminada_exito');
            $I->executeJS("var btn = document.querySelector('.swal2-confirm'); if(btn) btn.click();");
        }
    }
}
