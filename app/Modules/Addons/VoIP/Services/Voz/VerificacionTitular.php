<?php

namespace App\Modules\Addons\VoIP\Services\Voz;

use Illuminate\Support\Str;

/**
 * ¿Quien llama dijo el nombre del titular? (auditoría 11-dic)
 *
 * La asistente reconoce al cliente por el número que llama, y ese número se puede falsificar.
 * Por eso los datos de la cuenta (saldo, referencia, fechas, plan, estado) no le llegan a la IA
 * hasta que quien llama dice, en una misma frase, el nombre del titular con sus apellidos.
 * Lo revisa este código, no la IA: a la IA se la puede convencer.
 *
 * Reglas (revisadas con bug hunter, 11-dic):
 * - Uno de sus nombres y sus DOS apellidos (si la ficha los tiene). El nombre de pila solo no basta:
 *   el saludo ya lo dijo; y un solo apellido se adivina recitando los más comunes.
 * - En la frase caben pocas palabras ajenas al nombre (MAX_AJENAS, sin contar «soy», «a nombre de
 *   mi esposo»…): una lista de apellidos no pasa.
 * - Solo cuentan las primeras INTENTOS frases de quien llama: no se puede probar toda la llamada.
 * - Se tolera una letra de diferencia en palabras de 5 letras o más (la transcripción confunde
 *   «Pérez» con «Peres»).
 */
final class VerificacionTitular
{
    public const INTENTOS = 6;
    private const MAX_AJENAS = 3;
    private const PARTICULAS = ['del', 'las', 'los'];
    /** Palabras normales al decir un nombre; no cuentan como ajenas. */
    private const RELLENO = [
        'soy', 'habla', 'hablo', 'llamo', 'nombre', 'nombres', 'esta', 'titular', 'cuenta', 'servicio',
        'que', 'por', 'para', 'con', 'senor', 'senora', 'senorita', 'esposo', 'esposa', 'papa', 'mama',
        'hijo', 'hija', 'hermano', 'hermana', 'como', 'ella', 'aqui', 'bueno', 'pues', 'claro', 'mire',
        'completo', 'apellido', 'apellidos', 'este', 'eso', 'esa', 'ese', 'seria', 'creo', 'perdon',
    ];

    /** ¿Alguna de las primeras frases de quien llama (lo ya platicado o lo que acaba de decir) trae el nombre del titular? */
    public static function enLaPlatica(array $historial, string $textoUsuario, array $cliente): bool
    {
        if (empty($cliente['found'])) {
            return false;
        }
        $frases = [];
        foreach ($historial as $turno) {
            if (($turno['rol'] ?? null) === 'user') {
                $frases[] = (string) ($turno['contenido'] ?? '');
            }
        }
        $frases[] = $textoUsuario;

        foreach (array_slice($frases, 0, self::INTENTOS) as $frase) {
            if (self::coincide($frase, $cliente)) {
                return true;
            }
        }

        return false;
    }

    public static function coincide(string $dicho, array $cliente): bool
    {
        $nombres = self::palabras((string) ($cliente['nombres'] ?? ''));
        $apellidos = self::palabras((string) ($cliente['apellidos'] ?? ''), false);
        if ($apellidos === []) {
            // Ficha con todo en el nombre (o un negocio): lo primero es el nombre de pila, lo último cuenta como apellidos.
            $apellidos = array_slice($nombres, 1);
            $nombres = array_slice($nombres, 0, 1);
        }
        $apellidos = array_slice($apellidos, -2);
        $dichas = self::palabras($dicho);
        if ($nombres === [] || $apellidos === [] || $dichas === []) {
            return false;
        }

        // Cada parte gasta una palabra dicha: con «Hernández Hernández» hay que decir los dos.
        $porGastar = self::palabras($dicho, false);
        foreach (array_merge([$nombres], array_map(fn ($a) => [$a], $apellidos)) as $opciones) {
            $k = self::indice($opciones, $porGastar);
            if ($k === null) {
                return false;
            }
            unset($porGastar[$k]);
        }

        // Las palabras que no son del nombre ni de relleno: si son muchas, es una lista para adivinar.
        $delNombre = array_merge($nombres, self::palabras((string) ($cliente['nombres'] ?? '')), $apellidos);
        $ajenas = array_filter($dichas, fn ($d) => ! in_array($d, self::RELLENO, true) && ! self::alguna($delNombre, [$d]));

        return count($ajenas) <= self::MAX_AJENAS;
    }

    /** @return list<string> palabras en minúsculas, sin acentos, de 3 letras o más. */
    private static function palabras(string $texto, bool $unicas = true): array
    {
        $texto = preg_replace('/[^a-z]+/', ' ', strtolower(Str::ascii($texto)));
        $palabras = array_filter(explode(' ', $texto), fn ($p) => strlen($p) >= 3 && ! in_array($p, self::PARTICULAS, true));

        return array_values($unicas ? array_unique($palabras) : $palabras);
    }

    private static function alguna(array $buscadas, array $dichas): bool
    {
        return self::indice($buscadas, $dichas) !== null;
    }

    /** Posición de la primera palabra dicha que es alguna de las buscadas (o casi). */
    private static function indice(array $buscadas, array $dichas): int|string|null
    {
        foreach ($dichas as $k => $d) {
            foreach ($buscadas as $b) {
                if ($b === $d || (strlen($b) >= 5 && abs(strlen($b) - strlen($d)) <= 1 && levenshtein($b, $d) <= 1)) {
                    return $k;
                }
            }
        }

        return null;
    }
}
