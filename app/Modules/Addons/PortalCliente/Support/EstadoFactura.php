<?php

namespace App\Modules\Addons\PortalCliente\Support;

/**
 * Cómo ve el cliente el estado de una factura (`client_invoices.estado`) en el portal y en la app (#2034).
 *
 * Antes cada pantalla buscaba «pagado» dentro del texto, y «impagado» lo contiene: las facturas sin pagar se veían
 * «Pagada» y no se podían pagar. Aquí se compara el estado completo. En la base existen Pagado, Atrasado, impagado,
 * Partially paid y «Pagar (del saldo de la cuenta)»; al aplicarle un pago a este último queda «Pagado (del saldo de
 * la cuenta)» (PaymentApplicationService).
 */
final class EstadoFactura
{
    public static function pagada(?string $estado): bool
    {
        return str_starts_with(self::normal($estado), 'pagado');
    }

    /** Ya lleva un abono: el portal cobra el total, así que el resto no se paga con tarjeta aquí. */
    public static function parcial(?string $estado): bool
    {
        return self::normal($estado) === 'partially paid';
    }

    public static function pagable(?string $estado): bool
    {
        return ! self::pagada($estado) && ! self::parcial($estado);
    }

    /** @return array{0: string, 1: string} clase de la insignia y texto */
    public static function insignia(?string $estado): array
    {
        $e = self::normal($estado);

        return match (true) {
            self::pagada($estado) => ['badge-success', 'Pagada'],
            self::parcial($estado) => ['badge-warning', 'Pagada en parte'],
            $e === 'atrasado' => ['badge-danger', 'Atrasada'],
            $e === 'impagado', str_starts_with($e, 'pagar') => ['badge-warning', 'Pendiente'],
            default => ['badge-secondary', (string) $estado],
        };
    }

    private static function normal(?string $estado): string
    {
        return mb_strtolower(trim((string) $estado));
    }
}
