<?php

namespace Tests\Feature\CobranzaBlaster;

use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaCampanaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;
use Tests\Feature\CobranzaBlaster\Apoyo\CampanasDePrueba;

/**
 * La deuda de «A quién se le llama» (18-dic, pedido de Irving: «no todas las campañas son para
 * morosos»): a todos, solo a los que deben o solo a los que no deben. Con los mismos días, «deben» y
 * «no deben» se reparten a todos. Datos sintéticos dentro de la transacción de la prueba.
 */
class AudienciaDeudaTest extends TestCase
{
    use CreatesApplication, CampanasDePrueba, DatabaseTransactions;

    /** @var array{debe: int, al_dia: int, pagada: int, por_vencer: int} */
    private array $c;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararCampanas();
        Bus::fake();   // activar manda la pasada del marcador: aquí no se marca a nadie
        Permission::firstOrCreate(['name' => 'cobranza.manage', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->c = [
            'debe'       => $this->activo('0000000101'),
            'al_dia'     => $this->activo('0000000102'),
            'pagada'     => $this->activo('0000000103'),
            'por_vencer' => $this->activo('0000000104'),
        ];
        $this->factura($this->c['debe'], -5, 350);                // vencida hace 5 días, con saldo
        $this->factura($this->c['pagada'], -5, 0, 'paid');        // vencida pero pagada
        $this->factura($this->c['por_vencer'], 3, 200);           // con saldo, todavía no vence
    }

    private function activo(string $tel): int
    {
        $id = $this->cliente($tel);
        DB::table('client_main_information')->where('client_id', $id)->update(['estado' => 'Activo']);

        return $id;
    }

    private function factura(int $cliente, int $diasDesdeHoy, float $saldo, string $status = 'issued'): void
    {
        DB::table('invoices')->insert([
            'number' => 'PRUEBA-' . $cliente . '-' . $diasDesdeHoy, 'client_id' => $cliente,
            'subtotal' => 350, 'tax' => 0, 'total' => 350, 'pending_balance' => $saldo,
            'type' => 'payment', 'period' => 'prueba', 'status' => $status,
            'due_date' => now()->addDays($diasDesdeHoy)->toDateString(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Cuáles de los clientes de la prueba vienen en la lista (la base puede traer otros). */
    private function deLaPrueba(array $clientes): array
    {
        $mios = array_flip($this->c);
        $nombres = [];
        foreach ($clientes as $c) {
            if (isset($mios[$c['id']])) {
                $nombres[] = $mios[$c['id']];
            }
        }
        sort($nombres);

        return $nombres;
    }

    private function lista(array $params): array
    {
        $r = $this->actingAs($this->usuario(['cobranza.manage']))
            ->getJson('/cobranza/campanas/audiencia?' . http_build_query($params + ['estados' => ['Activo'], 'lista' => 1]))
            ->assertOk()->json();

        return ['clientes' => $this->deLaPrueba($r['clientes']), 'no_deben' => $r['filtros']['no_deben']];
    }

    public function test_todos_los_que_deben_y_los_que_no_deben(): void
    {
        $this->assertSame(['al_dia', 'debe', 'pagada', 'por_vencer'], $this->lista(['solo_deudores' => 0])['clientes']);
        $this->assertSame(['debe'], $this->lista(['solo_deudores' => 1, 'dias_vencimiento' => 1])['clientes']);

        $noDeben = $this->lista(['solo_deudores' => 0, 'no_deben' => 1, 'dias_vencimiento' => 1]);
        $this->assertSame(['al_dia', 'pagada', 'por_vencer'], $noDeben['clientes']);
        $this->assertTrue($noDeben['no_deben']);
    }

    public function test_los_dias_cuentan_igual_para_deben_y_no_deben(): void
    {
        // Vencida hace 5 días: con 10 días todavía no «debe», así que entra en «no deben».
        $this->assertSame([], $this->lista(['solo_deudores' => 1, 'dias_vencimiento' => 10])['clientes']);
        $this->assertSame(['al_dia', 'debe', 'pagada', 'por_vencer'],
            $this->lista(['solo_deudores' => 0, 'no_deben' => 1, 'dias_vencimiento' => 10])['clientes']);
    }

    public function test_con_solo_los_que_deben_no_cuenta_no_deben(): void
    {
        $r = $this->lista(['solo_deudores' => 1, 'no_deben' => 1, 'dias_vencimiento' => 1]);
        $this->assertSame(['debe'], $r['clientes']);
        $this->assertFalse($r['no_deben']);
    }

    public function test_al_guardar_no_deben_no_se_queda_con_solo_los_que_deben(): void
    {
        $u = $this->usuario(['cobranza.manage']);
        $datos = ['nombre' => 'Prueba deuda', 'tipo' => 'aviso', 'clase' => 'temporal', 'periodo' => 'dia',
            'fecha_inicio' => now()->toDateString(), 'fecha_fin' => now()->toDateString(), 'notas' => 'Aviso de prueba.'];

        $id = $this->actingAs($u)->postJson('/cobranza/campanas', $datos + [
            'solo_deudores' => false, 'audiencia' => ['estados' => ['Activo'], 'no_deben' => true],
        ])->assertCreated()->json('id');
        $this->assertTrue(CobranzaCampana::findOrFail($id)->audiencia['no_deben']);

        $id = $this->actingAs($u)->postJson('/cobranza/campanas', $datos + [
            'solo_deudores' => true, 'audiencia' => ['estados' => ['Activo'], 'no_deben' => true],
        ])->assertCreated()->json('id');
        $this->assertFalse(CobranzaCampana::findOrFail($id)->audiencia['no_deben']);
    }

    public function test_activar_con_no_deben_carga_solo_a_los_que_no_deben_y_lo_guarda(): void
    {
        $id = $this->campana(['estado' => 'borrador', 'tipo' => 'aviso', 'periodo' => 'dia', 'ultima_carga' => null,
            'fecha_inicio' => now()->toDateString(), 'fecha_fin' => now()->toDateString()]);

        $this->actingAs($this->usuario(['cobranza.manage']))->postJson("/cobranza/campanas/{$id}/activar", [
            'solo_deudores' => false, 'dias_vencimiento' => 1,
            'audiencia' => ['estados' => ['Activo'], 'no_deben' => true],
            // Marcados todos: el que debe no entra aunque venga marcado.
            'clientes' => array_values($this->c), 'quitados' => [],
        ])->assertOk();

        $cargados = DB::table('cobranza_llamadas')->where('campana_id', $id)->pluck('client_id')->map(fn ($x) => ['id' => (int) $x])->all();
        $this->assertSame(['al_dia', 'pagada', 'por_vencer'], $this->deLaPrueba($cargados));
        $this->assertTrue(CobranzaCampana::findOrFail($id)->audiencia['no_deben']);
    }

    public function test_la_carga_de_cada_dia_sigue_con_no_deben(): void
    {
        $id = $this->campana([
            'estado' => 'activa', 'tipo' => 'aviso', 'periodo' => 'diario', 'fecha_inicio' => now()->subDay()->toDateString(),
            'ultima_carga' => now()->subDay()->toDateString(), 'dias_vencimiento' => 1,
            'audiencia' => json_encode(['estados' => ['Activo'], 'zona' => null, 'caja' => null, 'no_deben' => true]),
        ]);

        $this->assertNotNull(app(CobranzaCampanaService::class)->cargarJornada(CobranzaCampana::findOrFail($id)));

        $cargados = DB::table('cobranza_llamadas')->where('campana_id', $id)->pluck('client_id')->map(fn ($x) => ['id' => (int) $x])->all();
        $this->assertSame(['al_dia', 'pagada', 'por_vencer'], $this->deLaPrueba($cargados));
    }
}
