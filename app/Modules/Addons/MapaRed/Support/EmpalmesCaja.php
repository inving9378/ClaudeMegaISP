<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedCajaEmpalme;
use App\Modules\Addons\MapaRed\Models\MapaRedCajaEmpalmeExtremo;
use App\Modules\Addons\MapaRed\Models\MapaRedCajaSplitter;
use App\Modules\Addons\MapaRed\Models\MapaRedCajaTroncal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2011 — reglas del modelo de la caja en el servidor: un hilo no está en dos empalmes, una troncal en dos
 * entradas es un solo cable, y la pérdida usa la sugerida (marcada «estimado») si no hay medida real.
 */
class EmpalmesCaja
{
    /** Pérdida sugerida (config) de un tipo de empalme. */
    public static function perdidaSugerida(string $tipo): float
    {
        return (float) config("mapared.caja_servicio.perdida_empalme_db.$tipo", 0);
    }

    /**
     * Crea un empalme con sus dos extremos. Cada extremo: ['caja_hilo_id'=>n] o ['splitter_id'=>n,'splitter_puerto'=>n].
     * @param array{layer_id:int,union:string,tipo:string,perdida_db?:?float,medido_por?:?int,medido_en?:mixed,charola_id?:?int,grupo?:?string,nota?:?string} $d
     */
    public static function crear(array $d, array $a, array $b): MapaRedCajaEmpalme
    {
        if (! in_array($d['union'] ?? '', MapaRedCajaEmpalme::UNIONES, true)) {
            throw ValidationException::withMessages(['union' => 'Tipo de unión no válido.']);
        }
        if (! in_array($d['tipo'] ?? '', MapaRedCajaEmpalme::TIPOS, true)) {
            throw ValidationException::withMessages(['tipo' => 'Tipo de empalme no válido.']);
        }
        $esSplit = fn (array $e) => ! empty($e['splitter_id']);
        $nSplit = (int) $esSplit($a) + (int) $esSplit($b);
        if (($d['union'] === 'hilo_splitter') !== ($nSplit === 1) || $nSplit > 1) {
            throw ValidationException::withMessages(['union' => 'Un empalme hilo–splitter lleva un hilo y un puerto de splitter; los demás, dos hilos.']);
        }

        return DB::transaction(function () use ($d, $a, $b) {
            foreach ([$a, $b] as $e) {
                self::validarExtremo((int) $d['layer_id'], $e);
            }
            $real = isset($d['perdida_db']) && $d['perdida_db'] !== null;
            $emp = MapaRedCajaEmpalme::create([
                'layer_id' => $d['layer_id'], 'charola_id' => $d['charola_id'] ?? null, 'union' => $d['union'], 'tipo' => $d['tipo'],
                'perdida_db' => $real ? (float) $d['perdida_db'] : self::perdidaSugerida($d['tipo']),
                'estimado' => ! $real,
                'medido_por' => $real ? ($d['medido_por'] ?? null) : null,
                'medido_en' => $real ? ($d['medido_en'] ?? now()) : null,
                'grupo' => $d['grupo'] ?? null, 'nota' => $d['nota'] ?? null,
            ]);
            foreach ([1 => $a, 2 => $b] as $orden => $e) {
                MapaRedCajaEmpalmeExtremo::create([
                    'empalme_id' => $emp->id, 'orden' => $orden, 'caja_hilo_id' => $e['caja_hilo_id'] ?? null,
                    'splitter_id' => $e['splitter_id'] ?? null, 'splitter_puerto' => $e['splitter_puerto'] ?? null,
                ]);
            }

            return $emp->load('extremos');
        });
    }

    private static function validarExtremo(int $layer, array $e): void
    {
        if (! empty($e['caja_hilo_id'])) {
            if (! DB::table('mapared_caja_hilos')->where('id', $e['caja_hilo_id'])->where('layer_id', $layer)->exists()) {
                throw ValidationException::withMessages(['hilo' => 'El hilo no pertenece a esta caja.']);
            }
            if (MapaRedCajaEmpalmeExtremo::where('caja_hilo_id', $e['caja_hilo_id'])->exists()) {
                throw ValidationException::withMessages(['hilo' => 'Ese hilo ya está en otro empalme.']);
            }

            return;
        }
        $sp = MapaRedCajaSplitter::where('layer_id', $layer)->where('splitter_id', $e['splitter_id'] ?? 0)->first();
        $p = $e['splitter_puerto'] ?? null;
        if (! $sp || $p === null || $p < 0 || $p > $sp->puertos()) {
            throw ValidationException::withMessages(['splitter' => 'Splitter o puerto no válido.']);
        }
        if (MapaRedCajaEmpalmeExtremo::where('splitter_id', $sp->splitter_id)->where('splitter_puerto', $p)->exists()) {
            throw ValidationException::withMessages(['splitter' => 'Ese puerto del splitter ya está empalmado.']);
        }
    }

    /**
     * Liga una troncal a una entrada con su extremo (a|b). La misma ruta en dos entradas es UNA troncal.
     */
    public static function ligarTroncal(int $layer, int $rutaId, int $entradaId, string $extremo, ?string $nombre = null): MapaRedCajaTroncal
    {
        if (! in_array($extremo, ['a', 'b'], true)) {
            throw ValidationException::withMessages(['extremo' => 'El extremo debe ser a o b.']);
        }

        return DB::transaction(function () use ($layer, $rutaId, $entradaId, $extremo, $nombre) {
            $ent = DB::table('mapared_caja_entradas')->where('layer_id', $layer)->where('id', $entradaId)->first();
            if (! $ent) {
                throw ValidationException::withMessages(['entrada' => 'La entrada no pertenece a esta caja.']);
            }
            $t = MapaRedCajaTroncal::firstOrCreate(['layer_id' => $layer, 'ruta_id' => $rutaId], ['nombre' => $nombre]);
            if (DB::table('mapared_caja_entradas')->where('troncal_id', $t->id)->where('extremo', $extremo)->where('id', '!=', $entradaId)->exists()) {
                throw ValidationException::withMessages(['extremo' => 'Ese extremo de la troncal ya está en otra entrada.']);
            }
            DB::table('mapared_caja_entradas')->where('id', $entradaId)->update(['troncal_id' => $t->id, 'extremo' => $extremo, 'ruta_id' => $rutaId]);

            return $t;
        });
    }
}
