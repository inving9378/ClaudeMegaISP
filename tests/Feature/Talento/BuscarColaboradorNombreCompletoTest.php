<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 30-nov-2026 (Irving: «no le pude asignar trabajo… no me sale en la lista»): el buscador de colaboradores encuentra por
 * apellido, nombre completo y usuario, no solo por el nombre de pila. Datos sintéticos; correr SOLO por nombre.
 */
class BuscarColaboradorNombreCompletoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    public function test_encuentra_por_apellido_nombre_completo_y_usuario(): void
    {
        foreach (['talento.view', 'talento.employees.view'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $apellido = 'Zqx' . Str::lower(Str::random(6));
        $login = 'sint_' . Str::lower(Str::random(8));
        $userId = DB::table('users')->insertGetId([
            'name' => 'Sintnombrex', 'father_last_name' => $apellido, 'email' => Str::random(10) . '@example.test',
            'login_user' => $login, 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $colId = DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $userId, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $admin = DB::table('users')->insertGetId([
            'name' => 'Admin', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        User::find($admin)->givePermissionTo(['talento.view', 'talento.employees.view']);
        Sanctum::actingAs(User::find($admin));

        $ids = fn (string $q) => collect($this->getJson('/talento/api/colaboradores?' . http_build_query(['search' => $q, 'status' => 'active']))
            ->assertOk()->json('data'))->pluck('id')->all();

        $this->assertContains($colId, $ids('Sintnombrex'), 'por nombre de pila, como antes');
        $this->assertContains($colId, $ids($apellido), 'por apellido');
        $this->assertContains($colId, $ids('sintnombrex ' . $apellido), 'por nombre completo');
        $this->assertContains($colId, $ids($login), 'por usuario');
        $this->assertNotContains($colId, $ids('nadie_se_llama_asi_' . Str::random(5)));
        $this->assertSame([], $ids('%'), 'un % escrito no trae a todos');
    }
}
