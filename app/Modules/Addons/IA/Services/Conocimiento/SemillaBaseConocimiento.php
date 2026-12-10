<?php

namespace App\Modules\Addons\IA\Services\Conocimiento;

use App\Modules\Addons\IA\Models\IAConocimiento;
use App\Modules\Addons\IA\Models\IAHija;
use App\Modules\Addons\IA\Models\IAHijaSeccion;
use App\Modules\Addons\IA\Models\IAPadre;
use App\Modules\Addons\IA\Services\IA;
use App\Modules\Addons\IA\Services\IANoConfigurada;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Lo de fábrica de la Base de conocimiento. Corre en la migración de cada servidor, así que toma
 * lo que ESE servidor tiene (prod y dev tienen asignaciones y conocimiento distintos).
 *
 * 1. IA padre con lo de config('ia_hijas.padre').
 * 2. Hijas de fábrica. Cada sección que hoy funciona queda con su hija y el MISMO proveedor y
 *    modelo que ya usaba (si dos secciones de la misma hija usaban modelos distintos, la segunda
 *    se va a una copia de la hija con ese modelo). La que hoy no tiene IA se queda sin hija: sigue
 *    sin funcionar, igual que antes. Todas nacen con «usar la base de conocimiento» apagado.
 * 3. Conocimiento: fichas básicas, las guías de JARVIS, la base de María y el conocimiento del
 *    agente de Marketing.
 *
 * Se puede correr varias veces: no duplica hijas, secciones ni fichas.
 */
class SemillaBaseConocimiento
{
    public const POR = 'Instalación (de fábrica)';

    /** Quién queda en el historial de las fichas que cambia la sincronización de las guías. */
    public const POR_SINCRONIZACION = 'asistente:aprender';

    private const FICHAS = [
        ['tema' => 'meganet', 'titulo' => 'Quiénes somos', 'nivel' => 'publico', 'siempre' => true,
            'contenido' => 'Meganet Telecomunicaciones es un proveedor de internet por fibra óptica en México. Los clientes pagan una mensualidad por su servicio; los planes y precios vigentes están en el sistema.'],
        ['tema' => 'planes', 'titulo' => 'Planes y precios', 'nivel' => 'publico', 'siempre' => true,
            'contenido' => 'Los planes y precios vigentes los da el sistema en el momento. Nunca uses otros precios ni prometas promociones que no estén ahí. Si no tienes la lista, di que un asesor le informa.'],
        ['tema' => 'privacidad', 'titulo' => 'Datos de los clientes', 'nivel' => 'clientes', 'siempre' => true,
            'contenido' => 'Los datos de una cuenta (saldo, servicios, pagos, domicilio) solo se le dan a su titular, ya identificado por el sistema. Si alguien pregunta por la cuenta de otra persona, no la des y ofrece que el titular se comunique.'],
    ];

    public function __construct(private GestorConocimiento $gestor = new GestorConocimiento())
    {
    }

    /** @return array<string, mixed> resumen de lo hecho (para la salida de la migración) */
    public function sembrar(): array
    {
        IA::olvidarHayHijas();
        Orquestador::olvidar();

        IAPadre::actual();
        $hijas = $this->sembrarHijas();
        $fichas = $this->sembrarFichasBasicas()
            + $this->sincronizarGuiasJarvis()
            + $this->importarMaria()
            + $this->importarMarketing();

        return ['hijas' => $hijas, 'fichas' => $fichas];
    }

    /** @return array<string, string[]> hija => secciones asignadas */
    public function sembrarHijas(): array
    {
        $resultado = [];
        foreach ((array) config('ia_hijas.fabrica', []) as $slug => $def) {
            $hija = IAHija::where('slug', $slug)->first() ?? IAHija::create([
                'slug' => $slug,
                'nombre' => $def['nombre'],
                'descripcion' => $def['descripcion'] ?? null,
                'canal' => $def['canal'] ?? 'interno',
                'nivel' => $def['nivel'] ?? 'interno',
                'personalidad' => $def['personalidad'] ?? null,
                'instrucciones' => $this->instruccionesIniciales($slug, (string) ($def['instrucciones'] ?? '')),
                'usar_conocimiento' => false,
                'activa' => true,
                'de_fabrica' => true,
            ]);
            if ($slug === 'marketing_whatsapp' && !trim((string) $hija->personalidad)) {
                $hija->update(['personalidad' => $this->personaMarketing()]);
            }

            $resultado[$hija->nombre] = $this->asignarSecciones($hija, (array) ($def['secciones'] ?? []));

            $nuevas = array_values(array_filter((array) ($def['secciones_nuevas'] ?? []), fn ($c) => !IAHijaSeccion::where('clave', $c)->exists()));
            $fresca = $hija->fresh();
            if ($nuevas && $fresca->api_integration_id && $fresca->modelo) {
                foreach ($nuevas as $clave) {
                    IAHijaSeccion::create(['clave' => $clave, 'ia_hija_id' => $hija->id]);
                    $resultado[$hija->nombre][] = $clave;
                }
            }
        }
        Orquestador::olvidar();

        return $resultado;
    }

