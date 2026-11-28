<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 21-nov-2026 (pedido de Irving): los permisos «App de campo» de un rol suman a lo que da el puesto, y el vendedor
 * da de alta prospectos desde la app con las mismas reglas de «Crear prospecto» del CRM. Datos sintéticos.
 */
class PermisosAppProspectosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['talento.app.ordenes', 'talento.app.mapa', 'talento.app.prospectos', 'crm_add_crm'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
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

    private function rolSintetico(array $permisos): string
    {
        $rol = Role::create(['name' => 'Rol sintético ' . Str::random(6), 'guard_name' => 'web']);
        $rol->givePermissionTo($permisos);

        return $rol->name;
    }

    /** Colonia sintética con su municipio y estado (la base de pruebas no trae el catálogo). */
    private function colonia(): object
    {
        $estado = DB::table('states')->insertGetId(['name' => 'Estado sintético', 'created_at' => now(), 'updated_at' => now()]);
        $municipio = DB::table('municipalities')->insertGetId(['name' => 'Municipio sintético', 'state_id' => $estado, 'created_at' => now(), 'updated_at' => now()]);
        $nombre = 'Colonia sintética ' . Str::random(5);
        $id = DB::table('colonies')->insertGetId(['name' => $nombre, 'municipality_id' => $municipio, 'data' => '54900', 'created_at' => now(), 'updated_at' => now()]);

        return (object) ['id' => $id, 'name' => $nombre, 'data' => '54900'];
    }

    public function test_el_permiso_del_rol_suma_y_el_puesto_sigue_igual(): void
    {
        Sanctum::actingAs($this->persona([$this->rolSintetico([])]));
        $this->getJson('/talento/api/me')->assertOk()
            ->assertJsonPath('app.ordenes', false)->assertJsonPath('app.mapa', false)->assertJsonPath('app.prospectos', false);

        Sanctum::actingAs($this->persona([$this->rolSintetico(['talento.app.ordenes', 'talento.app.mapa'])]));
        $me = $this->getJson('/talento/api/me')->assertOk();
        $this->assertSame([true, true, true], [$me->json('app.ordenes'), $me->json('app.mapa'), $me->json('ve_mapa')]);
        $this->getJson('/talento/api/mapa/ordenes')->assertOk();

        Sanctum::actingAs($this->persona(['TECNICO_PLANTA'], 'Planta externa'));
        $this->getJson('/talento/api/me')->assertJsonPath('app.ordenes', true)->assertJsonPath('app.mapa', true);
    }

    public function test_prospectar_pide_el_permiso_de_la_app_y_el_del_crm(): void
    {
        Sanctum::actingAs($this->persona([$this->rolSintetico(['talento.app.prospectos'])]));
        $this->getJson('/talento/api/me')->assertJsonPath('app.prospectos', false);
        $this->getJson('/talento/api/mis-prospectos')->assertForbidden();

        Sanctum::actingAs($this->persona([$this->rolSintetico(['talento.app.prospectos', 'crm_add_crm'])]));
        $this->getJson('/talento/api/me')->assertJsonPath('app.prospectos', true);
        $this->getJson('/talento/api/mis-prospectos')->assertOk()->assertJsonPath('prospectos', []);

        // Mostrador que además es Vendedor: su puesto es Mostrador, pero prospecta por su rol de Vendedor.
        Role::findOrCreate('Vendedor', 'web')->givePermissionTo('crm_add_crm');
        Sanctum::actingAs($this->persona(['Mostrador', 'Vendedor']));
        $this->getJson('/talento/api/me')->assertJsonPath('app.prospectos', true)->assertJsonPath('app.ordenes', false);
    }

    public function test_el_vendedor_da_de_alta_un_prospecto_y_lo_ve_en_su_lista(): void
    {
        $vendedor = $this->persona([$this->rolSintetico(['talento.app.prospectos', 'crm_add_crm'])]);
        Sanctum::actingAs($vendedor);
        $col = $this->colonia();
        $colonias = $this->getJson('/talento/api/mis-prospectos/colonias?q=' . urlencode($col->name))->assertOk()->json('colonias');
        $this->assertContains($col->id, collect($colonias)->pluck('colonia_id'));

        $paterno = 'Prueba' . Str::random(5);
        $datos = ['nombre' => 'Sintético', 'apellido_paterno' => $paterno, 'apellido_materno' => 'Demo',
            'telefono' => '5500000000', 'colonia_id' => $col->id, 'calle' => 'Calle sintética', 'numero_exterior' => '1'];

        $this->postJson('/talento/api/mis-prospectos', ['nombre' => 'Sintético'])->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'apellido paterno'));

        $id = $this->postJson('/talento/api/mis-prospectos', $datos)->assertCreated()->json('id');
        $this->assertSame($vendedor->id, (int) DB::table('crm_lead_information')->where('crm_id', $id)->value('owner_id'));
        $this->assertSame('Nuevo', DB::table('crm_lead_information')->where('crm_id', $id)->value('crm_status'));

        $lista = collect($this->getJson('/talento/api/mis-prospectos')->assertOk()->json('prospectos'));
        $this->assertSame("Sintético {$paterno} Demo", $lista->firstWhere('id', $id)['nombre']);
        $this->assertCount(1, $this->getJson('/talento/api/mis-prospectos?q=' . $paterno)->json('prospectos'));

        // Mismo nombre: la pantalla del CRM lo rechaza y dice quién es; con aunque_exista se registra.
        $repetido = $this->postJson('/talento/api/mis-prospectos', $datos)->assertStatus(422);
        $this->assertNotEmpty($repetido->json('ya_existe'));
        $this->assertStringNotContainsString('](', $repetido->json('message'), 'Sin enlaces con formato de JARVIS.');
        $this->postJson('/talento/api/mis-prospectos', $datos + ['aunque_exista' => true])->assertCreated();
    }
}
