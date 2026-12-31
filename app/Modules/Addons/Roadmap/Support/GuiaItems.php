<?php

namespace App\Modules\Addons\Roadmap\Support;

/**
 * #4185 (seguimiento de #3933) — bloque COMÚN que todo generador automático de items (auditor,
 * hallazgos, canal de respuesta) antepone/anexa para que el item salga con la estructura de
 * docs/circuito/guia-items-autoejecutables.md. Una sola versión: no copiar el texto en otro lado.
 */
final class GuiaItems
{
    public const BLOQUE = <<<'TXT'
ESTRUCTURA DEL ITEM (docs/circuito/guia-items-autoejecutables.md)
- Un módulo y un cambio verificable; cabe en una vuelta (<15 min, ~5 archivos o menos).
- Orden: hallazgo o evidencia · cambio exacto · decisión tomada con la opción recomendada (no preguntar) · archivos o pantallas concretas · criterio de terminado con prueba nombrada por archivo.
- Solo dev, datos de ejemplo genéricos, sin producción. Nivel A solo pruebas o textos; B el resto.
TXT;

    /** Deja `$texto` terminando con el bloque común (idempotente). */
    public static function conBloque(string $texto): string
    {
        if (str_contains($texto, 'ESTRUCTURA DEL ITEM (docs/circuito/guia-items-autoejecutables.md)')) {
            return $texto;
        }

        return rtrim($texto) . "\n\n" . self::BLOQUE;
    }
}
