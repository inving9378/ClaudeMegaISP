<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Services\FichaCajaService;
use App\Modules\Addons\MapaRed\Services\MedicionesPotenciaService as S;
use App\Modules\Addons\MapaRed\Support\CodigoCaja;
use App\Modules\Addons\MapaRed\Support\PermisoMedicion as P;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * #1656 (luz F7) + #1660 — mediciones de potencia del técnico por caja/puerto.
 *
 * Permiso PROPIO (mapa_red_medicion_registrar), separado de editar el mapa: el técnico registra y corrige SOLO sus
 * mediciones y solo ve las suyas; el supervisor (mapa_red_medicion_marcar_dudosa) ve todas y marca una como dudosa
 * sin borrarla. Nada de esto edita el mapa. Por QR: la ficha y el alta se piden por el CÓDIGO de la caja (el QR solo
 * lleva ese identificador), siempre con sesión y con el permiso.
 */
class MedicionesPotenciaController extends Controller
{
    private const MSG_SIN_PERMISO = 'No tienes permiso para registrar mediciones de potencia.';

    private function caja(int $layerId): bool
    {
        return DB::table('mapared_layers')->where('id', $layerId)->where('type', 'marker')->exists();
    }

    private function capaPorCodigo(string $codigo): ?object
    {
        $codigo = strtoupper($codigo);

        return CodigoCaja::esValido($codigo)
            ? DB::table('mapared_layers')->where('codigo_qr', $codigo)->first(['id', 'dialog', 'text'])
            : null;
    }

    /** El técnico ve solo las suyas; el supervisor, todas. */
    private function listaPara(Request $request, S $svc, int $layerId): array
    {
        $u = $request->user();

        return $svc->lista($layerId, P::puedeMarcar($u) ? null : (int) $u->id, (int) $u->id);
    }

    private function permisos(Request $request): array
    {
        return ['puede_registrar' => P::puedeRegistrar($request->user()), 'puede_marcar_dudosa' => P::puedeMarcar($request->user())];
    }

    private function reglas(int $layerId): array
    {
        return [
            'puerto_id' => ['nullable', 'integer', Rule::exists('mapared_devices_ports', 'id')->where(
                fn ($q) => $q->whereIn('device_id', DB::table('mapared_devices')->where('layer_id', $layerId)->select('id'))
            )],
            'dbm' => 'required|numeric|between:'.S::DBM_MIN.','.S::DBM_MAX,
            'longitud_onda' => ['required', 'integer', Rule::in(S::LONGITUDES_ONDA)],
            'nota' => 'nullable|string|max:255',
        ];
    }

    private function alta(Request $request, S $svc, int $layerId, string $origen): JsonResponse
    {
        $v = $request->validate($this->reglas($layerId), ['puerto_id.exists' => 'Ese puerto no pertenece a esta caja.']);
        $ahora = now();
        $id = DB::table('mapared_mediciones_potencia')->insertGetId([
            'layer_id' => $layerId, 'puerto_id' => $v['puerto_id'] ?? null, 'dbm' => $v['dbm'], 'longitud_onda' => $v['longitud_onda'],
            'origen' => $origen, 'nota' => $v['nota'] ?? null, 'user_id' => $request->user()->id,
            'medido_at' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
        ]);
        MapaRedHistorial::registrarCreacion('mapared_medicion_potencia', $id);
        $lista = $this->listaPara($request, $svc, $layerId);

        return response()->json(['id' => $id, 'medicion' => collect($lista)->firstWhere('id', $id), 'mediciones' => $lista] + $this->permisos($request), 201);
    }

    public function index(Request $request, int $layerId, S $svc): JsonResponse
    {
        if (! $this->caja($layerId)) {
            return response()->json(['message' => 'La caja no existe en el mapa.'], 404);
        }

        return response()->json(['caja_id' => $layerId, 'mediciones' => $this->listaPara($request, $svc, $layerId)] + $this->permisos($request));
    }

    public function store(Request $request, int $layerId, S $svc): JsonResponse
    {
        abort_unless(P::puedeRegistrar($request->user()), 403, self::MSG_SIN_PERMISO);
        if (! $this->caja($layerId)) {
            return response()->json(['message' => 'La caja no existe en el mapa.'], 404);
        }

        return $this->alta($request, $svc, $layerId, 'web');
    }

    /** Corregir una medición: solo la propia (quien la tomó), con el antes/después en el historial. */
    public function update(Request $request, int $id, S $svc): JsonResponse
    {
        $u = $request->user();
        abort_unless(P::puedeRegistrar($u), 403, self::MSG_SIN_PERMISO);
        $m = DB::table('mapared_mediciones_potencia')->where('id', $id)->first();
        abort_if(! $m, 404, 'La medición no existe.');
        abort_unless((int) $m->user_id === (int) $u->id, 403, 'Solo puedes corregir tus propias mediciones.');
        $v = $request->validate($this->reglas((int) $m->layer_id), ['puerto_id.exists' => 'Ese puerto no pertenece a esta caja.']);
        $nuevo = ['puerto_id' => $v['puerto_id'] ?? null, 'dbm' => (float) $v['dbm'], 'longitud_onda' => (int) $v['longitud_onda'], 'nota' => $v['nota'] ?? null];
        foreach ($nuevo as $campo => $valor) {
            $antes = $m->{$campo};
            if ((string) $antes !== (string) $valor) {
                MapaRedHistorial::registrarEdicion('mapared_medicion_potencia', $id, $campo, $antes, $valor);
            }
        }
        DB::table('mapared_mediciones_potencia')->where('id', $id)->update($nuevo + ['corregida_at' => now(), 'updated_at' => now()]);
        $lista = $this->listaPara($request, $svc, (int) $m->layer_id);

        return response()->json(['medicion' => collect($lista)->firstWhere('id', $id), 'mediciones' => $lista] + $this->permisos($request));
    }

