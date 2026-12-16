<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Item #2941 (compuerta #1320) — rendimiento del diseñador de puertos (#2892 posición por puerto, #2893 pantalla):
 * leer un equipo con N puertos con posición y guardar la posición de TODOS sus puertos. Meta: las consultas de la
 * lectura no crecen con N (24 vs 96 puertos). El guardado es un PUT por puerto (save-port): sus consultas por
 * petición no deben crecer con N. Datos sintéticos en transacción; correr SOLO por nombre de archivo (megaisp_test).
 * Línea base de referencia: docs/bitacora/2026-11-11-item-1247.md (#1317).
 */
class RendimientoDisenadorPuertosTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba disenador', 'login_user' => "prueba_disenador_{$n}", 'email' => "prueba_disenador_{$n}@sistema.local", 'estado' => 'activo']);
        Permission::firstOrCreate(['name' => 'mapa_red_view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'maps_site_edit', 'guard_name' => 'web']);
        $u->givePermissionTo(['mapa_red_view', 'maps_site_edit']);
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class);
        $this->actingAs($u);
    }

    /** @return array{0:int,1:array<int>} site, ids de puertos */
    private function sembrar(int $puertos): array
    {
        $now = now()->toDateTimeString();
        $proy = DB::table('mapared_proyects')->insertGetId(['name' => "SINT-DISE-{$puertos}", 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proy, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'S']), 'text' => 'S', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $dev = DB::table('mapared_devices')->insertGetId([
            'name' => 'SINT-SW', 'type' => 'switch', 'layer_id' => $site, 'data' => json_encode(['ports' => $puertos]), 'created_at' => $now, 'updated_at' => $now,
        ]);
        $ids = [];
        for ($i = 1; $i <= $puertos; $i++) {
            $ids[] = DB::table('mapared_devices_ports')->insertGetId([
                'name' => (string) $i, 'type' => 'out', 'device_id' => $dev, 'fila' => 1 + intdiv($i - 1, 24), 'columna' => 1 + (($i - 1) % 24),
                'etiqueta' => "P{$i}", 'tipo_puerto' => 'sfp', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        return [$site, $dev, $ids];
    }

    private function consultas(callable $f): int
    {
        $n = 0;
        DB::listen(function () use (&$n) { $n++; });
        $f();

        return $n;
    }

    /** @return array{0:int,1:int,2:float,3:int,4:int} lectura(consultas), guardar total(consultas), KB lectura, ms lectura, ms guardar */
    private function medir(int $puertos): array
    {
        [$site, $dev, $ids] = $this->sembrar($puertos);
        $kb = 0.0;
        $t = microtime(true);
        $lectura = $this->consultas(function () use ($site, $dev, $puertos, &$kb) {
            $r = $this->getJson("/mapa-red/api/layers/{$site}/equipos/{$dev}/acercamiento")->assertOk();
            $kb = round(strlen($r->getContent()) / 1024, 1);
            $this->assertCount($puertos, $r->json('puertos'));
        });
        $msLectura = (int) round((microtime(true) - $t) * 1000);

        $t = microtime(true);
        $guardar = $this->consultas(function () use ($ids) {
            foreach ($ids as $k => $id) {
                $this->postJson("/mapa-red/api/devices/save-port/{$id}", ['fila' => 2, 'columna' => 1 + ($k % 50), 'etiqueta' => "G{$k}", 'tipo_puerto' => 'cobre'])->assertOk();
            }
        });
        $msGuardar = (int) round((microtime(true) - $t) * 1000);
        $this->assertSame($puertos, DB::table('mapared_devices_ports')->where('device_id', $dev)->where('etiqueta', 'like', 'G%')->count());

        return [$lectura, $guardar, $kb, $msLectura, $msGuardar];
    }

    public function test_leer_y_guardar_posiciones_no_crece_en_consultas_con_los_puertos(): void
    {
        [$l24, $g24, $kb24, $ml24, $mg24] = $this->medir(24);
        [$l96, $g96, $kb96, $ml96, $mg96] = $this->medir(96);
        $msg = "RendimientoDisenador lectura 24p: {$l24} consultas {$kb24} KB {$ml24} ms | 96p: {$l96} consultas {$kb96} KB {$ml96} ms; "
            . "guardar 24p: {$g24} consultas ({$mg24} ms) 96p: {$g96} consultas ({$mg96} ms)";
        Log::info($msg);
        fwrite(STDERR, "\n[rendimiento] {$msg}\n");

        $this->assertLessThanOrEqual($l24 + 2, $l96, 'La lectura del equipo no debe crecer en consultas con el número de puertos');
        // Guardar = un PUT por puerto: las consultas POR PETICIÓN deben ser las mismas con 24 que con 96.
        $this->assertEqualsWithDelta($g24 / 24, $g96 / 96, 0.5, 'Las consultas por guardado de un puerto no deben crecer con N');
    }
}
