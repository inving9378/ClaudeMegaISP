<?php

namespace App\Modules\Addons\Roadmap\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Models\RoadmapItemReport;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use App\Modules\Addons\Roadmap\Services\RoadmapIntakeService;
use App\Modules\Addons\Roadmap\Services\RoadmapReportService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * CIRCUITO DE MEJORA CONTINUA — acceso externo sin login (Parte 1.2)
 *
 * Claude Cowork corre FUERA de esta red y revisa la Hoja de Ruta desde internet.
 * La hoja contiene debilidades del sistema → JAMÁS abierta sin token.
 *
 * - GET  /api/roadmap-externo/{token}                → lectura completa (manual + items)
 * - POST /api/roadmap-externo/{token}/item/{id}      → escritura ACOTADA (3 campos)
 *
 * Sin sesión, sin cookies (rutas fuera del grupo `web`). Token en el path,
 * comparado con hash_equals (timing-safe). Cada acceso se audita en el canal
 * `roadmap_externo`. Rutas fuera de menús y del sitemap.
 */
class RoadmapExternalController extends Controller
{
    // La lógica de negocio (queries, serialización, allowlist y guards) vive en el
    // servicio compartido; este controller solo aporta el transporte token-en-path,
    // la validación de parámetros y la presentación (leyenda/ayuda/manual).
    public function __construct(
        private RoadmapCircuitoService $svc,
        private RoadmapIntakeService $intake,
        private RoadmapReportService $reportes,
    ) {
    }

