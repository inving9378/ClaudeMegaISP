<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoHallazgo;
use App\Modules\Addons\Talento\Models\TalentoHallazgoFoto;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderTemplate;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\AlcanceOrdenesService;
use App\Modules\Addons\Talento\Services\EquiposService;
use App\Modules\Addons\Talento\Services\EvaluacionHallazgosService;
use App\Modules\Addons\Talento\Services\MapaCampoService;
use App\Modules\Addons\Talento\Services\RecorridoImportService;
use App\Modules\Addons\Talento\Support\Actor;
use App\Modules\Addons\Talento\Support\AreaColaborador;
use App\Modules\Addons\Talento\Support\AsignacionEquipo;
use App\Modules\Addons\Talento\Support\EsquemaCamposOrden;
use App\Modules\Addons\Talento\Support\OrdenEquipo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * El encargado de planta externa revisa desde la app los pines que le mandan los técnicos (20-nov-2026):
 * los ve en el mapa, saca la orden de un pin, lo cierra como hecho (26-nov) o lo descarta, igual que en
 * Talento → Recorridos. La orden se
 * crea con el mismo store() de «Nueva orden» (ruta POST /talento/api/pines/ordenes).
 */
class TalentoMobilePinesController extends Controller
{
    public function __construct(private EvaluacionHallazgosService $evaluacion, private MapaCampoService $mapa) {}

    /** GET /talento/api/pines/por-revisar */
    public function porRevisar(Request $request)
    {
        $user = $this->revisor($request);

        return response()->json([
            'pines' => $this->evaluacion->pendientes($user)->map(fn (TalentoHallazgo $h) => [
                'id'          => $h->id,
                'carpeta_id'  => $h->recorrido_id,
                'carpeta'     => $h->recorrido?->titulo,
                'reporto'     => EquiposService::nombreDe($h->recorrido?->colaborador),
                'categoria'   => $h->categoria?->nombre,
                'severidad'   => $h->severidad,
                'descripcion' => $h->descripcion,
                'lat'         => (float) $h->lat,
                'lng'         => (float) $h->lng,
                'fotos'       => $h->fotos->pluck('id')->values(),
                'enviado'     => $h->recorrido?->enviado_at?->format('d/m H:i'),
                // 14-dic-2026: el jefe ve el pin desde que se crea, aunque su carpeta no se haya enviado.
                'sin_enviar'  => (bool) $h->recorrido?->esBorrador(),
            ])->values(),
        ]);
    }

    /** GET /talento/api/pines/{hid}/para-orden — lo que se pone de entrada en la orden. */
    public function paraOrden(Request $request, int $hid)
    {
        $this->revisor($request);
        $pin = TalentoHallazgo::findOrFail($hid);
        $datos = $this->evaluacion->paraOrden($pin);
        $datos['fotos'] = $pin->fotos->pluck('id')->values();

        return response()->json($datos);
    }

    /**
     * GET /talento/api/pines/catalogo-orden — tipos de planta externa con sus plantillas (solo los campos que
     * se llenan al crear) y equipos, y las personas a las que el encargado puede asignar.
     */
    public function catalogo(Request $request)
    {
        $user = $this->revisor($request);
        $tipos = TalentoWorkOrderType::where('area', TalentoWorkOrderType::AREA_PLANTA_EXTERNA)->where('active', true)
            ->orderBy('familia')->orderBy('name')->get();
        $plantillas = TalentoWorkOrderTemplate::active()->whereIn('type_id', $tipos->pluck('id'))
            ->orderBy('sort_order')->orderBy('name')->get()->groupBy('type_id');

        return response()->json([
            'tipos' => $tipos->map(fn (TalentoWorkOrderType $t) => [
                'id'         => $t->id,
                'nombre'     => $t->name,
                'familia'    => $t->familia,
                'color'      => $t->colorEfectivo(),
                'plantillas' => ($plantillas[$t->id] ?? collect())->map(fn (TalentoWorkOrderTemplate $p) => [
                    'id'        => $p->id,
                    'nombre'    => $p->name,
                    'prioridad' => $p->priority,
                    // 2-dic-2026: el tiempo estimado de la plantilla, que la app propone al crear la orden.
                    'estimado_min' => $p->estimated_minutes,
                    'campos'    => collect(EsquemaCamposOrden::normalizarEsquema($p->fields ?? [])['fields'])
                        ->where('when', EsquemaCamposOrden::MOMENTO_CREACION)->values(),
                ])->values(),
                'equipos'    => AsignacionEquipo::equiposPara($user, $t),
            ])->values(),
            'personas' => $this->personas($user),
            // 27-nov-2026 (jefe de planta externa): «Varias personas» en la app (un responsable y auxiliares de planta
            // externa), solo si las órdenes en equipo están prendidas; apagadas, store() rechaza los auxiliares.
            // 8-dic-2026: en planta externa basta su propio interruptor (ordenes_equipo_planta_externa).
            'varias_personas' => OrdenEquipo::activoEnPlantaExterna(),
        ]);
    }

