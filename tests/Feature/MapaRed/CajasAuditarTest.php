<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #1625 — mapared:cajas-auditar: solo lectura, conteos e ids (datos sintéticos). */
class CajasAuditarTest extends TestCase
{
    use DatabaseTransactions;

    private function capa(string $dialog, string $nombre, array $extra = []): int
    {
        return DB::table('mapared_layers')->insertGetId(array_merge([
            'type' => 'marker', 'route' => 'x', 'text' => 'x', 'icon' => 'x', 'label' => 'x', 'coords' => '[]',
            'dialog' => $dialog, 'data' => json_encode(['name' => $nombre]),
        ], $extra));
    }

    public function test_reporta_sin_patron_repetidos_y_zona_inexistente_sin_modificar(): void
    {
        $site = $this->capa('site', 'site', ['data' => json_encode(['zonas' => ['codigo' => 'S1']])]);
        $olt = DB::table('mapared_devices')->insertGetId(['name' => 'olt', 'type' => 'olt', 'layer_id' => $site]);
        DB::table('mapared_devices_ports')->insert(['name' => '1', 'type' => 'out', 'device_id' => $olt, 'zone' => 'Z25']);

        $a = $this->capa('service_box', 'Z25C2');
        $b = $this->capa('junction_box', 'Z25C2');
        $c = $this->capa('service_box', 'S1Z99C1');
        $d = $this->capa('service_box', 'nombre libre');
        $antes = DB::table('mapared_layers')->orderBy('id')->get()->toArray();

        $r = app(\App\Modules\Addons\MapaRed\Services\CajasZonaAuditoriaService::class)->auditar($site);
        $this->assertContains($d, $r['sin_patron']['ids']);
        $this->assertContains($c, $r['zona_inexistente']['ids']);
        $this->assertNotContains($a, $r['zona_inexistente']['ids']);
        $this->assertTrue(collect($r['repetidos']['grupos'])->contains(fn ($g) => $g['zona'] === 25 && $g['caja'] === 2 && in_array($a, $g['ids']) && in_array($b, $g['ids'])));

        $this->artisan('mapared:cajas-auditar', ['--site' => $site])
            ->expectsOutputToContain('Sin patrón zona+caja:')
            ->expectsOutputToContain('Números repetidos por zona:')
            ->expectsOutputToContain('Zona inexistente en el site:')
            ->assertExitCode(0);

        $this->assertEquals($antes, DB::table('mapared_layers')->orderBy('id')->get()->toArray());
    }
}
