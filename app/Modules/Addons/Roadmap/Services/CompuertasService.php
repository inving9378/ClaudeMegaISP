<?php

namespace App\Modules\Addons\Roadmap\Services;

use App\Modules\Addons\Roadmap\Console\CompuertasSondaCommand;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Support\Compuerta;
use App\Modules\Addons\Roadmap\Support\JarvisVigilia;
use Illuminate\Support\Facades\DB;

/**
 * Tablero de compuertas de la Torre — motor de medición.
 *
 * Devuelve la cadena de activación del circuito en ORDEN: la primera compuerta en rojo
 * es la que contesta "DETENIDO POR: ...". El orden no es cosmético, es el orden real en
 * que el circuito se frena (cron → pausa → política → slots → items).
 *
 * DOS ORÍGENES, DECLARADOS SIEMPRE:
 *  - `bd` / `config`: se mide aquí mismo, en vivo, en cada request.
 *  - `so`: NO se puede medir desde php-fpm (`www-data` no entra a `/home/meganet`,
 *    que es `drwx------`). Sale del snapshot de `circuito:compuertas-sonda`, y la
 *    frescura de ese snapshot es a su vez una compuerta. Un tablero que afirmara
 *    estado del SO sin poder verlo repetiría el error del 24-ago.
 *
 * Ninguna medición lanza: si algo no se puede medir se dice, no se asume que pasa.
 */
class CompuertasService
{
    /** Un snapshot más viejo que esto ya no describe el presente. */
    private const SNAPSHOT_FRESCO_SEG = 180;

    public function __construct(
        private RoadmapCircuitoService $circuito,
        private TorreAutomationPolicy $politica,
    ) {
    }

    /** @return array{linea:string, detenido_por:?string, compuertas:array, snapshot:array} */
    public function tablero(): array
    {
        $so = $this->snapshot();

        $compuertas = [
            $this->cBaseDeDatos(),
            $this->cSnapshot($so),
            $this->cJarvis(),
            $this->cCron($so),
            $this->cPausa(),
            $this->cEjecutorHuerfano($so),
            $this->cWorkers($so),
            $this->cNivelAutopilot(),
            $this->cTerminales($so),
            $this->cItemsDespachables(),
            $this->cIrvingSinClasificar(),
            $this->cEstaciones(),
            $this->cAgendados(),
            $this->cAutoMergeA(),
            $this->cOpcionRecomendadaDev(),
            $this->cAuditor(),
            $this->cReservadosMuertos($so),
            $this->cCascadaErrores($so),
            ...$this->cJarvisHallazgos(),
        ];

        // Punto 1 — por qué está gris cada control. Se resuelve en una sola pasada para
        // que ninguna fila pueda escaparse sin motivo escrito.
        //
        // Las que sí necesitan el sistema operativo van a 'sin_privilegio' (y ya traen el
        // comando exacto). Las que solo se MIDEN, pero para las que nunca se construyó un
        // control, van a 'no_implementado': se dice, no se disfraza de deshabilitado.
        $soloMedidas = ['items', 'irving_sin_clasificar', 'estacion', 'cascada'];
        foreach ($compuertas as $c) {
            if ($c->acciones !== []) {
                [$ctl, $mot, $falta]  = $this->resolverControl($c->acciones);
                $c->control           = $ctl;
                $c->controlMotivo     = $mot;
                $c->permisoFaltante   = $falta;
                continue;
            }
            // Una fila en verde no tiene control gris: no hay nada que soltar. Etiquetarla
            // 'no implementado' sería ruido que compite con los grises que sí importan.
            if ($c->semaforo === 'verde') {
                $c->control = 'sin_necesidad';
                continue;
            }
            if (in_array($c->clave, $soloMedidas, true)) {
                $c->control       = 'no_implementado';
                $c->controlMotivo = 'Esta compuerta se mide, pero todavía no tiene un control propio en el panel. '
                    . 'El comando de al lado sirve para diagnosticarla a mano.';
                continue;
            }
            if ($c->comando !== null) {
                $c->control = 'sin_privilegio';
            }
        }

        $primerRojo = null;
        foreach ($compuertas as $c) {
            if ($c->bloquea()) {
                $primerRojo = $c;
                break;
            }
        }

        return [
            'linea'        => $primerRojo ? 'DETENIDO POR: ' . $primerRojo->nombre : 'CORRIENDO',
            'corriendo'    => $primerRojo === null,
            'detenido_por' => $primerRojo?->clave,
            'compuertas'   => array_map(fn (Compuerta $c) => $c->toArray(), $compuertas),
            'snapshot'     => [
                'disponible' => $so !== null,
                'medido_en'  => $so['medido_en'] ?? null,
                'edad_seg'   => $so ? max(0, time() - (int) ($so['medido_ts'] ?? 0)) : null,
            ],
            'medido_en'    => now()->toIso8601String(),
        ];
    }

    /** Lee el snapshot del SO. Devuelve null si no existe o no es legible. */
    private function snapshot(): ?array
    {
        $ruta = storage_path('app/' . CompuertasSondaCommand::SNAPSHOT);
        if (! is_readable($ruta)) {
            return null;
        }
        $j = json_decode((string) @file_get_contents($ruta), true);

        return is_array($j) ? $j : null;
    }

    // ------------------------------------------------------------------ compuertas

    /**
     * La primera de todas, y la que faltaba el 22-ago: si la BD no responde, el freno
     * de mano del circuito (`isPaused`, que lee `settings`) lanza excepción y el circuito
     * queda sin poder pausarse. Por eso encabeza la cadena.
     */
    private function cBaseDeDatos(): Compuerta
    {
        try {
            $faltan = [];
            foreach (['settings', 'roadmap_items', 'torre_config'] as $t) {
                if (! DB::getSchemaBuilder()->hasTable($t)) {
                    $faltan[] = $t;
                }
            }

            if ($faltan !== []) {
                return new Compuerta(
                    clave: 'bd', nombre: 'Base de datos del circuito', semaforo: 'rojo',
                    valor: 'faltan tablas: ' . implode(', ', $faltan), origen: 'bd',
                    porQue: 'Sin estas tablas el circuito no puede ni consultar su propio freno de mano, así que no puede detenerse solo.',
                    comando: 'php artisan migrate --force   # revisar antes: php artisan migrate:status',
                    quienPuede: 'Irving, desde consola en el servidor',
                control: 'sin_privilegio',
            );
            }

            return new Compuerta(
                clave: 'bd', nombre: 'Base de datos del circuito', semaforo: 'verde',
                valor: 'settings, roadmap_items y torre_config presentes', origen: 'bd',
            );
        } catch (\Throwable $e) {
            return new Compuerta(
                clave: 'bd', nombre: 'Base de datos del circuito', semaforo: 'rojo',
                valor: 'sin conexión', origen: 'bd',
                porQue: 'No responde: ' . mb_substr($e->getMessage(), 0, 120),
                comando: 'systemctl status mysql',
                quienPuede: 'Irving, con sudo en el servidor',
                control: 'sin_privilegio',
            );
        }
    }

