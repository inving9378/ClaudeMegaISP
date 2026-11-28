<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

/**
 * #2206 — cálculo PURO de la prioridad de un componente (sin base ni reloj).
 *
 * Reglas:
 *  - puntaje = suma de los aportes (peso × valor) de los factores CON dato; un factor sin dato aporta 0 y
 *    se declara. `puntaje_maximo` es hasta dónde podría llegar con lo que falta;
 *  - sin ningún factor con dato el puntaje es null («sin información»), nunca 0;
 *  - la prioridad es la más urgente entre la del puntaje y la de cada regla de escalamiento;
 *  - un ajuste humano reemplaza a la del puntaje, nunca queda por debajo de un escalamiento;
 *  - el esfuerzo no participa.
 */
class CalculadoraPrioridad
{
    public const NIVELES = ['P0', 'P1', 'P2', 'P3', 'P4'];

    public const FACTORES = [
        'criticidad_operativa'   => 'Criticidad operativa',
        'impacto_economico'      => 'Impacto económico',
        'seguridad_cumplimiento' => 'Seguridad y cumplimiento',
        'dependencias'           => 'Dependencias que desbloquea',
        'impacto_clientes'       => 'Impacto en clientes',
        'urgencia'               => 'Urgencia',
    ];

    /** Los que una persona puede calificar; «dependencias» sale solo de las dependencias confirmadas. */
    public const DECLARABLES = [
        'criticidad_operativa', 'impacto_economico', 'seguridad_cumplimiento', 'impacto_clientes', 'urgencia',
    ];

    public const ESCALA = ['ninguno' => 0.0, 'bajo' => 0.25, 'medio' => 0.5, 'alto' => 0.75, 'critico' => 1.0];

    private const CRITICIDAD = ['baja' => 'bajo', 'media' => 'medio', 'alta' => 'alto', 'critica' => 'critico'];

    public const ESCALAMIENTOS = [
        'seguridad'        => 'Riesgo de seguridad',
        'perdida_datos'    => 'Riesgo de pérdida de datos',
        'facturacion'      => 'Errores de facturación',
        'afectacion_grave' => 'Afectación grave a la operación o a clientes',
    ];

    public const ESFUERZOS = ['sin_informacion', 'xs', 's', 'm', 'l', 'xl'];

    /**
     * @param array    $config      pesos, umbrales, escalamientos, tope_desbloqueos, version
     * @param ?string  $criticidad  criticidad registrada en el componente
     * @param ?int     $desbloquea  componentes que esperan a este; null = sin dependencias que lo digan
     * @param array    $declarado   factores[clave => {nivel, justificacion}], escalamientos[clave => texto],
     *                              esfuerzo, ajuste_nivel, motivo
     */
    public function calcular(array $config, ?string $criticidad, ?int $desbloquea, array $declarado = []): array
    {
        $factores = [];
        $suma = 0.0;
        $faltante = 0.0;
        $conDato = 0.0;

        foreach (self::FACTORES as $clave => $nombre) {
            $peso = (float) ($config['pesos'][$clave] ?? 0);
            [$valor, $dato, $fuente, $detalle] = $this->factor(
                $clave, $declarado['factores'][$clave] ?? null, $criticidad, $desbloquea, (int) $config['tope_desbloqueos']
            );
            $aporte = $valor === null ? null : round($peso * $valor, 2);
            if ($aporte === null) {
                $faltante += $peso;
            } else {
                $suma += $aporte;
                $conDato += $peso;
            }
            $factores[] = [
                'clave' => $clave, 'nombre' => $nombre, 'peso' => $peso,
                'estado' => $valor === null ? 'sin_dato' : 'con_dato',
                'dato' => $dato, 'valor' => $valor, 'aporte' => $aporte, 'fuente' => $fuente, 'detalle' => $detalle,
            ];
        }

        $puntaje = $conDato > 0 ? round($suma, 2) : null;
        $maximo = $puntaje === null ? null : round($suma + $faltante, 2);
        $porPuntaje = $puntaje === null ? null : $this->nivelDe($puntaje, $config['umbrales']);

        $escalamientos = [];
        foreach (self::ESCALAMIENTOS as $clave => $nombre) {
            if (isset($declarado['escalamientos'][$clave])) {
                $escalamientos[] = [
                    'clave' => $clave, 'nombre' => $nombre,
                    'nivel_minimo' => $config['escalamientos'][$clave],
                    'justificacion' => $declarado['escalamientos'][$clave],
                ];
            }
        }
        $porEscalamiento = $escalamientos ? min(array_column($escalamientos, 'nivel_minimo')) : null;
        $ajuste = $declarado['ajuste_nivel'] ?? null;

        // «P0» < «P1»: la más urgente es la menor.
        $base = $ajuste ?? $porPuntaje;
        if ($porEscalamiento !== null && ($base === null || $porEscalamiento <= $base)) {
            $nivel = $porEscalamiento;
            $origen = 'escalamiento';
        } else {
            $nivel = $base;
            $origen = $base === null ? null : ($ajuste !== null ? 'ajuste' : 'puntaje');
        }

        $resultado = [
            'config_version'     => $config['version'],
            'estado'             => $nivel === null ? 'sin_informacion' : 'calculado',
            'puntaje'            => $puntaje,
            'puntaje_maximo'     => $maximo,
            'peso_con_dato'      => round($conDato, 2),
            'factores'           => $factores,
            'sin_dato'           => array_values(array_column(array_filter($factores, fn ($f) => $f['estado'] === 'sin_dato'), 'clave')),
            'nivel'              => $nivel,
            'origen_nivel'       => $origen,
            'nivel_por_puntaje'  => $porPuntaje,
            'escalamientos'      => $escalamientos,
            'ajuste'             => $ajuste === null ? null : [
                'nivel' => $ajuste, 'motivo' => $declarado['motivo'] ?? null, 'aplicado' => $origen === 'ajuste',
            ],
            // Con los datos que faltan la prioridad por puntaje podría subir.
            'provisional'        => $origen === 'puntaje' && $this->nivelDe($maximo, $config['umbrales']) !== $nivel,
            'esfuerzo'           => $declarado['esfuerzo'] ?? 'sin_informacion',
        ];
        $resultado['explicacion'] = $this->explicar($resultado, $config);

        return $resultado;
    }

