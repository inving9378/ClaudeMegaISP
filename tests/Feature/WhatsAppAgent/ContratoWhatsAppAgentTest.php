<?php

namespace Tests\Feature\WhatsAppAgent;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Contrato (#3539): las pantallas GET de WhatsApp (vistas y listados locales) responden 200 con datos
 * sembrados en la base y NO hacen ninguna petición HTTP externa (gateway Evolution/Meta).
 * Quedan fuera, a propósito, las GET que SÍ hablan con el gateway por diseño: /api/evolution/salud,
 * /api/instances/{id}/qr y /api/instances/{id}/status.
 * Datos sintéticos. Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class ContratoWhatsAppAgentTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function administrador(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        foreach (['whatsapp_view_conversations', 'whatsapp_manage_instances', 'whatsapp_manage_functions'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $u->givePermissionTo($p);
        }
        Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']);
        $u->assignRole('super-administrator');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    /** Línea y conversación inventadas (sin cliente real). Devuelve [instancia, conversación]. */
    private function sembrar(): array
    {
        $instancia = DB::table('whatsapp_instances')->insertGetId([
            'name' => 'Línea de prueba', 'slug' => 'prueba-' . Str::random(6), 'provider' => 'evolution',
            'instance_id' => 'prueba_' . Str::random(6), 'api_url' => 'http://gateway.invalid', 'api_key' => 'k', 'webhook_secret' => 'sintetico',
            'default_instance' => false, 'active' => true, 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $conversacion = DB::table('whatsapp_conversations')->insertGetId([
            'instance_id' => $instancia, 'contact_number' => '5550000001', 'contact_name' => 'Contacto de prueba',
            'status' => 'open', 'unread_count' => 0, 'last_message_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$instancia, $conversacion];
    }

    public static function pantallas(): array
    {
        return [
            'conversaciones' => ['/whatsapp'],
            'lineas' => ['/whatsapp/instances'],
            'funciones' => ['/whatsapp/funciones'],
            'api_conversaciones' => ['/whatsapp/api/conversations'],
            'api_tecnicos' => ['/whatsapp/api/technicians'],
            'api_instancias' => ['/whatsapp/api/instances'],
            'api_catalogo_funciones_linea' => ['/whatsapp/api/instances/functions-catalog'],
            'api_funciones' => ['/whatsapp/api/functions'],
        ];
    }

    /** @dataProvider pantallas */
    public function test_la_pantalla_responde_200_sin_llamar_al_gateway(string $ruta): void
    {
        Http::fake(fn ($request) => throw new \RuntimeException('Petición HTTP externa no permitida: ' . $request->url()));
        $this->sembrar();

        $r = $this->actingAs($this->administrador())->get($ruta);
        if ($r->getStatusCode() === 500 && ! file_exists(public_path('js/app.js'))) {
            $this->markTestSkipped('Entorno: falta public/js/app.js (build de frontend) y el layout no puede renderizar.');
        }

        $this->assertSame(200, $r->getStatusCode(), "$ruta devolvió {$r->getStatusCode()}");
        Http::assertNothingSent();
    }

    public function test_los_mensajes_de_una_conversacion_sembrada_no_llaman_al_gateway(): void
    {
        Http::fake(fn ($request) => throw new \RuntimeException('Petición HTTP externa no permitida: ' . $request->url()));
        [, $conversacion] = $this->sembrar();

        $r = $this->actingAs($this->administrador())->get("/whatsapp/api/conversations/{$conversacion}/messages");

        $this->assertSame(200, $r->getStatusCode(), "mensajes devolvió {$r->getStatusCode()}");
        Http::assertNothingSent();
    }

    public function test_el_listado_de_conversaciones_trae_la_sembrada(): void
    {
        Http::fake(fn ($request) => throw new \RuntimeException('Petición HTTP externa no permitida: ' . $request->url()));
        $this->sembrar();

        $r = $this->actingAs($this->administrador())->get('/whatsapp/api/conversations');

        $this->assertSame(200, $r->getStatusCode());
        $this->assertStringContainsString('Contacto de prueba', $r->getContent());
        Http::assertNothingSent();
    }
}
