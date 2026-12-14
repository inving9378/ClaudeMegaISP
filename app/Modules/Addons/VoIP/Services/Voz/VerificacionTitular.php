<?php

namespace App\Modules\Addons\VoIP\Services\Voz;

use Illuminate\Support\Facades\Cache;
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
 * - Tope entre llamadas (11-dic, segunda auditoría): las INTENTOS frases eran por llamada y nada se
 *   guardaba entre una y otra; colgando y volviendo a llamar se recitaban los apellidos más comunes
 *   hasta atinar. Ahora, tras FALLAS_POR_DIA intentos fallidos con el nombre del titular en 24 horas,
 *   por voz ya no se verifica esa cuenta (la atiende una persona).
 * - 12-dic (decisión de la auditoría): los apellidos de 2 letras de la ficha (Uc, Ek, Ku) cuentan; antes
 *   se tiraban las palabras de menos de 3 letras y esas fichas se verificaban con nombre y UN apellido.
 *   Una ficha que no tiene dos apellidos (uno solo, todo en el nombre o un negocio) no se puede
 *   verificar por voz: la asistente nunca da sus datos y ofrece pasarlo con una persona.
 */
final class VerificacionTitular
{
    public const INTENTOS = 6;
    public const FALLAS_POR_DIA = 6;
    private const MAX_AJENAS = 3;
    /** Partículas de un apellido compuesto («de la Cruz»): no son apellidos por sí solas. */
    private const PARTICULAS = ['de', 'del', 'la', 'las', 'los', 'y'];
    /**
     * Palabras de dos letras normales al hablar: no cuentan como ajenas (12-dic). Cualquier otra de dos letras
     * sí cuenta: con los apellidos de dos letras («Uc», «Ek»), una lista de ellas era una forma de adivinar.
     * Revisión 2: «te», «ni», «ha»… también (con ellas, «ya te dije, ni modo» dejaba fuera al titular). «Ay» no:
     * es apellido. Si un apellido del titular es una de estas («Lo», «Su»), para él ninguna es libre (coincide).
     */
    private const CORTAS_COMUNES = ['mi', 'yo', 'es', 'el', 'me', 'se', 'lo', 'le', 'un', 'ya', 'si', 'no', 'tu', 'su', 'al', 'en', 'ah', 'eh', 'oh', 'ok',
        'te', 'ni', 'ha', 'he', 'va', 'da', 'pa'];
    /**
     * Lo que trae el nombre de una empresa al final de la columna de apellidos («SA DE CV», «AC», «SPR DE RI»): esa
     * ficha es de una empresa y no se verifica por voz (revisión 4). Solo al final (revisión 2): «Sa Pereira» es una
     * persona.
     */
    private const SUFIJOS_EMPRESA = ['sa', 'cv', 'rl', 'srl', 'sapi', 'sab', 'sc', 'spr', 'sas', 'ac', 'ri'];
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

    /**
     * Lo mismo que enLaPlatica, con el tope entre llamadas: es lo que usa la asistente. Lo ya dicho en
     * esta llamada se revisa como siempre; solo la frase nueva cuenta como intento, y solo si trae el
     * nombre de pila del titular (quien adivina tiene que decirlo; quien platica casi nunca).
     */
    public static function conTope(array $historial, string $textoUsuario, array $cliente, bool $contarFallas = true): bool
    {
        // Sin dos apellidos en la ficha no hay nada que intentar (ni que contar).
        if (empty($cliente['found']) || ! self::verificable($cliente)) {
            return false;
        }
        // Revisión 4 (14-dic): el tope va primero. Antes lo ya dicho se revisaba sin él: con la cuenta topada,
        // la frase correcta se rechazaba en un turno y en el siguiente, ya en el historial, verificaba. El tope
        // solo retrasaba un turno y los intentos dejaban de contarse.
        $clave = isset($cliente['id']) ? 'voz-verificacion-fallas:' . $cliente['id'] : null;
        if ($clave !== null && self::fallas($clave) >= self::FALLAS_POR_DIA) {
            return false;
        }
        $previas = [];
        foreach ($historial as $turno) {
            if (($turno['rol'] ?? null) === 'user') {
                $previas[] = (string) ($turno['contenido'] ?? '');
            }
        }
        foreach (array_slice($previas, 0, self::INTENTOS) as $frase) {
            if (self::coincide($frase, $cliente)) {
                return true;
            }
        }
        if (count($previas) >= self::INTENTOS) {
            return false;
        }
        if (self::coincide($textoUsuario, $cliente)) {
            return true;
        }
        if ($contarFallas && $clave !== null && self::indice(self::partes($cliente)[0], self::palabras($textoUsuario, false)) !== null) {
            self::sumarFalla($clave);
        }

        return false;
    }

