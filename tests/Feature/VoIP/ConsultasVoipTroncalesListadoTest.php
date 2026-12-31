<?php

namespace Tests\Feature\VoIP;

use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Addons\VoIP\Services\EstadoTroncales;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Prueba de rendimiento (#4490): el listado de troncales (`GET /voip/troncales/data`) hace las mismas
 * consultas con 1 que con 30 troncales. El estado real en Asterisk se simula (sin llamadas a la central).
 * Datos inventados; correr SOLO por nombre de archivo contra la base de pruebas.
 */
class ConsultasVoipTroncalesListadoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(EstadoTroncales::class, new class extends EstadoTroncales {
            public function __construct() {}

            public function de(iterable $troncales): array
            {
                return collect($troncales)->mapWithKeys(fn (Troncal $t) => [$t->id => ['estado' => 'prueba', 'texto' => '', 'detalle' => null, 'vence_en' => null]])->all();
            }
        });

        Gate::before(fn () => true);
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(\App\Models\User::findOrFail($id));
    }

    private function sembrar(int $cuantas, GrupoTimbrado $grupo): void
    {
        for ($i = 0; $i < $cuantas; $i++) {
            Troncal::create(['nombre' => 'Proveedor prueba ' . Str::random(8), 'tipo' => 'ip', 'direccion' => 'entrante',
                'host' => 'sip.proveedor.test', 'puerto' => 5060, 'activo' => false, 'grupo_entrante_id' => $grupo->id]);
        }
    }

    private function consultasDelListado(): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $this->getJson('/voip/troncales/data');
        $log = DB::getQueryLog();
        DB::disableQueryLog();
        $r->assertOk();

        return [$r->json(), count($log), $log];
    }

    public function test_listado_de_troncales_no_crece_en_consultas_con_las_filas(): void
    {
        $grupo = GrupoTimbrado::create(['nombre' => 'Grupo prueba ' . Str::random(6), 'estrategia' => 'ringall', 'es_cola' => false,
            'ring_time' => 20, 'destino_fallback' => 'colgar', 'activo' => true]);

        $this->sembrar(1, $grupo);
        $this->consultasDelListado(); // calienta cachés
        [$una, $qUna] = $this->consultasDelListado();

        $this->sembrar(29, $grupo);
        [$todas, $qTodas, $log] = $this->consultasDelListado();

        fwrite(STDERR, "\n[#4490] consultas troncales: 1 fila = $qUna · 30 filas = $qTodas\n");

        $this->assertCount(1, $una);
        $this->assertCount(30, $todas);
        $this->assertSame($qUna, $qTodas, "Las consultas crecieron con las filas: $qUna → $qTodas\n" . implode("\n", array_column($log, 'query')));
    }
}
