<?php

namespace Tests\Feature\Marketing;

use App\Models\Marketing\Channel;
use App\Models\Marketing\Publication;
use App\Models\Marketing\PublicationChannel;
use App\Models\User;
use App\Modules\Addons\Marketing\Jobs\PublishPostJob;
use App\Modules\Addons\Marketing\Models\Empresa;
use App\Modules\Addons\Marketing\Support\EmpresaActiva;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Marketing — cola de publicaciones: listar, ver, reintentar y cancelar (PublishingController).
 * Datos inventados, creados por la propia prueba y deshechos por la transacción de MarketingTestCase.
 * La cola se simula con Queue::fake: ningún reintento llega a publicar en una red social.
 */
class PublicacionesColaApiTest extends MarketingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Role::findOrCreate('super-administrator', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(EmpresaActiva::class)->limpiar();
    }

    protected function tearDown(): void
    {
        app(EmpresaActiva::class)->limpiar();
        parent::tearDown();
    }

    private function usuario(): User
    {
        $u = User::factory()->create([
            'login_user' => 'mkt_cola_' . Str::lower(Str::random(8)), 'estado' => 'activo', 'is_system' => 0,
        ]);
        $u->assignRole('super-administrator');

        return $u->fresh();
    }

    private function canal(int $companyId = 1): PublicationChannel
    {
        return PublicationChannel::create([
            'company_id' => $companyId, 'platform' => 'facebook', 'channel_type' => 'page',
            'name' => 'Pagina prueba cola', 'slug' => 'cola-' . Str::lower(Str::random(12)),
            'supported_aspect_ratios' => ['1:1'], 'active' => true,
        ]);
    }

    private function publicacion(string $status, int $companyId = 1, ?PublicationChannel $canal = null): Publication
    {
        $canal ??= $this->canal($companyId);
        $via = Channel::query()->firstOrCreate(
            ['company_id' => $companyId, 'code' => 'whatsapp'],
            ['name' => 'WhatsApp Business', 'active' => true, 'config' => []]
        );

        return Publication::create([
            'company_id' => $companyId, 'channel_id' => $via->id, 'pub_channel_id' => $canal->id, 'status' => $status,
            'scheduled_at' => now(), 'caption' => 'Post de prueba cola',
            'failure_reason' => $status === 'failed' ? 'Error inventado' : null,
        ]);
    }

    private function url(string $ruta, ?int $id = null): string
    {
        return route('api.marketing.publishing.' . $ruta, $id === null ? [] : ['id' => $id]);
    }

    private function otraEmpresa(): Empresa
    {
        $s = Str::lower(Str::random(6));

        return Empresa::create(['nombre' => 'Empresa cola ' . $s, 'slug' => 'cola-' . $s, 'color_primario' => '#1F3A93', 'activo' => true]);
    }

    public function test_reintentar_desde_failed_la_deja_en_cola_y_lanza_el_job(): void
    {
        $pub = $this->publicacion('failed');

        $res = $this->actingAs($this->usuario())->postJson($this->url('publications.retry', $pub->id));

        $res->assertOk()->assertJson(['queued' => true]);
        $pub->refresh();
        $this->assertSame('queued', $pub->status);
        $this->assertNull($pub->failure_reason);
        $this->assertTrue($pub->logs()->where('event', 'retry')->exists());
        Queue::assertPushed(PublishPostJob::class);
    }

    public function test_reintentar_desde_waiting_credentials_tambien_se_acepta(): void
    {
        $pub = $this->publicacion('waiting_credentials');

        $this->actingAs($this->usuario())->postJson($this->url('publications.retry', $pub->id))
            ->assertOk()->assertJson(['queued' => true]);

        $this->assertSame('queued', $pub->fresh()->status);
    }

    public function test_reintentar_desde_otro_estado_responde_422_y_no_cambia_nada(): void
    {
        $u = $this->usuario();
        foreach (['queued', 'published', 'publishing', 'cancelled', 'scheduled'] as $estado) {
            $pub = $this->publicacion($estado);

            $this->actingAs($u)->postJson($this->url('publications.retry', $pub->id))
                ->assertStatus(422)
                ->assertJson(['error' => 'Solo se pueden reintentar publicaciones fallidas']);

            $this->assertSame($estado, $pub->fresh()->status, "{$estado}: no debe cambiar");
        }
        Queue::assertNothingPushed();
    }

    public function test_cancelar_una_pendiente_o_en_cola_la_pasa_a_cancelled(): void
    {
        $u = $this->usuario();
        foreach (['pending', 'queued', 'scheduled'] as $estado) {
            $pub = $this->publicacion($estado);

            $this->actingAs($u)->postJson($this->url('publications.cancel', $pub->id))
                ->assertOk()->assertJson(['success' => true]);

            $this->assertSame('cancelled', $pub->fresh()->status, $estado);
            $this->assertTrue($pub->logs()->where('event', 'cancelled')->exists());
        }
    }

    public function test_cancelar_una_publicada_o_en_proceso_se_rechaza_y_no_cambia(): void
    {
        $u = $this->usuario();
        foreach (['published', 'publishing'] as $estado) {
            $pub = $this->publicacion($estado);

            // Hoy el rechazo viaja con HTTP 200 y success=false (no 422).
            $this->actingAs($u)->postJson($this->url('publications.cancel', $pub->id))
                ->assertOk()
                ->assertJson(['success' => false, 'error' => 'No se puede cancelar una publicación ya en proceso']);

            $this->assertSame($estado, $pub->fresh()->status, $estado);
        }
    }

    /**
     * HALLAZGO (documentado, no corregido): cancelar solo bloquea published/publishing. Una fallida, una que espera
     * credenciales o una ya cancelada hoy se aceptan y quedan en 'cancelled'.
     */
    public function test_hallazgo_cancelar_acepta_estados_que_no_son_pendiente(): void
    {
        $u = $this->usuario();
        foreach (['failed', 'waiting_credentials', 'cancelled'] as $estado) {
            $pub = $this->publicacion($estado);

            $this->actingAs($u)->postJson($this->url('publications.cancel', $pub->id))
                ->assertOk()->assertJson(['success' => true]);

            $this->assertSame('cancelled', $pub->fresh()->status, $estado);
        }
    }

    public function test_ver_una_publicacion_devuelve_json_con_canal_y_bitacora(): void
    {
        $pub = $this->publicacion('failed');
        $pub->addLog('created', 'Creada en prueba');

        $res = $this->actingAs($this->usuario())->getJson($this->url('publications.show', $pub->id));

        $res->assertOk()->assertJsonPath('id', $pub->id)->assertJsonPath('status', 'failed')
            ->assertJsonStructure(['id', 'status', 'pub_channel' => ['id', 'platform'], 'logs']);
        $this->assertCount(1, $res->json('logs'));
    }

    public function test_listar_filtra_por_status_y_pagina(): void
    {
        $u = $this->usuario();
        $fallida = $this->publicacion('failed');
        $this->publicacion('published');

        $res = $this->actingAs($u)->getJson($this->url('publications.index') . '?status=failed');

        $res->assertOk()->assertJsonStructure(['data', 'current_page', 'per_page', 'total']);
        $ids = collect($res->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($fallida->id));
        $this->assertSame(['failed'], collect($res->json('data'))->pluck('status')->unique()->values()->all());
        $this->assertSame(30, $res->json('per_page'));
    }

    public function test_publicacion_de_otra_empresa_responde_404_en_ver_reintentar_y_cancelar(): void
    {
        $otra = $this->otraEmpresa();
        $pub = $this->publicacion('failed', $otra->id);
        $u = $this->usuario();

        $this->actingAs($u)->getJson($this->url('publications.show', $pub->id))->assertNotFound();
        $this->actingAs($u)->postJson($this->url('publications.retry', $pub->id))->assertNotFound();
        $this->actingAs($u)->postJson($this->url('publications.cancel', $pub->id))->assertNotFound();

        $this->assertSame('failed', Publication::withoutGlobalScopes()->find($pub->id)->status);
        Queue::assertNothingPushed();
    }

    public function test_id_inexistente_responde_404_json(): void
    {
        $u = $this->usuario();

        $this->actingAs($u)->getJson($this->url('publications.show', 99999999))->assertNotFound();
        $this->actingAs($u)->postJson($this->url('publications.retry', 99999999))->assertNotFound();
        $this->actingAs($u)->postJson($this->url('publications.cancel', 99999999))->assertNotFound();
    }

    public function test_sin_sesion_no_se_puede_operar_la_cola(): void
    {
        $pub = $this->publicacion('failed');

        $this->postJson($this->url('publications.retry', $pub->id))->assertUnauthorized();
        $this->postJson($this->url('publications.cancel', $pub->id))->assertUnauthorized();
        $this->assertSame('failed', $pub->fresh()->status);
    }
}
