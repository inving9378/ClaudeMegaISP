<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\TrazabilidadCajasService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #1809 — TrazabilidadCajasService::lote: zona (por nombre) y puerto de salida (índice cacheado) por lote.
 * Datos sintéticos en transacción. Correr SOLO por nombre de archivo (megaisp_test).
 */
class TrazabilidadCajasTest extends TestCase
{
    use DatabaseTransactions;

    private function capa(string $nombre): int
    {
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->first()?->id ?? DB::table('mapared_proyects')->insertGetId([
            'name' => 'PRUEBA-TRAZA', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'service_box', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'project', 'coords' => json_encode(['lat' => 19.4, 'lng' => -99.1]),
            'data' => json_encode(['name' => $nombre]), 'text' => $nombre, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function test_lote_marca_zona_puerto_y_motivos_sin_inventar(): void
    {
        $a = $this->capa('Z3C5');       // con zona y con PON
        $b = $this->capa('Z3C6');       // con zona, sin PON
        $c = $this->capa('CAJA RARA');   // sin zona, sin PON
        $pon = ['puerto_id' => 9, 'olt' => 'OLT-PRUEBA', 'tarjeta' => '0/1', 'puerto' => '2', 'ruta' => ['OLT-PRUEBA', 'ODF-1']];
        Cache::put('mapared:traza-caja:indice', [$a => $pon], 60);

        $svc = app(TrazabilidadCajasService::class);
        $r = $svc->lote([$a, $b, $c, $a]);

        $this->assertArrayNotHasKey('pendiente', $r);
        $this->assertSame(3, $r['resumen']['total']);
        $this->assertSame(1, $r['resumen']['sin_zona']);
        $this->assertSame(2, $r['resumen']['sin_puerto_pon']);
        $this->assertNotNull($r['cajas'][$a]['zona']);
        $this->assertSame([], $r['cajas'][$a]['sin_trazabilidad']);
        $this->assertSame(9, $r['cajas'][$a]['pon']['puerto_id']);
        $this->assertSame(['sin_puerto_pon'], $r['cajas'][$b]['sin_trazabilidad']);
        $this->assertNull($r['cajas'][$c]['zona']);
        $this->assertSame(['sin_zona', 'sin_puerto_pon'], $r['cajas'][$c]['sin_trazabilidad']);
    }

    public function test_sin_indice_responde_pendiente(): void
    {
        Cache::forget('mapared:traza-caja:indice');
        $r = app(TrazabilidadCajasService::class)->lote([1]);
        $this->assertTrue($r['pendiente']);
    }
}
