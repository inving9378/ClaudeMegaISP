<?php

namespace App\Console;

use App\Modules\Core\Configuracion\Repositories\CommandConfigRepository;
use App\Modules\Core\Configuracion\Repositories\FrequencyCommandRepository;
use App\Modules\Core\Configuracion\Models\BillingReminder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected $commands = [];

    /**
     * Define the application's command schedule.
     *
     * @param \Illuminate\Console\Scheduling\Schedule $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $commandConfigRepository = new CommandConfigRepository();
        $commandConfigs = $commandConfigRepository->getAllCommandActive();
        $currentHour = now()->format('H:i');
        foreach ($commandConfigs as $commandConfig) {
            $frequencyCommandRepository = new FrequencyCommandRepository();
            $frequency = $frequencyCommandRepository->getNameFrequencyFilterById($commandConfig->frequency_id);
            $timeExecution = $commandConfig->execution_time;
            if ($timeExecution && $timeExecution != $currentHour) continue;
            $schedule->command($commandConfig->process_name)->$frequency($timeExecution)->withoutOverlapping();
        }
        // #2486 — avisos de mínimo en inventario (no hace nada si la clave está apagada)
        $schedule->command('inventario:alertas-minimo')->hourly()->withoutOverlapping();
        // #2537 — vence entregas a colaborador sin confirmar y avisa préstamos vencidos (no hace nada con la clave apagada)
        $schedule->command('inventario:entregas-vencer')->everyFifteenMinutes()->withoutOverlapping();

        /*  $schedule->command('app:server-status-command')->everyMinute();
        $schedule->command('app:reminder-payment-command')->dailyAt('03:00');
        $schedule->command('app:send-all-emails-command')->everyFiveMinutes(); */

        // Antes de invoice:create-proformas (03:00): concluir pausas hoy recalcula fecha_corte
        // para que esa corrida ya la retome normal en el mismo día.
        $schedule->command('billing:procesar-pausas')->dailyAt('02:00')->withoutOverlapping();
        $schedule->command('invoice:create-proformas')->dailyAt('03:00')->withoutOverlapping();
        // #3775: aviso de tareas por vencer; apagado por default (config/scheduling.php).
        if (config('scheduling.aviso_por_vencer')) {
            $schedule->command('scheduling:avisar-por-vencer')->hourly()->withoutOverlapping();
        }
        // FR-06 (#540): estado de cuenta mensual de bloqueados e inactivos con adeudo. Solo con el
        // interruptor (BILLING_ESTADO_CUENTA_MENSUAL, apagado por default); genera, no envía.
        if (config('billing.estado_cuenta_mensual')) {
            $schedule->command('facturacion:estados-cuenta-mensuales')->dailyAt('04:00')->withoutOverlapping();
        }
        $schedule->command('billing:send-pending-notifications')->everyFifteenMinutes()->withoutOverlapping();
        // Item #571, Parte B: toma la corrida de correcciones que deja una actualización (una sola vez).
        $schedule->command('facturacion:correcciones-automaticas')->everyTenMinutes()->withoutOverlapping();
        // Item #577: convierte users.password base64 -> bcrypt (todos). Idempotente: tras la primera
        // corrida no encuentra nada que cambiar. Guarda el valor anterior en password_legacy.
        $schedule->command('auth:rehash-passwords --todos')->dailyAt('03:30')->withoutOverlapping();
        $schedule->command('auditoria:minar-bitacora')->everyFifteenMinutes()->withoutOverlapping();
        $schedule->command('app:mikrotik-sync-command')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('mikrotik:sync-consumption')->everyTenMinutes()->withoutOverlapping();
        // Item #1172: apagable con METRICAS_PING_LEGACY=false (config/metricas.php) cuando el colector
        // cubra los mismos clientes; encendido por default.
        if (config('metricas.ping_legacy_activo', true)) {
            $schedule->command('mikrotik:sync-ping')->everyFiveMinutes()->withoutOverlapping();
        }
        if (config('ping_externo.enabled')) {
            $schedule->command('mikrotik:sync-ping-externo')->everyFiveMinutes()->withoutOverlapping();
        }
        $schedule->command('clientes:alerta-perdida-paquetes')->everyFiveMinutes()->withoutOverlapping();
        // Item #988: tráfico por VLAN de los dedicados, cada minuto. Siempre registrado: el comando
        // sale sin hacer nada si «Monitoreo de dedicados» está apagado en Configuración. En segundo
        // plano para que un router lento no retrase el resto del minuto; el candado vence a los 5 min
        // si una corrida muere a medias.
        $schedule->command('metricas:colectar')->everyMinute()->withoutOverlapping(5)->runInBackground();
        $schedule->command('metricas:purgar')->dailyAt('03:50')->withoutOverlapping();
        $schedule->command('metricas:asegurar-dedicados')->dailyAt('03:40')->withoutOverlapping();
        // Item #676: cada 30 min, ventana mayor a los ~18 min de los 5 tries internos de
        // CreateClientWithServiceJob (ver ese job) — evita re-despachar mientras un intento
        // previo sigue en su propio ciclo de backoff.
        $schedule->command('mikrotik:reintentar-sync')->everyThirtyMinutes()->withoutOverlapping();

        //Comandos OLT
        $schedule->command('smartolt:sync-inventory')->dailyAt('05:00')->withoutOverlapping();
        $schedule->command('smartolt:sync-clients-with-ont')->dailyAt('05:30')->withoutOverlapping();
        // #2104: el candado vence solo (sin argumento duraba 24 h y una corrida muerta frenaba a las demás).
        // #4345: interruptor en settings (smartolt_lectura_diaria='1') para leer SmartOLT una vez al día (pruebas en dev).
        $smartoltDiario = false;
        try {
            $smartoltDiario = \Illuminate\Support\Facades\DB::table('settings')->where('key', 'smartolt_lectura_diaria')->value('value') === '1';
        } catch (\Throwable $e) {
            $smartoltDiario = false;
        }
        $syncCritical = $schedule->command('smartolt:sync-critical');
        $smartoltDiario ? $syncCritical->dailyAt('05:15') : $syncCritical->everyTenMinutes();
        $syncCritical->withoutOverlapping((int) config('services.smartolt.sync_lock_minutes', 15));
        // Huawei Telnet scan — una sesión por corrida, TTL lock 900s (scan ≈7-10 min).
        // Si duration_s > 8 min en los logs, subir el intervalo a 15 min y ajustar withoutOverlapping.
        $schedule->command('gestionred:sync-huawei')->everyTenMinutes()->withoutOverlapping(15);
        // Revertir promos vencidas: hourly para revertir el mismo día del vencimiento con reintentos automáticos
        $syncPromos = $schedule->command('smartolt:sync-promotions');
        $smartoltDiario ? $syncPromos->dailyAt('05:45') : $syncPromos->hourly();
        $syncPromos->withoutOverlapping()->onOneServer();
        // Revisión diaria 6 AM: reversiones residuales + reconciliación BD vs ONU + aviso de promos que vencen hoy
        $schedule->command('promociones:revision-diaria')->dailyAt('06:00')->withoutOverlapping()->onOneServer();
        // Backup diario de la base de datos (mysqldump + gzip, retención 14 días)
        $schedule->command('backup_db:process')->dailyAt('02:00')->withoutOverlapping();
        // #4415 — alerta en el log si el disco pasa de 90 %
        $schedule->command('disco:alerta')->hourly()->withoutOverlapping();
        // #2376 — reporte semanal de almacén (el comando decide por día/hora/activo; en dev no envía)
        $schedule->command('inventario:reporte-semanal')->hourlyAt(0)->withoutOverlapping()->onOneServer();

        // #146 — retención de los respaldos de release (storage/backup_test/{version}.zip):
        // conserva las últimas 7 versiones y borra el resto, análogo a la retención de
        // backup_db:process. Comando ya blindado (solo toca {V}/{V}.zip con match exacto).
        $schedule->command('backups:purge-test --force')->dailyAt('02:20')->withoutOverlapping();
        // Item #1270 (MR-33): historial diario de potencia por caja (Mapa de Red).
        $schedule->command('mapared:potencia-capturar')->dailyAt('04:30')->withoutOverlapping();
        // #3072: lectura automática por caja; cada noche en su ventana, solo actúa si la bandera está encendida y la caja venció
        $schedule->command('mapared:potencia-auto-capturar')->dailyAt('01:00')->withoutOverlapping(360);
        $schedule->command('mapared:potencia-historial-capturar --aplicar --programada')->cron('30 5 1 1,4,7,10 *')->withoutOverlapping(); // #2874: una vez por trimestre; --programada = fuera del candado #2461 (#3307)
        $schedule->command('crme:propuestas-vencer')->dailyAt('01:10')->withoutOverlapping();

        // #1154 (Fase 1b de #576) — modo APRENDER MAC PPPoE: radacct + caller-id de /ppp/active.
        // Solo lectura, un router caído no frena a los demás; sin solapes para no saturar los NAS.
        $schedule->command('pppoe:aprender-mac --mikrotik')->everyTenMinutes()->withoutOverlapping();

        // MegaVoz Fase 3 — retención de grabaciones de la cola (config voip.grabaciones.retencion_dias).
        // Borra el .wav o .mp3 por antigüedad, conserva la fila de voip_llamadas (solo limpia la referencia).
        $schedule->command('megavoz:purgar-grabaciones --force')->dailyAt('03:00')->withoutOverlapping();
        // Pasa a MP3 las grabaciones de llamadas ya terminadas (75% menos, se oye igual). El WAV se
        // quita solo cuando el MP3 quedó bien. En segundo plano para no atrasar las demás tareas.
        $schedule->command('megavoz:comprimir-grabaciones --force')->everyFiveMinutes()->withoutOverlapping(30)->runInBackground();

        // MegaVoz Fase 5 — importa queue_log a voip_queue_log para el tablero de KPIs.
        $schedule->command('megavoz:importar-queue-log')->everyFiveMinutes()->withoutOverlapping();

        // VoIP (28-nov): la extensión de un usuario bloqueado, inactivo o eliminado queda libre. El observer de
        // User lo hace al momento; esto reintenta lo que no se pudo (Asterisk sin responder) o se le escapó.
        $schedule->command('voip:reconciliar-estados')->hourly()->withoutOverlapping();

        // VoIP (3-dic): lo que Asterisk no aceptó al guardar (estaba ocupado con otra recarga) se aplica
        // en cuanto se pueda. Desde el 29-dic además revisa que ninguna troncal encendida se haya quedado
        // sin registro y sin intentarlo: una consulta a la central por minuto si hay troncales con registro.
        $schedule->command('voip:aplicar-pendientes')->everyMinute()->withoutOverlapping(5);

        // Archivar activity_logs con más de 90 días a la BD meganet_logs
        $schedule->command('activitylog:archive --days=90')->dailyAt('02:00')->withoutOverlapping();

        // #996 — ping_statistics: crudo 90 días; daily_ping_statistics se conserva para siempre.
        $schedule->command('ping:purge-raw --force')->dailyAt('02:40')->withoutOverlapping();
        $schedule->command('otp:purge --force')->dailyAt('02:50')->withoutOverlapping();

        // JARVIS: los archivos del chat se borran solos al vencer (limites.json → adjuntos.horas_de_vida).
        $schedule->command('asistente:purgar-adjuntos')->hourly()->withoutOverlapping();

        // JARVIS (#4292): purga de memoria sin uso a 12 meses. Solo se registra tras validar el --dry-run
        // (ASISTENTE_PURGA_PROGRAMADA=true); respalda en storage/app/asistente/respaldo-purga antes de borrar.
        if (config('asistente.purga_memoria.programada')) {
            $schedule->command('asistente:purgar-memoria --ejecutar')->dailyAt('03:20')->withoutOverlapping();
        }

        // Base de conocimiento (2026-12-03): pasa al historial central los chats que ya existían
        // (cuando termina ya no hace nada) y aprende de los chats de las IAs cada hora.
        $schedule->command('ia:historial-importar')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('ia:aprender-de-chats')->hourlyAt(25)->withoutOverlapping();

        // #9990687 (F5b) — cruza tabla releases / tags locales / tags en origin / GitHub Releases
        // y crea items tipo=hallazgo por cada divergencia nueva (dedupe automático por huella).
        $schedule->command('releases:reconciliar --alertar')->dailyAt('03:00')->withoutOverlapping()->onOneServer();

        // #921 Fase 2 / #957 — reactiva items del Roadmap con agendado_para ya vencido (vuelven al pool).
        $schedule->command('circuito:reactivar-agendados')->dailyAt('00:05')->withoutOverlapping();
        // #9991163 — adjuntos del roadmap: los borrados hace más de 30 días salen de disco.
        $schedule->command('roadmap:adjuntos-purgar')->dailyAt('02:40')->withoutOverlapping()->onOneServer();

        // #9990737 (Fase 2 de #9990730) — corre la auditoría READ-ONLY de la Fase 1 (#9990736) cada
        // 15 min (cadencia q3 ya decidida por Irving). Solo categoriza en el log de cada item, no
        // toca git ni la BD fuera de eso.
        $schedule->command('circuito:auditar-huerfanos')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();

        // #4421 — la bandeja de Irving solo debe recibir nivel C: los A/B solo-dev salen solos cada 15 min.
        // Cada corrida deja su resumen en storage/logs/vaciar-bandeja-ab.log (el estado previo de cada item
        // queda en su propio log para revertir).
        $schedule->command('circuito:vaciar-bandeja-ab --apply')->everyFifteenMinutes()->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/vaciar-bandeja-ab.log'));

        // #1887 — renueva la medición de cuota del plan sin depender de una vuelta (solo lee archivos locales).
        $schedule->command('circuito:cuota-renovar')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

        // #1073 — latido de la IA: detecta llave rechazada o cuenta sin saldo aunque no haya trabajo.
        // En DEV no hay schedule:run: ahí corre por la línea equivalente del crontab del circuito.
        $schedule->command('ia:latido')->everyFifteenMinutes()->withoutOverlapping();

        // MR-32 (#971, extendido en #9990374) — LIBERADOR EN CASCADA de la épica MAPA DE RED (#936).
        //
        // Libera el freno del SIGUIENTE item pendiente de la secuencia DESCUBIERTA de la épica
        // (todos los `origen_item_id=936`, ordenados por su número MR) sólo cuando el anterior
        // cerró limpio. Ya no hay techo fijo: el techo original en #943 (MR-07) sirvió su propósito
        // mientras el modelo de datos de #944 (MR-08) en adelante se liberaba a mano; la cascada
        // ahora recorre toda la épica sola, y se detiene de forma transitoria (no permanente) cuando
        // no queda ningún pendiente EN ESE MOMENTO — si nace un item nuevo bajo la épica, la
        // siguiente vuelta lo recoge sin que nadie reactive nada.
        //
        // Sólo mueve `excluir_pool_automatico` de true a false. No despacha, no cierra items y no
        // vuelve a frenar nada. Verifica en cada vuelta que la red de guards de datos siga vigente
        // (GuardBaseDePruebas + phpunit.xml en _test + MigrationGuardService) y se detiene si falta.
        $schedule->command('circuito:liberar-cascada-mapa-red')
            ->everyTenMinutes()
            ->withoutOverlapping();

        // #634 — el freno del CLASIFICADOR caduca solo a los N días sin confirmar (2A.4), pero nada
        // corría `circuito:re-triage --apply`: los frenos se quedaban bloqueados para siempre en vez
        // de liberarse. El freno HUMANO nunca caduca (el propio comando es fail-closed sobre eso),
        // así que correrlo aquí no revoca ninguna decisión de Irving, sólo vence consejos vencidos.
        $schedule->command('circuito:re-triage --apply')
            ->hourly()
            ->withoutOverlapping()
            ->onOneServer()
            ->appendOutputTo(storage_path('logs/circuito-retriage.log'));

        // Pieza 1b (#765, sub-item de #672) — INVOCADOR REAL del backfill de #764. Reconciliación
        // diaria de `torre_frontera_dura_eventos` sobre TODO `roadmap_items.log` (idempotente, ver
        // BackfillFronteraDuraEventosCommand). Cubre las dos vías que la captura en vivo de
        // `TorreAutomationPolicy::estadoInicial()` no ve (excluidas a propósito de su docblock):
        // el alta directa de un humano (`RoadmapController::store`) y la vía externa/MCP
        // (`RoadmapCircuitoService::guard()`). Sin este `schedule`, el comando quedaría igual que
        // #902 (`MedirValvulaContextoCommand`): escrito y nunca invocado por nadie.
        $schedule->command('circuito:backfill-frontera-dura-eventos')
            ->dailyAt('03:35')
            ->withoutOverlapping()
            ->onOneServer();

        // Regeneración semanal del manual de usuario vía Claude API
        $schedule->command('manual:regenerate')->weekly()->sundays()->at('03:00')->withoutOverlapping();

        // Programa de Embajadores: acreditar comisiones vencidas, expirar y alertar recompensas
        $schedule->job(new \App\Jobs\Referrals\ApplyReferralCommissions)->dailyAt('03:15')->withoutOverlapping(60)->onOneServer();
        $schedule->job(new \App\Jobs\Referrals\ExpireReferralRewards)->dailyAt('03:30')->withoutOverlapping(30)->onOneServer();
        $schedule->job(new \App\Jobs\Referrals\WarnExpiringRewards)->dailyAt('09:00')->withoutOverlapping(30)->onOneServer()->name('embajadores:warn-expiring-rewards');
        // Stats diarias del programa de embajadores (snapshot del día anterior)
        $schedule->job(new \App\Jobs\Referrals\CalculateDailyStats)->dailyAt('02:30')->withoutOverlapping(30)->onOneServer()->name('embajadores:daily-stats');
        // Respaldo de auto-sanación: recompute de contadores tras aplicar comisiones
        // (03:15) y expirar recompensas (03:30) — captura cualquier drift residual.
        $schedule->command('embajadores:rebuild-kpis')->dailyAt('04:00')->withoutOverlapping()->onOneServer();

        // Talento — reglas de desempeño semanal por combinación de roles. Corre
        // domingo temprano, después del corte de PayWeek del sábado 18:00. Solo
        // DEJA las penalizaciones pendientes de confirmar por un supervisor —
        // nunca aplica un descuento real por sí solo (ver PenaltyService::apply()).
        $schedule->command('talento:evaluar-reglas-semanales')->weekly()->sundays()->at('04:00')->withoutOverlapping()->onOneServer();
        // Talento — liquidación de la semana como borrador para todos (17-nov-2026). Después de evaluar las
        // reglas, para que su bono ya cuente. No cierra ni paga: eso lo hace una persona en Liquidaciones.
        $schedule->command('talento:liquidar-semana')->weekly()->sundays()->at('05:00')->withoutOverlapping()->onOneServer();

        // Portal de Pago — recurrencia asistida (genera ligas del mes, NO auto-débito).
        // Gateado por config('pagos.recurrentes_cron_enabled') (env PAGOS_RECURRENTES_CRON_ENABLED,
        // false por default — mismo patrón que domiciliacion.cobro_live_enabled). El schedule ya
        // queda listo con el deploy; activarlo en .198 es flip de env, decisión explícita de Irving
        // (item roadmap #163, q1: primero dry-run en dev, recién después activar en producción).
        if (config('pagos.recurrentes_cron_enabled')) {
            $schedule->command('pagos:enviar-recurrentes')->daily()->withoutOverlapping();
        }

        // Deploy remoto — ejecuta los DeploymentLogs pendientes creados por el webhook.
        // Se desactiva en consumidoras (GITHUB_UPDATES_ENABLED=true): en esas instancias
        // el único trigger de actualización es el botón "Actualizar ahora" del banner.
        if (!config('updates.enabled')) {
            $schedule->command('remote:deploy-run-pending')
                ->everyMinute()
                ->withoutOverlapping();
        }

        // Detección de versión nueva desde GitHub Releases (solo en consumidoras).
        if (config('updates.enabled')) {
            $schedule->command('updates:check-github')
                ->everyThirtyMinutes()
                ->withoutOverlapping();
        }

        // Marketing Publicador Multicanal (Fase 5)
        $schedule->command('marketing:publish-due')->everyMinute()->withoutOverlapping();
        $schedule->job(new \App\Modules\Addons\Marketing\Jobs\RefreshMetaTokensJob())->dailyAt('03:45')->withoutOverlapping(30)->name('marketing:refresh-meta-tokens');
        $schedule->job(new \App\Modules\Addons\Marketing\Jobs\FetchAllMetricsJob())->everyFourHours()->withoutOverlapping(60)->name('marketing:fetch-all-metrics');

        // Flotas Fase 6.1 — Mantenimiento de suscripciones SaaS (trials, expiración, conteo vencidos)
        $schedule->command('flotas:check-subscriptions')
            ->dailyAt('07:00')
            ->withoutOverlapping()
            ->onOneServer();

        // Flotas Fase 4 — Alertas de vencimiento de documentos (cron diario 08:00)
        $schedule->command('flotas:check-document-expirations')
            ->dailyAt('08:00')
            ->withoutOverlapping()
            ->onOneServer();

        // CRM Empresarial #567 — avisos comerciales internos (el comando sale solo si el interruptor está en true)
        $schedule->command('crm-empresarial:avisos')
            ->dailyAt('08:30')
            ->withoutOverlapping()
            ->onOneServer();

        // Flotas portal — reglas del cliente que se evalúan por barrido (sin conexión, documento, mantenimiento)
        $schedule->command('flotas:check-client-rules')
            ->everyFifteenMinutes()
            ->withoutOverlapping()
            ->onOneServer();

        // Talento Fase 6b — Alertas de vencimiento de credenciales (cron diario 07:00)
        $schedule->command('talento:check-credential-expirations')
            ->dailyAt('07:00')
            ->withoutOverlapping()
            ->onOneServer();

        // Talento Fase 4a — encuestas de instalación sin respuesta: se cierran solas a los días
        // configurados (talento_survey_autoclose_days, 7) y validan la orden que las esperaba.
        // Nunca re-valida una orden ya validada (no se paga dos veces). Programado el 2026-10-22:
        // desde junio existía pero nadie lo corría.
        $schedule->command('talento:cerrar-encuestas')
            ->dailyAt('06:30')
            ->withoutOverlapping()
            ->onOneServer();

        // Talento — encuesta de atención de Mostrador (23-nov-2026): la de los tickets de ayer sale a media
        // mañana (correo si está encendido, si no a «Por llamar») y se cierran las vencidas.
        $schedule->command('talento:encuestas-atencion')
            ->dailyAt('10:00')
            ->withoutOverlapping()
            ->onOneServer();

        // War Room — snapshot diario de KPIs al cierre del día (23:55)
        $schedule->command('warroom:refresh --skip-insights')
            ->dailyAt('23:55')
            ->withoutOverlapping(10)
            ->onOneServer()
            ->name('warroom:refresh-snapshot');

        // Verificación diaria de pagos (pedido de Irving 2026-09-17, tras el fix de fecha de
        // corte en pagos tardíos): invariantes de RECURRENT/CUSTOM/DAILY + idempotencia de
        // webhooks. Si algo falla, levanta/actualiza un ticket en la Torre de Control (dedupe
        // por huella, no duplica ticket cada noche). Ventana pedida: antes de que acabe el día.
        $schedule->command('pagos:verificar-recurrentes')
            ->dailyAt('23:15')
            ->withoutOverlapping(10)
            ->onOneServer()
            ->name('pagos:verificar-recurrentes');

        // CobranzaBlaster (Fase 6) — dispara el blast cada 5 minutos en campañas activas.
        // 11-dic (auditoría de llamadas): con el add-on apagado no se marca; sin campañas activas
        // igual se resuelven las llamadas que se quedaron «marcando».
        // 21-dic: el registro de las llamadas de prueba del Sandbox se guarda al terminar cada una. En producción la cola
        // es «sync» y nadie lo espera: si no tiene abierta la pantalla, lo guarda esto. Y si una prueba se cayó a medias,
        // que Asterisk no se quede grabando el tráfico SIP. Sin pruebas pendientes no le habla a la central.
        $schedule->call(function () {
            rescue(fn () => app(\App\Modules\Addons\CobranzaBlaster\Services\RegistroLlamada::class)->guardarPendientes(), report: false);
            rescue(fn () => app(\App\Modules\Core\Voice\HistorialSip::class)->apagarSiVencio(), report: false);
        })->everyMinute()->name('cobranza:sandbox-registros')->withoutOverlapping(5);

        // 25-dic: lo que marcó el cliente en las campañas «Calificación de atención» pasa a Talento al terminar la llamada.
        // Aparte del marcador: la última del día se guarda aunque la campaña ya esté en pausa o fuera de su horario.
        $schedule->call(function () {
            $calificacion = \App\Modules\Addons\CobranzaBlaster\Services\CalificacionAtencion::class;
            if ($calificacion::disponible()) {
                app($calificacion)->recoger();
            }
        })->everyMinute()->name('cobranza:calificaciones')->withoutOverlapping(5);

        $schedule->call(function () {
            $blast = \App\Modules\Addons\CobranzaBlaster\Jobs\BlastCampanaJob::class;
            if (! $blast::addonEncendido()) {
                return;
            }
            $activas = \App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana::activa()->get();
            if ($activas->isEmpty()) {
                // 12-dic: le pregunta a la central con espera corta; una central lenta no detiene al cron.
                $blast::recuperarDesdeElCron();
            }
            $activas->each(fn ($campana) => $blast::dispatch($campana->id));
        })->everyFiveMinutes()->name('cobranza:blast-activas')->withoutOverlapping(10);

        // Domiciliación — cobro recurrente mensual; corre diario a las 10:00 para reintentos
        // Solo opera si domiciliacion.cobro_live_enabled=true Y domiciliacion_habilitada=true
        // (self-gated en el command; independiente de OPENPAY_SANDBOX — ver config/domiciliacion.php).
        $schedule->command('domiciliacion:cobrar')
            ->dailyAt('10:00')
            ->withoutOverlapping(30)
            ->onOneServer()
            ->name('domiciliacion:cobrar');

        // Item #627 — purga diaria de push tokens FCM sin actividad (>60 días)
        $schedule->command('push-tokens:purge')
            ->dailyAt('04:30')
            ->withoutOverlapping()
            ->onOneServer();

        // DocumentacionCorporativa Fase 2b (item #735) — marca recordatorio_enviado_at
        // en pendientes vencidos o por vencer. Sólo marca; el envío real es aparte.
        $schedule->command('dc:pendientes-recordatorio')
            ->dailyAt('08:30')
            ->withoutOverlapping()
            ->onOneServer();
    }

    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands/Active');
        $this->load(__DIR__ . '/Commands/Scripts');
        $this->load(__DIR__ . '/Commands/Olts');
        $this->load(__DIR__ . '/Commands/Schema');
        $this->load(__DIR__ . '/Commands/Circuito');

        require base_path('routes/console.php');
    }
}
