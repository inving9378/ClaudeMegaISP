<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoWorkSite;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** 24-dic-2026: solo los puestos superiores corrigen asistencias y mueven sitios de checada. Datos sintéticos. */
class MostradorNoCorrigeAsistenciasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const PERMISOS = ['talento.attendance.manage', 'talento.work_sites.manage'];

    private function usuario(array $roles, bool $directos = false): User
    {
        $u = User::find(DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]));
        $u->assignRole($roles);

        return $directos ? $u->givePermissionTo(self::PERMISOS) : $u;
    }

    public function test_la_migracion_se_los_quita_solo_a_mostrador(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        foreach ([...self::PERMISOS, 'talento.work_sites.view'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        foreach (['Mostrador', 'SUPERVISOR_MOSTRADOR', 'Administrador'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web'])->givePermissionTo([...self::PERMISOS, 'talento.work_sites.view']);
        }
        $tecnico = Role::firstOrCreate(['name' => 'TECNICO', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $sinPermiso = [$this->usuario(['Mostrador']), $this->usuario(['Mostrador'], true)];
        $conPermiso = [$this->usuario(['Mostrador', 'SUPERVISOR_MOSTRADOR'], true), $this->usuario(['Administrador']), $this->usuario([$tecnico->name], true)];

        $migracion = require base_path('app/Modules/Addons/Talento/migrations/2026_12_24_091000_mostrador_no_corrige_asistencias_ni_sitios.php');
        $migracion->up();
        $migracion->up(); // Repetirla no cambia nada.

        foreach (self::PERMISOS as $p) {
            foreach ($sinPermiso as $i => $u) {
                $this->assertFalse(User::find($u->id)->can($p), "mostrador {$i} {$p}");
            }
            foreach ($conPermiso as $i => $u) {
                $this->assertTrue(User::find($u->id)->can($p), "superior {$i} {$p}");
            }
        }

        $sitio = TalentoWorkSite::create(['name' => 'Sintético', 'type' => 'oficina', 'latitude' => 1, 'longitude' => 1, 'radius_m' => 50, 'active' => true]);
        $this->actingAs(User::find($sinPermiso[0]->id))->putJson("/talento/api/sitios/{$sitio->id}", ['latitude' => 2])->assertForbidden();
        $this->actingAs(User::find($sinPermiso[0]->id))->getJson('/talento/api/sitios')->assertOk();
        $this->actingAs(User::find($conPermiso[1]->id))->putJson("/talento/api/sitios/{$sitio->id}", ['latitude' => 2])->assertOk();
    }
}
