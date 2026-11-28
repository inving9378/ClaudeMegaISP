<?php

namespace App\Modules\Addons\Roadmap\Services;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Models\TorreConfig;
use App\Modules\Addons\Roadmap\Models\TorreFronteraDuraEvento;

/**
 * EL CORAZÓN — un solo lugar donde vive la decisión de «¿esto puede avanzar sin Irving?».
 *
 * ── POR QUÉ ─────────────────────────────────────────────────────────────────────────────────────
 *
 * Antes de esta clase había CUATRO topes de nivel repartidos, y uno de ellos mentía:
 * `circuito.autopilot.max_nivel` gobernaba de hecho a TODOS los actores desde
 * `RoadmapItem::scopeDespachable`, con un nombre que decía «autopilot». Un panel que dijera
 * «Estándar» mientras ese knob valía `C` no sería un panel incompleto: sería un panel que miente, y
 * el daño no se queda en ese control — la gente le cree unas semanas, descubre que no, y deja de
 * creerle también a lo que sí era cierto.
 *
 * ── EL DISEÑO: TECHO GLOBAL + SUB-TECHOS POR ACTOR ──────────────────────────────────────────────
 *
 * El techo global (`TorreConfig`) es la única fuente de verdad. Los sub-techos por actor sobreviven
 * con su significado LITERAL, y el nivel efectivo de cada uno es `min(global, sub-techo)`.
 *
 * Que `jarvis.mecanico` sea más conservador que `autopilot` es una distinción REAL: el carril
 * mecánico no tiene un brief humano detrás. Colapsarlos en un solo número perdería esa asimetría.
 *
 * **El candado es una DESIGUALDAD, no una igualdad** (`TorreTechosCoherentesTest`): divergir hacia
 * abajo está permitido y es sano; hacia arriba es imposible.
 *
 * ── LOS CUATRO TOPES DUROS ──────────────────────────────────────────────────────────────────────
 *
 * Producción · borrar datos · dinero · credenciales/seguridad. **Ningún ajuste de AUTOMATIZACIÓN los
 * levanta**: ni `nivel_automatizacion = autonomo`, ni `automatizacion_override = auto`. Eso no
 * cambió y es lo que este archivo garantiza.
 *
 * ⚠️ Lo que SÍ cambió (#648, 2026-08-27, decisión explícita de Irving): la LISTA y el EFECTO de cada
 * frontera se gobiernan desde la pestaña «Configuración» → Fronteras (`circuito_fronteras`). Aquel
 * «será otro trabajo con su propia discusión, nunca un checkbox» fue justamente ese trabajo — y la
 * contrapartida es que cada perilla viene con su número al lado (cuántos items dispara, cuántas
 * veces la válvula la abrió) y cada cambio queda auditado, aflojar como alerta.
 *
 * La detección la hace `JarvisService::fronteraDuraDeItem()` sobre `FronterasService`. **Aquí no hay
 * ni una lista nueva de términos**: esa lista ya costó dos incidentes documentados («palabra
 * completa, no substring» y «no distingue mención de negación»), y una segunda copia envejeciendo
 * por separado sería el tercero. Si la frontera necesita crecer, crece en su tabla.
 */
class TorreAutomationPolicy
{
    /** Orden de `nivel_riesgo`. Comparar por índice, nunca por string. */
    public const ORDEN = ['A' => 1, 'B' => 2, 'C' => 3];

    /**
     * Sub-techo de cada actor que aprueba por su cuenta. La clave es el actor tal como se identifica
     * en el log del item, para que el rastro y la política usen el mismo vocabulario.
     *
     * `revisor` y `destrabe` NO tienen sub-techo propio: los gobierna sólo el techo global. Es
     * deliberado — su criterio es un veredicto de IA caso por caso, no un carril con reglas fijas,
     * así que un segundo número no diría nada que el global no diga ya.
     */
    public const SUBTECHOS = [
        'autopilot'          => 'circuito.autopilot.max_nivel',
        'jarvis.mecanico'    => 'circuito.jarvis.mecanico.max_nivel',
        'jarvis.ya_decidido' => 'circuito.jarvis.ya_decidido.max_nivel',
    ];

    public function __construct(
        private TorreConfigService $config,
        private JarvisService $jarvis,
        private AuditorService $auditor,
    ) {
    }

    // ── TECHOS ──────────────────────────────────────────────────────────────────────────────────

