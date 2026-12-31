<?php

namespace App\Modules\Addons\Roadmap\Services;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

/**
 * Runner de MERGE del Circuito (#334 F0-fix). Ejecuta el merge REAL de las ramas de item a `main`.
 *
 * POR QUÉ existe: la Torre corre como www-data (php-fpm), que NO puede escribir `.git` (objetos/refs
 * los creó el ejecutor=meganet, sin group-write para www-data) → un merge desde la Torre fallaba en
 * SILENCIO. Solución: la Torre ENCOLA (RoadmapCircuitoService::enqueueMerge) y ESTE runner, corriendo
 * on-box como meganet, drena la cola.
 *
 * #9990644 (Fase A de #9990640) — el runner YA NO corre en /var/www/megaisp (`base_path()`), el
 * checkout COMPARTIDO donde Irving o cualquier sesión humana pueden tener una rama de trabajo
 * checada a mano: un `git checkout main` ahí les movía el HEAD por debajo (incidente 2026-09-08).
 * Ahora corre en un worktree DEDICADO y EXCLUSIVO (`workDir()` = MERGE_WORKTREE, aprovisionado con
 * `circuito:provision-worktree`, mismo patrón que los wt-K de las terminales) donde NADA MÁS
 * escribe jamás. Ahí el merge SIEMPRE ocurre con HEAD detached en el tip de `main` (nunca lo
 * "adopta" como rama propia — `main` sigue atado a /var/www/megaisp, git no permite la misma rama
 * checada en dos worktrees), y al aterrizar bien se avanza `refs/heads/main` con `update-ref`
 * (operación de plumbing que SÍ puede mover una rama aunque esté checada en otro worktree —
 * `git branch -f` NO puede, lo bloquea; verificado empíricamente antes de escribir esto). Tras
 * avanzar main, `syncCheckoutPrincipal()` intenta reflejarlo en /var/www/megaisp de forma
 * BEST-EFFORT y SIN TOCAR nada si ese checkout no está en `main` o tiene cambios sin commitear
 * (así una rama ajena checada ahí nunca se toca, ni se pierde trabajo sin commitear).
 *
 * Garantías (lo que pidió Irving):
 *  - Corre en su worktree dedicado y exclusivo — resuelto por `workDir()` (ver arriba, #9990644).
 *  - SERIALIZADO: flock('merge.lock') → un merge a la vez, aunque lo llamen varios pickers.
 *  - Verificación de REGRESIÓN antes de aplicar: merge en 2 fases (--no-commit → verifica → commit).
 *  - Fallo (conflicto/regresión/permiso) → ABORTA, deja main intacto, escala el item a requiere_irving
 *    y GUARDA el error (mergeResult) para que la Torre lo MUESTRE. Nunca silencioso.
 *  - Kill switch (#9990640/#9990643, 2026-09-09 — REVIERTE la decisión previa de que "los merges
 *    se drenan siempre"): `drain()` respeta `isPaused()` DENTRO de sí mismo, justo tras tomar el
 *    flock. Antes solo `SchedulerCommand` chequeaba la pausa antes de llamar a `drain()`; el
 *    escape-hatch manual `circuito:merge-run` (`MergeRunCommand`) llamaba a `drain()` directo sin
 *    checar nada, así que con el freno puesto un operador podía seguir mergeando a mano — pasó de
 *    verdad en el incidente del 2026-09-08. Con el guard adentro, CUALQUIER caller (presente o
 *    futuro) queda protegido sin depender de que recuerde el chequeo.
 */
class MergeRunner
{
    protected const LOCK = '/home/meganet/circuito/merge.lock';

    /**
     * #9990466 — candado DEDICADO del rebuild post-merge (distinto de `LOCK` de arriba, que sólo
     * serializa el DRAIN de merges, y distinto del semáforo de `deploy/circuito/npm-build.sh`, que
     * limita cuántos `npm run` corren a la vez en el box). Evita que dos disparos de rebuild
     * detached se pisen y dejen el manifest a medio escribir; no bloquea el despacho porque nadie
     * más lo toma.
     */
    protected const BUILD_LOCK = '/home/meganet/circuito/rebuild-post-merge.lock';

    /**
     * #9990644 — worktree DEDICADO y EXCLUSIVO del runner (nunca /var/www/megaisp compartido).
     * Aprovisionado (idempotente) con `circuito:provision-worktree --path=... --base=main`, mismo
     * mecanismo que los wt-K de las terminales del circuito (detached, vendor copiado, .env/
     * node_modules symlinkeados). Ruta decidida por Irving (item #9990644, pregunta q3).
     */
    protected const PRUEBA_RENDIMIENTO_MAPARED = 'tests/Feature/MapaRed/RendimientoApiTest.php';

    protected const MERGE_WORKTREE = '/home/meganet/worktrees/merge-runner';

    public function __construct(
        private RoadmapCircuitoService $svc,
        private JarvisIndiceService $jarvisIndice,
    ) {
    }

    /**
     * #2562 — ruta del candado de mezcla. En vivo es siempre `LOCK`; solo las pruebas fijan
     * `config(['circuito.merge_lock' => <tmp>])` para no chocar con una mezcla real en curso
     * (antes las pruebas MergeRunner* fallaban cada vez que alguien tenía tomado merge.lock).
     */
    protected function rutaLock(): string
    {
        return (string) (config('circuito.merge_lock') ?: self::LOCK);
    }

    /** #2562 — igual que rutaLock(), para el candado del rebuild post-merge. */
    protected function rutaBuildLock(): string
    {
        return (string) (config('circuito.rebuild_lock') ?: self::BUILD_LOCK);
    }

    /** #3971 — ¿hay un drain vivo? (sonda no bloqueante del candado de mezcla; no lo retiene). */
    public function drainEnCurso(): bool
    {
        $rutaLock = $this->rutaLock();
        @mkdir(dirname($rutaLock), 0775, true);
        $lock = @fopen($rutaLock, 'c');
        if (! $lock) {
            return false;
        }
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);

