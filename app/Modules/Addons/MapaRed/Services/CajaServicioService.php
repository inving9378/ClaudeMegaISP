<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Optica\CatalogoOptico;
use App\Modules\Addons\MapaRed\Support\ConflictoCaja;
use App\Modules\Addons\MapaRed\Support\NomenclaturaCaja;
use App\Support\Red\SoloLectura;
use Illuminate\Support\Facades\DB;

/**
 * #1696 (Caja de servicio · S1) — modelo y escrituras de una caja: entradas, estado por hilo, charolas, splitters,
 * salidas y cascadas. Reutiliza mapared_fibers (hilos), mapared_devices ('charole', 'splitter', 'drop') y
 * mapared_fibers_cut (única fuente de corte); solo agrega mapared_caja_entradas/hilos/salidas. Todo cambio deja
 * renglón en MapaRedHistorial. Nada escribe en OLT/MikroTik/SmartOLT.
 */
class CajaServicioService
{
    public const MAX_ENTRADAS_LADO = 3;
    public const RELACIONES = [2, 4, 8, 16, 32];
    public const CAPACIDADES = [12, 24];
    public const ENT = 'mapared_caja_entrada';
    public const HILO = 'mapared_caja_hilo';
    public const SAL = 'mapared_caja_salida';
    public const DEV = 'mapared_device';

    public function __construct(private ?PotenciaEsperadaCajaService $potencia = null)
    {
        $this->potencia ??= new PotenciaEsperadaCajaService();
    }

    // ───────────────────────── lectura ─────────────────────────

    public function caja(int $layerId): object
    {
        $c = DB::table('mapared_layers')->where('id', $layerId)->whereIn('dialog', ['service_box', 'junction_box'])->first();
        if (! $c) {
            throw new ConflictoCaja('La caja no existe.', 404);
        }

        return $c;
    }

    /** Código D1Z25C2 de la caja (nombre generado si ya tiene la forma, si no el de data o null). */
    public function codigo(object $caja): ?string
    {
        $d = json_decode($caja->data ?? '{}', true) ?: [];
        if (isset($d['distrito'], $d['zona'], $d['caja'])) {
            return NomenclaturaCaja::codigo($d['distrito'], $d['zona'], $d['caja']);
        }

        return ($caja->nombre_gen ?? null) ?: null;
    }

    /** #1929 — filas del catálogo de clientes que generó la caja; sin ellas el panel avisa que falta distrito/zona. */
    private function nomenclaturaCatalogo(int $layerId, object $caja): array
    {
        $n = DB::table('nomenclatures')->where('mapared_layer_id', $layerId)->count();
        $reservada = $n > 0 && ($caja->classification ?? null) !== 'network';

        return ['filas' => $n, 'reservada' => $reservada,
            'aviso' => $n === 0 ? 'Sin nomenclatura de clientes: falta distrito y zona de la caja.' : null];
    }

