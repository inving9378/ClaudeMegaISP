<?php

namespace App\Modules\Core\Usuarios\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Supervision\AlcanceSupervisionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Spatie\Permission\Models\Role;

/**
 * Supervisión S1b (#1876): gestión de supervisores y subalternos.
 * Todo cambio de jerarquía pasa por AlcanceSupervisionService (que escribe la bitácora
 * en supervision_asignaciones_historial). Permiso: supervision.asignar (ruta + aquí).
 */
class SupervisionController extends Controller
{
    private const ROL = 'Supervisor de área';

    public function __construct(private AlcanceSupervisionService $alcance)
    {
        $this->middleware(function ($request, $next) {
            // S2 (#1865): la pantalla y su lectura piden supervision.ver; todo lo demás, supervision.asignar.
            $permiso = $request->route()->getActionMethod() === 'pantalla' || $request->route()->getActionMethod() === 'equipos'
                ? 'supervision.ver' : 'supervision.asignar';
            if (! $request->user() || ! $request->user()->can($permiso)) {
                abort(403, 'No tienes permiso para administrar la supervisión.');
            }
            return $next($request);
        })->except('tuSupervisor');
    }

    /** S2 (#1865): pantalla «Equipos». */
    public function pantalla()
    {
        return view('core-usuarios::supervision-equipos');
    }

    /** S2 (#1865): datos de la pantalla — supervisores con su equipo, y personas sin supervisor. */
    public function equipos(): JsonResponse
    {
        $supervisores = User::role(self::ROL)->orderBy('name')->get();
        $supIds = $supervisores->pluck('id')->all();
        $asig = DB::table('supervision_asignaciones')->pluck('supervisor_user_id', 'subalterno_user_id');
        $areasPorSup = DB::table('supervision_supervisor_areas as sa')
            ->join('supervision_areas as a', 'a.id', '=', 'sa.area_id')
            ->select('sa.supervisor_user_id', 'a.id', 'a.nombre')->get()->groupBy('supervisor_user_id');

        // Personal: usuarios activos con algún rol que no sea «client», más quien ya está en un equipo
        // aunque esté inactivo (si no, no habría cómo verlo ni quitarlo desde aquí).
        $activo = fn ($u) => (int) $u->active === 1 && ! $u->is_system;
        $personal = User::query()
            ->where(fn ($q) => $q->whereIn('id', $asig->keys())->orWhere(fn ($q) => $q->where('active', 1)
                ->where(fn ($q) => $q->whereNull('is_system')->orWhere('is_system', 0))
                ->whereHas('roles', fn ($q) => $q->where('name', '!=', 'client'))))
            ->with('roles:id,name')->orderBy('name')->get();
        $fila = fn ($u) => [
            'id' => $u->id,
            'nombre' => $this->nombreCompleto($u),
            'activo' => $activo($u),
            'puesto' => optional($u->roles->first(fn ($r) => $r->name !== self::ROL && $r->name !== 'client'))->name ?? '',
            'supervisor_id' => $asig[$u->id] ?? null,
        ];
        $filas = $personal->map($fila)->keyBy('id');
        $nombrePorId = $filas->map->nombre;

        $equipos = $supervisores->map(function ($s) use ($filas, $asig, $areasPorSup) {
            $subs = $filas->filter(fn ($f) => ($asig[$f['id']] ?? null) === $s->id)->values();
            return [
                'id' => $s->id, 'nombre' => $this->nombreCompleto($s),
                'areas' => ($areasPorSup[$s->id] ?? collect())->map(fn ($a) => ['id' => $a->id, 'nombre' => $a->nombre])->values(),
                'subalternos' => $subs,
            ];
        })->values();

        $disponibles = $filas->filter(fn ($f) => $f['activo'] && ! in_array($f['id'], $supIds, true));
        $sinSupervisor = $disponibles->filter(fn ($f) => $f['supervisor_id'] === null)->values();
        $candidatos = $disponibles->values()
            ->map(fn ($f) => $f + ['supervisor_nombre' => $f['supervisor_id'] ? ($nombrePorId[$f['supervisor_id']] ?? null) : null]);

        return response()->json(['ok' => true, 'equipos' => $equipos, 'sin_supervisor' => $sinSupervisor, 'candidatos' => $candidatos]);
    }

