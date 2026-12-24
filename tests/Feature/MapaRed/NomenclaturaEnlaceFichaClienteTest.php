<?php

namespace Tests\Feature\MapaRed;

use App\Models\Nomenclature;
use App\Models\User;
use App\Modules\Core\Clientes\Services\CajaDeNomenclaturaClienteService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Item #1933 (nomenclatura automática 6/6). Correr por nombre de archivo, solo sobre BD de pruebas. Datos sintéticos. */
class NomenclaturaEnlaceFichaClienteTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
    }

    private function caja(string $clasif = 'network', string $dialog = 'service_box'): int
    {
        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'classification' => $clasif, 'coords' => '[]',
            'dialog' => $dialog, 'data' => '{}', 'text' => 'Caja prueba', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function clienteConFila(?int $caja, string $nombre = 'DX9Z9C9:1'): array
    {
        $u = (int) (DB::table('users')->value('id') ?: User::factory()->create()->id);
        $cid = DB::table('clients')->insertGetId(['created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now()]);
        Nomenclature::forceCreate(['name' => $nombre, 'mapared_layer_id' => $caja, 'client_id' => $cid]);
        $ficha = DB::table('client_main_information')->insertGetId(['client_id' => $cid, 'name' => 'Prueba', 'created_at' => now(), 'updated_at' => now()]);

        return [$cid, $ficha];
    }

    private function usuario(bool $conPermiso): User
    {
        $p = Permission::firstOrCreate(['name' => CajaDeNomenclaturaClienteService::PERMISO_MAPA, 'guard_name' => 'web']);
        $u = User::factory()->create();
        if ($conPermiso) {
            $u->givePermissionTo($p);
        }

        return $u;
    }

    private function svc(): CajaDeNomenclaturaClienteService
    {
        return app(CajaDeNomenclaturaClienteService::class);
    }

    public function test_con_permiso_y_caja_en_red_devuelve_enlace_a_la_ruta_del_cliente(): void
    {
        $caja = $this->caja();
        [$cid, $ficha] = $this->clienteConFila($caja);
        $r = $this->svc()->deCliente($cid, $this->usuario(true));
        $this->assertTrue($r['ligada']);
        $this->assertSame("/mapa-red?nodo=cliente:{$ficha}", $r['enlace']);
        $this->assertSame('DX9Z9C9:1', $r['nomenclatura']);
    }

    public function test_sin_permiso_muestra_texto_sin_enlace(): void
    {
        [$cid] = $this->clienteConFila($this->caja());
        $r = $this->svc()->deCliente($cid, $this->usuario(false));
        $this->assertTrue($r['ligada']);
        $this->assertNull($r['enlace']);
    }

    public function test_sin_caja_o_caja_en_proyectos_no_esta_ligada(): void
    {
        [$a] = $this->clienteConFila(null, 'DX9Z9C9:2');
        [$b] = $this->clienteConFila($this->caja('project'), 'DX9Z9C9:3');
        $u = $this->usuario(true);
        foreach ([$a, $b] as $cid) {
            $r = $this->svc()->deCliente($cid, $u);
            $this->assertFalse($r['ligada']);
            $this->assertNull($r['enlace']);
            $this->assertStringStartsWith('DX9Z9C9:', $r['nomenclatura']);
        }
    }

    public function test_cliente_sin_nomenclatura(): void
    {
        $r = $this->svc()->deCliente(999999999, $this->usuario(true));
        $this->assertNull($r['nomenclatura']);
        $this->assertFalse($r['ligada']);
    }
}