    /**
     * La POLÍTICA BASE: hasta qué `nivel_riesgo` aprueba la máquina por defecto.
     * `null` = ninguno (modo `manual`). ESTA es la lectura única; nadie más consulta la config.
     *
     * ⚠️ SE LLAMA «BASE» Y NO «TECHO» A PROPÓSITO. En `estandar`/`asistido`/`autonomo` un
     * `automatizacion_override = auto` sobre un item concreto SÍ puede excederla — así que no es un
     * techo, es un valor por defecto, y llamarlo techo sería estrenar el panel con un nombre que
     * miente. Es exactamente la enfermedad que esta fase viene curando (`autopilot.max_nivel`
     * gobernando a todos, `destrabe_bandeja.enabled` diciendo que sí con el comando muerto).
     *
     * La ÚNICA excepción es `manual`, que sí es absoluto: ver `estadoInicial()`.
     *
     * Los SUB-TECHOS por actor sí son techos de verdad: nunca exceden la base
     * (`TorreTechosCoherentesTest` lo fija como desigualdad).
     */
    public function politicaBase(): ?string
    {
        return $this->config->get()->techoGlobal();
    }

    /** El nivel de automatización tal como lo nombra el panel (`manual`…`autonomo`). */
    public function nivelAutomatizacion(): string
    {
        return (string) $this->config->get()->nivel_automatizacion;
    }

    /**
     * Nivel EFECTIVO de un actor = `min(techo_global, sub-techo del actor)`.
     * Un actor sin sub-techo declarado queda gobernado sólo por el global.
     */
    public function nivelEfectivo(string $actor, ?string $subTechoSimulado = null): ?string
    {
        $global = $this->politicaBase();
        if ($global === null) {
            return null;   // modo manual: no hay actor que apruebe nada
        }

        // `$subTechoSimulado` es SÓLO para el simulador de la pantalla («¿cuántos items calificarían
        // si moviera la perilla a B?»). Ninguna vía que ESCRIBA lo pasa: la simulación no puede
        // convertirse por descuido en una forma de saltarse el techo real.
        $sub = $subTechoSimulado !== null && isset(self::ORDEN[$subTechoSimulado])
            ? $subTechoSimulado
            : $this->subTecho($actor);
        if ($sub === null) {
            return $global;
        }

        return self::ORDEN[$sub] < self::ORDEN[$global] ? $sub : $global;
    }

    /**
     * El sub-techo declarado de un actor, o `null` si no tiene (sólo lo gobierna el global).
     *
     * #648 — el del AUTOPILOT es el único movible desde la pantalla: `torre_config.autopilot_max_nivel`
     * gana sobre `config/circuito.php` cuando está puesto. Se resuelve en un solo lugar para que no
     * haya dos sitios decidiendo cuál manda — que es cómo `autopilot.max_nivel` acabó gobernando a
     * todos los actores con un nombre que decía otra cosa.
     */
    public function subTecho(string $actor): ?string
    {
        if ($actor === 'autopilot') {
            return $this->config->get()->autopilotMaxNivel();
        }

        $clave = self::SUBTECHOS[$actor] ?? null;
        if ($clave === null) {
            return null;
        }

        $sub = strtoupper((string) config($clave, 'B'));

        return isset(self::ORDEN[$sub]) ? $sub : 'B';   // valor raro → tope seguro, nunca el permisivo
    }

    /** ¿Este actor puede aprobar un item de este nivel? */
    public function permite(string $actor, ?string $nivel, ?string $subTechoSimulado = null): bool
    {
        $techo = $this->nivelEfectivo($actor, $subTechoSimulado);
        if ($techo === null || $nivel === null || ! isset(self::ORDEN[$nivel])) {
            return false;   // sin nivel no está triado: no se ejecuta solo
        }

        return self::ORDEN[$nivel] <= self::ORDEN[$techo];
    }

    // ── LA DECISIÓN ─────────────────────────────────────────────────────────────────────────────

