<?php

namespace App\Modules\Addons\Roadmap\Services;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\TorreAutomationPolicy;
use Illuminate\Support\Facades\Log;

/**
 * TORRE V2 — JARVIS, la autoridad intermedia que faltaba.
 *
 * ANTES: la única salida de una terminal que dudaba era `estado_aprobacion = requiere_irving`. No
 * existía nadie entre las seis terminales e Irving, así que cualquier titubeo —incluso sobre algo
 * rutinario y reversible— despertaba al humano y el item se quedaba parado esperando confirmación
 * en vez de avanzar sobre la opción recomendada.
 *
 * AHORA: la terminal le pregunta a Jarvis y Jarvis responde EN EL ACTO con la política fija
 * (`config/circuito.jarvis`). Solo lo irreversible de alto impacto —prod, borrar datos, gastar
 * dinero, credenciales/seguridad— y el spec contradictorio llegan a Irving.
 *
 * DETERMINISTA A PROPÓSITO: la resolución es coincidencia de términos, sin llamada a IA. Así la
 * terminal no se bloquea esperando un turno del loop, la respuesta es reproducible y auditable, y
 * la política se cambia editando config en vez de re-prompteando a un modelo.
 *
 * QUÉ **NO** ES: Jarvis no reparte trabajo por su cuenta. El reparto (slots, módulo-disjunto,
 * reclamo atómico, lease) ya lo hace `circuito:scheduler`, que es el único despachador desde #432
 * B1; duplicarlo aquí sería crear una segunda verdad sobre quién trabaja qué. Jarvis es el JUICIO
 * que le faltaba a esa maquinaria: resuelve dudas, estima esfuerzo y verifica el cierre.
 */
class JarvisService
{
    public const NOMBRE = 'jarvis';

    public function __construct(
        private RoadmapReportService $reportes,
        private RoadmapCircuitoService $circuito,
    ) {
    }

    // =================================================================
    // 1. RESOLUCIÓN DE CONSULTAS (el corazón)
    // =================================================================

    /**
     * Resuelve una duda de una terminal. Devuelve:
     *   ['decision' => 'procede'|'escalado', 'respuesta' => string, 'motivo' => string,
     *    'categoria' => string|null]
     *
     * @param  array  $opciones  [{texto, recomendada?, confianza?, reversible?}] — mismo contrato
     *                           de brief que ya usa el autopilot.
     */
    public function resolverConsulta(RoadmapItem $item, string $pregunta, array $opciones, string $sid, string $revertir = ''): array
    {
        $pregunta = trim($pregunta);

        // Se sella la consulta ANTES de decidir: si algo truena a media resolución, queda el rastro
        // de que la terminal preguntó (y el loop la puede retomar) en vez de perderse.
        $item->forceFill([
            'consulta_supervisor'     => $pregunta,
            'consulta_supervisor_sid' => mb_substr($sid, 0, 16),
            'consulta_supervisor_at'  => now(),
            'consulta_opciones'       => $opciones ?: null,
        ])->save();

        $this->reportes->append($item, $sid, 'consulta', mb_substr($pregunta, 0, 500), null, [
            'opciones' => $opciones,
        ]);

        $veredicto = $this->evaluar($item, $pregunta, $opciones);

        if ($veredicto['decision'] === 'escalado') {
            $this->escalar($item, $veredicto, $sid);
        } else {
            $this->responder($item, $veredicto, $sid);

            if (config('circuito.jarvis.respuesta_omision', true) && isset($veredicto['elegida'])) {
                $this->reportes->append(
                    $item,
                    $sid,
                    'decision',
                    mb_substr('Por ratificar: ' . ($veredicto['elegida']['texto'] ?? ''), 0, 500),
                    $this->notaDecision($pregunta, $opciones, $veredicto['elegida'], $revertir)
                );
            }
        }

        Log::channel('roadmap_externo')->info('jarvis-consulta', [
            'item' => $item->id, 'sid' => $sid, 'decision' => $veredicto['decision'],
            'categoria' => $veredicto['categoria'],
        ]);

        return $veredicto;
    }

    /**
     * LA POLÍTICA. Pura (no escribe nada) para poder auditarla en seco.
     *
     * Orden de evaluación, del corte más duro al más permisivo:
     *   1. ¿Cae en el conjunto de escalamiento? → Irving.
     *   2. ¿La terminal declara el spec contradictorio/imposible? → Irving.
     *   3. ¿Hay opción recomendada? → esa, y sigue.
     *   4. Sin recomendada: la primera reversible → esa, y sigue.
     *   5. Ninguna reversible (o sin opciones) → Irving (la irreversibilidad es la señal).
     */
    public function evaluar(RoadmapItem $item, string $pregunta, array $opciones): array
    {
        // (1) Frontera dura. Se mira la pregunta MÁS el contexto del item: un item titulado
        // "cobros" cuya pregunta suena inocente sigue siendo territorio de dinero.
        $heno = mb_strtolower($pregunta . ' ' . $item->title . ' ' . (string) $item->modulo);
        foreach ((array) config('circuito.jarvis.escalamiento', []) as $categoria => $terminos) {
            foreach ((array) $terminos as $t) {
                if ($t !== '' && str_contains($heno, mb_strtolower($t))) {
                    return [
                        'decision'  => 'escalado',
                        'categoria' => $categoria,
                        'motivo'    => "Cae en la frontera dura «{$categoria}» (término detectado: «{$t}»): "
                            . 'irreversible y de alto impacto, es decisión de Irving.',
                        'respuesta' => 'DETENTE. Esto sale del alcance que Jarvis puede autorizar. '
                            . 'El item queda en la bandeja de Irving con tu pregunta registrada. '
                            . 'No lo ejecutes ni lo dejes a medias: libera el área y termina.',
                    ];
                }
            }
        }

        $omision = (bool) config('circuito.jarvis.respuesta_omision', true);

        // (1-bis) #3135 — excepciones propias de la consulta.
        if ($omision) {
            $texto = mb_strtolower($pregunta . ' ' . implode(' ', array_column($opciones, 'texto')));
            foreach ((array) config('circuito.jarvis.consulta_excepciones', []) as $categoria => $terminos) {
                foreach ((array) $terminos as $t) {
                    if ($t !== '' && str_contains($texto, mb_strtolower($t))) {
                        return [
                            'decision'  => 'escalado',
                            'categoria' => $categoria,
                            'motivo'    => "Excepción «{$categoria}» (término detectado: «{$t}»): no se decide por omisión.",
                            'respuesta' => 'DETENTE. Queda en la bandeja de Irving con tu pregunta registrada.',
                        ];
                    }
                }
            }
        }

        // (2) Spec contradictorio: lo declara la terminal, no se adivina.
        if ($this->declaraContradiccion($pregunta)) {
            return [
                'decision'  => 'escalado',
                'categoria' => 'spec_contradictorio',
                'motivo'    => 'La terminal reporta que el spec del item se contradice a un grado que impide avanzar.',
                'respuesta' => 'DETENTE. El spec necesita que Irving lo desempate. Queda en su bandeja '
                    . 'con tu pregunta y las opciones que planteaste.',
            ];
        }

        // (3) Opción recomendada: el caso normal y el que más veces se va a dar.
        // Con respuesta por omisión (#3135) además tiene que declararse reversible.
        foreach ($opciones as $o) {
            if (is_array($o) && RoadmapItem::boolEstricto($o, 'recomendada') === true
                && (! $omision || RoadmapItem::boolEstricto($o, 'reversible') === true)) {
                return [
                    'decision'  => 'procede',
                    'categoria' => null,
                    'motivo'    => 'Opción recomendada por la propia terminal; fuera del conjunto de escalamiento.',
                    'respuesta' => 'PROCEDE con la opción recomendada: ' . trim((string) ($o['texto'] ?? '')),
                    'elegida'   => $o,
                ];
            }
        }

        // (4) Sin recomendada → la primera reversible.
        if (config('circuito.jarvis.exige_reversible_sin_recomendada', true)) {
            foreach ($opciones as $o) {
                if (is_array($o) && RoadmapItem::boolEstricto($o, 'reversible') === true) {
                    return [
                        'decision'  => 'procede',
                        'categoria' => null,
                        'motivo'    => 'No hay una recomendada que se pueda tomar; se toma la primera '
                            . 'declarada reversible, que es la que se puede deshacer si sale mal.',
                        'respuesta' => 'PROCEDE con la opción reversible: ' . trim((string) ($o['texto'] ?? '')),
                        'elegida'   => $o,
                    ];
                }
            }
        } elseif ($opciones) {
            return [
                'decision'  => 'procede',
                'categoria' => null,
                'motivo'    => 'Sin recomendada y sin exigencia de reversibilidad: se toma la primera opción.',
                'respuesta' => 'PROCEDE con: ' . trim((string) ($opciones[0]['texto'] ?? '')),
            ];
        }

        // (5) Ni recomendada ni reversible: la ausencia del dato ES la señal de riesgo.
        return [
            'decision'  => 'escalado',
            'categoria' => 'sin_opcion_segura',
            'motivo'    => $opciones
                ? 'Ninguna de las opciones planteadas se declara reversible: no hay camino que Jarvis pueda deshacer si sale mal.'
                : 'La consulta llegó sin opciones que evaluar.',
            'respuesta' => 'DETENTE. Plantea al menos una opción reversible, o queda para Irving. '
                . 'El item ya está en su bandeja con tu pregunta.',
        ];
    }

    /** #3135 — nota de decisión para ratificar después: duda, opciones, elegida y cómo revertir. */
    public function notaDecision(string $pregunta, array $opciones, array $elegida, string $revertir = ''): string
    {
        $lista = implode("\n", array_map(fn ($o) => '- ' . ($o['texto'] ?? ''), $opciones));
        $porQue = RoadmapItem::boolEstricto($elegida, 'reversible') === true
            ? 'La terminal la declaró reversible y la duda no cae en ninguna excepción.'
            : 'No se declaró reversible: revisar.';

        return "Duda: {$pregunta}\nOpciones:\n{$lista}\nElegida: " . ($elegida['texto'] ?? '')
            . "\nPor qué es reversible: {$porQue}\nCómo revertir: "
            . (trim($revertir) !== '' ? trim($revertir) : 'revertir los commits de la rama del item.');
    }

    /** ¿La terminal está declarando que el spec se contradice? Se busca la declaración explícita. */
    private function declaraContradiccion(string $pregunta): bool
    {
        $p = mb_strtolower($pregunta);
        foreach (['spec contradictorio', 'se contradice', 'contradicción en el spec',
            'contradiccion en el spec', 'el item se contradice', 'requisitos incompatibles'] as $marca) {
            if (str_contains($p, $marca)) {
                return true;
            }
        }

        return false;
    }

    /** Jarvis resuelve: registra la respuesta y el item sigue su curso con la terminal. */
    private function responder(RoadmapItem $item, array $veredicto, string $sid): void
    {
        $item->forceFill([
            'consulta_respuesta'    => $veredicto['respuesta'],
            'consulta_resuelta_at'  => now(),
            'consulta_resuelta_por' => self::NOMBRE,
        ])->save();

        $this->reportes->append(
            $item,
            self::NOMBRE,
            'respuesta',
            mb_substr($veredicto['respuesta'], 0, 500),
            $veredicto['motivo'],
            ['decision' => 'procede', 'para_terminal' => $sid]
        );
    }

    /**
     * Escala a Irving. La consulta se marca resuelta (por Irving, no por Jarvis) para que el loop
     * no la reprocese, pero el item SÍ sale del lazo automático hacia su bandeja.
     */
    private function escalar(RoadmapItem $item, array $veredicto, string $sid): void
    {
        $item->forceFill([
            'consulta_respuesta'    => $veredicto['respuesta'],
            'consulta_resuelta_at'  => now(),
            'consulta_resuelta_por' => 'escalado-a-irving',
            'estado_aprobacion'     => 'requiere_irving',
            'worker_sid'            => null,
        ])->save();

        $this->reportes->append(
            $item,
            self::NOMBRE,
            'escalacion',
            'Escalado a Irving: ' . ($veredicto['categoria'] ?? 'sin categoría'),
            $veredicto['motivo'],
            ['decision' => 'escalado', 'categoria' => $veredicto['categoria'], 'desde_terminal' => $sid]
        );
    }

    // =================================================================
    // 1-bis. CARRIL MECÁNICO (#566) — aprobar lo que no tiene nada que decidir
    // =================================================================