    /** La frescura del snapshot es una compuerta: sin ella, todo lo del SO es un rumor. */
    private function cSnapshot(?array $so): Compuerta
    {
        $cmd = 'php artisan circuito:compuertas-sonda   # y revisar su línea en el crontab de meganet';

        if ($so === null) {
            return new Compuerta(
                clave: 'snapshot', nombre: 'Lectura del sistema operativo', semaforo: 'rojo',
                valor: 'no hay snapshot', origen: 'so',
                porQue: 'El panel corre como www-data y no puede mirar procesos, locks ni crontab; sin la sonda no sabe nada del SO.',
                comando: $cmd, quienPuede: 'Irving o el cron de meganet',
                control: 'sin_privilegio',
            );
        }

        $edad = max(0, time() - (int) ($so['medido_ts'] ?? 0));
        if ($edad > self::SNAPSHOT_FRESCO_SEG) {
            return new Compuerta(
                clave: 'snapshot', nombre: 'Lectura del sistema operativo', semaforo: 'rojo',
                valor: "última medición hace {$edad}s", origen: 'so',
                porQue: 'El snapshot está viejo: lo que se muestre del SO puede no ser el presente. La sonda no está corriendo.',
                comando: $cmd, quienPuede: 'Irving o el cron de meganet',
                control: 'sin_privilegio',
            );
        }

        return new Compuerta(
            clave: 'snapshot', nombre: 'Lectura del sistema operativo', semaforo: 'verde',
            valor: "medido hace {$edad}s", origen: 'so',
        );
    }

    private function cCron(?array $so): Compuerta
    {
        if ($so === null) {
            return $this->sinMedir('cron', 'Cron del ejecutor', 'crontab -l | grep deploy/circuito', 'Irving, como usuario meganet');
        }

        $act = (int) ($so['cron']['activas'] ?? 0);
        $pau = (int) ($so['cron']['pausadas'] ?? 0);

        if ($act === 0) {
            return new Compuerta(
                clave: 'cron', nombre: 'Cron del ejecutor', semaforo: 'rojo',
                valor: "0 líneas activas ({$pau} comentadas)", origen: 'so',
                porQue: $pau > 0
                    ? 'Las líneas del circuito están comentadas en el crontab: alguien lo pausó a propósito.'
                    : 'No hay ninguna línea del circuito en el crontab: el ejecutor no se dispara nunca.',
                comando: "crontab -e   # descomentar las líneas 'PAUSADO-...' de deploy/circuito",
                quienPuede: 'Irving, como usuario meganet (el panel corre como www-data y no puede tocar ese crontab)',
                control: 'sin_privilegio',
            );
        }

        return new Compuerta(
            clave: 'cron', nombre: 'Cron del ejecutor', semaforo: 'verde',
            valor: "{$act} líneas activas", origen: 'so',
        );
    }

    private function cPausa(): Compuerta
    {
        try {
            $pausado = $this->circuito->isPaused();
        } catch (\Throwable $e) {
            return new Compuerta(
                clave: 'pausa', nombre: 'Freno de mano del circuito', semaforo: 'rojo',
                valor: 'ilegible', origen: 'bd',
                porQue: 'La bandera vive en la tabla settings y no se pudo leer, así que el circuito tampoco puede consultarla.',
                comando: 'php artisan tinker --execute=\'DB::table("settings")->where("key","circuito_pausado")->value("value");\'',
                quienPuede: 'Irving, desde consola',
                control: 'sin_privilegio',
            );
        }

        if ($pausado) {
            $acc = [[
                    'clave'       => 'reanudar',
                    'etiqueta'    => 'Quitar el freno',
                    'peligrosa'   => true,
                    'confirmar'   => 'El circuito volverá a lanzar vueltas automáticas en cuanto el cron esté activo. '
                        . 'Cada vuelta ejecuta un agente con permisos de escritura sobre el repositorio.',
                'permiso'     => 'circuito.pause',
            ]];
            [$ctl, $mot, $falta] = $this->resolverControl($acc);

            return new Compuerta(
                clave: 'pausa', nombre: 'Freno de mano del circuito', semaforo: 'rojo',
                valor: 'PAUSADO', origen: 'bd',
                porQue: 'El kill switch está puesto: el scheduler no lanza ninguna vuelta.',
                acciones: $acc, control: $ctl, controlMotivo: $mot, permisoFaltante: $falta,
            );
        }

        $acc = [[
            'clave'     => 'pausar',
            'etiqueta'  => 'Poner el freno',
            'peligrosa' => false,
            'confirmar' => 'El circuito dejará de lanzar vueltas nuevas. Las vueltas en curso siguen hasta terminar.',
            'permiso'   => 'circuito.pause',
        ]];
        [$ctl, $mot, $falta] = $this->resolverControl($acc);

        return new Compuerta(
            clave: 'pausa', nombre: 'Freno de mano del circuito', semaforo: 'verde',
            valor: 'suelto', origen: 'bd',
            acciones: $acc, control: $ctl, controlMotivo: $mot, permisoFaltante: $falta,
        );
    }

