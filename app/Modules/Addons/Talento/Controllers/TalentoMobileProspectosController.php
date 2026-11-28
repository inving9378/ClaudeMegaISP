<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Addons\Talento\Support\PermisosApp;
use App\Services\Asistente\Herramientas\BuscarColonia;
use App\Services\Asistente\Herramientas\CrearProspecto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Prospectar desde la app (21-nov-2026, pedido de Irving: los vendedores nuevos entran al CRM web desde el celular
 * y les cuesta). El alta va por el mismo camino que la pantalla «Crear prospecto» (CrmCreateRequest +
 * CrmController::store, vía la herramienta de JARVIS): mismas reglas, mismo evento y misma bitácora del CRM.
 */
class TalentoMobileProspectosController extends Controller
{
    /** GET /talento/api/mis-prospectos?q= — los prospectos que atiende la persona, los más recientes primero. */
    public function index(Request $request)
    {
        $user = $this->vendedor($request);
        $texto = trim((string) $request->query('q', ''));

        $filas = DB::table('crms as cr')
            ->join('crm_main_information as m', 'm.crm_id', '=', 'cr.id')
            ->join('crm_lead_information as l', 'l.crm_id', '=', 'cr.id')
            ->leftJoin('colonies as col', 'col.id', '=', 'm.colony_id')
            ->where('l.owner_id', $user->id)
            ->when($texto !== '', function ($q) use ($texto) {
                $digitos = preg_replace('/\D/', '', $texto);
                $q->where(fn ($w) => $w->whereRaw("CONCAT_WS(' ', m.name, m.father_last_name, m.mother_last_name) LIKE ?", ['%' . $texto . '%'])
                    ->when(strlen($digitos) >= 4, fn ($w) => $w->orWhere('m.phone', 'like', '%' . $digitos . '%')));
            })
            ->orderByDesc('cr.created_at')->orderByDesc('cr.id')
            ->limit(100)
            ->get(['cr.id', 'cr.created_at', 'm.name', 'm.father_last_name', 'm.mother_last_name', 'm.phone', 'm.street',
                'm.external_number', 'col.name as colonia', 'l.crm_status']);

        return response()->json([
            'prospectos' => $filas->map(fn ($p) => [
                'id'        => $p->id,
                'nombre'    => trim("{$p->name} {$p->father_last_name} {$p->mother_last_name}"),
                'telefono'  => $p->phone,
                'domicilio' => trim(implode(' ', array_filter([$p->street, $p->external_number]))),
                'colonia'   => $p->colonia,
                'estado'    => $p->crm_status,
                'fecha'     => $p->created_at ? substr((string) $p->created_at, 0, 10) : null,
            ])->values(),
        ]);
    }

    /** GET /talento/api/mis-prospectos/colonias?q= — por nombre o por código postal. */
    public function colonias(Request $request)
    {
        $user = $this->vendedor($request);
        $texto = trim((string) $request->query('q', ''));
        $args = preg_match('/^\d{4,5}$/', $texto) ? ['cp' => $texto] : ['colonia' => $texto];
        $r = app(BuscarColonia::class)->ejecutar($user, $args);
        $total = (int) ($r['encontradas'] ?? 0);
        $mensaje = match (true) {
            isset($r['error'])   => 'Escribe el nombre de la colonia o el código postal.',
            $total === 0         => 'No hay colonias así. Prueba con el código postal.',
            $total > 10          => "Hay {$total}; escribe más letras o el código postal.",
            default              => null,
        };

        return response()->json(['colonias' => $r['colonias'] ?? [], 'mensaje' => $mensaje]);
    }

    /**
     * POST /talento/api/mis-prospectos {nombre, apellido_paterno, apellido_materno, telefono, telefono2?, correo?,
     * colonia_id, calle?, numero_exterior?, numero_interior?, cp?, aunque_exista?}
     */
    public function store(Request $request)
    {
        $user = $this->vendedor($request);
        $herramienta = app(CrearProspecto::class);
        $args = $request->only(['nombre', 'apellido_paterno', 'apellido_materno', 'telefono', 'telefono2', 'correo',
            'colonia_id', 'calle', 'numero_exterior', 'numero_interior', 'cp', 'aunque_exista']);

        $preparado = $herramienta->preparar($user, $args);
        if (isset($preparado['error'])) {
            return response()->json([
                'message'   => $this->sinPrefijo($preparado['error']),
                'ya_existe' => $preparado['ya_existe'] ?? [],
            ], 422);
        }
        $hecho = $herramienta->ejecutar($user, $preparado['argumentos']);
        if (isset($hecho['error'])) {
            return response()->json(['message' => $this->sinPrefijo($hecho['error'])], 422);
        }

        return response()->json(['id' => $hecho['sujeto']->id, 'message' => 'Prospecto registrado.'], 201);
    }

    private function vendedor(Request $request): User
    {
        $user = $request->user();
        abort_unless(PermisosApp::prospecta($user), 403, 'No tienes permiso para prospectar desde la app.');

        return $user;
    }

    /**
     * Los mensajes de la herramienta le hablan a JARVIS («La pantalla de prospectos no lo acepta: …», enlaces como
     * [texto](/ruta)); en la app van en texto llano.
     */
    private function sinPrefijo(string $mensaje): string
    {
        $mensaje = preg_replace('/^La pantalla de prospectos (ya )?no lo acepta: /u', '', $mensaje);

        return trim(preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', $mensaje));
    }
}
