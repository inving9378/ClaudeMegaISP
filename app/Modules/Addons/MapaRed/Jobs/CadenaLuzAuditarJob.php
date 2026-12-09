<?php

namespace App\Modules\Addons\MapaRed\Jobs;

use App\Modules\Addons\MapaRed\Console\CadenaLuzAuditarCommand;
use App\Modules\Addons\MapaRed\Services\CadenaLuzAuditoriaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * #2667 — corre la auditoría de la cadena de luz desde la pantalla («Correr auditoría ahora») en segundo plano.
 * SOLO LECTURA sobre el mapa: el único archivo que escribe es el resultado (el mismo del comando --json).
 * Va por TRAMOS de PON (≈1 s por PON) para no topar con el --timeout=90 del worker: cada tramo guarda su avance y
 * encola el siguiente; el último junta todo, lo ordena y publica el resultado.
 */
class CadenaLuzAuditarJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const PROGRESO = 'mapared/cadena-luz-progreso.json';

    public const PARCIAL = 'mapared/cadena-luz-parcial.json';

    public const TRAMO = 30;

    /** Minutos sin avance tras los cuales una corrida se da por interrumpida y se puede volver a lanzar. */
    public const VENCE_MIN = 15;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public string $corrida, public int $desde = 0)
    {
    }

    /** Estado de la corrida en curso (null si no hay o si ya venció). */
    public static function progreso(): ?array
    {
        $disco = Storage::disk('local');
        if (! $disco->exists(self::PROGRESO)) {
            return null;
        }
        $p = json_decode($disco->get(self::PROGRESO), true) ?: null;
        if (! $p || empty($p['actualizado_en']) || now()->diffInMinutes(\Carbon\Carbon::parse($p['actualizado_en'])) >= self::VENCE_MIN) {
            return null;
        }

        return $p;
    }

    /** Arranca una corrida nueva. Devuelve false si ya hay una en curso. */
    public static function iniciar(?int $usuarioId): bool
    {
        if (self::progreso()) {
            return false;
        }
        $corrida = (string) \Illuminate\Support\Str::uuid();
        $total = count(app(CadenaLuzAuditoriaService::class)->puertosPon());
        $disco = Storage::disk('local');
        $disco->put(self::PARCIAL, '[]');
        $disco->put(self::PROGRESO, json_encode([
            'corrida' => $corrida, 'hechos' => 0, 'total' => $total, 'usuario_id' => $usuarioId,
            'iniciado_en' => now()->toIso8601String(), 'actualizado_en' => now()->toIso8601String(),
        ]));
        self::dispatch($corrida, 0);

        return true;
    }

    public function handle(CadenaLuzAuditoriaService $svc): void
    {
        $disco = Storage::disk('local');
        $p = json_decode((string) $disco->get(self::PROGRESO), true) ?: [];
        if (($p['corrida'] ?? null) !== $this->corrida) {
            return; // otra corrida tomó el lugar (o se limpió): este tramo ya no aplica.
        }

        $puertos = $svc->puertosPon();
        $tramo = array_slice($puertos, $this->desde, self::TRAMO);
        $filas = array_merge(json_decode((string) $disco->get(self::PARCIAL), true) ?: [], $svc->auditar($tramo));
        $hechos = min(count($puertos), $this->desde + count($tramo));

        if ($hechos < count($puertos) && count($tramo) > 0) {
            $disco->put(self::PARCIAL, json_encode($filas, JSON_UNESCAPED_UNICODE));
            $disco->put(self::PROGRESO, json_encode(['hechos' => $hechos, 'total' => count($puertos), 'actualizado_en' => now()->toIso8601String()] + $p));
            self::dispatch($this->corrida, $hechos);

            return;
        }

        $filas = $svc->ordenar($filas);
        $disco->put(CadenaLuzAuditarCommand::ARCHIVO, json_encode([
            'calculado_en' => now()->toIso8601String(),
            'totales' => $svc->totales($filas),
            'filas' => $filas,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $disco->delete([self::PROGRESO, self::PARCIAL]);
    }

    public function failed(\Throwable $e): void
    {
        Log::warning('[#2667] auditoría de cadena de luz interrumpida: '.$e->getMessage());
        Storage::disk('local')->delete([self::PROGRESO, self::PARCIAL]);
    }
}
