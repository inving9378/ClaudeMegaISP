<?php

namespace Tests\Feature\Asistente;

use App\Models\Asistente\Accion;
use App\Models\User;
use App\Services\Asistente\AccionesAsistente;
use App\Services\Asistente\ConocimientoAsistente;
use App\Services\Asistente\Herramientas\Herramienta;
use App\Services\Asistente\RegistroHerramientas;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Confirmar, cancelar y caducar los cambios de JARVIS. La herramienta es falsa (sin IA ni datos
 * reales) y los usuarios los crea la propia prueba.
 */
class AccionesAsistenteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    public static int $aplicaciones = 0;
    public static ?array $resultado = null;

    protected function setUp(): void
    {
        parent::setUp();
        self::$aplicaciones = 0;

        $con = app(ConocimientoAsistente::class);
        $falsa = new HerramientaFalsaAcciones($con);
        $registro = new class ($falsa) extends RegistroHerramientas {
            public function __construct(private Herramienta $h)
            {
            }

            public function obtener(string $nombre): ?Herramienta
            {
                return $nombre === $this->h->nombre() ? $this->h : null;
            }
        };
        $this->app->instance(RegistroHerramientas::class, $registro);
    }

    private function usuario(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::find($id);
    }

    private function conPermisoDeChat(User $u): User
    {
        Permission::firstOrCreate(['name' => 'usar-ia-chat', 'guard_name' => 'web']);
        $u->givePermissionTo('usar-ia-chat');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    private function pendiente(User $u): Accion
    {
        $r = app(AccionesAsistente::class)->preparar($u, new HerramientaFalsaAcciones(app(ConocimientoAsistente::class)), ['x' => 1], null);

        return Accion::findOrFail($r['accion_id']);
    }

    public function test_preparar_deja_pendiente_con_vigencia_de_15_minutos(): void
    {
        $u = $this->usuario();
        $a = $this->pendiente($u);

        $this->assertSame(Accion::PENDIENTE, $a->estado);
        $this->assertTrue($a->vigente());
        $this->assertEqualsWithDelta(15, now()->diffInMinutes($a->expira_at), 1);
        $this->assertSame(0, self::$aplicaciones);
    }

    public function test_una_accion_de_otro_usuario_no_se_confirma(): void
    {
        $dueno = $this->usuario();
        $otro = $this->usuario();
        $a = $this->pendiente($dueno);

        $r = app(AccionesAsistente::class)->confirmar($otro, $a);

        $this->assertArrayHasKey('error', $r);
        $this->assertSame(Accion::PENDIENTE, $a->fresh()->estado);
        $this->assertSame(0, self::$aplicaciones);
    }

    public function test_no_se_confirma_dos_veces(): void
    {
        $u = $this->usuario();
        $a = $this->pendiente($u);
        $svc = app(AccionesAsistente::class);

        $this->assertArrayNotHasKey('error', $svc->confirmar($u, $a));
        $this->assertSame(Accion::EJECUTADA, $a->fresh()->estado);

        $this->assertArrayHasKey('error', $svc->confirmar($u, $a->fresh()));
        $this->assertSame(1, self::$aplicaciones);
    }

    public function test_caduca_tras_el_tiempo_y_no_se_aplica(): void
    {
        $u = $this->usuario();
        $a = $this->pendiente($u);
        $a->update(['expira_at' => now()->subSecond()]);

        $r = app(AccionesAsistente::class)->confirmar($u, $a->fresh());

        $this->assertArrayHasKey('error', $r);
        $this->assertSame(Accion::EXPIRADA, $a->fresh()->estado);
        $this->assertSame(0, self::$aplicaciones);
        $this->assertNull(app(AccionesAsistente::class)->pendienteDe($u));
    }

    public function test_cancelar_la_deja_sin_efecto(): void
    {
        $u = $this->usuario();
        $a = $this->pendiente($u);
        $svc = app(AccionesAsistente::class);

        $this->assertTrue($svc->cancelar($u, $a));
        $this->assertSame(Accion::CANCELADA, $a->fresh()->estado);

        $this->assertArrayHasKey('error', $svc->confirmar($u, $a->fresh()));
        $this->assertSame(0, self::$aplicaciones);
    }

    public function test_confirmar_deja_bitacora_jarvis(): void
    {
        $u = $this->usuario();
        $a = $this->pendiente($u);

        app(AccionesAsistente::class)->confirmar($u, $a);

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'jarvis', 'causer_id' => $u->id, 'causer_type' => User::class,
        ]);
    }

    public function test_ruta_confirmar_aplica_y_la_de_otro_usuario_da_404(): void
    {
        $u = $this->conPermisoDeChat($this->usuario());
        $otro = $this->conPermisoDeChat($this->usuario());
        $a = $this->pendiente($u);

        $this->actingAs($otro)->postJson(route('ia.asistente.confirmar', $a->id))->assertNotFound();
        $this->assertSame(Accion::PENDIENTE, $a->fresh()->estado);

        $this->actingAs($u)->postJson(route('ia.asistente.confirmar', $a->id))->assertOk()->assertJson(['ok' => true]);
        $this->assertSame(Accion::EJECUTADA, $a->fresh()->estado);
        $this->assertSame(1, self::$aplicaciones);

        $this->actingAs($u)->postJson(route('ia.asistente.confirmar', $a->id))->assertOk()->assertJson(['ok' => false]);
        $this->assertSame(1, self::$aplicaciones);
    }

    public function test_ruta_confirmar_devuelve_id_y_enlace_del_resultado(): void
    {
        $u = $this->conPermisoDeChat($this->usuario());
        $a = $this->pendiente($u);
        self::$resultado = ['mensaje' => 'Hecho', 'enlace' => '/ticket/ver/7', 'sujeto' => $u];

        $this->actingAs($u)->postJson(route('ia.asistente.confirmar', $a->id))
            ->assertOk()
            ->assertJsonPath('resultado.id', $u->id)
            ->assertJsonPath('resultado.enlace', '/ticket/ver/7')
            ->assertJsonPath('ok', true);
        self::$resultado = null;
    }

    public function test_ruta_cancelar_deja_sin_efecto(): void
    {
        $u = $this->conPermisoDeChat($this->usuario());
        $a = $this->pendiente($u);

        $this->actingAs($u)->postJson(route('ia.asistente.cancelar', $a->id))->assertOk();
        $this->assertSame(Accion::CANCELADA, $a->fresh()->estado);

        $this->actingAs($u)->postJson(route('ia.asistente.confirmar', $a->id))->assertOk()->assertJson(['ok' => false]);
        $this->assertSame(0, self::$aplicaciones);
    }
}

/** Herramienta de juguete: no toca datos ni llama a la IA; solo cuenta cuántas veces se aplicó. */
class HerramientaFalsaAcciones extends Herramienta
{
    public function nombre(): string
    {
        return 'herramienta_falsa_prueba';
    }

    public function descripcion(): string
    {
        return 'Falsa, solo para pruebas.';
    }

    public function esCambio(): bool
    {
        return true;
    }

    public function preparar(\App\Models\User $user, array $args): array
    {
        return ['resumen' => 'Hacer algo inventado', 'argumentos' => $args];
    }

    public function ejecutar(\App\Models\User $user, array $args): array
    {
        AccionesAsistenteTest::$aplicaciones++;

        return AccionesAsistenteTest::$resultado ?? ['mensaje' => 'Hecho'];
    }
}
