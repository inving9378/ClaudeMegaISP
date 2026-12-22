<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoAttendance;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Support\Actor;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 28-nov-2026 (David): «debe poder verse la ubicación real de los colaboradores una vez inicien su día tomando la
 * ubicación por GPS». Desde «Iniciar mi día» hasta «Terminar mi día» el teléfono manda su ubicación (servicio en
 * primer plano de la app, con aviso fijo) y el encargado la ve en el mapa de la app. Se guarda en
 * talento_location_pings, lo mismo que lee el «Mapa en vivo» de la web.
 */
class TalentoMobileUbicacionController extends Controller
{
    private const MAX_PUNTOS = 100;

    // Una entrada sin salida de hace más de esto ya no es «hoy» (alguien que no marcó su salida ayer).
    private const HORAS_JORNADA = 18;

    /**
     * POST /talento/api/asistencia/ubicacion {puntos: [{lat, lng, precision?, t?, bateria?}]}
     * Solo se guarda con el día abierto; `abierta: false` le dice al teléfono que deje de mandar.
     */
    public function guardar(Request $request)
    {
        $data = $request->validate([
            'puntos'             => 'required|array|min:1|max:' . self::MAX_PUNTOS,
            'puntos.*.lat'       => 'required|numeric|between:-90,90',
            'puntos.*.lng'       => 'required|numeric|between:-180,180',
            'puntos.*.precision' => 'nullable|numeric|min:0|max:100000',
            'puntos.*.t'         => 'nullable|integer|min:0',
            'puntos.*.bateria'   => 'nullable|integer|between:0,100',
        ]);

        $colaborador = $this->colaborador($request->user());
        $jornada = $colaborador ? $this->jornadaAbierta($colaborador->id) : null;
        if (! $jornada) {
            return response()->json(['abierta' => false, 'guardados' => 0]);
        }

        $desde = Carbon::parse($jornada->check_in_at)->subMinutes(5);
        $hasta = now()->addMinutes(5);
        $filas = [];
        foreach ($data['puntos'] as $p) {
            $hora = isset($p['t']) ? Carbon::createFromTimestamp((int) $p['t']) : now();
            if ($hora->lt($desde) || $hora->gt($hasta)) {
                continue;
            }
            $filas[] = [
                'colaborador_id' => $colaborador->id,
                'attendance_id'  => $jornada->id,
                'latitude'       => round((float) $p['lat'], 7),
                'longitude'      => round((float) $p['lng'], 7),
                'accuracy_m'     => isset($p['precision']) ? round((float) $p['precision'], 2) : null,
                'battery'        => $p['bateria'] ?? null,
                'recorded_at'    => $hora,
            ];
        }
        if ($filas) {
            DB::table('talento_location_pings')->insert($filas);
        }

        return response()->json(['abierta' => true, 'guardados' => count($filas)]);
    }

    /**
     * GET /talento/api/equipo/ubicaciones — dónde está ahora la gente que ya inició su día: su último punto o, si
     * todavía no manda ninguno, donde marcó la entrada. Quien ve a todo el personal en Talento ve a todos; un
     * encargado, a su gente.
     */
    public function equipo(Request $request)
    {
        $alcance = self::alcance($request->user());
        $yo = $this->colaborador($request->user());
        if ($alcance === []) {
            return response()->json(['gente' => []]);
        }

        $jornadas = TalentoAttendance::query()
            ->with('colaborador.user:id,name,father_last_name')
            ->whereIn('status', ['open', 'flagged'])
            ->whereNull('check_out_at')
            ->where('check_in_at', '>=', now()->subHours(self::HORAS_JORNADA))
            ->when($alcance !== null, fn ($q) => $q->whereIn('colaborador_id', $alcance))
            ->when($yo, fn ($q) => $q->where('colaborador_id', '!=', $yo->id))
            ->orderBy('check_in_at')
            ->get()
            ->unique('colaborador_id');

        $ultimos = $jornadas->isEmpty() ? collect() : DB::table('talento_location_pings')
            ->whereIn('id', DB::table('talento_location_pings')
                ->selectRaw('MAX(id)')
                ->whereIn('attendance_id', $jornadas->pluck('id'))
                ->groupBy('attendance_id'))
            ->get()
            ->keyBy('attendance_id');

        $gente = $jornadas->map(function (TalentoAttendance $j) use ($ultimos) {
            $p = $ultimos->get($j->id);
            $user = $j->colaborador?->user;
            $lat = $p->latitude ?? $j->check_in_lat;
            $lng = $p->longitude ?? $j->check_in_lng;
            if ($lat === null || $lng === null) {
                return null;
            }

            return [
                'colaborador_id' => $j->colaborador_id,
                'nombre'         => trim(($user?->name ?? '') . ' ' . ($user?->father_last_name ?? '')) ?: 'Sin nombre',
                'lat'            => (float) $lat,
                'lng'            => (float) $lng,
                'precision'      => isset($p->accuracy_m) ? (float) $p->accuracy_m : null,
                'bateria'        => isset($p->battery) ? (int) $p->battery : null,
                'hora'           => Carbon::parse($p->recorded_at ?? $j->check_in_at)->toIso8601String(),
                'fuente'         => $p ? 'gps' : 'entrada',
                'inicio'         => Carbon::parse($j->check_in_at)->toIso8601String(),
            ];
        })->filter()->values();

        return response()->json(['gente' => $gente]);
    }

    /**
     * null = todo el personal; si no, los ids de colaborador de su gente (vacío: no ve a nadie). Mismo criterio que
     * la lista de asistencia de la web (TalentoAttendanceController::colaboradoresVisibles).
     */
    /** 22-dic-2026 (David): administración ve a todos los trabajadores que iniciaron su día. */
    public const ROLES_VEN_A_TODOS = ['super-administrator', 'Super Administrador', 'Administrador', 'ADMINISTRADOR_COMPLETO', 'DESARROLLADOR'];

    public static function veATodos(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(self::ROLES_VEN_A_TODOS);
    }

    /**
     * A quién ve en el mapa de la app: `null` = a todos los que iniciaron su día (administración, «Trabajadores
     * activos»); si no, solo a quien tiene a su cargo («Mi gente»). Sin nadie a cargo: `[]`, y no le sale la pestaña
     * por eso. Hasta el 22-dic también veía a todos quien tenía talento.employees.view o talento.attendance.manage.
     */
    public static function alcance(?User $user): ?array
    {
        if (! $user) {
            return [];
        }
        if (self::veATodos($user)) {
            return null;
        }
        $yo = Actor::for($user)->talento();

        return $yo ? $yo->subordinados()->where('status', 'active')->pluck('id')->map(fn ($id) => (int) $id)->all() : [];
    }

    private function colaborador(?User $user): ?TalentoColaborador
    {
        return $user ? TalentoColaborador::where('user_id', $user->id)->where('status', 'active')->first() : null;
    }

    private function jornadaAbierta(int $colaboradorId): ?TalentoAttendance
    {
        return TalentoAttendance::where('colaborador_id', $colaboradorId)
            ->whereIn('status', ['open', 'flagged'])
            ->whereNull('check_out_at')
            ->where('check_in_at', '>=', now()->subHours(self::HORAS_JORNADA))
            ->latest('check_in_at')
            ->first();
    }
}