    /**
     * ¿Este item es MECÁNICO + REVERSIBLE + no-prod, es decir, trabajo sin decisión pendiente?
     *
     * El autopilot exige un brief con `confianza`/`reversible` explícitos, así que un item obvio
     * pero sin brief se queda en la bandeja pidiéndole a Irving que "decida" algo que ya está
     * decidido por el enunciado (cerrar un hueco ruteado, borrar andamiaje muerto, registrar una
     * ruta que da 404). Eso es peaje puro y es lo que seca la cola.
     *
     * PURA: no escribe nada, para poder auditarla en seco.
     * Devuelve ['mecanico' => bool, 'motivo' => string, 'senal' => ?string].
     */
    public function clasificarMecanico(RoadmapItem $item): array
    {
        $no = fn (string $m) => ['mecanico' => false, 'motivo' => $m, 'senal' => null];

        if (! config('circuito.jarvis.mecanico.enabled', true)) {
            return $no('El carril mecánico está apagado (circuito.jarvis.mecanico.enabled).');
        }
        if (! config('circuito.jarvis.enabled', true) || $this->circuito->isPaused()) {
            return $no('Circuito en pausa o Jarvis apagado: no se aprueba nada.');
        }

        // #2155 — lo que retuvo una persona (o está fuera del pool) no lo aprueba ningún carril.
        if ($motivo = $item->retenidoPorPersona()) {
            return $no($motivo);
        }
        if ($item->excluir_pool_automatico) {
            return $no('Item fuera del pool automático: aprobarlo no le toca a este carril.');
        }

        // Un C es una decisión de diseño; un item sin nivel no está triado.
        $nivel = (string) $item->nivel_riesgo;
        $orden = ['A' => 1, 'B' => 2, 'C' => 3];
        $tope  = strtoupper((string) config('circuito.jarvis.mecanico.max_nivel', 'B'));
        if (! isset($orden[$nivel])) {
            return $no('Sin nivel de riesgo: sin triar no entra al carril mecánico.');
        }
        if ($orden[$nivel] > ($orden[$tope] ?? 2)) {
            return $no("Nivel {$nivel} por encima del tope mecánico ({$tope}): es decisión de diseño.");
        }

        $heno = mb_strtolower(preg_replace('/\s+/', ' ',
            (string) $item->title . ' ' . (string) $item->description . ' ' . (string) $item->prompt));

        // (1) Frontera dura: prod / borrar datos / dinero / credenciales. Se reusa EXACTAMENTE el
        // mismo conjunto que gobierna las consultas de las terminales — una sola definición de
        // "esto no lo decide la máquina", no dos que puedan divergir.
        foreach ((array) config('circuito.jarvis.escalamiento', []) as $categoria => $terminos) {
            foreach ((array) $terminos as $t) {
                if ($t !== '' && str_contains($heno, mb_strtolower($t))) {
                    return $no("Cae en la frontera dura «{$categoria}» («{$t}»): irreversible o de alto impacto.");
                }
            }
        }

        // (2) Negocio/producto: qué DEBE hacer una feature no lo decide una máquina.
        foreach ((array) config('circuito.jarvis.mecanico.negocio', []) as $t) {
            if ($t !== '' && $this->apareceComoPalabra($heno, mb_strtolower($t))) {
                return $no("Menciona «{$t}»: es decisión de negocio/producto, no trabajo mecánico.");
            }
        }

        // (3) Señal mecánica explícita. ALLOWLIST: sin señal conocida, se queda con Irving.
        foreach ((array) config('circuito.jarvis.mecanico.senales', []) as $t) {
            if ($t !== '' && $this->apareceComoPalabra($heno, mb_strtolower($t))) {
                return [
                    'mecanico' => true,
                    'senal'    => $t,
                    'motivo'   => "Trabajo mecánico y reversible (señal «{$t}»), nivel {$nivel}, "
                        . 'fuera de la frontera dura y sin componente de negocio.',
                ];
            }
        }

        return $no('No coincide con ninguna señal mecánica conocida: ante la duda, se queda con Irving.');
    }

    /**
     * FOOTPRINT de un texto (título + descripción) según el mapa determinista de
     * `config/circuito.clasificador`. Devuelve el módulo o null si nada matchea.
     *
     * Vive aquí y no en el comando porque tiene DOS consumidores: el barrido
     * `circuito:clasificar-modulo` y el alta desde la Torre, que necesita darle footprint al item
     * en el momento de crearlo (un item nuevo sin módulo nace bloqueando a las 6 terminales).
     *
     * Palabra completa, no substring — ver `apareceComoPalabra`.
     */
    public function clasificarModulo(string $texto): ?string
    {
        $heno = mb_strtolower(preg_replace('/\s+/', ' ', $texto));

        foreach ((array) config('circuito.clasificador.reglas', []) as $modulo => $terminos) {
            foreach ((array) $terminos as $t) {
                if ($t !== '' && $this->apareceComoPalabra($heno, mb_strtolower($t))) {
                    return $modulo;
                }
            }
        }

        return null;
    }

    /**
     * ¿El texto de un item declara algo de la frontera dura (prod / borrar datos / dinero /
     * credenciales)? Devuelve la categoría o null.
     *
     * Lo usa el alta desde la Torre: un item que Irving crea corre solo por default, pero si
     * declara algo irreversible se para para que él lo confirme a propósito.
     */
    public function categoriaFronteraDura(string $texto): ?string
    {
        // 2026-08-20 — ESTA es la puerta de NACIMIENTO: `RoadmapController::store` la consulta para
        // decidir si un item que Irving escribe nace `aprobado_irving` («crear = ejecutar», #566) o
        // se queda esperando. Usaba substring CRUDO sobre el texto completo, y por eso los items
        // #874-#877 NO nacieron autorizados: su propio bloque de guardrails —que promete no tocar
        // producción— contenía la palabra «producción».
        //
        // El texto que existe para PROTEGER no puede ser el que niega la autorización. Se comparte
        // ahora la definición única de `DetectorTerminos`: se quitan las líneas de proceso, se ancla
        // a palabra y se respetan las negaciones. El colapso de espacios se hace DESPUÉS de limpiar,
        // porque limpiar trabaja por líneas y necesita los saltos.
        return $this->fronteraDuraDetalle($texto)['categoria'];
    }

    /**
     * Lo mismo que `categoriaFronteraDura()`, pero devolviendo TAMBIÉN el término que disparó.
     *
     * POR QUÉ EXISTE (2026-08-27). El término se calculaba aquí dentro y se TIRABA: el bucle lo
     * tenía en la mano y devolvía sólo la categoría. Río abajo, la VÁLVULA DE CONTEXTO —que puede
     * APAGAR esta frontera— recibía esa categoría y su prompt se la presentaba al modelo como
     * «TÉRMINO QUE DISPARÓ», etiqueta que era falsa.
     *
     * Medido en #191: el término real era «contratar» (categoría `dinero`), pero al modelo se le
     * preguntó si el item «toca dinero» — palabra que NI SIQUIERA APARECE en el texto del item.
     * Con esa pregunta, «mención» es la respuesta estructuralmente esperable: el modelo no se
     * equivocaba de criterio, contestaba sobre otra cosa. El item quedó exento del único control
     * determinista del sistema llevando dentro CURP, RFC, NSS y sueldos.
     *
     * `categoriaFronteraDura()` queda delegando aquí, así que sus llamadores no cambian.
     *
     * @return array{categoria:?string, termino:?string}
     */
    public function fronteraDuraDetalle(string $texto): array
    {
        // 2026-08-27 (#648) — la LISTA dejó de vivir sólo en `config/circuito.php` y pasó a
        // `circuito_fronteras` + `circuito_frontera_terminos`, gobernables desde la pestaña
        // «Configuración» de la Torre. `FronterasService` es el acceso único y **cae a la config
        // exactamente como antes** si la tabla no existe o está vacía: estrenar un panel no puede
        // ser el motivo de que la frontera dura deje de existir.
        //
        // La detección NO cambió: sigue siendo `DetectorTerminos` (anclado a palabra, sin líneas de
        // proceso, con ventana de negación), determinista y sin modelo.
        return app(FronterasService::class)->detectar($texto);
    }

    /**
     * FRONTERA DURA DE UN ITEM — igual que `categoriaFronteraDura()` sobre su texto, pero honrando
     * el veredicto que la VÁLVULA DE NACIMIENTO ya dejó guardado.
     *
     * Existe porque el keyword decide en un momento (el alta) y los guards que lo consumen corren
     * después, en otro proceso y sin el texto delante. Si cada uno re-evaluara el texto crudo, un
     * item ya despejado volvería a quedar vetado en el siguiente guard — que es exactamente lo que
     * pasaba: `TorreAutomationPolicy::estadoInicial()` lo forzaba a `requiere_irving` «por delante
     * de todo» aunque el triaje ya lo hubiera leído como B.
     *
     * `mencion` (la válvula lo despejó) → null: no hay frontera que aplicar.
     * `accion` o NULL (no evaluada / no se pudo preguntar) → manda el keyword, como siempre.
     */
    public function fronteraDuraDeItem(RoadmapItem $item): ?string
    {
        return $this->fronteraDuraDeItemDetalle($item)['categoria'];
    }

    /**
     * LO MISMO, con todo lo que hace falta para explicarlo en pantalla y en la bitácora.
     *
     * Devuelve la categoría EFECTIVA (la que retiene el item, o `null` si nada lo retiene) junto a
     * la categoría DETECTADA, el término exacto, el efecto vigente y por qué el resultado es ése.
     * Los dos campos son distintos a propósito: un item puede disparar `dinero` y aun así no quedar
     * retenido —porque la categoría está en modo `avisar`, o porque la válvula lo ablandó— y esa
     * diferencia es justo lo que antes no se veía por ningún lado.
     *
     * ── EL MODO DE LA VÁLVULA (#648, decisión de Irving) ────────────────────────────────────────
     *
     * Hasta hoy un veredicto `mencion` hacía DESAPARECER la frontera para ese item, y para siempre
     * (el sello queda en la fila). O sea: el único control verificado del circuito tenía un
     * interruptor de apagado, y el interruptor lo accionaba un modelo.
     *
     *   · `ablandar` (por defecto ahora): `mencion` baja la frontera a «requiere Irving», NUNCA a
     *     «pasa». El modelo puede decir «sólo lo menciona» y el efecto es que Irving LO VE.
     *   · `apagar`: el comportamiento anterior, conservado y seleccionable.
     *
     * @return array{categoria:?string, categoria_detectada:?string, termino:?string, efecto:?string, ablandada:bool, motivo:string}
     */
    public function fronteraDuraDeItemDetalle(RoadmapItem $item): array
    {
        $det = $this->fronteraDuraDetalle(
            (string) $item->title . ' ' . (string) $item->description . ' ' . (string) $item->prompt
        );

        $vacio = [
            'categoria' => null, 'categoria_detectada' => null, 'termino' => null,
            'efecto' => null, 'ablandada' => false, 'motivo' => 'No dispara ninguna frontera activa.',
        ];

        if ($det['categoria'] === null) {
            return $vacio;
        }

        $base = [
            'categoria_detectada' => $det['categoria'],
            'termino'             => $det['termino'],
            'efecto'              => $det['efecto'],
            'ablandada'           => false,
        ];

        // #1413 — ORDEN DIRECTA DE IRVING (campo verificable, no texto): levanta solo las categorías
        // de OrdenDirectaIrving::CATEGORIAS_LEVANTADAS. Producción/borrar datos/dinero siguen frenando.
        if (OrdenDirectaIrving::vigente($item)
            && in_array($det['categoria'], OrdenDirectaIrving::CATEGORIAS_LEVANTADAS, true)) {
            return array_merge($base, [
                'categoria' => null,
                'motivo'    => "Dispara «{$det['termino']}» ({$det['categoria']}), pero el item lleva orden directa de Irving ({$item->orden_directa_por}, {$item->orden_directa_irving_at}).",
            ]);
        }

        // EFECTO `avisar`: la categoría dispara y se registra, pero no retiene a nadie. Es la
        // posición más suave de la perilla y por eso se nombra explícitamente en el motivo — un
        // item que pasa sin freno tiene que decir por qué pasó.
        if ($det['efecto'] === 'avisar') {
            return array_merge($base, [
                'categoria' => null,
                'motivo'    => "Dispara «{$det['termino']}» ({$det['categoria']}), pero esa categoría está en modo «sólo avisar»: no retiene.",
            ]);
        }

        if ($item->frontera_valvula === 'mencion') {
            // FALLA-SEGURA: si no se puede leer la configuración (tabla ausente, base caída), se
            // asume `ablandar`, que es el modo que RETIENE. Un fallo al leer una perilla no puede
            // ser la vía por la que una frontera dura se abre sola — es la misma regla que hace que
            // la válvula caiga del lado del keyword cuando el modelo no contesta.
            try {
                $modo = app(TorreConfigService::class)->get()->valvulaModo();
            } catch (\Throwable) {
                $modo = 'ablandar';
            }

            if ($modo === 'apagar') {
                return array_merge($base, [
                    'categoria' => null,
                    'ablandada' => true,
                    'motivo'    => "La válvula lo selló como MENCIÓN y su modo es «apagar»: la frontera «{$det['categoria']}» no se evalúa para este item.",
                ]);
            }

            // #9990210 — ABLANDAMIENTO POR CATEGORÍA (decisión de Irving, 2026-09-04).
            //
            // Hasta aquí, «ablandar» no ablandaba nada: una mención conservaba la categoría y
            // retenía igual que un hit, así que la válvula gastaba una llamada de IA por un
            // veredicto que no movía ninguna decisión. Ahora una MENCIÓN deja de retener, SALVO
            // en las categorías de `circuito.mencion_retiene_categorias` (por defecto `dinero` y
            // `credenciales`), donde se conserva el comportamiento anterior.
            //
            // FALLA-SEGURA, igual que el modo: si la config no se puede leer o viene vacía por un
            // error, se retiene. Un fallo al leer una perilla nunca puede ser la vía por la que
            // una frontera dura se abra sola.
            // La decisión vive en `Support\MencionFrontera` (pura, sin Laravel) para que su candado
            // de regresión pueda correr sin bootear la app ni tocar la base.
            //
            // #9990256 — la lista ya no se lee directo de `config/circuito.php`: se resuelve por
            // `TorreConfig::mencionRetieneCategorias()` (misma fila que la válvula, arriba), que
            // cae al default de config cuando la columna es NULL — Torre → Configuración manda
            // sólo cuando Irving mueve la perilla en pantalla.
            try {
                $retienen = app(TorreConfigService::class)->get()->mencionRetieneCategorias();
            } catch (\Throwable) {
                $retienen = null;   // ni tabla ni config legibles → MencionFrontera::retiene() usa su default, que RETIENE
            }

            if (! \App\Modules\Addons\Roadmap\Support\MencionFrontera::retiene($det['categoria'], $retienen)) {
                $listaMostrada = $retienen ?? \App\Modules\Addons\Roadmap\Support\MencionFrontera::RETIENEN_POR_DEFECTO;

                return array_merge($base, [
                    'categoria' => null,
                    'ablandada' => true,
                    'motivo'    => "La válvula lo selló como MENCIÓN y «{$det['categoria']}» no está entre las "
                                 . 'categorías que retienen una mención (' . implode(', ', $listaMostrada) . '): '
                                 . 'el item sigue su curso. Una ACCIÓN real sobre esa frontera sí lo retendría.',
                ]);
            }

            return array_merge($base, [
                'categoria' => $det['categoria'],
                'ablandada' => true,
                'motivo'    => "La válvula lo selló como MENCIÓN, pero «{$det['categoria']}» retiene aunque sea "
                             . 'mención (decisión de Irving, #9990210): se ablandó a «requiere Irving» — nunca a «pasa».',
            ]);
        }

        return array_merge($base, [
            'categoria' => $det['categoria'],
            'motivo'    => "Dispara «{$det['termino']}» ({$det['categoria']}), efecto «{$det['efecto']}».",
        ]);
    }

