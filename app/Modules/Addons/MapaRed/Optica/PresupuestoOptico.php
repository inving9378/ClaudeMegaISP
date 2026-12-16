<?php

namespace App\Modules\Addons\MapaRed\Optica;

/**
 * #1706 (Caja de servicio · S10) — presupuesto óptico tramo por tramo (bajada, 1490 nm). Servicio PURO (sin BD): recibe la
 * cadena OLT → punto de RutaLuzService (nodos raíz→hoja) y los ajustes ya leídos, y devuelve cada paso con su pérdida,
 * su ORIGEN (catalogo | capturado | automatico | olt | sin_dato) y la potencia esperada acumulada. Los valores salen de
 * CatalogoOptico y la razón de los splitters de AdaptadorRamaLuz: no hay otro motor, es la misma cuenta con más detalle.
 *
 * Ajustes (todos opcionales):
 *  - pon: ['dbm' => ?float, 'origen' => 'olt'|'capturado', 'jumper_hibrido' => ?bool (#2839: suma la pérdida del jumper)]
 *  - organizadores: [puerto_id => ['organizador' => [frontal_trasera_db?, fusion_pigtail_db?], 'puerto' => [frontal_trasera_db?, fusion_pigtail_db?, motivo?]]]
 *    (el valor del puerto gana al del organizador, y este al del catálogo). #2178: 'hilo' => [fusion_pigtail_db] es la
 *    fusión capturada del hilo colocado en ese puerto y gana a los dos
 *  - troncales: [cable_id => [longitud_manual_m?, atenuacion_db_km?]] (la longitud manual gana a la automática)
 */
class PresupuestoOptico
{
    public const NM = 1490;

    private CatalogoOptico $cat;

    public function __construct($catalogo = [])
    {
        $this->cat = $catalogo instanceof CatalogoOptico ? $catalogo : new CatalogoOptico($catalogo);
    }

    public function catalogo(): CatalogoOptico
    {
        return $this->cat;
    }

    /** @param array<int,array<string,mixed>> $cadena nodos de RutaLuzService, de la OLT hacia la hoja */
    public function calcular(array $cadena, array $ajustes = []): array
    {
        $adapt = new AdaptadorRamaLuz($this->cat);
        $pon = $ajustes['pon'] ?? [];
        $inicial = isset($pon['dbm']) && is_numeric($pon['dbm']) ? (float) $pon['dbm'] : $this->cat->valor('olt_potencia_dbm');
        $origenPon = isset($pon['dbm']) && is_numeric($pon['dbm']) ? ($pon['origen'] ?? 'capturado') : 'catalogo';

        $pasos = [];
        $acum = 0.0;
        $exacta = true;
        $avisos = [];
        $add = function (array $n, string $concepto, float $perdida, string $origen, array $detalle = [], ?float $teorica = null) use (&$pasos, &$acum, $inicial) {
            $acum += $perdida;
            // #3047: `teorica_db` = lo que saldría solo con el catálogo (la norma); difiere de perdida_db cuando un técnico capturó el valor.
            $pasos[] = ['nodo' => $n['id'], 'tipo' => $n['tipo'], 'concepto' => $concepto, 'perdida_db' => round($perdida, 3), 'teorica_db' => round($teorica ?? $perdida, 3), 'origen' => $origen,
                'detalle' => $detalle, 'caja_id' => $n['caja_id'] ?? null, 'perdida_acumulada_db' => round($acum, 3), 'potencia_dbm' => round($inicial - $acum, 3)];
        };

        foreach ($cadena as $n) {
            switch ($n['tipo']) {
                case 'olt_pon':
                    $add($n, 'pon', 0.0, $origenPon, ['potencia_salida_dbm' => $inicial]);
                    $add($n, 'latiguillo_olt', $this->cat->valor('latiguillo_olt_db'), 'catalogo');
                    if (! empty($pon['jumper_hibrido'])) { // #2839: SFP/equipo con forma distinta a la del ODF → un conector más
                        $add($n, 'jumper_hibrido', $this->cat->valor('jumper_hibrido_db'), 'catalogo');
                    }
                    break;
                case 'odf':
                case 'organizador':
                    $a = $ajustes['organizadores'][$n['puerto_id'] ?? 0] ?? [];
                    [$ft, $oft] = $this->valorOrg('frontal_trasera_db', 'organizador_frontal_trasera_db', $a);
                    [$fu, $ofu] = $this->fusionPigtail($a);
                    $det = isset($a['puerto']['motivo']) ? ['motivo' => $a['puerto']['motivo']] : [];
                    $add($n, 'frontal_trasera', $ft, $oft, $det, $this->cat->valor('organizador_frontal_trasera_db'));
                    $add($n, 'fusion_pigtail', $fu, $ofu, $det, $this->cat->valor('organizador_fusion_pigtail_db'));
                    break;
                case 'tramo':
                    $aj = $ajustes['troncales'][$n['cable_id'] ?? 0] ?? [];
                    $manual = $aj['longitud_manual_m'] ?? null;
                    $auto = $n['distancia']['tramo'] ?? null;
                    $reserva = (float) ($aj['reserva_m'] ?? 0); // #2787: fibra de raquetas; la medida a mano ya la incluye
                    if (is_numeric($manual) && $manual >= 0) {
                        $m = (float) $manual;
                        $oLong = 'capturado';
                    } elseif (is_numeric($auto) && $auto >= 0) {
                        $m = (float) $auto + $reserva;
                        $oLong = 'automatico';
                    } else {
                        $m = 0.0;
                        $oLong = 'sin_dato';
                        $exacta = false;
                        $avisos[] = "Tramo '{$n['id']}' sin longitud: se cuenta con 0 m (cota).";
                    }
                    $propia = isset($aj['atenuacion_db_km']) && is_numeric($aj['atenuacion_db_km']);
                    $dbkm = $propia ? (float) $aj['atenuacion_db_km'] : $this->cat->valor('troncal_db_km');
                    $add($n, 'troncal', $dbkm * $m / 1000, $oLong === 'capturado' || $propia ? 'capturado' : ($oLong === 'sin_dato' ? 'sin_dato' : 'automatico'),
                        ['longitud_m' => $m, 'longitud_origen' => $oLong, 'atenuacion_db_km' => $dbkm, 'atenuacion_origen' => $propia ? 'capturado' : 'catalogo']
                        + ($reserva > 0 && $oLong === 'automatico' ? ['reserva_raquetas_m' => $reserva] : []),
                        $this->cat->valor('troncal_db_km') * $m / 1000);
                    break;
                case 'empalme':
                    $sinCaja = empty($n['caja_id']);
                    // #3003: caja de empalme de la ruta sin fusión registrada del hilo (de paso o entrada a un equipo)
                    $add($n, $sinCaja ? 'empalme_intermedio' : 'empalme_caja', $this->cat->valor($sinCaja ? 'empalme_intermedio_db' : 'fusion_db'), 'catalogo',
                        empty($n['empalme_supuesto']) ? [] : ['caja_de_empalme' => $n['empalme_supuesto']]);
                    break;
                case 'splitter':
                    $r = $adapt->razon($n['relacion'] ?? null);
                    if ($r === null) {
                        $exacta = false;
                        $avisos[] = "Splitter '{$n['id']}' sin relación 1:N: no se pudo contar su pérdida.";
                        break;
                    }
                    $add($n, 'splitter', $this->cat->splitterDb($r), 'catalogo', ['relacion' => '1:'.$r, 'nivel' => $n['nivel'] ?? null]);
                    break;
                case 'puerto_cliente':
                    $add($n, 'drop', $this->cat->valor('drop_db'), 'catalogo', ['origen_detalle' => 'fijo (acometida drop_db del catálogo, #2858)']);
                    break;
            }
        }

        return ['longitud_onda_nm' => self::NM, 'potencia_inicial_dbm' => $inicial, 'exacta' => $exacta, 'avisos' => $avisos, 'pasos' => $pasos,
            'perdida_total_db' => round($acum, 3), 'potencia_final_dbm' => round($inicial - $acum, 3)];
    }

