<?php

namespace App\Modules\Addons\Roadmap\Controllers\Control;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * #2200 — lectura del inventario y del expediente. No calcula avance ni porcentajes: lo que no se
 * sabe sale como «sin_informacion» o null, distinto de cero.
 */
class ComponenteController extends ControlController
{
    private const HISTORIAL_MAX = 50;

    /** Campos del historial que son detalle técnico (permiso roadmap.control.tecnico). */
    private const CAMPOS_TECNICOS = ['ruta', 'datos_descubiertos', 'origen'];

    // GET /api/roadmap/control/componentes
    public function index(Request $request): JsonResponse
    {
        $this->exigir('roadmap.control.view');

        $f = $request->validate([
            'q'             => ['nullable', 'string', 'max:120'],
            'clasificacion' => ['nullable', Rule::in(DevctlComponent::CLASIFICACIONES)],
            'tipo'          => ['nullable', Rule::in(DevctlComponent::TIPOS)],
            'presencia'     => ['nullable', Rule::in(['presentes', 'desaparecidos'])],
            'orden'         => ['nullable', Rule::in(['nombre', 'clave', 'tipo', 'clasificacion'])],
            'direccion'     => ['nullable', Rule::in(['asc', 'desc'])],
            'por_pagina'    => ['nullable', 'integer', 'between:10,100'],
        ]);

        $consulta = DevctlComponent::query()->select([
            'id', 'clave', 'nombre', 'tipo', 'clasificacion', 'estado_desarrollo', 'estado_operativo',
            'estado_auditoria', 'criticidad', 'desaparecido_at', 'revisado_at',
        ]);
        foreach (['confirmado' => 'items_confirmados', 'sugerido' => 'items_sugeridos'] as $estado => $alias) {
            $consulta->selectSub(
                DB::table('devctl_component_items')->selectRaw('count(*)')
                    ->whereColumn('component_id', 'devctl_components.id')->where('estado', $estado),
                $alias
            );
        }
        if (($f['q'] ?? '') !== '') {
            $texto = '%' . addcslashes($f['q'], '%_\\') . '%';
            $consulta->where(fn ($w) => $w->where('nombre', 'like', $texto)->orWhere('clave', 'like', $texto));
        }
        foreach (['clasificacion', 'tipo'] as $campo) {
            if (! empty($f[$campo])) {
                $consulta->where($campo, $f[$campo]);
            }
        }
        if (! empty($f['presencia'])) {
            $f['presencia'] === 'presentes'
                ? $consulta->whereNull('desaparecido_at')
                : $consulta->whereNotNull('desaparecido_at');
        }

        $pagina = $consulta
            ->orderBy($f['orden'] ?? 'nombre', $f['direccion'] ?? 'asc')->orderBy('id')
            ->paginate((int) ($f['por_pagina'] ?? 25));

        // Conteos de TODO el inventario (no del filtro), con cero explícito.
        $porClasificacion = DevctlComponent::query()->toBase()
            ->selectRaw('clasificacion, count(*) as total')->groupBy('clasificacion')->pluck('total', 'clasificacion');
        $conteos = [];
        foreach (DevctlComponent::CLASIFICACIONES as $c) {
            $conteos[$c] = (int) ($porClasificacion[$c] ?? 0);
        }

        return response()->json([
            'ok'          => true,
            'componentes' => collect($pagina->items())->map(fn (DevctlComponent $c) => [
                'id'                => $c->id,
                'clave'             => $c->clave,
                'nombre'            => $c->nombre,
                'tipo'              => $c->tipo,
                'clasificacion'     => $c->clasificacion,
                'estado_desarrollo' => $c->estado_desarrollo,
                'estado_operativo'  => $c->estado_operativo,
                'estado_auditoria'  => $c->estado_auditoria,
                'criticidad'        => $c->criticidad,
                'desaparecido'      => $c->desaparecido_at !== null,
                'revisado'          => $c->revisado_at !== null,
                'items_confirmados' => (int) $c->items_confirmados,
                'items_sugeridos'   => (int) $c->items_sugeridos,
            ])->all(),
            'paginacion' => [
                'pagina' => $pagina->currentPage(), 'por_pagina' => $pagina->perPage(),
                'total'  => $pagina->total(), 'paginas' => $pagina->lastPage(),
            ],
            'conteos'   => $conteos,
            'catalogos' => ['clasificaciones' => DevctlComponent::CLASIFICACIONES, 'tipos' => DevctlComponent::TIPOS],
        ]);
    }

