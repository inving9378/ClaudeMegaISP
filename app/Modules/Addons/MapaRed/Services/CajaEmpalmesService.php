<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedCajaEmpalme;
use App\Modules\Addons\MapaRed\Models\MapaRedCajaEmpalmeExtremo;
use App\Modules\Addons\MapaRed\Models\MapaRedCajaSplitter;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Support\ConflictoCaja;
use App\Modules\Addons\MapaRed\Support\EmpalmesCaja;
use App\Modules\Addons\MapaRed\Support\FiberColorScheme;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2013 (tramo c de #2010) — API de captura de la caja: empalmes con pérdida, charolas, splitters, corte con distancia,
 * emparejado de buffers y lectura completa para el dibujo. Reglas del modelo en Support\EmpalmesCaja (#2011); aquí todo lo
 * que escribe va en transacción y con historial (mapared_historial). Enganche al cálculo del tramo b (#2012): si existe
 * `CajaCalculoService::calcular(int $layerId)` se incluye en la lectura; si no, `calculos` va null.
 */
class CajaEmpalmesService
{
    public const EMP = 'mapared_caja_empalme';
    public const SPL = 'mapared_caja_splitter';
    public const HILO = 'mapared_caja_hilo';
    public const DEV = 'mapared_device';
    public const CAPACIDADES = [12, 24];

    private function convertir(ValidationException $e): ConflictoCaja
    {
        return new ConflictoCaja(collect($e->errors())->flatten()->first() ?? 'Datos no válidos.');
    }

    private function caja(int $layerId): void
    {
        if (! DB::table('mapared_layers')->where('id', $layerId)->whereIn('dialog', ['service_box', 'junction_box'])->exists()) {
            throw new ConflictoCaja('La caja no existe.', 404);
        }
    }

    private function empalme(int $layerId, int $id): MapaRedCajaEmpalme
    {
        $e = MapaRedCajaEmpalme::where('layer_id', $layerId)->find($id);
        if (! $e) {
            throw new ConflictoCaja('El empalme no pertenece a esta caja.', 404);
        }

        return $e;
    }

    // ───────────────────────── empalmes ─────────────────────────

    /** p: union, tipo, perdida_db?, medido_por?, medido_en?, charola_id?, nota?, a:{caja_hilo_id|splitter_id,splitter_puerto}, b:{…}. */
    public function crearEmpalme(int $layerId, array $p): array
    {
        $this->caja($layerId);
        $this->validarCharola($layerId, $p['charola_id'] ?? null);
        try {
            $emp = DB::transaction(function () use ($layerId, $p) {
                $emp = EmpalmesCaja::crear([
                    'layer_id' => $layerId, 'union' => $p['union'] ?? '', 'tipo' => $p['tipo'] ?? '',
                    'perdida_db' => $p['perdida_db'] ?? null, 'medido_por' => $p['medido_por'] ?? auth()->id(),
                    'medido_en' => $p['medido_en'] ?? null, 'charola_id' => $p['charola_id'] ?? null, 'nota' => $p['nota'] ?? null,
                ], (array) ($p['a'] ?? []), (array) ($p['b'] ?? []));
                $this->marcarExtremos($emp);
                MapaRedHistorial::registrarCreacion(self::EMP, $emp->id);

                return $emp;
            });
        } catch (ValidationException $e) {
            throw $this->convertir($e);
        }

        return $this->empalmeArray($emp->fresh('extremos'));
    }

    /** Edita tipo, pérdida (medida o estimada), quién/cuándo, charola o nota. Sin pérdida real vuelve a la sugerida (estimado). */
    public function editarEmpalme(int $layerId, int $id, array $p): array
    {
        $emp = $this->empalme($layerId, $id);
        if (isset($p['tipo']) && ! in_array($p['tipo'], MapaRedCajaEmpalme::TIPOS, true)) {
            throw new ConflictoCaja('Tipo de empalme no válido.');
        }
        if (array_key_exists('charola_id', $p)) {
            $this->validarCharola($layerId, $p['charola_id']);
        }

        return DB::transaction(function () use ($emp, $p) {
            $tipo = $p['tipo'] ?? $emp->tipo;
            $cambios = ['tipo' => $tipo];
            if (array_key_exists('perdida_db', $p) && $p['perdida_db'] !== null) {
                $cambios += ['perdida_db' => round((float) $p['perdida_db'], 2), 'estimado' => false,
                    'medido_por' => $p['medido_por'] ?? auth()->id(), 'medido_en' => $p['medido_en'] ?? now()];
            } elseif (array_key_exists('perdida_db', $p) || ($tipo !== $emp->tipo && $emp->estimado)) {
                $cambios += ['perdida_db' => EmpalmesCaja::perdidaSugerida($tipo), 'estimado' => true, 'medido_por' => null, 'medido_en' => null];
            }
            foreach (['charola_id', 'nota'] as $k) {
                if (array_key_exists($k, $p)) {
                    $cambios[$k] = $p[$k];
                }
            }
            foreach ($cambios as $campo => $nuevo) {
                $ant = $emp->$campo;
                if ((string) $ant !== (string) $nuevo) {
                    MapaRedHistorial::registrarEdicion(self::EMP, $emp->id, $campo, $ant, $nuevo);
                }
            }
            $emp->update($cambios);

            return $this->empalmeArray($emp->fresh('extremos'));
        });
    }

    public function borrarEmpalme(int $layerId, int $id): array
    {
        $emp = $this->empalme($layerId, $id)->load('extremos');

        return DB::transaction(function () use ($emp) {
            $this->liberarExtremos($emp);
            MapaRedCajaEmpalmeExtremo::where('empalme_id', $emp->id)->delete();
            $emp->delete();
            MapaRedHistorial::registrarEliminacion(self::EMP, $emp->id);

            return ['eliminado' => $emp->id];
        });
    }

    /**
     * Buffer completo con buffer: empareja solos sus hilos 1↔1 por número (12 con 12). p: buffer_a {entrada_id,buffer},
     * buffer_b {entrada_id,buffer}, tipo, perdida_db?, charola_id?. Si un hilo ya está en otro empalme, nada se escribe.
     */
    public function emparejarBuffer(int $layerId, array $p): array
    {
        $this->caja($layerId);
        $a = $this->hilosDeBuffer($layerId, (array) ($p['buffer_a'] ?? []));
        $b = $this->hilosDeBuffer($layerId, (array) ($p['buffer_b'] ?? []));
        if ($a->isEmpty() || $a->count() !== $b->count()) {
            throw new ConflictoCaja('Los dos buffers deben tener los mismos hilos para emparejarlos.');
        }
        $this->validarCharola($layerId, $p['charola_id'] ?? null);
        $grupo = 'buf-'.substr(md5(uniqid('', true)), 0, 10);
        try {
            return DB::transaction(function () use ($layerId, $p, $a, $b, $grupo) {
                $ids = [];
                foreach ($a->values() as $i => $ha) {
                    $emp = EmpalmesCaja::crear([
                        'layer_id' => $layerId, 'union' => 'buffer_buffer', 'tipo' => $p['tipo'] ?? 'fusion', 'perdida_db' => $p['perdida_db'] ?? null,
                        'medido_por' => $p['medido_por'] ?? auth()->id(), 'charola_id' => $p['charola_id'] ?? null, 'grupo' => $grupo,
                    ], ['caja_hilo_id' => $ha->id], ['caja_hilo_id' => $b->values()[$i]->id]);
                    $this->marcarExtremos($emp);
                    MapaRedHistorial::registrarCreacion(self::EMP, $emp->id);
                    $ids[] = $emp->id;
                }

                return ['grupo' => $grupo, 'empalmes' => $ids, 'total' => count($ids)];
            });
        } catch (ValidationException $e) {
            throw $this->convertir($e);
        }
    }

    private function hilosDeBuffer(int $layerId, array $ref)
    {
        return DB::table('mapared_caja_hilos as h')->join('mapared_fibers as f', 'f.id', '=', 'h.fiber_id')
            ->where('h.layer_id', $layerId)->where('h.entrada_id', (int) ($ref['entrada_id'] ?? 0))->where('f.buffer', (int) ($ref['buffer'] ?? 0))
            ->orderBy('f.number')->select('h.id', 'f.number')->get();
    }

    private function marcarExtremos(MapaRedCajaEmpalme $emp): void
    {
        foreach ($emp->extremos as $x) {
            if ($x->caja_hilo_id) {
                DB::table('mapared_caja_hilos')->where('id', $x->caja_hilo_id)->update(['estado' => $emp->union === 'hilo_splitter' ? 'split' : 'fusion', 'updated_at' => now()]);
            }
        }
    }

    private function liberarExtremos(MapaRedCajaEmpalme $emp): void
    {
        foreach ($emp->extremos as $x) {
            if ($x->caja_hilo_id) {
                DB::table('mapared_caja_hilos')->where('id', $x->caja_hilo_id)->whereIn('estado', ['fusion', 'split'])->update(['estado' => 'linea', 'updated_at' => now()]);
            }
        }
    }

    private function validarCharola(int $layerId, mixed $charolaId): void
    {
        if ($charolaId !== null && ! DB::table('mapared_devices')->where('id', (int) $charolaId)->where('layer_id', $layerId)->where('type', 'charole')->exists()) {
            throw new ConflictoCaja('La charola no pertenece a esta caja.', 404);
        }
    }

    // ───────────────────────── charolas y splitters ─────────────────────────

    public function crearCharola(int $layerId, array $p): array
    {
        $this->caja($layerId);
        $cap = (int) ($p['capacidad'] ?? 12);
        if (! in_array($cap, self::CAPACIDADES, true)) {
            throw new ConflictoCaja('La charola es de 12 o de 24 fusiones.');
        }

        return DB::transaction(function () use ($layerId, $cap) {
            $n = DB::table('mapared_devices')->where('layer_id', $layerId)->where('type', 'charole')->count() + 1;
            $id = $this->device($layerId, 'charole', "Charola {$n}", ['capacidad' => $cap, 'numero' => $n]);
            MapaRedHistorial::registrarCreacion(self::DEV, $id);

            return ['charola_id' => $id];
        });
    }

    /** Splitter en una charola: ratio 1:2…1:32, pérdida de inserción editable (null = sugerida, «estimado»). */
    public function crearSplitter(int $layerId, array $p): array
    {
        $this->caja($layerId);
        $ratio = (string) ($p['ratio'] ?? '');
        if (! in_array($ratio, MapaRedCajaSplitter::RATIOS, true)) {
            throw new ConflictoCaja('La relación del splitter es 1:2, 1:4, 1:8, 1:16 o 1:32.');
        }
        $this->validarCharola($layerId, $p['charola_id'] ?? null);
        $real = isset($p['perdida_insercion_db']) && $p['perdida_insercion_db'] !== null;

        return DB::transaction(function () use ($layerId, $p, $ratio, $real) {
            $n = MapaRedCajaSplitter::where('layer_id', $layerId)->count() + 1;
            $dev = $this->device($layerId, 'splitter', "Splitter {$n} ({$ratio})", ['relacion' => (int) substr($ratio, 2), 'charola_id' => $p['charola_id'] ?? null]);
            $spl = MapaRedCajaSplitter::create(['layer_id' => $layerId, 'splitter_id' => $dev, 'charola_id' => $p['charola_id'] ?? null, 'ratio' => $ratio,
                'perdida_insercion_db' => $real ? round((float) $p['perdida_insercion_db'], 2) : null, 'estimado' => ! $real]);
            $now = now();
            for ($i = 1; $i <= $spl->puertos(); $i++) {
                DB::table('mapared_caja_salidas')->insert(['layer_id' => $layerId, 'splitter_id' => $dev, 'salida' => $i, 'estado' => 'libre', 'created_at' => $now, 'updated_at' => $now]);
            }
            MapaRedHistorial::registrarCreacion(self::SPL, $spl->id);
            MapaRedHistorial::registrarCreacion(self::DEV, $dev);
            $nomenclatura = app(NomenclaturaCajaServicioService::class)->alCambiarSplitter($layerId);

            return ['splitter_id' => $dev, 'caja_splitter_id' => $spl->id, 'puertos' => $spl->puertos(), 'avisos' => $nomenclatura['avisos'] ?? []];
        });
    }

    private function device(int $layerId, string $tipo, string $nombre, array $data): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => $nombre, 'type' => $tipo, 'layer_id' => $layerId,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]);
    }

    // ───────────────────────── corte ─────────────────────────

    /** Marca el hilo en corte con su distancia aproximada (m). Un hilo empalmado: primero se borra su empalme. */
    public function marcarCorte(int $layerId, array $p): array
    {
        $h = DB::table('mapared_caja_hilos')->where('id', (int) ($p['hilo_id'] ?? 0))->where('layer_id', $layerId)->first();
        if (! $h) {
            throw new ConflictoCaja('El hilo no pertenece a esta caja.', 404);
        }
        if (MapaRedCajaEmpalmeExtremo::where('caja_hilo_id', $h->id)->exists()) {
            throw new ConflictoCaja('El hilo está en un empalme; borra el empalme antes de marcar el corte.');
        }
        $dist = $p['distancia_m'] ?? null;
        if ($dist !== null && (! is_numeric($dist) || $dist < 0 || $dist > 200000)) {
            throw new ConflictoCaja('La distancia del corte debe ser un número de metros entre 0 y 200000.');
        }

        return DB::transaction(function () use ($h, $dist) {
            DB::table('mapared_caja_hilos')->where('id', $h->id)->update(['estado' => 'corte', 'corte_distancia_m' => $dist === null ? null : round((float) $dist, 2), 'updated_at' => now()]);
            MapaRedHistorial::registrarEdicion(self::HILO, $h->id, 'estado', $h->estado, 'corte');
            MapaRedHistorial::registrarEdicion(self::HILO, $h->id, 'corte_distancia_m', $h->corte_distancia_m ?? null, $dist);

            return ['hilo_id' => $h->id, 'estado' => 'corte', 'distancia_m' => $dist === null ? null : (float) $dist];
        });
    }

    // ───────────────────────── cable: hilos automáticos ─────────────────────────

    /**
     * Al agregar un cable a una entrada: si la troncal no tiene hilos (mapared_fibers), crea sus buffers de 12 con los colores
     * TIA-598; después liga los hilos a la entrada (caja_hilos). Idempotente. p: entrada_id, ruta_id, numero_hilos?.
     */
    public function agregarCable(int $layerId, array $p): array
    {
        $this->caja($layerId);
        $ent = DB::table('mapared_caja_entradas')->where('layer_id', $layerId)->where('id', (int) ($p['entrada_id'] ?? 0))->first();
        $ruta = (int) ($p['ruta_id'] ?? 0);
        if (! $ent) {
            throw new ConflictoCaja('La entrada no pertenece a esta caja.', 404);
        }
        if (! DB::table('mapared_layers')->where('id', $ruta)->where('dialog', 'route')->exists()) {
            throw new ConflictoCaja('La troncal no existe.', 404);
        }
        $n = (int) ($p['numero_hilos'] ?? 12);
        if ($n < 1 || $n > 576) {
            throw new ConflictoCaja('El cable lleva entre 1 y 576 hilos.');
        }

        return DB::transaction(function () use ($layerId, $ent, $ruta, $n) {
            $creados = 0;
            if (! DB::table('mapared_fibers')->where('fiber_id', $ruta)->exists()) {
                $col = FiberColorScheme::eiaTia598();
                $now = now();
                for ($i = 0; $i < $n; $i++) {
                    DB::table('mapared_fibers')->insert(['fiber_id' => $ruta, 'buffer' => intdiv($i, 12) + 1, 'number' => $i % 12 + 1,
                        'color' => $col[$i % 12], 'created_at' => $now, 'updated_at' => $now]);
                    $creados++;
                }
            }
            $ligados = 0;
            $now = now();
            foreach (DB::table('mapared_fibers')->where('fiber_id', $ruta)->orderBy('buffer')->orderBy('number')->pluck('id') as $fid) {
                $ligados += DB::table('mapared_caja_hilos')->insertOrIgnore(['layer_id' => $layerId, 'entrada_id' => $ent->id, 'fiber_id' => $fid,
                    'estado' => 'linea', 'perdida_db' => 0, 'created_at' => $now, 'updated_at' => $now]);
            }
            DB::table('mapared_caja_entradas')->where('id', $ent->id)->update(['ruta_id' => $ruta, 'updated_at' => now()]);
            MapaRedHistorial::registrarEdicion('mapared_caja_entrada', $ent->id, 'ruta_id', $ent->ruta_id, $ruta);

            return ['hilos_creados' => $creados, 'hilos_ligados' => $ligados];
        });
    }

    // ───────────────────────── sugerencias ─────────────────────────

    /** Siguiente hilo libre (sin empalme ni corte) de una entrada, y siguiente puerto libre de un splitter. */
    public function sugerir(int $layerId, array $q): array
    {
        $this->caja($layerId);
        $out = ['hilo' => null, 'puerto' => null];
        if (! empty($q['entrada_id'])) {
            $h = DB::table('mapared_caja_hilos as h')->join('mapared_fibers as f', 'f.id', '=', 'h.fiber_id')
                ->where('h.layer_id', $layerId)->where('h.entrada_id', (int) $q['entrada_id'])->where('h.estado', '!=', 'corte')
                ->whereNotIn('h.id', MapaRedCajaEmpalmeExtremo::whereNotNull('caja_hilo_id')->select('caja_hilo_id'))
                ->when(! empty($q['buffer']), fn ($qq) => $qq->where('f.buffer', (int) $q['buffer']))
                ->orderBy('f.buffer')->orderBy('f.number')->select('h.id', 'f.buffer', 'f.number', 'f.color')->first();
            $out['hilo'] = $h ? (array) $h : null;
        }
        if (! empty($q['splitter_id'])) {
            $sp = MapaRedCajaSplitter::where('layer_id', $layerId)->where('splitter_id', (int) $q['splitter_id'])->first();
            if ($sp) {
                $usados = MapaRedCajaEmpalmeExtremo::where('splitter_id', $sp->splitter_id)->pluck('splitter_puerto')->all();
                $out['puerto'] = collect(range(1, $sp->puertos()))->first(fn ($i) => ! in_array($i, $usados));
            }
        }

        return $out;
    }

    // ───────────────────────── lectura completa ─────────────────────────

    private function empalmeArray(MapaRedCajaEmpalme $e): array
    {
        return ['id' => $e->id, 'charola_id' => $e->charola_id, 'union' => $e->union, 'tipo' => $e->tipo, 'perdida_db' => $e->perdida_db,
            'estimado' => $e->estimado, 'medido_por' => $e->medido_por, 'medido_en' => $e->medido_en?->toIso8601String(), 'grupo' => $e->grupo, 'nota' => $e->nota, 'estado_obra' => $e->estado_obra,
            'extremos' => $e->extremos->map(fn ($x) => ['orden' => $x->orden, 'caja_hilo_id' => $x->caja_hilo_id, 'splitter_id' => $x->splitter_id, 'splitter_puerto' => $x->splitter_puerto])->all()];
    }

    /** Todo lo que el dibujo necesita de la caja en una sola respuesta. */
    public function completa(int $layerId): array
    {
        $this->caja($layerId);
        $troncales = DB::table('mapared_caja_troncales')->where('layer_id', $layerId)->get()->keyBy('id');
        $entradas = DB::table('mapared_caja_entradas')->where('layer_id', $layerId)->orderBy('lado')->orderBy('posicion')->get();
        $hilos = DB::table('mapared_caja_hilos as h')->leftJoin('mapared_fibers as f', 'f.id', '=', 'h.fiber_id')->where('h.layer_id', $layerId)
            ->orderBy('f.buffer')->orderBy('f.number')
            ->get(['h.id', 'h.entrada_id', 'h.fiber_id', 'h.estado', 'h.perdida_db', 'h.corte_distancia_m', 'f.buffer', 'f.number', 'f.color'])->groupBy('entrada_id');
        $empalmes = MapaRedCajaEmpalme::with('extremos')->where('layer_id', $layerId)->orderBy('id')->get();
        $enEmpalme = MapaRedCajaEmpalmeExtremo::whereIn('empalme_id', $empalmes->pluck('id'))->whereNotNull('caja_hilo_id')->pluck('empalme_id', 'caja_hilo_id');
        $salidas = DB::table('mapared_caja_salidas')->where('layer_id', $layerId)->orderBy('salida')->get()->groupBy('splitter_id');
        $porPuerto = [];
        foreach ($empalmes as $e) {
            foreach ($e->extremos as $x) {
                if ($x->splitter_id) {
                    $porPuerto[$x->splitter_id.':'.$x->splitter_puerto] = $e->id;
                }
            }
        }
        $arr = [
            'caja_id' => $layerId,
            'entradas' => $entradas->map(function ($en) use ($troncales, $hilos, $enEmpalme) {
                $t = $en->troncal_id ? $troncales->get($en->troncal_id) : null;
                $buffers = collect($hilos->get($en->id, []))->groupBy('buffer')->map(fn ($hs, $b) => ['buffer' => (int) $b, 'hilos' => $hs->map(fn ($h) => [
                    'id' => $h->id, 'fiber_id' => $h->fiber_id, 'numero' => (int) $h->number, 'color' => $h->color, 'estado' => $h->estado, 'perdida_db' => (float) $h->perdida_db,
                    'corte_distancia_m' => $h->corte_distancia_m === null ? null : (float) $h->corte_distancia_m, 'empalme_id' => $enEmpalme[$h->id] ?? null,
                ])->values()->all()])->values()->all();

                return ['id' => $en->id, 'lado' => $en->lado, 'posicion' => $en->posicion, 'ruta_id' => $en->ruta_id, 'troncal_id' => $en->troncal_id,
                    'extremo' => $en->extremo, 'troncal' => $t?->nombre, 'buffers' => $buffers];
            })->all(),
            'charolas' => DB::table('mapared_devices')->where('layer_id', $layerId)->where('type', 'charole')->orderBy('id')->get(['id', 'name', 'data'])
                ->map(fn ($c) => ['id' => $c->id, 'nombre' => $c->name] + (array) (json_decode($c->data, true) ?: []))->all(),
            'splitters' => MapaRedCajaSplitter::where('layer_id', $layerId)->orderBy('id')->get()->map(fn ($s) => [
                'id' => $s->id, 'splitter_id' => $s->splitter_id, 'charola_id' => $s->charola_id, 'ratio' => $s->ratio, 'puertos' => $s->puertos(),
                'perdida_insercion_db' => $s->perdidaEfectiva(), 'estimado' => $s->estimado,
                'salidas' => collect($salidas->get($s->splitter_id, []))->map(fn ($o) => ['puerto' => (int) $o->salida, 'estado' => $o->estado,
                    'cliente_id' => $o->cliente_id, 'empalme_id' => $porPuerto[$s->splitter_id.':'.$o->salida] ?? null])->all(),
                'entrada_empalme_id' => $porPuerto[$s->splitter_id.':0'] ?? null,
            ])->all(),
            'empalmes' => $empalmes->map(fn ($e) => $this->empalmeArray($e))->all(),
            'calculos' => null,
        ];
        $calc = '\\App\\Modules\\Addons\\MapaRed\\Services\\CajaCalculoService';
        // #3227 — sin entradas, splitters ni empalmes la pantalla no muestra cálculos (mismo criterio que
        // hayDatosNuevos): no se recorre la ruta de luz hasta la OLT, que era casi todo el tiempo de abrir la caja.
        $hayDatos = $arr['entradas'] || $arr['splitters'] || $arr['empalmes'];
        if ($hayDatos && class_exists($calc) && method_exists($calc, 'calcular')) {
            $arr['calculos'] = (new $calc())->calcular($layerId);
        }

        return $arr;
    }
}
