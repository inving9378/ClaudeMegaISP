<?php

namespace App\Modules\Core\Clientes\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Alta de promoción de plan (store). El permiso lo da la ruta (check_route_permission).
 * Valida perfiles requeridos y fecha de fin (hoy o posterior); responde 422 si falla.
 */
class GuardarPromocionPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'current_upload_profile' => ['required', 'string', 'max:100'],
            'current_download_profile' => ['required', 'string', 'max:100'],
            'end_at' => ['required', 'date', 'after_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'end_at.after_or_equal' => 'La fecha de fin no puede ser anterior al inicio de la promoción (hoy).',
        ];
    }
}