    /**
     * La compuerta que no existía el 22-ago. Una vuelta reparentada a init sobrevive a
     * pausar el cron, y corrió 1d21h lanzando un agente cada 3.7 s.
     */
    private function cEjecutorHuerfano(?array $so): Compuerta
    {
        if ($so === null) {
            return $this->sinMedir('ejecutor', 'Ejecutor huérfano o colgado', "ps -eo pid,ppid,etimes,cmd | grep '[v]uelta.sh'", 'Irving, en el servidor');
        }

        $e         = $so['ejecutor'] ?? [];
        $maxSeg    = (int) ($e['mas_vieja_seg'] ?? 0);
        $timeout   = (int) ($e['timeout_nominal'] ?? 600);
        $agentes   = (int) ($e['agentes_claude'] ?? 0);
        $umbral    = (int) ($e['umbral_colgada'] ?? config('circuito.vuelta_colgada_seg', 3600));

        // PPID=1 NO es la anomalía (2026-08-26): el cron lanza TODAS sus vueltas desprendidas, así
        // que una vuelta sana siempre está reparentada a init. Pintar rojo por eso encendía el
        // tablero —y le robaba el titular con "DETENIDO POR: Ejecutor huérfano"— cada vez que el
        // circuito trabajaba bien; un rojo que suena en operación normal enseña a ignorar el
        // tablero. La anomalía es SOBREVIVIR AL PROPIO TIMEOUT, que es lo que pasó el 22-ago.
        // `colgadas` puede faltar si el snapshot es de una sonda vieja: se cae al cálculo por edad.
        $colgadas = isset($e['colgadas'])
            ? (int) $e['colgadas']
            : ($maxSeg > $umbral ? 1 : 0);
        $pids = implode(' ', $e['pids_colgados'] ?? []);

        if ($colgadas > 0) {
            $comando = $pids !== ''
                ? "kill {$pids}   # verificar después: ps -eo pid,ppid,etimes,cmd | grep '[v]uelta.sh'"
                : "ps -eo pid,ppid,etimes,cmd | grep '[v]uelta.sh'   # identificar la colgada y matarla";

            return new Compuerta(
                clave: 'ejecutor', nombre: 'Ejecutor huérfano o colgado', semaforo: 'rojo',
                valor: "{$colgadas} vuelta(s) colgada(s): la más vieja {$maxSeg}s (umbral {$umbral}s), {$agentes} agentes vivos",
                origen: 'so',
                porQue: 'Una vuelta que pasó su propio timeout ya no va a terminar sola: el `timeout` mata al agente hijo, no al bucle padre. Y como está reparentada a init, pausar el circuito NO la detiene — sigue lanzando agentes.',
                comando: $comando,
                quienPuede: 'Irving, como usuario meganet',
                control: 'sin_privilegio',
            );
        }

        if ($maxSeg > $timeout * 2) {
            return new Compuerta(
                clave: 'ejecutor', nombre: 'Ejecutor huérfano o colgado', semaforo: 'ambar',
                valor: "vuelta viva de {$maxSeg}s (timeout nominal {$timeout}s)", origen: 'so',
                porQue: 'Una vuelta lleva más del doble de su timeout: el timeout aplica al agente hijo, no al bucle padre.',
                comando: "ps -eo pid,ppid,etimes,cmd | grep '[v]uelta.sh'",
                quienPuede: 'Irving, como usuario meganet',
                control: 'sin_privilegio',
            );
        }

        return new Compuerta(
            clave: 'ejecutor', nombre: 'Ejecutor huérfano o colgado', semaforo: 'verde',
            valor: ($e['vueltas'] ?? 0) . " vuelta(s) viva(s), la más vieja {$maxSeg}s (timeout nominal {$timeout}s)", origen: 'so',
        );
    }

    private function cWorkers(?array $so): Compuerta
    {
        $cmd = 'sudo supervisorctl status megaisp-deploy-worker megaisp-queue-worker-1 megaisp-queue-worker-2';
        if ($so === null) {
            return $this->sinMedir('workers', 'Workers de supervisor', $cmd, 'Irving, con sudo');
        }

        $w      = $so['workers'] ?? [];
        $vivos  = (int) ($w['procesos_vivos'] ?? 0);
        $esper  = (int) ($w['esperados'] ?? 3);

        if ($vivos === 0) {
            return new Compuerta(
                clave: 'workers', nombre: 'Workers de supervisor', semaforo: 'rojo',
                valor: "0 de {$esper} procesos vivos", origen: 'so',
                porQue: 'Sin workers no se procesa ninguna cola: ni deploy, ni cobranza, ni los jobs del circuito.',
                comando: 'sudo supervisorctl start megaisp-deploy-worker megaisp-queue-worker-1 megaisp-queue-worker-2',
                quienPuede: 'Irving, con sudo (el panel corre como www-data y no puede hablar con supervisor)',
                control: 'sin_privilegio',
            );
        }

        if ($vivos < $esper) {
            return new Compuerta(
                clave: 'workers', nombre: 'Workers de supervisor', semaforo: 'ambar',
                valor: "{$vivos} de {$esper} procesos vivos", origen: 'so',
                porQue: 'Faltan workers: algunas colas avanzan y otras no.',
                comando: $cmd, quienPuede: 'Irving, con sudo',
                control: 'sin_privilegio',
            );
        }

        // Regla 5: lo que manda es el proceso vivo, no lo que declare supervisor.
        $nota = ($w['ctl_legible'] ?? false) ? '' : ' (supervisorctl no legible desde la web; el dato es el conteo de procesos reales)';

        return new Compuerta(
            clave: 'workers', nombre: 'Workers de supervisor', semaforo: 'verde',
            valor: "{$vivos} de {$esper} procesos vivos{$nota}", origen: 'so',
        );
    }

    private function cNivelAutopilot(): Compuerta
    {
        try {
            $nivel = $this->politica->nivelAutomatizacion();
            $base  = $this->politica->politicaBase();
        } catch (\Throwable $e) {
            return $this->sinMedir('nivel', 'Nivel del autopilot', 'php artisan tinker --execute=\'dump(app(App\Modules\Addons\Roadmap\Services\TorreAutomationPolicy::class)->panorama());\'', 'Irving');
        }

        $acciones = [[
            'clave'     => 'nivel',
            'etiqueta'  => 'Cambiar nivel',
            'peligrosa' => true,
            'confirmar' => 'Subir el nivel amplía qué items puede tomar el circuito sin pedir permiso. '
                . 'Los items de nivel C (dinero, seguridad, infraestructura) nunca se automatizan.',
            'permiso'   => 'torre.config.edit',
            'opciones'  => ['manual', 'asistido', 'autonomo'],
        ]];

        if ($base === null) {
            return new Compuerta(
                clave: 'nivel', nombre: 'Nivel del autopilot', semaforo: 'rojo',
                valor: $nivel . ' (sin política base)', origen: 'bd',
                porQue: 'En modo manual el circuito no despacha ningún item por su cuenta: todo espera decisión humana.',
                acciones: $acciones,
            );
        }

        // Punto 4 — verde solo si el techo es A. La regla del circuito es que únicamente
        // el nivel A puede aprobarse solo; con el techo en B o C el circuito despacha por
        // su cuenta cosas que deberían pasar por una persona. Eso no es "todo bien": pasa,
        // pero con advertencia. Pintarlo verde daba a entender lo contrario.
        $soloA = $base === 'A';

        return new Compuerta(
            clave: 'nivel', nombre: 'Nivel del autopilot', semaforo: $soloA ? 'verde' : 'ambar',
            valor: "{$nivel} — despacha hasta nivel {$base}", origen: 'bd',
            porQue: $soloA
                ? null
                : "El techo está en {$base}, pero solo el nivel A puede aprobarse solo. "
                    . "Con este techo el circuito toma por su cuenta items de nivel {$base} que deberían pasar por Irving.",
            acciones: $acciones,
        );
    }

