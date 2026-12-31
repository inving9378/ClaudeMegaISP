<?php

namespace App\Modules\Addons\Roadmap\Services;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use Illuminate\Support\Carbon;
use App\Models\GeneralNotification;
use App\Models\User;
use App\Notifications\StandardNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Throwable;

/**
 * Limpieza de la Hoja de ruta — ritmo medido para no quemar el plan Max (reglas de Irving, 2026-10-30):
 *  a) máximo 6 terminales a la vez (y nunca más que el paralelismo configurado);
 *  b) si la cuota SEMANAL del plan pasa de 80 %, no se toman pendientes nuevos: lo que ya corre
 *     termina y se avisa en la bandeja de Irving;
 *  c) sin medición reciente de la cuota, se trabaja con 4 terminales y se dice que no hay medición.
 * La espera creciente tras vueltas vacías y el tope de 2 fallos viven en sus propias reglas
 * (`sqlElegibleParaPool`, `circuito:cerrar-vuelta`); aquí solo se decide cuántas terminales.
 */
class RitmoCircuitoService
{
    public const TOPE_TERMINALES = 6;
    /** Tope fijo del freno (#3077): el vigente sale de `umbralSemana()`; solo una autorización temporal lo sube. */
    public const UMBRAL_SEMANA  = 80;
    /** Tope temporal más alto que se puede autorizar («no subas el tope arriba de 88»). */
    public const TOPE_TEMPORAL_MAX = 88;
    public const SETTING_TEMPORAL  = 'circuito_ritmo_tope_temporal';
    public const SETTING_AVISADO   = 'circuito_ritmo_tope_avisado';
    public const SIN_MEDICION   = 4;
    public const HORAS_MEDICION_USABLE = 24;
    public const SETTING        = 'circuito_ritmo';
    public const AVISO_TITULO   = 'Aviso del circuito · cuota semanal del plan';

    public function __construct(private RoadmapCircuitoService $circuito, private CuotaPlanService $cuota)
    {
    }

    /**
     * Porcentaje de la cuota semanal arriba del cual no se toman pendientes nuevos.
     *
     * Regla fija (#3077, Irving 14-dic): el tope es 80. `config('circuito.ritmo.umbral_semana')` solo
     * puede BAJARLO. Subirlo exige una autorización temporal (`circuito:tope-cuota 88 --motivo=…`),
     * que vence sola al reiniciarse la semana de cuota o cuando el freno se reactiva con ella.
     */
    public function umbralSemana(): int
    {
        $t = $this->topeTemporal();

        return $t ? (int) $t['valor'] : $this->umbralBase();
    }

    /** El tope de siempre: 80, o menos si la configuración lo baja. Nunca más de 80. */
    public function umbralBase(): int
    {
        return max(0, min(self::UMBRAL_SEMANA, (int) config('circuito.ritmo.umbral_semana', self::UMBRAL_SEMANA)));
    }

    /**
     * La autorización temporal vigente (`valor`, `hasta`, `por`, `motivo`), o null. Si ya venció
     * (la semana de cuota se reinició), se borra y queda en el log: el tope vuelve solo a 80.
     */
    public function topeTemporal(): ?array
    {
        try {
            $v = DB::table('settings')->where('key', self::SETTING_TEMPORAL)->value('value');
        } catch (Throwable) {
            return null;
        }
        $t = $v ? json_decode((string) $v, true) : null;
        if (! is_array($t)) {
            return null;
        }
        $valor = (int) ($t['valor'] ?? 0);
        if (! empty($t['hasta']) && Carbon::parse($t['hasta'])->isFuture()
            && $valor > $this->umbralBase() && $valor <= self::TOPE_TEMPORAL_MAX) {
            return $t;
        }
        $this->quitarTopeTemporal('vencio', 'Se reinició la semana de cuota: el tope vuelve a ' . $this->umbralBase() . ' %.');

        return null;
    }

