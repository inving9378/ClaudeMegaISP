<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Controllers\DropFibraComparativoController;
use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Modules\Addons\MapaRed\Services\MetrosSugeridosDropService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #2448 — metros sugeridos con holgura (solo cálculo). Correr SOLO por nombre de archivo (megaisp_test). */
class MetrosSugeridosDropTest extends TestCase
{
    use DatabaseTransactions;

    public function test_holgura_por_porcentaje_y_por_minimo_y_sin_longitud(): void
    {
        config(['inventario.holgura_drop' => ['porcentaje' => 10, 'minimo_m' => 5]]);
        $s = new MetrosSugeridosDropService;
        $this->assertSame(220.0, $s->sugerida(200));  // 10% = 20 > 5
        $this->assertSame(54.0, $s->sugerida(49));    // 10% = 4.9 < 5
        $this->assertNull($s->sugerida(null));
    }

    public function test_comparativo_trae_sugerida(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        config(['inventario.holgura_drop' => ['porcentaje' => 10, 'minimo_m' => 5]]);
        $d = MapaRedDrop::create(['enlace_servicio_id' => 900301, 'lat_origen' => 19.4, 'lng_origen' => -99.1, 'lat_fin' => 19.401, 'lng_fin' => -99.1]);
        $d->update(['fibra_descontada_m' => 130]);
        $sin = MapaRedDrop::create(['enlace_servicio_id' => 900302]);

        $r = json_decode((new DropFibraComparativoController)->index()->getContent(), true);
        $f = collect($r['drops'])->firstWhere('drop_id', $d->id);
        $this->assertEqualsWithDelta(111.19 + 11.12, $f['sugerida_m'], 0.5);
        $this->assertEqualsWithDelta(130 - $f['sugerida_m'], $f['diferencia_sugerida_m'], 0.01);
        $this->assertNull(collect($r['drops'])->firstWhere('drop_id', $sin->id)['sugerida_m']);
    }
}
