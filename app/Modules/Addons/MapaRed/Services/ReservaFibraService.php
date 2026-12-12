<?php

namespace App\Modules\Addons\MapaRed\Services;

use InvalidArgumentException;

/**
 * Raquetas (reserva de fibra enrollada) — regla de distancias (#2786, F1b de #2784).
 *
 * Servicio PURO, sin BD: recibe el largo geométrico del cable y la lista de raquetas
 * (cada una con `posicion` en m desde el inicio y `largo` en m) y calcula distancias.
 *  - distancia(X) = X + suma de largos de raquetas con posicion < X (misma posición suma).
 *  - total        = geometría + todas las raquetas.
 *  - inversa(X)   = total − distancia(X).
 */
class ReservaFibraService
{
    /** @param array<int, array{posicion:float|int, largo:float|int}> $raquetas */
    public function validar(float $largoGeometrico, array $raquetas): void
    {
        foreach ($raquetas as $r) {
            $pos = (float) ($r['posicion'] ?? -1);
            $largo = (float) ($r['largo'] ?? 0);
            if ($pos < 0 || $pos > $largoGeometrico) {
                throw new InvalidArgumentException("La posición de la raqueta debe estar entre 0 y {$largoGeometrico} m.");
            }
            if ($largo <= 0) {
                throw new InvalidArgumentException('El largo de la raqueta debe ser mayor a 0.');
            }
        }
    }

    public function sumaReserva(array $raquetas): float
    {
        return (float) array_sum(array_map(fn ($r) => (float) $r['largo'], $raquetas));
    }

    public function total(float $largoGeometrico, array $raquetas): float
    {
        $this->validar($largoGeometrico, $raquetas);
        return $largoGeometrico + $this->sumaReserva($raquetas);
    }

    /** Distancia real de cable desde el inicio hasta el punto geométrico X. */
    public function distancia(float $x, float $largoGeometrico, array $raquetas): float
    {
        $this->validar($largoGeometrico, $raquetas);
        if ($x < 0 || $x > $largoGeometrico) {
            throw new InvalidArgumentException('El punto debe estar entre 0 y el largo geométrico.');
        }
        $antes = 0.0;
        foreach ($raquetas as $r) {
            if ((float) $r['posicion'] < $x) {
                $antes += (float) $r['largo'];
            }
        }
        return $x + $antes;
    }

    /** Distancia real medida desde el otro extremo (vuelta). */
    public function distanciaInversa(float $x, float $largoGeometrico, array $raquetas): float
    {
        return $this->total($largoGeometrico, $raquetas) - $this->distancia($x, $largoGeometrico, $raquetas);
    }
}
