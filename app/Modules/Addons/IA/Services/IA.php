<?php

namespace App\Modules\Addons\IA\Services;

use App\Models\Core\ApiIntegration;
use App\Models\Core\ApiIntegrationProvider;
use App\Modules\Addons\IA\Models\IAAsignacion;
use App\Modules\Addons\IA\Models\IAHija;
use App\Modules\Addons\IA\Models\IAHijaSeccion;
use App\Modules\Addons\IA\Models\IAProveedor;
use App\Services\Core\ApiIntegrationService;
use Illuminate\Support\Str;

/**
 * Punto único para que cualquier módulo use "su" IA.
 *
 *   $r = IA::enviar('whatsapp.ventas', $texto, [], $system, $historial, ['max_tokens' => 800]);
 *   $datos = IA::json($r['texto']);
 *
 * 2026-12-03: fuera del Circuito, cada clave la atiende una IA HIJA (Asistente IA → Base de
 * conocimiento), que lleva integración y modelo; sin hija no hay IA. Lo de abajo (asignación por
 * clave e IA general del grupo) queda solo para el Circuito.
 *
 * Qué IA usa cada módulo se decide en Integraciones → "Módulos IA": la clave
 * apunta a una integración de IA del Hub (la llave) + modelo. El protocolo
 * (claude/openai/openai_compatible/gemini) y las capacidades salen del catálogo
 * de proveedores del Hub.
 *
 * Cada módulo (grupo del catálogo) puede tener una IA GENERAL (clave
 * "grupo:<slug>"): la usan todas sus funciones que no tengan una propia. Una
 * función puede tener propia la integración y el modelo, o solo el modelo (y la
 * integración la toma de la general). Sin propia ni general no hay IA: se lanza
 * IANoConfigurada con un mensaje claro (decisión de Irving 2026-10-02, sin
 * respaldo implícito).
 */
class IA
{
    /** Modelo con el que el Hub prueba una llave nueva, por protocolo (barato y disponible en cualquier cuenta). */
    public const MODELO_PRUEBA = [
        'claude' => 'claude-haiku-4-5-20251001',
        'openai' => 'gpt-4o-mini',
        'gemini' => 'gemini-2.5-flash',
    ];

    /**
     * Arma el proveedor (en memoria, no se guarda) para la clave del módulo.
     */
    public static function proveedorPara(string $clave): IAProveedor
    {
        [$modelo, $integracion, $catalogo] = self::resolver($clave);

        return self::armarProveedor($integracion, $catalogo, $modelo);
    }

    /** Proveedor en memoria a partir de una integración del Hub + modelo. */
    protected static function armarProveedor(ApiIntegration $integracion, ApiIntegrationProvider $catalogo, string $modelo): IAProveedor
    {
        $proveedor = new IAProveedor([
            'nombre' => $integracion->name,
            'driver' => $catalogo->driver,
            'endpoint_url' => data_get($integracion->config, 'endpoint') ?: null,
            'modelo_default' => $modelo,
            'soporta_imagenes' => $catalogo->soporta_imagenes,
            'config_extra' => [
                'hub_integracion' => $integracion->slug,
                'soporta_pdf' => $catalogo->soporta_pdf,
            ],
            'activo' => true,
        ]);
        $proveedor->setRelation('integracionHub', $integracion);

        return $proveedor;
    }

    /**
     * Llave, URL base y modelo de la IA asignada, para los módulos que no
     * conversan (voz: texto a voz y voz a texto, API de audio de OpenAI).
     * Se resuelve en CADA llamada: cambiar la llave en Integraciones aplica de
     * inmediato, también en procesos que corren días (el bot de voz).
     *
     * @return array{llave:?string, base:string, modelo:string, integracion:ApiIntegration, proveedor:string}
     */
    public static function credencialesPara(string $clave): array
    {
        [$modelo, $integracion] = self::resolver($clave);

        return [
            'llave'       => $integracion->value,
            'base'        => self::baseOpenAI(data_get($integracion->config, 'endpoint')),
            'modelo'      => $modelo,
            'integracion' => $integracion,
            'proveedor'   => $integracion->name,
        ];
    }

