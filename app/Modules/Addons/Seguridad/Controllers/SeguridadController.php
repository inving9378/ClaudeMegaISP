<?php

namespace App\Modules\Addons\Seguridad\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Seguridad\Models\Bloqueo;
use App\Modules\Addons\Seguridad\Models\Confiable;
use App\Modules\Addons\Seguridad\Models\Regla;
use App\Modules\Addons\Seguridad\Services\Bloqueador;
use App\Modules\Addons\Seguridad\Services\BloqueoRechazado;
use App\Modules\Addons\Seguridad\Services\Consultas;
use App\Modules\Addons\Seguridad\Services\Recolector;
use App\Modules\Addons\Seguridad\Services\Red;
use App\Modules\Addons\Seguridad\Services\Servicios;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Administración → Seguridad. Ver Services/Recolector (de dónde salen los datos) y system/agente (quién bloquea). */
class SeguridadController extends Controller
{
    public function __construct(private Consultas $consultas, private Bloqueador $bloqueador)
    {
    }

    public function index()
    {
        $u = Auth::user();

        return view('addon-seguridad::index', [
            'puedeBloquear'   => (bool) $u?->can('seguridad.bloquear'),
            'puedeConfigurar' => (bool) $u?->can('seguridad.configurar'),
        ]);
    }

    public function resumen(Request $request): JsonResponse
    {
        return response()->json($this->consultas->resumen($this->periodo($request)));
    }

    public function ips(Request $request): JsonResponse
    {
        $f = $request->validate([
            'periodo'  => ['nullable', Rule::in(Consultas::PERIODOS)],
            'servicio' => ['nullable', Rule::in(array_keys(Servicios::CATALOGO))],
            'estado'   => ['nullable', Rule::in(['bloqueadas', 'libres'])],
            'buscar'   => ['nullable', 'string', 'max:64'],
            'orden'    => ['nullable', Rule::in(['intentos', 'ultima', 'trafico'])],
            'pagina'   => ['nullable', 'integer', 'min:1'],
        ]);

        return response()->json($this->consultas->ips($f));
    }

    public function ip(Request $request): JsonResponse
    {
        $request->validate(['ip' => ['required', 'string', 'max:64']]);
        if (Red::parsear($request->input('ip')) === null) {
            throw ValidationException::withMessages(['ip' => 'No es una IP válida.']);
        }

        return response()->json($this->consultas->ip($request->input('ip'), $this->periodo($request)));
    }

    public function bloqueos(Request $request): JsonResponse
    {
        $f = $request->validate([
            'estado' => ['nullable', Rule::in(['activos', 'historial'])],
            'pagina' => ['nullable', 'integer', 'min:1'],
            'buscar' => ['nullable', 'string', 'max:64'],
        ]);

        return response()->json($this->consultas->bloqueos($f['estado'] ?? 'activos', (int) ($f['pagina'] ?? 1), $f['buscar'] ?? null));
    }

    public function puertos(Request $request): JsonResponse
    {
        return response()->json($this->consultas->puertos($this->periodo($request)));
    }

    public function reglas(): JsonResponse
    {
        return response()->json($this->consultas->reglas());
    }

    /** Leer ya lo nuevo (el temporizador lo hace cada minuto). Desde la pantalla, en tramos chicos. */
    public function recolectar(Recolector $recolector): JsonResponse
    {
        $r = $recolector->correr(4 * 1024 * 1024);

        return response()->json(['ok' => ! isset($r['omitido']), 'mensaje' => $r['omitido'] ?? null, 'eventos' => $r['eventos'] ?? 0]);
    }

    public function bloquear(Request $request): JsonResponse
    {
        $d = $request->validate([
            'ip'       => ['required', 'string', 'max:64'],
            'tipo'     => ['required', Rule::in([Bloqueo::TEMPORAL, Bloqueo::PERMANENTE])],
            'duracion' => ['required_if:tipo,temporal', 'nullable', 'integer', 'min:60', 'max:31536000'],
            'motivo'   => ['nullable', 'string', 'max:255'],
        ]);
        try {
            $b = $this->bloqueador->bloquear(
                $d['ip'],
                $d['tipo'] === Bloqueo::PERMANENTE ? null : (int) $d['duracion'],
                Bloqueo::MANUAL,
                $d['motivo'] ?? null,
                Auth::id(),
                ipQuienPide: $request->ip(),
            );
        } catch (BloqueoRechazado $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['bloqueo' => $this->consultas->bloqueoJson($b), 'aplicara' => $this->aplicara()]);
    }

    public function quitar(Request $request, Bloqueo $bloqueo): JsonResponse
    {
        $d = $request->validate(['motivo' => ['nullable', 'string', 'max:255']]);
        $this->bloqueador->quitar($bloqueo, Auth::id(), $d['motivo'] ?? null);

        return response()->json(['ok' => true, 'aplicara' => $this->aplicara()]);
    }

