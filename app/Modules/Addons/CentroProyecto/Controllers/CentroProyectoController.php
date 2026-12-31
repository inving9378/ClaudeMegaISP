<?php

namespace App\Modules\Addons\CentroProyecto\Controllers;

use App\Modules\Core\ModuleManager\Models\ModuleRegistry;
use App\Modules\Core\ModuleManager\Services\ModuleManagerService;
use App\Services\Finance\Billing\IndicadoresFacturacionService;
use App\Services\ServerInfoService;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CentroProyectoController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->can('centro-proyecto.view'), 403);

        return view('addon-centro-proyecto::index');
    }

    /**
     * Salud del sistema (solo lectura): disco, memoria, CPU y última salva,
     * tal cual los entrega ServerInfoService. Nunca responde 500.
     */
    public function salud()
    {
        abort_unless(auth()->user()?->can('centro-proyecto.view'), 403);

        try {
            return response()->json(['error' => false, 'data' => (new ServerInfoService())->serverInform()]);
        } catch (Throwable $e) {
            return response()->json(['error' => true]);
        }
    }

    /**
     * KPIs de negocio (#3820): solo conteos y totales, sin nombres ni datos de personas.
     * Mismas fuentes que el Dashboard: clientes y tickets por `estado`; facturación del mes
     * desde IndicadoresFacturacionService.
     */
    public function kpis()
    {
        abort_unless(auth()->user()?->can('centro-proyecto.view'), 403);

        $clientes = DB::table('client_main_information')
            ->select('estado', DB::raw('count(*) as total'))->groupBy('estado')
            ->pluck('total', 'estado')->map(fn ($n) => (int) $n)->all();

        // Abiertos = todo lo que no está Resuelto (Nuevo, Trabajo en curso, Esperando al agente…).
        $ticketsAbiertos = (int) DB::table('tickets')->where('estado', '!=', 'Resuelto')->count();

        $facturas = collect((new IndicadoresFacturacionService())
            ->calcular(now()->startOfMonth(), now()->addDay()->startOfDay()))
            ->mapWithKeys(fn ($f) => [$f['nombre'] => $f['valor']])->all();

        return response()->json([
            'clientes_por_estado' => $clientes,
            'clientes_total' => array_sum($clientes),
            'tickets_abiertos' => $ticketsAbiertos,
            'facturas_mes' => $facturas,
        ]);
    }

    /**
     * Mapa de arquitectura (solo lectura): módulos activos y sus dependencias,
     * agrupados por tipo (core / addon), leídos de los module.json.
     */
    public function arquitectura()
    {
        abort_unless(auth()->user()?->can('centro-proyecto.view'), 403);

        $estadoBd = Schema::hasTable('module_registry')
            ? ModuleRegistry::pluck('active', 'slug')->all()
            : [];

        $grupos = ['core' => [], 'addon' => []];
        foreach (app(ModuleManagerService::class)->manifests() as $m) {
            $slug = $m['slug'] ?? null;
            if ($slug === null) {
                continue;
            }
            $activo = array_key_exists($slug, $estadoBd) ? (bool) $estadoBd[$slug] : (bool) ($m['active'] ?? false);
            if (! $activo) {
                continue;
            }
            $tipo = ($m['type'] ?? 'addon') === 'core' ? 'core' : 'addon';
            $grupos[$tipo][] = [
                'slug'         => $slug,
                'name'         => $m['name'] ?? $slug,
                'version'      => $m['version'] ?? null,
                'dependencies' => array_values($m['dependencies'] ?? []),
            ];
        }
        foreach ($grupos as &$lista) {
            usort($lista, fn ($a, $b) => strcmp($a['slug'], $b['slug']));
        }

        return response()->json([
            'total'  => count($grupos['core']) + count($grupos['addon']),
            'grupos' => $grupos,
        ]);
    }

    /**
     * Colas y respaldo (#4087, solo lectura): solo conteos y una fecha; sin contenido de
     * trabajos ni rutas. Nunca responde 500.
     */
    public function colas()
    {
        abort_unless(auth()->user()?->can('centro-proyecto.view'), 403);

        $contar = function (string $tabla): ?int {
            try {
                return Schema::hasTable($tabla) ? (int) DB::table($tabla)->count() : null;
            } catch (Throwable $e) {
                return null;
            }
        };

        $ultimo = null;
        foreach (glob(storage_path('logs/backup-db-*.log')) ?: [] as $f) {
            $t = @filemtime($f);
            if ($t && ($ultimo === null || $t > $ultimo)) {
                $ultimo = $t;
            }
        }

        return response()->json([
            'pendientes'    => $contar('jobs'),
            'fallidos'      => $contar('failed_jobs'),
            'ultimo_backup' => $ultimo ? date('c', $ultimo) : null,
        ]);
    }
}
