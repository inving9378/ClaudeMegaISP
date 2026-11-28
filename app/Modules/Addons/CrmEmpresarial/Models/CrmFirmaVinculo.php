<?php

namespace App\Modules\Addons\CrmEmpresarial\Models;

use App\Modules\Addons\FirmaElectronica\Models\FirmaSolicitud;
use Illuminate\Database\Eloquent\Model;

/** Documento del expediente ↔ solicitud de firma (item #566). */
class CrmFirmaVinculo extends Model
{
    protected $table = 'crm_firma_vinculos';
    protected $guarded = ['id'];
    protected $casts = ['aplicado_at' => 'datetime'];

    public function solicitud() { return $this->belongsTo(FirmaSolicitud::class, 'solicitud_id'); }
}
