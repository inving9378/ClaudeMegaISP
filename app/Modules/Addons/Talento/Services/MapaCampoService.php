<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoCarpetaRuta;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Support\AreaColaborador;
use App\Modules\Addons\Talento\Support\PermisosApp;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Pestaña «Mapa» de la app de campo (19-nov-2026, plática con el encargado de planta externa): la red
 * de fibra para ubicarse, solo para ver, y las órdenes de la persona como pines. Lo de editar la red
 * sigue solo en Mapa de red (web).
 *
 * 20-nov-2026: el mapa y los pines son solo de planta externa y de quien revisa sus carpetas.
 */
class MapaCampoService
{
    // dialog de mapared_layers → tipo que dibuja la app. Las notas internas y los clientes no se mandan.
    private const PUNTOS = [
        'service_box'  => 'caja',
        'junction_box' => 'empalme',
        'pole'         => 'poste',
        'site'         => 'site',
        'cupboard'     => 'gabinete',
        'kmz'          => 'otro',
    ];

    // Lo terminado se sigue viendo en verde unos días para que el técnico vea lo que ya cerró.
    private const DIAS_TERMINADAS = 7;

    public const AREA = 'Planta externa';

    /** Permiso de quien revisa las carpetas de pines (Talento → Recorridos). */
    public const PERMISO_REVISAR = 'talento.recorridos.manage';

    /**
     * Quién tiene la pestaña (20-nov-2026): el personal del área «Planta externa» (la asignada en su ficha o,
     * sin área, la de su departamento: Support/AreaColaborador, la misma regla de Equipos), el supervisor del
     * área, quien revisa las carpetas en Recorridos y el rol con talento.app.mapa.
     */
    public function veMapa(?User $user, ?TalentoColaborador $colaborador): bool
    {
        if (! $user || ! $colaborador || $colaborador->status !== 'active') {
            return false;
        }
        // Quien revisa las carpetas, o el rol con el permiso de la app (Roles y permisos → «App de campo»).
        if ($user->can(self::PERMISO_REVISAR) || $user->can(PermisosApp::MAPA)) {
            return true;
        }
        // 30-nov-2026 (Irving: el mapa lo tenía solo planta externa y los demás encargados no): quien puede ver dónde
        // va su gente (encargado con personal a cargo, o quien ve a todo el personal) tiene el mapa con «Mi gente»,
        // sea de planta externa o no.
        if (\App\Modules\Addons\Talento\Controllers\TalentoMobileUbicacionController::alcance($user) !== []) {
            return true;
        }
        $area = $this->area();
        if (! $area) {
            return Str::lower(Str::ascii(trim((string) $colaborador->department))) === Str::lower(self::AREA);
        }

        return AreaColaborador::pertenece($colaborador, $area) || (int) $area->supervisor_colaborador_id === (int) $colaborador->id;
    }

    /**
     * 12-dic-2026 (plática de la dirección: «la cobertura es para vendedores y para técnicos»): quién ve la pestaña
     * «Cobertura», que es solo el Mapa de red para ver (GET /mapa/red con redPara). La tienen quienes ya veían el mapa
     * y los vendedores (PermisosApp::prospecta). El mapa de trabajo de planta externa (carpetas, pines, rutas) sigue
     * siendo solo de veMapa.
     */
    public function veCobertura(?User $user, ?TalentoColaborador $colaborador): bool
    {
        if (! $user || ! $colaborador || $colaborador->status !== 'active') {
            return false;
        }

        return $this->veMapa($user, $colaborador) || PermisosApp::prospecta($user);
    }

    public function area(): ?TalentoArea
    {
        return TalentoArea::activas()->get()
            ->first(fn (TalentoArea $a) => Str::lower(Str::ascii(trim($a->nombre))) === Str::lower(self::AREA));
    }

