<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #1638 (#1632 fase A) — --contra-liga: datos sintéticos, solo lectura. */
class NomenclaturaAuditarContraLigaTest extends TestCase
{
    use DatabaseTransactions;

    private const P = 'App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort';

    private function dev(string $type, ?int $layer, ?array $data = null): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => 'x', 'type' => $type, 'layer_id' => $layer, 'data' => $data ? json_encode($data) : null]);
    }

    private function port(int $dev, string $type, string $name, ?int $cliente = null, ?string $zone = null): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['name' => $name, 'type' => $type, 'device_id' => $dev, 'client_id' => $cliente, 'zone' => $zone]);
    }

    private function con(int $a, int $b): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => self::P, 'from_id' => $a, 'to_type' => self::P, 'to_id' => $b, 'from_element' => 'p', 'to_element' => 'p', 'layer_id' => 0]);
    }

    public function test_compara_contra_la_liga_sin_escribir(): void
    {
        $caja = DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'route' => 'x', 'text' => 'Caja 2', 'icon' => 'x', 'label' => 'x', 'coords' => '[]', 'dialog' => 'caja', 'data' => '{}']);
        $u = (int) (DB::table('users')->value('id') ?: \App\Models\User::factory()->create()->id);
        $a = ['created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now()];
        $c1 = DB::table('clients')->insertGetId($a);
        $c2 = DB::table('clients')->insertGetId($a);
        // #3296: el puerto guarda la ficha, con id distinto de clients.id.
        $f1 = DB::table('client_main_information')->insertGetId(['id' => $c1 + 50000, 'client_id' => $c1, 'name' => 'FICTICIO']);
        DB::table('client_main_information')->insert(['id' => $c2 + 50000, 'client_id' => $c2, 'name' => 'FICTICIO']);
        $cli = $this->port($this->dev('client', null), 'in', '', $f1);
        $nap = $this->dev('splitter', $caja, ['ports' => 8]);
        $napIn = $this->port($nap, 'in', 'IN');
        $this->con($cli, $this->port($nap, 'out', '03'));
        $olt = $this->dev('olt', null);
        $pon = $this->port($olt, 'out', '05', null, 'Z25');
        $this->con($napIn, $pon);

        DB::table('nomenclatures')->delete();
        // puerto 9 > 1:8, caja 5 != 2, zona 99 != 25
        DB::table('nomenclatures')->insert(['name' => 'S1Z99C5:9', 'client_id' => $c1]);
        DB::table('nomenclatures')->insert(['name' => 'S1Z25C2:3', 'client_id' => $c2]); // sin liga
        $antes = DB::table('nomenclatures')->orderBy('id')->get()->toArray();

        $this->artisan('mapared:nomenclatura-auditar', ['--contra-liga' => true, '--limite' => 10])
            ->expectsOutputToContain('ligados 1, sin determinar 1')
            ->expectsOutputToContain('Puerto mayor que la razón del splitter: 1')
            ->expectsOutputToContain('Caja distinta a la de la liga: 1')
            ->expectsOutputToContain('Zona distinta a la de la liga: 1')
            ->assertExitCode(0);

        $this->assertEquals($antes, DB::table('nomenclatures')->orderBy('id')->get()->toArray());
    }
}
