<?php

namespace App\Modules\Addons\MapaRed\Support;

/**
 * #2051 — un hilo se parte en SEGMENTOS en cada caja donde está cortado (`mapared_fibers_cut`); la luz solo sigue
 * dentro del segmento al que entró y sale por el otro extremo. Puro: sin acceso a BD. Detalle en
 * docs/mapared/segmentos-hilo.md.
 *
 *   inicio del trazo                                                         fin del trazo
 *      o────────── segmento 0 ──────────┤├────────── segmento 1 ──────────┤├──── segmento 2 ────o
 *   punta (lado a)            corte A: E1│E2                  corte B: E1│E2          punta (lado b)
 *                                   (b)    (a)                      (b)    (a)
 *
 * · En una caja con corte, la entrada de número menor es el lado hacia el inicio del trazo; la mayor, hacia el fin.
 * · Una caja donde el cable tiene UNA entrada es una punta (o derivación) del cable.
 * · Una caja donde el cable pasa (dos o más entradas) sin corte registrado: no se sabe → sin dato.
 */
class SegmentosHilo
{
    public const SIN_CORTE = 'Unión sin corte registrado: el cable pasa por la caja y el hilo no tiene corte ahí.';
    public const SIN_ENTRADA = 'Entrada desconocida: la unión no indica una entrada de este cable en la caja.';
    public const SIN_ORDEN = 'No se puede saber a qué tramo del hilo pertenece la unión (falta el trazo o la posición de las cajas).';
    public const SIN_CAJA_CORTE = 'La unión está a medio segmento, en una caja sin corte de este hilo.';

    /** @var array<int,int> caja con corte → orden (0..n-1) a lo largo del trazo */
    private array $orden = [];

    /** @var array<int,float|null> posición (metros desde el inicio del trazo) de cada corte, en orden */
    private array $limites = [];

    private bool $ordenable = true;

    /**
     * @param  array<int,int[]>  $entradas  caja → números de entrada del cable en esa caja
     * @param  int[]  $cortes  cajas con corte registrado de ESTE hilo
     * @param  \Closure(int):?float  $posicion  metros desde el inicio del trazo hasta la caja (null = no se sabe)
     */
    public function __construct(private array $entradas, array $cortes, private \Closure $posicion)
    {
        $pos = [];
        foreach (array_unique($cortes) as $caja) {
            if (count($this->entradas[$caja] ?? []) >= 2) { // un corte en una punta no parte nada
                $pos[(int) $caja] = $posicion((int) $caja);
            }
        }
        if (count($pos) > 1 && in_array(null, $pos, true)) {
            $this->ordenable = false;
        }
        asort($pos);
        $i = 0;
        foreach ($pos as $caja => $m) {
            $this->orden[$caja] = $i++;
            $this->limites[] = $m;
        }
    }

    public function cortado(): bool
    {
        return $this->orden !== [];
    }

    /**
     * Segmento y lado en el que queda una unión del hilo hecha en `$caja` por la entrada `$entrada` (0 = sin dato).
     * `lado` identifica el extremo físico: dos uniones del mismo lado no se alcanzan entre sí; null = no se sabe cuál es.
     *
     * @return array{seg:?int, lado:?string, motivo:?string}
     */
    public function extremo(int $caja, int $entrada): array
    {
        $es = $this->entradas[$caja] ?? [];
        if ($entrada > 0 && $es !== [] && ! in_array($entrada, $es, true)) {
            return $this->sinDato(self::SIN_ENTRADA);
        }
        if (isset($this->orden[$caja])) {
            if ($entrada <= 0) {
                return $this->sinDato(self::SIN_ENTRADA);
            }
            if (! $this->ordenable) {
                return $this->sinDato(self::SIN_ORDEN);
            }
            $k = $this->orden[$caja];

            return $entrada === min($es) ? ['seg' => $k, 'lado' => 'b', 'motivo' => null] : ['seg' => $k + 1, 'lado' => 'a', 'motivo' => null];
        }
        if (count($es) >= 2) {
            return $this->sinDato(self::SIN_CORTE);
        }
        if (! $this->cortado()) {
            return ['seg' => 0, 'lado' => $es === [] ? null : 'caja'.$caja, 'motivo' => null];
        }
        if ($es === []) {
            return $this->sinDato(self::SIN_ENTRADA);
        }
        $seg = $this->segmentoDe($caja);
        if ($seg === null) {
            return $this->sinDato(self::SIN_ORDEN);
        }
        if ($seg === 0) {
            return ['seg' => 0, 'lado' => 'a', 'motivo' => null];
        }
        if ($seg === count($this->orden)) {
            return ['seg' => $seg, 'lado' => 'b', 'motivo' => null];
        }

        return $this->sinDato(self::SIN_CAJA_CORTE);
    }

    /** Segmento en cuyo recorrido cae una caja sin corte (null = no se sabe). */
    public function segmentoDe(int $caja): ?int
    {
        $m = ($this->posicion)($caja);
        if ($m === null || ! $this->ordenable || in_array(null, $this->limites, true)) {
            return null;
        }

        return count(array_filter($this->limites, fn ($l) => $l < $m));
    }

    /**
     * Límites del segmento sobre el trazo, en metros: [desde, hasta]; null = la punta del cable (o posición sin dato).
     *
     * @return array{0:?float,1:?float}
     */
    public function limites(int $seg): array
    {
        return [$this->limites[$seg - 1] ?? null, $this->limites[$seg] ?? null];
    }

    private function sinDato(string $motivo): array
    {
        return ['seg' => null, 'lado' => null, 'motivo' => $motivo];
    }
}

