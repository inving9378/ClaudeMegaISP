<?php

namespace App\Modules\Addons\IA\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Core\ApiIntegration;
use App\Models\Core\ApiIntegrationProvider;
use App\Modules\Addons\Hub\Controllers\IaModulosController;
use App\Modules\Addons\IA\Models\IAConocimiento;
use App\Modules\Addons\IA\Models\IAHija;
use App\Modules\Addons\IA\Models\IAHijaSeccion;
use App\Modules\Addons\IA\Services\Conocimiento\ModulosConocimiento;
use App\Modules\Addons\IA\Services\Conocimiento\Orquestador;
use App\Modules\Addons\IA\Services\IA;
use App\Modules\Addons\IA\Services\IANoConfigurada;
use App\Services\Asistente\AsistenteService;
use App\Services\Asistente\RegistroHerramientas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Asistente IA → Base de conocimiento → Hijas: cada IA del sistema, su proveedor y modelo, su
 * personalidad, lo que puede hacer y las secciones que atiende (sin hija, la sección no funciona).
 * El Circuito no está aquí: sigue en Integraciones → Módulos IA.
 */
class IAHijasController extends Controller
{
    public function lista(): JsonResponse
    {
        $hijas = IAHija::with(['secciones', 'integracion:id,name', 'integracionVoz:id,name'])->orderByDesc('de_fabrica')->orderBy('nombre')->get();
        $porClave = IAHijaSeccion::pluck('ia_hija_id', 'clave');

        $secciones = collect(config('ia_modulos', []))
            ->reject(fn ($m, $clave) => self::esCircuito($clave, $m))
            ->map(fn ($m, $clave) => [
                'clave' => $clave,
                'nombre' => $m['nombre'] ?? $clave,
                'grupo' => $m['grupo'] ?? 'Otros',
                'voz' => in_array('voz', (array) ($m['requiere'] ?? []), true),
                'oido' => ($m['audio'] ?? null) === 'oido',
                'modelos' => $m['modelos'] ?? null,
                'conversa' => in_array($clave, (array) config('ia_hijas.conversan', []), true),
                'ia_hija_id' => $porClave[$clave] ?? null,
                'funciona' => IA::configurada($clave),
            ])->values();

        return response()->json(['data' => [
            'hijas' => $hijas->map(fn (IAHija $h) => $this->hija($h)),
            'secciones' => $secciones,
            'integraciones' => $this->integraciones(),
            'canales' => IAHija::CANALES,
            'niveles' => IAConocimiento::ETIQUETAS_NIVEL,
            'modulos' => collect(app(ModulosConocimiento::class)->paraPantalla())
                ->map(fn ($m) => array_intersect_key($m, array_flip(['slug', 'nombre', 'nivel', 'incluido', 'lectura'])))->values(),
        ]]);
    }

