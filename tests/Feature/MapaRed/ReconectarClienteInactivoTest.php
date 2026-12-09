<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Controllers\ConnectionsController;
use App\Modules\Addons\MapaRed\Controllers\ServiceBoxController;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Support\ConflictoClientePuerto;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #2409 (F2 de #2377) — conectar → desconectar como inactivo (naranja) → reconectar. Datos sintéticos. */
class ReconectarClienteInactivoTest extends TestCase
{
    use DatabaseTransactions;

    private int $capa;
    private const CLIENTE = 9200001;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->actingAs(\App\Models\User::forceCreate(['name' => 'Prueba reconexion', 'login_user' => 'prueba_reconex_2409', 'email' => 'prueba_reconex_2409@sistema.local', 'estado' => 'activo']));
        $now = now();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-PROYECTO', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->capa = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'junction_box', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'network', 'coords' => '[]', 'data' => '{}', 'text' => 'SINT-CAJA-2409', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function salida(string $nombre = '01'): int
    {
        $dev = DB::table('mapared_devices')->insertGetId(['name' => 'PRUEBA-2409', 'type' => 'splitter', 'layer_id' => $this->capa]);

        return DB::table('mapared_devices_ports')->insertGetId(['name' => $nombre, 'type' => 'out', 'device_id' => $dev]);
    }

    private function agregar(int $cliente): void
    {
        (new ServiceBoxController())->addClients(Request::create('/', 'POST', ['clients' => [$cliente]]), $this->capa);
    }

    private function tarjeta(int $cliente): ?P
    {
        return P::where('client_id', $cliente)->where('type', 'in')->first();
    }

    private function ligar(int $desde, int $hacia): void
    {
        $d = ['from_id' => $desde, 'from_type' => P::class, 'to_id' => $hacia, 'to_type' => P::class,
            'from_element' => "p$desde", 'to_element' => "p$hacia", 'layer_id' => $this->capa];
        (new ConnectionsController())->store(Request::create('/', 'POST', $d));
    }

    private function desconectar(int $cliente, string $motivo): void
    {
        (new ServiceBoxController())->removeClient(Request::create('/', 'POST', ['reason' => $motivo]), $this->tarjeta($cliente)->id);
    }

    private function conexiones(): int
    {
        return DB::table('mapared_devices_ports_connections')->where('layer_id', $this->capa)->count();
    }

    public function test_ciclo_conectar_inactivo_reactivar_al_mismo_puerto_y_a_otro_libre(): void
    {
        $salida = $this->salida();
        $otra = $this->salida('02');
        $this->agregar(self::CLIENTE);
        $this->ligar($salida, $this->tarjeta(self::CLIENTE)->id);
        $this->assertSame(1, $this->conexiones());

        $this->desconectar(self::CLIENTE, 'Inactivo');
        $drop = P::where('client_id', self::CLIENTE)->where('type', 'drop_out')->first();
        $this->assertSame('Inactivo', $drop->data['reason']); // puerto naranja
        $this->assertNull($this->tarjeta(self::CLIENTE));
        $this->assertSame(0, $this->conexiones());

        $this->agregar(self::CLIENTE); // «Reactivar»
        $this->assertNotNull($this->tarjeta(self::CLIENTE));
        $this->assertEmpty($drop->fresh()->data, 'reactivar quita el motivo naranja');
        $this->assertSame(1, P::where('client_id', self::CLIENTE)->where('type', 'drop_out')->count());

        $this->ligar($salida, $this->tarjeta(self::CLIENTE)->id); // mismo puerto
        $this->assertSame(1, $this->conexiones());

        $this->desconectar(self::CLIENTE, 'Inactivo');
        $this->agregar(self::CLIENTE);
        $this->ligar($otra, $this->tarjeta(self::CLIENTE)->id); // otro puerto libre
        $this->assertSame(1, $this->conexiones());
    }

    public function test_los_otros_motivos_siguen_el_mismo_camino(): void
    {
        foreach (['Cancelación', 'Inactivo'] as $i => $motivo) {
            $cliente = self::CLIENTE + 10 + $i;
            $this->agregar($cliente);
            $this->desconectar($cliente, $motivo);
            $this->agregar($cliente);
            $this->assertNotNull($this->tarjeta($cliente), $motivo);
            $this->assertEmpty(P::where('client_id', $cliente)->where('type', 'drop_out')->first()->data, $motivo);
        }
    }

    public function test_reactivar_dos_veces_no_duplica_la_tarjeta(): void
    {
        $this->agregar(self::CLIENTE);
        $this->agregar(self::CLIENTE);
        $this->assertSame(1, P::where('client_id', self::CLIENTE)->where('type', 'in')->count());
    }

    public function test_un_puerto_con_otro_cliente_no_acepta_el_reactivado(): void
    {
        $salida = $this->salida();
        $otro = self::CLIENTE + 1;
        $this->agregar($otro);
        $this->ligar($salida, $this->tarjeta($otro)->id);

        $this->agregar(self::CLIENTE);
        $this->desconectar(self::CLIENTE, 'Inactivo');
        $this->agregar(self::CLIENTE);
        $this->expectException(ConflictoClientePuerto::class);
        $this->ligar($salida, $this->tarjeta(self::CLIENTE)->id);
    }
}