    /**
     * Red en formato compacto: rutas [id, nombre, color, [[lat,lng]…]], puntos [id, tipo, nombre, lat, lng]
     * y zonas [id, nombre, [[lat,lng]…]]. La versión cambia cuando cambia la red; la app la guarda y solo
     * vuelve a bajar todo cuando no coincide. Solo las carpetas de la red vigente (carpetasRed()).
     *
     * @return array{version: string, rutas: array, puntos: array, zonas: array}
     */
    public function red(): array
    {
        $version = $this->versionRed();
        $carpetas = $this->carpetasRed();

        return Cache::remember('talento.mapa_campo.red.' . md5($version), now()->addHours(12), function () use ($version, $carpetas) {
            $rutas = $puntos = $zonas = [];
            DB::table('mapared_layers')
                ->when($carpetas !== null, fn ($q) => $q->whereIn('project_id', $carpetas))
                ->whereIn('dialog', ['route', 'region', ...array_keys(self::PUNTOS)])
                ->select(['id', 'type', 'dialog', 'color', 'coords', 'data', 'lat', 'lng', 'nombre_gen'])
                ->orderBy('id')
                ->chunk(1000, function ($filas) use (&$rutas, &$puntos, &$zonas) {
                    foreach ($filas as $f) {
                        $nombre = $this->nombre($f);
                        if ($f->dialog === 'route') {
                            if ($linea = $this->linea($f->coords)) {
                                $rutas[] = [$f->id, $nombre, $f->color ?: null, $linea];
                            }
                        } elseif ($f->dialog === 'region') {
                            if ($linea = $this->linea($f->coords)) {
                                $zonas[] = [$f->id, $nombre, $linea];
                            }
                        } elseif ($punto = $this->punto($f)) {
                            $puntos[] = [$f->id, self::PUNTOS[$f->dialog], $nombre, $punto[0], $punto[1]];
                        }
                    }
                });

            return ['version' => $version, 'rutas' => $rutas, 'puntos' => $puntos, 'zonas' => $zonas];
        });
    }

    /**
     * 10-dic-2026 (plática de la dirección): la red que le toca a la persona. La completa (red()) solo para quien la
     * administra (veRedCompleta); a los demás, la cobertura sin detalle y, alrededor de sus órdenes abiertas, la red.
     * Al cerrar la orden ya no la ve. La versión cambia con lo que ve, así la app vuelve a bajarla.
     *
     * 14-dic-2026 (regla de la dirección): el técnico ve la red solo a tarea_radio_m (300 m) a la redonda de cada orden
     * abierta suya: cajas, postes, empalmes y la fibra que pasa, recortada al círculo. Antes eran las 3 cajas más
     * cercanas a menos de 1.5 km y sin líneas. Las apps desde la 1.60 dibujan lo que llegue, sin cambios.
     *
     * @return array{version: string, alcance: string, rutas: array, puntos: array, zonas: array, cobertura?: array, cobertura_m?: int}
     */
    public function redPara(User $user, ?TalentoColaborador $colaborador): array
    {
        $red = $this->red();
        if (! config('talento.mapa_campo.frenos', true) || $this->veRedCompleta($user, $colaborador)) {
            return ['alcance' => 'completa'] + $red;
        }

        $radio = max(0.0, (float) config('talento.mapa_campo.tarea_radio_m', 300));
        // 12-dic-2026: el vendedor (Cobertura sin el mapa de trabajo) ve solo el halo, sin red ni zonas de órdenes.
        $centros = $this->veMapa($user, $colaborador) ? $this->centros($this->ordenesAbiertasDe($user)) : [];
        $puntos = $rutas = $zonas = [];
        if ($centros !== [] && $radio > 0) {
            foreach ($red['puntos'] as $p) {
                foreach ($centros as $c) {
                    if (self::cerca($c, (float) $p[3], (float) $p[4], $radio)) {
                        $puntos[$p[0]] = $p;
                        break;
                    }
                }
            }
            foreach ($red['rutas'] as $r) {
                foreach (self::recortar($r[3], $centros, $radio) as $tramo) {
                    $rutas[] = [$r[0], $r[1], $r[2], $tramo];
                }
            }
            foreach ($red['zonas'] as $z) {
                foreach ($centros as $c) {
                    if (self::dentro($c[0], $c[1], $z[2])) {
                        $zonas[$z[0]] = $z;
                        break;
                    }
                }
            }
        }
        ksort($puntos);
        ksort($zonas);
        $suyo = substr(md5(json_encode([$radio, array_keys($puntos), array_keys($zonas), array_column($rutas, 0)])), 0, 8);
        $cajas = array_filter($red['puntos'], fn ($p) => $p[1] === 'caja');

        return [
            'version'     => $red['version'] . '-c' . $suyo,
            'alcance'     => 'cobertura',
            'rutas'       => $rutas,
            'puntos'      => array_values($puntos),
            'zonas'       => array_values($zonas),
            // Solo el centro del halo, sin nombre ni tipo, a ~10 m.
            'cobertura'   => array_values(array_map(fn ($c) => [round((float) $c[3], 4), round((float) $c[4], 4)], $cajas)),
            'cobertura_m' => (int) config('talento.mapa_campo.cobertura_m', 300),
        ];
    }

