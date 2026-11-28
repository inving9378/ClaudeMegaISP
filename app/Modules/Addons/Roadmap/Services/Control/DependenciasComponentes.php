<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlComponentHistory;
use App\Modules\Addons\Roadmap\Models\DevctlDependency;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2205 — dependencias entre componentes: lectura con su análisis, altas y revisiones de una persona
 * y sugerencias del análisis estático. Nada se borra: descartar es un estado.
 */
class DependenciasComponentes
{
    /** Componentes que ya no se evalúan: el análisis estático no los mira. */
    private const FUERA = ['excluido', 'obsoleto', 'reemplazado'];

    private const REVISABLES = ['exigencia', 'estado', 'situacion', 'confianza', 'evidencia'];

    public function __construct(private AnalisisDependencias $analisis, private DetectorDependencias $detector)
    {
    }

    /** Todas las dependencias, los componentes que aparecen en ellas y el análisis. Consultas fijas. */
    public function panorama(bool $incluirPorConfirmar = false): array
    {
        $dependencias = DevctlDependency::query()->orderBy('component_id')->orderBy('depende_de_id')->orderBy('id')->get([
            'id', 'component_id', 'depende_de_id', 'tipo', 'exigencia', 'estado', 'situacion', 'confianza',
            'origen', 'evidencia', 'revisado_at',
        ]);
        $ids = $dependencias->pluck('component_id')->merge($dependencias->pluck('depende_de_id'))->unique()->values();
        $componentes = $ids->isEmpty() ? collect() : DevctlComponent::query()->whereIn('id', $ids)
            ->orderBy('nombre')->orderBy('id')->get(['id', 'clave', 'nombre', 'tipo', 'clasificacion']);

        $conteos = array_fill_keys(DevctlDependency::ESTADOS, 0);
        foreach ($dependencias as $d) {
            $conteos[$d->estado]++;
        }

        return [
            'componentes'  => $componentes->map->only(['id', 'clave', 'nombre', 'tipo', 'clasificacion'])->values()->all(),
            'dependencias' => $dependencias->map(fn (DevctlDependency $d) => [
                'id'            => $d->id,
                'component_id'  => $d->component_id,
                'depende_de_id' => $d->depende_de_id,
                'tipo'          => $d->tipo,
                'exigencia'     => $d->exigencia,
                'estado'        => $d->estado,
                'situacion'     => $d->situacion,
                'confianza'     => $d->confianza,
                'origen'        => $d->origen,
                'evidencia'     => $d->evidencia,
                'revisado'      => $d->revisado_at !== null,
            ])->all(),
            'conteos'      => $conteos,
            'analisis'     => $this->analisis->analizar($dependencias->map(fn ($d) => [
                'de' => (int) $d->component_id, 'a' => (int) $d->depende_de_id,
                'exigencia' => $d->exigencia, 'estado' => $d->estado, 'situacion' => $d->situacion,
            ])->all(), $incluirPorConfirmar),
        ];
    }

    /** Alta hecha por una persona. */
    public function registrar(array $datos, int $userId): DevctlDependency
    {
        if ((int) $datos['component_id'] === (int) $datos['depende_de_id']) {
            throw ValidationException::withMessages(['depende_de_id' => 'Un componente no puede depender de sí mismo.']);
        }

        return DB::transaction(function () use ($datos, $userId) {
            // El candado del componente serializa dos altas simultáneas de la misma dependencia.
            DevctlComponent::query()->lockForUpdate()->findOrFail($datos['component_id']);
            $existe = DevctlDependency::query()->where('component_id', $datos['component_id'])
                ->where('depende_de_id', $datos['depende_de_id'])->where('tipo', $datos['tipo'])->exists();
            if ($existe) {
                throw ValidationException::withMessages([
                    'tipo' => 'Esa dependencia ya está registrada: revísala en la lista (también si está descartada).',
                ]);
            }

            $d = DevctlDependency::create($datos + [
                'origen' => 'persona', 'revisado_por_id' => $userId, 'revisado_at' => now(),
            ]);
            $this->historial($d, ['alta' => [null, $d->estado]], null, $userId);

            return $d;
        });
    }

