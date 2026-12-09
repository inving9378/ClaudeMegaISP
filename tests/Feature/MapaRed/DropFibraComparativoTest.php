<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Controllers\DropFibraComparativoController;
use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #2431 — comparativo de fibra por drop (solo lectura). Correr SOLO por nombre de archivo (megaisp_test). */
class DropFibraComparativoTest extends TestCase
{
    use DatabaseTransactions;

    public function test_compara_habilitada_contra_usada(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $d = MapaRedDrop::create(['enlace_servicio_id' => 900201, 'lat_origen' => 19.4, 'lng_origen' => -99.1, 'lat_fin' => 19.401, 'lng_fin' => -99.1]);
        $d->update(['fibra_descontada_m' => 120]);
        $sin = MapaRedDrop::create(['enlace_servicio_id' => 900202]);

        $r = json_decode((new DropFibraComparativoController)->index()->getContent(), true);
        $fila = collect($r['drops'])->firstWhere('drop_id', $d->id);
        $this->assertSame(120, $fila['habilitada_m']);
        $this->assertEqualsWithDelta(120 - 111.19, $fila['diferencia_m'], 0.5);
        $this->assertNull(collect($r['drops'])->firstWhere('drop_id', $sin->id)['diferencia_m']);
        $this->assertGreaterThanOrEqual(1, $r['totales']['sin_descontar']);
    }
}
