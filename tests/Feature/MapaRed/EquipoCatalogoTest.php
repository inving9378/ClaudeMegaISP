<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedEquipoModelo;
use App\Modules\Addons\MapaRed\Services\EquipoCatalogoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * #1399 (M-S3) — alta de equipo desde el catálogo: puertos desde la plantilla, conector, U sin
 * traslape. Modelos genéricos del seeder. Correr SOLO por nombre de archivo (megaisp_test).
 */
class EquipoCatalogoTest extends TestCase
{
    use DatabaseTransactions;

    private MapaRedDevice $rack;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->rack = MapaRedDevice::create(['name' => 'Rack PRUEBA', 'type' => 'rack', 'data' => []]);
    }

    private function modelo(string $nombre): MapaRedEquipoModelo
    {
        return MapaRedEquipoModelo::with('plantillas')->where('nombre', $nombre)->firstOrFail();
    }

    public function test_el_seeder_deja_modelos_genericos_sin_marca(): void
    {
        $this->assertSame(0, MapaRedEquipoModelo::whereNotNull('marca_id')->count());
        $this->assertSame(8, $this->modelo('OLT genérica 8 PON')->plantillas->sum('cantidad') - 2);
    }

    public function test_instancia_puertos_con_conector_y_posicion(): void
    {
        $e = app(EquipoCatalogoService::class)->crear($this->modelo('ODF 24 SC'), $this->rack, ['nombre' => 'ODF-1']);
        $this->assertCount(24, $e->ports);
        $this->assertSame('sc_apc', $e->ports->first()->conector_tipo);
        $this->assertSame('libre', $e->ports->first()->estado);
        $this->assertSame(1, $e->rack_u);
        $this->assertNotNull($e->ports->last()->pos_x);
        $this->assertGreaterThan($e->ports->first()->pos_x, $e->ports->last()->pos_x);
    }

    public function test_conector_elegido_y_usados(): void
    {
        $e = app(EquipoCatalogoService::class)->crear($this->modelo('ODF 24 SC'), $this->rack, ['conector' => 'sc_upc', 'puertos_usados' => 3]);
        $this->assertSame(['sc_upc'], $e->ports->pluck('conector_tipo')->unique()->values()->all());
        $this->assertSame(3, $e->ports->where('estado', 'usado')->count());
    }

    public function test_no_traslapa_y_propone_primer_hueco(): void
    {
        $s = app(EquipoCatalogoService::class);
        $a = $s->crear($this->modelo('OLT genérica 8 PON'), $this->rack, []);   // 2U en U1
        $b = $s->crear($this->modelo('ODF 24 SC'), $this->rack, []);            // 1U
        $this->assertSame(1, $a->rack_u);
        $this->assertSame(3, $b->rack_u);
        $this->expectException(InvalidArgumentException::class);
        $s->crear($this->modelo('ODF 24 SC'), $this->rack, ['rack_u' => 2]);
    }

    public function test_rack_lleno_avisa(): void
    {
        $this->rack->forceFill(['capacidad_u' => 2])->save();
        $s = app(EquipoCatalogoService::class);
        $s->crear($this->modelo('OLT genérica 8 PON'), $this->rack, []);
        $this->assertNull($s->proponerU($this->rack, 1));
        $this->expectException(InvalidArgumentException::class);
        $s->crear($this->modelo('ODF 24 SC'), $this->rack, []);
    }
}
