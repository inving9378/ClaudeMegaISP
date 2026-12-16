<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Item #1399 — modelo del catálogo de equipos (tipo, alto en U, imágenes y plantilla de puertos). */
class MapaRedEquipoModelo extends Model
{
    protected $table = 'mapared_equipo_modelos';

    public const TIPOS = ['olt', 'odf', 'router', 'switch', 'servidor', 'splitter', 'organizador', 'ups', 'otro'];

    public const CONECTORES = ['sc_apc', 'sc_upc', 'lc_apc', 'lc_upc', 'sc_apc_dual', 'sc_upc_dual', 'lc_apc_dual', 'lc_upc_dual'];

    /** SC/APC y LC/APC verde, SC/UPC y LC/UPC azul (decisión de diseño del mockup). */
    public const COLOR_CONECTOR = [
        'sc_apc' => '#22a447', 'lc_apc' => '#22a447',
        'sc_upc' => '#2563eb', 'lc_upc' => '#2563eb',
        'sc_apc_dual' => '#22a447', 'lc_apc_dual' => '#22a447',
        'sc_upc_dual' => '#2563eb', 'lc_upc_dual' => '#2563eb',
    ];

    protected $fillable = ['marca_id', 'tipo', 'nombre', 'alto_u', 'imagen_frontal', 'imagen_trasera', 'activo'];

    protected $casts = ['activo' => 'boolean', 'alto_u' => 'integer'];

    public function marca(): BelongsTo
    {
        return $this->belongsTo(MapaRedEquipoMarca::class, 'marca_id');
    }

    public function plantillas(): HasMany
    {
        return $this->hasMany(MapaRedEquipoPuertoPlantilla::class, 'modelo_id')->orderBy('vista')->orderBy('fila')->orderBy('id');
    }

    /** Modelos genéricos de partida (sin marcas reales). */
    public static function genericos(): array
    {
        $g = fn (string $grupo, int $n, string $con, float $y = 50, string $vista = 'frente', int $fila = 1) => [
            'grupo' => $grupo, 'cantidad' => $n, 'conector_defecto' => $con,
            'fila' => $fila, 'vista' => $vista, 'pos_x' => 10, 'pos_y' => $y, 'separacion' => 4,
        ];

        return [
            ['tipo' => 'olt', 'nombre' => 'OLT genérica 8 PON', 'alto_u' => 2,
                'puertos' => [$g('PON', 8, 'sc_apc'), $g('UPLINK', 2, 'lc_upc', 80, 'frente', 2)]],
            ['tipo' => 'odf', 'nombre' => 'ODF 24 SC', 'alto_u' => 1, 'puertos' => [$g('SC', 24, 'sc_apc')]],
            ['tipo' => 'switch', 'nombre' => 'Switch 24 puertos', 'alto_u' => 1,
                'puertos' => [$g('ETH', 24, 'lc_upc'), $g('SFP', 4, 'lc_upc', 80, 'frente', 2)]],
            ['tipo' => 'router', 'nombre' => 'Router genérico', 'alto_u' => 1,
                'puertos' => [$g('ETH', 8, 'lc_upc'), $g('SFP', 2, 'lc_upc', 80, 'frente', 2)]],
            ['tipo' => 'servidor', 'nombre' => 'Servidor genérico 1U', 'alto_u' => 1, 'puertos' => [$g('ETH', 2, 'lc_upc')]],
            ['tipo' => 'splitter', 'nombre' => 'Splitter 1x8 en bandeja', 'alto_u' => 1,
                'puertos' => [$g('IN', 1, 'sc_apc'), $g('OUT', 8, 'sc_apc', 80, 'frente', 2)]],
            ['tipo' => 'organizador', 'nombre' => 'Organizador horizontal', 'alto_u' => 1, 'puertos' => []],
            ['tipo' => 'ups', 'nombre' => 'UPS genérica 2U', 'alto_u' => 2, 'puertos' => []],
        ];
    }
}