            return true;
        }
        flock($lock, LOCK_UN);
        fclose($lock);

        return false;
    }

    /**
     * #3971 — pide un drain SIN esperarlo: proceso aparte (`circuito:merge-run`), para que el
     * scheduler no retenga `scheduler.lock` mientras se mezcla la cola. `drain()` tiene su propio
     * candado, así que nunca hay dos. Devuelve 'lanzado' o 'en_curso'.
     */
    public function lanzarDrainAparte(): string
    {
        if ($this->drainEnCurso()) {
            return 'en_curso';
        }
        $cierraFds = 'exec 3>&- 4>&- 5>&- 6>&- 7>&- 8>&- 9>&- 2>/dev/null';
        $cmd = "{$cierraFds}; cd " . escapeshellarg(base_path()) . ' && setsid nohup '
            . escapeshellarg(PHP_BINARY) . ' artisan circuito:merge-run >/dev/null 2>&1 &';
        $this->lanzarProceso($cmd);

        return 'lanzado';
    }

    /** Punto de sustitución para pruebas. */
    protected function lanzarProceso(string $cmd): void
    {
        $p = \Symfony\Component\Process\Process::fromShellCommandline($cmd);
        $p->run();
    }

    /**
     * Drena la cola de merge (serializado por flock). Devuelve la lista de resultados.
     *
     * Distingue (#9990294) "cola vacía" de "no pude tomar el lock": si el lock está ocupado
     * (otro drain corriendo) devuelve NULL sin bloquear; si sí tomó el lock y no había nada
     * que mergear, devuelve []. Ambos casos siguen siendo falsy, así que cualquier consumidor
     * que solo haga `if (!$res)` sigue funcionando igual sin cambios.
     *
     * #9990643 — con el freno puesto (isPaused()) devuelve [] SIN mergear nada: es "cola vacía"
     * desde el punto de vista del caller (tomó el lock, no hizo nada), NO "no pude tomar el lock"
     * (null tiene otro significado, ver arriba). Los items que sigan en la cola de
     * RoadmapCircuitoService se quedan tal cual, listos para el próximo drain sin freno.
     */
    public function drain(): ?array
    {
        $rutaLock = $this->rutaLock();
        @mkdir(dirname($rutaLock), 0775, true);
        $lock = @fopen($rutaLock, 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            return null; // no se pudo tomar el lock: ya hay un drain en curso
        }

        // #4177 — red de seguridad: si algún merge dejó el checkout principal atrasado, se repara.
        $this->repararCheckoutPrincipal();

        if ($this->svc->isPaused()) {
            flock($lock, LOCK_UN);
            fclose($lock);

            return [];
        }

        $out = [];
        $necesitaRebuild = false;
        $pendienteDesde = null;
        try {
            while (($req = $this->svc->dequeueMerge()) !== null) {
                $itemId = (int) ($req['item_id'] ?? 0);
                if ($itemId <= 0) {
                    continue;
                }
                $item = RoadmapItem::find($itemId);
                if (! $item) {
                    $this->svc->recordMergeResult($itemId, $this->fail('Item no encontrado.', false));
                    continue;
                }
                $res = $this->performMerge($item, $req);
                if (! empty($res['necesita_rebuild'])) {
                    $necesitaRebuild = true;
                    $pendienteDesde ??= time();
                }
                // #4270 — con una fila larga el bucle no termina: recompilar el 80 cada N seg.
                if ($necesitaRebuild && $pendienteDesde !== null
                    && time() - $pendienteDesde >= (int) config('circuito.rebuild_max_espera_seg', 600)) {
                    $this->triggerRebuildAsync();
                    $necesitaRebuild = false;
                    $pendienteDesde = null;
                }
                // Escala a la bandeja de Irving si el merge falló y es escalable (conflicto/regresión).
                if (! empty($res['escalado'])) {
                    $item->estado_aprobacion = 'requiere_irving';
                    $log = $item->log ?: [];
                    $log[] = ['ts' => now()->toIso8601String(), 'por' => 'merge-runner', 'evento' => 'merge_escalado',
                        'branch' => $item->branch, 'motivo' => mb_substr((string) ($res['salida'] ?? ''), 0, 300)];
                    $item->log = $log;
                    $item->save();
                    Log::channel('roadmap_externo')->warning('merge-escalado', ['item' => $itemId, 'motivo' => $res['salida'] ?? '']);
                }
                $this->svc->recordMergeResult($itemId, $res);
                $out[] = ['item_id' => $itemId] + $res;
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        // #9990466 — COALESCER + SACAR DEL LOCK: el rebuild del bundle se dispara UNA SOLA VEZ por
        // drain completo (no una por merge) y AQUÍ, ya con `merge.lock` liberado (arriba) y sin que
        // el llamador (SchedulerCommand, que sostiene `scheduler.lock` durante todo `drain()`)
        // tenga que esperar los ~4min de `npm run prod`: `triggerRebuildAsync()` lanza el build
        // DETACHED y regresa de inmediato.
        if ($necesitaRebuild) {
            $this->triggerRebuildAsync();
        }

        return $out;
    }

    /**
     * Merge REAL de UNA rama a main (checkout principal, como meganet). 2 fases con verificación.
     * NUNCA hace push ni toca prod.
     */
    public function performMerge(RoadmapItem $item, array $req = []): array
    {
        // #1391 — PAUSA DEL AUTO-MERGE DE B Y C: última red, cubre todo camino que encole (vuelta de
        // terminal, Jarvis, consola). Va antes de tocar git. Solo pasa la solicitud de una persona
        // desde la Torre; el item queda «esperando merge» con su rama intacta.
        if ($this->svc->autoMergeRetenidoPorPausaBC($item) && ! RoadmapCircuitoService::solicitudDePersona($req)) {
            return $this->retenerParaPersona($item, 'automerge_bc_pausado',
                "Auto-merge de items B y C en pausa (circuito:automerge-bc): el item #{$item->id} (nivel "
                . ($item->nivel_riesgo ?: 'sin nivel') . ') lo integra una persona desde la Torre.');
        }

        $branch = (string) ($item->branch ?? '');
        if ($branch === '') {
            return $this->fail("El item #{$item->id} no tiene rama registrada.", true);
        }

        // ¿Existe la rama localmente?
        if (! $this->git(['rev-parse', '--verify', $branch])->isSuccessful()) {
            return $this->fail("La rama {$branch} no existe localmente.", true);
        }

        // #1824 — ORDEN DE MEZCLA: un dependiente que encadenó sobre la rama de un previo (que espera
        // el merge de Irving) no entra a main antes que ese previo. Sin escalar: se reintenta solo.
        foreach ($this->svc->previosPendientesDeMerge((int) $item->id) as $previoId => $previoRama) {
            if (! $this->git(['merge-base', '--is-ancestor', $previoRama, 'main'])->isSuccessful()) {
                return $this->fail("El item #{$item->id} espera a que #{$previoId} ({$previoRama}) llegue a main primero (orden de mezcla, #1824).", false);
            }
        }

        // Ya integrada (rama es ancestro de main) → no-op idempotente.
        if ($this->git(['merge-base', '--is-ancestor', $branch, 'main'])->isSuccessful()) {
            // #1013 — NUNCA anotar el HEAD de main: puede ser el merge de OTRO item (rama heredada de
            // un item viejo con el mismo id → el item quedaba completado sin que su código llegara).
            // Sin trabajo propio (punta anterior al alta del item) → no se marca; con trabajo propio
            // ya contenido en main → se anota la PUNTA de la rama.
            $tip = trim($this->git(['rev-parse', $branch])->getOutput());
            $tipAt = (int) trim($this->git(['log', '-1', '--format=%at', $branch])->getOutput());
            if ($item->created_at && $tipAt < $item->created_at->getTimestamp()) {
                $motivo = "la rama {$branch} ya está en main pero no trae trabajo de este item "
                    . '(su punta es anterior al alta: rama heredada de un item viejo con el mismo id)';
                $item->estado_aprobacion = 'aprobado_irving';
                $item->branch = null;
                $item->log = array_merge($item->log ?: [], [[
                    'ts' => now()->toIso8601String(), 'por' => 'merge-runner',
                    'evento' => 'merge_sin_trabajo_propio', 'branch' => $branch, 'motivo' => $motivo,
                ]]);
                $item->save();

                return $this->fail('La rama no trae trabajo de este item: ' . $motivo . '.', false);
            }
            $this->markMerged($item, $item->merge_commit ?: $tip, $branch);

            // #4126 — main pudo avanzar en un drain anterior que murió/falló antes de sincronizar el
            // checkout principal; este camino idempotente también debe dejarlo igual a HEAD (el
            // two-way read-tree es inocuo si el índice ya está al día).
            $this->syncTrasRamaYaIntegrada((string) ($item->merge_commit ?: $tip));

            return ['estado' => 'ok', 'ok' => true, 'merge_commit' => $item->merge_commit ?: $tip,
                'salida' => "La rama {$branch} ya estaba integrada en main.", 'escalado' => false, 'at' => time()];
        }

        // #1724 — FASE 1 de la mezcla automática: última red. Solo lo que mezcla una regla automática
        // (no la solicitud de una persona desde la Torre) pasa por los candados de nivel/migraciones/
        // permisos/seguridad. Fail-closed si no se puede leer el diff.
        if (! RoadmapCircuitoService::solicitudDePersona($req) && $item->nivel_riesgo !== 'C') {
            $diffF1 = $this->svc->archivosDeRama($branch, $this->repoParaCandados());
            $motivoF1 = $diffF1 === null
                ? 'No se pudo leer el diff de la rama: fail-closed.'
                : $this->svc->candadoFase1($item, $diffF1, $this->repoParaCandados());
            if ($motivoF1 !== null) {
                $evento = ($item->nivel_riesgo === 'B' && $this->svc->autoMergeBHabilitado()) ? 'automerge_b_retenido' : 'candado_fase1';

                return $this->retenerParaPersona($item, $evento, "Mezcla automática (fase 1): {$motivoF1}");
            }
        }

        // #9990843 — VISIBILIDAD, no bloqueante: si el item tiene OTRAS ramas circuito/item-<id>-*
        // con commits que este merge NO trae (no son ancestros de $branch), lo deja anotado en el
        // log del item + canal de auditoría. `circuito:rama` (#9990843) ya previene la causa raíz
        // hacia adelante (reusa por id, no por slug del título), pero un item viejo o una rama
        // creada a mano fuera de esa vía puede seguir teniendo este patrón — no se bloquea aquí
        // (bloquear mergeas legítimos por ramas viejas sueltas atoraría el circuito), solo se
        // señala para auditoría (ver también `circuito:auditar-ramas-huerfanas`).
        $this->advertirRamasHermanasIgnoradas($item, $branch);

        // #4426 — la carpeta del mezclador debe arrancar idéntica a su HEAD: restos «A» de una
        // fusión previa dan falsos «Conflicto». Si tras limpiar sigue sucia, se registra y se
        // retiene sin marcar conflicto.
        if (($restoSucio = $this->limpiarWorkDir()) !== null) {
            $item->log = array_merge($item->log ?: [], [[
                'ts' => now()->toIso8601String(), 'por' => 'merge-runner',
                'evento' => 'workdir_sucio', 'branch' => $branch, 'motivo' => $restoSucio,
            ]]);
            $item->save();

            return $this->fail("workdir_sucio: la carpeta del mezclador no quedó limpia ({$restoSucio}); se reintenta.", false);
        }

        // El árbol principal no debe tener cambios sin commitear QUE ESTE MERGE VAYA A TOCAR.
        //
        // ANTES exigía el árbol COMPLETAMENTE limpio, y eso volvía el circuito un embudo: basta un
        // solo archivo trackeado sucio —ajeno al merge— para que TODA rama terminada rebote a la
        // bandeja de Irving como `requiere_irving`. Pasó de verdad y en grande: el capturador de
        // decisiones (PerfilAprendizajeService) le escribe a `docs/pendientes-perfil-irving.md` en
        // cada decisión de Irving sin commitearlo nunca, y un `chmod` recursivo con
        // `core.fileMode=true` dejó 7.3k modificaciones fantasma. Resultado: días de merges
        // rechazados y trabajo YA HECHO parado en la bandeja por un motivo que nada tenía que ver
        // con el item.
        //
        // El guard real es la INTERSECCIÓN: solo importa lo sucio que el merge también toca (ahí sí
        // se perdería/pisaría trabajo no commiteado). Lo sucio ajeno al footprint no corre peligro.
        // Fail-closed: si no se puede calcular el footprint, se conserva el criterio conservador.
        if ($sucio = $this->sucioEnConflictoCon($branch)) {
            return $this->fail(
                "El checkout principal tiene cambios sin commitear en archivos que ESTE merge toca "
                . "({$sucio}). Commitea o descarta esos cambios y reintenta; mergear encima "
                . 'los perdería.',
                true
            );
        }

        // #9990644 — Asegura estar en el tip de main, SIN adoptar la rama (`main` sigue atada a
        // /var/www/megaisp; git no permite la misma rama checada en dos worktrees a la vez). El
        // worktree dedicado siempre trabaja con HEAD detached: al final, si todo aterriza bien, se
        // avanza `refs/heads/main` explícitamente con `update-ref` (ver más abajo).
        if (! $this->git(['checkout', '--detach', 'main'])->isSuccessful()) {
            return $this->fail('No se pudo hacer checkout --detach a main en el worktree dedicado.', true);
        }

        // #9990345 (adaptado a #9990644) — el checkout puede reportar éxito y aun así no dejar HEAD
        // detached si algo (colisión entre dos drains, ver flock) lo mueve justo después; confirma
        // antes de tocar nada más, en vez de mergear a ciegas. 'HEAD' literal = detached de verdad.
        $headTrasCheckout = trim($this->git(['rev-parse', '--abbrev-ref', 'HEAD'])->getOutput());
        if ($headTrasCheckout !== 'HEAD') {
            $this->registrarFalloAterrizaje($item, 'checkout_no_quedo_en_main', $branch, $headTrasCheckout, null);

            return $this->fail(
                "El worktree dedicado no quedó detached en main (HEAD='{$headTrasCheckout}'); otro "
                . 'proceso lo movió justo después del checkout. Merge abortado antes de tocar nada.',
                true
            );
        }

        // #9991086 — sha de `main` INMEDIATAMENTE antes de este merge. syncCheckoutPrincipal()
        // (más abajo) lo necesita para comparar la limpieza del checkout principal contra el punto
        // de partida REAL, no contra el HEAD que `update-ref` ya habrá avanzado para entonces (ver
        // el docblock de syncCheckoutPrincipal()).
        $shaAnterior = trim($this->git(['rev-parse', 'HEAD'])->getOutput());

        // FASE 1: merge staged SIN commitear → detecta conflictos sin dejar rastro.
        $merge = $this->git(['merge', '--no-ff', '--no-commit', $branch]);
        if (! $merge->isSuccessful()) {
            $salida = trim($merge->getErrorOutput() . "\n" . $merge->getOutput());
            $this->git(['merge', '--abort']);
            $this->limpiarWorkDir();

            return $this->fail("Conflicto al mergear {$branch} → abortado, main intacto.\n" . $salida, true);
        }

        // GUARD DE FRONTEND (#fin-de-semana): si el gate está ON y el merge staged toca frontend
        // (.vue/.js/.ts/.css/.scss), NO se auto-mergea — se pone EN COLA para la revisión VISUAL de
        // Irving. `regression()` solo hace php -l + boot (NO renderiza), así que un frontend que
        // COMPILA pero truena en runtime tumbaría la Torre en ausencia. Reversible: el cambio queda
        // en su rama; Irving lo mergea a mano si está bien. Toggle: setting `circuito_frontend_gate`.
        // #1821 — el visto bueno visual aprobado en la ficha (botón de persona) ya cubrió esta revisión.
        $vistoBuenoDado = RoadmapCircuitoService::solicitudDePersona($req)
            && collect($item->log ?: [])->where('evento', 'visto_bueno_aprobado')->isNotEmpty();
        if ($this->frontendGateOn() && ! $vistoBuenoDado) {
            $staged = array_values(array_filter(preg_split('/\R/', trim(
                $this->git(['diff', '--cached', '--name-only'])->getOutput()
            ))));
            $fe = array_values(array_filter($staged, fn ($f) => (bool) preg_match('/\.(vue|jsx?|tsx?|css|scss|sass)$/i', (string) $f)
                || str_ends_with((string) $f, '.blade.php')));
            // #1817 — tope de items esperando visto bueno: con el cupo lleno el pool no se frena y mezcla normal.
            if ($fe !== [] && $this->cupoListoParaVer()) {
                $this->git(['merge', '--abort']);

                return $this->holdForReview($item, $branch, $fe);
            }
        }

        // FASE 2: verificación de regresión sobre el árbol ya fusionado (aún sin commit).
        $reg = $this->regression();
        if (! $reg['ok']) {
            $this->git(['merge', '--abort']);

            return $this->fail("Regresión al integrar {$branch}: {$reg['detalle']}\nMerge abortado, main intacto.", true);
        }

        // #1065 — PUNTO DE RESTAURACIÓN de DEV antes de que aterrice una migración de un item nivel C
        // (el único que llega aquí por el carril C con interruptor). Fail-closed: sin respaldo no se mergea.
        if ($item->nivel_riesgo === 'C' && config('circuito.jarvis.automerge.nivel_c.enabled', false)) {
            $stagedMig = array_filter(preg_split('/\R/', trim($this->git(['diff', '--cached', '--name-only'])->getOutput())),
                fn ($f) => str_contains((string) $f, 'database/migrations/'));
            if ($stagedMig && ($err = $this->puntoDeRestauracion()) !== null) {
                $this->git(['merge', '--abort']);

                return $this->fail("Sin punto de restauración de DEV antes de la migración: {$err}\nMerge abortado, main intacto.", true);
            }
        }

        // FASE 3: finaliza el merge (commit).
        $this->antesDeCommitParaPruebas(); // no-op en producción; seam de prueba (#9990345), ver abajo.
        $commit = $this->git(['commit', '--no-edit', '-m', "Integra circuito #{$item->id} ({$branch}) a main"]);
        if (! $commit->isSuccessful()) {
            $this->git(['merge', '--abort']);

            return $this->fail("No se pudo commitear el merge de {$branch}.\n" . trim($commit->getErrorOutput()), true);
        }

        $sha = trim($this->git(['rev-parse', 'HEAD'])->getOutput());

        // #9990345 (adaptado a #9990644) — ESTE es el candado que habría atajado el incidente real:
        // el commit se creó con éxito (git no reporta error alguno), pero si algo reataría HEAD a
        // una rama real durante el merge (colisión entre dos drains; en este worktree exclusivo ya
        // no hay sesiones interactivas que puedan hacerlo — ver docblock de la clase), el commit
        // quedaría colgado de ESA rama en vez de avanzar main. Antes de tocar `refs/heads/main`,
        // confirma que seguimos detached (nadie readoptó HEAD); si no, NO se toca el item ni se
        // mueve main — se deja el commit donde quedó y se escala para revisión manual.
        $headTrasCommit = trim($this->git(['rev-parse', '--abbrev-ref', 'HEAD'])->getOutput());
        if ($headTrasCommit !== 'HEAD') {
            $this->registrarFalloAterrizaje($item, 'merge_no_aterrizo_en_main', $branch, $headTrasCommit, $sha);

            return $this->fail(
                "El merge de {$branch} se commiteó ({$sha}) pero NO quedó libre para avanzar main — "
                . "HEAD terminó adoptado por '{$headTrasCommit}' (algo movió el worktree dedicado "
                . 'durante el merge). El item NO se marca integrado; el commit se deja donde quedó '
                . '(sin reescribir historia ni borrar ramas) para revisión manual.',
                true
            );
        }

        // Avanza `refs/heads/main` al nuevo commit. `update-ref` es plumbing: a diferencia de
        // `git branch -f`/`git checkout` (que git BLOQUEA si la rama está checada en otro worktree
        // — verificado empíricamente, es justo lo que impide adoptar `main` aquí mismo arriba),
        // `update-ref` sí puede mover una rama aunque esté checada en /var/www/megaisp. No toca ese
        // checkout en absoluto (solo el puntero compartido); `syncCheckoutPrincipal()` es quien,
        // best-effort y sin arriesgar nada, intenta reflejarlo ahí después.
        // #4276 — compare-and-swap: solo avanza si main sigue en `$shaAnterior`. Si algo entró a main
        // durante FASE 1-2 (p. ej. una mezcla hecha a mano), NO se pisa: el commit queda colgado,
        // main y el checkout no se tocan y el item vuelve a la fila para mezclarse sobre el main nuevo.
        $avance = $this->git(['update-ref', 'refs/heads/main', $sha, $shaAnterior]);
        if (! $avance->isSuccessful()) {
            $mainAhora = trim($this->git(['rev-parse', '--verify', 'refs/heads/main'])->getOutput());
            if ($mainAhora !== '' && $mainAhora !== $shaAnterior) {
                return $this->reencolarPorMainMovido($item, $branch, $sha, $shaAnterior, $mainAhora, $req);
            }

            $this->registrarFalloAterrizaje($item, 'no_se_pudo_avanzar_main', $branch, $headTrasCommit, $sha);

            return $this->fail(
                "El merge de {$branch} se commiteó ({$sha}) pero no se pudo avanzar refs/heads/main: "
                . trim($avance->getErrorOutput()),
                true
            );
        }

        // #4177 — el sync va ANTES de markMerged(): main ya avanzó, y si el proceso muere o se
        // corta durante markMerged() (rebuild, notificaciones) el checkout principal se quedaba con
        // archivos viejos sin dejar rastro. #9990644 (q2, Irving) — best-effort: solo si ese
        // checkout está en `main` y sin traslape con ediciones locales; un fallo aquí nunca revierte
        // el merge, que ya quedó firme en `main`.
        $sincronizado = $this->syncCheckoutPrincipal($sha, $shaAnterior);

        // #4126 — y markMerged() ya no puede impedir lo anterior ni lo que sigue si lanza.
        $errorMarcar = null;
        try {
            $this->markMerged($item, $sha, $branch, $req, $reg['detalle'] ?? 'OK');
        } catch (\Throwable $e) {
            $errorMarcar = $e;
            Log::channel('roadmap_externo')->error('markmerged-fallo-antes-del-sync', [
                'item' => $item->id, 'merge_commit' => $sha, 'error' => $e->getMessage(),
            ]);
        }
        if ($errorMarcar !== null) {
            throw $errorMarcar;
        }

        // #1750 fase 2 — REVERSA AUTOMÁTICA (apagada por default; solo Irving la enciende).
        if (config('circuito.jarvis.automerge.reversa.enabled', false)) {
            $rev = $this->reversaSiFalla($item, $sha, $shaAnterior, $branch);
            if ($rev !== null) {
                return $rev;
            }
        }

        // #711 (Jarvis Parte 1) — "al cambiar main" y "al cerrarse un item" son el MISMO evento
        // en este flujo (un item se cierra integrándose aquí), así que este es el único punto de
        // enganche que hace falta para que el índice vivo no se quede atrás. Best-effort: un
        // fallo al reindexar NUNCA debe tumbar un merge ya commiteado.
        $this->jarvisIndice->regenerarSilencioso();

        // #432 ADENDA A / #9990466 — "mergeado" = DESPLEGADO y VISIBLE, no solo en git. `markMerged()`
        // ya clasificó UI vs backend (`$item->revision_ui`); YA NO se recompila aquí síncrono
        // por-merge (eso era lo que congelaba el despacho ~4min por cada merge en cola) — solo se
        // señala al `drain()` que llamó que hace falta un rebuild, y éste lo coalesce en UNO solo
        // al final de drenar toda la cola, detached. #9990644 — un rebuild solo tiene sentido si
        // /var/www/megaisp YA tiene el código nuevo en disco (si el sync se difirió, recompilar ahí
        // construiría el bundle VIEJO); se re-intentará en el siguiente merge que sí sincronice.
        $necesitaRebuild = (bool) $item->revision_ui && $sincronizado;
        $rebuild = match (true) {
            $necesitaRebuild => ' Bundle pendiente de recompilar (coalescido con el resto del drain).',
            (bool) $item->revision_ui => ' Bundle NO recompilado: /var/www/megaisp no se pudo sincronizar todavía (ver log).',
            default => '',
        };

        Log::channel('roadmap_externo')->info('merge-ok', ['item' => $item->id, 'branch' => $branch, 'merge_commit' => $sha,
            'sincronizado' => $sincronizado, 'trigger' => $req['trigger'] ?? '?']);

        return ['estado' => 'ok', 'ok' => true, 'merge_commit' => $sha,
            'salida' => "Integrada a dev (merge {$sha}). Regresión OK.{$rebuild}", 'escalado' => false,
            'necesita_rebuild' => $necesitaRebuild, 'at' => time()];
    }

    /** #4276 — main se movió durante la mezcla: no se toca nada y el item vuelve a la fila. */
    private function reencolarPorMainMovido(RoadmapItem $item, string $branch, string $sha, string $shaAnterior, string $mainAhora, array $req): array
    {
        $log = $item->log ?: [];
        $log[] = ['ts' => now()->toIso8601String(), 'por' => 'merge-runner', 'evento' => 'main_avanzo_durante_merge',
            'branch' => $branch, 'commit_colgado' => $sha, 'main_esperado' => $shaAnterior, 'main_actual' => $mainAhora];
        $item->log = $log;
        $item->save();
        Log::channel('roadmap_externo')->warning('main-avanzo-durante-merge', ['item' => $item->id, 'main_actual' => $mainAhora]);
        $this->svc->enqueueMerge($item->id, (string) ($req['by'] ?? 'merge-runner'), (string) ($req['trigger'] ?? 'reintento'));

        return ['estado' => 'reencolado', 'ok' => false, 'merge_commit' => null, 'escalado' => false, 'at' => time(),
            'salida' => "main avanzó durante la mezcla de {$branch} ({$shaAnterior} → {$mainAhora}); main intacto, el item vuelve a la fila."];
    }

    /** @return string|null null = respaldo OK; texto = motivo del fallo. Seam sobrescribible en pruebas. */
    protected function puntoDeRestauracion(): ?string
    {
        try {
            $code = \Illuminate\Support\Facades\Artisan::call('backup_db:process');

            return $code === 0 ? null : 'backup_db:process terminó con código ' . $code;
        } catch (\Throwable $e) {
            return $e->getMessage();
        }
    }

    /**
     * No-op en producción. Seam de prueba (#9990345): un test lo sobreescribe para simular que
     * otro proceso movió HEAD a otra rama justo antes de que el runner commitee el merge — el
     * punto exacto donde ocurrió el incidente real (el commit se crea, pero con HEAD en otro lado).
     */
    protected function antesDeCommitParaPruebas(): void
    {
    }

    /**
     * Deja rastro en el log del item cuando una verificación de aterrizaje en main falla, con la
     * rama real donde quedó HEAD — para que el diagnóstico no dependa de reconstruir el grafo a
     * mano (#9990345). `$sha` es null cuando la verificación es previa al commit.
     */
    private function registrarFalloAterrizaje(RoadmapItem $item, string $evento, string $branch, string $headReal, ?string $sha): void
    {
        $log = $item->log ?: [];
        $log[] = ['ts' => now()->toIso8601String(), 'por' => 'merge-runner', 'evento' => $evento,
            'branch' => $branch, 'head_branch_real' => $headReal, 'commit_huerfano' => $sha];
        $item->log = $log;
        $item->save();

        Log::channel('roadmap_externo')->error($evento, ['item' => $item->id, 'branch' => $branch,
            'head_real' => $headReal, 'commit' => $sha]);
    }

    /**
     * #9990843 — ver el comentario en `performMerge()`. Busca ramas hermanas `circuito/item-<id>-*`
     * cuyo trabajo NO esté contenido en la rama que se va a mergear y lo deja registrado (item->log
     * + canal `roadmap_externo`), sin abortar el merge.
     */
    private function advertirRamasHermanasIgnoradas(RoadmapItem $item, string $branch): void
    {
        $p = $this->git(['for-each-ref', '--format=%(refname:short)', "refs/heads/circuito/item-{$item->id}-*"]);
        if (! $p->isSuccessful()) {
            return;
        }
        $ramas = array_values(array_filter(array_map('trim', explode("\n", trim($p->getOutput())))));
        $hermanas = array_values(array_filter($ramas, fn ($r) => $r !== $branch));
        if ($hermanas === []) {
            return;
        }

        $ignoradas = [];
        foreach ($hermanas as $hermana) {
            // Si la hermana ya está contenida en lo que se va a mergear, no hay riesgo de perderla.
            if ($this->git(['merge-base', '--is-ancestor', $hermana, $branch])->isSuccessful()) {
                continue;
            }
            $count = $this->git(['rev-list', '--count', "main..{$hermana}"]);
            $ignoradas[$hermana] = $count->isSuccessful() ? (int) trim($count->getOutput()) : null;
        }
        if ($ignoradas === []) {
            return;
        }

        $log = $item->log ?: [];
        $log[] = ['ts' => now()->toIso8601String(), 'por' => 'merge-runner', 'evento' => 'ramas_hermanas_ignoradas',
            'branch_mergeada' => $branch, 'ramas_ignoradas' => $ignoradas];
        $item->log = $log;
        $item->save();

        Log::channel('roadmap_externo')->warning('merge-ramas-hermanas-ignoradas', [
            'item' => $item->id, 'branch_mergeada' => $branch, 'ramas_ignoradas' => $ignoradas,
        ]);
    }

    /**
     * Ruta del worktree donde corre el merge. #9990644: en producción SIEMPRE `MERGE_WORKTREE`
     * (el worktree dedicado y exclusivo), NUNCA `base_path()` (que en este box resuelve al checkout
     * COMPARTIDO /var/www/megaisp). Un test la sobreescribe para apuntar a un repo temporal
     * aislado, sin tocar ningún checkout real (#9990345).
     */
    /** #3576 — repo donde se leen los diffs de los candados de fase 1 (null = el del proyecto). Seam de prueba. */
    protected function repoParaCandados(): ?string
    {
        return null;
    }

    protected function workDir(): string
    {
        return self::MERGE_WORKTREE;
    }

    /**
     * Ruta del checkout principal (/var/www/megaisp) que sirve www-data. Separada de `workDir()`
     * (#9990644): ahí NUNCA corre el merge, solo recibe la sincronización best-effort de
     * `syncCheckoutPrincipal()`. En producción SIEMPRE `base_path()` (justo lo que hoy resuelve a
     * /var/www/megaisp). Un test la sobreescribe IGUAL a `workDir()` para que la sincronización se
     * autodesactive (mismo path = no-op, ver `syncCheckoutPrincipal()`).
     */
    protected function checkoutPrincipalPath(): string
    {
        return base_path();
    }

    /** Verificación de regresión ligera sobre el árbol fusionado (sin correr la suite destructiva). */
    protected function regression(): array
    {
        // (a) php -l de los .php cambiados por el merge (staged).
        $changed = array_filter(preg_split('/\R/', trim(
            $this->git(['diff', '--cached', '--name-only'])->getOutput()
        )));
        foreach ($changed as $f) {
            if (! str_ends_with($f, '.php')) {
                continue;
            }
            $path = $this->workDir() . '/' . $f;
            if (! is_file($path)) {
                continue; // borrado por el merge
            }
            $lint = new Process(['php', '-l', $path], $this->workDir());
            $lint->run();
            if (! $lint->isSuccessful()) {
                return ['ok' => false, 'detalle' => "php -l falló en {$f}: " . trim($lint->getErrorOutput() . $lint->getOutput())];
            }
        }

        // (b) el framework bootea con el código fusionado (caza fatales de carga). Corre en
        // workDir() (#9990644): ahí es donde vive el árbol recién fusionado, no en base_path().
        $boot = new Process(['php', 'artisan', '--version'], $this->workDir());
        $boot->setTimeout(60);
        $boot->run();
        if (! $boot->isSuccessful()) {
            return ['ok' => false, 'detalle' => 'php artisan no bootea con el código fusionado: ' . trim($boot->getErrorOutput())];
        }

        // (c) #1750 — pruebas POR NOMBRE de lo que tocó la rama (+ compuerta #1320 de Mapa de Red).
        $pruebas = $this->pruebasDelMerge(array_values($changed));
        if (! $pruebas['ok']) {
            return ['ok' => false, 'detalle' => $pruebas['detalle']];
        }

        return ['ok' => true, 'detalle' => 'OK' . ($pruebas['detalle'] !== '' ? '; ' . $pruebas['detalle'] : '')];
    }

    /**
     * #1750 — archivos de prueba a correr para un merge: los `tests/**\/*Test.php` del diff, más las
     * pruebas del mismo nombre que las clases PHP tocadas (`Foo.php` → `*Foo*Test.php`) y, si el diff
     * toca endpoints de Mapa de red, la compuerta de rendimiento (#1320). Siempre archivos por nombre,
     * nunca un directorio. Tope `automerge.pruebas.max_archivos`.
     *
     * @param  array<int,string>  $changed  rutas relativas del diff staged
     * @return array<int,string> rutas relativas, sin repetir, que existen en workDir()
     */
    protected function archivosDePrueba(array $changed): array
    {
        $dir = $this->workDir();
        $out = [];
        foreach ($changed as $f) {
            if (preg_match('#^tests/.+Test\.php$#', $f) && is_file($dir . '/' . $f)) {
                $out[$f] = true;
            }
        }
        foreach ($changed as $f) {
            if (! preg_match('#^app/.+/([A-Za-z0-9_]+)\.php$#', $f, $m)) {
                continue;
            }
            foreach (glob($dir . '/tests/{Feature,Unit}/*/*' . $m[1] . '*Test.php', GLOB_BRACE) ?: [] as $t) {
                $out[ltrim(substr($t, strlen($dir)), '/')] = true;
            }
        }
        $toca = array_filter($changed, fn ($f) => str_starts_with($f, 'app/Modules/Addons/MapaRed/Controllers/')
            || $f === 'app/Modules/Addons/MapaRed/routes.php');
        if ($toca !== [] && is_file($dir . '/' . self::PRUEBA_RENDIMIENTO_MAPARED)) {
            $out[self::PRUEBA_RENDIMIENTO_MAPARED] = true;
        }

        return array_slice(array_keys($out), 0, (int) config('circuito.jarvis.automerge.pruebas.max_archivos', 25));
    }

    /** @return array{ok:bool,detalle:string} */
    protected function pruebasDelMerge(array $changed): array
    {
        if (! config('circuito.jarvis.automerge.pruebas.enabled', true)) {
            return ['ok' => true, 'detalle' => 'pruebas: apagadas por config'];
        }
        $archivos = $this->archivosDePrueba($changed);
        if ($archivos === []) {
            return ['ok' => true, 'detalle' => 'pruebas: ninguna aplica al diff'];
        }
        $r = $this->correrPhpunit($archivos);
        $lista = implode(', ', array_map('basename', $archivos));
        if ($r['omitido'] ?? false) {
            return ['ok' => true, 'detalle' => 'pruebas OMITIDAS (' . $r['salida'] . ')'];
        }
        if (! $r['ok']) {
            $mapa = in_array(self::PRUEBA_RENDIMIENTO_MAPARED, $archivos, true) ? ' [compuerta #1320 de Mapa de red]' : '';

            return ['ok' => false, 'detalle' => "pruebas fallaron{$mapa} ({$lista}): " . $this->colaSalida($r['salida'])];
        }

        return ['ok' => true, 'detalle' => 'pruebas OK en megaisp_test (' . $lista . ')'];
    }

    /**
     * Corre phpunit sobre los archivos dados, en workDir(). phpunit.xml fuerza megaisp_test y el
     * candado /tmp/megaisp-pruebas.lock lo toma CreatesApplication (NO se envuelve con flock aquí).
     * Si phpunit no existe en el árbol, se omite (no bloquea todos los merges por falta de infra).
     *
     * @return array{ok:bool,salida:string,omitido?:bool}
     */
    protected function correrPhpunit(array $archivos): array
    {
        $bin = $this->workDir() . '/vendor/bin/phpunit';
        if (! is_file($bin)) {
            return ['ok' => true, 'omitido' => true, 'salida' => 'sin vendor/bin/phpunit en el árbol de mezcla'];
        }
        $p = new Process(array_merge(['php', $bin], $archivos), $this->workDir());
        $p->setTimeout((int) config('circuito.jarvis.automerge.pruebas.timeout', 1500));
        $p->run();

        return ['ok' => $p->isSuccessful(), 'salida' => trim($p->getOutput() . "\n" . $p->getErrorOutput())];
    }

    /**
     * #1750 fase 2 — verifica el commit ya mezclado (árbol commiteado, no staged): arranque de artisan +
     * pruebas por nombre del diff. Si falla, `git revert -m 1` del merge, main avanza al revert, el
     * item queda en `requiere_irving` (en revisión) y se avisa por el log del item y el canal
     * `roadmap_externo`. Nunca reescribe historia. Devuelve null si todo bien (o si no se pudo medir).
     *
     * @return array<string,mixed>|null resultado de performMerge() si revirtió
     */
    protected function reversaSiFalla(RoadmapItem $item, string $sha, string $shaAnterior, string $branch): ?array
    {
        $boot = new Process(['php', 'artisan', '--version'], $this->workDir());
        $boot->setTimeout(60);
        $boot->run();
        $motivo = $boot->isSuccessful() ? null : 'artisan no bootea tras la mezcla: ' . $this->colaSalida($boot->getErrorOutput());
        if ($motivo === null) {
            $nombres = array_values(array_filter(preg_split('/\R/', trim(
                $this->git(['diff', '--name-only', $sha . '^1', $sha])->getOutput()
            ))));
            $pr = $this->pruebasDelMerge($nombres);
            $motivo = $pr['ok'] ? null : $pr['detalle'];
        }
        if ($motivo === null) {
            return null;
        }

        $rev = $this->git(['revert', '-m', '1', '--no-edit', $sha]);
        if (! $rev->isSuccessful()) {
            $this->git(['revert', '--abort']);
            $this->retenerParaPersona($item, 'reversa_fallida', "La mezcla {$sha} falló ({$motivo}) y el git revert también: " . trim($rev->getErrorOutput()));

            return $this->fail("Mezcla {$sha} de {$branch} falló la verificación posterior y NO se pudo revertir sola: {$motivo}", true);
        }
        $shaRevert = trim($this->git(['rev-parse', 'HEAD'])->getOutput());
        // #4276 — la reversión también es compare-and-swap: el valor esperado es el sha que se revierte.
        $avanceRev = $this->git(['update-ref', 'refs/heads/main', $shaRevert, $sha]);
        if (! $avanceRev->isSuccessful()) {
            $this->retenerParaPersona($item, 'main_avanzo_durante_reversa',
                "La mezcla {$sha} falló ({$motivo}) pero main avanzó antes de revertirla; el revert {$shaRevert} quedó colgado, main intacto.");

            return $this->fail("Mezcla {$sha} de {$branch} falló la verificación posterior y main avanzó antes de revertirla: {$motivo}", true);
        }
        $this->syncCheckoutPrincipal($shaRevert, $sha);

        $item->estado_aprobacion = 'requiere_irving';
        $item->status = 'pending';
        $item->archivado_at = null;
        $log = $item->log ?: [];
        $log[] = ['ts' => now()->toIso8601String(), 'por' => 'merge-runner', 'evento' => 'merge_revertido',
            'branch' => $branch, 'merge_commit' => $sha, 'revert_commit' => $shaRevert, 'motivo' => $motivo];
        $item->log = $log;
        $item->save();
        Log::channel('roadmap_externo')->warning('merge-revertido', ['item' => $item->id, 'merge_commit' => $sha,
            'revert_commit' => $shaRevert, 'motivo' => $motivo]);

        return ['estado' => 'revertido', 'ok' => false, 'merge_commit' => $shaRevert, 'escalado' => true, 'at' => time(),
            'salida' => "Mezcla {$sha} revertida automáticamente ({$shaRevert}): {$motivo}. Item en revisión de Irving."];
    }

    private function colaSalida(string $s): string
    {
        $s = trim($s);

        return strlen($s) > 600 ? '…' . substr($s, -600) : $s;
    }

    /**
     * #9990644 (Fase A, pregunta q2 — Opción 1 aprobada por Irving) — refleja el avance de `main`
     * (ya movido por `performMerge()` vía `update-ref`, ver ahí) en el checkout principal
     * (`checkoutPrincipalPath()`, /var/www/megaisp en producción). BEST-EFFORT y ESTRICTAMENTE
     * NO DESTRUCTIVO:
     *  - Si `checkoutPrincipalPath()` === `workDir()` (el caso de los tests: ambos seams
     *    sobreescritos al mismo repo temporal) → no-op explícito, `true` (nada que sincronizar).
     *  - Si ese checkout NO está en la rama `main` (alguien tiene una rama de trabajo checada a
     *    mano ahí) → NO SE TOCA absolutamente nada — ni checkout, ni read-tree, ni fetch. `main`
     *    ya avanzó en el repositorio compartido; ese checkout se pondrá al día solo la próxima vez
     *    que sí esté en main. Devuelve `false` (no sincronizado esta vez).
     *  - En cualquier otro caso: `git read-tree -u -m $shaAnterior $sha` — el "two-way merge"
     *    documentado de git (el mismo mecanismo que usan `git merge`/`git pull` por debajo para
     *    un fast-forward con el árbol de trabajo sucio). Compara, archivo por archivo, el tree
     *    VIEJO (`$shaAnterior`, el punto de partida real del checkout) contra el NUEVO (`$sha`, lo
     *    que ya apunta HEAD tras el `update-ref` de arriba): lo que NO cambió entre ambos lo deja
     *    tal cual esté en el checkout (incluida cualquier edición local sin commitear ajena al
     *    merge); lo que SÍ cambió y el checkout no tocó, lo actualiza al contenido nuevo; lo que SÍ
     *    cambió Y el checkout también tiene modificado sin commitear (el traslape real) hace que
     *    git ABORTE ATÓMICAMENTE sin escribir NADA (ni ese archivo ni ningún otro). Devuelve `true`
     *    si terminó sincronizado (con o sin ediciones locales ajenas intactas), `false` si abortó.
     *
     * #9991211 — BUG (25052bf5 pisó 8b1f6909): el `reset --hard` de antes exigía el checkout 100%
     * limpio para sincronizar CUALQUIER COSA — bastaba un solo archivo sin relación con el merge
     * (p.ej. Irving editando un .vue de Talento mientras el merge tocaba `DeploymentService.php`)
     * para que el sync se omitiera por completo. Como `update-ref` ya había avanzado
     * `refs/heads/main`, cuando ese archivo sin relación se commiteaba (`git commit -a`), el commit
     * nuevo se construía desde un ÍNDICE que seguía con el contenido VIEJO de los archivos que el
     * merge tocó — sin que nadie lo notara, el commit humano DESHACÍA el merge ahí. El two-way
     * merge de arriba resuelve el caso común (sin traslape) sincronizando de verdad en vez de
     * omitirlo entero, y sigue abortando sin tocar nada en el caso real de traslape — ese caso
     * sigue visible en la Torre (`status --porcelain` queda "sucio", ver
     * `EnvironmentHealthService::checkoutPrincipal()`, #9991088).
     *
     * #9991086 — BUG DE ORIGEN (0 syncs reales desde 2026-09-09, ya resuelto entonces): comparar
     * contra `$shaAnterior` en vez de contra HEAD (que `update-ref` ya había avanzado) sigue siendo
     * el punto de partida correcto — es justo el "tree viejo" que este two-way merge necesita.
     */
    protected function syncCheckoutPrincipal(string $sha, string $shaAnterior): bool
    {
        try {
            return $this->syncCheckoutPrincipalInterno($sha, $shaAnterior);
        } catch (\Throwable $e) {
            // #4126 — nunca salir sin dejar rastro (p. ej. timeout de read-tree).
            Log::channel('roadmap_externo')->warning('sync-checkout-principal-error', [
                'merge_commit' => $sha, 'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * #4177 — red de seguridad que se repara sola (se llama en cada drain, bajo merge.lock).
     * Si el checkout principal está en `main` y su índice y árbol de trabajo (archivos seguidos)
     * son idénticos al árbol del primer padre de alguno de los últimos merges, pero HEAD ya avanzó,
     * aplica el mismo two-way `read-tree -u -m <padre> HEAD`. Con ediciones ajenas no toca nada
     * (solo avisa, máx. 1 vez por hora). Devuelve true si reparó.
     */
    public function repararCheckoutPrincipal(): bool
    {
        try {
            $principal = $this->checkoutPrincipalPath();
            if ($principal === $this->workDir()) {
                return false;
            }
            $run = static function (array $a) use ($principal): Process {
                $p = new Process(array_merge(['git'], $a), $principal);
                $p->setTimeout(60);
                $p->run();

                return $p;
            };
            $rama = $run(['rev-parse', '--abbrev-ref', 'HEAD']);
            if (! $rama->isSuccessful() || trim($rama->getOutput()) !== 'main') {
                return false;
            }
            $head = trim($run(['rev-parse', 'HEAD'])->getOutput());
            $arbolHead = trim($run(['rev-parse', 'HEAD^{tree}'])->getOutput());
            $arbolIndice = $run(['write-tree']);
            if (! $arbolIndice->isSuccessful() || $head === '') {
                return false;
            }
            $arbolIndice = trim($arbolIndice->getOutput());
            $limpioTrabajo = $run(['diff', '--quiet'])->isSuccessful();
            if ($arbolIndice === $arbolHead) {
                return false; // al día en el índice (ediciones humanas normales no se tocan)
            }

            $merges = $run(['log', '--first-parent', '--merges', '-n', '8', '--format=%H', 'HEAD']);
            foreach (array_filter(explode("\n", trim($merges->getOutput()))) as $merge) {
                $padre = trim($run(['rev-parse', $merge.'^1'])->getOutput());
                $arbolPadre = trim($run(['rev-parse', $padre.'^{tree}'])->getOutput());
                if ($arbolPadre !== $arbolIndice) {
                    continue;
                }
                if (! $limpioTrabajo) {
                    break; // índice = padre pero con ediciones sin commitear: no tocar
                }
                $rt = $run(['read-tree', '-u', '-m', $padre, $head]);
                if ($rt->isSuccessful()) {
                    Log::channel('roadmap_externo')->warning('sync-checkout-principal-reparado', [
                        'merge_commit' => $merge, 'head' => $head,
                    ]);

                    return true;
                }
                break;
            }

            if (Cache::add('merge-runner:checkout-desfasado-aviso', 1, 3600)) {
                Log::channel('roadmap_externo')->warning('sync-checkout-principal-desfasado-con-ediciones', [
                    'head' => $head, 'motivo' => 'el índice difiere de HEAD y no coincide con el padre de un merge reciente sin ediciones; no se toca',
                ]);
            }
        } catch (\Throwable $e) {
            Log::channel('roadmap_externo')->warning('sync-checkout-principal-reparar-error', ['error' => $e->getMessage()]);
        }

        return false;
    }

    /** #4126 — rama ya en main: sincroniza contra el primer padre del merge (el main de antes). */
    protected function syncTrasRamaYaIntegrada(string $sha): void
    {
        $padre = $sha === '' ? null : $this->git(['rev-parse', '--verify', '--quiet', $sha . '^1']);
        $segundo = $sha === '' ? null : $this->git(['rev-parse', '--verify', '--quiet', $sha . '^2']);
        if (! $padre || ! $padre->isSuccessful() || ! $segundo->isSuccessful()) {
            Log::channel('roadmap_externo')->info('sync-checkout-principal-omitido', [
                'motivo' => 'rama ya integrada sin commit de merge: nada que reconstruir', 'merge_commit' => $sha,
            ]);

            return;
        }
        $this->syncCheckoutPrincipal($sha, trim($padre->getOutput()));
    }

    protected function syncCheckoutPrincipalInterno(string $sha, string $shaAnterior): bool
    {
        $principal = $this->checkoutPrincipalPath();
        if ($principal === $this->workDir()) {
            return true; // mismo path (tests): nada que sincronizar.
        }

        try {
            $rama = trim((new Process(['git', 'rev-parse', '--abbrev-ref', 'HEAD'], $principal))->mustRun()->getOutput());
        } catch (\Throwable $e) {
            Log::channel('roadmap_externo')->warning('sync-checkout-principal-no-branch', ['error' => $e->getMessage()]);

            return false;
        }

        if ($rama !== 'main') {
            Log::channel('roadmap_externo')->info('sync-checkout-principal-omitido', [
                'motivo' => 'checkout principal en otra rama', 'rama_actual' => $rama, 'merge_commit' => $sha,
            ]);

            return false;
        }

        // Two-way merge (tree viejo → tree nuevo) directo sobre índice + árbol de trabajo: git
        // actualiza SOLO lo que el merge tocó y el checkout no había modificado, y aborta
        // ATÓMICAMENTE (sin escribir nada) si hay traslape real con una edición local sin
        // commitear — ver docblock arriba.
        $readTree = new Process(['git', 'read-tree', '-u', '-m', $shaAnterior, $sha], $principal);
        $readTree->setTimeout(60);
        $readTree->run();

        if (! $readTree->isSuccessful()) {
            Log::channel('roadmap_externo')->warning('sync-checkout-principal-sucio', [
                'motivo' => 'cambios locales sin commitear se traslapan con archivos que este merge también toca, no se sincroniza para no perderlos',
                'merge_commit' => $sha, 'sha_anterior' => $shaAnterior,
                'detalle' => trim($readTree->getErrorOutput()),
            ]);

            return false;
        }

        Log::channel('roadmap_externo')->info('sync-checkout-principal-ok', ['merge_commit' => $sha]);

        return true;
    }

    /**
     * #9990466 — dispara el rebuild del bundle DETACHED (setsid nohup … &, mismo patrón que
     * `SchedulerCommand::lanzarVueltaItem()`) para que NO bloquee a quien llamó a `drain()` — el
     * scheduler sostiene `scheduler.lock` durante todo `drain()`, así que un rebuild síncrono aquí
     * volvería a congelar el despacho, que es justo lo que este item corrige. Serializado con
     * `BUILD_LOCK` (flock del binario `flock(1)`, bloqueante): si ya hay un rebuild post-merge en
     * curso, este espera su turno en vez de correr encimado — así el bundle final queda consistente
     * con TODO lo que aterrizó, sin duplicar compilaciones. Corre bajo el SEMÁFORO general de builds
     * (deploy/circuito/npm-build.sh) para no chocar con builds del ejecutor; CIRCUITO_BUILD_MODE=prod
     * → build de producción. NUNCA config:cache (rompe env() en runtime en este box → IA/WhatsApp
     * NULL). Best-effort: un fallo de build NO revierte el merge (el código ya está en main) ni
     * tumba el scheduler; queda en su propio log.
     * #9991170 — también corre `permission:cache-reset`: con CACHE_DRIVER=file la caché de permisos
     * de Spatie es por checkout, así que una migración de permisos aplicada desde el worktree del
     * item dejaba al checkout principal (nginx) sirviendo la lista vieja hasta un reset manual.
     */
    protected function triggerRebuildAsync(): void
    {
        try {
            $script = base_path('deploy/circuito/npm-build.sh');
            $log    = storage_path('logs/rebuild-post-merge.log');
            $interno = 'CIRCUITO_BUILD_MODE=prod bash ' . escapeshellarg($script)
                . '; RC=$?'
                . '; php artisan view:clear; php artisan route:clear; php artisan config:clear'
                . '; php artisan permission:cache-reset; php artisan view:cache'
                . '; exit $RC';
            $cmd = 'exec 3>&- 4>&- 5>&- 6>&- 7>&- 8>&- 9>&- 2>/dev/null; setsid nohup flock '
                . escapeshellarg($this->rutaBuildLock()) . ' -c ' . escapeshellarg($interno)
                . ' >> ' . escapeshellarg($log) . ' 2>&1 &';

            Process::fromShellCommandline($cmd, base_path())->run();

            Log::channel('roadmap_externo')->info('rebuild-post-merge-disparado', ['at' => time()]);
        } catch (\Throwable $e) {
            Log::channel('roadmap_externo')->warning('rebuild-post-merge-disparo-fallo', ['error' => $e->getMessage()]);
        }
    }

    /** Toggle del guard de frontend: setting `circuito_frontend_gate`='1' (OFF por default). */
    private function frontendGateOn(): bool
    {
        return (string) \Illuminate\Support\Facades\DB::table('settings')
            ->where('key', 'circuito_frontend_gate')->value('value') === '1';
    }

    /** #1817 — ¿hay cupo en 'listo-para-ver'? Tope config('circuito.listo_para_ver.tope', 6). */
    private function cupoListoParaVer(): bool
    {
        return RoadmapItem::where('estado_aprobacion', 'listo-para-ver')->count()
            < (int) config('circuito.listo_para_ver.tope', 6);
    }

    /**
     * Frontend tocado con el gate ON: aborta el merge y deja el item EN COLA para la revisión visual
     * de Irving (estado requiere_irving). NO es un error — el cambio queda intacto en su rama.
     * Devuelve escalado=false porque ya fijamos el estado aquí (evita el re-log "escalado" del drain).
     */
    private function holdForReview(RoadmapItem $item, string $branch, array $fe): array
    {
        $lista = implode(', ', array_slice($fe, 0, 6)) . (count($fe) > 6 ? '…' : '');
        $item->estado_aprobacion  = 'listo-para-ver';
        $item->revision_ui        = true;
        $item->revisado_at        = now();
        $item->aprobado_por       = 'merge-runner(frontend-gate)';
        $item->comentarios_claude = (string) $item->comentarios_claude
            . "\n\n--- EN COLA PARA REVISIÓN VISUAL (guard frontend, " . now()->toDateTimeString() . ") ---\n"
            . "El merge de {$branch} toca frontend ({$lista}); con el gate ON NO se auto-mergea para que un "
            . "render roto no tumbe la Torre en tu ausencia. Revísalo visual y mergéalo a mano si está bien "
            . "(git merge --no-ff {$branch}), o quita el gate (setting circuito_frontend_gate=0).\n";
        $item->save();

        \Illuminate\Support\Facades\Log::channel('roadmap_externo')
            ->info('merge-frontend-en-cola', ['item' => $item->id, 'branch' => $branch, 'archivos' => $fe]);

        return ['estado' => 'en_cola', 'ok' => false, 'escalado' => false, 'merge_commit' => null,
            'salida' => "Frontend EN COLA para tu revisión visual (no auto-mergeado): {$lista}", 'at' => time()];
    }

    /** Marca el item como integrado + CLASIFICA UI/backend y auto-archiva lo backend. */
    protected function markMerged(RoadmapItem $item, string $sha, string $branch, array $req = [], string $pruebas = 'n/a (rama ya integrada)'): void
    {
        // #9990732 — GUARDA LO CRÍTICO PRIMERO. `main` ya avanzó (update-ref, en performMerge())
        // cuando se llega aquí; si el proceso muere (timeout/kill/OOM) en cualquier paso de ABAJO
        // (clasificarUi() dispara un `git diff` en subproceso — el punto real de riesgo), el item
        // debe quedar YA marcado `completado` con su `merge_commit`, no huérfano indistinguible de
        // "nadie lo trabajó" (eso volvía al reaper re-encolarlo de por vida pese a estar en main).
        $item->merge_commit = $sha;
        if ($item->status !== 'done') {
            $item->status = 'done';
        }
        $item->estado_aprobacion = 'completado';
        $item->save();

        // Resto: enriquecimiento NO esencial — si algo de esto falla, ya no deja al item huérfano.
        try {
            // #1035 — el merge a main ES el momento en que «decisión tomada» pasa a «decisión
            // ejecutada»: estampa el hash en cada pregunta del brief que ya tenía opción elegida.
            $item->marcarPreguntasEjecutadas($sha, 'merge-runner');

            // CIRC-02b PASO 3 — cierre real automático: consume las respuestas pendientes de Irving.
            $item->consumirRespuestasPendientes('merge-runner');

            // Clasificación UI vs backend por los archivos que trajo el merge (HEAD^1..HEAD = main previo..fusión).
            $clasif = $this->clasificarUi($sha);
            $item->revision_ui = $clasif['ui'];
            $item->ui_hint     = $clasif['hint'];

            // Backend/interno (sin efecto visible) → fuera del radar: AUTO-ARCHIVA (queda en Historial, reversible).
            // UI-verificable → NO se archiva: espera la revisión visual de Irving.
            if ($clasif['ui'] === false) {
                $item->archivado_at  = now();
                $item->archivado_por = 'merge-runner (backend auto)';
            }

            $log = $item->log ?: [];
            $log[] = ['ts' => now()->toIso8601String(), 'por' => 'merge-runner', 'evento' => 'merge_a_main',
                'branch' => $branch, 'merge_commit' => $sha,
                'revision_ui' => $clasif['ui'], 'archivado' => ($clasif['ui'] === false)];
            // #1724 — registro de la mezcla en el MISMO log del item (no hay uno paralelo): quién la
            // aprobó (persona o regla automática), qué verificación corrió y su resultado.
            $persona = RoadmapCircuitoService::solicitudDePersona($req);
            $log[] = ['ts' => now()->toIso8601String(), 'por' => 'merge-runner', 'evento' => 'merge_registro',
                'item' => $item->id, 'branch' => $branch, 'merge_commit' => $sha,
                'aprobado_por' => $persona ? (string) ($req['by'] ?? 'persona')
                    : 'regla-automatica:nivel-' . ($item->nivel_riesgo ?: 'sin-nivel') . ' (' . ($req['by'] ?? 'auto') . ')',
                'trigger' => $req['trigger'] ?? null, 'nivel' => $item->nivel_riesgo,
                'pruebas' => 'verificacion MergeRunner: php -l + artisan bootea + pruebas por nombre (' . $pruebas . ')',
                'resultado' => 'ok'];
            $item->log = $log;
            $item->save();
        } catch (\Throwable $e) {
            Log::channel('roadmap_externo')->warning('markmerged-enriquecimiento-fallo', [
                'item' => $item->id, 'merge_commit' => $sha, 'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * ¿El merge tocó archivos con EFECTO VISIBLE en la UI? (.vue/.blade.php/.css/.scss/resources/js).
     * Devuelve ['ui'=>bool, 'hint'=>?string]. `hint` (solo para UI) resume QUÉ cambió / DÓNDE mirarlo.
     * Si no se pueden listar los archivos → ui=true (falla-seguro: mejor pedir revisión de más que archivar de más).
     */
    private function clasificarUi(string $sha): array
    {
        // Archivos que la fusión incorporó a main (primer padre = main previo; el merge = $sha).
        $out = $this->git(['diff', '--name-only', $sha . '^1', $sha])->getOutput();
        $files = array_values(array_filter(preg_split('/\R/', trim($out))));

        if (! $files) {
            return ['ui' => true, 'hint' => 'No se pudieron listar los archivos del merge — marcado para revisión visual por precaución.'];
        }

        $esUi = static function (string $f): bool {
            return str_ends_with($f, '.vue')
                || str_ends_with($f, '.blade.php')
                || str_ends_with($f, '.css')
                || str_ends_with($f, '.scss')
                || str_starts_with($f, 'resources/js/');
        };

        $uiFiles = array_values(array_filter($files, $esUi));
        if (! $uiFiles) {
            return ['ui' => false, 'hint' => null];
        }

        // Pista para el radar visual: dónde mirar (rutas UI, hasta 6) + cuántos archivos totales.
        $muestra = array_slice($uiFiles, 0, 6);
        $extra   = count($uiFiles) - count($muestra);
        $donde   = implode(', ', $muestra) . ($extra > 0 ? " (+{$extra} más)" : '');
        $hint    = 'Cambió la interfaz. Revisar en el navegador: ' . $donde
            . '. Probar que la pantalla afectada carga y el cambio se ve/funciona; recompilar assets si aplica (npm run dev).';

        return ['ui' => true, 'hint' => $hint];
    }

    /** Construye un resultado de FALLO; $escalate marca que el item debe ir a la bandeja de Irving. */
    /** Deja el item esperando a una persona: fuera del pool, rama intacta, sin escalar ni tocar git. */
    private function retenerParaPersona(RoadmapItem $item, string $evento, string $motivo): array
    {
        $item->esperando_merge_irving  = true;
        $item->excluir_pool_automatico = true;
        $item->log = array_merge($item->log ?: [], [[
            'ts' => now()->toIso8601String(), 'por' => 'merge-runner', 'evento' => $evento,
            'branch' => $item->branch, 'motivo' => $motivo,
        ]]);
        $item->save();
        Log::channel('roadmap_externo')->info('merge-retenido-para-persona', ['item' => $item->id, 'evento' => $evento]);

        return $this->fail($motivo, false);
    }

    /**
     * #4426 — deja la carpeta de trabajo idéntica a su HEAD (solo `workDir()`, nunca el checkout
     * principal ni los slots). Devuelve null si quedó limpia, o un texto con lo que sigue sucio.
     */
    protected function limpiarWorkDir(): ?string
    {
        $dir = realpath($this->workDir()) ?: $this->workDir();
        if ($dir === '/var/www/megaisp' || str_starts_with($dir, '/home/meganet/circuito/')) {
            return null; // jamás tocar el principal ni un slot
        }
        $gitDir = trim($this->git(['rev-parse', '--git-dir'])->getOutput());
        $abs = str_starts_with($gitDir, '/') ? $gitDir : $dir . '/' . $gitDir;
        if ($gitDir !== '' && is_file($abs . '/MERGE_HEAD')) {
            $this->git(['merge', '--abort']);
        }
        $this->git(['reset', '--hard', 'HEAD']);
        $this->git(['clean', '-fd']);
        $st = $this->git(['status', '--porcelain']);
        $sucio = trim($st->getOutput());

        return (! $st->isSuccessful() || $sucio !== '') ? ($sucio !== '' ? $this->listaCorta(array_slice(preg_split('/\R/', $sucio), 0, 6)) : 'git status falló') : null;
    }

    private function fail(string $salida, bool $escalate): array
    {
        return ['estado' => 'error', 'ok' => false, 'merge_commit' => null,
            'salida' => $salida, 'escalado' => $escalate, 'at' => time()];
    }

    /**
     * ¿Hay cambios sin commitear en archivos que este merge TAMBIÉN toca?
     *
     * Devuelve la lista (recortada, para el mensaje de error) de los archivos en conflicto, o null
     * si no hay ninguno — que es el caso normal aunque el árbol tenga otras cosas sucias.
     *
     * FAIL-CLOSED: si no se puede calcular el footprint de la rama (ref rara, git que falla), se
     * cae al criterio conservador de antes y se reporta TODO lo sucio → el merge se rechaza. Nunca
     * al revés: la duda jamás abre la puerta a pisar trabajo no commiteado.
     */
    private function sucioEnConflictoCon(string $branch): ?string
    {
        // Cambios sin commitear en archivos TRACKEADOS (staged + unstaged) vs HEAD.
        // -z evita el quoting de git para rutas con espacios/acentos (este repo tiene ambos).
        $diffSucio = $this->git(['diff', '--name-only', '-z', 'HEAD']);
        if (! $diffSucio->isSuccessful()) {
            return 'no se pudo leer el estado del árbol';
        }
        $sucios = $this->rutasZ($diffSucio->getOutput());
        if (! $sucios) {
            return null; // árbol limpio: nada que proteger
        }

        // Footprint del merge = lo que la rama cambió desde su punto de partida con main.
        $diffRama = $this->git(['diff', '--name-only', '-z', 'main...' . $branch]);
        if (! $diffRama->isSuccessful()) {
            return $this->listaCorta($sucios); // fail-closed
        }
        $footprint = $this->rutasZ($diffRama->getOutput());

        $choque = array_values(array_intersect($sucios, $footprint));

        return $choque ? $this->listaCorta($choque) : null;
    }

    /** Parte una salida de git `-z` (rutas separadas por NUL) en un arreglo de rutas. */
    private function rutasZ(string $out): array
    {
        return array_values(array_filter(explode("\0", $out), fn ($r) => $r !== ''));
    }

    /** Lista legible para el mensaje de error: primeras 5 rutas + "y N más". */
    private function listaCorta(array $rutas): string
    {
        $muestra = array_slice($rutas, 0, 5);
        $resto   = count($rutas) - count($muestra);

        return implode(', ', $muestra) . ($resto > 0 ? " y {$resto} más" : '');
    }

    private function git(array $args): Process
    {
        $p = new Process(array_merge(['git'], $args), $this->workDir());
        $p->setTimeout(120);
        $p->run();

        return $p;
    }
}
