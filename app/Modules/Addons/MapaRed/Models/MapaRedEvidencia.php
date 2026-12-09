<?php

namespace App\Modules\Addons\MapaRed\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Item #2360 — foto de evidencia de una caja de empalme, caja de servicio o site. */
class MapaRedEvidencia extends Model
{
    use SoftDeletes;

    protected $table = 'mapared_evidencias';

    public const TIPOS_OBJETO = ['caja_empalme', 'caja_servicio', 'site'];
    public const TIPOS_EVIDENCIA = ['antes', 'despues', 'incidencia'];

    protected $fillable = [
        'tipo_objeto', 'objeto_id', 'path', 'thumb_path', 'tipo_evidencia', 'nota',
        'tamano', 'mime', 'subido_por',
    ];

    protected $hidden = ['path', 'thumb_path'];

    public function autor()
    {
        return $this->belongsTo(User::class, 'subido_por');
    }
}
