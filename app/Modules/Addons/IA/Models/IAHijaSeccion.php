<?php

namespace App\Modules\Addons\IA\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Qué hija atiende una sección (clave de config('ia_modulos')). Una sección, una hija. */
class IAHijaSeccion extends Model
{
    protected $table = 'ia_hija_secciones';

    protected $fillable = ['clave', 'ia_hija_id', 'updated_by'];

    public function hija(): BelongsTo
    {
        return $this->belongsTo(IAHija::class, 'ia_hija_id');
    }
}