    /**
     * Centros de búsqueda: las órdenes abiertas, sin repetir las que caen en el mismo sitio (~10 m).
     *
     * @param  array<int, array{0: float, 1: float}>  $ordenes
     * @return array<int, array{0: float, 1: float}>
     */
    private function centros(array $ordenes): array
    {
        $unicos = [];
        foreach ($ordenes as [$lat, $lng]) {
            $unicos[round($lat, 4) . ',' . round($lng, 4)] = [$lat, $lng];
        }

        return array_values($unicos);
    }

    /** ¿El punto está a menos de $radio metros del centro? Primero el recuadro, que es barato. */
    private static function cerca(array $c, float $lat, float $lng, float $radio): bool
    {
        $dLat = $radio / 111320.0;
        $dLng = $radio / (111320.0 * max(0.01, cos(deg2rad($c[0]))));
        if (abs($lat - $c[0]) > $dLat || abs($lng - $c[1]) > $dLng) {
            return false;
        }

        return self::metros($c[0], $c[1], $lat, $lng) <= $radio;
    }

    /**
     * Los tramos de una línea [[lat, lng], …] que quedan dentro de alguno de los círculos (unión): cada segmento se
     * corta contra cada círculo en un plano local (a 300 m el error es de centímetros), se juntan los intervalos y los
     * pedazos seguidos forman un solo tramo.
     *
     * @param  array<int, array{0: float, 1: float}>  $linea
     * @param  array<int, array{0: float, 1: float}>  $centros
     * @return array<int, array<int, array{0: float, 1: float}>>
     */
    private static function recortar(array $linea, array $centros, float $radio): array
    {
        // Solo los círculos que tocan el recuadro de la línea.
        $lats = array_column($linea, 0);
        $lngs = array_column($linea, 1);
        [$minLat, $maxLat, $minLng, $maxLng] = [min($lats), max($lats), min($lngs), max($lngs)];
        $cerca = [];
        foreach ($centros as $c) {
            $dLat = $radio / 111320.0;
            $dLng = $radio / (111320.0 * max(0.01, cos(deg2rad($c[0]))));
            if ($c[0] + $dLat >= $minLat && $c[0] - $dLat <= $maxLat && $c[1] + $dLng >= $minLng && $c[1] - $dLng <= $maxLng) {
                $cerca[] = $c;
            }
        }
        if ($cerca === []) {
            return [];
        }

        $tramos = [];
        $actual = null;
        $eps = 1e-9;
        for ($i = 0, $n = count($linea) - 1; $i < $n; $i++) {
            [$aLat, $aLng] = [(float) $linea[$i][0], (float) $linea[$i][1]];
            [$bLat, $bLng] = [(float) $linea[$i + 1][0], (float) $linea[$i + 1][1]];
            $intervalos = [];
            foreach ($cerca as $c) {
                $kx = 111320.0 * cos(deg2rad($c[0]));
                $ky = 111320.0;
                $fx = ($aLng - $c[1]) * $kx;
                $fy = ($aLat - $c[0]) * $ky;
                $dx = ($bLng - $aLng) * $kx;
                $dy = ($bLat - $aLat) * $ky;
                $a = $dx * $dx + $dy * $dy;
                $cc = $fx * $fx + $fy * $fy - $radio * $radio;
                if ($a < $eps) {
                    if ($cc <= 0) {
                        $intervalos[] = [0.0, 1.0];
                    }
                    continue;
                }
                $b = 2 * ($fx * $dx + $fy * $dy);
                $disc = $b * $b - 4 * $a * $cc;
                if ($disc < 0) {
                    continue;
                }
                $raiz = sqrt($disc);
                $t0 = max(0.0, (-$b - $raiz) / (2 * $a));
                $t1 = min(1.0, (-$b + $raiz) / (2 * $a));
                if ($t0 <= $t1) {
                    $intervalos[] = [$t0, $t1];
                }
            }
            if ($intervalos === []) {
                if ($actual !== null) {
                    $tramos[] = $actual;
                    $actual = null;
                }
                continue;
            }
            usort($intervalos, fn ($x, $y) => $x[0] <=> $y[0]);
            $unidos = [array_shift($intervalos)];
            foreach ($intervalos as [$t0, $t1]) {
                $ultimo = &$unidos[count($unidos) - 1];
                if ($t0 <= $ultimo[1] + $eps) {
                    $ultimo[1] = max($ultimo[1], $t1);
                } else {
                    $unidos[] = [$t0, $t1];
                }
                unset($ultimo);
            }
            $en = fn (float $t) => [round($aLat + ($bLat - $aLat) * $t, 6), round($aLng + ($bLng - $aLng) * $t, 6)];
            foreach ($unidos as [$t0, $t1]) {
                // Sigue el tramo del segmento anterior si este entra justo donde aquel salió.
                if ($actual !== null && $t0 <= $eps) {
                    $actual[] = $en($t1);
                } else {
                    if ($actual !== null) {
                        $tramos[] = $actual;
                    }
                    $actual = [$en($t0), $en($t1)];
                }
                if ($t1 < 1 - $eps) {
                    $tramos[] = $actual;
                    $actual = null;
                }
            }
        }
        if ($actual !== null) {
            $tramos[] = $actual;
        }

        // Un tramo que solo roza el borde (todos sus puntos iguales) no se dibuja.
        return array_values(array_filter($tramos, fn ($t) => count(array_unique(array_map('json_encode', $t))) >= 2));
    }

