<?php

namespace App\Modules\Addons\PortalCliente\Services;

use App\Modules\Addons\PortalCliente\Models\PortalClient;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Quién es y si su contraseña es correcta: lo comparten el inicio de sesión del portal y el de la app de clientes
 * (19-dic-2026), para que los dos entren con la misma regla. Los límites de intentos y las respuestas siguen en cada
 * controlador.
 */
class CredencialesPortal
{
    /**
     * Identificador: email, o Usuario WEB (columna `user`) / número de cliente (`client_id`).
     * Tolera el padding inconsistente de la ficha ("004981" vs "4981").
     */
    public function cuenta(string $identificador): ?PortalClient
    {
        $input = trim($identificador);
        if ($input === '') {
            return null;
        }
        if (str_contains($input, '@')) {
            return PortalClient::where('email', $input)->first();
        }

        $norm = ltrim($input, '0');                 // "004981" -> "4981"

        return PortalClient::where('user', $input)
            ->orWhere('user', $norm)
            ->orWhere('client_id', (int) $norm)
            ->first();
    }

    /**
     * Credencial = "Contraseña WEB" (columna `password`, texto plano).
     * hash_equals evita timing attacks aunque la comparación sea en claro.
     * #1155: login híbrido. La columna legacy manda mientras exista: la ficha del admin y el perfil
     * del portal la cambian sin tocar el hash, y una contraseña anterior no debe seguir entrando.
     * El hash solo decide si no hay legacy; si la legacy coincide, se (re)hashea tras el login.
     *
     * @return array{0: bool, 1: bool} [es correcta, hay que guardar el hash]
     */
    public function verificar(?PortalClient $cmi, string $contrasena): array
    {
        if (! $cmi) {
            return [false, false];
        }
        if (filled($cmi->password)) {
            $ok = hash_equals((string) $cmi->password, $contrasena);

            return [$ok, $ok && ! (filled($cmi->web_password_hash) && Hash::check($contrasena, $cmi->web_password_hash))];
        }
        if (filled($cmi->web_password_hash)) {
            return [Hash::check($contrasena, $cmi->web_password_hash), false];
        }

        return [false, false];
    }

    /** Lo que se anota al entrar: la hora y, si hace falta, el hash de la contraseña. */
    public function alEntrar(PortalClient $cmi, string $contrasena, bool $rehash): void
    {
        $cmi->update(['portal_last_login_at' => now()]);
        if (! $rehash) {
            return;
        }
        // El deploy no entra en mantenimiento: mientras corre la migración la columna aún no existe,
        // y eso no debe tumbar un login que ya fue correcto.
        try {
            $cmi->web_password_hash = Hash::make($contrasena);
            $cmi->save();
        } catch (\Throwable $e) {
            Log::warning('Portal: no se pudo guardar web_password_hash', ['client_id' => $cmi->client_id, 'error' => $e->getMessage()]);
        }
    }
}
