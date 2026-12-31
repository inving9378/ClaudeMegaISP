<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Item #4225 (seguimiento de #4027) — lectura de /mapa-red/api/naps/salud y /naps/salud-lote
 * (MR-21, NapSaludController). Solo copia local: sin ONUs en la base cada NAP inventada queda
 * en gris. Datos 100% inventados; correr por nombre de archivo contra megaisp_test.
 */
class NapSaludTest extends TestCase
{
    use DatabaseTransactions;

    private int $napA = 0;
    private int $napB = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class);
        $this->actingAs(User::query()->first() ?? User::factory()->create());

        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-4225', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $nuevo = fn (string $n) => DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'service_box', 'icon' => '', 'label' => 'name',
            'project_id' => $proyecto, 'classification' => 'network', 'coords' => '[]',
            'data' => json_encode(['name' => $n]), 'text' => $n, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->napA = $nuevo('SINT-NAP-A');
        $this->napB = $nuevo('SINT-NAP-B');

        // Un enlace activo en la NAP A con serie inventada que no existe en olt_onus.
        $puerto = DB::table('mapared_puertos')->insertGetId([
            'puertable_type' => MapaRedLayer::class, 'puertable_id' => $this->napA,
            'numero' => '1', 'rol' => 'nap_salida', 'estado' => 'ocupado', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('mapared_enlaces_servicio')->insert([
            'cliente_nombre' => 'SINT CLIENTE 4225', 'ont_serie' => 'SINT4225XX', 'puerto_nap_id' => $puerto,
            'fecha_alta' => '2030-01-01', 'estado' => 'activo', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function test_dashboard_de_nap_con_enlace_sin_lectura_de_onu(): void
    {
        $r = $this->getJson('/mapa-red/api/naps/salud?' . http_build_query([
            'puertable_type' => MapaRedLayer::class, 'puertable_id' => $this->napA,
        ]))->assertOk();

        $r->assertJsonPath('semaforo', 'gris');
        $r->assertJsonPath('total_onus', 1);
        $r->assertJsonPath('onus_sin_lectura', 1);
        $r->assertJsonPath('caida_detectada', false);
        $r->assertJsonPath('onus.0.ont_serie', 'SINT4225XX');
        $r->assertJsonPath('onus.0.con_dato', false);
    }

    public function test_dashboard_de_nap_sin_enlaces_es_gris_y_vacio(): void
    {
        $this->getJson('/mapa-red/api/naps/salud?' . http_build_query([
            'puertable_type' => MapaRedLayer::class, 'puertable_id' => $this->napB,
        ]))->assertOk()
            ->assertJsonPath('semaforo', 'gris')
            ->assertJsonPath('total_onus', 0)
            ->assertJsonPath('potencia_promedio_dbm', null);
    }

    public function test_dashboard_exige_parametros(): void
    {
        $this->getJson('/mapa-red/api/naps/salud')->assertStatus(422)
            ->assertJsonValidationErrors(['puertable_type', 'puertable_id']);
    }

    public function test_lote_devuelve_semaforo_por_nap(): void
    {
        $r = $this->getJson('/mapa-red/api/naps/salud-lote?' . http_build_query([
            'puertable_type' => MapaRedLayer::class, 'ids' => [$this->napA, $this->napB],
        ]))->assertOk();

        $r->assertJsonPath($this->napA . '.semaforo', 'gris');
        $r->assertJsonPath($this->napA . '.total_onus', 1);
        $r->assertJsonPath($this->napB . '.total_onus', 0);
        $r->assertJsonPath($this->napB . '.caida_detectada', false);
    }

    public function test_lote_exige_ids(): void
    {
        $this->getJson('/mapa-red/api/naps/salud-lote?puertable_type=x')->assertStatus(422)
            ->assertJsonValidationErrors(['ids']);
    }

    public function test_lote_solo_responde_por_get(): void
    {
        // La ruta (routes.php) está declarada solo como GET: un POST no existe para ella.
        $this->postJson('/mapa-red/api/naps/salud-lote', ['puertable_type' => MapaRedLayer::class, 'ids' => [$this->napA]])
            ->assertStatus(405);
    }
}
