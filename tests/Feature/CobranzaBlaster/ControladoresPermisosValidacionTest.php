<?php

namespace Tests\Feature\CobranzaBlaster;

use App\Modules\Addons\CobranzaBlaster\Controllers\SandboxController;
use App\Modules\Addons\CobranzaBlaster\Jobs\ProbarCampanaJob;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;
use Tests\Feature\CobranzaBlaster\Apoyo\CampanasDePrueba;
use Tests\Feature\CobranzaBlaster\Apoyo\VozFalsa;

/**
 * #4181 (decisión 1 de #3926): pruebas de CampanaController, SandboxController y VoipConfiguracionController.
 * Permisos por ruta, validación y el límite de 10 contactos del Sandbox. AMI y consola son de mentira (los
 * pone prepararCampanas()), la voz también y la cola está en falso: no se origina ninguna llamada ni se
 * genera audio. Datos sintéticos, dentro de la transacción de la prueba.
 */
class ControladoresPermisosValidacionTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, CampanasDePrueba;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararCampanas();
        Queue::fake();
        $this->app->instance(\App\Modules\Addons\CobranzaBlaster\Services\CobranzaTtsService::class, new VozFalsa());
        foreach (['cobranza.view', 'cobranza.manage', 'cobranza.configure'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function como(array $permisos): self
    {
        return $this->actingAs($this->usuario($permisos));
    }

    // ── CampanaController ───────────────────────────────────────────────────

    public function test_campanas_exigen_permiso_de_ver_y_de_gestionar(): void
    {
        $this->como([])->getJson('/cobranza/campanas/data')->assertForbidden();
        $this->como([])->getJson('/cobranza/campanas/kpis')->assertForbidden();
        $this->como(['cobranza.view'])->getJson('/cobranza/campanas/data')->assertOk();
        $this->como(['cobranza.view'])->getJson('/cobranza/campanas/kpis')->assertOk()->assertJsonStructure(['campanas_activas', 'por_marcar']);

        $id = $this->campana(['estado' => 'borrador']);
        $this->como(['cobranza.view'])->postJson('/cobranza/campanas', [])->assertForbidden();
        $this->como(['cobranza.view'])->postJson("/cobranza/campanas/{$id}/activar")->assertForbidden();
        $this->como(['cobranza.view'])->postJson("/cobranza/campanas/{$id}/pausar")->assertForbidden();
        $this->como(['cobranza.view'])->deleteJson("/cobranza/campanas/{$id}")->assertForbidden();
        $this->assertSame('borrador', DB::table('cobranza_campanas')->where('id', $id)->value('estado'));
    }

    public function test_crear_campana_sin_datos_falla_la_validacion_y_no_guarda(): void
    {
        $antes = DB::table('cobranza_campanas')->count();
        $this->como(['cobranza.manage'])->postJson('/cobranza/campanas', [])->assertStatus(422);
        $this->assertSame($antes, DB::table('cobranza_campanas')->count());
    }

    // ── SandboxController ───────────────────────────────────────────────────

    public function test_sandbox_exige_permiso_de_gestionar(): void
    {
        $this->como(['cobranza.view'])->getJson('/cobranza/sandbox/contactos')->assertForbidden();
        $this->como(['cobranza.view'])->postJson('/cobranza/sandbox/contactos', ['nombre' => 'X', 'telefono' => '0000000301'])->assertForbidden();
        $this->como(['cobranza.view'])->postJson('/cobranza/sandbox/probar', ['campana_id' => 1, 'contactos' => [1]])->assertForbidden();
        $this->como(['cobranza.manage'])->getJson('/cobranza/sandbox/contactos')->assertOk();
    }

    public function test_sandbox_valida_el_contacto_de_prueba(): void
    {
        $u = ['cobranza.manage'];
        $this->como($u)->postJson('/cobranza/sandbox/contactos', [])->assertStatus(422)->assertJsonValidationErrors(['nombre', 'telefono']);
        $this->como($u)->postJson('/cobranza/sandbox/contactos', ['nombre' => 'Prueba', 'telefono' => '123'])->assertStatus(422)->assertJsonValidationErrors(['telefono']);
        $this->como($u)->postJson('/cobranza/sandbox/contactos', ['nombre' => 'Prueba', 'telefono' => '0000000301', 'numero_cliente' => 'abc'])
            ->assertStatus(422)->assertJsonValidationErrors(['numero_cliente']);
    }

    public function test_sandbox_guarda_un_contacto_valido(): void
    {
        $r = $this->como(['cobranza.manage'])->postJson('/cobranza/sandbox/contactos', ['nombre' => 'Prueba Sintética', 'telefono' => '0000000301', 'saldo' => 150]);
        $r->assertStatus(201);
        $this->assertDatabaseHas('cobranza_sandbox_contactos', ['nombre' => 'Prueba Sintética']);
    }

    public function test_sandbox_probar_limita_a_diez_contactos(): void
    {
        $this->assertSame(10, SandboxController::MAX_POR_PRUEBA);
        $campana = $this->campana();
        $u = ['cobranza.manage'];

        $this->como($u)->postJson('/cobranza/sandbox/probar', ['campana_id' => $campana, 'contactos' => range(1, 11)])
            ->assertStatus(422)->assertJsonValidationErrors(['contactos']);
        $this->como($u)->postJson('/cobranza/sandbox/probar', ['campana_id' => $campana, 'contactos' => []])
            ->assertStatus(422)->assertJsonValidationErrors(['contactos']);
        $this->como($u)->postJson('/cobranza/sandbox/probar', ['contactos' => [1]])
            ->assertStatus(422)->assertJsonValidationErrors(['campana_id']);
        Queue::assertNothingPushed();
        $this->assertSame([], $this->amiDelContenedor->marcadas);
    }

    public function test_sandbox_probar_con_campana_inexistente_o_contactos_borrados_no_llama(): void
    {
        $u = ['cobranza.manage'];
        $this->como($u)->postJson('/cobranza/sandbox/probar', ['campana_id' => 999999999, 'contactos' => [1]])->assertStatus(422);
        $this->como($u)->postJson('/cobranza/sandbox/probar', ['campana_id' => $this->campana(), 'contactos' => [999999999]])->assertStatus(422);
        Queue::assertNothingPushed();
        $this->assertSame([], $this->amiDelContenedor->marcadas);
    }

    public function test_sandbox_probar_con_contacto_valido_encola_sin_marcar(): void
    {
        $campana = $this->campana();
        $contacto = DB::table('cobranza_sandbox_contactos')->insertGetId([
            'nombre' => 'Prueba Sintética', 'telefono' => '0000000302', 'saldo' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->como(['cobranza.manage'])->postJson('/cobranza/sandbox/probar', ['campana_id' => $campana, 'contactos' => [$contacto]])
            ->assertOk()->assertJson(['ok' => true]);

        Queue::assertPushed(ProbarCampanaJob::class);
        $this->assertSame([], $this->amiDelContenedor->marcadas, 'la prueba no origina llamadas reales');
        $this->assertDatabaseHas('cobranza_llamadas', ['campana_id' => $campana, 'prueba' => 1, 'sandbox_contacto_id' => $contacto, 'estado' => 'pendiente']);
    }

    // ── VoipConfiguracionController ─────────────────────────────────────────

    public function test_config_voip_exige_permiso_de_configurar(): void
    {
        $u = ['cobranza.manage', 'cobranza.view'];
        $this->como($u)->getJson('/cobranza/voip/configuracion')->assertForbidden();
        $this->como($u)->postJson('/cobranza/voip/configuracion', ['sip_host' => '192.0.2.10'])->assertForbidden();
        $this->como($u)->postJson('/cobranza/voip/tarifa', ['tarifa_minuto' => 1])->assertForbidden();
        $this->como($u)->postJson('/cobranza/voip/linea', [])->assertForbidden();
        $this->como($u)->getJson('/cobranza/voip/test')->assertForbidden();
        $this->assertSame([], $this->amiDelContenedor->marcadas);
    }

    public function test_config_voip_no_devuelve_la_clave_y_valida_al_guardar(): void
    {
        $r = $this->como(['cobranza.configure'])->getJson('/cobranza/voip/configuracion')->assertOk();
        $this->assertSame('••••••••', $r->json('sip_secret'));
        $this->assertStringNotContainsString('clave-de-prueba', $r->getContent());

        $this->como(['cobranza.configure'])->postJson('/cobranza/voip/configuracion', [])
            ->assertStatus(422)->assertJsonValidationErrors(['sip_host']);
    }
}
