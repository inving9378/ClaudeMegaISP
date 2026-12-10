<?php

namespace App\Modules\Addons\IA\Services\Conocimiento;

use App\Modules\Addons\IA\Models\IAConocimiento;
use App\Modules\Addons\IA\Models\IAHija;
use App\Modules\Addons\IA\Models\IAHijaSeccion;
use App\Modules\Addons\IA\Models\IAPadre;
use App\Modules\Addons\IA\Services\IA;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Arma lo que recibe cada IA hija: lo de la padre (quién es Meganet, reglas para todas, tono)
 * + su personalidad e instrucciones + las reglas de su canal + el conocimiento que le toca.
 *
 * Conocimiento: primero las fichas «siempre» y luego las que tienen que ver con la pregunta
 * (búsqueda de texto completo), solo hasta el nivel de la hija y dentro del tope de caracteres
 * de la padre. No se manda todo en cada mensaje: así la hija sigue rápida y el costo no se dispara.
 *
 * Mientras la hija tenga apagado «usar la base de conocimiento», bloque() devuelve null y la
 * sección sigue con sus instrucciones de antes.
 */
class Orquestador
{
    /**
     * Hija por clave, recordada 30 s: las colas y el servicio de voz viven horas, y un cambio en
     * la pantalla tiene que llegarles sin reiniciarlos.
     *
     * @var array<string, array{0: ?IAHija, 1: int}>
     */
    private static array $hijas = [];

    private const SEGUNDOS = 30;

    public static function hija(string $clave): ?IAHija
    {
        $guardada = self::$hijas[$clave] ?? null;
        if ($guardada && time() - $guardada[1] < self::SEGUNDOS) {
            return $guardada[0];
        }
        try {
            $hija = IA::hayHijas()
                ? IAHijaSeccion::with('hija')->where('clave', $clave)->first()?->hija
                : null;
        } catch (\Throwable) {
            $hija = null;
        }
        self::$hijas[$clave] = [$hija, time()];

        return $hija;
    }

    public static function olvidar(): void
    {
        self::$hijas = [];
        ModulosConocimiento::olvidar();
    }

    /** ¿La sección ya usa la base de conocimiento? */
    public static function activo(string $clave): bool
    {
        $hija = self::hija($clave);

        return (bool) ($hija?->activa && $hija->usar_conocimiento);
    }

    /**
     * ¿La hija de la sección tiene permitida esta capacidad? Sin hija, o sin lista guardada, sí:
     * así nada cambia hasta que alguien le quite algo en la pantalla.
     */
    public static function permite(string $clave, string $capacidad): bool
    {
        return self::hija($clave)?->puede($capacidad) ?? true;
    }

    /**
     * ¿La hija de la sección puede consultar este módulo del sistema? Sin hija, no: una sección sin
     * hija no funciona. Ver ModulosConocimiento.
     */
    public static function puedeModulo(string $clave, string $modulo): bool
    {
        $hija = self::hija($clave);

        return (bool) ($hija?->activa && app(ModulosConocimiento::class)->permite($hija, $modulo));
    }

    /**
     * Lo que la hija de la sección lee en vivo de un módulo (por ejemplo, los planes a la venta o
     * los datos del cliente con el que habla), o null si no lo tiene permitido. Nunca lanza.
     *
     * @param array{cliente_id?: ?int, consulta?: string} $contexto
     */
    public static function modulo(string $clave, string $modulo, array $contexto = []): ?string
    {
        $hija = self::hija($clave);
        if (!$hija?->activa) {
            return null;
        }

        return app(ModulosConocimiento::class)->leer($hija, $modulo, $contexto);
    }

    /**
     * Todo lo que la hija de la sección lee en vivo de sus módulos, listo para su contexto ('' si
     * no tiene ninguno). Nunca lanza.
     *
     * @param array{cliente_id?: ?int, consulta?: string} $contexto
     */
    public static function datos(string $clave, array $contexto = []): string
    {
        $hija = self::hija($clave);
        if (!$hija?->activa) {
            return '';
        }
        try {
            return app(ModulosConocimiento::class)->datos($hija, $contexto);
        } catch (\Throwable $e) {
            Log::warning('[Base de conocimiento] no se pudieron leer los módulos', ['clave' => $clave, 'error' => $e->getMessage()]);

            return '';
        }
    }

