<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 24-nov-2026 (plática Irving–David): en la app cada persona ve solo las secciones de Talento que le tocan. /me las
 * manda en `secciones`. Datos sintéticos.
 */
class SeccionesAppTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const BASE = [
        'informacion', 'progreso', 'asistencia', 'compensacion', 'liquidaciones', 'penalizaciones',
        'credenciales', 'documentos', 'dispositivos',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        // Sin cursos activos, la Academia no le sale a nadie (cada prueba los crea si los necesita).
        DB::table('talento_courses')->update(['active' => false]);
    }

    private function persona(array $roles, string $departamento = 'Mostrador'): User
    {
        $u = User::find(DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]));
        foreach ($roles as $rol) {
            $u->assignRole(Role::findOrCreate($rol, 'web'));
        }
        TalentoColaborador::query()->forceCreate(['user_id' => $u->id, 'type' => 'interno', 'status' => 'active', 'department' => $departamento]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    private function secciones(User $u): array
    {
        Sanctum::actingAs($u);

        return $this->getJson('/talento/api/me')->assertOk()->json('secciones');
    }

    public function test_quien_no_trabaja_ordenes_ve_solo_las_de_todo_el_personal(): void
    {
        $secciones = $this->secciones($this->persona(['Rol sintético ' . Str::random(6)]));

        $this->assertEqualsCanonicalizing(self::BASE, $secciones);
    }

    public function test_el_tecnico_ve_ademas_las_de_campo_y_su_custodia(): void
    {
        $secciones = $this->secciones($this->persona(['TECNICO_PLANTA'], 'Planta externa'));

        foreach ([...self::BASE, 'cajas', 'rutas', 'calidad', 'proyectos', 'custodia'] as $clave) {
            $this->assertContains($clave, $secciones);
        }
        $this->assertNotContains('roles_multiples', $secciones);
        $this->assertNotContains('academia', $secciones);
    }

    public function test_custodia_academia_y_roles_multiples_salen_cuando_la_persona_tiene_algo_ahi(): void
    {
        $u = $this->persona(['Rol sintético ' . Str::random(6)]);

        $tipo = DB::table('inventory_item_types')->insertGetId([
            'name' => 'TIPO SINTÉTICO ' . Str::random(4), 'type' => 'material', 'categoria' => 'material',
            'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $articulo = DB::table('inventory_items')->insertGetId([
            'name' => 'ARTÍCULO SINTÉTICO', 'created_by' => $u->id, 'inventory_item_type_id' => $tipo,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('inventory_item_stocks')->insert([
            'inventory_item_id' => $articulo, 'modelable_type' => User::class, 'modelable_id' => $u->id,
            'current_stock' => 2, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('talento_courses')->insert(['title' => 'Curso sintético', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('sellers')->insert(['user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);

        $secciones = $this->secciones($u);

        foreach (['custodia', 'academia', 'roles_multiples'] as $clave) {
            $this->assertContains($clave, $secciones);
        }
        foreach (['cajas', 'rutas', 'calidad', 'proyectos'] as $clave) {
            $this->assertNotContains($clave, $secciones);
        }
    }

    public function test_con_la_custodia_en_cero_no_le_sale(): void
    {
        $u = $this->persona(['Rol sintético ' . Str::random(6)]);
        $tipo = DB::table('inventory_item_types')->insertGetId([
            'name' => 'TIPO SINTÉTICO ' . Str::random(4), 'type' => 'material', 'categoria' => 'material',
            'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $articulo = DB::table('inventory_items')->insertGetId([
            'name' => 'ARTÍCULO SINTÉTICO', 'created_by' => $u->id, 'inventory_item_type_id' => $tipo,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('inventory_item_stocks')->insert([
            'inventory_item_id' => $articulo, 'modelable_type' => User::class, 'modelable_id' => $u->id,
            'current_stock' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertNotContains('custodia', $this->secciones($u));
    }
}
