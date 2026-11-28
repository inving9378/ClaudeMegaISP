<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #1621 — mapared:nomenclatura-auditar: solo lectura, conteos e ids (datos sintéticos). */
class NomenclaturaAuditarTest extends TestCase
{
    use DatabaseTransactions;

    public function test_reporta_formato_y_zona_sin_modificar_nada(): void
    {
        $site = DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'route' => 'x', 'text' => 'x', 'icon' => 'x', 'label' => 'x', 'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['zonas' => ['codigo' => 'S1', 'prefijo' => 'Z']])]);
        $olt = DB::table('mapared_devices')->insertGetId(['name' => 'olt', 'type' => 'olt', 'layer_id' => $site]);
        DB::table('mapared_devices_ports')->insert(['name' => '1', 'type' => 'out', 'device_id' => $olt, 'zone' => 'Z25']);

        DB::table('nomenclatures')->delete();
        $ok = DB::table('nomenclatures')->insertGetId(['name' => 'S1Z25C2:3']);
        $malo = DB::table('nomenclatures')->insertGetId(['name' => 'basura']);
        $zona = DB::table('nomenclatures')->insertGetId(['name' => 'S1Z99C2:3']);
        $antes = DB::table('nomenclatures')->orderBy('id')->get()->toArray();

        $this->artisan('mapared:nomenclatura-auditar')
            ->expectsOutputToContain('Formato inválido: 1')
            ->expectsOutputToContain("{$malo}/")
            ->expectsOutputToContain('Zona inexistente en el site: 1')
            ->expectsOutputToContain("{$zona}/")
            ->expectsOutputToContain('sin determinar en 2')
            ->assertExitCode(0);

        $this->assertEquals($antes, DB::table('nomenclatures')->orderBy('id')->get()->toArray());
        $this->assertNotNull($ok);
    }
}
