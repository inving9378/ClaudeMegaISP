<?php

namespace App\Modules\Addons\CobranzaBlaster\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamada;
use App\Modules\Addons\CobranzaBlaster\Services\AudienciaCampana;
use App\Modules\Addons\CobranzaBlaster\Services\CalificacionAtencion;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaCampanaService;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaTtsService;
use App\Modules\Addons\CobranzaBlaster\Services\ConmutadorCampana;
use App\Modules\Addons\Talento\Services\CalificacionLlamadasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;

class CampanaController extends Controller
{
    public function __construct(private CobranzaCampanaService $service) {}

    public function index()
    {
        if (! auth()->user()->can('cobranza.view')) {
            abort(403);
        }

        return view('addon-cobranza-blaster::campanas.index', [
            'puedeGestionar' => auth()->user()->can('cobranza.manage'),
            'puedeCortar'    => auth()->user()->can('cobranza.corte.lanzar'),
        ]);
    }

    /**
     * Lista de campañas con búsqueda, filtros, orden y paginación (25-nov: antes solo
     * paginaba). Con `todo=1` regresa todas las que cumplen el filtro (exportar a Excel).
     */
    public function data(Request $request): JsonResponse
    {
        if (! auth()->user()->can('cobranza.view')) {
            return response()->json(['error' => 'No tienes permiso para ver las campañas.'], 403);
        }

        $buscar = trim((string) $request->get('buscar'));
        $tipo   = in_array($request->get('tipo'), CobranzaCampana::TIPOS, true) ? $request->get('tipo') : null;
        $estado = in_array($request->get('estado'), self::ESTADOS_CAMPANA, true) ? $request->get('estado') : null;

        $filtrar = function ($q) use ($buscar, $tipo) {
            if ($buscar !== '') {
                $q->where(fn ($w) => $w->where('c.nombre', 'like', "%{$buscar}%")->orWhere('c.notas', 'like', "%{$buscar}%"));
            }
            if ($tipo) {
                $q->where('c.tipo', $tipo);
            }
        };

        // Cuántas hay en cada estado con la búsqueda y el tipo de ahora (los segmentos).
        $porEstado = DB::table('cobranza_campanas as c')->whereNull('c.deleted_at')->tap($filtrar)
            ->selectRaw('c.estado, COUNT(*) as n')->groupBy('c.estado')->pluck('n', 'estado');

        // Sin las eliminadas ni las llamadas de prueba (4-dic). Las activas que cargan cada día
        // (temporales y fijas «cada día») cuentan solo las de hoy: su avance es el de la lista del día;
        // en pausa, terminadas o borradores, todo lo de la campaña.
        $hoy = now()->startOfDay();
        $consulta = DB::table('cobranza_campanas as c')
            ->leftJoin('cobranza_llamadas as l', function ($j) use ($hoy) {
                $j->on('l.campana_id', '=', 'c.id')->where('l.prueba', false)
                    ->where(fn ($w) => $w->where('c.estado', '!=', 'activa')
                        ->orWhere(fn ($x) => $x->where('c.clase', 'fija')->where('c.repetir', 'una_vez'))
                        ->orWhere('l.created_at', '>=', $hoy));
            })
            ->whereNull('c.deleted_at')
            ->tap($filtrar)
            ->when($estado, fn ($q) => $q->where('c.estado', $estado))
            ->select(
                'c.*',
                DB::raw('COUNT(l.id) as total_llamadas'),
                DB::raw("SUM(CASE WHEN l.estado = 'contestada'  THEN 1 ELSE 0 END) as contestadas"),
                DB::raw("SUM(CASE WHEN l.estado = 'pagada'      THEN 1 ELSE 0 END) as pagadas"),
                DB::raw("SUM(CASE WHEN l.estado = 'pendiente'   THEN 1 ELSE 0 END) as pendientes"),
                DB::raw("SUM(CASE WHEN l.estado = 'marcando'    THEN 1 ELSE 0 END) as marcando"),
                DB::raw("SUM(CASE WHEN l.estado = 'no_contesto' THEN 1 ELSE 0 END) as no_contesto"),
                DB::raw("SUM(CASE WHEN l.estado = 'ocupado'     THEN 1 ELSE 0 END) as ocupado"),
                DB::raw("SUM(CASE WHEN l.estado = 'fallida'     THEN 1 ELSE 0 END) as fallidas"),
                DB::raw("SUM(CASE WHEN l.estado = 'excluida'    THEN 1 ELSE 0 END) as excluidas"),
                DB::raw('(SELECT COUNT(*) FROM cobranza_campana_clientes cc WHERE cc.campana_id = c.id) as fijos_n')
            )
            ->groupBy('c.id');

        $orden = [
            'nombre'      => 'c.nombre',
            'estado'      => DB::raw("FIELD(c.estado, 'activa', 'pausada', 'borrador', 'completada')"),
            'llamadas'    => 'total_llamadas',
            'contestadas' => 'contestadas',
            'creada'      => 'c.created_at',
        ][$request->get('orden')] ?? 'c.created_at';
        $consulta->orderBy($orden, $request->get('dir') === 'asc' ? 'asc' : 'desc')->orderByDesc('c.id');

        $extra = [
            'por_estado' => ['todas' => (int) $porEstado->sum()] + collect(self::ESTADOS_CAMPANA)
                ->mapWithKeys(fn ($e) => [$e => (int) ($porEstado[$e] ?? 0)])->all(),
        ];

        // La audiencia viaja sin la lista de quitados (pueden ser miles de ids cada 20 s): solo cuántos.
        $leer = function ($c) {
            $a = $c->audiencia !== null ? json_decode($c->audiencia, true) : null;
            if (is_array($a)) {
                $a['quitados_n'] = count($a['quitados'] ?? []);
                $a['numeros_n'] = count($a['numeros'] ?? []);
                unset($a['quitados'], $a['numeros']);
            }
            $c->audiencia = $a;
            $c->conmutador = isset($c->conmutador) && $c->conmutador !== null ? json_decode($c->conmutador, true) : null;
            $c->solo_deudores = (bool) $c->solo_deudores;
            $c->calificacion = $c->tipo === CalificacionAtencion::TIPO
                ? CalificacionAtencion::normalizar(json_decode((string) $c->calificacion, true)) : null;

            return $c;
        };
        // Las de calificación (25-dic): cuántos clientes calificaron y con qué promedio.
        $conNotas = function ($campanas) {
            $notas = CalificacionAtencion::resumenPorCampana($campanas->where('tipo', CalificacionAtencion::TIPO)->pluck('id')->all());

            return $campanas->each(fn ($c) => $c->calificaciones = $c->tipo === CalificacionAtencion::TIPO
                ? ($notas[(int) $c->id] ?? ['n' => 0, 'promedio' => null]) : null);
        };

        if ($request->boolean('todo')) {
            return response()->json(['data' => $conNotas($consulta->limit(5000)->get()->map($leer))] + $extra);
        }

        $porPagina = in_array((int) $request->get('por_pagina'), [10, 25, 50, 100], true) ? (int) $request->get('por_pagina') : 25;

        $pagina = $consulta->paginate($porPagina)->through($leer);
        $conNotas($pagina->getCollection());

        return response()->json(array_merge($pagina->toArray(), $extra));
    }

