<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Addons\Talento\Support\Actor;
use App\Modules\Addons\Talento\Support\HechoEn;
use App\Modules\Addons\Talento\Support\PermisosApp;
use App\Modules\Addons\Talento\Support\SeccionesApp;
use App\Modules\Addons\Talento\Models\TalentoWorkSite;
use App\Modules\Addons\Talento\Services\AttendanceService;
use App\Modules\Addons\Talento\Services\CajaTrabajadaService;
use App\Modules\Addons\Talento\Services\CorreccionEvidenciasService;
use App\Modules\Addons\Talento\Models\TalentoCompensationRule;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrder;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderMedia;
use App\Modules\Addons\Talento\Services\FieldMediaService;
use App\Modules\Addons\Talento\Services\GeocodingService;
use App\Modules\Addons\Talento\Services\IncidenciasOrdenService;
use App\Modules\Addons\Talento\Services\OrdenTrabajoUnifiedService;
use App\Modules\Addons\Talento\Services\OrigenDeMarcaService;
use App\Modules\Addons\Talento\Services\RevisionOrdenesAppService;
use App\Modules\Addons\Talento\Services\MapaCampoService;
use App\Modules\Addons\Talento\Services\EvaluacionHallazgosService;
use App\Modules\Addons\Talento\Services\TalentoColaboradorSyncService;
use App\Services\Core\FcmV1Service;
use App\Services\Security\PasswordService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

/**
 * Gateway para la app móvil "Talento Equipo" (React Native).
 *
 * Auth: Sanctum Bearer token. Login provisionado por admin.
 * Todas las rutas son stateless (sin CSRF, sin sesión web).
 *
 * Capa 4.3: los 5 endpoints WRITE delegan a OrdenTrabajoUnifiedService,
 * que reconoce tanto talento_work_orders como tasks tipo=campo.
 */
class TalentoMobileApiController extends Controller
{
    public function __construct(private OrdenTrabajoUnifiedService $unified) {}

    // ── Auth ──────────────────────────────────────────────────────────────────

