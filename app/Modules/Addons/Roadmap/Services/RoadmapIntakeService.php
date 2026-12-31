<?php

namespace App\Modules\Addons\Roadmap\Services;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * TORRE V2 — PUNTO ÚNICO de alta de items en la Hoja de Ruta.
 *
 * Lo usan las tres vías que ahora pueden crear trabajo, para que las tres pasen por los MISMOS
 * candados:
 *   - la API externa (Cowork define el qué),
 *   - las terminales (sub-items de seguimiento cuando un item resulta ser multi-fase),
 *   - Jarvis (descomposición de un item grande al repartir).
 *
 * CANDADO CENTRAL: un item creado NACE SIN APROBAR (`pendiente_revision`) pase lo que pase. Crear
 * y aprobar son dos actos separados: quien crea no puede darse permiso de ejecución en el mismo
 * lazo. El triaje sigue siendo del revisor/autopilot, exactamente como con cualquier item.
 */
class RoadmapIntakeService
{
    public function __construct(private RoadmapReportService $reportes)
    {
    }

    /** #2099 — únicos estados con los que puede NACER un item dado de alta desde fuera. */
    public const ESTADOS_ALTA_EXTERNA = ['pendiente_revision', 'requiere_irving'];

    /** #2099 — clases de item que se pueden dar de alta desde fuera. */
    public const TIPOS_ALTA_EXTERNA = ['manual', 'hallazgo', 'respuesta'];

