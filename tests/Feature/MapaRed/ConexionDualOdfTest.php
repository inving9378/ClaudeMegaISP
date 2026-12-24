<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Controllers\ConnectionsController;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePortConnection as C;
use App\Modules\Addons\MapaRed\Services\ConexionDualService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Item #2840 — SFP dual a dos puertos del ODF. Datos sintéticos. */
class ConexionDualOdfTest extends TestCase
{
    use DatabaseTransactions;

    private int $capa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $now = now();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-2840', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->capa = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'junction_box', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'network', 'coords' => '[]', 'data' => '{}', 'text' => 'SINT-CAJA-2840', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function puerto(string $equipo, array $extra = []): int
    {
        $dev = DB::table('mapared_devices')->insertGetId(['name' => 'PRUEBA-2840', 'type' => $equipo, 'layer_id' => $this->capa]);

        return DB::table('mapared_devices_ports')->insertGetId(array_merge(['name' => '01', 'type' => 'sfp', 'device_id' => $dev], $extra));
    }

    public function test_dual_crea_dos_lineas_con_color_de_cada_pulido_y_ocupa_ambos_puertos(): void
    {
        $sfp = $this->puerto('switch', ['transceiver' => 'dual', 'conector_forma' => 'LC', 'pulido' => 'UPC']);
        $a = $this->puerto('odf', ['pulido' => 'APC']);
        $b = $this->puerto('odf', ['pulido' => 'UPC']);

        [$ca, $cb] = (new ConexionDualService())->conectar($this->capa, $sfp, $a, $b);

        $this->assertSame('#22c55e', $ca->color);
        $this->assertSame('#3b82f6', $cb->color);
        $this->assertSame('LC/UPC', $ca->conector_a);
        $this->assertSame('SC/APC', $ca->conector_b);
        $this->assertSame(['A', 'B'], [$ca->data['dual']['lado'], $cb->data['dual']['lado']]);
        $this->assertSame($ca->data['dual']['par'], $cb->data['dual']['par']);
        $this->assertSame(2, C::where('to_id', $a)->orWhere('to_id', $b)->count());
    }

    public function test_rechaza_puerto_simple_odf_ocupado_y_odf_repetido(): void
    {
        $svc = new ConexionDualService();
        $simple = $this->puerto('switch', ['transceiver' => 'simple']);
        $dual = $this->puerto('switch', ['transceiver' => 'dual']);
        $a = $this->puerto('odf');
        $b = $this->puerto('odf');

        foreach ([[$simple, $a, $b], [$dual, $a, $a]] as [$p, $x, $y]) {
            try {
                $svc->conectar($this->capa, $p, $x, $y);
                $this->fail('Debió rechazar');
            } catch (ValidationException) {
                $this->assertSame(0, C::where("layer_id", $this->capa)->count());
            }
        }
        $svc->conectar($this->capa, $dual, $a, $b);
        $otro = $this->puerto('switch', ['transceiver' => 'dual']);
        $c = $this->puerto('odf');
        $this->expectException(ValidationException::class);
        $svc->conectar($this->capa, $otro, $c, $a);
    }

    private function avisosDelEndpoint(string $pulidoA, string $pulidoB): array
    {
        $sfp = $this->puerto('switch', ['transceiver' => 'dual', 'conector_forma' => 'LC', 'pulido' => 'UPC']);
        $a = $this->puerto('odf', ['conector_forma' => 'LC', 'pulido' => $pulidoA]);
        $b = $this->puerto('odf', ['conector_forma' => 'LC', 'pulido' => $pulidoB]);
        $req = Request::create('/mapa-red/api/connections/dual', 'POST', [
            'layer_id' => $this->capa, 'puerto_id' => $sfp, 'odf_a_id' => $a, 'odf_b_id' => $b,
        ]);

        $r = app(ConnectionsController::class)->conectarDual($req, new ConexionDualService());

        return $r->getData(true)['avisos'];
    }

    public function test_endpoint_devuelve_avisos_cuando_un_lado_es_apc_y_el_otro_upc(): void
    {
        $avisos = $this->avisosDelEndpoint('APC', 'UPC');
        $this->assertCount(1, $avisos);
        $this->assertStringContainsString('APC con UPC', $avisos[0]);
    }

    public function test_endpoint_sin_avisos_cuando_los_pulidos_coinciden(): void
    {
        $this->assertSame([], $this->avisosDelEndpoint('UPC', 'UPC'));
    }

    private function fila(int $desde, int $hacia, array $mas = []): array
    {
        return $mas + ['layer_id' => $this->capa, 'from_type' => P::class, 'from_id' => $desde,
            'to_type' => P::class, 'to_id' => $hacia, 'from_element' => "p$desde", 'to_element' => "p$hacia"];
    }

    private function crear(array $fila): void
    {
        app(ConnectionsController::class)->store(Request::create('/mapa-red/api/connections', 'POST', $fila));
    }

    private function lote(array $filas): void
    {
        app(ConnectionsController::class)->connectionsMultiple(
            Request::create('/mapa-red/api/connections-multiple/' . $this->capa, 'POST', ['connections' => $filas]),
            $this->capa
        );
    }

