<?php

namespace App\Modules\Addons\CobranzaBlaster\Services;

use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * El conmutador de una campaña (6-dic, pedido de Irving): al terminar el mensaje se le dicen al
 * cliente sus opciones («Para hablar con un asesor, marque 1…») y, según la tecla, la llamada pasa a
 * un grupo de timbrado o a una extensión, se le leen las promociones o se cuelga.
 *
 * Cómo llega a la central: las opciones viajan como variables de canal en cada llamada (COB_OP_<tecla>
 * y los audios del menú), y el plan de marcado de Campañas (DialplanGeneratorService::planCampanas)
 * las lee. Así un cambio en la campaña vale desde la siguiente llamada sin recargar Asterisk.
 *
 * Guardado en `cobranza_campanas.conmutador`:
 *   {"opciones": [{"tecla": "1", "accion": "grupo", "destino": 3, "frase": "hablar con un asesor"}],
 *    "promociones": "texto propio, o null = las promociones vigentes de la app de clientes"}
 * El destino es el id del grupo o de la extensión (no su número: una extensión puede cambiar de número).
 */
class ConmutadorCampana
{
    /** Lo que puede hacer una tecla, cómo se dice en la pantalla y lo que se le dice al cliente por omisión. */
    public const ACCIONES = [
        'grupo'       => ['label' => 'Pasar a un grupo de timbrado', 'frase' => 'hablar con un asesor'],
        'extension'   => ['label' => 'Pasar a una extensión',        'frase' => 'hablar con un asesor'],
        'promociones' => ['label' => 'Escuchar las promociones',     'frase' => 'escuchar nuestras promociones'],
        'colgar'      => ['label' => 'Colgar',                       'frase' => 'terminar la llamada'],
    ];

    /** En el orden en que se dicen. */
    public const TECLAS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0'];

    public const MAX_FRASE = 120;

    public const MAX_PROMOCIONES_TEXTO = 2000;

    /** Las promociones de la app que se leen como mucho, y cuánto de cada una. */
    public const MAX_PROMOCIONES = 5;
    private const MAX_POR_PROMOCION = 300;

    /** Se dicen con la voz de la campaña; el mismo texto se genera una sola vez (CobranzaTtsService). */
    public const TEXTO_ADIOS = 'Gracias por su atención. Hasta luego.';
    public const TEXTO_NADIE = 'En este momento nadie puede atenderle.';
    public const TEXTO_SIN_PROMOCIONES = 'Por ahora no tenemos promociones.';

    /**
     * Lo que llega del formulario (o lo guardado) limpio, o null si no hay ninguna opción. Una tecla
     * repetida se queda con la primera; lo que no se reconoce se descarta. Pura: probada en tests/Unit.
     *
     * @return array{opciones: array<int, array{tecla: string, accion: string, destino: ?int, frase: string}>, promociones: ?string}|null
     */
    public static function normalizar(mixed $c): ?array
    {
        if (! is_array($c)) {
            return null;
        }

        $porTecla = [];
        foreach ((array) ($c['opciones'] ?? []) as $o) {
            if (! is_array($o)) {
                continue;
            }
            $tecla = trim((string) ($o['tecla'] ?? ''));
            $accion = (string) ($o['accion'] ?? '');
            if (! in_array($tecla, self::TECLAS, true) || ! isset(self::ACCIONES[$accion]) || isset($porTecla[$tecla])) {
                continue;
            }
            $conDestino = in_array($accion, ['grupo', 'extension'], true);
            $destino = $conDestino && is_numeric($o['destino'] ?? null) && (int) $o['destino'] > 0 ? (int) $o['destino'] : null;
            $porTecla[$tecla] = [
                'tecla'   => $tecla,
                'accion'  => $accion,
                'destino' => $destino,
                'frase'   => self::frase($o['frase'] ?? null, $accion),
            ];
        }
        if ($porTecla === []) {
            return null;
        }

        // En el orden del teclado: 1 … 9 y al final 0.
        $opciones = array_values(array_filter(array_map(fn ($t) => $porTecla[$t] ?? null, self::TECLAS)));

        $promociones = trim((string) ($c['promociones'] ?? ''));
        $hayPromociones = in_array('promociones', array_column($opciones, 'accion'), true);

        return [
            'opciones'    => $opciones,
            'promociones' => $hayPromociones && $promociones !== '' ? mb_substr($promociones, 0, self::MAX_PROMOCIONES_TEXTO) : null,
        ];
    }

