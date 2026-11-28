<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlMethodology;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * #2203 — resumen ejecutivo y matriz componentes × dimensiones.
 *
 * Una sola fuente de filas y un solo filtro: cada cifra del resumen es `count(filtrar(filas, f))` y
 * enlaza a la matriz con ese mismo `f`, así la cifra y la lista no pueden divergir. Lo que no se
 * sabe sale null o «sin_informacion», nunca 0. Sin niveles M0–M5 y sin cifra global del sistema.
 */
class TableroControl
{
    private const CACHE_SEGUNDOS = 300;

    private const SIN = CalculadoraMadurez::SIN_INFORMACION;

    /** Clasificaciones que siguen formando parte del producto (o pueden llegar a formar parte). */
    private const VIGENTES = ['candidato', 'confirmado'];

    public const PREPARACION = ['listo', 'no_listo', 'pendiente', self::SIN];

    public const CON_DATO = ['calculado', self::SIN];

    public const RIESGOS = ['cualquiera', 'bloqueantes', 'revalidacion', 'desaparecido', 'critico_sin_auditar'];

    public const CERTIFICACIONES = ['vigente', 'pendiente_revalidacion', 'sin_certificacion'];

    public const ESTADOS_DIMENSION = ['calculado', self::SIN, 'no_aplica', 'sin_criterios'];

    /** Filtros que se resuelven comparando el campo del mismo nombre. */
    private const IGUALES = [
        'tipo', 'clasificacion', 'estado_desarrollo', 'estado_operativo', 'estado_auditoria', 'criticidad',
        'produccion', 'comercializacion', 'certificacion',
    ];

    public function __construct(private EvaluacionComponentes $evaluaciones)
    {
    }

    /** @return array{metodologia: ?array, filas: array<int, array>} */
    public function datos(): array
    {
        return Cache::remember('devctl:tablero:' . $this->huella(), self::CACHE_SEGUNDOS, function () {
            [$metodologia, $componentes, $calculos] = $this->calcular();

            return [
                'metodologia' => $metodologia,
                'filas'       => array_map(fn ($c) => $this->fila($c, $calculos[$c->id] ?? null), $componentes),
            ];
        });
    }

    /**
     * Sin caché, para exportar: las filas filtradas y el cálculo del que salen.
     *
     * @return array{metodologia: ?array, filas: array<int, array>, calculos: array<int, array>}
     */
    public function datosConDetalle(array $filtros): array
    {
        [$metodologia, $componentes, $calculos] = $this->calcular();
        $filas = array_map(fn ($c) => $this->fila($c, $calculos[$c->id] ?? null), $componentes);

        return ['metodologia' => $metodologia, 'filas' => $this->filtrar($filas, $filtros), 'calculos' => $calculos];
    }

    public function filtrar(array $filas, array $f): array
    {
        $q = mb_strtolower(trim((string) ($f['q'] ?? '')));

        return array_values(array_filter($filas, function (array $x) use ($f, $q) {
            if ($q !== '' && ! str_contains(mb_strtolower($x['nombre'] . ' ' . $x['clave']), $q)) {
                return false;
            }
            if (($f['ambito'] ?? null) === 'vigentes' && ! in_array($x['clasificacion'], self::VIGENTES, true)) {
                return false;
            }
            foreach (self::IGUALES as $campo) {
                if (! empty($f[$campo]) && $x[$campo] !== $f[$campo]) {
                    return false;
                }
            }
            foreach (['madurez', 'avance'] as $campo) {
                if (! empty($f[$campo]) && ($x[$campo] === null) !== ($f[$campo] === self::SIN)) {
                    return false;
                }
            }
            if (! empty($f['riesgo'])) {
                $propios = $x['riesgos'];
                if ($f['riesgo'] === 'cualquiera' ? $propios === [] : ! in_array($f['riesgo'], $propios, true)) {
                    return false;
                }
            }
            if (! empty($f['dimension'])) {
                $celda = $x['dimensiones'][$f['dimension']] ?? null;
                if ($celda === null) {
                    return false;
                }
                if (! empty($f['dimension_estado']) && $celda['estado'] !== $f['dimension_estado']) {
                    return false;
                }
            }

            return true;
        }));
    }

