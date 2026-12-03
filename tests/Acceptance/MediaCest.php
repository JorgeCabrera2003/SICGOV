<?php

namespace Tests\Acceptance;

use Tests\Support\AcceptanceTester;

/**
 * Suite de Aceptación / Interfaz (Selenium WebDriver) para el Módulo de Galería y Medios.
 * Evalúa grilla de archivos (#media-grid), filtros, buscador, modal de detalle y vinculaciones.
 */
class MediaCest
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
     * Evalúa exploración de galería, filtros por directorio/estado, búsqueda y modal de detalle/vinculaciones.
     */
    public function probarExploradorYDetalleGaleriaMedios(AcceptanceTester $I): void
    {
        $I->amOnPage('/');
        if (!empty($this->cookieSession)) {
            $I->setCookie('PHPSESSID', $this->cookieSession);
        }

        $I->amOnPage('/?page=Media');
        $I->waitForElementVisible('#media-grid', 10);
        $I->seeElement('#filter-dir');
        $I->seeElement('#filter-status');
        $I->seeElement('#search-input');
        $I->wait(1);
        $I->makeScreenshot('media_galeria_explorador');

        // Probar filtro de estado y búsqueda
        $I->selectOption('#filter-status', 'linked');
        $I->wait(1);
        $I->selectOption('#filter-status', '');
        $I->fillField('#search-input', '.');
        $I->wait(1);

        // Abrir detalle de la primera imagen si existe en grilla
        $opened = $I->executeJS("
            var card = document.querySelector('#media-grid .card, #media-grid img');
            if (card) { card.click(); return true; }
            return false;
        ");
        if ($opened) {
            $I->waitForElementVisible('#imageDetailModal', 5);
            $I->seeElement('#detail-name');
            $I->seeElement('#detail-path');
            $I->seeElement('#detail-links');
            $I->makeScreenshot('media_detalle_vinculaciones');
            $I->executeJS("var cb = document.querySelector('#imageDetailModal .btn-close'); if(cb) cb.click();");
            $I->wait(1);
        }

        // Abrir modal de subida (#uploadModal)
        $I->click('button[data-bs-target="#uploadModal"]');
        $I->waitForElementVisible('#uploadModal', 5);
        $I->seeElement('#upload-drop-zone');
        $I->makeScreenshot('media_modal_subida');
    }
}