    /** Quien administra la red: el jefe de planta externa, quien revisa las carpetas de pines y los administradores. */
    public function veRedCompleta(User $user, ?TalentoColaborador $colaborador): bool
    {
        if ($user->can(self::PERMISO_REVISAR) || $user->hasAnyRole(['super-administrator', 'DESARROLLADOR'])) {
            return true;
        }
        $area = $this->area();

        return $area !== null && $colaborador !== null && (int) $area->supervisor_colaborador_id === (int) $colaborador->id;
    }

    /** @return array<int, array{0: float, 1: float}> ubicación de las órdenes abiertas asignadas a la persona */
    private function ordenesAbiertasDe(User $user): array
    {
        $abiertas = [];
        foreach ($this->ordenesDe($user)['ordenes'] as $o) {
            if (! empty($o['mia']) && in_array($o['estado'], AgendaOrdenesService::ESTADOS_ABIERTOS, true)
                && is_numeric($o['lat'] ?? null) && is_numeric($o['lng'] ?? null)) {
                $abiertas[] = [(float) $o['lat'], (float) $o['lng']];
            }
        }

        return $abiertas;
    }

    private static function metros(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1.0, sqrt($a)));
    }

    /** Punto dentro de un polígono [[lat, lng], …] (par-impar). */
    private static function dentro(float $lat, float $lng, array $poligono): bool
    {
        $dentro = false;
        $n = count($poligono);
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            [$yi, $xi] = [(float) $poligono[$i][0], (float) $poligono[$i][1]];
            [$yj, $xj] = [(float) $poligono[$j][0], (float) $poligono[$j][1]];
            if (($yi > $lat) !== ($yj > $lat) && $lng < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12) + $xi) {
                $dentro = ! $dentro;
            }
        }

        return $dentro;
    }

    public function versionRed(): string
    {
        $carpetas = $this->carpetasRed();
        $r = DB::table('mapared_layers')
            ->when($carpetas !== null, fn ($q) => $q->whereIn('project_id', $carpetas))
            ->selectRaw('COUNT(*) n, MAX(updated_at) u, MAX(id) m')->first();

        // Con las carpetas en la versión, la app vuelve a bajar la red cuando cambian.
        return "{$r->n}-{$r->m}-" . ($r->u ? strtotime($r->u) : 0) . ($carpetas !== null ? '-' . substr(md5(implode(',', $carpetas)), 0, 8) : '');
    }

    /**
     * 23-nov-2026 (el encargado de planta externa: «el mapa sale con varias líneas duplicadas»): ids de las
     * carpetas del Mapa de red que la app dibuja, las raíces de config talento.mapa_campo.carpetas_red y
     * todo lo que cuelga de ellas. Null = ninguna existe y se dibuja todo.
     *
     * @return int[]|null
     */
    public function carpetasRed(): ?array
    {
        $nombres = array_values(array_filter(array_map(fn ($n) => Str::lower(trim((string) $n)), (array) config('talento.mapa_campo.carpetas_red', []))));
        if (! $nombres) {
            return null;
        }
        $marcas = implode(',', array_fill(0, count($nombres), '?'));
        $ids = array_map(fn ($f) => (int) $f->id, DB::select(
            "WITH RECURSIVE t AS (SELECT id FROM mapared_proyects WHERE parent_id IS NULL AND LOWER(TRIM(name)) IN ($marcas)
             UNION ALL SELECT p.id FROM mapared_proyects p JOIN t ON p.parent_id = t.id) SELECT id FROM t ORDER BY id",
            $nombres
        ));

        return $ids ?: null;
    }

    /**
     * Órdenes de la persona con su ubicación: abiertas y las terminadas de los últimos días. La ubicación
     * sale del pin del que nació la orden, luego de las coordenadas de su plantilla, de la caja, del
     * cliente y al final de la propia orden. Las que no tienen ninguna solo se cuentan.
     *
     * @return array{ordenes: array, sin_ubicacion: int}
     */
    public function ordenesDe(User $user): array
    {
        // Quien revisa las carpetas ve todas las órdenes de planta externa (las suyas y las de su gente).
        $revisa = $user->can(self::PERMISO_REVISAR);
        // 2-dic-2026 (jefe de planta externa): también quien es del área; cualquiera de ellos las puede hacer.
        $delArea = \App\Modules\Addons\Talento\Support\PlantaExterna::esDelArea(\App\Modules\Addons\Talento\Support\Actor::for($user)->talento());
        $todas = $revisa || $delArea;
        $tipos = $todas ? \App\Modules\Addons\Talento\Support\PlantaExterna::tipos() : [];

        $tareas = Task::query()
            ->where(fn ($q) => $q->whereHas('users', fn ($u) => $u->where('users.id', $user->id))
                ->when($tipos, fn ($q) => $q->orWhereIn('talento_type_id', $tipos)))
            // La que el técnico canceló sale de su mapa mientras el supervisor la atiende; quien revisa sí la ve.
            ->when(! $revisa, fn ($q) => app(IncidenciasOrdenService::class)->scopeSinAbierta($q))
            ->where(fn ($q) => $q->whereNull('archived')->orWhere('archived', false))
            // 26-nov-2026 (pedido del jefe de planta externa): la que ya se validó sale del mapa; antes seguía 7 días.
            ->whereNull('validated_at')
            ->where(function ($q) {
                $q->whereIn('status', AgendaOrdenesService::ESTADOS_ABIERTOS)
                    ->orWhere(fn ($q) => $q->where('status', 'Done')->where('finish_at', '>=', now()->subDays(self::DIAS_TERMINADAS)));
            })
            ->with(['users:id,name,father_last_name'])
            ->get(['id', 'title', 'priority', 'status', 'start_date', 'start_time', 'caja_id', 'client_main_information_id', 'geo_data', 'talento_type_id',
                ...(Schema::hasColumn('tasks', 'estimado_minutos') ? ['estimado_minutos'] : [])]);

        $ubicaciones = $this->ubicaciones($tareas);
        $carpetas = $this->carpetasDe($tareas->pluck('id')->all());
        $deRuta = $this->rutasDe($tareas->pluck('id')->all());
        $ordenes = [];
        foreach ($tareas as $t) {
            if (! isset($ubicaciones[$t->id])) {
                continue;
            }
            [$lat, $lng] = $ubicaciones[$t->id];
            $ordenes[] = [
                'id'        => $t->id,
                'titulo'    => $t->title ?: 'Orden',
                'prioridad' => $t->priority,
                'estado'    => $t->status,
                'dia'       => $t->start_date ? substr((string) $t->start_date, 0, 10) : null,
                'hora'      => $t->start_time ? substr((string) $t->start_time, 11, 5) : null,
                'lat'       => $lat,
                'lng'       => $lng,
                // La app abre el detalle solo de las suyas; de las demás muestra a quién se asignó.
                'mia'       => $t->users->contains('id', $user->id),
                // 2-dic-2026: la puede abrir y hacer aunque no sea suya (es del área); la app abre su detalle.
                'puede_trabajar' => $t->users->contains('id', $user->id) || ($delArea && in_array((int) $t->talento_type_id, $tipos, true)),
                'asignados' => $t->users->map(fn ($u) => trim($u->name . ' ' . $u->father_last_name))->values()->all(),
                // 2-dic-2026: el tiempo que el jefe estimó (minutos).
                'estimado_min' => $t->estimado_minutos !== null ? (int) $t->estimado_minutos : null,
                // 26-nov-2026: la carpeta del pin del que salió; la app la esconde con su carpeta.
                'carpeta_id' => $carpetas[$t->id] ?? null,
                // 2-dic-2026: salió de la ruta dibujada (no tiene pin que la pinte: la app la muestra siempre).
                'de_ruta'    => isset($deRuta[$t->id]),
            ];
        }

        return [
            'ordenes'       => $ordenes,
            'sin_ubicacion' => $tareas->count() - count($ordenes),
            'rutas'         => $this->rutasTrazadas(array_unique(array_filter(array_column($ordenes, 'carpeta_id')))),
        ];
    }

    /** @return array<int, int> id de la tarea → carpeta (recorrido) del pin del que salió */
    private function carpetasDe(array $tareaIds): array
    {
        if (! $tareaIds || ! Schema::hasTable('talento_hallazgo_ordenes')) {
            return [];
        }

        $dePines = DB::table('talento_hallazgo_ordenes as ho')->join('talento_hallazgos as h', 'h.id', '=', 'ho.hallazgo_id')
            ->whereIn('ho.tarea_id', $tareaIds)->orderByDesc('ho.id')
            ->pluck('h.recorrido_id', 'ho.tarea_id')->map(fn ($id) => (int) $id)->all();

        return $dePines + $this->rutasDe($tareaIds);
    }

    /**
     * @return array<int, int> id de la tarea → carpeta de cuya ruta dibujada salió (2-dic-2026). Desde el 4-dic-2026
     * por la ruta (hay varias por carpeta), aunque después se haya quitado.
     */
    private function rutasDe(array $tareaIds): array
    {
        if (! $tareaIds || ! TalentoCarpetaRuta::disponible()) {
            return [];
        }

        return DB::table('talento_carpeta_rutas as r')->join('talento_recorridos as c', 'c.id', '=', 'r.recorrido_id')
            ->whereIn('r.tarea_id', $tareaIds)->whereNull('c.deleted_at')
            ->pluck('r.recorrido_id', 'r.tarea_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Las rutas que el jefe dibujó en la carpeta de esas órdenes (26-nov-2026): quien recibe la orden las ve en su
     * mapa para seguirlas, con lo que miden. 4-dic-2026: varias por carpeta, cada una con cómo va su orden (la app
     * la pinta verde cuando se cierra).
     */
    private function rutasTrazadas(array $carpetaIds): array
    {
        if (! $carpetaIds || ! TalentoCarpetaRuta::disponible()) {
            return [];
        }

        $rutas = TalentoCarpetaRuta::whereIn('recorrido_id', $carpetaIds)
            ->whereHas('carpeta')
            ->with('carpeta:id,titulo')
            ->orderBy('recorrido_id')->orderBy('numero')->orderBy('id')
            ->get()
            ->filter(fn (TalentoCarpetaRuta $r) => count($r->puntos ?? []) >= 2);
        $tareas = DB::table('tasks')->whereIn('id', $rutas->pluck('tarea_id')->filter()->unique()->values())
            ->get(['id', 'status', 'priority', 'validated_at', 'deleted_at', 'completed_by'])->keyBy('id');

        return $rutas->map(function (TalentoCarpetaRuta $r) use ($tareas) {
            $orden = $r->tarea_id
                ? CarpetasCampoService::estadoOrden(collect([$tareas->get($r->tarea_id)])->filter(), collect(), collect())
                : null;

            return [
                'carpeta_id' => (int) $r->recorrido_id,
                'ruta_id'    => $r->id,
                'nombre'     => $r->etiqueta(),
                'titulo'     => $r->carpeta?->titulo,
                'puntos'     => $r->puntos,
                'metros'     => (int) $r->metros,
                'orden'      => $orden ? ['id' => (int) $r->tarea_id, 'estado' => $orden['estado'], 'validada' => $orden['validada']] : null,
            ];
        })->values()->all();
    }

    /** @return array<int, array{0: float, 1: float}> id de la tarea → [lat, lng] */
    private function ubicaciones($tareas): array
    {
        $ids = $tareas->pluck('id')->all();
        if (! $ids) {
            return [];
        }

        $res = [];
        $poner = function (int $id, $lat, $lng) use (&$res) {
            if (! isset($res[$id]) && is_numeric($lat) && is_numeric($lng) && (float) $lat != 0.0) {
                $res[$id] = [round((float) $lat, 6), round((float) $lng, 6)];
            }
        };

        if (Schema::hasTable('talento_hallazgo_ordenes')) {
            DB::table('talento_hallazgo_ordenes as ho')->join('talento_hallazgos as h', 'h.id', '=', 'ho.hallazgo_id')
                ->whereIn('ho.tarea_id', $ids)->whereNotNull('h.lat')->orderBy('ho.id')
                ->get(['ho.tarea_id', 'h.lat', 'h.lng'])
                ->each(fn ($r) => $poner((int) $r->tarea_id, $r->lat, $r->lng));
        }

        DB::table('talento_work_order_data')->whereIn('tarea_id', $ids)->get(['tarea_id', 'schema_snapshot', 'values'])
            ->each(function ($d) use ($poner) {
                $valores = json_decode((string) $d->values, true) ?: [];
                foreach (json_decode((string) $d->schema_snapshot, true) ?: [] as $campo) {
                    if (($campo['type'] ?? null) === 'coordenadas' && ($par = $this->par($valores[$campo['key'] ?? ''] ?? null))) {
                        $poner((int) $d->tarea_id, $par[0], $par[1]);
                    }
                }
            });

        $cajas = $tareas->whereNotNull('caja_id')->pluck('caja_id', 'id')->all();
        if ($cajas) {
            $capas = DB::table('mapared_layers')->whereIn('id', array_unique($cajas))->get(['id', 'lat', 'lng'])->keyBy('id');
            foreach ($cajas as $tareaId => $cajaId) {
                if ($c = $capas->get($cajaId)) {
                    $poner((int) $tareaId, $c->lat, $c->lng);
                }
            }
        }

        $clientes = $tareas->whereNotNull('client_main_information_id')->pluck('client_main_information_id', 'id')->all();
        if ($clientes) {
            $geo = DB::table('client_main_information')->whereIn('id', array_unique($clientes))
                ->selectRaw('id, '.\App\Modules\Core\Clientes\Models\ClientMainInformation::sqlCoordenadas().' AS punto')->pluck('punto', 'id');
            foreach ($clientes as $tareaId => $infoId) {
                if ($par = $this->par($geo->get($infoId))) {
                    $poner((int) $tareaId, $par[0], $par[1]);
                }
            }
        }

        foreach ($tareas as $t) {
            if ($par = $this->par($t->geo_data)) {
                $poner((int) $t->id, $par[0], $par[1]);
            }
        }

        return $res;
    }

    /** «19.43,-99.13» → [19.43, -99.13]; cualquier otro formato, null. */
    private function par($texto): ?array
    {
        if (! is_string($texto) || ! preg_match('/^\s*(-?\d{1,3}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', $texto, $m)) {
            return null;
        }

        return abs((float) $m[1]) <= 90 && abs((float) $m[2]) <= 180 ? [(float) $m[1], (float) $m[2]] : null;
    }

    private function nombre(object $f): ?string
    {
        $data = json_decode((string) $f->data, true);
        $nombre = is_array($data) ? trim((string) ($data['name'] ?? '')) : '';

        return $nombre !== '' ? $nombre : ($f->nombre_gen ?: null);
    }

    private function punto(object $f): ?array
    {
        if (is_numeric($f->lat) && is_numeric($f->lng)) {
            return [round((float) $f->lat, 6), round((float) $f->lng, 6)];
        }
        $c = json_decode((string) $f->coords, true);

        return isset($c['lat'], $c['lng']) ? [round((float) $c['lat'], 6), round((float) $c['lng'], 6)] : null;
    }

    private function linea(?string $coords): ?array
    {
        $puntos = [];
        foreach (json_decode((string) $coords, true) ?: [] as $p) {
            if (isset($p['lat'], $p['lng'])) {
                $puntos[] = [round((float) $p['lat'], 6), round((float) $p['lng'], 6)];
            }
        }

        return count($puntos) >= 2 ? $puntos : null;
    }
}