    /**
     * #978 — Defecto 2 de #902 (FASE 4a). Antes los dos carriles («ya decidido» y mecánico) usaban
     * el MISMO mensaje fijo cuando `TorreAutomationPolicy::estadoInicial()` devolvía
     * `requiere_irving`, sin decir si la retención fue por una FRONTERA DURA real (dinero/seguridad/
     * permisos/producción) o simplemente porque el `nivel_riesgo` del item excede el techo
     * configurado de ese carril — dos causas muy distintas que en la bandeja de Irving se veían
     * idénticas. Decisión de Irving (opción 1 del brief, `circuito:reportar --tipo=decision`):
     * prefijo `[FRONTERA DURA]` / `[TECHO NIVEL X]` + razón corta, sin tocar veredicto ni política.
     */
    private function mensajeTechoOFrontera(RoadmapItem $item, string $actor, string $etiquetaCarril): string
    {
        if ($motivo = $item->retenidoPorPersona()) {
            return "[RETENIDO POR PERSONA] {$motivo}";
        }

        if ($item->agotoVueltasVacias()) {
            return "[VUELTAS VACÍAS] Salió vacío {$item->vueltas_vacias} veces sin que nadie lo volviera a aprobar: "
                . "lo vuelve a meter Irving, no el carril «{$etiquetaCarril}».";
        }

        $det = $this->fronteraDuraDeItemDetalle($item);

        if ($det['categoria'] !== null) {
            return "[FRONTERA DURA] La política de la Torre no autoriza este nivel por el carril «{$etiquetaCarril}»: "
                . "retenido por frontera dura «{$det['categoria_detectada']}», término «{$det['termino']}» — {$det['motivo']}";
        }

        $techo = app(TorreAutomationPolicy::class)->nivelEfectivo($actor) ?? 'manual';

        return "[TECHO NIVEL {$item->nivel_riesgo}] La política de la Torre no autoriza este nivel por el carril «{$etiquetaCarril}»: "
            . "el item es {$item->nivel_riesgo}, el techo del carril es {$techo}.";
    }

    /**
     * #566 E2 — LA DECISIÓN YA ESTÁ TOMADA, el item sólo no avanzó.
     *
     * El autopilot audita 25 items de la bandeja y 11 salen con «no quedan preguntas sin responder
     * que el autopilot deba decidir» → y aun así se quedan ahí. Es el mismo error de fondo que el
     * bucle del merge: se trata «no hay nada que decidir» como «no aprobar», cuando significa lo
     * contrario — el brief está contestado, no falta nadie. Ése es el síntoma que #29 describía
     * como «se re-aprueba solo con las mismas respuestas q1-q6 cada día».
     *
     * Aquí se cierra: si todas las preguntas están contestadas y ninguna pendiente es de Irving,
     * el item pasa a la cola. Aplica hasta nivel C porque la decisión de C ya la tomó quien
     * respondió el brief; Jarvis no está decidiendo por él, está dejando de retenerlo.
     */
    public function aprobarYaDecidido(RoadmapItem $item): array
    {
        $v = $this->evaluarYaDecidido($item);
        if (! $v['aprobado']) {
            return $v;
        }

        $estado = $v['estado'];

        $log = $item->log ?: [];
        $log[] = [
            'ts' => now()->toIso8601String(), 'por' => self::APROBADOR_YA_DECIDIDO,
            'decidido_por' => self::APROBADOR_YA_DECIDIDO, 'decision' => 'aprobar',
            'estado' => $estado, 'nivel' => $item->nivel_riesgo,
            'motivo' => 'Brief completamente respondido: la decisión ya estaba tomada y el item '
                . 'seguía retenido sin que faltara nadie.',
        ];

        $item->forceFill([
            'estado_aprobacion'       => $estado,
            'aprobado_por'            => self::APROBADOR_YA_DECIDIDO,
            'revisado_at'             => now(),
            'log'                     => $log,
        ])->save();

        $this->reportes->append(
            $item, self::NOMBRE, 'decision',
            "Brief ya respondido → a la cola ({$estado}).",
            'Todas las preguntas del brief estaban contestadas; el item seguía retenido sin que '
                . 'faltara ninguna decisión.',
            ['estado' => $estado, 'reversible' => true]
        );

        Log::channel('roadmap_externo')->info('jarvis-ya-decidido', [
            'item' => $item->id, 'nivel' => $item->nivel_riesgo, 'estado' => $estado,
        ]);

        return $v;
    }