    /**
     * En qué estado debe quedar un item que un ACTOR AUTOMÁTICO quiere aprobar.
     *
     * ORDEN DE EVALUACIÓN — los topes van PRIMERO y siempre ganan:
     *   1-4. Frontera dura (producción · borrar datos · dinero · credenciales)  → requiere_irving
     *   5.   `automatizacion_override = 'manual'`                               → requiere_irving
     *   6.   `automatizacion_override = 'auto'`                                 → aprobado (salta la matriz)
     *   7.   Matriz: nivel del item vs nivel efectivo del actor
     *
     * NO gobierna la aprobación iniciada por un HUMANO (`RoadmapController::store`, donde la
     * autorización es Irving mismo) ni la vía externa (`RoadmapCircuitoService::guard()`, token
     * Cowork/MCP). Esas dos quedan fuera por decisión explícita.
     *
     * #9990246 (Fase 3 de #9990210) — los pasos 1-4 hacían UNA llamada a `tocaFronteraDura()`
     * (que internamente ya corre `fronteraDuraDeItemDetalle()`) y, si retenía, una SEGUNDA llamada
     * a `fronteraDuraDeItemDetalle()` dentro de `registrarFronteraDuraVivo()` — el mismo cálculo
     * dos veces. Ahora se calcula UNA sola vez aquí y el detalle se reparte a los dos caminos:
     * retiene igual que siempre, o —si la válvula lo ablandó y por eso `categoria` salió `null`—
     * deja el rastro en `torre_frontera_dura_eventos` con `veredicto='ablandamiento_paso'` antes
     * de seguir de largo. Ver el docblock de `registrarAblandamientoPaso()`.
     */
    public function estadoInicial(RoadmapItem $item, string $actor, ?string $subTechoSimulado = null): string
    {
        // (0) #2155 — retenido por una persona: ningún actor automático lo aprueba.
        if ($item->retenidoPorPersona() !== null) {
            return 'requiere_irving';
        }

        // (1-4) FRONTERA DURA. Gana siempre, por delante de todo. No se levanta desde ninguna
        // configuración: ni con `autonomo`, ni con `override = auto`.
        $detFrontera = $this->jarvis->fronteraDuraDeItemDetalle($item);

        if ($detFrontera['categoria'] !== null) {
            $this->registrarFronteraDuraVivo($item, $detFrontera);

            return 'requiere_irving';
        }

        $eventoAblandamiento = \App\Modules\Addons\Roadmap\Support\AblandamientoFrontera::evento($detFrontera);
        if ($eventoAblandamiento !== null) {
            $this->registrarAblandamientoPaso($item, $eventoAblandamiento, $detFrontera['motivo'] ?? null);
        }

        // Regla d de la limpieza (2026-10-30): lo que ya salió vacío dos veces sin que una persona lo
        // volviera a aprobar está en «Esperan tu decisión». Re-aprobarlo desde aquí sólo repite la
        // misma vuelta vacía (#1000: el carril mecánico lo devolvía a la cola 5 minutos después).
        if ($item->agotoVueltasVacias()) {
            return 'requiere_irving';
        }

        // (5) `manual` ES ABSOLUTO. Ningún override lo sobrepasa.
        //
        // Es un PARO DE EMERGENCIA, y un paro con excepciones no es un paro. El modo de fallo que
        // esto cierra: el override es PEGAJOSO —se pone una vez y ahí se queda—, así que bajar la
        // política a `manual` por un incidente dejaría volando los items con un `auto` puesto hace
        // tres semanas. `manual` tiene que significar manual.
        if ($this->politicaBase() === null) {
            return 'requiere_irving';
        }

        $override = (string) ($item->automatizacion_override ?? 'hereda');

        // (6) Bajar la automatización de un item se permite siempre, sin fricción.
        if ($override === 'manual') {
            return 'requiere_irving';
        }

        // (7) Subir SÍ puede exceder la política base — pero sólo en `estandar`/`asistido`/
        // `autonomo`, que son gradaciones de «cuánta autonomía por defecto». Una excepción
        // deliberada sobre un item concreto es una autorización explícita de Irving, y es el caso
        // que le da valor al override: política en `estandar` y aun así quiero que ESTE B corra solo.
        if ($override === 'auto') {
            return $this->estadoAprobado($item);
        }

        // (8) Matriz: nivel del item contra el nivel efectivo del actor.
        return $this->permite($actor, $item->nivel_riesgo, $subTechoSimulado)
            ? $this->estadoAprobado($item)
            : 'requiere_irving';
    }

