<?php

namespace App\Modules\Addons\IA\Services\Conocimiento;

use App\Modules\Addons\IA\Models\IAConocimiento;
use App\Modules\Addons\IA\Models\IAHija;
use App\Modules\Addons\IA\Models\IAModulo;
use App\Modules\Addons\IA\Services\Conocimiento\Lectores\LectorModulo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Los módulos del sistema dentro de la Base de conocimiento (corrección de Irving, 2026-12-10).
 *
 * Los registros de los módulos también son conocimiento. Todos los módulos instalados entran a la
 * base con un nivel (Público, Clientes, Interno, Confidencial); a cada hija se le dice cuáles puede
 * consultar y los lee EN VIVO al contestar:
 *
 * - JARVIS los consulta por las pantallas del sistema (buscar_funciones, consultar_funcion…), siempre
 *   con los permisos de quien lo usa. Si le quitan un módulo, deja de ver sus funciones; las
 *   consultas libres a la base de datos solo las tiene mientras pueda consultar todos los módulos,
 *   porque una consulta libre no se puede separar por módulo.
 * - Las que hablan con clientes (WhatsApp, llamadas) no tienen usuario: leen cada módulo con su
 *   lector (config ia_hijas.modulos.lectores), que dice qué se puede contar. De los módulos de nivel
 *   Clientes solo les llega el cliente con el que hablan; si no es cliente, juntan sus datos para
 *   darlo de alta como prospecto.
 *
 * Una hija nunca consulta un módulo de nivel más alto que el suyo, aunque lo tenga marcado.
 */
class ModulosConocimiento
{
    public const TODOS = '*';

    /** Canales en los que la IA habla con clientes o con gente de fuera. */
    public const CANALES_EXTERNOS = ['whatsapp', 'voz'];

    /**
     * Módulos recordados 30 s: las colas y el servicio de voz viven horas, y un cambio en la
     * pantalla tiene que llegarles sin reiniciarlos.
     *
     * @var array{0: Collection<string, IAModulo>, 1: int}|null
     */
    private static ?array $lista = null;

    /** @var array<string, array{slug: string, nombre: string}>|null carpeta del módulo => su manifiesto */
    private static ?array $manifiestos = null;

    /** @var array<string, array<int, string>> */
    private static array $permitidos = [];

    private const SEGUNDOS = 30;

    public static function olvidar(): void
    {
        self::$lista = null;
        self::$permitidos = [];
    }

    /**
     * Agrega a la base los módulos instalados que todavía no están (incluidos, con su nivel de
     * fábrica) y les pone al día el nombre. Nunca cambia lo que alguien ya ajustó en pantalla.
     *
     * @return int cuántos módulos nuevos entraron
     */
    public function sincronizar(): int
    {
        if (!Schema::hasTable('ia_modulos')) {
            return 0;
        }

        $niveles = (array) config('ia_hijas.modulos.niveles', []);
        $porDefecto = (string) config('ia_hijas.modulos.nivel_por_defecto', 'interno');
        $existentes = IAModulo::pluck('nombre', 'slug')->all();
        $nuevos = 0;

        foreach ($this->delSistema() as $slug => $nombre) {
            if (!array_key_exists($slug, $existentes)) {
                IAModulo::create([
                    'slug' => $slug,
                    'nombre' => mb_substr($nombre, 0, 120),
                    'nivel' => isset(IAConocimiento::NIVELES[$niveles[$slug] ?? '']) ? $niveles[$slug] : $porDefecto,
                    'incluido' => true,
                ]);
                $nuevos++;
            } elseif ($existentes[$slug] !== $nombre) {
                IAModulo::where('slug', $slug)->update(['nombre' => mb_substr($nombre, 0, 120)]);
            }
        }
        self::olvidar();

        return $nuevos;
    }

    /**
     * Módulos instalados y activos en este servidor: [slug => nombre]. Si el registro de módulos
     * está vacío (bases de pruebas), los que trae el código.
     *
     * @return array<string, string>
     */
    public function delSistema(): array
    {
        try {
            if (Schema::hasTable('module_registry')) {
                $activos = DB::table('module_registry')->where('active', true)->orderBy('name')->pluck('name', 'slug')->all();
                if ($activos) {
                    return $activos;
                }
            }
        } catch (\Throwable) {
            // Sin registro: los del código.
        }

        return collect(self::manifiestos())->mapWithKeys(fn ($m) => [$m['slug'] => $m['nombre']])->sortBy(fn ($n) => $n)->all();
    }

    /** @return Collection<string, IAModulo> los módulos de la base, por slug */
    public function lista(): Collection
    {
        if (self::$lista && time() - self::$lista[1] < self::SEGUNDOS) {
            return self::$lista[0];
        }
        try {
            $lista = Schema::hasTable('ia_modulos') ? IAModulo::orderBy('nombre')->get()->keyBy('slug') : collect();
        } catch (\Throwable) {
            $lista = collect();
        }
        self::$lista = [$lista, time()];

        return $lista;
    }

