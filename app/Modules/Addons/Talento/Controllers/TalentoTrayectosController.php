<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Services\MapaCampoService;
use App\Modules\Addons\Talento\Services\TrayectosService;
use App\Modules\Addons\Talento\Support\Actor;
use App\Modules\Addons\Talento\Support\HechoEn;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * 2-dic-2026 (jefe de planta externa): trayectos de un punto a otro (app) y el resumen del día por persona (web).
 * La lógica vive en TrayectosService.
 */
class TalentoTrayectosController extends Controller
{
    public function __construct(private TrayectosService $trayectos) {}

    /** POST /talento/api/trayectos/iniciar {desde_tarea_id?, lat?, lng?} */
    public function iniciar(Request $request)
    {
        $colaborador = $this->colaborador($request);
        $data = $request->validate([
            'desde_tarea_id' => 'nullable|integer',
            'lat'            => 'nullable|numeric|between:-90,90',
            'lng'            => 'nullable|numeric|between:-180,180',
        ]);
        $t = $this->trayectos->iniciar($colaborador, $data['desde_tarea_id'] ?? null, $data['lat'] ?? null, $data['lng'] ?? null, HechoEn::de($request));
        abort_unless($t, 422, 'Los trayectos todavía no están disponibles.');

        return response()->json(['trayecto' => $this->trayectos->actual((int) $colaborador->user_id)], 201);
    }

    /** POST /talento/api/trayectos/terminar {lat?, lng?} — llegó y no va a iniciar una orden (p. ej. a la oficina). */
    public function terminar(Request $request)
    {
        $colaborador = $this->colaborador($request);
        $data = $request->validate(['lat' => 'nullable|numeric|between:-90,90', 'lng' => 'nullable|numeric|between:-180,180']);
        $this->trayectos->terminarAbierto((int) $colaborador->user_id, HechoEn::de($request), 'manual', null, $data['lat'] ?? null, $data['lng'] ?? null);

        return response()->json(['ok' => true]);
    }

    /** GET /talento/api/trayectos/actual */
    public function actual(Request $request)
    {
        return response()->json(['trayecto' => $this->trayectos->actual((int) $this->colaborador($request)->user_id)]);
    }

    /** GET /talento/api/recorridos/productividad?fecha=&colaborador_id= — el día de cada persona (web, jefe y administración). */
    public function productividad(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can(MapaCampoService::PERMISO_REVISAR) || $user->can('talento.work_orders.manage'), 403, 'No tienes permiso para ver los tiempos del personal.');
        $data = $request->validate(['fecha' => 'nullable|date', 'colaborador_id' => 'nullable|integer']);
        $dia = isset($data['fecha']) ? Carbon::parse($data['fecha']) : today();

        return response()->json([
            'fecha'    => $dia->toDateString(),
            'personas' => $this->trayectos->productividad($dia, $data['colaborador_id'] ?? null),
        ]);
    }

    private function colaborador(Request $request): TalentoColaborador
    {
        $c = Actor::for($request->user())->talento();
        abort_unless($c && $c->status === 'active' && $c->user_id, 403, 'Sin perfil de colaborador activo.');

        return $c;
    }
}