    // GET /api/roadmap/control/componentes/{id}
    public function show(Request $request, int $id): JsonResponse
    {
        $this->exigir('roadmap.control.view');

        $c = DevctlComponent::query()->with('padre:id,nombre,clave')->withCount('hijos')->findOrFail($id);
        $tecnico = $request->user()->can('roadmap.control.tecnico');

        $historial = $c->historial()->orderByDesc('id')->limit(self::HISTORIAL_MAX)->get();
        $vinculos = DB::table('devctl_component_items')->where('component_id', $c->id)
            ->selectRaw('estado, count(*) as total')->groupBy('estado')->pluck('total', 'estado');

        $ids = $historial->pluck('user_id')
            ->push($c->responsable_tecnico_id, $c->responsable_negocio_id, $c->revisado_por_id)
            ->filter()->unique()->values();
        $nombres = $ids->isEmpty() ? collect() : User::query()->whereIn('id', $ids)
            ->get(['id', 'name', 'father_last_name', 'login_user'])
            ->mapWithKeys(fn ($u) => [$u->id => trim("{$u->name} {$u->father_last_name}") ?: $u->login_user]);

        return response()->json([
            'ok'         => true,
            'componente' => [
                'id'                  => $c->id,
                'clave'               => $c->clave,
                'nombre'              => $c->nombre,
                'tipo'                => $c->tipo,
                'area'                => $c->area,
                'padre'               => $c->padre ? ['id' => $c->padre->id, 'nombre' => $c->padre->nombre] : null,
                'hijos'               => $c->hijos_count,
                'clasificacion'       => $c->clasificacion,
                'estado_desarrollo'   => $c->estado_desarrollo,
                'estado_operativo'    => $c->estado_operativo,
                'estado_auditoria'    => $c->estado_auditoria,
                'criticidad'          => $c->criticidad,
                'responsable_tecnico' => $nombres[$c->responsable_tecnico_id] ?? null,
                'responsable_negocio' => $nombres[$c->responsable_negocio_id] ?? null,
                'fecha_inicio'        => $c->fecha_inicio?->toDateString(),
                'fecha_objetivo'      => $c->fecha_objetivo?->toDateString(),
                'entornos'            => $c->entornos,
                'descubierto_at'      => $c->descubierto_at?->toIso8601String(),
                'desaparecido_at'     => $c->desaparecido_at?->toIso8601String(),
                'revisado_at'         => $c->revisado_at?->toIso8601String(),
                'revisado_por'        => $nombres[$c->revisado_por_id] ?? null,
            ],
            // null = sin permiso para verlo (no es «sin información»).
            'tecnico'  => $tecnico
                ? ['origen' => $c->origen, 'ruta' => $c->ruta, 'datos_descubiertos' => $c->datos_descubiertos]
                : null,
            'vinculos' => [
                'confirmado' => (int) ($vinculos['confirmado'] ?? 0),
                'sugerido'   => (int) ($vinculos['sugerido'] ?? 0),
                'rechazado'  => (int) ($vinculos['rechazado'] ?? 0),
            ],
            'historial' => $historial->map(function ($h) use ($nombres, $tecnico) {
                $cambios = $h->cambios ?? [];

                return [
                    'id'      => $h->id,
                    'evento'  => $h->evento,
                    'origen'  => $h->origen,
                    'usuario' => $nombres[$h->user_id] ?? null,
                    'fecha'   => $h->created_at?->toIso8601String(),
                    'cambios' => $tecnico ? $cambios : array_diff_key($cambios, array_flip(self::CAMPOS_TECNICOS)),
                ];
            })->all(),
            'puede' => ['revisar' => $request->user()->can('roadmap.control.inventario')],
        ]);
    }

    // GET /api/roadmap/control/componentes/{id}/items?estado=
    public function items(Request $request, int $id): JsonResponse
    {
        $this->exigir('roadmap.control.view');

        $f = $request->validate(['estado' => ['nullable', Rule::in(['sugerido', 'confirmado', 'rechazado'])]]);
        DevctlComponent::query()->findOrFail($id, ['id']);

        // Solo columnas ligeras: el log de un item pesa cientos de KB.
        $pagina = DB::table('devctl_component_items as v')
            ->join('roadmap_items as i', 'i.id', '=', 'v.roadmap_item_id')
            ->where('v.component_id', $id)
            ->where('v.estado', $f['estado'] ?? 'confirmado')
            ->orderByDesc('i.id')
            ->select('i.id', 'i.title', 'i.status', 'i.estado_aprobacion', 'i.nivel_riesgo', 'v.estado as vinculo')
            ->paginate(20);

        return response()->json([
            'ok'         => true,
            'items'      => $pagina->items(),
            'paginacion' => [
                'pagina' => $pagina->currentPage(), 'total' => $pagina->total(), 'paginas' => $pagina->lastPage(),
            ],
        ]);
    }
}