    private function cTerminales(?array $so): Compuerta
    {
        if ($so === null) {
            return $this->sinMedir('terminales', 'Terminales libres', 'ls /home/meganet/circuito/wt-*.lock', 'Irving, como usuario meganet');
        }

        $s      = $so['slots'] ?? [];
        $libres = count($s['libres'] ?? []);
        $total  = (int) ($s['total'] ?? 0);

        if ($libres === 0 && $total > 0) {
            return new Compuerta(
                clave: 'terminales', nombre: 'Terminales libres', semaforo: 'rojo',
                valor: "0 de {$total} libres", origen: 'so',
                porQue: 'Todos los worktrees tienen su flock tomado: no hay dónde lanzar una vuelta nueva.',
                comando: "ps -eo pid,etimes,cmd | grep '[v]uelta.sh'   # ver qué las ocupa antes de liberar",
                quienPuede: 'Irving, como usuario meganet',
                control: 'sin_privilegio',
            );
        }

        // La sonda corre en el mismo minuto que el scheduler y suele verlo con el lock en la mano: solo
        // es huérfano si además el scheduler lleva más de 3 minutos sin latir.
        $beat = $this->circuito->schedulerBeatSecs();
        if (($s['scheduler_tomado'] ?? false) && ($beat === null || $beat > 180)) {
            return new Compuerta(
                clave: 'terminales', nombre: 'Terminales libres', semaforo: 'ambar',
                valor: "{$libres} de {$total} libres, scheduler.lock tomado", origen: 'so',
                porQue: 'El lock del scheduler está tomado: si no hay scheduler vivo, quedó huérfano y bloquea las corridas.',
                comando: 'ls -l /home/meganet/circuito/scheduler.lock',
                quienPuede: 'Irving, como usuario meganet',
                control: 'sin_privilegio',
            );
        }

        return new Compuerta(
            clave: 'terminales', nombre: 'Terminales libres', semaforo: 'verde',
            valor: "{$libres} de {$total} libres", origen: 'so',
        );
    }

    private function cItemsDespachables(): Compuerta
    {
        try {
            $n = RoadmapItem::query()->despachable()->count();
        } catch (\Throwable $e) {
            return $this->sinMedir('items', 'Items despachables', 'php artisan circuito:flags', 'Irving');
        }

        if ($n === 0) {
            return new Compuerta(
                clave: 'items', nombre: 'Items despachables', semaforo: 'ambar',
                valor: '0 items listos', origen: 'bd',
                porQue: 'No hay trabajo elegible: o todo está aprobado y hecho, o los frenos por item lo retienen (ver las filas de estación y agendados).',
                comando: 'php artisan circuito:flags',
                quienPuede: 'Cualquiera con acceso a la Torre',
                control: 'sin_privilegio',
            );
        }

        // #192 — el conteo de arriba mide una propiedad POR ITEM ("¿este item podría
        // despacharse?"). El pool REAL de la ronda es una pregunta DISTINTA: `ejecutablesParalelo()`
        // module-serializa (#432 B2: mismo módulo en vuelo, o footprint desconocido en vuelo) y
        // puede dar 0 elegibles aunque el conteo de arriba diga 12. Antes esta fila solo contestaba
        // la primera pregunta y se quedaba en verde con el circuito entero detenido — la reusa tal
        // cual (mismo criterio que el scheduler real, `SchedulerCommand`), no la reimplementa.
        try {
            $ejecutables = $this->circuito->ejecutablesParalelo($this->circuito->modulosEnVuelo(), $this->circuito->getParalelismo());
        } catch (\Throwable $e) {
            // El conteo de arriba ya se pudo medir: no degradamos toda la fila a "sin medir" por
            // no poder dar la segunda mirada, solo nos quedamos con la primera.
            return new Compuerta(
                clave: 'items', nombre: 'Items despachables', semaforo: 'verde',
                valor: "{$n} items listos para tomar", origen: 'bd',
            );
        }

        // Si TODOS esperan a que cierre otro item (MR-36), la ronda vacía no es trabajo atorado: salen
        // solos cuando su dependencia se cierre. El rojo queda para la ronda que se traba por otra cosa.
        if ($ejecutables === [] && $this->circuito->filtrarConDependenciasCerradas(
            RoadmapItem::query()->despachable()->get(['id', 'depende_de'])
        )->isEmpty()) {
            return new Compuerta(
                clave: 'items', nombre: 'Items despachables', semaforo: 'ambar',
                valor: "{$n} listos, todos esperan a que termine otro item", origen: 'bd',
                porQue: 'Cada uno depende de un item que sigue abierto; sale solo cuando ese item se cierre. No hay trabajo atorado.',
                comando: 'php artisan circuito:flags',
                quienPuede: 'Cualquiera con acceso a la Torre',
                control: 'sin_privilegio',
            );
        }

        if ($ejecutables === []) {
            return new Compuerta(
                clave: 'items', nombre: 'Items despachables', semaforo: 'rojo',
                valor: "{$n} listos, pero la ronda real da 0", origen: 'bd',
                porQue: 'El conteo de arriba mide POR ITEM; `ejecutablesParalelo()` mide la RONDA y hoy '
                    . 'no elige a ninguno: ' . $this->culpableDeRondaVacia(),
                comando: 'php artisan circuito:flags',
                quienPuede: 'Irving',
                control: 'sin_privilegio',
            );
        }

        return new Compuerta(
            clave: 'items', nombre: 'Items despachables', semaforo: 'verde',
            valor: "{$n} items listos para tomar, " . count($ejecutables) . ' elegible(s) esta ronda', origen: 'bd',
        );
    }