    /**
     * Pasa a la hija las secciones que hoy funcionan, con el proveedor y modelo de hoy.
     *
     * @return string[] claves asignadas
     */
    private function asignarSecciones(IAHija $hija, array $claves): array
    {
        $chat = [];
        $voz = [];
        foreach ($claves as $clave) {
            if (IAHijaSeccion::where('clave', $clave)->exists() || !IA::modulo($clave)) {
                continue;
            }
            try {
                [$modelo, $integracion] = IA::resolverPorAsignacion($clave);
            } catch (IANoConfigurada) {
                continue; // hoy no funciona: se queda sin hija
            }
            $esVoz = in_array('voz', (array) (IA::modulo($clave)['requiere'] ?? []), true);
            if ($esVoz) {
                $voz[$clave] = ['integracion' => $integracion->id, 'modelo' => $modelo];
            } else {
                $chat["{$integracion->id}|{$modelo}"][] = $clave;
            }
        }

        $asignadas = [];
        uasort($chat, fn ($a, $b) => count($b) <=> count($a));
        $principal = true;
        foreach ($chat as $llave => $grupo) {
            [$integracionId, $modelo] = explode('|', $llave, 2);
            $destino = $hija;
            if ($principal) {
                $hija->update(['api_integration_id' => (int) $integracionId, 'modelo' => $modelo]);
                $principal = false;
            } else {
                $destino = $this->copiaConModelo($hija, (int) $integracionId, $modelo);
            }
            foreach ($grupo as $clave) {
                IAHijaSeccion::create(['clave' => $clave, 'ia_hija_id' => $destino->id]);
                $asignadas[] = $clave;
            }
        }

        foreach ($voz as $clave => $v) {
            $campo = (IA::modulo($clave)['audio'] ?? 'habla') === 'oido' ? 'modelo_oido' : 'modelo_voz';
            $cambios = [$campo => $v['modelo']];
            if (!$hija->voz_api_integration_id) {
                $cambios['voz_api_integration_id'] = $v['integracion'];
            }
            $hija->update($cambios);
            IAHijaSeccion::create(['clave' => $clave, 'ia_hija_id' => $hija->id]);
            $asignadas[] = $clave;
        }

        return $asignadas;
    }

    private function copiaConModelo(IAHija $hija, int $integracionId, string $modelo): IAHija
    {
        $slug = Str::limit($hija->slug . '_' . Str::slug($modelo, '_'), 60, '');
        $copia = IAHija::where('slug', $slug)->first();
        if ($copia) {
            return $copia;
        }

        return IAHija::create(array_merge($hija->only([
            'nombre', 'descripcion', 'canal', 'nivel', 'personalidad', 'instrucciones', 'capacidades',
        ]), [
            'slug' => $slug,
            'nombre' => mb_substr("{$hija->nombre} · {$modelo}", 0, 120),
            'api_integration_id' => $integracionId,
            'modelo' => $modelo,
            'usar_conocimiento' => false,
            'activa' => true,
            'de_fabrica' => true,
        ]));
    }

    private function instruccionesIniciales(string $slug, string $porDefecto): string
    {
        if ($slug === 'maria' && Schema::hasTable('ia_bot_config')) {
            $propia = trim((string) DB::table('ia_bot_config')->value('system_prompt'));
            if ($propia !== '') {
                return $propia;
            }
        }

        return $porDefecto;
    }

    private function personaMarketing(): string
    {
        if (!Schema::hasTable('marketing_ai_agent_configs')) {
            return '';
        }

        return trim((string) DB::table('marketing_ai_agent_configs')->where('active', true)->whereNotNull('persona')->value('persona'));
    }

    private function sembrarFichasBasicas(): array
    {
        $n = 0;
        foreach (self::FICHAS as $f) {
            $n += $this->asegurar($f + ['origen' => 'fabrica', 'fuente' => 'Meganet (de fábrica)']) ? 1 : 0;
        }

        return ['basicas' => $n];
    }

