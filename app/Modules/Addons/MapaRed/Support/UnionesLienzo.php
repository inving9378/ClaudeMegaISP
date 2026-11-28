<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use Illuminate\Support\Facades\DB;

/**
 * #2047 — conexiones hechas en el lienzo nuevo (`mapared_asignaciones_hilo`) vistas como uniones hilo ↔ puerto del
 * mapa viejo, para que la ruta encendida las siga. SOLO LECTURA. Emparejado (regla de #2037): cable = capa con el
 * mismo nombre; hilo = buffer corrido y número (`mapared_fibers` es la fuente de hilos). Un nombre ambiguo no se une.
 * Número fijo de consultas, ninguna por hilo.
 */
class UnionesLienzo
{
    /** @return array{P:array<int,array<int,object>>,F:array<int,array<int,object>>} uniones por id de puerto y de hilo */
    public static function cargar(): array
    {
        $r = ['P' => [], 'F' => []];
        $filas = DB::table('mapared_asignaciones_hilo as a')
            ->join('mapared_hilos as h', 'h.id', '=', 'a.hilo_id')
            ->join('mapared_cables as c', 'c.id', '=', 'h.cable_id')
            ->join('mapared_devices_ports as p', 'p.id', '=', 'a.device_port_id')
            ->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->get(['a.layer_id', 'a.device_port_id as puerto', 'h.buffer', 'h.numero', 'c.nombre',
                'p.name as puerto_nombre', 'p.vista', 'd.id as equipo', 'd.type as tipo']);
        if ($filas->isEmpty()) {
            return $r;
        }
        $fibraDe = self::fibras($filas);

        // Equipos de catálogo con cara frontal y trasera: la luz pasa al puerto del mismo nombre de la otra cara
        // (organizador y splitter ya tienen su propio salto en RutaLuzService).
        $conCaras = $filas->filter(fn ($f) => $f->vista && ! in_array($f->tipo, ['organizer', 'splitter'], true));
        $hermanos = $conCaras->isEmpty() ? collect() : DB::table('mapared_devices_ports')
            ->whereIn('device_id', $conCaras->pluck('equipo')->unique())->get(['id', 'name', 'device_id', 'vista'])->groupBy('device_id');

        $P = MapaRedDevicePort::class;
        $F = MapaRedFiber::class;
        foreach ($filas as $f) {
            $fibra = $fibraDe[self::clave($f->nombre).'|'.$f->buffer.':'.$f->numero] ?? null;
            if (! $fibra) {
                continue;
            }
            $u = (object) ['from_type' => $F, 'from_id' => $fibra, 'to_type' => $P, 'to_id' => (int) $f->puerto, 'layer_id' => (int) $f->layer_id];
            $r['F'][$fibra][] = $u;
            $r['P'][(int) $f->puerto][] = $u;
            if ($f->vista && ! in_array($f->tipo, ['organizer', 'splitter'], true)) {
                foreach ($hermanos[$f->equipo] ?? [] as $h) {
                    if ($h->name === $f->puerto_nombre && $h->vista && $h->vista !== $f->vista) {
                        $par = (object) ['from_type' => $P, 'from_id' => (int) $f->puerto, 'to_type' => $P, 'to_id' => (int) $h->id, 'layer_id' => (int) $f->layer_id];
                        $r['P'][(int) $f->puerto][] = $par;
                        $r['P'][(int) $h->id][] = $par;
                    }
                }
            }
        }

        return $r;
    }

    /** @return array<string,int> «cable|buffer:número» → id de `mapared_fibers` */
    private static function fibras($filas): array
    {
        $nombres = $filas->pluck('nombre')->map(fn ($n) => trim((string) $n))->filter()->unique()->values();
        if ($nombres->isEmpty()) {
            return [];
        }
        $capas = DB::table('mapared_layers')->whereIn('nombre_gen', $nombres)->get(['id', 'nombre_gen as nombre']);
        if ($capas->isEmpty()) {
            return [];
        }
        $fibras = DB::table('mapared_fibers')->whereIn('fiber_id', $capas->pluck('id'))
            ->get(['id', 'fiber_id', 'parent_buffer', 'buffer', 'number'])->groupBy('fiber_id');
        $capas = $capas->filter(fn ($c) => isset($fibras[$c->id]));
        $porNombre = $capas->groupBy(fn ($c) => self::clave($c->nombre));

        // Varias capas con el mismo nombre: primero la que entra a un site de la asignación; si no, la que ya tiene
        // conexiones. Si aun así hay más de una, no se adivina.
        $dudosas = $porNombre->filter(fn ($g) => $g->count() > 1)->flatten(1)->pluck('id');
        $entran = $conectadas = collect();
        if ($dudosas->isNotEmpty()) {
            $entran = DB::table('mapared_layers_routes')->whereIn('layer_id', $filas->pluck('layer_id')->unique())
                ->whereIn('route_id', $dudosas)->pluck('route_id')->flip();
            $ids = $dudosas->flatMap(fn ($c) => $fibras[$c]->pluck('id'));
            $usadas = DB::table('mapared_devices_ports_connections')
                ->where(fn ($q) => $q->where('from_type', MapaRedFiber::class)->whereIn('from_id', $ids))
                ->orWhere(fn ($q) => $q->where('to_type', MapaRedFiber::class)->whereIn('to_id', $ids))
                ->get(['from_type', 'from_id', 'to_id']);
            $conectadas = $usadas->map(fn ($u) => (int) ($u->from_type === MapaRedFiber::class ? $u->from_id : $u->to_id))->flip();
        }

        $r = [];
        foreach ($porNombre as $clave => $g) {
            if ($g->count() > 1) {
                $enSite = $g->filter(fn ($c) => isset($entran[$c->id]));
                $g = $enSite->isNotEmpty() ? $enSite : $g;
            }
            if ($g->count() > 1) {
                $g = $g->filter(fn ($c) => $fibras[$c->id]->contains(fn ($f) => isset($conectadas[$f->id])));
            }
            if ($g->count() !== 1) {
                continue;
            }
            foreach (TroncalesOrganizador::conBufferCorrido($fibras[$g->first()->id]) as $f) {
                $r[$clave.'|'.$f->corrido.':'.$f->number] = (int) $f->id;
            }
        }

        return $r;
    }

    private static function clave(?string $nombre): string
    {
        return mb_strtolower(trim((string) $nombre));
    }
}
