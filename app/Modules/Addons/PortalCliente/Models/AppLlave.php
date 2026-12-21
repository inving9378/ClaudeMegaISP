<?php

namespace App\Modules\Addons\PortalCliente\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Sesión de la app de clientes (19-dic-2026). La llave solo la tiene el teléfono; aquí queda su huella (sha256).
 * Vence a los DIAS días o cuando el cliente cambia su contraseña (`sello`).
 */
class AppLlave extends Model
{
    public const DIAS = 90;

    protected $table = 'portal_app_llaves';

    protected $guarded = ['id'];

    protected $casts = [
        'usada_at' => 'datetime',
        'vence_at' => 'datetime',
    ];

    /** Devuelve la llave en claro: es la única vez que existe fuera del teléfono. */
    public static function emitir(PortalClient $cmi, ?string $dispositivo): string
    {
        $llave = Str::random(64);
        self::create([
            'cliente_portal_id' => $cmi->id,
            'huella'            => hash('sha256', $llave),
            'sello'             => self::selloDe($cmi),
            'dispositivo'       => $dispositivo ? mb_substr(trim($dispositivo), 0, 120) : null,
            'usada_at'          => now(),
            'vence_at'          => now()->addDays(self::DIAS),
        ]);

        return $llave;
    }

    public static function deLlave(string $llave): ?self
    {
        return $llave === '' ? null : self::where('huella', hash('sha256', $llave))->first();
    }

    /** Huella de la contraseña vigente (la de texto o, si no hay, su hash): cambia cuando la contraseña cambia. */
    public static function selloDe(PortalClient $cmi): string
    {
        return hash('sha256', 'portal-app|' . $cmi->id . '|' . (filled($cmi->password) ? (string) $cmi->password : (string) $cmi->web_password_hash));
    }

    public function valida(PortalClient $cmi): bool
    {
        return (! $this->vence_at || $this->vence_at->isFuture()) && hash_equals($this->sello, self::selloDe($cmi));
    }
}
