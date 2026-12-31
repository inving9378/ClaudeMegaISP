<?php

namespace Tests\Feature\MapaRed;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\MapaRed\Services\OrdenDesdeMapaService;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\AvisoOrdenColaborador;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #3095 — órdenes desde elementos de Proyectos: liga, estado de obra y rechazos. Correr SOLO por nombre de archivo. */
class OrdenDesdeMapaTest extends TestCase
{
    use DatabaseTransactions;

    public function test_liga_la_orden_marca_en_ejecucion_y_no_repite_elementos(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-ORDEN-MAPA', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $poste = fn (string $nombre, string $clasificacion = 'project') => DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'pole', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => $clasificacion, 'coords' => json_encode(['lat' => 19.4, 'lng' => -99.1]),
            'data' => json_encode(['name' => $nombre]), 'text' => $nombre, 'created_at' => $now, 'updated_at' => $now,
        ]);
        [$a, $b, $deRed] = [$poste('A'), $poste('B'), $poste('R', 'network')];

        foreach (['mapa_red_view', OrdenDesdeMapaService::PERMISO] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u = User::forceCreate(['name' => 'Prueba orden mapa', 'login_user' => 'prueba_orden_mapa',
            'email' => 'prueba_orden_mapa@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo('mapa_red_view', OrdenDesdeMapaService::PERMISO);
        $this->actingAs($u);

        $servicio = app(OrdenDesdeMapaService::class);
        $this->assertIsString($servicio->validar([$a, $deRed]), 'Un elemento de Red no genera orden');
        $this->assertIsString($servicio->validar([$a, 999999999]), 'Un elemento inexistente no genera orden');

        $elementos = $servicio->validar([$a, $b]);
        $this->assertCount(2, $elementos);
        $this->assertSame('19.4,-99.1', $servicio->punto($elementos));
        $tarea = Task::create(['title' => 'PRUEBA orden mapa', 'status' => 'ToDo']);
        $servicio->vincular($tarea->id, $elementos);

        $this->assertSame(['en_ejecucion', 'en_ejecucion'], DB::table('mapared_layers')->whereIn('id', [$a, $b])->pluck('estado_obra')->all());
        $this->assertDatabaseHas('mapared_historial', ['entidad_id' => $a, 'campo' => 'estado_obra', 'valor_nuevo' => 'en_ejecucion']);
        $this->assertIsString($servicio->validar([$a]), 'No entra en dos órdenes vigentes');
        $this->getJson("/mapa-red/api/layers/{$a}/ordenes")->assertOk()
            ->assertJsonPath('ordenes.0.id', $tarea->id)->assertJsonPath('puede_generar', true)->assertJsonPath('disponibles', []);
        $this->getJson("/mapa-red/api/orden-elementos?ids={$a}")->assertStatus(422);

        // Orden eliminada: el elemento se libera y la liga anterior se conserva como revertida.
        $tarea->delete();
        $otra = Task::create(['title' => 'PRUEBA orden mapa 2', 'status' => 'ToDo']);
        $servicio->vincular($otra->id, $servicio->validar([$a]));
        $this->assertDatabaseHas('mapared_orden_elementos', ['orden_id' => $tarea->id, 'elemento_id' => $a, 'estado' => 'revertido']);
        $this->assertDatabaseHas('mapared_orden_elementos', ['orden_id' => $otra->id, 'elemento_id' => $a, 'estado' => 'vinculado']);

        // El alta de Talento de punta a punta: crea la orden y la liga; si un elemento no sirve, no crea nada.
        $this->app->instance(AvisoOrdenColaborador::class, new class extends AvisoOrdenColaborador {
            public function __construct() {}

            public function asignada(Task $task, User $usuario, string $tipoNombre, ?Carbon $inicio, string $contexto = 'al crear orden'): void {}
        });
        foreach (['talento.work_orders.manage', 'talento.work_orders.view'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $u->givePermissionTo($p);
        }
        // El observer de colaborador asigna este permiso: tiene que existir.
        foreach (['portal.colaborador', 'talento.documentos.ver-propios', 'talento.documentos.firmar-propios'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $tipo = TalentoWorkOrderType::create(['name' => 'PRUEBA tendido', 'category' => 'campo',
            'project_id' => DB::table('projects')->whereNull('deleted_at')->value('id'),
            'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'active' => true]);
        $tecnico = TalentoColaborador::query()->forceCreate(['user_id' => $u->id, 'type' => 'interno', 'status' => 'active']);
        $alta = fn (array $elementos) => $this->postJson('/talento/api/ordenes', [
            'type_id' => $tipo->id, 'colaborador_id' => $tecnico->id,
            'scheduled_at' => now()->addDay()->toDateString(), 'mapa_elementos' => $elementos,
        ]);

        $antes = Task::count();
        $alta([$deRed])->assertStatus(422)->assertJsonValidationErrors('mapa_elementos');
        $this->assertSame($antes, Task::count());

        $c = $poste('C');
        $id = $alta([$c])->assertCreated()->json('id');
        $this->assertDatabaseHas('mapared_orden_elementos', ['orden_id' => $id, 'elemento_id' => $c]);
        $this->assertSame('19.4,-99.1', Task::find($id)->geo_data);
    }
}