    /** POST /talento/api/pines/{hid}/descartar {motivo} */
    public function descartar(Request $request, int $hid)
    {
        $user = $this->revisor($request);
        $datos = $request->validate(['motivo' => 'required|string|min:3|max:255'], [
            'motivo.required' => 'Escribe por qué se descarta.',
            'motivo.min'      => 'Escribe por qué se descarta (al menos 3 letras).',
        ]);
        $pin = TalentoHallazgo::findOrFail($hid);
        $pendiente = $this->evaluacion->porRevisar([$pin->id], $user);
        if (is_string($pendiente)) {
            return response()->json(['message' => $pendiente], 422);
        }
        $this->evaluacion->descartar($pin, trim($datos['motivo']), $user);

        return response()->json(['message' => 'Pin descartado.']);
    }

    /** POST /talento/api/pines/{hid}/hecho {nota?} — 26-nov-2026: el trabajo ya se hizo, se cierra sin orden. */
    public function hecho(Request $request, int $hid)
    {
        $user = $this->revisor($request);
        $datos = $request->validate(['nota' => 'nullable|string|max:255']);
        $pin = TalentoHallazgo::findOrFail($hid);
        $pendiente = $this->evaluacion->porRevisar([$pin->id], $user);
        if (is_string($pendiente)) {
            return response()->json(['message' => $pendiente], 422);
        }
        $this->evaluacion->marcarHecho($pin, trim((string) ($datos['nota'] ?? '')) ?: null, $user);

        return response()->json(['message' => 'Pin cerrado como hecho.']);
    }

    /** GET /talento/api/pines/fotos/{fotoId} */
    public function foto(Request $request, int $fotoId)
    {
        $this->revisor($request);
        $foto = TalentoHallazgoFoto::findOrFail($fotoId);
        $disco = Storage::disk(RecorridoImportService::DISCO);
        abort_unless($disco->exists($foto->ruta), 404);

        return response()->file($disco->path($foto->ruta), ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    private function revisor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user->can(MapaCampoService::PERMISO_REVISAR), 403, 'Solo el encargado revisa los pines.');

        return $user;
    }

    /**
     * A quién puede asignar sin equipo, con la misma regla de store(): con talento.work_orders.manage, al
     * personal de planta externa y además a quienes le ofrece «Nueva orden» de la web (asignables(): todos con
     * rol alto, su equipo si no); sin ese permiso, solo a su gente directa. 23-nov-2026: antes solo salía el
     * personal del área y el encargado no encontraba a su gente («no puedo seleccionar a qué colaborador le
     * asigno la OT»); los de planta externa salen primero (de_area).
     */
    private function personas(User $user): array
    {
        $area = $this->mapa->area();
        $delArea = $area ? AreaColaborador::colaboradoresDe($area)->pluck('id')->all() : [];
        if ($user->can('talento.work_orders.manage')) {
            $query = TalentoColaborador::activos()->whereNotNull('user_id')->with('user');
            $visibles = app(AlcanceOrdenesService::class)->colaboradorIdsVisibles($user);
            if ($visibles !== null) {
                $query->whereIn('id', array_merge($visibles, $delArea));
            }
            $colaboradores = $query->get();
        } else {
            $colaboradores = Actor::for($user)->talento()?->subordinados()->where('status', 'active')->with('user')->get() ?? collect();
        }

        return $colaboradores
            ->map(fn (TalentoColaborador $c) => [
                'colaborador_id' => $c->id,
                'nombre'         => EquiposService::nombreDe($c),
                'de_area'        => in_array($c->id, $delArea, true),
            ])
            ->sortBy([['de_area', 'desc'], ['nombre', 'asc']])->values()->all();
    }
}
