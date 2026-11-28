<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Contracts\FuenteDatosOlt;
use App\Modules\Addons\MapaRed\Services\ZonaCajaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #1702 (S7) — caída completa vs. fuente caída. Datos ficticios; prueba el SERVICIO directo. */
class ZonaCajaServiceTest extends TestCase
{
    use DatabaseTransactions;

    private function servicio(array|\Throwable $onus): ZonaCajaService
    {
        Cache::flush();
        $fuente = new class($onus) implements FuenteDatosOlt {
            public function __construct(private $onus) {}
            public function origen(): string { return 'prueba'; }
            public function olts(): array { if ($this->onus instanceof \Throwable) { throw $this->onus; } return [['id' => 1, 'nombre' => 'OLT', 'modelo' => null]]; }
            public function olt(int $oltId): ?array { return null; }
            public function tarjetasPon(int $oltId): array { return []; }
            public function puertosPon(int $oltId): array { return []; }
            public function onus(int $oltId, ?int $slot = null, ?int $puerto = null): array { return $this->onus; }
        };

        return new ZonaCajaService($fuente, app(\App\Modules\Addons\MapaRed\Services\MedicionesPotenciaService::class));
    }

    private function onu(int $cliente, string $estado, ?float $rx = -20.0): array
    {
        return ['sn' => 'X'.$cliente, 'slot' => 1, 'puerto' => 1, 'onu' => '1', 'estado' => $estado, 'rx_dbm' => $rx, 'cliente_id' => $cliente];
    }

    private function caja(array $clientes): int
    {
        $layer = DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => 'service_box', 'text' => 'Caja ficticia', 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 0, 'lng' => 0]);
        foreach ($clientes as $cid => $estado) {
            $cmi = DB::table('client_main_information')->insertGetId(['client_id' => $cid, 'name' => 'Cliente'.$cid, 'father_last_name' => 'Ficticio', 'estado' => $estado, 'created_at' => now(), 'updated_at' => now()]);
            $dev = DB::table('mapared_devices')->insertGetId(['name' => 'C'.$cid, 'type' => 'client', 'layer_id' => $layer, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('mapared_devices_ports')->insert(['device_id' => $dev, 'type' => 'in', 'client_id' => $cmi, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->cmi = $cmi ?? null;

        return $layer;
    }

    private $cmi;

    public function test_todos_los_activos_fuera_de_linea_es_caida_completa(): void
    {
        $caja = $this->caja([990001 => 'Activo', 990002 => 'Activo', 990003 => 'Inactivo']);
        $z = $this->servicio([$this->onu(990001, 'Offline', null), $this->onu(990002, 'LOS', null)])->zona($caja);
        $this->assertSame('completa', $z['caida']['estado']);
        $this->assertSame(2, $z['resumen']['fuera_de_linea']);
        $this->assertSame(1, $z['resumen']['inactivos']);
    }

    public function test_una_en_linea_no_es_caida_completa(): void
    {
        $caja = $this->caja([990001 => 'Activo', 990002 => 'Activo']);
        $z = $this->servicio([$this->onu(990001, 'Online'), $this->onu(990002, 'Offline', null)])->zona($caja);
        $this->assertSame('parcial', $z['caida']['estado']);
        $this->assertStringContainsString('1 de 2', $z['caida']['mensaje']);
        $this->assertNotNull($z['leida_at']);
    }

    public function test_fuente_caida_no_declara_caida(): void
    {
        $caja = $this->caja([990001 => 'Activo']);
        $z = $this->servicio(new \RuntimeException('OLT fuera'))->zona($caja);
        $this->assertSame('sin_lectura', $z['caida']['estado']);
        $this->assertFalse($z['fuente_ok']);
        $this->assertNull($z['leida_at']);
    }

    public function test_encender_solo_registra_y_valida_cliente(): void
    {
        $caja = $this->caja([990001 => 'Activo']);
        $s = $this->servicio([]);
        $this->assertFalse($s->encender($caja, 123456789)['registrada']);
        $this->assertSame([$caja], array_column($s->cajasDeCliente($this->cmi), 'layer_id'));
        $r = $s->encender($caja, $this->cmi);
        $this->assertTrue($r['registrada']);
        $this->assertSame(1, DB::table('mapared_historial')->where('entidad_tipo', 'caja_servicio')->where('entidad_id', $caja)->where('campo', 'orden_encender')->count());
    }
}