    /** Marca a un usuario como supervisor (le da el rol, de forma aditiva). */
    public function marcar(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);
        Role::firstOrCreate(['name' => self::ROL, 'guard_name' => 'web']);
        if (! $user->hasRole(self::ROL)) {
            $user->assignRole(self::ROL);
        }
        $this->alcance->invalidar();
        return response()->json(['ok' => true, 'mensaje' => "{$this->nombre($user)} ahora es supervisor de área."]);
    }

    /** Quita la marca; se rechaza si aún tiene subalternos (hay que moverlos antes). */
    public function quitar(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);
        $n = count($this->alcance->subalternosDe($id));
        if ($n > 0) {
            return $this->error("{$this->nombre($user)} todavía tiene {$n} persona(s) a su cargo. Muévelas a otro supervisor antes de quitarle la marca.");
        }
        $user->removeRole(self::ROL);
        $this->alcance->invalidar();
        return response()->json(['ok' => true, 'mensaje' => "{$this->nombre($user)} ya no es supervisor de área."]);
    }

    /** Asigna un subalterno a un supervisor. Si ya tiene otro, pide confirmar el movimiento. */
    public function asignar(Request $request): JsonResponse
    {
        $d = $request->validate([
            'subalterno_id' => 'required|integer|exists:users,id',
            'supervisor_id' => 'required|integer|exists:users,id',
            'confirmar_mover' => 'sometimes|boolean',
        ]);
        $sub = User::findOrFail($d['subalterno_id']);
        $sup = User::findOrFail($d['supervisor_id']);
        if (! $sup->hasRole(self::ROL)) {
            return $this->error("{$this->nombre($sup)} no está marcado como supervisor de área.");
        }
        $actual = $this->alcance->supervisorDe($sub->id);
        if ($actual && $actual !== $sup->id && ! $request->boolean('confirmar_mover')) {
            $a = User::find($actual);
            return response()->json([
                'ok' => false, 'requiere_confirmar' => true,
                'mensaje' => "{$this->nombre($sub)} ya tiene supervisor ({$this->nombre($a)}). ¿Quieres moverla al equipo de {$this->nombre($sup)}?",
            ], 409);
        }
        try {
            $this->alcance->asignar($sub->id, $sup->id, $request->user());
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }
        return response()->json(['ok' => true, 'mensaje' => "{$this->nombre($sub)} ahora está en el equipo de {$this->nombre($sup)}."]);
    }

    /** Quita a un subalterno de su supervisor. */
    public function quitarSubalterno(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);
        $this->alcance->asignar($id, null, $request->user());
        return response()->json(['ok' => true, 'mensaje' => "{$this->nombre($user)} quedó sin supervisor."]);
    }

    /** Mueve subalternos de un supervisor a otro en UNA transacción (todo o nada). */
    public function mover(Request $request): JsonResponse
    {
        $d = $request->validate([
            'de_supervisor_id' => 'required|integer|exists:users,id',
            'a_supervisor_id' => 'required|integer|exists:users,id|different:de_supervisor_id',
            'subalterno_ids' => 'sometimes|array',
            'subalterno_ids.*' => 'integer',
        ]);
        $de = User::findOrFail($d['de_supervisor_id']);
        $a = User::findOrFail($d['a_supervisor_id']);
        if (! $a->hasRole(self::ROL)) {
            return $this->error("{$this->nombre($a)} no está marcado como supervisor de área.");
        }
        $actuales = $this->alcance->subalternosDe($de->id);
        $ids = isset($d['subalterno_ids']) ? array_values(array_unique(array_map('intval', $d['subalterno_ids']))) : $actuales;
        $ajenos = array_diff($ids, $actuales);
        if ($ajenos) {
            return $this->error("Algunas personas no pertenecen al equipo de {$this->nombre($de)}.");
        }
        try {
            DB::transaction(function () use ($ids, $a, $request) {
                foreach ($ids as $sid) {
                    $this->alcance->asignar($sid, $a->id, $request->user());
                }
            });
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }
        $n = count($ids);
        return response()->json(['ok' => true, 'movidos' => $n,
            'mensaje' => "{$n} persona(s) pasan del equipo de {$this->nombre($de)} al de {$this->nombre($a)}."]);
    }

    /** Historial de cambios de un usuario (como subalterno o como supervisor). */
    public function historial(int $id): JsonResponse
    {
        $filas = DB::table('supervision_asignaciones_historial')
            ->where(fn ($q) => $q->where('subalterno_user_id', $id)
                ->orWhere('de_supervisor_user_id', $id)->orWhere('a_supervisor_user_id', $id))
            ->orderByDesc('id')->limit(200)->get();
        return response()->json(['ok' => true, 'historial' => $filas]);
    }

    /** Casillas de capacidades (permiso por acción => etiqueta). supervision.reportes.ver cubre reportes/KPIs. */
    public const CAPACIDADES = [
        'supervision.ordenes.ver_equipo' => 'Ver las órdenes de su equipo',
        'supervision.ordenes.reprogramar' => 'Reprogramar o cancelar órdenes',
        'supervision.ordenes.eliminar_sin_seguimiento' => 'Eliminar órdenes sin seguimiento',
        'supervision.cierres.autorizar_alerta_roja' => 'Autorizar cierres con alerta roja',
        'supervision.reportes.ver' => 'Ver reportes y KPIs',
    ];

    /** Ficha de supervisión de un usuario: interruptor, áreas, equipo, capacidades y supervisor directo. */
    public function ficha(int $id): JsonResponse
    {
        $user = User::findOrFail($id);
        $areas = DB::table('supervision_supervisor_areas as sa')
            ->join('supervision_areas as a', 'a.id', '=', 'sa.area_id')
            ->where('sa.supervisor_user_id', $id)->select('a.id', 'a.nombre')->get();
        $sup = $this->alcance->supervisorDe($id);
        return response()->json([
            'ok' => true,
            'es_supervisor' => $user->hasRole(self::ROL),
            'areas' => $areas,
            'equipo' => $this->alcance->subalternosDe($id),
            'capacidades' => collect(self::CAPACIDADES)->map(fn ($et, $p) => [
                'permiso' => $p, 'etiqueta' => $et, 'activa' => $user->hasDirectPermission($p),
            ])->values(),
            'supervisor_directo_id' => $sup,
        ]);
    }

    /** Enciende/apaga casillas de capacidades de forma aditiva (give/revoke, nunca sync). */
    public function capacidades(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['capacidades' => 'required|array', 'capacidades.*' => 'boolean']);
        $user = User::findOrFail($id);
        $cambios = [];
        foreach ($d['capacidades'] as $permiso => $activa) {
            if (! array_key_exists($permiso, self::CAPACIDADES)) {
                return $this->error("La capacidad «{$permiso}» no existe.");
            }
            if ($activa && ! $user->hasDirectPermission($permiso)) {
                $user->givePermissionTo($permiso);
                $cambios[] = "+{$permiso}";
            } elseif (! $activa && $user->hasDirectPermission($permiso)) {
                $user->revokePermissionTo($permiso);
                $cambios[] = "-{$permiso}";
            }
        }
        if ($cambios) {
            activity('supervision')->performedOn($user)->causedBy($request->user())
                ->withProperties(['cambios' => $cambios])->log('Capacidades de supervisión de ' . $this->nombre($user));
        }
        return response()->json(['ok' => true, 'cambios' => $cambios, 'mensaje' => 'Capacidades actualizadas.']);
    }

    /** Cambia el supervisor directo de un colaborador (null lo quita). Valida ciclos vía el servicio. */
    public function supervisorDirecto(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['supervisor_id' => 'nullable|integer|exists:users,id']);
        $sub = User::findOrFail($id);
        if (! empty($d['supervisor_id'])) {
            $sup = User::findOrFail($d['supervisor_id']);
            if (! $sup->hasRole(self::ROL)) {
                return $this->error("{$this->nombre($sup)} no está marcado como supervisor de área.");
            }
        }
        try {
            $this->alcance->asignar($sub->id, $d['supervisor_id'] ?? null, $request->user());
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }
        return response()->json(['ok' => true, 'mensaje' => 'Supervisor directo actualizado.']);
    }

    /** «Tu supervisor»: lo puede consultar cualquier usuario autenticado sobre sí mismo. */
    public function tuSupervisor(Request $request): JsonResponse
    {
        $id = app(AlcanceSupervisionService::class)->supervisorDe($request->user());
        $u = $id ? User::find($id) : null;
        return response()->json(['ok' => true, 'supervisor' => $u ? [
            'id' => $u->id, 'nombre' => trim(($u->name ?? '') . ' ' . ($u->father_last_name ?? '')),
        ] : null]);
    }

    private function error(string $mensaje): JsonResponse
    {
        return response()->json(['ok' => false, 'mensaje' => $mensaje], 422);
    }

    /** Nombre con apellidos, para distinguir a dos personas con el mismo nombre en la pantalla. */
    private function nombreCompleto($u): string
    {
        return trim($this->nombre($u) . ' ' . ($u->father_last_name ?? '') . ' ' . ($u->mother_last_name ?? ''));
    }

    private function nombre($u): string
    {
        return $u ? (string) ($u->name ?? $u->login_user ?? ('#' . $u->id)) : 'nadie';
    }
}
