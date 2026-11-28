<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

/**
 * #2203 — contenido de la exportación. Lista blanca de columnas: sin justificaciones, evidencias,
 * rutas, responsables ni otro texto libre. Lo único escrito por alguien que sale (nombre y área) pasa
 * por el filtro de datos sensibles y se neutraliza como fórmula.
 */
class ExportacionTablero
{
    private const SIN = 'sin información';

    private const COLUMNAS = [
        'clave' => 'Id', 'nombre' => 'Componente', 'tipo' => 'Tipo', 'area' => 'Área', 'clasificacion' => 'Clasificación',
        'estado_desarrollo' => 'Desarrollo', 'estado_operativo' => 'Operación', 'estado_auditoria' => 'Auditoría',
        'criticidad' => 'Criticidad', 'certificacion' => 'Certificación', 'avance' => 'Avance funcional %',
        'madurez' => 'Madurez %', 'cobertura' => 'Cobertura %', 'confianza' => 'Confianza %',
        'produccion' => 'Producción', 'comercializacion' => 'Comercialización', 'bloqueantes' => 'Bloqueantes incumplidos',
    ];

    public function __construct(private FiltroTextoSensible $filtro)
    {
    }

    /** Matriz: una fila por componente y una columna por dimensión. El 0 es 0; lo desconocido se dice. */
    public function matriz(array $datos): array
    {
        $dimensiones = $datos['metodologia']['dimensiones'] ?? [];
        $filas = [array_merge(array_values(self::COLUMNAS), array_map(fn ($d) => $d['nombre'] . ' %', $dimensiones))];

        foreach ($datos['filas'] as $x) {
            $fila = array_map(fn ($campo) => $this->celda($x[$campo]), array_keys(self::COLUMNAS));
            foreach ($dimensiones as $d) {
                $c = $x['dimensiones'][$d['clave']] ?? null;
                $fila[] = match ($c['estado'] ?? null) {
                    'calculado' => $c['porcentaje'],
                    'no_aplica' => 'no aplica',
                    'sin_criterios' => 'sin criterios',
                    default => self::SIN,
                };
            }
            $filas[] = $fila;
        }

        return $filas;
    }

    public function criterios(array $datos): array
    {
        $nombres = array_column($datos['metodologia']['dimensiones'] ?? [], 'nombre', 'clave');
        $filas = [['Id', 'Dimensión', 'Criterio', 'Nombre del criterio', 'Resultado', 'Evidencia', 'Bloqueante']];

        foreach ($datos['filas'] as $x) {
            foreach ($datos['calculos'][$x['id']]['detalle'] ?? [] as $c) {
                $filas[] = [
                    $this->celda($x['clave']), $this->celda($nombres[$c['dimension']] ?? $c['dimension']),
                    $this->celda($c['clave']), $this->celda($c['nombre']), $this->celda($c['resultado']),
                    $c['calificado'] ? $this->celda($c['evidencia']) : '—', $c['bloqueante'] ? 'sí' : 'no',
                ];
            }
        }

        return $filas;
    }

    private function celda(mixed $valor): mixed
    {
        if ($valor === null || $valor === '' || $valor === CalculadoraMadurez::SIN_INFORMACION) {
            return self::SIN;
        }
        if (! is_string($valor)) {
            return $valor;
        }
        if ($this->filtro->detectar($valor) !== null) {
            return '[omitido: parece un dato sensible]';
        }

        // Una hoja de cálculo ejecuta como fórmula lo que empieza así.
        return preg_match('/^[=+\-@\t\r]/', $valor) ? "'" . $valor : $valor;
    }
}
