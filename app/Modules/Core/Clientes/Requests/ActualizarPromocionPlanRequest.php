<?php

namespace App\Modules\Core\Clientes\Requests;

use App\Models\ClientPlanPromotion;

/**
 * Edición de promoción de plan (update): mismas reglas, pero la fecha de fin
 * no puede ser anterior al inicio real de esa promoción (su created_at).
 */
class ActualizarPromocionPlanRequest extends GuardarPromocionPlanRequest
{
    public function rules(): array
    {
        $reglas = parent::rules();
        unset($reglas['client_id']);

        $inicio = ClientPlanPromotion::find($this->route('id'))?->created_at;
        $reglas['end_at'] = ['required', 'date', 'after_or_equal:' . ($inicio ? $inicio->format('Y-m-d') : 'today')];

        return $reglas;
    }

    public function messages(): array
    {
        return [
            'end_at.after_or_equal' => 'La fecha de fin no puede ser anterior al inicio de la promoción.',
        ];
    }
}
