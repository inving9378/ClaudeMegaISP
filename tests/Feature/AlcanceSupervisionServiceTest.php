<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Supervision\AlcanceSupervisionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** Item #1863 (S0). Fixtures genéricos; correr SOLO por nombre contra megaisp_test. */
class AlcanceSupervisionServiceTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private AlcanceSupervisionService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_11_19_130000_create_supervision_equipos_tables', '2026_11_19_130100_create_rol_supervisor_de_area'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        foreach (AlcanceSupervisionService::ROLES_ALTOS as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::flush();
        $this->svc = app(AlcanceSupervisionService::class);
    }

    private function u(?string $rol = null): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        if ($rol) {
            $u->assignRole($rol);
        }
        return $u;
    }

    public function test_un_solo_supervisor_por_colaborador_y_historial(): void
    {
        [$a, $b, $c] = [$this->u(), $this->u(), $this->u()];
        $this->svc->asignar($c, $a, $a);
        $this->svc->asignar($c, $b, $a); // reasigna, no duplica
        $this->assertSame(1, DB::table('supervision_asignaciones')->where('subalterno_user_id', $c->id)->count());
        $this->assertSame($b->id, $this->svc->supervisorDe($c));
        $h = DB::table('supervision_asignaciones_historial')->where('subalterno_user_id', $c->id)->orderBy('id')->get();
        $this->assertCount(2, $h);
        $this->assertEquals([$a->id, $b->id], [$h[1]->de_supervisor_user_id, $h[1]->a_supervisor_user_id]);
        $this->assertNotNull($h[1]->cambiado_por);
    }

    public function test_sin_auto_supervision(): void
    {
        $a = $this->u();
        $this->expectException(InvalidArgumentException::class);
        $this->svc->asignar($a, $a);
    }

    public function test_sin_ciclos(): void
    {
        [$a, $b, $c] = [$this->u(), $this->u(), $this->u()];
        $this->svc->asignar($b, $a);
        try {
            $this->svc->asignar($a, $b); // A→B→A
            $this->fail('ciclo corto');
        } catch (InvalidArgumentException $e) {
            $this->assertTrue(true);
        }
        $this->svc->asignar($c, $b);
        $this->expectException(InvalidArgumentException::class);
        $this->svc->asignar($a, $c); // A→B→C→A
    }

    public function test_roles_altos_ven_todo_y_sin_supervisor_solo_ellos(): void
    {
        $alto = $this->u('Administrador');
        $sup = $this->u();
        $sin = $this->u();
        $this->assertNull($this->svc->idsVisiblesPara($alto));
        $this->assertTrue($this->svc->puedeActuarSobre($alto, $sin));
        $this->assertSame([], $this->svc->idsVisiblesPara($sup));
        $this->assertFalse($this->svc->puedeActuarSobre($sup, $sin));
        $this->assertNull($this->svc->supervisorDe($sin));
    }

    public function test_puede_actuar_verdadero_y_falso_y_cadena(): void
    {
        [$a, $b, $c, $x] = [$this->u(), $this->u(), $this->u(), $this->u()];
        $this->svc->asignar($b, $a);
        $this->svc->asignar($c, $b);
        $this->assertSame([$b->id], $this->svc->subalternosDe($a));
        $this->assertEqualsCanonicalizing([$b->id, $c->id], $this->svc->subalternosDe($a, true));
        $this->assertTrue($this->svc->puedeActuarSobre($a, $c));
        $this->assertFalse($this->svc->puedeActuarSobre($a, $x));
        $this->assertFalse($this->svc->puedeActuarSobre($c, $a));
    }

    public function test_cache_se_invalida_al_cambiar(): void
    {
        [$a, $b] = [$this->u(), $this->u()];
        $this->assertSame([], $this->svc->subalternosDe($a)); // queda en caché
        $this->svc->asignar($b, $a);
        $this->assertSame([$b->id], $this->svc->subalternosDe($a));
        $this->svc->asignar($b, null);
        $this->assertSame([], $this->svc->subalternosDe($a));
        $this->assertNull($this->svc->supervisorDe($b));
    }

    public function test_migraciones_aditivas_y_rol_creado(): void
    {
        foreach (['supervision_areas', 'supervision_asignaciones', 'supervision_asignaciones_historial', 'supervision_supervisor_areas'] as $t) {
            $this->assertTrue(\Schema::hasTable($t));
        }
        $this->assertSame(6, DB::table('supervision_areas')->count() >= 6 ? 6 : 0);
        $this->assertTrue(Role::where('name', 'Supervisor de área')->exists());
        foreach (glob(base_path('database/migrations/2026_11_19_1301*.php')) + glob(base_path('database/migrations/2026_11_19_1300*.php')) as $f) {
            $src = file_get_contents($f);
            $up = Str::before($src, 'function down');
            $this->assertStringNotContainsString('dropIfExists', $up);
            $this->assertStringNotContainsString('->drop(', $up);
        }
    }
}