    /**
     * Lo que la hija tiene marcado: '*' (todos) o la lista de slugs. Sin nada guardado, lo de
     * fábrica de esa hija (y de sus copias por modelo); una hija hecha a mano empieza sin módulos.
     *
     * @return string|array<int, string>
     */
    public function acceso(IAHija $hija): string|array
    {
        $guardado = $hija->modulos;
        if (is_array($guardado)) {
            return in_array(self::TODOS, $guardado, true)
                ? self::TODOS
                : array_values(array_unique(array_filter($guardado, 'is_string')));
        }

        $base = self::slugDeFabrica($hija);
        $deFabrica = $base ? config("ia_hijas.fabrica.{$base}.modulos") : null;

        return $deFabrica === self::TODOS ? self::TODOS : (is_array($deFabrica) ? $deFabrica : []);
    }

    /** La hija de fábrica de la que viene ($hija o la original de una copia por modelo). */
    public static function slugDeFabrica(IAHija $hija): ?string
    {
        $fabrica = array_keys((array) config('ia_hijas.fabrica', []));
        if (in_array($hija->slug, $fabrica, true)) {
            return $hija->slug;
        }
        if (!$hija->de_fabrica) {
            return null;
        }
        foreach ($fabrica as $slug) {
            if (str_starts_with((string) $hija->slug, $slug . '_')) {
                return $slug;
            }
        }

        return null;
    }

    /**
     * Slugs que la hija puede consultar: marcados (o todos), incluidos en la base y de su nivel
     * o de abajo.
     *
     * @return array<int, string>
     */
    public function permitidos(IAHija $hija): array
    {
        // Recordado mientras la lista no cambie: JARVIS lo pregunta por cada función al buscar. La
        // lista se refresca primero, para que un cambio de nivel o «incluido» llegue en 30 s.
        $this->lista();
        $llave = $hija->id . '|' . $hija->nivel . '|' . json_encode($hija->modulos) . '|' . self::$lista[1];
        if (isset(self::$permitidos[$llave])) {
            return self::$permitidos[$llave];
        }
        if (count(self::$permitidos) > 50) {
            self::$permitidos = [];
        }

        return self::$permitidos[$llave] = $this->calcularPermitidos($hija);
    }

    /** @return array<int, string> */
    private function calcularPermitidos(IAHija $hija): array
    {
        $lista = $this->lista();
        $acceso = $this->acceso($hija);
        $tope = IAConocimiento::NIVELES[$hija->nivel] ?? 1;
        $candidatos = $acceso === self::TODOS ? $lista->keys()->all() : $acceso;

        return array_values(array_filter($candidatos, function ($slug) use ($lista, $tope) {
            $m = $lista->get($slug);

            return $m && $m->incluido && (IAConocimiento::NIVELES[$m->nivel] ?? 99) <= $tope;
        }));
    }

    public function permite(IAHija $hija, string $slug): bool
    {
        return in_array($slug, $this->permitidos($hija), true);
    }

    /**
     * ¿Consulta todos los módulos de la base? Solo así JARVIS conserva las consultas libres a la base
     * de datos, que no se pueden separar por módulo.
     */
    public function tieneTodos(IAHija $hija): bool
    {
        $lista = $this->lista();
        if ($this->acceso($hija) !== self::TODOS) {
            return false;
        }

        return $lista->isEmpty() || count($this->permitidos($hija)) === $lista->count();
    }

    /**
     * ¿JARVIS (o la hija con usuario) puede usar esta función de pantalla? Las funciones de un
     * módulo, solo si lo tiene permitido; las generales del sistema (sin módulo), sí.
     */
    public function permiteRuta(IAHija $hija, array $ruta): bool
    {
        if ($this->tieneTodos($hija)) {
            return true;
        }
        $slug = self::moduloDeControlador($ruta['controlador'] ?? null);

        return $slug === null || $this->permite($hija, $slug);
    }

    /** Módulo de un controlador por su carpeta (App\Modules\{Core|Addons}\<Carpeta>\…), o null. */
    public static function moduloDeControlador(?string $controlador): ?string
    {
        if (!$controlador || !preg_match('#^\\\\?App\\\\Modules\\\\(?:Core|Addons)\\\\([^\\\\]+)\\\\#', $controlador, $m)) {
            return null;
        }

        return self::manifiestos()[$m[1]]['slug'] ?? null;
    }