    /**
     * Revisión de una persona sobre una dependencia (también las sugeridas).
     *
     * @return bool false = no cambiaba nada, no se escribió
     */
    public function revisar(DevctlDependency $dependencia, array $datos, string $motivo, int $userId): bool
    {
        return DB::transaction(function () use ($dependencia, $datos, $motivo, $userId) {
            $d = DevctlDependency::query()->lockForUpdate()->findOrFail($dependencia->id);
            $cambios = [];
            foreach (self::REVISABLES as $campo) {
                if (array_key_exists($campo, $datos) && $datos[$campo] !== $d->{$campo}) {
                    $cambios[$campo] = [$d->{$campo}, $datos[$campo]];
                    $d->{$campo} = $datos[$campo];
                }
            }
            if ($cambios === []) {
                return false;
            }
            $d->revisado_por_id = $userId;
            $d->revisado_at = now();
            $d->save();
            $this->historial($d, $cambios, $motivo, $userId);

            return true;
        });
    }

    /**
     * Lo que sugiere el análisis estático y todavía no está. No escribe.
     *
     * @return array{nuevas: array, actualizadas: array, halladas: int}
     */
    public function planearSugerencias(): array
    {
        $rutas = [];
        $componentes = DevctlComponent::query()->whereNull('desaparecido_at')
            ->whereNotIn('clasificacion', self::FUERA)->orderBy('id')->get(['id', 'ruta', 'datos_descubiertos']);
        foreach ($componentes as $c) {
            $suyas = $c->ruta ? [$c->ruta] : (array) ($c->datos_descubiertos['rutas'] ?? []);
            if ($suyas) {
                $rutas[$c->id] = $suyas;
            }
        }

        $halladas = $this->detector->detectar($rutas);
        $existentes = DevctlDependency::query()
            ->get(['id', 'component_id', 'depende_de_id', 'tipo', 'estado', 'origen', 'evidencia', 'revisado_at'])
            ->keyBy(fn ($d) => "{$d->component_id}|{$d->depende_de_id}|{$d->tipo}");

        $nuevas = $actualizadas = [];
        foreach ($halladas as $h) {
            $d = $existentes->get("{$h['component_id']}|{$h['depende_de_id']}|{$h['tipo']}");
            if (! $d) {
                $nuevas[] = $h;
            } elseif ($d->origen === 'analisis_estatico' && $d->revisado_at === null && $d->evidencia !== $h['evidencia']) {
                $actualizadas[] = ['id' => $d->id, 'evidencia' => $h['evidencia']];
            }
        }

        return ['nuevas' => $nuevas, 'actualizadas' => $actualizadas, 'halladas' => count($halladas)];
    }

    /** Escribe el plan: altas «por confirmar» y evidencia de lo que nadie ha revisado. */
    public function aplicarSugerencias(array $plan): void
    {
        DB::transaction(function () use ($plan) {
            $ahora = now();
            foreach (array_chunk($plan['nuevas'], 500) as $bloque) {
                DB::table('devctl_dependencies')->insertOrIgnore(array_map(
                    fn ($n) => $n + ['created_at' => $ahora, 'updated_at' => $ahora], $bloque
                ));
            }
            foreach ($plan['actualizadas'] as $a) {
                // La condición se repite: pudo revisarla una persona después de armar el plan.
                DB::table('devctl_dependencies')->where('id', $a['id'])->whereNull('revisado_at')
                    ->update(['evidencia' => $a['evidencia'], 'updated_at' => $ahora]);
            }
        });
    }

    private function historial(DevctlDependency $d, array $cambios, ?string $motivo, int $userId): void
    {
        DevctlComponentHistory::create([
            'component_id' => $d->component_id,
            'evento'       => 'dependencia',
            'cambios'      => ['depende_de_id' => $d->depende_de_id, 'tipo_dependencia' => $d->tipo] + $cambios
                + ($motivo !== null ? ['motivo' => $motivo] : []),
            'origen'       => 'persona',
            'user_id'      => $userId,
        ]);
    }
}