    /**
     * Instrucciones de la padre + hija + conocimiento para esta sección, o null si la sección no
     * usa todavía la base de conocimiento. $nivelTope baja el nivel (JARVIS con un usuario sin
     * permiso de ver todo). Nunca lanza: si algo falla, la sección sigue como antes.
     */
    public static function bloque(string $clave, string $consulta = '', ?string $nivelTope = null): ?string
    {
        if (!self::activo($clave)) {
            return null;
        }
        try {
            return (new self())->armar(self::hija($clave), $consulta, $nivelTope)['texto'];
        } catch (\Throwable $e) {
            Log::warning('[Base de conocimiento] no se pudo armar el bloque', ['clave' => $clave, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @return array{texto: string, fichas: array<int, array{id:int, tema:string, titulo:string, nivel:string, por:string}>, caracteres: int, nivel: string, modulos: array<int, string>, datos: string}
     */
    public function armar(IAHija $hija, string $consulta = '', ?string $nivelTope = null): array
    {
        $padre = IAPadre::actual();
        $nivel = self::nivelMenor($hija->nivel, $nivelTope);

        $partes = [];
        $padreTexto = array_filter([
            trim((string) $padre->identidad),
            trim((string) $padre->reglas) !== '' ? "## Reglas para todas\n" . trim($padre->reglas) : null,
            trim((string) $padre->tono) !== '' ? "## Tono\n" . trim($padre->tono) : null,
        ]);
        if ($padreTexto) {
            $partes[] = "# {$padre->nombre}\n" . implode("\n\n", $padreTexto);
        }

        $hijaTexto = array_filter([
            trim((string) $hija->personalidad) !== '' ? 'Tu forma de ser: ' . trim($hija->personalidad) : null,
            trim((string) $hija->instrucciones),
            trim((string) (config("ia_hijas.canales.{$hija->canal}") ?? '')),
        ]);
        $partes[] = "# Tú eres {$hija->nombre}" . ($hijaTexto ? "\n" . implode("\n\n", $hijaTexto) : '');

        $tope = max(500, (int) ($padre->max_caracteres_conocimiento ?: 6000));
        $fichas = $this->fichasPara($consulta, $nivel, $tope);
        if ($fichas) {
            $bloques = array_map(fn ($f) => "## {$f['tema']} · {$f['titulo']}\n{$f['contenido']}", $fichas);
            $partes[] = "# Lo que sabes de Meganet\n"
                . "Usa esto para contestar. Si algo no está aquí ni en los datos que te da el sistema, no lo inventes: dilo y ofrece pasar con una persona.\n\n"
                . implode("\n\n", $bloques);
        }

        $texto = implode("\n\n", $partes);

        // Los módulos van aparte: cada sección los pone en su lugar (los bots, en sus secciones de
        // datos; JARVIS los consulta con sus herramientas). Aquí solo para la vista previa.
        $modulos = app(ModulosConocimiento::class);

        return [
            'texto' => $texto,
            'fichas' => array_map(fn ($f) => array_diff_key($f, ['contenido' => 1]), $fichas),
            'caracteres' => mb_strlen($texto),
            'nivel' => $nivel,
            'modulos' => $modulos->permitidos($hija),
            'datos' => in_array($hija->canal, ModulosConocimiento::CANALES_EXTERNOS, true)
                ? $modulos->datos($hija, ['consulta' => $consulta])
                : '',
        ];
    }

    /** Fichas «siempre» primero y luego las de la pregunta, sin pasarse del tope. */
    private function fichasPara(string $consulta, string $nivel, int $tope): array
    {
        $siempre = IAConocimiento::visiblePara($nivel)->where('siempre', true)
            ->orderBy('tema')->orderBy('id')->get();
        $relevantes = trim($consulta) !== ''
            ? self::buscar($consulta, $nivel, 12)->reject(fn ($f) => $f->siempre)
            : collect();

        $salida = [];
        $usados = 0;
        foreach ([[$siempre, 'siempre'], [$relevantes, 'pregunta']] as [$lista, $por]) {
            foreach ($lista as $ficha) {
                $resto = $tope - $usados;
                if ($resto < 200) {
                    break 2;
                }
                $contenido = trim((string) $ficha->contenido);
                if (mb_strlen($contenido) > $resto) {
                    $contenido = rtrim(mb_substr($contenido, 0, $resto - 1)) . '…';
                }
                $usados += mb_strlen($contenido) + mb_strlen($ficha->titulo) + 10;
                $salida[] = [
                    'id' => $ficha->id,
                    'tema' => $ficha->tema,
                    'titulo' => $ficha->titulo,
                    'nivel' => $ficha->nivel,
                    'por' => $por,
                    'contenido' => $contenido,
                ];
            }
        }

        return $salida;
    }

    /**
     * Fichas activas hasta el nivel que tienen que ver con la consulta: texto completo de MySQL
     * y, si no encuentra nada (o la base no lo tiene), palabras sueltas con LIKE.
     */
    public static function buscar(string $consulta, string $nivel, int $limite = 8, ?string $tema = null): Collection
    {
        $consulta = trim(mb_substr($consulta, 0, 500));
        $base = fn () => IAConocimiento::visiblePara($nivel)->when($tema, fn ($q) => $q->where('tema', $tema));
        if ($consulta === '') {
            return $base()->orderByDesc('updated_at')->limit($limite)->get();
        }

        if (DB::getDriverName() === 'mysql') {
            try {
                $encontradas = $base()
                    ->whereRaw('MATCH(titulo, contenido, palabras) AGAINST (? IN NATURAL LANGUAGE MODE)', [$consulta])
                    ->orderByRaw('MATCH(titulo, contenido, palabras) AGAINST (? IN NATURAL LANGUAGE MODE) DESC', [$consulta])
                    ->limit($limite)->get();
                if ($encontradas->isNotEmpty()) {
                    return $encontradas;
                }
            } catch (\Throwable) {
            }
        }

        $palabras = collect(preg_split('/[^\pL\pN]+/u', mb_strtolower($consulta)))
            ->filter(fn ($p) => mb_strlen($p) >= 4)->unique()->take(8);
        if ($palabras->isEmpty()) {
            return collect();
        }

        return $base()->where(function ($q) use ($palabras) {
            foreach ($palabras as $p) {
                $q->orWhere('titulo', 'like', "%{$p}%")->orWhere('contenido', 'like', "%{$p}%")->orWhere('palabras', 'like', "%{$p}%");
            }
        })->orderByDesc('updated_at')->limit($limite)->get();
    }

    public static function nivelMenor(string $a, ?string $b): string
    {
        if ($b === null || !isset(IAConocimiento::NIVELES[$b])) {
            return isset(IAConocimiento::NIVELES[$a]) ? $a : 'publico';
        }

        return (IAConocimiento::NIVELES[$a] ?? 1) <= IAConocimiento::NIVELES[$b] ? $a : $b;
    }
}
