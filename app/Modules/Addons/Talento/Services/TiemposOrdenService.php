<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\Task;
use App\Modules\Addons\Talento\Models\TalentoOrdenTiempo;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * 2-dic-2026 (jefe de planta externa): «que yo estime cuánto van a tardar y ver lo que de verdad tardaron».
 *
 * El reloj de una orden son tramos por persona (talento_orden_tiempos): se abre al iniciarla o continuarla y se cierra
 * al pausarla, cerrarla, empezar otra orden, empezar un trayecto o terminar su día. Una persona trabaja una orden a la
 * vez: abrir un tramo cierra el que tuviera abierto en otra. El tiempo real de la orden es la unión de los tramos de
 * todos (si van tres juntos dos horas, son dos horas, no seis); así una orden de varios días no cuenta las noches.
 */
class TiemposOrdenService
{
    public static function disponible(): bool
    {
        return Schema::hasTable('talento_orden_tiempos');
    }

    /** Empieza (o sigue) a correr el reloj de esta persona en la orden. */
    public function abrir(Task $task, int $userId, ?Carbon $at = null): void
    {
        if (! self::disponible()) {
            return;
        }
        $at ??= now();
        $abierto = TalentoOrdenTiempo::where('user_id', $userId)->whereNull('fin_at')->get();
        if ($abierto->contains(fn ($t) => (int) $t->tarea_id === (int) $task->id)) {
            return;
        }
        $this->cerrarTramos($abierto, $at, 'otra_orden');
        // Llegó a la orden: termina el trayecto que traía.
        app(TrayectosService::class)->terminarAbierto($userId, $at, 'orden', $task);
        TalentoOrdenTiempo::create(['tarea_id' => $task->id, 'user_id' => $userId, 'inicio_at' => $at]);
    }

    /**
     * 25-dic-2026 (planta externa): un cierre que sube tarde (sin señal) deja el reloj de la orden hasta la hora del cierre;
     * lo que corrió después, hasta que inició otra orden, era el trayecto (TrayectosService::alCerrarOrden).
     *
     * @return int[] los usuarios a los que se les recortó
     */
    public function recortarAlCierre(Task $task, Carbon $at): array
    {
        if (! self::disponible()) {
            return [];
        }
        $tramos = TalentoOrdenTiempo::where('tarea_id', $task->id)->where('inicio_at', '<', $at)->where('fin_at', '>', $at)->get();
        foreach ($tramos as $t) {
            $t->update(['fin_at' => $at, 'fin_motivo' => 'cierre']);
        }

        return $tramos->pluck('user_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** Detiene el reloj de esta persona en la orden. */
    public function pausar(Task $task, int $userId, string $motivo = 'pausa', ?Carbon $at = null): void
    {
        if (! self::disponible()) {
            return;
        }
        $this->cerrarTramos(TalentoOrdenTiempo::where('tarea_id', $task->id)->where('user_id', $userId)->whereNull('fin_at')->get(), $at ?? now(), $motivo);
    }

    /** Detiene el reloj de todos en la orden (al cerrarla o al regresarla al supervisor). */
    public function detenerOrden(Task $task, string $motivo, ?Carbon $at = null): void
    {
        if (! self::disponible()) {
            return;
        }
        $this->cerrarTramos(TalentoOrdenTiempo::where('tarea_id', $task->id)->whereNull('fin_at')->get(), $at ?? now(), $motivo);
    }

    /** Detiene lo que esta persona tuviera corriendo (al terminar su día o empezar un trayecto). */
    public function detenerDe(int $userId, string $motivo, ?Carbon $at = null): void
    {
        if (! self::disponible()) {
            return;
        }
        $this->cerrarTramos(TalentoOrdenTiempo::where('user_id', $userId)->whereNull('fin_at')->get(), $at ?? now(), $motivo);
    }

    /**
     * Minutos reales: la unión de los tramos (los abiertos, hasta $hasta). Null si nunca corrió el reloj.
     * Con $recortar (25-dic-2026, cierre de planta externa) nada cuenta después de $hasta, como queda con recortarAlCierre.
     */
    public function minutosReales(Task $task, ?Carbon $hasta = null, bool $recortar = false): ?int
    {
        if (! self::disponible()) {
            return null;
        }
        $tramos = TalentoOrdenTiempo::where('tarea_id', $task->id)->get(['inicio_at', 'fin_at']);
        if ($tramos->isEmpty()) {
            return null;
        }
        $hasta ??= now();

        return self::minutosUnion($tramos
            ->map(fn ($t) => [$t->inicio_at, $t->fin_at === null || ($recortar && $t->fin_at->greaterThan($hasta)) ? $hasta : $t->fin_at])
            ->filter(fn ($r) => ! $recortar || $r[0]->lessThan($hasta)));
    }

    /**
     * Minutos de la unión de intervalos [inicio, fin] (Carbon): lo que se encima cuenta una vez.
     *
     * @param  iterable<array{0: Carbon, 1: Carbon}>  $intervalos
     */
    public static function minutosUnion(iterable $intervalos): int
    {
        $lista = collect($intervalos)->filter(fn ($i) => $i[1]->greaterThan($i[0]))->sortBy(fn ($i) => $i[0]->getTimestamp())->values();
        $segundos = 0;
        $ini = null;
        $fin = null;
        foreach ($lista as [$a, $b]) {
            if ($fin === null || $a->greaterThan($fin)) {
                if ($fin !== null) {
                    $segundos += $fin->getTimestamp() - $ini->getTimestamp();
                }
                [$ini, $fin] = [$a, $b];
            } elseif ($b->greaterThan($fin)) {
                $fin = $b;
            }
        }
        if ($fin !== null) {
            $segundos += $fin->getTimestamp() - $ini->getTimestamp();
        }

        return intdiv($segundos, 60);
    }

    /** ¿Ya se pasó de lo estimado? (sin estimado, nunca) */
    public function excedido(Task $task, ?int $minutosReales): bool
    {
        return $task->estimado_minutos !== null && $minutosReales !== null && $minutosReales > (int) $task->estimado_minutos;
    }

    /**
     * Lo que la app muestra de la orden: estimado, lo que lleva y si a esta persona le corre el reloj.
     *
     * @return array{estimado_min: ?int, real_min: ?int, corriendo: bool, desde: ?string, pausada: bool, motivo_excedido: ?string}
     */
    public function resumen(Task $task, ?int $userId): array
    {
        $mio = self::disponible() && $userId
            ? TalentoOrdenTiempo::where('tarea_id', $task->id)->where('user_id', $userId)->whereNull('fin_at')->first()
            : null;
        $alguienCorre = self::disponible() && TalentoOrdenTiempo::where('tarea_id', $task->id)->whereNull('fin_at')->exists();
        $real = $task->minutos_reales ?? $this->minutosReales($task);

        return [
            'estimado_min'    => $task->estimado_minutos !== null ? (int) $task->estimado_minutos : null,
            'real_min'        => $real,
            'corriendo'       => $mio !== null,
            'desde'           => $mio?->inicio_at?->toIso8601String(),
            // En curso, ya corrió el reloj y ahorita nadie la trabaja.
            'pausada'         => $task->status === 'InProgress' && $real !== null && ! $alguienCorre,
            'motivo_excedido' => $task->motivo_excedido,
        ];
    }

    private function cerrarTramos($tramos, Carbon $at, string $motivo): void
    {
        foreach ($tramos as $t) {
            $t->update(['fin_at' => $at->greaterThan($t->inicio_at) ? $at : $t->inicio_at, 'fin_motivo' => $motivo]);
        }
    }
}
