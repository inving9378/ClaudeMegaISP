<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedCorrelativo;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use App\Modules\Addons\MapaRed\Support\NomenclaturaCaja;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * #1929 / #2332 — puertos del catálogo `nomenclatures` de una caja de clientes (service_box): tantos como salidas
 * tenga su splitter (`D<distrito>Z<zona>C<caja>:<puerto>`, formato de NomenclaturaCaja). Se dispara al agregar o
 * cambiar un splitter y al guardar distrito/zona/número en la ficha de la caja; repetirlo no duplica nada.
 * Si el catálogo ya trae esa caja, liga esas filas y solo crea las que falten. NUNCA renombra ni borra filas ni
 * toca `client_id`. Sin distrito y zona no inventa nada. Sin número usa el siguiente consecutivo bajo distrito+zona
 * (contador atómico de `mapared_correlativos`). Las filas quedan reservadas mientras la caja esté en Proyectos.
 */
class NomenclaturaCajaServicioService
{
    public const TIPO = 'caja_servicio';

    /** Para los disparadores de splitter: un fallo aquí nunca tumba el alta del splitter. */
    public function alCambiarSplitter(?int $layerId): ?array
    {
        if (! $layerId || ! ($layer = MapaRedLayer::find($layerId))) {
            return null;
        }
        try {
            return $this->sincronizar($layer);
        } catch (\Throwable $e) {
            report($e);

            return $this->resultado('error', ['No se pudieron generar los puertos de nomenclatura de la caja.']);
        }
    }

    /**
     * estado: no_aplica | sin_datos | sin_splitter | conflicto | ok.
     *
     * @return array{estado:string,codigo:?string,salidas:int,ligadas:int,creadas:int,avisos:string[]}
     */
    public function sincronizar(MapaRedLayer $layer): array
    {
        if ($layer->dialog !== 'service_box') {
            return $this->resultado('no_aplica');
        }

        return DB::transaction(function () use ($layer) {
            // El candado de la fila serializa dos guardados simultáneos de la misma caja.
            $data = json_decode((string) DB::table('mapared_layers')->where('id', $layer->id)->lockForUpdate()->value('data'), true) ?: [];
            $distrito = (int) ($data['distrito'] ?? 0);
            $zona = (int) ($data['zona'] ?? 0);
            if ($distrito < 1 || $zona < 1) {
                return $this->resultado('sin_datos');
            }
            [$salidas, $splitters] = $this->salidas($layer->id);
            if ($salidas < 1) {
                return $this->resultado('sin_splitter');
            }

            $propias = DB::table('nomenclatures')->where('mapared_layer_id', $layer->id)->pluck('name');
            $caja = (int) ($data['caja'] ?? 0) ?: $this->cajaDeFilas($propias->all(), $distrito, $zona) ?: $this->siguienteCaja($distrito, $zona);
            $codigo = NomenclaturaCaja::codigo($distrito, $zona, $caja);

            if ($ajena = $propias->first(fn ($n) => ! $this->esDeLaCaja($n, $distrito, $zona, $caja))) {
                return $this->resultado('conflicto', ["La caja ya tiene puertos con otra clave ({$ajena}); no se cambió ni se creó nada."], $codigo, $salidas);
            }
            $catalogo = $this->filasDelCatalogo($distrito, $zona, $caja);
            if ($catalogo->contains(fn ($f) => $f->mapared_layer_id !== null && (int) $f->mapared_layer_id !== (int) $layer->id)) {
                return $this->resultado('conflicto', ["{$codigo} ya está ligada a otra caja; no se cambió ni se creó nada."], $codigo, $salidas);
            }

            $libres = $catalogo->whereNull('mapared_layer_id')->pluck('id')->all();
            // Solo la liga: ni nombre, ni cliente, ni updated_at.
            $ligadas = $libres ? DB::table('nomenclatures')->whereIn('id', $libres)->whereNull('mapared_layer_id')->update(['mapared_layer_id' => $layer->id]) : 0;

            $filas = DB::table('nomenclatures')->where('mapared_layer_id', $layer->id)->get(['name', 'client_id']);
            $hay = [];
            foreach ($filas as $f) {
                if (preg_match('/:\s*(\d+)\s*$/', $f->name, $m)) {
                    $hay[(int) $m[1]] = true;
                }
            }
            $ahora = now();
            $nuevas = [];
            $ocupadas = [];
            for ($p = 1; $p <= $salidas; $p++) {
                if (isset($hay[$p])) {
                    continue;
                }
                $nombre = NomenclaturaCaja::codigo($distrito, $zona, $caja, $p);
                if (DB::table('nomenclatures')->where('name', $nombre)->exists()) {
                    $ocupadas[] = $nombre;

                    continue;
                }
                $nuevas[] = ['name' => $nombre, 'client_id' => null, 'mapared_layer_id' => $layer->id, 'created_at' => $ahora, 'updated_at' => $ahora];
            }
            if ($nuevas) {
                DB::table('nomenclatures')->insert($nuevas);
            }

            if ((int) ($data['caja'] ?? 0) !== $caja) {
                $data['caja'] = $caja;
                DB::table('mapared_layers')->where('id', $layer->id)->update(['data' => json_encode($data, JSON_UNESCAPED_UNICODE)]);
                MapaRedProyectRepository::invalidateNodesCache();
            }
            $layer->data = $data;
            $layer->syncOriginalAttribute('data');
            if ($ligadas || $nuevas) {
                Log::info('Nomenclatura de caja', ['caja_id' => $layer->id, 'codigo' => $codigo, 'ligadas' => $libres, 'creadas' => count($nuevas)]);
            }

            $avisos = $this->avisosDePuertos($filas, $salidas, $splitters);
            if ($ocupadas) {
                $avisos[] = 'No se crearon porque el nombre ya existe en otra fila: '.implode(', ', $ocupadas).'.';
            }

            return $this->resultado('ok', $avisos, $codigo, $salidas, $ligadas, count($nuevas));
        });
    }