    public function modelo(int $layerId): array
    {
        $caja = $this->caja($layerId);
        $d = json_decode($caja->data ?? '{}', true) ?: [];
        $entradas = DB::table('mapared_caja_entradas')->where('layer_id', $layerId)->orderBy('lado')->orderBy('posicion')->get();
        $hilos = DB::table('mapared_caja_hilos')->where('layer_id', $layerId)->get();
        $fibras = DB::table('mapared_fibers')->whereIn('id', $hilos->pluck('fiber_id')->merge($hilos->pluck('destino_fiber_id')->filter())->unique())->get()->keyBy('id');
        $devs = DB::table('mapared_devices')->where('layer_id', $layerId)->whereIn('type', ['charole', 'splitter'])->get();
        $salidas = DB::table('mapared_caja_salidas')->where('layer_id', $layerId)->orderBy('splitter_id')->orderBy('salida')->get();
        $pot = $this->potencia->calcular($layerId);
        $codigo = $this->codigo($caja);
        $porSplitter = $salidas->groupBy('splitter_id');
        $padre = [];
        foreach ($salidas as $s) {
            if ($s->hijo_splitter_id) {
                $padre[$s->hijo_splitter_id] = $s;
            }
        }

        $buffers = [];
        foreach ($hilos as $h) {
            $f = $fibras[$h->fiber_id] ?? null;
            $k = $h->entrada_id.'-'.($f->buffer ?? 0);
            $buffers[$k] ??= ['id' => $k, 'entrada_id' => $h->entrada_id, 'numero' => (int) ($f->buffer ?? 0),
                'color' => $f ? (\App\Modules\Addons\MapaRed\Support\FiberColorScheme::color((int) $f->buffer)['nombre'] ?? null) : null, 'charolas' => []];
            if ($h->charola_id && ! in_array((int) $h->charola_id, $buffers[$k]['charolas'], true)) {
                $buffers[$k]['charolas'][] = (int) $h->charola_id;
            }
        }

        $camino = function (object $spl) use (&$camino, $padre, $devs): array {
            $p = $padre[$spl->id] ?? null;
            if (! $p) {
                return [];
            }
            // #3178 — el splitter padre ya viene en $devs; solo se consulta si no fuera de esta caja
            $pa = $devs->firstWhere('id', $p->splitter_id) ?? DB::table('mapared_devices')->where('id', $p->splitter_id)->first();

            return [...($pa ? $camino($pa) : []), (int) $p->salida];
        };

        $clienteIds = $salidas->pluck('cliente_id')->filter()->unique();
        $clientes = [];
        $lecturas = [];
        if ($clienteIds->isNotEmpty()) {
            $filas = DB::table('client_main_information')->whereIn('id', $clienteIds)->get(['id', 'client_id', 'name', 'father_last_name', 'estado']);
            // #3178 — las ONU de la copia local en una consulta; la primera de cada cliente es la más reciente
            $onus = DB::table('olt_onus')->whereIn('client_id', $filas->pluck('client_id')->filter()->unique()->values())
                ->orderByDesc('last_synced_at')->get(['client_id', 'status', 'signal_1490', 'last_synced_at'])->groupBy('client_id');
            foreach ($filas as $c) {
                $onu = $c->client_id === null ? null : $onus->get($c->client_id)?->first();
                $rx = $onu && is_numeric($onu->signal_1490) ? round((float) $onu->signal_1490, 2) : null;
                $estOnu = $onu ? strtolower((string) $onu->status) : null;
                $clientes[] = ['id' => $c->id, 'nombre' => trim($c->name.' '.$c->father_last_name), 'servicio' => strtolower((string) $c->estado),
                    'onu' => $estOnu, 'rx_dbm' => $rx];
                if ($onu) {
                    $lecturas[] = ['cliente_id' => $c->id, 'rx_dbm' => $rx, 'onu' => $estOnu, 'leida_at' => $onu->last_synced_at
                        ? \Illuminate\Support\Carbon::parse($onu->last_synced_at)->toIso8601String() : null, 'fuente' => 'FuenteDatosOlt'];
                }
            }
        }

        $outSalidas = [];
        foreach ($salidas as $s) {
            $spl = $devs->firstWhere('id', $s->splitter_id);
            $ruta = $spl ? [...$camino($spl), (int) $s->salida] : [(int) $s->salida];
            $outSalidas[] = ['id' => $s->id, 'splitter_id' => $s->splitter_id, 'salida' => (int) $s->salida, 'cascada' => $ruta,
                'estado' => $s->estado, 'cliente_id' => $s->cliente_id, 'drop_id' => $s->drop_id, 'destino_fiber_id' => $s->destino_fiber_id,
                'hijo_splitter_id' => $s->hijo_splitter_id, 'nota' => $s->nota,
                'codigo' => $codigo ? $codigo.':'.implode('.', $ruta) : null,
                'esperado_dbm' => $pot['salidas'][$s->id]['esperado_dbm'] ?? null];
        }

        $alertas = $this->alertas($outSalidas, $clientes);
        $cat = new CatalogoOptico(config('mapared.optica', []));

        $rutaIds = $entradas->pluck('ruta_id')->filter()->unique();
        $rutas = $rutaIds->isEmpty() ? collect() : DB::table('mapared_layers')->whereIn('id', $rutaIds)->pluck('text', 'id');

        return [
            'caja' => ['id' => $layerId, 'tipo' => $d['tipo_caja'] ?? ($caja->dialog === 'junction_box' ? 'empalme' : 'primer_nivel'),
                'distrito' => $d['distrito'] ?? null, 'zona' => $d['zona'] ?? null, 'caja' => $d['caja'] ?? null,
                'estado' => $d['estado'] ?? 'activo', 'direccion' => $d['direccion'] ?? null,
                'codigo' => $codigo, 'nomenclatura' => $this->nomenclaturaCatalogo($layerId, $caja),
                'potencia_entrada_dbm' => $pot['entrada_dbm'], 'potencia_entrada' => $pot['entrada'], 'cables_ocultos' => $d['cables_ocultos'] ?? []],
            'entradas' => $entradas->map(fn ($e) => ['id' => $e->id, 'lado' => $e->lado, 'posicion' => (int) $e->posicion, 'ruta_id' => $e->ruta_id,
                'ruta' => $e->ruta_id ? ($rutas[$e->ruta_id] ?? null) : null,
                'buffers' => collect($buffers)->where('entrada_id', $e->id)->pluck('numero')->sort()->values()->all(),
                'pasa_por_dentro' => $e->ruta_id && $entradas->where('ruta_id', $e->ruta_id)->count() > 1])->all(),
            'buffers' => array_values($buffers),
            'hilos' => $hilos->map(fn ($h) => ['id' => $h->id, 'entrada_id' => $h->entrada_id, 'fiber_id' => $h->fiber_id,
                'buffer' => (int) ($fibras[$h->fiber_id]->buffer ?? 0), 'numero' => (int) ($fibras[$h->fiber_id]->number ?? 0),
                'color' => $fibras[$h->fiber_id]->color ?? null, 'estado' => $h->estado,
                'perdida_db' => $h->estado === 'corte' ? null : (float) $h->perdida_db,
                'destino_entrada_id' => $h->destino_entrada_id, 'destino_fiber_id' => $h->destino_fiber_id,
                'servicio' => (bool) $h->servicio, 'charola_id' => $h->charola_id,
                'esperado_dbm' => $pot['hilos'][$h->id] ?? null])->all(),
            'charolas' => $devs->where('type', 'charole')->map(fn ($c) => ['id' => $c->id, 'numero' => (int) (json_decode($c->data ?? '{}', true)['numero'] ?? 0),
                'capacidad' => (int) (json_decode($c->data ?? '{}', true)['capacidad'] ?? 12),
                'ocupadas' => $hilos->where('charola_id', $c->id)->count()])->values()->all(),
            'splitters' => $devs->where('type', 'splitter')->map(fn ($s) => ['id' => $s->id,
                'charola_id' => json_decode($s->data ?? '{}', true)['charola_id'] ?? null,
                'relacion' => '1:'.(json_decode($s->data ?? '{}', true)['relacion'] ?? '?'),
                'perdida_db' => $cat->splitterDb((int) (json_decode($s->data ?? '{}', true)['relacion'] ?? 2)),
                'entrada_hilo_id' => json_decode($s->data ?? '{}', true)['entrada_hilo_id'] ?? null,
                'padre_id' => isset($padre[$s->id]) ? $padre[$s->id]->splitter_id : null])->values()->all(),
            'salidas' => $outSalidas,
            'clientes' => $clientes,
            'lecturas' => $lecturas,
            'alertas' => $alertas,
        ];
    }