    /**
     * URL base de una API estilo OpenAI ("…/v1") a partir del endpoint guardado
     * en la integración, que es la URL completa de chat ("…/v1/chat/completions").
     */
    public static function baseOpenAI(?string $endpoint): string
    {
        if (!$endpoint) {
            return 'https://api.openai.com/v1';
        }
        return rtrim(preg_replace('#/chat/completions/?$#', '', trim($endpoint)), '/');
    }

    /**
     * Modelo + integración + catálogo que usa la función, o IANoConfigurada con
     * el motivo exacto. Lo comparten proveedorPara(), credencialesPara() y la
     * pantalla. Orden: lo propio de la función y, lo que no tenga propio, de la
     * IA general de su módulo. Las funciones con modelos propios (voz) no toman
     * el modelo de chat de la general: usan el suyo o el primero de su lista.
     *
     * @return array{0:string, 1:ApiIntegration, 2:ApiIntegrationProvider, 3:string} el 4º es el origen: 'propia' | 'general'
     */
    protected static function resolver(string $clave): array
    {
        return self::usaAsignacion($clave) ? self::resolverPorAsignacion($clave) : self::resolverPorHija($clave);
    }

    /**
     * ¿La clave sigue con la asignación de Integraciones → Módulos IA? Solo el Circuito (y las IA
     * generales de grupo) y, mientras la base no tenga las tablas de hijas, todas (deploy a medias).
     */
    public static function usaAsignacion(string $clave): bool
    {
        if (str_starts_with($clave, 'circuito.') || str_starts_with($clave, 'grupo:')
            || (self::modulo($clave)['grupo'] ?? null) === 'Circuito') {
            return true;
        }

        return !self::hayHijas();
    }

    private static ?bool $hayHijas = null;

    /** Las tablas de la Base de conocimiento existen (se revisa una vez por proceso). */
    public static function hayHijas(): bool
    {
        // Solo se recuerda el «sí»: un proceso largo (colas, servicio de voz) que arrancó antes de
        // la migración tiene que darse cuenta en cuanto existan las tablas.
        if (self::$hayHijas !== true) {
            try {
                self::$hayHijas = \Illuminate\Support\Facades\Schema::hasTable('ia_hija_secciones');
            } catch (\Throwable) {
                return false;
            }
        }

        return self::$hayHijas;
    }

    /** Solo para pruebas y para la migración que crea las tablas. */
    public static function olvidarHayHijas(): void
    {
        self::$hayHijas = null;
    }

    /**
     * 2026-12-03 (Base de conocimiento): la sección la atiende una IA hija, que lleva proveedor y
     * modelo. Sin hija la sección no funciona (decisión de Irving). Las de voz toman la integración
     * de voz de la hija (o la principal) y su modelo de oído o de habla; sin modelo, el primero de
     * la lista de la clave, como hacían con la IA general.
     *
     * @return array{0:string, 1:ApiIntegration, 2:ApiIntegrationProvider, 3:string}
     */
    protected static function resolverPorHija(string $clave): array
    {
        $modulo = self::modulo($clave) ?? [];
        $nombreModulo = $modulo['nombre'] ?? $clave;
        $configurar = 'Asígnala en Asistente IA → Base de conocimiento → Hijas.';

        $hija = IAHijaSeccion::with(['hija.integracion', 'hija.integracionVoz'])->where('clave', $clave)->first()?->hija;
        if (!$hija) {
            throw new IANoConfigurada("«{$nombreModulo}» no tiene una IA hija asignada. {$configurar}");
        }
        if (!$hija->activa) {
            throw new IANoConfigurada("La IA «{$hija->nombre}», que atiende «{$nombreModulo}», está apagada. Enciéndela o asigna otra en Asistente IA → Base de conocimiento → Hijas.");
        }

        if (in_array('voz', (array) ($modulo['requiere'] ?? []), true)) {
            $integracion = $hija->integracionVoz ?? $hija->integracion;
            $modelo = ($modulo['audio'] ?? 'habla') === 'oido' ? $hija->modelo_oido : $hija->modelo_voz;
            $modelo = $modelo ?: ($modulo['modelos'][0] ?? null);
            $falta = 'de voz';
        } else {
            $integracion = $hija->integracion;
            $modelo = $hija->modelo;
            $falta = '';
        }
        if (!$integracion) {
            throw new IANoConfigurada(trim("La IA «{$hija->nombre}» no tiene proveedor {$falta}") . ". Elígelo en Asistente IA → Base de conocimiento → Hijas.");
        }
        if (!trim((string) $modelo)) {
            throw new IANoConfigurada("La IA «{$hija->nombre}» no tiene modelo. Elígelo en Asistente IA → Base de conocimiento → Hijas.");
        }

        $catalogo = ApiIntegrationProvider::where('slug', $integracion->provider)->first();
        $problema = self::problemaDeIntegracion($integracion, $catalogo, $modulo, $nombreModulo);
        if ($problema) {
            throw new IANoConfigurada(str_replace('Configúralo en Integraciones → Módulos IA.', "Revisa la IA «{$hija->nombre}» en Asistente IA → Base de conocimiento.", $problema));
        }

        return [(string) $modelo, $integracion, $catalogo, 'hija'];
    }

