<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Support\Actor;
use App\Modules\Core\ModuleManager\Services\ModuleManagerService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * UNI-T N3.3 (#2192): cuándo salen las pestañas «Mis tareas» y «Mis tickets» en la ficha propia.
 * Usuarios sintéticos en una transacción. Correr SOLO por nombre (megaisp_test).
 */
class MiEspacioSeccionesTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['unificacion.interruptores.mi_espacio_listas_n3' => true]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->modulo(true);
    }

    private function modulo(bool $activo): void
    {
        $this->mock(ModuleManagerService::class)->shouldReceive('isActive')->andReturn($activo);
    }

    private function listas(?string $rol = null, string $estado = 'active'): array
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'MiEspacio', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'mi_espacio_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('talento_colaboradores')->insert([
            'user_id' => $id, 'type' => 'interno', 'status' => $estado, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        if ($rol) {
            $user->assignRole(Role::findOrCreate($rol, 'web'));
        }

        return array_values(array_intersect(
            array_column(Actor::for($user)->sections(), 'key'), ['mis_tareas', 'mis_tickets']
        ));
    }

    public function test_con_el_interruptor_apagado_no_sale_ninguna(): void
    {
        config(['unificacion.interruptores.mi_espacio_listas_n3' => false]);

        $this->assertSame([], $this->listas('Mostrador'));
    }

    public function test_sin_ficha_activa_no_sale_ninguna(): void
    {
        $this->assertSame([], $this->listas('Mostrador', 'inactive'));
    }

    public function test_tickets_solo_para_mostrador_y_direccion(): void
    {
        foreach (['Mostrador', 'SUPERVISOR_MOSTRADOR', 'super-administrator'] as $rol) {
            $this->assertSame(['mis_tareas', 'mis_tickets'], $this->listas($rol), $rol);
        }
        foreach ([null, 'TECNICO', 'Vendedor'] as $rol) {
            $this->assertSame(['mis_tareas'], $this->listas($rol), (string) $rol);
        }
    }

    public function test_sin_el_modulo_de_tickets_solo_salen_las_tareas(): void
    {
        $this->modulo(false);

        $this->assertSame(['mis_tareas'], $this->listas('Mostrador'));
    }
}