    /**
     * GET /api/roadmap-externo/{token}
     *
     * El fetcher de Cowork trunca respuestas largas y el manual (134 KB) tapaba los
     * items. Por eso la respuesta se modela por MODOS (mismo token, mismos guards):
     *  - ?id=N          → detalle COMPLETO de un item.
     *  - ?solo=manual   → solo el manual + leyenda (la respuesta pesada, bajo demanda).
     *  - ?solo=items    → solo la lista compacta (filtrada/paginada), sin resumen ni manual.
     *  - (default)      → resumen (conteos) + leyenda + lista compacta paginada. SIN manual.
     * Filtros combinables: ?estado= ?nivel= ?modulo=  · Paginación: ?page= ?per_page=.
     */
    public function index(Request $request, string $token): JsonResponse
    {
        if (! $this->tokenOk($token, (string) config('roadmap_externo.read_token'))) {
            return $this->deny($request, 'GET', $token);
        }

        // Whitelist + enums de TODOS los parámetros (nada de SQL crudo con input externo).
        $p = $this->validateExternal($request, [
            'solo'     => ['sometimes', 'string', 'in:manual,items'],
            'id'       => ['sometimes', 'integer', 'min:1'],
            'estado'   => ['sometimes', 'string', 'in:' . implode(',', RoadmapItem::ESTADOS_APROBACION)],
            'nivel'    => ['sometimes', 'string', 'in:' . implode(',', RoadmapItem::NIVELES_RIESGO)],
            'modulo'   => ['sometimes', 'string', 'max:100'],
            'page'     => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        // ── Detalle completo de UN item (?id=N) ──
        if (isset($p['id'])) {
            return $this->respondItem($request, 'GET', (int) $p['id']);
        }

        // ── Solo el manual (respuesta pesada, bajo demanda) ──
        if (($p['solo'] ?? null) === 'manual') {
            $this->audit($request, 'GET', 'ok', ['modo' => 'manual']);
            return response()->json([
                'generated_at'     => now()->toIso8601String(),
                'manual_criterios' => $this->manualCriterios(),
                'leyenda'          => $this->leyenda(),
            ]);
        }

        // ── Lista compacta (default y ?solo=items): filtros + paginación ──
        $page    = (int) ($p['page'] ?? 1);
        $perPage = (int) ($p['per_page'] ?? 50);
        $payload = $this->buildList($p['estado'] ?? null, $p['nivel'] ?? null, $p['modulo'] ?? null, $page, $perPage, ($p['solo'] ?? null) !== 'items');

        $this->audit($request, 'GET', 'ok', ['modo' => $p['solo'] ?? 'default', 'filtros' => $payload['filtros_aplicados'], 'page' => $page]);

        return response()->json($payload);
    }

    /**
     * GET /api/roadmap-externo/{token}/item/{id}  — DETALLE por PATH (lectura).
     * El fetcher de Cowork descarta el query string, así que ?id=N no le sirve; esta
     * variante path-based es a prueba de cualquier fetcher. Mismo token de lectura.
     */
    public function showItem(Request $request, string $token, int $id): JsonResponse
    {
        if (! $this->tokenOk($token, (string) config('roadmap_externo.read_token'))) {
            return $this->deny($request, 'GET-ITEM', $token);
        }
        return $this->respondItem($request, 'GET-ITEM', $id);
    }

    /**
     * GET /api/roadmap-externo/{token}/q/{estado}/{nivel}/{page}/{perpage}
     * Lista FILTRADA por PATH (a prueba de fetchers que descartan el query string).
     * Cualquier segmento acepta "-" como comodín. Ej: /q/pendiente_revision/A/1/50,
     * /q/-/B/2/50. Mismas validaciones whitelist/enums; segmento inválido → 422.
     */
    public function queryPath(Request $request, string $token, string $estado, string $nivel, string $page, string $perpage): JsonResponse
    {
        if (! $this->tokenOk($token, (string) config('roadmap_externo.read_token'))) {
            return $this->deny($request, 'GET-Q', $token);
        }

        // "-" = comodín (sin filtro).
        $estado = $estado === '-' ? null : $estado;
        $nivel  = $nivel === '-' ? null : $nivel;

        // Mismas whitelist/enums que el query string (nada de SQL crudo), vía Request sintético.
        $v = $this->validateExternal(new Request([
            'estado' => $estado, 'nivel' => $nivel, 'page' => $page, 'perpage' => $perpage,
        ]), [
            'estado'  => ['nullable', 'string', 'in:' . implode(',', RoadmapItem::ESTADOS_APROBACION)],
            'nivel'   => ['nullable', 'string', 'in:' . implode(',', RoadmapItem::NIVELES_RIESGO)],
            'page'    => ['required', 'integer', 'min:1'],
            'perpage' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $payload = $this->buildList($estado, $nivel, null, (int) $v['page'], (int) $v['perpage'], true);

        $this->audit($request, 'GET-Q', 'ok', ['filtros' => $payload['filtros_aplicados'], 'page' => (int) $v['page']]);

        return response()->json($payload);
    }

    /** Respuesta de detalle de un item (compartida por ?id=N y el path /item/{id}). */
    private function respondItem(Request $request, string $verb, int $id): JsonResponse
    {
        $item = RoadmapItem::find($id);
        if (! $item) {
            $this->audit($request, $verb, 'not_found', ['id' => $id]);
            return response()->json(['error' => 'Item no encontrado'], 404);
        }
        $this->audit($request, $verb, 'ok', ['modo' => 'detalle', 'id' => $id]);
        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'item'         => $this->svc->serialize($item),
        ]);
    }

    /**
     * Construye la lista compacta (filtros + paginación) para index()/queryPath().
     * El NÚCLEO (filtros/meta/items) lo produce el servicio compartido; aquí solo se
     * envuelve con resumen/leyenda/ayuda (presentación de esta vía) cuando corresponde.
     * El orden de claves resultante es idéntico al histórico (el núcleo pisa el
     * generated_at del merge → generated_at, resumen, leyenda, _ayuda, filtros…, meta, items).
     */
    private function buildList(?string $estado, ?string $nivel, ?string $modulo, int $page, int $perPage, bool $conResumen): array
    {
        $core = $this->svc->listar($estado, $nivel, $modulo, $page, $perPage);

        if (! $conResumen) {
            return $core;
        }

        return array_merge([
            'generated_at' => now()->toIso8601String(),
            'resumen'      => $this->svc->resumen(),
            'leyenda'      => $this->leyenda(),
            '_ayuda'       => $this->ayuda(),
        ], $core);
    }

    private function leyenda(): array
    {
        return [
            'nivel_riesgo' => [
                'A' => 'Seguro: aditivo, reversible, NO toca dinero/permisos/autenticación/producción. Ejecutable en automático si estado_aprobacion=aprobado_claude.',
                'B' => 'Requiere confirmación de Irving en sesión.',
                'C' => 'Decisión de diseño exclusiva de Irving. Jamás sin su decisión.',
            ],
            'estado_aprobacion'  => RoadmapItem::ESTADOS_APROBACION,
            'aprobacion_externa' => 'Por esta vía SOLO un item nivel A puede quedar aprobado_claude; B y C topan en requiere_irving. El nivel_riesgo solo se puede endurecer (A→B→C), nunca degradar. Además, el A que habilita aprobado_claude debe haber sido fijado por Claude Code/Irving (interno): si esta misma vía externa fija o sube el nivel_riesgo a A, el máximo alcanzable en esa escritura (o en cualquiera posterior mientras el origen siga siendo externo) es requiere_irving.',
        ];
    }

    private function ayuda(): array
    {
        return [
            'parametros' => [
                'solo'     => 'manual | items',
                'id'       => 'detalle completo de un item (N)',
                'estado'   => implode('|', RoadmapItem::ESTADOS_APROBACION),
                'nivel'    => implode('|', RoadmapItem::NIVELES_RIESGO),
                'modulo'   => 'texto (búsqueda parcial)',
                'page'     => 'nº de página (def 1)',
                'per_page' => 'por página (def 50, máx 100)',
            ],
            'ejemplos' => [
                'resumen + primera tanda' => '(sin parámetros)',
                'pendientes nivel A'      => '?estado=pendiente_revision&nivel=A',
                'segunda tanda de items'  => '?solo=items&page=2&per_page=50',
                'detalle de un item'      => '?id=211',
                'solo el manual'          => '?solo=manual',
            ],
            // Si tu fetcher DESCARTA el query string (caso Cowork), usa la variante PATH:
            'variante_path' => [
                'lista_filtrada' => '/{token}/q/{estado}/{nivel}/{page}/{perpage}   ("-" = comodín)',
                'ej_pendientes_A'=> '/{token}/q/pendiente_revision/A/1/50',
                'ej_nivel_B_pag2'=> '/{token}/q/-/B/2/50',
                'detalle'        => '/{token}/item/{id}',
            ],
            // ESCRITURA EXTENDIDA (token `create_token`, cae al `write_token` si no está definido):
            // dar de alta un item nuevo y acumular reportes sobre uno existente. El item creado
            // nace `pendiente_revision` o `requiere_irving` — crear no aprueba.
            'escritura_extendida' => [
                'alta_item'      => 'POST /{token}/item  — body: title (req), description o prompt (req), modulo, '
                    . 'nivel_riesgo (def B; un A se guarda como B), tipo (manual|hallazgo|respuesta), '
                    . 'estado_aprobacion (pendiente_revision|requiere_irving), priority, origen_item_id, '
                    . 'target_version, es_resolucion',
                'alta_item_path' => 'GET /{token}/crear/{modulo}/{titulo_b64}/{spec_b64?}   '
                    . '("-" = sin módulo; titulo/spec en base64url, para fetchers que solo hacen GET)',
                'reporte'        => 'POST /{token}/item/{id}/reporte  — body: tipo (req), resumen (req), cuerpo',
                'historial'      => 'GET /{token}/item/{id}/historial  — historial append-only de reportes (token de lectura)',
            ],
            // ESCRITURA ACOTADA (token `write_token`): fijar estado_aprobacion / nivel_riesgo /
            // comentarios_claude de un item existente. Mismo guard/allowlist en las 5 variantes.
            'escritura' => [
                'update_item'    => 'POST /{token}/item/{id}  — body: estado_aprobacion, nivel_riesgo, comentarios_claude',
                'set_query'      => 'GET /{token}/item/{id}/set?estado_aprobacion=..&nivel_riesgo=..&comentarios_claude=..',
                'set_path'       => 'GET /{token}/item/{id}/set/{estado}/{nivel}/{comentario?}',
                'set_path_b64'   => 'GET /{token}/item/{id}/setb64/{estado}/{nivel}/{comentario_b64?}   '
                    . '(comentario en base64url, para fetchers que no toleran texto libre en la URL)',
                'comentarios_claude' => 'El campo muestra el último texto escrito; cada escritura queda además '
                    . 'en el historial append-only (no se pierde la anterior). Para reportes con tipo, usar '
                    . 'POST /{token}/item/{id}/reporte.',
            ],
        ];
    }

    /** POST /api/roadmap-externo/{token}/item/{id} */
    public function updateItem(Request $request, string $token, int $id): JsonResponse
    {
        if (! $this->tokenOk($token, (string) config('roadmap_externo.write_token'))) {
            return $this->deny($request, 'POST', $token);
        }

        return $this->writeItem($request, 'POST', $id);
    }

    /**
     * GET /api/roadmap-externo/{token}/item/{id}/set?estado_aprobacion=..&nivel_riesgo=..&comentarios_claude=..
     * Variante de escritura por GET para el fetcher de Cowork (solo hace GET).
     * Idéntica al POST: mismo token de escritura, misma allowlist, mismos guards y log.
     */
    public function setItem(Request $request, string $token, int $id): JsonResponse
    {
        if (! $this->tokenOk($token, (string) config('roadmap_externo.write_token'))) {
            return $this->deny($request, 'GET-SET', $token);
        }

        return $this->writeItem($request, 'GET-SET', $id);
    }

    /**
     * GET /api/roadmap-externo/{token}/item/{id}/set/{estado}/{nivel}/{comentario?}
     * ESCRITURA por PATH — el fetcher de Cowork descarta el query string (rechaza incluso
     * la petición con ?params), así que los campos van en el path. "-" = comodín (no cambiar).
     * `comentario` es el último segmento OPCIONAL, URL-encoded (%20 = espacio), máx 1000 chars.
     * Traduce los segmentos a los MISMOS 3 campos y delega en writeItem() → hereda whitelist/
     * enums, guards (solo A→aprobado_claude, no degradar nivel), 422 y auditoría.
     */
    public function setItemPath(Request $request, string $token, int $id, string $estado, string $nivel, ?string $comentario = null): JsonResponse
    {
        if (! $this->tokenOk($token, (string) config('roadmap_externo.write_token'))) {
            return $this->deny($request, 'GET-SETPATH', $token);
        }

        $fields = [];
        if ($estado !== '-') $fields['estado_aprobacion'] = $estado;
        if ($nivel  !== '-') $fields['nivel_riesgo']      = $nivel;

        if ($comentario !== null && $comentario !== '') {
            $decoded = urldecode($comentario);
            if (mb_strlen($decoded) > 1000) {
                return response()->json(['error' => 'comentario excede 1000 caracteres'], 422);
            }
            $fields['comentarios_claude'] = $decoded;
        }

        // Mismo camino que el /set por query: validación de enums + guards + update + log.
        return $this->writeItem(new Request($fields), 'GET-SETPATH', $id);
    }

    /**
     * GET /api/roadmap-externo/{token}/item/{id}/setb64/{estado}/{nivel}/{comentario_b64?}
     * Variante de escritura por PATH con el comentario en BASE64URL (RFC 4648 §5: '-'/'_',
     * sin padding). Existe porque nginx responde 403 si el segmento de /set/.../{comentario}
     * contiene un '/' literal (%2F decodificado antes de llegar a Laravel) — un comentario con
     * '/' o saltos de línea nunca llega por esa vía. Base64url no usa '/' ni '+', así que no
     * depende de la config de nginx. Delega en el MISMO writeItem() → misma allowlist/enums/
     * guards/auditoría; solo cambia cómo se transporta el comentario.
     */
    public function setItemPathB64(Request $request, string $token, int $id, string $estado, string $nivel, ?string $comentarioB64 = null): JsonResponse
    {
        if (! $this->tokenOk($token, (string) config('roadmap_externo.write_token'))) {
            return $this->deny($request, 'GET-SETPATHB64', $token);
        }

        $fields = [];
        if ($estado !== '-') $fields['estado_aprobacion'] = $estado;
        if ($nivel  !== '-') $fields['nivel_riesgo']      = $nivel;

        if ($comentarioB64 !== null && $comentarioB64 !== '') {
            $padded  = strtr($comentarioB64, '-_', '+/');
            $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
            $decoded = base64_decode($padded, true);
            if ($decoded === false) {
                return response()->json(['error' => 'comentario_b64 no es base64url válido'], 422);
            }
            if (mb_strlen($decoded) > 1000) {
                return response()->json(['error' => 'comentario excede 1000 caracteres'], 422);
            }
            $fields['comentarios_claude'] = $decoded;
        }

        // Mismo camino que /set y /set-por-path: validación de enums + guards + update + log.
        return $this->writeItem(new Request($fields), 'GET-SETPATHB64', $id);
    }

    // =====================================================================
    // TORRE V2 — ESCRITURA EXTENDIDA: crear items y acumular reportes.
    //
    // Scope aparte del write_token (ver config/roadmap_externo.php): crear items alimenta la cola
    // de trabajo del circuito, no solo anota sobre un item existente.
    // =====================================================================

    /**
     * POST /api/roadmap-externo/{token}/item   — CREA un item en la Hoja de Ruta.
     *
     * Cuerpo: title|titulo (req), description|descripcion o prompt (req), modulo, nivel_riesgo, tipo,
     * estado_aprobacion, origen_item_id, priority, target_version, clave_externa, es_resolucion.
     * El item NACE `pendiente_revision` o `requiere_irving` (crear ≠ aprobar).
     *
     * `es_resolucion=true` + `origen_item_id` = "esto ES la resolución de esa decisión de Irving",
     * NO trabajo nuevo. Si el padre sigue `requiere_irving` sin resolver, NO se crea un item nuevo
     * (evita el re-triaje descrito en #845/Falla 1 de #841): se fusiona en el padre.
     */
    public function createItem(Request $request, string $token): JsonResponse
    {
        if (! $this->tokenOk($token, (string) config('roadmap_externo.create_token'))) {
            return $this->deny($request, 'POST-CREATE', $token);
        }

        return $this->writeNewItem($request, 'POST-CREATE');
    }

    /**
     * GET /api/roadmap-externo/{token}/crear/{modulo}/{titulo_b64}/{spec_b64?}
     *
     * Variante por PATH con BASE64URL para el fetcher de Cowork, que solo hace GET y descarta el
     * query string (mismo motivo y mismo formato que /setb64 — ver #317: nginx rechaza un '/'
     * literal en el segmento, y base64url no usa '/' ni '+').
     * `modulo` acepta "-" como "sin módulo".
     */
    public function createItemPathB64(Request $request, string $token, string $modulo, string $tituloB64, ?string $specB64 = null): JsonResponse
    {
        if (! $this->tokenOk($token, (string) config('roadmap_externo.create_token'))) {
            return $this->deny($request, 'GET-CREATEB64', $token);
        }

        $titulo = $this->desdeB64($tituloB64, 255);
        if ($titulo === null) {
            return response()->json(['error' => 'titulo_b64 no es base64url válido o excede 255 caracteres'], 422);
        }

        $campos = ['title' => $titulo];
        if ($modulo !== '-' && $modulo !== '') {
            $campos['modulo'] = urldecode($modulo);
        }
        if ($specB64 !== null && $specB64 !== '') {
            $spec = $this->desdeB64($specB64, 20000);
            if ($spec === null) {
                return response()->json(['error' => 'spec_b64 no es base64url válido o excede 20000 caracteres'], 422);
            }
            $campos['description'] = $spec;
        }

        return $this->writeNewItem(new Request($campos), 'GET-CREATEB64');
    }

    /** Cuerpo ÚNICO del alta (POST y GET/b64 comparten validación, tope diario y auditoría). */
    private function writeNewItem(Request $request, string $verb): JsonResponse
    {
        $request = new Request($this->intake->aliasAlta($request->all()), [], [], [], [], $request->server->all());

        $data = $this->validateExternal($request, $this->intake->reglasAltaExterna() + [
            'priority'       => ['sometimes', 'nullable', 'string', 'in:alta,media,baja'],
            'target_version' => ['sometimes', 'nullable', 'string', 'max:20'],
            // CIRC-05 pieza A (#9990946) — clave que el emisor controla para que un reintento de
            // ESTE MISMO POST (no puede saber si el anterior llegó) no duplique el item.
            'clave_externa'  => ['sometimes', 'nullable', 'string', 'max:191'],
            // #845 (Falla 1 de #841) — declara EXPLÍCITAMENTE que esta alta es la RESOLUCIÓN de
            // `origen_item_id` (una decisión de Irving que se está registrando), no trabajo nuevo.
            'es_resolucion'  => ['sometimes', 'nullable', 'boolean'],
        ]);

        // #845 — si el padre sigue esperando la decisión de Irving (requiere_irving, sin resolver),
        // esto ES esa decisión: fusiona en el padre en vez de crear un item independiente que
        // volvería a pasar por triaje-C y re-escalaría la MISMA decisión ya tomada (Falla 1 de #841).
        // Si el padre ya no aplica (resuelto / otro estado), el flag es un no-op y sigue el alta normal.
        if (! empty($data['es_resolucion']) && ! empty($data['origen_item_id'])) {
            $padre = RoadmapItem::find((int) $data['origen_item_id']);
            if ($padre && $padre->estado_aprobacion === 'requiere_irving' && ! $padre->decision_resuelta) {
                return $this->fusionarResolucionEnPadre($request, $verb, $padre, $data);
            }
        }

        if ($this->intake->sinContenido($data)) {
            return response()->json(['error' => 'Parámetros inválidos', 'detalles' => [
                'description' => ['Falta la descripción o el plan (description / prompt).'],
            ]], 422);
        }

        if ($motivo = $this->intake->topeDiarioExterno()) {
            $this->audit($request, $verb, 'rejected_tope', ['motivo' => $motivo], 'create');

            return response()->json(['error' => $motivo], 429);
        }

        try {
            $item = $this->intake->crear($data, 'claude-cowork', false);
        } catch (\InvalidArgumentException $e) {
            $this->audit($request, $verb, 'rejected_validacion', ['motivo' => $e->getMessage()], 'create');

            return response()->json(['error' => $e->getMessage()], 422);
        }

        // Reintento (misma clave_externa) o título ya abierto: `crear()` devolvió el item existente
        // sin insertar nada. Se responde 200 con `ya_existia` en vez del 201 de alta nueva.
        if (! $item->wasRecentlyCreated) {
            $this->audit($request, $verb, 'idempotent_hit', ['id' => $item->id], 'create');

            return response()->json([
                'ok'         => true,
                'id'         => $item->id,
                'ya_existia' => true,
                'aviso'      => 'Ya existía (misma clave_externa o un item abierto con el mismo título): '
                    . 'se devuelve el existente, sin duplicar.',
                'item'       => $this->svc->serialize($item),
            ], 200);
        }

        $this->audit($request, $verb, 'created', ['id' => $item->id, 'modulo' => $item->modulo], 'create');

        return response()->json([
            'ok'    => true,
            'id'    => $item->id,
            'aviso' => $this->intake->avisoAlta($item, $data['nivel_riesgo'] ?? null),
            'item'  => $this->svc->serialize($item),
        ], 201);
    }

    /**
     * #845 — una alta con `es_resolucion=true` cuyo `origen_item_id` sigue en requiere_irving sin
     * resolver NO crea un item nuevo: se registra como reporte (tipo `decision`) sobre el padre y
     * lo marca `decision_resuelta`. Así la decisión de Irving queda escrita en el item ORIGINAL —
     * el mismo canal que ya usa `RoadmapController::decidir()` — en vez de nacer como un item
     * independiente que vuelve a pasar por triaje-C (la Falla 1 de #841: re-escalar a Irving la
     * misma decisión que él ya tomó). No cierra el padre por sí sola (eso sigue siendo un acto
     * humano vía el canal habitual); solo evita el re-triaje.
     */
    private function fusionarResolucionEnPadre(Request $request, string $verb, RoadmapItem $padre, array $data): JsonResponse
    {
        $resumen = mb_substr(trim((string) $data['title']), 0, 500);
        $cuerpo  = trim((string) ($data['description'] ?? $data['prompt'] ?? ''));

        $reporte = $this->reportes->append(
            $padre,
            'claude-cowork',
            'decision',
            $resumen,
            $cuerpo !== '' ? $cuerpo : null,
            ['via' => 'externo', 'fusionado_de' => 'es_resolucion']
        );

        $padre->decision_resuelta = true;
        $padre->decision_resumen  = $resumen;
        $padre->decision_fuente   = 'irving';
        $padre->decision_fecha    = now();
        $padre->save();

        $this->audit($request, $verb, 'fusionado_en_padre', ['padre' => $padre->id, 'reporte' => $reporte->id], 'create');

        return response()->json([
            'ok'    => true,
            'aviso' => "No se creó un item nuevo: #{$padre->id} seguía requiere_irving sin resolver, así "
                . 'que esto se registró como su RESOLUCIÓN (reporte tipo decision + decision_resuelta) en '
                . 'vez de entrar a triaje como trabajo nuevo. El padre sigue requiere_irving hasta que se '
                . 'cierre por el canal habitual (estado_aprobacion vía /item/{id}).',
            'item'  => $this->svc->serialize($padre->fresh()),
        ], 200);
    }

    /**
     * POST /api/roadmap-externo/{token}/item/{id}/orden-directa  — marca «orden directa de Irving» (#1416).
     * Token de ESCRITURA (el de creación NO basta); la marca solo se escribe vía OrdenDirectaIrving::marcar().
     */
    public function ordenDirecta(Request $request, string $token, int $id): JsonResponse
    {
        if (! $this->tokenOk($token, (string) config('roadmap_externo.write_token'))) {
            return $this->deny($request, 'POST-ORDEN-DIRECTA', $token);
        }

        $item = RoadmapItem::find($id);
        if (! $item) {
            $this->audit($request, 'POST-ORDEN-DIRECTA', 'not_found', ['id' => $id], 'write');

            return response()->json(['error' => 'Item no encontrado'], 404);
        }

        try {
            app(\App\Modules\Addons\Roadmap\Services\OrdenDirectaIrving::class)
                ->marcar($item, \App\Modules\Addons\Roadmap\Services\OrdenDirectaIrving::VIA_API_EXTERNA);
        } catch (\DomainException $e) {
            $this->audit($request, 'POST-ORDEN-DIRECTA', 'rechazada', ['id' => $id], 'write');

            return response()->json(['error' => $e->getMessage()], 403);
        }

        $this->audit($request, 'POST-ORDEN-DIRECTA', 'marcada', ['id' => $id], 'write');

        return response()->json(['ok' => true, 'id' => $id, 'orden_directa_por' => $item->orden_directa_por]);
    }

    /**
     * POST /api/roadmap-externo/{token}/item/{id}/reporte  — AGREGA un reporte al historial.
     * Nunca pisa el anterior (tabla append-only `roadmap_item_reports`).
     * Cuerpo: tipo (req), resumen (req), cuerpo, meta.
     */
    public function addReport(Request $request, string $token, int $id): JsonResponse
    {
        if (! $this->tokenOk($token, (string) config('roadmap_externo.create_token'))) {
            return $this->deny($request, 'POST-REPORTE', $token);
        }

        $item = RoadmapItem::find($id);
        if (! $item) {
            $this->audit($request, 'POST-REPORTE', 'not_found', ['id' => $id], 'create');

            return response()->json(['error' => 'Item no encontrado'], 404);
        }

        $data = $this->validateExternal($request, [
            'tipo'    => ['required', 'string', 'in:' . implode(',', RoadmapItemReport::TIPOS)],
            'resumen' => ['required', 'string', 'max:500'],
            'cuerpo'  => ['sometimes', 'nullable', 'string', 'max:20000'],
        ]);

        $reporte = $this->reportes->append(
            $item,
            'claude-cowork',
            $data['tipo'],
            $data['resumen'],
            $data['cuerpo'] ?? null
        );

        $this->audit($request, 'POST-REPORTE', 'reported', ['id' => $id, 'tipo' => $data['tipo']], 'create');

        return response()->json(['ok' => true, 'reporte' => $reporte->toApi()], 201);
    }

    /**
     * GET /api/roadmap-externo/{token}/item/{id}/historial  — lee el historial completo de reportes.
     * Va con el token de LECTURA: leer el rastro no requiere el scope extendido.
     */
    public function itemHistorial(Request $request, string $token, int $id): JsonResponse
    {
        if (! $this->tokenOk($token, (string) config('roadmap_externo.read_token'))) {
            return $this->deny($request, 'GET-HISTORIAL', $token);
        }

        if (! RoadmapItem::whereKey($id)->exists()) {
            return response()->json(['error' => 'Item no encontrado'], 404);
        }

        $this->audit($request, 'GET-HISTORIAL', 'ok', ['id' => $id]);

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'item_id'      => $id,
            'reportes'     => $this->reportes->historial($id, 200),
        ]);
    }

