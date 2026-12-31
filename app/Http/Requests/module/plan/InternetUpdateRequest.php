<?php

namespace App\Http\Requests\module\plan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InternetUpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(Request $request)
    {
        return [
            'title' => 'required',
            'service_name' => 'required',
            'price' => 'required',
            'tax_include' => 'required',
            'tax' => 'required',
            'download_speed' => ['required', 'numeric', 'gt:0'],
            'upload_speed' => ['required', 'numeric', 'gt:0', function ($attribute, $value, $fail) use ($request) {
                // #3694: la subida no puede pasar de 10 veces la bajada (error de captura típico).
                $bajada = (float) $request->input('download_speed');
                if ($bajada > 0 && is_numeric($value) && (float) $value > $bajada * 10) {
                    $fail('La velocidad de subida (kbps) no puede ser mayor a 10 veces la de bajada.');
                }
            }],
           // 'guaranteed_speed' => 'required',
            'guaranteed_speed_limit' => 'required',
            'priority' => 'required',
            'aggregation' => 'required',
            'burst' => 'required',
            'planes_internet_disponibles' => 'nullable|integer',
            'types_of_billing' => 'required',
            'prepaid_period' => 'required',
            'transaction_category' => 'nullable',
            'amount_days' => Rule::requiredIf($request->prepaid_period == 'Diario')
        ];
    }
}