    public function login(Request $request)
    {
        $request->validate([
            'usuario'  => 'required|string',
            'password' => 'required|string',
        ]);

        // Límite de intentos fallidos por usuario+IP (#693). Mismo 429 exista o no el usuario.
        $limiterKey = 'talento-mobile-login:' . mb_strtolower((string) $request->usuario) . '|' . $request->ip();
        $maxAttempts = (int) config('talento.mobile.login_max_attempts', 5);
        if (RateLimiter::tooManyAttempts($limiterKey, $maxAttempts)) {
            $wait = RateLimiter::availableIn($limiterKey);
            return response()->json([
                'message' => 'Demasiados intentos fallidos. Intenta de nuevo en ' . ceil($wait / 60) . ' minuto(s).',
            ], 429)->header('Retry-After', $wait);
        }

        $user = User::where('login_user', $request->usuario)
            ->orWhere('email', $request->usuario)
            ->first();

        // BUG REAL (1-oct-2026): comparaba directo contra base64_encode($password) —
        // el esquema LEGACY. El login web (LoginController::attemptLogin) ya migró a
        // PasswordService::check(), que acepta bcrypt Y base64 legacy, porque el
        // panel admin re-hashea a bcrypt en cada login exitoso ("upgrade-on-login").
        // Verificado en dev: TODAS las cuentas de staff de muestra (técnicos,
        // vendedores, Diana, Tere, Irving...) ya están en bcrypt — con la comparación
        // vieja, NINGUNA cuenta real podía entrar a la app aunque la contraseña fuera
        // correcta. Se replica exactamente el mismo patrón del login web, incluido el
        // upgrade-on-login (mismo rastro de auditoría: password_legacy +
        // password_migrated_at, para poder revertir si algo sale mal).
        if (! $user || ! PasswordService::check($request->password, $user->password)) {
            RateLimiter::hit($limiterKey, (int) config('talento.mobile.login_decay_seconds', 300));
            return response()->json(['message' => 'Credenciales incorrectas.'], 401);
        }

        if (PasswordService::needsRehash($user->password)) {
            $user->password_legacy = $user->password;
            $user->password = PasswordService::make($request->password);
            $user->password_migrated_at = now();
            $user->saveQuietly();
        }

        if (config('unificacion.interruptores.cuenta_activa') && $user->isNotActive()) {
            return response()->json(['message' => 'Tu cuenta está inactiva.'], 403);
        }

        // 19-nov-2026: todo el personal activo entra; si no tiene ficha de colaborador se le crea aquí.
        ['colaborador' => $colaborador, 'motivo' => $motivo] = app(TalentoColaboradorSyncService::class)->perfilParaApp($user);

        if (! $colaborador) {
            return response()->json([
                'message' => $motivo === 'inactivo'
                    ? 'Tu ficha de colaborador está inactiva. Pide que la activen en Talento → Colaboradores.'
                    : 'Esta app es solo para el personal de la empresa.',
            ], 403);
        }

        // Un dispositivo activo a la vez
        $user->tokens()->where('name', 'talento-mobile')->delete();

        RateLimiter::clear($limiterKey);

        $ttl = (int) config('talento.mobile.token_ttl_minutes', 0);
        $token = $user->createToken('talento-mobile', ['*'], $ttl > 0 ? now()->addMinutes($ttl) : null)->plainTextToken;

        return response()->json([
            'token'       => $token,
            'colaborador' => $this->colaboradorPayload($colaborador),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Sesión cerrada.']);
    }

    public function me(Request $request)
    {
        $colaborador = TalentoColaborador::where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->first();

        if (! $colaborador) {
            return response()->json(['message' => 'Sin perfil activo.'], 403);
        }

        return response()->json($this->colaboradorPayload($colaborador));
    }

    // ── Asistencia ────────────────────────────────────────────────────────────

    public function asistenciaHoy(Request $request)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        $registro = DB::table('talento_attendances')
            ->where('colaborador_id', $colaborador->id)
            ->whereDate('check_in_at', now()->toDateString())
            ->orderByDesc('id')
            ->first();

        if (! $registro) {
            return response()->json(['check_in_at' => null, 'check_out_at' => null]);
        }

        $siteName = null;
        if ($registro->check_in_site_id) {
            $siteName = DB::table('talento_work_sites')
                ->where('id', $registro->check_in_site_id)
                ->value('name');
        }

        return response()->json([
            'id'           => $registro->id,
            'check_in_at'  => $registro->check_in_at,
            'check_out_at' => $registro->check_out_at,
            'geocerca'     => $siteName,
            'lat'          => $registro->check_in_lat,
            'lng'          => $registro->check_in_lng,
            'flagged'      => (bool)$registro->check_in_flagged,
        ] + $this->jornada($registro));
    }

    /**
     * 10-dic-2026 (registro de jornada): la comida del día y cuándo avisarle que termine su jornada (a las
     * talento.jornada.aviso_fin_horas de haber entrado, y otra vez a los aviso_fin_repetir_min).
     */
    private function jornada(object $registro): array
    {
        $entrada = \Carbon\Carbon::parse($registro->check_in_at);
        $aviso = $entrada->copy()->addMinutes((int) round(60 * (float) config('talento.jornada.aviso_fin_horas', 9)));

        return [
            'comida_inicio_at' => $registro->comida_inicio_at ?? null,
            'comida_fin_at'    => $registro->comida_fin_at ?? null,
            'aviso_fin_at'     => $aviso->toISOString(),
            'aviso_fin_repetir_min' => (int) config('talento.jornada.aviso_fin_repetir_min', 10),
        ];
    }

    /** 10-dic-2026: «Salir a comer». Con el día abierto y sin otra comida ese día. */
    public function comidaInicio(Request $request)
    {
        return $this->marcarComida($request, 'inicio');
    }

    /** 10-dic-2026: «Regresar de comer». */
    public function comidaFin(Request $request)
    {
        return $this->marcarComida($request, 'fin');
    }

    private function marcarComida(Request $request, string $cual)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        $cuando = HechoEn::de($request) ?? now();
        $registro = DB::table('talento_attendances')
            ->where('colaborador_id', $colaborador->id)
            ->whereDate('check_in_at', $cuando->toDateString())
            ->orderByDesc('id')
            ->first();
        if (! $registro || $registro->check_out_at) {
            return response()->json(['message' => 'Primero inicia tu día.', 'code' => 'DIA_NO_INICIADO'], 422);
        }
        if ($cual === 'inicio' && $registro->comida_inicio_at) {
            return response()->json(['message' => 'Ya registraste tu salida a comer hoy.', 'code' => 'COMIDA_YA_REGISTRADA'], 422);
        }
        if ($cual === 'fin' && ! $registro->comida_inicio_at) {
            return response()->json(['message' => 'No has registrado tu salida a comer.', 'code' => 'COMIDA_SIN_INICIO'], 422);
        }
        if ($cual === 'fin' && $registro->comida_fin_at) {
            return response()->json(['message' => 'Ya registraste tu regreso de comer.', 'code' => 'COMIDA_YA_REGISTRADA'], 422);
        }
        if ($cual === 'fin' && $cuando->lt(\Carbon\Carbon::parse($registro->comida_inicio_at))) {
            $cuando = \Carbon\Carbon::parse($registro->comida_inicio_at);
        }

        DB::table('talento_attendances')->where('id', $registro->id)
            ->update(["comida_{$cual}_at" => $cuando, 'updated_at' => now()]);
        $registro = DB::table('talento_attendances')->where('id', $registro->id)->first();
        // 25-dic-2026 (planta externa): la comida pausa el trayecto. Si eso falla, la comida queda registrada igual.
        try {
            $trayectos = app(\App\Modules\Addons\Talento\Services\TrayectosService::class);
            $cual === 'inicio' ? $trayectos->alSalirAComer($colaborador, $cuando) : $trayectos->alRegresarDeComer($colaborador, $cuando);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(['id' => $registro->id, 'check_in_at' => $registro->check_in_at] + $this->jornada($registro));
    }

    /**
     * Geocodifica una dirección de texto a lat/lng (fallback de check-in/out
     * cuando el GPS del teléfono no responde). Devuelve hasta 5 candidatos.
     */
    public function geocodificar(Request $request)
    {
        $request->validate([
            'q' => 'required|string|min:3|max:255',
        ]);

        $resultados = (new GeocodingService())->buscar($request->query('q'));

        return response()->json(['resultados' => $resultados]);
    }

    public function checkin(Request $request)
    {
        $request->validate([
            'lat'             => 'required|numeric',
            'lng'             => 'required|numeric',
            'accuracy'        => 'nullable|numeric',
            'client_uuid'     => 'nullable|string|max:36',
            'location_source' => 'nullable|string|in:gps,manual_address,manual_pin',
        ]);

        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        // Idempotencia: si ya existe un registro con este client_uuid, devolver el previo
        if ($request->client_uuid) {
            $prev = DB::table('talento_attendances')
                ->where('client_uuid', $request->client_uuid)
                ->first();
            if ($prev) {
                return response()->json([
                    'id'          => $prev->id,
                    'check_in_at' => $prev->check_in_at,
                    'geocerca'    => $prev->check_in_site_id
                        ? DB::table('talento_work_sites')->where('id', $prev->check_in_site_id)->value('name')
                        : null,
                    'flagged'     => (bool)$prev->check_in_flagged,
                ], 200);
            }
        }

        // H4 (UNI-T): mismas reglas que el portal, vía AttendanceService (detrás de interruptor).
        if (config('unificacion.interruptores.asistencia_app_servicio')) {
            $res = app(AttendanceService::class)->checkIn(
                $colaborador->id,
                (float) $request->lat,
                (float) $request->lng,
                $request->filled('accuracy') ? (float) $request->accuracy : null,
                null,
                $request->input('location_source', 'gps'),
                app(OrigenDeMarcaService::class)->de($request)
            );
            if ($res['status'] === 'already_open') {
                return response()->json(['message' => 'Ya tienes un check-in activo hoy.'], 422);
            }
            $att = $res['attendance'];
            if ($request->client_uuid) {
                DB::table('talento_attendances')->where('id', $att->id)->update(['client_uuid' => $request->client_uuid]);
            }
            $entrada = $this->horaSinSenal($request, $att->id, 'check_in');
            $this->alIniciarDia($colaborador, $entrada, $request);
            return response()->json([
                'id'          => $att->id,
                'check_in_at' => $entrada->toISOString(),
                'geocerca'    => $att->site?->name,
                'flagged'     => (bool) $att->check_in_flagged,
            ], 201);
        }

        $existing = DB::table('talento_attendances')
            ->where('colaborador_id', $colaborador->id)
            ->whereDate('check_in_at', now()->toDateString())
            ->whereNull('check_out_at')
            ->exists();

        if ($existing) {
            return response()->json(['message' => 'Ya tienes un check-in activo hoy.'], 422);
        }

        $site       = $this->nearestWorkSite($request->lat, $request->lng);
        $withinSite = $site !== null;

        // 24-dic-2026: mismo criterio que AttendanceService para la red y la ubicación escrita a mano.
        $origen = app(OrigenDeMarcaService::class);
        $desde = $origen->de($request);
        $marca = $origen->revisar(
            ['site_id' => $site?->id, 'within' => $withinSite, 'flagged' => ! $withinSite, 'reason' => $withinSite ? null : 'Fuera de geocerca (app móvil)'],
            (float) $request->lat, (float) $request->lng, $request->filled('accuracy') ? (float) $request->accuracy : null,
            $request->input('location_source', 'gps') !== 'gps', $desde['check_in_network_site_id'] ?? null
        );
        if ($marca['site_id'] !== $site?->id) {
            $site = TalentoWorkSite::find($marca['site_id']);
        }

        $id = DB::table('talento_attendances')->insertGetId([
            'client_uuid'              => $request->client_uuid,
            'colaborador_id'           => $colaborador->id,
            'check_in_at'              => now(),
            'check_in_lat'             => $request->lat,
            'check_in_lng'             => $request->lng,
            'check_in_site_id'         => $marca['site_id'],
            'check_in_within_geofence' => $marca['within'],
            'check_in_flagged'         => $marca['flagged'],
            'check_in_flag_reason'     => $marca['reason'],
            'check_in_location_source' => $request->input('location_source', 'gps'),
            'day_type'                 => 'worked',
            'status'                   => 'open',
            'created_at'               => now(),
            'updated_at'               => now(),
        ] + $desde);

        $entrada = $this->horaSinSenal($request, $id, 'check_in');
        $this->alIniciarDia($colaborador, $entrada, $request);

        return response()->json([
            'id'          => $id,
            'check_in_at' => $entrada->toISOString(),
            'geocerca'    => $site?->name,
            'flagged'     => $marca['flagged'],
        ], 201);
    }

    public function checkout(Request $request)
    {
        $request->validate([
            'lat'             => 'required|numeric',
            'lng'             => 'required|numeric',
            'location_source' => 'nullable|string|in:gps,manual_address,manual_pin',
        ]);

        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        if (config('unificacion.interruptores.asistencia_app_servicio')) {
            $res = app(AttendanceService::class)->checkOut($colaborador->id, (float) $request->lat, (float) $request->lng);
            if ($res['status'] === 'no_open_attendance') {
                return response()->json(['message' => 'Sin check-in activo para cerrar.'], 422);
            }
            DB::table('talento_attendances')->where('id', $res['attendance']->id)
                ->update(['check_out_location_source' => $request->input('location_source', 'gps')]);
            $salida = $this->horaSinSenal($request, $res['attendance']->id, 'check_out');
            $this->alTerminarDia($colaborador, $salida, $request);
            return response()->json(['check_out_at' => $salida->toISOString()]);
        }

        $salida = HechoEn::de($request) ?? now();
        $updated = DB::table('talento_attendances')
            ->where('colaborador_id', $colaborador->id)
            ->whereDate('check_in_at', $salida->toDateString())
            ->whereNull('check_out_at')
            ->update([
                'check_out_at'              => $salida,
                'check_out_lat'             => $request->lat,
                'check_out_lng'             => $request->lng,
                'check_out_location_source' => $request->input('location_source', 'gps'),
                'status'                    => 'closed',
                'updated_at'                => now(),
            ]);

        if (! $updated) {
            return response()->json(['message' => 'Sin check-in activo para cerrar.'], 422);
        }
        $this->alTerminarDia($colaborador, $salida, $request);

        return response()->json(['check_out_at' => $salida->toISOString()]);
    }

    /**
     * 25-dic-2026 (planta externa): «la única forma en que no debe contar es que se cierre el día». Al iniciar su día
     * empieza solo el trayecto a la primera orden (TrayectosService::alIniciarDia; el jefe no). Si eso falla, el día
     * queda iniciado igual: el trayecto nunca impide marcar.
     */
    private function alIniciarDia(TalentoColaborador $colaborador, \Carbon\Carbon $entrada, Request $request): void
    {
        try {
            app(\App\Modules\Addons\Talento\Services\TrayectosService::class)->alIniciarDia($colaborador, $entrada,
                is_numeric($request->lat) ? (float) $request->lat : null, is_numeric($request->lng) ? (float) $request->lng : null);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * 2-dic-2026 (jefe de planta externa): al terminar su día se detiene lo que tuviera corriendo, para que una orden
     * de varios días no cuente la noche. Al día siguiente la continúa.
     */
    private function alTerminarDia(TalentoColaborador $colaborador, \Carbon\Carbon $salida, ?Request $request = null): void
    {
        // 10-dic-2026: si terminó el día sin marcar el regreso de comer, la comida termina a esa hora.
        DB::table('talento_attendances')->where('colaborador_id', $colaborador->id)
            ->whereDate('check_in_at', $salida->toDateString())
            ->whereNotNull('comida_inicio_at')->whereNull('comida_fin_at')
            ->update(['comida_fin_at' => $salida, 'updated_at' => now()]);

        if ($colaborador->user_id) {
            app(\App\Modules\Addons\Talento\Services\TiemposOrdenService::class)->detenerDe((int) $colaborador->user_id, 'dia', $salida);
            // Y el trayecto que trajera (el último del día).
            app(\App\Modules\Addons\Talento\Services\TrayectosService::class)->terminarAbierto((int) $colaborador->user_id, $salida, 'dia', null,
                is_numeric($request?->lat) ? (float) $request->lat : null, is_numeric($request?->lng) ? (float) $request->lng : null);
        }
    }

    /**
     * 23-nov-2026: la entrada o salida que se marcó sin señal y sube después lleva la hora del teléfono
     * (X-Hecho-En). Si llegó más de 10 minutos tarde queda señalada con las dos horas, para que el supervisor
     * la vea en Asistencia. Devuelve la hora que quedó.
     */
    private function horaSinSenal(Request $request, int $asistenciaId, string $campo): \Carbon\Carbon
    {
        $hecho = HechoEn::de($request);
        if (! $hecho) {
            return now();
        }
        $cambios = ["{$campo}_at" => $hecho, 'updated_at' => now()];
        if ($campo === 'check_in' && now()->diffInMinutes($hecho) > 10) {
            $previa = DB::table('talento_attendances')->where('id', $asistenciaId)->value('check_in_flag_reason');
            $cambios['check_in_flagged'] = true;
            $cambios['check_in_flag_reason'] = trim(($previa ? "{$previa}. " : '')
                . "Marcada sin señal a las {$hecho->format('H:i')}; llegó a las " . now()->format('H:i'));
        }
        DB::table('talento_attendances')->where('id', $asistenciaId)->update($cambios);

        return $hecho;
    }

    // ── Órdenes de Trabajo ────────────────────────────────────────────────────

    public function otsHoy(Request $request)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        return response()->json(['ots' => $this->unified->summaryForHoy($colaborador->id)]);
    }

    /**
     * Calendario de la app (2026-11-05): GET /talento/api/calendario?desde=YYYY-MM-DD&hasta=YYYY-MM-DD.
     * Solo lo de la persona en sesión; el rango se limita para que la consulta siga siendo ligera.
     */
    public function calendario(Request $request)
    {
        $data = $request->validate([
            'desde' => 'required|date_format:Y-m-d',
            'hasta' => 'required|date_format:Y-m-d|after_or_equal:desde',
        ]);

        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        if (\Carbon\Carbon::parse($data['desde'])->diffInDays($data['hasta']) > 62) {
            return response()->json(['message' => 'El rango no puede ser mayor a 62 días.'], 422);
        }

        return response()->json([
            'hoy'     => now()->toDateString(),
            'eventos' => $this->unified->calendarioDe($colaborador->id, $data['desde'], $data['hasta']),
        ]);
    }

    /**
     * Polling delta (item #606): GET /talento/api/cambios?since=<ISO8601>
     * Devuelve solo lo modificado desde `since`, scopeado al colaborador autenticado.
     * Sin `since` o inválido => ventana de las últimas 24 h. La app guarda `server_time`
     * y lo manda como próximo `since`.
     */
    public function cambios(Request $request)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        $serverTime = now();
        try {
            $since = $request->filled('since')
                ? \Carbon\Carbon::parse($request->query('since'))
                : $serverTime->copy()->subDay();
        } catch (\Throwable $e) {
            $since = $serverTime->copy()->subDay();
        }
        if ($since->lt($serverTime->copy()->subDays(7))) {
            $since = $serverTime->copy()->subDays(7);
        }

        $penalizaciones = \App\Modules\Addons\Talento\Models\TalentoPenalty::where('colaborador_id', $colaborador->id)
            ->where('updated_at', '>', $since)
            ->orderBy('updated_at')
            ->limit(100)
            ->get(['id', 'status', 'amount', 'updated_at']);

        $ots = $this->unified->cambiosDesde($colaborador->id, $since);

        return response()->json([
            'server_time'    => $serverTime->toISOString(),
            'ots'            => $ots,
            'penalizaciones' => $penalizaciones,
            'hay_cambios'    => count($ots) > 0 || $penalizaciones->isNotEmpty(),
        ]);
    }

    public function otShow(Request $request, int $id)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        $detail = $this->unified->detail($id, $colaborador->id);
        if (! $detail) {
            // 27-nov-2026 (jefe de planta externa: «le pongo ver orden y me dice no se pudo cargar»): quien supervisa la
            // ve sin poder trabajarla (`solo_ver`), con a quién se asignó, quién la cerró y cómo va. Mismo alcance que su
            // revisión en la app (RevisionOrdenesAppService): quien gestiona órdenes, todas; un supervisor, las de su gente.
            $deSuGente = app(RevisionOrdenesAppService::class)->detalle($request->user(), $id);
            if ($deSuGente) {
                return response()->json(['ot' => array_merge($deSuGente, ['solo_ver' => true, 'puede_reasignar' => $this->puedeReasignar($request, $id)], $this->notaEditable($request, $id), $this->eliminable($request, $id))]);
            }

            return response()->json(['message' => 'OT no encontrada.'], 404);
        }

        return response()->json(['ot' => $detail + ['puede_reasignar' => $this->puedeReasignar($request, $id)] + $this->notaEditable($request, $id) + $this->eliminable($request, $id)]);
    }