    public function nivelDe(float $puntaje, array $umbrales): string
    {
        foreach (['P0', 'P1', 'P2', 'P3'] as $n) {
            if ($puntaje >= $umbrales[$n]) {
                return $n;
            }
        }

        return 'P4';
    }

    /** @return array{0: ?float, 1: ?string, 2: ?string, 3: string} valor, dato, fuente, detalle */
    private function factor(string $clave, ?array $declarado, ?string $criticidad, ?int $desbloquea, int $tope): array
    {
        if ($clave === 'dependencias') {
            if ($desbloquea === null) {
                return [null, null, null, 'No hay dependencias confirmadas con situación conocida que lo digan.'];
            }

            return [
                round(min(1, $desbloquea / max(1, $tope)), 4), (string) $desbloquea, 'dependencias',
                "{$desbloquea} componente(s) esperan a este (valor completo desde {$tope}).",
            ];
        }
        if ($declarado !== null && isset(self::ESCALA[$declarado['nivel'] ?? ''])) {
            return [self::ESCALA[$declarado['nivel']], $declarado['nivel'], 'persona', (string) ($declarado['justificacion'] ?? '')];
        }
        if ($clave === 'criticidad_operativa' && isset(self::CRITICIDAD[$criticidad ?? ''])) {
            $nivel = self::CRITICIDAD[$criticidad];

            return [self::ESCALA[$nivel], $nivel, 'inventario', "Criticidad registrada en el componente: {$criticidad}."];
        }

        return [null, null, null, 'Nadie lo ha calificado.'];
    }

    /** Líneas en llano que reproducen el resultado. */
    private function explicar(array $r, array $config): array
    {
        $lineas = [];
        foreach ($r['factores'] as $f) {
            $lineas[] = $f['estado'] === 'sin_dato'
                ? "{$f['nombre']} (peso {$f['peso']}): sin dato. {$f['detalle']}"
                : "{$f['nombre']}: {$f['peso']} × {$f['valor']} = {$f['aporte']}";
        }
        $lineas[] = $r['puntaje'] === null
            ? 'Puntaje: sin información (ningún factor tiene dato).'
            : "Puntaje: {$r['puntaje']} de 100 con datos de {$r['peso_con_dato']} puntos de peso"
                . ($r['sin_dato'] ? " (podría llegar a {$r['puntaje_maximo']} al completar lo que falta)." : '.');
        if ($r['nivel_por_puntaje'] !== null) {
            $u = $config['umbrales'];
            $lineas[] = "Por puntaje: {$r['nivel_por_puntaje']} (P0 ≥ {$u['P0']}, P1 ≥ {$u['P1']}, P2 ≥ {$u['P2']}, P3 ≥ {$u['P3']}).";
        }
        foreach ($r['escalamientos'] as $e) {
            $lineas[] = "Escalamiento «{$e['nombre']}»: como mínimo {$e['nivel_minimo']}. {$e['justificacion']}";
        }
        if ($r['ajuste'] !== null) {
            $lineas[] = "Ajuste de una persona a {$r['ajuste']['nivel']}: {$r['ajuste']['motivo']}"
                . ($r['ajuste']['aplicado'] ? '' : ' (no se aplica: un escalamiento exige igual o más urgencia).');
        }
        $lineas[] = $r['nivel'] === null
            ? 'Prioridad: sin información.'
            : "Prioridad: {$r['nivel']} (la define: {$r['origen_nivel']})" . ($r['provisional'] ? ', provisional.' : '.');

        return $lineas;
    }
}