    /** Alertas: ONU bajo sensibilidad, desviación > 3 dB contra lo esperado y servicio activo con ONU fuera de línea. */
    private function alertas(array $salidas, array $clientes): array
    {
        $cat = new CatalogoOptico();
        $porCliente = collect($clientes)->keyBy('id');
        $out = [];
        foreach ($salidas as $s) {
            $c = $s['cliente_id'] ? ($porCliente[$s['cliente_id']] ?? null) : null;
            if (! $c) {
                continue;
            }
            if ($c['rx_dbm'] !== null && $c['rx_dbm'] < $cat->valor('onu_sensibilidad_dbm')) {
                $out[] = ['tipo' => 'onu_bajo', 'cliente_id' => $c['id'], 'salida_id' => $s['id'], 'rx_dbm' => $c['rx_dbm']];
            }
            if ($c['rx_dbm'] !== null && $s['esperado_dbm'] !== null && abs($c['rx_dbm'] - $s['esperado_dbm']) > PotenciaEsperadaCajaService::DESVIACION_ALERTA_DB) {
                $out[] = ['tipo' => 'desviacion', 'cliente_id' => $c['id'], 'salida_id' => $s['id'],
                    'rx_dbm' => $c['rx_dbm'], 'esperado_dbm' => $s['esperado_dbm']];
            }
            if ($c['servicio'] === 'activo' && $c['onu'] !== null && $c['onu'] !== 'online') {
                $out[] = ['tipo' => 'servicio_activo_onu_fuera_de_linea', 'cliente_id' => $c['id'], 'salida_id' => $s['id']];
            }
        }

        return $out;
    }

    /** Troncales (rutas) cuyo trazo pasa a menos de $radioM metros de la caja, con su distancia. */
    public function troncalesCercanas(int $layerId, float $radioM = 150): array
    {
        $caja = $this->caja($layerId);
        if ($caja->lat === null || $caja->lng === null) {
            return [];
        }
        $lat = (float) $caja->lat;
        $lng = (float) $caja->lng;
        $dLat = $radioM / 111320 * 2;
        $out = [];
        $rutas = DB::table('mapared_layers')->where('dialog', 'route')->where('bbox_min_lat', '<=', $lat + $dLat)->where('bbox_max_lat', '>=', $lat - $dLat)
            ->get(['id', 'text', 'coords']);
        foreach ($rutas as $r) {
            $pts = json_decode($r->coords ?? '[]', true) ?: [];
            $min = null;
            foreach ($pts as $p) {
                $a = $p['lat'] ?? $p[0] ?? null;
                $b = $p['lng'] ?? $p[1] ?? null;
                if ($a === null || $b === null) {
                    continue;
                }
                $d = $this->metros($lat, $lng, (float) $a, (float) $b);
                $min = $min === null ? $d : min($min, $d);
            }
            if ($min !== null && $min <= $radioM) {
                $out[] = ['ruta_id' => $r->id, 'nombre' => $r->text, 'distancia_m' => round($min, 1),
                    'hilos' => DB::table('mapared_fibers')->where('fiber_id', $r->id)->count()];
            }
        }
        usort($out, fn ($a, $b) => $a['distancia_m'] <=> $b['distancia_m']);

        return $out;
    }

    private function metros(float $la1, float $ln1, float $la2, float $ln2): float
    {
        $a = sin(deg2rad($la2 - $la1) / 2) ** 2 + cos(deg2rad($la1)) * cos(deg2rad($la2)) * sin(deg2rad($ln2 - $ln1) / 2) ** 2;

        return 6371000 * 2 * asin(min(1, sqrt($a)));
    }

    // ───────────────────────── escritura ─────────────────────────

    private function hist(string $tipo, int $id, string $accion, ?string $campo = null, mixed $ant = null, mixed $nuevo = null): void
    {
        $accion === 'crear' ? MapaRedHistorial::registrarCreacion($tipo, $id)
            : ($accion === 'eliminar' ? MapaRedHistorial::registrarEliminacion($tipo, $id)
                : MapaRedHistorial::registrarEdicion($tipo, $id, $campo ?? $accion, $ant, $nuevo));
    }

    private function hilo(int $layerId, int $id): object
    {
        $h = DB::table('mapared_caja_hilos')->where('id', $id)->where('layer_id', $layerId)->first();
        if (! $h) {
            throw new ConflictoCaja('El hilo no pertenece a esta caja.', 404);
        }

        return $h;
    }

    private function salida(int $layerId, int $id): object
    {
        $s = DB::table('mapared_caja_salidas')->where('id', $id)->where('layer_id', $layerId)->first();
        if (! $s) {
            throw new ConflictoCaja('La salida no pertenece a esta caja.', 404);
        }

        return $s;
    }

