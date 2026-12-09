<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Models\ClientMainInformation;
use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use Illuminate\Support\Facades\DB;

/**
 * #2057 — buscador único del árbol del Mapa de Red (solo lectura). Busca en la base, no en lo cargado en el
 * cliente, y devuelve de cada resultado las ramas que hay que abrir para llegar a él sin traer el árbol completo.
 *
 * Reutiliza la forma de nodo de MapaRedProyectRepository (claves `layer-{id}`, `{clasificación}-{id}`,
 * `client-{id}`). Grupos en orden fijo, cada uno con límite y página; cada consulta va acotada (sin N+1).
 */
class BuscadorArbolService
{
    public const MIN_CHARS = 2;
    public const POR_GRUPO = 10;
    public const GRUPOS = ['site', 'olt', 'caja', 'mufa', 'troncal', 'equipo', 'otros', 'cliente'];

    /** Capas con grupo propio; las demás capas del árbol (y las carpetas) van en «otros». */
    private const CAPAS = ['site' => 'site', 'caja' => 'service_box', 'mufa' => 'junction_box', 'troncal' => 'route'];

    /** Equipos dentro de un site o gabinete. Charolas, drops y puertos de cliente no se listan. */
    private const EQUIPOS = ['rack', 'switch', 'router', 'organizer', 'splitter'];

    private const ETIQUETAS = [
        'site' => 'Site', 'olt' => 'OLT', 'service_box' => 'Caja', 'junction_box' => 'Mufa', 'route' => 'Troncal',
        'rack' => 'Rack', 'switch' => 'Switch', 'router' => 'Router', 'organizer' => 'Organizador', 'splitter' => 'Splitter',
        'puerto_pon' => 'Puerto PON', 'folder' => 'Carpeta', 'region' => 'Región', 'kmz' => 'KMZ', 'note' => 'Nota',
        'pole' => 'Poste', 'cupboard' => 'Gabinete', 'building' => 'Edificio', 'pack' => 'Reserva', 'source' => 'Fuente',
    ];

    /**
     * @param  ?string  $soloGrupo  para pedir la página siguiente de un solo grupo
     * @return array{q:string,pagina:int,resultados:array<int,array>,mas:array<int,string>}
     */
    public function buscar(string $q, bool $conClientes, ?string $soloGrupo = null, int $pagina = 1): array
    {
        $q = trim($q);
        $pagina = max(1, $pagina);
        $res = ['q' => $q, 'pagina' => $pagina, 'resultados' => [], 'mas' => []];
        if (mb_strlen($q) < self::MIN_CHARS) {
            return $res;
        }
        $like = addcslashes($q, '%_\\');
        $off = ($pagina - 1) * self::POR_GRUPO;
        foreach (self::GRUPOS as $grupo) {
            if (($soloGrupo && $grupo !== $soloGrupo) || ($grupo === 'cliente' && ! $conClientes)) {
                continue;
            }
            // Se pide uno de más para saber si hay otra página sin contar toda la tabla.
            $filas = match ($grupo) {
                'olt' => $this->equipos($like, ['olt'], $off),
                'equipo' => $this->equiposYPuertos($like, $off),
                'otros' => $this->otros($like, $off),
                'cliente' => $this->clientes($q, $like, $off),
                default => $this->capas($like, [self::CAPAS[$grupo]], $off),
            };
            if (count($filas) > self::POR_GRUPO) {
                $res['mas'][] = $grupo;
                $filas = array_slice($filas, 0, self::POR_GRUPO);
            }
            foreach ($filas as $f) {
                $res['resultados'][] = ['grupo' => $grupo] + $f;
            }
        }
        $res['resultados'] = $this->conCamino($res['resultados']);

        return $res;
    }

    /**
     * Condición y orden comunes: contiene el texto; primero el nombre exacto (sin espacios ni mayúsculas,
     * así «Z41 C6» empata con «Z41C6»), luego lo que empieza con él.
     */
    private function porNombre($consulta, string $columna, string $like)
    {
        // El texto tal cual lo escribió el usuario: se deshace el addcslashes('%_\\') de buscar().
        $exacto = str_replace(' ', '', mb_strtolower(preg_replace('/\\\\([%_\\\\])/', '$1', $like)));

        return $consulta->where($columna, 'like', "%{$like}%")
            ->orderByRaw("(REPLACE(LOWER({$columna}), ' ', '') = ?) DESC", [$exacto])
            ->orderByRaw("({$columna} LIKE ?) DESC", ["{$like}%"])->orderBy($columna);
    }