    /**
     * Las guías de JARVIS (resources/asistente/guia) como fichas de nivel interno, una por
     * sección. Lo corre también `asistente:aprender` al regenerar: actualiza las que cambiaron y
     * quita las que ya no están. Una ficha que alguien editó en pantalla pasa a «manual» y ya no
     * se toca aquí. Si una sección que la sincronización quitó vuelve a salir (la IA cambia un
     * título y luego lo regresa), su ficha regresa con el texto de hoy; la que borró una persona
     * en pantalla se queda borrada (#2372).
     *
     * @param  string|null  $raiz  carpeta de las guías (las pruebas usan una propia)
     */
    public function sincronizarGuiasJarvis(?string $raiz = null): array
    {
        $raiz ??= resource_path('asistente/guia');
        $archivos = array_merge(glob("{$raiz}/*.md") ?: [], glob("{$raiz}/modulos/*.md") ?: []);
        $creadas = 0;
        $revividas = 0;
        $vigentes = [];

        foreach ($archivos as $archivo) {
            $nombre = basename($archivo, '.md');
            if (str_starts_with($nombre, '_')) {
                continue;
            }
            $relativa = str_replace(dirname($raiz) . '/', '', $archivo);
            $fuente = "JARVIS · {$relativa}";
            $tema = str_replace('-', ' ', $nombre);
            $texto = trim(preg_replace('/^<!--.*?-->\s*/s', '', (string) file_get_contents($archivo)));

            foreach (self::secciones($texto, $tema) as $seccion) {
                $vigentes[] = $fuente . '|' . $seccion['titulo'];
                $ficha = IAConocimiento::withTrashed()->where('fuente', $fuente)->where('titulo', $seccion['titulo'])->first();
                if (!$ficha) {
                    $this->gestor->crear([
                        'tema' => $tema, 'titulo' => $seccion['titulo'], 'contenido' => $seccion['contenido'],
                        'nivel' => 'interno', 'origen' => 'documentacion', 'fuente' => $fuente,
                    ], null, self::POR);
                    $creadas++;
                } elseif ($ficha->trashed()) {
                    if ($ficha->origen === 'documentacion' && $this->laQuitoLaSincronizacion($ficha)) {
                        $this->gestor->revivir($ficha, ['contenido' => $seccion['contenido']], null, self::POR_SINCRONIZACION);
                        $revividas++;
                    }
                } elseif ($ficha->origen === 'documentacion' && $ficha->contenido !== $seccion['contenido']) {
                    $this->gestor->actualizar($ficha, ['contenido' => $seccion['contenido']], null, self::POR_SINCRONIZACION);
                }
            }
        }

        $quitadas = 0;
        IAConocimiento::where('origen', 'documentacion')->where('fuente', 'like', 'JARVIS · %')->get()
            ->each(function (IAConocimiento $f) use ($vigentes, &$quitadas) {
                if (!in_array($f->fuente . '|' . $f->titulo, $vigentes, true)) {
                    $this->gestor->borrar($f, null, self::POR_SINCRONIZACION);
                    $quitadas++;
                }
            });

        return ['guias_jarvis' => $creadas, 'guias_revividas' => $revividas, 'guias_quitadas' => $quitadas];
    }

    /** ¿La última baja de la ficha fue de esta sincronización (y no de una persona en pantalla)? */
    private function laQuitoLaSincronizacion(IAConocimiento $ficha): bool
    {
        $baja = $ficha->versiones()->where('accion', 'borrada')->first();

        return $baja !== null && $baja->user_id === null && $baja->por === self::POR_SINCRONIZACION;
    }