    /** @return array<string, array{slug: string, nombre: string}> carpeta => manifiesto, de los module.json del código */
    public static function manifiestos(): array
    {
        if (self::$manifiestos !== null) {
            return self::$manifiestos;
        }
        $r = [];
        foreach (glob(app_path('Modules/{Core,Addons}/*/module.json'), GLOB_BRACE) ?: [] as $archivo) {
            $j = json_decode((string) @file_get_contents($archivo), true);
            if (is_array($j) && !empty($j['slug'])) {
                $r[basename(dirname($archivo))] = ['slug' => (string) $j['slug'], 'nombre' => (string) ($j['name'] ?? $j['slug'])];
            }
        }

        return self::$manifiestos = $r;
    }

    /**
     * ¿La hija conversa? Las que no (lectora de documentos, revisora de campo, la voz que solo lee
     * los mensajes de Campañas…) no consultan módulos. Una nueva, sin secciones todavía, por su canal.
     */
    public static function conversa(IAHija $hija): bool
    {
        if ($hija->canal === 'interno') {
            return false;
        }
        $claves = $hija->exists ? $hija->secciones->pluck('clave')->all() : [];

        return $claves === [] || array_intersect($claves, (array) config('ia_hijas.conversan', [])) !== [];
    }

    /**
     * ¿Se le puede dar este módulo a la hija? A las que hablan con gente de fuera, solo los que
     * tienen lector (los demás los consulta JARVIS por las pantallas, con permisos de usuario).
     */
    public static function asignable(IAHija $hija, string $slug): bool
    {
        return self::conversa($hija)
            && (!in_array($hija->canal, self::CANALES_EXTERNOS, true) || self::lector($slug) !== null);
    }

    /**
     * Guarda lo que la hija puede consultar: '*' o la lista (solo módulos de la base que se le
     * pueden dar).
     *
     * @param string|array<int, string>|null $modulos
     */
    public function normalizar(IAHija $hija, string|array|null $modulos): array
    {
        if ($modulos === self::TODOS || (is_array($modulos) && in_array(self::TODOS, $modulos, true))) {
            return in_array($hija->canal, self::CANALES_EXTERNOS, true)
                ? array_values(array_filter($this->lista()->keys()->all(), fn ($s) => self::asignable($hija, $s)))
                : [self::TODOS];
        }
        $existentes = $this->lista()->keys()->all();
        $lista = array_values(array_filter(array_unique((array) $modulos), fn ($s) => is_string($s)
            && in_array($s, $existentes, true) && self::asignable($hija, $s)));

        // Con todos marcados (JARVIS), «todos»: así también los que se instalen después, y conserva
        // las consultas libres a la base de datos.
        $internas = !in_array($hija->canal, self::CANALES_EXTERNOS, true);

        return $internas && $existentes && !array_diff($existentes, $lista) ? [self::TODOS] : $lista;
    }

    /**
     * Le da o le quita el módulo a cada hija que conversa, según la lista. A una hija con «todos»
     * que se le quita uno, se le guardan todos los demás.
     *
     * @param array<int, int> $hijaIds las que lo deben consultar
     */
    public function asignarHijas(IAModulo $modulo, array $hijaIds): void
    {
        foreach (IAHija::with('secciones')->get() as $hija) {
            if (!self::conversa($hija)) {
                continue;
            }
            $acceso = $this->acceso($hija);
            $quiere = in_array($hija->id, $hijaIds, true) && self::asignable($hija, $modulo->slug);
            $tiene = $acceso === self::TODOS || in_array($modulo->slug, $acceso, true);
            if ($quiere === $tiene) {
                continue;
            }
            $lista = $acceso === self::TODOS ? $this->lista()->keys()->all() : $acceso;
            $lista = $quiere ? [...$lista, $modulo->slug] : array_values(array_diff($lista, [$modulo->slug]));
            $hija->update(['modulos' => $this->normalizar($hija, $lista), 'updated_by' => auth()->id()]);
        }
        self::olvidar();
        Orquestador::olvidar();
    }

    /**
     * Los módulos para la pantalla, con qué lee la IA de cada uno y qué hijas lo consultan.
     *
     * @return array<int, array<string, mixed>>
     */
    public function paraPantalla(): array
    {
        $hijas = IAHija::with('secciones')->orderByDesc('de_fabrica')->orderBy('nombre')->get()->filter(fn ($h) => self::conversa($h));
        $permitidos = $hijas->mapWithKeys(fn ($h) => [$h->id => $this->permitidos($h)]);
        $acceso = $hijas->mapWithKeys(fn ($h) => [$h->id => $this->acceso($h)]);

        return $this->lista()->values()->map(function (IAModulo $m) use ($hijas, $permitidos, $acceso) {
            $lector = self::lector($m->slug);

            return [
                'id' => $m->id,
                'slug' => $m->slug,
                'nombre' => $m->nombre,
                'nivel' => $m->nivel,
                'incluido' => (bool) $m->incluido,
                'notas' => (string) $m->notas,
                'lectura' => $lector ? ['titulo' => $lector->titulo(), 'descripcion' => $lector->descripcion()] : null,
                // Las que lo consultan de verdad, y las que lo tienen marcado (aunque su nivel no alcance).
                'hijas' => $hijas->filter(fn ($h) => in_array($m->slug, $permitidos[$h->id], true))->pluck('id')->values(),
                'marcado_por' => $hijas->filter(fn ($h) => $acceso[$h->id] === self::TODOS || in_array($m->slug, $acceso[$h->id], true))->pluck('id')->values(),
                // Solo si alguien lo guardó (al entrar a la base no cuenta).
                'actualizado' => $m->updated_by ? $m->updated_at?->toIso8601String() : null,
            ];
        })->all();
    }