    /**
     * Lo que se dice de una opción, sin «Para» al principio ni punto al final (se arma «Para …, marque 1»).
     * Vacía = la de siempre de esa acción.
     */
    public static function frase(mixed $frase, string $accion): string
    {
        $f = trim((string) preg_replace('/\s+/u', ' ', (string) $frase));
        $f = (string) preg_replace('/^para\s+/iu', '', $f);
        $f = trim($f, " \t.,;:");
        if ($f === '') {
            return self::ACCIONES[$accion]['frase'] ?? '';
        }

        return mb_substr($f, 0, self::MAX_FRASE);
    }

    /** «Para hablar con un asesor, marque 1. Para escuchar nuestras promociones, marque 2.» Pura. */
    public static function textoMenu(array $opciones): string
    {
        return implode(' ', array_map(
            fn ($o) => 'Para ' . $o['frase'] . ', marque ' . self::teclaParaVoz($o['tecla']) . '.',
            $opciones
        ));
    }

    /** El 0 se dice «cero» (sin esto la voz a veces lo lee «o»). */
    private static function teclaParaVoz(string $tecla): string
    {
        return $tecla === '0' ? 'cero' : $tecla;
    }

    /**
     * Lo que se lee al elegir «Promociones»: el texto propio de la campaña o, si no tiene, las promociones
     * vigentes de la app de clientes (Configuración → Portal cliente → Promociones). Pura.
     *
     * @param array<int, array{titulo: ?string, texto: ?string}> $vigentes
     */
    public static function textoPromociones(?string $propio, array $vigentes): string
    {
        $propio = trim((string) $propio);
        if ($propio !== '') {
            return $propio;
        }

        $partes = [];
        foreach (array_slice($vigentes, 0, self::MAX_PROMOCIONES) as $p) {
            $titulo = self::paraVoz($p['titulo'] ?? '');
            $texto = self::paraVoz($p['texto'] ?? '');
            if (mb_strlen($texto) > self::MAX_POR_PROMOCION) {
                $texto = rtrim(mb_substr($texto, 0, self::MAX_POR_PROMOCION), ' ,;:') . '…';
            }
            $linea = trim($titulo . ($titulo !== '' && $texto !== '' ? ': ' : '') . $texto);
            if ($linea !== '') {
                $partes[] = rtrim($linea, '.…') . '.';
            }
        }
        if ($partes === []) {
            return self::TEXTO_SIN_PROMOCIONES;
        }

        return (count($partes) === 1 ? 'Esta es nuestra promoción. ' : 'Estas son nuestras promociones. ') . implode(' ', $partes);
    }

    /** Sin etiquetas, ligas ni emojis (la voz los leería letra por letra o los diría raro). */
    private static function paraVoz(?string $t): string
    {
        $t = strip_tags((string) $t);
        $t = (string) preg_replace('~https?://\S+|www\.\S+~iu', '', $t);
        $t = (string) preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u', '', $t);

        return trim((string) preg_replace('/\s+/u', ' ', $t));
    }