    /** Esperada al terminar el primer nodo que pertenece a la caja (donde la señal entra a ella). null si la cadena no pasa por ella. */
    public static function esperadaEnCaja(array $presupuesto, int $layerId): ?float
    {
        $nodo = null;
        $valor = null;
        foreach ($presupuesto['pasos'] as $p) {
            if ($nodo === null && ($p['caja_id'] ?? null) === $layerId) {
                $nodo = $p['nodo'];
            }
            if ($nodo !== null && $p['nodo'] === $nodo) {
                $valor = (float) $p['potencia_dbm'];
            }
        }

        return $valor;
    }

    /** Desviación = declarada − esperada y su semáforo con las tolerancias del catálogo (los bordes ±1.0 y ±2.0 son inclusivos). */
    public function desviacion(?float $declarada, ?float $esperada): array
    {
        if ($declarada === null || $esperada === null) {
            return ['desviacion_db' => null, 'semaforo' => null];
        }
        $d = round($declarada - $esperada, 3);
        $abs = abs($d);
        $sem = $abs <= $this->cat->valor('desviacion_verde_db') ? 'verde' : ($abs <= $this->cat->valor('desviacion_ambar_db') ? 'ambar' : 'rojo');

        return ['desviacion_db' => $d, 'semaforo' => $sem];
    }

    /** #2178 — fusión del pigtail que cuenta para un puerto, con la misma precedencia que la ruta. @return array{0:float,1:string} */
    public function fusionPigtail(array $ajustes): array
    {
        return $this->valorOrg('fusion_pigtail_db', 'organizador_fusion_pigtail_db', $ajustes);
    }

    /** @return array{0:float,1:string} valor y origen: hilo > puerto > organizador > catálogo */
    private function valorOrg(string $clave, string $claveCatalogo, array $a): array
    {
        foreach (['hilo', 'puerto', 'organizador'] as $nivel) {
            $v = $a[$nivel][$clave] ?? null;
            if (is_numeric($v) && $v >= 0) {
                return [(float) $v, 'capturado'];
            }
        }

        return [$this->cat->valor($claveCatalogo), 'catalogo'];
    }
}