    public function desbloquear(Request $request): JsonResponse
    {
        $d = $request->validate([
            'ip'        => ['required', 'string', 'max:64'],
            'motivo'    => ['nullable', 'string', 'max:255'],
            'confiable' => ['nullable', 'boolean'],
        ]);
        if (! empty($d['confiable']) && ! Auth::user()?->can('seguridad.configurar')) {
            return response()->json(['message' => 'Para marcarla como confiable hace falta el permiso «Cambiar las reglas automáticas y la lista de IPs confiables».'], 403);
        }
        try {
            $n = $this->bloqueador->desbloquearIp($d['ip'], Auth::id(), $d['motivo'] ?? null);
        } catch (BloqueoRechazado $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        if (! empty($d['confiable'])) {
            $this->guardarConfiable($d['ip'], $d['motivo'] ?? 'desbloqueada y marcada como confiable');
        }

        return response()->json(['quitados' => $n, 'aplicara' => $this->aplicara()]);
    }

    public function guardarRegla(Request $request, string $clave): JsonResponse
    {
        $reincidentes = $clave === Regla::REINCIDENTES;
        $d = $request->validate([
            'activa'       => ['required', 'boolean'],
            'umbral'       => ['required', 'integer', 'min:' . ($reincidentes ? 2 : 3), 'max:100000'],
            'ventana_seg'  => ['required', 'integer', 'min:60', 'max:' . ($reincidentes ? 90 * 86400 : 7200)], // los minutos se guardan 2 h
            'duracion_seg' => [$reincidentes ? 'nullable' : 'required', 'integer', 'min:60', 'max:31536000'],
        ]);
        $regla = Regla::where('clave', $clave)->firstOrFail();
        $antes = $regla->only(['activa', 'umbral', 'ventana_seg', 'duracion_seg']);
        $regla->update([
            'activa'          => (bool) $d['activa'],
            'umbral'          => (int) $d['umbral'],
            'ventana_seg'     => (int) $d['ventana_seg'],
            'duracion_seg'    => $reincidentes ? null : (int) $d['duracion_seg'],
            'actualizado_por' => Auth::id(),
        ]);
        activity('seguridad')->causedBy(Auth::user())
            ->withProperties(['regla' => $clave, 'antes' => $antes, 'despues' => $regla->only(['activa', 'umbral', 'ventana_seg', 'duracion_seg'])])
            ->log("Cambió la regla automática «{$clave}»");

        return response()->json($this->consultas->reglas());
    }

    public function agregarConfiable(Request $request): JsonResponse
    {
        $d = $request->validate([
            'ip'   => ['required', 'string', 'max:64'],
            'nota' => ['nullable', 'string', 'max:255'],
        ]);
        $red = Red::parsear($d['ip']);
        if ($red === null) {
            throw ValidationException::withMessages(['ip' => 'No es una IP ni una red válida.']);
        }
        if (Confiable::where('ip', $red['texto'])->exists()) {
            throw ValidationException::withMessages(['ip' => "{$red['texto']} ya está en la lista."]);
        }
        $this->guardarConfiable($red['texto'], $d['nota'] ?? null);

        return response()->json($this->consultas->reglas());
    }

    public function quitarConfiable(Confiable $confiable): JsonResponse
    {
        $ip = $confiable->ip;
        $confiable->delete();
        activity('seguridad')->causedBy(Auth::user())->withProperties(['ip' => $ip])->log("Quitó {$ip} de las IPs confiables");
        $this->bloqueador->publicar();

        return response()->json($this->consultas->reglas());
    }

    /** Confiable = nunca se bloquea: también se quitan los bloqueos activos que la tocan. */
    private function guardarConfiable(string $ip, ?string $nota): void
    {
        $red = Red::parsear($ip);
        $c = Confiable::firstOrCreate(['ip' => $red['texto']], ['nota' => $nota, 'creado_por' => Auth::id()]);
        foreach (Bloqueo::activos()->get() as $b) {
            $br = Red::parsear($b->ip);
            if ($br && Red::traslapan($br, $red)) {
                $this->bloqueador->quitar($b, Auth::id(), 'marcada como confiable', publicar: false);
            }
        }
        if ($c->wasRecentlyCreated) {
            activity('seguridad')->causedBy(Auth::user())->withProperties(['ip' => $c->ip, 'nota' => $nota])->log("Agregó {$c->ip} a las IPs confiables");
        }
        $this->bloqueador->publicar();
    }

    private function periodo(Request $request): string
    {
        $p = (string) $request->query('periodo', '24h');

        return in_array($p, Consultas::PERIODOS, true) ? $p : '24h';
    }

    /** Si el cambio llega al firewall o solo quedó en la base (servicio sin instalar). */
    private function aplicara(): bool
    {
        return app(\App\Modules\Addons\Seguridad\Services\Agente::class)->vivo();
    }
}
