<?php

namespace Tests\Feature\Embajadores;

use App\Models\Referrals\ClientReferralProfile;
use App\Models\Referrals\Referral;
use App\Models\User;
use App\Modules\Core\Clientes\Models\Client;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * #3581: el árbol cuenta 5 niveles desde el embajador consultado, no desde la raíz de la red.
 * Datos inventados. Correr SOLO por nombre de archivo (megaisp_test).
 */
class ArbolReferidosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    /** Cadena lineal de $n clientes; devuelve ids [raíz, nivel1, ...]. */
    private function cadena(int $n): array
    {
        $ids = [];
        $path = '/';
        for ($i = 0; $i < $n; $i++) {
            $c = Client::factory()->create();
            ClientReferralProfile::create([
                'client_id' => $c->id,
                'referral_code' => 'T' . str_pad((string) $c->id, 7, '0', STR_PAD_LEFT),
                'plan_type' => 'multilevel',
                'is_eligible' => true,
            ]);
            if ($i > 0) {
                $path .= $ids[$i - 1] . '/';
                Referral::create([
                    'embajador_id' => $ids[$i - 1],
                    'referred_client_id' => $c->id,
                    'chain_path' => $path,
                    'chain_depth' => $i,
                    'status' => 'active',
                ]);
            }
            $ids[] = $c->id;
        }

        return $ids;
    }

    private function arbol(int $id)
    {
        $u = User::factory()->create();
        $u->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'embajadores.view', 'guard_name' => 'web']));

        return $this->actingAs($u)->getJson("/embajadores/clientes/{$id}/tree");
    }

    private function contar(array $nodo): int
    {
        return 1 + array_sum(array_map(fn ($h) => $this->contar($h), $nodo['children']));
    }

    private function profundidad(array $nodo): int
    {
        $m = 0;
        foreach ($nodo['children'] as $h) {
            $m = max($m, 1 + $this->profundidad($h));
        }

        return $m;
    }

    public function test_un_nodo_intermedio_trae_cinco_niveles_bajo_el_no_desde_la_raiz(): void
    {
        $ids = $this->cadena(8); // niveles 0..7
        $r = $this->arbol($ids[2])->assertOk();
        $this->assertSame(5, $this->profundidad($r->json()));
        $this->assertSame(6, $this->contar($r->json()));
    }

    public function test_la_raiz_sigue_viendo_cinco_niveles(): void
    {
        $ids = $this->cadena(8);
        $r = $this->arbol($ids[0])->assertOk();
        $this->assertSame(5, $this->profundidad($r->json()));
    }

    public function test_no_aparecen_ramas_ajenas(): void
    {
        $ids = $this->cadena(5);
        $otra = $this->cadena(4);
        $r = $this->arbol($ids[2])->assertOk();
        $this->assertSame(3, $this->contar($r->json()));
        $this->assertStringNotContainsString('"id":' . $otra[1] . ',', json_encode($r->json()));
    }

    public function test_embajador_sin_referidos_trae_solo_su_nodo(): void
    {
        $ids = $this->cadena(3);
        $r = $this->arbol($ids[2])->assertOk();
        $this->assertSame(1, $this->contar($r->json()));
    }

    public function test_mismas_consultas_con_pocos_y_con_muchos_nodos(): void
    {
        $chico = $this->cadena(3);
        $this->arbol($chico[0])->assertOk(); // calienta permisos/cachés fuera de la medición
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->arbol($chico[0])->assertOk();
        $a = count(DB::getQueryLog());

        $grande = $this->cadena(12);
        DB::flushQueryLog();
        $this->arbol($grande[0])->assertOk();
        $b = count(DB::getQueryLog());

        $this->assertSame($a, $b);
    }
}
