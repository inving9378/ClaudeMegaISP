<?php

namespace App\Modules\Addons\GestionRed\Olt;

/** Respuesta de un conector a una sincronización o a una acción. */
final class ResultadoOlt
{
    private function __construct(
        public readonly bool $ok,
        public readonly string $mensaje = '',
        public readonly bool $reintentable = false,
        /** Atributos para la copia local (p. ej. la ONU recién autorizada). */
        public readonly array $copia = [],
    ) {}

    public static function exito(string $mensaje = '', array $copia = []): self
    {
        return new self(true, $mensaje, false, $copia);
    }

    public static function fallo(string $mensaje, bool $reintentable = false): self
    {
        return new self(false, $mensaje, $reintentable);
    }
}
