<?php

namespace App\Modules\Addons\CobranzaBlaster\Models;

use App\Models\BaseModel;
use Illuminate\Support\Facades\Crypt;

class VoipConfiguracion extends BaseModel
{
    protected $table = 'voip_configuracion';

    protected $fillable = [
        'nombre', 'sip_host', 'sip_port', 'sip_username', 'sip_secret',
        'sip_fromuser', 'sip_fromdomain', 'estado', 'ultimo_registro_at',
        'callerid_nombre', 'callerid_numero', 'activa', 'grupo_entrante_id',
        'tarifa_minuto', 'tarifa_cobro_segundos',
    ];

    /** De cuánto en cuánto puede cobrar el proveedor (segundos): por segundo, 6, 30 o minuto completo. */
    public const COBROS = [1, 6, 30, 60];

    protected $casts = [
        'activa'            => 'boolean',
        'sip_port'          => 'integer',
        'grupo_entrante_id' => 'integer',
        'tarifa_minuto'     => 'float',
        'tarifa_cobro_segundos' => 'integer',
    ];

    protected $hidden = ['sip_secret'];

    public function getSipSecretAttribute(): string
    {
        try {
            return Crypt::decryptString($this->attributes['sip_secret'] ?? '');
        } catch (\Throwable) {
            return '';
        }
    }

    public function setSipSecretAttribute(string $value): void
    {
        $this->attributes['sip_secret'] = Crypt::encryptString($value);
    }

    public function scopeActiva($query): ?self
    {
        return $query->where('activa', true)->first();
    }
}
