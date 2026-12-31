<?php

namespace Tests\Feature\CentroProyecto;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #3820. GET /centro-proyecto/kpis: conteos de solo lectura.
 * Datos inventados; correr SOLO por nombre de archivo contra megaisp_test.
 */
class KpisNegocioTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::flush();
    }

    private function usuario(?string $permiso = null): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        if ($permiso) {
            Permission::findOrCreate($permiso, 'web');
            $u->givePermissionTo($permiso);
        }

        return $u;
    }

    public function test_sin_permiso_es_403(): void
    {
        $this->actingAs($this->usuario())->getJson('/centro-proyecto/kpis')->assertStatus(403);
    }

    public function test_cuenta_clientes_por_estado_y_tickets_abiertos(): void
    {
        $base = $this->actingAs($this->usuario('centro-proyecto.view'))->getJson('/centro-proyecto/kpis')
            ->assertOk()->json();

        foreach (range(1, 10) as $i) {
            DB::table('client_main_information')->insert([
                'client_id' => 900000 + $i, 'name' => 'Cliente ' . $i, 'estado' => $i <= 3 ? 'Online' : 'Suspendido',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $r = $this->getJson('/centro-proyecto/kpis')->assertOk()
            ->assertJsonStructure(['clientes_por_estado', 'clientes_total', 'tickets_abiertos', 'facturas_mes'])->json();

        $this->assertSame(($base['clientes_por_estado']['Online'] ?? 0) + 3, $r['clientes_por_estado']['Online']);
        $this->assertSame(($base['clientes_por_estado']['Suspendido'] ?? 0) + 7, $r['clientes_por_estado']['Suspendido']);
        $this->assertSame($base['clientes_total'] + 10, $r['clientes_total']);
        $this->assertSame($base['tickets_abiertos'], $r['tickets_abiertos']);
        $this->assertArrayHasKey('Proformas generadas', $r['facturas_mes']);
    }
}
