<?php

namespace App\Modules\Addons\Roadmap;

use App\Modules\BaseModuleServiceProvider;

class ModuleServiceProvider extends BaseModuleServiceProvider
{
    protected string $moduleSlug = 'addon-roadmap';
    protected string $moduleType = 'addon';

    public function register(): void
    {
        parent::register();

        // Item #876 — el catálogo de acciones de la Consola se puebla UNA vez por request y se
        // comparte como singleton (evita re-declarar en cada inyección).
        $this->app->singleton(
            \App\Modules\Addons\Roadmap\Services\ConsolaAcciones\ConsolaAccionCatalogo::class,
            function () {
                $catalogo = new \App\Modules\Addons\Roadmap\Services\ConsolaAcciones\ConsolaAccionCatalogo();
                \App\Modules\Addons\Roadmap\Services\ConsolaAcciones\TorreAccionesCatalogo::declarar($catalogo);

                return $catalogo;
            }
        );
    }

    public function boot(): void
    {
        parent::boot();

        // #2205 — rutas de dependencias de Control de desarrollo, en archivo propio.
        $this->loadRoutesFrom(__DIR__ . '/routes_control_dependencias.php');
        $this->loadRoutesFrom(__DIR__ . '/routes_control_prioridades.php');

        $this->vigilarProcesosProgramados();

        if ($this->app->runningInConsole()) {
            $this->commands([
                \App\Modules\Addons\Roadmap\Console\SembrarMapaRedCommand::class,
                \App\Modules\Addons\Roadmap\Console\LiberarCascadaMapaRedCommand::class,
                // #9991041 (sub-item de #9991034) — re-dispara el hook de cierre en cascada sobre
                // paraguas ya listos para cerrar pero atascados por falta de un save() posterior.
                \App\Modules\Addons\Roadmap\Console\RecerrarParaguasCommand::class,
                \App\Modules\Addons\Roadmap\Console\RamaItemCommand::class,
                // #2199 — inventario de Control de desarrollo (simulación por defecto).
                \App\Modules\Addons\Roadmap\Console\ControlDescubrirCommand::class,
                // #2205 — dependencias sugeridas por análisis estático (simulación por defecto).
                \App\Modules\Addons\Roadmap\Console\ControlDependenciasCommand::class,
                // #1050 (paso A de #1030) — etiqueta de módulo → módulo del registro.
                \App\Modules\Addons\Roadmap\Console\MapearModulosCommand::class,
                \App\Modules\Addons\Roadmap\Console\IntegrarItemCommand::class,
                \App\Modules\Addons\Roadmap\Console\FlagsCommand::class,
                \App\Modules\Addons\Roadmap\Console\CuotaRenovarCommand::class, // #1887
                \App\Modules\Addons\Roadmap\Console\TopeCuotaCommand::class, // #3077 tope del freno de cuota
                // #170 — el freno de mano fuera de la base. Van juntos y al lado de FlagsCommand
                // porque son el mismo mecanismo visto desde consola: `flags` lo lee, éstos lo mueven.
                \App\Modules\Addons\Roadmap\Console\PausarCommand::class,
                \App\Modules\Addons\Roadmap\Console\ReanudarCommand::class,
                // #1391 — pausa del auto-merge de items B y C (un solo interruptor).
                \App\Modules\Addons\Roadmap\Console\AutoMergeBCCommand::class,
                \App\Modules\Addons\Roadmap\Console\OpcionRecomendadaCommand::class,
                \App\Modules\Addons\Roadmap\Console\CompuertasSondaCommand::class,
                \App\Modules\Addons\Roadmap\Console\JarvisVigilarCommand::class,
                \App\Modules\Addons\Roadmap\Console\RegistrarEjecucionCommand::class,
                \App\Modules\Addons\Roadmap\Console\VivoCommand::class,
                \App\Modules\Addons\Roadmap\Console\RelanzarSlotCommand::class,
                \App\Modules\Addons\Roadmap\Console\DisparoCheckCommand::class,
                // Aislamiento por worktree #334 Fase 0
                \App\Modules\Addons\Roadmap\Console\ProvisionWorktreeCommand::class,
                // Runner de merge (#334 F0-fix): merge on-box como meganet
                \App\Modules\Addons\Roadmap\Console\MergeRunCommand::class,
                // Paralelo #334 Fase 1
                \App\Modules\Addons\Roadmap\Console\SchedulerCommand::class,
                \App\Modules\Addons\Roadmap\Console\ClaimNextCommand::class,
                \App\Modules\Addons\Roadmap\Console\ReapStuckCommand::class,
                // Watchdog del equipo + auto-recuperación del supervisor (#334)
                \App\Modules\Addons\Roadmap\Console\WatchdogCommand::class,
                // Agente revisor #338
                \App\Modules\Addons\Roadmap\Console\RevisarItemCommand::class,
                \App\Modules\Addons\Roadmap\Console\RevisarBacklogCommand::class,
                \App\Modules\Addons\Roadmap\Console\RevisorFlagCommand::class,
                // IA económica del supervisor (#1076): gasto por pieza y comparación de modelos
                \App\Modules\Addons\Roadmap\Console\GastoIaCommand::class,
                \App\Modules\Addons\Roadmap\Console\ModoIaCommand::class,
                \App\Modules\Addons\Roadmap\Console\CompararModelosIaCommand::class,
                \App\Modules\Addons\Roadmap\Console\BriefCCommand::class,
                \App\Modules\Addons\Roadmap\Console\ProponerOpcionesCommand::class,
                \App\Modules\Addons\Roadmap\Console\DestrabeCommand::class,
                // Pasada de priorización por riesgo (seguridad/dinero → ALTA + brief) (#334)
                \App\Modules\Addons\Roadmap\Console\PriorizarSeguridadCommand::class,
                // Backfill de reporte_coloquial + regla en creación (#427)
                \App\Modules\Addons\Roadmap\Console\BackfillReporteColoquialCommand::class,
                \App\Modules\Addons\Roadmap\Console\ResumenNaturalCommand::class,
                // FASE 2A.3 — separa el freno humano del consejo del clasificador
                \App\Modules\Addons\Roadmap\Console\BackfillBloqueosCommand::class,
                \App\Modules\Addons\Roadmap\Console\CoherenciaPoolCommand::class,
                // #233 — candado: scripts de deploy/circuito/ que el crontab invoca deben ser +x
                \App\Modules\Addons\Roadmap\Console\CoherenciaCronCommand::class,
                \App\Modules\Addons\Roadmap\Console\RetriageFrenosCommand::class,
                \App\Modules\Addons\Roadmap\Console\InventarioSpecCommand::class,
                \App\Modules\Addons\Roadmap\Console\VerificarSoloLecturaCommand::class,
                // FASE 2A.3 — digest diario: prod tocada, decisiones mudas, dependencia del fallback
                \App\Modules\Addons\Roadmap\Console\DigestCommand::class,
                // Consejo asesor — piloto mínimo, 1 rol, manual (#344)
                \App\Modules\Addons\Roadmap\Console\AdvisorCobranzaCommand::class,
                // Autopilot: decide solo lo respaldado, deja a Irving lo indispensable (#507)
                \App\Modules\Addons\Roadmap\Console\AutopilotCommand::class,
                \App\Modules\Addons\Roadmap\Console\ParquearTimeoutCommand::class,
                \App\Modules\Addons\Roadmap\Console\SoltarClaimCommand::class,
                \App\Modules\Addons\Roadmap\Console\CerrarVueltaCommand::class,
                // FASE 4b (#9990418): freno-con-expiración cuando causa=limite_cuenta
                \App\Modules\Addons\Roadmap\Console\FrenoPorLimiteCommand::class,
                // Backfill de briefs de la bandeja para poblar confianza/reversible (#507)
                \App\Modules\Addons\Roadmap\Console\RebriefBandejaCommand::class,
                // TORRE V2 — Jarvis (autoridad intermedia) y el kit de la terminal:
                // consultar en vez de despertar a Irving, reportar sin pisar, y partir en sub-items.
                \App\Modules\Addons\Roadmap\Console\JarvisCommand::class,
                \App\Modules\Addons\Roadmap\Console\ConsultarSupervisorCommand::class,
                \App\Modules\Addons\Roadmap\Console\ReportarItemCommand::class,
                \App\Modules\Addons\Roadmap\Console\SubItemCommand::class,
                // #895 — estima si el item cabe en una vuelta antes de picar código
                \App\Modules\Addons\Roadmap\Console\CabidaCommand::class,
                // #9991137 — medidor mecánico del disparador de la deuda #9991129 (Hoja de ruta)
                \App\Modules\Addons\Roadmap\Console\MedirHojaDeRutaCommand::class,
                // #9991163 — purga en disco de adjuntos borrados hace >30 días (agendado en Kernel)
                \App\Modules\Addons\Roadmap\Console\AdjuntosPurgarCommand::class,
                // #9991165 — bloque ADJUNTOS para el prompt de la terminal (+ guard fail-closed) y promoción a docs/
                \App\Modules\Addons\Roadmap\Console\AdjuntosPromptCommand::class,
                \App\Modules\Addons\Roadmap\Console\AdjuntoPromoverCommand::class,
                \App\Modules\Addons\Roadmap\Console\EvidenciaVisualCommand::class,
                // #566 — footprint a los "Sin clasificar": sin él cada uno serializa la flota.
                \App\Modules\Addons\Roadmap\Console\ClasificarModuloCommand::class,
                // #566 — re-triaje de la bandeja con el carril mecánico
                \App\Modules\Addons\Roadmap\Console\RetriarBandejaCommand::class,
                \App\Modules\Addons\Roadmap\Console\VaciarBandejaABCommand::class,
                // #566 — destrabe: enruta cada item a lo que ESPERA de verdad (merge/decisión/consolidado)
                \App\Modules\Addons\Roadmap\Console\DestrabarCommand::class,
                // #559 — MOTOR DE AUDITORÍA CONTINUA: el generador de trabajo. Cierra el hueco que
                // quedaba (repartir y juzgar ya existían; generar, no), para que la cola no se vacíe.
                \App\Modules\Addons\Roadmap\Console\AuditorCommand::class,
                // #9990033 (FASE 2b-ii de #908) — modo barrido: punto de entrada del ciclo completo
                // (tomarCandado → elegirModulo → explorar → crear hallazgos → marcarBarrido → liberarCandado).
                \App\Modules\Addons\Roadmap\Console\BarridoCommand::class,
                // #921 Fase 2 / #957 — reactiva diario los items agendados cuya fecha ya pasó.
                \App\Modules\Addons\Roadmap\Console\ReactivarAgendadosCommand::class,
                // #902 — mide disparos/aflojos por término de la válvula de contexto; read-only.
                \App\Modules\Addons\Roadmap\Console\MedirValvulaContextoCommand::class,
                // #764 (Pieza 1a de #672) — backfill histórico de torre_frontera_dura_eventos.
                \App\Modules\Addons\Roadmap\Console\BackfillFronteraDuraEventosCommand::class,
                // #976 (Fase 3 de #905) — backfill de frontera_valvula para items existentes.
                \App\Modules\Addons\Roadmap\Console\BackfillFronteraValvulaCommand::class,
                // #9990905 (CIRC-03 Fase B) — clasifica motivo_espera de items conocidos + barrido propuesta.
                \App\Modules\Addons\Roadmap\Console\ClasificarMotivoEsperaCommand::class,
                \App\Modules\Addons\Roadmap\Console\ClasificarNivelHeuristicoCommand::class,
                // #674 (Pieza 3 de #646) — cruza reversible/confianza autodeclarados contra
                // revert/escalada/reabertura reales; read-only.
                \App\Modules\Addons\Roadmap\Console\MedirAutodeclaracionCommand::class,
                \App\Modules\Addons\Roadmap\Console\JarvisIconosImportarCommand::class,
                // #1006 — backfill de enlace_revision (tier 2: URL de respaldo del módulo) en
                // items completados que lo tienen vacío.
                \App\Modules\Addons\Roadmap\Console\BackfillEnlaceRevisionCommand::class,
                // #215 — cortar una vuelta por PID/PGID del registro propio, nunca por pkill -f.
                \App\Modules\Addons\Roadmap\Console\CortarVueltaCommand::class,
                // #711 (Jarvis Parte 1) — índice vivo derivado del sistema real + su consulta.
                \App\Modules\Addons\Roadmap\Console\JarvisIndexarCommand::class,
                \App\Modules\Addons\Roadmap\Console\JarvisPreguntarCommand::class,
                // #805 (Jarvis Parte 3a, sub-item de #713) — motor de sugerencias, solo lectura.
                \App\Modules\Addons\Roadmap\Console\JarvisSugerirCommand::class,
                // #744 (Fase 3 de #624) — mecanismo de reconstrucción de items P0 no-mergeados
                // (reabre_item_id). Solo el mecanismo: la ejecución real es una vuelta posterior.
                \App\Modules\Addons\Roadmap\Console\ReconstruirP0Command::class,
                // #747 (sub-item de #279) — auditoría retroactiva READ-ONLY de merges que pudieron
                // entrar sin aprobación fresca de Irving. Nunca revierte nada (opción descartada).
                \App\Modules\Addons\Roadmap\Console\AuditarMergesPostAprobacionCommand::class,
                // #9990843 — auditoría retroactiva READ-ONLY de items con >1 rama
                // circuito/item-<id>-* (riesgo de rama huérfana con trabajo real sin mergear).
                \App\Modules\Addons\Roadmap\Console\AuditarRamasHuerfanasCommand::class,
                // #914 (Fase 3 de #911) — aviso temprano al perdedor de una colisión en vuelo: la
                // terminal lo consulta en puntos naturales de su vuelta en vez de enterarse hasta
                // circuito:integrar.
                \App\Modules\Addons\Roadmap\Console\EstadoItemCommand::class,
                \App\Modules\Addons\Roadmap\Console\FronteraVerificarCommand::class,
                // CIRC-02b PASO 3 (#9990901) — bloque "RESPUESTA DE IRVING" a anteponer al
                // prompt del ejecutor cuando el item tiene respuestas sin consumir en
                // roadmap_item_respuestas. Lo llama deploy/circuito/vuelta.sh en modo POR-ITEM.
                \App\Modules\Addons\Roadmap\Console\RespuestaPromptCommand::class,
                // #988 — motor de detección de una vuelta (php -l + boot + tests + dry-run de
                // migraciones) vive ahora en app/Console/Commands/Circuito/ (autodiscovery vía
                // Kernel::commands(), item #9990053 q4), no aquí.
                // #9990346 — detector READ-ONLY de items completados sin mergear cuyo trabajo fue
                // re-implementado desde cero por otro item. Solo informa; la confirmación es humana.
                \App\Modules\Addons\Roadmap\Console\DetectarReimplementadosCommand::class,
                // #9990736 (Fase 1 de #9990730, sub-item de #9990719) — categoriza items completado
                // con branch sin merge_commit (rama_inexistente / solo_registro / divergencia_real).
                // Solo lectura de git, sin scheduler todavía (eso es la Fase 2, sub-item aparte).
                \App\Modules\Addons\Roadmap\Console\AuditarHuerfanosCommand::class,
                \App\Modules\Addons\Roadmap\Console\ControlSaludCommand::class,
            ]);
        }
    }