    /**
     * 7-dic-2026 (jefe de planta externa: dos órdenes en el mismo punto y «no tengo la opción de eliminarla»): ¿la app le
     * ofrece «Eliminar orden»? Con el permiso talento.ordenes.eliminar (el mismo de la web), la orden abierta y suya: la
     * creó, es de su gente (el alcance de la web) o es de planta externa y él es el jefe.
     */
    private function puedeEliminar(Request $request, int $id): bool
    {
        $user = $request->user();
        if (! $user->can('talento.ordenes.eliminar')) {
            return false;
        }
        $task = \App\Models\Task::whereNotNull('talento_type_id')->find($id);
        if (! $task || ! \App\Modules\Addons\Talento\Services\OrdenPendienteService::esAbierta($task)) {
            return false;
        }
        $visibles = app(\App\Modules\Addons\Talento\Services\AlcanceOrdenesService::class)->colaboradorIdsVisibles($user);
        if ($visibles === null || (int) $task->created_by === (int) $user->id) {
            return true;
        }
        if (\App\Modules\Addons\Talento\Support\PlantaExterna::esOrden($task)
            && \App\Modules\Addons\Talento\Support\PlantaExterna::esJefe(Actor::for($user)->talento())) {
            return true;
        }
        $asignados = TalentoColaborador::whereIn('user_id', $task->users()->pluck('users.id'))->pluck('id')->map(fn ($v) => (int) $v)->all();

        return (bool) array_intersect($asignados, $visibles);
    }

    private function eliminable(Request $request, int $id): array
    {
        if (! $this->puedeEliminar($request, $id)) {
            return ['puede_eliminar' => false];
        }

        return [
            'puede_eliminar'      => true,
            'motivos_eliminacion' => collect(\App\Modules\Addons\Talento\Services\OrdenPendienteService::MOTIVOS_ELIMINACION)
                ->map(fn ($texto, $valor) => ['valor' => $valor, 'texto' => $texto])->values()->all(),
        ];
    }