    /**
     * #192 — a qué le echa la culpa un rojo de "listos pero la ronda da 0". Traduce el resultado
     * de `ejecutablesParalelo()` a un motivo legible, con el mismo espíritu que
     * `RoadmapItem::motivoNoDespachable()`: la verdad la da el servicio, esto solo la explica.
     */
    private function culpableDeRondaVacia(): string
    {
        $desconocidos = RoadmapItem::query()
            ->where('estado_aprobacion', 'en_progreso')
            ->where(fn ($q) => $q->whereNull('modulo')->orWhere('modulo', '')->orWhere('modulo', RoadmapCircuitoService::MODULO_DESCONOCIDO))
            ->pluck('id');

        if ($desconocidos->isNotEmpty()) {
            return 'footprint desconocido en vuelo (#432 B2), serializa las 6 terminales: #' . $desconocidos->implode(', #');
        }

        $enVuelo = $this->circuito->modulosEnVuelo();

        return $enVuelo !== []
            ? 'todos los módulos despachables ya están en vuelo: ' . implode(', ', $enVuelo)
            : 'ejecutablesParalelo() no eligió ninguno esta ronda — revisar con circuito:flags.';
    }

    /**
     * #192 (ANEXO) — `scopeDespachable()` deja pasar `aprobado_irving` por las dos puertas (estado y
     * nivel) SIN importar `nivel_riesgo`: es correcto por diseño (la aprobación explícita de Irving
     * siempre pasa, el techo del autopilot no le aplica), pero en el tablero un item así se veía
     * IDÉNTICO a uno que sí pasó por el triaje. Esta fila no cambia el despacho — solo distingue y
     * cuenta, dentro del mismo pool despachable, cuántos `aprobado_irving` traen nivel_riesgo (el
     * triaje corrió y además Irving aprobó) contra cuántos NO lo traen (la aprobación SUSTITUYÓ al
     * triaje, no lo complementó).
     */
    private function cIrvingSinClasificar(): Compuerta
    {
        try {
            $total = RoadmapItem::query()->despachable()->where('estado_aprobacion', 'aprobado_irving')->count();
            $sinClasificar = RoadmapItem::query()->despachable()
                ->where('estado_aprobacion', 'aprobado_irving')
                ->whereNull('nivel_riesgo')
                ->pluck('id');
        } catch (\Throwable $e) {
            return $this->sinMedir('irving_sin_clasificar', 'Aprobados por Irving sin clasificar', 'php artisan circuito:flags', 'Irving');
        }

        if ($sinClasificar->isEmpty()) {
            return new Compuerta(
                clave: 'irving_sin_clasificar', nombre: 'Aprobados por Irving sin clasificar', semaforo: 'verde',
                valor: $total > 0 ? "{$total} aprobados por Irving en el pool, todos ya clasificados" : 'ninguno en el pool',
                origen: 'bd',
            );
        }

        return new Compuerta(
            clave: 'irving_sin_clasificar', nombre: 'Aprobados por Irving sin clasificar', semaforo: 'ambar',
            valor: "{$sinClasificar->count()} de {$total} sin nivel_riesgo: #" . $sinClasificar->implode(', #'),
            origen: 'bd',
            porQue: 'La aprobación de Irving SUSTITUYÓ al triaje (nivel_riesgo NULL) en vez de complementarlo: '
                . 'el techo de nivel del autopilot no les aplica. Es correcto por diseño — la aprobación '
                . 'explícita siempre pasa — pero no debe verse igual que un item clasificado y además aprobado.',
            comando: 'php artisan circuito:flags',
            quienPuede: 'Irving',
            control: 'sin_privilegio',
        );
    }

    private function cEstaciones(): Compuerta
    {
        try {
            $conteo = [];
            // #196 — el accessor `estacion` también lee nivel_riesgo/opcion_elegida/
            // en_desarrollo_humano/esperando_merge_irving/origen_bloqueo/title (vía
            // tieneFrenoHumano()); un select() más corto que ese hace que Eloquent los
            // resuelva como null y la rama de nivel A/B nunca se cumpla, en silencio.
            // Se reusa la misma constante que ya evita este defecto en RoadmapController
            // (COLUMNAS_ACTIVIDAD/COLUMNAS_LISTADO) y en RoadmapCircuitoService::compact().
            foreach (RoadmapItem::query()->whereNull('archivado_at')->get(RoadmapItem::COLUMNAS_COMPACT) as $i) {
                $e = $i->estacion;
                $conteo[$e] = ($conteo[$e] ?? 0) + 1;
            }
            arsort($conteo);
            $txt = implode(' · ', array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($conteo), $conteo));
        } catch (\Throwable $e) {
            return $this->sinMedir('estacion', 'Estación de los items', 'php artisan circuito:flags', 'Irving');
        }

        $enIntegracion = $conteo['integracion'] ?? 0;

