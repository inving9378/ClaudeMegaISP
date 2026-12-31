<?php

namespace App\Modules\Addons\Roadmap\Console;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\MergeRunner;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

/**
 * SCHEDULER del Circuito en paralelo (#334 Fase 1). Corre on-box como meganet (cron cada minuto).
 * Lanza hasta N vueltas por-item concurrentes, cada una en su worktree (wt-1..wt-N), respetando:
 *  - Kill switch (#342): si pausado → no lanza nada.
 *  - Semáforo máx N (config circuito_paralelismo): un slot = un worktree con su flock wt-K.lock.
 *  - Pre-filtro conservador nivel-módulo (#334): no paraleliza dos items del mismo `modulo`
 *    (git serializa el merge como backstop para lo dudoso/null).
 *  - Anti-colisión (#341): solo toma items `tomablePorCircuito` (excluye en_progreso/bloqueados);
 *    RECLAMA atómico (aprobado_* → en_progreso) antes de lanzar (dos rondas no toman el mismo item).
 * Un solo scheduler a la vez (flock propio). Nunca push ni prod.
 *
 * #198 — `--item=N`: DESPACHO DIRIGIDO. Antes no había forma de decirle al circuito "corre ESTE
 * item ahora": ni este comando ni `circuito:claim-next` aceptaban un id, y el botón "Jalar
 * trabajo ahora" de la Torre solo adelantaba una corrida del picker (que siempre elegía por su
 * propia política — footprint/urgente/módulo-disjunto). Con `--item` se salta el picker para ESE
 * item puntual, pero NO sus guards: respeta la pausa, respeta los frenos por item (el mismo
 * `despachable()`/`motivoNoDespachable()` que usa la bandeja) y sella en el log del item que fue
 * un despacho DIRIGIDO y por quién — la vía deja de ser un puenteo manual sin rastro.
 *
 * #211 — `--once` (solo junto con `--item`): además de saltar el picker, corta el POOL CONTINUO
 * después de ese item — la vuelta no pide el siguiente. Sin `--once`, `--item` se comporta IGUAL
 * que siempre (elige el primero, pero el slot se mantiene lleno con lo que siga eligible). Es la
 * vía para verificar UN item puntual sin que el circuito se lleve trabajo ajeno detrás.
 */
class SchedulerCommand extends Command
{
    protected $signature = 'circuito:scheduler {--dry : solo reporta el plan, no lanza} {--item= : despacho DIRIGIDO de un item concreto (#198), salta el picker} {--once : junto con --item, corta el pool continuo tras ese item (#211)}';

    protected $description = 'Planifica y lanza N vueltas por-item en paralelo (#334 Fase 1).';

    private const RUNTIME = '/home/meganet/circuito';
    private const SCHED_LOCK = self::RUNTIME . '/scheduler.lock';
    private const SETTING_DESTRABE_BEAT = 'circuito_destrabe_bandeja_beat';