    /**
     * Proveedor en memoria con la integración y el modelo de una hija (botón Probar de la hija,
     * que no pasa por ninguna sección). Lanza IANoConfigurada si a la hija le falta algo.
     */
    public static function proveedorDeHija(IAHija $hija): IAProveedor
    {
        $integracion = $hija->integracion;
        if (!$integracion || !trim((string) $hija->modelo)) {
            throw new IANoConfigurada("La IA «{$hija->nombre}» no tiene proveedor y modelo para conversar.");
        }
        $catalogo = ApiIntegrationProvider::where('slug', $integracion->provider)->first();
        if ($problema = self::problemaDeIntegracion($integracion, $catalogo, [], "la IA «{$hija->nombre}»")) {
            throw new IANoConfigurada($problema);
        }

        return self::armarProveedor($integracion, $catalogo, (string) $hija->modelo);
    }

    /**
     * Botón «Probar» de una hija: un mensaje con su proveedor y modelo y las instrucciones que le
     * arma el Orquestador. El uso se cobra a su integración como «ia.probar».
     */
    public static function probarHija(IAHija $hija, string $mensaje, ?string $systemPrompt): array
    {
        $p = self::proveedorDeHija($hija);
        $r = IAAdaptadorFactory::crear($p)->enviarMensaje([], $mensaje, [], $systemPrompt, ['max_tokens' => 1200, 'timeout' => 90]);
        self::registrarUso($p, 'ia.probar', $r);

        return $r + ['proveedor' => $p->nombre, 'driver' => $p->driver, 'modelo' => $p->modelo_default];
    }

    /** Lo de antes de las hijas: propia de la clave o IA general del grupo. Hoy solo el Circuito. */
    public static function resolverPorAsignacion(string $clave): array
    {
        $modulo = self::modulo($clave) ?? [];
        $nombreModulo = $modulo['nombre'] ?? $clave;
        $grupo = $modulo['grupo'] ?? null;
        $configurar = 'Configúralo en Integraciones → Módulos IA.';

        $propia = IAAsignacion::with('integracion')->where('clave', $clave)->first();

        if ($propia?->api_integration_id) {
            $integracion = $propia->integracion;
            if (!$integracion) {
                throw new IANoConfigurada("«{$nombreModulo}» tenía una IA asignada pero esa integración se borró. {$configurar}");
            }
            $modelo = $propia->modelo;
            $origen = 'propia';
        } else {
            $general = $grupo ? IAAsignacion::with('integracion')->where('clave', self::claveGeneral($grupo))->first() : null;
            if (!$general) {
                $niGeneral = $grupo ? " ni el módulo «{$grupo}» tiene IA general" : '';
                throw new IANoConfigurada("«{$nombreModulo}» no tiene una IA asignada{$niGeneral}. {$configurar}");
            }
            $integracion = $general->integracion;
            if (!$integracion) {
                throw new IANoConfigurada("La integración de la IA general de «{$grupo}» se borró. {$configurar}");
            }
            $modelo = $propia?->modelo ?: (!empty($modulo['modelos']) ? $modulo['modelos'][0] : $general->modelo);
            $origen = 'general';
        }

        $catalogo = ApiIntegrationProvider::where('slug', $integracion->provider)->first();
        $problema = self::problemaDeIntegracion($integracion, $catalogo, $modulo, $nombreModulo);
        if ($problema) {
            throw new IANoConfigurada($origen === 'general'
                ? "{$problema} (Viene de la IA general de «{$grupo}»: ponle una propia o cambia la general.)"
                : $problema);
        }

        return [(string) $modelo, $integracion, $catalogo, $origen];
    }

