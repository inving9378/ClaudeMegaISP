<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePortConnection as C;
use App\Modules\Addons\MapaRed\Services\ConexionDualService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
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
        $req = \Illuminate\Http\Request::create('/mapa-red/api/connections/dual', 'POST', [
            'layer_id' => $this->capa, 'puerto_id' => $sfp, 'odf_a_id' => $a, 'odf_b_id' => $b,
        ]);

        $r = app(\App\Modules\Addons\MapaRed\Controllers\ConnectionsController::class)->conectarDual($req, new ConexionDualService());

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
}
