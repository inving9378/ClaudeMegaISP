<?php

namespace App\Modules\Addons\MapaRed\Optica;

/**
 * Catálogo de valores típicos de una red GPON (genérico, sin datos reales).
 * Todo se puede sobrescribir pasando un arreglo (fusión recursiva) al constructor;
 * los splitters se sobrescriben por razón. Valores en dB, dBm o dB/km.
 */
class CatalogoOptico
{
    /** #4247 — única fuente del valor fijo de la acometida (drop), dB. Decisión de Irving: fijo, no configurable. */
    public const DROP_DB_FIJO = 0.6;

    public const DEFECTOS = [
        // Atenuación de la fibra monomodo, dB/km, por longitud de onda (nm).
        'fibra_db_km' => [1490 => 0.28, 1310 => 0.35],
        // Pérdida por conector, dB, según el pulido.
        'conector_db' => ['apc' => 0.30, 'upc' => 0.30],
        // Pérdida por fusión, dB.
        'fusion_db' => 0.10,
        // #1696 — pérdida de la acometida (drop) de cliente, dB.
        'drop_db' => self::DROP_DB_FIJO,
        // Pérdida de inserción de splitter balanceado, dB, por razón 1:N.
        'splitter_db' => [2 => 3.7, 4 => 7.2, 8 => 10.5, 16 => 13.8, 32 => 17.1, 64 => 20.5],
        // Bajada (1490 nm): potencia de salida de la OLT y sensibilidad / sobrecarga de la ONU, dBm.
        'olt_potencia_dbm' => 5.0,
        'onu_sensibilidad_dbm' => -27.0,
        'onu_sobrecarga_dbm' => -8.0,
        // Subida (1310 nm): potencia de salida de la ONU y sensibilidad de la OLT, dBm.
        'onu_potencia_dbm' => 2.0,
        'olt_sensibilidad_dbm' => -28.0,
        // #1706 (S10) — presupuesto óptico. Latiguillo OLT→organizador: DEFAULT documentado, pendiente de que Irving lo confirme.
        'latiguillo_olt_db' => 0.30,
        // #2839 — jumper híbrido (LC↔SC, APC↔UPC) en la salida del equipo: pérdida de un conector más, dB. Solo informativo.
        'jumper_hibrido_db' => 0.30,
        // Organizador/ODF del site: pérdida frontal-trasera y fusión del pigtail con la troncal (cada organizador o puerto la puede sobrescribir).
        'organizador_frontal_trasera_db' => 0.30,
        'organizador_fusion_pigtail_db' => 0.10,
        // Atenuación global de una troncal, dB/km (cada troncal la puede sobrescribir); el cálculo del presupuesto va a 1490 nm.
        'troncal_db_km' => 0.25,
        // Empalme intermedio sin caja, dB.
        'empalme_intermedio_db' => 0.10,
        // Semáforo de la desviación (declarada − esperada): verde hasta ±verde, ámbar hasta ±ámbar, rojo más allá.
        'desviacion_verde_db' => 1.0,
        'desviacion_ambar_db' => 2.0,
        // Margen (dB) por debajo del cual la ruta se considera "justa".
        'margen_justo_db' => 3.0,
    ];

    /** @var array<string,mixed> */
    private array $valores;

    /** @param array<string,mixed> $sobrescritura Mismas claves que DEFECTOS; se fusiona por clave. */
    public function __construct(array $sobrescritura = [])
    {
        $this->valores = self::DEFECTOS;
        foreach ($sobrescritura as $clave => $valor) {
            if (!array_key_exists($clave, self::DEFECTOS)) {
                throw new ErrorRutaOptica("Catálogo: clave desconocida '{$clave}'.");
            }
            if (is_array(self::DEFECTOS[$clave])) {
                if (!is_array($valor)) {
                    throw new ErrorRutaOptica("Catálogo: '{$clave}' debe ser un arreglo.");
                }
                $valor = $valor + $this->valores[$clave];
            }
            $this->valores[$clave] = $valor;
        }
        $this->validar();
    }

    public function fibraDbKm(int $nm): float
    {
        return (float) $this->valores['fibra_db_km'][$nm];
    }

    public function conectorDb(string $pulido): float
    {
        return (float) $this->valores['conector_db'][$pulido];
    }

    public function fusionDb(): float
    {
        return (float) $this->valores['fusion_db'];
    }

    public function splitterDb(int $razon): float
    {
        return (float) $this->valores['splitter_db'][$razon];
    }

    public function valor(string $clave): float
    {
        return (float) $this->valores[$clave];
    }

    public function longitudesOnda(): array
    {
        return array_keys($this->valores['fibra_db_km']);
    }

    public function pulidos(): array
    {
        return array_keys($this->valores['conector_db']);
    }

    public function razonesSplitter(): array
    {
        return array_keys($this->valores['splitter_db']);
    }

    private function validar(): void
    {
        foreach (['fibra_db_km', 'conector_db', 'splitter_db'] as $grupo) {
            foreach ($this->valores[$grupo] as $k => $v) {
                if (!is_numeric($v) || $v < 0) {
                    throw new ErrorRutaOptica("Catálogo: '{$grupo}[{$k}]' debe ser un número >= 0.");
                }
            }
        }
        foreach (['fusion_db', 'drop_db', 'margen_justo_db', 'latiguillo_olt_db', 'organizador_frontal_trasera_db', 'organizador_fusion_pigtail_db', 'troncal_db_km', 'empalme_intermedio_db', 'desviacion_verde_db', 'desviacion_ambar_db'] as $clave) {
            if (!is_numeric($this->valores[$clave]) || $this->valores[$clave] < 0) {
                throw new ErrorRutaOptica("Catálogo: '{$clave}' debe ser un número >= 0.");
            }
        }
        foreach (['olt_potencia_dbm', 'onu_sensibilidad_dbm', 'onu_sobrecarga_dbm', 'onu_potencia_dbm', 'olt_sensibilidad_dbm'] as $clave) {
            if (!is_numeric($this->valores[$clave])) {
                throw new ErrorRutaOptica("Catálogo: '{$clave}' debe ser numérico.");
            }
        }
        foreach ([1490, 1310] as $nm) {
            if (!isset($this->valores['fibra_db_km'][$nm])) {
                throw new ErrorRutaOptica("Catálogo: falta la atenuación de fibra a {$nm} nm.");
            }
        }
    }
}
