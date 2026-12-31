<?php

namespace App\Modules\Addons\Roadmap\Jobs\Control;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Support\RedactorLogs;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/**
 * Control 5.a-2 (#3458) — auditoría de SOLO LECTURA de la salud del propio circuito: colas, jobs
 * fallidos, ramas/worktrees y estado de items. Disparo solo manual (`circuito:control-salud`), en
 * la cola `default` (la de menor prioridad del worker). No escribe en tablas de otros módulos, no
 * llama a redes ni cobros. Todo texto de logs/mensajes pasa por RedactorLogs antes de salir.
 * Escribe un único archivo en storage/app/circuito-control/salud-ultima.json.
 */
class AuditarSaludCircuitoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const RUTA = 'circuito-control/salud-ultima.json';
    private const CANDADO = 'circuito-control-salud';

    public int $tries = 2;
    public int $timeout = 120;

    public function __construct()
    {
        $this->onQueue('default');
    }

    public function backoff(): int
    {
        return 30;
    }

    public function handle(): void
    {
        $lock = Cache::lock(self::CANDADO, $this->timeout + 30);
        if (! $lock->get()) {
            return;   // ya hay una corrida en curso
        }
        try {
            Storage::disk('local')->put(self::RUTA, json_encode(self::auditar(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } finally {
            $lock->release();
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::warning('control salud circuito: job fallido — ' . RedactorLogs::redactar($e->getMessage()));
    }

    /** @return array{generado_at:string,confirmados:array,sospechas:array,metricas:array} */
    public static function auditar(): array
    {
        $confirmados = [];
        $sospechas = [];
        $metricas = [];

        $metricas['jobs_pendientes_por_cola'] = DB::table('jobs')->select('queue', DB::raw('count(*) c'))->groupBy('queue')->pluck('c', 'queue')->all();
        $fallidos = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->orderByDesc('id')->limit(10)->get(['queue', 'failed_at', 'exception']);
        $metricas['jobs_fallidos_24h'] = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
        foreach ($fallidos as $f) {
            $confirmados[] = ['tipo' => 'job_fallido', 'cola' => $f->queue, 'cuando' => (string) $f->failed_at,
                'detalle' => RedactorLogs::redactar(mb_substr(strtok((string) $f->exception, "\n"), 0, 300))];
        }
        $viejos = DB::table('jobs')->where('available_at', '<', now()->subMinutes(30)->getTimestamp())->count();
        if ($viejos > 0) {
            $sospechas[] = ['tipo' => 'cola_atascada', 'detalle' => "$viejos jobs llevan >30 min disponibles sin tomarse (¿worker caído?)"];
        }

        $metricas['items_en_progreso'] = RoadmapItem::where('estado_aprobacion', 'en_progreso')->count();
        $viejosItems = RoadmapItem::where('estado_aprobacion', 'en_progreso')->where('claimed_at', '<', now()->subHours(3))->pluck('id')->all();
        foreach ($viejosItems as $id) {
            $sospechas[] = ['tipo' => 'item_en_progreso_antiguo', 'item' => $id, 'detalle' => 'en_progreso con reclamo de más de 3 h'];
        }

        $ramas = self::git(['for-each-ref', '--format=%(refname:short)', 'refs/heads/circuito/']);
        $metricas['ramas_circuito'] = $ramas === '' ? 0 : count(explode("\n", $ramas));
        $metricas['worktrees'] = substr_count(self::git(['worktree', 'list', '--porcelain']), 'worktree ');
        $prunable = substr_count(self::git(['worktree', 'list', '--porcelain']), 'prunable');
        if ($prunable > 0) {
            $confirmados[] = ['tipo' => 'worktree_huerfano', 'detalle' => "$prunable worktrees con directorio inexistente (git worktree prune)"];
        }

        return ['generado_at' => now()->toDateTimeString(), 'confirmados' => $confirmados, 'sospechas' => $sospechas, 'metricas' => $metricas];
    }

    private static function git(array $args): string
    {
        $p = new Process(array_merge(['git'], $args), base_path());
        $p->setTimeout(20);
        $p->run();

        return $p->isSuccessful() ? trim($p->getOutput()) : '';
    }
}