    private function rechaza(callable $accion): void
    {
        try {
            $accion();
            $this->fail('Debió rechazar');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->status);
            $this->assertArrayHasKey('puerto', $e->errors());
        }
        $this->assertSame(0, C::where('layer_id', $this->capa)->count());
    }

    public function test_crear_linea_simple_a_sfp_dual_se_rechaza_aunque_mande_data_dual(): void
    {
        $dual = $this->puerto('switch', ['transceiver' => 'dual']);
        $odf = $this->puerto('odf');
        $inventado = ['data' => ['dual' => ['par' => 'x', 'lado' => 'A']]];

        $this->rechaza(fn () => $this->crear($this->fila($dual, $odf)));
        $this->rechaza(fn () => $this->crear($this->fila($odf, $dual)));
        $this->rechaza(fn () => $this->crear($this->fila($dual, $odf, $inventado)));
    }

    public function test_lote_con_una_fila_a_sfp_dual_no_guarda_ninguna(): void
    {
        $buena = $this->fila($this->puerto('switch'), $this->puerto('odf'));
        $mala = $this->fila($this->puerto('switch', ['transceiver' => 'dual']), $this->puerto('odf'));

        $this->rechaza(fn () => $this->lote([$buena, $mala]));
    }

    public function test_puerto_simple_y_organizador_en_modo_dual_siguen_conectando(): void
    {
        // El repositorio anota quién crea la línea: sin sesión depende de que exista el usuario del sistema.
        $this->actingAs(\App\Models\User::factory()->create());

        $this->crear($this->fila($this->puerto('switch', ['transceiver' => 'simple']), $this->puerto('odf')));
        $this->crear($this->fila($this->puerto('organizer', ['transceiver' => 'dual']), $this->puerto('odf')));
        $this->lote([$this->fila($this->puerto('switch'), $this->puerto('organizer', ['transceiver' => 'dual']))]);

        $this->assertSame(3, C::where('layer_id', $this->capa)->count());
    }

    private function mover(int $id, array $cambios): void
    {
        app(ConnectionsController::class)->update(Request::create('/mapa-red/api/connections/' . $id, 'PUT', $cambios), $id);
    }

    private function filaSimple(int $desde, int $hacia): C
    {
        return C::forceCreate($this->fila($desde, $hacia));
    }

    public function test_mover_linea_simple_a_sfp_dual_se_rechaza_aunque_mande_data_dual(): void
    {
        $this->actingAs(\App\Models\User::factory()->create());
        $simple = $this->puerto('switch');
        $dual = $this->puerto('switch', ['transceiver' => 'dual']);
        $linea = $this->filaSimple($simple, $this->puerto('odf'));
        $inventado = ['dual' => ['par' => 'x', 'lado' => 'A']];

        // En un solo PUT y en dos (primero data, luego mover).
        foreach ([['from_id' => $dual, 'data' => $inventado], ['data' => $inventado], ['from_id' => $dual]] as $i => $cambios) {
            try {
                $this->mover($linea->id, $cambios);
                $this->assertSame(1, $i, 'Debió rechazar');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('puerto', $e->errors());
            }
            $this->assertSame($simple, (int) $linea->refresh()->from_id);
            $this->assertNull(data_get($linea->data, 'dual'));
        }
    }

    public function test_linea_simple_antigua_en_sfp_dual_se_puede_editar_sin_mover(): void
    {
        $this->actingAs(\App\Models\User::factory()->create());
        $dual = $this->puerto('switch', ['transceiver' => 'dual']);
        $odf = $this->puerto('odf');
        $linea = $this->filaSimple($dual, $odf);

        $this->mover($linea->id, ['color' => '#000000', 'from_id' => $dual, 'to_id' => $odf]);

        $this->assertSame('#000000', $linea->refresh()->color);
    }

    public function test_mover_linea_dual_arrastra_el_par_solo_por_el_lado_del_sfp(): void
    {
        $this->actingAs(\App\Models\User::factory()->create());
        $sfp = $this->puerto('switch', ['transceiver' => 'dual']);
        $otro = $this->puerto('switch', ['transceiver' => 'dual']);
        [$a, $b, $c] = [$this->puerto('odf'), $this->puerto('odf'), $this->puerto('odf')];
        [$ca, $cb] = (new ConexionDualService())->conectar($this->capa, $sfp, $a, $b);

        // Extremo del ODF: se mueve solo ese lado.
        $this->mover($ca->id, ['to_id' => $c]);
        $this->assertSame([$c, $b], [(int) $ca->refresh()->to_id, (int) $cb->refresh()->to_id]);
        $this->assertSame([$sfp, $sfp], [(int) $ca->from_id, (int) $cb->from_id]);

        try {
            $this->mover($ca->id, ['from_id' => $this->puerto('switch')]);
            $this->fail('Debió rechazar');
        } catch (ValidationException) {
            $this->assertSame($sfp, (int) $ca->refresh()->from_id);
        }

        // Extremo del SFP: van los dos.
        $this->mover($ca->id, ['from_id' => $otro]);
        $this->assertSame([$otro, $otro], [(int) $ca->refresh()->from_id, (int) $cb->refresh()->from_id]);
        $this->assertSame('A', data_get($ca->data, 'dual.lado'));
    }
}