    /**
     * Las variables de canal de una llamada con este conmutador. Pura: los audios ya generados y los
     * destinos que siguen activos llegan de fuera. Una opción cuyo grupo o extensión ya no está activo
     * no se dice ni se puede marcar (queda en `omitidas`).
     *
     * @param array{menu: string, promociones?: string, adios: string, nadie?: string} $audios
     * @param int[] $gruposActivos
     * @param array<int, string> $extensiones id => número de las extensiones activas
     * @return array{variables: array<string, string>, omitidas: string[]}
     */
    public static function variables(array $opciones, array $audios, array $gruposActivos, array $extensiones): array
    {
        $vars = ['COB_MENU' => $audios['menu'], 'COB_ADIOS' => $audios['adios']];
        $omitidas = [];
        foreach ($opciones as $o) {
            $valor = match ($o['accion']) {
                'grupo'       => in_array((int) $o['destino'], $gruposActivos, true) ? 'grupo:' . (int) $o['destino'] : null,
                'extension'   => isset($extensiones[(int) $o['destino']]) ? 'extension:' . $extensiones[(int) $o['destino']] : null,
                'promociones' => 'promociones',
                'colgar'      => 'colgar',
                default       => null,
            };
            if ($valor === null) {
                $omitidas[] = $o['tecla'];
                continue;
            }
            $vars['COB_OP_' . $o['tecla']] = $valor;
            if ($o['accion'] === 'promociones' && ! empty($audios['promociones'])) {
                $vars['COB_PROMOS'] = $audios['promociones'];
            }
            if (in_array($o['accion'], ['grupo', 'extension'], true) && ! empty($audios['nadie'])) {
                $vars['COB_NADIE'] = $audios['nadie'];
            }
        }

        return ['variables' => $vars, 'omitidas' => $omitidas];
    }

    /** Las opciones que se pueden marcar hoy (sin las de un grupo o extensión que ya no está activo). */
    public static function vigentes(array $opciones, array $gruposActivos, array $extensiones): array
    {
        return array_values(array_filter($opciones, fn ($o) => match ($o['accion']) {
            'grupo'     => in_array((int) $o['destino'], $gruposActivos, true),
            'extension' => isset($extensiones[(int) $o['destino']]),
            default     => true,
        }));
    }

    /**
     * Lo que se le pasa a cada llamada de la campaña: genera (o toma ya generadas) las voces del menú, de
     * las promociones y de la despedida con la voz de la campaña. Sin conmutador, nada.
     *
     * @return array{ok: bool, variables: array<string, string>, error: ?string, omitidas: string[]}
     */
    public function paraLlamar(?array $conmutador, CobranzaTtsService $tts, array $voz): array
    {
        $c = self::normalizar($conmutador);
        if ($c === null) {
            return ['ok' => true, 'variables' => [], 'error' => null, 'omitidas' => []];
        }

        $destinos = $this->destinosActivos();
        $opciones = self::vigentes($c['opciones'], $destinos['grupos'], $destinos['extensiones']);
        $omitidas = array_values(array_diff(array_column($c['opciones'], 'tecla'), array_column($opciones, 'tecla')));
        if ($opciones === []) {
            return ['ok' => true, 'variables' => [], 'error' => null, 'omitidas' => $omitidas];
        }

        $acciones = array_column($opciones, 'accion');
        $textos = ['menu' => self::textoMenu($opciones), 'adios' => self::TEXTO_ADIOS];
        if (in_array('promociones', $acciones, true)) {
            $textos['promociones'] = self::textoPromociones($c['promociones'], $this->promocionesVigentes());
        }
        if (array_intersect(['grupo', 'extension'], $acciones)) {
            $textos['nadie'] = self::TEXTO_NADIE;
        }

        $audios = [];
        foreach ($textos as $clave => $texto) {
            $audios[$clave] = $tts->generateAudioCached('conmutador_' . $clave, $texto, $voz);
            if ($audios[$clave] === '') {
                return ['ok' => false, 'variables' => [], 'omitidas' => $omitidas,
                    'error' => 'No se pudo generar la voz del conmutador' . ($tts->ultimoError() ? ': ' . $tts->ultimoError() : '.')];
            }
        }

        $r = self::variables($opciones, $audios, $destinos['grupos'], $destinos['extensiones']);

        return ['ok' => true, 'variables' => $r['variables'], 'error' => null, 'omitidas' => $omitidas];
    }