    private function capas(string $like, array $dialogs, int $off, int $limite = self::POR_GRUPO + 1, bool $excluir = false): array
    {
        // Primero solo los ids (salen del índice dialog+nombre_gen) y después sus datos: ordenar arrastrando
        // las coordenadas de las troncales cuesta varias veces más.
        $c = DB::table('mapared_layers')->select('id', 'nombre_gen');
        $excluir ? $c->whereNotIn('dialog', $dialogs) : $c->whereIn('dialog', $dialogs);
        $pagina = $this->porNombre($c, 'nombre_gen', $like)->orderBy('id')->offset($off)->limit($limite);

        return $this->porNombre(
            DB::query()->fromSub($pagina, 's')->join('mapared_layers as l', 'l.id', '=', 's.id')
                ->select('l.id', 'l.dialog', 's.nombre_gen', 'l.project_id', 'l.classification', 'l.coords'),
            's.nombre_gen', $like
        )->orderBy('l.id')->get()
            ->map(fn ($l) => $this->fila((int) $l->id, $l->dialog, $l->nombre_gen, "layer-{$l->id}", $l))
            ->all();
    }

    private function consultaDeEquipos()
    {
        return DB::table('mapared_devices as d')->join('mapared_layers as l', 'l.id', '=', 'd.layer_id');
    }

    private function equipos(string $like, array $tipos, int $off, int $limite = self::POR_GRUPO + 1): array
    {
        $c = $this->consultaDeEquipos()->whereIn('d.type', $tipos)
            ->select('d.id', 'd.type', 'd.name', 'l.id as capa', 'l.nombre_gen', 'l.project_id', 'l.classification', 'l.coords');

        return $this->porNombre($c, 'd.name', $like)->orderBy('d.id')->offset($off)->limit($limite)->get()
            ->map(fn ($d) => $this->fila((int) $d->id, $d->type, $d->name, "layer-{$d->capa}", $d, $d->nombre_gen))
            ->all();
    }

    /** Equipos y después los puertos PON (salidas de una OLT), como una sola lista paginada. */
    private function equiposYPuertos(string $like, int $off): array
    {
        $limite = $off + self::POR_GRUPO + 1;
        $filas = $this->equipos($like, self::EQUIPOS, 0, $limite);
        if (count($filas) < $limite) {
            $puertos = $this->consultaDeEquipos()->join('mapared_devices_ports as p', 'p.device_id', '=', 'd.id')
                ->where('d.type', 'olt')->where('p.type', 'out')
                ->where(fn ($w) => $w->where('p.name', 'like', "%{$like}%")->orWhere('d.name', 'like', "%{$like}%"))
                ->orderBy('d.name')->orderBy('p.name')->orderBy('p.id')->limit($limite - count($filas))
                ->get(['p.id', 'p.name as puerto', 'd.name as olt', 'l.id as capa', 'l.nombre_gen', 'l.project_id', 'l.classification', 'l.coords']);
            foreach ($puertos as $p) {
                $filas[] = $this->fila((int) $p->id, 'puerto_pon', "{$p->olt} · {$p->puerto}", "layer-{$p->capa}", $p, $p->nombre_gen);
            }
        }

        return array_slice($filas, $off, self::POR_GRUPO + 1);
    }

    /** Resto del árbol: carpetas y después las capas sin grupo propio. */
    private function otros(string $like, int $off): array
    {
        $limite = $off + self::POR_GRUPO + 1;
        $filas = $this->porNombre(DB::table('mapared_proyects')->select('id', 'name', 'parent_id', 'classification'), 'name', $like)
            ->orderBy('id')->limit($limite)->get()
            ->map(fn ($p) => [
                'tipo' => 'folder', 'id' => (int) $p->id, 'nombre' => $p->name, 'clave' => "{$p->classification}-{$p->id}",
                'carpeta' => $p->parent_id, 'clasificacion' => $p->classification, 'contenedor' => null, 'ubicado' => null,
            ])->all();
        if (count($filas) < $limite) {
            $fuera = [...array_values(self::CAPAS), 'client'];
            array_push($filas, ...$this->capas($like, $fuera, 0, $limite - count($filas), true));
        }

        return array_slice($filas, $off, self::POR_GRUPO + 1);
    }

