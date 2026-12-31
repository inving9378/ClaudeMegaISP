<?php

namespace App\Modules\Addons\Roadmap\Services;

use App\Modules\Addons\Roadmap\Jobs\ProponerOpcionesJob;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Support\HuecosDelSpec;
use App\Modules\Addons\Roadmap\Support\DetectorTerminos;
use App\Modules\Addons\Roadmap\Support\CarrilSeguridad;
use App\Modules\Addons\Roadmap\Support\IaSupervisor;
use App\Modules\Addons\Roadmap\Support\RespuestaNoConcluyente;
use App\Modules\Addons\Roadmap\Services\ValvulaContextoService;
use App\Modules\Addons\Roadmap\Services\TorreAutomationPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Agente REVISOR (#338): segunda opinión INDEPENDIENTE y ADVERSARIAL sobre las decisiones B
 * del decisor del circuito. Contexto FRESCO — una llamada nueva a Claude Sonnet, sin el
 * contexto del ejecutor: su trabajo no es aprobar sino intentar REFUTAR que el cambio sea
 * seguro para que el circuito lo ejecute solo, sin Irving.
 *
 * Sesgo por defecto = ESCALAR. Solo autoriza (aprobado_revisor) B claramente técnico, aditivo,
 * acotado y verificable; cualquier duda o tema sensible (dinero / seguridad-permisos / prod /
 * negocio) → requiere_irving. Todo veredicto queda AUDITADO en `circuito_revisiones` y es
 * REVERSIBLE por Irving.
 *
 * Arranque CONSERVADOR: pre-filtro de alcance (config circuito.revisor.alcance) descarta lo
 * sensible ANTES de gastar IA, y el flag `circuito_revisor` (OFF por default) gatea que el
 * ejecutor ejecute los aprobado_revisor.
 *
 * ⚠️ `enAlcance()` es un PREFILTRO PROPIO del Revisor, distinto de LA frontera dura del circuito
 * (`jarvis.escalamiento` / `JarvisService::categoriaFronteraDura()`). Son dos listas separadas a
 * propósito (item #944): antes ambas se llamaban "frontera dura" y un item podía estar "en
 * alcance" para una y "frontera dura" para la otra sin que el nombre lo delatara.
 */
class RevisorService
{
    /**
     * FASE 2A.7 (#807) — POR QUÉ escaló: juicio, o ausencia de modelo.
     *
     * La falla-segura del revisor está bien y no se toca: si la IA no puede contestar, el item va a
     * Irving. El problema era otro — **escalar por juicio y escalar por no haber modelo producían el
     * MISMO registro**. Con la API caída, el circuito manda todo a la bandeja, el autopilot deja de
     * calificar, y el tablero cuenta una historia perfectamente coherente: "el circuito está siendo
     * prudente". No hay nada que contradiga esa historia, porque el lector equivocado es un humano.
     *
     * Con estas dos categorías la degradación se vuelve visible SIN cambiar una línea de lo que el
     * sistema hace. Y cada llamada real es su propia sonda: no hay un canario aparte que mantener
     * —que sería, otra vez, una segunda definición esperando a quedarse obsoleta—.
     */
    public const CAT_SIN_MODELO = 'sin_modelo';          // la llamada falló: el modelo NUNCA contestó

    public const CAT_ILEGIBLE = 'respuesta_ilegible';    // contestó, pero no salió un veredicto usable

    /** Ninguna de estas es un juicio del revisor. `> 0` es imposible de confundir con prudencia. */
    public const CATEGORIAS_SIN_JUICIO = [self::CAT_SIN_MODELO, self::CAT_ILEGIBLE];

    public function __construct(private RoadmapCircuitoService $circuito)
    {
    }

    /**
     * Pre-filtro barato de ALCANCE conservador: si el item menciona términos sensibles
     * (dinero/seguridad/permisos/prod/destructivo), queda FUERA de alcance y ni llega a
     * Sonnet (se escala directo). Denylist configurable en config('circuito.revisor.alcance').
     *
     * ⚠️ Esta denylist es el criterio PROPIO del Revisor, NO la frontera dura de Jarvis
     * (`jarvis.escalamiento`) — son dos listas distintas con dos propósitos distintos (item #944).
     */
    public function enAlcance(RoadmapItem $item): array
    {
        $deny     = (array) config('circuito.revisor.alcance.denylist', []);
        // #904 — los ~35 términos de `denylist` corrían TODOS en modo flex (`$palabraCompleta=false`,
        // pensado para largos e inequívocos tipo factura->facturas). Los cortos/ambiguos heredaban
        // ese mismo modo y disparaban como PREFIJO de una palabra real no relacionada ('secret' →
        // 'secretaria'). `denylist_word` los separa con match de palabra completa, igual que
        // `TRIAJE_C_PLAIN`/`TRIAJE_C_WORD` ya hacía para el triaje de nivel null.
        $denyWord = (array) config('circuito.revisor.alcance.denylist_word', []);
        // 2026-08-20 — este pre-filtro usaba substring CRUDO sobre el texto completo, así que
        // escalaba items por su propio bloque de guardrails igual que el triaje. Ahora comparte la
        // definición única (`DetectorTerminos`): se quita el proceso, se ancla a palabra y se
        // respetan las negaciones. Es el mismo criterio que decide el nivel — tenerlos distintos
        // era cómo un item podía estar "en alcance" para uno y "frontera dura" para el otro.
        $heno = mb_strtolower(trim(($item->title ?? '') . "\n" . ($item->modulo ?? '')
            . "\n" . DetectorTerminos::limpiar((string) $item->prompt)));

        foreach ([[$deny, false], [$denyWord, true]] as [$lista, $palabraCompleta]) {
            foreach ($lista as $kw) {
                $kw = mb_strtolower(trim((string) $kw));
                if (DetectorTerminos::dispara($heno, $kw, $palabraCompleta)) {
                    return [
                        'en_alcance' => false,
                        // Item #944: ya NO dice "frontera dura" — esa es la de Jarvis
                        // (`jarvis.escalamiento`), distinta de esta denylist propia del Revisor.
                        'motivo'     => "Fuera del alcance conservador del Revisor: menciona \"{$kw}\" (denylist propia — dinero/seguridad/prod/negocio, distinta de la frontera dura de Jarvis).",
                        'kw'         => $kw,
                    ];
                }
            }
        }

        return ['en_alcance' => true, 'motivo' => 'Dentro del alcance conservador del Revisor (sin términos de su denylist propia).'];
    }

    /** #3877 — bandera del Revisor preciso (default OFF; falla-segura: error ⇒ apagada). */
    private function contextoActivo(): bool
    {
        try {
            return $this->circuito->revisorContextoEnabled();
        } catch (\Throwable) {
            return false;
        }
    }

    /** #3877 — fragmento (≤140 car.) del texto donde aparece el término que provocó el escalamiento. */
    private function fraseDe(RoadmapItem $item, string $kw): string
    {
        $texto = trim(($item->title ?? '') . ' ' . DetectorTerminos::limpiar((string) $item->prompt));
        $pos   = $kw === '' ? false : mb_stripos($texto, $kw);
        if ($pos === false) {
            return mb_substr($texto, 0, 140);
        }

        return trim(preg_replace('/\s+/', ' ', mb_substr($texto, max(0, $pos - 60), 140)));
    }

    /** #3877 — deja en el log del item el motivo exacto del veredicto de la válvula y la frase. */
    private function registrarVeredictoContexto(RoadmapItem $item, array $al, array $val): void
    {
        $kw  = (string) ($al['kw'] ?? '');
        $log = $item->log ?: [];
        $log[] = [
            'ts'        => now()->toIso8601String(),
            'por'       => 'revisor:contexto',
            'evento'    => 'revisor_contexto',
            'termino'   => $kw,
            'veredicto' => $val['veredicto'] ?? null,
            'aflojo'    => (bool) $val['afloja'],
            'frase'     => $this->fraseDe($item, $kw),
            'motivo'    => $val['razon'],
        ];
        $item->log = $log;
        $item->save();
    }

    /**
     * Revisa un item B con el revisor adversarial. NO cambia el estado del item (eso lo hace
     * aplicarVeredicto). Audita en `circuito_revisiones` y devuelve el veredicto (con _audit_id).
     * FALLA-SEGURA: cualquier error de IA o JSON ilegible ⇒ ESCALA (nunca autoriza a ciegas).
     */
    public function revisar(RoadmapItem $item, ?string $decisorCtx = null): array
    {
        // 1) Pre-filtro de alcance (sin gastar IA en lo sensible).
        $al = $this->enAlcance($item);
        // #3877 — con la bandera ON, una palabra de la denylist solo escala si el texto ORDENA una
        // acción sobre ella; si la válvula de contexto la lee como MENCIÓN (lista de exclusiones,
        // ejemplo, título descriptivo), el item sigue al revisor con el texto completo (que conserva
        // su propia frontera dura). Si la válvula no contesta, escala igual que hoy.
        if (! $al['en_alcance'] && $this->contextoActivo()) {
            $val = app(ValvulaContextoService::class)->evaluar($item, (string) ($al['kw'] ?? ''));
            $this->registrarVeredictoContexto($item, $al, $val);
            if ($val['afloja']) {
                $al = ['en_alcance' => true, 'motivo' => 'Mención, no acción: ' . $val['razon']];
            } else {
                $al['motivo'] .= ' Frase que lo provocó: «' . $this->fraseDe($item, (string) ($al['kw'] ?? '')) . '».';
            }
        }
        if (! $al['en_alcance']) {
            $v = [
                'veredicto'          => 'escala',
                'en_alcance'         => false,
                'categoria_escalada' => 'fuera_alcance',
                'confianza'          => 'alta',
                'razon'              => $al['motivo'],
                'riesgos'            => [],
            ];
            $v['_audit_id'] = $this->auditar($item, $v, null, $decisorCtx);

            return $v;
        }

        // 2) Revisor adversarial ESCALONADO (#338). Rutina = el modelo barato («circuito.revisor»
        //    en Módulos IA, #1076); si queda BORDERLINE (baja confianza o categoría amplio/duda) y
        //    NO es frontera dura clara → 2ª opinión («circuito.segunda_opinion», Opus) solo en lo
        //    difícil, para no quemar límites. Frontera dura ya escala sin gastar Opus.
        $r = $this->callModel(IaSupervisor::REVISOR, $item, $decisorCtx);
        $v = $r['v'];
        $modeloUsado = $r['modelo'];
        $usage = $r['usage'];
        $hard = IaSupervisor::modelo(IaSupervisor::SEGUNDA_OPINION);

        $okRoutine    = ($v['_ok'] ?? true) !== false;
        $fronteraDura = in_array($v['categoria_escalada'] ?? '', ['dinero', 'seguridad', 'prod', 'negocio'], true);
        $borderline   = ($v['confianza'] ?? 'baja') === 'baja'
            || in_array($v['categoria_escalada'] ?? '', ['amplio', 'duda'], true);

        if ($okRoutine && $borderline && ! $fronteraDura && $modeloUsado !== $hard) {
            $motivo = ($v['confianza'] ?? 'baja') === 'baja'
                ? "el modelo de rutina ({$modeloUsado}) respondió con confianza baja"
                : "el modelo de rutina ({$modeloUsado}) dudó (categoría «" . ($v['categoria_escalada'] ?? '?') . '»)';
            $r2 = $this->callModel(IaSupervisor::SEGUNDA_OPINION, $item, $decisorCtx);
            $okOpus = ($r2['v']['_ok'] ?? true) !== false;
            $escalado = [
                'pieza'     => IaSupervisor::REVISOR,
                'de'        => $modeloUsado,
                'a'         => $r2['modelo'],
                'motivo'    => $motivo,
                'resultado' => $okOpus ? 'respondió' : 'no respondió: se queda el veredicto de rutina',
            ];
            if ($okOpus) {
                $v = $r2['v'];
                $modeloUsado = $r2['modelo'] . ' (2ª opinión)';
                $usage = $r2['usage'];
            }
            // aplicarVeredicto() lo deja en el log del item (evento escalado_a_opus).
            $v['_escalado'] = $escalado;
        }

        unset($v['_ok']);
        $v['en_alcance'] = true;
        $v['_audit_id']  = $this->auditar($item, $v, [
            'modelo'     => $modeloUsado,
            'tokens_in'  => $usage['input_tokens'] ?? null,
            'tokens_out' => $usage['output_tokens'] ?? null,
        ], $decisorCtx);

        return $v;
    }

    /**
     * #1076 — UNA llamada al modelo de la pieza, sin auditar, sin segunda opinión y sin tocar el
     * item. Solo para comparar modelos (`circuito:comparar-modelos-ia`): el circuito usa revisar().
     *
     * @return array{v:array, usage:array, modelo:string}
     */
    public function soloVeredicto(RoadmapItem $item, ?string $decisorCtx = null, string $pieza = IaSupervisor::REVISOR): array
    {
        return $this->callModel($pieza, $item, $decisorCtx);
    }

    /** Una llamada al modelo de la pieza. Devuelve ['v'=>veredicto, 'usage'=>usage, 'modelo'=>id]. Falla-segura. */
    private function callModel(string $pieza, RoadmapItem $item, ?string $decisorCtx): array
    {
        $modelo = IaSupervisor::modelo($pieza);
        try {
            $r = IaSupervisor::llamar($pieza, [
                'max_tokens'  => (int) config('circuito.revisor.max_tokens', 700),
                'system'      => $this->systemPrompt(),
                'messages'    => [['role' => 'user', 'content' => $this->userPrompt($item, $decisorCtx)]],
                // Solo los Sonnet/Haiku 4.x lo aceptan; IaSupervisor lo quita en el resto (400 en 5.x/Opus).
                'temperature' => 0,
            ], ['item' => $item->id]);

            return ['v' => $this->parse($r['texto']), 'usage' => $r['usage'], 'modelo' => $r['modelo']];
        } catch (RespuestaNoConcluyente $e) {
            // #1076 — el modelo DECLINÓ (refusal): contestó, pero no hay juicio. Mismo destino que
            // una respuesta ilegible (escala); nunca se lee como «autoriza» ni como «escala» suyo.
            return ['v' => [
                'veredicto'          => 'escala',
                'categoria_escalada' => self::CAT_ILEGIBLE,
                'confianza'          => 'baja',
                'razon'              => $e->getMessage() . ' Falla-segura → escala. NO es un juicio del revisor.',
                'riesgos'            => ['el modelo declinó'],
                '_ok'                => false,
            ], 'usage' => [], 'modelo' => $modelo];
        } catch (\Throwable $e) {
            // Falla-segura: la IA no contestó → ESCALA. El COMPORTAMIENTO no cambia; lo que cambia
            // es que queda registrado POR QUÉ (#807). Antes esto se guardaba como `duda`, idéntico a
            // una escalación por juicio, y con la API caída el circuito se veía prudente en vez de
            // roto. `sin_modelo` es la única categoría que no puede confundirse con prudencia.
            return ['v' => [
                'veredicto'          => 'escala',
                'categoria_escalada' => self::CAT_SIN_MODELO,
                'confianza'          => 'baja',
                'razon'              => 'El revisor NO PUDO LLAMAR AL MODELO (' . mb_strimwidth($e->getMessage(), 0, 160, '…')
                    . '). Falla-segura → escala. Esto NO es un juicio del revisor: revisa la key/red antes de leerlo como cautela.',
                'riesgos'            => ['revisor sin modelo'],
                '_ok'                => false,
            ], 'usage' => [], 'modelo' => $modelo];
        }
    }

    /**
     * Aplica el veredicto al item: autoriza → 'aprobado_revisor'; escala → 'requiere_irving'.
     * Escribe el razonamiento del revisor en comentarios_claude (auditable) y sella la fila de
     * auditoría como aplicada. Respeta el KILL SWITCH (#342): en pausa NUNCA autoriza (escala).
     */
    public function aplicarVeredicto(RoadmapItem $item, array $v, string $actor = 'revisor'): RoadmapItem
    {
        $enPausa   = $this->circuito->isPaused();
        $autoriza  = (($v['veredicto'] ?? 'escala') === 'autoriza') && ! $enPausa;

        // ENTREGA 1 — GATE DE ESCRITURA de la política de la Torre. Hasta aquí este método NO
        // miraba `nivel_riesgo` en absoluto: el revisor marcaba `aprobado_revisor` a un item C y el
        // tope llegaba después, al despachar. Eso dejaba la bandeja diciendo «autorizado» de algo
        // que la política no permitía correr — el panel habría mentido en pantalla.
        // No cambia qué se ejecuta (ese gate ya existía aguas abajo): cambia qué se VE.
        if ($autoriza) {
            $porPolitica = app(TorreAutomationPolicy::class)->estadoInicial($item, 'revisor');
            if ($porPolitica === 'requiere_irving') {
                $autoriza = false;
                // #979 — el mensaje distinguía "la política no permite este nivel" tanto si la
                // causa real era una frontera dura (dinero/seguridad/prod) como si era solo el
                // techo de nivel del carril: dos causas distintas con el mismo texto.
                $det = app(JarvisService::class)->fronteraDuraDeItemDetalle($item);
                if ($retencion = $item->retenidoPorPersona()) {
                    $detalle = $retencion;
                } elseif ($det['categoria'] !== null) {
                    $detalle = "retenido por frontera dura «{$det['categoria_detectada']}», término «{$det['termino']}» — {$det['motivo']}";
                } else {
                    $techo = app(TorreAutomationPolicy::class)->nivelEfectivo('revisor');
                    $detalle = "nivel del item «{$item->nivel_riesgo}» por encima del techo del carril revisor (" . ($techo ?? 'sin techo definido') . ')';
                }
                $v['razon'] = trim((string) ($v['razon'] ?? ''))
                    . " — El revisor autorizaba, pero la política de la Torre no permite este nivel ({$detalle}): queda para Irving.";
            }
        }

        $nuevo     = $autoriza ? 'aprobado_revisor' : 'requiere_irving';
        $categoria = $v['categoria_escalada'] ?? null;
        if (! $autoriza && $enPausa && ($v['veredicto'] ?? '') === 'autoriza') {
            $categoria = 'pausa';
        }

        $sello = "\n\n--- REVISOR (#338) " . now()->toDateTimeString() . " ---\n"
            . 'Veredicto: ' . ($autoriza ? 'AUTORIZA → aprobado_revisor' : 'ESCALA → requiere_irving')
            . ' (confianza ' . ($v['confianza'] ?? '?') . ($categoria ? ', ' . $categoria : '') . ")\n"
            . 'Razón: ' . ($v['razon'] ?? '') . "\n"
            . (empty($v['riesgos']) ? '' : 'Riesgos: ' . implode('; ', (array) $v['riesgos']) . "\n");

        $item->estado_aprobacion  = $nuevo;
        $item->comentarios_claude = (string) $item->comentarios_claude . $sello;
        $item->revisado_at        = now();
        $item->aprobado_por       = $actor;

        // #841 — sin esta entrada, `estadoAprobadoPrevio()` (reap de huérfanos / reanudación de
        // colisiones) no encuentra rastro de esta aprobación en el log y cae a su default seguro
        // `requiere_irving` para un item B/C, deshaciendo la autorización del revisor sin que nadie
        // la haya revocado. Mismo patrón que ya usa `AutopilotService::aplicar`.
        if ($autoriza) {
            $log = $item->log ?: [];
            $log[] = [
                'ts'       => now()->toIso8601String(),
                'por'      => $actor,
                'decision' => 'autoriza',
                'estado'   => $nuevo,
            ];
            $item->log = $log;
        }

        // #1076 — si el modelo barato dudó y se pagó una segunda opinión cara, queda en el log.
        if (! empty($v['_escalado'])) {
            $item->log = self::conEscalado($item->log ?: [], $v['_escalado'], $actor);
        }

        $item->save();

        if ($nuevo === 'requiere_irving') {
            $this->sellarHuecos($item);
            $this->encolarBriefAsincrono($item);
        }

        if (! empty($v['_audit_id'])) {
            DB::table('circuito_revisiones')->where('id', $v['_audit_id'])
                ->update(['aplicado' => true, 'actor' => mb_substr($actor, 0, 190), 'updated_at' => now()]);
        }

        return $item->fresh();
    }

    /**
     * #437 — GATE DE COMPLETITUD (Fase 3, pieza 1): al dejar un item en la bandeja (requiere_irving)
     * SIN brief todavía, encola en background la generación de `preguntas` (mismo motor que
     * `circuito:proponer-opciones`). Async por decisión de Irving: no bloquea el guardado del
     * estado ni acopla esta llamada a una IA síncrona; la Torre muestra "brief pendiente" hasta que
     * el job escriba el resultado. Idempotente: no encola si el item ya trae `preguntas`.
     */
    /**
     * NINGÚN ITEM LLEGA MUDO — punto ÚNICO donde se sella «qué le falta a este item».
     *
     * Se llama desde los DOS caminos que dejan un item en la bandeja (`aplicarVeredicto` cuando el
     * revisor escala, y `aplicarTriajeNull` cuando el clasificador manda un C a Irving). Vivía en
     * ninguno de los dos: el item caía con un sello que decía «ESCALA → requiere_irving» y una
     * razón, pero sin decir con qué frase concreta se desbloquea.
     *
     * Es DETERMINISTA y no llama a nadie a propósito: el brief de `proponerPreguntas()` depende del
     * modelo y de un worker de cola, y cuando cualquiera de los dos falta —hoy mismo, sin workers
     * arriba— el item se quedaba mudo. Esto siempre escribe algo.
     *
     * Falla-segura: si el detector truena, el item se guarda igual. Un fallo midiendo no puede
     * impedir que se registre el veredicto — sería cambiar un item mudo por un item perdido.
     */
    private function sellarHuecos(RoadmapItem $item): void
    {
        try {
            $huecos = HuecosDelSpec::detectar($item);

            $item->huecos_spec       = $huecos;
            $item->huecos_medidos_at = now();

            if ($huecos) {
                // Espejo legible en `comentarios_claude`: la bandeja ya lo pinta, así que los huecos
                // se ven sin esperar a que ninguna pantalla se entere de la columna nueva.
                $lineas = "\n\n--- QUÉ LE FALTA A ESTE ITEM PARA PODER DECIDIRSE ---\n";
                foreach ($huecos as $h) {
                    $lineas .= '· ' . $h['titulo'] . "\n  → " . $h['pregunta'] . "\n";
                }
                $item->comentarios_claude = (string) $item->comentarios_claude . $lineas;
            }

            $item->save();
        } catch (\Throwable $e) {
            Log::channel('roadmap_externo')->warning('sellar-huecos-fallo', [
                'item' => $item->id, 'error' => $e->getMessage(),
            ]);
        }
    }

    private function encolarBriefAsincrono(RoadmapItem $item): void
    {
        if (! RoadmapItem::multiPreguntaEnabled() || ! empty($item->preguntas)) {
            return;
        }
        ProponerOpcionesJob::dispatch($item->id);
    }

    /**
     * #419 — Frontera dura para el TRIAJE de items nivel NULL. Términos INEQUÍVOCOS (match por
     * substring sobre el heno en minúsculas): dinero/cobros/pagos/facturación, fiscal
     * (Medussa/CFDI/Facturama), producción/deploy, permisos/Spatie, auth/passwords, migraciones
     * destructivas. Los cortos/ambiguos van aparte (self::TRIAJE_C_WORD, con límite de palabra).
     */
    public const TRIAJE_C_PLAIN = [
        'dinero', 'cobro', 'cobros', 'pago', 'pagos', 'factura', 'facturación', 'facturacion',
        'medussa', 'cfdi', 'facturama', 'fiscal', 'timbrado',
        'producción', 'produccion', 'deploy', 'despliegue', 'remote:deploy',
        'permiso', 'permisos', 'spatie', 'login', 'password', 'passwords', 'contraseña', 'contrasena', 'credencial', 'bcrypt',
        'migración destructiva', 'migrate:fresh', 'migrate:refresh', 'migrate:reset', 'truncate', 'delete from', 'drop table', 'drop column', 'destructiv',
    ];

    /** #419 — Cortos/ambiguos: SOLO con límite de palabra (evita "control"→rol, "privado"→iva, "producto"→prod). */
    public const TRIAJE_C_WORD = ['iva', 'rol', 'roles', 'auth', 'sat', 'prod'];

    /**
     * #844 — Las NEGACIONES y la ventana viven en `DetectorTerminos`, no aquí.
     *
     * Estaban duplicadas: esta copia y la del chequeo de nacimiento de Jarvis. Una lista de
     * términos que decide qué se escala tiene que tener UN dueño — que se bifurcara es exactamente
     * cómo un item podía pasar un filtro y no el otro.
     *
     * @see DetectorTerminos::NEGACIONES
     */
    private function aparicionesTermino(string $heno, string $kw, bool $palabraCompleta): array
    {
        return DetectorTerminos::apariciones($heno, $kw, $palabraCompleta);
    }

    /**
     * #432 ADENDA C — clasificar por el TRABAJO, no por el guardrail: quita del texto las líneas
     * que son proceso antes de buscar términos. La lista de marcadores vive en `DetectorTerminos`
     * (definición única, compartida con la puerta de nacimiento de Jarvis).
     */
    private function stripBoilerplate(string $texto): string
    {
        return DetectorTerminos::limpiar($texto);
    }

    /**
     * NIVEL QUE EL ITEM SE DECLARA A SÍ MISMO (p. ej. «`nivel_riesgo: A`» en su ficha), o null.
     *
     * OJO — esto NO decide nada, y es a propósito (decisión de Irving, 2026-08-20): si el texto de
     * un item pudiera fijar su propio nivel, cualquier cosa que se escriba podría auto-declararse
     * inofensiva y el clasificador dejaría de ser un control para volverse una sugerencia.
     *
     * Sirve para lo contrario: cuando lo declarado y lo calculado DISCREPAN, esa discrepancia es
     * señal de que el clasificador puede estar equivocándose (el #876 se declaraba A y salió C por
     * la palabra «permisos», y tenía razón). Vale mucho más como alerta visible que como override.
     */
    public function nivelDeclarado(?string $texto): ?string
    {
        if ($texto === null || $texto === '') {
            return null;
        }

        if (preg_match('/nivel_riesgo\s*[:=]\s*`?\s*([ABC])\b/ui', $texto, $m)) {
            return mb_strtoupper($m[1]);
        }

        return null;
    }

    public function triarNivelNull(RoadmapItem $item): array
    {
        // Marcador de bloqueo en el TÍTULO → C directo.
        // FASE 2A.3 — punto único: freno HUMANO frena, el del clasificador sólo informa.
        if ($item->tieneFrenoHumano()) {
            return ['nivel' => 'C', 'estado' => 'requiere_irving', 'match' => 'freno_humano',
                'motivo' => 'Item con freno humano vigente → decisión de Irving.'];
        }

        // #432 ADENDA C — clasificar por el TRABAJO, no por el guardrail: se quita el boilerplate de
        // proceso (guardrail/ejecución/checkpoint) de description/prompt antes de buscar keywords, para
        // no marcar C por el substring "prod"/"dinero" que viene del guardrail estándar (no de la tarea).
        $heno = mb_strtolower(trim(($item->title ?? '') . "\n" . ($item->modulo ?? '')
            . "\n" . $this->stripBoilerplate((string) $item->description)
            . "\n" . $this->stripBoilerplate((string) $item->prompt)));

        // Las dos listas entran por el MISMO matcher; lo único que cambia es si el término exige
        // palabra completa (los cortos/ambiguos) o admite flexión (los largos).
        foreach ([[self::TRIAJE_C_PLAIN, false], [self::TRIAJE_C_WORD, true]] as [$lista, $palabraCompleta]) {
            foreach ($lista as $kw) {
                if (! DetectorTerminos::dispara($heno, $kw, $palabraCompleta)) {
                    continue;
                }

                return ['nivel' => 'C', 'estado' => 'requiere_irving', 'match' => $kw,
                    'motivo' => "Frontera dura: menciona \"{$kw}\" → nivel C, requiere_irving."];
            }
        }

        return ['nivel' => 'B', 'estado' => 'pendiente_revision', 'match' => null,
            'motivo' => 'Sin frontera dura → nivel B (default seguro); lo evaluará la próxima pasada B.'];

    }

    /**
     * #419 — Aplica el triaje de nivel a un item NULL (idempotente: tras escribir deja de ser null,
     * no re-entra). Escribe nivel_riesgo + nivel_riesgo_origen='interno' + (si C) estado→requiere_irving.
     * NUNCA lo hace ejecutable: B queda pendiente_revision (el ejecutor solo toma A+pendiente_revision).
     */
    /**
     * Aplica la VÁLVULA DE CONTEXTO al veredicto del keyword. SOLO puede aflojar.
     *
     * Condición de Irving (2026-08-20): el keyword sigue siendo el control determinista y gratuito;
     * esto es una válvula de escape. Si la válvula no contesta, se cae o tarda, el veredicto del
     * keyword queda intacto — el peor caso de esta ruta es el comportamiento anterior a ella.
     *
     * Solo se invoca cuando el keyword dijo C: un veredicto B no tiene nada que aflojar.
     */
    private function afinarConValvula(RoadmapItem $item, array $t): array
    {
        if (($t['nivel'] ?? null) !== 'C' || empty($t['match'])) {
            return $t;
        }

        $v = app(ValvulaContextoService::class)->evaluar($item, (string) $t['match']);

        // Se anota SIEMPRE —afloje o no— para que la decisión sea auditable y para poder medir
        // cuánto está aflojando la válvula sin tener que reconstruirlo del log de la API.
        $t['valvula'] = [
            'consultada' => true,
            'ok'         => $v['ok'],
            'veredicto'  => $v['veredicto'],
            'razon'      => $v['razon'],
            'modelo'     => $v['modelo'],
        ];

        if (! $v['afloja']) {
            return $t;   // incluye el caso "no se pudo preguntar": manda el keyword
        }

        // AFLOJA: el término se menciona, no se toca. Baja al mismo destino que un item sin
        // frontera dura — B / pendiente_revision, donde el revisor lo mira con el texto completo.
        // NO lo aprueba ni lo vuelve auto-ejecutable: aflojar es abrir una puerta, no cruzarla.
        $t['nivel']  = 'B';
        $t['estado'] = 'pendiente_revision';
        $t['motivo'] = "El keyword marcó C por «{$t['match']}», pero la válvula de contexto lo leyó "
                     . 'como MENCIÓN, no como acción: ' . $v['razon']
                     . ' → nivel B (lo evaluará el revisor con el texto completo).';

        return $t;
    }

    public function aplicarTriajeNull(RoadmapItem $item, array $t, string $actor = 'revisor:triaje-null'): RoadmapItem
    {
        // VÁLVULA DE CONTEXTO (2026-08-20) — va AQUÍ, en el camino de ESCRITURA, y no dentro de
        // `triarNivelNull()`: ese método está documentado como determinista y SIN IA, y lo usan los
        // previews, el dry-run y las mediciones. Si llamara al modelo, medir el clasificador
        // costaría dinero y dejaría de ser reproducible.
        $t = $this->afinarConValvula($item, $t);

        $sello = "\n\n--- TRIAJE NIVEL NULL (#419) " . now()->toDateTimeString() . " ---\n"
            . "Asignado nivel_riesgo={$t['nivel']} (origen interno). Estado → {$t['estado']}.\n"
            . 'Motivo: ' . ($t['motivo'] ?? '') . "\n";

        // DISCREPANCIA declarado vs calculado (2026-08-20). El item NO puede fijar su propio nivel
        // —eso volvería el clasificador una sugerencia— pero cuando lo que dice de sí mismo no
        // coincide con lo calculado, esa diferencia es justo la señal de que el clasificador puede
        // estar equivocándose. Se REGISTRA y se MUESTRA; no cambia el veredicto.
        $declarado = $this->nivelDeclarado((string) $item->title . "\n" . (string) $item->description
            . "\n" . (string) $item->prompt);

        $log = $item->log ?: [];

        if (! empty($t['valvula']['consultada'])) {
            $log[] = [
                'ts'        => now()->toIso8601String(),
                'por'       => 'valvula:contexto',
                'evento'    => 'valvula_contexto',
                'termino'   => $t['match'] ?? null,
                'veredicto' => $t['valvula']['veredicto'],
                'aflojo'    => ($t['valvula']['veredicto'] ?? null) === 'mencion',
                'ok'        => $t['valvula']['ok'],
                'modelo'    => $t['valvula']['modelo'],
                'motivo'    => $t['valvula']['razon'],
            ];
            $item->log = $log;

            // FASE 2 (#975, sub-item de #905) — misma convención que la válvula de NACIMIENTO
            // (RoadmapController::store líneas ~2752-2753): sellar la columna aquí también, no solo
            // el log. Cubre 'mencion' y 'accion' por igual; el veredicto más reciente pisa al anterior.
            $item->frontera_valvula    = $t['valvula']['veredicto'];
            $item->frontera_valvula_at = now();
        }

        if ($declarado !== null && $declarado !== $t['nivel']) {
            $aviso = "⚠ DISCREPANCIA: el item se declara nivel {$declarado} y el clasificador "
                . "calculó {$t['nivel']}" . (! empty($t['match']) ? " (por «{$t['match']}»)" : '')
                . ". Se respeta el calculado; la discrepancia queda registrada para revisarla.\n";
            $sello .= $aviso;

            $log[] = [
                'ts'         => now()->toIso8601String(),
                'por'        => $actor,
                'evento'     => 'discrepancia_nivel',
                'declarado'  => $declarado,
                'calculado'  => $t['nivel'],
                'match'      => $t['match'] ?? null,
                'motivo'     => 'El texto del item declara un nivel distinto al calculado. No lo '
                              . 'sobreescribe: se registra como señal de posible falso positivo.',
            ];
            $item->log = $log;
        }

        $item->nivel_riesgo        = $t['nivel'];
        $item->nivel_riesgo_origen = 'interno';
        $item->estado_aprobacion   = $t['estado'];
        $item->comentarios_claude  = (string) $item->comentarios_claude . $sello;
        $item->revisado_at         = now();
        $item->aprobado_por        = $actor;
        $item->save();

        // Este camino NO sellaba nada y es por donde entra la mayor parte de la bandeja: un item
        // sin nivel que toca frontera dura se iba a `requiere_irving` con el sello del triaje y
        // ninguna pregunta. `aplicarVeredicto` al menos encolaba el brief; aquí no había ni eso.
        if ($t['estado'] === 'requiere_irving') {
            $this->sellarHuecos($item);
            $this->encolarBriefAsincrono($item);
        }

        return $item->fresh();
    }

    /**
     * FASE 2A.7 (#807) — cómo se NARRA un brief vacío. Punto único para que los cuatro consumidores
     * (comando, backfill, job async, brief-C) no vuelvan a decir todos "sin brief utilizable", que
     * es justo la frase que hacía indistinguible el fallo de la ausencia.
     */
    public static function motivoTexto(array $r): string
    {
        return match ($r['motivo'] ?? null) {
            self::CAT_SIN_MODELO => 'NO SE PUDO LLAMAR AL MODELO'
                . (isset($r['error']) ? " ({$r['error']})" : '') . ' — no es que no hubiera nada que proponer',
            'vacio'              => 'el modelo contestó pero no salió nada utilizable',
            default              => 'sin brief utilizable' . (isset($r['error']) ? " ({$r['error']})" : ''),
        };
    }

    /**
     * FASE 2A.7 (#807) — deja RASTRO DURABLE de que un generador de brief no pudo llamar al modelo.
     *
     * Los tres generadores (`briefarC`, `proponerOpciones`, `proponerPreguntas`) son falla-segura:
     * devuelven vacío y el item se queda esperando. Pero **array vacío por fallo y array vacío por
     * no haber nada se veían igual**, y "sin brief" es una condición benigna conocida (los items
     * viejos no tienen). Indistinguible-de-benigno es la firma de esta clase entera de bugs.
     *
     * Se reusa `circuito_revisiones` en vez de inventar tabla: es donde el digest ya cuenta, y una
     * segunda bitácora sería una segunda definición del mismo hecho.
     */
    private function auditarSinModelo(RoadmapItem $item, string $fase, \Throwable $e): void
    {
        try {
            $this->auditar($item, [
                'veredicto'          => 'escala',
                'en_alcance'         => true,
                'categoria_escalada' => self::CAT_SIN_MODELO,
                'confianza'          => 'baja',
                'razon'              => "[{$fase}] NO se pudo llamar al modelo: "
                    . mb_strimwidth($e->getMessage(), 0, 200, '…'),
                'riesgos'            => ['generador de brief sin modelo'],
            ], null, null);
        } catch (\Throwable) {
            // Un rastro roto jamás puede tumbar al generador. Falla-segura de la falla-segura.
        }
    }

    private function auditar(RoadmapItem $item, array $v, ?array $meta, ?string $ctx): int
    {
        return (int) DB::table('circuito_revisiones')->insertGetId([
            'roadmap_item_id'    => $item->id,
            'veredicto'          => $v['veredicto'] ?? 'escala',
            'en_alcance'         => (bool) ($v['en_alcance'] ?? false),
            'categoria_escalada' => $v['categoria_escalada'] ?? null,
            'confianza'          => $v['confianza'] ?? null,
            'motivo'             => $v['razon'] ?? null,
            'riesgos'            => json_encode(array_values((array) ($v['riesgos'] ?? [])), JSON_UNESCAPED_UNICODE),
            'modelo'             => $meta['modelo'] ?? null,
            'decisor_ctx'        => $ctx ? mb_substr($ctx, 0, 4000) : null,
            'tokens_in'          => $meta['tokens_in'] ?? null,
            'tokens_out'         => $meta['tokens_out'] ?? null,
            'aplicado'           => false,
            'created_at'         => now(),
            'updated_at'         => now(),
        ]);
    }

    /** Extrae el objeto JSON del veredicto de la respuesta (tolerante a fences/texto extra). */
    private function parse(string $text): array
    {
        $json = null;
        if (preg_match('/\{.*\}/s', $text, $m)) {
            $json = json_decode($m[0], true);
        }
        if (! is_array($json)) {
            // El modelo SÍ contestó, pero no salió un veredicto usable → falla-segura (escala).
            // Categoría propia (#807): la causa raíz es distinta a `sin_modelo` (aquí hubo llamada y
            // hubo respuesta) y distinta a un juicio. Guardarla como `duda` la volvía invisible.
            return [
                'veredicto'          => 'escala',
                'categoria_escalada' => self::CAT_ILEGIBLE,
                'confianza'          => 'baja',
                'razon'              => 'Respuesta del revisor no fue JSON legible → escala por seguridad. '
                    . 'NO es un juicio: el modelo contestó algo que no se pudo parsear.',
                'riesgos'            => ['parseo fallido'],
            ];
        }

        $ver = ($json['veredicto'] ?? '') === 'autoriza' ? 'autoriza' : 'escala';

        return [
            'veredicto'          => $ver,
            'categoria_escalada' => $ver === 'autoriza' ? null : ($json['categoria_escalada'] ?? 'duda'),
            'confianza'          => in_array($json['confianza'] ?? '', ['alta', 'media', 'baja'], true) ? $json['confianza'] : 'baja',
            'razon'              => mb_strimwidth((string) ($json['razon'] ?? ''), 0, 800, '…'),
            'riesgos'            => array_slice(array_map('strval', (array) ($json['riesgos'] ?? [])), 0, 8),
        ];
    }

    private function systemPrompt(): string
    {
        $modulos = $this->contextoActivo()
            ? 'ALCANCE DE 2 MÓDULOS (#3877): que el item toque dos carpetas/módulos NO escala por sí solo. Si declara el orden de los pasos, o es UNA sola función visible que vive en dos carpetas, AUTORIZA. Solo si son DOS funciones independientes, escala con categoria_escalada="amplio" y en "razon" di que el autor debe partirlo en dos items (no es decisión de Irving).'
            : '';
        $base = <<<'TXT'
Eres el REVISOR ADVERSARIAL e INDEPENDIENTE del Circuito CC de MegaISP (un ISP; codebase Laravel 10 / Vue 3 en español). Evalúas una DECISIÓN de nivel B (bug / infra / refactor técnico) que el ejecutor del circuito quiere realizar SOLO, sin Irving. Tu trabajo NO es aprobar a ciegas: es decidir si es CLARAMENTE seguro (autoriza) o si merece el ojo de Irving (escala). Contexto FRESCO: no confíes en el decisor, busca el fallo.

ALCANCE (afinado, arranque ampliado — sé GENEROSO con lo técnico seguro): AUTORIZA con soltura los B claramente TÉCNICOS y de bajo riesgo aunque el alcance sea moderado — p.ej. bugs de null/NPE, rutas/enlaces muertos (404), typos, textos/labels, iconos, refactors locales, guards defensivos, endpoints de estadística/lectura, correcciones de UI no sensibles, código muerto acotado. Estos NO necesitan a Irving. **TAMBIÉN autoriza lo GRANDE pero NO-sensible y ADITIVO**: arquitectura/mejoras del PROPIO circuito, auditorías y mapas READ-ONLY, documentación, consolidaciones y refactors aditivos/reversibles — AUNQUE sean grandes o 'épicas'. El TAMAÑO por sí solo NO escala.

NO son frontera por sí solos (AUTORÍZALOS si el resto es técnico y acotado): registrar un permiso NUEVO para un endpoint NUEVO (es convención del proyecto, NO cambia permisos existentes ni escala privilegios); mencionar `login_user` como el campo de identidad del login; un CSRF/token de sesión rutinario; una ruta o un `guard` defensivo de código (null-guard, validación). Que el item mencione "permiso", "login" o "token" NO lo hace sensible por sí mismo — juzga si REALMENTE toca la frontera.

FRONTERA DURA (intacta — SIEMPRE escala, con cualquier modelo): dinero / cobros / pagos / facturación / saldos; permisos / roles / autenticación / seguridad / credenciales; producción / despliegue / .env; datos destructivos (drop / truncate / borrado masivo / migrate:fresh); una DECISIÓN de negocio/estrategia/precios/paquetes, o de DISEÑO donde hay que ELEGIR entre opciones con trade-off (NO un refactor/auditoría/doc/arquitectura-aditiva mecánico — eso es técnico). También escala si es AMBIGUO (no sabes qué hacer) o MEZCLA cosas no relacionadas, o no puedes verificar que sea seguro — pero NO por ser solo grande: una épica aditiva acotada al mismo objetivo es autorizable. Ante la duda REAL en la frontera, ESCALA. La IA recomienda; Irving decide lo sensible.

Responde EXCLUSIVAMENTE con un objeto JSON (sin texto extra, sin ```):
{"veredicto":"autoriza"|"escala","razon":"1-2 frases concretas","riesgos":["..."],"categoria_escalada":"dinero"|"seguridad"|"prod"|"negocio"|"amplio"|"duda"|null,"confianza":"alta"|"media"|"baja"}
categoria_escalada = null solo si autorizas. No inventes: si es ambiguo cerca de la frontera, escala con confianza baja.
TRAZABILIDAD (#545): si el PERFIL DE DECISIONES DE IRVING (abajo) influyó tu veredicto, cítalo dentro de "razon" en el formato "... — por preferencia: <resumen de 3-6 palabras de la regla del perfil>" (ej. "autorizo por preferencia: costo sobre potencia salvo que se pida Opus"). "razon" se escribe tal cual en la bitácora del item (comentarios_claude) — así queda auditable qué preferencia se usó. Si el perfil no influyó (p.ej. es un caso puramente técnico), no inventes una cita.
TXT;

        // Reglas de operación / ADN (estabilidad · minimalismo · balance): premia lo limpio/acotado,
        // marca/escala lo que reescribe código funcional aprobado sin justificación fuerte.
        $reglas = $this->reglasOperacion();
        if ($reglas !== '') {
            $base .= "\n\n=== REGLAS DE ARQUITECTURA (ADN — aplícalas al juzgar el cambio) ===\n" . $reglas
                . "\nAl evaluar: un cambio que REESCRIBE código funcional ya aprobado SIN justificación fuerte → ESCALA (riesgo de romper). Premia lo mínimo/aditivo/limpio; penaliza la sobre-ingeniería y los saltos innecesarios.";
        }

        // Perfil vivo de Irving (inlineado): alinea el criterio → menos falsos positivos de escalación.
        $perfil = $this->perfilIrving();
        if ($perfil !== '') {
            $base .= "\n\n=== PERFIL DE DECISIONES DE IRVING (úsalo para decidir a su gusto; reduce escalaciones de lo que él ya resolvería igual, PERO no relaja la frontera dura) ===\n" . $perfil;
        }

        return str_replace('Responde EXCLUSIVAMENTE con un objeto JSON', ($modulos !== '' ? $modulos . "\n\n" : '') . 'Responde EXCLUSIVAMENTE con un objeto JSON', $base);
    }

    /** Carga el perfil de decisiones de Irving (docs/perfil-decisiones-irving.md). Vacío si falta. */
    private function perfilIrving(): string
    {
        $path = (string) config('circuito.revisor.perfil_path', base_path('docs/perfil-decisiones-irving.md'));
        if (! is_file($path)) {
            return '';
        }

        return mb_strimwidth(trim((string) @file_get_contents($path)), 0, 6000, "\n…(perfil truncado)");
    }

    /**
     * Reglas de operación / ADN (estabilidad · minimalismo · balance) — doc vivo inyectable en los
     * prompts. Afinan el CÓMO de todo cambio; NO relajan la frontera dura. Editable por Irving.
     */
    private function reglasOperacion(): string
    {
        $path = base_path('docs/reglas-operacion-circuito.md');
        if (! is_file($path)) {
            return '';
        }

        return mb_strimwidth(trim((string) @file_get_contents($path)), 0, 3000, "\n…(reglas truncadas)");
    }

    /**
     * BRIEF de decisión para un item C (arquitectura/negocio): NO se auto-autoriza — Opus prepara
     * riesgos/opciones/recomendación para que IRVING decida. Escribe el brief en comentarios_claude
     * y deja el item en requiere_irving. Falla-segura: si la IA falla, solo deja nota + requiere_irving.
     */
    /** #1816 — null si el interruptor está apagado o el item toca frontera dura; si no, el clasificador sin motivos. */
    public function opcionRecomendadaDevBriefC(RoadmapItem $item): ?array
    {
        if (!app(RoadmapCircuitoService::class)->opcionRecomendadaActiva()) {
            return null;
        }
        $c = app(FronteraDuraClassifier::class)->clasificar([], trim($item->title . "\n" . $item->description));

        return $c['frontera'] ? null : $c;
    }

    public function briefarC(RoadmapItem $item): array
    {
        $texto = '';
        $modelo = IaSupervisor::modelo(IaSupervisor::BRIEFS);
        $escalado = null;
        try {
            $params = [
                'max_tokens'  => (int) config('circuito.revisor.brief_tokens', 1100),
                'system'      => "Eres asesor técnico de Irving (dueño de un ISP, codebase Laravel/Vue en español). Este item es de nivel C (arquitectura / negocio / decisión de diseño): NO se ejecuta solo, lo decide Irving. Prepárale un BRIEF de decisión BREVE y accionable en español, en markdown, con EXACTAMENTE estas secciones: **Qué se decide** (1-2 frases), **Opciones** (2-3 con pros/contras en una línea c/u), **Riesgos** (bullets), **Recomendación** (1 opción + por qué, alineada a sus preferencias: conservador, aditivo/reversible, dev-primero, no romper prod). Sé concreto, sin relleno. Considera el perfil de Irving:\n\n" . $this->perfilIrving(),
                'messages'    => [['role' => 'user', 'content' => $this->userPrompt($item, null)]],
            ];
            $r = IaSupervisor::llamar(IaSupervisor::BRIEFS, $params, ['item' => $item->id]);
            $texto = $r['texto'];
            $modelo = $r['modelo'] ?? $modelo;

            // Regla de Irving (30-oct): un brief sin recomendación o muy genérico se rehace con Opus.
            if (($motivo = $this->motivoRehacerBriefC($texto, $modelo)) !== null) {
                $escalado = ['pieza' => IaSupervisor::BRIEFS, 'de' => $modelo,
                    'a' => IaSupervisor::modelo(IaSupervisor::SEGUNDA_OPINION), 'motivo' => $motivo];
                try {
                    $r2 = IaSupervisor::llamar(IaSupervisor::SEGUNDA_OPINION, $params, ['item' => $item->id]);
                    $escalado['a'] = $r2['modelo'] ?? $escalado['a'];
                    $escalado['resultado'] = trim((string) $r2['texto']) !== '' ? 'respondió' : 'vino vacío: se queda el brief barato';
                    if (trim((string) $r2['texto']) !== '') {
                        $texto  = $r2['texto'];
                        $modelo = $escalado['a'];
                    }
                } catch (\Throwable $e2) {
                    $escalado['resultado'] = 'falló (' . mb_strimwidth($e2->getMessage(), 0, 120, '…') . '): se queda el brief barato';
                }
            }
        } catch (\Throwable $e) {
            // #807 — el texto que ve Irving dice qué pasó, y además queda contado en la auditoría:
            // un brief ausente por fallo no puede verse igual que un brief que no hacía falta.
            $texto = '(NO se pudo llamar al modelo para generar el brief: '
                . mb_strimwidth($e->getMessage(), 0, 160, '…') . ' — no es que no hubiera nada que decir.)';
            $this->auditarSinModelo($item, 'brief-C', $e);
        }

        $sello = "\n\n--- BRIEF DE DECISIÓN (C, {$modelo}) " . now()->toDateTimeString() . " ---\n" . trim($texto) . "\n";
        $item->comentarios_claude = (string) $item->comentarios_claude . $sello;
        if ($escalado !== null) {
            $item->log = self::conEscalado($item->log ?: [], $escalado, 'revisor(brief-C)');
        }
        // #662 — el revisor NUNCA baja una aprobación humana: si Irving ya aprobó, solo se anexa el brief.
        // #1816 (fase de #1796) — con el interruptor encendido y SIN frontera dura, se toma la opción
        // recomendada del brief y el item NO se retiene para Irving; se deja registrado en el log.
        // Apagado, o con frontera dura = comportamiento anterior (a la bandeja de Irving).
        $opcionRec = $item->estado_aprobacion !== 'aprobado_irving' ? $this->opcionRecomendadaDevBriefC($item) : null;
        if ($opcionRec !== null) {
            $log = $item->log ?: [];
            $log[] = [
                'ts'     => now()->toIso8601String(),
                'por'    => 'revisor(brief-C)',
                'evento' => 'opcion_recomendada_dev',
                'de'     => (string) $item->estado_aprobacion,
                'a'      => 'aprobado_revisor',
                'motivo' => 'Dev-only, sin frontera dura: se toma la opción recomendada del brief (reportada, reversible).',
            ];
            $item->log               = $log;
            $item->estado_aprobacion = 'aprobado_revisor';
            $item->revisado_at       = now();
            $item->aprobado_por      = 'revisor(brief-C)';
        } elseif ($item->estado_aprobacion !== 'aprobado_irving') {
            $previo = (string) $item->estado_aprobacion;
            $log = $item->log ?: [];
            $log[] = [
                'ts'     => now()->toIso8601String(),
                'por'    => 'revisor(brief-C)',
                'evento' => 'brief_c_estado',
                'de'     => $previo,
                'a'      => 'requiere_irving',
                'motivo' => 'Item nivel C sin brief: se prepara el brief de decisión para Irving.',
            ];
            $item->log                = $log;
            $item->estado_aprobacion  = 'requiere_irving';
            $item->revisado_at        = now();
            $item->aprobado_por       = 'revisor(brief-C)';
        }
        $item->save();
        $this->encolarBriefAsincrono($item);
        $this->auditar($item, ['veredicto' => 'escala', 'en_alcance' => false, 'categoria_escalada' => 'negocio',
            'confianza' => 'alta', 'razon' => 'Brief de decisión C para Irving', 'riesgos' => []], ['modelo' => $modelo], null);

        return ['ok' => true, 'modelo' => $modelo, 'brief' => trim($texto)];
    }

    /**
     * PROPONE 2-3 OPCIONES concretas para un item C (bandeja interactiva #313). El circuito PROPONE,
     * NO decide: devuelve un array de strings (cada uno = una opción con su pro y su contra en una
     * línea) y NO muta el item — el comando decide si escribir SOLO el campo `opciones`. Nunca toca
     * opcion_elegida (esa la pone Irving) ni ejecuta nada. Falla-segura: IA caída → opciones vacías.
     */
    public function proponerOpciones(RoadmapItem $item): array
    {
        $hard = IaSupervisor::modelo(IaSupervisor::BRIEFS);
        $texto = '';
        try {
            $r = IaSupervisor::llamar(IaSupervisor::BRIEFS, [
                'max_tokens' => (int) config('circuito.revisor.brief_tokens', 1100),
                'system'     => "Eres asesor técnico de Irving (dueño de un ISP, codebase Laravel/Vue en español). "
                    . "Este item es nivel C (arquitectura / negocio / decisión de diseño): el circuito NO lo ejecuta, lo "
                    . "decide Irving. Propón 2 o 3 OPCIONES concretas y accionables para resolverlo. NO elijas ni "
                    . "recomiendes una (eso lo hace Irving). Responde EXCLUSIVAMENTE un array JSON de strings (sin texto "
                    . "fuera del array, sin markdown). Cada string es UNA opción en una sola línea con este formato: "
                    . "'Opción N: <qué se hace> — Pro: <ventaja breve>. Contra: <riesgo/costo breve>'. Alinéate al perfil "
                    . "de Irving:\n\n" . $this->perfilIrving(),
                'messages'   => [['role' => 'user', 'content' => $this->userPrompt($item, null)]],
            ], ['item' => $item->id]);
            $texto = $r['texto'];
            $ops = $this->parseOpciones($texto);

            // #807 — `motivo` discrimina las dos formas de devolver vacío: 'vacio' = el modelo
            // contestó y no salió nada usable; 'sin_modelo' (abajo) = nunca contestó.
            return ['ok' => ! empty($ops), 'motivo' => empty($ops) ? 'vacio' : null,
                'opciones' => $ops, 'modelo' => $hard, 'raw' => trim($texto)];
        } catch (\Throwable $e) {
            $this->auditarSinModelo($item, 'proponer-opciones', $e);

            return ['ok' => false, 'motivo' => self::CAT_SIN_MODELO, 'opciones' => [], 'modelo' => $hard,
                'error' => mb_strimwidth($e->getMessage(), 0, 160, '…')];
        }
    }

    /**
     * #432 Fase 3 — BRIEF COMPLETO: propone TODAS las preguntas de decisión del item de una, cada
     * una con sus 2-3 opciones (marca UNA con '(RECOMENDADA)' si aplica) + fase opcional. Devuelve
     * [{id,pregunta,opciones:[str],opcion_elegida:null,fase}]. PROPONE, NO decide. Falla-segura.
     */
    public function proponerPreguntas(RoadmapItem $item, bool $permitirEscalar = true): array
    {
        $hard = IaSupervisor::modelo(IaSupervisor::BRIEFS);
        try {
            $r     = $this->llamarPreguntas(IaSupervisor::BRIEFS, $item);
            $hard  = $r['modelo'];
            $texto = $r['texto'];
            $pregs = $this->parsePreguntas($texto);

            // #1076 — el brief lo arma el modelo barato. Si recomienda con confianza BAJA algo que el
            // autopilot podría decidir solo, se paga una segunda opinión cara (Opus) y queda en el
            // log del item (aplicarPreguntas). Nunca en frontera dura: va a Irving de todos modos.
            // Regla de Irving (30-oct): un brief sin recomendación o muy genérico también se rehace con
            // Opus, aunque toque frontera dura (el brief es para él). Va antes que la de confianza baja.
            $escalado = null;
            $motivo = $permitirEscalar
                ? ($this->motivoRehacerBrief($pregs, $hard) ?? $this->motivoEscalarBrief($item, $pregs, $hard))
                : null;
            if ($motivo !== null) {
                $escalado = ['pieza' => IaSupervisor::BRIEFS, 'de' => $hard,
                    'a' => IaSupervisor::modelo(IaSupervisor::SEGUNDA_OPINION), 'motivo' => $motivo];
                try {
                    $r2 = $this->llamarPreguntas(IaSupervisor::SEGUNDA_OPINION, $item);
                    $p2 = $this->parsePreguntas($r2['texto']);
                    $escalado['a'] = $r2['modelo'];
                    $escalado['resultado'] = $p2 ? 'respondió' : 'no salió nada usable: se queda el brief barato';
                    if ($p2) {
                        $pregs = $p2;
                        $texto = $r2['texto'];
                        $hard  = $r2['modelo'];
                    }
                } catch (\Throwable $e) {
                    $escalado['resultado'] = 'falló (' . mb_strimwidth($e->getMessage(), 0, 120, '…') . '): se queda el brief barato';
                }
            }

            // #807 — ver `proponerOpciones`: vacío-por-fallo y vacío-por-nada tienen que distinguirse.
            // Éste es el caso caro: sin `preguntas` el autopilot no califica NADA, y eso es idéntico
            // a "briefs viejos sin confianza/reversible", que es benigno y esperado.
            return ['ok' => ! empty($pregs), 'motivo' => empty($pregs) ? 'vacio' : null,
                'preguntas' => $pregs, 'modelo' => $hard, 'raw' => trim($texto), 'escalado' => $escalado];
        } catch (\Throwable $e) {
            $this->auditarSinModelo($item, 'proponer-preguntas', $e);

            return ['ok' => false, 'motivo' => self::CAT_SIN_MODELO, 'preguntas' => [], 'modelo' => $hard,
                'error' => mb_strimwidth($e->getMessage(), 0, 160, '…')];
        }
    }

    /** Largo mínimo de una recomendación para no contarla como genérica (regla de Irving, 30-oct). */
    private const BRIEF_RECOMENDACION_MIN = 40;

    /**
     * Regla de Irving (30-oct): ¿el brief de preguntas salió sin recomendación o muy genérico? Sin
     * recomendación = alguna pregunta no marca opción recomendada (o no salió ninguna pregunta).
     * Genérico = una sola opción, o la recomendada sin «Pro»/«Contra» o con menos de 40 caracteres.
     */
    private function motivoRehacerBrief(array $pregs, string $modelo): ?string
    {
        if (IaSupervisor::esCaro($modelo) || $modelo === IaSupervisor::modelo(IaSupervisor::SEGUNDA_OPINION)) {
            return null;
        }
        if ($pregs === []) {
            return "el modelo de briefs ({$modelo}) no dejó ninguna pregunta usable";
        }

        $sinRecomendacion = $genericas = [];
        foreach ($pregs as $p) {
            $id = $p['id'] ?? '?';
            $opciones = array_values(array_filter((array) ($p['opciones'] ?? []),
                fn ($o) => trim((string) (is_array($o) ? ($o['texto'] ?? '') : $o)) !== ''));
            $recomendada = collect($opciones)->first(fn ($o) => is_array($o) && ! empty($o['recomendada']));
            if ($recomendada === null) {
                $sinRecomendacion[] = $id;
                continue;
            }
            $texto = trim((string) ($recomendada['texto'] ?? ''));
            if (count($opciones) < 2 || mb_strlen($texto) < self::BRIEF_RECOMENDACION_MIN
                || ! preg_match('/\bpro\b/iu', $texto) || ! preg_match('/\bcontra\b/iu', $texto)) {
                $genericas[] = $id;
            }
        }

        $partes = array_filter([
            $sinRecomendacion ? 'sin recomendación (' . implode(', ', $sinRecomendacion) . ')' : null,
            $genericas ? 'recomendación muy genérica (' . implode(', ', $genericas) . ')' : null,
        ]);

        return $partes ? "el brief de {$modelo} salió " . implode(' y ', $partes) : null;
    }

    /** Lo mismo para el brief en texto de los items C: su sección «Recomendación» manda. */
    private function motivoRehacerBriefC(string $texto, string $modelo): ?string
    {
        if (IaSupervisor::esCaro($modelo) || $modelo === IaSupervisor::modelo(IaSupervisor::SEGUNDA_OPINION)) {
            return null;
        }
        if (! preg_match('/\*\*\s*Recomendaci[oó]n\s*\*\*:?\s*(.*?)(?=\n\s*\*\*[^*\n]+\*\*|\z)/isu', $texto, $m)) {
            return "el brief de {$modelo} salió sin recomendación";
        }

        return mb_strlen(trim($m[1])) < self::BRIEF_RECOMENDACION_MIN
            ? "el brief de {$modelo} salió con una recomendación muy genérica"
            : null;
    }

    /**
     * #1076 — ¿el brief barato merece segunda opinión? Solo si alguna pregunta que NO es de Irving
     * trae su opción recomendada con confianza «baja» (con «alta» el autopilot ya puede actuar; con
     * requiere_irving la decide él y la confianza no habilita nada), si el modelo no es ya el caro, y
     * si el item no toca una frontera dura (mismo candado que el revisor: ahí no se gasta Opus).
     */
    private function motivoEscalarBrief(RoadmapItem $item, array $pregs, string $modelo): ?string
    {
        if (IaSupervisor::esCaro($modelo) || $modelo === IaSupervisor::modelo(IaSupervisor::SEGUNDA_OPINION)) {
            return null;
        }

        $dudosas = [];
        foreach ($pregs as $p) {
            if (! empty($p['requiere_irving'])) {
                continue;
            }
            foreach ((array) ($p['opciones'] ?? []) as $o) {
                if (! empty($o['recomendada']) && ($o['confianza'] ?? null) === 'baja') {
                    $dudosas[] = $p['id'] ?? '?';
                }
            }
        }
        if (! $dudosas) {
            return null;
        }

        try {
            if (app(JarvisService::class)->fronteraDuraDeItemDetalle($item)['categoria'] !== null) {
                return null;
            }
        } catch (\Throwable) {
            return null;   // sin poder descartar la frontera dura, no se gasta Opus
        }

        return "el modelo de briefs ({$modelo}) recomendó con confianza baja (" . implode(', ', $dudosas) . ')';
    }

    /** La llamada del brief completo, para la pieza dada (briefs o segunda opinión). */
    private function llamarPreguntas(string $pieza, RoadmapItem $item): array
    {
        return IaSupervisor::llamar($pieza, [
            // #507 sub-paso 1 — las opciones pasaron de string plano a objeto con 3 campos más;
            // el margen sube a x3 para que el JSON no se trunque (un array sin cerrar no parsea
            // y el item se queda en "brief pendiente").
            'max_tokens' => (int) config('circuito.revisor.brief_tokens', 1100) * 3,
            'system'     => 'Eres asesor técnico de Irving (dueño de un ISP, codebase Laravel/Vue en español). '
                . 'Este item está en tu bandeja de decisión (requiere tu aprobación, no la del circuito). Desglósalo en TODAS las preguntas de '
                . 'decisión que Irving debe responder para desbloquearlo de una sola pasada (1 si es una sola '
                . 'decisión; varias si el item esconde varias). Para CADA pregunta propón 2-3 opciones accionables. Si una decisión '
                . 'pertenece a una fase posterior, inclúyela igual con "fase":"Fase X". Responde EXCLUSIVAMENTE un '
                . 'array JSON (sin markdown) de objetos con esta forma EXACTA: '
                . '{"pregunta":"...","requiere_irving":false,"fase":null,"opciones":['
                . '{"texto":"Opción 1: <qué> — Pro: <x>. Contra: <y>","recomendada":true,"confianza":"alta","reversible":true}, …]}.' . "\n\n"
                . "CÓMO LLENAR LOS CAMPOS (importante — un AUTOPILOT los lee y puede EJECUTAR la opción recomendada sin preguntarle a Irving):\n"
                . "- \"recomendada\": true en A LO MÁS UNA opción por pregunta, la que recomiendas. Si no hay una claramente preferible, ninguna. NO escribas '(RECOMENDADA)' dentro del texto.\n"
                . "- \"confianza\": \"alta\" | \"media\" | \"baja\" — qué tan seguro estás de que esa opción es la correcta SIN consultarle a Irving. \"alta\" es un COMPROMISO: úsala solo si te parecería bien que se ejecutara sola. Si hay supuestos sin verificar, contexto faltante o un trade-off real → \"media\" o \"baja\". ANTE LA DUDA: \"baja\".\n"
                . "- \"reversible\": true SOLO si aplicarla y arrepentirse se deshace fácil (cambio aditivo, detrás de flag, un revert limpio) SIN migración destructiva y SIN tocar dinero, permisos/roles, credenciales, datos de clientes ni producción. ANTE LA DUDA: false. Sé CONSERVADOR aquí.\n"
                . "- \"requiere_irving\" (por pregunta): true si la decisión es de negocio/estrategia/precio/política, si toca dinero, seguridad, permisos o producción, o si simplemente no puedes elegir con seguridad. Con true, la pregunta va a Irving aunque marques una recomendada.\n\n"
                . 'Perfil de Irving:' . "\n\n" . $this->perfilIrving(),
            'messages'   => [['role' => 'user', 'content' => $this->userPrompt($item, null)]],
        ], ['item' => $item->id]);
    }

    /**
     * Parsea el array JSON de preguntas: cada una
     * {id, pregunta, opciones[{texto,recomendada,confianza,reversible}], opcion_elegida:null, fase,
     * requiere_irving}. Máx 6 preguntas × 4 opciones.
     *
     * #507 sub-paso 1 — las opciones pasaron de string plano a OBJETO con datos estructurados (los
     * que lee el autopilot). Tolera las dos formas: si el modelo devuelve strings (o un brief viejo
     * se reprocesa), se normaliza igual, con `confianza`/`reversible` en null = SIN DATO → el
     * autopilot NO lo toma. Falla-segura por omisión.
     */
    private function parsePreguntas(string $text): array
    {
        if (! preg_match('/\[.*\]/s', $text, $m)) {
            return [];
        }
        $arr = json_decode($m[0], true);
        if (! is_array($arr)) {
            return [];
        }
        $out = [];
        foreach ($arr as $i => $p) {
            if (! is_array($p)) {
                continue;
            }
            $ops = [];
            $yaRecomendada = false;
            foreach ((array) ($p['opciones'] ?? []) as $o) {
                $t = trim((string) (is_array($o) ? ($o['texto'] ?? '') : $o));
                if ($t === '') {
                    continue;
                }
                // Una sola recomendada por pregunta: si el modelo marca varias, gana la primera y
                // las demás se degradan (el autopilot necesita UNA recomendación inequívoca).
                // Booleanos por lector ESTRICTO (RoadmapItem::boolEstricto): un "si"/"false" del
                // modelo NO se cuela como true — ante la ambigüedad, el dato NO habilita nada.
                $rec = (is_array($o) && RoadmapItem::boolEstricto($o, 'recomendada') === true)
                       || stripos($t, 'RECOMENDADA') !== false;
                if ($rec && $yaRecomendada) {
                    $rec = false;
                }
                $yaRecomendada = $yaRecomendada || $rec;

                $conf = is_array($o) ? strtolower(trim((string) ($o['confianza'] ?? ''))) : '';
                $ops[] = [
                    'texto'       => $t,
                    'recomendada' => $rec,
                    'confianza'   => in_array($conf, ['alta', 'media', 'baja'], true) ? $conf : null,
                    'reversible'  => is_array($o) ? RoadmapItem::boolEstricto($o, 'reversible') : null,
                ];
            }
            if (empty($ops)) {
                continue;
            }
            $out[] = [
                'id'             => 'q' . (count($out) + 1),
                'pregunta'       => trim((string) ($p['pregunta'] ?? '')),
                'opciones'       => array_slice($ops, 0, 4),
                'opcion_elegida' => null,
                'fase'           => ! empty($p['fase']) ? (string) $p['fase'] : null,
                'requiere_irving' => RoadmapItem::boolEstricto($p, 'requiere_irving') === true,
            ];
            if (count($out) >= 6) {
                break;
            }
        }

        return $out;
    }

    /**
     * #432 — escribe el brief completo (columna `preguntas`) SIN tocar opcion_elegida ni ejecutar.
     * Reescribe el brief entero; deja el item en requiere_irving (bandeja). Preserva respuestas ya
     * dadas a preguntas con el MISMO id (para no borrar lo que Irving ya contestó).
     */
    public function aplicarPreguntas(RoadmapItem $item, array $preguntas, string $actor = 'revisor:brief-completo', ?array $escalado = null): RoadmapItem
    {
        $previas = [];
        foreach ((array) $item->preguntas as $p) {
            if (! empty($p['id']) && ! empty($p['opcion_elegida'])) {
                $previas[$p['id']] = $p['opcion_elegida'];
            }
        }
        foreach ($preguntas as &$p) {
            if (isset($previas[$p['id']])) {
                $p['opcion_elegida'] = $previas[$p['id']];
            }
        }
        unset($p);

        $item->preguntas          = $preguntas;
        $item->estado_aprobacion  = 'requiere_irving';
        $item->revisado_at        = now();
        $item->aprobado_por       = $actor;
        // #1076 — el brief barato dudó y se pagó una segunda opinión: queda en el log del item.
        if ($escalado) {
            $item->log = self::conEscalado($item->log ?: [], $escalado, $actor);
        }
        $item->save();

        // #507 sub-paso 2 — AUTOPILOT: con el brief recién escrito, intenta decidir SOLO antes de
        // que el item se estacione en la bandeja. Best-effort y falla-segura: si no califica (o si
        // truena), el item se queda en `requiere_irving` exactamente como hasta ahora.
        app(AutopilotService::class)->intentar($item);

        return $item->fresh();
    }

    /**
     * #1076 — entrada `escalado_a_opus` del log del item: el modelo barato dudó y se pagó el caro.
     * Es la única forma de saber, item por item, cuánto se escaló y por qué.
     */
    private static function conEscalado(array $log, array $escalado, string $actor): array
    {
        $log[] = [
            'ts'        => now()->toIso8601String(),
            'por'       => $actor,
            'evento'    => 'escalado_a_opus',
            'pieza'     => $escalado['pieza'] ?? null,
            'de'        => $escalado['de'] ?? null,
            'a'         => $escalado['a'] ?? null,
            'motivo'    => $escalado['motivo'] ?? null,
            'resultado' => $escalado['resultado'] ?? null,
        ];

        return $log;
    }

    /** Extrae el array JSON de opciones del texto del modelo (tolera fences ```json). Máx 3, strings no vacíos. */
    private function parseOpciones(string $text): array
    {
        if (! preg_match('/\[.*\]/s', $text, $m)) {
            return [];
        }
        $arr = json_decode($m[0], true);
        if (! is_array($arr)) {
            return [];
        }
        $ops = [];
        foreach ($arr as $x) {
            if (is_string($x) && trim($x) !== '') {
                $ops[] = trim($x);
            }
        }

        return array_slice($ops, 0, 3);
    }

    /**
     * PASADA DE RIESGO (Opus): clasifica un candidato de seguridad/dinero y, si aplica, prepara un
     * FIX + BRIEF accionable para la bandeja de Irving. NO muta el item (el comando decide qué hacer
     * con la clasificación) — solo devuelve datos. FRONTERA DURA: seguridad/dinero/negocio/prod NO
     * se auto-ejecutan; van a Irving. Devuelve:
     *   { categoria: seguridad|dinero|negocio|prod|no_aplica, subcat, severidad: critica|alta|media|baja,
     *     titulo_corto, texto_brief (markdown), modelo, carril: auto|bandeja|null }
     *
     * `carril` (#9990060, wiring de #918): SOLO para categoria=seguridad, determinista (sin segunda
     * llamada a IA) vía `CarrilSeguridad::calcular()` sobre subcat+texto_brief. `null` para las demás
     * categorías — el comando decide su estado por su camino actual, sin tocarlo.
     */
    public function briefarSeguridad(RoadmapItem $item): array
    {
        $hard = IaSupervisor::modelo(IaSupervisor::SEGURIDAD);
        $sys = "Eres el AUDITOR DE RIESGO (Opus) del Circuito CC de MegaISP (ISP; Laravel 10/Vue; español; login por login_user; passwords base64 no bcrypt; permisos Spatie). Se te da un item del backlog. Clasifícalo por RIESGO y, si es de SEGURIDAD o DINERO real, prepara un FIX + BRIEF para que Irving lo apruebe rápido.\n"
            . "CATEGORÍAS:\n"
            . "- seguridad: vuln real de auth/permisos/roles (rol nuevo=todos los permisos, syncRoles destructivo, escalada de privilegio), IDOR/PII/LFPDPPP, auth bypass / endpoint sin gate / expuesto en PUBLIC_ROUTES, /register público sobre staff, account takeover, reset de contraseña sin OTP, contraseñas en texto plano, webhook forjable (sin HMAC/firma), credenciales/API keys expuestas o hardcodeadas.\n"
            . "- dinero: doble cobro / falta de idempotencia / doble submit, recobro de la misma factura, saldo incorrecto, add_by inexistente en pagos, conciliación que pierde dinero.\n"
            . "- negocio: decisión de estrategia/política/precios/paquetes o una migración con trade-off que SOLO Irving decide (p.ej. estrategia de migrar plano→bcrypt). Marca aquí lo ya rotulado [BLOCKED-NEGOCIO].\n"
            . "- prod: toca PRODUCCIÓN / despliegue / .env de prod / infra del servidor productivo. Marca aquí lo ya rotulado [PARKED-PROD]. NO se toca desde dev.\n"
            . "- no_aplica: NO es de seguridad ni dinero (feature, refactor, UI, reliability menor, falso positivo del filtro).\n"
            . "REGLAS: ante duda entre seguridad/dinero y no_aplica cuando HAY exposición real → elige el riesgo. Si es claramente feature/UI → no_aplica. El fix debe ser CONCRETO, aditivo/reversible, dev-primero, sin romper prod; nombra archivos/rutas si el item los da.\n"
            . "Responde EXCLUSIVAMENTE JSON (sin ```): {\"categoria\":\"seguridad|dinero|negocio|prod|no_aplica\",\"subcat\":\"etiqueta corta (p.ej. idor_pii, auth_bypass, roles_privilegio, passwords, webhook, secrets, idempotencia, doble_cobro)\",\"severidad\":\"critica|alta|media|baja\",\"titulo_corto\":\"5-9 palabras\",\"brief\":\"si seguridad/dinero: markdown con **Vulnerabilidad** (qué), **Impacto** (quién puede qué), **Fix** (pasos concretos aditivos/reversibles), **Riesgo del fix** (regresión a vigilar); si negocio: **Qué decide Irving** + **Opciones**; si prod: 1 frase de por qué está parkeado; si no_aplica: cadena vacía\"}\n\n"
            . "Perfil de decisiones de Irving:\n" . $this->perfilIrving();

        $modelo = $hard;
        $v = ['categoria' => 'no_aplica', 'subcat' => '', 'severidad' => 'media', 'titulo_corto' => '', 'texto_brief' => '', 'modelo' => $modelo];
        try {
            $r = IaSupervisor::llamar(IaSupervisor::SEGURIDAD, [
                'max_tokens' => (int) config('circuito.revisor.brief_tokens', 1100),
                'system' => $sys, 'messages' => [['role' => 'user', 'content' => $this->userPrompt($item, (string) $item->comentarios_claude)]],
            ], ['item' => $item->id]);
            $text = $r['texto'];
            $modelo = $r['modelo'];
            $v['modelo'] = $modelo;
            if (preg_match('/\{.*\}/s', $text, $m) && is_array($j = json_decode($m[0], true))) {
                $cat = in_array($j['categoria'] ?? '', ['seguridad', 'dinero', 'negocio', 'prod', 'no_aplica'], true) ? $j['categoria'] : 'no_aplica';
                $sev = in_array($j['severidad'] ?? '', ['critica', 'alta', 'media', 'baja'], true) ? $j['severidad'] : 'media';
                $v = [
                    'categoria'    => $cat,
                    'subcat'       => (string) ($j['subcat'] ?? ''),
                    'severidad'    => $sev,
                    'titulo_corto' => (string) ($j['titulo_corto'] ?? ''),
                    'texto_brief'  => (string) ($j['brief'] ?? ''),
                    'modelo'       => $modelo,
                ];
            }
        } catch (\Throwable $e) {
            $v['texto_brief'] = '(Auditor de riesgo no concluyente: ' . mb_strimwidth($e->getMessage(), 0, 140, '…') . ' → queda para Irving.)';
            $v['categoria'] = 'seguridad'; // falla-segura: ante fallo, trátalo como sensible (a Irving), no lo bajes
        }

        $v['carril'] = CarrilSeguridad::calcular($v, (array) config('circuito_hardening'));

        return $v;
    }

    /**
     * DES-TRABE (Opus) de un item de la bandeja (requiere_irving): re-clasifica y decide si el circuito
     * puede resolverlo SOLO. tecnico_seguro / falso-positivo → RE-APRUEBA (vuelve al pool). negocio/
     * dinero/seguridad/prod → queda en requiere_irving con TAG + BRIEF de Opus para Irving. Auditable.
     * FRONTERA DURA intacta: ante duda real en lo sensible → NO reejecutable.
     */
    public function destrabar(RoadmapItem $item): array
    {
        $hard = IaSupervisor::modelo(IaSupervisor::DESTRABE);
        $sys = "Eres el DES-TRABADOR (Opus) de la bandeja de Irving en el Circuito CC de MegaISP (ISP; Laravel/Vue; español). Este item quedó ESCALADO (requiere_irving). Re-evalúalo con criterio y decide su CATEGORÍA y si el circuito puede resolverlo SOLO:\n"
            . "- tecnico_seguro: bug / refactor local / código muerto / guard de null / ruta o enlace muerto / typo / texto/label / UI NO sensible; ADITIVO y reversible; O una escalación que fue FALSO POSITIVO (el revisor lo mandó por un término amplio de la denylist, no por riesgo real). INCLUYE explícitamente: registrar un permiso NUEVO para un endpoint NUEVO (convención del proyecto — no cambia permisos existentes ni escala privilegios), mencionar `login_user` como campo de identidad, o un token CSRF/sesión rutinario. Que el item diga 'permiso'/'login'/'token' NO lo hace sensible por sí mismo. **TAMBIÉN es tecnico_seguro lo GRANDE pero NO-sensible y ADITIVO**: arquitectura/mejoras del PROPIO circuito, auditorías y mapas READ-ONLY (de API/módulos/permisos — solo LEER y reportar, sin modificar), documentación, consolidaciones y refactors ADITIVOS/reversibles — AUNQUE SEAN GRANDES o 'épicas'. El TAMAÑO NO lo hace de Irving. → el circuito lo ejecuta solo (reejecutable=true).\n"
            . "- negocio: SOLO una DECISIÓN de negocio/producto/precios/paquetes/estrategia, o una elección de DISEÑO donde un humano DEBE escoger entre opciones con trade-off (no hay respuesta mecánica). Un item GRANDE, una 'épica', una auditoría o un refactor NO son negocio por su tamaño: si son aditivos y no tocan la frontera dura (dinero/seguridad/prod), son tecnico_seguro. 'qué quiere Irving' aplica solo cuando de verdad depende de su gusto/estrategia. → Irving decide (reejecutable=false; Opus NO inventa su criterio).\n"
            . "- dinero: toca dinero/cobros/pagos/facturación/saldos → Irving confirma (reejecutable=false).\n"
            . "- seguridad: CAMBIAR/otorgar permisos o roles EXISTENTES, escalada de privilegios, syncRoles destructivo, auth bypass / endpoint sin gate, IDOR/PII, credenciales/keys expuestas → Irving confirma (reejecutable=false). [NO cuenta el mero registrar-un-permiso-nuevo, que es tecnico_seguro.]\n"
            . "- prod: producción/despliegue/.env/pipeline de release → Irving confirma (reejecutable=false).\n"
            . "FRONTERA DURA: ante CUALQUIER duda real en dinero/seguridad/prod/negocio → reejecutable=false. Razona el porqué en 1-2 frases.\n"
            . "Responde EXCLUSIVAMENTE JSON (sin ```): {\"categoria\":\"tecnico_seguro|negocio|dinero|seguridad|prod\",\"reejecutable\":true|false,\"razon\":\"por qué, 1-2 frases\",\"brief\":\"si reejecutable=false: markdown corto — **Qué se decide** / **Opciones** (con pros-contras) / **Recomendación**; si reejecutable=true: cadena vacía\"}\n\n"
            . "Perfil de decisiones de Irving:\n" . $this->perfilIrving();

        $modelo = $hard;
        $v = ['categoria' => 'negocio', 'reejecutable' => false, 'razon' => '', 'brief' => ''];
        try {
            $r = IaSupervisor::llamar(IaSupervisor::DESTRABE, [
                'max_tokens' => (int) config('circuito.revisor.brief_tokens', 1100),
                'system' => $sys, 'messages' => [['role' => 'user', 'content' => $this->userPrompt($item, (string) $item->comentarios_claude)]],
            ], ['item' => $item->id]);
            $text = $r['texto'];
            $modelo = $r['modelo'];
            if (preg_match('/\{.*\}/s', $text, $m) && is_array($j = json_decode($m[0], true))) {
                $cat = in_array($j['categoria'] ?? '', ['tecnico_seguro', 'negocio', 'dinero', 'seguridad', 'prod'], true) ? $j['categoria'] : 'negocio';
                $v = ['categoria' => $cat, 'reejecutable' => (bool) ($j['reejecutable'] ?? false) && $cat === 'tecnico_seguro',
                    'razon' => (string) ($j['razon'] ?? ''), 'brief' => (string) ($j['brief'] ?? '')];
            }
        } catch (\Throwable $e) {
            $v['razon'] = 'Des-trabador no concluyente (' . mb_strimwidth($e->getMessage(), 0, 140, '…') . ') → queda para Irving.';
        }

        // ANTI-LOOP (no quemar Max): si el EJECUTOR ya corrió este item y NO ejecutó (lo escaló / no
        // pudo), NO lo re-aprobamos aunque Opus lo crea técnico. El ejecutor es la AUTORIDAD de
        // ejecutabilidad; re-aprobar reabre el ping-pong des-trabador↔ejecutor (p.ej. #170 dead
        // exports: Opus dice "removible", el ejecutor dice "no hay dónde aplicarlo" → loop infinito).
        // Se parquea para Irving con el conteo de rebotes; él re-aprueba a mano si quiere.
        if ($v['reejecutable'] && ($rebotes = $this->rebotesDelEjecutor($item)) > 0) {
            $v['reejecutable'] = false;
            $v['categoria']    = 'ejecutor_no_pudo';
            $v['razon']        = "ANTI-LOOP: el ejecutor ya corrió este item {$rebotes}× y NO lo ejecutó (lo re-escaló). No se re-aprueba, para no quemar Max en el ping-pong; necesita tu decisión o re-especificarlo para hacerlo accionable. " . trim($v['razon']);
        }

        // ENTREGA 1 — el des-trabador tampoco miraba tope de nivel, y corre cada 4 minutos: era el
        // actor con más superficie y menos control de todos. Ahora pasa por la política.
        if ($v['reejecutable']) {
            $porPolitica = app(TorreAutomationPolicy::class)->estadoInicial($item, 'destrabe');
            if ($porPolitica === 'requiere_irving') {
                $v['reejecutable'] = false;
                $v['categoria']    = $v['categoria'] ?? 'politica';
                // #979 — mismo defecto que en aplicarVeredicto(): el mensaje no distinguía
                // frontera dura real de simple techo de nivel del carril des-trabador.
                $det = app(JarvisService::class)->fronteraDuraDeItemDetalle($item);
                if ($retencion = $item->retenidoPorPersona()) {
                    $detalle = $retencion;
                } elseif ($det['categoria'] !== null) {
                    $detalle = "retenido por frontera dura «{$det['categoria_detectada']}», término «{$det['termino']}» — {$det['motivo']}";
                } else {
                    $techo = app(TorreAutomationPolicy::class)->nivelEfectivo('destrabe');
                    $detalle = "nivel del item «{$item->nivel_riesgo}» por encima del techo del carril des-trabador (" . ($techo ?? 'sin techo definido') . ')';
                }
                $v['razon'] = "La política de la Torre no autoriza este nivel al des-trabador ({$detalle}). " . trim((string) $v['razon']);
            }
        }

        if ($v['reejecutable']) {
            // Técnico/seguro (o falso positivo) → vuelve al POOL. Estado según la política.
            $item->estado_aprobacion = $porPolitica;
            $item->comentarios_claude = (string) $item->comentarios_claude
                . "\n\n--- DES-TRABE ({$modelo}) " . now()->toDateTimeString() . " → RE-APROBADO (tecnico_seguro) ---\nRazón: " . trim($v['razon']) . "\n";
            $item->aprobado_por = 'destrabe(opus)';

            // #841 — mismo fix que en aplicarVeredicto(): sin esta entrada en el log, un reap
            // posterior (worker que reclama el item y muere/timeoutea) no encuentra el rastro de
            // este re-triaje y `estadoAprobadoPrevio()` regresa el item a `requiere_irving` por
            // default, borrando el efecto del des-trabe y volviendo a escalarle a Irving lo que ya
            // había quedado resuelto como técnico/seguro. Caso real documentado: #795 → #820.
            $log = $item->log ?: [];
            $log[] = [
                'ts'        => now()->toIso8601String(),
                'por'       => 'destrabe(opus)',
                'decision'  => 'destrabe_reaprobado',
                'estado'    => $item->estado_aprobacion,
                'categoria' => $v['categoria'],
            ];
            $item->log = $log;
        } else {
            // Genuinamente de Irving → queda con TAG de categoría + brief para despacho en lote.
            $item->estado_aprobacion = 'requiere_irving';
            $item->comentarios_claude = (string) $item->comentarios_claude
                . "\n\n--- DES-TRABE ({$modelo}) " . now()->toDateTimeString() . " [CATEGORIA:" . $v['categoria'] . "] ---\nRazón: " . trim($v['razon']) . "\n"
                . (trim($v['brief']) !== '' ? "Brief:\n" . trim($v['brief']) . "\n" : '');
            $item->aprobado_por = 'destrabe(opus)';
        }
        $item->revisado_at = now();
        $item->save();

        // #1820 — dev-only y fuera de la frontera dura: opción recomendada en vez de bandeja de Irving.
        if (! $v['reejecutable']) {
            try {
                $rec = app(OpcionRecomendadaDevService::class)->intentar($item, $v['categoria']);
                if ($rec['aplicado']) {
                    $v['reejecutable'] = true;
                    $v['razon'] = trim($v['razon'] . ' | Destrabado por regla «opción recomendada» (dev-only).');
                }
            } catch (\Throwable $e) {
                Log::warning('destrabar: opción recomendada dev falló', ['item' => $item->id, 'e' => $e->getMessage()]);
            }
        }

        if (! $v['reejecutable']) {
            $this->encolarBriefAsincrono($item);
        }

        return ['categoria' => $v['categoria'], 'reejecutable' => $v['reejecutable'], 'razon' => trim($v['razon']), 'modelo' => $modelo];
    }

    /**
     * ANTI-LOOP — cuántas veces el EJECUTOR ya corrió este item y NO ejecutó (ejecuto=0). Si >0,
     * re-aprobarlo reabre el ping-pong des-trabador↔ejecutor. Matchea el id como elemento distinto
     * del arreglo JSON `items_tocados` (evita JSON_CONTAINS por filas legacy no-JSON, y no confunde
     * 170 con 17/1700). Falla-abierta: ante error, 0 (no bloquea).
     */
    private function rebotesDelEjecutor(RoadmapItem $item): int
    {
        $id = (int) $item->id;
        try {
            // items_tocados es JSON (`[249, 170]`). JSON_CONTAINS con el id como literal JSON numérico
            // (string '170') matchea el elemento exacto — no confunde 170 con 17/1700. whereNotNull
            // evita el error "Invalid data type" de filas legacy sin items.
            return (int) \App\Modules\Addons\Roadmap\Models\CircuitoEjecucion::query()
                ->where('ejecuto', false)
                ->whereNotNull('items_tocados')
                ->whereRaw('JSON_CONTAINS(items_tocados, ?)', [(string) $id])
                ->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function userPrompt(RoadmapItem $item, ?string $decisorCtx): string
    {
        $prompt = mb_strimwidth((string) $item->prompt, 0, 1800, '…');
        $ctx    = $decisorCtx !== null && trim($decisorCtx) !== ''
            ? mb_strimwidth(trim($decisorCtx), 0, 1200, '…')
            : '(no se proporcionó contexto del decisor; evalúa el item en sí)';

        return "ITEM #{$item->id} (nivel B) — módulo: " . ($item->modulo ?: '(sin módulo)') . "\n"
            . 'Título: ' . $item->title . "\n\n"
            . "Descripción / plan:\n" . $prompt . "\n\n"
            . "Contexto del decisor (su justificación técnica):\n" . $ctx . "\n\n"
            . '¿El circuito puede EJECUTAR esto solo (autoriza) o debe ir a Irving (escala)? Responde solo el JSON.';
    }
}