    private function device(int $layerId, int $id, string $tipo): object
    {
        $d = DB::table('mapared_devices')->where('id', $id)->where('layer_id', $layerId)->where('type', $tipo)->first();
        if (! $d) {
            throw new ConflictoCaja('El elemento no pertenece a esta caja.', 404);
        }

        return $d;
    }

    private function datos(object $dev): array
    {
        return json_decode($dev->data ?? '{}', true) ?: [];
    }

    private function crearDevice(int $layerId, string $tipo, string $nombre, array $data): int
    {
        $now = now();

        return DB::table('mapared_devices')->insertGetId(['name' => $nombre, 'type' => $tipo, 'layer_id' => $layerId,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'created_at' => $now, 'updated_at' => $now]);
    }

    /** @return array<string,mixed> el modelo completo actualizado (cada acción responde con él). */
    public function ejecutar(string $accion, int $layerId, array $p): array
    {
        $this->caja($layerId);
        $metodo = 'a'.str_replace(' ', '', ucwords(str_replace('-', ' ', $accion)));
        if (! method_exists($this, $metodo)) {
            throw new ConflictoCaja('Acción desconocida.', 404);
        }
        $extra = DB::transaction(fn () => $this->{$metodo}($layerId, $p));
        $m = $this->modelo($layerId);
        if (is_array($extra)) {
            $m['resultado'] = $extra;
        }

        return $m;
    }

