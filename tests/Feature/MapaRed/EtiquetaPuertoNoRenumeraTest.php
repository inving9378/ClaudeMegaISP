<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #4212 (prueba de #2892 A2) — cambiar la etiqueta de un puerto no cambia su id ni renumera los demás. Datos inventados. */
class EtiquetaPuertoNoRenumeraTest extends TestCase
{
    use DatabaseTransactions;

    private int $capa;

    private int $equipo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $now = now();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-PROYECTO-4212', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->capa = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'junction_box', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'network', 'coords' => '[]', 'data' => '{}', 'text' => 'SINT-CAJA-4212', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->equipo = DB::table('mapared_devices')->insertGetId(['name' => 'PRUEBA-4212', 'type' => 'switch', 'layer_id' => $this->capa, 'data' => json_encode(['ports' => 4])]);
    }

    private function puerto(string $nombre): P
    {
        return P::create(['name' => $nombre, 'type' => 'out', 'device_id' => $this->equipo]);
    }

    public function test_cambiar_la_etiqueta_no_cambia_id_ni_nombre_ni_renumera_puertos_con_conexion(): void
    {
        $p1 = $this->puerto('1');
        $p2 = $this->puerto('2');
        $p3 = $this->puerto('3');
        DB::table('mapared_devices_ports_connections')->insert([
            'from_id' => $p1->id, 'from_type' => P::class, 'to_id' => $p2->id, 'to_type' => P::class,
            'from_element' => "p{$p1->id}", 'to_element' => "p{$p2->id}", 'layer_id' => $this->capa,
        ]);
        $antes = P::where('device_id', $this->equipo)->orderBy('id')->get(['id', 'name'])->map->only(['id', 'name'])->all();

        $p2->update(['etiqueta' => 'UPLINK-SINT']);
        $p3->update(['etiqueta' => '1']); // etiqueta igual al nombre de otro puerto: no debe reasignar nada

        $despues = P::where('device_id', $this->equipo)->orderBy('id')->get(['id', 'name'])->map->only(['id', 'name'])->all();
        $this->assertSame($antes, $despues);
        $this->assertSame('UPLINK-SINT', P::find($p2->id)->etiqueta_efectiva);
        $c = DB::table('mapared_devices_ports_connections')->where('layer_id', $this->capa)->first();
        $this->assertSame([$p1->id, $p2->id], [(int) $c->from_id, (int) $c->to_id]);
    }

    public function test_el_modelo_expone_fila_columna_etiqueta_y_tipo(): void
    {
        $p = $this->puerto('7');
        $p->update(['fila' => 2, 'columna' => 5, 'etiqueta' => 'MGMT-SINT', 'tipo_puerto' => 'cobre']);
        $arr = P::with('device')->find($p->id)->append(['fila_efectiva', 'columna_efectiva', 'etiqueta_efectiva', 'tipo_puerto_efectivo'])->toArray();

        $this->assertSame([2, 5, 'MGMT-SINT', 'cobre'], [$arr['fila_efectiva'], $arr['columna_efectiva'], $arr['etiqueta_efectiva'], $arr['tipo_puerto_efectivo']]);
        $this->assertSame('7', $arr['name']);
    }
}
