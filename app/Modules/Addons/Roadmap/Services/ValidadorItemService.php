<?php

namespace App\Modules\Addons\Roadmap\Services;

/**
 * #4184 (seguimiento de #3933) — validador LIGERO de items al crearse. Servicio puro: recibe los
 * datos del item y devuelve la lista de advertencias según docs/circuito/guia-items-autoejecutables.md.
 * No cambia estado ni nivel, no bloquea nada: quien lo llama solo anota la lista en el log.
 */
class ValidadorItemService
{
    /** Tamaño máximo razonable de una descripción para caber en una vuelta. */
    private const MAX_DESCRIPCION = 6000;

    /**
     * @param  array{title?:?string,description?:?string,prompt?:?string,modulo?:?string,nivel_riesgo?:?string}  $item
     * @return list<string> advertencias (vacía = el item cumple la guía)
     */
    public function validar(array $item): array
    {
        $adv   = [];
        $modulo = trim((string) ($item['modulo'] ?? ''));
        $texto = trim((string) ($item['description'] ?? '') . "\n" . (string) ($item['prompt'] ?? ''));
        $nivel = strtoupper((string) ($item['nivel_riesgo'] ?? ''));

        if ($modulo === '' || preg_match('#[,;/+]|\by\b|\band\b#iu', $modulo)) {
            $adv[] = 'Módulo único: declarar un solo módulo (si toca dos, partir en dos items).';
        }
        if (! preg_match('/criterio de terminado|prueba|test|php artisan|verific/iu', $texto)) {
            $adv[] = 'Falta criterio de terminado verificable (prueba nombrada por archivo).';
        }
        if (! preg_match('/decisi[oó]n|recomendad|opci[oó]n/iu', $texto)) {
            $adv[] = 'Falta la decisión tomada con la opción recomendada.';
        }
        if (! preg_match('#(app|resources|routes|config|tests|docs|database)/[\w./-]+|\.(php|vue|js|blade|md)\b|pantalla|pestaña|modal|bot[oó]n#iu', $texto)) {
            $adv[] = 'Faltan archivos o pantallas concretas.';
        }
        if (! in_array($nivel, ['A', 'B', 'C'], true)) {
            $adv[] = 'Nivel de riesgo sin definir (A solo pruebas/textos; B el resto).';
        } elseif ($nivel === 'A' && preg_match('/migraci[oó]n|permiso|dinero|cobro|producci[oó]n|credencial|\.env/iu', $texto)) {
            $adv[] = 'Nivel A incoherente: el texto menciona migración, permisos, dinero, producción o credenciales.';
        }
        if (mb_strlen($texto) > self::MAX_DESCRIPCION) {
            $adv[] = 'Descripción muy larga: probablemente no cabe en una vuelta; partir en fases.';
        }

        return $adv;
    }
}
