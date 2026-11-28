<?php

namespace App\Modules\Addons\MapaRed\Services;

use Illuminate\Support\Facades\DB;

/**
 * #1948 — Árbol lateral del Mapa de Red por pedido: conteos pre-calculados, hijos paginados y
 * grupos (Zona, Colonia, Segmento de red). Solo lectura; no toca getNodes() ni su caché.
 *  - zona: carpetas raíz de clasificación "project" · segmento: carpetas raíz "network".
 *  - colonia: clientes con geodata agrupados por su colonia.
 */
class ArbolLateralService
{
    public const POR_PAGINA_MAX = 200;
    public const AGRUPACIONES = ['zona', 'colonia', 'segmento'];

    public static function pagina(int $page, int $per): array
    {
        $per = max(1, min(self::POR_PAGINA_MAX, $per));
        $page = max(1, $page);

        return [$page, $per, ($page - 1) * $per];
    }

    /** Conteos por nivel (tipo de elemento) sin traer ningún nodo. */
    public function conteosPorNivel(): array
    {
        $porNivel = DB::table('mapared_layers')->select('dialog', DB::raw('COUNT(*) n'))->groupBy('dialog')->pluck('n', 'dialog')->all();
        $clientes = (int) DB::table('client_main_information')->whereNull('deleted_at')->whereNotNull('geodata')->count();

        return [
            'carpetas' => (int) DB::table('mapared_proyects')->count(),
            'por_nivel' => array_map('intval', $porNivel),
            'clientes' => $clientes,
            'total' => array_sum($porNivel) + $clientes,
        ];
    }

    /**
     * Hijos directos de un nodo, paginados, con hijos_count pre-calculado (los hijos de un hijo
     * no se cargan hasta expandir). parent_key: root-node | project-<id> | network-<id> | project-root.
     */
    public function hijos(string $parentKey, int $page, int $per): array
    {
        [$page, $per, $off] = self::pagina($page, $per);
        if (! preg_match('/^(project|network)-(root|\d+)$/', $parentKey, $m) && $parentKey !== 'root-node') {
            return ['data' => [], 'meta' => ['page' => $page, 'per_page' => $per, 'total' => 0]];
        }
        if ($parentKey === 'root-node') {
            $m = [null, 'project', 'root'];
        }
        [, $clasif, $rest] = $m;
        $pid = $rest === 'root' ? null : (int) $rest;
        $wp = $pid === null ? 'parent_id IS NULL' : 'parent_id = ?';
        $wl = $pid === null ? 'l.project_id IS NULL' : 'l.project_id = ?';
        $b = $pid === null ? [] : [$pid];

        $totalCarp = (int) DB::selectOne("SELECT COUNT(*) n FROM mapared_proyects WHERE $wp AND classification = ?", [...$b, $clasif])->n;
        $totalCapas = (int) DB::selectOne("SELECT COUNT(*) n FROM mapared_layers l WHERE $wl AND l.classification = ?", [...$b, $clasif])->n;
        $filas = [];
        if ($off < $totalCarp) {
            foreach (DB::select(
                "SELECT p.id, p.name, 'carpeta' AS tipo,
                   (SELECT COUNT(*) FROM mapared_proyects c WHERE c.parent_id = p.id) + (SELECT COUNT(*) FROM mapared_layers x WHERE x.project_id = p.id) AS hijos_count
                 FROM mapared_proyects p WHERE p.$wp AND p.classification = ? ORDER BY p.level, p.id LIMIT $per OFFSET $off",
                [...$b, $clasif]
            ) as $r) {
                $filas[] = ['key' => "$clasif-{$r->id}", 'id' => (int) $r->id, 'name' => $r->name, 'tipo' => 'carpeta', 'hijos_count' => (int) $r->hijos_count];
            }
        }
        $falta = $per - count($filas);
        if ($falta > 0) {
            $offCapas = max(0, $off - $totalCarp);
            foreach (DB::select(
                "SELECT l.id, l.dialog, l.type, JSON_UNQUOTE(JSON_EXTRACT(l.data, CONCAT('$.', l.label))) AS name
                 FROM mapared_layers l WHERE $wl AND l.classification = ? ORDER BY l.level, l.id LIMIT $falta OFFSET $offCapas",
                [...$b, $clasif]
            ) as $r) {
                $filas[] = ['key' => "layer-{$r->id}", 'id' => (int) $r->id, 'name' => $r->name, 'tipo' => $r->dialog ?: $r->type, 'hijos_count' => 0];
            }
        }

        return ['data' => $filas, 'meta' => ['page' => $page, 'per_page' => $per, 'total' => $totalCarp + $totalCapas]];
    }