    /**
     * Qué usa hoy la función, sin lanzar (para la pantalla).
     *
     * Las funciones con `respaldo` en el catálogo (el supervisor del Circuito, #1076) no se apagan
     * sin asignación: siguen con su modelo de ahorro por defecto (`modelos[0]`). La pantalla lo
     * muestra como origen 'por_defecto' en vez de «IA apagada», que sería falso. Si había algo
     * asignado que no sirve, el motivo viaja en `aviso`.
     *
     * @return array{origen:?string, api_integration_id:?int, modelo:?string, problema:?string, aviso?:?string}
     */
    public static function efectivo(string $clave): array
    {
        try {
            [$modelo, $integracion, , $origen] = self::resolver($clave);
            return ['origen' => $origen, 'api_integration_id' => $integracion->id, 'modelo' => $modelo, 'problema' => null,
                'integracion' => $integracion->name];
        } catch (IANoConfigurada $e) {
            $porDefecto = self::modeloPorDefecto($clave);
            if ($porDefecto !== null) {
                $asignada = IAAsignacion::where('clave', $clave)->exists()
                    || IAAsignacion::where('clave', self::claveGeneral((string) (self::modulo($clave)['grupo'] ?? '')))->exists();
                return ['origen' => 'por_defecto', 'api_integration_id' => null, 'modelo' => $porDefecto, 'problema' => null,
                    'aviso' => $asignada ? $e->getMessage() : null];
            }
            return ['origen' => null, 'api_integration_id' => null, 'modelo' => null, 'problema' => $e->getMessage()];
        }
    }

    /**
     * Modelo que se eligió en Integraciones → Módulos IA para la clave, o `$porDefecto`.
     *
     * Para consumidores que NO pasan por los adaptadores: el supervisor del Circuito (#1076) llama
     * directo a Anthropic con ClaudeApiClient, que resuelve la llave por su cuenta. De aquí solo
     * toma el MODELO, así que la asignación tiene que ser de un proveedor que hable el protocolo de
     * Claude; si no lo es, si no hay asignación o si la base no responde, devuelve `$porDefecto`.
     * Nunca lanza: elegir modelo jamás puede tumbar la llamada.
     */
    public static function modeloPara(string $clave, string $porDefecto): string
    {
        try {
            [$modelo, , $catalogo] = self::resolver($clave);
            $modelo = trim((string) $modelo);
            if ($catalogo?->driver === 'claude' && $modelo !== '') {
                return $modelo;
            }
        } catch (\Throwable) {
        }

        return $porDefecto;
    }

    /** Modelo de ahorro de una función con `respaldo` en el catálogo (el primero de `modelos`), o null. */
    public static function modeloPorDefecto(string $clave): ?string
    {
        $modulo = self::modulo($clave) ?? [];
        if (empty($modulo['respaldo'])) {
            return null;
        }
        $primero = $modulo['modelos'][0] ?? null;

        return is_string($primero) && trim($primero) !== '' ? trim($primero) : null;
    }

    /** Clave en ia_asignaciones de la IA general de un módulo (grupo del catálogo). */
    public static function claveGeneral(string $grupo): string
    {
        return 'grupo:' . Str::slug($grupo);
    }

    /**
     * Módulos (grupos) del catálogo que pueden tener IA general.
     *
     * @return array<string, string> slug => nombre
     */
    public static function grupos(): array
    {
        return collect(config('ia_modulos', []))->pluck('grupo')->filter()->unique()
            ->mapWithKeys(fn($g) => [Str::slug($g) => $g])->all();
    }

    /** Claves del catálogo que pertenecen al módulo (grupo). */
    public static function funcionesDe(string $grupo): array
    {
        return collect(config('ia_modulos', []))->filter(fn($m) => ($m['grupo'] ?? null) === $grupo)->keys()->all();
    }