    /**
     * EL OVERRIDE ES DE UN SOLO USO: se consume en la primera resolución de estado y el item vuelve
     * a `hereda`.
     *
     * La autorización que da Irving es **para este item, ahora** — no un permiso permanente que
     * sobreviva a cambios de política que haga meses después. Esto elimina el problema de la
     * caducidad sin inventar una fecha de caducidad, que sería otro número que nadie recuerda.
     *
     * ⚠️ **SE CONSUME AL DESPACHAR, NO AL APROBAR** (opción B, decisión de Irving 2026-08-19). El
     * consumo real vive en el UPDATE atómico de `RoadmapCircuitoService::claimNextParalelo()`.
     *
     * Consumirlo al aprobar tenía dos fallos: (1) quemaba la autorización aunque el item nunca
     * llegara a correr —el actor aprueba y algo falla después—, y (2) dejaba el item
     * aprobado-y-nunca-despachable, porque el gate de nivel de `scopeDespachable` ya no vería el
     * `auto` que lo hacía elegible. La autorización es «para este item, ahora», y «ahora» es cuando
     * corre.
     *
     * Este método queda como la operación EN MEMORIA (mutación sin guardar), para quien necesite
     * simularlo o para un consumo manual desde la UI. El camino vivo es el del reclamo.
     *
     * @return bool si había un override que consumir
     */
    public function consumirOverride(RoadmapItem $item): bool
    {
        $previo = (string) ($item->automatizacion_override ?? 'hereda');
        if ($previo === 'hereda') {
            return false;
        }

        $item->automatizacion_override = 'hereda';

        return true;
    }

    /**
     * Items con un override VIGENTE que excede la política base. Es el contador de la portada: una
     * excepción que nadie ve es un agujero; una que se cuenta en la portada es una decisión.
     *
     * @return array{total:int,ids:array<int,int>}
     */
    public function overridesPorEncimaDeLaBase(): array
    {
        $base = $this->politicaBase();

        $q = RoadmapItem::query()
            ->whereNull('archivado_at')
            ->where('automatizacion_override', 'auto')
            ->whereNotIn('estado_aprobacion', ['completado', 'cancelado', 'rechazado']);

        // Con la base en `manual` NINGÚN override corre, así que todos los `auto` vigentes exceden
        // la base por definición. Con base A/B/C, sólo los de nivel por encima.
        if ($base !== null) {
            $permitidos = array_slice(['A', 'B', 'C'], 0, self::ORDEN[$base]);
            $q->where(fn ($w) => $w->whereNotIn('nivel_riesgo', $permitidos)->orWhereNull('nivel_riesgo'));
        }

        $ids = $q->orderBy('id')->limit(200)->pluck('id')->map(fn ($i) => (int) $i)->all();

        return ['total' => count($ids), 'ids' => $ids];
    }

    /**
     * La categoría de frontera dura que toca el item, o null. Delega en Jarvis: **cero listas
     * nuevas**. Mira el mismo texto que el carril mecánico (título + descripción + prompt) — mirar
     * menos campos que él dejaría pasar aquí lo que allá se frena, que es cómo dos guards con la
     * misma regla terminan dando veredictos distintos.
     */
    public function tocaFronteraDura(RoadmapItem $item): ?string
    {
        // Delega en `fronteraDuraDeItem`, que además honra el veredicto de la VÁLVULA DE NACIMIENTO.
        // Éste es el guard que de verdad retenía los items de Irving: fuerza `requiere_irving` «por
        // delante de todo», así que un item que sólo MENCIONABA «producción» quedaba en su bandeja
        // para siempre aunque el triaje ya lo hubiera leído como B. Un item que TOCA la frontera lo
        // sigue frenando igual — la válvula sólo despeja las menciones, y sólo cuando está segura.
        return $this->jarvis->fronteraDuraDeItem($item);
    }

