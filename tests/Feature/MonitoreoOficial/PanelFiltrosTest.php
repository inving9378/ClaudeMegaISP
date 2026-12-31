<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3848: búsqueda, filtros y paginado de 25 en el panel de expedientes de Monitoreo Oficial.
 * Datos inventados. Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class PanelFiltrosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $dir = sys_get_temp_dir() . '/monitoreo-oficial-layout-' . getmypid();
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($dir . '/master.blade.php', "<html><body>@yield('content')</body></html>");
        app('view')->getFinder()->prependNamespace('core-layout', $dir);
    }

    private function usuario(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        Permission::firstOrCreate(['name' => 'monitoring.view', 'guard_name' => 'web']);
        $u->givePermissionTo('monitoring.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    private function caso(string $nombre, string $aut, string $estado, ?string $numero = null): void
    {
        DB::table('monitoring_cases')->insert([
            'name' => $nombre, 'authority' => $aut, 'case_number' => $numero, 'monitoring_status' => $estado,
            'is_demo' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function limpiar(): void
    {
        DB::table('monitoring_case_documents')->delete();
        DB::table('monitoring_cases')->delete();
    }

    public function test_filtra_por_texto_autoridad_y_estado_y_pagina_en_25(): void
    {
        $u = $this->usuario();
        $this->limpiar();
        $this->caso('Alfa Prueba', 'AUTX', 'activo', 'N-100');
        $this->caso('Beta Prueba', 'AUTY', 'pausado', 'N-200');
        for ($i = 0; $i < 30; $i++) {
            $this->caso('Masivo ' . $i, 'AUTZ', 'activo');
        }

        $r = $this->actingAs($u)->get('/monitoreo-oficial?q=Alfa');
        $r->assertOk()->assertSee('Alfa Prueba')->assertDontSee('Beta Prueba');

        $this->actingAs($u)->get('/monitoreo-oficial?q=N-200')->assertSee('Beta Prueba')->assertDontSee('Alfa Prueba');
        $this->actingAs($u)->get('/monitoreo-oficial?authority=AUTY')->assertSee('Beta Prueba')->assertDontSee('Alfa Prueba');
        $this->actingAs($u)->get('/monitoreo-oficial?monitoring_status=pausado')->assertSee('Beta Prueba')->assertDontSee('Alfa Prueba');

        $r = $this->actingAs($u)->get('/monitoreo-oficial');
        $this->assertSame(25, $r->viewData('cases')->count());
        $this->assertSame(32, $r->viewData('cases')->total());
        $this->assertSame(32, $r->viewData('resumen')['total']);

        $r = $this->actingAs($u)->get('/monitoreo-oficial?page=2');
        $this->assertSame(7, $r->viewData('cases')->count());
    }
}