    /**
     * Autoriza un tope temporal (81 a 88) que vale SOLO hasta el próximo reinicio de la semana de cuota.
     *
     * @throws RuntimeException si el valor no cabe o no hay medición con la fecha del reinicio.
     */
    public function autorizarTopeTemporal(int $valor, string $por, string $motivo): array
    {
        $base = $this->umbralBase();
        if ($valor <= $base || $valor > self::TOPE_TEMPORAL_MAX) {
            throw new RuntimeException('El tope temporal va de ' . ($base + 1) . ' a ' . self::TOPE_TEMPORAL_MAX . ' %.');
        }
        $reinicia = ($this->cuota->leer()['semana'] ?? [])['reinicia'] ?? null;
        if (! $reinicia || ! Carbon::parse($reinicia)->isFuture()) {
            throw new RuntimeException('No hay medición de la cuota con la fecha del próximo reinicio: no se puede fijar hasta cuándo vale.');
        }
        $t = ['valor' => $valor, 'hasta' => Carbon::parse($reinicia)->toIso8601String(),
            'autorizado_at' => now()->toIso8601String(), 'por' => $por, 'motivo' => $motivo];
        DB::table('settings')->updateOrInsert(['key' => self::SETTING_TEMPORAL],
            ['value' => json_encode($t, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        Log::channel('roadmap_externo')->warning('ritmo-tope-temporal', ['evento' => 'autorizado'] + $t);

        return $t;
    }

    /** Quita la autorización temporal (a mano, al vencer o al reactivarse el freno). */
    public function quitarTopeTemporal(string $evento, string $motivo): bool
    {
        try {
            $n = DB::table('settings')->where('key', self::SETTING_TEMPORAL)->delete();
        } catch (Throwable) {
            return false;
        }
        if ($n) {
            Log::channel('roadmap_externo')->warning('ritmo-tope-temporal', ['evento' => $evento, 'motivo' => $motivo]);
        }

        return $n > 0;
    }

    /** @return array{max: int, motivo: string, texto: string, semana: ?int} */
    public function limite(): array
    {
        $tope = min(self::TOPE_TERMINALES, max(0, $this->circuito->getParalelismo()));
        $c    = $this->cuota->leer();
        $sem  = $c['semana'] ?? null;
        $pct  = $sem ? ($sem['reiniciada'] ? 0 : $sem['pct']) : null;   // ventana ya reiniciada = arranca de cero

        // Medición «vieja» (>60 min) pero de las últimas 24 h: se usa su porcentaje (conservador) antes de caer a SIN_MEDICION.
        $recienteUsable = $c !== null && $c['vieja'] && $pct !== null
            && Carbon::parse($c['medido_at'])->diffInHours(now()) < self::HORAS_MEDICION_USABLE;

        if ($c === null || ($c['vieja'] && ! $recienteUsable) || $pct === null) {
            return ['max' => min($tope, self::SIN_MEDICION), 'motivo' => 'sin_medicion', 'semana' => null, 'en_tope' => false,
                'texto' => 'No hay medición reciente de la cuota del plan: el circuito trabaja con '
                    . min($tope, self::SIN_MEDICION) . ' terminales hasta que la próxima vuelta la mida.'];
        }
        // #3077: el aviso es al llegar al tope fijo (80), aunque una autorización temporal deje seguir trabajando.
        $temporal = $this->topeTemporal();
        $base     = $this->umbralBase();
        $umbral   = $temporal ? (int) $temporal['valor'] : $base;
        $extra = ['en_tope' => $pct >= $base, 'umbral' => $umbral, 'umbral_base' => $base,
            'tope_temporal' => $temporal ? ['valor' => (int) $temporal['valor'], 'hasta' => $temporal['hasta']] : null,
            'reinicia' => $sem['reinicia'] ?? null, 'reinicia_texto' => $sem['reinicia_texto'] ?? null];
        if ($pct > $umbral) {
            return ['max' => 0, 'motivo' => 'cuota_alta', 'semana' => $pct] + $extra + [
                'texto' => "La cuota semanal del plan va en {$pct} %: no se toman pendientes nuevos y lo que ya corre "
                    . 'termina' . (! empty($sem['reinicia_texto']) ? "; se reinicia {$sem['reinicia_texto']}." : '.')];
        }

        return ['max' => $tope, 'motivo' => 'normal', 'semana' => $pct] + $extra + [
            'texto' => "Cuota semanal del plan en {$pct} %: hasta {$tope} terminales."];
    }

    /** Lo último que decidió el scheduler (para la Torre y Jarvis, sin recalcular). */
    public function ultimo(): ?array
    {
        $v = DB::table('settings')->where('key', self::SETTING)->value('value');

        return $v ? json_decode((string) $v, true) : null;
    }

    /**
     * Corre en cada tick del scheduler: guarda el límite vigente, abre o cierra el aviso en la
     * bandeja de Irving cuando la cuota semanal cruza el umbral y avisa al llegar al tope. Nunca lanza.
     */
    public function evaluar(): array
    {
        $l = $this->limite();
        try {
            // «Reactivación del freno» (#3077): si el freno se activa con un tope temporal, la autorización
            // se gasta y el tope vuelve a 80 sin esperar al reinicio de la semana.
            if ($l['motivo'] === 'cuota_alta' && ! empty($l['tope_temporal'])) {
                $this->quitarTopeTemporal('freno_reactivado', "La cuota llegó a {$l['semana']} % con el tope temporal de "
                    . $l['tope_temporal']['valor'] . ' %: el tope vuelve a ' . $this->umbralBase() . ' %.');
                $l = $this->limite();
            }
            DB::table('settings')->updateOrInsert(['key' => self::SETTING],
                ['value' => json_encode($l + ['at' => now()->toIso8601String()], JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
            $this->sincronizarAviso($l);
            $this->avisarTope($l);
        } catch (Throwable) {
        }

        return $l;
    }

    /**
     * Aviso (#3077) al llegar al tope fijo: una sola vez por semana de cuota, en la campana de los roles
     * de `circuito.ritmo.aviso_roles` y en el log. Solo avisa: el freno sigue siendo el único que detiene.
     */
    private function avisarTope(array $l): void
    {
        if (empty($l['en_tope'])) {
            return;
        }
        $clave = 'semana:' . ($l['reinicia'] ?? now()->format('o-W'));
        if (DB::table('settings')->where('key', self::SETTING_AVISADO)->value('value') === $clave) {
            return;
        }
        DB::table('settings')->updateOrInsert(['key' => self::SETTING_AVISADO], ['value' => $clave, 'updated_at' => now()]);
        Log::channel('roadmap_externo')->warning('ritmo-tope', ['semana' => $l['semana'], 'umbral' => $l['umbral'] ?? null]);
        $this->notificarTope($l);
    }

    private function notificarTope(array $l): void
    {
        $roles = array_values(array_filter((array) config('circuito.ritmo.aviso_roles', ['super-administrator'])));
        $usuarios = $roles ? User::role($roles)->get() : collect();
        if ($usuarios->isEmpty()) {
            return;
        }
        $base = $l['umbral_base'] ?? $this->umbralBase();
        $sigue = ! empty($l['tope_temporal'])
            ? "Hay un tope temporal de {$l['tope_temporal']['valor']} % autorizado: el circuito sigue trabajando hasta ese tope."
            : "Arriba del {$base} % el circuito ya no toma pendientes nuevos; lo que corre termina.";
        $nt = new GeneralNotification();
        $nt->priority    = 'Alta';
        $nt->title       = "Circuito: la cuota semanal del plan llegó al {$l['semana']} % (tope {$base} %)";
        $nt->description = $sigue . (! empty($l['reinicia_texto']) ? " La semana se reinicia {$l['reinicia_texto']}." : '');
        $nt->code        = 'circuito_cuota_tope';
        $nt->base_url    = '/releases';
        $nt->model       = 'CircuitoRitmo';
        $nt->save();
        Notification::send($usuarios, new StandardNotification($nt));
    }

    private function sincronizarAviso(array $l): void
    {
        $abierto = RoadmapItem::query()->where('title', 'like', self::AVISO_TITULO . '%')
            ->whereNotIn('estado_aprobacion', ['completado', 'cancelado', 'rechazado'])->first();

        if ($l['motivo'] === 'cuota_alta' && ! $abierto) {
            RoadmapItem::create([
                'title'       => self::AVISO_TITULO . " al {$l['semana']} %: tomas nuevas en pausa",
                'description' => $l['texto'] . ' El circuito retoma solo cuando la cuota baje del '
                    . $this->umbralSemana() . ' % (o al reiniciarse la semana). Si quieres que siga de todos modos, '
                    . 'corre `php artisan circuito:tope-cuota <porcentaje> --motivo="…"` (de 81 a 88; temporal hasta el reinicio de la semana).',
                'status'            => 'pending',
                'estado_aprobacion' => 'requiere_irving',
                'motivo_espera'     => 'decision',
                'nivel_riesgo'      => 'C',
                'priority'          => 'alta',
                'modulo'            => 'Roadmap / Circuito CC',
                'excluir_pool_automatico' => true,
            ]);

            return;
        }

        if ($l['motivo'] !== 'cuota_alta' && $abierto) {
            $abierto->log = array_merge($abierto->log ?: [], [[
                'ts' => now()->toIso8601String(), 'por' => 'ritmo-circuito', 'evento' => 'aviso_resuelto',
                'motivo' => 'La cuota bajó del umbral: el circuito volvió a tomar pendientes. ' . $l['texto'],
            ]]);
            $abierto->estado_aprobacion = 'cancelado';
            $abierto->save();
        }
    }
}
