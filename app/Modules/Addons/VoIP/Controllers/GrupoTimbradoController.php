<?php

namespace App\Modules\Addons\VoIP\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\VoIP\Models\Extension;
use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class GrupoTimbradoController extends Controller
{
    public function __construct(
        private DialplanGeneratorService $generator,
        private AsteriskProvisioningService $provisioner,
    ) {}
    public function index()
    {
        if (! auth()->user()?->can('voip.grupos.view')) {
            abort(403);
        }
        return view('addon-voip::grupos.index');
    }

    public function data(): JsonResponse
    {
        if (! auth()->user()?->can('voip.grupos.view')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $grupos = GrupoTimbrado::with('extensiones')->orderBy('nombre')->get()->map(fn (GrupoTimbrado $g) => [
            'id'               => $g->id,
            'nombre'           => $g->nombre,
            'estrategia'       => $g->estrategia,
            'es_cola'          => $g->es_cola,
            'ring_time'        => $g->ring_time,
            'destino_fallback' => $g->destino_fallback,
            'activo'           => $g->activo,
            // En la lista van de menor a mayor por número (18-dic); el orden de timbrado lo lleva cada uno
            // en «orden» (lo usa el diálogo de editar) y el grupo timbra igual.
            'miembros'         => $g->extensiones->sortBy('numero', SORT_NATURAL)->map(fn ($e) => [
                'id'     => $e->id,
                'numero' => $e->numero,
                'nombre' => $e->nombre,
                'orden'  => $e->pivot->orden,
            ])->values(),
        ]);

        return response()->json($grupos);
    }

    /** Extensiones con teléfono conectado ahora, para pintar en verde a los miembros. */
    public function estados(): JsonResponse
    {
        if (! auth()->user()?->can('voip.grupos.view')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        try {
            [$conectadas] = $this->provisioner->conexiones();
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }

        return response()->json(['conectadas' => $conectadas]);
    }

    public function extensionesDisponibles(): JsonResponse
    {
        if (! auth()->user()?->can('voip.grupos.view')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        return response()->json(
            Extension::get(['id', 'numero', 'nombre'])->sortBy('numero', SORT_NATURAL)->values()
        );
    }

    /**
     * Revisión 4 (14-dic): «Tiempo de timbre» vacío toma el de siempre (20 s, el de la base); estrategia, cola, «si
     * nadie contesta» y activo vacíos no se tocan (al crear, los de la base). Antes el vacío llegaba como null a una
     * columna que no lo acepta y guardar daba error 500.
     */
    private static function sinVacios(array $data): array
    {
        if (array_key_exists('ring_time', $data) && $data['ring_time'] === null) {
            $data['ring_time'] = 20;
        }
        foreach (['estrategia', 'es_cola', 'destino_fallback', 'activo'] as $campo) {
            if (array_key_exists($campo, $data) && $data[$campo] === null) {
                unset($data[$campo]);
            }
        }

        return $data;
    }

    public function store(Request $request): JsonResponse
    {
        if (! auth()->user()?->can('voip.grupos.create')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $data = $request->validate([
            'nombre'           => ['required', 'string', 'max:100', 'unique:voip_grupos_timbrado,nombre', \App\Modules\Core\Voice\TextoAsterisk::SIN_SALTOS],
            'estrategia'       => 'nullable|in:ringall,hunt,memoryhunt',
            'es_cola'          => 'nullable|boolean',
            'ring_time'        => 'nullable|integer|min:5|max:120',
            'destino_fallback' => 'nullable|in:buzon,colgar,repetir',
            'activo'           => 'nullable|boolean',
            'miembros'         => 'nullable|array',
            'miembros.*.id'    => 'required|exists:voip_extensiones,id',
            'miembros.*.orden' => 'nullable|integer|min:0',
        ]);

        $grupo = GrupoTimbrado::create(self::sinVacios($data));
        $this->sincronizarMiembros($grupo, $data['miembros'] ?? []);
        $this->sincronizarCola($grupo);
        $this->generarDialplan();

        return response()->json(['id' => $grupo->id], 201);
    }

    public function update(Request $request, GrupoTimbrado $grupoTimbrado): JsonResponse
    {
        if (! auth()->user()?->can('voip.grupos.edit')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $data = $request->validate([
            'nombre'           => ['required', 'string', 'max:100', "unique:voip_grupos_timbrado,nombre,{$grupoTimbrado->id}", \App\Modules\Core\Voice\TextoAsterisk::SIN_SALTOS],
            'estrategia'       => 'nullable|in:ringall,hunt,memoryhunt',
            'es_cola'          => 'nullable|boolean',
            'ring_time'        => 'nullable|integer|min:5|max:120',
            'destino_fallback' => 'nullable|in:buzon,colgar,repetir',
            'activo'           => 'nullable|boolean',
            'miembros'         => 'nullable|array',
            'miembros.*.id'    => 'required|exists:voip_extensiones,id',
            'miembros.*.orden' => 'nullable|integer|min:0',
        ]);

        $data = self::sinVacios($data);

        // Apagar el grupo de entrada de una troncal dejaba sus llamadas sin a dónde ir (12-dic).
        if ($grupoTimbrado->activo && array_key_exists('activo', $data) && ! $data['activo']
            && ($aviso = $this->recibeLlamadasDeTroncal($grupoTimbrado))) {
            return response()->json(['message' => $aviso, 'errors' => ['activo' => [$aviso]]], 422);
        }

        $eraCola = $grupoTimbrado->es_cola;
        $grupoTimbrado->update($data);
        $this->sincronizarMiembros($grupoTimbrado, $data['miembros'] ?? []);
        $this->sincronizarCola($grupoTimbrado->fresh(), $eraCola);
        $this->generarDialplan();

        return response()->json(['ok' => true]);
    }

    public function destroy(GrupoTimbrado $grupoTimbrado): JsonResponse
    {
        if (! auth()->user()?->can('voip.grupos.delete')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        // Borrar el grupo de entrada de una troncal dejaba sus llamadas sin a dónde ir (12-dic).
        if ($aviso = $this->recibeLlamadasDeTroncal($grupoTimbrado)) {
            return response()->json(['error' => $aviso, 'message' => $aviso], 422);
        }

        if ($grupoTimbrado->es_cola) {
            try {
                $this->provisioner->desprovisionarCola($grupoTimbrado);
            } catch (\Throwable $e) {
                Log::warning("VoIP: error desprovisionando cola al eliminar grupo #{$grupoTimbrado->id}: {$e->getMessage()}");
            }
        }

        $grupoTimbrado->extensiones()->detach();
        $grupoTimbrado->delete();
        $this->generarDialplan();

        return response()->json(['ok' => true]);
    }

    /**
     * Si el grupo recibe las llamadas de una troncal (es su grupo de entrada, o la troncal sin grupo de
     * entrada manda a «grupo-N») o de la línea de Campañas (su grupo en Config. VoIP), lo que se le dice
     * a quien lo quiere borrar o apagar; null si ninguna.
     *
     * Una troncal «Solo salientes» no cuenta (revisión del 12-dic): la pantalla le esconde el grupo de entrada
     * y el 422 mandaba a cambiar un campo que no se ve. Si aun así le entrara una llamada no se pierde: con el
     * grupo apagado el plan la pasa al primer grupo activo, y al borrarlo la troncal lo suelta (nullOnDelete)
     * y va a from-trunk (Troncal::contextoEntrante).
     */
    private function recibeLlamadasDeTroncal(GrupoTimbrado $grupo): ?string
    {
        $troncal = Troncal::where('direccion', '!=', 'saliente')
            ->where(fn ($q) => $q->where('grupo_entrante_id', $grupo->id)
                ->orWhere(fn ($q) => $q->whereNull('grupo_entrante_id')->where('contexto', "grupo-{$grupo->id}")))
            ->orderBy('id')
            ->first();

        if ($troncal) {
            return "Este grupo recibe las llamadas de la troncal «{$troncal->nombre}». Cambia primero su grupo de entrada en VoIP → Troncales.";
        }

        // La línea de Campañas: la misma fila que lee el plan de marcado (DialplanGeneratorService::contextosCampanas).
        $campanas = Schema::hasTable('voip_configuracion') && Schema::hasColumn('voip_configuracion', 'grupo_entrante_id')
            ? DB::table('voip_configuracion')->orderBy('id')->value('grupo_entrante_id')
            : null;

        return (int) $campanas === (int) $grupo->id
            ? 'Este grupo recibe las llamadas de la línea de Campañas. Cambia primero su grupo en Campañas/Blaster → Config. VoIP («Llamadas que entran»).'
            : null;
    }

    /**
     * Provisiona/desprovisiona la cola real según cambie es_cola, o
     * re-provisiona (miembros/estrategia pudieron cambiar) si ya lo era.
     */
    private function sincronizarCola(GrupoTimbrado $grupo, bool $eraCola = false): void
    {
        try {
            if ($grupo->es_cola) {
                $this->provisioner->provisionarCola($grupo->fresh('extensiones'));
            } elseif ($eraCola) {
                $this->provisioner->desprovisionarCola($grupo);
            }
        } catch (\Throwable $e) {
            Log::warning("VoIP: error sincronizando cola del grupo #{$grupo->id}: {$e->getMessage()}");
        }
    }

    private function generarDialplan(): void
    {
        try {
            $this->generator->regenerar();
        } catch (\Throwable $e) {
            Log::warning("VoIP: error regenerando dialplan desde grupos: {$e->getMessage()}");
        }
    }

    private function sincronizarMiembros(GrupoTimbrado $grupo, array $miembros): void
    {
        $sync = [];
        foreach ($miembros as $m) {
            $sync[$m['id']] = ['orden' => $m['orden'] ?? 0];
        }
        $grupo->extensiones()->sync($sync);
    }
}