    /**
     * FASE 2A.7 (#808) — cada proceso programado sella su último latido AL TERMINAR BIEN.
     *
     * Un SOLO listener para todos, en vez de instrumentar comando por comando: así un proceso nuevo
     * sólo necesita su fila en `config('circuito.procesos_programados')` y no existe el escenario de
     * "se agregó el cron y se olvidó el latido". La lista de qué se vigila vive en la config, que es
     * también donde se declara QUÉ SE PIERDE si deja de correr.
     *
     * Sólo cuenta la salida 0: un comando que aborta no es un proceso que corrió.
     *
     * Item #875 — `CommandStarting` sella el inicio (para `duracion_ms` del pulso); el pulso en sí
     * (una fila en `circuito_motor_pulsos` por corrida, ok o fallo) lo escribe
     * `RoadmapCircuitoService::sellarLatido()/sellarFallo()`, llamadas por este mismo listener.
     */
    private function vigilarProcesosProgramados(): void
    {
        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Console\Events\CommandStarting::class,
            function (\Illuminate\Console\Events\CommandStarting $e) {
                if (! $e->command) {
                    return;
                }
                try {
                    app(\App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService::class)
                        ->marcarInicioMotor($e->command);
                } catch (\Throwable) {
                    // El registro jamás puede tumbar al comando que va a correr.
                }
            }
        );

        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Console\Events\CommandFinished::class,
            function (\Illuminate\Console\Events\CommandFinished $e) {
                if (! $e->command) {
                    return;
                }
                try {
                    $svc = app(\App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService::class);

                    if ($e->exitCode === 0) {
                        $svc->sellarLatido($e->command, $e->input);
                    } else {
                        // Salida != 0 es un FALLO, y se registra con su código. Sin esto, un motor
                        // que se cae en cada intento pero logró una corrida buena hace rato se ve
                        // sano: el latido está fresco y nada más lo contradice.
                        $svc->sellarFallo($e->command, "exit code {$e->exitCode}");
                    }
                } catch (\Throwable) {
                    // El registro jamás puede tumbar al comando que acaba de correr.
                }
            }
        );
    }
}