    public function resumen(): array
    {
        ['metodologia' => $metodologia, 'filas' => $filas] = $this->datos();
        $candidatos = count($this->filtrar($filas, ['clasificacion' => 'candidato']));
        $vigentes = ['ambito' => 'vigentes'];
        $indicador = fn (string $clave, string $texto, array $filtro) => [
            'clave' => $clave, 'texto' => $texto, 'filtro' => $filtro ?: (object) [],
            'total' => count($this->filtrar($filas, $filtro)),
        ];
        $porValor = fn (string $campo, array $valores, array $base) => array_map(
            fn ($v) => $indicador("{$campo}.{$v}", $v, $base + [$campo => $v]),
            $valores
        );

        $grupos = [
            'inventario' => [$indicador('total', 'Componentes en el inventario', []), $indicador('vigentes', 'Candidatos y confirmados', $vigentes)],
            'clasificacion' => $porValor('clasificacion', DevctlComponent::CLASIFICACIONES, []),
            'estado_desarrollo' => $porValor('estado_desarrollo', DevctlComponent::ESTADOS_DESARROLLO, $vigentes),
            'estado_operativo' => $porValor('estado_operativo', DevctlComponent::ESTADOS_OPERATIVOS, $vigentes),
            'estado_auditoria' => $porValor('estado_auditoria', DevctlComponent::ESTADOS_AUDITORIA, $vigentes),
            'cobertura' => [
                $indicador('madurez.calculado', 'Con alguna evaluación', $vigentes + ['madurez' => 'calculado']),
                $indicador('madurez.sin', 'Sin información de madurez', $vigentes + ['madurez' => self::SIN]),
                $indicador('avance.calculado', 'Con avance funcional declarado', $vigentes + ['avance' => 'calculado']),
                $indicador('avance.sin', 'Sin información de avance', $vigentes + ['avance' => self::SIN]),
                $indicador('certificacion.vigente', 'Con certificación vigente', $vigentes + ['certificacion' => 'vigente']),
            ],
            'riesgos' => [
                $indicador('riesgo.cualquiera', 'Componentes con algún riesgo', $vigentes + ['riesgo' => 'cualquiera']),
                $indicador('riesgo.bloqueantes', 'Con criterios bloqueantes incumplidos', $vigentes + ['riesgo' => 'bloqueantes']),
                $indicador('riesgo.revalidacion', 'Pendientes de revalidación', $vigentes + ['riesgo' => 'revalidacion']),
                $indicador('riesgo.desaparecido', 'Ya no están en las fuentes', $vigentes + ['riesgo' => 'desaparecido']),
                $indicador('riesgo.critico', 'Criticidad alta o crítica sin auditar', $vigentes + ['riesgo' => 'critico_sin_auditar']),
            ],
            'produccion' => $porValor('produccion', self::PREPARACION, $vigentes),
            'comercializacion' => $porValor('comercializacion', self::PREPARACION, $vigentes),
            'avance_madurez' => [
                $indicador('am.ambos', 'Con avance y madurez', $vigentes + ['avance' => 'calculado', 'madurez' => 'calculado']),
                $indicador('am.solo_avance', 'Con avance, sin madurez', $vigentes + ['avance' => 'calculado', 'madurez' => self::SIN]),
                $indicador('am.solo_madurez', 'Con madurez, sin avance', $vigentes + ['avance' => self::SIN, 'madurez' => 'calculado']),
                $indicador('am.ninguno', 'Sin ninguno de los dos', $vigentes + ['avance' => self::SIN, 'madurez' => self::SIN]),
            ],
        ];

        $puntos = array_map(
            fn ($x) => ['id' => $x['id'], 'nombre' => $x['nombre'], 'avance' => $x['avance'], 'madurez' => $x['madurez']],
            $this->filtrar($filas, $vigentes + ['avance' => 'calculado', 'madurez' => 'calculado'])
        );

        // Decisión 2A de #2198: sin cifra agregada mientras queden candidatos por resolver.
        $areas = array_map(function (array $d) use ($filas, $candidatos, $indicador) {
            $base = ['ambito' => 'vigentes', 'dimension' => $d['clave']];
            $conDato = $this->filtrar($filas, ['clasificacion' => 'confirmado', 'dimension' => $d['clave'], 'dimension_estado' => 'calculado']);
            $valores = array_map(fn ($x) => $x['dimensiones'][$d['clave']]['porcentaje'], $conDato);
            $estados = [];
            foreach (['calculado' => 'Con información', self::SIN => 'Sin información', 'no_aplica' => 'No aplica', 'sin_criterios' => 'Sin criterios'] as $estado => $texto) {
                $estados[$estado] = $indicador("area.{$d['clave']}.{$estado}", $texto, $base + ['dimension_estado' => $estado]);
            }

            return $d + [
                'estados'  => $estados,
                'promedio' => $candidatos === 0 && $valores !== [] ? round(array_sum($valores) / count($valores), 2) : null,
                'promedio_sobre' => $candidatos === 0 ? count($valores) : null,
            ];
        }, $metodologia['dimensiones'] ?? []);

        return [
            'metodologia'           => $metodologia ? ['version' => $metodologia['version'], 'nombre' => $metodologia['nombre']] : null,
            'inventario_vacio'      => $filas === [],
            'candidatos_pendientes' => $candidatos,
            'grupos'                => $grupos,
            'areas'                 => $areas,
            'puntos'                => $puntos,
        ];
    }

