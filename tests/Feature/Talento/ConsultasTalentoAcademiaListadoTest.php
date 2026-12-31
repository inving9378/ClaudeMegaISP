<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoCourse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #4491: guarda contra un N+1 en el listado de cursos de la Academia (GET /talento/api/courses).
 * Se mide la ruta completa con 1 y con 30 cursos y se exige que el número de consultas no crezca
 * con las filas. Datos sintéticos; correr SOLO por nombre de archivo contra megaisp_test.
 */
class ConsultasTalentoAcademiaListadoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $admin;

    private string $marca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->marca = 'Zc' . Str::random(8);

        $id = DB::table('users')->insertGetId([
            'name' => 'Gestor ' . $this->marca, 'father_last_name' => 'Sintético', 'email' => Str::random(12) . '@example.test',
            'login_user' => 'sint_' . Str::random(10), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->admin = User::find($id);
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        foreach (['talento.academy.view', 'talento.academy.manage'] as $permiso) {
            $this->admin->givePermissionTo(Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function sembrar(int $n, int $desde): void
    {
        for ($i = $desde; $i < $desde + $n; $i++) {
            TalentoCourse::create(['title' => "Curso $i {$this->marca}", 'active' => true, 'department' => 'campo', 'order' => $i]);
        }
    }

    /** @return array{0:int,1:int} cursos devueltos y consultas de la petición */
    private function medir(): array
    {
        $url = '/talento/api/courses?todos=1&department=campo';
        $this->actingAs($this->admin)->getJson($url)->assertOk(); // calienta cachés
        DB::flushQueryLog();
        DB::enableQueryLog();
        $json = $this->actingAs($this->admin)->getJson($url)->assertOk()->json();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();
        $filas = count(array_filter($json, fn ($c) => str_contains($c['title'] ?? '', $this->marca)));
        fwrite(STDERR, "\n[#4491] cursos propios=$filas consultas=$n\n");

        return [$filas, $n];
    }

    public function test_listado_cursos_academia_no_crece_con_las_filas(): void
    {
        $this->sembrar(1, 0);
        [$f1, $n1] = $this->medir();
        $this->sembrar(29, 1);
        [$f30, $n30] = $this->medir();

        $this->assertSame(1, $f1);
        $this->assertSame(30, $f30);
        $this->assertLessThanOrEqual($n1 + 2, $n30, "El listado de cursos crece: $n1 consultas con 1 fila y $n30 con 30.");
    }
}
