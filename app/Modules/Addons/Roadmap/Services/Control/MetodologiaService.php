<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlMethodology;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * #2201 — versiones de la metodología. Cambiarla es crear una versión nueva: las anteriores y las
 * evaluaciones hechas con ellas no se tocan.
 */
class MetodologiaService
{
    private const PERMISO = 'roadmap.control.configurar';

    /** Crea una versión en borrador a partir de la definición completa. */
    public function crearVersion(array $definicion, ?int $userId): DevctlMethodology
    {
        $d = $this->validar($definicion);

        return DB::transaction(function () use ($d, $userId) {
            $ultima = (int) DevctlMethodology::query()->lockForUpdate()->max('version');
            $m = DevctlMethodology::create([
                'version'       => $ultima + 1,
                'nombre'        => $d['nombre'],
                'notas'         => $d['notas'] ?? null,
                'estado'        => 'borrador',
                'niveles'       => $d['niveles'] ?? null,
                'creada_por_id' => $userId,
            ]);

            $ids = [];
            foreach (array_values($d['dimensiones']) as $orden => $dim) {
                $ids[$dim['clave']] = $m->dimensiones()->create([
                    'clave' => $dim['clave'], 'nombre' => $dim['nombre'], 'peso' => $dim['peso'], 'orden' => $orden,
                ])->id;
            }
            foreach (array_values($d['criterios']) as $orden => $c) {
                $dimension = $c['dimension'];
                unset($c['dimension']);
                $m->criterios()->create($c + ['dimension_id' => $ids[$dimension], 'orden' => $orden]);
            }

            return $m;
        });
    }

    /** La versión activa es una sola. Los niveles se aprueban por versión: la nueva empieza sin aprobar. */
    public function activar(DevctlMethodology $metodologia): DevctlMethodology
    {
        return DB::transaction(function () use ($metodologia) {
            DevctlMethodology::query()->where('estado', 'activa')->where('id', '!=', $metodologia->id)
                ->lockForUpdate()->get()->each->update(['estado' => 'archivada']);
            $metodologia->update(['estado' => 'activa', 'activada_at' => $metodologia->activada_at ?? now()]);

            return $metodologia;
        });
    }

    public function aprobarNiveles(DevctlMethodology $metodologia, User $persona): void
    {
        if (! $persona->can(self::PERMISO)) {
            throw ValidationException::withMessages(['niveles' => 'No tiene permiso para aprobar los niveles.']);
        }
        if (empty($metodologia->niveles)) {
            throw ValidationException::withMessages(['niveles' => 'Esta versión no define niveles.']);
        }
        $metodologia->aprobarNiveles($persona->id);
    }

    private function validar(array $definicion): array
    {
        $d = Validator::make($definicion, [
            'nombre'                              => ['required', 'string', 'max:190'],
            'notas'                               => ['nullable', 'string'],
            'niveles'                             => ['nullable', 'array'],
            'niveles.*.nivel'                     => ['required', 'distinct', Rule::in(DevctlMethodology::NIVELES)],
            'niveles.*.nombre'                    => ['required', 'string', 'max:190'],
            'niveles.*.descripcion'               => ['nullable', 'string'],
            'niveles.*.umbral'                    => ['nullable', 'numeric', 'between:0,100'],
            'dimensiones'                         => ['required', 'array', 'min:1'],
            'dimensiones.*.clave'                 => ['required', 'string', 'max:60', 'distinct'],
            'dimensiones.*.nombre'                => ['required', 'string', 'max:190'],
            'dimensiones.*.peso'                  => ['required', 'numeric', 'gt:0', 'max:100'],
            'criterios'                           => ['required', 'array', 'min:1'],
            'criterios.*.clave'                   => ['required', 'string', 'max:80', 'distinct'],
            'criterios.*.dimension'               => ['required', 'string'],
            'criterios.*.nombre'                  => ['required', 'string', 'max:190'],
            'criterios.*.descripcion'             => ['nullable', 'string'],
            'criterios.*.peso'                    => ['required', 'numeric', 'gt:0', 'max:100'],
            'criterios.*.tipos_componente'        => ['nullable', 'array'],
            'criterios.*.tipos_componente.*'      => [Rule::in(DevctlComponent::TIPOS)],
            'criterios.*.nivel_obligatorio'       => ['nullable', Rule::in(DevctlMethodology::NIVELES)],
            'criterios.*.bloqueante'              => ['boolean'],
            'criterios.*.para_produccion'         => ['boolean'],
            'criterios.*.para_comercializacion'   => ['boolean'],
            'criterios.*.en_definicion_terminado' => ['boolean'],
        ])->validate();

        $suma = array_sum(array_column($d['dimensiones'], 'peso'));
        if (abs($suma - 100) > 0.001) {
            throw ValidationException::withMessages(['dimensiones' => "Los pesos deben sumar 100 (suman {$suma})."]);
        }
        $claves = array_column($d['dimensiones'], 'clave');
        if (array_diff(array_column($d['criterios'], 'dimension'), $claves) !== []) {
            throw ValidationException::withMessages(['criterios' => 'Hay criterios de una dimensión que no existe.']);
        }

        return $d;
    }
}