    /** Criterios y evidencias de una celda; null si la dimensión no existe en la metodología activa. */
    public function celda(DevctlComponent $componente, string $dimension): ?array
    {
        $calculo = $this->evaluaciones->calcular($componente);
        $d = collect($calculo['madurez']['dimensiones'] ?? [])->firstWhere('clave', $dimension);
        if (! $d) {
            return null;
        }
        $criterios = array_values(array_filter($calculo['detalle'], fn ($c) => $c['dimension'] === $dimension));
        $ids = array_values(array_filter(array_column($criterios, 'evaluacion_id')));
        $evidencias = $ids === [] ? collect() : DB::table('devctl_assessment_evidences')
            ->whereIn('assessment_id', $ids)->get()->groupBy('assessment_id');
        $registros = $componente->evidencias()
            ->whereIn('id', $evidencias->flatten(1)->pluck('evidence_id')->all())->get()->keyBy('id');
        $version = $componente->version_actual;

        return [
            'dimension' => ['clave' => $d['clave'], 'nombre' => $d['nombre'], 'estado' => $d['estado'], 'porcentaje' => $d['porcentaje']],
            'criterios' => array_map(fn ($c) => [
                'clave'         => $c['clave'],
                'nombre'        => $c['nombre'],
                'bloqueante'    => $c['bloqueante'],
                'resultado'     => $c['resultado'],
                'justificacion' => $c['justificacion'],
                'motivo'        => $c['motivo'],
                'fecha'         => $c['fecha'],
                'evidencias'    => collect($evidencias->get($c['evaluacion_id'], []))
                    ->map(fn ($v) => $registros->get($v->evidence_id))->filter()
                    ->map(fn ($e) => [
                        'id'            => $e->id,
                        'tipo'          => $e->tipo,
                        'fecha'         => $e->fecha->toDateString(),
                        'origen'        => $e->origen,
                        'alcance'       => $e->alcance,
                        'referencia'    => $e->referencia,
                        'version'       => $e->version,
                        'vigente_hasta' => $e->vigente_hasta->toDateString(),
                        'vigencia'      => $e->vigencia($version),
                    ])->values()->all(),
            ], $criterios),
        ];
    }

    private function calcular(): array
    {
        $activa = DevctlMethodology::activa();
        $metodologia = $activa ? [
            'version'     => $activa->version,
            'nombre'      => $activa->nombre,
            'dimensiones' => $activa->dimensiones()->get()->map(fn ($d) => ['clave' => $d->clave, 'nombre' => $d->nombre])->all(),
        ] : null;

        $componentes = DevctlComponent::query()
            ->select([
                'id', 'clave', 'nombre', 'tipo', 'area', 'clasificacion', 'estado_desarrollo', 'estado_operativo',
                'estado_auditoria', 'criticidad', 'version_actual', 'desaparecido_at',
            ])
            ->selectSub($this->certificaciones('vigente'), 'certificaciones_vigentes')
            ->selectSub($this->certificaciones('pendiente_revalidacion'), 'certificaciones_pendientes')
            ->orderBy('nombre')->orderBy('id')->get()->all();

        $lote = [];
        foreach ($componentes as $c) {
            $lote[$c->id] = [$c->tipo, $c->version_actual];
        }

        return [$metodologia, $componentes, $this->evaluaciones->calcularLote($lote)];
    }