    /** Avisos de lo que ya está guardado (solo lectura), para la ficha. */
    public function avisos(MapaRedLayer $layer): array
    {
        [$salidas, $splitters] = $this->salidas($layer->id);

        return $salidas < 1 ? [] : $this->avisosDePuertos(
            DB::table('nomenclatures')->where('mapared_layer_id', $layer->id)->get(['name', 'client_id']), $salidas, $splitters);
    }

    /**
     * Salidas del splitter de la caja. Con varios splitters «:N» no distingue entre ellos (igual que el selector de
     * puerto), así que manda el de más salidas.
     *
     * @return array{0:int,1:int} [salidas, número de splitters]
     */
    public function salidas(int $layerId): array
    {
        $splitters = DB::table('mapared_devices')->where('layer_id', $layerId)->where('type', 'splitter')->get(['id', 'data']);
        $max = 0;
        foreach ($splitters as $s) {
            $d = json_decode((string) $s->data, true) ?: [];
            $n = (int) ($d['ports'] ?? $d['relacion'] ?? 0)
                ?: DB::table('mapared_devices_ports')->where('device_id', $s->id)->where('type', 'out')->count();
            $max = max($max, $n);
        }

        return [$max, $splitters->count()];
    }

    private function avisosDePuertos($filas, int $salidas, int $splitters): array
    {
        $avisos = [];
        $sobran = $filas->filter(fn ($f) => preg_match('/:\s*(\d+)\s*$/', $f->name, $m) && (int) $m[1] > $salidas);
        if ($sobran->isNotEmpty()) {
            $conCliente = $sobran->whereNotNull('client_id')->count();
            $avisos[] = "La caja tiene {$sobran->count()} puerto(s) de nomenclatura por encima de las {$salidas} salidas del splitter ({$conCliente} con cliente); no se borró nada.";
        }
        if ($splitters > 1) {
            $avisos[] = "La caja tiene {$splitters} splitters: los puertos se numeran del 1 al {$salidas} sin distinguirlos.";
        }

        return $avisos;
    }

    /** ¿El nombre es de esta caja? Sin distrito en el nombre cuenta la zona y el número. */
    private function esDeLaCaja(string $nombre, int $distrito, int $zona, int $caja): bool
    {
        [$d, $clave, $agresiva] = NomenclaturaCaja::leer($nombre);

        return ! $agresiva && $clave === "Z{$zona}C{$caja}" && ($d === null || (int) $d === $distrito);
    }

    /** Número que ya traen las filas ligadas a la caja, si son de ese distrito y zona. */
    private function cajaDeFilas(array $nombres, int $distrito, int $zona): ?int
    {
        foreach ($nombres as $n) {
            [, $clave] = NomenclaturaCaja::leer($n);
            if ($clave !== null && preg_match('/C(\d+)$/', $clave, $m) && $this->esDeLaCaja($n, $distrito, $zona, (int) $m[1])) {
                return (int) $m[1];
            }
        }

        return null;
    }

    /**
     * Filas del catálogo de esa caja. Las que no traen distrito solo cuentan si la clave no se usa en otro distrito
     * (mismo criterio que la liga del catálogo, #2072).
     */
    private function filasDelCatalogo(int $distrito, int $zona, int $caja)
    {
        $otroDistrito = false;
        $filas = DB::table('nomenclatures')->where('name', 'like', "%{$zona}%C%{$caja}%")->lockForUpdate()
            ->get(['id', 'name', 'mapared_layer_id'])
            ->filter(function ($f) use ($distrito, $zona, $caja, &$otroDistrito) {
                [$d, $clave, $agresiva] = NomenclaturaCaja::leer($f->name);
                if ($agresiva || $clave !== "Z{$zona}C{$caja}") {
                    return false;
                }
                if ($d !== null && (int) $d !== $distrito) {
                    $otroDistrito = true;

                    return false;
                }
                $f->sin_distrito = $d === null;

                return true;
            });

        return $otroDistrito ? $filas->where('sin_distrito', false)->values() : $filas->values();
    }

    /** Siguiente consecutivo libre: salta los que ya existan en el catálogo (filas pre-generadas) y nunca retrocede. */
    private function siguienteCaja(int $distrito, int $zona): int
    {
        $clave = "D{$distrito}Z{$zona}";
        MapaRedCorrelativo::firstOrCreate(['zona' => $clave, 'tipo' => self::TIPO], ['ultimo' => 0]);
        $c = MapaRedCorrelativo::where('zona', $clave)->where('tipo', self::TIPO)->lockForUpdate()->first();
        do {
            $c->ultimo += 1;
            $existe = DB::table('nomenclatures')->where('name', NomenclaturaCaja::codigo($distrito, $zona, $c->ultimo, 1))->exists();
        } while ($existe);
        $c->save();

        return (int) $c->ultimo;
    }

    private function resultado(string $estado, array $avisos = [], ?string $codigo = null, int $salidas = 0, int $ligadas = 0, int $creadas = 0): array
    {
        return compact('estado', 'codigo', 'salidas', 'ligadas', 'creadas', 'avisos');
    }
}
