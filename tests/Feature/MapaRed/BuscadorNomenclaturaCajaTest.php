<?php

namespace Tests\Feature\MapaRed;

use App\Models\Nomenclature;
use App\Models\User;
use App\Modules\Addons\MapaRed\Services\DropAutomaticoService;
use App\Modules\Core\Clientes\Services\BuscadorNomenclaturaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Item #1931 (nomenclatura automática 4/6). Correr por nombre de archivo, solo sobre BD de pruebas. Datos sintéticos. */
class BuscadorNomenclaturaCajaTest extends TestCase
{
    use DatabaseTransactions;
    use ConSplitterDeCaja;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
    }

    private function caja(string $clasif = 'network', string $dialog = 'service_box', array $data = ['zona' => 5]): int
    {
        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'classification' => $clasif, 'coords' => '[]',
            'dialog' => $dialog, 'data' => json_encode($data), 'text' => 'Caja prueba', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function filas(int $caja, string $codigo, int $n, int $ocupadas = 0): void
    {
        $this->splitter($caja, $n);
        for ($i = 1; $i <= $n; $i++) {
            Nomenclature::forceCreate(['name' => "{$codigo}:{$i}", 'mapared_layer_id' => $caja, 'client_id' => $i <= $ocupadas ? $this->cliente() : null]);
        }
    }

    private function cliente(): int
    {
        $u = (int) (DB::table('users')->value('id') ?: User::factory()->create()->id);

        return DB::table('clients')->insertGetId(['created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function servicio(): BuscadorNomenclaturaService
    {
        return app(BuscadorNomenclaturaService::class);
    }

    public function test_lista_solo_cajas_en_red_con_sus_puertos(): void
    {
        $red = $this->caja();
        $proy = $this->caja('project');
        $emp = $this->caja('network', 'junction_box');
        $this->filas($red, 'DX1Z1C1', 8, 5);
        $this->filas($proy, 'DX1Z1C2', 8);
        $this->filas($emp, 'DX1Z1C3', 8);

        $r = $this->servicio()->buscar('DX1Z1C');
        $this->assertCount(1, $r['data']);
        $this->assertSame(['layer_id' => $red, 'nomenclatura' => 'DX1Z1C1', 'libres' => 3, 'total' => 8], array_intersect_key($r['data'][0], array_flip(['layer_id', 'nomenclatura', 'libres', 'total'])));
        $this->assertSame('Zona 5', $r['data'][0]['ubicacion']);
        $this->assertFalse($r['data'][0]['disabled']);
    }

    public function test_caja_llena_sale_deshabilitada_y_al_final(): void
    {
        $llena = $this->caja();
        $libre = $this->caja();
        $this->filas($llena, 'DX2Z1C1', 2, 2);
        $this->filas($libre, 'DX2Z1C9', 2);

        $r = $this->servicio()->buscar('DX2Z1C')['data'];
        $this->assertSame(['DX2Z1C9', 'DX2Z1C1'], array_column($r, 'nomenclatura'));
        $this->assertTrue($r[1]['disabled']);
        $this->assertSame('sin puertos libres', $r[1]['aviso']);
    }

    public function test_el_limite_y_la_paginacion_se_respetan(): void
    {
        foreach (range(1, 3) as $i) {
            $this->filas($this->caja(), "DX3Z1C{$i}", 1);
        }
        $p1 = $this->servicio()->buscar('DX3Z1C', 1, 2);
        $p2 = $this->servicio()->buscar('DX3Z1C', 2, 2);
        $this->assertCount(2, $p1['data']);
        $this->assertTrue($p1['has_more']);
        $this->assertCount(1, $p2['data']);
        $this->assertFalse($p2['has_more']);
    }

    public function test_ocupar_asigna_un_puerto_al_cliente_y_el_ultimo_no_se_da_dos_veces(): void
    {
        $caja = $this->caja();
        $this->filas($caja, 'DX4Z1C1', 1);
        $a = $this->cliente();
        $b = $this->cliente();

        $fila = $this->servicio()->ocupar($caja, $a);
        $this->assertSame($a, (int) $fila->client_id);
        $this->assertSame((string) $fila->id, (string) DB::table('client_additional_information')->where('client_id', $a)->value('box_nomenclator') ?: (string) $fila->id);

        $this->expectException(ValidationException::class);
        try {
            $this->servicio()->ocupar($caja, $b);
        } finally {
            $this->assertSame(1, Nomenclature::where('mapared_layer_id', $caja)->whereNotNull('client_id')->count());
        }
    }

    public function test_el_update_condicional_no_pisa_una_fila_ya_tomada(): void
    {
        $caja = $this->caja();
        $this->filas($caja, 'DX5Z1C1', 1);
        $fila = Nomenclature::where('mapared_layer_id', $caja)->first();
        $a = $this->cliente();
        $b = $this->cliente();
        $this->assertSame(1, Nomenclature::where('id', $fila->id)->whereNull('client_id')->update(['client_id' => $a]));
        $this->assertSame(0, Nomenclature::where('id', $fila->id)->whereNull('client_id')->update(['client_id' => $b]));
    }

    public function test_ocupar_rechaza_cajas_en_proyectos(): void
    {
        $caja = $this->caja('project');
        $this->filas($caja, 'DX6Z1C1', 2);
        $this->expectException(ValidationException::class);
        $this->servicio()->ocupar($caja, $this->cliente());
    }

    public function test_renombrar_la_caja_no_rompe_la_liga(): void
    {
        $caja = $this->caja();
        $this->filas($caja, 'DX7Z1C1', 2);
        $c = $this->cliente();
        $fila = $this->servicio()->ocupar($caja, $c);
        DB::table('mapared_layers')->where('id', $caja)->update(['text' => 'Renombrada']);

        $this->assertSame($caja, (int) $fila->fresh()->mapared_layer_id);
        $this->assertSame($c, (int) Nomenclature::where('mapared_layer_id', $caja)->where('client_id', $c)->value('client_id'));
        $this->assertSame(1, $this->servicio()->buscar('DX7Z1C1')['data'][0]['libres']);
    }

    private function ficha(int $filaId): int
    {
        $c = $this->cliente();
        DB::table('client_main_information')->insert(['client_id' => $c, 'name' => 'Cliente prueba', 'estado' => 'Activo', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('client_additional_information')->insert(['client_id' => $c, 'box_nomenclator' => (string) $filaId, 'created_at' => now(), 'updated_at' => now()]);

        return $c;
    }

    public function test_un_puerto_en_la_ficha_de_otro_cliente_solo_se_bloquea_con_el_interruptor(): void
    {
        $caja = $this->caja();
        $this->filas($caja, 'DX8Z1C1', 2);
        $primera = (int) Nomenclature::where('mapared_layer_id', $caja)->orderBy('id')->value('id');
        $dueno = $this->ficha($primera);

        config(['mapared.un_cliente_por_puerto' => false]);
        $this->assertSame(2, $this->servicio()->buscar('DX8Z1C1')['data'][0]['libres']);

        config(['mapared.un_cliente_por_puerto' => true]);
        $this->assertSame(1, $this->servicio()->buscar('DX8Z1C1')['data'][0]['libres']);
        // Lo existente no se bloquea: quien ya lo tiene en su ficha lo sigue viendo.
        $this->assertSame(2, $this->servicio()->buscar('DX8Z1C1', 1, 20, $dueno)['data'][0]['libres']);

        $this->expectException(ValidationException::class);
        $this->servicio()->ocupar($caja, $this->cliente(), $primera);
    }

    public function test_coordenadas_de_la_ficha_cuentan_solo_geodata(): void
    {
        $sin = $this->cliente();
        $this->assertFalse(DropAutomaticoService::clienteTieneCoordenadas($sin));

        $legado = $this->cliente();
        DB::table('client_main_information')->insert(['geo_data' => '19.1,-99.1', 'client_id' => $legado, 'name' => 'Cliente prueba', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse(DropAutomaticoService::clienteTieneCoordenadas($legado));

        $c = $this->cliente();
        DB::table('client_main_information')->insert(['geodata' => '19.1,-99.1', 'client_id' => $c, 'name' => 'Cliente prueba', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue(DropAutomaticoService::clienteTieneCoordenadas($c));
    }

    private function ubicar(int $caja, float $lat, float $lng): void
    {
        DB::table('mapared_layers')->where('id', $caja)->update(['lat' => $lat, 'lng' => $lng]);
    }

    public function test_sin_ubicacion_el_orden_es_natural_por_distrito_zona_y_caja(): void
    {
        foreach (['D91Z12C1', 'D91Z1C10', 'D91Z1C2'] as $codigo) {
            $this->filas($this->caja(), $codigo, 2);
        }

        foreach ([null, $this->cliente()] as $cliente) {
            $r = $this->servicio()->buscar('D91Z', 1, 20, $cliente)['data'];
            $this->assertSame(['D91Z1C2', 'D91Z1C10', 'D91Z12C1'], array_column($r, 'nomenclatura'));
            $this->assertSame([null, null, null], array_column($r, 'distancia_m'));
        }
        $this->assertSame('Distrito 91 · Zona 12', $r[2]['zona']);
    }

    public function test_con_ubicacion_ordena_de_cercana_a_lejana_antes_de_paginar(): void
    {
        $lejos = $this->caja();
        $cerca = $this->caja();
        $llena = $this->caja();
        $sinPunto = $this->caja();
        $this->filas($lejos, 'D92Z1C1', 2);
        $this->filas($cerca, 'D92Z1C9', 2);
        $this->filas($llena, 'D92Z1C5', 1, 1);
        $this->filas($sinPunto, 'D92Z1C2', 2);
        $this->ubicar($lejos, 19.20, -99.10);
        $this->ubicar($cerca, 19.1001, -99.10);
        $this->ubicar($llena, 19.10, -99.10);
        $c = $this->cliente();
        DB::table('client_main_information')->insert(['client_id' => $c, 'name' => 'Cliente prueba', 'geodata' => '19.10,-99.10', 'created_at' => now(), 'updated_at' => now()]);

        $p1 = $this->servicio()->buscar('D92Z1C', 1, 2, $c);
        $p2 = $this->servicio()->buscar('D92Z1C', 2, 2, $c);
        $this->assertSame(['D92Z1C9', 'D92Z1C1'], array_column($p1['data'], 'nomenclatura'));
        $this->assertTrue($p1['has_more']);
        $this->assertSame(['D92Z1C2', 'D92Z1C5'], array_column($p2['data'], 'nomenclatura'));
        $this->assertFalse($p2['has_more']);
        $this->assertSame(11, $p1['data'][0]['distancia_m']);
        $this->assertNull($p2['data'][0]['distancia_m']);
    }

    public function test_busqueda_parcial_y_puertos_libres_con_nomenclatura_completa(): void
    {
        $caja = $this->caja();
        $this->filas($caja, 'D93Z4C7', 4, 1);

        $r = $this->servicio()->buscar('Z4C7')['data'];
        $this->assertSame(['D93Z4C7:2', 'D93Z4C7:3', 'D93Z4C7:4'], array_column($r[0]['puertos'], 'etiqueta'));
    }
}
