<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Controllers\ConnectionsController;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Support\ConflictoClientePuerto;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * #2337: dos usuarios ligando a la vez. Necesita datos COMMITEADOS (dos procesos), por eso no usa
 * DatabaseTransactions: siembra equipos sintéticos en megaisp_test y los borra al final.
 */
class ConexionClientePuertoConcurrenciaTest extends TestCase
{
    use CreatesApplication;

    private const CAPA = 2337000;
    private const RONDAS = 8;

    private array $equipos = [];

    protected function tearDown(): void
    {
        if ($this->equipos) {
            DB::table('mapared_devices_ports_connections')->where('layer_id', self::CAPA)->delete();
            DB::table('mapared_devices_ports')->whereIn('device_id', $this->equipos)->delete();
            DB::table('mapared_devices')->whereIn('id', $this->equipos)->delete();
        }
        parent::tearDown();
    }

    private function puerto(string $equipo, string $tipo, ?int $cliente = null): int
    {
        $this->equipos[] = $dev = DB::table('mapared_devices')->insertGetId(['name' => 'PRUEBA-2337-C', 'type' => $equipo]);

        return DB::table('mapared_devices_ports')->insertGetId(['name' => '1', 'type' => $tipo, 'device_id' => $dev, 'client_id' => $cliente]);
    }

    public function test_dos_usuarios_a_la_vez_dejan_una_sola_conexion(): void
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl no disponible');
        }
        $this->assertTrue(\Tests\GuardBaseDePruebas::esBaseDePruebas(DB::connection()->getDatabaseName()));

        $this->actingAs(\App\Models\User::query()->firstOrFail());

        // Rondas pares: dos clientes por el mismo puerto. Impares: el mismo cliente hacia dos puertos.
        $rondas = [];
        for ($i = 0; $i < self::RONDAS; $i++) {
            if ($i % 2 === 0) {
                $salida = $this->puerto('splitter', 'out');
                $rondas[] = [[$salida, $this->puerto('client', 'in', 9200000 + $i * 2)], [$salida, $this->puerto('client', 'in', 9200001 + $i * 2)]];
            } else {
                $cliente = $this->puerto('client', 'in', 9200000 + $i * 2);
                $rondas[] = [[$this->puerto('splitter', 'out'), $cliente], [$this->puerto('splitter', 'out'), $cliente]];
            }
        }
        DB::disconnect();

        $inicio = microtime(true) + 1.0;
        $pids = [];
        foreach ([0, 1] as $usuario) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                try {
                    DB::reconnect();
                    foreach ($rondas as $i => $ronda) {
                        [$desde, $hacia] = $ronda[$usuario];
                        while (microtime(true) < $inicio + $i * 0.15) {
                            usleep(200);
                        }
                        try {
                            (new ConnectionsController())->store(Request::create('/', 'POST', [
                                'from_id' => $desde, 'from_type' => P::class, 'to_id' => $hacia, 'to_type' => P::class,
                                'from_element' => "p$desde", 'to_element' => "p$hacia", 'layer_id' => self::CAPA,
                            ]));
                        } catch (ConflictoClientePuerto) {
                            // el que llega segundo
                        } catch (\Throwable $e) {
                            fwrite(STDERR, $e->getMessage());
                        }
                    }
                } catch (\Throwable $e) {
                    fwrite(STDERR, $e->getMessage());
                }
                exit(0);
            }
            $pids[] = $pid;
        }
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $st);
        }
        DB::reconnect();

        foreach ($rondas as $i => $ronda) {
            $total = DB::table('mapared_devices_ports_connections')->where('layer_id', self::CAPA)
                ->where(fn ($q) => $q->whereIn('from_id', array_column($ronda, 0))->whereIn('to_id', array_column($ronda, 1)))->count();
            $this->assertSame(1, $total, "ronda {$i}");
        }
    }
}
