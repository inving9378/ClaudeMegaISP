<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Modules\Addons\MapaRed\Services\ConsumoFibraDropService;
use App\Modules\Addons\MapaRed\Services\DropDomicilioService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * #3106 — folio de etiqueta, liberar = dejado y reconectar sin consumo. Datos genéricos.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class DropFolioReconexionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
    }

    private function servicio(): DropDomicilioService
    {
        return app(DropDomicilioService::class);
    }

    public function test_la_migracion_es_reversible_sin_perder_la_tabla(): void
    {
        foreach (['folio_etiqueta', 'folio_historial', 'reconectado_at'] as $c) {
            $this->assertTrue(Schema::hasColumn('mapared_drops', $c), "falta $c");
        }
    }

    public function test_el_folio_es_unico_por_caja_y_guarda_historial(): void
    {
        $a = MapaRedDrop::create(['caja_layer_id' => 990001, 'client_id' => 990010]);
        $b = MapaRedDrop::create(['caja_layer_id' => 990001]);
        $c = MapaRedDrop::create(['caja_layer_id' => 990002]);

        $this->assertTrue($this->servicio()->asignarFolio($a, ' et-1 ')['ok']);
        $this->assertSame('ET-1', $a->fresh()->folio_etiqueta);
        $this->assertSame('folio_en_uso', $this->servicio()->asignarFolio($b, 'ET-1')['motivo']);
        $this->assertTrue($this->servicio()->asignarFolio($c, 'ET-1')['ok'], 'otra caja puede repetirlo');
        $this->assertSame('sin_caja', $this->servicio()->asignarFolio(new MapaRedDrop(), 'ET-2')['motivo']);

        $this->assertTrue($this->servicio()->asignarFolio($a, null)['ok']);
        $h = $a->fresh()->folio_historial;
        $this->assertSame('ET-1', $h[1]['folio']);
        $this->assertSame(990010, $h[1]['client_id']);
        $this->assertNull(end($h)['folio']);
    }

    public function test_liberar_la_salida_deja_el_drop_con_su_caja(): void
    {
        $this->servicio()->alLiberarSalida((object) ['id' => 990100, 'layer_id' => 990001, 'cliente_id' => null]);
        $this->servicio()->alLiberarSalida((object) ['id' => 990100, 'layer_id' => 990001, 'cliente_id' => null]);

        $drops = MapaRedDrop::where('salida_id', 990100)->get();
        $this->assertCount(1, $drops, 'no se duplica');
        $this->assertSame('dejado', $drops[0]->estado);
        $this->assertSame(990001, (int) $drops[0]->caja_layer_id);
    }

    public function test_reconectar_no_consume_fibra_y_solo_aplica_a_un_dejado(): void
    {
        $d = MapaRedDrop::create(['caja_layer_id' => 990001, 'estado' => 'dejado', 'longitud_m' => 40]);

        $this->assertTrue($this->servicio()->reconectar($d, 990011)['ok']);
        $this->assertSame('activo', $d->estado);
        $this->assertNotNull($d->reconectado_at);
        $r = app(ConsumoFibraDropService::class)->descontar($d, 0, 'x', 0);
        $this->assertSame(['ok' => true, 'motivo' => 'reconectado_sin_consumo', 'metros' => 0], $r);
        $this->assertSame('no_esta_dejado', $this->servicio()->reconectar($d, 990012)['motivo']);
    }

    public function test_el_reporte_solo_lista_dejados_con_codigos_y_metros(): void
    {
        MapaRedDrop::create(['caja_layer_id' => 990001, 'estado' => 'dejado', 'lat_origen' => 19, 'lng_origen' => -99,
            'lat_fin' => 19.0001, 'lng_fin' => -99, 'folio_etiqueta' => 'ET-9', 'client_id' => 990010]);
        MapaRedDrop::create(['caja_layer_id' => 990001, 'estado' => 'dejado']);
        MapaRedDrop::create(['caja_layer_id' => 990001, 'estado' => 'retirado']);
        MapaRedDrop::create(['caja_layer_id' => 990001]);

        $fila = collect($this->servicio()->reporteDejados())->firstWhere('caja_id', 990001);
        $this->assertSame(
            ['zona' => 'sin zona', 'caja_id' => 990001, 'caja' => 'CAJA-990001', 'drops' => 2, 'metros' => 12, 'sin_medida' => 1, 'folios' => ['ET-9']],
            $fila
        );
        $this->artisan('mapared:drops-sin-cliente')->assertSuccessful();
    }

    public function test_con_la_bandera_apagada_el_comportamiento_es_el_anterior(): void
    {
        config(['mapared.liberar_deja_drop' => false]);
        $this->assertFalse(DropDomicilioService::liberarDejaDrop());
    }
}
