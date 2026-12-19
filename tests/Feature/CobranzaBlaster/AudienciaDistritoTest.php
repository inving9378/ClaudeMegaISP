<?php

namespace Tests\Feature\CobranzaBlaster;

use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;
use Tests\Feature\CobranzaBlaster\Apoyo\CampanasDePrueba;

/**
 * El lugar de «A quién se le llama» en cascada (18-dic, pedido de Irving): distrito → zona → caja.
 * La zona se repite en cada distrito, así que «Z1» sola no dice nada. Distritos 901–903 para no
 * cruzarse con los datos que ya tenga la base de pruebas.
 */
class AudienciaDistritoTest extends TestCase
{
    use CreatesApplication, CampanasDePrueba, DatabaseTransactions;

    /** @var array<string,int> nombre → client_id */
    private array $c;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararCampanas();
        Bus::fake();   // activar manda la pasada del marcador: aquí no se marca a nadie
        Permission::firstOrCreate(['name' => 'cobranza.manage', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->c = [
            'd1z1c1' => $this->conCaja('0000000201', 'D901Z1C1:1'),
            'd1z1c2' => $this->conCaja('0000000202', 'D901Z1C2:3'),
            'd1w1c1' => $this->conCaja('0000000203', 'D901W1C1:1'),
            'd2z1c1' => $this->conCaja('0000000204', 'D902Z1C1:1'),
            'd3z1c1' => $this->conCaja('0000000205', 'D903Z1C1:2'),
        ];
    }

    private function conCaja(string $tel, string $nomenclatura): int
    {
        $id = $this->cliente($tel);
        DB::table('client_main_information')->where('client_id', $id)->update(['estado' => 'Activo']);
        DB::table('nomenclatures')->insert(['name' => $nomenclatura, 'client_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /** Cuáles de los clientes de la prueba vienen en la lista (la base puede traer otros). */
    private function deLaPrueba(array $clientes): array
    {
        $mios = array_flip($this->c);
        $nombres = [];
        foreach ($clientes as $c) {
            if (isset($mios[$c['id'] ?? $c])) {
                $nombres[] = $mios[$c['id'] ?? $c];
            }
        }
        sort($nombres);

        return $nombres;
    }

    private function audiencia(array $params)
    {
        return $this->actingAs($this->usuario(['cobranza.manage']))
            ->getJson('/cobranza/campanas/audiencia?' . http_build_query($params + ['estados' => ['Activo'], 'solo_deudores' => 0, 'lista' => 1]));
    }

    public function test_la_lista_se_filtra_por_distrito_zona_y_caja(): void
    {
        $lista = fn (array $p) => $this->deLaPrueba($this->audiencia($p)->assertOk()->json('clientes'));

        $this->assertSame(['d1w1c1', 'd1z1c1', 'd1z1c2'], $lista(['distrito' => 'D901']));
        $this->assertSame(['d1z1c1', 'd1z1c2'], $lista(['distrito' => 'D901', 'zona' => 'D901Z1']));
        $this->assertSame(['d2z1c1'], $lista(['distrito' => 'D902', 'zona' => 'D902Z1']));
        $this->assertSame(['d1z1c2'], $lista(['distrito' => 'D901', 'zona' => 'D901Z1', 'caja' => 'D901Z1C2']));
        // Una zona de otro distrito no ensancha: se queda el distrito.
        $r = $this->audiencia(['distrito' => 'D902', 'zona' => 'D901Z1'])->assertOk()->json();
        $this->assertSame(['d2z1c1'], $this->deLaPrueba($r['clientes']));
        $this->assertSame(['D902', null], [$r['filtros']['distrito'], $r['filtros']['zona']]);
    }

    public function test_los_distritos_vienen_con_cuantos_clientes_tienen(): void
    {
        $distritos = collect($this->audiencia(['distrito' => 'D902'])->assertOk()->json('distritos'))->keyBy('clave');

        // No dependen del distrito elegido.
        $this->assertSame([3, 1, 1], [$distritos['D901']['clientes'], $distritos['D902']['clientes'], $distritos['D903']['clientes']]);
        $this->assertSame(901, $distritos['D901']['distrito']);
    }

    public function test_un_distrito_mal_escrito_se_rechaza(): void
    {
        $this->audiencia(['distrito' => 'Z1'])->assertStatus(422)->assertJsonValidationErrors('distrito');
        $this->audiencia(['distrito' => 'D1Z1'])->assertStatus(422)->assertJsonValidationErrors('distrito');
    }

    public function test_al_guardar_y_activar_el_distrito_se_queda_y_manda(): void
    {
        $u = $this->usuario(['cobranza.manage']);
        $datos = ['nombre' => 'Prueba distrito', 'tipo' => 'aviso', 'clase' => 'temporal', 'periodo' => 'dia',
            'fecha_inicio' => now()->toDateString(), 'fecha_fin' => now()->toDateString(), 'notas' => 'Aviso de prueba.',
            'solo_deudores' => false];

        // La caja dice su zona y la zona su distrito.
        $id = $this->actingAs($u)->postJson('/cobranza/campanas', $datos + [
            'audiencia' => ['estados' => ['Activo'], 'caja' => 'D902Z1C1'],
        ])->assertCreated()->json('id');
        $a = CobranzaCampana::findOrFail($id)->audiencia;
        $this->assertSame(['D902', 'D902Z1', 'D902Z1C1'], [$a['distrito'], $a['zona'], $a['caja']]);

        $this->actingAs($u)->postJson('/cobranza/campanas', $datos + ['audiencia' => ['estados' => ['Activo'], 'distrito' => 'Z1']])
            ->assertStatus(422)->assertJsonValidationErrors('audiencia.distrito');

        // Activar con solo el distrito carga ese distrito, zona 1 incluida, y ninguna zona 1 de otro.
        $borrador = $this->campana(['estado' => 'borrador', 'tipo' => 'aviso', 'periodo' => 'dia', 'ultima_carga' => null,
            'fecha_inicio' => now()->toDateString(), 'fecha_fin' => now()->toDateString()]);
        $this->actingAs($u)->postJson("/cobranza/campanas/{$borrador}/activar", [
            'solo_deudores' => false, 'dias_vencimiento' => 1,
            'audiencia' => ['estados' => ['Activo'], 'distrito' => 'D901'],
            'clientes' => array_values($this->c), 'quitados' => [],
        ])->assertOk();

        $cargados = DB::table('cobranza_llamadas')->where('campana_id', $borrador)->pluck('client_id')->map(fn ($x) => ['id' => (int) $x])->all();
        $this->assertSame(['d1w1c1', 'd1z1c1', 'd1z1c2'], $this->deLaPrueba($cargados));
        $this->assertSame('D901', CobranzaCampana::findOrFail($borrador)->audiencia['distrito']);
    }
}