    /** DELETE /ots/{id} {motivo, detalle?} — 7-dic-2026: eliminar desde la app, igual que «Eliminar» de la web (#1225). */
    public function eliminarOrden(Request $request, int $id, \App\Modules\Addons\Talento\Services\OrdenPendienteService $ordenes)
    {
        $data = $request->validate([
            'motivo'  => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Modules\Addons\Talento\Services\OrdenPendienteService::MOTIVOS_ELIMINACION))],
            'detalle' => 'nullable|string|max:400|required_if:motivo,otro',
        ], [
            'motivo.required'     => 'Elige el motivo de la eliminación.',
            'motivo.in'           => 'Elige un motivo de la lista.',
            'detalle.required_if' => 'Escribe el motivo.',
        ]);
        if (! $this->puedeEliminar($request, $id)) {
            $existe = \App\Models\Task::whereNotNull('talento_type_id')->whereKey($id)->exists();

            return response()->json(['message' => $existe ? 'No puedes eliminar esta orden.' : 'OT no encontrada.'], $existe ? 403 : 404);
        }
        $r = $ordenes->eliminar($id, $data['motivo'], $data['detalle'] ?? null, (int) $request->user()->id);
        if (! $r['ok']) {
            return response()->json(['message' => $r['mensaje'] ?? 'No se pudo eliminar la orden.'], $r['codigo'] ?? 422);
        }

        return response()->json(['ok' => true, 'message' => 'Orden eliminada.', 'ligada' => $r['ligada'] ?? null]);
    }

    /** 3-dic-2026: ¿la app le ofrece «Editar nota»? Y la nota sola (con plantilla, el bloque NOTAS) para editarla. */
    private function notaEditable(Request $request, int $id): array
    {
        $task = \App\Models\Task::whereNotNull('talento_type_id')->find($id);
        $ordenes = app(\App\Modules\Addons\Talento\Services\OrdenPendienteService::class);

        return $task ? ['puede_editar_nota' => $ordenes->puedeEditarNota($task, $request->user()), 'nota_orden' => $ordenes->notaDe($task)]
            : ['puede_editar_nota' => false];
    }

    /** PUT /ots/{id}/nota-orden — la nota de la orden, con la misma regla que la web (OrdenPendienteService). */
    public function notaOrden(Request $request, int $id)
    {
        $data = $request->validate(['nota' => 'nullable|string|max:5000'], ['nota.max' => 'La nota no puede pasar de 5,000 letras.']);
        $r = app(\App\Modules\Addons\Talento\Services\OrdenPendienteService::class)->editarNota($id, $data['nota'] ?? null, $request->user());
        if (! $r['ok']) {
            return response()->json(['message' => $r['mensaje']], $r['codigo']);
        }

        return response()->json(['ok' => true, 'cambio' => $r['cambio']] + $this->notaEditable($request, $id));
    }

    /** GET /ots/{id}/cajas?q= — cajas del mapa para «Caja trabajada» (#3305); solo a quien puede cambiarla en esa orden. */
    public function cajas(Request $request, int $id, CajaTrabajadaService $cajas)
    {
        $this->ordenConCajaEditable($request, $id, $cajas);

        return response()->json(['cajas' => $cajas->buscar((string) $request->query('q', ''))]);
    }

    /** PUT /ots/{id}/caja — ligar o quitar (null) la caja trabajada (#3305). */
    public function caja(Request $request, int $id, CajaTrabajadaService $cajas)
    {
        $task = $this->ordenConCajaEditable($request, $id, $cajas);
        $data = $request->validate(['caja_id' => 'present|nullable|integer']);
        $cajaId = $data['caja_id'] !== null ? (int) $data['caja_id'] : null;
        if ($cajaId && ! $cajas->esCaja($cajaId)) {
            return response()->json(['message' => 'Eso no es una caja del mapa.'], 422);
        }
        $cajas->guardar($task, $cajaId, $request->user());

        return response()->json($cajas->resumen($task->refresh(), $request->user()));
    }

    private function ordenConCajaEditable(Request $request, int $id, CajaTrabajadaService $cajas): \App\Models\Task
    {
        $task = \App\Models\Task::whereNotNull('talento_type_id')->findOrFail($id);
        abort_unless($cajas->puedeEditar($task, $request->user()), 403, 'No puedes cambiar la caja de esta orden.');

        return $task;
    }

    /** 2-dic-2026: ¿la app le ofrece «Cambiar a quién está asignada»? La regla completa está en reasignarEnApp. */
    private function puedeReasignar(Request $request, int $id): bool
    {
        $user = $request->user();
        $task = \App\Models\Task::whereNotNull('talento_type_id')->find($id, ['id', 'talento_type_id', 'status']);
        if (! $task || ! in_array($task->status, ['ToDo', 'InProgress'], true)) {
            return false;
        }

        return $user->can('talento.work_orders.manage')
            || ($user->can(\App\Modules\Addons\Talento\Services\MapaCampoService::PERMISO_REVISAR) && \App\Modules\Addons\Talento\Support\PlantaExterna::esOrden($task));
    }

    /**
     * 11-nov-2026 (#1327): la foto de una evidencia para la app. La ruta va firmada (1 hora) y el
     * enlace solo lo arma el detalle de una orden asignada a quien lo pide; los documentos
     * sensibles (INE, comprobante de domicilio) no se sirven por aquí.
     */
    public function evidenciaFotoFirmada(int $id)
    {
        $media = TalentoWorkOrderMedia::findOrFail($id);
        abort_if($media->isSensitive(), 404);

        $path = app(FieldMediaService::class)->resolvePath($media);
        abort_unless(Storage::disk('local')->exists($path), 404, 'Archivo no encontrado.');

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=3600']);
    }

    // ── Health / tenant (sin auth — para validar URL antes de login) ─────────

    public function health()
    {
        $tenantName    = DB::table('settings')->where('key', 'tenant_name')->value('value');
        $tenantLogoUrl = DB::table('settings')->where('key', 'tenant_logo_url')->value('value');

        // Fallback: si no hay settings de tenant, usa datos de la empresa
        if (! $tenantName) {
            $info = DB::table('company_information')->first(['company_name', 'url_logo']);
            $tenantName = $info?->company_name ?? 'MegaISP';
            if (! $tenantLogoUrl && $info?->url_logo) {
                $raw = $info->url_logo;
                $base = request()->getSchemeAndHttpHost();
                $tenantLogoUrl = str_starts_with($raw, 'http') ? $raw : $base . '/' . ltrim($raw, '/');
            }
        }

        return response()->json([
            'ok'               => true,
            'app'              => 'MegaISP',
            'tenant_name'      => $tenantName,
            'tenant_logo_url'  => $tenantLogoUrl,
        ]);
    }

    // ── Branding dinámico ─────────────────────────────────────────────────────

    public function appBranding()
    {
        $info = DB::table('company_information')->first([
            'company_name', 'url_logo', 'talento_app_logo',
        ]);

        $logoUrl = null;
        $archivo = $this->archivoLogoApp($info);
        if ($archivo) {
            // 30-oct-2026: el archivo del servidor se da por /talento/api, que abre también desde fuera
            // de la oficina. ?v= cambia si se sube otro logo, para que el teléfono no use el anterior.
            $logoUrl = request()->getSchemeAndHttpHost() . '/talento/api/app/branding/logo?v=' . filemtime($archivo);
        } elseif ($info) {
            // talento_app_logo sobreescribe url_logo si está configurado
            $raw = $info->talento_app_logo ?: $info->url_logo;
            if ($raw) {
                // Si ya es URL absoluta la usamos tal cual; si es ruta relativa, la prefijamos
                // Prefijo: host real de la request (accesible desde el teléfono)
                $base = request()->getSchemeAndHttpHost();
                $logoUrl = str_starts_with($raw, 'http')
                    ? $raw
                    : $base . '/' . ltrim($raw, '/');
            }
        }

        return response()->json([
            'company_name' => $info?->company_name ?? 'Meganet',
            'logo_url'     => $logoUrl,
        ]);
    }

    public function appBrandingLogo()
    {
        $archivo = $this->archivoLogoApp(DB::table('company_information')->first(['url_logo', 'talento_app_logo']));
        abort_unless($archivo, 404);

        return response()->file($archivo, ['Cache-Control' => 'public, max-age=86400']);
    }

    /**
     * El archivo del logo de la app en el servidor (talento_app_logo o, si no hay, url_logo), o null
     * si es una dirección externa o no existe. Solo imágenes de public/ o de storage/app/public.
     */
    private function archivoLogoApp(?object $info): ?string
    {
        $raw = $info ? ($info->talento_app_logo ?: $info->url_logo) : null;
        if (! $raw || str_starts_with($raw, 'http')) {
            return null;
        }

        $archivo = realpath(public_path(ltrim($raw, '/')));
        if (! $archivo || ! is_file($archivo)) {
            return null;
        }
        $dentro = collect([realpath(public_path()), realpath(config('filesystems.disks.public.root'))])
            ->filter()
            ->contains(fn ($raiz) => str_starts_with($archivo, $raiz . DIRECTORY_SEPARATOR));
        $imagen = in_array(strtolower(pathinfo($archivo, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg', 'webp', 'gif'], true);

        return $dentro && $imagen ? $archivo : null;
    }

    public function tiposEvidencia(Request $request, int $id)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        $ot = $this->unified->findLight($id, $colaborador->id);
        if (! $ot) {
            return response()->json(['message' => 'OT no encontrada.'], 404);
        }

        // Todos los tipos de evidencia activos
        $tipos = DB::table('talento_evidence_types')
            ->orderBy('sort_order')
            ->get(['id', 'name', 'permite_varias', 'requiere_justificacion', 'es_lectura_dbm', 'es_firma'])
            ->map(fn($t) => [
                'id'                    => $t->id,
                'name'                  => $t->name,
                'permite_varias'        => (bool)$t->permite_varias,
                'requiere_justificacion'=> (bool)$t->requiere_justificacion,
                'es_lectura_dbm'        => (bool)$t->es_lectura_dbm,
                'es_firma'              => (bool)$t->es_firma,
            ]);

        // Tipos obligatorios para este tipo de OT (condition=null = siempre requeridos)
        $requeridos = DB::table('talento_ot_type_evidence_requirements')
            ->where('ot_type_id', $ot->type_id)
            ->whereNull('condition')
            ->pluck('evidence_type_id')
            ->values();

        // Tipos ya subidos: usa tarea_id o work_order_id según la fuente
        $fkCol   = $ot->is_task ? 'tarea_id' : 'work_order_id';
        $subidos = DB::table('talento_work_order_media')
            ->where($fkCol, $ot->id)
            ->whereNotNull('evidence_type_id')
            ->pluck('evidence_type_id')
            ->values();

        // 11-nov-2026 (#1347): las fotos ya tomadas, para verlas, quitarlas y volver a tomarlas.
        $captura = $this->unified->evidenciasParaCaptura($ot);

        // #1286: con una corrección pedida sobre la orden ya validada se ofrecen los tipos de la orden,
        // ninguno es obligatorio y «subidos» son los que ya tienen foto de esta corrección. Una orden
        // devuelta (en curso) queda como cualquier abierta.
        if (($captura['correccion']['estado'] ?? null) === 'pedida' && $captura['correccion']['modo'] === 'correccion') {
            $permitidos = $this->unified->tiposDeLaOrden((int) $ot->type_id);
            $tipos = $permitidos === null ? $tipos : $tipos->filter(fn ($t) => in_array((int) $t['id'], $permitidos, true))->values();
            $requeridos = collect();
            $subidos = collect($captura['evidencias'])
                ->filter(fn ($e) => (int) ($e->correccion_id ?? 0) === $captura['correccion']['id'])
                ->pluck('type_id')->unique()->values();
        }

        return response()->json(array_merge([
            'tipos'     => $tipos,
            'requeridos'=> $requeridos,
            'subidos'   => $subidos,
        ], $captura));
    }

    /** #1286: el técnico envía al supervisor las fotos de la corrección que le pidió. */
    public function enviarCorreccion(Request $request, int $id)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        $request->validate(['nota' => 'nullable|string|max:1000']);

        $ot = $this->unified->findLight($id, $colaborador->id);
        if (! $ot || ! $ot->is_task) {
            return response()->json(['message' => 'OT no encontrada.'], 404);
        }

        $result = app(CorreccionEvidenciasService::class)->enviar($ot->id, $request->user()->id, $request->input('nota'));
        if (! $result['success']) {
            return response()->json(collect($result)->except(['success', 'status_code'])->all(), $result['status_code']);
        }

        return response()->json(['message' => 'Corrección enviada a tu supervisor.']);
    }

    /** #1202: el técnico guarda los datos de la plantilla que se capturan al cerrar (campos y materiales). */
    public function guardarDatosCierre(Request $request, int $id)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        $request->validate(['datos' => 'nullable|array', 'checklist' => 'nullable|array']);
        $result = $this->unified->guardarDatosCierre(
            $id, $colaborador->id, (array) $request->input('datos', []), (array) $request->input('checklist', []), $request->user()->id
        );
        if (! $result['success']) {
            return response()->json(collect($result)->except(['success', 'status_code'])->all(), $result['status_code']);
        }

        return response()->json(['plantilla' => $result['data']]);
    }

    /** 11-nov-2026 (#1347): el técnico quita una foto que salió mal (orden pendiente o en curso). */
    public function eliminarEvidencia(Request $request, int $id, int $mediaId)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        $result = $this->unified->eliminarEvidencia($id, $mediaId, $colaborador->id, $request->user()->id);
        if (! $result['success']) {
            return response()->json(collect($result)->except(['success', 'status_code'])->all(), $result['status_code']);
        }

        return response()->json(['message' => 'Foto eliminada.']);
    }

    public function otEvidencia(Request $request, int $id)
    {
        // 2026-11-05: la firma llega del pad de la app en PNG; con solo JPG nunca se podía guardar.
        // Las fotos siguen siendo solo JPG.
        $esFirma = DB::table('talento_evidence_types')->where('id', (int) $request->input('evidence_type_id'))->value('es_firma');

        $request->validate([
            'foto'             => 'required|file|mimes:' . ($esFirma ? 'png,jpg,jpeg' : 'jpg,jpeg') . '|max:10240',
            'evidence_type_id' => 'required|integer|exists:talento_evidence_types,id',
            'lat'              => 'required|numeric',
            'lng'              => 'required|numeric',
            'accuracy'         => 'nullable|numeric',
            'potencia_dbm'     => 'nullable|numeric',
            'justificacion'    => 'nullable|string|max:500',
            'is_mock_location' => 'nullable|boolean',
            'origen_captura'   => 'nullable|in:camara,galeria',
            'longitud_onda_nm' => 'nullable|in:1490,1310',
            'captured_at'      => 'nullable|date',
            'client_uuid'      => 'nullable|string|max:36',
            'serial'           => 'nullable|string|max:100',
            // 30-nov-2026: el técnico decidió dejar una foto que el servidor marcó como oscura o borrosa.
            'forzar_foto'      => 'nullable|boolean',
        ]);

        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        // 7-dic-2026 (jefe de planta externa): la foto de la galería solo la sube el jefe; los demás, con la cámara de la app
        // (del 4 al 7-dic no la subía nadie). Desde el 9-dic, solo el supervisor del área Planta externa (PermisosApp::galeria).
        if ($request->input('origen_captura') === 'galeria' && ! PermisosApp::galeria($request->user(), $colaborador)) {
            return response()->json(['message' => 'Solo se aceptan fotos tomadas en el momento con la cámara de la app.', 'code' => 'GALERIA_SIN_PERMISO'], 403);
        }

        // Idempotencia: si ya existe un media con este client_uuid, devolver el previo
        if ($request->client_uuid) {
            $prev = DB::table('talento_work_order_media')
                ->where('client_uuid', $request->client_uuid)
                ->first();
            if ($prev) {
                return response()->json([
                    'media_id'  => $prev->id,
                    'salud_red' => null,
                ], 200);
            }
        }

        $result = $this->unified->subirEvidencia(
            $id,
            $colaborador->id,
            array_merge(
                $request->only(['evidence_type_id', 'lat', 'lng', 'accuracy', 'potencia_dbm', 'justificacion', 'is_mock_location', 'origen_captura', 'longitud_onda_nm', 'captured_at', 'serial', 'forzar_foto']),
                ['client_uuid' => $request->client_uuid]
            ),
            $request->file('foto'),
            $request->user()->id
        );

        if (! $result['success']) {
            return response()->json(
                collect($result)->except(['success', 'status_code'])->all(),
                $result['status_code']
            );
        }

        return response()->json([
            'media_id'  => $result['media_id'],
            'salud_red' => $result['salud_red'],
        ], 201);
    }

    // ── Auto-update ───────────────────────────────────────────────────────────

    public function latestRelease(Request $request)
    {
        $currentCode = (int)$request->query('version_code', 0);

        $latest = DB::table('talento_app_releases')
            ->where('active', true)
            ->orderByDesc('version_code')
            ->first();

        if (! $latest || $latest->version_code <= $currentCode) {
            return response()->json(['update_available' => false]);
        }

        return response()->json([
            'update_available' => true,
            'version_name'     => $latest->version_name,
            'version_code'     => $latest->version_code,
            'apk_url'          => $latest->apk_url,
            'changelog'        => $latest->changelog,
            'is_mandatory'     => (bool)$latest->is_mandatory,
        ]);
    }

    // ── Transiciones de estado OT ─────────────────────────────────────────────

    public function iniciarOT(Request $request, int $id)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        $result = $this->unified->iniciar($id, $colaborador->id);

        if (! $result['success']) {
            return response()->json(['message' => $result['message']], $result['status_code']);
        }

        return response()->json(['status' => $result['status'], 'started_at' => $result['started_at']]);
    }

    /** POST /talento/api/ots/{id}/pausar — 2-dic-2026: deja de contar su tiempo en la orden (sigue en curso). */
    public function pausarOT(Request $request, int $id)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();
        $result = $this->unified->pausar($id, $colaborador->id);

        return $result['success']
            ? response()->json(['ok' => true, 'tiempo' => $result['tiempo']])
            : response()->json(['message' => $result['message']], $result['status_code']);
    }

    /** POST /talento/api/ots/{id}/continuar — 2-dic-2026: vuelve a contar su tiempo en la orden. */
    public function continuarOT(Request $request, int $id)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();
        $result = $this->unified->continuar($id, $colaborador->id);

        return $result['success']
            ? response()->json(['ok' => true, 'tiempo' => $result['tiempo']])
            : response()->json(['message' => $result['message']], $result['status_code']);
    }

    /**
     * POST /talento/api/ots/{id}/reasignar {colaborador_id} — 2-dic-2026 (jefe de planta externa): cambiar a quién
     * está asignada una orden abierta desde la app. Quién puede y a quién: OrdenTrabajoUnifiedService::reasignarEnApp.
     */
    public function reasignarOT(Request $request, int $id)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();
        $data = $request->validate(['colaborador_id' => 'required|integer'], ['colaborador_id.required' => 'Elige a quién pasarla.']);

        $result = $this->unified->reasignarEnApp($id, (int) $data['colaborador_id'], $request->user());
        if (! $result['success']) {
            return response()->json(['message' => $result['message']], $result['status_code']);
        }

        return response()->json(['ok' => true, 'asignada_a' => $result['asignada_a']]);
    }

    /**
     * 30-nov-2026 (David e Irving): mide la bajada o la subida del cliente de la orden en su MikroTik mientras la app
     * genera tráfico por su WiFi. Tarda unos 8 segundos. Solo quien tiene asignada la orden.
     */
    public function medirVelocidad(Request $request, int $id)
    {
        $request->validate(['fase' => 'required|in:bajada,subida']);
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        $task = \App\Models\Task::whereKey($id)
            ->whereHas('users', fn ($q) => $q->where('users.id', $request->user()->id))
            ->first();
        if (! $task) {
            return response()->json(['message' => 'OT no encontrada.'], 404);
        }
        $r = app(\App\Modules\Addons\Talento\Services\VelocidadClienteService::class)->medir($task, $request->fase, (int) $request->user()->id);

        return response()->json(collect($r)->except(['success', 'status_code'])->all(), $r['status_code'] ?? 200);
    }

    public function completarOT(Request $request, int $id)
    {
        $request->validate([
            'nota_tecnico'    => 'nullable|string|max:1000',
            // 2-dic-2026: por qué tardó más de lo estimado (si se pasó, es obligatorio).
            'motivo_excedido' => 'nullable|string|max:2000',
            // #3149: cambio de domicilio, ¿se retiró el drop anterior?
            'drop_anterior_retirado' => 'nullable|boolean',
        ]);

        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        // Completar NO escribe en el ledger — los puntos/pago se acreditan
        // únicamente cuando un admin valida la OT (status validated) desde la web.
        $result = $this->unified->completar(
            $id,
            $colaborador->id,
            $request->only(['nota_tecnico', 'motivo_excedido', 'drop_anterior_retirado']) + ['canal' => 'app']
        );

        if (! $result['success']) {
            return response()->json(
                collect($result)->except(['success', 'status_code'])->all(),
                $result['status_code']
            );
        }

        return response()->json([
            'status'       => $result['status'],
            'completed_at' => $result['completed_at'],
            'dbm_tier'     => $result['dbm_tier'],
            // 24-dic-2026 (planta externa): el trayecto a la siguiente orden ya empezó solo.
            'trayecto_iniciado' => $result['trayecto_iniciado'] ?? false,
        ]);
    }

    // ── Incidencia ("No puedo completar") ────────────────────────────────────

    public function reportarIncidencia(Request $request, int $id)
    {
        $request->validate([
            // #1326: misma lista que IncidenciasOrdenService (incluye «El cliente canceló»).
            'motivo'      => 'required|in:' . implode(',', array_keys(IncidenciasOrdenService::MOTIVOS)),
            'nota'        => 'nullable|string|max:1000',
            'lat'         => 'nullable|numeric',
            'lng'         => 'nullable|numeric',
            'client_uuid' => 'nullable|string|max:36',
        ]);

        if ($request->input('motivo') === 'otro' && empty(trim($request->input('nota', '')))) {
            return response()->json(['message' => 'El campo nota es obligatorio cuando el motivo es "otro".', 'code' => 'NOTA_REQUERIDA'], 422);
        }

        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        // Idempotencia: si ya existe una incidencia con este client_uuid, devolver la previa
        if ($request->client_uuid) {
            $prev = DB::table('talento_work_order_incidents')
                ->where('client_uuid', $request->client_uuid)
                ->first();
            if ($prev) {
                return response()->json([
                    'incident_id' => $prev->id,
                    'status'      => 'incidencia',
                ], 200);
            }
        }

        $result = $this->unified->reportarIncidencia(
            $id,
            $colaborador->id,
            array_merge(
                $request->only(['motivo', 'nota', 'lat', 'lng']),
                ['client_uuid' => $request->client_uuid]
            ),
            $request->user()->id
        );

        if (! $result['success']) {
            return response()->json(['message' => $result['message']], $result['status_code']);
        }

        return response()->json([
            'incident_id' => $result['incident_id'],
            'status'      => $result['status'],
        ], 201);
    }

    // ── Nota del técnico (edición libre) ─────────────────────────────────────

    public function guardarNota(Request $request, int $id)
    {
        $request->validate(['nota_tecnico' => 'nullable|string|max:1000']);

        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        $result = $this->unified->guardarNota(
            $id,
            $colaborador->id,
            $request->input('nota_tecnico')
        );

        if (! $result['success']) {
            return response()->json(['message' => $result['message']], $result['status_code']);
        }

        return response()->json(['ok' => true]);
    }

    // ── Reprogramar ─────────────────────────────────────────────────────────

    /**
     * POST /talento/api/ots/{id}/reprogramar: la persona mueve SU orden a otro día y dice por qué
     * (item #1158). Las reglas son las de «Mi día» en la web; el motivo queda en el historial.
     */
    public function reprogramarOT(Request $request, int $id)
    {
        $data = $request->validate([
            'fecha'  => 'required|date',
            'motivo' => 'required|string|min:5|max:500',
        ], [
            'fecha.required'  => 'Elige el nuevo día.',
            'motivo.required' => 'Escribe por qué se mueve la orden.',
            'motivo.min'      => 'Escribe por qué se mueve la orden.',
        ]);

        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        $r = $this->unified->reprogramarPropia($id, $colaborador->id, $data['fecha'], $data['motivo'], $request->user()->id);
        if (! $r['ok']) {
            return response()->json(['message' => $r['mensaje']], $r['codigo']);
        }

        return response()->json($r);
    }

    // ── Historial de OTs ──────────────────────────────────────────────────────

    public function otHistorial(Request $request)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        return response()->json(
            $this->unified->historial(
                $colaborador->id,
                $request->query('estado'),
                $request->query('fecha')
            )
        );
    }

    /**
     * Órdenes de la semana de pago (18-nov-2026, app 1.34): GET /talento/api/ots/semana[?semana=anterior].
     * Los puntos son los del pago (countBillableUnits) y la cuota la de la regla vigente en el período,
     * igual que LiquidationService::breakdown, sin simular la liquidación (la lista se abre a menudo).
     */
    public function otSemana(Request $request)
    {
        // 1.35: además de actual/anterior, una semana del historial por su sábado de apertura.
        $data = $request->validate(['semana' => ['nullable', 'regex:/^(actual|anterior|\d{4}-\d{2}-\d{2})$/']]);

        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        $semana = $data['semana'] ?? 'actual';
        $actual = \App\Modules\Addons\Talento\Support\PayWeek::current();
        $w      = match ($semana) {
            'actual'   => $actual,
            'anterior' => \App\Modules\Addons\Talento\Support\PayWeek::lastCompleted(),
            default    => \App\Modules\Addons\Talento\Support\PayWeek::boundsFor(\Carbon\Carbon::parse($semana)->addDay()),
        };
        $enCurso = $w['period_start'] === $actual['period_start'];
        $ordenes = collect($this->unified->semanaDe($colaborador->id, $w, $enCurso));
        $grupos  = $ordenes->countBy('grupo');

        return response()->json([
            'semana'             => in_array($semana, ['actual', 'anterior'], true) ? $semana : $w['period_start'],
            'periodo_inicio'     => $w['period_start'],
            'periodo_fin'        => $w['period_end'],
            'puntos'             => $this->puntosDeLaSemana($colaborador->id, $w),
            'cuota'              => $this->cuotaDeLaSemana($colaborador->id, $w),
            'puntos_por_validar' => round($ordenes->where('grupo', 'por_validar')->sum('puntos'), 1),
            'conteo'             => [
                'por_hacer'   => $grupos['por_hacer'] ?? 0,
                'por_validar' => $grupos['por_validar'] ?? 0,
                'validadas'   => $grupos['validada'] ?? 0,
                'otras'       => $grupos['otra'] ?? 0,
            ],
            'ordenes'            => $ordenes->values(),
        ]);
    }

    /**
     * Órdenes de la app 1.35 (18-nov-2026): GET /talento/api/ots/por-pagar — lo terminado que aún no se
     * paga: las que esperan validación y, por semana, las validadas cuya semana no está pagada. Cada
     * semana con sus puntos del pago (countBillableUnits) y la cuota de la regla vigente entonces.
     */
    public function otPorPagar(Request $request)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        $actual = \App\Modules\Addons\Talento\Support\PayWeek::current();
        $lista  = $this->unified->porPagarDe($colaborador->id);

        return response()->json([
            'por_validar'        => $lista['por_validar'],
            'puntos_por_validar' => round(collect($lista['por_validar'])->sum('puntos'), 1),
            'semanas'            => collect($lista['semanas'])->map(fn (array $s) => [
                'periodo_inicio' => $s['window']['period_start'],
                'periodo_fin'    => $s['window']['period_end'],
                'estado'         => $s['window']['period_start'] === $actual['period_start']
                    ? 'en_curso'
                    : ($s['liquidacion']?->status === 'closed' ? 'liquidada' : 'por_pagar'),
                'puntos'         => $this->puntosDeLaSemana($colaborador->id, $s['window']),
                'cuota'          => $this->cuotaDeLaSemana($colaborador->id, $s['window']),
                'monto'          => $s['liquidacion'] ? (float) $s['liquidacion']->gross_pay : null,
                'ordenes'        => $s['ordenes'],
            ])->values(),
        ]);
    }

    /** Historial de la app 1.35: GET /talento/api/ots/semanas — semanas cerradas y si ya se pagaron. */
    public function otSemanas(Request $request)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        return response()->json(['semanas' => $this->unified->historialSemanasDe($colaborador->id)]);
    }

    /** Puntos de la semana que entran al pago: el mismo número que la liquidación. */
    private function puntosDeLaSemana(int $colaboradorId, array $w): int
    {
        return app(\App\Modules\Addons\Talento\Services\LiquidationService::class)
            ->countBillableUnits($colaboradorId, $w)['total'];
    }

    /** Cuota semanal de la regla de pago vigente al cierre de esa semana (0 si no tiene). */
    private function cuotaDeLaSemana(int $colaboradorId, array $w): int
    {
        $regla = app(\App\Modules\Addons\Talento\Services\ReglaDePagoService::class)
            ->datos($colaboradorId, $w['period_end'] . ' 23:59:59');

        return $regla ? (int) TalentoCompensationRule::cuotaSemanal($regla) : 0;
    }

    // ── Compensación ──────────────────────────────────────────────────────────

    public function compensacionSemana(Request $request)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        // Semana de pago vigente (PayWeek): Sáb 18:00 → Sáb 18:00, alineada al motor de pago.
        $w         = \App\Modules\Addons\Talento\Support\PayWeek::current();
        $inicio    = $w['period_start'];
        $fin       = $w['period_end'];
        $filtroIni = $w['start_instant'];
        $filtroFin = $w['end_instant'];

        // Unidades facturables — PUNTO ÚNICO DE VERDAD (item #241): reusa countBillableUnits()
        // (misma fuente que la liquidación y el breakdown del portal: OTs + órdenes de Talento de campo o internas +
        // puntos de proyecto externo) en vez de recalcular a mano, para que la app móvil muestre
        // exactamente las unidades que se pagan.
        $unidades = app(\App\Modules\Addons\Talento\Services\LiquidationService::class)
            ->countBillableUnits($colaborador->id, $w)['total'];

        // Cuota, sueldo base y sobreproducción: el mismo desglose que el pago (LiquidationService::
        // breakdown), con la regla asignada a la persona. Antes la cuota salía de la regla global de
        // técnico (vendedor y mostrador veían 216) y el proyectado solo sumaba el libro de cuentas,
        // sin sueldo base ni sobreproducción.
        $desglose = app(\App\Modules\Addons\Talento\Services\LiquidationService::class)
            ->breakdown($colaborador->id, $w);
        $cuota = $desglose['quota'];

        // Movimientos del ledger esta semana (tabla: talento_ledger_entries)
        $movimientos = DB::table('talento_ledger_entries')
            ->where('colaborador_id', $colaborador->id)
            // La semana exacta, como el portal web: con "entre inicio y fin" entraban también los
            // de la semana anterior, porque comparten el sábado de corte.
            ->where('period_start', $inicio)
            ->where('period_end', $fin)
            ->orderByDesc('created_at')
            ->get([
                'id',
                'type as tipo',
                'concept as concepto',
                'amount as monto',
                'reference_type as categoria',
                'created_at as fecha',
            ])
            ->map(fn($m) => array_merge((array)$m, [
                'tipo' => strtoupper($m->tipo), // credit→CREDIT, debit→DEBIT para la app
            ]))
            ->toArray();

        // Proyectado = lo que pagaría «Calcular» (2026-10-28). Antes sumaba los movimientos del libro
        // al sueldo base completo: no descontaba faltas, ni el préstamo ni el fondo hasta calcular la
        // semana. «Otros» es lo que separa el monto del sueldo y la sobreproducción: bonos menos
        // penalizaciones, préstamo y fondo.
        $pago       = $desglose['pago'];
        $proyectado = $pago['a_pagar'];
        $otros      = $proyectado - $pago['sueldo_base'] - $pago['sobreproduccion'];

        // ── Bono de salud de red ──────────────────────────────────────────────
        // Promedio de potencia dBm de evidencias tipo lectura_dbm de la semana
        $avgDbm = app(\App\Modules\Addons\Talento\Services\CompensacionService::class)
            ->dbmPromedio($colaborador->id, $w);

        $bonoSaludTier  = null;
        $bonoSaludMonto = 0;
        if ($avgDbm !== null) {
            $umbral = DB::table('talento_dbm_thresholds')
                ->where(fn($q) => $q->whereNull('dbm_min')->orWhere('dbm_min', '<=', $avgDbm))
                ->where(fn($q) => $q->whereNull('dbm_max')->orWhere('dbm_max', '>=', $avgDbm))
                ->orderByDesc('id')
                ->first();
            if ($umbral) {
                $bonoSaludTier = $umbral->categoria;
                if ($umbral->aplica_bono) {
                    $bonoSaludMonto = (float)(DB::table('settings')
                        ->where('key', 'talento_health_bonus_amount')
                        ->value('value') ?? 30);
                }
            }
        }

        // ── Reversiones / garantía (ventana 6 meses) ─────────────────────────
        $reversiones = DB::table('talento_ledger_entries')
            ->where('colaborador_id', $colaborador->id)
            ->where('type', 'debit')
            ->whereIn('reference_type', ['garantia', 'reversion', 'warranty', 'chargeback'])
            ->where('created_at', '>=', now()->subMonths(6)->toDateString())
            ->orderByDesc('created_at')
            ->get([
                'id',
                'concept as concepto',
                'amount as monto',
                'reference_type as tipo',
                'created_at as fecha',
                'notes',
            ])
            ->toArray();

        return response()->json([
            'periodo_inicio'   => $inicio,
            'periodo_fin'      => $fin,
            'corte'            => $fin,
            'unidades'         => $unidades,
            'cuota'            => (int)$cuota,
            'sueldo_base'      => $pago['sueldo_base'],
            'valor_por_unidad' => $desglose['value_per_unit'],
            'sobreproduccion'  => $pago['sobreproduccion'],
            'otros'            => round($otros, 2),
            'proyectado'       => round($proyectado, 2),
            'movimientos'      => $movimientos,
            'bono_salud_red'   => [
                'dbm_promedio' => $avgDbm !== null ? round((float)$avgDbm, 2) : null,
                'tier'         => $bonoSaludTier,
                'monto'        => $bonoSaludMonto,
            ],
            'reversiones'      => $reversiones,
        ]);
    }

    // ── Embajador / Vendedor (resumen de solo lectura, item #28) ────────────────

    /**
     * Resumen self-scoped (por el colaborador del token) de sus datos como
     * embajador (referidos/comisiones) y como vendedor, si aplica.
     *
     * NO reusa TalentoEmbajadoresController::embajadorData()/sellerData() tal cual:
     * ese controller exige `$this->authorize('talento.view')` (permiso admin) que un
     * colaborador de campo normal no tiene, y además sus queries referencian columnas/
     * tablas que ya no existen en el esquema real (`clients.name`/`email`,
     * `referral_commissions.amount`, `referral_rewards.amount`, `sellers.name`/
     * `commission_percentage`, tabla `transaction_sellers` — verificado por Schema
     * contra la BD viva de dev el 2026-08-26; hallazgo registrado aparte). Este método
     * usa el esquema real vigente.
     */
    public function embajadorResumen(Request $request)
    {
        $colaborador = $this->resolveColaborador($request);
        if (! $colaborador) return $this->noColaborador();

        return response()->json([
            'embajador' => $this->embajadorSummaryFor($colaborador),
            'vendedor'  => $this->sellerSummaryFor($colaborador),
        ]);
    }

    private function embajadorSummaryFor(TalentoColaborador $colaborador): array
    {
        $email = $colaborador->user?->email;

        // clients no tiene name/email propios — viven en client_main_information (client_id FK).
        $client = $email
            ? DB::table('clients')
                ->join('client_main_information as cmi', 'cmi.client_id', '=', 'clients.id')
                ->where('cmi.email', $email)
                ->first(['clients.id as id', 'cmi.name as name'])
            : null;

        if (! $client) {
            return ['is_ambassador' => false, 'message' => 'No está registrado como cliente/embajador'];
        }

        $referralCount = \App\Models\Referrals\Referral::where('embajador_id', $client->id)->count();

        if ($referralCount === 0) {
            return [
                'is_ambassador' => false,
                'client_id'     => $client->id,
                'client_name'   => $client->name,
                'message'       => 'Es cliente pero no tiene referidos como embajador',
            ];
        }

        $referrals = \App\Models\Referrals\Referral::where('embajador_id', $client->id)
            ->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'referred_client_id', 'status', 'commissions_paid_count', 'commission_window_start']);

        $referredIds = $referrals->pluck('referred_client_id')->filter()->values();
        $referredNames = $referredIds->isEmpty() ? collect() : DB::table('clients')
            ->join('client_main_information as cmi', 'cmi.client_id', '=', 'clients.id')
            ->whereIn('clients.id', $referredIds)
            ->pluck('cmi.name', 'clients.id');

        $referrals = $referrals->map(fn ($r) => [
            'id'                      => $r->id,
            'referred_client_id'      => $r->referred_client_id,
            'referred_client_name'    => $referredNames[$r->referred_client_id] ?? null,
            'status'                  => $r->status,
            'commissions_paid_count'  => $r->commissions_paid_count,
            'commission_window_start' => $r->commission_window_start,
        ]);

        // total_commissions = lo que ESTE cliente ganó como beneficiario (cualquier nivel del
        // árbol multinivel), no solo lo generado por sus referidos directos.
        $totalCommissions = \App\Models\Referrals\ReferralCommission::where('beneficiary_id', $client->id)
            ->sum('commission_amount');

        $pendingRewards = \App\Models\Referrals\ReferralReward::where('embajador_id', $client->id)
            ->where('status', 'pending')
            ->sum('plan_value_snapshot');

        return [
            'is_ambassador'     => true,
            'client_id'         => $client->id,
            'client_name'       => $client->name,
            'total_referrals'   => $referralCount,
            'total_commissions' => round((float)$totalCommissions, 2),
            'pending_rewards'   => round((float)$pendingRewards, 2),
            'recent_referrals'  => $referrals,
        ];
    }

    /**
     * Vendedor (Módulo Vendedores, `App\Models\Seller`) — solo detección de existencia.
     * NO calcula comisiones/transacciones aquí: ese cálculo depende de `commissions_rules`
     * (múltiples modos: fijo/porcentaje/bono, por tipo de vendedor) sin una fuente única
     * de "comisión de las últimas 4 semanas" ya resuelta — construirlo bien es trabajo
     * aparte (sub-item registrado), no una lectura directa de columnas.
     */
    private function sellerSummaryFor(TalentoColaborador $colaborador): array
    {
        $seller = \App\Models\Seller::with('user:id,name')
            ->where('user_id', $colaborador->user_id)
            ->first();

        if (! $seller) {
            return ['is_seller' => false, 'message' => 'No está registrado como vendedor'];
        }

        return [
            'is_seller'   => true,
            'seller_id'   => $seller->id,
            'seller_name' => $seller->user?->name,
            'message'     => 'Comisiones de vendedor: pendiente (ver sub-item de seguimiento)',
        ];
    }

    // ── Registro de token FCM ─────────────────────────────────────────────────

    public function registerDeviceToken(Request $request)
    {
        $request->validate([
            'token'    => 'required|string|max:512',
            'platform' => 'nullable|in:android,ios',
        ]);

        $userId = $request->user()->id;

        // El teléfono es de quien inició sesión al final: el usuario anterior deja de recibir aquí.
        DB::table('talento_device_tokens')->where('token', $request->token)->where('user_id', '!=', $userId)->delete();

        DB::table('talento_device_tokens')->updateOrInsert(
            ['user_id' => $userId, 'token' => $request->token],
            [
                'platform'   => $request->input('platform', 'android'),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return response()->json(['ok' => true]);
    }

    // ── Push helper (disparo interno al asignar OT) ───────────────────────────

    /** Aviso al teléfono (FCM v1). Sin Firebase configurado no sale: queda GET /talento/api/avisos. */
    public static function sendPushToUser(int $userId, string $title, string $body, array $data = []): void
    {
        $tokens = DB::table('talento_device_tokens')
            ->where('user_id', $userId)
            ->pluck('token')
            ->toArray();

        if (empty($tokens)) return;

        $fcm = app(FcmV1Service::class);

        if (! $fcm->configurado()) {
            \Illuminate\Support\Facades\Log::warning('Firebase (FIREBASE_*) no configurado — push no enviado', compact('userId'));
            return;
        }

        $invalidos = $fcm->enviar($tokens, $title, $body, $data)['invalidos'];

        if ($invalidos) {
            DB::table('talento_device_tokens')->whereIn('token', $invalidos)->delete();
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function resolveColaborador(Request $request): ?TalentoColaborador
    {
        return TalentoColaborador::where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->first();
    }

    private function noColaborador()
    {
        return response()->json(['message' => 'Sin perfil de colaborador activo.'], 403);
    }

    /**
     * Quién es la persona, para que la app arme sus pestañas por rol (2026-10-21). Antes leía
     * columnas que talento_colaboradores no tiene (nombre/tipo/telefono): el nombre llegaba
     * vacío y todos eran 'technician'. El rol sale de Actor::trackPrincipal(), igual que el
     * portal web.
     */
    private function colaboradorPayload(TalentoColaborador $col): array
    {
        $user  = $col->user;
        $actor = Actor::for($user);
        $track = $actor->trackPrincipal();
        $puedeRevisar = (bool) $user?->can(MapaCampoService::PERMISO_REVISAR);
        $app = PermisosApp::de($user, $col);

        return [
            'id'           => $col->id,
            'nombre'       => trim(($user?->name ?? '') . ' ' . ($user?->father_last_name ?? '')),
            'tipo'         => match (true) {
                str_starts_with($track, 'tecnico_') => 'technician',
                $track === 'vendedor'               => 'seller',
                $track === 'mostrador'              => 'counter',
                default                             => 'generic',
            },
            'track'        => $track,
            'es_tecnico'   => $actor->esTecnico(),
            'es_vendedor'  => $actor->esVendedorTrack(),
            'es_mostrador' => $actor->esMostradorTrack(),
            'tiene_equipo' => $actor->tieneEquipo(),
            // 28-nov-2026: en el mapa de la app ve dónde va su gente que ya inició su día.
            've_gente'     => TalentoMobileUbicacionController::alcance($user) !== [],
            // 22-dic-2026 (app 1.63): administración ve a todos los que iniciaron su día con otro nombre; el supervisor, a
            // su gente. La app pone el título arriba y la etiqueta corta en la pestaña.
            'gente_titulo'   => TalentoMobileUbicacionController::veATodos($user) ? 'Trabajadores activos' : 'Mi gente',
            'gente_etiqueta' => TalentoMobileUbicacionController::veATodos($user) ? 'Activos' : 'Mi gente',
            // 7-dic-2026: «Tiempos de mi gente» (horas en órdenes y traslados, eficiencia y calidad por día o semana).
            've_tiempos'   => TalentoTrayectosController::veTiempos($user),
            // 13-nov-2026: revisa las órdenes terminadas de su equipo (validar o devolver con nota).
            'puede_validar_ordenes' => $user ? app(RevisionOrdenesAppService::class)->disponible($user) : false,
            // 20-nov-2026: pestaña «Mapa» solo para planta externa y su supervisor.
            've_mapa'      => $app['mapa'],
            // 12-dic-2026 (app 1.61): el mapa de trabajo se llama «P. externa» para el área (y quien revisa sus pines);
            // al encargado de otra área que lo tiene por «Mi gente» se le llama así.
            'es_planta_externa' => \App\Modules\Addons\Talento\Support\PlantaExterna::esDelArea($col)
                || \App\Modules\Addons\Talento\Support\PlantaExterna::esJefe($col),
            // 21-nov-2026: qué hace en la app, por su puesto o por los permisos «App de campo» de su rol.
            'app'          => $app,
            // 24-nov-2026: las secciones de Talento que le tocan (las demás no le salen en la app).
            'secciones'    => $user ? SeccionesApp::de($user, $col, $app) : SeccionesApp::BASE,
            // 20-nov-2026: el encargado revisa en la app los pines que le mandan (y cuántos esperan).
            'puede_revisar_pines' => $puedeRevisar,
            'pines_por_revisar'   => $puedeRevisar ? app(EvaluacionHallazgosService::class)->totalPendientes($user) : 0,
            // 23-nov-2026 (#1314): el aviso de ubicación que acepta antes de grabar su primer recorrido.
            'aviso_ubicacion' => $app['mapa'] && $user ? [
                'version'  => (int) config('talento.recorridos.aviso_version', 1),
                'aceptado' => DB::table('talento_avisos_ubicacion')->where('user_id', $user->id)
                    ->where('version', (int) config('talento.recorridos.aviso_version', 1))->exists(),
            ] : null,
            'email'        => $user?->email,
            'telefono'     => $user?->phone,
        ];
    }

    private function otSummary(TalentoWorkOrder $ot): array
    {
        // Cliente: primero via client_main_information (tiene nombre completo y dirección),
        // fallback a clients→users para clientes migrados con user_id.
        $clientName    = null;
        $clientAddress = null;
        $clientPhone   = null;
        if ($ot->client_id) {
            $info = DB::table('client_main_information')
                ->where('client_id', $ot->client_id)
                ->first(['name', 'father_last_name', 'mother_last_name', 'address', 'phone']);
            if ($info) {
                $clientName    = trim(implode(' ', array_filter([
                    $info->name,
                    $info->father_last_name,
                    $info->mother_last_name,
                ]))) ?: null;
                $clientAddress = $info->address ?: null;
                $clientPhone   = $info->phone   ?: null;
            } else {
                // fallback legacy: clients.user_id → users
                $client = DB::table('clients')->where('id', $ot->client_id)->first(['user_id']);
                if ($client?->user_id) {
                    $user = DB::table('users')->where('id', $client->user_id)->first(['name', 'address']);
                    $clientName    = $user?->name;
                    $clientAddress = $user?->address;
                }
            }
        }

        return [
            'id'        => $ot->id,
            'folio'     => $ot->id,
            'tipo'      => $ot->type?->name ?? '—',
            'status'    => $ot->status,
            'cliente'   => $clientName,
            'direccion' => $clientAddress,
            'telefono'  => $clientPhone,
        ];
    }

    private function otDetail(TalentoWorkOrder $ot, array $evidencias, array $requeridas = []): array
    {
        return array_merge($this->otSummary($ot), [
            'notas'                   => $ot->notes,
            'nota_tecnico'            => $ot->nota_tecnico,
            'scheduled_at'            => $ot->scheduled_at,
            'potencia_referencia_dbm' => null,
            'evidencias'              => $evidencias,
            'evidencias_requeridas'   => $requeridas,
        ]);
    }

    private function nearestWorkSite(float $lat, float $lng)
    {
        // Columnas reales: latitude, longitude, radius_m (talento_work_sites)
        $sites = DB::table('talento_work_sites')
            ->where('active', true)
            ->get(['id', 'name', 'latitude', 'longitude', 'radius_m']);

        foreach ($sites as $site) {
            if ($this->haversineMeters($lat, $lng, (float)$site->latitude, (float)$site->longitude)
                    <= ($site->radius_m ?? 300)) {
                return $site;
            }
        }
        return null;
    }

    private function haversineMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dlat = deg2rad($lat1 - $lat2);
        $dlng = deg2rad($lng1 - $lng2);
        $a    = sin($dlat / 2) ** 2
              + cos(deg2rad($lat2)) * cos(deg2rad($lat1)) * sin($dlng / 2) ** 2;
        return 6371000 * 2 * asin(sqrt($a));
    }

}

