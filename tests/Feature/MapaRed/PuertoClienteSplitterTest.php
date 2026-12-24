<?php

namespace Tests\Feature\MapaRed;

use App\Models\Nomenclature;
use App\Models\User;
use App\Modules\Addons\MapaRed\Controllers\ConnectionsController;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as Puerto;
use App\Modules\Core\Clientes\Models\Client;
use App\Modules\Core\Clientes\Services\BuscadorNomenclaturaService;
use App\Modules\Core\Clientes\Services\PuertoNoDisponible;
use App\Services\Client\ClientDeletionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Item #2331 — un puerto de splitter, un cliente. Correr por nombre de archivo, solo BD de pruebas. Datos sintéticos. */
class PuertoClienteSplitterTest extends TestCase
{
    use DatabaseTransactions;
    use ConSplitterDeCaja;

    private int $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $u = User::forceCreate(['name' => 'Prueba puertos', 'login_user' => 'prueba_puertos_2331', 'email' => 'prueba_puertos_2331@sistema.local', 'estado' => 'activo']);
        $u->assignRole(\Spatie\Permission\Models\Role::findOrCreate('super-administrator', 'web'));
        $this->usuario = $u->id;
        $this->actingAs($u);
    }

    /** Caja en Red con un splitter y un catálogo que puede traer más puertos de los que existen. */
    private function caja(int $salidas, int $enCatalogo): array
    {
        $id = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'classification' => 'network', 'coords' => '[]',
            'dialog' => 'service_box', 'data' => '{}', 'text' => 'Caja prueba', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $filas = [];
        for ($i = 1; $i <= $enCatalogo; $i++) {
            $filas[$i] = Nomenclature::forceCreate(['name' => "P{$id}:{$i}", 'mapared_layer_id' => $id, 'client_id' => null])->id;
        }

        return [$id, $this->splitter($id, $salidas), $filas];
    }

    /** @return array{0:int,1:int} [clients.id, client_main_information.id] */
    private function cliente(?int $idMapa = null): array
    {
        $id = DB::table('clients')->insertGetId(['created_by' => $this->usuario, 'updated_by' => $this->usuario, 'created_at' => now(), 'updated_at' => now()]);
        $fila = ['client_id' => $id, 'name' => 'Cliente prueba'] + ($idMapa ? ['id' => $idMapa] : []);

        return [$id, DB::table('client_main_information')->insertGetId($fila)];
    }

    private function enBandeja(int $caja, int $idMapa): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['type' => 'in', 'client_id' => $idMapa, 'device_id' => $this->equipo($caja, 'client')]);
    }

    private function union(int $caja, int $a, int $b): array
    {
        return ['from_id' => $a, 'from_type' => Puerto::class, 'to_id' => $b, 'to_type' => Puerto::class,
            'from_element' => "p$a", 'to_element' => "p$b", 'layer_id' => $caja];
    }

    private function unir(int $caja, int $a, int $b): int
    {
        return (new ConnectionsController())->store(Request::create('/', 'POST', $this->union($caja, $a, $b)))->getData(true)['connections'][0]['id'];
    }

    private function conectado(int $puerto): int
    {
        return DB::table('mapared_devices_ports_connections')->where(fn ($q) => $q->where('from_id', $puerto)->orWhere('to_id', $puerto))->count();
    }

    private function buscador(): BuscadorNomenclaturaService
    {
        return app(BuscadorNomenclaturaService::class);
    }

    private function rechaza(callable $f, string $texto): void
    {
        try {
            $f();
            $this->fail('Debió rechazarse: ' . $texto);
        } catch (ValidationException $e) {
            $this->assertStringContainsString($texto, $e->getMessage());
        }
    }

    public function test_solo_ofrece_puertos_que_existen_y_estan_libres_en_el_mapa(): void
    {
        [$caja, $salidas, $filas] = $this->caja(4, 16);
        [, $otroMapa] = $this->cliente();
        $this->unir($caja, $salidas[2], $this->enBandeja($caja, $otroMapa));

        $r = $this->buscador()->buscar("P{$caja}:")['data'][0];
        $this->assertSame([1, 3, 4], array_column($r['puertos'], 'puerto'));
        $this->assertStringEndsWith(':1', $r['puertos'][0]['etiqueta']);
        $this->assertSame([3, 4], [$r['libres'], $r['total']]);

        [$cliente] = $this->cliente();
        $this->assertSame($filas[3], $this->buscador()->ocupar($caja, $cliente, $filas[3])->id);
        $this->assertSame($cliente, (int) Nomenclature::find($filas[3])->client_id);
    }

    public function test_el_cliente_ya_conectado_puede_tomar_su_propio_puerto(): void
    {
        [$caja, $salidas, $filas] = $this->caja(4, 4);
        [$cliente, $mapa] = $this->cliente();
        $this->unir($caja, $salidas[2], $this->enBandeja($caja, $mapa));

        $this->assertSame([1, 2, 3, 4], array_column($this->buscador()->buscar("P{$caja}:", 1, 20, $cliente)['data'][0]['puertos'], 'puerto'));
        $this->assertSame($filas[2], $this->buscador()->ocupar($caja, $cliente, $filas[2])->id);
    }

    public function test_puerto_inexistente_y_puerto_ocupado_no_se_asignan(): void
    {
        [$caja, $salidas, $filas] = $this->caja(2, 4);
        [, $otroMapa] = $this->cliente();
        $this->unir($caja, $salidas[1], $this->enBandeja($caja, $otroMapa));
        [$cliente] = $this->cliente();

        foreach ([[$filas[3], 'no existe en el splitter'], [$filas[1], 'ya está ocupado'], [0 - 1, 'no es de la caja']] as [$fila, $texto]) {
            $this->rechaza(fn () => $this->buscador()->ocupar($caja, $cliente, $fila), $texto);
        }
        $this->assertSame(0, Nomenclature::where('client_id', $cliente)->count());
        $this->expectException(PuertoNoDisponible::class);
        $this->buscador()->ocupar($caja, $cliente, $filas[4]);
    }

    public function test_cambiar_de_nomenclatura_desconecta_el_puerto_anterior(): void
    {
        [$caja, $salidas, $filas] = $this->caja(2, 2);
        [$cliente, $mapa] = $this->cliente();
        $this->buscador()->ocupar($caja, $cliente, $filas[1]);
        $bandeja = $this->enBandeja($caja, $mapa);
        $this->unir($caja, $salidas[1], $bandeja);

        $this->buscador()->ocupar($caja, $cliente, $filas[2]);
        $this->assertSame(0, $this->conectado($salidas[1]));
        $this->assertSame(1, DB::table('mapared_devices_ports')->where('id', $bandeja)->count(), 'sigue en la bandeja de la caja');
        $this->assertNull(Nomenclature::find($filas[1])->client_id);
    }

    public function test_borrar_al_cliente_libera_su_puerto_sin_tocar_el_de_otro(): void
    {
        [$caja, $salidas, $filas] = $this->caja(2, 2);
        [$cliente, $mapa] = $this->cliente();
        // El otro cliente tiene en el mapa un id igual al `clients.id` del que se borra (ids distintos en cada tabla).
        DB::table('client_main_information')->where('id', $mapa)->update(['id' => $mapa = $cliente + 1000000]);
        DB::table('client_main_information')->where('id', $cliente)->delete();
        [, $otroMapa] = $this->cliente($cliente);
        $this->buscador()->ocupar($caja, $cliente, $filas[1]);
        $bandeja = $this->enBandeja($caja, $mapa);
        $ajeno = $this->enBandeja($caja, $otroMapa);
        $this->unir($caja, $salidas[1], $bandeja);
        $this->unir($caja, $salidas[2], $ajeno);

        app(ClientDeletionService::class)->forceDeleteClient(Client::findOrFail($cliente));

        $this->assertSame(0, $this->conectado($salidas[1]));
        $this->assertSame(0, DB::table('mapared_devices_ports')->where('client_id', $mapa)->count());
        $this->assertNull(Nomenclature::find($filas[1])->client_id);
        $this->assertSame(1, DB::table('mapared_devices_ports')->where('id', $ajeno)->count());
        $this->assertSame(1, $this->conectado($salidas[2]));
        $this->assertContains(1, array_column($this->buscador()->buscar("P{$caja}:")['data'][0]['puertos'], 'puerto'));
    }
}
