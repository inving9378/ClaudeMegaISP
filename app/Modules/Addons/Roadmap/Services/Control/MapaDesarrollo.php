<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlEvidence;
use App\Modules\Addons\Roadmap\Models\DevctlFeature;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * #2204 — mapa MegaISP → áreas → componentes → subcomponentes → funcionalidades / tareas / evidencias.
 * Un nivel por llamada y paginado, con un número de consultas que no depende de cuántos nodos haya.
 *
 * Solo lee. No agrega ni estima porcentajes: los nodos que agrupan traen conteos, y en un componente
 * lo que no está evaluado o vinculado es null («sin información»), distinto de cero.
 *
 * Ids de nodo: raiz | area:<nombre; vacío = sin área> | comp:<id> | func:<id componente> |
 * tareas:<id componente> | evidencias:<id componente>.
 *
 * No devuelve porcentaje de madurez ni niveles: no se muestran hasta que se aprueben (#2198, 4A).
 */
class MapaDesarrollo
{
    public const MARCAS = ['compartido', 'desaparecido'];

    public const SIN_FUENTE = ['congelado', 'abandonado'];

    public function __construct(private EvaluacionComponentes $evaluacion)
    {
    }

    /** @return array{padre: array, fijos: array, nodos: array, paginacion: array}|null */
    public function nivel(string $nodo, int $pagina, int $porPagina): ?array
    {
        [$clase, $valor] = array_pad(explode(':', $nodo, 2), 2, '');

        return match ($clase) {
            'raiz'       => $this->raiz($pagina, $porPagina),
            'area'       => $this->area($valor, $pagina, $porPagina),
            'comp'       => $this->componente((int) $valor, $pagina, $porPagina),
            'func'       => $this->funcionalidades((int) $valor, $pagina, $porPagina),
            'tareas'     => $this->tareas((int) $valor, $pagina, $porPagina),
            'evidencias' => $this->evidencias((int) $valor, $pagina, $porPagina),
            default      => null,
        };
    }

    /** Resultados planos de todo el mapa, cada uno con su ubicación. */
    public function buscar(array $filtros, int $pagina, int $porPagina): array
    {
        $consulta = $this->consultaComponentes()->with('padre:id,nombre');

        if (isset($filtros['q'])) {
            $texto = '%' . addcslashes($filtros['q'], '%_\\') . '%';
            $consulta->where(fn ($w) => $w->where('nombre', 'like', $texto)->orWhere('clave', 'like', $texto)
                ->orWhereHas('funcionalidades', fn ($f) => $f->where('nombre', 'like', $texto)));
        }
        foreach (['clasificacion', 'tipo', 'criticidad'] as $campo) {
            if (isset($filtros[$campo])) {
                $consulta->where($campo, $filtros[$campo]);
            }
        }
        if (($filtros['marca'] ?? null) === 'compartido') {
            $consulta->where('tipo', 'compartido');
        } elseif (($filtros['marca'] ?? null) === 'desaparecido') {
            $consulta->whereNotNull('desaparecido_at');
        }

        $p = $consulta->paginate($porPagina, ['*'], 'page', $pagina);

        return $this->respuesta(
            $this->nodoBase('resultados', 'resultados', 'Resultados'),
            $this->nodosComponente($p->items(), true),
            $p
        );
    }

    private function raiz(int $pagina, int $porPagina): array
    {
        $p = $this->resumen(DevctlComponent::query()->whereNull('padre_id'))
            ->selectRaw("coalesce(area, '') as nombre_area")
            ->groupByRaw("coalesce(area, '')")
            // «Sin área» al final: lo ya ubicado va primero.
            ->orderByRaw("max(coalesce(area, '') = '')")->orderByRaw("coalesce(area, '')")
            ->paginate($porPagina, ['*'], 'page', $pagina);

        $total = $this->resumen(DevctlComponent::query())->first();

        return $this->respuesta(
            $this->nodoBase('raiz', 'raiz', 'MegaISP') + ['resumen' => $this->conteos($total)],
            collect($p->items())->map(fn ($f) => $this->nodoArea($f->nombre_area, $f))->all(),
            $p
        );
    }

    private function area(string $area, int $pagina, int $porPagina): ?array
    {
        $enArea = fn (Builder $q) => $q->whereNull('padre_id')->whereRaw("coalesce(area, '') = ?", [$area]);

        $resumen = $this->resumen(DevctlComponent::query()->tap($enArea))->first();
        if (! $resumen || ! (int) $resumen->total) {
            return null;
        }
        $p = $this->consultaComponentes()->tap($enArea)->paginate($porPagina, ['*'], 'page', $pagina);

        return $this->respuesta($this->nodoArea($area, $resumen), $this->nodosComponente($p->items()), $p);
    }

    private function componente(int $id, int $pagina, int $porPagina): ?array
    {
        $c = $this->consultaComponentes()->find($id);
        if (! $c) {
            return null;
        }
        $p = $this->consultaComponentes()->where('padre_id', $id)->paginate($porPagina, ['*'], 'page', $pagina);
        // El componente y sus hijos se calculan juntos: una sola tanda de consultas.
        $nodos = $this->nodosComponente(array_merge([$c], $p->items()));
        $padre = array_shift($nodos);
        $confirmadas = (int) $c->items_confirmados;
        $sugeridas = (int) $c->items_sugeridos;
        $funcionalidades = (int) $c->funcionalidades_total;
        $evidencias = (int) $c->evidencias_total;

        $fijos = [
            $this->nodoBase("func:{$id}", 'grupo', 'Funcionalidades', $funcionalidades > 0) + [
                'grupo' => 'funcionalidades', 'componente_id' => $id,
                'nota'  => $funcionalidades ? "{$funcionalidades} declarada(s)" : 'Sin información: no hay funcionalidades declaradas',
            ],
            $this->nodoBase("tareas:{$id}", 'grupo', 'Tareas', $confirmadas > 0) + [
                'grupo' => 'tareas', 'componente_id' => $id,
                'nota'  => ($confirmadas ? "{$confirmadas} confirmada(s)" : 'Sin información: no hay items confirmados')
                    . ($sugeridas ? " · {$sugeridas} sugerida(s) por revisar" : ''),
            ],
            $this->nodoBase("evidencias:{$id}", 'grupo', 'Evidencias', $evidencias > 0) + [
                'grupo' => 'evidencias', 'componente_id' => $id,
                'nota'  => $evidencias ? "{$evidencias} registrada(s)" : 'Sin información: no hay evidencias registradas',
            ],
        ];

        return $this->respuesta($padre, $nodos, $p, $fijos);
    }

    private function funcionalidades(int $id, int $pagina, int $porPagina): ?array
    {
        if (! DevctlComponent::query()->whereKey($id)->exists()) {
            return null;
        }
        $p = DevctlFeature::query()->where('component_id', $id)->orderBy('nombre')->orderBy('id')
            ->paginate($porPagina, ['id', 'nombre', 'comprometida', 'estado'], 'page', $pagina);

        $nodos = collect($p->items())->map(fn (DevctlFeature $f) => $this->nodoBase("funcionalidad:{$f->id}", 'funcionalidad', $f->nombre) + [
            'componente_id' => $id, 'estado' => $f->estado, 'comprometida' => (bool) $f->comprometida,
        ])->all();

        return $this->respuesta(
            $this->nodoBase("func:{$id}", 'grupo', 'Funcionalidades', true) + ['grupo' => 'funcionalidades', 'componente_id' => $id],
            $nodos,
            $p
        );
    }

    private function tareas(int $id, int $pagina, int $porPagina): ?array
    {
        if (! DevctlComponent::query()->whereKey($id)->exists()) {
            return null;
        }
        // Solo columnas ligeras (el log de un item pesa cientos de KB). Lo abierto primero.
        $p = DB::table('devctl_component_items as v')
            ->join('roadmap_items as i', 'i.id', '=', 'v.roadmap_item_id')
            ->where('v.component_id', $id)->where('v.estado', 'confirmado')
            ->orderByRaw("i.status = 'pending' desc")->orderByDesc('i.id')
            ->select('i.id', 'i.title', 'i.status', 'i.estado_aprobacion')
            ->paginate($porPagina, ['*'], 'page', $pagina);

        $nodos = collect($p->items())->map(fn ($i) => $this->nodoBase("tarea:{$id}-{$i->id}", 'tarea', $i->title) + [
            'componente_id' => $id, 'item_id' => (int) $i->id,
            'estado' => $i->estado_aprobacion ?: $i->status,
        ])->all();

        return $this->respuesta(
            $this->nodoBase("tareas:{$id}", 'grupo', 'Tareas', true) + ['grupo' => 'tareas', 'componente_id' => $id],
            $nodos,
            $p
        );
    }

    private function evidencias(int $id, int $pagina, int $porPagina): ?array
    {
        $c = DevctlComponent::query()->find($id, ['id', 'version_actual']);
        if (! $c) {
            return null;
        }
        // El texto de la evidencia se lee en el expediente; aquí solo lo que la ubica.
        $p = DevctlEvidence::query()->where('component_id', $id)->orderByDesc('id')
            ->paginate($porPagina, ['id', 'tipo', 'origen', 'fecha', 'version', 'vigente_hasta'], 'page', $pagina);

        $nodos = collect($p->items())->map(fn (DevctlEvidence $e) => $this->nodoBase("evidencia:{$e->id}", 'evidencia', $e->origen) + [
            'componente_id' => $id, 'tipo_evidencia' => $e->tipo, 'version' => $e->version,
            'fecha' => $e->fecha->toDateString(), 'estado' => $e->vigencia($c->version_actual),
        ])->all();

        return $this->respuesta(
            $this->nodoBase("evidencias:{$id}", 'grupo', 'Evidencias', true) + ['grupo' => 'evidencias', 'componente_id' => $id],
            $nodos,
            $p
        );
    }

    private function consultaComponentes(): Builder
    {
        $vinculos = fn (string $estado) => DB::table('devctl_component_items as v')->selectRaw('count(*)')
            ->whereColumn('v.component_id', 'devctl_components.id')->where('v.estado', $estado);

        return DevctlComponent::query()
            ->select([
                'id', 'clave', 'nombre', 'tipo', 'area', 'padre_id', 'clasificacion', 'estado_desarrollo',
                'estado_operativo', 'estado_auditoria', 'criticidad', 'desaparecido_at', 'version_actual',
            ])
            ->selectSub($vinculos('confirmado'), 'items_confirmados')
            ->selectSub($vinculos('sugerido'), 'items_sugeridos')
            ->selectSub(
                $vinculos('confirmado')->join('roadmap_items as i', 'i.id', '=', 'v.roadmap_item_id')->where('i.status', 'pending'),
                'items_pendientes'
            )
            ->selectSub(
                DB::table('devctl_components as h')->selectRaw('count(*)')->whereColumn('h.padre_id', 'devctl_components.id'),
                'hijos_total'
            )
            ->selectSub(
                DB::table('devctl_features as f')->selectRaw('count(*)')->whereColumn('f.component_id', 'devctl_components.id'),
                'funcionalidades_total'
            )
            ->selectSub(
                DB::table('devctl_evidences as e')->selectRaw('count(*)')->whereColumn('e.component_id', 'devctl_components.id'),
                'evidencias_total'
            )
            ->orderBy('nombre')->orderBy('id');
    }

    /** @param  array<int, DevctlComponent>  $componentes */
    private function nodosComponente(array $componentes, bool $conUbicacion = false): array
    {
        $calculos = $this->evaluacion->calcularVarios($componentes);

        return array_map(function (DevctlComponent $c) use ($calculos, $conUbicacion) {
            $calculo = $calculos[$c->id] ?? null;
            $evaluado = ($calculo['cobertura']['estado'] ?? null) === 'calculado';
            $nodo = $this->nodoBase("comp:{$c->id}", 'componente', $c->nombre, true) + [
                'componente_id'     => $c->id,
                'clave'             => $c->clave,
                'tipo'              => $c->tipo,
                'clasificacion'     => $c->clasificacion,
                'compartido'        => $c->tipo === 'compartido',
                'desaparecido'      => $c->desaparecido_at !== null,
                'estado_desarrollo' => $c->estado_desarrollo,
                'estado_operativo'  => $c->estado_operativo,
                'estado_auditoria'  => $c->estado_auditoria,
                'criticidad'        => $c->criticidad,
                'cobertura'         => $calculo['cobertura']['porcentaje'] ?? null,
                'verificado'        => $calculo['confianza']['porcentaje'] ?? null,
                // Sin nada evaluado no se sabe si hay bloqueos; sin items vinculados, si hay pendientes.
                'bloqueos'          => $evaluado ? count($calculo['bloqueos']) : null,
                'pendientes'        => (int) $c->items_confirmados ? (int) $c->items_pendientes : null,
                'subcomponentes'    => (int) $c->hijos_total,
            ];
            if ($conUbicacion) {
                $nodo['ubicacion'] = ($c->area ?: 'Sin área asignada') . ($c->padre ? " › {$c->padre->nombre}" : '');
            }

            return $nodo;
        }, $componentes);
    }

    /** Conteos de un grupo de componentes; la consulta recibida define el grupo. */
    private function resumen(Builder $consulta): \Illuminate\Database\Query\Builder
    {
        return $consulta->toBase()->selectRaw(
            "count(*) as total,
             coalesce(sum(clasificacion = 'confirmado'), 0) as confirmados,
             coalesce(sum(clasificacion = 'candidato'), 0) as candidatos,
             coalesce(sum(tipo = 'compartido'), 0) as compartidos,
             coalesce(sum(desaparecido_at is not null), 0) as desaparecidos,
             coalesce(sum(exists (select 1 from devctl_assessments a
                 where a.component_id = devctl_components.id and a.resultado in ('cumple', 'parcial', 'no_cumple'))), 0) as evaluados"
        );
    }

    private function conteos(object $f): array
    {
        $conteos = [];
        foreach (['total', 'confirmados', 'candidatos', 'compartidos', 'desaparecidos', 'evaluados'] as $campo) {
            $conteos[$campo] = (int) $f->{$campo};
        }

        return $conteos;
    }

    private function nodoArea(string $area, object $resumen): array
    {
        return $this->nodoBase("area:{$area}", 'area', $area !== '' ? $area : 'Sin área asignada', true)
            + ['resumen' => $this->conteos($resumen)];
    }

    private function nodoBase(string $id, string $nivel, string $nombre, bool $tieneHijos = false): array
    {
        return ['id' => $id, 'nivel' => $nivel, 'nombre' => $nombre, 'tiene_hijos' => $tieneHijos];
    }

    private function respuesta(array $padre, array $nodos, LengthAwarePaginator $p, array $fijos = []): array
    {
        return [
            'padre'      => $padre,
            // Los grupos de un componente van una sola vez, en la primera página.
            'fijos'      => $p->currentPage() === 1 ? $fijos : [],
            'nodos'      => array_values($nodos),
            'paginacion' => ['pagina' => $p->currentPage(), 'total' => $p->total(), 'paginas' => $p->lastPage()],
        ];
    }
}
