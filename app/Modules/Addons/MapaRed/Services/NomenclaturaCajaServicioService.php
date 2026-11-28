<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedCorrelativo;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Support\NomenclaturaCaja;
use Illuminate\Support\Facades\DB;

/**
 * #1929 (Nomenclatura automática 2/6) — al nacer una caja de segundo nivel (service_box) genera sus filas en el
 * catálogo `nomenclatures` (una por puerto, `D<distrito>Z<zona>C<caja>:<puerto>`, formato de NomenclaturaCaja).
 * El número de caja es el siguiente consecutivo bajo distrito+zona, con el contador atómico de
 * `mapared_correlativos` (mismo de NomenclaturaService). Sin distrito y zona no inventa nada: devuelve null.
 * Las filas quedan reservadas mientras la caja esté en Proyectos (ver Nomenclature::scopeAsignables).
 */
class NomenclaturaCajaServicioService
{
    public const TIPO = 'caja_servicio';

    /** @return array{codigo:string,caja:int,puertos:int}|null null = sin distrito/zona (no se genera). */
    public function generar(MapaRedLayer $layer): ?array
    {
        if ($layer->dialog !== 'service_box') {
            return null;
        }
        $data = (array) ($layer->data ?? []);
        $distrito = $data['distrito'] ?? null;
        $zona = $data['zona'] ?? null;
        if (! is_numeric($distrito) || ! is_numeric($zona)) {
            return null;
        }
        if (DB::table('nomenclatures')->where('mapared_layer_id', $layer->id)->exists()) {
            return null;
        }
        $distrito = (int) $distrito;
        $zona = (int) $zona;
        $puertos = (int) $layer->inputs;
        if ($puertos < 1) {
            $puertos = (int) config('mapared.nomenclatura_caja.puertos_por_defecto', 8);
        }

        return DB::transaction(function () use ($layer, $data, $distrito, $zona, $puertos) {
            $caja = $this->siguienteCaja($distrito, $zona);
            $ahora = now();
            $filas = [];
            for ($p = 1; $p <= $puertos; $p++) {
                $filas[] = ['name' => NomenclaturaCaja::codigo($distrito, $zona, $caja, $p), 'client_id' => null,
                    'mapared_layer_id' => $layer->id, 'created_at' => $ahora, 'updated_at' => $ahora];
            }
            DB::table('nomenclatures')->insert($filas);
            $data['caja'] = $caja;
            DB::table('mapared_layers')->where('id', $layer->id)->update(['data' => json_encode($data, JSON_UNESCAPED_UNICODE)]);
            $layer->data = $data;

            return ['codigo' => NomenclaturaCaja::codigo($distrito, $zona, $caja), 'caja' => $caja, 'puertos' => $puertos];
        });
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
}
