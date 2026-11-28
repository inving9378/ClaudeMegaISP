<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

/**
 * #2201 — cálculo puro de Control de desarrollo: recibe arreglos, no lee base de datos ni reloj.
 *
 * Reglas:
 *  - cumple = 1, parcial = 0.5, no cumple = 0; «no evaluado» queda en el denominador con 0;
 *  - «no aplica» sale del denominador solo con justificación; sin ella cuenta como no evaluado;
 *  - una evaluación hecha sobre otro texto del criterio (huella distinta) ya no demuestra nada;
 *  - sin ningún criterio calificado el resultado es «sin información» (valor null), nunca 0;
 *  - un criterio bloqueante incumplido impide el nivel y la preparación aunque el promedio sea alto;
 *  - sin niveles aprobados la salida no trae ningún dato de niveles.
 *
 * Solo puntúan evaluaciones de criterios y funcionalidades declaradas entregadas.
 *
 * Entrada:
 *   metodologia      version, niveles_aprobados, niveles[{nivel,nombre,umbral}],
 *                    dimensiones[{clave,nombre,peso}],
 *                    criterios[{clave,dimension,nombre,peso,tipos,nivel,bloqueante,produccion,
 *                               comercializacion,terminado,huella}]
 *   evaluaciones     [clave => {resultado,justificacion,huella,id?,evaluado_por_id?,fecha?,evidencia?}]
 *                    solo la vigente de cada criterio; evidencia: vigente|historica|sin_evidencia
 *   funcionalidades  [{comprometida,estado}]
 */
class CalculadoraMadurez
{
    public const SIN_INFORMACION = 'sin_informacion';

    private const VALORES = ['cumple' => 1.0, 'parcial' => 0.5, 'no_cumple' => 0.0];

    public function calcular(array $metodologia, string $tipo, array $evaluaciones, array $funcionalidades): array
    {
        $criterios = [];
        foreach ($metodologia['criterios'] as $c) {
            if (empty($c['tipos']) || in_array($tipo, $c['tipos'], true)) {
                $criterios[] = $this->evaluar($c, $evaluaciones[$c['clave']] ?? null);
            }
        }

        $hayInformacion = (bool) array_filter($criterios, fn ($c) => $c['calificado']);
        $madurez = $this->madurez($metodologia['dimensiones'], $criterios, $hayInformacion);
        $bloqueos = array_values(array_filter($criterios, fn ($c) => $c['bloqueante'] && $c['incumplido']));

        $salida = [
            'metodologia_version'    => $metodologia['version'],
            'tipo_componente'        => $tipo,
            'avance_funcional'       => $this->avanceFuncional($funcionalidades),
            'madurez'                => $madurez,
            'cobertura'              => $this->cobertura($criterios, $hayInformacion),
            'confianza'              => $this->confianza($criterios),
            'preparacion_produccion' => $this->preparacion($criterios, 'produccion', $bloqueos),
            'preparacion_comercial'  => $this->preparacion($criterios, 'comercializacion', $bloqueos),
            'definicion_terminado'   => $this->preparacion($criterios, 'terminado', $bloqueos),
            'bloqueos'               => array_column($bloqueos, 'clave'),
            'nivel'                  => $this->nivel($metodologia, $criterios, $bloqueos, $madurez, $hayInformacion),
        ];

        $aprobados = ! empty($metodologia['niveles_aprobados']);
        $salida['detalle'] = array_map(function (array $c) use ($aprobados) {
            if (! $aprobados) {
                unset($c['nivel']);
            }

            return $c;
        }, $criterios);

        return $salida;
    }

    private function evaluar(array $c, ?array $e): array
    {
        $registrado = $e['resultado'] ?? 'no_evaluado';
        $justificacion = trim((string) ($e['justificacion'] ?? ''));
        $resultado = $registrado;
        $motivo = null;

        if ($e !== null && ($e['huella'] ?? null) !== $c['huella']) {
            $resultado = 'no_evaluado';
            $motivo = 'El criterio cambió después de evaluarse: hay que evaluarlo otra vez.';
        } elseif ($registrado === 'no_aplica' && $justificacion === '') {
            $resultado = 'no_evaluado';
            $motivo = '«No aplica» sin justificación: cuenta como no evaluado.';
        }

        $excluido = $resultado === 'no_aplica';
        $calificado = array_key_exists($resultado, self::VALORES);

        return [
            'clave'              => $c['clave'],
            'nombre'             => $c['nombre'],
            'dimension'          => $c['dimension'],
            'peso'               => (float) $c['peso'],
            'bloqueante'         => (bool) ($c['bloqueante'] ?? false),
            'produccion'         => (bool) ($c['produccion'] ?? false),
            'comercializacion'   => (bool) ($c['comercializacion'] ?? false),
            'terminado'          => (bool) ($c['terminado'] ?? false),
            'nivel'              => $c['nivel'] ?? null,
            'resultado'          => $resultado,
            'resultado_guardado' => $e === null ? null : $registrado,
            'excluido'           => $excluido,
            'calificado'         => $calificado,
            'incumplido'         => $calificado && self::VALORES[$resultado] < 1,
            'valor'              => $excluido ? null : (self::VALORES[$resultado] ?? 0.0),
            'motivo'             => $motivo,
            'justificacion'      => $justificacion === '' ? null : $justificacion,
            'evaluacion_id'      => $e['id'] ?? null,
            'evaluado_por_id'    => $e['evaluado_por_id'] ?? null,
            'fecha'              => $e['fecha'] ?? null,
            'evidencia'          => $e['evidencia'] ?? null,
        ];
    }

