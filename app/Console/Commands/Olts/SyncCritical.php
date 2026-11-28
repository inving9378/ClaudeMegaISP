<?php

namespace App\Console\Commands\Olts;

use App\Models\Olt;
use App\Models\OltSmartoltConfig;
use App\Modules\Addons\GestionRed\Services\OltAlertService;
use App\Services\OLTsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class SyncCritical extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'smartolt:sync-critical {--only= : Especifica qué parte sincronizar (signals|status|temperatures|unconfigured|outages)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Para sincronizar señales críticas (señales, estados, temperaturas,...)';

    private ?bool $asyncPrevio = null;

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $only = $this->option('only') ?? null;
        $validOptions = ['signals', 'status', 'temperatures', 'unconfigured', 'outages'];
        if ($only && !in_array($only, $validOptions)) {
            $this->error("La opción '{$only}' no es válida. Usa: " . implode(', ', $validOptions));
            return 1;
        }

        $inicio = microtime(true);
        $contexto = ['pid' => getmypid(), 'only' => $only ?? 'todo'];
        Log::info('[smartolt:sync-critical] inicio', $contexto);
        $this->armarTope((int) config('services.smartolt.sync_max_seconds', 540), $contexto);
        $resultado = 'error';
        try {
            $resultado = $this->sincronizar($only);
        } finally {
            $this->desarmarTope();
            Log::info('[smartolt:sync-critical] fin', $contexto + [
                'resultado' => $resultado,
                'segundos'  => round(microtime(true) - $inicio, 1),
            ]);
        }
    }

    /** Devuelve «ok» o «sin conexion: …» para la línea de fin del log. */
    private function sincronizar(?string $only): string
    {
        $service = new OLTsService();
        $service->resetConnectionTracking(); // reset por si es singleton en queue worker

        if ($only) {
            $this->info("Iniciando sincronización parcial: {$only}");
        } else {
            $this->info("Iniciando sincronización completa de señales críticas...");
        }

        if (!$only || $only === 'temperatures') {
            $this->syncTemperatures($service);
        }

        if (!$only || $only === 'signals') {
            $this->syncSignals($service);
        }

        if (!$only || $only === 'status') {
            $this->syncStatus($service);
        }

        if (!$only || $only === 'unconfigured') {
            $this->syncUnconfigured($service);
        }

        if (!$only || $only === 'outages') {
            $this->syncOutages();
        }

        // Alertas PON (después de syncOutages para tener datos frescos)
        try {
            $alertService = new OltAlertService();
            $detectadas   = $alertService->procesarInterrupciones();
            if ($detectadas > 0) {
                $modo = $alertService->isDryRun() ? '[DRY-RUN]' : '[ENVÍO REAL]';
                $this->info("{$modo} {$detectadas} interrupción(es) PON procesadas.");
            }
        } catch (\Throwable $e) {
            // Las alertas no deben tumbar la sincronización
            $this->warn("OltAlertService falló: " . $e->getMessage());
        }

        $this->info('Sincronización de señales críticas completada correctamente');

        // Heartbeat — estampar resultado de conexión en BD
        if (OltSmartoltConfig::isConfigured()) {
            $cfg = OltSmartoltConfig::current();
            $service->wasConnectionOk()
                ? $cfg->markSyncOk(Olt::count())
                : $cfg->markSyncError($service->getConnectionError());
        }

        return $service->wasConnectionOk() ? 'ok' : 'sin conexion: ' . $service->getConnectionError();
    }

    /**
     * Tope de duración total (SIGALRM). PHP atiende la señal al volver de la llamada en curso, así que
     * el máximo real es el tope más un timeout de HTTP. Sin pcntl (llamado desde web) no hace nada.
     */
    private function armarTope(int $segundos, array $contexto): void
    {
        if ($segundos <= 0 || !function_exists('pcntl_alarm')) {
            return;
        }
        $this->asyncPrevio = pcntl_async_signals(true);
        pcntl_signal(SIGALRM, function () use ($segundos, $contexto) {
            Log::error('[smartolt:sync-critical] cortado por tope de duración', $contexto + ['tope_segundos' => $segundos]);
            $this->abortarPorTope();
        });
        pcntl_alarm($segundos);
    }

    private function desarmarTope(): void
    {
        if ($this->asyncPrevio === null) {
            return;
        }
        pcntl_alarm(0);
        pcntl_signal(SIGALRM, SIG_DFL);
        pcntl_async_signals($this->asyncPrevio);
        $this->asyncPrevio = null;
    }

    /** exit y no excepción: los catch de la sincronización se la tragarían y seguiría corriendo. */
    protected function abortarPorTope(): void
    {
        exit(1);
    }

    public function syncTemperatures($service)
    {
        $this->info('Iniciando sincronización de temperaturas');
        $response = $service->syncTemperatures();
        if ($response['success']) {
            $this->info('Sincronización completada correctamente');
        } else {
            $this->error($response['message']);
        }
    }

    public function syncSignals($service)
    {
        $this->info('Iniciando sincronización de señales');
        $response = $service->syncOnusSignals();
        if ($response['success']) {
            $this->info('Sincronización completada correctamente');
            try {
                $this->info('Sincronizando potencia olt con clientes');
                Artisan::call('smartolt:sync-clients-with-ont');
                $this->info('Sincronización completada correctamente');
            } catch (\Throwable) {
            }
        } else {
            $this->error($response['message']);
        }
    }

    public function syncStatus($service)
    {
        $this->info('Iniciando sincronización de estados');
        $response = $service->syncOnusStatus();
        if ($response['success']) {
            $this->info('Sincronización completada correctamente');
        } else {
            $this->error($response['message']);
        }
    }

    public function syncUnconfigured($service)
    {
        $this->info('Iniciando sincronización de onus desconfiguradas');
        $response = $service->syncUnconfiguredOnus();
        if ($response['success']) {
            $this->info('Sincronización completada correctamente');
        } else {
            $this->error($response['message']);
        }
    }

    public function syncOutages()
    {
        $this->info('Iniciando sincronización de interrupciones');
        $olts = Olt::all();
        foreach ($olts as $olt) {
            $this->info('Sincronizando olt ' . $olt->name);
            $olt->syncInterruptionsPons();
            $this->info('Olt ' . $olt->name . ' sincronizada correctamente.');
        }
    }
}
