<?php

namespace App\Modules\Addons\CrmEmpresarial\Models;

use Illuminate\Database\Eloquent\Model;

class CrmContratoHistorial extends Model
{
    protected $table = 'crm_contrato_historial';
    public $timestamps = false;
    protected $guarded = ['id'];
}
