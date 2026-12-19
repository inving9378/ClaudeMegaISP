<?php

namespace Tests\Feature\VoIP;

use App\Modules\Addons\VoIP\Models\Extension;
use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 18-dic: en la lista de Grupos de timbrado, los miembros de cada grupo se muestran de menor a mayor por
 * número, aunque el grupo tenga otro orden de timbrado. El orden de timbrado no cambia: cada miembro sigue
 * trayendo su «orden» (lo usa el diálogo de editar) y el grupo timbra igual. Números sintéticos.
 */
class GruposMiembrosPorNumeroTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', (string) config('database.connections.mysql.database'));
        Gate::before(fn () => true);
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(\App\Models\User::findOrFail($id));
    }

    /** Grupo con sus miembros en el orden de timbrado dado (numero => orden). */
    private function grupo(array $miembros): GrupoTimbrado
    {
        DB::table('voip_extensiones')->whereIn('numero', array_map('strval', array_keys($miembros)))->delete();
        $g = GrupoTimbrado::create(['nombre' => 'Prueba ' . Str::random(8), 'estrategia' => 'hunt', 'es_cola' => false,
            'ring_time' => 20, 'destino_fallback' => 'colgar', 'activo' => true]);
        foreach ($miembros as $numero => $orden) {
            $e = Extension::create(['numero' => (string) $numero, 'nombre' => "Prueba {$numero}", 'secret' => Str::random(16)]);
            $g->extensiones()->attach($e->id, ['orden' => $orden]);
        }

        return $g;
    }

    private function miembrosEnLista(GrupoTimbrado $g): array
    {
        $fila = collect($this->getJson('/voip/grupos-timbrado/data')->assertOk()->json())->firstWhere('id', $g->id);

        return collect($fila['miembros'])->map(fn ($m) => [$m['numero'], $m['orden']])->all();
    }

    public function test_la_lista_muestra_los_miembros_de_menor_a_mayor_con_su_orden_de_timbrado(): void
    {
        // Timbra primero 8810, luego 8802 y al último 990; 990 < 8802 < 8810 como números (como texto, 990 iría al final).
        $g = $this->grupo([8810 => 0, 8802 => 1, 990 => 2]);

        $this->assertSame([['990', 2], ['8802', 1], ['8810', 0]], $this->miembrosEnLista($g));
    }

    public function test_el_orden_de_timbrado_no_cambia(): void
    {
        $g = $this->grupo([8810 => 0, 8802 => 1, 990 => 2]);
        $this->miembrosEnLista($g);

        $this->assertSame(['8810', '8802', '990'], $g->fresh()->extensiones->pluck('numero')->all());
    }
}
