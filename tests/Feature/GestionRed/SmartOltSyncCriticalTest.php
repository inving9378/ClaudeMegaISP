<?php

namespace Tests\Feature\GestionRed;

use App\Console\Commands\Olts\SyncCritical;
use App\Services\OLTsService;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\CreatesApplication;

/**
 * #2104: smartolt:sync-critical se quedaba colgado. Aquí SmartOLT es un socket local que acepta la
 * conexión y nunca contesta: nada sale a la red. Correr SOLO por nombre (megaisp_test).
 */
class SmartOltSyncCriticalTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    /** @var resource */
    private $mudo;

    private string $urlMuda;

    protected function setUp(): void
    {
        parent::setUp();
        // La terminal puede traer CACHE_DRIVER=file exportado: el candado de la prueba no debe quedar en disco.
        config(['cache.default' => 'array']);
        $this->mudo = stream_socket_server('tcp://127.0.0.1:0');
        $this->urlMuda = 'http://' . stream_socket_get_name($this->mudo, false) . '/api/';
        config(['services.smartolt.timeout' => 1, 'services.smartolt.connect_timeout' => 1, 'services.smartolt.proxy' => null]);
        $this->app->forgetInstance('SmartOlt');
    }

    protected function tearDown(): void
    {
        fclose($this->mudo);
        parent::tearDown();
    }

    public function test_el_cliente_de_smartolt_nace_con_timeouts(): void
    {
        $cliente = app('SmartOlt');

        $this->assertSame(1.0, $cliente->getConfig('timeout'));
        $this->assertSame(1.0, $cliente->getConfig('connect_timeout'));
    }

    public function test_una_llamada_a_un_smartolt_mudo_termina_por_timeout(): void
    {
        $inicio = microtime(true);
        try {
            app('SmartOlt')->request('get', $this->urlMuda . 'system/get_olts');
            $this->fail('Un SmartOLT mudo no puede responder.');
        } catch (ConnectException $e) {
            $this->assertStringContainsString('timed out', $e->getMessage());
        }
        $this->assertLessThan(5, microtime(true) - $inicio);
    }

    public function test_las_llamadas_en_paralelo_que_vencen_devuelven_error_sin_reventar(): void
    {
        $this->apuntarAlMudo();
        $servicio = new OLTsService();

        $senal = $servicio->getSignalAndStatus('SINTETICA');
        $this->assertFalse($senal['success']);
        $this->assertStringContainsString('timed out', $senal['status']['error']);

        $todo = $servicio->getAllOnuDataParallel(1);
        $this->assertFalse($todo['success']);

        $cambio = $servicio->makeRequestAsync(['a' => ['method' => 'get', 'url' => 'x', 'params' => null]], 'interactive');
        $this->assertFalse($cambio['success']);
        $this->assertStringContainsString('timed out', $cambio['a']['response']);
    }

    public function test_el_comando_con_smartolt_mudo_termina_y_deja_inicio_y_fin_en_el_log(): void
    {
        $this->apuntarAlMudo();
        $log = Log::spy();

        $inicio = microtime(true);
        $this->artisan('smartolt:sync-critical', ['--only' => 'temperatures'])->assertExitCode(0);

        $this->assertLessThan(8, microtime(true) - $inicio);
        $log->shouldHaveReceived('info')->withArgs(fn ($m) => $m === '[smartolt:sync-critical] inicio')->once();
        $log->shouldHaveReceived('info')->withArgs(fn ($m, $c = []) => $m === '[smartolt:sync-critical] fin'
            && str_contains($c['resultado'], 'timed out'))->once();
    }

    public function test_el_tope_de_duracion_corta_una_corrida_que_no_avanza(): void
    {
        config(['services.smartolt.sync_max_seconds' => 1]);
        // Conector que nunca vuelve (ni respeta timeout): solo el tope puede cortarlo.
        $this->app->instance('SmartOlt', new class {
            public function request(): void
            {
                $limite = microtime(true) + 10;
                while (microtime(true) < $limite) {
                    usleep(50000);
                }
            }
        });
        // En la corrida real hace exit(1); aquí lanza para no matar a PHPUnit.
        $comando = new class extends SyncCritical {
            protected function abortarPorTope(): void
            {
                throw new \Error('tope');
            }
        };
        $comando->setLaravel($this->app);
        $log = Log::spy();

        $inicio = microtime(true);
        try {
            (new CommandTester($comando))->execute(['--only' => 'temperatures']);
            $this->fail('El tope no cortó la corrida.');
        } catch (\Error $e) {
            $this->assertSame('tope', $e->getMessage());
        }

        $this->assertLessThan(5, microtime(true) - $inicio);
        $log->shouldHaveReceived('error')->withArgs(fn ($m) => str_contains($m, 'cortado por tope'))->once();
    }

    public function test_un_candado_viejo_vence_y_la_siguiente_corrida_puede_entrar(): void
    {
        $this->app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $evento = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'smartolt:sync-critical'));

        $this->assertTrue($evento->withoutOverlapping);
        $this->assertSame(15, $evento->expiresAt);
        $this->assertGreaterThan(
            540 + 120,
            $evento->expiresAt * 60,
        );

        // Candado de una corrida colgada que nunca lo soltó.
        $this->assertTrue($evento->mutex->create($evento));
        $this->travel(14)->minutes();
        $this->assertFalse($evento->mutex->create($evento), 'Dentro de su vida, el candado frena.');
        $this->travel(2)->minutes();
        $this->assertTrue($evento->mutex->create($evento), 'Vencido, la siguiente corre.');
    }

    /** Mismo cliente del sistema (con sus timeouts), apuntado al socket mudo. */
    private function apuntarAlMudo(): void
    {
        $opciones = app('SmartOlt')->getConfig();
        $opciones['base_uri'] = $this->urlMuda;
        $this->app->instance('SmartOlt', new \GuzzleHttp\Client($opciones));
    }
}
