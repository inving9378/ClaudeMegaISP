<?php

namespace Tests\Feature\Inventario;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** #2483: la URL real /inventory/inventory_store/update/{id} daba 403 por falta del prefijo en route_permission. Datos sintéticos; correr SOLO por nombre. */
class EditarAlmacenPermisoRutaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(array $permisos): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $u->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    public function test_con_permiso_de_editar_la_url_real_no_da_403_y_sin_el_si(): void
    {
        $con = $this->usuario(['inventory_store_edit_inventory_store']);
        $a = DB::table('inventory_stores')->insertGetId(['name' => 'Almacén sintético ' . Str::random(4), 'user_id' => $con->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertNotSame(403, $this->actingAs($con)->postJson('/inventory/inventory_store/update/'.$a, [])->getStatusCode());

        $solo_ver = $this->usuario(['inventory_store_view_inventory_store']);
        $this->assertSame(403, $this->actingAs($solo_ver)->postJson('/inventory/inventory_store/update/'.$a, [])->getStatusCode());

        $sin = $this->usuario([]);
        $this->assertSame(403, $this->actingAs($sin)->postJson('/inventory/inventory_store/update/'.$a, [])->getStatusCode());
    }
}
