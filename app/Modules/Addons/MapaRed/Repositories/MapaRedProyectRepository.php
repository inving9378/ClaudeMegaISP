<?php

namespace App\Modules\Addons\MapaRed\Repositories;

use App\Models\ClientMainInformation;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedProyect;
use App\Repositories\BaseRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Espejo de App\Repositories\MapProyectRepository, apuntando a MapaRedProyect/MapaRedLayer
 * (MR-06a-4, item #9990336). Solo porta los métodos que consume LayersController — el resto
 * (JSTHREE, box/rack/etc.) pertenece al grupo "Mapas/infra" ya confirmado muerto (ver
 * docs/mapared-mr06-checklist-paridad-item-942.md §0), no se porta.
 */
class MapaRedProyectRepository extends BaseRepository
{
    /**
     * MR-22 Fase 4b (item #9991049): getNodes() mide ~1.97s con 1715 proyectos + 6689
     * layers + 3181 clientes (dev). Se abre en cada apertura del mapa sin filtro de zona
     * (fase 4b-2 futura). Mitigación (a) mínima: cache corto — se invalida en los eventos
     * de MapaRedProyect/MapaRedLayer (ver sus boot()) para que store/update/destroy nunca
     * devuelvan en su propia respuesta el árbol viejo.
     */
    public const NODES_CACHE_KEY = 'mapared:nodes:v2';
    public const NODES_CACHE_TTL = 300; // #2900: era 45 s; se invalida al guardar (eventos de MapaRedProyect/MapaRedLayer)
    /** #2225: árbol sin coordenadas ni datos; misma vigencia e invalidación que el completo. */
    public const SKELETON_CACHE_KEY = 'mapared:nodes:esqueleto:v1';
    /** #2904: contador de versión del esqueleto; la llave real lo lleva y se incrementa al invalidar. */
    public const SKELETON_VERSION_KEY = 'mapared:nodes:esqueleto:version';
    /** #2904: TTL de respaldo del esqueleto (la invalidación real es por versión). */
    public const SKELETON_CACHE_TTL = 3600;

    public static function skeletonCacheKey(): string
    {
        return self::SKELETON_CACHE_KEY . ':' . (int) Cache::get(self::SKELETON_VERSION_KEY, 0);
    }

    public static function invalidateNodesCache(): void
    {
        Cache::forget(self::NODES_CACHE_KEY);
        Cache::forget(self::SKELETON_CACHE_KEY);
        // #2904: subir la versión deja huérfana la llave anterior, aun si un cálculo en vuelo la escribe tarde.
        Cache::add(self::SKELETON_VERSION_KEY, 0, 86400 * 30);
        Cache::increment(self::SKELETON_VERSION_KEY);
        \App\Modules\Addons\MapaRed\Services\MapaRedZonaCache::invalidate();
    }

    public function getModel(): MapaRedProyect
    {
        return new MapaRedProyect();
    }

    public function getNodes()
    {
        return Cache::remember(self::NODES_CACHE_KEY, self::NODES_CACHE_TTL, function () {
            $nodes = $this->getDefaultNodes();
            $allNodes = $this->getProjectsTree();
            foreach ($allNodes as $node) {
                $is_layer = (bool)$node->is_layer;
                if (!$is_layer) {
                    $nodes[] = $this->getNodeData($node, 'project');
                    $nodes[] = $this->getNodeData($node, 'network');
                } else {
                    $nodes[] = $this->getNodeData($node, $node->classification);
                }
            }
            $clients = ClientMainInformation::whereNotNull('geodata')->get();
            foreach ($clients as $client) {
                $nodes[] = $this->getClientNodeData($client);
            }
            return $nodes;
        });
    }

    /**
     * #2225: los mismos nodos que getNodes() (claves, padres y orden) sin coordenadas ni datos pesados.
     * `has_coords` sustituye a `coords` para distinguir elementos de carpetas. Lo demás se pide con
     * getDetalle(). Aditivo: getNodes() no se toca.
     */
    public function getEsqueleto(): array
    {
        return Cache::remember(self::skeletonCacheKey(), self::SKELETON_CACHE_TTL, function () {
            $nodes = array_map(fn ($n) => $n + ['has_coords' => false], $this->getDefaultNodes());
            $rows = DB::select("with children AS (SELECT id, parent_id, name, classification, FALSE AS is_layer, 'mdi-folder-outline' AS icon, NULL AS icon_color, NULL AS color, NULL AS dialog, NULL AS type, NULL AS text, level, NULL AS layers, FALSE AS has_coords, NULL AS modelo_caja_id FROM mapared_proyects
                UNION all
                SELECT l.id, l.project_id AS parent_id, JSON_UNQUOTE(JSON_EXTRACT(DATA, CONCAT('$.',label))) AS name, l.classification, TRUE AS is_layer, l.icon, l.icon_color, l.color, l.dialog, l.type, l.text, l.level, CASE WHEN COUNT(r.id) = 0 THEN NULL ELSE JSON_ARRAYAGG(r.route_id) END AS layers, COALESCE(JSON_TYPE(l.coords) <> 'NULL', FALSE) AS has_coords, l.modelo_caja_id FROM mapared_layers l LEFT JOIN mapared_layers_routes r ON l.id=r.layer_id GROUP BY l.id)
                SELECT * FROM children ORDER BY parent_id, level");
            foreach ($rows as $row) {
                // Lo pesado no sale de la base: getNodeData() lo recibe vacío y aligerar() lo retira.
                $row->coords = $row->data = 'null';
                $row->weight = $row->distance = null;
                foreach ($row->is_layer ? [$row->classification] : ['project', 'network'] as $classification) {
                    $nodes[] = $this->aligerar($this->getNodeData($row, $classification), (bool) $row->has_coords)
                        + ['level' => $row->level];
                }
            }
            $clients = ClientMainInformation::whereNotNull('geodata')
                ->get(['id', 'client_id', 'estado', 'name', 'father_last_name', 'mother_last_name', 'geodata']);
            foreach ($clients as $client) {
                $nodes[] = $this->aligerar($this->getClientNodeData($client), true);
            }
            return $nodes;
        });
    }

    private function aligerar(array $node, bool $hasCoords): array
    {
        unset($node['coords'], $node['data'], $node['properties'], $node['weight'], $node['distance']);
        foreach (['text', 'icon_color', 'color', 'type', 'layers'] as $opcional) {
            if (array_key_exists($opcional, $node) && $node[$opcional] === null) {
                unset($node[$opcional]);
            }
        }
        return $node + ['has_coords' => $hasCoords];
    }

    /**
     * #2225: nodos COMPLETOS (idénticos a los de getNodes()) de las claves pedidas: layer-N, client-N y las
     * carpetas project-N / network-N. Las claves desconocidas o sin registro no devuelven nada.
     */
    public function getDetalle(array $keys): array
    {
        $ids = ['layer' => [], 'client' => [], 'project' => [], 'network' => []];
        foreach ($keys as $key) {
            if (preg_match('/^(layer|client|project|network)-(\d+)$/', $key, $m)) {
                $ids[$m[1]][(int) $m[2]] = true;
            }
        }
        $porClave = [];
        if ($capas = array_keys($ids['layer'])) {
            $marcas = implode(',', array_fill(0, count($capas), '?'));
            $rows = DB::select("SELECT l.id, l.project_id AS parent_id, JSON_UNQUOTE(JSON_EXTRACT(DATA, CONCAT('$.',label))) AS name, l.classification, TRUE AS is_layer, l.icon, l.icon_color, l.color, l.dialog, l.coords, l.data, l.weight, l.distance, l.type, l.text, CASE WHEN COUNT(r.id) = 0 THEN NULL ELSE JSON_ARRAYAGG(r.route_id) END AS layers, l.modelo_caja_id FROM mapared_layers l LEFT JOIN mapared_layers_routes r ON l.id=r.layer_id WHERE l.id IN ($marcas) GROUP BY l.id", $capas);
            foreach ($rows as $row) {
                $porClave['layer-' . $row->id] = $this->getNodeData($row, $row->classification);
            }
        }
        $carpetas = $ids['project'] + $ids['network'];
        if ($carpetas) {
            $marcas = implode(',', array_fill(0, count($carpetas), '?'));
            $rows = DB::select("SELECT id, parent_id, name, classification, FALSE AS is_layer, 'mdi-folder-outline' AS icon, NULL AS icon_color, NULL AS color, NULL AS dialog, NULL AS coords, NULL AS data, NULL AS weight, NULL AS distance, NULL AS type, NULL AS text, NULL AS layers, NULL AS modelo_caja_id FROM mapared_proyects WHERE id IN ($marcas)", array_keys($carpetas));
            foreach ($rows as $row) {
                foreach (['project', 'network'] as $classification) {
                    if (isset($ids[$classification][$row->id])) {
                        $porClave["$classification-{$row->id}"] = $this->getNodeData($row, $classification);
                    }
                }
            }
        }
        if ($clientes = array_keys($ids['client'])) {
            foreach (ClientMainInformation::whereNotNull('geodata')->whereIn('id', $clientes)->get() as $client) {
                $porClave['client-' . $client->id] = $this->getClientNodeData($client);
            }
        }
        // En el orden pedido: la paginación por rama conserva el orden del árbol.
        $nodes = [];
        foreach (array_unique($keys) as $key) {
            if (isset($porClave[$key])) {
                $nodes[] = $porClave[$key];
            }
        }
        return $nodes;
    }

    /** #2225: claves de los elementos (no carpetas) que cuelgan de un nodo, a cualquier profundidad. */
    public function getClavesDeRama(string $rama): array
    {
        $esqueleto = $this->getEsqueleto();
        $hijos = [];
        foreach ($esqueleto as $n) {
            $hijos[$n['parent_key'] ?? ''][] = $n['key'];
        }
        $dentro = [];
        $pila = [$rama];
        while ($pila) {
            foreach ($hijos[array_pop($pila)] ?? [] as $key) {
                if (!isset($dentro[$key])) {
                    $dentro[$key] = true;
                    $pila[] = $key;
                }
            }
        }
        $claves = [];
        foreach ($esqueleto as $n) {
            if (isset($dentro[$n['key']]) && ($n['is_layer'] ?? false)) {
                $claves[] = $n['key'];
            }
        }
        return $claves;
    }

    /**
     * #1543 (M2 F1a): marcadores de una zona. Aditivo: no toca getNodes() ni su caché.
     * Fuentes: capas tipo marker con coords {lat,lng} y clientes con geodata "lat,lng".
     * zoom >= umbral → mode 'points' (mismos campos que getNodes, tope duro + truncated);
     * zoom < umbral → mode 'grid' (conteos por celda global de 360/2^(zoom+2) grados).
     */
    public function getNodesByBbox(float $south, float $west, float $north, float $east, int $zoom): array
    {
        $cfg = config('mapared.zona');
        $latL = "CAST(JSON_UNQUOTE(JSON_EXTRACT(l.coords,'$.lat')) AS DECIMAL(10,6))";
        $lngL = "CAST(JSON_UNQUOTE(JSON_EXTRACT(l.coords,'$.lng')) AS DECIMAL(10,6))";
        $latC = "CAST(SUBSTRING_INDEX(c.geodata,',',1) AS DECIMAL(10,6))";
        $lngC = "CAST(TRIM(SUBSTRING_INDEX(c.geodata,',',-1)) AS DECIMAL(10,6))";
        $whereL = "l.type='marker' AND JSON_EXTRACT(l.coords,'$.lat') IS NOT NULL AND $latL BETWEEN ? AND ? AND $lngL BETWEEN ? AND ?";
        // c.deleted_at: getNodes() lee clientes con Eloquent (SoftDeletes); el SQL directo debe excluirlos igual.
        $whereC = "c.deleted_at IS NULL AND c.geodata IS NOT NULL AND c.geodata LIKE '%,%' AND $latC BETWEEN ? AND ? AND $lngC BETWEEN ? AND ?";
        $b = [$south, $north, $west, $east];

        if ($zoom < $cfg['zoom_umbral_puntos']) {
            $cell = 360 / (2 ** ($zoom + 2));
            $celdas = [];
            $sumar = function ($rows, $campo) use (&$celdas, $cell) {
                foreach ($rows as $r) {
                    $k = $r->fy . ':' . $r->fx;
                    $celdas[$k] ??= [
                        'lat' => round(($r->fy + 0.5) * $cell, 6), 'lng' => round(($r->fx + 0.5) * $cell, 6),
                        'count' => 0, 'nodes' => 0, 'clients' => 0,
                    ];
                    $celdas[$k]['count'] += $r->n;
                    $celdas[$k][$campo] += $r->n;
                }
            };
            $sumar(DB::select("SELECT FLOOR($latL/$cell) fy, FLOOR($lngL/$cell) fx, COUNT(*) n FROM mapared_layers l WHERE $whereL GROUP BY fy, fx", $b), 'nodes');
            $sumar(DB::select("SELECT FLOOR($latC/$cell) fy, FLOOR($lngC/$cell) fx, COUNT(*) n FROM client_main_information c WHERE $whereC GROUP BY fy, fx", $b), 'clients');
            return ['mode' => 'grid', 'zoom' => $zoom, 'cell_degrees' => $cell, 'cells' => array_values($celdas),
                'total' => array_sum(array_column($celdas, 'count'))];
        }

        $max = (int) $cfg['max_puntos'];
        $totalN = (int) DB::selectOne("SELECT COUNT(*) n FROM mapared_layers l WHERE $whereL", $b)->n;
        $totalC = (int) DB::selectOne("SELECT COUNT(*) n FROM client_main_information c WHERE $whereC", $b)->n;
        $rows = DB::select("SELECT l.id, l.project_id AS parent_id, JSON_UNQUOTE(JSON_EXTRACT(l.data, CONCAT('$.',l.label))) AS name, l.classification, TRUE AS is_layer, l.icon, l.icon_color, l.color, l.dialog, l.coords, l.data, l.weight, l.distance, l.type, l.text,
            (SELECT JSON_ARRAYAGG(r.route_id) FROM mapared_layers_routes r WHERE r.layer_id = l.id) AS layers, l.modelo_caja_id
            FROM mapared_layers l WHERE $whereL LIMIT $max", $b);
        $nodes = [];
        foreach ($rows as $r) {
            $nodes[] = $this->getNodeData($r, $r->classification);
        }
        $resto = max(0, $max - count($nodes));
        if ($resto > 0) {
            foreach (ClientMainInformation::query()->whereRaw(str_replace('c.', 'client_main_information.', $whereC), $b)->limit($resto)->get() as $client) {
                $nodes[] = $this->getClientNodeData($client);
            }
        }
        return ['mode' => 'points', 'zoom' => $zoom, 'nodes' => $nodes, 'total' => $totalN + $totalC,
            'truncated' => ($totalN + $totalC) > count($nodes)];
    }

    /**
     * #1544 (M2 F1b): hijos DIRECTOS de un nodo del árbol, con la misma forma que getNodes()
     * (aditivo: getNodes no se toca). Recorrer todas las ramas desde 'root-node' == getNodes().
     * Sin caché: cada llamada es pequeña (solo una rama).
     */
    public function getChildren(string $parentKey): array
    {
        $nodes = [];
        if ($parentKey === 'root-node') {
            foreach ($this->getDefaultNodes() as $n) {
                if ($n['parent_key'] === 'root-node') {
                    $nodes[] = $n;
                }
            }
            return $nodes;
        }
        if ($parentKey === 'client-root') {
            foreach ($this->getDefaultNodes() as $n) {
                if ($n['parent_key'] === 'client-root') {
                    $nodes[] = $n;
                }
            }
            return $nodes;
        }
        if (!preg_match('/^([a-z]+)-(.+)$/', $parentKey, $m)) {
            return [];
        }
        [, $prefix, $rest] = $m;
        if ($prefix === 'client') {
            $clients = ClientMainInformation::whereNotNull('geodata')->where('estado', $rest)->get();
            foreach ($clients as $client) {
                $nodes[] = $this->getClientNodeData($client);
            }
            return $nodes;
        }
        if ($rest === 'root') {
            $parentId = null;
        } elseif (ctype_digit($rest)) {
            $parentId = (int)$rest;
        } else {
            return [];
        }
        foreach ($this->getChildrenRows($parentId, $prefix) as $row) {
            if (!(bool)$row->is_layer) {
                $nodes[] = $this->getNodeData($row, $prefix);
            } else {
                $nodes[] = $this->getNodeData($row, $row->classification);
            }
        }
        return $nodes;
    }

    private function getChildrenRows(?int $parentId, string $classification): array
    {
        $rows = [];
        if (in_array($classification, ['project', 'network'], true)) {
            $w = $parentId === null ? 'parent_id IS NULL' : 'parent_id = ?';
            $rows = DB::select("SELECT id, parent_id, name, classification, FALSE AS is_layer, 'mdi-folder-outline' AS icon, NULL AS icon_color, NULL AS color, NULL AS dialog, NULL AS coords, NULL AS data, NULL AS weight, NULL AS distance, NULL AS type, NULL AS text, level, NULL AS layers, NULL AS modelo_caja_id FROM mapared_proyects WHERE $w ORDER BY level", $parentId === null ? [] : [$parentId]);
        }
        $w = $parentId === null ? 'l.project_id IS NULL' : 'l.project_id = ?';
        $bind = $parentId === null ? [$classification] : [$parentId, $classification];
        $layers = DB::select("SELECT l.id, l.project_id AS parent_id, JSON_UNQUOTE(JSON_EXTRACT(DATA, CONCAT('$.',label))) AS name, l.classification, TRUE AS is_layer, l.icon, l.icon_color, l.color, l.dialog, l.coords, l.data, l.weight, l.distance, l.type, l.text, l.level, CASE WHEN COUNT(r.id) = 0 THEN NULL ELSE JSON_ARRAYAGG(r.route_id) END AS layers, l.modelo_caja_id FROM mapared_layers l LEFT JOIN mapared_layers_routes r ON l.id=r.layer_id WHERE $w AND l.classification = ? GROUP BY l.id ORDER BY l.level", $bind);
        return array_merge($rows, $layers);
    }

    public function getDataFromObject($node)
    {
        return $node instanceof MapaRedProyect ? $this->getProjectData($node) : $this->getLayerData($node);
    }

    public function getLayersFromIds($ids)
    {
        $layers = MapaRedLayer::whereIn('id', $ids)->get();
        $nodes = [];
        foreach ($layers as $node) {
            $nodes[] = $this->getLayerData($node);
        }
        return $nodes;
    }

    public function getProjectData($node)
    {
        return [
            'id' => $node->id,
            'key' => sprintf('project-%d', $node->id),
            'parent_key' => sprintf('project-%s', $node->parent_id ?? 'root'),
            'name' => $node->name,
            'text' => $node->name,
            'level' => $node->level,
            'text_node' => $node->name,
            'classification' => 'project',
            'parent_id' => $node->parent_id,
            'is_layer' => false,
            'icon' => 'mdi-folder-outline',
            'icon_color' => null,
            'dialog' => 'folder',
            'coords' => null,
            'data' => null,
            'type' => null,
            'color' => null,
        ];
    }

    public function getLayerData($node)
    {
        // #2663: la fila del árbol sale vacía si data[label] no existe; respaldo text → data.name.
        $nombre = $node->data[$node->label] ?? $node->text ?? ($node->data['name'] ?? null);

        return [
            'id' => $node->id,
            'key' => sprintf('layer-%d', $node->id),
            'parent_key' => sprintf('%s-%s', $node->classification, $node->project_id ?? 'root'),
            'name' => $nombre,
            'text' => $node->text,
            'level' => $node->level,
            'text_node' => $nombre,
            'classification' => $node->classification,
            'parent_id' => $node->project_id,
            'is_layer' => true,
            'icon' => $node->icon,
            'icon_color' => $node->icon_color,
            'weight' => $node->weight,
            'distance' => $node->distance,
            'dialog' => $node->dialog,
            'coords' => $node->coords,
            'properties' => $node->data,
            'data' => $node->data,
            'type' => $node->type,
            'color' => $node->color,
            'layers' => $node->layers,
            'modelo_caja_id' => $node->modelo_caja_id,
        ];
    }

    public function getDefaultNodes()
    {
        $nodes = [
            [
                'id' => null,
                'key' => 'root-node',
                'parent_key' => null,
                'name' => 'Meganet',
                'text_node' => 'Meganet',
                'classification' => null,
                'parent_id' => null,
                'is_layer' => false,
                'icon' => 'mdi-folder-outline',
            ],
            [
                'id' => null,
                'key' => 'network-root',
                'parent_key' => 'root-node',
                'name' => 'Red',
                'text_node' => 'Red',
                'classification' => null,
                'parent_id' => null,
                'is_layer' => false,
                'icon' => 'mdi-folder-outline',
            ],
            [
                'id' => null,
                'key' => 'project-root',
                'parent_key' => 'root-node',
                'name' => 'Proyectos',
                'text_node' => 'Proyectos',
                'classification' => 'project',
                'parent_id' => null,
                'is_layer' => false,
                'icon' => 'mdi-folder-outline',
            ],
            [
                'id' => null,
                'key' => 'client-root',
                'parent_key' => 'root-node',
                'name' => 'Clientes',
                'text_node' => 'Clientes',
                'classification' => null,
                'parent_id' => null,
                'is_layer' => false,
                'icon' => 'mdi-folder-outline',
                'text' => 'Cliente',
            ],
        ];
        $states = ClientMainInformation::whereNotNull('estado')->distinct()->pluck('estado');
        foreach ($states as $s) {
            $nodes[] = [
                'id' => $s,
                'key' => sprintf('client-%s', $s),
                'parent_key' => 'client-root',
                'text' => 'Cliente',
                'name' => $s,
                'icon' => 'mdi-folder-outline',
                'text_node' => $s,
                'classification' => null,
                'parent_id' => null,
            ];
        }
        return $nodes;
    }

    public function getNodeData($node, $classification = 'project')
    {
        $is_layer = (bool)$node->is_layer;
        // #2663: si data[label] no existe, la fila del árbol salía vacía; respaldo text → data.name.
        $nombre = $node->name ?? null;
        if (($nombre === null || $nombre === '') && $is_layer) {
            $nombre = $node->text ?? (json_decode($node->data ?? 'null', true)['name'] ?? null);
        }
        return [
            'id' => $node->id,
            'key' => sprintf('%s-%d', $is_layer ? 'layer' : $classification, $node->id),
            'parent_key' => sprintf('%s-%s', $classification, $node->parent_id ?? 'root'),
            'name' => $nombre,
            'text' => $node->text,
            'text_node' => $nombre,
            'classification' => $classification,
            'parent_id' => $node->parent_id,
            'is_layer' => $is_layer,
            'icon' => $node->icon,
            'icon_color' => $node->icon_color,
            'weight' => $node->weight,
            'distance' => $node->distance,
            'dialog' => $node->dialog ?? 'folder',
            'coords' => json_decode($node->coords ?? "null") ?? null,
            'data' => json_decode($node->data ?? "null") ?? null,
            'properties' => json_decode($node->data ?? "null") ?? null,
            'type' => $node->type,
            'color' => $node->color,
            // #1541: se conserva aunque el Paso 0 (#1540) lo marcó sin uso. El front sí lo lee del nodo:
            // mapUtils.js «Recalcular distancia de marcadores» filtra n.layers, y showRoutesLayer/getRoutesByLayer
            // lo leen vía layer.properties (= el nodo, mapUtils.js:633) al mover un marcador sobre sus rutas.
            'layers' => json_decode($node->layers ?? "null") ?? null,
        ] + (isset($node->modelo_caja_id) ? ['modelo_caja_id' => (int) $node->modelo_caja_id] : []); // #3229: solo si tiene
    }

    public function getClientNodeData($item)
    {
        $coords = explode(',', $item->geodata, 2);
        $coords = [
            'lat' => (float)trim($coords[0]),
            'lng' => (float)trim($coords[1]),
        ];
        $state = $item->estado;
        $color = \App\Support\EstadoCliente::color($state);
        return [
            'id' => $item->id,
            'key' => 'client-' . $item->id,
            'parent_key' => sprintf('client-%s', $state),
            'text' => 'Cliente',
            'coords' => $coords,
            'name' => $item->client_name_with_fathers_names,
            'text_node' => $item->client_name_with_fathers_names,
            'icon' => 'mdi-account',
            'icon_color' => '#FFFFFF',
            'color' => $color,
            'dialog' => 'client',
            'type' => 'marker',
            'is_layer' => true,
            'classification' => 'client',
            'properties' => [
                'id' => $item->id,
                'client_id' => $item->client_id,
                'name' => $item->client_name_with_fathers_names,
            ],
        ];
    }

    public function getProjectsTree()
    {
        return DB::select("with children AS (SELECT id, parent_id, name, classification, FALSE AS is_layer, 'mdi-folder-outline' AS icon, NULL AS icon_color, NULL AS color, NULL AS dialog, NULL AS coords, NULL AS data, NULL AS weight, NULL AS distance, NULL AS type, NULL AS text, level, NULL AS layers, NULL AS modelo_caja_id FROM mapared_proyects
            UNION all
            SELECT l.id, l.project_id AS parent_id, JSON_UNQUOTE(JSON_EXTRACT(DATA, CONCAT('$.',label))) AS name, l.classification, TRUE AS is_layer, l.icon, l.icon_color, l.color, l.dialog, l.coords, l.data, l.weight, l.distance, l.type, l.text, l.level, CASE WHEN COUNT(r.id) = 0 THEN NULL ELSE JSON_ARRAYAGG(r.route_id) END AS layers, l.modelo_caja_id FROM mapared_layers l LEFT JOIN mapared_layers_routes r ON l.id=r.layer_id GROUP BY l.id)
            SELECT * FROM children ORDER BY parent_id, level");
    }
}
