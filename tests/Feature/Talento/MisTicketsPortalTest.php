<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Core\ModuleManager\Services\ModuleManagerService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * UNI-T N3.2 (#2191): «Mis tickets» del portal. Solo los asignados al usuario de la sesión o creados por
 * él, filtros por estado y fecha, enlace solo si puede abrir el ticket e interruptor apagado = 404.
 * Usuarios sintéticos en una transacción. Correr SOLO por nombre (megaisp_test).
 */
class MisTicketsPortalTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const URL = '/talento/portal/mis-tickets';

    protected function setUp(): void
    {
        parent::setUp();
        config(['unificacion.interruptores.mi_espacio_listas_n3' => true]);
        $this->travelTo('2026-11-25 12:00:00');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(array $permisos = [], bool $conFicha = true, ?string $rol = null): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'MisTickets', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'mis_tickets_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        foreach (array_merge(['portal.colaborador'], $permisos) as $permiso) {
            $user->givePermissionTo(Permission::findOrCreate($permiso, 'web'));
        }
        if ($rol) {
            $user->assignRole(Role::findOrCreate($rol, 'web'));
        }
        if ($conFicha) {
            DB::table('talento_colaboradores')->insert([
                'user_id' => $id, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $user;
    }

    private function ticket(array $datos, string $creado = '2026-11-20 09:15:00'): int
    {
        return DB::table('tickets')->insertGetId($datos + [
            'topic' => 'Ticket de prueba', 'estado' => 'Nuevo', 'created_at' => $creado, 'updated_at' => $creado,
        ]);
    }

    private function ids(User $u, array $query = []): array
    {
        $r = $this->actingAs($u)->getJson(self::URL . '?' . http_build_query($query))->assertOk();

        return collect($r->json('data'))->pluck('id')->all();
    }

    public function test_salen_los_asignados_y_los_creados_por_el_usuario_aunque_pueda_ver_todos(): void
    {
        $otro = $this->usuario();
        $ajeno = $this->ticket(['assigned_to' => $otro->id, 'reporter_id' => $otro->id]);

        foreach ([$this->usuario(), $this->usuario(['ticket_view_dashboard', 'ticket_view_open']), $this->usuario([], true, 'super-administrator')] as $yo) {
            $asignado = $this->ticket(['assigned_to' => $yo->id, 'reporter_id' => $otro->id], '2026-11-21 10:00:00');
            $creado = $this->ticket(['reporter_id' => $yo->id, 'reporter_type' => 'Mostrador']);

            $this->assertSame([$asignado, $creado], $this->ids($yo));
        }
        $this->assertContains($ajeno, $this->ids($otro));
    }

    public function test_el_numero_de_cliente_o_del_portal_de_clientes_no_vuelve_propio_un_ticket(): void
    {
        $yo = $this->usuario();
        $this->ticket(['customer_lead' => $yo->id]);
        $this->ticket(['reporter_id' => $yo->id, 'reporter_type' => 'portal_client']);
        $sinTipo = $this->ticket(['reporter_id' => $yo->id, 'reporter_type' => null]);

        $this->assertSame([$sinTipo], $this->ids($yo));
    }

    public function test_ignora_el_usuario_o_colaborador_que_venga_en_la_peticion(): void
    {
        $yo = $this->usuario();
        $otro = $this->usuario();
        $propio = $this->ticket(['assigned_to' => $yo->id]);
        $this->ticket(['assigned_to' => $otro->id]);
        $fichaAjena = DB::table('talento_colaboradores')->where('user_id', $otro->id)->value('id');

        $this->assertSame([$propio], $this->ids($yo, [
            'user_id' => $otro->id, 'colaborador_id' => $fichaAjena, 'assigned_to' => $otro->id,
        ]));
    }

    public function test_sin_sesion_sin_permiso_o_sin_ficha_no_devuelve_nada(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();

        $sinFicha = $this->usuario([], false);
        $this->ticket(['assigned_to' => $sinFicha->id]);
        $this->actingAs($sinFicha)->getJson(self::URL)->assertForbidden()->assertJsonMissingPath('data');

        $sinPortal = $this->usuario();
        $sinPortal->revokePermissionTo('portal.colaborador');
        $this->actingAs($sinPortal)->getJson(self::URL)->assertForbidden()->assertJsonMissingPath('data');
    }

    public function test_deja_fuera_los_reciclados_y_devuelve_la_fecha_de_la_columna(): void
    {
        $yo = $this->usuario();
        $visible = $this->ticket(['assigned_to' => $yo->id, 'priority' => 2, 'type' => 'Incidente']);
        $this->ticket(['assigned_to' => $yo->id, 'estado' => 'Reciclado']);

        $data = $this->actingAs($yo)->getJson(self::URL)->assertOk()->json('data');

        $this->assertSame([[
            'id' => $visible, 'titulo' => 'Ticket de prueba', 'estado' => 'Nuevo', 'prioridad' => 2, 'tipo' => 'Incidente',
            'fecha' => '2026-11-20', 'hora' => '09:15', 'asignado' => true, 'url' => null,
        ]], $data);
        $this->actingAs($yo)->getJson(self::URL . '?estado=Reciclado')->assertStatus(422);
    }

    public function test_filtra_por_estado_y_por_fecha(): void
    {
        $yo = $this->usuario();
        $viejo = $this->ticket(['assigned_to' => $yo->id], '2026-09-01 08:00:00');
        $nuevo = $this->ticket(['assigned_to' => $yo->id], '2026-11-10 23:50:00');
        $cerrado = $this->ticket(['assigned_to' => $yo->id, 'estado' => 'Cerrado'], '2026-11-15 00:10:00');

        // Sin fechas: últimos 30 días, y la respuesta dice desde cuándo.
        $this->assertSame([$cerrado, $nuevo], $this->ids($yo));
        $this->actingAs($yo)->getJson(self::URL)->assertJsonPath('desde', '2026-10-26')->assertJsonPath('hasta', null);

        $this->assertSame([$cerrado], $this->ids($yo, ['estado' => 'Cerrado']));
        $this->assertSame([$cerrado, $nuevo, $viejo], $this->ids($yo, ['desde' => '2026-09-01']));
        $this->assertSame([$nuevo, $viejo], $this->ids($yo, ['hasta' => '2026-11-10']));
        $this->assertSame([$nuevo], $this->ids($yo, ['desde' => '2026-11-10', 'hasta' => '2026-11-14']));

        $this->actingAs($yo)->getJson(self::URL . '?estado=otro')->assertStatus(422);
        $this->actingAs($yo)->getJson(self::URL . '?desde=20/11/2026')->assertStatus(422);
        $this->actingAs($yo)->getJson(self::URL . '?desde=2026-11-20&hasta=2026-11-01')->assertStatus(422);
    }

    public function test_pagina_el_listado(): void
    {
        $yo = $this->usuario();
        $viejo = $this->ticket(['assigned_to' => $yo->id], '2026-11-01 08:00:00');
        $this->ticket(['assigned_to' => $yo->id], '2026-11-02 08:00:00');
        $this->ticket(['assigned_to' => $yo->id], '2026-11-03 08:00:00');

        $r = $this->actingAs($yo)->getJson(self::URL . '?per_page=2&page=2')->assertOk();

        $r->assertJsonPath('total', 3)->assertJsonPath('last_page', 2)->assertJsonPath('current_page', 2);
        $this->assertSame([$viejo], array_column($r->json('data'), 'id'));
    }

    public function test_el_enlace_solo_sale_si_puede_abrir_el_ticket(): void
    {
        foreach ([[[], null, false], [['ticket_view_open'], null, false], [['ticket_view_dashboard'], null, true], [[], 'super-administrator', true]] as [$permisos, $rol, $abre]) {
            $yo = $this->usuario($permisos, true, $rol);
            $id = $this->ticket(['assigned_to' => $yo->id]);

            $this->actingAs($yo)->getJson(self::URL)->assertOk()
                ->assertJsonPath('data.0.url', $abre ? "/tickets/ver/{$id}" : null);
        }
    }

    public function test_con_el_interruptor_apagado_o_sin_el_modulo_de_tickets_responde_404(): void
    {
        $yo = $this->usuario();

        $this->mock(ModuleManagerService::class)->shouldReceive('isActive')->andReturn(false);
        $this->actingAs($yo)->getJson(self::URL)->assertNotFound();

        $this->forgetMock(ModuleManagerService::class);
        config(['unificacion.interruptores.mi_espacio_listas_n3' => false]);
        $this->actingAs($yo)->getJson(self::URL)->assertNotFound();
    }
}
