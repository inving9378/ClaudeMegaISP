<?php

namespace App\Http\Requests\module\network;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\Network;
use App\Rules\SubredSinSolape;

class NetworkUpdateRequest extends FormRequest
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
        $id = (int) $this->route('id');
        $bm = $request->input('bm', Network::find($id)?->bm);
        return [
            'title' => 'required',
            'network' => ['ipv4', new SubredSinSolape($bm, $id)],
            'type_of_use' => 'required',
            'router_id' => 'required',
        ];
    }
}