    /** Grupos con su conteo. $q filtra por nombre (búsqueda con debounce del lado del cliente). */
    public function grupos(string $agrupar, ?string $q, int $page, int $per): array
    {
        [$page, $per, $off] = self::pagina($page, $per);
        $like = $q !== null && $q !== '' ? '%'.addcslashes($q, '%_\\').'%' : null;

        if ($agrupar === 'colonia') {
            $w = 'c.deleted_at IS NULL AND c.geodata IS NOT NULL AND c.geodata LIKE \'%,%\''.($like ? ' AND COALESCE(co.name, \'Sin colonia\') LIKE ?' : '');
            $bind = $like ? [$like] : [];
            $total = (int) DB::selectOne("SELECT COUNT(*) n FROM (SELECT c.colony_id FROM client_main_information c LEFT JOIN colonies co ON co.id = c.colony_id WHERE $w GROUP BY c.colony_id) g", $bind)->n;
            $rows = DB::select("SELECT c.colony_id AS id, COALESCE(co.name, 'Sin colonia') AS name, COUNT(*) AS total
                FROM client_main_information c LEFT JOIN colonies co ON co.id = c.colony_id WHERE $w
                GROUP BY c.colony_id, co.name ORDER BY name LIMIT $per OFFSET $off", $bind);
        } else {
            $clasif = $agrupar === 'segmento' ? 'network' : 'project';
            $bind = [$clasif];
            $filtro = '';
            if ($like) {
                $filtro = ' AND r.name LIKE ?';
                $bind[] = $like;
            }
            $cte = "WITH RECURSIVE t AS (
                SELECT id, id AS raiz FROM mapared_proyects WHERE parent_id IS NULL AND classification = ?
                UNION ALL SELECT p.id, t.raiz FROM mapared_proyects p JOIN t ON p.parent_id = t.id)";
            $total = (int) DB::selectOne("SELECT COUNT(*) n FROM mapared_proyects r WHERE r.parent_id IS NULL AND r.classification = ?".($like ? ' AND r.name LIKE ?' : ''), $bind)->n;
            $rows = DB::select("$cte SELECT r.id, r.name, (SELECT COUNT(*) FROM t JOIN mapared_layers l ON l.project_id = t.id WHERE t.raiz = r.id) AS total
                FROM mapared_proyects r WHERE r.parent_id IS NULL AND r.classification = ? $filtro ORDER BY r.name LIMIT $per OFFSET $off", [$clasif, ...$bind]);
        }
        $data = array_map(fn ($r) => ['key' => $agrupar.':'.($r->id ?? 'sin'), 'id' => $r->id === null ? null : (int) $r->id, 'name' => $r->name, 'total' => (int) $r->total], $rows);

        return ['data' => $data, 'meta' => ['page' => $page, 'per_page' => $per, 'total' => $total, 'agrupar' => $agrupar]];
    }

    /** Elementos (con coordenadas, listos para pintar) de un grupo, paginados. */
    public function elementosDeGrupo(string $agrupar, ?int $id, int $page, int $per): array
    {
        [$page, $per, $off] = self::pagina($page, $per);
        if ($agrupar === 'colonia') {
            $w = 'c.deleted_at IS NULL AND c.geodata IS NOT NULL AND c.geodata LIKE \'%,%\' AND '.($id === null ? 'c.colony_id IS NULL' : 'c.colony_id = ?');
            $b = $id === null ? [] : [$id];
            $total = (int) DB::selectOne("SELECT COUNT(*) n FROM client_main_information c WHERE $w", $b)->n;
            $rows = DB::select("SELECT c.id, CONCAT_WS(' ', c.name, c.father_last_name) AS name, c.geodata FROM client_main_information c WHERE $w ORDER BY c.id LIMIT $per OFFSET $off", $b);
            $data = [];
            foreach ($rows as $r) {
                [$lat, $lng] = array_map('trim', explode(',', $r->geodata, 2)) + [null, null];
                $data[] = ['key' => "client-{$r->id}", 'id' => (int) $r->id, 'name' => $r->name, 'tipo' => 'cliente', 'lat' => is_numeric($lat) ? (float) $lat : null, 'lng' => is_numeric($lng) ? (float) $lng : null];
            }
        } else {
            $clasif = $agrupar === 'segmento' ? 'network' : 'project';
            $cte = "WITH RECURSIVE t AS (SELECT id FROM mapared_proyects WHERE id = ? AND classification = ?
                UNION ALL SELECT p.id FROM mapared_proyects p JOIN t ON p.parent_id = t.id)";
            $b = [(int) $id, $clasif];
            $total = (int) DB::selectOne("$cte SELECT COUNT(*) n FROM mapared_layers l JOIN t ON l.project_id = t.id", $b)->n;
            $rows = DB::select("$cte SELECT l.id, l.dialog, l.type, l.coords, JSON_UNQUOTE(JSON_EXTRACT(l.data, CONCAT('$.', l.label))) AS name
                FROM mapared_layers l JOIN t ON l.project_id = t.id ORDER BY l.id LIMIT $per OFFSET $off", $b);
            $data = [];
            foreach ($rows as $r) {
                $c = json_decode((string) $r->coords, true);
                $data[] = ['key' => "layer-{$r->id}", 'id' => (int) $r->id, 'name' => $r->name, 'tipo' => $r->dialog ?: $r->type,
                    'lat' => isset($c['lat']) ? (float) $c['lat'] : null, 'lng' => isset($c['lng']) ? (float) $c['lng'] : null];
            }
        }

        return ['data' => $data, 'meta' => ['page' => $page, 'per_page' => $per, 'total' => $total, 'agrupar' => $agrupar]];
    }
}