    /**
     * Parte una guía en secciones: por títulos «## »; si no tiene, por viñetas «- **Tema:**»;
     * si tampoco, la guía entera. Cada sección con tope de 4,000 caracteres.
     *
     * @return array<int, array{titulo: string, contenido: string}>
     */
    public static function secciones(string $texto, string $tema): array
    {
        $texto = trim($texto);
        if ($texto === '') {
            return [];
        }
        $titulo = preg_match('/^#\s+(.+)$/m', $texto, $m) ? trim($m[1]) : Str::ucfirst($tema);
        $salida = [];

        if (preg_match_all('/^##\s+(.+)$/m', $texto, $h, PREG_OFFSET_CAPTURE) && count($h[0]) > 0) {
            $intro = trim(preg_replace('/^#\s+.+$/m', '', substr($texto, 0, $h[0][0][1])));
            if (mb_strlen($intro) > 40) {
                $salida[] = ['titulo' => $titulo, 'contenido' => $intro];
            }
            foreach ($h[0] as $i => $cabecera) {
                $inicio = $cabecera[1] + strlen($cabecera[0]);
                $fin = $h[0][$i + 1][1] ?? strlen($texto);
                $cuerpo = trim(substr($texto, $inicio, $fin - $inicio));
                if ($cuerpo !== '') {
                    $salida[] = ['titulo' => trim($h[1][$i][0]), 'contenido' => $cuerpo];
                }
            }
        } elseif (preg_match_all('/^- \*\*(.+?)\*\*:?/m', $texto, $v, PREG_OFFSET_CAPTURE) && count($v[0]) > 1) {
            foreach ($v[0] as $i => $vineta) {
                $fin = $v[0][$i + 1][1] ?? strlen($texto);
                $salida[] = [
                    'titulo' => rtrim(trim($v[1][$i][0]), ':'),
                    'contenido' => trim(substr($texto, $vineta[1], $fin - $vineta[1])),
                ];
            }
        } else {
            $salida[] = ['titulo' => $titulo, 'contenido' => trim(preg_replace('/^#\s+.+$/m', '', $texto, 1))];
        }

        $usados = [];
        foreach ($salida as &$s) {
            $s['titulo'] = mb_substr(trim(str_replace(['**', '`'], '', $s['titulo'])), 0, 180) ?: Str::ucfirst($tema);
            if (isset($usados[$s['titulo']])) {
                $s['titulo'] = mb_substr($s['titulo'], 0, 170) . ' (' . (++$usados[$s['titulo']]) . ')';
            } else {
                $usados[$s['titulo']] = 1;
            }
            if (mb_strlen($s['contenido']) > 4000) {
                $s['contenido'] = rtrim(mb_substr($s['contenido'], 0, 3999)) . '…';
            }
        }

        return $salida;
    }

    private function importarMaria(): array
    {
        if (!Schema::hasTable('ia_bot_knowledge_base')) {
            return ['maria' => 0];
        }
        $n = 0;
        foreach (DB::table('ia_bot_knowledge_base')->orderBy('id')->get() as $kb) {
            $pasos = json_decode((string) ($kb->solution_steps ?? ''), true);
            $pasos = is_array($pasos) ? array_values(array_filter(array_map(fn ($p) => trim((string) $p), $pasos))) : [];
            $contenido = $pasos
                ? "Pasos para ayudar:\n" . implode("\n", array_map(fn ($p, $i) => ($i + 1) . ". {$p}", $pasos, array_keys($pasos)))
                : '';
            if (!empty($kb->escalate_if_fails)) {
                $contenido .= ($contenido !== '' ? "\n" : '') . 'Si no se resuelve, pasar con una persona del equipo.';
            }
            if (trim((string) $kb->problem) === '' || $contenido === '') {
                continue;
            }
            $n += $this->asegurar([
                'tema' => (string) ($kb->category ?: 'soporte'),
                'titulo' => (string) $kb->problem,
                'contenido' => $contenido,
                'nivel' => 'clientes',
                'origen' => 'fabrica',
                'fuente' => "María · base de conocimiento #{$kb->id}",
            ]) ? 1 : 0;
        }

        return ['maria' => $n];
    }

    private function importarMarketing(): array
    {
        if (!Schema::hasTable('marketing_ai_agent_configs')) {
            return ['marketing' => 0];
        }
        $n = 0;
        foreach (DB::table('marketing_ai_agent_configs')->whereNotNull('knowledge_base')->get() as $cfg) {
            $texto = trim((string) $cfg->knowledge_base);
            if ($texto === '') {
                continue;
            }
            $n += $this->asegurar([
                'tema' => 'marketing',
                'titulo' => 'Conocimiento del agente «' . ($cfg->name ?: "#{$cfg->id}") . '»',
                'contenido' => $texto,
                'nivel' => 'publico',
                'origen' => 'fabrica',
                'fuente' => "Agente de Marketing #{$cfg->id}",
            ]) ? 1 : 0;
        }

        return ['marketing' => $n];
    }

    /** Crea la ficha si no hay otra con la misma fuente y título (aunque se haya borrado). */
    private function asegurar(array $datos): bool
    {
        $existe = IAConocimiento::withTrashed()->where('fuente', $datos['fuente'])->where('titulo', mb_substr($datos['titulo'], 0, 190))->exists();
        if ($existe) {
            return false;
        }
        $this->gestor->crear($datos, null, self::POR);

        return true;
    }
}