    /** #1661 — panel del supervisor: todas las mediciones, con filtros y paginación. */
    public function revision(Request $request, S $svc): JsonResponse
    {
        abort_unless(P::puedeMarcar($request->user()), 403, 'Solo un supervisor revisa las mediciones de todas las cajas.');
        if ($request->boolean('solo_permiso')) {
            return response()->json(['puede' => true]); // lo usa el mapa para decidir si muestra el botón
        }
        $v = $request->validate([
            'estado' => ['nullable', Rule::in(S::ESTADOS_REVISION)],
            'dudosa' => 'nullable|in:0,1,true,false',
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => 'nullable|date_format:Y-m-d',
            'pagina' => 'nullable|integer|min:1',
        ]);
        $dudosa = isset($v['dudosa']) ? in_array($v['dudosa'], ['1', 'true'], true) : null;

        return response()->json($svc->revision($v['estado'] ?? null, $dudosa, $v['desde'] ?? null, $v['hasta'] ?? null, (int) ($v['pagina'] ?? 1)));
    }

    /** Supervisor: marca (o quita la marca de) dudosa, sin borrar la medición. */
    public function dudosa(Request $request, int $id, S $svc): JsonResponse
    {
        abort_unless(P::puedeMarcar($request->user()), 403, 'Solo un supervisor marca mediciones como dudosas.');
        $m = DB::table('mapared_mediciones_potencia')->where('id', $id)->first();
        abort_if(! $m, 404, 'La medición no existe.');
        $v = $request->validate(['dudosa' => 'required|boolean', 'motivo' => 'nullable|required_if:dudosa,true|string|max:255']);
        $marcar = (bool) $v['dudosa'];
        DB::table('mapared_mediciones_potencia')->where('id', $id)->update([
            'dudosa' => $marcar,
            'dudosa_por' => $marcar ? $request->user()->id : null,
            'dudosa_at' => $marcar ? now() : null,
            'dudosa_motivo' => $marcar ? $v['motivo'] : null,
            'updated_at' => now(),
        ]);
        MapaRedHistorial::registrarEdicion('mapared_medicion_potencia', $id, 'dudosa', (bool) $m->dudosa, $marcar);
        $lista = $this->listaPara($request, $svc, (int) $m->layer_id);

        return response()->json(['medicion' => collect($lista)->firstWhere('id', $id), 'mediciones' => $lista] + $this->permisos($request));
    }

    /**
     * Ficha de la caja para el teléfono, por el código del QR: datos de la caja, potencia esperada y las mediciones
     * que el usuario puede ver. Exige sesión y el permiso de mediciones (no el de ver el mapa).
     */
    public function qrFicha(Request $request, string $codigo, FichaCajaService $fichas, S $svc): JsonResponse
    {
        abort_unless(P::puedeRegistrar($request->user()), 403, self::MSG_SIN_PERMISO);
        $capa = $this->capaPorCodigo($codigo);
        if (! $capa) {
            return response()->json(['message' => 'Este código QR no corresponde a ninguna caja del mapa.'], 404);
        }
        $u = $request->user();

        return response()->json([
            'codigo' => strtoupper($codigo),
            'caja' => $fichas->ficha((int) $capa->id),
            'potencia' => $svc->potenciaCaja((int) $capa->id),
            // «Abrir en el mapa» solo para quien ve el mapa (el permiso de mediciones no lo abre).
            'puede_ver_mapa' => $u->isAdmin() || $u->isDevelopment() || $u->isSuperAdmin() || $u->can('mapa_red_view'),
            'puertos' => $this->puertosDeCaja((int) $capa->id),
            'mediciones' => $this->listaPara($request, $svc, (int) $capa->id),
        ] + $this->permisos($request));
    }

    public function qrStore(Request $request, string $codigo, S $svc): JsonResponse
    {
        abort_unless(P::puedeRegistrar($request->user()), 403, self::MSG_SIN_PERMISO);
        $capa = $this->capaPorCodigo($codigo);
        if (! $capa) {
            return response()->json(['message' => 'Este código QR no corresponde a ninguna caja del mapa.'], 404);
        }

        return $this->alta($request, $svc, (int) $capa->id, 'qr');
    }

    /** Puertos de la caja para elegir al medir: id y nombre del puerto (nunca el cliente). */
    private function puertosDeCaja(int $layerId): array
    {
        return DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->where('d.layer_id', $layerId)->whereIn('p.type', ['out', 'drop_out'])
            ->orderBy('d.id')->orderBy('p.id')->limit(200)
            ->get(['p.id', 'p.name', 'd.type as equipo'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'nombre' => ($p->equipo === 'splitter' ? 'Splitter · ' : '').$p->name])->all();
    }
}