    public function guardar(Request $request, ?int $id = null): JsonResponse
    {
        $hija = $id ? IAHija::findOrFail($id) : new IAHija(['de_fabrica' => false, 'created_by' => auth()->id()]);
        $v = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'canal' => ['required', Rule::in(array_keys(IAHija::CANALES))],
            'nivel' => ['required', Rule::in(array_keys(IAConocimiento::NIVELES))],
            'personalidad' => ['nullable', 'string', 'max:3000'],
            'instrucciones' => ['nullable', 'string', 'max:20000'],
            'usar_conocimiento' => ['required', 'boolean'],
            'activa' => ['required', 'boolean'],
            'api_integration_id' => ['nullable', 'integer', Rule::exists('api_integrations', 'id')],
            'modelo' => ['nullable', 'string', 'max:120'],
            'voz_api_integration_id' => ['nullable', 'integer', Rule::exists('api_integrations', 'id')],
            'modelo_oido' => ['nullable', 'string', 'max:120'],
            'modelo_voz' => ['nullable', 'string', 'max:120'],
            'capacidades' => ['nullable', 'array'],
            'capacidades.*' => ['string', 'max:80'],
            // Módulos que puede consultar: '*' (todos) o la lista (Base de conocimiento → Módulos).
            'modulos' => ['nullable'],
        ]);
        if ($request->has('modulos')) {
            $modulos = $request->input('modulos');
            if ($modulos !== null && $modulos !== ModulosConocimiento::TODOS && !is_array($modulos)) {
                return response()->json(['message' => 'Los módulos no vienen bien.', 'errors' => ['modulos' => ['Los módulos no vienen bien.']]], 422);
            }
            $hija->canal = $v['canal'];
            $hija->nivel = $v['nivel'];
            $v['modulos'] = $modulos === null ? null : app(ModulosConocimiento::class)->normalizar($hija, $modulos);
        } else {
            unset($v['modulos']);
        }

        // Todas marcadas = sin lista (también podrá lo que se agregue después).
        if (is_array($v['capacidades'] ?? null)) {
            $catalogo = array_keys($this->catalogo($hija));
            $v['capacidades'] = array_values(array_intersect($v['capacidades'], $catalogo));
            if (!array_diff($catalogo, $v['capacidades'])) {
                $v['capacidades'] = null;
            }
        }
        if (!$hija->exists) {
            $base = Str::limit(Str::slug($v['nombre'], '_') ?: 'hija', 50, '');
            $slug = $base;
            for ($n = 2; IAHija::where('slug', $slug)->exists(); $n++) {
                $slug = "{$base}_{$n}";
            }
            $hija->slug = $slug;
        }
        $hija->fill($v + ['updated_by' => auth()->id()])->save();
        Orquestador::olvidar();

        return response()->json([
            'message' => $id ? 'Guardada. Sus secciones la usan desde su siguiente mensaje.' : 'IA creada. Asígnale las secciones que va a atender.',
            'data' => $this->hija($hija->fresh(['secciones', 'integracion:id,name', 'integracionVoz:id,name'])),
        ]);
    }

    public function borrar(int $id): JsonResponse
    {
        $hija = IAHija::withCount('secciones')->findOrFail($id);
        if ($hija->de_fabrica) {
            return response()->json(['error' => 'Las IAs de fábrica no se borran; si no la usas, apágala.'], 422);
        }
        if ($hija->secciones_count > 0) {
            return response()->json(['error' => 'Primero pasa sus secciones a otra IA.'], 422);
        }
        $hija->delete();

        return response()->json(['message' => "«{$hija->nombre}» se borró."]);
    }

    /** Quién atiende una sección. Sin hija, la sección deja de funcionar (así lo decidió Irving). */
    public function asignar(Request $request): JsonResponse
    {
        $v = $request->validate([
            'clave' => ['required', 'string', 'max:120'],
            'ia_hija_id' => ['nullable', 'integer', Rule::exists('ia_hijas', 'id')],
        ]);
        $modulo = IA::modulo($v['clave']);
        if (!$modulo || self::esCircuito($v['clave'], $modulo)) {
            return response()->json(['error' => 'Esa sección no se asigna aquí.'], 422);
        }

        DB::transaction(function () use ($v) {
            if (!$v['ia_hija_id']) {
                IAHijaSeccion::where('clave', $v['clave'])->delete();

                return;
            }
            IAHijaSeccion::updateOrCreate(['clave' => $v['clave']], ['ia_hija_id' => $v['ia_hija_id'], 'updated_by' => auth()->id()]);
            // Si la hija tiene lista de capacidades, lo de la sección nueva le queda permitido.
            $hija = IAHija::find($v['ia_hija_id']);
            $nuevas = array_keys((array) config("ia_hijas.capacidades.{$v['clave']}", []));
            if (is_array($hija->capacidades) && $nuevas) {
                $hija->update(['capacidades' => array_values(array_unique(array_merge($hija->capacidades, $nuevas)))]);
            }
        });
        Orquestador::olvidar();
        $nombre = $modulo['nombre'] ?? $v['clave'];

        return response()->json([
            'message' => $v['ia_hija_id'] ? "«{$nombre}» quedó asignada." : "«{$nombre}» se quedó sin IA: no va a funcionar hasta que le asignes una.",
            'funciona' => IA::configurada($v['clave']),
        ]);
    }

    /** Lo que recibiría la hija: padre + personalidad + conocimiento para una pregunta de ejemplo. */
    public function vistaPrevia(Request $request, int $id): JsonResponse
    {
        $hija = IAHija::findOrFail($id);
        $v = $request->validate(['consulta' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => (new Orquestador())->armar($hija, (string) ($v['consulta'] ?? ''))]);
    }

    public function probar(Request $request, int $id): JsonResponse
    {
        $hija = IAHija::findOrFail($id);
        $v = $request->validate(['mensaje' => ['required', 'string', 'max:2000']]);
        $armado = (new Orquestador())->armar($hija, $v['mensaje']);
        try {
            $r = IA::probarHija($hija, $v['mensaje'], $armado['texto']);
        } catch (IANoConfigurada $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            $error = IA::explicarError($e->getMessage());

            return response()->json(['error' => "{$error['etiqueta']}. {$error['que_hacer']}"], 502);
        }

        return response()->json(['data' => [
            'respuesta' => (string) ($r['texto'] ?? ''),
            'modelo' => $r['modelo'] ?? null,
            'proveedor' => $r['proveedor'] ?? null,
            'fichas' => $armado['fichas'],
            'caracteres' => $armado['caracteres'],
        ]]);
    }

    private function hija(IAHija $h): array
    {
        $modulos = app(ModulosConocimiento::class);

        return [
            'id' => $h->id,
            'slug' => $h->slug,
            'nombre' => $h->nombre,
            'descripcion' => $h->descripcion,
            'canal' => $h->canal,
            'nivel' => $h->nivel,
            'personalidad' => $h->personalidad,
            'instrucciones' => $h->instrucciones,
            'usar_conocimiento' => (bool) $h->usar_conocimiento,
            'activa' => (bool) $h->activa,
            'de_fabrica' => (bool) $h->de_fabrica,
            'api_integration_id' => $h->api_integration_id,
            'integracion' => $h->integracion?->name,
            'modelo' => $h->modelo,
            'voz_api_integration_id' => $h->voz_api_integration_id,
            'integracion_voz' => $h->integracionVoz?->name,
            'modelo_oido' => $h->modelo_oido,
            'modelo_voz' => $h->modelo_voz,
            'capacidades' => $h->capacidades,
            'modulos' => $modulos->acceso($h),
            'modulos_permitidos' => $modulos->permitidos($h),
            'conversa' => ModulosConocimiento::conversa($h),
            'externa' => in_array($h->canal, ModulosConocimiento::CANALES_EXTERNOS, true),
            'todos_los_modulos' => $modulos->tieneTodos($h),
            'catalogo' => collect($this->catalogo($h))->map(fn ($c, $clave) => ['clave' => $clave] + $c)->values(),
            'secciones' => $h->secciones->pluck('clave')->values(),
            'actualizada' => $h->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Lo que puede hacer la hija según las secciones que atiende. La de JARVIS son sus herramientas
     * (lo demás de JARVIS lo siguen limitando los permisos de quien lo usa).
     *
     * @return array<string, array{etiqueta:string, grupo:string, detalle?:string}>
     */
    private function catalogo(IAHija $h): array
    {
        $claves = $h->exists ? $h->secciones()->pluck('clave')->all() : [];
        $catalogo = [];
        foreach ($claves as $clave) {
            $grupo = IA::modulo($clave)['nombre'] ?? $clave;
            foreach ((array) config("ia_hijas.capacidades.{$clave}", []) as $cap => $etiqueta) {
                $catalogo[$cap] ??= ['etiqueta' => $etiqueta, 'grupo' => $grupo];
            }
            if ($clave === AsistenteService::CLAVE_IA) {
                foreach (app(RegistroHerramientas::class)->todas() as $herramienta) {
                    $descripcion = Str::before($herramienta->descripcion(), '. ');
                    $catalogo[$herramienta->nombre()] ??= [
                        'etiqueta' => Str::ucfirst(str_replace('_', ' ', $herramienta->nombre())),
                        'detalle' => Str::limit(rtrim($descripcion, '.'), 160),
                        'grupo' => $herramienta->esCambio() ? 'JARVIS · hace cambios' : 'JARVIS · consulta',
                    ];
                }
            }
        }

        return $catalogo;
    }

    private function integraciones(): array
    {
        $catalogo = ApiIntegrationProvider::where('type', 'ia')->get()->keyBy('slug');

        return ApiIntegration::forCompany(1)->where('type', 'ia')->orderBy('name')->get()
            ->map(function (ApiIntegration $i) use ($catalogo) {
                $p = $catalogo->get($i->provider);

                return [
                    'id' => $i->id,
                    'nombre' => $i->name,
                    'proveedor' => $p?->name ?? $i->provider,
                    'driver' => $p?->driver,
                    'activa' => (bool) $i->active,
                    'voz' => $p?->driver === 'openai',
                    'modelos' => IaModulosController::MODELOS_SUGERIDOS[$p?->driver] ?? [],
                ];
            })->values()->all();
    }

    private static function esCircuito(string $clave, ?array $modulo): bool
    {
        return str_starts_with($clave, 'circuito.') || ($modulo['grupo'] ?? null) === 'Circuito';
    }
}