    /**
     * Consulta mínima con la IA general del módulo (botón Probar de la fila
     * general). Lanza IANoConfigurada si no hay general o no sirve.
     *
     * @return array{proveedor:string, modelo:string}
     */
    public static function probarGeneral(string $grupo): array
    {
        $general = IAAsignacion::with('integracion')->where('clave', self::claveGeneral($grupo))->first();
        if (!$general?->integracion) {
            throw new IANoConfigurada("«{$grupo}» no tiene IA general.");
        }
        $catalogo = ApiIntegrationProvider::where('slug', $general->integracion->provider)->first();
        if ($problema = self::problemaDeIntegracion($general->integracion, $catalogo, [], "IA general de «{$grupo}»")) {
            throw new IANoConfigurada($problema);
        }

        $p = self::armarProveedor($general->integracion, $catalogo, (string) $general->modelo);
        $r = IAAdaptadorFactory::crear($p)->enviarMensaje([], 'Responde únicamente con la palabra OK.', [], null, ['max_tokens' => 20, 'reintentos' => 0, 'timeout' => 30]);
        self::registrarUso($p, self::claveGeneral($grupo), $r);

        return ['proveedor' => $p->nombre, 'modelo' => $p->modelo_default];
    }

    /**
     * ¿Por qué esta integración NO sirve para este módulo? Null si sirve.
     * Mismo criterio al asignar (Módulos IA) y al usar (resolver()).
     */
    public static function problemaDeIntegracion(ApiIntegration $integracion, ?ApiIntegrationProvider $catalogo, array $modulo, ?string $nombreModulo = null): ?string
    {
        $nombreModulo ??= $modulo['nombre'] ?? 'el módulo';
        $configurar = 'Configúralo en Integraciones → Módulos IA.';

        if (!$catalogo || $catalogo->type !== 'ia' || !$catalogo->driver) {
            return "El proveedor «{$integracion->provider}» no tiene definido su protocolo de IA. Edítalo en Integraciones → Proveedores.";
        }
        if (!$integracion->active) {
            return "La integración «{$integracion->name}» asignada a «{$nombreModulo}» está inactiva. {$configurar}";
        }
        // Un servidor propio compatible con OpenAI (Ollama) puede no pedir llave, pero sí su URL.
        $compatible = $catalogo->driver === 'openai_compatible';
        if (!$compatible && !$integracion->encrypted_value) {
            return "La integración «{$integracion->name}» asignada a «{$nombreModulo}» no tiene llave. Captúrala en Integraciones.";
        }
        if ($compatible && !data_get($integracion->config, 'endpoint')) {
            return "La integración «{$integracion->name}» no tiene la URL del servicio. Captúrala al editarla en Integraciones.";
        }

        $faltan = self::capacidadesFaltantes($catalogo, (array) ($modulo['requiere'] ?? []));
        if ($faltan) {
            return "«{$catalogo->name}» no soporta " . implode(' ni ', $faltan) . ", que «{$nombreModulo}» necesita. {$configurar}";
        }

        return null;
    }

    /**
     * Módulos (y proveedores del chat /ia) que hoy dependen de esta integración.
     * Sirve para avisar antes de borrarla o desactivarla.
     *
     * @return string[] nombres legibles
     */
    public static function usosDeIntegracion(ApiIntegration $integracion): array
    {
        $grupos = self::grupos();
        $modulos = IAAsignacion::where('api_integration_id', $integracion->id)->pluck('clave')
            ->map(fn($clave) => str_starts_with($clave, 'grupo:')
                ? 'IA general de «' . ($grupos[substr($clave, 6)] ?? substr($clave, 6)) . '»'
                : (self::modulo($clave)['nombre'] ?? $clave));

        $chat = IAProveedor::query()->get(['id', 'nombre', 'config_extra'])
            ->filter(fn($p) => data_get($p->config_extra, 'hub_integracion') === $integracion->slug)
            ->map(fn($p) => "Chat IA: {$p->nombre}");

        return $modulos->merge($chat)->values()->all();
    }

    /**
     * Entrada del catálogo config('ia_modulos') para la clave. Las claves llevan
     * punto ("whatsapp.ventas"), así que NO se puede usar config("ia_modulos.$clave"):
     * Laravel lo interpretaría como niveles anidados y nunca la encontraría.
     */
    public static function modulo(string $clave): ?array
    {
        return config('ia_modulos', [])[$clave] ?? null;
    }

