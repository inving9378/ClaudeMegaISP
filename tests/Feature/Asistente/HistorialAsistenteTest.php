<?php

namespace Tests\Feature\Asistente;

use App\Models\Asistente\Conversacion;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** Historial de JARVIS: solo conversaciones propias, solo lectura. Datos inventados por la prueba. */
class HistorialAsistenteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::firstOrCreate(['name' => 'usar-ia-chat', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(bool $permiso = true): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        if ($permiso) {
            $u->givePermissionTo('usar-ia-chat');
        }

        return $u;
    }

    private function conversacion(User $u, string $texto, bool $activa = false): Conversacion
    {
        $c = Conversacion::create(['user_id' => $u->id, 'activa' => $activa, 'ultimo_mensaje_at' => now()]);
        $c->mensajes()->create(['rol' => 'user', 'contenido' => $texto]);
        $c->mensajes()->create(['rol' => 'assistant', 'contenido' => 'respuesta ' . $texto]);

        return $c;
    }

    public function test_un_usuario_no_ve_las_conversaciones_de_otro(): void
    {
        $a = $this->usuario();
        $b = $this->usuario();
        $ca = $this->conversacion($a, 'tema-de-a');
        $cb = $this->conversacion($b, 'tema-de-b');

        $r = $this->actingAs($a)->getJson('/ia/asistente/historial')->assertOk();
        $this->assertSame([$ca->id], collect($r->json('conversaciones'))->pluck('id')->all());
        $this->assertSame('tema-de-a', $r->json('conversaciones.0.titulo'));

        $this->actingAs($a)->getJson("/ia/asistente/historial/{$ca->id}")->assertOk()->assertJsonPath('messages.0.content', 'tema-de-a');
        $this->actingAs($a)->getJson("/ia/asistente/historial/{$cb->id}")->assertNotFound();
    }

    public function test_limite_de_30_y_sin_permiso_es_403(): void
    {
        $a = $this->usuario();
        for ($i = 0; $i < 32; $i++) {
            $this->conversacion($a, "t{$i}");
        }
        $this->actingAs($a)->getJson('/ia/asistente/historial')->assertOk()->assertJsonCount(30, 'conversaciones');

        $sin = $this->usuario(false);
        $this->actingAs($sin)->getJson('/ia/asistente/historial')->assertForbidden();
    }
}