    /** Decodifica un segmento base64url (RFC 4648 §5) con tope de longitud. null = inválido. */
    private function desdeB64(string $b64, int $max): ?string
    {
        $padded  = strtr($b64, '-_', '+/');
        $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
        $decoded = base64_decode($padded, true);

        if ($decoded === false || trim($decoded) === '' || mb_strlen($decoded) > $max) {
            return null;
        }

        return trim($decoded);
    }

    /**
     * Cuerpo ÚNICO de la escritura acotada — compartido por el POST y el GET/set,
     * para que ambas vías tengan EXACTAMENTE la misma allowlist, validaciones,
     * guards de seguridad y auditoría. `$request->validate` lee tanto body (POST)
     * como query params (GET), así que sirve igual para las dos.
     */
    private function writeItem(Request $request, string $verb, int $id): JsonResponse
    {
        $item = RoadmapItem::find($id);
        if (! $item) {
            $this->audit($request, $verb, 'not_found', ['id' => $id]);
            return response()->json(['error' => 'Item no encontrado'], 404);
        }

        // SOLO estos 3 campos son escribibles por esta vía (allowlist única del servicio).
        $data = $this->validateExternal($request, $this->svc->writeFieldRules());

        if (empty($data)) {
            return response()->json(['error' => 'Nada que actualizar. Campos permitidos: estado_aprobacion, nivel_riesgo, comentarios_claude'], 422);
        }

        // GUARDS DE SEGURIDAD (server-side, aplican a POST y GET por igual).
        if ($motivo = $this->svc->guard($item, $data)) {
            $this->audit($request, $verb, 'rejected_guard', ['id' => $id, 'motivo' => $motivo]);
            return response()->json(['error' => $motivo], 422);
        }

        $fresh = $this->svc->applyWrite($item, $data, 'claude-cowork');

        $this->audit($request, $verb, 'updated', ['id' => $id, 'campos' => array_keys($data)]);

        return response()->json(['ok' => true, 'item' => $this->svc->serialize($fresh)]);
    }