    public function handle(RoadmapCircuitoService $svc): int
    {
        if ($this->option('item') !== null) {
            return $this->despacharDirigido($svc, (int) $this->option('item'), (bool) $this->option('once'));
        }

        // Latido del SCHEDULER PRIMERO (antes del flock, SIEMPRE): así cada corrida del cron marca
        // "vivo" aunque otra instancia tenga el lock o esté pausado → cron_vivo confiable, sin falso
        // "cron detenido". Distingue "scheduler VIVO pero ocioso" de "cron MUERTO".
        if (! $this->option('dry')) {
            DB::table('settings')->updateOrInsert(['key' => 'circuito_scheduler_beat'], ['value' => (string) time(), 'updated_at' => now()]);
        }

        // Un solo scheduler a la vez.
        $lock = @fopen(self::SCHED_LOCK, 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            return self::SUCCESS;
        }

        try {
            // Kill switch: en pausa NO lanza nada (el dry-run sí muestra el plan, no ejecuta).
            if ($svc->isPaused() && ! $this->option('dry')) {
                return self::SUCCESS;
            }

            // #432 B1 — el scheduler es el ÚNICO despachador. Aquí (no en el viejo disparo-check
            // 1-a-la-vez, eliminado) drena la cola de merges y consume el disparo manual: el botón
            // "Disparar" solo adelanta esta corrida; el reparto real es SIEMPRE en paralelo abajo.
            if (! $this->option('dry')) {
                // #3971 — el drain corre en proceso aparte: antes tenía tomado scheduler.lock
                // (28 min con 13 ramas) y ninguna corrida repartía. El reparto sigue de inmediato.
                // #3511 — `circuito.drain_aparte`=false restaura el drain síncrono anterior.
                try {
                    if (config('circuito.drain_aparte', true)) {
                        $estado = app(MergeRunner::class)->lanzarDrainAparte();
                        $this->logCircuitoDespacho($estado === 'lanzado' ? 'drain lanzado aparte' : 'drain ya en curso');
                    } else {
                        app(MergeRunner::class)->drain();
                    }
                } catch (\Throwable $e) {
                    // un fallo de merge no tumba el scheduler; queda registrado en su propio log.
                }
                if ($svc->pendingDisparo()) {
                    $svc->clearDisparo();
                }

                // #438 — colisión EN VUELO: detecta footprint que se pisa entre dos items ya
                // despachados (el pre-filtro de módulo de abajo no lo puede ver) y reanuda a los
                // que ya quedaron libres (su "ganador" integró/salió de vuelo). Solo lee refs +
                // escribe el flag propio del perdedor; nunca toca un worktree ajeno ni mata nada
                // en vuelo. Un fallo aquí no tumba el scheduler.
                try {
                    $svc->detectarColisionesEnVuelo();
                    $svc->reanudarColisionesResueltas();
                } catch (\Throwable $e) {
                    // best-effort, igual que el drain de arriba.
                }

                // TORRE V2 — vuelta de Jarvis. Va ENGANCHADA aquí, y no en su propia línea de cron,
                // porque el scheduler ya es el único despachador (#432 B1) y corre cada minuto: un
                // cron paralelo abriría una segunda carrera sobre los mismos items.
                // Recoge consultas que quedaron colgadas (la terminal preguntó y se le acabó el
                // turno) y sella estimaciones. Best-effort: un fallo suyo no frena el reparto.
                try {
                    app(\App\Modules\Addons\Roadmap\Services\JarvisService::class)->tick();
                } catch (\Throwable $e) {
                    Log::channel('roadmap_externo')->warning('jarvis-tick-fallo', ['error' => $e->getMessage()]);
                }

                // #547 — DESTRABE automático: ver docblock de tickDestrabe() abajo.
                $this->tickDestrabe();

                // #559 — MOTOR DE AUDITORÍA CONTINUA. El generador de trabajo va enganchado aquí,
                // igual que Jarvis, y por el mismo motivo: el scheduler es el único despachador y
                // ya corre cada minuto; una línea de cron aparte abriría una segunda carrera sobre
                // los mismos items.
                //
                // Va ANTES de calcular slots libres a propósito: los items que genere quedan
                // disponibles para el reparto de ESTA MISMA vuelta, no de la siguiente.
                //
                // El propio servicio decide si toca correr (cola bajo el umbral + intervalo mínimo
                // + sus dos kill-switches), así que aquí no hay política: sólo la llamada.
                // Best-effort — que el generador falle nunca debe frenar el reparto.
                try {
                    $auditor = app(\App\Modules\Addons\Roadmap\Services\AuditorService::class);
                    if ($auditor->debeCorrer()['corre']) {
                        $r = $auditor->ciclo(true);
                        if ($r['creados']) {
                            Log::channel('roadmap_externo')->info('auditor-genero-trabajo', [
                                'creados' => count($r['creados']),
                            ]);
                        }
                    }
                } catch (\Throwable $e) {
                    Log::channel('roadmap_externo')->warning('auditor-fallo', ['error' => $e->getMessage()]);
                }

                // PIEZA 4 (#9990365) — si aun después del barrido de arriba la hambruna sigue viva
                // porque TODO lo encolado está atascado en dependencias que sólo Irving puede
                // cerrar (merge manual pendiente, o un "fantasma" completado sin `merge_commit`),
                // no dejarlo en silencio: escala a su bandeja con los bloqueadores concretos. Dedup
                // propio (misma huella que un gap cualquiera), así que este tick no repite nada
                // mientras el atasco no cambie. Best-effort, igual que los bloques de arriba.
                try {
                    $auditor->escalarCuelloBotellaSiAplica();
                } catch (\Throwable $e) {
                    Log::channel('roadmap_externo')->warning('auditor-cuello-botella-fallo', ['error' => $e->getMessage()]);
                }
            }

            // Limpieza de la Hoja de ruta — cuota del plan medida en las propias vueltas y ritmo
            // (cuántas terminales pueden tomar trabajo nuevo). Best-effort: sin medición, el ritmo
            // cae a su valor prudente (4), nunca a «sin límite».
            $ritmo = null;
            if (! $this->option('dry')) {
                try {
                    app(\App\Modules\Addons\Roadmap\Services\CuotaPlanService::class)->actualizarDesdeVueltas();
                    $ritmo = app(\App\Modules\Addons\Roadmap\Services\RitmoCircuitoService::class)->evaluar();
                } catch (\Throwable $e) {
                    Log::channel('roadmap_externo')->warning('ritmo-fallo', ['error' => $e->getMessage()]);
                }
            }
            $ritmo ??= app(\App\Modules\Addons\Roadmap\Services\RitmoCircuitoService::class)->limite();

            $n = $svc->getParalelismo();

            // Slots libres = worktrees wt-1..wt-N cuyo flock NO está tomado por una vuelta viva.
            $freeSlots = [];
            $busySlots = [];
            for ($k = 1; $k <= $n; $k++) {
                if ($this->slotFree("wt-{$k}")) {
                    $freeSlots[] = $k;
                } else {
                    $busySlots[] = $k;
                }
            }

            // #9990349 — detalle completo detrás de --dry o -v; sin ellos, a lo sumo el veredicto.
            $detallado = (bool) $this->option('dry') || $this->output->isVerbose();

            // RITMO: solo se lanzan vueltas nuevas hasta el tope vigente (contando las que ya corren).
            $permitidas = max(0, (int) $ritmo['max'] - count($busySlots));
            if (count($freeSlots) > $permitidas) {
                $freeSlots = array_slice($freeSlots, 0, $permitidas);
                if (! $freeSlots) {
                    $this->info('VEREDICTO: 0 vueltas — ritmo: ' . $ritmo['texto']);

                    return self::SUCCESS;
                }
            }

            if (! $freeSlots) {
                if ($detallado) {
                    $this->line("Slots libres: 0 de {$n} (todas ocupadas: wt-" . implode(', wt-', $busySlots) . ').');
                }
                $this->info('VEREDICTO: 0 vueltas — sin slots libres.');

                return self::SUCCESS;
            }

            // Items ejecutables módulo-disjuntos (excluye módulos en vuelo), hasta #slots libres.
            $modulosEnVuelo = $svc->modulosEnVuelo();
            $items = $svc->ejecutablesParalelo($modulosEnVuelo, count($freeSlots));
            if (! $items) {
                $this->reportarCeroDespacho($svc, $n, $freeSlots, $busySlots, $modulosEnVuelo, $detallado);
                if (! $this->option('dry')) {
                    $this->persistirOciosidad($freeSlots, $svc->diagnosticoCeroDespacho($modulosEnVuelo)['descartados']);
                }

                return self::SUCCESS;
            }

            $lanzados = [];
            $slotsUsados = [];
            foreach ($items as $i => $item) {
                if (! isset($freeSlots[$i])) {
                    break;
                }
                $slot = $freeSlots[$i];
                $id   = (int) $item['id'];

                if ($this->option('dry')) {
                    $this->line("PLAN: #{$id} (modulo=" . ($item['modulo'] ?: '—') . ") → slot wt-{$slot}");
                    $lanzados[] = $id;
                    continue;
                }

                // #546 — arranca el reloj de ETA en el MISMO instante que el lease (mismo UPDATE atómico).
                $nivel = DB::table('roadmap_items')->where('id', $id)->value('nivel_riesgo');
                $eta = $svc->estimarEtaTrabajo($item['modulo'] ?? null, $nivel);

                // RECLAMO atómico: solo si sigue aprobado_* o A-pendiente (evita doble-toma).
                // Sella la firma del worker (#334 A): quién lo tomó = el slot wt-{slot}.
                $claimed = DB::table('roadmap_items')
                    ->where('id', $id)
                    ->where(function ($q) {
                        $q->whereIn('estado_aprobacion', ['aprobado_claude', 'aprobado_revisor', 'aprobado_irving'])
                            ->orWhere(fn ($x) => $x->where('nivel_riesgo', 'A')->where('estado_aprobacion', 'pendiente_revision'));
                    })
                    // #507 sub-paso 3 — `claimed_at` sella el lease del slot (lo renueva el latido).
                    // ORDEN CRÍTICO (#646): `estado_previo_claim` va PRIMERO — MySQL evalúa el SET de
                    // izquierda a derecha y debe copiar el estado ANTES de pisarlo con en_progreso.
                    ->update(['estado_previo_claim' => DB::raw('estado_aprobacion'),
                        'estado_aprobacion' => 'en_progreso', 'worker_sid' => "wt-{$slot}",
                        'claimed_at' => now(), 'updated_at' => now(),
                        'trabajo_iniciado_at' => now(), 'eta_segundos' => $eta['eta_segundos'],
                        'eta_metodo' => $eta['eta_metodo']]);
                if ($claimed !== 1) {
                    continue; // ya lo tomó otro
                }

                $this->lanzarVueltaItem($id, $slot, false, $nivel);
                $lanzados[] = $id;
                $slotsUsados[] = $slot;
            }

            // #9990863 Fase 1 — caso PARCIAL: `ejecutablesParalelo()` devolvió menos items que
            // slots libres (p.ej. la ronda solo dejó pasar 1 por el tope de módulo o la regla del
            // footprint desconocido "va solo"). Antes esas terminales sobrantes quedaban ociosas
            // SIN NINGÚN registro — ni siquiera el veredicto de `reportarCeroDespacho()`, que solo
            // corre cuando `$items` viene vacío. Es la causa más probable del síntoma reportado
            // (169+27 items aprobados, 5 de 6 terminales ociosas): hay candidatos, pero la ronda
            // deliberadamente no los reparte todos.
            if (! $this->option('dry')) {
                $ociosos = array_values(array_diff($freeSlots, $slotsUsados));
                if ($ociosos) {
                    $this->persistirOciosidad($ociosos, $svc->diagnosticoCeroDespacho($modulosEnVuelo)['descartados']);
                }
            }

            $this->info(($this->option('dry') ? 'DRY ' : '') . 'Scheduler: ' . count($lanzados)
                . ' vuelta(s) para items [' . implode(',', $lanzados) . '] en slots libres ' . implode(',', $freeSlots) . '.');

            return self::SUCCESS;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * #547 — DESTRABE automático de la bandeja: corre `circuito:destrabar-bandeja --apply`, que
     * auto-mergea lo verificado y reversible, auto-decide lo ya contestado/mecánico y consolida
     * lo estratégico (#566 E1/E2/E4). Antes de esto el comando existía pero nada lo llamaba —
     * items terminados + decididos se quedaban parqueados en `esperando_merge_irving` para
     * siempre. Va aquí, no en su propia línea de crontab, por la misma razón que Jarvis y el
     * Auditor arriba: el scheduler ya es el único despachador (#432 B1); una línea aparte abriría
     * una segunda carrera sobre los mismos items. Throttle propio (config
     * `circuito.jarvis.destrabe_bandeja`) para no re-escanear cada minuto sin necesidad — el cap
     * de auto-merges por CICLO ya acota el daño de cada corrida, esto solo acota la frecuencia.
     * Best-effort: un fallo aquí nunca debe frenar el reparto.
     */
    private function tickDestrabe(): void
    {
        if (! (bool) config('circuito.jarvis.destrabe_bandeja.enabled', true)) {
            return;
        }

        $intervalo = max(1, (int) config('circuito.jarvis.destrabe_bandeja.intervalo_minutos', 5));
        $ultima    = DB::table('settings')->where('key', self::SETTING_DESTRABE_BEAT)->value('value');
        if ($ultima !== null && (time() - (int) $ultima) < $intervalo * 60) {
            return;
        }

        try {
            $rc = Artisan::call('circuito:destrabar-bandeja', [
                '--apply' => true,
                '--limit' => (int) config('circuito.jarvis.destrabe_bandeja.limit', 120),
            ]);
            DB::table('settings')->updateOrInsert(
                ['key' => self::SETTING_DESTRABE_BEAT],
                ['value' => (string) time(), 'updated_at' => now()]
            );

            // Una corrida BUENA tiene que borrar la marca de fallo, o el panel sigue pintando en
            // rojo un motor ya sano — la misma mentira que este registro vino a evitar, al revés.
            // `sellarLatido()` haría esto solo, pero corta antes en los procesos con
            // `formato => unix` (sellan su propio reloj, como éste), así que el punto es aquí.
            // Va atado al exit code y a ESTA corrida, que es la real (`--apply`): un dry-run no
            // puede borrar un fallo de verdad.
            if ($rc === 0) {
                app(RoadmapCircuitoService::class)->limpiarFallo('circuito:destrabar-bandeja');
            }
        } catch (\Throwable $e) {
            // Tragarse la excepción para no frenar el reparto ES CORRECTO y no cambia. Lo que
            // faltaba era que el fallo tuviera DÓNDE VERSE: `roadmap_externo` es una manguera y
            // aquí se perdieron 11,600 fallos en ocho días. `sellarFallo` lo pone en el panel.
            Log::channel('roadmap_externo')->warning('destrabe-bandeja-fallo', ['error' => $e->getMessage()]);
            try {
                app(\App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService::class)
                    ->sellarFallo('circuito:destrabar-bandeja', $e->getMessage());
            } catch (\Throwable) {
            }
        }
    }

    /**
     * #9990349 — hace VISIBLE por qué el reparto decidió despachar CERO pese a tener slot(s)
     * libre(s). Sin `--dry`/`-v` sólo imprime el VEREDICTO (una línea): el detalle completo no
     * debe llenar el log del cron cada minuto. No cambia qué se despacha ni el orden — sólo
     * reporta lo que `RoadmapCircuitoService::diagnosticoCeroDespacho()` ya reconstruyó.
     */
    private function reportarCeroDespacho(
        RoadmapCircuitoService $svc,
        int $n,
        array $freeSlots,
        array $busySlots,
        array $modulosEnVuelo,
        bool $detallado
    ): void {
        $diag        = $svc->diagnosticoCeroDespacho($modulosEnVuelo);
        $descartados = $diag['descartados'];

        if ($detallado) {
            $this->line('Slots libres: ' . count($freeSlots) . " de {$n} (wt-" . implode(', wt-', $freeSlots) . ').'
                . ($busySlots ? ' Ocupados: wt-' . implode(', wt-', $busySlots) . '.' : ''));
            $this->line("Candidatos abiertos: {$diag['candidatos']}. Despachables (regla de item): {$diag['despachables']}.");

            if (! $descartados) {
                $this->line('Sin candidatos frenados: no hay trabajo pendiente ahora mismo.');
            }
            foreach ($descartados as $d) {
                $mod = $d['modulo'] ? " (modulo={$d['modulo']})" : '';
                $this->line("  #{$d['id']}{$mod} — {$d['motivo']}");
            }
        }

        if (! $descartados) {
            $this->info('VEREDICTO: 0 vueltas — no hay candidatos pendientes.');

            return;
        }

        $conteo = [];
        foreach ($descartados as $d) {
            $conteo[$d['codigo']] = ($conteo[$d['codigo']] ?? 0) + 1;
        }
        $resumen = [];
        foreach ($conteo as $codigo => $veces) {
            $resumen[] = "{$codigo}×{$veces}";
        }
        $this->info('VEREDICTO: 0 vueltas — ' . count($descartados) . ' candidato(s), todos frenados por: '
            . implode(', ', $resumen) . '.');
    }

    /**
     * #9990863 Fase 1 — una línea por terminal OCIOSA (slot libre que este ciclo NO recibió
     * trabajo) en el canal `circuito_despacho`, con el código y motivo REAL que ya calcula
     * `RoadmapCircuitoService::diagnosticoCeroDespacho()` (#9990349) — no se inventa una taxonomía
     * nueva encima de la que el despachador ya usa para decidir. `$descartados` puede traer menos
     * o más entradas que `$slotsOciosos` (un mismo candidato descartado puede "cubrir" la razón de
     * varias terminales igual de ociosas); se reparte 1:1 por posición y, si se agotan los
     * descartados antes que las terminales, el resto se marca `sin_candidatos` (ya no queda ningún
     * item elegible tras el reparto de esta ronda).
     *
     * @param array<int,int> $slotsOciosos números de worktree (wt-K) sin trabajo asignado este ciclo
     * @param array<int,array{id:int,modulo:?string,codigo:string,motivo:string}> $descartados
     */
    private function persistirOciosidad(array $slotsOciosos, array $descartados): void
    {
        foreach (array_values($slotsOciosos) as $i => $slot) {
            $d = $descartados[$i] ?? null;
            $linea = $d
                ? sprintf('#%d%s — %s: %s', $d['id'], $d['modulo'] ? " (modulo={$d['modulo']})" : '', $d['codigo'], $d['motivo'])
                : 'sin_candidatos: no queda ningún item elegible tras el reparto de esta ronda.';
            $this->logCircuitoDespacho("wt-{$slot} ociosa: {$linea}");
        }
    }

    /**
     * #9991025 — único punto que escribe al canal `circuito_despacho` (config/logging.php:91-96).
     * Este checkout puede tener un `config/logging.php` desincronizado (worktree viejo, deploy a
     * medias) donde el canal no existe: `Log::channel()` en ese caso lanza `InvalidArgumentException`
     * y tumbaría TODO `schedule:run` (el caller, `handle()`, no envuelve estas llamadas en try/catch
     * — cron cada minuto). Por eso se valida antes de escribir y, si falta, se deja constancia
     * RUIDOSA en el canal default (nunca silenciosa) sin arriesgar el resto del scheduler: el
     * `RuntimeException` se lanza y se captura en el mismo método (try/catch local), solo para
     * adjuntar su traza al log de error — nunca se propaga al caller.
     */
    private function logCircuitoDespacho(string $mensaje): void
    {
        if (config('logging.channels.circuito_despacho') === null) {
            try {
                throw new \RuntimeException(
                    'canal circuito_despacho no configurado en este checkout — diagnóstico de despacho perdido: ' . $mensaje
                );
            } catch (\RuntimeException $e) {
                Log::error($e->getMessage(), [
                    'cwd' => getcwd(),
                    'branch' => $this->branchActualBarato(),
                    'trace' => $e->getTraceAsString(),
                ]);
            }

            return;
        }

        Log::channel('circuito_despacho')->info($mensaje);
    }

    /** Branch actual vía git, solo para el mensaje de error de arriba — best-effort, nunca tumba. */
    private function branchActualBarato(): ?string
    {
        exec('git rev-parse --abbrev-ref HEAD 2>/dev/null', $salida, $codigo);

        return ($codigo === 0 && $salida) ? trim($salida[0]) : null;
    }

    /** ¿El slot (worktree) está libre? = su flock no lo tiene una vuelta viva. */
    private function slotFree(string $sid): bool
    {
        $path = self::RUNTIME . "/{$sid}.lock";
        $f = @fopen($path, 'c');
        if (! $f) {
            return false;
        }
        $free = flock($f, LOCK_EX | LOCK_NB);
        if ($free) {
            flock($f, LOCK_UN);
        }
        fclose($f);

        return $free;
    }

    /**
     * #9990302 — segundero del guard de vida máxima por nivel_riesgo (decisión de Irving en
     * #9990295, q2 opción 2: A=10min/B=20min/C=45min). Nivel desconocido/null cae al default
     * histórico de nivel A (600s) — ver el docblock de `config('circuito.vida_maxima')`.
     * #9990338 — lógica movida a RoadmapCircuitoService::vidaMaximaSegundos() (mismo punto de
     * verdad que usan ahora EstimadorTiempo y buildSesion); este método queda como delegado fino
     * para no romper las llamadas internas de esta clase.
     */
    private static function vidaMaximaSegundos(?string $nivelRiesgo): int
    {
        return RoadmapCircuitoService::vidaMaximaSegundos($nivelRiesgo);
    }

    /** Lanza vuelta.sh en modo por-item, detached, en el worktree del slot. */
    private function lanzarVueltaItem(int $itemId, int $slot, bool $once = false, ?string $nivelRiesgo = null): void
    {
        $script  = base_path('deploy/circuito/vuelta.sh');
        $wt      = self::RUNTIME . "/wt-{$slot}";
        $sid     = "wt-{$slot}";
        $timeout = self::vidaMaximaSegundos($nivelRiesgo);
        $grace   = (int) config('circuito.vida_maxima.grace_seg', 30);
        $env     = sprintf(
            'CIRCUITO_ITEM=%d CIRCUITO_WT=%s CIRCUITO_SID=%s CIRCUITO_TIMEOUT=%d CIRCUITO_VIDA_MAXIMA_GRACE=%d',
            $itemId, escapeshellarg($wt), escapeshellarg($sid), $timeout, $grace
        );
        // #211 — modo dirigido de una sola vuelta: el item ya se sella como despacho_dirigido en
        // el log (claimNextParalelo); esto además le dice al wrapper que no encadene el siguiente.
        if ($once) {
            $env .= ' CIRCUITO_ONCE=1';
        }
        // #9990293 — cron-wrap.sh invoca `php artisan` dentro de `$(...)` (sustitución de
        // comando de bash), que abre una pipe cuyo extremo de escritura este proceso PHP
        // hereda. `proc_open` (bajo `Process::fromShellCommandline`) no cierra por sí solo
        // los fds >2 heredados al lanzar el hijo, así que ese fd de la pipe se propaga a
        // setsid/nohup/timeout/claude — y mientras la vuelta siga viva, cron-wrap.sh queda
        // bloqueado en `pipe_read` esperando un EOF que nunca llega, aunque su `php artisan`
        // ya haya terminado. `exec N>&-` cierra esos fds en el `sh -c` intermedio ANTES del
        // `setsid nohup ...`, así el hijo detached ya no los hereda. Cerrar un fd que no está
        // abierto no falla (verificado con dash, el shell real de `/bin/sh` aquí).
        $cierraFds = 'exec 3>&- 4>&- 5>&- 6>&- 7>&- 8>&- 9>&- 2>/dev/null';
        $cmd    = "{$cierraFds}; setsid nohup env {$env} " . escapeshellarg($script) . ' >/dev/null 2>&1 &';
        // #2561 — Sin env explícito, Symfony Process hereda $_SERVER+$_ENV+getenv() de este PHP, que ya
        // cargó el .env del checkout principal: la terminal arrancaba con DB_DATABASE=megaisp,
        // APP_ENV=local, etc. exportados, y como Dotenv es inmutable el `.env.testing` del slot se
        // ignoraba con `--env=testing`. Quitamos del entorno heredado SOLO las claves que define el
        // .env principal (false = unset en Symfony Process); el `php artisan` del slot las vuelve a
        // leer de su propio .env (symlink al principal) o del .env.testing si se pide. vuelta.sh no
        // lee ninguna de esas claves (sus CIRCUITO_* van por $env arriba; ANTHROPIC_* ya las borra).
        $p = Process::fromShellCommandline($cmd, base_path(), self::envSinClavesDelDotenv());
        $p->run();
    }

    /**
     * #2561 — Mapa clave => false de cada variable definida en el .env principal, para que
     * Symfony Process NO la herede al lanzar vuelta.sh. Si el .env no se puede leer, no quita nada
     * (comportamiento previo).
     *
     * @return array<string,false>
     */
    private static function envSinClavesDelDotenv(): array
    {
        $ruta = base_path('.env');
        if (! is_readable($ruta)) {
            return [];
        }
        try {
            $claves = array_keys(\Dotenv\Dotenv::parse((string) file_get_contents($ruta)));
        } catch (\Throwable $e) {
            Log::warning('circuito: no se pudo leer el .env para limpiar el entorno de vuelta.sh (#2561)', ['error' => $e->getMessage()]);

            return [];
        }

        return array_fill_keys($claves, false);
    }

    /**
     * #198 — DESPACHO DIRIGIDO: `--item=N` saltándose el picker (`ejecutablesParalelo`). Reclama
     * ESE item concreto para el primer slot libre, con el MISMO candado atómico y los MISMOS
     * frenos por item que el reclamo normal (delega en `claimNextParalelo`, que ya los aplica) —
     * lo único que cambia es la SELECCIÓN. Deliberadamente NO reaplica el pre-filtro
     * módulo-disjunto/footprint-desconocido de `ejecutablesParalelo()` (esa es una regla de la
     * RONDA del picker, no del item): si el operador pide este item a propósito, corre; el
     * backstop real contra colisiones sigue siendo git al mergear + `detectarColisionesEnVuelo()`.
     * Usa el flock del scheduler (bloqueante: es una acción puntual, puede esperar el segundo que
     * tarde una ronda de cron en curso) para no pisar el slot libre que esa ronda esté por tomar.
     */
    private function despacharDirigido(RoadmapCircuitoService $svc, int $itemId, bool $once = false): int
    {
        if ($svc->isPaused()) {
            $this->error('El circuito está en pausa (kill switch). No se despacha nada — reanúdalo primero.');

            return self::FAILURE;
        }

        $item = RoadmapItem::find($itemId);
        if (! $item) {
            $this->error("Item #{$itemId} no existe.");

            return self::FAILURE;
        }

        $esDespachable = RoadmapItem::query()->whereKey($itemId)->despachable()->exists();
        if (! $esDespachable) {
            $motivo = $item->motivoNoDespachable(false);
            $this->error("Item #{$itemId} no es despachable ahora mismo: " . ($motivo['error'] ?? 'sin motivo determinado') . '.');

            return self::FAILURE;
        }

        $lock = @fopen(self::SCHED_LOCK, 'c');
        if (! $lock || ! flock($lock, LOCK_EX)) {
            $this->error('No se pudo tomar el candado del scheduler.');

            return self::FAILURE;
        }

        try {
            $n = $svc->getParalelismo();
            $slot = null;
            for ($k = 1; $k <= $n; $k++) {
                if ($this->slotFree("wt-{$k}")) {
                    $slot = $k;
                    break;
                }
            }
            if ($slot === null) {
                $this->error("No hay ningún slot libre ahora mismo (las {$n} terminales están ocupadas). Reintenta en unos segundos.");

                return self::FAILURE;
            }

            if ($this->option('dry')) {
                $modo = $once ? 'despacho dirigido, once' : 'despacho dirigido';
                $this->line("PLAN: #{$itemId} → slot wt-{$slot} ({$modo}).");

                return self::SUCCESS;
            }

            $sid = "wt-{$slot}";
            $reclamado = $svc->claimNextParalelo($sid, $itemId, 'scheduler-item', $once);
            if ($reclamado !== $itemId) {
                $this->error("No se pudo reclamar #{$itemId}: otra terminal lo tomó justo ahora, o dejó de ser elegible.");

                return self::FAILURE;
            }

            $this->lanzarVueltaItem($itemId, $slot, $once, $item->nivel_riesgo);
            $this->info("Despacho dirigido: #{$itemId} → slot {$sid}" . ($once ? ' (once: no encadena el siguiente).' : '.'));

            return self::SUCCESS;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
