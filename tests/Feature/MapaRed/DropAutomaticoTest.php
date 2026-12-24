<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Modules\Addons\MapaRed\Services\DropAutomaticoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #2463 F1 — drop automático caja → domicilio. Datos genéricos. Correr SOLO por nombre de archivo (megaisp_test). */
class DropAutomaticoTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        config(['mapared.drop_automatico' => true, 'mapared.drop_umbral_revision_m' => 300]);
    }

    private function caja(float $lat, float $lng, string $clasif = 'network'): int
    {
        return DB::table('mapared_layers')->insertGetId(['classification' => $clasif, 'type' => 'marker', 'dialog' => 'service_box',
            'route' => '', 'text' => '', 'icon' => '', 'label' => 'name', 'data' => '[]',
            'coords' => json_encode(['lat' => $lat, 'lng' => $lng]), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function cliente(int $id, ?string $geo): void
    {
        DB::table('client_main_information')->where('client_id', $id)->delete();
        DB::table('client_main_information')->insert(['client_id' => $id, 'name' => 'Cliente de prueba', 'geo_data' => $geo, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_crea_el_drop_con_domicilio_cercano(): void
    {
        $caja = $this->caja(19.4000, -99.1000);
        $this->cliente(910001, '19.4010,-99.1000');
        $d = app(DropAutomaticoService::class)->alLigar(910001, $caja, 5);
        $this->assertSame('ok', $d->revision);
        $this->assertEqualsWithDelta(111.19, (float) $d->fresh()->longitud_m, 0.1);
    }

    public function test_sin_coordenadas_queda_sin_domicilio_y_sin_linea(): void
    {
        $caja = $this->caja(19.4, -99.1);
        $this->cliente(910002, null);
        $d = app(DropAutomaticoService::class)->alLigar(910002, $caja);
        $this->assertSame('sin_domicilio', $d->revision);
        $this->assertNull($d->fresh()->longitud_m);
    }

    public function test_mas_de_300_m_queda_en_revisar(): void
    {
        $caja = $this->caja(19.4, -99.1);
        $this->cliente(910003, '19.4040,-99.1000');
        $this->assertSame('revisar', app(DropAutomaticoService::class)->alLigar(910003, $caja)->revision);
    }

    public function test_cambio_de_caja_mueve_el_drop_y_conserva_el_domicilio(): void
    {
        $a = $this->caja(19.4, -99.1);
        $b = $this->caja(19.4005, -99.1);
        $this->cliente(910004, '19.4010,-99.1000');
        $svc = app(DropAutomaticoService::class);
        $d1 = $svc->alLigar(910004, $a);
        DB::table('client_main_information')->where('client_id', 910004)->update(['geo_data' => '19.9,-99.9']);
        $d2 = $svc->alLigar(910004, $b);
        $this->assertSame($d1->id, $d2->id);
        $this->assertSame($b, (int) $d2->caja_layer_id);
        $this->assertEqualsWithDelta(19.4010, (float) $d2->lat_fin, 0.00001);
        $this->assertSame(1, MapaRedDrop::where('client_id', 910004)->count());
    }

    /** #3107 — tras un cambio de domicilio con el cable dejado, ligar la caja nueva no mueve el drop dejado. */
    public function test_un_drop_dejado_no_se_reutiliza_al_ligar_otra_caja(): void
    {
        $a = $this->caja(19.4, -99.1);
        $b = $this->caja(19.5, -99.2);
        $this->cliente(910006, '19.4010,-99.1000');
        $svc = app(DropAutomaticoService::class);
        $viejo = $svc->alLigar(910006, $a);
        $viejo->update(['estado' => 'dejado']);
        DB::table('client_main_information')->where('client_id', 910006)->update(['geo_data' => '19.5010,-99.2000']);
        $nuevo = $svc->alLigar(910006, $b);
        $this->assertNotSame($viejo->id, $nuevo->id);
        $this->assertSame($b, (int) $nuevo->caja_layer_id);
        $this->assertEqualsWithDelta(19.5010, (float) $nuevo->lat_fin, 0.00001);
        $quedo = $viejo->fresh();
        $this->assertSame('dejado', $quedo->estado);
        $this->assertSame($a, (int) $quedo->caja_layer_id);
        $this->assertEqualsWithDelta(19.4010, (float) $quedo->lat_fin, 0.00001);
        $this->assertSame(2, MapaRedDrop::where('client_id', 910006)->count());
    }

    public function test_caja_en_proyectos_no_genera_drop(): void
    {
        $caja = $this->caja(19.4, -99.1, 'project');
        $this->cliente(910005, '19.4010,-99.1000');
        $this->assertNull(app(DropAutomaticoService::class)->alLigar(910005, $caja));
        $this->assertSame(0, MapaRedDrop::where('client_id', 910005)->count());
    }

    public function test_con_el_interruptor_apagado_no_escribe(): void
    {
        config(['mapared.drop_automatico' => false]);
        $caja = $this->caja(19.4, -99.1);
        $this->cliente(910006, '19.4010,-99.1000');
        $this->assertNull(app(DropAutomaticoService::class)->alLigar(910006, $caja));
    }
}