        return new Compuerta(
            clave: 'estacion', nombre: 'Estación de los items', semaforo: $enIntegracion > 10 ? 'ambar' : 'verde',
            valor: $txt ?: 'sin items', origen: 'bd',
            porQue: $enIntegracion > 10
                ? "Hay {$enIntegracion} items esperando integración: el circuito no auto-mergea, los merges se disparan desde la UI."
                : null,
            comando: $enIntegracion > 10 ? 'Revisar la pestaña Integración de la Torre' : null,
            quienPuede: $enIntegracion > 10 ? 'Irving, desde la Torre' : null,
                control: 'sin_privilegio',
            );
    }

    private function cAgendados(): Compuerta
    {
        try {
            $n = RoadmapItem::query()->whereNotNull('agendado_para')->where('agendado_para', '>', now())->count();
            $prox = RoadmapItem::query()->whereNotNull('agendado_para')->where('agendado_para', '>', now())
                ->orderBy('agendado_para')->value('agendado_para');
        } catch (\Throwable $e) {
            return $this->sinMedir('agendados', 'Items agendados a futuro', 'php artisan circuito:reactivar-agendados --dry', 'Irving');
        }

        if ($n === 0) {
            return new Compuerta(
                clave: 'agendados', nombre: 'Items agendados a futuro', semaforo: 'verde',
                valor: 'ninguno diferido', origen: 'bd',
            );
        }

        return new Compuerta(
            clave: 'agendados', nombre: 'Items agendados a futuro', semaforo: 'ambar',
            valor: "{$n} diferidos, el próximo el " . ($prox ? substr((string) $prox, 0, 10) : '—'), origen: 'bd',
            porQue: 'Estos items existen pero no se despachan hasta su fecha; no cuentan como trabajo disponible.',
            acciones: [[
                'clave'     => 'reactivar_agendados',
                'etiqueta'  => 'Reactivar los vencidos',
                'peligrosa' => true,
                'confirmar' => 'Los items cuya fecha ya pasó volverán a la cola y podrán ser tomados por el circuito.',
                'permiso'   => 'torre.config.edit',
            ]],
        );
    }

    /** #1724 — interruptor de la mezcla automática a dev de nivel A (fase 1). */
    private function cAutoMergeA(): Compuerta
    {
        $pausado = $this->circuito->autoMergeAPausado();
        $d = $this->circuito->autoMergeBCPausaDetalle('a');

        return new Compuerta(
            clave: 'automerge_a', nombre: 'Mezcla automática a dev (nivel A)',
            semaforo: $pausado ? 'ambar' : 'verde',
            valor: $pausado ? 'en pausa' . ($d ? ' · por ' . ($d['por'] ?? '?') : '') : 'activa (fase 1: A sin migraciones/permisos/seguridad)',
            origen: 'bd',
            porQue: $pausado ? 'Los items A ya no se mezclan solos: los integra una persona desde la Torre.' : null,
            acciones: [[
                'clave'     => $pausado ? 'automerge_a_reanudar' : 'automerge_a_pausar',
                'etiqueta'  => $pausado ? 'Reanudar la mezcla automática de A' : 'Pausar la mezcla automática de A',
                'peligrosa' => $pausado,
                'confirmar' => $pausado
                    ? 'Los items A que cumplan los candados volverán a mezclarse a dev sin intervención.'
                    : 'Ningún item se mezclará solo a dev hasta que reanudes; los integra una persona.',
                'permiso'   => 'circuito.pause',
            ]],
        );
    }

    /** #1805 — interruptor de la regla permanente «opción recomendada» (solo dev). */
    private function cOpcionRecomendadaDev(): Compuerta
    {
        $on = $this->circuito->opcionRecomendadaDev();

        return new Compuerta(
            clave: 'opcion_recomendada_dev', nombre: 'Opción recomendada (solo dev)',
            semaforo: $on ? 'verde' : 'ambar',
            valor: $on ? 'encendida' : 'apagada (comportamiento anterior)',
            origen: 'bd',
            porQue: $on ? null : 'Las dudas vuelven a la bandeja en vez de avanzar con la opción recomendada.',
            acciones: [[
                'clave'     => $on ? 'opcion_recomendada_apagar' : 'opcion_recomendada_encender',
                'etiqueta'  => $on ? 'Apagar la regla' : 'Encender la regla',
                'peligrosa' => false,
                'confirmar' => $on
                    ? 'Se vuelve al comportamiento anterior: las dudas se escalan en vez de avanzar con la opción recomendada.'
                    : 'En dev, las dudas avanzan con la opción recomendada y se registra la decisión.',
                'permiso'   => 'torre.config.edit',
            ]],
        );
    }

    private function cAuditor(): Compuerta
    {
        try {
            $cfg = DB::table('torre_config')->first();
        } catch (\Throwable $e) {
            return $this->sinMedir('auditor', 'Auditor: cooldown y debounce', 'php artisan circuito:auditor --dry', 'Irving');
        }

        $activo   = (bool) ($cfg->auditor_activo ?? false);
        $cooldown = (int) ($cfg->auditor_cooldown_min ?? 0);
        $cap      = (int) ($cfg->auditor_max_por_corrida ?? 0);

        if (! $activo) {
            return new Compuerta(
                clave: 'auditor', nombre: 'Auditor: cooldown y debounce', semaforo: 'ambar',
                valor: 'apagado', origen: 'bd',
                porQue: 'El auditor no revisa la cola: los items no se re-triagean ni se detectan bucles.',
                acciones: [[
                    'clave'     => 'auditor_encender',
                    'etiqueta'  => 'Encender el auditor',
                    'peligrosa' => true,
                    'confirmar' => 'El auditor volverá a recorrer la cola y podrá reclasificar items automáticamente.',
                    'permiso'   => 'torre.config.edit',
                ]],
            );
        }

        return new Compuerta(
            clave: 'auditor', nombre: 'Auditor: cooldown y debounce', semaforo: 'verde',
            valor: "activo · cooldown {$cooldown} min · máx {$cap} por corrida", origen: 'bd',
        );
    }

    /**
     * Items marcados como tomados por una terminal que ya no existe. Es el estado en el
     * que quedan las cosas cuando una vuelta muere sin soltar lo suyo.
     */
    private function cReservadosMuertos(?array $so): Compuerta
    {
        try {
            $reservados = RoadmapItem::query()
                ->whereNotNull('worker_sid')
                ->where('estado_aprobacion', 'en_progreso')
                ->get(['id', 'worker_sid', 'updated_at']);

            // #195 — un en_progreso SIN worker_sid Y SIN claimed_at no tiene ninguna señal de
            // vida (ni sid que cruzar contra el SO, ni latido). La compuerta los omitía por
            // completo porque solo miraba whereNotNull('worker_sid'); son huérfanos igual, y
            // no necesitan snapshot del SO para saber que están muertos.
            $sinSenal = RoadmapItem::query()
                ->whereNull('worker_sid')
                ->whereNull('claimed_at')
                ->where('estado_aprobacion', 'en_progreso')
                ->get(['id', 'updated_at']);
        } catch (\Throwable $e) {
            return $this->sinMedir('reservados', 'Items reservados por terminales muertas', 'php artisan circuito:reap-stuck --minutes=25', 'Irving');
        }

        $totalEnProgreso = $reservados->count() + $sinSenal->count();

        if ($totalEnProgreso === 0) {
            return new Compuerta(
                clave: 'reservados', nombre: 'Items reservados por terminales muertas', semaforo: 'verde',
                valor: 'ninguno reservado', origen: 'bd',
            );
        }

        // Cruce con el SO: un sid reservado cuyo slot está LIBRE es una terminal muerta. Los
        // sin señal ya están muertos por definición (no hay sid que cruzar).
        $ocupados = $so['slots']['ocupados'] ?? null;
        $muertos  = $sinSenal->all();
        foreach ($reservados as $r) {
            if ($ocupados !== null && ! in_array($r->worker_sid, $ocupados, true)) {
                $muertos[] = $r;
            }
        }

        if ($ocupados === null && $muertos === []) {
            return new Compuerta(
                clave: 'reservados', nombre: 'Items reservados por terminales muertas', semaforo: 'ambar',
                valor: $reservados->count() . ' reservados (sin snapshot no se sabe si viven)', origen: 'bd',
                porQue: 'Hay items marcados en progreso, pero sin lectura del SO no se puede saber si su terminal sigue viva.',
                comando: 'php artisan circuito:compuertas-sonda', quienPuede: 'Irving o el cron de meganet',
                control: 'sin_privilegio',
            );
        }

        if ($muertos !== []) {
            return new Compuerta(
                clave: 'reservados', nombre: 'Items reservados por terminales muertas', semaforo: 'rojo',
                valor: count($muertos) . ' item(s) atrapados: #' . implode(', #', array_column($muertos, 'id')),
                origen: 'bd+so',
                porQue: 'Su terminal ya no existe (el slot está libre, o el item nunca tuvo sid ni latido) pero sigue marcado en progreso: nadie más lo puede tomar.',
                acciones: [[
                    'clave'     => 'soltar_items',
                    'etiqueta'  => 'Soltar estos items',
                    'peligrosa' => true,
                    'confirmar' => 'Los items volverán a la cola con worker_sid vacío y podrán ser tomados por otra terminal. '
                        . 'Si su rama tiene trabajo sin commitear, ese trabajo NO se pierde pero queda sin dueño.',
                    'permiso'   => 'torre.config.edit',
                    'ids'       => array_column($muertos, 'id'),
                ]],
            );
        }

        return new Compuerta(
            clave: 'reservados', nombre: 'Items reservados por terminales muertas', semaforo: 'verde',
            valor: $totalEnProgreso . ' en progreso, todos con terminal viva', origen: 'bd+so',
        );
    }

    /**
     * INTERRUPTOR DE HOMBRE MUERTO DEL VIGILANTE.
     *
     * Jarvis no puede compartir destino con lo que vigila: si se muere, tiene que notarse aquí y
     * no en la ausencia de avisos. El 24-ago su vuelta quedó colgada del cron del scheduler, que
     * es una de las nueve líneas comentadas del crontab — estuvo un día entero sin latir sin que
     * ninguna pantalla lo dijera. Un supervisor muerto en silencio convierte el silencio en falsa
     * calma, y ése es el peor modo de fallo de todos.
     *
     * Se lee de ARCHIVO (`storage/app/circuito/jarvis/latido.json`), no de la base: si la base es
     * el problema, preguntarle a la base si el vigilante vive es la pregunta equivocada.
     */
    private function cJarvis(): Compuerta
    {
        $cmd = 'php artisan circuito:jarvis-vigilar --print   # y revisar su línea propia en el crontab de meganet';
        $edad = JarvisVigilia::edadSeg();

        if ($edad === null) {
            return new Compuerta(
                clave: 'jarvis', nombre: 'Vigilancia de JARVIS', semaforo: 'rojo',
                valor: 'nunca ha medido', origen: 'so',
                porQue: 'No existe latido de la vigilia: o nunca arrancó su cron, o no puede escribir su estado. '
                    . 'Nadie está mirando disco, memoria, logs ni procesos.',
                comando: $cmd, quienPuede: 'Irving o el cron de meganet',
                control: 'sin_privilegio',
            );
        }

        $umbral = JarvisVigilia::umbralLatidoSeg();
        $estado = JarvisVigilia::estado();
        $modo   = (string) ($estado['modo'] ?? 'desconocido');
        $alertas = count($estado['alertas'] ?? []);

        if ($edad > $umbral) {
            return new Compuerta(
                clave: 'jarvis', nombre: 'Vigilancia de JARVIS', semaforo: 'rojo',
                valor: "midió hace {$edad}s (umbral {$umbral}s)", origen: 'so',
                porQue: 'El latido del vigilante envejeció: lo que se muestre de disco, memoria y procesos '
                    . 'puede no ser el presente. Se murió o no está corriendo su cron.',
                comando: $cmd, quienPuede: 'Irving o el cron de meganet',
                control: 'sin_privilegio',
            );
        }

        // Modo mínimo NO es rojo: el vigilante está vivo y midiendo, sólo que sin base. Pintarlo
        // rojo escondería la fila de la base, que es la que de verdad bloquea.
        if ($modo === 'minimo') {
            return new Compuerta(
                clave: 'jarvis', nombre: 'Vigilancia de JARVIS', semaforo: 'ambar',
                valor: "midió hace {$edad}s · MODO MÍNIMO (la base no responde)", origen: 'so',
                porQue: 'JARVIS está midiendo desde archivo porque MySQL no contesta. Lo que reporte del '
                    . 'sistema es real; lo que sepa de items, no.',
                comando: $cmd, quienPuede: 'Irving',
                control: 'sin_privilegio',
            );
        }

        return new Compuerta(
            clave: 'jarvis', nombre: 'Vigilancia de JARVIS', semaforo: 'verde',
            valor: "midió hace {$edad}s · {$alertas} alerta(s)", origen: 'so',
        );
    }

    /**
     * HALLAZGOS DE JARVIS, UNO POR FILA (#707, sub-item de #208, parte 1/3).
     *
     * `cJarvis()` (arriba) es el interruptor de hombre muerto: dice SI el vigilante sigue vivo.
     * Esta fila es la otra mitad que el item pedía: publicar, del mismo snapshot en archivo que
     * escribe `circuito:jarvis-vigilar`, el motivo+acción de cada hallazgo ACTIVO — sin eso, el
     * tablero sabía que Jarvis estaba vivo pero no qué había visto.
     *
     * Lee `JarvisVigilia::estado()['alertas']`, la MISMA lista que ya arma
     * `JarvisVigilarCommand::alertas()` (disco, swap, log grande, vueltas colgadas, cola de
     * workers, base caída, bd_integra, reclamos, git huérfano, gasto). No se recalcula nada aquí:
     * este método solo traduce cada entrada a una fila del tablero.
     *
     * FAIL-CLOSED, igual que `cJarvis()`: sin latido reciente ningún hallazgo se puede afirmar
     * como del presente, así que se colapsa a UNA fila roja en vez de mostrar datos viejos. Lee
     * SIEMPRE de archivo — nunca de BD — para que esto también funcione con MySQL caído.
     *
     * @return array<int,Compuerta>
     */
    private function cJarvisHallazgos(): array
    {
        $edad   = JarvisVigilia::edadSeg();
        $umbral = JarvisVigilia::umbralLatidoSeg();

        if ($edad === null || $edad > $umbral) {
            return [new Compuerta(
                clave: 'jarvis_hallazgos', nombre: 'Hallazgos de JARVIS', semaforo: 'rojo',
                valor: $edad === null ? 'sin latido: no hay hallazgos que mostrar' : "latido de hace {$edad}s (umbral {$umbral}s)",
                origen: 'so',
                porQue: 'Sin un latido reciente del vigilante, cualquier hallazgo que se mostrara podría no '
                    . 'describir el presente. Ver la fila «Vigilancia de JARVIS» arriba.',
            )];
        }

        $estado  = JarvisVigilia::estado();
        $alertas = is_array($estado) ? ($estado['alertas'] ?? []) : [];

        if ($alertas === []) {
            return [new Compuerta(
                clave: 'jarvis_hallazgos', nombre: 'Hallazgos de JARVIS', semaforo: 'verde',
                valor: 'sin hallazgos activos', origen: 'so',
            )];
        }

        $filas = [];
        foreach ($alertas as $a) {
            $clave = (string) ($a['clave'] ?? 'desconocido');
            $nivel = (string) ($a['nivel'] ?? 'me_pregunta');

            $filas[] = new Compuerta(
                clave: 'jarvis_hallazgo_' . $clave,
                nombre: 'JARVIS: ' . $clave,
                // 'alarma' es el escalón más alto de `JarvisVigilarCommand::alertas()`; el resto
                // ('actua_y_avisa', 'me_pregunta') pasa pero con advertencia, igual que cualquier
                // otra fila ámbar del tablero.
                semaforo: $nivel === 'alarma' ? 'rojo' : 'ambar',
                valor: $nivel, origen: 'so',
                porQue: (string) ($a['texto'] ?? ''),
            );
        }

        return $filas;
    }

    /** 268.896 excepciones en dos días sin que nadie se enterara. */
    private function cCascadaErrores(?array $so): Compuerta
    {
        if ($so === null) {
            return $this->sinMedir('cascada', 'Cascada de errores', 'tail -f storage/logs/laravel.log', 'Irving');
        }

        $l      = $so['logs'] ?? [];
        $errMin = (int) ($l['errores_ult_min'] ?? 0);
        $bytes  = (int) ($l['laravel_log_bytes'] ?? 0);
        $mb     = round($bytes / 1048576, 1);

        if ($errMin > 60) {
            return new Compuerta(
                clave: 'cascada', nombre: 'Cascada de errores', semaforo: 'rojo',
                valor: "{$errMin} errores en el último minuto · log {$mb} MB", origen: 'so',
                porQue: 'El sistema está fallando en bucle. A este ritmo el log crece sin control y el error real queda enterrado.',
                comando: 'tail -50 storage/logs/laravel.log',
                quienPuede: 'Irving, en el servidor',
                control: 'sin_privilegio',
            );
        }

        if ($mb > 500) {
            return new Compuerta(
                clave: 'cascada', nombre: 'Cascada de errores', semaforo: 'ambar',
                valor: "log de {$mb} MB · {$errMin} errores/min · disco " . ($l['disco_uso_pct'] ?? '?'),
                origen: 'so',
                porQue: 'El log pasó de medio giga sin rotación: llegó a 1.7 GB durante el incidente del 22-ago.',
                comando: ': > storage/logs/laravel.log   # preservar antes lo que sirva de evidencia',
                quienPuede: 'Irving, en el servidor',
                control: 'sin_privilegio',
            );
        }

        return new Compuerta(
            clave: 'cascada', nombre: 'Cascada de errores', semaforo: 'verde',
            valor: "{$errMin} errores/min · log {$mb} MB · disco " . ($l['disco_uso_pct'] ?? '?'), origen: 'so',
        );
    }


    /**
     * Marca cada acción como usable o no, y devuelve el estado de control de la fila.
     * Punto 1 del entregable: un control gris tiene que decir POR QUÉ está gris —
     * si es falta de privilegio del proceso, falta de un permiso concreto, o que
     * simplemente no está hecho.
     *
     * @param  array<int,array>  $acciones  se modifican en sitio
     * @return array{0:string,1:?string,2:?string}  [control, motivo, permisoFaltante]
     */
    private function resolverControl(array &$acciones): array
    {
        $u = auth()->user();
        $faltante = null;

        foreach ($acciones as &$a) {
            $permiso = $a['permiso'] ?? null;
            $puede   = $permiso === null || ($u !== null && $u->can($permiso));
            $a['disponible'] = $puede;
            $a['motivo']     = $puede ? null : "Te falta el permiso `{$permiso}`.";
            if (! $puede && $faltante === null) {
                $faltante = $permiso;
            }
        }
        unset($a);

        if ($acciones === []) {
            return ['no_implementado', null, null];
        }

        $hayUsable = false;
        foreach ($acciones as $a) {
            if ($a['disponible']) {
                $hayUsable = true;
                break;
            }
        }

        return $hayUsable ? ['disponible', null, null] : ['sin_permiso', null, $faltante];
    }

    /** @return array{0:string,1:?string,2:?string} fila que solo se puede tocar fuera del panel. */
    private function controlSinPrivilegio(): array
    {
        return ['sin_privilegio', null, null];
    }

    /** Fila para lo que no se pudo medir: ámbar, nunca verde, y siempre con salida. */
    private function sinMedir(string $clave, string $nombre, string $comando, string $quien): Compuerta
    {
        return new Compuerta(
            clave: $clave, nombre: $nombre, semaforo: 'ambar',
            valor: 'no medible desde el panel', origen: 'so',
            porQue: 'El panel corre como www-data y no tiene visibilidad sobre esto. Se muestra el comando para verificarlo a mano.',
            comando: $comando, quienPuede: $quien,
                control: 'sin_privilegio',
            );
    }
}
