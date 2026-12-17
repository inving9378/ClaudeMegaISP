<?php

namespace App\Modules\Addons\CobranzaBlaster\Models;

use App\Models\BaseModel;
use Illuminate\Support\Facades\Crypt;

class VoipConfiguracion extends BaseModel
{
    protected $table = 'voip_configuracion';

    protected $fillable = [
        'nombre', 'sip_host', 'sip_port', 'sip_username', 'sip_secret', 'por_ip',
        'sip_fromuser', 'sip_fromdomain', 'sip_outbound_proxy', 'sip_salida', 'estado', 'ultimo_registro_at',
        'callerid_nombre', 'callerid_numero', 'activa', 'grupo_entrante_id',
        'tarifa_minuto', 'tarifa_cobro_segundos',
    ];

    /** De cuánto en cuánto puede cobrar el proveedor (segundos): por segundo, 6, 30 o minuto completo. */
    public const COBROS = [1, 6, 30, 60];

    protected $casts = [
        'activa'            => 'boolean',
        'por_ip'            => 'boolean',   // 14-dic: Servnet la reconoce por IP, sin contraseña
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

    /**
     * Por qué no se puede llamar por la línea de Campañas, o null si se puede (estado «activa»).
     * 11-dic: «inactiva» ya es apagada a propósito con su botón, no «sin aplicar».
     */
    public static function motivoSinLinea(?self $config): ?string
    {
        return match (true) {
            ! $config                     => 'La línea de Campañas no está configurada: guárdala en Config. VoIP.',
            $config->estado === 'activa'  => null,
            $config->estado === 'inactiva' => 'La línea de Campañas está desactivada: actívala en Config. VoIP.',
            default                       => 'La línea de Campañas no está aplicada en Asterisk: revísala en Config. VoIP.',
        };
    }
}
