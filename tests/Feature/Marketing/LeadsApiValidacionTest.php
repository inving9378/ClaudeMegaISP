<?php

namespace Tests\Feature\Marketing;

use App\Models\Marketing\LeadForm;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Feature\Marketing\Fase0\Qa\Concerns\EscenarioEmpresas;

/**
 * Marketing · validación y límites de la API de leads (MarketingLeadController) y del formulario
 * público (PublicLeadFormController::submit). Datos inventados, todo dentro de la transacción de la prueba.
 *
 * Donde hoy el código acepta algo que quizá no debería (p. ej. asignar un lead a un usuario de otra
 * empresa), la prueba fija el comportamiento REAL y lo dice en su nombre/comentario; el seguimiento
 * queda como sub-item del circuito.
 */
class LeadsApiValidacionTest extends MarketingTestCase
{
    use EscenarioEmpresas;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Bus::fake();
        $this->montarEscenario();
    }

    protected function tearDown(): void
    {
        $this->contexto()->limpiar();
        parent::tearDown();
    }

    private function admin()
    {
        return $this->como($this->adminA, $this->empresaA->id);
    }

    private function formulario(array $schema = null, array $extra = []): LeadForm
    {
        $slug = Str::lower('qa-val-' . Str::random(10));
        $this->contexto()->limpiar();

        return $this->crear(LeadForm::class, array_merge([
            'company_id' => $this->empresaA->id, 'slug' => $slug, 'name' => 'Form validación',
            'fields_schema' => $schema ?? [
                ['key' => 'full_name', 'type' => 'text', 'required' => true, 'max' => 50],
                ['key' => 'email', 'type' => 'email', 'required' => false],
                ['key' => 'phone', 'type' => 'text', 'required' => false],
            ],
            'assign_to_source_id' => $this->fuente->id, 'active' => true, 'auto_scoring' => false,
            'rate_limit_per_minute' => 100, 'rate_limit_per_hour' => 1000,
        ], $extra));
    }

    private function limpiarLimites(string $slug): void
    {
        $k = 'lead_form_' . $slug . '_' . sha1('127.0.0.1');
        RateLimiter::clear($k . '_min');
        RateLimiter::clear($k . '_hr');
    }

    // ── API autenticada: store ───────────────────────────────────────────────

    public function test_store_sin_campos_obligatorios_da_422(): void
    {
        $r = $this->admin()->postJson('/api/marketing/leads', []);
        $r->assertStatus(422)->assertJsonValidationErrors(['source_id', 'full_name']);
    }

    public function test_store_con_correo_mal_formado_da_422(): void
    {
        $r = $this->admin()->postJson('/api/marketing/leads', [
            'source_id' => $this->fuente->id, 'full_name' => 'Persona Inventada', 'email' => 'no-es-correo',
        ]);
        $r->assertStatus(422)->assertJsonValidationErrors(['email']);
    }

    public function test_store_con_fuente_inexistente_o_nombre_largo_da_422(): void
    {
        $r = $this->admin()->postJson('/api/marketing/leads', [
            'source_id' => 99999999, 'full_name' => str_repeat('a', 151),
        ]);
        $r->assertStatus(422)->assertJsonValidationErrors(['source_id', 'full_name']);
    }

    public function test_store_con_telefono_de_mas_de_30_caracteres_da_422(): void
    {
        $r = $this->admin()->postJson('/api/marketing/leads', [
            'source_id' => $this->fuente->id, 'full_name' => 'Persona Inventada', 'phone' => str_repeat('5', 31),
        ]);
        $r->assertStatus(422)->assertJsonValidationErrors(['phone']);
    }

    public function test_store_valido_crea_el_lead_y_encola_scoring(): void
    {
        $r = $this->admin()->postJson('/api/marketing/leads', [
            'source_id' => $this->fuente->id, 'full_name' => 'Persona Inventada', 'email' => 'ok@qa.local',
        ]);
        $r->assertStatus(201);
        $this->assertDatabaseHas('marketing_leads', ['email' => 'ok@qa.local', 'status' => 'new']);
        Bus::assertDispatched(\App\Modules\Addons\Marketing\Jobs\ScoreLeadJob::class);
    }

    // ── API autenticada: update / assign / score ─────────────────────────────

    public function test_update_de_lead_inexistente_da_404(): void
    {
        $this->admin()->putJson('/api/marketing/leads/99999999', ['full_name' => 'X'])->assertStatus(404);
    }

    public function test_update_con_correo_mal_formado_da_422(): void
    {
        $id = $this->a['lead']->id;
        $r = $this->admin()->putJson("/api/marketing/leads/{$id}", ['email' => 'no-es-correo']);
        $r->assertStatus(422)->assertJsonValidationErrors(['email']);
    }

    public function test_assign_sin_user_id_da_422_y_con_id_no_numerico_tambien(): void
    {
        $id = $this->a['lead']->id;
        $this->admin()->postJson("/api/marketing/leads/{$id}/assign", [])->assertStatus(422)->assertJsonValidationErrors(['user_id']);
        $this->admin()->postJson("/api/marketing/leads/{$id}/assign", ['user_id' => 'abc'])->assertStatus(422);
    }

    public function test_assign_de_lead_de_otra_empresa_da_404_y_no_lo_toca(): void
    {
        $idB = $this->b['lead']->id;
        $this->admin()->postJson("/api/marketing/leads/{$idB}/assign", ['user_id' => $this->adminA->id])->assertStatus(404);
        $this->assertNull(DB::table('marketing_leads')->where('id', $idB)->value('assigned_user_id'));
    }

    public function test_assign_a_usuario_de_otra_empresa(): void
    {
        $id = $this->a['lead']->id;
        $r = $this->admin()->postJson("/api/marketing/leads/{$id}/assign", ['user_id' => $this->adminB->id]);
        $asignado = DB::table('marketing_leads')->where('id', $id)->value('assigned_user_id');
        $r->assertStatus(422)->assertJsonValidationErrors(['user_id']);
        $this->assertNotSame($this->adminB->id, (int) $asignado);
    }

    public function test_score_encola_202_y_con_lead_de_otra_empresa_da_404(): void
    {
        $this->admin()->postJson("/api/marketing/leads/{$this->a['lead']->id}/score")->assertStatus(202);
        Bus::assertDispatchedTimes(\App\Modules\Addons\Marketing\Jobs\ScoreLeadJob::class, 1);
        $this->admin()->postJson("/api/marketing/leads/{$this->b['lead']->id}/score")->assertStatus(404);
        Bus::assertDispatchedTimes(\App\Modules\Addons\Marketing\Jobs\ScoreLeadJob::class, 1);
    }

    public function test_id_no_numerico_en_la_ruta_da_404(): void
    {
        $this->admin()->postJson('/api/marketing/leads/abc/score')->assertStatus(404);
    }

    // ── Formulario público: submit ───────────────────────────────────────────

    public function test_submit_con_slug_inexistente_da_404(): void
    {
        $this->postJson('/public/marketing/lead-form/no-existe-' . Str::random(8) . '/submit', ['full_name' => 'X'])->assertStatus(404);
    }

    public function test_submit_a_formulario_inactivo_da_404(): void
    {
        $f = $this->formulario(null, ['active' => false]);
        $this->postJson("/public/marketing/lead-form/{$f->slug}/submit", ['full_name' => 'X'])->assertStatus(404);
    }

    public function test_submit_sin_campo_obligatorio_da_422_y_no_crea_lead(): void
    {
        $f = $this->formulario();
        $this->limpiarLimites($f->slug);
        $antes = DB::table('marketing_leads')->count();
        $this->postJson("/public/marketing/lead-form/{$f->slug}/submit", ['email' => 'a@qa.local'])
            ->assertStatus(422)->assertJsonPath('success', false)->assertJsonValidationErrors(['full_name'], 'errors');
        $this->assertSame($antes, DB::table('marketing_leads')->count());
    }

    public function test_submit_con_correo_mal_formado_o_texto_largo_da_422(): void
    {
        $f = $this->formulario();
        $this->limpiarLimites($f->slug);
        $this->postJson("/public/marketing/lead-form/{$f->slug}/submit", ['full_name' => 'Ok', 'email' => 'mal'])->assertStatus(422);
        $this->postJson("/public/marketing/lead-form/{$f->slug}/submit", ['full_name' => str_repeat('a', 51)])->assertStatus(422);
    }

    public function test_submit_valido_crea_un_lead_en_la_empresa_del_formulario(): void
    {
        $f = $this->formulario();
        $this->limpiarLimites($f->slug);
        $r = $this->postJson("/public/marketing/lead-form/{$f->slug}/submit", [
            'full_name' => 'Visitante Inventado', 'email' => 'visita@qa.local', 'campo_extra' => 'x',
        ]);
        $r->assertStatus(201)->assertJsonPath('success', true);
        $lead = DB::table('marketing_leads')->where('id', $r->json('lead_id'))->first();
        $this->assertSame($this->empresaA->id, (int) $lead->company_id);
        $this->assertSame($f->id, (int) $lead->lead_form_id);
        $this->assertSame(1, (int) DB::table('marketing_lead_forms')->where('id', $f->id)->value('submissions_count'));
    }

    public function test_submit_con_honeypot_o_doble_envio_no_duplica(): void
    {
        $f = $this->formulario();
        $this->limpiarLimites($f->slug);
        $datos = ['full_name' => 'Doble Envío', 'email' => 'doble@qa.local', 'website_hp' => 'robot'];
        $this->postJson("/public/marketing/lead-form/{$f->slug}/submit", $datos);
        $this->postJson("/public/marketing/lead-form/{$f->slug}/submit", $datos);
        $n = DB::table('marketing_leads')->where('email', 'doble@qa.local')->count();
        $this->assertSame(0, $n, 'con el honeypot lleno no se crea nada');
        unset($datos['website_hp']);
        $this->postJson("/public/marketing/lead-form/{$f->slug}/submit", $datos)->assertStatus(201);
        $this->postJson("/public/marketing/lead-form/{$f->slug}/submit", $datos)->assertStatus(201);
        $n = DB::table('marketing_leads')->where('email', 'doble@qa.local')->count();
        $this->assertSame(1, $n, 'el segundo envío igual no crea otro lead');
    }

    public function test_submit_rebasado_el_limite_por_minuto_da_429(): void
    {
        $f = $this->formulario(null, ['rate_limit_per_minute' => 2]);
        $this->limpiarLimites($f->slug);
        $url = "/public/marketing/lead-form/{$f->slug}/submit";
        $this->postJson($url, ['full_name' => 'Uno'])->assertStatus(201);
        $this->postJson($url, ['full_name' => 'Dos'])->assertStatus(201);
        $this->postJson($url, ['full_name' => 'Tres'])->assertStatus(429);
        $this->limpiarLimites($f->slug);
    }
}