    private static function fallas(string $clave): int
    {
        try {
            $dato = Cache::get($clave, 0);

            return is_array($dato) ? (int) ($dato['n'] ?? 0) : (int) $dato;
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Ventana fija desde el primer intento: cada falla nueva no la alarga. Revisión 4 (14-dic): con candado y
     * con su vencimiento guardado. La caché de archivos no suma de forma atómica (dos llamadas a la vez a la
     * misma cuenta leían n y escribían n+1: se perdían intentos), y un increment justo al vencer dejaba la
     * cuenta sin vencimiento (bloqueada por voz para siempre). Las de antes (un número) empiezan otra ventana.
     */
    private static function sumarFalla(string $clave): void
    {
        try {
            Cache::lock($clave . ':candado', 5)->block(2, function () use ($clave) {
                $dato = Cache::get($clave);
                $ahora = now()->getTimestamp();
                $sigue = is_array($dato) && (int) ($dato['vence'] ?? 0) > $ahora;
                $n = $sigue ? (int) ($dato['n'] ?? 0) : (is_numeric($dato) ? (int) $dato : 0);
                $vence = $sigue ? (int) $dato['vence'] : $ahora + 86400;
                Cache::put($clave, ['n' => $n + 1, 'vence' => $vence], max(1, $vence - $ahora));
            });
        } catch (\Throwable) {
        }
    }

    /**
     * @return array{0: list<string>, 1: list<string>} nombres de pila y los (hasta dos) últimos apellidos.
     * Los apellidos salen solo de la columna de apellidos (12-dic: antes, sin ella, el resto del nombre o el
     * nombre de un negocio contaban como apellidos) y conservan los de 2 letras.
     */
    private static function partes(array $cliente): array
    {
        $nombres = self::palabras((string) ($cliente['nombres'] ?? ''));
        // Sin puntos (revisión 4): «S.A. de C.V.» o «A.C.» se partían en letras sueltas que no contaban y el sufijo no se veía.
        $apellidos = self::palabras(str_replace('.', '', (string) ($cliente['apellidos'] ?? '')), false, 2);
        // Revisión 4 (14-dic): si termina en un sufijo de empresa es una empresa, aunque antes del sufijo queden dos
        // palabras («Ferretería» + «El Martillo SA de CV»). Antes solo se quitaba el sufijo y lo demás contaba como
        // apellidos: diciendo el nombre comercial, que es público, se verificaba.
        if ($apellidos !== [] && in_array(end($apellidos), self::SUFIJOS_EMPRESA, true)) {
            return [$nombres, []];
        }

        return [$nombres, array_slice($apellidos, -2)];
    }

    /** ¿Se puede verificar por voz? Hace falta un nombre de pila y dos apellidos en la ficha. */
    public static function verificable(array $cliente): bool
    {
        [$nombres, $apellidos] = self::partes($cliente);

        return $nombres !== [] && count($apellidos) >= 2;
    }

    public static function coincide(string $dicho, array $cliente): bool
    {
        [$nombres, $apellidos] = self::partes($cliente);
        $dichas = self::palabras($dicho);
        if ($nombres === [] || count($apellidos) < 2 || $dichas === []) {
            return false;
        }

        // Cada parte gasta una palabra dicha: con «Hernández Hernández» hay que decir los dos. Con las de
        // 2 letras, para que «Uc» o «Ek» se puedan decir.
        $porGastar = self::palabras($dicho, false, 2);
        foreach (array_merge([$nombres], array_map(fn ($a) => [$a], $apellidos)) as $opciones) {
            $k = self::indice($opciones, $porGastar);
            if ($k === null) {
                return false;
            }
            unset($porGastar[$k]);
        }

        // Las palabras que no son del nombre ni de relleno: si son muchas, es una lista para adivinar. También
        // las de dos letras (12-dic): si no, «Soy Ana Uc Ek Ku Ay Uh Ix» adivinaba dos apellidos de dos letras
        // sin que ninguna contara. Solo «mi», «es», «yo» y las demás comunes al hablar no cuentan.
        // Revisión 2: si un apellido del titular es una de las comunes («Ana Lo Su»), decirlas todas lo «acertaba»
        // sin saberlo. Para ese titular todas cuentan.
        $libres = array_intersect($apellidos, self::CORTAS_COMUNES) === [] ? self::CORTAS_COMUNES : [];
        $delNombre = array_merge($nombres, self::palabras((string) ($cliente['nombres'] ?? '')), $apellidos);
        $ajenas = array_filter(self::palabras($dicho, true, 2), fn ($d) => ! in_array($d, self::RELLENO, true)
            && ! in_array($d, $libres, true) && ! self::alguna($delNombre, [$d]));

        return count($ajenas) <= self::MAX_AJENAS;
    }

    /** @return list<string> palabras en minúsculas, sin acentos, de $minimo letras o más, sin partículas. */
    private static function palabras(string $texto, bool $unicas = true, int $minimo = 3): array
    {
        $texto = preg_replace('/[^a-z]+/', ' ', strtolower(Str::ascii($texto)));
        $palabras = array_filter(explode(' ', $texto), fn ($p) => strlen($p) >= $minimo && ! in_array($p, self::PARTICULAS, true));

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