    /**
     * Pieza 1b (#765, sub-item de #672) — CAPTURA EN VIVO. Proyecta a `torre_frontera_dura_eventos`
     * (creada en la Pieza 1a, #764) el mismo instante en que `estadoInicial()` retiene un item por
     * frontera dura, con `origen='vivo'` — a diferencia del backfill (#764), que sólo reconstruye lo
     * ya escrito en `roadmap_items.log`.
     *
     * IDEMPOTENCIA: este método se llama en CADA re-evaluación de un item que sigue retenido (cada
     * intento de despacho automático de cada actor). No cada llamada es un evento nuevo:
     *   - Si el item **no estaba ya** en `requiere_irving` (viene de otro estado) → es una apertura
     *     NUEVA de la frontera → siempre se registra.
     *   - Si el item **ya estaba** en `requiere_irving` → es la misma retención re-evaluándose →
     *     sólo se registra si no hay ya un evento reciente (mismo item+término+veredicto, `vivo`).
     *
     * Nunca debe tumbar la decisión real: cualquier fallo de lectura/escritura se traga (es
     * instrumentación, no la frontera misma).
     *
     * #9990246 — recibe el `$det` ya calculado por `estadoInicial()` (antes lo recalculaba aquí
     * dentro, una segunda llamada a `fronteraDuraDeItemDetalle()` para el mismo item).
     */
    private function registrarFronteraDuraVivo(RoadmapItem $item, array $det): void
    {
        if (! $item->exists) {
            return; // sin id no hay a qué colgar el evento (no debería pasar: ver docblock de estadoInicial).
        }

        $categoria = $det['categoria'] ?? null;
        $termino   = trim((string) ($det['termino'] ?? ''));
        if ($categoria === null || $termino === '') {
            return;
        }

        $veredicto = ($det['ablandada'] ?? false) ? 'mencion' : 'accion';

        // Dedup SOLO mientras el item sigue retenido: si NO estaba ya `requiere_irving`, es una
        // apertura NUEVA de la frontera (siempre se registra); si ya lo estaba, cada re-evaluación
        // es la MISMA retención y sólo cuenta una vez por ventana reciente.
        $dedupReciente = $item->estado_aprobacion === 'requiere_irving';

        $this->insertarEventoFronteraDura($item, $categoria, $termino, $veredicto, $det['motivo'] ?? null, $dedupReciente);
    }

    /**
     * #9990246 (Fase 3 de #9990210) — el otro lado del ablandamiento.
     *
     * `fronteraDuraDeItemDetalle()` puede devolver `categoria=null` (nada retiene al item) con
     * `categoria_detectada` no-null y `ablandada=true`: la válvula selló el item como MENCIÓN (o,
     * en modo `apagar`, cualquier mención) y esa categoría concreta NO está entre las que retienen
     * una mención (`circuito.mencion_retiene_categorias`) — el item SIGUE, no se frena. Hasta este
     * item ese camino no dejaba ningún rastro en `torre_frontera_dura_eventos`: se veía igual que
     * un item que nunca disparó ninguna frontera, y la auditoría de "cuántas veces el ablandamiento
     * dejó pasar algo" no tenía de dónde leerlo.
     *
     * La DECISIÓN de si corresponde («¿`categoria` salió null porque la válvula lo ablandó?») y con
     * qué datos (`categoria`/`termino`/`veredicto='ablandamiento_paso'`) vive en la parte PURA,
     * `Support\AblandamientoFrontera::evento()` — sin Laravel ni BD, para que su candado de
     * regresión no necesite bootear la app (ver su docblock). Este método sólo hace el `INSERT` con
     * lo que esa función ya decidió.
     *
     * IDEMPOTENCIA: a diferencia de `registrarFronteraDuraVivo()`, este item NUNCA queda en
     * `requiere_irving` (por definición: es el camino donde avanza) — así que el estado del item no
     * sirve para distinguir "apertura nueva" de "misma retención re-evaluándose". Por eso aquí SIEMPRE
     * se hace el chequeo de ventana reciente, sin condicionarlo al estado.
     *
     * @param  array{categoria:string, termino:string, veredicto:string}  $evento  ya validado por `AblandamientoFrontera::evento()`
     */
    private function registrarAblandamientoPaso(RoadmapItem $item, array $evento, ?string $motivo): void
    {
        $this->insertarEventoFronteraDura($item, $evento['categoria'], $evento['termino'], $evento['veredicto'], $motivo, true);
    }

    /**
     * Escritura compartida por `registrarFronteraDuraVivo()` y `registrarAblandamientoPaso()`.
     * Nunca debe tumbar la decisión real: cualquier fallo de lectura/escritura se traga (es
     * instrumentación, no la frontera misma).
     */
    private function insertarEventoFronteraDura(
        RoadmapItem $item,
        string $categoria,
        string $termino,
        string $veredicto,
        ?string $motivo,
        bool $dedupReciente
    ): void {
        try {
            if ($dedupReciente) {
                $yaRegistrado = TorreFronteraDuraEvento::query()
                    ->where('roadmap_item_id', $item->id)
                    ->where('termino', $termino)
                    ->where('veredicto', $veredicto)
                    ->where('origen', 'vivo')
                    ->where('ocurrido_at', '>=', now()->subHours(6))
                    ->exists();

                if ($yaRegistrado) {
                    return;
                }
            }

            TorreFronteraDuraEvento::create([
                'roadmap_item_id' => $item->id,
                'categoria'       => $categoria,
                'termino'         => $termino,
                'veredicto'       => $veredicto,
                'razon'           => $motivo,
                'ocurrido_at'     => now(),
                'origen'          => 'vivo',
            ]);
        } catch (\Throwable) {
            // Colisión de unique (mismo item+término+timestamp) u otro fallo de escritura: la
            // instrumentación se pierde, la decisión real (arriba) ya se tomó y no se toca.
        }
    }

