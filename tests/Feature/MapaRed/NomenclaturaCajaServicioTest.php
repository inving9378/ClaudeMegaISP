<?php

namespace Tests\Feature\MapaRed;

use App\Models\Nomenclature;
use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Services\NomenclaturaCajaServicioService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Items #1929 y #2332 (puertos de nomenclatura según el splitter de la caja). Correr por nombre de archivo, solo sobre BD de pruebas. */
class NomenclaturaCajaServicioTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function caja(array $data = ['distrito' => 7, 'zona' => 31], string $clasif = 'project'): MapaRedLayer
    {
        return MapaRedLayer::create(['classification' => $clasif, 'type' => 'marker', 'route' => 'serviceboxs', 'dialog' => 'service_box',
            'text' => 'caja prueba', 'icon' => 'mdi-package', 'label' => 'name', 'coords' => ['lat' => 1, 'lng' => 1], 'data' => $data]);
    }

    private function splitter(MapaRedLayer $caja, int $salidas): MapaRedDevice
    {
        $s = MapaRedDevice::create(['name' => 'S', 'type' => 'splitter', 'layer_id' => $caja->id, 'data' => ['ports' => $salidas]]);
        $s->createPorts();

        return $s;
    }

    private function sincronizar(MapaRedLayer $caja): array
    {
        return app(NomenclaturaCajaServicioService::class)->sincronizar($caja->fresh());
    }

    private function nombres(MapaRedLayer $caja): array
    {
        return Nomenclature::where('mapared_layer_id', $caja->id)->orderBy('id')->pluck('name')->all();
    }

    private function esperados(int $caja, int $n): array
    {
        return array_map(fn ($p) => "D7Z31C{$caja}:{$p}", range(1, $n));
    }

    private function cliente(): int
    {
        $u = (int) (DB::table('users')->value('id') ?: User::factory()->create()->id);

        return DB::table('clients')->insertGetId(['created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_sin_splitter_no_genera_nada(): void
    {
        $c = $this->caja(['distrito' => 7, 'zona' => 31, 'caja' => 3]);
        $this->assertSame('sin_splitter', $this->sincronizar($c)['estado']);
        $this->assertSame([], $this->nombres($c));
    }

    public function test_splitter_1_8_y_1_16_generan_sus_salidas(): void
    {
        foreach ([3 => 8, 4 => 16] as $numero => $salidas) {
            $c = $this->caja(['distrito' => 7, 'zona' => 31, 'caja' => $numero]);
            $this->splitter($c, $salidas);
            $this->assertSame($salidas, $this->sincronizar($c)['creadas']);
            $this->assertSame($this->esperados($numero, $salidas), $this->nombres($c));
        }
    }

    public function test_repetir_no_duplica(): void
    {
        $c = $this->caja(['distrito' => 7, 'zona' => 31, 'caja' => 3]);
        $this->splitter($c, 8);
        $this->sincronizar($c);
        $r = $this->sincronizar($c);
        $this->assertSame([0, 0], [$r['creadas'], $r['ligadas']]);
        $this->assertCount(8, $this->nombres($c));
    }

    public function test_liga_las_filas_del_catalogo_y_solo_completa_las_que_faltan(): void
    {
        $cli = $this->cliente();
        $a = Nomenclature::forceCreate(['name' => 'D7Z31C3:1', 'client_id' => $cli]);
        Nomenclature::forceCreate(['name' => 'Z31C3:2']);
        Nomenclature::forceCreate(['name' => 'D7Z31C33:1']); // otra caja
        $c = $this->caja(['distrito' => 7, 'zona' => 31, 'caja' => 3]);
        $this->splitter($c, 4);

        $r = $this->sincronizar($c);

        $this->assertSame([2, 2], [$r['ligadas'], $r['creadas']]);
        $this->assertSame(['D7Z31C3:1', 'Z31C3:2', 'D7Z31C3:3', 'D7Z31C3:4'], $this->nombres($c));
        $this->assertSame($cli, (int) $a->fresh()->client_id);
        $this->assertNull(Nomenclature::where('name', 'D7Z31C33:1')->value('mapared_layer_id'));
    }

    public function test_cambiar_la_relacion_no_borra_y_avisa(): void
    {
        $c = $this->caja(['distrito' => 7, 'zona' => 31, 'caja' => 3]);
        $s = $this->splitter($c, 16);
        $this->sincronizar($c);
        $cli = $this->cliente();
        Nomenclature::where('name', 'D7Z31C3:12')->update(['client_id' => $cli]);
        $s->update(['data' => ['ports' => 8]]);

        $r = $this->sincronizar($c);

        $this->assertCount(16, $this->nombres($c));
        $this->assertSame($cli, (int) Nomenclature::where('name', 'D7Z31C3:12')->value('client_id'));
        $this->assertStringContainsString('8 puerto(s)', $r['avisos'][0]);
        $this->assertStringContainsString('(1 con cliente)', $r['avisos'][0]);
    }

    public function test_clave_ligada_a_otra_caja_no_crea_nada_y_avisa(): void
    {
        $a = $this->caja(['distrito' => 7, 'zona' => 31, 'caja' => 3]);
        $this->splitter($a, 2);
        $this->sincronizar($a);
        $b = $this->caja(['distrito' => 7, 'zona' => 31, 'caja' => 3]);
        $this->splitter($b, 8);

        $this->assertSame('conflicto', $this->sincronizar($b)['estado']);
        $this->assertSame([], $this->nombres($b));
        $this->assertCount(2, $this->nombres($a));
    }

    public function test_cambiar_el_numero_no_renombra(): void
    {
        $c = $this->caja(['distrito' => 7, 'zona' => 31, 'caja' => 3]);
        $this->splitter($c, 2);
        $this->sincronizar($c);
        $c->update(['data' => ['distrito' => 7, 'zona' => 31, 'caja' => 4]]);

        $this->assertSame('conflicto', $this->sincronizar($c)['estado']);
        $this->assertSame($this->esperados(3, 2), $this->nombres($c));
    }

    public function test_sin_numero_usa_el_siguiente_consecutivo_y_salta_el_catalogo(): void
    {
        Nomenclature::create(['name' => 'D7Z31C1:1']);
        $c = $this->caja();
        $this->splitter($c, 2);
        $this->sincronizar($c);
        $this->assertSame(2, $c->fresh()->data['caja']);
        $this->assertSame($this->esperados(2, 2), $this->nombres($c));
    }

    public function test_sin_distrito_y_zona_no_inventa_nomenclatura(): void
    {
        $c = $this->caja(['distrito' => 7]);
        $this->splitter($c, 8);
        $this->assertSame('sin_datos', $this->sincronizar($c)['estado']);
        $this->assertSame([], $this->nombres($c));
    }

    public function test_reservada_en_proyectos_y_asignable_en_red(): void
    {
        $c = $this->caja();
        $this->splitter($c, 2);
        $this->sincronizar($c);
        $n = Nomenclature::where('mapared_layer_id', $c->id)->first();
        $this->assertTrue($n->estaReservada());
        DB::table('mapared_layers')->where('id', $c->id)->update(['classification' => 'network']);
        $this->assertFalse($n->fresh()->estaReservada());
        $this->assertTrue(Nomenclature::asignables()->where('id', $n->id)->exists());
    }

    public function test_junction_box_no_genera(): void
    {
        $c = MapaRedLayer::create(['classification' => 'project', 'type' => 'marker', 'route' => 'x', 'dialog' => 'junction_box', 'text' => 'e',
            'icon' => 'i', 'label' => 'name', 'coords' => ['lat' => 1, 'lng' => 1], 'data' => ['distrito' => 7, 'zona' => 31, 'caja' => 3]]);
        $this->splitter($c, 8);
        $this->assertSame('no_aplica', $this->sincronizar($c)['estado']);
        $this->assertSame([], $this->nombres($c));
    }

    public function test_guardar_la_ficha_y_agregar_el_splitter_generan_por_las_rutas(): void
    {
        $u = User::factory()->create();
        $u->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        $this->actingAs($u);
        $c = $this->caja(['name' => 'D7 Z31 C3']);
        $url = "/mapa-red/api/cajas/{$c->id}/nomenclatura";

        $this->getJson($url)->assertOk()->assertJsonPath('propuesta', ['distrito' => 7, 'zona' => 31, 'caja' => 3]);
        $this->putJson($url, ['distrito' => 7, 'zona' => 31, 'caja' => 3])->assertOk()->assertJsonPath('resultado.estado', 'sin_splitter');

        $r = $this->postJson('/mapa-red/api/devices', ['name' => 'S', 'type' => 'splitter', 'layer_id' => $c->id, 'data' => ['ports' => 8]])->assertOk();
        $this->assertSame($this->esperados(3, 8), $this->nombres($c));

        // #2407: con aviso de nomenclatura, la respuesta sigue siendo la configuración de la caja (no un JSON envuelto).
        $this->putJson("/mapa-red/api/devices/{$r->json('id')}", ['data' => ['ports' => 4]])->assertOk()->assertHeader('X-Aviso-Nomenclatura')
            ->assertJsonStructure(['devices', 'routes', 'connections'])->assertJsonMissingPath('original');
        $this->assertCount(8, $this->nombres($c));

        $this->putJson($url, ['distrito' => 7, 'zona' => 31, 'caja' => 3])->assertOk()->assertJsonPath('puertos.total', 8)->assertJsonPath('resultado.creadas', 0);
    }
}
