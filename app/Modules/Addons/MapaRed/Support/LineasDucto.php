<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Optica\PresupuestoOptico;
use App\Modules\Addons\MapaRed\Services\PresupuestoCajaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #2067 — qué tramos ducto → puerto hay que dibujar en el lienzo del site. SOLO LECTURA.
 * Junta las asignaciones del lienzo (`mapared_asignaciones_hilo`) con las conexiones hilo → puerto del mapa
 * viejo (incluida la regla del nombre de #2037, sin puerto guardado). Un hilo sale una sola vez: manda el
 * lienzo. Lo que viola la regla del ducto (frente de un organizador o equipo activo) se entrega con `aviso`,
 * nunca se borra. Consultas fijas por site, ninguna por hilo.
 */
class LineasDucto
{
    /**
     * #2178: cada conexión bien hecha (puerto trasero de un organizador) trae su fusión: `fusion_db` (la del hilo si se
     * capturó; si no, la del puerto, organizador o catálogo) y `fusion_estimada` (nadie la ha capturado).
     *
     * @return array{traseros:array<int,array{id:int,ocupado:bool}>,cables:array<int,array{cable_id:int,entrada_id:int,nombre:string,ligado:bool,conexiones:array<int,array<string,mixed>>}>} */
    public static function delSite(int $site): array
    {
        // Cables que llegan por un ducto: tabla puente (#1976) y el campo viejo de la entrada.
        $entradaDe = DB::table('mapared_site_entrada_cables')->where('layer_id', $site)->orderBy('orden')->pluck('entrada_id', 'cable_id')->all()
            + DB::table('mapared_site_entradas')->where('layer_id', $site)->whereNotNull('cable_id')->pluck('id', 'cable_id')->all();
        if (! $entradaDe) {
            return ['cables' => [], 'traseros' => [], 'calidad_empalme_db' => config('mapared.calidad_empalme_db')];
        }
        $nombres = DB::table('mapared_cables')->whereIn('id', array_keys($entradaDe))->pluck('nombre', 'id');
        $conVista = Schema::hasColumn('mapared_devices_ports', 'vista');
        $puertos = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')->where('d.layer_id', $site)
            ->get(array_merge(['p.id', 'p.name', 'p.type', 'p.device_id', 'p.data as pdata', 'd.data as ddata', 'd.type as tipo', 'd.name as equipo'], $conVista ? ['p.vista'] : []))->keyBy('id');

        $porCable = [];
        $agregar = function (int $cable, int $tubo, int $numero, ?int $hilo, ?object $puerto, object|array $equipo, string $origen) use (&$porCable) {
            $porCable[$cable]["{$tubo}:{$numero}"] ??= [
                'hilo_id' => $hilo, 'tubo' => $tubo, 'hilo' => $numero, 'origen' => $origen,
                'equipo_id' => (int) $equipo['id'], 'equipo' => $equipo['nombre'],
                'puerto_id' => $puerto ? (int) $puerto->id : null, 'puerto' => $puerto->name ?? null,
                'aviso' => $puerto ? self::aviso($puerto) : null,
            ];
        };
        $equipoDe = fn (object $p) => ['id' => $p->device_id, 'nombre' => $p->equipo];

        $nuevas = DB::table('mapared_asignaciones_hilo as a')->join('mapared_hilos as h', 'h.id', '=', 'a.hilo_id')
            ->where('a.layer_id', $site)->whereIn('a.cable_id', array_keys($entradaDe))
            ->get(['a.*', 'h.buffer', 'h.numero']);
        $fusionDeHilo = []; // «hilo:puerto» → dB capturados
        foreach ($nuevas as $a) {
            if (($a->perdida_fusion_db ?? null) !== null) {
                $fusionDeHilo["{$a->hilo_id}:{$a->device_port_id}"] = (float) $a->perdida_fusion_db;
            }
            if ($p = $puertos[$a->device_port_id] ?? null) {
                $agregar((int) $a->cable_id, (int) $a->buffer, (int) $a->numero, (int) $a->hilo_id, $p, $equipoDe($p), 'lienzo');
            }
        }

        $troncales = TroncalesOrganizador::delSite($site)['troncales'];
        $sinPuerto = [];
        foreach ($troncales as $t) {
            if (! isset($entradaDe[$t['cable_id']])) {
                continue;
            }
            $orgs = collect($t['organizadores'])->keyBy('id');
            foreach ($t['hilos'] as $h) {
                $p = $h['puerto_id'] ? ($puertos[$h['puerto_id']] ?? null) : null;
                $fila = [$t['cable_id'], $h['buffer'], $h['numero'], $h['hilo_id'], $p, ['id' => $h['equipo_id'], 'nombre' => $orgs[$h['equipo_id']]['nombre'] ?? ''], 'mapa'];
                if ($p) {
                    $agregar(...$fila);
                } else {
                    $sinPuerto[] = $fila;
                }
            }
        }
        // Conexiones del mapa viejo directo a un equipo que no es organizador (violan la regla).
        foreach (TroncalesOrganizador::conexionesAEquipos($puertos->reject(fn ($p) => CaraPuerto::esOrganizador($p->tipo))->keys(), $nombres) as $c) {
            $p = $puertos[$c['puerto_id']];
            $agregar($c['cable_id'], $c['buffer'], $c['numero'], $c['hilo_id'], $p, $equipoDe($p), 'mapa');
        }
        // «Conectada por nombre, sin puerto registrado» solo cubre lo que no tiene puerto en ningún lado.
        foreach ($sinPuerto as $fila) {
            $agregar(...$fila);
        }

        $optico = new PresupuestoOptico(config('mapared.optica', []));
        $mismoNombre = $puertos->groupBy(fn ($p) => $p->device_id.'|'.$p->name);
        $conFusion = function (array $c) use ($puertos, $mismoNombre, $fusionDeHilo, $optico) {
            $p = $c['puerto_id'] ? $puertos[$c['puerto_id']] : null;
            if (! $p || $c['aviso'] !== null) {
                return $c;
            }
            // La excepción de puerto puede estar guardada en cualquiera de las dos caras del mismo puerto.
            $excepcion = $mismoNombre[$p->device_id.'|'.$p->name]->sortBy(fn ($x) => $x->id === $p->id ? 0 : 1)
                ->map(fn ($x) => PresupuestoCajaService::ajuste($x->pdata))->first(fn ($x) => isset($x['fusion_pigtail_db'])) ?? [];
            $hilo = $fusionDeHilo["{$c['hilo_id']}:{$p->id}"] ?? null;
            [$db, $origen] = $optico->fusionPigtail(['hilo' => ['fusion_pigtail_db' => $hilo], 'puerto' => $excepcion,
                'organizador' => PresupuestoCajaService::ajuste($p->ddata)]);

            return $c + ['fusion_db' => round($db, 2), 'fusion_estimada' => $origen === 'catalogo'];
        };

        $cables = [];
        foreach ($entradaDe as $cable => $entrada) {
            $conexiones = $porCable[$cable] ?? [];
            ksort($conexiones, SORT_NATURAL);
            $conexiones = array_map($conFusion, array_values($conexiones));
            $cables[] = [
                'cable_id' => (int) $cable, 'entrada_id' => (int) $entrada, 'nombre' => (string) ($nombres[$cable] ?? "Cable {$cable}"),
                // «Ligado» = al menos un hilo llega bien a un organizador; si no, la pantalla muestra la punta «sin ligar».
                'ligado' => collect($conexiones)->contains(fn ($c) => $c['aviso'] === null),
                'conexiones' => $conexiones,
            ];
        }

        // Puertos traseros del site y si ya tienen un hilo (de cualquier cable): punto lleno o círculo vacío.
        $traseros = $puertos->filter(fn ($p) => CaraPuerto::esTrasero($p->tipo, $p->vista ?? null, $p->type));
        $conHilo = TroncalesOrganizador::puertosConHilo($traseros->keys())
            + DB::table('mapared_asignaciones_hilo')->whereIn('device_port_id', $traseros->keys())->pluck('cable_id', 'device_port_id')->all();

        return ['cables' => $cables, 'traseros' => $traseros->keys()->map(fn ($id) => ['id' => (int) $id, 'ocupado' => isset($conHilo[$id])])->values()->all(),
            'calidad_empalme_db' => config('mapared.calidad_empalme_db')];
    }

    private static function aviso(object $p): ?string
    {
        if (! CaraPuerto::esOrganizador($p->tipo)) {
            return "Conectado directo a un equipo activo ({$p->equipo}): corrígelo a mano.";
        }

        return CaraPuerto::esTrasero($p->tipo, $p->vista ?? null, $p->type) ? null : "Conectado al frente de {$p->equipo}: corrígelo a mano.";
    }
}
