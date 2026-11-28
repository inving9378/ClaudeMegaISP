<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;

/**
 * Espejo de App\Models\MapDevicePortConnection, apuntando a mapared_devices_ports_connections
 * (MR-06a-1, item #9990333).
 */
class MapaRedDevicePortConnection extends Model
{
    use HasFactory;

    protected $table = 'mapared_devices_ports_connections';

    // Sin $with (M-S9 F1b, #1462): los extremos se cargan por lote donde se necesitan
    // (LayerConfig::loadMorph, with()/load() explícitos), no en cada consulta.

    protected $fillable = [
        'from_id',
        'to_id',
        'from_type',
        'layer_id',
        'to_type',
        'type',
        'color',
        'width',
        'animate',
        'data',
        'connection_type',
        'from_element',
        'to_element',
        'from_route_id',
        'to_route_id',
        'from_input',
        'to_input',
        'largo_calculado_m',
        'holgura_m',
        'largo_manual_m',
        'conector_a',
        'conector_b',
        'etiqueta',
        'nota',
        'estado',
        'instalado_por',
        'instalado_at',
    ];

    protected $casts = [
        'data' => 'json',
        'largo_calculado_m' => 'float',
        'holgura_m' => 'float',
        'largo_manual_m' => 'float',
        'instalado_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($obj) {
            if ($obj->from_type === MapaRedDevicePort::class && $obj->to_type === MapaRedDevicePort::class) {
                $obj->connection_type = 'port-to-port';
            } elseif ($obj->from_type === MapaRedFiber::class && $obj->to_type === MapaRedFiber::class) {
                $obj->connection_type = 'fiber-to-fiber';
            } else {
                $obj->connection_type = 'fiber-to-port';
            }
        });
    }

    public function from(): MorphTo
    {
        return $this->morphTo();
    }

    public function to(): MorphTo
    {
        return $this->morphTo();
    }

    public function layer()
    {
        return $this->belongsTo(MapaRedLayer::class, 'layer_id');
    }

    public function removeOrphansConnections()
    {
        $records = DB::select('with objects AS (SELECT id, from_type model_type, from_id model_id FROM mapared_devices_ports_connections UNION SELECT id, to_type model_type, to_id model_id FROM mapared_devices_ports_connections) SELECT DISTINCT * FROM objects');
        $ids = [];
        foreach ($records as $r) {
            $exists = DB::table((new $r->model_type)->getTable())->where('id', $r->model_id)->exists();
            if (!$exists) {
                $ids[] = $r->id;
            }
        }
        if (count($ids) > 0) {
            DB::table('mapared_devices_ports_connections')->whereIn('id', $ids)->delete();
        }
    }
}
