<?php

namespace Tests\Feature;

use App\Http\Middleware\SoloLectura;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Cuenta de solo consulta (rol «Solo lectura», 16-nov-2026): ve las pantallas (también las tablas que leen
 * con POST) y no puede guardar, editar, borrar ni ejecutar acciones. Las demás cuentas no cambian.
 * Datos sintéticos; correr SOLO por nombre (megaisp_test, transacción que se deshace).
 */
class SoloLecturaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $consultaId;

    private int $normalId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        Role::firstOrCreate(['name' => SoloLectura::ROL, 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'DESARROLLADOR', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->consultaId = $this->usuario();
        User::find($this->consultaId)->assignRole(SoloLectura::ROL);
        $this->normalId = $this->usuario();

        $c = SoloLecturaPruebaController::class;
        Route::middleware(['web', 'auth'])->prefix('_solo_lectura')->group(function () use ($c) {
            Route::get('/clientes', [$c, 'index']);
            Route::post('/clientes/table', [$c, 'table']);
            Route::post('/clientes/get-saldo/{id}', [$c, 'getSaldo']);
            Route::post('/clientes/store', [$c, 'store']);
            Route::post('/clientes/list-update/{id}', [$c, 'listUpdate']);
            Route::put('/clientes/{id}', [$c, 'update']);
            Route::delete('/clientes/{id}', [$c, 'destroy']);
            Route::get('/suspender', [$c, 'suspendProcess']);
            Route::get('/item/{id}/set/{estado}', [$c, 'setItemPath']);
            Route::get('/crear', [$c, 'create']);
            Route::post('/cerrado', fn () => 'ok');
        });
        Route::middleware(['auth:sanctum'])->post('/_solo_lectura/api/completar', [$c, 'store']);
    }

    private function usuario(): int
    {
        return DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_ve_pantallas_y_tablas_que_leen_con_post(): void
    {
        $this->actingAs(User::find($this->consultaId));
        $this->get('/_solo_lectura/clientes')->assertOk()->assertSee('index');
        $this->get('/_solo_lectura/crear')->assertOk(); // el formulario se ve; guardarlo no
        $this->postJson('/_solo_lectura/clientes/table')->assertOk();
        $this->postJson('/_solo_lectura/clientes/get-saldo/5')->assertOk();
    }

    public function test_no_guarda_edita_borra_ni_ejecuta(): void
    {
        $this->actingAs(User::find($this->consultaId));
        $this->postJson('/_solo_lectura/clientes/store')->assertForbidden()->assertJsonPath('solo_lectura', true);
        $this->postJson('/_solo_lectura/clientes/list-update/5')->assertForbidden();
        $this->putJson('/_solo_lectura/clientes/5')->assertForbidden();
        $this->deleteJson('/_solo_lectura/clientes/5')->assertForbidden();
        $this->postJson('/_solo_lectura/cerrado')->assertForbidden();
        $this->get('/_solo_lectura/suspender')->assertForbidden();
        $this->get('/_solo_lectura/item/1/set/listo')->assertForbidden();

        // Un formulario normal regresa a la pantalla con el aviso.
        $this->from('/_solo_lectura/clientes')->post('/_solo_lectura/clientes/store')
            ->assertRedirect('/_solo_lectura/clientes')->assertSessionHas('error', SoloLectura::MENSAJE);
    }

    public function test_desde_la_app_con_token_tampoco(): void
    {
        Sanctum::actingAs(User::find($this->consultaId));
        $this->withHeader('Authorization', 'Bearer x')->postJson('/_solo_lectura/api/completar')->assertForbidden();
    }

    public function test_las_demas_cuentas_siguen_igual(): void
    {
        $this->actingAs(User::find($this->normalId));
        $this->postJson('/_solo_lectura/clientes/store')->assertOk();
        $this->deleteJson('/_solo_lectura/clientes/5')->assertOk();
        $this->get('/_solo_lectura/suspender')->assertOk();
    }

    public function test_entra_al_panel_con_su_usuario(): void
    {
        DB::table('users')->where('id', $this->consultaId)->update(['password' => \App\Services\Security\PasswordService::make('clave-de-prueba')]);
        $login = DB::table('users')->where('id', $this->consultaId)->value('login_user');

        $this->post('/login', ['email' => $login, 'password' => 'clave-de-prueba'])->assertRedirect();
        $this->assertAuthenticatedAs(User::find($this->consultaId));
    }

    public function test_no_abre_devtools_ni_la_terminal(): void
    {
        // Apagada (16-nov-2026) mientras `!` dentro de Claude no esté encerrado: solo la web de consulta.
        $this->actingAs(User::find($this->consultaId));
        $this->get('/devtools/terminal-auth')->assertForbidden();
        $this->get('/devtools')->assertForbidden();
    }
}

class SoloLecturaPruebaController
{
    public function index() { return 'index'; }

    public function table() { return response()->json(['data' => []]); }

    public function getSaldo($id) { return response()->json(['saldo' => 0]); }

    public function store() { return response()->json(['ok' => true]); }

    public function listUpdate($id) { return response()->json(['ok' => true]); }

    public function update($id) { return response()->json(['ok' => true]); }

    public function destroy($id) { return response()->json(['ok' => true]); }

    public function suspendProcess() { return 'hecho'; }

    public function setItemPath($id, $estado) { return 'hecho'; }

    public function create() { return 'formulario'; }
}
