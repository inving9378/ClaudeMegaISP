<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryStore;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3542 — Contrato: las pantallas de Inventario no hablan directo con SmartOLT (ni con nadie de afuera).
 * Con Http::fake() que revienta ante cualquier petición, se recorren los GET de lista con datos sembrados
 * localmente: responden 200 y no sale ninguna petición HTTP. Datos sintéticos; correr SOLO por nombre de
 * archivo, contra megaisp_test.
 */
class ContratoInventarioTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private ?string $appJsProvisional = null;

    protected function setUp(): void
    {
        parent::setUp();
        // Un worktree sin build de JS rompe el layout con filemtime(): app.js provisional.
        $js = public_path('js/app.js');
        if (! file_exists($js)) {
            if (! is_dir(dirname($js))) {
                mkdir(dirname($js), 0775, true);
            }
            file_put_contents($js, '');
            $this->appJsProvisional = $js;
        }
    }

    protected function tearDown(): void
    {
        if ($this->appJsProvisional && file_exists($this->appJsProvisional)) {
            @unlink($this->appJsProvisional);
        }
        parent::tearDown();
    }

    /**
     * Las listas con Datatable de módulo (items, tipos, stock, movimientos, almacenes) dependen del catálogo
     * `modules` de la base y no están sembradas en megaisp_test; aquí van las que se sirven con datos locales.
     */
    public static function pantallas(): array
    {
        return [
            'merma por tecnico' => ['/inventory/merma_tecnico'],
            'merma datos' => ['/inventory/merma_tecnico/datos'],
            'entregas' => ['/inventory/entregas'],
            'entregas datos' => ['/inventory/entregas/datos'],
            'reporte semanal' => ['/inventory/reporte_semanal'],
            'plantillas de consumo' => ['/inventory/consumo_plantilla'],
        ];
    }

    private function sembrar(): void
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $tipo = DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo sintético', 'type' => 'material', 'created_by' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $almacen = DB::table('inventory_stores')->insertGetId(['name' => 'Almacén sintético ' . Str::random(4), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $item = DB::table('inventory_items')->insertGetId(['name' => 'Artículo sintético ' . Str::random(4), 'inventory_item_type_id' => $tipo, 'created_by' => $id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('inventory_item_stocks')->insert(['inventory_item_id' => $item, 'modelable_type' => InventoryStore::class, 'modelable_id' => $almacen, 'current_stock' => 5, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function admin(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        $u->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    /** @dataProvider pantallas */
    public function test_la_pantalla_abre_con_datos_locales_sin_peticiones_externas(string $ruta): void
    {
        // Cualquier petición saliente hace fallar la prueba en el acto.
        Http::fake(fn ($request) => $this->fail('Inventario hizo una petición externa: ' . $request->method() . ' ' . $request->url()));
        $this->sembrar();

        $r = $this->actingAs($this->admin())->getJson($ruta);

        $this->assertSame(200, $r->getStatusCode(), "$ruta devolvió {$r->getStatusCode()}");
        Http::assertNothingSent();
    }
}