    /**
     * Evaluación PURA del carril "ya decidido" (no escribe): para auditar en seco.
     *
     * ⚠️ DE QUÉ DEPENDE LA SEGURIDAD DE ESTE CARRIL — leer antes de tocarlo.
     *
     * «Brief 100 % contestado» **NO implica que lo contestara un humano**: `AutopilotService::
     * aplicar()` escribe `opcion_elegida` con sus propias respuestas. Lo que impide que un item
     * auto-contestado reentre por aquí y se re-apruebe **no está en este método**: está en el
     * FILTRO del único llamador, `DestrabarCommand`, que sólo alimenta items en
     * `requiere_irving | pendiente_revision | aprobado_irving` (+ parqueados y anti-bucle) — y el
     * autopilot los deja en `aprobado_claude`/`aprobado_revisor`, fuera de ese conjunto.
     *
     * Es decir: la seguridad de este carril vive en OTRO archivo, y quien lea sólo este método no
     * se entera. El día que alguien amplíe ese filtro por una razón razonable, el agujero se abre
     * sin que nada avise. Candado que lo impide:
     * `tests/Unit/Modules/Addons/Roadmap/DestrabeNoRecibeAutoAprobadosTest.php`.
     */
    public function evaluarYaDecidido(RoadmapItem $item): array
    {
        $no = fn (string $m) => ['aprobado' => false, 'estado' => null, 'motivo' => $m];

        if (! config('circuito.jarvis.enabled', true) || $this->circuito->isPaused()) {
            return $no('Circuito en pausa o Jarvis apagado.');
        }
        // #2155 — PRIMERA condición: freno humano, `solo_humano`, `manual`,
        // `requiere_sesion_supervisada` (#893) o rótulo en el título; ver `retenidoPorPersona()`.
        if ($motivo = $item->retenidoPorPersona()) {
            return $no($motivo);
        }
        // #710 — `bloqueado_por_bucle` existe PARA ESTO, y este carril lo ignoraba por completo.
        // El bug real (#626, 9 escalaciones idénticas entre 15:13 y 16:59 del 2026-08-28): el
        // anti-bucle sella `bloqueado_por_bucle=true` cuando la MISMA causa escala
        // `escalacion_bucle_umbral` veces seguidas (`contarEscalacion()`); un minuto después este
        // carril veía el brief 100% contestado (q1..q4 con `opcion_elegida`) y lo re-aprobaba, sin
        // notar que "contestado" era justo la causa que ya escaló 3+ veces — no una respuesta nueva.
        // El scheduler re-despachaba, un worker distinto re-investigaba, encontraba EXACTAMENTE el
        // mismo hallazgo y volvía a escalar: 9 vueltas sin que nadie se ahorrara el trabajo.
        //
        // Guard: si el fingerprint ACTUAL (branch/opción/nivel/preguntas AHORA MISMO) es igual al
        // que quedó sellado cuando se marcó el bloqueo, nada material cambió desde entonces — "brief
        // contestado" es la misma foto de siempre, no destraba nada. Si el fingerprint YA CAMBIÓ
        // (otra rama, otra opción, otro nivel, otro brief), sí puede evaluarse normal: `contarEscalacion()`
        // ya lo habría tratado como causa nueva (reinicia el conteo en 1) y `aprobarYaDecidido()`
        // limpia el flag al aprobar. Solo Irving (a mano, en la Torre) o ese cambio material lo
        // destraba — nunca la re-aprobación automática de brief-respondido.
        if ($item->bloqueado_por_bucle) {
            $sellado = is_array($item->escalaciones_fingerprint)
                ? ($item->escalaciones_fingerprint['fingerprint'] ?? null)
                : null;
            if (self::bloqueoBucleSigueVigente($sellado, $item->escalacionFingerprint())) {
                return $no('Bloqueado por anti-bucle y la causa sigue igual (mismo fingerprint que '
                    . 'selló el bloqueo): la contradicción que escaló no se resolvió, solo el brief '
                    . 'sigue contestado igual que antes. Solo Irving o un cambio material '
                    . '(rama/opción/nivel/preguntas distintos) lo destraba.');
            }
        }
        // #2155 — la exclusión del pool no se borra: quien sacó el item lo devuelve.
        if ($item->excluir_pool_automatico) {
            return $no('Item fuera del pool automático: este carril no lo devuelve a la cola.');
        }
        // #757 — un PARAGUAS con sub-items abiertos no está retenido por una decisión pendiente:
        // puede tener el brief 100% contestado (a veces desde hace días, sin cambiar nunca) y aun
        // así seguir sin poder avanzar porque sus hijos (`origen_item_id`) no cerraron. Sin este
        // guard, `aprobarYaDecidido()` veía «brief contestado», reseteaba el master switch
        // `excluir_pool_automatico`/`bloqueado_por_bucle` (pensado para soltar SOLO lo que esperaba
        // una decisión) y lo devolvía al pool; un worker lo reclamaba, no encontraba nada reclamable
        // en sus hijos (regla #341: un item = un dueño) y lo volvía a parquear a mano — bucle sin
        // avance real (#722, 4 ocurrencias verificadas entre wt-2/wt-4/wt-6, ~10 min de worker cada
        // vuelta). Misma condición estructural que ya usa el guard (2b) de `RoadmapItem::saving()`
        // para impedir que un paraguas se cierre con hijos abiertos — aquí se aplica ANTES de tocar
        // estado/flags, no sólo al momento de cerrar.
        if ($item->tieneSubItemsAbiertos()) {
            return $no('Paraguas con sub-items abiertos: lo retiene la descomposición pendiente de '
                . 'cerrar, no una decisión sin tomar. Cierra solo cuando sus hijos cierren.');
        }
        // MISMO texto que el carril mecánico (título + descripción + prompt): antes este carril
        // miraba sólo título+descripción y un término de frontera que viviera en el `prompt` se le
        // escapaba, así que dos carriles con la misma regla daban veredictos distintos.
        // Honra el veredicto de la válvula de nacimiento (2026-08-20): un término que sólo se
        // MENCIONA no veta el carril mecánico. Uno que se toca de verdad sigue frenando aquí.
        if ($cat = $this->fronteraDuraDeItem($item)) {
            return $no("Declara «{$cat}» (frontera dura): decide Irving.");
        }

        // #893 — REGRESIÓN detectada al verificar este fix (`$texto` quedó indefinida en 96cf38f2:
        // ese commit reemplazó `categoriaFronteraDura($texto)` por `fronteraDuraDeItem($item)` pero
        // olvidó que el guard de NEGOCIO de abajo también consumía `$texto`). Sin esto el guard corría
        // contra `null`, jamás matcheaba, y "Jarvis nunca inventa dirección de negocio/producto" —la
        // regla que el comentario de abajo dice que NO CAMBIA— quedaba rota en silencio. Se repone
        // aquí porque es la misma función que este item ya toca.
        $texto = (string) $item->title . ' ' . (string) $item->description . ' ' . (string) $item->prompt;

        // REGLA DURA QUE NO CAMBIA: Jarvis nunca inventa dirección de negocio/producto. Que el
        // brief esté contestado no convierte una decisión de producto en trabajo mecánico.
        foreach ((array) config('circuito.jarvis.mecanico.negocio', []) as $t) {
            if ($t !== '' && $this->apareceComoPalabra(mb_strtolower($texto), mb_strtolower($t))) {
                return $no("Menciona «{$t}»: es decisión de negocio/producto.");
            }
        }

        $preguntas = (array) $item->preguntasNormalizadas();
        if (! $preguntas) {
            return $no('No tiene brief: no hay una decisión previa que respetar.');
        }

        // #967 (generalizado en #1035) — anti-bucle: «pregunta contestada» NO implica que la ACCIÓN
        // FÍSICA que esa respuesta implica ya ocurrió — «decisión tomada» ≠ «decisión ejecutada»
        // (ver `RoadmapItem::marcarPreguntasEjecutadas()`). Caso real #463↔#308: Irving eligió 9+
        // veces "mergear #308 a main" en la pregunta maestra de #463, pero mergear es un botón
        // manual de Irving en la Torre, no algo que este carril pueda dar por hecho — y cada
        // re-aprobación reabría el pool para descubrir el mismo bloqueo otra vez. #967 lo acotó a
        // solo la pregunta maestra (índice 0); #1035 lo generaliza a CUALQUIER pregunta del brief,
        // no solo la maestra — el mismo patrón puede aparecer en una pregunta secundaria. Alcance
        // MÍNIMO VIABLE (no es un sistema de dependencias): si una pregunta ya contestada menciona
        // "#N" y N es un item nivel C con rama lista pero sin mergear (mismo criterio que el guard
        // de `saving()` en RoadmapItem, línea ~273), la dependencia sigue sin resolver → no
        // aprobar (= escalado implícito: el item se queda en la bandeja de Irving), aunque el
        // brief esté 100% contestado.
        foreach ($preguntas as $p) {
            if (($p['opcion_elegida'] ?? null) === null) {
                continue;
            }
            foreach (self::referenciasItemEnTexto((string) ($p['pregunta'] ?? '')) as $n) {
                if ($n === $item->id) {
                    continue;
                }
                $dep = RoadmapItem::find($n);
                if ($dep && $dep->nivel_riesgo === 'C' && ! empty($dep->branch) && empty($dep->merge_commit)) {
                    return $no("La pregunta «{$p['id']}» depende de #{$n}, que sigue sin mergearse a "
                        . 'main (nivel C, rama lista, espera el botón de merge de Irving en la Torre): '
                        . 'la decisión ya fue tomada, pero la acción física que implica todavía no '
                        . 'ocurrió (decisión tomada ≠ decisión ejecutada, ver #1035).');
                }
            }
        }

        foreach ($preguntas as $idx => $p) {
            // LECTOR DEFENSIVO (2026-08-19). Una pregunta SIN opciones no puede contar como
            // «contestada»: `$sinResponder` daría false y la pregunta pasaría de largo, aprobando
            // el item sin que nadie decidiera nada. Hoy es inalcanzable —`RevisorService::
            // parsePreguntas` descarta la pregunta entera si se queda sin opciones válidas— pero el
            // escritor es defensivo y el lector no lo era, y esa asimetría es una bomba barata de
            // desactivar. Si una pregunta así entra por otra vía (edición desde la Torre, escritura
            // externa, fila legacy), aquí se para.
            if (empty($p['opciones'])) {
                return $no('Tiene una pregunta sin opciones: no hay decisión que dar por tomada.');
            }

            $sinResponder = ($p['opcion_elegida'] ?? null) === null;
            if (! $sinResponder) {
                // #893 — «contestada» no es lo mismo que «decidida a favor del pool»: la opción
                // elegida de la pregunta MAESTRA (la primera del brief — no existe un flag propio
                // que la marque, así que se usa su posición, igual que asume el resto del brief)
                // puede ser LITERALMENTE la que dice «escalar a Irving» (la recomendada del Revisor
                // cuando no puede resolver algo solo). Tratar eso como brief-completo y aprobar es
                // lo que causó las 12 escalaciones idénticas de #186. Se para aquí igual que con una
                // pregunta sin responder. Acotado a la pregunta 0: preguntas secundarias pueden
                // mencionar «escalar a Irving» como parte de un plan de contingencia (ej. «rollback +
                // escalar a Irving» si algo falla) sin que ESA sea la decisión tomada — falso
                // positivo real visto en #463 q4, que no es la pregunta maestra.
                if ($idx === 0 && self::opcionElegidaEsEscalar($p)) {
                    return $no('La opción elegida de la pregunta maestra es "escalar a Irving": no es una decisión tomada para el pool.');
                }
                continue;
            }
            // Queda algo sin contestar: si es de Irving, es suyo; si no, que lo tome el autopilot.
            return RoadmapItem::boolEstricto($p, 'requiere_irving') === true
                ? $no('Tiene una pregunta marcada `requiere_irving` sin contestar.')
                : $no('Todavía tiene preguntas sin responder: las decide el autopilot con su brief.');
        }

        // ENTREGA 1 — el estado lo resuelve la POLÍTICA, no una condición local. Hasta aquí este
        // carril no miraba NINGÚN tope de nivel: un item C con el brief contestado quedaba
        // `aprobado_revisor` y se despachaba. Ahora pasa por `min(politicaBase, ya_decidido)`, cuyo
        // sub-techo nace en `C` justamente para no apagar ese comportamiento al construir el panel.
        $estado = app(TorreAutomationPolicy::class)->estadoInicial($item, 'jarvis.ya_decidido');
        if ($estado === 'requiere_irving') {
            return $no($this->mensajeTechoOFrontera($item, 'jarvis.ya_decidido', 'ya decidido'));
        }

        return [
            'aprobado' => true,
            'estado'   => $estado,
            'motivo'   => 'Brief ya respondido: no falta ninguna decisión.',
        ];
    }

    /**
     * #710 — ¿el bloqueo anti-bucle de este item sigue siendo la MISMA causa que lo selló, o ya
     * cambió algo material? PURA (solo compara dos strings, sin BD ni contenedor) a propósito,
     * misma razón que `opcionElegidaEsEscalar()`: necesita un test de regresión que no dependa de
     * bootear Laravel ni tocar la BD compartida de dev.
     *
     * `$fingerprintSellado` es el que quedó guardado en `escalaciones_fingerprint['fingerprint']`
     * cuando `RoadmapItem::contarEscalacion()` marcó `bloqueado_por_bucle=true` (o `null` si nunca
     * se guardó uno — dato legacy/corrupto). `$fingerprintActual` es
     * `RoadmapItem::escalacionFingerprint()` calculado AHORA MISMO sobre el item. Iguales → nada
     * material cambió desde que se selló el bloqueo: sigue vigente. Distintos (o sin sello) → no
     * hay manera de afirmar que es la misma causa, así que el bloqueo no se considera vigente por
     * esta vía (puede evaluarse normal).
     */
    public static function bloqueoBucleSigueVigente(?string $fingerprintSellado, string $fingerprintActual): bool
    {
        return $fingerprintSellado !== null && $fingerprintSellado === $fingerprintActual;
    }

    /**
     * #893 — ¿el texto de la opción ELEGIDA de esta pregunta es literalmente "escalar a Irving"?
     * PURA (solo arrays, sin BD ni contenedor) a propósito: es el núcleo del fix de las 12
     * escalaciones idénticas de #186, y necesita un test de regresión que no dependa de bootear
     * Laravel ni tocar la BD compartida de dev (`tests/TestCase.php` corre `migrate:fresh` contra
     * ella — ver `EvaluarYaDecididoEscalarTest`).
     */
    public static function opcionElegidaEsEscalar(array $pregunta): bool
    {
        $clave = $pregunta['opcion_elegida'] ?? null;
        if ($clave === null) {
            return false;
        }
        foreach ((array) ($pregunta['opciones'] ?? []) as $o) {
            if (($o['clave'] ?? null) === $clave) {
                return stripos((string) ($o['texto'] ?? ''), 'escalar a irving') !== false;
            }
        }

        return false;
    }

