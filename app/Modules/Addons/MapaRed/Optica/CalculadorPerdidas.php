<?php

namespace App\Modules\Addons\MapaRed\Optica;

/**
 * Calcula pérdidas y potencia esperada a lo largo de una ruta óptica GPON.
 * Servicio puro, independiente (no usa OpticalBudgetService ni la BD).
 *
 * Entrada: lista ORDENADA de la OLT a la ONU, p. ej.
 *   [{tipo:'olt'}, {tipo:'conector', pulido:'apc'}, {tipo:'fibra', metros:1200},
 *    {tipo:'fusion'}, {tipo:'splitter', razon:8}, {tipo:'fibra', metros:300}, {tipo:'onu'}]
 * Tipos: olt (primero, uno), onu (último, uno), conector (pulido apc|upc),
 *        fibra (metros >= 0), fusion, splitter (razon del catálogo).
 *
 * Salida por dirección ('bajada' 1490 nm, 'subida' 1310 nm): pasos con pérdida del elemento,
 * pérdida acumulada y potencia tras cada elemento (la subida recorre la ruta de la ONU a la OLT,
 * pero los pasos se listan en el orden de la entrada), potencia final, margen y estado
 * ok | justo | insuficiente. La bajada además marca 'sobrecarga' si supera el límite de la ONU.
 */
class CalculadorPerdidas
{
    private CatalogoOptico $catalogo;

    /** @param CatalogoOptico|array<string,mixed> $catalogo Catálogo o arreglo de sobrescritura. */
    public function __construct($catalogo = [])
    {
        $this->catalogo = $catalogo instanceof CatalogoOptico ? $catalogo : new CatalogoOptico($catalogo);
    }

    public function calcular(array $ruta): array
    {
        $this->validar($ruta);

        return [
            'bajada' => $this->direccion($ruta, 1490, false),
            'subida' => $this->direccion($ruta, 1310, true),
        ];
    }

    private function direccion(array $ruta, int $nm, bool $subida): array
    {
        $potenciaInicial = $this->catalogo->valor($subida ? 'onu_potencia_dbm' : 'olt_potencia_dbm');
        $sensibilidad = $this->catalogo->valor($subida ? 'olt_sensibilidad_dbm' : 'onu_sensibilidad_dbm');

        $indices = array_keys($ruta);
        if ($subida) {
            $indices = array_reverse($indices);
        }

        $pasos = [];
        $acumulada = 0.0;
        foreach ($indices as $i) {
            $perdida = $this->perdidaElemento($ruta[$i], $nm);
            $acumulada += $perdida;
            $pasos[$i] = [
                'indice' => $i,
                'tipo' => $ruta[$i]['tipo'],
                'perdida_db' => round($perdida, 3),
                'perdida_acumulada_db' => round($acumulada, 3),
                'potencia_dbm' => round($potenciaInicial - $acumulada, 3),
            ];
        }
        ksort($pasos);

        $final = $potenciaInicial - $acumulada;
        $margen = $final - $sensibilidad;
        $estado = $margen < 0 ? 'insuficiente' : ($margen < $this->catalogo->valor('margen_justo_db') ? 'justo' : 'ok');

        $res = [
            'longitud_onda_nm' => $nm,
            'potencia_inicial_dbm' => $potenciaInicial,
            'pasos' => array_values($pasos),
            'perdida_total_db' => round($acumulada, 3),
            'potencia_final_dbm' => round($final, 3),
            'sensibilidad_dbm' => $sensibilidad,
            'margen_db' => round($margen, 3),
            'estado' => $estado,
        ];
        if (!$subida) {
            $res['sobrecarga'] = $final > $this->catalogo->valor('onu_sobrecarga_dbm');
        }

        return $res;
    }

    private function perdidaElemento(array $el, int $nm): float
    {
        switch ($el['tipo']) {
            case 'conector':
                return $this->catalogo->conectorDb($el['pulido']);
            case 'fibra':
                return $this->catalogo->fibraDbKm($nm) * ((float) $el['metros'] / 1000);
            case 'fusion':
                return $this->catalogo->fusionDb();
            case 'splitter':
                return $this->catalogo->splitterDb((int) $el['razon']);
            default: // olt, onu
                return 0.0;
        }
    }

    private function validar(array $ruta): void
    {
        if (count($ruta) < 2) {
            throw new ErrorRutaOptica('La ruta necesita al menos una OLT y una ONU.');
        }
        $ruta = array_values($ruta);
        $ultimo = count($ruta) - 1;

        foreach ($ruta as $i => $el) {
            $pos = "Elemento #{$i}";
            if (!is_array($el) || !isset($el['tipo']) || !is_string($el['tipo'])) {
                throw new ErrorRutaOptica("{$pos}: falta 'tipo'.");
            }
            switch ($el['tipo']) {
                case 'olt':
                    if ($i !== 0) {
                        throw new ErrorRutaOptica("{$pos}: la OLT solo puede ir al inicio de la ruta.");
                    }
                    break;
                case 'onu':
                    if ($i !== $ultimo) {
                        throw new ErrorRutaOptica("{$pos}: la ONU solo puede ir al final de la ruta.");
                    }
                    break;
                case 'conector':
                    $p = $el['pulido'] ?? null;
                    if (!is_string($p) || !in_array($p, $this->catalogo->pulidos(), true)) {
                        throw new ErrorRutaOptica("{$pos}: pulido inválido, use " . implode('|', $this->catalogo->pulidos()) . '.');
                    }
                    break;
                case 'fibra':
                    if (!isset($el['metros']) || !is_numeric($el['metros']) || $el['metros'] < 0) {
                        throw new ErrorRutaOptica("{$pos}: 'metros' debe ser un número >= 0.");
                    }
                    break;
                case 'fusion':
                    break;
                case 'splitter':
                    $r = $el['razon'] ?? null;
                    if (!is_numeric($r) || !in_array((int) $r, $this->catalogo->razonesSplitter(), true) || (int) $r != $r) {
                        throw new ErrorRutaOptica("{$pos}: razón de splitter inválida, use " . implode('|', $this->catalogo->razonesSplitter()) . '.');
                    }
                    break;
                default:
                    throw new ErrorRutaOptica("{$pos}: tipo desconocido '{$el['tipo']}'.");
            }
        }
        if ($ruta[0]['tipo'] !== 'olt') {
            throw new ErrorRutaOptica('La ruta debe empezar con la OLT.');
        }
        if ($ruta[$ultimo]['tipo'] !== 'onu') {
            throw new ErrorRutaOptica('La ruta debe terminar con la ONU.');
        }
    }
}