    // ---------------------------------------------------------------------

    /**
     * Valida con whitelist/enums SIEMPRE devolviendo 422 JSON si falla. Estas rutas
     * viven FUERA del grupo `web`, así que `$request->validate()` redirigiría (302) a
     * un curl/fetcher que no manda `Accept: application/json`. Aquí se fuerza JSON.
     */
    private function validateExternal(Request $request, array $rules): array
    {
        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            throw new HttpResponseException(
                response()->json(['error' => 'Parámetros inválidos', 'detalles' => $validator->errors()], 422)
            );
        }
        return $validator->validated();
    }

    private function tokenOk(string $given, string $expected): bool
    {
        // Un token no configurado NUNCA valida (evita bypass con string vacío).
        return $expected !== '' && hash_equals($expected, $given);
    }

    private function deny(Request $request, string $verb, string $token): JsonResponse
    {
        $this->audit($request, $verb, 'denied', ['token_prefix' => substr($token, 0, 6)]);
        return response()->json(['error' => 'No autorizado'], 403);
    }

    private function audit(Request $request, string $verb, string $result, array $extra = [], ?string $scope = null): void
    {
        $campos = [
            'verb'   => $verb,
            'result' => $result,
            'ip'     => $request->ip(),
            'ua'     => substr((string) $request->userAgent(), 0, 200),
        ];
        if ($scope !== null) {
            $campos['scope'] = $scope;
        }

        Log::channel('roadmap_externo')->info('acceso-externo', array_merge($campos, $extra));
    }

    private function manualCriterios(): string
    {
        // Manual destilado (reglas del circuito + convenciones + negocio) …
        $destilado = base_path('docs/manual-criterios-circuito.md');
        $partes = [];
        $partes[] = is_file($destilado)
            ? file_get_contents($destilado)
            : "Manual destilado no disponible (docs/manual-criterios-circuito.md ausente).";

        // … + la POLÍTICA DE JARVIS (Torre v2). Va aquí porque quien define el trabajo desde fuera
        // necesita saber qué frontera detiene a una terminal: un spec que cae en el conjunto de
        // escalamiento va a parar a la bandeja de Irving en vez de ejecutarse, y eso se puede
        // evitar al redactarlo.
        $politica = base_path('docs/politica-jarvis.md');
        if (is_file($politica)) {
            $partes[] = "\n\n===================================================================\n"
                . "# ANEXO — POLÍTICA DE DECISIÓN Y ESCALAMIENTO DE JARVIS (Torre v2)\n"
                . "===================================================================\n\n"
                . file_get_contents($politica);
        }

        // … + el CLAUDE.md COMPLETO y VIVO (nunca desincronizado, se lee del repo).
        $claudeMd = base_path('CLAUDE.md');
        if (is_file($claudeMd)) {
            $partes[] = "\n\n===================================================================\n"
                . "# ANEXO — CLAUDE.md COMPLETO (fuente viva del repositorio)\n"
                . "===================================================================\n\n"
                . file_get_contents($claudeMd);
        }

        return implode("\n", $partes);
    }
}
