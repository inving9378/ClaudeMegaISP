<?php

namespace App\Modules\Addons\Talento\Models;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Recorrido de planta externa (item #1311). El archivo de ruta original queda en el disco privado
 * (`archivo_ruta`); en BD solo la línea simplificada, una muestra para el recorte y los totales.
 * Ver Support\TrazaRecorrido y Services\RecorridoImportService.
 * 26-nov-2026: `ruta_trazada` es la ruta que el jefe dibuja en la carpeta para que su gente la siga, con lo que
 * mide en `ruta_trazada_m`; la grabada es `geometria`. Desde el 4-dic-2026 las rutas dibujadas viven en
 * `talento_carpeta_rutas` (varias por carpeta, ver rutas()); esas columnas quedan como estaban y ya no se usan.
 */
class TalentoRecorrido extends BaseModel
{
    use SoftDeletes;

    protected $table = 'talento_recorridos';

    public const MODOS   = ['a_pie' => 'A pie', 'vehiculo' => 'En vehículo'];
    public const ESTADOS = ['borrador' => 'Borrador', 'enviado' => 'Enviado', 'evaluado' => 'Evaluado'];

    protected $fillable = [
        'colaborador_id', 'tarea_id', 'titulo', 'iniciado_por', 'modo', 'fuente', 'estado',
        'iniciado_at', 'terminado_at', 'recorte_desde', 'recorte_hasta', 'puntos_total', 'puntos',
        'distancia_m', 'geometria', 'muestra', 'bbox', 'paradas', 'ruta_trazada', 'ruta_trazada_m', 'ruta_tarea_id', 'grabacion', 'archivo_ruta', 'archivo_nombre',
        'archivo_bytes', 'archivo_sha256', 'enviado_at', 'enviado_por', 'evaluado_at', 'evaluado_por',
        'archivada_at', 'archivada_por', 'completada_at', 'completada_por', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'colaborador_id' => 'integer',
        'tarea_id'       => 'integer',
        'recorte_desde'  => 'integer',
        'recorte_hasta'  => 'integer',
        'puntos_total'   => 'integer',
        'puntos'         => 'integer',
        'distancia_m'    => 'integer',
        'archivo_bytes'  => 'integer',
        'geometria'      => 'array',
        'muestra'        => 'array',
        'bbox'           => 'array',
        'paradas'        => 'array',
        'ruta_trazada'   => 'array',
        'ruta_trazada_m' => 'integer',
        'iniciado_at'    => 'datetime',
        'terminado_at'   => 'datetime',
        'enviado_at'     => 'datetime',
        'archivada_at'   => 'datetime',
        'completada_at'  => 'datetime',
        'evaluado_at'    => 'datetime',
    ];

    protected $hidden = ['archivo_ruta'];

    public function colaborador()
    {
        return $this->belongsTo(TalentoColaborador::class, 'colaborador_id');
    }

    public function hallazgos()
    {
        return $this->hasMany(TalentoHallazgo::class, 'recorrido_id')->orderBy('orden')->orderBy('id');
    }

    /** 4-dic-2026: las rutas dibujadas de la carpeta (varias, cada una con su orden), en su orden. */
    public function rutas()
    {
        return $this->hasMany(TalentoCarpetaRuta::class, 'recorrido_id')->orderBy('numero')->orderBy('id');
    }

    public function enviadoPor()
    {
        return $this->belongsTo(User::class, 'enviado_por');
    }

    public function esBorrador(): bool
    {
        return $this->estado === 'borrador';
    }
}
