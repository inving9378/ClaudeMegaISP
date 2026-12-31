<?php

namespace App\Modules\Core\Clientes\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Alta masiva de promoción de plan (bulkStore). El permiso lo da la ruta.
 * Valida la lista de clientes, los perfiles y la fecha de fin; responde 422 si falla.
 */
class GuardarPromocionMasivaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'clients' => ['required', 'array', 'min:1'],
            'clients.*.id' => ['required', 'integer', 'distinct'],
            'current_upload_profile' => ['required', 'string', 'max:100'],
            'current_download_profile' => ['required', 'string', 'max:100'],
            'end_at' => ['required', 'date', 'after_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'clients.required' => 'No se permite la operación solicitada. No existen clientes',
            'clients.min' => 'No se permite la operación solicitada. No existen clientes',
            'end_at.after_or_equal' => 'La fecha de fin no puede ser anterior al inicio de la promoción (hoy).',
        ];
    }
}