    /** Lo que lee la IA de este módulo ahora mismo, para «Ver qué lee» (sin datos de ningún cliente). */
    public function vistaPrevia(IAModulo $modulo): array
    {
        $lector = self::lector($modulo->slug);
        if (!$lector) {
            return [
                'titulo' => $modulo->nombre,
                'descripcion' => 'JARVIS lo consulta por las pantallas del sistema, siempre con los permisos de quien le pregunta. Las IAs que hablan con clientes todavía no tienen lectura de este módulo.',
                'texto' => '',
            ];
        }
        // De un módulo por cliente no se muestra ninguna cuenta: lo que recibe cuando no sabe con quién habla.
        $porCliente = $modulo->nivel === 'clientes';
        $texto = (string) $lector->leer(['cliente_id' => null, 'consulta' => '', 'canal' => 'whatsapp']);
        $notas = trim((string) $modulo->notas);

        return [
            'titulo' => $lector->titulo(),
            'descripcion' => $lector->descripcion(),
            'texto' => trim($texto) . ($notas !== '' ? "\nLo que el equipo dice de esto: {$notas}" : ''),
            'por_cliente' => $porCliente,
        ];
    }

    public static function lector(string $slug): ?LectorModulo
    {
        $clase = config("ia_hijas.modulos.lectores.{$slug}");
        if (!is_string($clase) || !class_exists($clase)) {
            return null;
        }
        $lector = app($clase);

        return $lector instanceof LectorModulo ? $lector : null;
    }

    /**
     * Lo que la hija lee de un módulo, en vivo, o null si no lo tiene permitido o no hay nada que
     * decir. Nunca lanza: si algo falla, la IA sigue sin esos datos.
     *
     * @param array{cliente_id?: ?int, consulta?: string} $contexto
     */
    public function leer(IAHija $hija, string $slug, array $contexto = []): ?string
    {
        if (!$this->permite($hija, $slug) || !($lector = self::lector($slug))) {
            return null;
        }
        try {
            $texto = $lector->leer($contexto + ['canal' => $hija->canal, 'cliente_id' => null, 'consulta' => '']);
        } catch (\Throwable $e) {
            Log::warning('[Base de conocimiento] no se pudo leer el módulo', ['modulo' => $slug, 'hija' => $hija->slug, 'error' => $e->getMessage()]);

            return null;
        }
        if ($texto === null || trim($texto) === '') {
            return null;
        }
        $notas = trim((string) $this->lista()->get($slug)?->notas);

        return trim($texto) . ($notas !== '' ? "\nLo que el equipo dice de esto: {$notas}" : '');
    }

    /**
     * Todo lo que la hija lee en vivo de sus módulos, para su contexto. Vacío si no tiene ninguno
     * con lector.
     *
     * @param array{cliente_id?: ?int, consulta?: string} $contexto
     */
    public function datos(IAHija $hija, array $contexto = []): string
    {
        $secciones = [];
        foreach ($this->conLector($hija) as $slug) {
            $texto = $this->leer($hija, $slug, $contexto);
            if ($texto !== null) {
                $secciones[] = '## ' . self::lector($slug)->titulo() . "\n" . $texto;
            }
        }
        if (!$secciones) {
            return '';
        }

        return "# Datos del sistema (en vivo)\n"
            . "Vienen de los módulos que puedes consultar. De lo que no esté aquí no tienes datos: no lo inventes; ofrece que una persona del equipo lo revise.\n\n"
            . implode("\n\n", $secciones);
    }

    /**
     * Módulos permitidos que tienen lector, los de clientes primero.
     *
     * @return array<int, string>
     */
    public function conLector(IAHija $hija): array
    {
        $lista = $this->lista();
        $slugs = array_values(array_filter($this->permitidos($hija), fn ($s) => self::lector($s) !== null));
        usort($slugs, fn ($a, $b) => (IAConocimiento::NIVELES[$lista->get($b)?->nivel] ?? 0) <=> (IAConocimiento::NIVELES[$lista->get($a)?->nivel] ?? 0) ?: strcmp($a, $b));

        return $slugs;
    }
}