    /**
     * El estado aprobado que corresponde al nivel. Reusa los que el pool YA reconoce
     * (A → `aprobado_claude`, B/C → `aprobado_revisor`): no se inventa un estado nuevo.
     */
    private function estadoAprobado(RoadmapItem $item): string
    {
        return $item->nivel_riesgo === 'A' ? 'aprobado_claude' : 'aprobado_revisor';
    }

    // ── PARA LA UI ──────────────────────────────────────────────────────────────────────────────

    /**
     * La foto completa que pinta el panel: techo global + nivel efectivo de cada actor + la matriz.
     * Si Jarvis está en `B` con el global en `C`, eso SE VE, porque es información.
     */
    public function panorama(): array
    {
        $cfg    = $this->config->get();
        $global = $this->politicaBase();

        $actores = [];
        foreach (array_keys(self::SUBTECHOS) as $actor) {
            $sub = (string) $this->subTecho($actor);
            $actores[$actor] = [
                'sub_techo' => $sub,
                'efectivo'  => $this->nivelEfectivo($actor),
                'topado'    => $global !== null && isset(self::ORDEN[$sub])
                               && self::ORDEN[$sub] > self::ORDEN[$global],
            ];
        }
        // Actores sin sub-techo: sólo el global.
        foreach (['revisor', 'destrabe'] as $actor) {
            $actores[$actor] = ['sub_techo' => null, 'efectivo' => $global, 'topado' => false];
        }

        $matriz = [];
        foreach (['A', 'B', 'C'] as $nivel) {
            foreach (TorreConfig::NIVELES as $lvl) {
                $techo = TorreConfig::TECHO_POR_NIVEL[$lvl];
                $matriz[$nivel][$lvl] = ($techo !== null && self::ORDEN[$nivel] <= self::ORDEN[$techo])
                    ? 'auto' : 'irving';
            }
        }

        return [
            'nivel_automatizacion' => $cfg->nivel_automatizacion,
            'niveles'              => TorreConfig::NIVELES,
            'politica_base'        => $global,
            'manual_es_absoluto'   => $global === null,
            'overrides_excedentes' => $this->overridesPorEncimaDeLaBase(),
            'actores'              => $actores,
            'matriz'               => $matriz,
            // #648 — la lista viva, no la de config: desde la pestaña «Configuración» se pueden
            // apagar categorías, y un panel que siguiera listando la config mostraría fronteras
            // que ya no están vigentes.
            'topes_duros'          => array_keys(app(FronterasService::class)->mapa()),
            'auditor'              => [
                'activo'            => $cfg->auditor_activo,
                'max_por_corrida'   => $cfg->auditor_max_por_corrida,
                'cooldown_min'      => $cfg->auditor_cooldown_min,
                'slots_libres_min'  => $cfg->auditor_slots_libres_min,
                // #891 Fase 3b-i — half-open del freno de sequía N2: config del reintento +
                // estado resuelto (`estadoGastoUi()`, misma lectura que consume el auditor).
                'gasto_reintento_min'    => $cfg->auditor_gasto_reintento_min,
                'gasto_reintento_activo' => $cfg->auditor_gasto_reintento_activo,
                'gasto'                  => $this->auditor->estadoGastoUi(),
            ],
            // #9990005 — misma forma que el sub-techo del autopilot: valor RESUELTO (columna si
            // Irving la fijó, si no el default de config) + de dónde salió, para que la pantalla
            // lo pinte sin tener que repetir la lógica de resolución.
            'paralelo_mismo_modulo' => [
                'valor'  => $cfg->paraleloMismoModulo(),
                'fuente' => $cfg->paraleloMismoModuloFuente(),
            ],
        ];
    }
}