    private function certificaciones(string $estado)
    {
        return DB::table('devctl_certifications')->selectRaw('count(*)')
            ->whereColumn('component_id', 'devctl_components.id')->where('estado', $estado);
    }

    private function fila(DevctlComponent $c, ?array $calculo): array
    {
        $certificacion = $c->certificaciones_vigentes > 0 ? 'vigente'
            : ($c->certificaciones_pendientes > 0 ? 'pendiente_revalidacion' : 'sin_certificacion');
        $bloqueantes = count($calculo['bloqueos'] ?? []);
        $desaparecido = $c->desaparecido_at !== null;
        $riesgos = array_keys(array_filter([
            'bloqueantes'         => $bloqueantes > 0,
            'revalidacion'        => $certificacion === 'pendiente_revalidacion',
            'desaparecido'        => $desaparecido,
            'critico_sin_auditar' => in_array($c->criticidad, ['alta', 'critica'], true) && $c->estado_auditoria !== 'auditado',
        ]));

        $dimensiones = [];
        foreach ($calculo['madurez']['dimensiones'] ?? [] as $d) {
            $dimensiones[$d['clave']] = ['estado' => $d['estado'], 'porcentaje' => $d['porcentaje']];
        }

        return [
            'id'                => $c->id,
            'clave'             => $c->clave,
            'nombre'            => $c->nombre,
            'tipo'              => $c->tipo,
            'area'              => $c->area,
            'clasificacion'     => $c->clasificacion,
            'estado_desarrollo' => $c->estado_desarrollo,
            'estado_operativo'  => $c->estado_operativo,
            'estado_auditoria'  => $c->estado_auditoria,
            'criticidad'        => $c->criticidad,
            'version_actual'    => $c->version_actual,
            'desaparecido'      => $desaparecido,
            'certificacion'     => $certificacion,
            'madurez'           => $calculo['madurez']['porcentaje'] ?? null,
            'cobertura'         => $calculo['cobertura']['porcentaje'] ?? null,
            'confianza'         => $calculo['confianza']['porcentaje'] ?? null,
            'avance'            => $calculo['avance_funcional']['porcentaje'] ?? null,
            'produccion'        => $calculo['preparacion_produccion']['estado'] ?? self::SIN,
            'comercializacion'  => $calculo['preparacion_comercial']['estado'] ?? self::SIN,
            'bloqueantes'       => $calculo === null ? null : $bloqueantes,
            'riesgos'           => $riesgos,
            'dimensiones'       => $dimensiones,
        ];
    }

    /** Una consulta: cambia en cuanto cambia cualquier dato de entrada, o el día (vence evidencia). */
    private function huella(): string
    {
        $partes = [];
        foreach ([
            'devctl_components' => ['count(*)', 'max(updated_at)'],
            'devctl_component_history' => ['max(id)'],
            'devctl_assessments' => ['count(*)', 'max(id)'],
            'devctl_evidences' => ['max(id)'],
            'devctl_certifications' => ['count(*)', 'max(id)', 'max(updated_at)'],
            'devctl_features' => ['count(*)', 'max(id)', 'max(updated_at)'],
            'devctl_methodologies' => ['count(*)', 'max(id)', 'max(updated_at)'],
        ] as $tabla => $medidas) {
            foreach ($medidas as $medida) {
                $partes[] = "(select {$medida} from {$tabla})";
            }
        }
        $fila = (array) DB::selectOne('select ' . implode(', ', array_map(
            fn ($sql, $i) => "{$sql} as h{$i}",
            $partes,
            array_keys($partes)
        )));

        return md5(json_encode([$fila, now()->toDateString()]));
    }
}
