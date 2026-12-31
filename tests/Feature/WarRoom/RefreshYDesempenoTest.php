<?php

namespace Tests\Feature\WarRoom;

use App\Models\User;
use App\Modules\Addons\WarRoom\Models\KpiSnapshot;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #3882: `warroom:refresh` escribe un snapshot por período con las 7 vistas y repetirlo no
 * duplica; los endpoints de desempeño responden vacío (`available:false`) sin error si no existe
 * `talento_colaboradores`. Datos inventados, dentro de una transacción que se revierte.
 */
class RefreshYDesempenoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const PERIODO = '2026-11';
    private const VISTAS  = ['resumen', 'finanzas', 'operaciones', 'ventas', 'red', 'marketing', 'talento'];

    public function test_refresh_crea_un_snapshot_con_las_siete_vistas_y_repetirlo_no_duplica(): void
    {
        $this->assertSame(0, KpiSnapshot::where('period', self::PERIODO)->count());

        $this->assertSame(0, Artisan::call('warroom:refresh', ['--skip-insights' => true, '--period' => self::PERIODO]));
        $this->assertSame(1, KpiSnapshot::where('period', self::PERIODO)->count());

        $snap = KpiSnapshot::where('period', self::PERIODO)->first();
        $this->assertEqualsCanonicalizing(self::VISTAS, array_keys($snap->kpis));

        Artisan::call('warroom:refresh', ['--skip-insights' => true, '--period' => self::PERIODO]);
        $this->assertSame(1, KpiSnapshot::where('period', self::PERIODO)->count());
    }

    public function test_desempeno_y_serie_responden_vacio_sin_error_si_no_existe_talento_colaboradores(): void
    {
        $this->actingAs($this->usuarioConPermiso());

        Schema::partialMock()
            ->shouldReceive('hasTable')->with('talento_colaboradores')->andReturn(false);

        foreach (['/warroom/api/desempeno', '/warroom/api/desempeno/serie'] as $url) {
            $this->getJson($url)->assertOk()->assertExactJson(['available' => false]);
        }
    }

    private function usuarioConPermiso(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('warroom.view', 'web');

        $id = DB::table('users')->insertGetId([
            'name' => 'Prueba WarRoom', 'email' => 'warroom-3882-' . uniqid() . '@example.test',
            'login_user' => 'wr3882' . uniqid(), 'password' => bcrypt('x'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($id);
        $user->givePermissionTo('warroom.view');

        return $user;
    }
}
