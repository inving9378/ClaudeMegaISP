<?php

namespace Tests\Feature\Clientes;

use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * #2069 — compuerta de rendimiento de lo que se abre con la ficha y la lista de clientes, con datos
 * sintéticos. Falla por número de consultas (no por ms, que dependen de la carga del equipo) y por
 * cambios en lo que devuelven. Correr SOLO por nombre de archivo (megaisp_test).
 */
class RendimientoClientesTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const AVISOS_OCULTOS = 500;

    // endpoint => máximo de consultas SQL
    private const METAS = [
        'arbol_documentacion' => 10,
        'campana'             => 3,
    ];

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(CheckRoutePermission::class);
        $this->usuario = User::factory()->create();
        $this->actingAs($this->usuario);
    }

    private function consultas(callable $accion): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $resultado = $accion();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$resultado, $n];
    }

    public function test_arbol_de_documentacion_no_consulta_por_submenu(): void
    {
        $ahora = now()->toDateTimeString();
        for ($m = 1; $m <= 5; $m++) {
            $menu = DB::table('documentation_menus')->insertGetId(['title' => "SINT-MENU-{$m}", 'created_at' => $ahora, 'updated_at' => $ahora]);
            for ($s = 1; $s <= 20; $s++) {
                DB::table('documentation_submenus')->insert(['documentation_menu_id' => $menu, 'title' => "SINT-SUB-{$m}-{$s}", 'created_at' => $ahora, 'updated_at' => $ahora]);
            }
        }

        [$respuesta, $n] = $this->consultas(fn () => $this->getJson('/administracion/documentation/documentation_menu/tree'));

        $respuesta->assertOk();
        $menu = collect($respuesta->json('data'))->firstWhere('title', 'SINT-MENU-3');
        $this->assertCount(20, $menu['submenus']);
        $this->assertSame('SINT-MENU-3', $menu['submenus'][0]['documentation_menu_title']);
        $this->assertSame($menu['id'], $menu['submenus'][0]['menu']['id']);
        $this->assertLessThanOrEqual(self::METAS['arbol_documentacion'], $n);
    }

    public function test_campana_muestra_lo_mismo_sin_trabajar_lo_que_descarta(): void
    {
        $hoy = DB::table('tasks')->insertGetId(['title' => 'SINT-HOY', 'start_time' => now()]);
        $otroDia = DB::table('tasks')->insertGetId(['title' => 'SINT-OTRO', 'start_time' => now()->subDays(3)]);
        $creada = now()->subHours(2)->toDateTimeString();

        $this->aviso(['attributes' => ['task_id' => $hoy, 'created_at' => $creada, 'topic' => 'SINT-DE-HOY']], 1);
        $this->aviso(['attributes' => ['created_at' => $creada, 'reporter' => 'SINT-REPORTA']], 2);
        $this->aviso(['attributes' => ['task_id' => $otroDia, 'created_at' => $creada]], 3);
        for ($i = 0; $i < self::AVISOS_OCULTOS; $i++) {
            // Sin created_at: si se intentara fechar un aviso descartado, se notaría.
            $this->aviso(['attributes' => ['task_id' => $otroDia]], 4 + $i);
        }

        $lector = new class {
            use \App\Http\Traits\UserTrait;

            protected array $data = [];
        };
        [$avisos, $n] = $this->consultas(fn () => $lector->userNotification());

        $this->assertCount(2, $avisos);
        $this->assertSame(['id', 'type', 'model', 'reported_by', 'topic', 'created_at'], array_keys($avisos[0]));
        $this->assertSame('SINT-DE-HOY', $avisos[0]['topic']);
        $this->assertSame('', $avisos[0]['reported_by']);
        $this->assertSame('SINT-REPORTA', $avisos[1]['reported_by']);
        $this->assertNotEmpty($avisos[1]['created_at']);
        $this->assertLessThanOrEqual(self::METAS['campana'], $n);
    }

    public function test_campana_pinta_los_50_mas_recientes_con_el_total_y_no_toca_datos(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->aviso(['attributes' => ['created_at' => now()->subSeconds($i)->toDateTimeString(), 'topic' => "SINT-{$i}"]], $i);
        }

        $respuesta = $this->getJson('/notifications/count');

        $respuesta->assertOk()->assertJsonPath('count', 60)->assertJsonCount(50, 'notifications');
        $this->assertSame('SINT-1', $respuesta->json('notifications.0.topic'));
        $this->assertSame('SINT-50', $respuesta->json('notifications.49.topic'));
        $this->assertSame(60, $this->usuario->unreadNotifications()->count());
    }

    /** @param int $antiguedad segundos hacia atrás: fija el orden (más reciente primero) */
    private function aviso(array $data, int $antiguedad): void
    {
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\StandardNotification',
            'notifiable_type' => $this->usuario->getMorphClass(),
            'notifiable_id' => $this->usuario->id,
            'data' => json_encode($data),
            'created_at' => now()->subSeconds($antiguedad),
            'updated_at' => now(),
        ]);
    }
}