    /**
     * #967 — ids de RoadmapItem referenciados como "#N" en un texto (ej. "mergear #308 a main").
     * PURA (solo regex, sin BD) a propósito: misma razón que `opcionElegidaEsEscalar()`, necesita
     * un test de regresión que no dependa de bootear Laravel ni tocar la BD compartida de dev. La
     * resolución de si esa dependencia sigue sin resolver (nivel/branch/merge_commit) vive en
     * `evaluarYaDecidido()`, que sí tiene BD.
     */
    public static function referenciasItemEnTexto(string $texto): array
    {
        if ($texto === '' || ! preg_match_all('/#(\d+)/', $texto, $m)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', $m[1])));
    }

    public const APROBADOR_YA_DECIDIDO = 'jarvis-ya-decidido';

    /** ¿Cuántas auto-aprobaciones mecánicas van hoy? (para el tope diario) */
    public function mecanicosHoy(): int
    {
        return RoadmapItem::where('aprobado_por', self::APROBADOR_MECANICO)
            ->whereDate('revisado_at', now()->toDateString())
            ->count();
    }

    public const APROBADOR_MECANICO = 'jarvis-mecanico';

    /**
     * Aprueba un item por el carril mecánico y lo manda a la cola ejecutable.
     *
     * Reusa los estados que el pool YA reconoce (A → `aprobado_claude`, B → `aprobado_revisor`):
     * no se inventa un estado nuevo ni se toca `ejecutablesParalelo`.
     * Devuelve ['aprobado' => bool, 'estado' => ?string, 'motivo' => string].
     */
    public function aprobarMecanico(RoadmapItem $item): array
    {
        $c = $this->clasificarMecanico($item);
        if (! $c['mecanico']) {
            return ['aprobado' => false, 'estado' => null, 'motivo' => $c['motivo']];
        }

        $tope = (int) config('circuito.jarvis.mecanico.tope_diario', 25);
        if ($tope > 0 && $this->mecanicosHoy() >= $tope) {
            return ['aprobado' => false, 'estado' => null,
                'motivo' => "Tope diario del carril mecánico alcanzado ({$tope}). Se reanuda mañana."];
        }

        // ENTREGA 1 — la política decide el estado (y aplica los 4 topes duros + el override).
        // El sub-techo `jarvis.mecanico.max_nivel` (B) sigue siendo más conservador que el del
        // autopilot a propósito: este carril no tiene un brief humano detrás.
        $estado = app(TorreAutomationPolicy::class)->estadoInicial($item, 'jarvis.mecanico');
        if ($estado === 'requiere_irving') {
            return ['aprobado' => false, 'estado' => null,
                'motivo' => $this->mensajeTechoOFrontera($item, 'jarvis.mecanico', 'mecánico')];
        }

        $log = $item->log ?: [];
        $log[] = [
            'ts'           => now()->toIso8601String(),
            'por'          => self::APROBADOR_MECANICO,
            'decidido_por' => self::APROBADOR_MECANICO,
            'decision'     => 'aprobar',
            'estado'       => $estado,
            'nivel'        => $item->nivel_riesgo,
            'senal'        => $c['senal'],
            'motivo'       => $c['motivo'],
            // Con qué política se decidió: si mañana se afloja, el histórico sigue siendo legible.
            'politica'     => [
                'max_nivel'   => config('circuito.jarvis.mecanico.max_nivel'),
                'tope_diario' => $tope,
            ],
        ];

        $item->forceFill([
            'estado_aprobacion' => $estado,
            'aprobado_por'      => self::APROBADOR_MECANICO,
            'revisado_at'       => now(),
            'log'               => $log,
        ])->save();

        $this->reportes->append(
            $item,
            self::NOMBRE,
            'decision',
            "Auto-aprobado por el carril mecánico → {$estado}.",
            $c['motivo'],
            ['senal' => $c['senal'], 'estado' => $estado, 'reversible' => true]
        );

        Log::channel('roadmap_externo')->info('jarvis-mecanico', [
            'item' => $item->id, 'nivel' => $item->nivel_riesgo, 'estado' => $estado, 'senal' => $c['senal'],
        ]);

        return ['aprobado' => true, 'estado' => $estado, 'motivo' => $c['motivo']];
    }

    /**
     * Coincidencia por PALABRA COMPLETA. `\b` de PCRE no sirve con acentos (en «auditoría» la í
     * rompe el borde), así que se delimita con `\p{L}\p{N}` y el modificador /u.
     */
    private function apareceComoPalabra(string $heno, string $termino): bool
    {
        return (bool) preg_match('/(?<![\p{L}\p{N}])' . preg_quote($termino, '/') . '(?![\p{L}\p{N}])/u', $heno);
    }

    // =================================================================
    // 1-ter. ¿QUÉ ESPERA REALMENTE ESTE ITEM? (#566 — la raíz del bucle)
    // =================================================================

    /**
     * DIAGNÓSTICO: qué le falta de verdad a un item para avanzar.
     *
     * ESTA ES LA PIEZA QUE FALTABA. El bucle que dio 13 vueltas en #117 y 9 aprobaciones en #19 no
     * era falta de permiso: era que **aprobar se trataba como responder**. Un item cuya única
     * pendiente era el MERGE volvía a `aprobado_irving` con cada clic, el pool lo re-despachaba, el
     * worker veía que no había nada que hacer y lo re-escalaba. Aprobar más fuerte nunca lo iba a
     * mover, porque la aprobación no era lo que faltaba.
     *
     * Devuelve ['pendiente' => …, 'detalle' => …]:
     *   merge       → el trabajo está HECHO en su rama; falta integrarlo (→ E1 auto-merge).
     *   respuesta   → hay una pregunta puntual sin contestar; aprobar en genérico no la responde.
     *   ejecucion   → está listo para que una terminal lo trabaje (el caso normal).
     *   dependencia → espera a otro item.
     *   cierre      → ya no hay nada que hacer (superseded o terminado).
     *
     * PURA: no escribe nada.
     */
    public function pendienteReal(RoadmapItem $item): array
    {
        $r = fn (string $p, string $d) => ['pendiente' => $p, 'detalle' => $d];

        if (in_array($item->estado_aprobacion, ['completado', 'cancelado', 'rechazado'], true)
            || $item->status === 'done' || $item->archivado_at !== null) {
            return $r('cierre', 'El item ya está cerrado o archivado.');
        }

        // (1) MERGE — trabajo hecho esperando integración. Va PRIMERO: es la bolsa más grande y la
        // que más se confundía con "falta decidir".
        if (! empty($item->branch) && empty($item->merge_commit)) {
            // SE LE PREGUNTA A GIT, que es la única fuente que no se desactualiza. Aquí vivían dos
            // atajos de BD (`branch_has_content`, `branch_ahead_count`) y se retiraron por dos
            // razones que apuntan al mismo lado:
            //   1. Se quedaban FRÍAS. #19 tenía trabajo real en su rama con las banderas en cero,
            //      así que se leía como "falta ejecutarlo" y volvía al pool eternamente.
            //   2. Sus columnas venían de una migración FANTASMA y desaparecieron con la
            //      restauración por PITR del 2026-08-25 — nadie en el repo las escribía nunca.
            // El parqueo explícito sí es dato propio y se conserva como atajo barato.
            $tieneTrabajo = (bool) $item->esperando_merge_irving;

            if (! $tieneTrabajo) {
                $tieneTrabajo = (bool) $this->circuito->archivosDeRama((string) $item->branch);
            }

            if ($tieneTrabajo) {
                return $r('merge', "La rama {$item->branch} tiene trabajo sin integrar: lo pendiente "
                    . 'es el merge, no una aprobación.');
            }
        }

        // (2) RESPUESTA — una pregunta concreta sin contestar. Aprobar en genérico NO la responde,
        // y ése fue el bucle de #99 (15 aprobaciones, ninguna respondía la pregunta).
        foreach ((array) $item->preguntasNormalizadas() as $p) {
            $sinResponder = ($p['opcion_elegida'] ?? null) === null && ! empty($p['opciones']);
            if ($sinResponder && RoadmapItem::boolEstricto($p, 'requiere_irving') === true) {
                return $r('respuesta', 'Tiene una pregunta marcada `requiere_irving` sin contestar: '
                    . 'aprobar en genérico no la responde.');
            }
        }

        // (3) DEPENDENCIA — lo declara el propio item.
        $texto = (string) $item->comentarios_claude . ' ' . (string) $item->description;
        if (preg_match('/\b(depende de|bloqueado por|espera a)\s+#(\d+)/ui', $texto, $m)) {
            return $r('dependencia', "Depende de #{$m[2]} según su propio registro.");
        }

        return $r('ejecucion', 'Listo para que una terminal lo trabaje.');
    }

    // =================================================================
    // 1-quater. AUTO-MERGE de trabajo verificado (#566 E1)
    // =================================================================

    /**
     * ¿La rama de este item se puede auto-mergear?
     *
     * Jarvis NO reimplementa el merge: decide la ELEGIBILIDAD y se lo encola al MergeRunner de
     * siempre, que ya corre la verificación de regresión, el gate de frontend y aborta ante
     * conflicto dejando main intacto.
     *
     * Lo que retiene para Irving es lo que apunta a prod o es irreversible — y se decide mirando el
     * DIFF, no el título: "el item dice que no toca prod" no es verificable; "el diff no toca
     * `deploy/`" sí.
     */
    public function elegibleAutoMerge(RoadmapItem $item): array
    {
        $no = fn (string $m) => ['elegible' => false, 'motivo' => $m];

        if (! config('circuito.jarvis.automerge.enabled', true)) {
            return $no('El auto-merge está apagado (circuito.jarvis.automerge.enabled).');
        }

        // #1391 — pausa del auto-merge de B y C (orden de Irving tras el incidente de la Fase E6):
        // mientras esté puesta, Jarvis solo auto-integra items de nivel A.
        if ($this->circuito->autoMergeRetenidoPorPausaBC($item)) {
            Log::channel('roadmap_externo')->info('jarvis-automerge-bloqueado', [
                'item' => $item->id, 'motivo' => 'pausa_bc',
            ]);

            return $no('Auto-merge de items B y C en pausa (circuito:automerge-bc): lo integra una persona.');
        }

        // #756 — GUARD nivel_riesgo=C / preguntas[].requiere_irving: `elegibleAutoMerge()` decidía
        // mirando el diff (rutas sensibles, migraciones, frontera dura por texto) pero NUNCA estos
        // dos campos, así que un item C o con una pregunta que se escaló a Irving podía marcarse
        // "elegible" igual que uno A/B limpio (bypass real: #753 llegó a encolarse así). Empata con
        // lo que `IntegrarItemCommand` ya asume por comentario propio ("nivel C: nunca auto-integra,
        // solo Irving con botón/--force") y con CLAUDE.md #507 (lo escalado a Irving se queda en su
        // bandeja). Va ANTES de `isPaused()`/diff para que sea incondicional — "SIEMPRE, sin
        // importar qué tan limpio esté el diff" — y sin excepción por "ya la respondió": que una
        // pregunta se haya marcado `requiere_irving=true` alguna vez es la señal de que ESE punto
        // lo decidió (o lo decide) un humano, no el diff que sigue.
        // #1065 — el nivel C sólo pasa con el interruptor `automerge.nivel_c.enabled` (APAGADO por
        // defecto) y, más abajo, las cuatro condiciones. Apagado = comportamiento #756 intacto.
        $esC = $item->nivel_riesgo === 'C';
        if ($esC && ! config('circuito.jarvis.automerge.nivel_c.enabled', false)) {
            Log::channel('roadmap_externo')->info('jarvis-automerge-bloqueado', [
                'item' => $item->id, 'motivo' => 'nivel_riesgo_c',
            ]);

            return $no('Nivel de riesgo C: lo mergea Irving (botón/--force), el auto-merge no decide sobre frontera dura.');
        }
        // Condición 1 (nivel C): Irving aprobó el item (estado previo al reclamo / quien aprobó).
        if ($esC && ! $this->aprobadoPorIrving($item)) {
            return $no('Nivel C: falta la aprobación de Irving sobre el item.');
        }
        foreach ((array) $item->preguntas as $p) {
            if (is_array($p) && filter_var($p['requiere_irving'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                Log::channel('roadmap_externo')->info('jarvis-automerge-bloqueado', [
                    'item' => $item->id, 'motivo' => 'pregunta_requiere_irving', 'pregunta' => $p['id'] ?? null,
                ]);

                return $no('Tiene una pregunta marcada requiere_irving: lo mergea Irving, no el auto-merge.');
            }
        }

        if ($this->circuito->isPaused()) {
            return $no('Circuito en pausa (kill switch): no se auto-mergea nada.');
        }
        // #2155 — mismo predicado que los carriles de aprobación: `autoMergear()` quita la
        // exclusión del pool, y eso no se le hace a un item retenido por una persona.
        if ($motivo = $item->retenidoPorPersona()) {
            return $no($motivo);
        }
        // #637 — `bloqueado_por_bucle` existe para frenar reintentos automáticos de la MISMA causa
        // (`RoadmapItem::contarEscalacion()` lo sella tras 3+ escalaciones idénticas), pero este
        // carril lo ignoraba por completo: un item con conflicto real de merge (ej. #57) escalaba,
        // `saving()` revertía el estado a `aprobado_irving` por venir de un humano, y en el
        // siguiente tick `elegibleAutoMerge()` lo volvía a ver "elegible" (seguía con branch sin
        // merge_commit) y reencolaba el mismo merge fallido — 7+ intentos idénticos en <1h. A
        // diferencia del guard hermano en `evaluarYaDecidido()` (#710), aquí no hay fingerprint que
        // comparar: el merge en sí no cambia solo, así que el bloqueo se respeta sin condición hasta
        // que alguien lo destrabe a mano (resolviendo el conflicto o limpiando el flag).
        if ($item->bloqueado_por_bucle) {
            return $no('Bloqueado por anti-bucle: requiere destrabe manual antes de reintentar el merge.');
        }
        if (empty($item->branch)) {
            return $no('No tiene rama que integrar.');
        }
        if (! empty($item->merge_commit)) {
            return $no('Ya está integrado.');
        }

        // Frontera dura por texto (prod/dinero/credenciales/borrar) — mismo config que gobierna
        // las consultas de las terminales. Una sola definición, no una copia que pueda divergir.
        $texto = (string) $item->title . ' ' . RoadmapItem::sinBloqueCanalDeRespuesta((string) $item->description);
        if ($cat = $this->categoriaFronteraDura($texto)) {
            return $no("Declara «{$cat}» (frontera dura): lo mergea Irving.");
        }

        // El DIFF manda: rutas sensibles y migraciones destructivas.
        $diff = $this->circuito->archivosDeRama((string) $item->branch);
        if ($diff === null) {
            return $no('No se pudo leer el diff de la rama: fail-closed, lo revisa Irving.');
        }
        if (! $diff) {
            return $no('La rama no trae cambios: no hay nada que integrar.');
        }

        if ($motivo = $this->circuito->candadoFase1($item, $diff)) {
            return $no($motivo);
        }

        $rutasSensibles = (array) config('circuito.jarvis.automerge.rutas_sensibles', []);
        if ($esC) {
            // Condición 4: ni dinero, ni permisos, ni borrado de datos.
            $rutasSensibles = array_merge($rutasSensibles, (array) config('circuito.jarvis.automerge.nivel_c.rutas_sensibles_c', []));
        }
        foreach ($rutasSensibles as $ruta) {
            foreach ($diff as $archivo) {
                if ($ruta !== '' && str_contains($archivo, $ruta)) {
                    return $no("La rama toca «{$archivo}» (ruta sensible): lo mergea Irving.");
                }
            }
        }
        // Condición 2 (nivel C): lo nuevo va detrás de un interruptor APAGADO — el diff debe traer una
        // clave en config/ con env('X', false).
        if ($esC) {
            $cfgs = array_values(array_filter($diff, fn ($f) => str_starts_with($f, 'config/')));
            $cuerpoCfg = $cfgs ? $this->circuito->contenidoDeRama((string) $item->branch, $cfgs) : '';
            if (! preg_match('/env\(\s*[\'"][A-Z0-9_]+[\'"]\s*,\s*false\s*\)/', $cuerpoCfg)) {
                return $no('Nivel C: el diff no declara un interruptor apagado por defecto (config con env(..., false)).');
            }
        }

        // Migraciones: agregar es reversible con `git revert`; un drop/truncate ya cambió el
        // esquema y el revert del código no lo deshace.
        $migraciones = array_filter($diff, fn ($f) => str_contains($f, 'migrations/'));
        if ($migraciones) {
            $cuerpo = $this->sinReversionPropia($this->circuito->contenidoDeRama((string) $item->branch, $migraciones));
            foreach ((array) config('circuito.jarvis.automerge.patrones_destructivos', []) as $p) {
                if ($p !== '' && stripos($cuerpo, $p) !== false) {
                    return $no("Trae una migración con «{$p}»: no se deshace con git revert, lo revisa Irving.");
                }
            }
        }

        // #746 — APROBACIÓN FRESCA (#279 q1): si la rama recibió commits DESPUÉS de la última vez
        // que el item se revisó/aprobó (`revisado_at`), esa aprobación ya no cubre lo que se va a
        // mergear — el commit aprobado no es el mismo que el que se integraría. Sin `revisado_at`
        // no hay «antes» contra qué comparar: no bloquea (no es este el guard que exige que el
        // item esté revisado, otros checks de arriba ya lo cubren).
        if ($item->revisado_at) {
            $ultimoCommit = $this->circuito->fechaUltimoCommitDeRama((string) $item->branch);
            if ($ultimoCommit === null) {
                return $no('No se pudo leer la fecha del último commit de la rama: fail-closed, lo revisa Irving.');
            }
            if ($ultimoCommit->gt($item->revisado_at)) {
                return $no('La rama recibió commits después de la última aprobación de Irving (revisado_at): no se auto-mergea sin que la vea de nuevo.');
            }
        }

        return ['elegible' => true, 'motivo' => 'Trabajo verificado, reversible y sin tocar prod ('
            . count($diff) . ' archivo(s)).'];
    }

    /**
     * #1065 cond. 1 — ¿lo aprobó Irving? Estado previo al reclamo `aprobado_irving`, o `aprobado_por`
     * de Irving. (El estado actual `en_progreso`/`aprobado_irving` por sí solo no basta si lo fijó otro.)
     */
    private function aprobadoPorIrving(RoadmapItem $item): bool
    {
        return $item->estado_aprobacion === 'aprobado_irving'
            || $item->estado_previo_claim === 'aprobado_irving'
            || str_starts_with((string) $item->aprobado_por, 'irving');
    }

    /**
     * #1065 — un `dropColumn` dentro de `down()` sobre columnas que el mismo `up()` crea es sólo la
     * reversión de la propia migración: no cuenta como destructivo. Devuelve el texto con esos
     * `dropColumn` neutralizados; todo lo demás (incluido `up()` completo) se escanea igual.
     */
    private function sinReversionPropia(string $cuerpo): string
    {
        return preg_replace_callback(
            '/function\s+up\s*\(.*?\)[^{]*\{(.*?)\n\s*\}\s*\n\s*(?:\/\*\*.*?\*\/\s*)?(?:public\s+)?function\s+down\s*\(.*?\)[^{]*\{(.*?)\n\s*\}\s*\n\};?/s',
            function ($m) {
                $up = $m[1];
                $down = preg_replace_callback('/dropColumn\(\s*(\[[^\]]*\]|\'[^\']*\'|"[^"]*")\s*\)/', function ($d) use ($up) {
                    preg_match_all('/[\'"]([^\'"]+)[\'"]/', $d[1], $cols);
                    foreach ($cols[1] as $c) {
                        if (! preg_match('/->\w+\(\s*[\'"]' . preg_quote($c, '/') . '[\'"]/', $up)) {
                            return $d[0];      // columna que up() no crea → sigue contando
                        }
                    }

                    return 'revertirColumnaPropia()';
                }, $m[2]);

                return str_replace($m[2], $down, $m[0]);
            },
            $cuerpo
        ) ?? $cuerpo;
    }

    /**
     * Encola el auto-merge de un item elegible. El MergeRunner hace el resto (verificación,
     * gate de frontend, abort ante conflicto). Devuelve ['ok' => bool, 'motivo' => string].
     */
    public function autoMergear(RoadmapItem $item): array
    {
        $e = $this->elegibleAutoMerge($item);
        if (! $e['elegible']) {
            return ['ok' => false, 'motivo' => $e['motivo']];
        }

        // Sale del parqueo: ya no espera a Irving, lo integra Jarvis.
        $item->forceFill([
            'esperando_merge_irving'  => false,
            'excluir_pool_automatico' => false,
        ])->save();

        $this->circuito->enqueueMerge((int) $item->id, self::NOMBRE, 'auto');

        $this->reportes->append(
            $item,
            self::NOMBRE,
            'decision',
            'Auto-merge encolado: trabajo verificado, reversible y sin tocar prod.',
            $e['motivo'],
            ['rama' => $item->branch, 'reversible' => true]
        );

        Log::channel('roadmap_externo')->info('jarvis-automerge', [
            'item' => $item->id, 'rama' => $item->branch, 'motivo' => $e['motivo'],
        ]);

        return ['ok' => true, 'motivo' => $e['motivo']];
    }

    // =================================================================
    // 1-quinquies. CONSOLIDADO ESTRATÉGICO (#566 E4)
    // =================================================================

    /**
     * Junta en UNA sola pregunta lo estratégico que Jarvis no debe decidir.
     *
     * El problema no era el volumen sino la FORMA: N items bloqueados por separado, cada uno
     * pidiendo una decisión suelta, se leen como una montaña y no se despachan nunca. Juntos, con
     * la recomendación de Jarvis al lado de cada punto, se contestan de una pasada.
     *
     * Jarvis NO decide aquí: recomienda. La recomendación es la opción que él tomaría si pudiera,
     * y sirve para dos cosas — que Irving conteste con un sí/no en vez de redactar, y que exista un
     * default por si no contesta (ver `procederPorDefault`).
     */
    public function consolidar(array $items): array
    {
        $puntos = [];

        foreach ($items as $item) {
            $rec = null;
            foreach ((array) $item->preguntasNormalizadas() as $p) {
                if (($p['opcion_elegida'] ?? null) !== null || empty($p['opciones'])) {
                    continue;
                }
                // La recomendada del brief; si no hay, la primera reversible.
                foreach ($p['opciones'] as $o) {
                    if (is_array($o) && RoadmapItem::boolEstricto($o, 'recomendada') === true) {
                        $rec = ['pregunta' => $p['pregunta'] ?? '', 'opcion' => (string) ($o['texto'] ?? ''),
                            'reversible' => RoadmapItem::boolEstricto($o, 'reversible') === true];
                        break 2;
                    }
                }
                foreach ($p['opciones'] as $o) {
                    if (is_array($o) && RoadmapItem::boolEstricto($o, 'reversible') === true) {
                        $rec = ['pregunta' => $p['pregunta'] ?? '', 'opcion' => (string) ($o['texto'] ?? ''),
                            'reversible' => true];
                        break 2;
                    }
                }
            }

            $puntos[] = [
                'id'            => (int) $item->id,
                'title'         => (string) $item->title,
                'modulo'        => (string) $item->modulo,
                'nivel'         => (string) $item->nivel_riesgo,
                'pregunta'      => $rec['pregunta'] ?? 'Sin pregunta estructurada; requiere su criterio.',
                'recomendacion' => $rec['opcion'] ?? null,
                'reversible'    => $rec['reversible'] ?? false,
            ];
        }

        return $puntos;
    }

    /** Escribe el consolidado como un solo documento legible para Irving. */
    public function escribirConsolidado(array $puntos): string
    {
        $path  = (string) config('circuito.jarvis.consolidado.doc_path', storage_path('app/circuito/decisiones-pendientes-irving.md'));
        $horas = (int) config('circuito.jarvis.consolidado.horas_default', 48);

        $md  = "# Decisiones pendientes — una sola pasada\n\n";
        $md .= '> Generado por Jarvis el ' . now()->format('Y-m-d H:i') . ". Son las decisiones que **no**\n";
        $md .= "> puede tomar solo: estratégicas o irreversibles. Todo lo demás ya lo resolvió y está corriendo.\n";
        $md .= ">\n";
        $md .= $horas > 0
            ? "> **Si no contestas en {$horas} h**, Jarvis procede con la recomendación en los puntos marcados\n"
                . "> ♻️ *reversible* y lo deja registrado para que lo revises después. Los no reversibles esperan.\n\n"
            : "> Jarvis **no** procede solo en ninguno: todos esperan tu respuesta.\n\n";

        foreach ($puntos as $i => $p) {
            $n = $i + 1;
            $md .= "## {$n}. #{$p['id']} — {$p['title']}\n\n";
            $md .= "- **Módulo:** {$p['modulo']} · **Nivel:** {$p['nivel']}\n";
            $md .= "- **Qué hay que definir:** {$p['pregunta']}\n";
            if ($p['recomendacion']) {
                $md .= '- **Recomendación de Jarvis:** ' . $p['recomendacion']
                    . ($p['reversible'] ? "  ♻️ *reversible*" : '  ⚠️ *no reversible — espera tu respuesta*') . "\n";
            } else {
                $md .= "- **Recomendación de Jarvis:** — (no hay opción estructurada que recomendar)\n";
            }
            $md .= "\n";
        }

        // El doc vive fuera de git (estado de runtime) → el directorio puede no existir en un
        // checkout nuevo. Se crea al vuelo; la escritura sigue siendo best-effort (@).
        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        @file_put_contents($path, $md);

        return $path;
    }

    // =================================================================
    // 2. ESTIMACIÓN DE ESFUERZO (orientativa, nunca bloqueante)
    // =================================================================

    /**
     * Minutos estimados para un item. No rechaza nada por pasarse del estimado: solo alimenta la
     * Torre y el orden del reparto. Determinista: mismo item → mismo número.
     */
    public function estimarEsfuerzo(RoadmapItem $item): int
    {
        $cfg  = (array) config('circuito.jarvis.esfuerzo', []);
        $base = $cfg['base_por_nivel'][$item->nivel_riesgo] ?? ($cfg['base_sin_nivel'] ?? 45);

        $kbSpec = (mb_strlen((string) $item->description) + mb_strlen((string) $item->prompt)) / 1024;
        $extra  = (int) round($kbSpec * ($cfg['min_por_kb_spec'] ?? 8));

        return (int) min($base + $extra, $cfg['tope_minutos'] ?? 240);
    }

    /** Sella la estimación en el item (idempotente: no la re-escribe si ya la trae). */
    public function sellarEsfuerzo(RoadmapItem $item): int
    {
        if ($item->eta_minutos !== null) {
            return (int) $item->eta_minutos;
        }

        $eta = $this->estimarEsfuerzo($item);
        $item->forceFill(['eta_minutos' => $eta, 'eta_asignada_at' => now()])->save();

        return $eta;
    }

    /**
     * #895 — ¿Este item cabe en una vuelta, o hay que descomponerlo en sub-items ANTES de picar
     * código? La terminal corre esto como primer paso (via `circuito:cabida`).
     *
     * CONSERVADOR A PROPÓSITO: solo dice que NO cabe con evidencia dura — nunca con el bucket
     * heurístico de `EstimadorTiempo` (techo fijo por nivel de riesgo sin muestras reales, que
     * dispararía para casi cualquier item B/C sin decir nada útil). Tres señales, cualquiera basta:
     *   1. Empírica: `veces_timeouteo >= 1` — el item YA timeouteó antes, avanzó o no (#194: separado
     *      de `reanudaciones_timeout`, que solo cuenta reanudaciones CON avance y por eso es ciego
     *      al item que gira en vacío — justo el perfil que esta señal necesita detectar).
     *   2. Declarada (#193): `fasesExplicitasDeclaradas()` — el propio spec se enumera a sí mismo
     *      en >= `min_fases_explicitas` partes (`--- HIJO A ... ---`, `--- HIJO B ... ---`, …). No
     *      es una inferencia: es lo que el autor del spec ya escribió.
     *   3. Histórica: mediana real (`eta_metodo = 'historico'`, ≥3 muestras módulo+nivel) por
     *      encima del umbral configurado.
     * Sin ninguna señal → cabe (el estimado es orientativo, no un oráculo: por defecto no bloquea).
     *
     * Idempotente: si el item YA se descompuso (tiene sub-items, abiertos o cerrados), no vuelve a
     * evaluar — decir "cabe" aquí solo significa "no re-descompongas", el guard de paraguas del
     * modelo ya se encarga de que no se complete mientras le queden sub-items abiertos.
     *
     * @return array{cabe:bool, motivo:string, eta_segundos:?int}
     */
    public function caberEnVuelta(RoadmapItem $item): array
    {
        if ($item->yaFueDescompuesto()) {
            return ['cabe' => true, 'motivo' => 'ya_descompuesto', 'eta_segundos' => null];
        }

        // #1463 — dos casos en los que descomponer ya no es opción: no se pregunta, se trabaja por
        // bloques (un commit por bloque; si la vuelta se corta, el circuito la reanuda).
        $maxProf = (int) config('roadmap_externo.max_profundidad_creacion', 3);
        if ($maxProf > 0 && app(RoadmapIntakeService::class)->profundidadDesdeRaiz($item) >= $maxProf) {
            return ['cabe' => true, 'motivo' => 'profundidad_maxima_no_se_divide', 'eta_segundos' => null];
        }

        if ($this->ramaConCommitsPropios($item)) {
            return ['cabe' => true, 'motivo' => 'rama_con_commits_propios_continua', 'eta_segundos' => null];
        }

        if ((int) $item->veces_timeouteo >= 1) {
            return ['cabe' => false, 'motivo' => 'ya_timeouteo_antes', 'eta_segundos' => null];
        }

        $minFases = (int) config('circuito.jarvis.cabida.min_fases_explicitas', 3);
        if ($minFases > 0) {
            $fases = self::fasesExplicitasDeclaradas((string) $item->description . ' ' . (string) $item->prompt);
            if ($fases >= $minFases) {
                return ['cabe' => false, 'motivo' => 'spec_declara_fases_explicitas', 'eta_segundos' => null];
            }
        }

        $eta    = $this->circuito->estimarEtaTrabajo($item->modulo, $item->nivel_riesgo);
        $umbral = (int) config('circuito.jarvis.cabida.umbral_segundos', 480);

        // Se compara el estimado CRUDO, no el topado al techo de la vuelta (2026-08-26): topar aquí
        // volvería "cabe" a todo por construcción, que es justo lo contrario de lo que decide esto.
        $crudo = $eta['eta_crudo_segundos'] ?? $eta['eta_segundos'];

        if ($eta['eta_metodo'] === 'historico' && $crudo > $umbral) {
            return ['cabe' => false, 'motivo' => 'historico_excede_umbral', 'eta_segundos' => $crudo];
        }

        return ['cabe' => true, 'motivo' => 'sin_senal_de_riesgo', 'eta_segundos' => $crudo];
    }

    /**
     * #1463 — ¿la rama del item (o una `circuito/item-{id}-*` existente) ya trae commits que main
     * no tiene? Si sí, hay trabajo previo: se continúa desde ahí, no se descompone ni se rehace.
     */
    protected function ramaConCommitsPropios(RoadmapItem $item): bool
    {
        try {
            $ramas = [];
            if ($item->branch) {
                $ramas[] = (string) $item->branch;
            }
            $r = new \Symfony\Component\Process\Process(
                ['git', 'for-each-ref', '--format=%(refname:short)', 'refs/heads/circuito/item-' . (int) $item->id . '-*'],
                base_path()
            );
            $r->setTimeout(10)->run();
            if ($r->isSuccessful()) {
                $ramas = array_merge($ramas, array_filter(array_map('trim', explode("\n", $r->getOutput()))));
            }
            foreach (array_unique($ramas) as $rama) {
                $p = new \Symfony\Component\Process\Process(['git', 'rev-list', '--count', 'main..' . $rama], base_path());
                $p->setTimeout(10)->run();
                if ($p->isSuccessful() && (int) trim($p->getOutput()) > 0) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            return false;
        }

        return false;
    }

    /**
     * #193 — ¿el propio texto se enumera a sí mismo en varias partes con la MISMA etiqueta?
     * Detecta encabezados del formato ya usado en specs reales de este repo:
     * `--- HIJO A · título ---`, `--- HIJO B · título ---`, … (ver item #191, 5 hijos A-E).
     *
     * Devuelve el mayor número de enumeradores DISTINTOS vistos bajo una misma etiqueta (p.ej.
     * "HIJO" → {A,B,C,D,E} = 5). Etiquetas de sección fijas sin enumerador ("--- FUERA DE ALCANCE
     * ---", "--- CRITERIOS DE ACEPTACIÓN ---") no matchean: el segundo grupo exige un token de UNA
     * sola letra o 1-2 dígitos pegado a un delimitador, así que una palabra normal de la frase
     * ("DE", "ALCANCE"…) nunca cae ahí.
     *
     * PURA (solo regex, sin BD ni contenedor) para poder testear sin bootear Laravel — mismo
     * patrón que `opcionElegidaEsEscalar()`/`referenciasItemEnTexto()`.
     */
    public static function fasesExplicitasDeclaradas(string $texto): int
    {
        if ($texto === '' || ! preg_match_all(
            '/^-{2,}\s*([A-ZÁÉÍÓÚÑ][A-ZÁÉÍÓÚÑ\- ]{1,25}?)\s+([A-Z]|\d{1,2})\s*(?:[:·]|-{2,}|$)/mu',
            $texto,
            $matches,
            PREG_SET_ORDER
        )) {
            return 0;
        }

        $porEtiqueta = [];
        foreach ($matches as $m) {
            $etiqueta = mb_strtoupper(trim($m[1]));
            $porEtiqueta[$etiqueta][$m[2]] = true;
        }

        $max = 0;
        foreach ($porEtiqueta as $enumeradores) {
            $max = max($max, count($enumeradores));
        }

        return $max;
    }

    // =================================================================
    // 3. VERIFICACIÓN DE CIERRE
    // =================================================================

    /**
     * Criterios de aceptación COMUNES que Jarvis exige antes de dar por bueno un cierre. Los
     * específicos de cada item viven en su propio spec y los verifica la terminal.
     *
     * #1005 (#1003 §1/§2): `sin_ui` es el escape valve para items sin pantalla (migraciones,
     * refactors, tests) — exentos de `enlace_revision` SIEMPRE que traigan `sin_ui_motivo` (cómo se
     * comprobó en su lugar: el comando, el test, la consulta). Si SÍ hay `enlace_revision`, se
     * valida que el path resuelva contra el registro de rutas — un link con typo ya no pasa en
     * silencio.
     *
     * Devuelve ['ok' => bool, 'faltantes' => string[], 'bloqueantes' => string[]]. No muta nada:
     * decidir qué hacer con un cierre incompleto es del llamador.
     *
     * `bloqueantes` (#9990403) es una categoría aparte de `faltantes`: mientras que `faltantes` sigue
     * el rollout en dos fases de `cierre.bloquea` (solo-advertencia hasta que se active), un
     * `bloqueante` SIEMPRE frena el cierre — nace del incidente real #9990366, donde un item se marcó
     * `completado` sin rama de trabajo ni merge_commit (no produjo NADA) y el modo advertencia lo dejó
     * pasar. La regla distingue "no hizo el trabajo" de "el trabajo era no-código / ya estaba hecho"
     * exigiendo una justificación EXPLÍCITA (`cierre_sin_codigo_motivo`) para la segunda categoría —
     * sin rama, sin merge_commit y sin esa justificación, se rebota siempre.
     */
    public function verificarCierre(RoadmapItem $item): array
    {
        $cfg         = (array) config('circuito.jarvis.cierre', []);
        $faltantes   = [];
        $bloqueantes = [];

        // #9991034 — un PARAGUAS que cierra por cascada (el hook `static::saved` de RoadmapItem
        // pone `cierreParaguas=true` al cerrar su último sub-item) tiene su evidencia repartida en
        // los sub-items ya completados, no en sí mismo: exigirle rama/merge_commit propios es lo
        // que dejaba el deadlock (20 paraguas atascados, ejecutablesParalelo=0). Candado DOBLE a
        // propósito (igual que pide el spec del item): `cierreParaguas` lo pone SOLO esa cascada, y
        // aquí se reconfirma 0 hijos abiertos — así una HOJA real sin código sigue bloqueada.
        $cierraPorCascadaDeParaguas = $item->cierreParaguas && ! $item->tieneSubItemsAbiertos();

        if (! $cierraPorCascadaDeParaguas && empty($item->branch) && empty($item->merge_commit)) {
            if (trim((string) $item->cierre_sin_codigo_motivo) === '') {
                $bloqueantes[] = 'cierre sin rama de trabajo ni merge_commit, y sin justificación de '
                    . 'cierre-sin-código (usa cierre_sin_codigo_motivo si de verdad era investigación, '
                    . 'premisa incorrecta o duplicado ya entregado por otro item)';
            }
        }

        // #9990738 (q2, Fase 3) — item CON rama pero SIN merge_commit: el trabajo tiene código pero
        // nadie lo mergeó. Para nivel_riesgo==='C' esto ya lo intercepta el bloque (1) de
        // `RoadmapItem.php` ANTES de llegar aquí (reroutea a aprobado_irving+esperando_merge_irving,
        // registrado antes en `static::saving()` — el orden de registro importa), así que en la
        // práctica este bloqueante solo aplica a nivel A/B. NO se toca el bloqueante de arriba
        // (branch y merge_commit ambos vacíos, #9990403/#9990366) — es un caso distinto (sin rama en
        // absoluto).
        if (! empty($item->branch) && empty($item->merge_commit) && ! $item->sin_merge_esperado) {
            $bloqueantes[] = 'cierre con rama de trabajo pero sin merge_commit, y sin justificación de '
                . 'sin_merge_esperado — usa ese campo si el merge lo hace un humano aparte o el item '
                . 'no requiere merge';
        }

        if (($cfg['exige_reporte_coloquial'] ?? true) && trim((string) $item->reporte_coloquial) === '') {
            $faltantes[] = 'falta reporte_coloquial (qué cambió y dónde, en llano) — sin esto Irving no puede revisarlo';
        }

        if ($item->sin_ui) {
            if (trim((string) $item->sin_ui_motivo) === '') {
                $faltantes[] = 'marcado sin_ui pero sin sin_ui_motivo (cómo se comprobó, ya que no hay pantalla que enlazar)';
            }
        } elseif (($cfg['exige_enlace_revision'] ?? true) && trim((string) $item->enlace_revision) === '') {
            $faltantes[] = 'falta enlace_revision (la ruta REAL de la UI donde se ve el cambio) — o marcar sin_ui con su motivo si de verdad no hay pantalla';
        } elseif (($cfg['valida_enlace_resuelve'] ?? true) && ! $this->enlaceRevisionResuelve($item->enlace_revision)) {
            $faltantes[] = 'enlace_revision no resuelve contra el registro de rutas (¿typo en el path?)';
        }

        if ($item->tieneConsultaViva()) {
            $faltantes[] = 'cerró con una consulta a Jarvis todavía sin resolver';
        }

        return [
            'ok'          => $faltantes === [] && $bloqueantes === [],
            'faltantes'   => $faltantes,
            'bloqueantes' => $bloqueantes,
        ];
    }

    /**
     * #1005 (#1003 §2) — ¿el path que abre `enlace_revision` resuelve contra el registro de rutas?
     * El campo es texto libre coloquial ("/releases → pestaña X → botón Y"), no una URL pura, así
     * que solo se evalúa el PRIMER token si empieza con "/" (ruta web real). Si apunta a un archivo
     * o doc (`docs/...`, `file://...`) no hay ruta que resolver contra el router y se deja pasar —
     * esa validación de existencia de archivo queda fuera de alcance de este gate.
     */
    public function enlaceRevisionResuelve(?string $enlace): bool
    {
        $texto = trim((string) $enlace);
        if ($texto === '' || $texto[0] !== '/') {
            return true;
        }

        $primerToken = preg_split('/\s+/', $texto, 2)[0];
        $path        = '/' . ltrim(parse_url($primerToken, PHP_URL_PATH) ?: $primerToken, '/');

        try {
            app('router')->getRoutes()->match(\Illuminate\Http\Request::create($path, 'GET'));

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * #1008 (#1003 §6) — ¿el item que se está cerrando arrastra preguntas que SÍ necesitaban
     * decisión de Irving (`preguntas[].requiere_irving=true`) y se quedaron sin `opcion_elegida`?
     * Patrón confirmado en auditoría (26 casos, wt-3 2026-08-21): quedaban enterradas en el log
     * del item cerrado en vez de generar su propio seguimiento.
     *
     * PURA (no escribe), igual que `verificarCierre()`, para poder auditarla en seco.
     */
    public function preguntasSinResolver(RoadmapItem $item): array
    {
        $preguntas = is_array($item->preguntas) ? $item->preguntas : [];

        return array_values(array_filter($preguntas, function ($p) use ($item) {
            if (! is_array($p)) {
                return false;
            }

            $requiere = RoadmapItem::boolEstricto($p, 'requiere_irving') === true;
            $elegida  = trim((string) ($p['opcion_elegida'] ?? '')) !== '';

            return $requiere && ! $elegida && ! $this->elegidaEnAncestro($item, $p);
        }));
    }

    /**
     * #4468 — ¿algún ancestro (`origen_item_id`, máx. 5 saltos, con visitados) ya tiene esta misma
     * pregunta (texto con trim) con `opcion_elegida`? El seguimiento guarda una copia sin elegir.
     * Solo mira hacia arriba; PURA.
     */
    private function elegidaEnAncestro(RoadmapItem $item, array $pregunta): bool
    {
        $texto = trim((string) ($pregunta['pregunta'] ?? ''));
        if ($texto === '') {
            return false;
        }

        $actual    = $item;
        $visitados = [$item->id];

        for ($i = 0; $i < 5 && $actual->origen_item_id; $i++) {
            if (in_array($actual->origen_item_id, $visitados, true)) {
                break;
            }
            $padre = RoadmapItem::find($actual->origen_item_id);
            if (! $padre) {
                break;
            }
            $visitados[] = $padre->id;

            foreach ((is_array($padre->preguntas) ? $padre->preguntas : []) as $p) {
                if (is_array($p)
                    && trim((string) ($p['pregunta'] ?? '')) === $texto
                    && trim((string) ($p['opcion_elegida'] ?? '')) !== '') {
                    return true;
                }
            }
            $actual = $padre;
        }

        return false;
    }

    /**
     * #1823 (fase de #1796) — regla «opción recomendada (solo dev)» aplicada a los seguimientos de
     * #1008. Separa las preguntas sin resolver en las que se resuelven solas con su opción
     * recomendada (interruptor ON, no frontera dura, hay opción `recomendada`) y las que siguen
     * yendo a Irving. Interruptor apagado = todo va a Irving (comportamiento anterior). PURA salvo
     * por leer el interruptor.
     *
     * @return array{resueltas:array<int,array>,pendientes:array<int,array>}
     */
    public function resolverConOpcionRecomendada(RoadmapItem $item, array $sinResolver): array
    {
        if ($sinResolver === [] || ! app(RoadmapCircuitoService::class)->opcionRecomendadaDev()) {
            return ['resueltas' => [], 'pendientes' => array_values($sinResolver)];
        }

        $clasificador = new FronteraDuraClassifier();
        $resueltas = [];
        $pendientes = [];

        foreach ($sinResolver as $p) {
            $texto = trim($item->title . ' ' . ($p['pregunta'] ?? '') . ' ' . implode(' ', array_map(
                fn ($o) => is_array($o) ? (string) ($o['texto'] ?? '') : '',
                (array) ($p['opciones'] ?? [])
            )));
            $rec = null;
            foreach ((array) ($p['opciones'] ?? []) as $i => $o) {
                if (is_array($o) && RoadmapItem::boolEstricto($o, 'recomendada') === true) {
                    $rec = [(string) ($o['clave'] ?? ('opcion_' . ($i + 1))), (string) ($o['texto'] ?? '')];
                    break;
                }
            }

            if ($rec === null || $clasificador->clasificar([], $texto)['frontera']) {
                $pendientes[] = $p;
                continue;
            }

            $p['opcion_elegida'] = $rec[0];
            $p['_texto_elegido'] = $rec[1];
            $resueltas[] = $p;
        }

        return ['resueltas' => $resueltas, 'pendientes' => $pendientes];
    }

    /**
     * #753 — corta la cadena de seguimientos idénticos (#218→#733→#741→#753…). El generador de
     * abajo lee `preguntas[]` del padre en el mismo `saving()` en que se cierra: si quien cerró el
     * padre respondió la pregunta en prosa (`reporte_coloquial`) pero no reflejó esa respuesta en
     * `preguntas[].opcion_elegida`, se genera un hijo idéntico ya-respondido. Eso se repitió 3 veces
     * seguidas sobre la MISMA pregunta textual — el propio `docs/inventario-seguimiento-733-item-741-verificacion.md`
     * anotó que a la tercera repetición valía la pena frenar el mecanismo en vez de seguir generando
     * hijos. Camina la cadena `origen_item_id` contando cuántos ancestros ya cargan la misma
     * pregunta (texto exacto, trim); a partir de `$max` generaciones, deja de crear hijos nuevos
     * (el ítem que se está cerrando ya trae la respuesta real — ver su `reporte_coloquial` — así que
     * no hay nada nuevo que perder).
     */
    public function cadenaSeguimientoRepetida(RoadmapItem $item, array $pregunta, int $max = 3): bool
    {
        $texto = trim((string) ($pregunta['pregunta'] ?? ''));
        if ($texto === '') {
            return false;
        }

        $actual      = $item;
        $generaciones = 0;
        $visitados    = [];

        while ($actual && $actual->origen_item_id && ! in_array($actual->id, $visitados, true)) {
            $visitados[] = $actual->id;

            $padre = RoadmapItem::find($actual->origen_item_id);
            if (! $padre) {
                break;
            }

            $preguntasPadre = is_array($padre->preguntas) ? $padre->preguntas : [];
            $coincide       = collect($preguntasPadre)->contains(
                fn ($p) => is_array($p) && trim((string) ($p['pregunta'] ?? '')) === $texto
            );

            if (! $coincide) {
                break;
            }

            $generaciones++;
            if ($generaciones >= $max) {
                return true;
            }

            $actual = $padre;
        }

        return false;
    }

    /**
     * #1008 — crea el sub-item de seguimiento (mismo mecanismo que `circuito:sub-item` /
     * `RoadmapIntakeService::crear`, sin pasar por ahí porque ya estamos dentro del `saving()` del
     * padre) para que la(s) pregunta(s) sin resolver no queden enterradas. Nace DIRECTO en la
     * bandeja de Irving (`requiere_irving`, no `pendiente_revision`): no es trabajo nuevo que el
     * revisor tenga que triajear desde cero, es la MISMA decisión que ya estaba pendiente cuando el
     * padre se cerró — heredando su módulo y nivel_riesgo.
     */
    public function generarSeguimientoPreguntas(RoadmapItem $item, array $sinResolver): RoadmapItem
    {
        $lista = collect($sinResolver)
            ->map(fn ($p) => '- ' . trim((string) ($p['pregunta'] ?? '(sin texto)')))
            ->implode("\n");

        $hijo                      = new RoadmapItem();
        $hijo->title               = mb_substr("Seguimiento: pregunta sin resolver de #{$item->id}", 0, 255);
        $hijo->description         = "El item #{$item->id} («{$item->title}») se cerró con "
            . count($sinResolver) . ' pregunta(s) que requerían decisión de Irving y quedaron sin '
            . "opción elegida:\n\n{$lista}\n\nVer el item padre para el detalle completo (opciones, "
            . 'confianza, reversibilidad) de cada pregunta.';
        $hijo->modulo              = $item->modulo;
        $hijo->origen_item_id      = $item->id;
        $hijo->nivel_riesgo        = $item->nivel_riesgo;
        $hijo->nivel_riesgo_origen = $item->nivel_riesgo_origen;
        $hijo->preguntas           = array_values($sinResolver);
        $hijo->estado_aprobacion   = 'requiere_irving';
        $hijo->status              = 'pending';
        $hijo->log                 = [[
            'ts'     => now()->toIso8601String(),
            'por'    => self::NOMBRE,
            'evento' => 'item_creado',
            'via'    => 'interno',
            'padre'  => $item->id,
            'motivo' => 'Auto-generado al cerrar el padre con preguntas sin resolver (#1008).',
        ]];
        $hijo->save();

        $this->reportes->append(
            $hijo,
            self::NOMBRE,
            'nota',
            "Seguimiento de #{$item->id}: " . count($sinResolver) . ' pregunta(s) sin resolver al cerrar el padre.',
            null,
            ['padre' => $item->id]
        );

        return $hijo;
    }

    // =================================================================
    // 4. DIAGNÓSTICO DEL REPARTO (invariantes que Jarvis vigila)
    // =================================================================

    /**
     * Verifica las invariantes del reparto que el encargo exige, LEYENDO el estado real (no lo
     * cambia). Es lo que hace comprobable que "ninguna terminal está ociosa habiendo cola" y que
     * "dos items del mismo módulo no corren a la vez".
     */
    public function diagnostico(): array
    {
        $enVuelo = RoadmapItem::where('estado_aprobacion', 'en_progreso')
            ->get(['id', 'title', 'modulo', 'worker_sid', 'claimed_at', 'eta_minutos']);

        // Módulos con más de un item en vuelo = falla de serialización.
        $dobles = $enVuelo->filter(fn ($i) => filled($i->modulo))
            ->groupBy('modulo')->filter(fn ($g) => $g->count() > 1)
            ->map(fn ($g, $m) => ['modulo' => $m, 'ids' => $g->pluck('id')->all()])
            ->values()->all();

        $cola      = $this->circuito->ejecutablesParalelo([], 100);
        $n         = $this->circuito->getParalelismo();
        $ocupadas  = $enVuelo->pluck('worker_sid')->filter()->unique()->count();
        $libres    = max(0, $n - $ocupadas);

        return [
            'terminales'          => ['total' => $n, 'ocupadas' => $ocupadas, 'libres' => $libres],
            'en_vuelo'            => $enVuelo->map(fn ($i) => [
                'id' => (int) $i->id, 'modulo' => $i->modulo, 'terminal' => $i->worker_sid,
                'terminal_nombre' => $this->circuito->nombreWorker($i->worker_sid),
                'desde' => optional($i->claimed_at)->toIso8601String(), 'eta_min' => $i->eta_minutos,
            ])->values()->all(),
            'cola_ejecutable'     => count($cola),
            'colisiones_modulo'   => $dobles,
            'consultas_vivas'     => RoadmapItem::conConsultaViva()->count(),
            // La invariante del encargo: si hay cola aprobada, no debería quedar terminal ociosa.
            // (El scheduler corre cada minuto, así que un desfase de <60s es normal, no una falla.)
            'ocio_con_cola'       => $libres > 0 && count($cola) > 0,
            'pausado'             => $this->circuito->isPaused(),
        ];
    }

    /**
     * Barrida del loop: resuelve consultas que quedaron colgadas (la terminal murió o se le acabó
     * el turno después de preguntar) y sella estimaciones faltantes. Idempotente.
     */
    public function tick(bool $apply = true): array
    {
        if (! config('circuito.jarvis.enabled', true)) {
            return ['saltado' => 'jarvis deshabilitado'];
        }
        // Kill switch: en pausa Jarvis no decide nada, igual que el autopilot.
        if ($this->circuito->isPaused()) {
            return ['saltado' => 'circuito en pausa'];
        }

        $resueltas = [];
        foreach (RoadmapItem::conConsultaViva()->limit(20)->get() as $item) {
            $veredicto = $this->evaluar($item, (string) $item->consulta_supervisor, (array) $item->consulta_opciones);
            if ($apply) {
                $veredicto['decision'] === 'escalado'
                    ? $this->escalar($item, $veredicto, (string) $item->consulta_supervisor_sid)
                    : $this->responder($item, $veredicto, (string) $item->consulta_supervisor_sid);
            }
            $resueltas[] = ['item' => (int) $item->id, 'decision' => $veredicto['decision']];
        }

        $sellados = 0;
        if ($apply) {
            foreach (RoadmapItem::whereNull('eta_minutos')->elegibleParaPool()
                ->whereIn('estado_aprobacion', ['aprobado_claude', 'aprobado_revisor', 'aprobado_irving', 'en_progreso'])
                ->limit(30)->get() as $item) {
                $this->sellarEsfuerzo($item);
                $sellados++;
            }
        }

        // #625 — seguimiento del avance: vueltas vacías y reclamos fantasma.
        $avance = [];
        try {
            $avance = app(AvanceService::class)->barrer($apply);
        } catch (\Throwable $e) {
            Log::warning('JARVIS avance falló: ' . $e->getMessage());
        }

        return ['consultas_resueltas' => $resueltas, 'esfuerzos_sellados' => $sellados, 'avance' => $avance];
    }
}
