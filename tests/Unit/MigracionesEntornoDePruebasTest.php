<?php

namespace Tests\Unit;

use App\Services\MigrationGuardService;
use PHPUnit\Framework\TestCase;

/**
 * Item #2553 — con --env=testing, los comandos de esquema se niegan si la base no termina en _test
 * (en los slots las DB_* del .env principal ganan sobre .env.testing y caían en dev).
 */
class MigracionesEntornoDePruebasTest extends TestCase
{
    public function test_niega_los_comandos_de_esquema_en_testing_contra_la_base_de_dev(): void
    {
        foreach (MigrationGuardService::COMANDOS_ESQUEMA as $comando) {
            $motivo = MigrationGuardService::bloqueoEntornoDePruebas($comando, 'testing', 'mysql', 'megaisp');
            $this->assertNotNull($motivo, $comando);
            $this->assertStringContainsString('#2553', $motivo);
            $this->assertStringContainsString('DB_DATABASE=megaisp_test', $motivo);
        }
    }

    public function test_sin_nombre_de_base_tambien_se_niega(): void
    {
        $this->assertNotNull(MigrationGuardService::bloqueoEntornoDePruebas('migrate:rollback', 'testing', 'mysql', null));
        $this->assertNotNull(MigrationGuardService::bloqueoEntornoDePruebas('migrate:rollback', 'testing', null, '  '));
    }

    public function test_deja_pasar_bases_de_pruebas_y_sqlite_en_memoria(): void
    {
        foreach (['megaisp_test', 'megaisp_wt2_test', 'megaisp_wt2_fresh_test', ':memory:'] as $base) {
            $this->assertNull(MigrationGuardService::bloqueoEntornoDePruebas('migrate:fresh', 'testing', 'mysql', $base), $base);
        }
    }

    public function test_no_toca_otros_entornos_ni_otros_comandos(): void
    {
        $this->assertNull(MigrationGuardService::bloqueoEntornoDePruebas('migrate', 'local', 'mysql', 'megaisp'));
        $this->assertNull(MigrationGuardService::bloqueoEntornoDePruebas('migrate:rollback', 'production', 'mysql', 'megaisp'));
        $this->assertNull(MigrationGuardService::bloqueoEntornoDePruebas('migrate:status', 'testing', 'mysql', 'megaisp'));
    }
}