    /** #2099 — campos del alta externa, compartidos por la API externa y el conector MCP. */
    public function reglasAltaExterna(): array
    {
        return [
            'title'             => ['required', 'string', 'max:255'],
            'description'       => ['sometimes', 'nullable', 'string', 'max:20000'],
            'prompt'            => ['sometimes', 'nullable', 'string', 'max:20000'],
            'modulo'            => ['sometimes', 'nullable', 'string', 'max:100'],
            'nivel_riesgo'      => ['sometimes', 'nullable', 'string', 'in:' . implode(',', RoadmapItem::NIVELES_RIESGO)],
            'tipo'              => ['sometimes', 'nullable', 'string', 'in:' . implode(',', self::TIPOS_ALTA_EXTERNA)],
            'estado_aprobacion' => ['sometimes', 'nullable', 'string', 'in:' . implode(',', self::ESTADOS_ALTA_EXTERNA)],
            'origen_item_id'    => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }

    /** #2099 — acepta los nombres en español (`titulo`, `descripcion`) además de los de siempre. */
    public function aliasAlta(array $datos): array
    {
        foreach (['titulo' => 'title', 'descripcion' => 'description'] as $alias => $campo) {
            if (array_key_exists($alias, $datos) && ! array_key_exists($campo, $datos)) {
                $datos[$campo] = $datos[$alias];
            }
            unset($datos[$alias]);
        }

        return $datos;
    }

    /** Un alta externa necesita decir QUÉ hay que hacer: descripción o plan. */
    public function sinContenido(array $datos): bool
    {
        return trim((string) ($datos['description'] ?? '')) === ''
            && trim((string) ($datos['prompt'] ?? '')) === '';
    }

    /** Freno de mano: un lazo descontrolado del otro lado no puede inundar la Hoja de Ruta. Null = hay cupo. */
    public function topeDiarioExterno(): ?string
    {
        $tope = (int) config('roadmap_externo.max_items_dia', 60);
        $hoy  = RoadmapItem::where('created_at', '>=', now()->startOfDay())
            ->where('log', 'like', '%"via":"externo"%')->count();
        if ($tope <= 0 || $hoy < $tope) {
            return null;
        }

        return "Tope diario de alta externa alcanzado ({$hoy}/{$tope}). Se reinicia mañana; "
            . 'súbelo con ROADMAP_EXTERNAL_MAX_ITEMS_DIA si es intencional.';
    }

    /** Explica al emisor cómo quedó su alta. */
    public function avisoAlta(RoadmapItem $item, ?string $nivelDeclarado): string
    {
        $aviso = "El item nace en {$item->estado_aprobacion} con nivel {$item->nivel_riesgo}: crear no aprueba.";
        if ($nivelDeclarado !== null && $nivelDeclarado !== $item->nivel_riesgo) {
            $aviso .= " Se pidió nivel {$nivelDeclarado}: desde fuera no se puede bajar de B y una "
                . 'frontera dura lo sube a C.';
        }

        return $aviso;
    }

    /** Item ABIERTO con el mismo título normalizado (mayúsculas, acentos y espacios no cuentan). */
    public function abiertoConMismoTitulo(string $title): ?RoadmapItem
    {
        $buscado = RoadmapDuplicadoService::normalizar($title);
        $abiertos = RoadmapItem::query()
            ->whereNotIn('estado_aprobacion', ['completado', 'cancelado', 'rechazado'])
            ->whereNotIn('status', ['done', 'cancelled'])
            ->whereNull('archivado_at')
            ->select(['id', 'title']);

        foreach ($abiertos->cursor() as $candidato) {
            if (RoadmapDuplicadoService::normalizar((string) $candidato->title) === $buscado) {
                return RoadmapItem::find($candidato->id);
            }
        }

        return null;
    }

    /**
     * Crea un item. Devuelve el item ya persistido.
     *
     * @param  array   $datos   title (req), description, prompt, modulo, nivel_riesgo, priority,
     *                          origen_item_id, target_version, tipo, estado_aprobacion
     * @param  string  $autor   quién lo crea: 'claude-cowork' | 'wt-3' | 'jarvis' | 'claude-code'
     * @param  bool    $interno true si el autor corre ON-BOX (terminal/Jarvis/CC). Decide cómo se
     *                          sella `nivel_riesgo_origen`, del que depende el guard #260: un nivel
     *                          A de origen externo nunca habilita `aprobado_claude`.
     */
    public function crear(array $datos, string $autor, bool $interno): RoadmapItem
    {
        $title = trim((string) ($datos['title'] ?? ''));
        if ($title === '') {
            throw new InvalidArgumentException('El item necesita un título.');
        }

        // CIRC-05 pieza A (#9990946) — idempotencia: un reintento con la MISMA clave_externa
        // devuelve el item ya existente tal cual (sin `save()`, `wasRecentlyCreated` queda en
        // false) en vez de duplicarlo. El llamador (ej. RoadmapExternalController) distingue
        // hallazgo de alta nueva revisando `$item->wasRecentlyCreated`.
        $claveExterna = $this->recorta($datos['clave_externa'] ?? null, 191);
        if ($claveExterna !== null) {
            $existente = RoadmapItem::where('clave_externa', $claveExterna)->first();
            if ($existente) {
                return $existente;
            }
        }

        // #2099 — alta externa: mismo título que un item abierto = no se duplica, se devuelve ese
        // (`wasRecentlyCreated` en false, igual que con `clave_externa`).
        if (! $interno && ($mismo = $this->abiertoConMismoTitulo(mb_substr($title, 0, 255)))) {
            return $mismo;
        }

        $tipo = $interno ? null : ($datos['tipo'] ?? null);
        if ($tipo === 'respuesta' && empty($datos['origen_item_id'])) {
            throw new InvalidArgumentException("Un item tipo='respuesta' necesita origen_item_id.");
        }
        $estado = $interno ? null : ($datos['estado_aprobacion'] ?? null);
        if ($estado !== null && ! in_array($estado, self::ESTADOS_ALTA_EXTERNA, true)) {
            throw new InvalidArgumentException(
                "estado_aprobacion '{$estado}' no permitido al crear: solo " . implode(' o ', self::ESTADOS_ALTA_EXTERNA) . '.'
            );
        }

        $padre = null;
        if (! empty($datos['origen_item_id'])) {
            $padre = RoadmapItem::find((int) $datos['origen_item_id']);
            if (! $padre) {
                throw new InvalidArgumentException(
                    "El item padre #{$datos['origen_item_id']} no existe."
                );
            }

            // CIRC-05 pieza B (#9990947) — freno contra cadenas de sub-items de seguimiento
            // sin fin: si el padre ya está a la profundidad máxima permitida desde su raíz,
            // no se persiste nada.
            $maxProfundidad = (int) config('roadmap_externo.max_profundidad_creacion', 3);
            $profundidadPadre = $this->profundidadDesdeRaiz($padre);
            if ($profundidadPadre >= $maxProfundidad) {
                throw new InvalidArgumentException(
                    "No se puede crear: el padre #{$padre->id} ya está a profundidad máxima "
                    . "({$maxProfundidad}) desde su raíz."
                );
            }
        }

        // El valor tal cual lo mandó quien crea (se conserva en el log para auditoría).
        // La vía INTERNA (terminal/Jarvis/CC) fija el nivel que declare. La EXTERNA nunca baja del
        // default B (CIRC-05 pieza C, #9990948): un B o C declarado se respeta y un A se guarda como
        // B, porque el autopilot aprueba los A sin mirar su origen (#2099).
        $nivelDeclarado = $datos['nivel_riesgo'] ?? null;
        if ($nivelDeclarado !== null && ! in_array($nivelDeclarado, RoadmapItem::NIVELES_RIESGO, true)) {
            throw new InvalidArgumentException("nivel_riesgo inválido '{$nivelDeclarado}' (A, B o C).");
        }
        $nivel = $interno ? $nivelDeclarado : ($nivelDeclarado === 'C' ? 'C' : 'B');

        $prioridad = $datos['priority'] ?? null;
        if ($prioridad !== null && ! in_array($prioridad, ['alta', 'media', 'baja'], true)) {
            throw new InvalidArgumentException("priority inválida '{$prioridad}' (alta, media o baja).");
        }

        $item = new RoadmapItem();
        $item->title       = mb_substr($title, 0, 255);
        $item->description = $this->recorta($datos['description'] ?? null, 20000);
        $item->prompt      = $this->recorta($datos['prompt'] ?? null, 20000);
        // `modulo` es texto libre y con drift conocido (#526): se hereda del padre cuando el que
        // crea no lo declara, que es lo correcto para un sub-item de seguimiento.
        $item->modulo         = $this->recorta($datos['modulo'] ?? $padre?->modulo, 100);
        $item->target_version = $this->recorta($datos['target_version'] ?? null, 20);
        // #214 — mismo patrón que `modulo`: si quien crea no declara priority, hereda la del padre
        // (un sub-item de un item `alta` no debe degradar a NULL en la cola solo por descomponerse).
        $item->priority       = $prioridad ?? $padre?->priority;
        $item->origen_item_id = $padre?->id;
        $item->clave_externa  = $claveExterna;

        // El origen queda 'externo' cuando el nivel lo declaró quien llama desde fuera: el guard
        // #260 impide entonces que ese item pase a `aprobado_claude` por la misma vía.
        $item->nivel_riesgo = $nivel;
        if ($nivel !== null) {
            $item->nivel_riesgo_origen = (! $interno && $nivelDeclarado !== null) ? 'externo' : 'interno';
        }

        // Alta EXTERNA: el bloque "Canal de respuesta (obligatorio)" va al final de la descripción y
        // del plan (#9990960, #2099); si solo llegó uno de los dos, sirve para ambos. Las altas
        // internas no cambian: ya operan dentro del propio circuito.
        if (! $interno) {
            $descripcion = (string) ($item->description ?? $item->prompt);
            $plan        = (string) ($item->prompt ?? $item->description);
            $item->description = RoadmapItem::conCanalDeRespuesta($descripcion);
            $item->prompt      = RoadmapItem::conCanalDeRespuesta($plan);
            $item->tipo        = $tipo ?? 'manual';
        }

        // CANDADO: nace sin aprobar, siempre. Lo único elegible es dejarlo esperando a Irving
        // (pedido externo, respuesta o nivel C).
        $exigeIrving = ! $interno && ($estado === 'requiere_irving' || $tipo === 'respuesta' || $nivel === 'C');
        $item->estado_aprobacion = $exigeIrving ? 'requiere_irving' : 'pendiente_revision';
        $item->status            = 'pending';

        $item->log = [[
            'ts'      => now()->toIso8601String(),
            'por'     => $autor,
            'evento'  => 'item_creado',
            'via'     => $interno ? 'interno' : 'externo',
            'padre'   => $padre?->id,
        ]];

        // #1815 (fase 1 de #1797) — validación determinista de completitud (sin IA), con interruptor.
        // Solo el módulo vacío marca «incompleto» (el título ya se rechaza arriba); el resto solo advierte.
        $completitud = $this->evaluarCompletitud($item);
        if ($completitud['incompleto']) {
            $item->motivo_espera  = 'intake_incompleto';
            $item->motivo_bloqueo = $completitud['motivo'];
        }
        if ($completitud['incompleto'] || $completitud['advertencias']) {
            $log = $item->log ?? [];
            $log[] = [
                'ts' => now()->toIso8601String(), 'por' => $autor,
                'evento' => $completitud['incompleto'] ? 'intake_incompleto' : 'intake_advertencia',
                'detalle' => $completitud['incompleto'] ? $completitud['motivo'] : implode(' ', $completitud['advertencias']),
            ];
            $item->log = $log;
        }

        // #4184 — validador ligero de la guía de items autoejecutables: solo advierte en el log.
        try {
            $adv = app(ValidadorItemService::class)->validar($item->only(['title', 'description', 'prompt', 'modulo', 'nivel_riesgo']));
            if ($adv) {
                $log = $item->log ?? [];
                $log[] = ['ts' => now()->toIso8601String(), 'por' => $autor, 'evento' => 'validador_guia_advertencia', 'detalle' => implode(' | ', $adv)];
                $item->log = $log;
            }
        } catch (\Throwable $e) {
            Log::warning('validador-item-fallo', ['error' => $e->getMessage()]);
        }

        $item->save();

        if (! $interno && $item->nivel_riesgo !== 'C') {
            $this->endurecerPorFrontera($item, $exigeIrving);
        }

        $this->reportes->append(
            $item,
            $autor,
            'nota',
            $padre
                ? "Item creado como sub-item de seguimiento de #{$padre->id}."
                : 'Item creado en la Hoja de Ruta.',
            null,
            ['via' => $interno ? 'interno' : 'externo', 'padre' => $padre?->id, 'nivel_declarado' => $nivelDeclarado, 'nivel_aplicado' => $item->nivel_riesgo]
        );

        Log::channel('roadmap_externo')->info('item-creado', [
            'id' => $item->id, 'por' => $autor, 'via' => $interno ? 'interno' : 'externo',
            'padre' => $padre?->id, 'modulo' => $item->modulo, 'nivel_declarado' => $nivelDeclarado, 'nivel_aplicado' => $item->nivel_riesgo,
        ]);

        // `refresh()` conserva `wasRecentlyCreated`, que es como el llamador distingue alta de dedupe.
        return $item->refresh();
    }

    /**
     * #2099 — un alta externa ya trae nivel, así que el triaje de nivel null (#419) no la vería.
     * Se corre aquí: si toca una frontera dura sigue el MISMO camino del triaje (con su válvula de
     * contexto); si no, se queda como estaba. Solo puede endurecer; si falla, no tumba el alta.
     */
    private function endurecerPorFrontera(RoadmapItem $item, bool $exigeIrving): void
    {
        try {
            $revisor = app(RevisorService::class);
            $triaje  = $revisor->triarNivelNull($item);
            if (($triaje['nivel'] ?? null) !== 'C') {
                return;
            }

            $origen = $item->nivel_riesgo_origen;
            $revisor->aplicarTriajeNull($item, $triaje);

            $item->refresh();
            $item->nivel_riesgo_origen = $origen;
            if ($exigeIrving) {
                $item->estado_aprobacion = 'requiere_irving';
            }
            $item->save();
        } catch (\Throwable $e) {
            Log::channel('roadmap_externo')->warning('triaje-alta-externa-fallo', [
                'item' => $item->id, 'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * #1815 — ¿nace completo? Determinista. Incompleto = falta título o módulo (con el interruptor
     * `circuito.intake_completitud.enabled` en ON). Descripción/plan vacíos solo generan advertencia.
     *
     * @return array{incompleto:bool, motivo:?string, advertencias:array<int,string>}
     */
    public function evaluarCompletitud(RoadmapItem $item): array
    {
        $r = ['incompleto' => false, 'motivo' => null, 'advertencias' => []];
        if (! config('circuito.intake_completitud.enabled', true)) {
            return $r;
        }
        $faltan = [];
        if (trim((string) $item->title) === '') {
            $faltan[] = 'título';
        }
        if (trim((string) $item->modulo) === '') {
            $faltan[] = 'módulo';
        }
        if ($faltan) {
            $r['incompleto'] = true;
            $r['motivo'] = 'Intake incompleto: falta ' . implode(' y ', $faltan) . '.';
        }
        if (trim((string) $item->description) === '' && trim((string) $item->prompt) === '') {
            $r['advertencias'][] = 'Sin descripción ni plan: se completa por defecto desde el título.';
        }

        return $r;
    }

    /**
     * Profundidad de $item contando desde su raíz (raíz sin origen_item_id = 1, cada
     * sub-item de seguimiento suma un nivel). El tope de 50 iteraciones es SOLO una guarda
     * anti-bucle-infinito por datos corruptos (cadena cíclica), NO el límite de negocio
     * (ese es `max_profundidad_creacion`).
     */
    /** Público (#1463): `JarvisService::caberEnVuelta()` lo usa para saber si el item ya no se puede dividir. */
    public function profundidadDesdeRaiz(RoadmapItem $item): int
    {
        $profundidad = 1;
        $actual = $item;

        while ($actual->origen_item_id && $profundidad < 50) {
            $siguiente = RoadmapItem::find($actual->origen_item_id);
            if (! $siguiente) {
                break;
            }
            $actual = $siguiente;
            $profundidad++;
        }

        return $profundidad;
    }

    private function recorta($valor, int $max): ?string
    {
        $valor = $valor === null ? null : trim((string) $valor);

        return ($valor === null || $valor === '') ? null : mb_substr($valor, 0, $max);
    }
}
