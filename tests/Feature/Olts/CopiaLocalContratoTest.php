<?php

namespace Tests\Feature\Olts;

use App\Models\User;
use App\Modules\Addons\GestionRed\Models\OltAccion;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Contrato (criterio de Irving, 16-dic): las pantallas de servicio de OLT leen SOLO la copia local
 * (olt_onus y relacionadas). Con el cliente HTTP bloqueado, las rutas de lectura de /olts/servicio/*
 * deben responder con datos de la copia y sin ninguna petición externa. Datos inventados en
 * transacción; correr SOLO por nombre de archivo (megaisp_test).
 */
class CopiaLocalContratoTest extends TestCase
{
    use DatabaseTransactions;

    private int $onuId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Cualquier petición HTTP que salga hace fallar la prueba.
        Http::fake(function ($request) {
            $this->fail('Salió una petición externa: ' . $request->method() . ' ' . $request->url());
        });

        DB::table('olt_onus')->delete();
        $olt = DB::table('olts')->insertGetId(['name' => 'OLT CONTRATO']);
        $this->onuId = DB::table('olt_onus')->insertGetId([
            'sn' => 'CONTRATO0001', 'unique_external_id' => 'ext-contrato-1', 'name' => 'Equipo contrato',
            'olt_id' => $olt, 'olt_name' => 'OLT CONTRATO', 'board' => '1', 'port' => '2', 'onu' => '1',
            'status' => 'Online', 'administrative_status' => 'Enabled', 'signal' => 'Very good',
            'odb_name' => 'CAJA CONTRATO', 'password' => null, 'last_synced_at' => '2026-01-01 10:00:00',
        ]);

        static $n = 0;
        $n++;
        Permission::firstOrCreate(['name' => 'olt_view', 'guard_name' => 'web']);
        $u = User::forceCreate(['name' => 'Prueba contrato', 'login_user' => "prueba_contrato_olt_{$n}", 'email' => "prueba_contrato_olt_{$n}@sistema.local", 'estado' => 'activo']);
        $u->givePermissionTo('olt_view');
        $this->actingAs($u);
    }

    public function test_la_ficha_de_una_onu_sale_de_la_copia_local_sin_red(): void
    {
        $r = $this->getJson("/olts/servicio/onus/{$this->onuId}/ficha")->assertOk();
        $this->assertStringContainsString('CONTRATO0001', json_encode($r->json()));

        Http::assertNothingSent();
    }

    public function test_el_estado_de_una_accion_sale_de_la_copia_local_sin_red(): void
    {
        $accion = OltAccion::create(['tipo' => 'reiniciar', 'onu_id' => $this->onuId, 'numero_serie' => 'CONTRATO0001', 'estado' => OltAccion::BLOQUEADA, 'intentos' => 0]);

        $this->getJson("/olts/servicio/acciones/{$accion->id}")->assertOk()
            ->assertJsonPath('id', $accion->id)->assertJsonPath('estado', OltAccion::BLOQUEADA);

        Http::assertNothingSent();
    }

    public function test_el_listado_y_sus_filtros_leen_solo_la_copia_local(): void
    {
        $this->postJson('/olts/servicio/onus')->assertOk()->assertJsonPath('total', 1);
        $this->postJson('/olts/servicio/onus/filtros/olt')->assertOk()->assertJsonCount(1);

        Http::assertNothingSent();
    }
}
