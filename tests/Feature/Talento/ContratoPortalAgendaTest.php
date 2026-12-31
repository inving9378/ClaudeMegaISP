<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Contrato del JSON de agenda y órdenes del portal técnico (#3549): forma (claves y tipos) de
 * GET /talento/portal/ots/hoy y GET /talento/portal/ot/{origen}/{id}, y que solo trae las órdenes
 * del técnico en sesión. No cubre dinero ni liquidación. Datos inventados en una transacción.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class ContratoPortalAgendaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $yo;

    private User $otro;

    private int $tipo;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->yo = $this->tecnico();
        $this->otro = $this->tecnico();
        $this->tipo = DB::table('talento_work_order_types')->insertGetId([
            'name' => 'Orden sintética ' . Str::random(6), 'category' => 'campo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function tecnico(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'ContratoAgenda', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'contrato_ag_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('talento_colaboradores')->insert([
            'user_id' => $id, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        $user->givePermissionTo(Permission::findOrCreate('portal.colaborador', 'web'));

        return $user;
    }

    private function orden(User $de): int
    {
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Orden ' . Str::random(6), 'status' => 'ToDo', 'priority' => 'Media', 'tipo' => 'campo',
            'talento_type_id' => $this->tipo, 'start_date' => now()->toDateString(), 'start_time' => now()->format('Y-m-d') . ' 09:00:00',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $de->id]);

        return $id;
    }

    public function test_ots_hoy_tiene_la_forma_del_contrato(): void
    {
        $id = $this->orden($this->yo);

        $json = $this->actingAs($this->yo)->getJson('/talento/portal/ots/hoy')->assertOk()->json();

        $this->assertIsArray($json['data']);
        $fila = collect($json['data'])->firstWhere('id', $id);
        $this->assertNotNull($fila, 'La orden propia de hoy debe venir en la agenda.');
        foreach (['id', 'folio', 'origen', 'tipo', 'status', 'cliente', 'direccion', 'telefono', 'es_prospecto'] as $clave) {
            $this->assertArrayHasKey($clave, $fila, "Falta la clave {$clave}");
        }
        $this->assertIsInt($fila['id']);
        $this->assertSame('task', $fila['origen']);
        $this->assertIsString($fila['tipo']);
        $this->assertIsString($fila['status']);
        $this->assertIsBool($fila['es_prospecto']);
    }

    public function test_ots_hoy_solo_trae_las_propias(): void
    {
        $mia = $this->orden($this->yo);
        $ajena = $this->orden($this->otro);

        $ids = collect($this->actingAs($this->yo)->getJson('/talento/portal/ots/hoy')->assertOk()->json('data'))->pluck('id');

        $this->assertTrue($ids->contains($mia));
        $this->assertFalse($ids->contains($ajena));
    }

    public function test_detalle_de_orden_propia_tiene_la_forma_del_contrato(): void
    {
        $id = $this->orden($this->yo);

        $json = $this->actingAs($this->yo)->getJson("/talento/portal/ot/task/{$id}")->assertOk()->json();

        foreach (['ot', 'evidencias', 'checklist', 'firmas', 'handoff'] as $clave) {
            $this->assertArrayHasKey($clave, $json, "Falta la clave {$clave}");
        }
        foreach (['id', 'folio', 'origen', 'tipo', 'status', 'cliente', 'direccion', 'telefono', 'es_prospecto'] as $clave) {
            $this->assertArrayHasKey($clave, $json['ot'], "Falta ot.{$clave}");
        }
        $this->assertSame($id, $json['ot']['id']);
        $this->assertSame('task', $json['ot']['origen']);
        $this->assertIsArray($json['evidencias']);
        $this->assertIsArray($json['checklist']);
        $this->assertIsBool($json['handoff']);
        $this->assertArrayHasKey('technician', $json['firmas']);
        $this->assertArrayHasKey('client', $json['firmas']);
        $this->assertIsBool($json['firmas']['technician']);
        $this->assertIsBool($json['firmas']['client']);
    }

    public function test_detalle_de_orden_ajena_es_404(): void
    {
        $ajena = $this->orden($this->otro);

        $this->actingAs($this->yo)->getJson("/talento/portal/ot/task/{$ajena}")
            ->assertStatus(404)
            ->assertJsonStructure(['message']);
    }

    public function test_sin_ficha_de_colaborador_responde_403_con_mensaje(): void
    {
        DB::table('talento_colaboradores')->where('user_id', $this->yo->id)->delete();

        $this->actingAs($this->yo)->getJson('/talento/portal/ots/hoy')
            ->assertStatus(403)
            ->assertJsonStructure(['message']);
    }
}
