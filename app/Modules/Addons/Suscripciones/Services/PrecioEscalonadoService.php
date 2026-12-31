<?php

namespace App\Modules\Addons\Suscripciones\Services;

use InvalidArgumentException;

/**
 * Precio escalonado por rangos de unidades con unidad adicional.
 *
 * Trabaja sobre «planes» con los campos: desde, hasta, precio, precio_unidad_adicional
 * y activo (opcional, por omisión activo). Acepta modelos Eloquent, objetos o arreglos,
 * así no depende de las clases del módulo. Ningún precio va escrito aquí.
 *
 * Un módulo (ModuloContratable) se pasa como colección/arreglo de planes o con una
 * relación/propiedad `planes`.
 */
class PrecioEscalonadoService
{
    /**
     * Precio total de contratar $unidades de un módulo.
     *
     * @throws InvalidArgumentException si no se puede cotizar (nunca devuelve precio parcial).
     */
    public function precioPara($modulo, int $unidades): float
    {
        if ($unidades < 1) {
            throw new InvalidArgumentException('Las unidades a contratar deben ser al menos 1.');
        }

        $planes = $this->planesActivos($modulo);
        if (empty($planes)) {
            throw new InvalidArgumentException('El módulo no tiene planes activos para cotizar.');
        }

        foreach ($planes as $plan) {
            if ($unidades >= $this->v($plan, 'desde') && $unidades <= $this->v($plan, 'hasta')) {
                return round((float) $this->v($plan, 'precio'), 2);
            }
        }

        $ultimo = end($planes);
        $tope = (int) $this->v($ultimo, 'hasta');

        if ($unidades < (int) $this->v($planes[0], 'desde')) {
            throw new InvalidArgumentException('Las unidades indicadas no entran en ningún rango del plan.');
        }

        if ($unidades <= $tope) {
            throw new InvalidArgumentException('Las unidades indicadas caen en un hueco entre rangos del plan.');
        }

        $adicional = (float) ($this->v($ultimo, 'precio_unidad_adicional') ?? 0);
        if ($adicional <= 0) {
            throw new InvalidArgumentException("No se permite contratar más de {$tope} unidades: el plan no tiene precio por unidad adicional.");
        }

        return round((float) $this->v($ultimo, 'precio') + ($unidades - $tope) * $adicional, 2);
    }

    /**
     * Valida una lista de rangos [['desde'=>, 'hasta'=>], ...]. Devuelve los mensajes de error
     * en español (arreglo vacío = válidos).
     *
     * @return string[]
     */
    public function validarRangos(array $rangos): array
    {
        $errores = [];
        if (empty($rangos)) {
            return ['Debe definir al menos un rango.'];
        }

        $rangos = array_values($rangos);
        usort($rangos, fn ($a, $b) => (int) $this->v($a, 'desde') <=> (int) $this->v($b, 'desde'));

        $previo = null;
        foreach ($rangos as $i => $r) {
            $n = $i + 1;
            $desde = (int) $this->v($r, 'desde');
            $hasta = (int) $this->v($r, 'hasta');

            if ($desde < 1) {
                $errores[] = "El rango {$n} debe empezar en 1 o más.";
            }
            if ($desde > $hasta) {
                $errores[] = "El rango {$n} tiene «desde» ({$desde}) mayor que «hasta» ({$hasta}).";
                $previo = $r;
                continue;
            }
            if ($previo !== null) {
                $hastaPrevio = (int) $this->v($previo, 'hasta');
                if ($desde <= $hastaPrevio) {
                    $errores[] = "El rango {$n} ({$desde} a {$hasta}) se encima con el anterior (hasta {$hastaPrevio}).";
                } elseif ($desde > $hastaPrevio + 1) {
                    $errores[] = "Hay un hueco entre el rango anterior (hasta {$hastaPrevio}) y el rango {$n} (desde {$desde}).";
                }
            }
            $previo = $r;
        }

        return $errores;
    }

    /**
     * Precio por unidad de un plan, solo para mostrar en pantalla (no se usa para cobrar):
     * precio del plan entre el tope del rango, a 2 decimales.
     */
    public function precioPorUnidad($plan): float
    {
        $hasta = max(1, (int) $this->v($plan, 'hasta'));

        return round((float) $this->v($plan, 'precio') / $hasta, 2);
    }

    /** Planes activos ordenados por «desde», como arreglo reindexado. */
    private function planesActivos($modulo): array
    {
        $planes = $modulo;
        if (is_object($modulo) && isset($modulo->planes)) {
            $planes = $modulo->planes;
        } elseif (is_array($modulo) && isset($modulo['planes'])) {
            $planes = $modulo['planes'];
        }
        if (is_object($planes) && method_exists($planes, 'all')) {
            $planes = $planes->all();
        }

        $activos = array_values(array_filter((array) $planes, fn ($p) => (bool) ($this->v($p, 'activo') ?? true)));
        usort($activos, fn ($a, $b) => (int) $this->v($a, 'desde') <=> (int) $this->v($b, 'desde'));

        return $activos;
    }

    private function v($fila, string $campo)
    {
        return is_array($fila) ? ($fila[$campo] ?? null) : ($fila->{$campo} ?? null);
    }
}
