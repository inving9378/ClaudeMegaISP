<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #2222: listado de órdenes de trabajo ordenado por número (mayor arriba) y por columna en el servidor.
 * Datos sintéticos; correr SOLO por nombre de archivo contra megaisp_test.
 */
class OrdenesOrdenPorColumnaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $admin;

    /** Marca en el nombre del colaborador para aislar con `search` las órdenes de esta prueba. */
    private string $marca;

    /** @var array<string,int> A, B, C en orden de creación (número ascendente). */
    private array $o = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->marca = 'Zq' . Str::random(8);

        $this->admin = User::find($this->usuario('Gestor ' . Str::random(5)));
        $this->admin->assignRole('super-administrator');
        $this->admin->givePermissionTo('talento.work_orders.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Cada columna deja las tres órdenes en un orden distinto; C no tiene cliente ni fecha.
        $this->o['A'] = $this->orden('Beto', 'Tipo b', 3, '2030-01-03', 'Done', 'Cliente zeta');
        $this->o['B'] = $this->orden('Ana', 'Tipo c', 1, '2030-01-01', 'ToDo', 'Cliente Álamo');
        $this->o['C'] = $this->orden('Carla', 'Tipo a', 2, null, 'InProgress', null);
    }

    private function usuario(string $nombre): int
    {
        return DB::table('users')->insertGetId([
            'name' => $nombre, 'father_last_name' => 'Sintético', 'email' => Str::random(12) . '@example.test',
            'login_user' => 'sint_' . Str::random(10), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function orden(string $persona, string $tipo, int $puntos, ?string $fecha, string $estado, ?string $cliente): int
    {
        $userId = $this->usuario("$persona {$this->marca}");
        TalentoColaborador::query()->forceCreate(['user_id' => $userId, 'type' => 'interno', 'status' => 'active']);
        $tipoId = TalentoWorkOrderType::create([
            'name' => $tipo . ' ' . $this->marca, 'category' => 'campo',
            'project_id' => DB::table('projects')->whereNull('deleted_at')->value('id'),
            'points' => $puntos, 'is_billable' => false, 'requires_validation' => true, 'active' => true,
        ])->id;
        $infoId = $cliente ? DB::table('client_main_information')->insertGetId([
            'name' => $cliente, 'client_id' => 990000 + random_int(1, 9999), 'created_at' => now(), 'updated_at' => now(),
        ]) : null;
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Orden sintética', 'status' => $estado, 'talento_type_id' => $tipoId, 'points' => $puntos,
            'start_date' => $fecha, 'client_main_information_id' => $infoId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $userId]);

        return $id;
    }

    private function listado(array $params = []): array
    {
        $q = http_build_query($params + ['search' => $this->marca, 'per_page' => 25]);

        return $this->actingAs($this->admin)->getJson("/talento/api/ordenes?$q")->assertOk()->json();
    }

    private function ids(array $params = []): array
    {
        return array_column($this->listado($params)['data'], 'id');
    }

    private function esperados(string $letras): array
    {
        return array_map(fn ($l) => $this->o[$l], str_split($letras));
    }

    public function test_por_defecto_la_orden_mas_reciente_va_arriba(): void
    {
        $this->assertSame($this->esperados('CBA'), $this->ids());
    }

    public function test_cada_columna_ordena_ascendente_y_descendente(): void
    {
        // C sin cliente y sin fecha: al final en los dos sentidos.
        $casos = [
            'id'          => ['ABC', 'CBA'],
            'colaborador' => ['BAC', 'CAB'],
            'cliente'     => ['BAC', 'ABC'],
            'tipo'        => ['CAB', 'BAC'],
            'puntos'      => ['BCA', 'ACB'],
            'agendada'    => ['BAC', 'ABC'],
            'estado'      => ['BCA', 'ACB'],
        ];
        foreach ($casos as $columna => [$asc, $desc]) {
            $this->assertSame($this->esperados($asc), $this->ids(['order' => $columna, 'dir' => 0]), "$columna ascendente");
            $this->assertSame($this->esperados($desc), $this->ids(['order' => $columna, 'dir' => 1]), "$columna descendente");
        }
    }

    public function test_columna_o_sentido_no_permitidos_se_rechazan(): void
    {
        $this->actingAs($this->admin);
        $this->getJson('/talento/api/ordenes?order=description')->assertStatus(422)->assertJsonValidationErrors('order');
        $this->getJson('/talento/api/ordenes?order=id%20desc%3B--')->assertStatus(422)->assertJsonValidationErrors('order');
        $this->getJson('/talento/api/ordenes?order=id&dir=arriba')->assertStatus(422)->assertJsonValidationErrors('dir');
    }

    public function test_los_empates_se_resuelven_por_numero_y_no_se_mezclan_entre_paginas(): void
    {
        DB::table('tasks')->whereIn('id', array_values($this->o))->update(['points' => 5]);

        foreach ([0, 1] as $dir) {
            $vistos = [];
            foreach ([1, 2, 3] as $pagina) {
                $r = $this->listado(['order' => 'puntos', 'dir' => $dir, 'per_page' => 1, 'page' => $pagina]);
                $this->assertSame(3, $r['total']);
                $vistos[] = $r['data'][0]['id'];
            }
            $this->assertSame($this->esperados('CBA'), $vistos);
        }
    }

    public function test_el_orden_aplica_sobre_todo_el_conjunto_filtrado(): void
    {
        $r = $this->listado(['order' => 'puntos', 'dir' => 0, 'per_page' => 2, 'page' => 2]);
        $this->assertSame($this->esperados('A'), array_column($r['data'], 'id'));

        $this->assertSame($this->esperados('B'), $this->ids(['order' => 'puntos', 'dir' => 0, 'status' => 'pending']));
        $this->assertSame($this->esperados('BA'), $this->ids(['order' => 'agendada', 'dir' => 0, 'from' => '2030-01-01', 'to' => '2030-01-31']));
    }

    public function test_fecha_conserva_el_orden_de_campo_y_rutas(): void
    {
        // Sin fecha agendada cuenta cuándo se creó (hoy, antes de 2030).
        $this->assertSame($this->esperados('ABC'), $this->ids(['order' => 'fecha']));
    }
}
