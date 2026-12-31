<?php

namespace App\Modules\Addons\Subastas\Services;

/**
 * Total a pagar por un lote ganado: martillo + IVA del martillo + comisión + IVA de la comisión.
 * Cada concepto se redondea a centavos y el total es la suma de los redondeados.
 * El martillo es siempre el de la puja; el precio de socio solo aplica en compra inmediata.
 * Tasas y porcentajes salen de config/subastas.php.
 */
class TotalLoteService
{
    private ?array $config;

    /** @param array|null $config claves iva_porcentaje y comision_porcentaje; por omisión, config/subastas.php */
    public function __construct(?array $config = null)
    {
        $this->config = $config;
    }

    private function cfg(string $clave): float
    {
        return (float) ($this->config[$clave] ?? config('subastas.' . $clave));
    }

    public function desglose($lote, float $martillo): array
    {
        $iva = $this->cfg('iva_porcentaje');
        $pct = $this->comisionPorcentaje($lote);

        $martilloC = $this->centavos($martillo);
        $ivaMartillo = $this->porcentaje($martilloC, $iva);
        $comision = $this->porcentaje($martilloC, $pct);
        $ivaComision = $this->porcentaje($comision, $iva);

        return [
            'martillo' => (float) ($martilloC / 100),
            'iva_martillo' => (float) ($ivaMartillo / 100),
            'comision_porcentaje' => $pct,
            'comision' => (float) ($comision / 100),
            'iva_comision' => (float) ($ivaComision / 100),
            'total' => (float) (($martilloC + $ivaMartillo + $comision + $ivaComision) / 100),
        ];
    }

    /** Porcentaje efectivo: del lote, si no de su subasta, si no el de configuración. */
    public function comisionPorcentaje($lote): float
    {
        $valor = $this->leer($lote, 'comision_porcentaje');
        if ($valor === null) {
            $valor = $this->leer($this->leer($lote, 'subasta'), 'comision_porcentaje');
        }

        return (float) ($valor ?? $this->cfg('comision_porcentaje'));
    }

    private function leer($origen, string $campo)
    {
        if (is_array($origen)) {
            $v = $origen[$campo] ?? null;
        } elseif (is_object($origen)) {
            $v = $origen->{$campo} ?? null;
        } else {
            return null;
        }

        return ($v === null || $v === '') ? null : $v;
    }

    private function centavos(float $monto): int
    {
        return (int) round($monto * 100);
    }

    private function porcentaje(int $centavos, float $pct): int
    {
        return (int) round($centavos * $pct / 100, 0, PHP_ROUND_HALF_UP);
    }
}