    private function aFichaEditar(int $layerId, array $p): void
    {
        $caja = $this->caja($layerId);
        $d = json_decode($caja->data ?? '{}', true) ?: [];
        foreach (['tipo_caja' => ['empalme', 'primer_nivel', 'segundo_nivel'], 'nivel' => [1, 2]] as $k => $validos) {
            if (array_key_exists($k, $p)) {
                if (! in_array($p[$k], $validos, true)) {
                    throw new ConflictoCaja("Valor no válido para {$k}.");
                }
                $d[$k] = $p[$k];
            }
        }
        foreach (['distrito', 'zona', 'caja'] as $k) {
            if (isset($p[$k])) {
                $d[$k] = (int) $p[$k];
            }
        }
        // #2307 paso 4: estado y dirección de la caja, en su propio data (sin migración: la caja ya guarda ahí tipo y nivel).
        if (array_key_exists('estado', $p)) {
            if (! in_array($p['estado'], ['activo', 'en_construccion', 'inactivo'], true)) {
                throw new ConflictoCaja('Valor no válido para estado.');
            }
            $d['estado'] = $p['estado'];
        }
        if (array_key_exists('direccion', $p)) {
            $d['direccion'] = $p['direccion'] === null || $p['direccion'] === '' ? null : mb_substr((string) $p['direccion'], 0, 255);
        }
        DB::table('mapared_layers')->where('id', $layerId)->update(['data' => json_encode($d, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        $this->hist('mapared_layer', $layerId, 'editar', 'ficha_caja', null, $d);
    }

    private function aEntradaAgregar(int $layerId, array $p): array
    {
        $lado = $p['lado'] ?? null;
        if (! in_array($lado, ['izq', 'der'], true)) {
            throw new ConflictoCaja('El lado debe ser «izq» o «der».');
        }
        $usadas = DB::table('mapared_caja_entradas')->where('layer_id', $layerId)->where('lado', $lado)->pluck('posicion')->all();
        if (count($usadas) >= self::MAX_ENTRADAS_LADO) {
            throw new ConflictoCaja('Esta caja ya tiene el máximo de '.self::MAX_ENTRADAS_LADO.' entradas en ese lado.');
        }
        $pos = collect(range(1, self::MAX_ENTRADAS_LADO))->first(fn ($i) => ! in_array($i, $usadas));
        $id = DB::table('mapared_caja_entradas')->insertGetId(['layer_id' => $layerId, 'lado' => $lado, 'posicion' => $pos, 'created_at' => now(), 'updated_at' => now()]);
        $this->hist(self::ENT, $id, 'crear');
        if (! empty($p['ruta_id'])) {
            $this->asociarRuta($layerId, $id, (int) $p['ruta_id']);
        }

        return ['entrada_id' => $id];
    }

    private function asociarRuta(int $layerId, int $entradaId, int $rutaId): void
    {
        if (! DB::table('mapared_layers')->where('id', $rutaId)->where('dialog', 'route')->exists()) {
            throw new ConflictoCaja('La troncal no existe.', 404);
        }
        DB::table('mapared_caja_entradas')->where('id', $entradaId)->update(['ruta_id' => $rutaId, 'updated_at' => now()]);
        $now = now();
        foreach (DB::table('mapared_fibers')->where('fiber_id', $rutaId)->orderBy('buffer')->orderBy('number')->pluck('id') as $fid) {
            DB::table('mapared_caja_hilos')->insertOrIgnore(['layer_id' => $layerId, 'entrada_id' => $entradaId, 'fiber_id' => $fid,
                'estado' => 'linea', 'perdida_db' => 0, 'created_at' => $now, 'updated_at' => $now]);
        }
        $this->hist(self::ENT, $entradaId, 'editar', 'ruta_id', null, $rutaId);
    }

    private function entrada(int $layerId, int $id): object
    {
        $e = DB::table('mapared_caja_entradas')->where('id', $id)->where('layer_id', $layerId)->first();
        if (! $e) {
            throw new ConflictoCaja('La entrada no pertenece a esta caja.', 404);
        }

        return $e;
    }

    private function entradaUsada(object $e): bool
    {
        return DB::table('mapared_caja_hilos')->where('entrada_id', $e->id)->where(fn ($q) => $q->where('estado', '!=', 'linea')->orWhereNotNull('charola_id'))->exists();
    }

    private function aEntradaTroncal(int $layerId, array $p): void
    {
        $e = $this->entrada($layerId, (int) ($p['entrada_id'] ?? 0));
        if ($this->entradaUsada($e)) {
            throw new ConflictoCaja('La entrada ya tiene hilos fusionados, cortados o en charola; libéralos antes de cambiar la troncal.');
        }
        DB::table('mapared_caja_hilos')->where('entrada_id', $e->id)->delete();
        $this->asociarRuta($layerId, $e->id, (int) ($p['ruta_id'] ?? 0));
    }

    private function aEntradaQuitar(int $layerId, array $p): void
    {
        $e = $this->entrada($layerId, (int) ($p['entrada_id'] ?? 0));
        if ($this->entradaUsada($e)) {
            throw new ConflictoCaja('La entrada ya tiene hilos fusionados, cortados o en charola; libéralos antes de quitarla.');
        }
        DB::table('mapared_caja_hilos')->where('entrada_id', $e->id)->delete();
        DB::table('mapared_caja_entradas')->where('id', $e->id)->delete();
        $this->hist(self::ENT, $e->id, 'eliminar');
    }

    // Charolas -------------------------------------------------

    private function aCharolaCrear(int $layerId, array $p): array
    {
        $cap = (int) ($p['capacidad'] ?? 12);
        if (! in_array($cap, self::CAPACIDADES, true)) {
            throw new ConflictoCaja('La charola es de 12 o de 24 fusiones.');
        }
        $n = DB::table('mapared_devices')->where('layer_id', $layerId)->where('type', 'charole')->count() + 1;
        $id = $this->crearDevice($layerId, 'charole', "Charola {$n}", ['capacidad' => $cap, 'numero' => $n]);
        $this->hist(self::DEV, $id, 'crear');

        return ['charola_id' => $id];
    }

    private function aCharolaHilos(int $layerId, array $p): void
    {
        $ch = $this->device($layerId, (int) ($p['charola_id'] ?? 0), 'charole');
        $cap = (int) ($this->datos($ch)['capacidad'] ?? 12);
        $ids = array_map('intval', (array) ($p['hilos'] ?? []));
        if (! empty($p['rango'])) {
            $r = $p['rango'];
            $q = DB::table('mapared_caja_hilos as h')->join('mapared_fibers as f', 'f.id', '=', 'h.fiber_id')
                ->where('h.layer_id', $layerId)->where('h.entrada_id', (int) ($r['entrada_id'] ?? 0))->where('f.buffer', (int) ($r['buffer'] ?? 0))
                ->whereBetween('f.number', [(int) ($r['desde'] ?? 1), (int) ($r['hasta'] ?? 0)]);
            $ids = array_merge($ids, $q->pluck('h.id')->all());
        }
        $ids = array_values(array_unique($ids));
        if (! $ids) {
            throw new ConflictoCaja('No se indicó ningún hilo.');
        }
        $filas = DB::table('mapared_caja_hilos')->where('layer_id', $layerId)->whereIn('id', $ids)->get();
        if ($filas->count() !== count($ids)) {
            throw new ConflictoCaja('Algún hilo no pertenece a esta caja.', 404);
        }
        $nuevos = $filas->filter(fn ($h) => (int) $h->charola_id !== (int) $ch->id)->count();
        $ocupadas = DB::table('mapared_caja_hilos')->where('charola_id', $ch->id)->count();
        if ($ocupadas + $nuevos > $cap) {
            throw new ConflictoCaja("La charola es de {$cap} fusiones y no alcanza: tiene {$ocupadas} y se piden {$nuevos} más.");
        }
        DB::table('mapared_caja_hilos')->whereIn('id', $ids)->update(['charola_id' => $ch->id, 'updated_at' => now()]);
        $this->hist(self::DEV, $ch->id, 'editar', 'hilos', null, $ids);
    }

    private function aCharolaQuitar(int $layerId, array $p): void
    {
        $ch = $this->device($layerId, (int) ($p['charola_id'] ?? 0), 'charole');
        $conSplit = DB::table('mapared_devices')->where('layer_id', $layerId)->where('type', 'splitter')->get()
            ->contains(fn ($s) => (int) ($this->datos($s)['charola_id'] ?? 0) === (int) $ch->id);
        if ($conSplit) {
            throw new ConflictoCaja('La charola tiene splitters; quítalos antes.');
        }
        DB::table('mapared_caja_hilos')->where('charola_id', $ch->id)->update(['charola_id' => null, 'updated_at' => now()]);
        DB::table('mapared_devices')->where('id', $ch->id)->delete();
        $this->hist(self::DEV, $ch->id, 'eliminar');
    }

    // Fusión y corte --------------------------------------------

    private function aFusionar(int $layerId, array $p): void
    {
        $a = $this->hilo($layerId, (int) ($p['hilo_id'] ?? 0));
        $b = $this->hilo($layerId, (int) ($p['destino_hilo_id'] ?? 0));
        if ($a->id === $b->id) {
            throw new ConflictoCaja('Un hilo no se fusiona consigo mismo.');
        }
        foreach ([$a, $b] as $h) {
            if ($h->estado !== 'linea') {
                throw new ConflictoCaja("El hilo {$h->id} ya está en estado «{$h->estado}»: destino ocupado.");
            }
        }
        $db = isset($p['perdida_db']) ? round((float) $p['perdida_db'], 2) : (new CatalogoOptico())->fusionDb();
        if ($db < 0) {
            throw new ConflictoCaja('La pérdida no puede ser negativa.');
        }
        $now = now();
        DB::table('mapared_caja_hilos')->where('id', $a->id)->update(['estado' => 'fusion', 'perdida_db' => $db, 'destino_entrada_id' => $b->entrada_id,
            'destino_fiber_id' => $b->fiber_id, 'servicio' => (bool) ($p['servicio'] ?? false), 'updated_at' => $now]);
        DB::table('mapared_caja_hilos')->where('id', $b->id)->update(['estado' => 'fusion', 'perdida_db' => $db, 'destino_entrada_id' => $a->entrada_id,
            'destino_fiber_id' => $a->fiber_id, 'servicio' => (bool) ($p['servicio'] ?? false), 'updated_at' => $now]);
        $this->hist(self::HILO, $a->id, 'editar', 'estado', 'linea', 'fusion');
    }

    private function parejaDeFusion(object $h): ?object
    {
        return DB::table('mapared_caja_hilos')->where('layer_id', $h->layer_id)->where('fiber_id', $h->destino_fiber_id)->where('destino_fiber_id', $h->fiber_id)->first();
    }

    private function aFusionDeshacer(int $layerId, array $p): void
    {
        $h = $this->hilo($layerId, (int) ($p['hilo_id'] ?? 0));
        if ($h->estado !== 'fusion') {
            throw new ConflictoCaja('El hilo no está fusionado.');
        }
        $pareja = $this->parejaDeFusion($h);
        foreach (array_filter([$h, $pareja]) as $x) {
            $this->aLinea($x->id);
        }
        $this->hist(self::HILO, $h->id, 'editar', 'estado', 'fusion', 'linea');
    }

    private function aLinea(int $id): void
    {
        DB::table('mapared_caja_hilos')->where('id', $id)->update(['estado' => 'linea', 'perdida_db' => 0, 'destino_entrada_id' => null,
            'destino_fiber_id' => null, 'servicio' => false, 'updated_at' => now()]);
    }

    /** Corte: se registra en la caja Y donde el mapa lo lee (mapared_fibers_cut, state «open») — una sola fuente. */
    private function aCorteMarcar(int $layerId, array $p): void
    {
        $h = $this->hilo($layerId, (int) ($p['hilo_id'] ?? 0));
        if ($h->estado === 'split') {
            throw new ConflictoCaja('El hilo alimenta un splitter; quita el splitter antes de marcar el corte.');
        }
        if ($h->estado === 'fusion' && ($pareja = $this->parejaDeFusion($h))) {
            $this->aLinea($pareja->id);
        }
        DB::table('mapared_caja_hilos')->where('id', $h->id)->update(['estado' => 'corte', 'perdida_db' => 0, 'destino_entrada_id' => null,
            'destino_fiber_id' => null, 'updated_at' => now()]);
        $ruta = DB::table('mapared_fibers')->where('id', $h->fiber_id)->value('fiber_id');
        if (! DB::table('mapared_fibers_cut')->where('fiber_id', $h->fiber_id)->where('layer_id', $layerId)->exists()) {
            DB::table('mapared_fibers_cut')->insert(['fiber_id' => $h->fiber_id, 'layer_id' => $layerId, 'state' => 'open', 'current_input' => 0,
                'route_id' => $ruta, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->hist(self::HILO, $h->id, 'editar', 'estado', $h->estado, 'corte');
    }

    private function aCorteQuitar(int $layerId, array $p): void
    {
        $h = $this->hilo($layerId, (int) ($p['hilo_id'] ?? 0));
        if ($h->estado !== 'corte') {
            throw new ConflictoCaja('El hilo no tiene corte.');
        }
        $this->aLinea($h->id);
        DB::table('mapared_fibers_cut')->where('fiber_id', $h->fiber_id)->where('layer_id', $layerId)->delete();
        $this->hist(self::HILO, $h->id, 'editar', 'estado', 'corte', 'linea');
    }

    // Splitters y cascada ---------------------------------------

    private function nuevoSplitter(int $layerId, array $p, ?object $salidaPadre): array
    {
        $rel = (int) ($p['relacion'] ?? 0);
        if (! in_array($rel, self::RELACIONES, true)) {
            throw new ConflictoCaja('La relación del splitter es 1:2, 1:4, 1:8, 1:16 o 1:32.');
        }
        $data = ['relacion' => $rel];
        if (! empty($p['charola_id'])) {
            $this->device($layerId, (int) $p['charola_id'], 'charole');
            $data['charola_id'] = (int) $p['charola_id'];
        }
        $fus = (new CatalogoOptico())->fusionDb();
        if ($salidaPadre) {
            if ($salidaPadre->estado !== 'libre') {
                throw new ConflictoCaja("La salida {$salidaPadre->salida} no está libre (estado «{$salidaPadre->estado}»): destino ocupado.");
            }
            $data['perdida_fusion_db'] = isset($p['perdida_db']) ? round((float) $p['perdida_db'], 2) : $fus;
            $data['entrada_salida_id'] = $salidaPadre->id;
        } else {
            $h = $this->hilo($layerId, (int) ($p['hilo_id'] ?? 0));
            if ($h->estado !== 'linea') {
                throw new ConflictoCaja("El hilo {$h->id} ya está en estado «{$h->estado}»: destino ocupado.");
            }
            $data['entrada_hilo_id'] = $h->id;
        }
        $n = DB::table('mapared_devices')->where('layer_id', $layerId)->where('type', 'splitter')->count() + 1;
        $id = $this->crearDevice($layerId, 'splitter', "Splitter {$n} (1:{$rel})", $data);
        $now = now();
        for ($i = 1; $i <= $rel; $i++) {
            DB::table('mapared_caja_salidas')->insert(['layer_id' => $layerId, 'splitter_id' => $id, 'salida' => $i, 'estado' => 'libre', 'created_at' => $now, 'updated_at' => $now]);
        }
        if ($salidaPadre) {
            DB::table('mapared_caja_salidas')->where('id', $salidaPadre->id)->update(['estado' => 'cascada', 'hijo_splitter_id' => $id, 'updated_at' => $now]);
        } else {
            DB::table('mapared_caja_hilos')->where('id', $h->id)->update(['estado' => 'split',
                'perdida_db' => isset($p['perdida_db']) ? round((float) $p['perdida_db'], 2) : $fus, 'updated_at' => $now]);
        }
        $this->hist(self::DEV, $id, 'crear');
        $nomenclatura = app(NomenclaturaCajaServicioService::class)->alCambiarSplitter($layerId);

        return ['splitter_id' => $id, 'avisos' => $nomenclatura['avisos'] ?? []];
    }

    private function aSplitterCrear(int $layerId, array $p): array
    {
        return $this->nuevoSplitter($layerId, $p, null);
    }

    private function aCascadaCrear(int $layerId, array $p): array
    {
        return $this->nuevoSplitter($layerId, $p, $this->salida($layerId, (int) ($p['salida_id'] ?? 0)));
    }

    private function quitarSplitter(int $layerId, object $spl): void
    {
        $ocupadas = DB::table('mapared_caja_salidas')->where('splitter_id', $spl->id)->where('estado', '!=', 'libre')->count();
        if ($ocupadas) {
            throw new ConflictoCaja("El splitter tiene {$ocupadas} salida(s) en uso; libéralas antes de quitarlo.");
        }
        $d = $this->datos($spl);
        if (isset($d['entrada_hilo_id'])) {
            $this->aLinea((int) $d['entrada_hilo_id']);
        }
        if (isset($d['entrada_salida_id'])) {
            DB::table('mapared_caja_salidas')->where('id', $d['entrada_salida_id'])->update(['estado' => 'libre', 'hijo_splitter_id' => null, 'updated_at' => now()]);
        }
        DB::table('mapared_caja_salidas')->where('splitter_id', $spl->id)->delete();
        DB::table('mapared_devices')->where('id', $spl->id)->delete();
        $this->hist(self::DEV, $spl->id, 'eliminar');
    }

    private function aSplitterQuitar(int $layerId, array $p): void
    {
        $this->quitarSplitter($layerId, $this->device($layerId, (int) ($p['splitter_id'] ?? 0), 'splitter'));
    }

    private function aCascadaDeshacer(int $layerId, array $p): void
    {
        $s = $this->salida($layerId, (int) ($p['salida_id'] ?? 0));
        if ($s->estado !== 'cascada' || ! $s->hijo_splitter_id) {
            throw new ConflictoCaja('La salida no tiene cascada.');
        }
        $this->quitarSplitter($layerId, $this->device($layerId, (int) $s->hijo_splitter_id, 'splitter'));
    }

    // Salidas ----------------------------------------------------

    private function cambiarSalida(object $s, array $campos, string $estadoNuevo): void
    {
        DB::table('mapared_caja_salidas')->where('id', $s->id)->update($campos + ['estado' => $estadoNuevo, 'updated_at' => now()]);
        $this->hist(self::SAL, $s->id, 'editar', 'estado', $s->estado, $estadoNuevo);
    }

    private function libreOReservada(object $s): void
    {
        if (! in_array($s->estado, ['libre', 'reservada'], true)) {
            throw new ConflictoCaja("La salida {$s->salida} ya está «{$s->estado}»: destino ocupado.");
        }
    }

    private function aClienteDeclarar(int $layerId, array $p): array
    {
        $s = $this->salida($layerId, (int) ($p['salida_id'] ?? 0));
        $this->libreOReservada($s);
        $cid = (int) ($p['cliente_id'] ?? 0);
        if (! DB::table('client_main_information')->where('id', $cid)->exists()) {
            throw new ConflictoCaja('El cliente no existe.', 404);
        }
        if (DB::table('mapared_caja_salidas')->where('cliente_id', $cid)->where('id', '!=', $s->id)->exists()) {
            throw new ConflictoCaja('Ese cliente ya está declarado en otra salida: destino ocupado.');
        }
        $drop = $this->crearDevice($layerId, 'drop', 'Drop '.$s->salida, ['cliente_id' => $cid, 'salida_id' => $s->id]);
        $this->cambiarSalida($s, ['cliente_id' => $cid, 'drop_id' => $drop, 'nota' => $p['nota'] ?? $s->nota], 'drop');

        return ['drop_id' => $drop];
    }

    private function aClienteEditar(int $layerId, array $p): void
    {
        $s = $this->salida($layerId, (int) ($p['salida_id'] ?? 0));
        if ($s->estado !== 'drop') {
            throw new ConflictoCaja('La salida no tiene cliente declarado.');
        }
        $cid = (int) ($p['cliente_id'] ?? $s->cliente_id);
        if (! DB::table('client_main_information')->where('id', $cid)->exists()) {
            throw new ConflictoCaja('El cliente no existe.', 404);
        }
        if (DB::table('mapared_caja_salidas')->where('cliente_id', $cid)->where('id', '!=', $s->id)->exists()) {
            throw new ConflictoCaja('Ese cliente ya está declarado en otra salida: destino ocupado.');
        }
        DB::table('mapared_caja_salidas')->where('id', $s->id)->update(['cliente_id' => $cid, 'nota' => $p['nota'] ?? $s->nota, 'updated_at' => now()]);
        if ($s->drop_id) {
            DB::table('mapared_devices')->where('id', $s->drop_id)->update(['data' => json_encode(['cliente_id' => $cid, 'salida_id' => $s->id]), 'updated_at' => now()]);
        }
        $this->hist(self::SAL, $s->id, 'editar', 'cliente_id', $s->cliente_id, $cid);
    }

    private function aSalidaFusionar(int $layerId, array $p): void
    {
        $s = $this->salida($layerId, (int) ($p['salida_id'] ?? 0));
        $this->libreOReservada($s);
        $fid = (int) ($p['fiber_id'] ?? 0);
        if (! DB::table('mapared_fibers')->where('id', $fid)->exists()) {
            throw new ConflictoCaja('El hilo de destino no existe.', 404);
        }
        if (DB::table('mapared_caja_salidas')->where('destino_fiber_id', $fid)->where('id', '!=', $s->id)->exists()
            || DB::table('mapared_caja_hilos')->where('layer_id', $layerId)->where('fiber_id', $fid)->where('estado', '!=', 'linea')->exists()) {
            throw new ConflictoCaja('Ese hilo ya está ocupado: destino ocupado.');
        }
        $this->cambiarSalida($s, ['destino_fiber_id' => $fid], 'a_troncal');
    }

    private function aSalidaLiberar(int $layerId, array $p): void
    {
        $s = $this->salida($layerId, (int) ($p['salida_id'] ?? 0));
        if ($s->estado === 'cascada') {
            throw new ConflictoCaja('La salida tiene cascada; deshaz la cascada primero.');
        }
        if ($s->estado === 'libre') {
            return;
        }
        // #3106 — el cable sigue en el domicilio: el drop queda «dejado» y no se borra su equipo.
        if (DropDomicilioService::liberarDejaDrop() && ($s->estado === 'drop' || $s->drop_id)) {
            app(DropDomicilioService::class)->alLiberarSalida($s);
        } elseif ($s->drop_id) {
            DB::table('mapared_devices')->where('id', $s->drop_id)->where('type', 'drop')->delete();
        }
        $this->cambiarSalida($s, ['cliente_id' => null, 'drop_id' => null, 'destino_fiber_id' => null, 'nota' => null], 'libre');
    }

    private function aReservaCrear(int $layerId, array $p): void
    {
        $s = $this->salida($layerId, (int) ($p['salida_id'] ?? 0));
        if ($s->estado !== 'libre') {
            throw new ConflictoCaja("La salida {$s->salida} ya está «{$s->estado}»: destino ocupado.");
        }
        $this->cambiarSalida($s, ['nota' => $p['nota'] ?? null], 'reservada');
    }

    private function aReservaQuitar(int $layerId, array $p): void
    {
        $s = $this->salida($layerId, (int) ($p['salida_id'] ?? 0));
        if ($s->estado !== 'reservada') {
            throw new ConflictoCaja('La salida no está reservada.');
        }
        $this->cambiarSalida($s, ['nota' => null], 'libre');
    }

    /** Ocultar/mostrar un cable en el diagrama: se guarda en la ficha de la caja (data.cables_ocultos); la troncal no se toca. */
    private function aCableOcultar(int $layerId, array $p): void
    {
        $caja = $this->caja($layerId);
        $d = json_decode($caja->data ?? '{}', true) ?: [];
        $ruta = (int) ($p['ruta_id'] ?? 0);
        $lista = array_values(array_filter((array) ($d['cables_ocultos'] ?? []), fn ($x) => (int) $x !== $ruta));
        if (($p['oculto'] ?? true) && $ruta) {
            $lista[] = $ruta;
        }
        $d['cables_ocultos'] = array_values(array_unique($lista));
        DB::table('mapared_layers')->where('id', $layerId)->update(['data' => json_encode($d, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        $this->hist('mapared_layer', $layerId, 'editar', 'cables_ocultos', null, $d['cables_ocultos']);
    }

    /**
     * «Encender»: en dev SOLO registra la orden (historial) y respeta el candado de red en solo lectura; nada se escribe
     * en OLT, MikroTik ni SmartOLT desde aquí. La ejecución real en producción llega con su permiso y su bitácora.
     */
    private function aEncender(int $layerId, array $p): array
    {
        $s = $this->salida($layerId, (int) ($p['salida_id'] ?? 0));
        if ($s->estado !== 'drop' || ! $s->cliente_id) {
            throw new ConflictoCaja('Solo se enciende una salida con cliente declarado.');
        }
        $this->hist(self::SAL, $s->id, 'editar', 'orden_encender', null, ['cliente_id' => $s->cliente_id, 'registrada_at' => now()->toIso8601String()]);

        return ['registrada' => true, 'ejecutada' => false,
            'motivo' => SoloLectura::activo() ? 'Red en solo lectura: la orden quedó registrada, no se escribió en la red.' : 'La orden quedó registrada; la ejecución en la red se hace aparte.'];
    }
}
