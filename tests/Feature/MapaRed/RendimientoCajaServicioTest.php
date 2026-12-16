<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Item #2942 (compuerta #1320) — la configuración de una caja de servicio (Banderas con potencia por cliente, #2641)
 * y su resumen «Lo conectado» (#2880/#2910) no deben hacer más consultas al crecer el número de clientes.
 * Datos 100% sintéticos. Correr SOLO por nombre de archivo (megaisp_test), nunca megaisp.
 */
class RendimientoCajaServicioTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class);
        $this->actingAs(User::query()->first() ?? User::factory()->create());
    }

    private function sembrarCaja(int $clientes, string $tag): int
    {
        $now = now()->toDateTimeString();
        $p = DB::table('mapared_proyects')->insertGetId(['name' => "SINT-CAJA-{$tag}", 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $caja = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'service_box', 'icon' => '', 'label' => 'name', 'project_id' => $p,
            'classification' => 'project', 'coords' => json_encode(['lat' => 19.4, 'lng' => -99.1]),
            'data' => json_encode(['name' => "SINT-CAJA-{$tag}"]), 'text' => "SINT-CAJA-{$tag}", 'created_at' => $now, 'updated_at' => $now,
        ]);
        $splitter = DB::table('mapared_devices')->insertGetId(['name' => 'S', 'type' => 'splitter', 'layer_id' => $caja]);
        DB::table('mapared_devices_ports')->insert(['name' => 'IN', 'type' => 'in', 'device_id' => $splitter]);
        for ($i = 0; $i < $clientes; $i++) {
            $salida = DB::table('mapared_devices_ports')->insertGetId(['name' => sprintf('%02d', $i + 1), 'type' => 'out', 'device_id' => $splitter]);
            $cliente = DB::table('client_main_information')->insertGetId(['client_id' => 9500000 + crc32($tag) % 1000 * 1000 + $i, 'estado' => 'Activo', 'name' => "SINT {$tag} {$i}"]);
            $equipo = DB::table('mapared_devices')->insertGetId(['name' => 'C', 'type' => 'client', 'layer_id' => $caja]);
            $puerto = DB::table('mapared_devices_ports')->insertGetId(['name' => 'P', 'type' => 'in', 'device_id' => $equipo, 'client_id' => $cliente]);
            DB::table('mapared_devices_ports_connections')->insert([
                'from_id' => $salida, 'from_type' => MapaRedDevicePort::class, 'to_id' => $puerto, 'to_type' => MapaRedDevicePort::class, 'from_element' => 'p' . $salida, 'to_element' => 'p' . $puerto, 'layer_id' => $caja,
            ]);
        }

        return $caja;
    }

    /** @return array{0:int,1:float,2:int} consultas, KB, ms */
    private function medir(string $metodo, string $url): array
    {
        $n = 0;
        DB::listen(function () use (&$n) { $n++; });
        $t = microtime(true);
        $resp = $this->json($metodo, $url);
        $ms = (int) round((microtime(true) - $t) * 1000);
        $resp->assertStatus(200);
        $kb = round(strlen($resp->getContent()) / 1024, 1);
        Log::info("RendimientoCajaServicio {$metodo} {$url}: {$n} consultas, {$kb} KB, {$ms} ms");
        fwrite(STDERR, "\n[rendimiento] {$url}: {$n} consultas, {$kb} KB, {$ms} ms\n");

        return [$n, $kb, $ms];
    }

    public function test_configuracion_y_resumen_no_crecen_con_los_clientes(): void
    {
        $chica = $this->sembrarCaja(8, 'A');
        $grande = $this->sembrarCaja(32, 'B');

        [$cfg8] = $this->medir('POST', "/mapa-red/api/layers/configuration/{$chica}");
        [$cfg32] = $this->medir('POST', "/mapa-red/api/layers/configuration/{$grande}");
        [$res8] = $this->medir('GET', "/mapa-red/api/layers/{$chica}/resumen");
        [$res32] = $this->medir('GET', "/mapa-red/api/layers/{$grande}/resumen");

        $this->assertLessThanOrEqual($cfg8 + 2, $cfg32, "configuración: {$cfg8} consultas con 8 clientes vs {$cfg32} con 32");
        $this->assertLessThanOrEqual($res8 + 2, $res32, "resumen: {$res8} consultas con 8 clientes vs {$res32} con 32");
    }
}