    /**
     * Resumen de arriba: lo que está pasando ahora y lo de hoy. «Por marcar» son las
     * llamadas que esperan turno en campañas activas (antes se contaban las creadas hoy
     * aunque su campaña estuviera en pausa).
     */
    public function kpis(): JsonResponse
    {
        if (! auth()->user()->can('cobranza.view')) {
            return response()->json(['error' => 'No tienes permiso para ver las campañas.'], 403);
        }

        $hoy = now()->toDateString();
        // Sin las llamadas de prueba del Sandbox (4-dic).
        $reales = fn () => CobranzaLlamada::where('prueba', false);
        $marcadasHoy = $reales()->whereDate('ultimo_intento_at', $hoy)->count();
        $contestadasHoy = $reales()->whereDate('ultimo_intento_at', $hoy)->where('estado', 'contestada')->count();

        return response()->json([
            'campanas_activas'     => CobranzaCampana::where('estado', 'activa')->count(),
            'campanas_pausadas'    => CobranzaCampana::where('estado', 'pausada')->count(),
            // 12-dic: también las contestadas que siguen en la línea (la regla de canalesEnUso).
            'en_curso'             => $reales()->enLinea()->count(),
            'por_marcar'           => $reales()->where('estado', 'pendiente')
                                        ->whereIn('campana_id', CobranzaCampana::where('estado', 'activa')->select('id'))->count(),
            'marcadas_hoy'         => $marcadasHoy,
            'llamadas_contestadas' => $contestadasHoy,
            'contestadas_pct'      => $marcadasHoy ? (int) round($contestadasHoy * 100 / $marcadasHoy) : null,
            'pagadas_hoy'          => $reales()->whereDate('updated_at', $hoy)->where('estado', 'pagada')->count(),
            'canales'              => (int) config('cobranza.canales_por_defecto', 10),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! auth()->user()->can('cobranza.manage')) {
            return response()->json(['error' => 'No tienes permiso para gestionar campañas.'], 403);
        }

        $data = $request->validate($this->reglasCampana() + $this->reglasAudiencia() + $this->reglasFijos(), $this->mensajesAudiencia() + $this->mensajesConmutador() + $this->mensajesCalificacion());

        $data['solo_deudores'] = (bool) ($data['solo_deudores'] ?? false);
        $data['audiencia'] = $this->audienciaDe($request, $data['solo_deudores']);
        $fijos = $data['clientes_fijos'] ?? [];
        unset($data['clientes_fijos']);
        $data = $this->prepararCampana($data, $data['solo_deudores']);
        if (($data['tipo'] ?? null) === CalificacionAtencion::TIPO) {
            $fijos = [];
        }

        $campana = DB::transaction(function () use ($data, $fijos) {
            $campana = CobranzaCampana::create($data);
            if ($campana->clase === 'fija') {
                $campana->guardarFijos($fijos);
            }

            return $campana;
        });

        // fresh(): con los valores de siempre de la base (horario, intentos…) para que la
        // pantalla siga al paso «a quién llamar» con la campaña completa.
        return response()->json($campana->fresh(), 201);
    }

    /**
     * Editar una campaña (28-nov, pedido de Irving: desde la lista no se podía). En borrador cambia
     * todo, también a quién se le llama. Ya activada (activa o en pausa) sus llamadas están cargadas:
     * cambian el nombre, el mensaje, la voz, las fechas, el horario y los límites, y se aplican a las
     * llamadas que faltan (cada pasada del marcador los vuelve a leer); a quién se le llama y el motivo
     * ya no. Una terminada no se edita: se duplica.
     */
    public function update(int $id, Request $request): JsonResponse
    {
        if (! auth()->user()->can('cobranza.manage')) {
            return response()->json(['error' => 'No tienes permiso para gestionar campañas.'], 403);
        }

        $campana = CobranzaCampana::findOrFail($id);
        if ($campana->estado === 'completada') {
            return response()->json(['error' => 'Una campaña terminada ya no se edita: duplícala para volver a llamar.'], 422);
        }

        // Una de corte ya activada la lanzó alguien con ese permiso: cambiar lo que escucha el cliente también lo pide.
        $activada = $campana->estado !== 'borrador';
        if ($activada && ! auth()->user()->can($this->permisoPara($campana))) {
            return response()->json(['error' => $this->sinPermiso($campana)], 403);
        }

        $reglas = $this->reglasCampana();
        if ($activada) {
            // Lo que decidió a quién se cargó: si llega, se ignora.
            unset($reglas['tipo'], $reglas['solo_deudores'], $reglas['dias_vencimiento'], $reglas['clase'], $reglas['repetir']);
        } else {
            $reglas += $this->reglasAudiencia() + $this->reglasFijos();
        }
        $data = $request->validate($reglas, $this->mensajesAudiencia() + $this->mensajesConmutador() + $this->mensajesCalificacion());
        $fijos = $data['clientes_fijos'] ?? [];
        unset($data['clientes_fijos']);

        if ($activada) {
            $soloDeudores = (bool) $campana->solo_deudores;
        } else {
            $soloDeudores = $data['solo_deudores'] = (bool) ($data['solo_deudores'] ?? false);
            $data['audiencia'] = $this->audienciaDe($request, $soloDeudores);
            $data['tipo'] ??= $campana->tipo;
        }
        $data = $this->prepararCampana($data, $soloDeudores, $activada ? $campana->tipo : $data['tipo']);
        if (($data['tipo'] ?? null) === CalificacionAtencion::TIPO) {
            $fijos = [];
        }
        if (empty($data['color'])) {
            unset($data['color']);   // sin elegir, se queda con el que tiene
        }

        DB::transaction(function () use ($campana, $data, $activada, $fijos) {
            // Si en otra pestaña la activaron (o terminó) mientras se editaba, no se pisa.
            $estado = CobranzaCampana::whereKey($campana->id)->lockForUpdate()->value('estado');
            if ($estado === 'completada' || ($estado !== 'borrador') !== $activada) {
                throw ValidationException::withMessages([
                    'estado' => 'La campaña cambió de estado mientras la editabas (quizá desde otra pestaña). Ciérrala y vuelve a abrirla.',
                ]);
            }
            $campana->update($data);
            if (! $activada) {
                // La lista de una fija; si pasó a temporal, ya no tiene lista.
                $campana->guardarFijos($campana->clase === 'fija' ? $fijos : []);
            }
        });

        return response()->json($campana->fresh());
    }

    /** Lo que se captura en el alta y en editar (sin «A quién se le llama», que va aparte). */
    private function reglasCampana(): array
    {
        return [
            'nombre'                  => 'required|string|max:255',
            // Su color en el Dashboard (4-dic): lugar 1–8 de la paleta; vacío = el que menos se usa.
            'color'                   => 'nullable|integer|min:1|max:' . CobranzaCampana::COLORES,
            'tipo'                    => ['nullable', Rule::in(CobranzaCampana::TIPOS)],
            // 4-dic: temporal (por condiciones, cada día) o fija (clientes elegidos); un día, rango o diario.
            'clase'                   => ['nullable', Rule::in(CobranzaCampana::CLASES)],
            'periodo'                 => ['nullable', Rule::in(CobranzaCampana::PERIODOS)],
            'repetir'                 => ['nullable', Rule::in(CobranzaCampana::REPETIR)],
            'max_canales_simultaneos' => 'nullable|integer|min:1|max:100',
            'fecha_inicio'            => 'nullable|date',
            'fecha_fin'               => 'nullable|date|after_or_equal:fecha_inicio',
            'hora_inicio'             => 'nullable|date_format:H:i',
            'hora_fin'                => 'nullable|date_format:H:i',
            'max_intentos'            => 'nullable|integer|min:1|max:10',
            'minutos_entre_intentos'  => 'nullable|integer|min:30',
            'dias_vencimiento'        => 'nullable|integer|min:0|max:3650',
            'audio_mensaje'           => 'nullable|string|max:2000',
            'notas'                   => 'nullable|string|max:2000',
            'solo_deudores'           => 'nullable|boolean',
        ] + $this->reglasVoz() + $this->reglasConmutador() + $this->reglasCalificacion();
    }

    /** «Calificación de atención» (25-dic): a las cuántas horas de hablar con Mostrador se le llama y a quién no. */
    private function reglasCalificacion(): array
    {
        return [
            'calificacion'                  => 'nullable|array',
            'calificacion.horas'            => 'nullable|integer|min:1|max:' . CalificacionAtencion::HORAS_MAX,
            'calificacion.dias_sin_repetir' => 'nullable|integer|min:0|max:' . CalificacionAtencion::DIAS_SIN_REPETIR_MAX,
            'calificacion.segundos_minimos' => 'nullable|integer|min:0|max:' . CalificacionAtencion::SEGUNDOS_MINIMOS_MAX,
        ];
    }

    private function mensajesCalificacion(): array
    {
        $horas = 'Las horas van de 1 a ' . CalificacionAtencion::HORAS_MAX . '.';
        $dias = 'Los días van de 0 a ' . CalificacionAtencion::DIAS_SIN_REPETIR_MAX . '.';
        $segundos = 'Los segundos van de 0 a ' . CalificacionAtencion::SEGUNDOS_MINIMOS_MAX . '.';

        return [
            'calificacion.horas.integer' => $horas, 'calificacion.horas.min' => $horas, 'calificacion.horas.max' => $horas,
            'calificacion.dias_sin_repetir.integer' => $dias, 'calificacion.dias_sin_repetir.min' => $dias, 'calificacion.dias_sin_repetir.max' => $dias,
            'calificacion.segundos_minimos.integer' => $segundos, 'calificacion.segundos_minimos.min' => $segundos, 'calificacion.segundos_minimos.max' => $segundos,
        ];
    }

    /**
     * Para el formulario de «Calificación de atención»: de quién se le va a preguntar al cliente, cuántas llamadas de los
     * últimos días habrían entrado con lo elegido y si ya hay otra activa.
     */
    public function calificacion(Request $request, CalificacionAtencion $calificacion): JsonResponse
    {
        if (! auth()->user()->can('cobranza.manage')) {
            return response()->json(['error' => 'No tienes permiso para gestionar campañas.'], 403);
        }
        $data = $request->validate([
            'horas' => 'nullable|integer', 'dias_sin_repetir' => 'nullable|integer', 'segundos_minimos' => 'nullable|integer',
            'campana' => 'nullable|integer',
        ]);
        $disponible = CalificacionAtencion::disponible();
        $activa = CalificacionAtencion::activa(isset($data['campana']) ? (int) $data['campana'] : null);

        return response()->json([
            'disponible' => $disponible,
            'personas'   => $disponible ? app(CalificacionLlamadasService::class)->personas() : [],
            'vista'      => $disponible ? $calificacion->vistaPrevia($data) : null,
            'activa'     => $activa ? ['id' => $activa->id, 'nombre' => $activa->nombre] : null,
        ]);
    }

    /**
     * El conmutador (6-dic): qué hace cada tecla al terminar el mensaje. Se puede cambiar también con la
     * campaña ya activada: vale desde la siguiente llamada.
     */
    private function reglasConmutador(): array
    {
        return [
            'conmutador'                    => 'nullable|array',
            'conmutador.opciones'           => 'nullable|array|max:' . count(ConmutadorCampana::TECLAS),
            'conmutador.opciones.*.tecla'   => ['required', Rule::in(ConmutadorCampana::TECLAS), 'distinct'],
            'conmutador.opciones.*.accion'  => ['required', Rule::in(array_keys(ConmutadorCampana::ACCIONES))],
            'conmutador.opciones.*.destino' => 'nullable|integer|min:1',
            'conmutador.opciones.*.frase'   => 'nullable|string|max:' . ConmutadorCampana::MAX_FRASE,
            'conmutador.promociones'        => 'nullable|string|max:' . ConmutadorCampana::MAX_PROMOCIONES_TEXTO,
        ];
    }

    /** En español: si no, diría «conmutador.opciones.0.tecla». */
    private function mensajesConmutador(): array
    {
        return [
            'conmutador.opciones.max'             => 'Son ' . count(ConmutadorCampana::TECLAS) . ' teclas como mucho.',
            'conmutador.opciones.*.tecla.required' => 'Elige la tecla de cada opción.',
            'conmutador.opciones.*.tecla.in'       => 'Las teclas van del 0 al 9.',
            'conmutador.opciones.*.tecla.distinct' => 'Dos opciones tienen la misma tecla.',
            'conmutador.opciones.*.accion.required' => 'Elige qué hace cada tecla.',
            'conmutador.opciones.*.accion.in'      => 'Cada tecla pasa a un grupo o a una extensión, lee las promociones o cuelga.',
            'conmutador.opciones.*.frase.max'      => 'Lo que se dice de cada opción es de ' . ConmutadorCampana::MAX_FRASE . ' letras como mucho.',
            'conmutador.promociones.max'           => 'Las promociones son de ' . ConmutadorCampana::MAX_PROMOCIONES_TEXTO . ' letras como mucho.',
        ];
    }

    /** Grupos, extensiones y promociones para el conmutador del formulario (6-dic). */
    public function conmutador(ConmutadorCampana $conmutador): JsonResponse
    {
        if (! auth()->user()->can('cobranza.manage')) {
            return response()->json(['error' => 'No tienes permiso para gestionar campañas.'], 403);
        }

        return response()->json($conmutador->opcionesFormulario());
    }

    /** La lista de una campaña fija: los números de cliente (con el estado que tengan). */
    private function reglasFijos(): array
    {
        return [
            'clientes_fijos'   => 'nullable|array|max:20000',
            'clientes_fijos.*' => 'integer|min:1',
        ];
    }

    /** La nota, los vacíos y la voz por omisión: igual en el alta y en editar. */
    private function prepararCampana(array $data, bool $soloDeudores, ?string $tipo = null): array
    {
        $deCalificacion = ($tipo ?? $data['tipo'] ?? null) === CalificacionAtencion::TIPO;
        if ($deCalificacion) {
            // No tiene lista, condiciones ni conmutador: le llama a quien habló con Mostrador y el cliente marca del 1 al 5.
            $soloDeudores = $data['solo_deudores'] = false;
            $data = ['clase' => 'fija', 'repetir' => 'una_vez', 'audiencia' => null, 'conmutador' => null,
                'calificacion' => CalificacionAtencion::normalizar($data['calificacion'] ?? null)] + $data;
        } else {
            $data['calificacion'] = null;
        }

        // Las fechas según el periodo (4-dic): un día = ese día; rango = hasta un día; diario = sin fin.
        foreach (['clase', 'periodo', 'repetir'] as $campo) {
            if (array_key_exists($campo, $data) && $data[$campo] === null) {
                unset($data[$campo]);
            }
        }
        $periodo = $data['periodo'] ?? null;
        if ($periodo === 'dia') {
            if (empty($data['fecha_inicio'])) {
                throw ValidationException::withMessages(['fecha_inicio' => 'Elige el día en que llama.']);
            }
            $data['fecha_fin'] = $data['fecha_inicio'];
        } elseif ($periodo === 'rango' && empty($data['fecha_fin'])) {
            throw ValidationException::withMessages(['fecha_fin' => 'Elige hasta qué día llama (o elige «Diario»).']);
        } elseif ($periodo === 'diario') {
            $data['fecha_fin'] = null;
        }

        if ($deCalificacion) {
            $data['notas'] = CalificacionAtencion::normalizarMensaje($data['notas'] ?? '');
            if ($problema = CalificacionAtencion::problemaDelMensaje($data['notas'])) {
                throw ValidationException::withMessages(['notas' => $problema]);
            }
        }

        // La nota es el mensaje que escucha el cliente (24-nov). Con «solo los que deben»,
        // vacía = el mensaje de cobranza de siempre (con su saldo); sin eso no hay nada que leer.
        if (! $soloDeudores && trim((string) ($data['notas'] ?? '')) === '') {
            throw ValidationException::withMessages(['notas' => 'Escribe la nota: es el mensaje que escucha el cliente.']);
        }
        if (! $deCalificacion && array_key_exists('notas', $data) && $data['notas'] !== null) {
            $data['notas'] = CobranzaTtsService::normalizarVariables($data['notas']);
            self::validarVariables($data['notas']);
        }
        if (! $deCalificacion && ! $soloDeudores && CobranzaTtsService::tieneVariables($data['notas'] ?? '')) {
            throw ValidationException::withMessages(['notas' => self::SIN_VARIABLES]);
        }

        // Un campo numérico o de hora que se dejó vacío toma el valor de siempre de la
        // columna (antes llegaba NULL a una columna NOT NULL y el alta fallaba con 500);
        // al editar, se queda el que tenía.
        foreach (['hora_inicio', 'hora_fin', 'max_intentos', 'minutos_entre_intentos', 'dias_vencimiento'] as $campo) {
            if (array_key_exists($campo, $data) && $data[$campo] === null) {
                unset($data[$campo]);
            }
        }

        $data['voz'] ??= config('cobranza.blaster_tts_voice', 'nova');
        $data['voz_velocidad'] ??= CobranzaTtsService::VELOCIDAD_DEFECTO;

        // El conmutador limpio (sin opciones = sin conmutador) y con su grupo o extensión activos.
        if (array_key_exists('conmutador', $data)) {
            $data['conmutador'] = ConmutadorCampana::normalizar($data['conmutador']);
            if ($data['conmutador'] && ($errores = app(ConmutadorCampana::class)->erroresDestinos($data['conmutador']))) {
                throw ValidationException::withMessages($errores);
            }
        }

        return $data;
    }

    /** Voces, tonos y velocidad para el alta, y si hay voz asignada en Integraciones → Módulos IA. */
    public function voz(CobranzaTtsService $tts): JsonResponse
    {
        if (! auth()->user()->can('cobranza.manage')) {
            return response()->json(['error' => 'No tienes permiso para gestionar campañas.'], 403);
        }

        return response()->json($tts->opciones() + [
            'plantilla_calificacion' => CalificacionAtencion::PLANTILLA,
            'escala_calificacion'    => CalificacionAtencion::TEXTO_ESCALA,
        ]);
    }

    /**
     * Escuchar la nota con la voz elegida antes de crear la campaña. En cobranza las variables
     * se llenan con datos de ejemplo. Cada muestra cuesta (se registra en Módulos IA).
     */
    public function escuchar(Request $request, CobranzaTtsService $tts)
    {
        if (! auth()->user()->can('cobranza.manage')) {
            return response()->json(['error' => 'No tienes permiso para gestionar campañas.'], 403);
        }

        $data = $request->validate([
            'notas'         => 'required|string|max:2000',
            'solo_deudores' => 'nullable|boolean',
            'fecha_fin'     => 'nullable|date',
            'tipo'          => ['nullable', Rule::in(CobranzaCampana::TIPOS)],
        ] + $this->reglasVoz());

        if (($data['tipo'] ?? null) === CalificacionAtencion::TIPO) {
            if ($problema = CalificacionAtencion::problemaDelMensaje($data['notas'])) {
                throw ValidationException::withMessages(['notas' => $problema]);
            }
            $texto = CalificacionAtencion::textoDeEjemplo($data['notas']);
        } else {
            self::validarVariables($data['notas']);
            $fecha = CobranzaTtsService::fechaParaVoz($data['fecha_fin'] ?? null);
            $texto = $tts->textoDeEjemplo($data['notas'], (bool) ($data['solo_deudores'] ?? false), $fecha);
        }

        $r = $tts->muestra($texto, [
            'voz'       => $data['voz'] ?? null,
            'velocidad' => $data['voz_velocidad'] ?? null,
            'tono'      => $data['voz_tono'] ?? null,
        ]);

        if (! $r['ok']) {
            return response()->json(['error' => $r['error']], 422);
        }

        return new Response($r['mp3'], 200, [
            'Content-Type'  => 'audio/mpeg',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Estados, distrito, zona y caja de «A quién se le llama». Claves D1 / D1Z54 / D1Z54C7. */
    private function reglasAudiencia(): array
    {
        return [
            'audiencia'           => 'nullable|array',
            'audiencia.estados'   => 'required_with:audiencia|array|min:1',
            'audiencia.estados.*' => ['string', Rule::in(array_keys(AudienciaCampana::ESTADOS))],
            'audiencia.distrito'  => ['nullable', 'string', 'regex:/^D\d+$/i'],
            'audiencia.zona'      => ['nullable', 'string', 'regex:/^D\d+[ZW]\d+$/i'],
            'audiencia.caja'      => ['nullable', 'string', 'regex:/^D\d+[ZW]\d+C\d+$/i'],
            'audiencia.no_deben'  => 'nullable|boolean',
        ];
    }

    /** En español y con el nombre que ve la persona (si no, diría «audiencia.estados»). */
    private function mensajesAudiencia(): array
    {
        return [
            'audiencia.estados.required_with' => 'Marca al menos un estado del cliente.',
            'audiencia.estados.min'           => 'Marca al menos un estado del cliente.',
            'audiencia.estados.*.in'          => 'Los estados son Activo, Bloqueado o Inactivo.',
            'audiencia.distrito.regex'        => 'El distrito no es válido (se espera algo como D1).',
            'audiencia.zona.regex'            => 'La zona no es válida (se espera algo como D1Z54).',
            'audiencia.caja.regex'            => 'La caja no es válida (se espera algo como D1Z54C7).',
            'audiencia.no_deben.boolean'      => '«Solo los que no deben» es sí o no.',
        ];
    }

    /** Con «solo los que deben», «solo los que no deben» no se guarda: no habría a quién llamarle. */
    private function audienciaDe(Request $request, bool $soloDeudores): array
    {
        $a = AudienciaCampana::normalizar($request->input('audiencia'));
        $a['no_deben'] = AudienciaCampana::noDeben($a, $soloDeudores);

        return $a;
    }

    private function reglasVoz(): array
    {
        return [
            'voz'           => ['nullable', Rule::in(array_keys(CobranzaTtsService::VOCES))],
            'voz_velocidad' => 'nullable|numeric|between:' . CobranzaTtsService::VELOCIDAD_MIN . ',' . CobranzaTtsService::VELOCIDAD_MAX,
            'voz_tono'      => ['nullable', Rule::in(array_keys(CobranzaTtsService::TONOS))],
        ];
    }

    /**
     * Activa con la lista revisada (27-nov): los filtros de «A quién se le llama» y los clientes
     * que se dejaron marcados. Solo se llama a los marcados que siguen entrando con esos filtros.
     */
    public function activar(int $id, Request $request): JsonResponse
    {
        $campana = CobranzaCampana::findOrFail($id);
        if (! auth()->user()->can($this->permisoPara($campana))) {
            return response()->json(['error' => $this->sinPermiso($campana)], 403);
        }

        if (! in_array($campana->estado, ['borrador', 'pausada'])) {
            return response()->json(['error' => 'Solo se puede activar desde borrador o pausada.'], 422);
        }
        if ($motivo = self::sinDiasParaLlamar($campana)) {
            return response()->json(['error' => $motivo], 422);
        }

        if ($campana->esCalificacion()) {
            if ($motivo = $this->sinCalificacion($campana)) {
                return response()->json(['error' => $motivo], 422);
            }
            $this->service->activarCalificacion($campana);

            return response()->json(['ok' => true]);
        }

        // Una temporal puede activarse aunque hoy nadie cumpla (mañana se vuelve a ver); una fija no.
        $temporal = $campana->clase !== 'fija';
        $data = $request->validate([
            'solo_deudores'    => 'required|boolean',
            'dias_vencimiento' => 'nullable|integer|min:0|max:3650',
            'clientes'         => $temporal ? 'present|array|max:20000' : 'required|array|min:1|max:20000',
            'clientes.*'       => 'integer',
            'quitados'         => 'nullable|array|max:20000',
            'quitados.*'       => 'integer',
            // A qué número (6-dic): el de toda la lista y el de cada cliente que va distinto.
            'numero'           => ['nullable', Rule::in(array_keys(AudienciaCampana::NUMEROS))],
            'numeros'          => 'nullable|array|max:20000',
            'numeros.*'        => [Rule::in(array_keys(AudienciaCampana::NUMEROS))],
        ] + $this->reglasAudiencia(), [
            'numero.in'         => 'Se le llama al Teléfono, al Teléfono 2 o a los dos.',
            'numeros.*.in'      => 'Se le llama al Teléfono, al Teléfono 2 o a los dos.',
            'clientes.required' => 'Marca al menos un cliente para llamarle.',
            'clientes.min'      => 'Marca al menos un cliente para llamarle.',
        ] + $this->mensajesAudiencia());

        // Sin «solo los que deben» se lee un texto igual para todos; la del mensaje de cobranza
        // de siempre no lo tiene (dice el saldo de cada uno) y la llamada saldría muda.
        $textoFijo = $campana->hablaLaNota() ? $campana->notas : $campana->audio_mensaje;
        if (! $data['solo_deudores'] && (trim((string) $textoFijo) === '' || CobranzaTtsService::tieneVariables($textoFijo))) {
            throw ValidationException::withMessages([
                'solo_deudores' => 'El mensaje de esta campaña dice el nombre o el saldo de cada cliente: solo sirve con «Solo los que deben».',
            ]);
        }

        $r = $this->service->activar(
            $campana,
            $this->audienciaDe($request, (bool) $data['solo_deudores']),
            (bool) $data['solo_deudores'],
            (int) ($data['dias_vencimiento'] ?? $campana->dias_vencimiento),
            $data['clientes'],
            $data['quitados'] ?? [],
            AudienciaCampana::eleccion($data['numero'] ?? null),
            $data['numeros'] ?? []
        );

        return response()->json(['ok' => true] + $r);
    }

    public function pausar(int $id): JsonResponse
    {
        if (! auth()->user()->can('cobranza.manage')) {
            return response()->json(['error' => 'No tienes permiso para gestionar campañas.'], 403);
        }

        $campana = CobranzaCampana::findOrFail($id);

        if ($campana->estado !== 'activa') {
            return response()->json(['error' => 'La campaña no está activa.'], 422);
        }

        $this->service->pausarCampana($campana);

        return response()->json(['ok' => true]);
    }

    public function destroy(int $id): JsonResponse
    {
        if (! auth()->user()->can('cobranza.manage')) {
            return response()->json(['error' => 'No tienes permiso para gestionar campañas.'], 403);
        }

        // 4-dic (pedido de Irving): toda campaña que no está activa se puede eliminar. Sale de la
        // lista y del Dashboard; sus llamadas se quedan en la base y las grabaciones en VoIP.
        return DB::transaction(function () use ($id) {
            $campana = CobranzaCampana::whereKey($id)->lockForUpdate()->firstOrFail();

            // 11-dic (auditoría): una de corte de servicio la elimina quien puede lanzarlas, igual que
            // activarla o reanudarla. Pausar no lo pide: detener llamadas no debe costar trabajo.
            if (! auth()->user()->can($this->permisoPara($campana))) {
                return response()->json(['error' => $this->sinPermiso($campana)], 403);
            }

            if ($campana->estado === 'activa') {
                return response()->json(['error' => 'Está llamando: ponla en pausa antes de eliminarla.'], 422);
            }
            // 12-dic: también una contestada que sigue en la línea (antes solo las «marcando»).
            if (CobranzaLlamada::where('campana_id', $campana->id)->enLinea()->exists()) {
                return response()->json(['error' => 'Tiene una llamada en curso: espera a que termine y vuelve a intentarlo.'], 422);
            }

            $campana->delete();

            return response()->json(['ok' => true]);
        });
    }

    /** Llamadas de una campaña, paginadas, con cuántas hay en cada estado. */
    public function llamadas(int $id, Request $request): JsonResponse
    {
        if (! auth()->user()->can('cobranza.view')) {
            return response()->json(['error' => 'No tienes permiso para ver las campañas.'], 403);
        }

        $campana = CobranzaCampana::findOrFail($id);

        $porEstado = $campana->llamadas()->selectRaw('estado, COUNT(*) as n')->groupBy('estado')->pluck('n', 'estado');

        $llamadas = $campana->llamadas()
            ->leftJoin('client_main_information as cmi', 'cmi.client_id', '=', 'cobranza_llamadas.client_id')
            // De qué llamada se le pregunta y qué calificó (25-dic): solo las de «Calificación de atención» lo traen.
            ->leftJoin('talento_encuestas_atencion as enc', 'enc.id', '=', 'cobranza_llamadas.encuesta_id')
            ->leftJoin('talento_colaboradores as tc', 'tc.id', '=', 'enc.colaborador_id')
            ->leftJoin('users as atendio', 'atendio.id', '=', 'tc.user_id')
            ->select(
                'cobranza_llamadas.*', 'enc.calificacion', 'enc.atendida_at',
                DB::raw("NULLIF(TRIM(CONCAT(COALESCE(atendio.name,''), ' ', COALESCE(atendio.father_last_name,''))), '') as atendio"),
                DB::raw("TRIM(CONCAT(COALESCE(cmi.name,''), ' ', COALESCE(cmi.father_last_name,''))) as cliente_nombre")
            )
            ->when($request->estado, fn ($q) => $q->where('cobranza_llamadas.estado', $request->estado))
            ->orderByRaw('cobranza_llamadas.ultimo_intento_at IS NULL')
            ->orderByDesc('cobranza_llamadas.ultimo_intento_at')
            ->orderBy('cobranza_llamadas.id')
            ->paginate(25);

        return response()->json(array_merge($llamadas->toArray(), [
            'por_estado' => ['todas' => (int) $porEstado->sum()] + $porEstado->map(fn ($n) => (int) $n)->all(),
        ]));
    }

    /**
     * «A quién se le llama» (27-nov): cuántos clientes entran con los filtros, cuántos hay en cada
     * estado, las zonas y cajas con clientes y, con `lista=1`, la lista para revisarla antes de
     * llamar. Con `campana`, sin los que ya tienen una llamada en ella.
     */
    public function audiencia(Request $request, AudienciaCampana $audiencia): JsonResponse
    {
        $campana = $request->filled('campana') ? CobranzaCampana::findOrFail((int) $request->input('campana')) : null;
        $permiso = $campana ? $this->permisoPara($campana) : 'cobranza.manage';
        if (! auth()->user()->can($permiso)) {
            return response()->json(['error' => $campana ? $this->sinPermiso($campana) : 'No tienes permiso para gestionar campañas.'], 403);
        }

        // Los filtros llegan sueltos en la URL (estados[], distrito, zona, caja): axios 0.x no anida objetos.
        $data = $request->validate([
            'solo_deudores'    => 'nullable|boolean',
            'dias_vencimiento' => 'nullable|integer|min:0|max:3650',
            'lista'            => 'nullable|boolean',
            'estados'          => 'nullable|array',
            'estados.*'        => ['string', Rule::in(array_keys(AudienciaCampana::ESTADOS))],
            'distrito'         => ['nullable', 'string', 'regex:/^D\d+$/i'],
            'zona'             => ['nullable', 'string', 'regex:/^D\d+[ZW]\d+$/i'],
            'caja'             => ['nullable', 'string', 'regex:/^D\d+[ZW]\d+C\d+$/i'],
            'no_deben'         => 'nullable|boolean',
        ]);

        $soloDeudores = (bool) ($data['solo_deudores'] ?? false);
        $dias = (int) ($data['dias_vencimiento'] ?? ($campana->dias_vencimiento ?? 1));
        $filtros = $request->only(['estados', 'distrito', 'zona', 'caja', 'no_deben']);
        $filtros['no_deben'] = AudienciaCampana::noDeben($filtros, $soloDeudores);

        // De una campaña: la fija con su lista y la temporal con estos filtros (4-dic).
        if ($campana) {
            return response()->json($audiencia->vista($campana, $filtros, $soloDeudores, $dias, $request->boolean('lista')));
        }

        return response()->json(AudienciaCampana::resumir(
            $audiencia->candidatos(null, $soloDeudores, $dias, null, 'todas', $filtros['no_deben']),
            $filtros,
            $request->boolean('lista')
        ));
    }

    /**
     * Buscar clientes para la lista de una campaña fija (4-dic), con el estado que tengan: por número
     * de cliente, nombre o teléfono, o una lista pegada de números de cliente.
     */
    public function buscarClientes(Request $request, AudienciaCampana $audiencia): JsonResponse
    {
        if (! auth()->user()->can('cobranza.manage')) {
            return response()->json(['error' => 'No tienes permiso para gestionar campañas.'], 403);
        }
        $texto = (string) ($request->validate(['buscar' => 'nullable|string|max:20000'])['buscar'] ?? '');

        return response()->json(['clientes' => $audiencia->buscarClientes($texto)]);
    }

    /** La lista de una campaña fija, para editarla o duplicarla. */
    public function fijos(int $id, AudienciaCampana $audiencia): JsonResponse
    {
        if (! auth()->user()->can('cobranza.view')) {
            return response()->json(['error' => 'No tienes permiso para ver las campañas.'], 403);
        }
        $campana = CobranzaCampana::findOrFail($id);

        return response()->json(['clientes' => $audiencia->datosDeClientes($campana->idsFijos())]);
    }

    /** Pausada → activa, con lo que ya tenía cargado. */
    public function reanudar(int $id): JsonResponse
    {
        $campana = CobranzaCampana::findOrFail($id);
        if (! auth()->user()->can($this->permisoPara($campana))) {
            return response()->json(['error' => $this->sinPermiso($campana)], 403);
        }
        if ($campana->estado !== 'pausada') {
            return response()->json(['error' => 'Solo se puede reanudar una campaña en pausa.'], 422);
        }
        if ($campana->esCalificacion() && ($motivo = $this->sinCalificacion($campana))) {
            return response()->json(['error' => $motivo], 422);
        }

        $this->service->reanudarCampana($campana);

        return response()->json(['ok' => true]);
    }

    /** Por qué una de «Calificación de atención» no puede llamar todavía, o null si ya está todo. */
    private function sinCalificacion(CobranzaCampana $campana): ?string
    {
        if (! CalificacionAtencion::disponible()) {
            return 'El módulo Talento está apagado: ahí están las personas de Mostrador y sus calificaciones.';
        }
        if ($problema = CalificacionAtencion::problemaDelMensaje($campana->notas)) {
            return $problema;
        }

        return app(CalificacionAtencion::class)->planListo() ? null
            : 'La central todavía no sabe guardar la calificación: entra a Administración → Módulos y usa «Instalar dependencias» de VoIP.';
    }

    private const ESTADOS_CAMPANA = ['activa', 'pausada', 'borrador', 'completada'];

    /**
     * Por qué no se puede activar por sus fechas (4-dic), o null si sí: un rango sin fecha fin (los
     * borradores de antes), un día sin fecha, fechas que ya pasaron o un solo día cuyo horario ya acabó.
     */
    public static function sinDiasParaLlamar(CobranzaCampana $campana): ?string
    {
        if ($campana->periodo === 'rango' && ! $campana->fecha_fin) {
            return 'Elige hasta qué día llama: edita la campaña (o cámbiala a «Diario»).';
        }
        if ($campana->periodo === 'dia' && ! $campana->fecha_inicio) {
            return 'Elige el día en que llama: edita la campaña.';
        }
        if ($campana->hoyLlama() === 'termino') {
            return 'Sus fechas ya pasaron: edita la campaña y elige otras.';
        }
        if ($campana->periodo === 'dia' && $campana->hoyLlama() === 'si' && now()->format('H:i:s') > (string) $campana->hora_fin) {
            return 'El horario de hoy ya terminó (hasta las ' . substr((string) $campana->hora_fin, 0, 5) . '): elige otro día o cambia el horario.';
        }

        return null;
    }

    /** Algo entre llaves que no es variable se leería tal cual («Hola {Nombre}» decía «nombre»). */
    private static function validarVariables(?string $nota): void
    {
        $desconocidas = CobranzaTtsService::variablesDesconocidas($nota);
        if ($desconocidas !== []) {
            throw ValidationException::withMessages([
                'notas' => 'No conozco ' . implode(', ', $desconocidas) . ': se leería tal cual. Las variables son {nombre}, {saldo}, {fecha} y {numero_cliente}.',
            ]);
        }
    }

    private const SIN_VARIABLES = 'Sin «Solo los que deben» el mensaje es el mismo para todos: quita {nombre}, {saldo}, {fecha} y {numero_cliente}.';

    /** Lanzar un corte pide su propio permiso; lo demás, el de gestionar campañas. */
    private function permisoPara(CobranzaCampana $campana): string
    {
        return $campana->tipo === 'corte' ? 'cobranza.corte.lanzar' : 'cobranza.manage';
    }

    private function sinPermiso(CobranzaCampana $campana): string
    {
        return $campana->tipo === 'corte'
            ? 'No tienes permiso para lanzar campañas de corte de servicio.'
            : 'No tienes permiso para gestionar campañas.';
    }
}
