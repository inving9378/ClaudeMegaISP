<?php

namespace Tests\Feature\Asistente;

use App\Models\User;
use App\Services\Asistente\PermisosAsistente;
use App\Services\Asistente\RegistroHerramientas;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use ReflectionProperty;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Quién ve qué en JARVIS: el mapa ACTUAL de permisos (sin cambiar a quién se le da qué).
 * Usuarios inventados dentro de una transacción que se deshace.
 */
class PermisosAsistenteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const DATOS = ['explorar_datos', 'consultar_datos', 'exportar_excel'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['usar-ia-chat', 'ia-chat-consultar-todo', 'client_view_client'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        // La memoria por usuario de PermisosAsistente no debe filtrarse entre pruebas.
        $cache = new ReflectionProperty(PermisosAsistente::class, 'porUsuario');
        $cache->setAccessible(true);
        $cache->setValue(null, []);
    }

    private function usuario(array $permisos = []): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        if ($permisos) {
            $u->givePermissionTo($permisos);
        }

        return $u;
    }

    private function herramientasDe(User $u): array
    {
        return array_keys(app(RegistroHerramientas::class)->disponiblesPara($u));
    }

    public function test_sin_usar_ia_chat_no_entra_al_chat_ni_a_sus_endpoints(): void
    {
        $u = $this->usuario();
        $this->assertFalse($u->can('usar-ia-chat'));

        foreach (['ia.chat', 'ia.suggestions', 'ia.asistente.conversacion', 'ia.asistente.nueva'] as $nombre) {
            $this->assertContains('can:usar-ia-chat', Route::getRoutes()->getByName($nombre)->gatherMiddleware(), $nombre);
        }
        $this->actingAs($u)->postJson('/ia/chat', ['message' => 'hola'])->assertForbidden();
        $this->actingAs($u)->getJson('/ia/suggestions')->assertForbidden();
    }

    public function test_sin_permisos_de_pantalla_no_tiene_herramientas_protegidas(): void
    {
        $tools = $this->herramientasDe($this->usuario(['usar-ia-chat']));

        foreach (self::DATOS as $t) {
            $this->assertNotContains($t, $tools);
        }
        foreach (['buscar_cliente', 'listar_clientes', 'ficha_cliente'] as $t) {
            $this->assertNotContains($t, $tools);
        }
    }

    public function test_sin_ia_chat_consultar_todo_no_tiene_las_de_datos_aunque_vea_clientes(): void
    {
        $tools = $this->herramientasDe($this->usuario(['usar-ia-chat', 'client_view_client']));

        foreach (self::DATOS as $t) {
            $this->assertNotContains($t, $tools);
        }
    }

    public function test_con_ia_chat_consultar_todo_tiene_las_tres_de_datos(): void
    {
        $tools = $this->herramientasDe($this->usuario(['usar-ia-chat', 'ia-chat-consultar-todo']));

        foreach (self::DATOS as $t) {
            $this->assertContains($t, $tools);
        }
        $this->assertNotContains('listar_clientes', $tools);
    }

    public function test_con_el_permiso_de_la_pantalla_tiene_la_herramienta_equivalente(): void
    {
        $tools = $this->herramientasDe($this->usuario(['usar-ia-chat', 'client_view_client']));

        $this->assertContains('listar_clientes', $tools);
    }

    public function test_cada_herramienta_de_datos_pide_ia_chat_consultar_todo(): void
    {
        $todas = app(RegistroHerramientas::class)->todas();
        foreach (self::DATOS as $t) {
            $this->assertSame('ia-chat-consultar-todo', $todas[$t]->permiso(), $t);
        }
    }
}
