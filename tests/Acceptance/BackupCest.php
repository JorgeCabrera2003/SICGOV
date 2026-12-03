<?php

declare(strict_types=1);

namespace Tests\Acceptance;

use Tests\Support\AcceptanceTester;

/**
 * Pruebas E2E de Interfaz (UI) — Módulo Centro de Respaldos / Backup (/?page=Backup&type=backups, RNF-08)
 */
final class BackupCest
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
     * CP-FUNC-BKP-01: Consultar Respaldos y Configurar Programación Cron (RNF-08)
     */
    public function consultarYProgramarRespaldos(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Backup&type=backups');
        $I->waitForElementVisible('#tabla-backups', 15);
        $I->wait(3);
        $I->see('Centro de Respaldos');
        $I->seeElement('#info-programacion');
        $I->makeScreenshot('leizer_ui/bkp_01_listado_respaldos');

        $I->click('[data-bs-target="#modalProgramacion"]');
        $I->waitForElementVisible('#modalProgramacion', 10);
        $I->wait(2);
        $I->seeElement('#cron-preview');
        $I->makeScreenshot('leizer_ui/bkp_01_modal_programacion');

        $I->click('#btn-guardar-programacion');
        $this->confirmSweetAlertAndCloseSuccess($I);
    }

    /**
     * CP-FUNC-BKP-02: Generar Respaldo SQL de BD y Eliminar Copia de Prueba (RNF-08)
     */
    public function generarYEliminarRespaldo(AcceptanceTester $I): void
    {
        $I->amOnPage('/?page=Backup&type=backups');
        $I->waitForElementVisible('#tabla-backups', 15);
        $I->wait(3);

        $beforeCount = (int) $I->executeJS("return parseInt($('#backup-count-badge').text() || '0', 10);");

        $I->click('[data-bs-target="#modalRespaldo"]');
        $I->waitForElementVisible('#modalRespaldo', 10);
        $I->wait(1);
        $I->executeJS("
            const s = $('#select-database');
            let target = null;
            s.find('option').each(function(){
                const v = $(this).val();
                if (v && (v.indexOf('usuarios') !== -1 || !target)) target = v;
            });
            if (target) s.val(target).trigger('change');
        ");
        $I->wait(1);
        $I->makeScreenshot('leizer_ui/bkp_02_modal_generar');

        $I->click('#btn-generar-respaldo');
        $I->waitForElementVisible('.swal2-popup', 20);
        $I->wait(1);
        $I->see('Respaldo generado');
        $I->makeScreenshot('leizer_ui/bkp_02_alerta_generado');

        $I->executeJS("if ($('.swal2-cancel').is(':visible')) { $('.swal2-cancel').click(); } else { $('.swal2-confirm').click(); }");
        $I->wait(3);
        $I->makeScreenshot('leizer_ui/bkp_02_tabla_con_respaldo');

        $afterCount = (int) $I->executeJS("return parseInt($('#backup-count-badge').text() || '0', 10);");
        if ($afterCount > $beforeCount) {
            $I->executeJS("$('#tabla-backups tbody tr:first .dropdown-toggle').click();");
            $I->wait(1);
            $I->executeJS("$('#tabla-backups tbody tr:first .btn-eliminar-backup').click();");
            $I->waitForElementVisible('.swal2-confirm', 10);
            $I->wait(1);
            $I->click('.swal2-confirm');
            $I->wait(2);
            $I->executeJS("if ($('.swal2-confirm').is(':visible')) $('.swal2-confirm').click();");
            $I->wait(2);
        }
    }
}