    public static function para(string $clave): IAAdaptadorInterface
    {
        return IAAdaptadorFactory::crear(self::proveedorPara($clave));
    }

    /** ¿El módulo tiene una IA asignada y utilizable? (sin lanzar) */
    public static function configurada(string $clave): bool
    {
        try {
            self::proveedorPara($clave);
            return true;
        } catch (IANoConfigurada) {
            return false;
        }
    }

    /**
     * Envía el mensaje con la IA asignada al módulo. El resultado trae además
     * 'proveedor', 'driver' y 'modelo' realmente usados (para auditoría/costos).
     * El uso y costo se registran en la integración del Hub (feature = clave).
     */
    public static function enviar(string $clave, string $mensaje, array $imagenes = [], ?string $systemPrompt = null, array $historial = [], array $opciones = []): array
    {
        $p = self::proveedorPara($clave);

        $r = IAAdaptadorFactory::crear($p)->enviarMensaje($historial, $mensaje, $imagenes, $systemPrompt, $opciones);

        self::registrarUso($p, $clave, $r);

        return $r + ['proveedor' => $p->nombre, 'driver' => $p->driver, 'modelo' => $p->modelo_default];
    }

    /**
     * Una vuelta de conversación con herramientas (function calling) usando la IA
     * asignada a la clave. Formato neutro (ver IAAdaptadorInterface::conversarConHerramientas):
     * si 'fin' = 'herramientas', el que llama ejecuta $r['llamadas'], agrega el turno
     * del asistente + un turno 'herramienta' por resultado, y vuelve a llamar.
     * Registra uso y costo en el Hub en cada vuelta.
     */
    public static function conversar(string $clave, array $mensajes, ?string $systemPrompt, array $herramientas, array $opciones = []): array
    {
        $p = self::proveedorPara($clave);

        $r = IAAdaptadorFactory::crear($p)->conversarConHerramientas($mensajes, $systemPrompt, $herramientas, $opciones);

        self::registrarUso($p, $clave, $r);

        return $r + ['proveedor' => $p->nombre, 'driver' => $p->driver, 'modelo' => $p->modelo_default];
    }

    /**
     * Extrae JSON de una respuesta de cualquier proveedor: tolera ```json```,
     * texto alrededor y tanto objeto {...} como arreglo [...]. Null si no hay JSON válido.
     */
    public static function json(string $texto): ?array
    {
        $texto = trim($texto);
        $texto = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $texto);

        $directo = json_decode($texto, true);
        if (is_array($directo)) {
            return $directo;
        }

