<?php

namespace Tests\Feature\Modules\Talento;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Garantía del trabajo del técnico (18-nov-2026, plática Irving–David): la garantía de un cliente al que
 * alguien le hizo la instalación o una garantía en los últimos 6 meses se le asigna a esa persona, sin
 * puntos ni bono; solo va otra si esa ya no trabaja aquí. Datos 100 % sintéticos (clientes de relleno).
 * Correr SOLO por nombre: megaisp_test dentro de una transacción que se deshace.
 */
class GarantiaResponsableTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const PERMISOS = ['talento.work_orders.view', 'talento.work_orders.manage', 'talento.ordenes.editar'];

    private TalentoWorkOrderType $instalacion;

    private TalentoWorkOrderType $garantia;

    private User $gestor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        Notification::fake();
        foreach (self::PERMISOS as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->instalacion = TalentoWorkOrderType::create([
            'name' => 'PRUEBA-GAR Instalación', 'category' => 'campo', 'points' => 9, 'is_billable' => true,
            'requires_validation' => true, 'inicia_garantia' => true, 'active' => true,
        ]);
        $this->garantia = TalentoWorkOrderType::create([
            'name' => 'PRUEBA-GAR Soporte (garantía)', 'category' => 'campo', 'points' => 3, 'is_billable' => true,
            'requires_validation' => true, 'active' => true,
        ]);
        $this->gestor = $this->usuario(self::PERMISOS);
    }

    private function usuario(array $permisos = []): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::find($id);
        $permisos && $user->givePermissionTo($permisos);

        return $user;
    }

    private function tecnico(): TalentoColaborador
    {
        return TalentoColaborador::create(['user_id' => $this->usuario()->id, 'type' => 'interno', 'status' => 'active']);
    }

    /** Un cliente de relleno con su ficha: [clients.id, client_main_information.id]. */
    private function cliente(): array
    {
        $clientId = $this->filaMinima('clients');
        $cmi = $this->filaMinima('client_main_information', ['client_id' => $clientId]);

        return [$clientId, $cmi];
    }

    /** Una orden ya hecha y validada hace $dias días. */
    private function hecha(TalentoColaborador $col, TalentoWorkOrderType $tipo, int $cmi, int $dias): Task
    {
        $t = Task::create([
            'title' => '[PRUEBA-GAR] hecha', 'tipo' => 'campo', 'talento_type_id' => $tipo->id, 'points' => $tipo->points,
            'is_billable' => 1, 'status' => 'Done', 'priority' => 'Media', 'client_main_information_id' => $cmi,
            'start_date' => now()->subDays($dias)->toDateString(), 'validated_at' => now()->subDays($dias),
        ]);
        $t->users()->sync([$col->user_id]);

        return $t;
    }

    private function crearGarantia(TalentoColaborador $col, int $clientId, string $hora = '10:00')
    {
        return $this->actingAs($this->gestor)->postJson('/talento/api/ordenes', [
            'colaborador_id' => $col->id, 'type_id' => $this->garantia->id, 'client_id' => $clientId,
            'scheduled_at' => now()->addDays(2)->format('Y-m-d') . " $hora",
        ]);
    }

    private function ultimaDe(TalentoColaborador $col): Task
    {
        return Task::whereHas('users', fn ($u) => $u->where('users.id', $col->user_id))->latest('id')->firstOrFail();
    }

    public function test_la_garantia_le_toca_a_quien_instalo_y_no_suma_puntos(): void
    {
        [$clientId, $cmi] = $this->cliente();
        $instalo = $this->tecnico();
        $otro    = $this->tecnico();
        $origen  = $this->hecha($instalo, $this->instalacion, $cmi, 20);

        $r = $this->crearGarantia($otro, $clientId)->assertStatus(422);
        $this->assertStringStartsWith('Esta garantía le toca a ' . trim($instalo->user->name . ' ' . $instalo->user->father_last_name), $r->json('error'));
        $this->assertStringContainsString("orden #{$origen->id}", $r->json('error'));
        $this->assertSame($instalo->id, $r->json('garantia.colaborador_id'));

        $this->crearGarantia($instalo, $clientId)->assertCreated();
        $nueva = $this->ultimaDe($instalo);
        $this->assertSame($origen->id, (int) $nueva->garantia_de_tarea_id);
        $this->assertSame(0, (int) $nueva->points);
        $this->assertFalse((bool) $nueva->is_billable);

        // El formulario sabe a quién dejar elegido.
        $this->actingAs($this->gestor)->getJson("/talento/api/ordenes/garantia?type_id={$this->garantia->id}&client_id=$clientId")
            ->assertOk()->assertJsonPath('aplica', true)->assertJsonPath('responsable.colaborador_id', $instalo->id);
        $this->actingAs($this->gestor)->getJson("/talento/api/ordenes/garantia?type_id={$this->instalacion->id}&client_id=$clientId")
            ->assertOk()->assertJsonPath('aplica', false);
    }

    public function test_la_ultima_garantia_tambien_abre_sus_seis_meses(): void
    {
        [$clientId, $cmi] = $this->cliente();
        $instalo  = $this->tecnico();
        $reparo   = $this->tecnico();
        $this->hecha($instalo, $this->instalacion, $cmi, 150);
        $this->hecha($reparo, $this->garantia, $cmi, 10);

        $this->crearGarantia($instalo, $clientId)->assertStatus(422);
        $this->crearGarantia($reparo, $clientId)->assertCreated();
    }

    public function test_pasados_seis_meses_o_si_ya_no_trabaja_aqui_va_cualquiera_y_cobra_normal(): void
    {
        [$viejoId, $viejoCmi] = $this->cliente();
        [$bajaId, $bajaCmi]   = $this->cliente();
        $instalo = $this->tecnico();
        $seFue   = $this->tecnico();
        $otro    = $this->tecnico();
        $this->hecha($instalo, $this->instalacion, $viejoCmi, 200);
        $this->hecha($seFue, $this->instalacion, $bajaCmi, 20);
        $seFue->update(['status' => 'inactive']);

        $this->crearGarantia($otro, $viejoId)->assertCreated();
        $this->assertSame(3, (int) $this->ultimaDe($otro)->points);
        $this->crearGarantia($otro, $bajaId, '12:00')->assertCreated();
        $nueva = $this->ultimaDe($otro);
        $this->assertSame(3, (int) $nueva->points);
        $this->assertNull($nueva->garantia_de_tarea_id);
    }

    public function test_editar_no_deja_pasarla_a_otro(): void
    {
        [$clientId, $cmi] = $this->cliente();
        $instalo = $this->tecnico();
        $otro    = $this->tecnico();
        $this->hecha($instalo, $this->instalacion, $cmi, 20);
        $this->crearGarantia($instalo, $clientId)->assertCreated();
        $orden = $this->ultimaDe($instalo);

        $this->actingAs($this->gestor)->putJson("/talento/api/ordenes/{$orden->id}", ['colaborador_id' => $otro->id])
            ->assertStatus(422);
        $this->actingAs($this->gestor)->putJson("/talento/api/ordenes/{$orden->id}", ['notes' => 'Llevar roseta'])->assertOk();
        $this->assertSame(0, (int) $orden->fresh()->points);
    }

    /** Una fila con solo las columnas obligatorias, para tablas que aquí son de relleno. */
    private function filaMinima(string $tabla, array $fila = []): int
    {
        foreach (Schema::getColumns($tabla) as $c) {
            if (! $c['nullable'] && $c['default'] === null && ! $c['auto_increment'] && ! array_key_exists($c['name'], $fila)) {
                $t = $c['type_name'];
                $fila[$c['name']] = str_contains($t, 'int') || str_contains($t, 'decimal') || str_contains($t, 'double')
                    ? 0 : (in_array($t, ['datetime', 'timestamp', 'date'], true) ? now() : 'x');
            }
        }
        Schema::disableForeignKeyConstraints();
        $id = DB::table($tabla)->insertGetId($fila);
        Schema::enableForeignKeyConstraints();

        return $id;
    }
}
