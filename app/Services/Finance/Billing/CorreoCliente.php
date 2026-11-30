<?php

namespace App\Services\Finance\Billing;

use App\Models\BillingNotification;
use Symfony\Component\Mime\Address;

/**
 * A qué correo se le manda un documento de cobro a un cliente (#2358/#2359): el de su ficha AL ENVIAR.
 *
 * Válido = lo acepta el filtro de PHP con el dominio en punycode Y lo entiende Symfony Mime (con lo que
 * se manda). Así se detecta antes lo que tronaría en la cola o en el servidor («.», «---», sin @,
 * «juan@gmail», dos correos pegados, comillas, acentos antes de la @) y no se rechaza un dominio con
 * acentos, que sí sale (en punycode).
 */
final class CorreoCliente
{
    /** El correo sin espacios si se le puede mandar; null si está vacío o mal escrito. */
    public static function valido(?string $correo): ?string
    {
        $correo = trim((string) $correo);
        if ($correo === '' || substr_count($correo, '@') !== 1) {
            return null;
        }
        [$local, $dominio] = explode('@', $correo);
        $ascii = function_exists('idn_to_ascii') ? idn_to_ascii($dominio, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : $dominio;
        if (! is_string($ascii) || filter_var($local . '@' . $ascii, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        try {
            new Address($correo);
        } catch (\Throwable) {
            return null;
        }

        return $correo;
    }

    /** Lo capturado en la ficha del cliente (o lo guardado en la notificación si ya no hay ficha). */
    public static function capturado(BillingNotification $notif): string
    {
        $cmi = $notif->client?->client_main_information;

        return trim((string) ($cmi ? $cmi->email : $notif->email));
    }

    /** Por qué no hay a dónde mandar: vacío o mal escrito. */
    public static function motivoSinCorreo(string $capturado): string
    {
        return $capturado === '' ? 'Sin dirección de correo' : "Correo no válido («{$capturado}»)";
    }
}