        $inicios = array_filter([strpos($texto, '{'), strpos($texto, '[')], fn($p) => $p !== false);
        if (!$inicios) {
            return null;
        }
        $inicio = min($inicios);
        $cierre = $texto[$inicio] === '{' ? '}' : ']';
        $fin = strrpos($texto, $cierre);
        if ($fin === false || $fin < $inicio) {
            return null;
        }
        $decodificado = json_decode(substr($texto, $inicio, $fin - $inicio + 1), true);
        return is_array($decodificado) ? $decodificado : null;
    }

    /** Uso y costo en la integración del Hub (feature = clave). Best-effort: nunca rompe la llamada. */
    protected static function registrarUso(IAProveedor $p, string $clave, array $r): void
    {
        try {
            $costo = app(IAPricingService::class)->calcularCosto(
                (string) $p->modelo_default, (int) ($r['tokens_input'] ?? 0), (int) ($r['tokens_output'] ?? 0)
            );
            self::registrarUsoIntegracion($p->getRelation('integracionHub'), $clave, $costo);
        } catch (\Throwable) {
        }
    }

    /** Uso con costo ya calculado (módulos de voz, que no cobran por tokens). Best-effort. */
    public static function registrarUsoIntegracion(ApiIntegration $integracion, string $clave, float $costoUsd): void
    {
        try {
            ApiIntegrationService::instance()->trackUsage($integracion, $clave, 1, $costoUsd);
        } catch (\Throwable) {
        }
    }

    /**
     * Traduce el error de un proveedor de IA (el cuerpo que devuelve su API) a
     * algo que entiende quien administra: motivo corto + qué hacer. Lo usan el
     * Hub al validar una llave y el botón "Probar" de Módulos IA.
     *
     * @return array{motivo:string, etiqueta:string, que_hacer:string}
     */
    public static function explicarError(string $error): array
    {
        // El orden importa: "sin saldo" llega con 429 en OpenAI, antes que "límite".
        $casos = [
            ['sin_credito', '/credit balance|insufficient_quota|exceeded your current quota|plans? (&|and) billing|billing_hard_limit/i',
                'La cuenta del proveedor no tiene saldo o agotó su cuota',
                'Recarga saldo en la cuenta del proveedor o asigna otra integración en Módulos IA.'],
            ['llave_invalida', '/invalid[ _-]?(x-)?api[ _-]?key|incorrect api key|api key not valid|API_KEY_INVALID|authentication_error|unauthorized|PERMISSION_DENIED|\b401\b/i',
                'La llave es inválida o fue revocada',
                'Copia de nuevo la llave desde la cuenta del proveedor y guárdala completa en Integraciones.'],
            ['modelo', '/model_not_found|not_found_error|does not exist|is not found|unknown model|invalid model|no such model/i',
                'El modelo no existe o la cuenta no tiene acceso a él',
                'Elige otro modelo en Módulos IA.'],
            ['limite', '/rate.?limit|too many requests|RESOURCE_EXHAUSTED|\b429\b/i',
                'El proveedor está limitando las peticiones (demasiadas seguidas)',
                'Espera un momento y vuelve a intentar; si se repite, sube el límite en la cuenta del proveedor.'],
            ['caida', '/no respondió a tiempo|timed? ?out|overloaded|server error|service unavailable|bad gateway|could not resolve|connection refused|\b50[0-9]\b/i',
                'El proveedor no respondió (caído, saturado o sin conexión)',
                'Vuelve a intentar en unos minutos; si se repite, revisa el estado del proveedor o la URL del servicio.'],
            // Antes que "formato": el mensaje de OpenAI también dice "unsupported"
            ['parametro', '/unsupported (parameter|value)/i',
                'El modelo no acepta uno de los parámetros que manda el sistema',
                'Usa otro modelo por ahora y avisa a sistemas para ajustar el adaptador a este modelo.'],
            ['formato', '/no soporta leer PDF|not supported|unsupported/i',
                'El proveedor no acepta ese tipo de archivo o de petición',
                'Asigna un proveedor que soporte lo que el módulo necesita.'],
        ];

        foreach ($casos as [$motivo, $patron, $etiqueta, $queHacer]) {
            if (preg_match($patron, $error)) {
                return ['motivo' => $motivo, 'etiqueta' => $etiqueta, 'que_hacer' => $queHacer];
            }
        }

        return ['motivo' => 'otro', 'etiqueta' => 'El proveedor devolvió un error', 'que_hacer' => 'Revisa el detalle del error.'];
    }

    /**
     * Capacidades que pide el módulo y el proveedor del catálogo NO tiene.
     * Devuelve etiquetas legibles ("leer PDF", …); vacío = cumple todo.
     */
    public static function capacidadesFaltantes(ApiIntegrationProvider $catalogo, array $requiere): array
    {
        $faltan = [];
        foreach ($requiere as $capacidad) {
            [$ok, $etiqueta] = match ($capacidad) {
                'imagenes' => [$catalogo->soporta_imagenes, 'leer imágenes'],
                'pdf' => [$catalogo->soporta_pdf, 'leer PDF'],
                // Formato neutro de herramientas: claude/openai/gemini sí; compatibles no garantizado
                'herramientas' => [in_array($catalogo->driver, ['claude', 'openai', 'gemini'], true), 'herramientas'],
                // Texto a voz / voz a texto: hoy solo la API de audio de OpenAI
                'voz' => [$catalogo->driver === 'openai', 'voz (texto a voz / voz a texto)'],
                // El supervisor del Circuito llama directo a la API de Anthropic (#1076)
                'anthropic' => [$catalogo->driver === 'claude', 'el protocolo de Claude (Anthropic)'],
                default => [true, $capacidad],
            };
            if (!$ok) {
                $faltan[] = $etiqueta;
            }
        }
        return $faltan;
    }
}
