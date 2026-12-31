<?php

namespace App\Modules\Addons\GestionRed\Models;

use Illuminate\Database\Eloquent\Model;

/** Bitácora de las acciones pedidas sobre una ONU: quién, qué, con qué resultado (#2074). */
class OltAccion extends Model
{
    public const PENDIENTE = 'pendiente';
    public const COMPLETADA = 'completada';
    public const FALLIDA = 'fallida';
    /** No se envió: la red está en solo lectura. */
    public const BLOQUEADA = 'bloqueada';

    protected $table = 'olt_acciones';

    protected $fillable = [
        'tipo', 'onu_id', 'olt_id', 'numero_serie', 'parametros', 'estado', 'intentos',
        'mensaje', 'solicitada_por', 'ejecutada_at',
    ];

    protected $hidden = ['parametros'];

    protected $casts = [
        'parametros' => 'encrypted:array',
        'intentos' => 'integer',
        'ejecutada_at' => 'datetime',
    ];
}
