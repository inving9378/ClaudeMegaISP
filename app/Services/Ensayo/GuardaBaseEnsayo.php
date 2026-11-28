<?php

namespace App\Services\Ensayo;

use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/**
 * #1998 — la sustitución de datos personales SOLO puede tocar una base de ensayo.
 *
 * La regla es el nombre: tiene que terminar en `_ensayo`. Se comprueba el nombre que el
 * SERVIDOR dice estar usando (`SELECT DATABASE()`), no solo el de la configuración. Sin
 * lista de excepciones; si el nombre no se puede determinar, se aborta.
 */
class GuardaBaseEnsayo
{
    public const SUFIJO = '_ensayo';

    public function esBaseDeEnsayo(?string $base): bool
    {
        $base = (string) $base;

        return strlen($base) > strlen(self::SUFIJO) && str_ends_with($base, self::SUFIJO);
    }

    public function exigirNombre(?string $base): void
    {
        if (! $this->esBaseDeEnsayo($base)) {
            throw new RuntimeException(
                'ABORTADO: la base «' . ($base ?: '(desconocida)') . '» no termina en «' . self::SUFIJO . '». '
                . 'La sustitución de datos personales solo corre contra una base de ensayo.'
            );
        }
    }

    public function exigir(ConnectionInterface $conexion): void
    {
        // Primero la configurada: así una conexión mal apuntada ni siquiera se abre.
        $this->exigirNombre($conexion->getDatabaseName());
        $this->exigirNombre($conexion->selectOne('select database() as base')->base ?? null);
    }
}