    /**
     * Que la central tenga el plan de Campañas que entiende el conmutador (DialplanGeneratorService::
     * planCampanasAlDia): al publicar una versión nadie vuelve a generar el plan a mano. Se revisa como
     * mucho cada 10 minutos; si algo falla se anota y la llamada sale igual (sin opciones, como antes).
     */
    public function asegurarPlan(): void
    {
        // Con la marca en la llave: al cambiar la versión del plan se revisa ya, sin esperar los 10 minutos.
        if (! Cache::add('cobranza:conmutador:plan-revisado:' . md5(DialplanGeneratorService::MARCA_CONMUTADOR), 1, 600)) {
            return;
        }
        try {
            if (! app(DialplanGeneratorService::class)->planCampanasAlDia()) {
                Log::warning('Conmutador de campañas: no se pudo leer el plan de marcado generado para revisar que tenga el conmutador.');
            }
        } catch (Throwable $e) {
            Log::error('Conmutador de campañas: no se pudo volver a generar el plan de marcado: ' . $e->getMessage());
        }
    }

    /**
     * Grupos de timbrado activos (ids) y extensiones activas (id => número). Si VoIP no está, ninguno:
     * las opciones de pasar la llamada no se ofrecen.
     *
     * @return array{grupos: int[], extensiones: array<int, string>}
     */
    public function destinosActivos(): array
    {
        try {
            return [
                'grupos'      => DB::table('voip_grupos_timbrado')->where('activo', true)->pluck('id')->map(fn ($id) => (int) $id)->all(),
                'extensiones' => DB::table('voip_extensiones')->where('activo', true)
                    ->pluck('numero', 'id')->filter(fn ($n) => ctype_digit((string) $n))->map(fn ($n) => (string) $n)->all(),
            ];
        } catch (Throwable $e) {
            Log::warning('Conmutador de campañas: no se pudieron leer los grupos y extensiones de VoIP: ' . $e->getMessage());

            return ['grupos' => [], 'extensiones' => []];
        }
    }

    /**
     * Para el formulario: los grupos activos (con cuántas extensiones) y las extensiones activas, y las
     * promociones que se leerían hoy.
     */
    public function opcionesFormulario(): array
    {
        $grupos = [];
        $extensiones = [];
        try {
            $miembros = DB::table('voip_grupo_extension')->selectRaw('grupo_id, COUNT(*) as n')->groupBy('grupo_id')->pluck('n', 'grupo_id');
            // Al pasar a un grupo, si nadie contesta pasa lo que el grupo tenga como respaldo (no vuelve a
            // las opciones): se le dice al formulario para que lo muestre.
            $grupos = DB::table('voip_grupos_timbrado')->where('activo', true)->orderBy('nombre')->get(['id', 'nombre', 'es_cola', 'destino_fallback'])
                ->map(fn ($g) => ['id' => (int) $g->id, 'nombre' => (string) $g->nombre, 'es_cola' => (bool) $g->es_cola,
                    'miembros' => (int) ($miembros[$g->id] ?? 0), 'si_nadie' => self::siNadieContesta($g->destino_fallback)])->all();
            $extensiones = DB::table('voip_extensiones')->where('activo', true)->orderByRaw('CAST(numero AS UNSIGNED)')->get(['id', 'numero', 'nombre'])
                ->filter(fn ($e) => ctype_digit((string) $e->numero))
                ->map(fn ($e) => ['id' => (int) $e->id, 'numero' => (string) $e->numero, 'nombre' => trim((string) $e->nombre)])->values()->all();
        } catch (Throwable) {
            // Sin VoIP: no hay a dónde pasar la llamada.
        }

        $promos = $this->promocionesVigentes();

        return [
            'acciones'    => collect(self::ACCIONES)->map(fn ($a, $id) => ['id' => $id] + $a)->values()->all(),
            'teclas'      => self::TECLAS,
            'grupos'      => $grupos,
            'extensiones' => $extensiones,
            'promociones' => [
                'titulos' => array_values(array_filter(array_map(fn ($p) => trim((string) $p['titulo']), $promos))),
                'texto'   => self::textoPromociones(null, $promos),
            ],
            'textos'      => ['adios' => self::TEXTO_ADIOS, 'nadie' => self::TEXTO_NADIE],
        ];
    }

