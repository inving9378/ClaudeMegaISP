<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlEvidence;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** #2202 — alta de evidencias. Todo texto pasa por el filtro de secretos y datos personales. */
class EvidenciaComponentes
{
    private const PERMISO = 'roadmap.control.evaluar';

    public function __construct(private FiltroTextoSensible $filtro)
    {
    }

    public function registrar(DevctlComponent $componente, array $datos, User $persona): DevctlEvidence
    {
        if (! $persona->can(self::PERMISO)) {
            throw ValidationException::withMessages(['tipo' => 'No tiene permiso para registrar evidencias.']);
        }
        $datos = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $datos);
        $d = Validator::make($datos, [
            'tipo'          => ['required', Rule::in(DevctlEvidence::TIPOS)],
            'fecha'         => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'origen'        => ['required', 'string', 'max:190'],
            'alcance'       => ['required', 'string', 'max:2000'],
            'referencia'    => ['nullable', 'string', 'max:500'],
            'version'       => ['required', 'string', 'max:60'],
            'commit'        => ['nullable', 'string', 'regex:/^[0-9a-f]{7,40}$/i'],
            'vigente_hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:fecha'],
        ])->validate();

        $this->filtro->exigirLimpio([
            'origen' => $d['origen'], 'alcance' => $d['alcance'],
            'referencia' => $d['referencia'] ?? null, 'version' => $d['version'],
        ]);

        return DevctlEvidence::create($d + [
            'component_id' => $componente->id, 'registrada_por_id' => $persona->id,
        ]);
    }
}