    /** Clientes por nombre o número; después los enlaces de servicio por nombre o serie de la ONT. */
    private function clientes(string $q, string $like, int $off): array
    {
        $limite = $off + self::POR_GRUPO + 1;
        $c = ClientMainInformation::query();
        if (ctype_digit($q)) {
            $numero = ltrim($q, '0');
            $c->where('client_id', 'like', "{$numero}%")->orderByRaw('(client_id = ?) DESC', [(int) $numero])->orderBy('client_id');
        } else {
            // Cada palabra debe aparecer en el nombre o en alguno de los apellidos.
            foreach (preg_split('/\s+/', $like, -1, PREG_SPLIT_NO_EMPTY) as $palabra) {
                $c->whereRaw("CONCAT_WS(' ', name, father_last_name, mother_last_name) LIKE ?", ["%{$palabra}%"]);
            }
            $c->orderBy('name')->orderBy('father_last_name');
        }
        $repo = null;
        $filas = $c->orderBy('id')->limit($limite)
            ->get(['id', 'client_id', 'name', 'father_last_name', 'mother_last_name', 'estado', 'geodata'])
            ->map(function ($cli) use (&$repo) {
                $ubicado = $cli->geodata !== null && str_contains($cli->geodata, ',');
                $nodo = null;
                if ($ubicado) {
                    $repo ??= app(MapaRedProyectRepository::class);
                    $nodo = $repo->getClientNodeData($cli);
                }

                return [
                    'tipo' => 'cliente', 'id' => (int) $cli->id, 'numero' => $cli->client_id,
                    'nombre' => trim("{$cli->name} {$cli->father_last_name} {$cli->mother_last_name}"),
                    'clave' => $nodo['key'] ?? null, 'ubicado' => $ubicado, 'nodo' => $nodo, 'estado' => $cli->estado,
                ];
            })->all();
        if (count($filas) < $limite) {
            $enlaces = DB::table('mapared_enlaces_servicio as e')
                ->leftJoin('mapared_puertos as p', 'p.id', '=', 'e.puerto_nap_id')
                ->leftJoin('mapared_layers as l', fn ($j) => $j->on('l.id', '=', 'p.puertable_id')
                    ->where('p.puertable_type', 'like', '%MapaRedLayer'))
                ->where(fn ($w) => $w->where('e.cliente_nombre', 'like', "%{$like}%")->orWhere('e.ont_serie', 'like', "%{$like}%"))
                ->orderBy('e.cliente_nombre')->orderBy('e.id')->limit($limite - count($filas))
                ->get(['e.id', 'e.cliente_nombre', 'e.ont_serie', 'l.id as capa', 'l.nombre_gen', 'l.project_id', 'l.classification', 'l.coords']);
            foreach ($enlaces as $e) {
                $nombre = trim("{$e->cliente_nombre} · {$e->ont_serie}", ' ·');
                $filas[] = $e->capa
                    ? $this->fila((int) $e->id, 'enlace', $nombre, "layer-{$e->capa}", $e, $e->nombre_gen)
                    : ['tipo' => 'enlace', 'id' => (int) $e->id, 'nombre' => $nombre, 'clave' => null, 'ubicado' => false];
            }
        }

        return array_slice($filas, $off, self::POR_GRUPO + 1);
    }

    /** Fila de un resultado cuyo lugar en el árbol es una capa. */
    private function fila(int $id, string $tipo, ?string $nombre, string $clave, object $capa, ?string $contenedor = null): array
    {
        $coords = json_decode((string) $capa->coords, true);

        return [
            'tipo' => $tipo, 'id' => $id, 'nombre' => (string) $nombre, 'clave' => $clave,
            'carpeta' => $capa->project_id, 'clasificacion' => $capa->classification,
            'contenedor' => $contenedor, 'ubicado' => ! empty($coords),
        ];
    }

    /**
     * Añade a cada resultado la etiqueta de su tipo, su camino legible y las ramas a abrir (de la raíz hacia
     * abajo). Las carpetas ancestro de todos los resultados se leen en una sola consulta recursiva.
     */
    private function conCamino(array $resultados): array
    {
        $ids = array_values(array_unique(array_filter(array_column($resultados, 'carpeta'))));
        $carpetas = [];
        if ($ids) {
            $marcas = implode(',', array_fill(0, count($ids), '?'));
            foreach (DB::select("WITH RECURSIVE t AS (
                    SELECT id, parent_id, name FROM mapared_proyects WHERE id IN ($marcas)
                    UNION SELECT p.id, p.parent_id, p.name FROM mapared_proyects p JOIN t ON p.id = t.parent_id)
                SELECT id, parent_id, name FROM t", $ids) as $c) {
                $carpetas[$c->id] = $c;
            }
        }

        return array_map(function (array $r) use ($carpetas) {
            $r['etiqueta'] = self::ETIQUETAS[$r['tipo']] ?? ($r['tipo'] === 'enlace' ? 'Enlace' : ($r['tipo'] === 'cliente' ? 'Cliente' : 'Elemento'));
            if ($r['tipo'] === 'cliente') {
                $camino = ['Clientes', ...($r['estado'] ? [$r['estado']] : [])];
                $r['ramas'] = $r['clave'] ? ['root-node', 'client-root', "client-{$r['estado']}"] : [];
            } elseif (! isset($r['clasificacion'])) {
                $camino = [];
                $r['ramas'] = [];
            } else {
                $cadena = [];
                $id = $r['carpeta'];
                for ($i = 0; $id !== null && isset($carpetas[$id]) && $i < 30; $i++) {
                    array_unshift($cadena, $carpetas[$id]);
                    $id = $carpetas[$id]->parent_id;
                }
                $clase = $r['clasificacion'];
                $camino = [$clase === 'network' ? 'Red' : 'Proyectos', ...array_column($cadena, 'name')];
                if ($r['contenedor'] !== null) {
                    $camino[] = $r['contenedor'];
                }
                $r['ramas'] = ['root-node', "{$clase}-root", ...array_map(fn ($c) => "{$clase}-{$c->id}", $cadena)];
            }
            $r['camino'] = $camino;
            unset($r['carpeta'], $r['clasificacion'], $r['contenedor'], $r['estado']);

            return $r;
        }, $resultados);
    }
}