    /**
     * Madurez = Σ(peso dimensión × fracción de la dimensión) / Σ(peso de las dimensiones que cuentan).
     * Una dimensión sale solo si todos sus criterios son «no aplica» justificado; una sin criterios
     * para el tipo de componente cuenta como no demostrada.
     */
    private function madurez(array $dimensiones, array $criterios, bool $hayInformacion): array
    {
        $filas = [];
        $suma = 0.0;
        $pesos = 0.0;

        foreach ($dimensiones as $d) {
            $propios = array_filter($criterios, fn ($c) => $c['dimension'] === $d['clave']);
            $cuentan = array_filter($propios, fn ($c) => ! $c['excluido']);
            $excluida = $propios !== [] && $cuentan === [];
            $aplicable = array_sum(array_column($cuentan, 'peso'));
            $puntos = array_sum(array_map(fn ($c) => $c['peso'] * $c['valor'], $cuentan));
            $fraccion = $aplicable > 0 ? $puntos / $aplicable : 0.0;
            $informada = (bool) array_filter($cuentan, fn ($c) => $c['calificado']);

            if (! $excluida) {
                $pesos += (float) $d['peso'];
                $suma += (float) $d['peso'] * $fraccion;
            }

            $filas[] = [
                'clave'          => $d['clave'],
                'nombre'         => $d['nombre'],
                'peso'           => (float) $d['peso'],
                'estado'         => $excluida ? 'no_aplica'
                    : ($propios === [] ? 'sin_criterios' : ($informada ? 'calculado' : self::SIN_INFORMACION)),
                'puntos'         => round($puntos, 4),
                'peso_aplicable' => round($aplicable, 4),
                'porcentaje'     => $informada ? $this->porcentaje($puntos, $aplicable) : null,
                'aporte'         => $excluida ? null : round((float) $d['peso'] * $fraccion, 4),
            ];
        }

        $calculable = $hayInformacion && $pesos > 0;

        return [
            'estado'       => $calculable ? 'calculado' : self::SIN_INFORMACION,
            'porcentaje'   => $calculable ? $this->porcentaje($suma, $pesos) : null,
            'suma_aportes' => round($suma, 4),
            'peso_total'   => round($pesos, 4),
            'formula'      => 'Σ(peso de dimensión × puntos ÷ peso aplicable) ÷ Σ(pesos que cuentan) × 100',
            'dimensiones'  => $filas,
        ];
    }

    private function avanceFuncional(array $funcionalidades): array
    {
        $comprometidas = array_filter(
            $funcionalidades,
            fn ($f) => ! empty($f['comprometida']) && $f['estado'] !== 'descartada'
        );
        $porEstado = array_count_values(array_column($comprometidas, 'estado'));
        $total = count($comprometidas);
        $conDato = $total - ($porEstado[self::SIN_INFORMACION] ?? 0);
        $entregadas = $porEstado['entregada'] ?? 0;

        return [
            'estado'        => $conDato > 0 ? 'calculado' : self::SIN_INFORMACION,
            'porcentaje'    => $conDato > 0 ? $this->porcentaje($entregadas, $total) : null,
            'entregadas'    => $entregadas,
            'comprometidas' => $total,
            'por_estado'    => $porEstado,
            'formula'       => 'entregadas ÷ comprometidas no descartadas × 100',
        ];
    }

    private function cobertura(array $criterios, bool $hayInformacion): array
    {
        $cuentan = array_filter($criterios, fn ($c) => ! $c['excluido']);
        $calificados = array_filter($cuentan, fn ($c) => $c['calificado']);
        $total = array_sum(array_column($cuentan, 'peso'));
        $peso = array_sum(array_column($calificados, 'peso'));
        $calculable = $hayInformacion && $total > 0;

        return [
            'estado'              => $calculable ? 'calculado' : self::SIN_INFORMACION,
            'porcentaje'          => $calculable ? $this->porcentaje($peso, $total) : null,
            'criterios_evaluados' => count($calificados),
            'criterios_aplicables' => count($cuentan),
            'criterios_no_aplican' => count($criterios) - count($cuentan),
            'formula'             => 'peso de criterios calificados ÷ peso de criterios aplicables × 100',
        ];
    }