    /** Lo que hace un grupo cuando nadie contesta (su respaldo en VoIP → Grupos), dicho para el formulario. */
    public static function siNadieContesta(?string $respaldo): string
    {
        return match ($respaldo) {
            // Como mucho 3 vueltas más (DialplanGeneratorService::VUELTAS_REPETIR); luego regresa a las opciones.
            'repetir' => 'vuelve a timbrar al grupo hasta 3 veces más y luego regresa a las opciones',
            // No hay buzones (12-dic): se le pide dejar un mensaje y queda en la grabación de la llamada.
            'buzon'   => 'le pide dejar un mensaje, que queda en la grabación de la llamada',
            default   => 'cuelga',
        };
    }

    /**
     * Errores de los destinos (grupo o extensión elegidos y activos), con la llave del campo.
     *
     * @return array<string, string>
     */
    public function erroresDestinos(array $c): array
    {
        $destinos = $this->destinosActivos();
        $errores = [];
        foreach ($c['opciones'] as $o) {
            // Por tecla (la pantalla las ordena como quiere; aquí van en el orden del teclado).
            $campo = "conmutador.tecla.{$o['tecla']}";
            if ($o['accion'] === 'grupo') {
                if (! $o['destino']) {
                    $errores[$campo] = "Tecla {$o['tecla']}: elige el grupo de timbrado.";
                } elseif (! in_array($o['destino'], $destinos['grupos'], true)) {
                    $errores[$campo] = "Tecla {$o['tecla']}: ese grupo de timbrado ya no está activo.";
                }
            } elseif ($o['accion'] === 'extension') {
                if (! $o['destino']) {
                    $errores[$campo] = "Tecla {$o['tecla']}: elige la extensión.";
                } elseif (! isset($destinos['extensiones'][$o['destino']])) {
                    $errores[$campo] = "Tecla {$o['tecla']}: esa extensión ya no está activa.";
                }
            }
        }

        return $errores;
    }

    /**
     * Las promociones vigentes de la app de clientes (Portal cliente), en su orden. Sin ese módulo, ninguna.
     *
     * @return array<int, array{titulo: ?string, texto: ?string}>
     */
    public function promocionesVigentes(): array
    {
        try {
            if (! Schema::hasTable('portal_app_promociones')) {
                return [];
            }
            $hoy = now()->toDateString();

            $q = DB::table('portal_app_promociones')->where('activa', true);
            // Quien llama no está identificado: solo las promociones generales, no las de un segmento,
            // estado de pago o servicio (audiencia de la app de clientes 2.0, 19-dic-2026).
            if (Schema::hasColumn('portal_app_promociones', 'segmentos')) {
                $q->whereNull('segmentos')->whereNull('estados_pago')->whereNull('servicios');
            }

            return $q
                ->where(fn ($q) => $q->whereNull('desde')->orWhere('desde', '<=', $hoy))
                ->where(fn ($q) => $q->whereNull('hasta')->orWhere('hasta', '>=', $hoy))
                ->orderBy('orden')->orderByDesc('id')
                ->limit(self::MAX_PROMOCIONES)
                ->get(['titulo', 'texto'])
                ->map(fn ($p) => ['titulo' => $p->titulo, 'texto' => $p->texto])
                ->all();
        } catch (Throwable) {
            return [];
        }
    }
}