    /** Sin dato de evidencia en las evaluaciones la confianza es desconocida, no cero. */
    private function confianza(array $criterios): array
    {
        $conDato = array_filter($criterios, fn ($c) => $c['calificado'] && $c['evidencia'] !== null);
        $calificados = array_filter($criterios, fn ($c) => $c['calificado']);
        $total = array_sum(array_column($calificados, 'peso'));
        $vigente = array_sum(array_column(array_filter($conDato, fn ($c) => $c['evidencia'] === 'vigente'), 'peso'));
        $calculable = $conDato !== [] && $total > 0;

        return [
            'estado'     => $calculable ? 'calculado' : self::SIN_INFORMACION,
            'porcentaje' => $calculable ? $this->porcentaje($vigente, $total) : null,
            'formula'    => 'peso calificado con evidencia vigente ÷ peso calificado × 100',
        ];
    }

    /**
     * listo = todos sus criterios cumplidos y sin bloqueos; no_listo = hay incumplimiento conocido;
     * pendiente = nada incumplido pero falta demostrar.
     */
    private function preparacion(array $criterios, string $marca, array $bloqueos): array
    {
        $propios = array_filter($criterios, fn ($c) => $c[$marca] && ! $c['excluido']);
        $incumplidos = array_filter($propios, fn ($c) => $c['incumplido']);
        $pendientes = array_filter($propios, fn ($c) => ! $c['calificado']);
        $informada = (bool) array_filter($propios, fn ($c) => $c['calificado']);

        if ($bloqueos !== [] || $incumplidos !== []) {
            $estado = 'no_listo';
        } elseif (! $informada) {
            $estado = self::SIN_INFORMACION;
        } else {
            $estado = $pendientes === [] ? 'listo' : 'pendiente';
        }

        $total = array_sum(array_column($propios, 'peso'));
        $cumplido = array_sum(array_map(fn ($c) => $c['peso'] * $c['valor'], $propios));

        return [
            'estado'      => $estado,
            'porcentaje'  => $informada ? $this->porcentaje($cumplido, $total) : null,
            'incumplidos' => array_values(array_column($incumplidos, 'clave')),
            'pendientes'  => array_values(array_column($pendientes, 'clave')),
            'bloqueos'    => array_column($bloqueos, 'clave'),
        ];
    }

    /**
     * Un nivel se alcanza si él y todos los anteriores tienen cumplidos (o «no aplica» justificado)
     * sus criterios obligatorios, ningún bloqueante incumplido le afecta y la madurez llega al umbral.
     * Un bloqueante sin nivel afecta desde M1.
     */
    private function nivel(array $metodologia, array $criterios, array $bloqueos, array $madurez, bool $hayInformacion): array
    {
        if (empty($metodologia['niveles_aprobados'])) {
            return ['estado' => 'pendiente_aprobacion', 'nivel' => null];
        }
        if (! $hayInformacion) {
            return ['estado' => self::SIN_INFORMACION, 'nivel' => null];
        }

        $niveles = $metodologia['niveles'] ?? [];
        usort($niveles, fn ($a, $b) => strcmp($a['nivel'], $b['nivel']));
        $alcanzado = null;
        $siguiente = null;

        foreach ($niveles as $n) {
            $faltan = array_values(array_column(array_filter(
                $criterios,
                fn ($c) => $c['nivel'] === $n['nivel'] && ! $c['excluido'] && $c['resultado'] !== 'cumple'
            ), 'clave'));
            $bloquean = array_values(array_column(array_filter(
                $bloqueos,
                fn ($c) => strcmp($c['nivel'] ?? 'M1', $n['nivel']) <= 0
            ), 'clave'));
            $umbral = $n['umbral'] ?? null;
            $bajoUmbral = $umbral !== null && ($madurez['porcentaje'] ?? 0) < $umbral;

            if ($faltan !== [] || $bloquean !== [] || $bajoUmbral) {
                $siguiente = [
                    'nivel'           => $n['nivel'],
                    'faltan'          => $faltan,
                    'bloqueos'        => $bloquean,
                    'umbral'          => $umbral,
                    'bajo_umbral'     => $bajoUmbral,
                ];
                break;
            }
            $alcanzado = $n;
        }

        return [
            'estado'    => $alcanzado ? 'calculado' : 'sin_nivel',
            'nivel'     => $alcanzado['nivel'] ?? null,
            'nombre'    => $alcanzado['nombre'] ?? null,
            'siguiente' => $siguiente,
        ];
    }

    private function porcentaje(float $parte, float $total): ?float
    {
        return $total > 0 ? round($parte / $total * 100, 2) : null;
    }
}
