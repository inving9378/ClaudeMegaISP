<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Controllers\ConnectionsController;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use App\Modules\Addons\MapaRed\Support\ConflictoClientePuerto;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #2337 — un puerto, un cliente; un cliente, un puerto. Datos sintéticos. */
class ConexionClientePuertoTest extends TestCase
{
    use DatabaseTransactions;

    private int $capa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->actingAs(\App\Models\User::forceCreate(['name' => 'Prueba regla', 'login_user' => 'prueba_regla_2337', 'email' => 'prueba_regla_2337@sistema.local', 'estado' => 'activo']));
        $now = now();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-PROYECTO', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->capa = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'junction_box', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'network', 'coords' => '[]', 'data' => '{}', 'text' => 'SINT-CAJA-2337', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function puerto(string $equipo = 'splitter', string $tipo = 'out', ?int $cliente = null, string $nombre = '03'): int
    {
        $dev = DB::table('mapared_devices')->insertGetId(['name' => 'PRUEBA-2337', 'type' => $equipo, 'layer_id' => $this->capa]);

        return DB::table('mapared_devices_ports')->insertGetId(['name' => $nombre, 'type' => $tipo, 'device_id' => $dev, 'client_id' => $cliente]);
    }

    private function cliente(int $numero): int
    {
        return $this->puerto('client', 'in', 9100000 + $numero);
    }

    private function datos(int $desde, int $hacia, array $mas = []): array
    {
        return $mas + ['from_id' => $desde, 'from_type' => P::class, 'to_id' => $hacia, 'to_type' => P::class,
            'from_element' => "p$desde", 'to_element' => "p$hacia", 'layer_id' => $this->capa];
    }

    private function ligar(array $datos): int
    {
        return $this->control()->store(Request::create('/', 'POST', $datos))->getData(true)['connections'][0]['id'];
    }

    private function control(): ConnectionsController
    {
        return new ConnectionsController();
    }

    private function total(): int
    {
        return DB::table('mapared_devices_ports_connections')->where('layer_id', $this->capa)->count();
    }

    private function choca(callable $accion): ConflictoClientePuerto
    {
        try {
            $accion();
        } catch (ConflictoClientePuerto $e) {
            return $e;
        }
        $this->fail('Se esperaba un conflicto');
    }

    public function test_puerto_con_cliente_rechaza_otro_en_cualquier_sentido(): void
    {
        $salida = $this->puerto();
        $primera = $this->ligar($this->datos($salida, $this->cliente(1)));
        $otro = $this->cliente(2);

        foreach ([$this->datos($salida, $otro), $this->datos($otro, $salida)] as $datos) {
            $e = $this->choca(fn () => $this->ligar($datos));
            $this->assertSame(ConflictoClientePuerto::PUERTO_OCUPADO, $e->codigo);
            $this->assertSame($salida, $e->puertoId);
            $this->assertSame($primera, $e->conflictoCon);
            $this->assertSame('El puerto 03 ya tiene un cliente.', $e->getMessage());
        }
        $this->assertSame(1, $this->total());
    }

    public function test_cliente_ligado_no_entra_en_otro_puerto_ni_con_otra_tarjeta(): void
    {
        $tarjeta = $this->cliente(1);
        $this->ligar($this->datos($this->puerto(), $tarjeta));
        $segunda = $this->cliente(1); // el mismo cliente en otra tarjeta

        foreach ([$tarjeta, $segunda] as $puerto) {
            $e = $this->choca(fn () => $this->ligar($this->datos($this->puerto(), $puerto)));
            $this->assertSame(ConflictoClientePuerto::CLIENTE_OCUPADO, $e->codigo);
            $this->assertSame(9100001, $e->clienteId);
        }
        $this->assertSame(1, $this->total());
    }

    public function test_la_tira_de_la_bandeja_y_las_uniones_sin_cliente_no_cambian(): void
    {
        $this->puerto('drop', 'drop_out', 9100001);
        $salida = $this->puerto();
        $this->ligar($this->datos($salida, $this->puerto('organizer', 'in')));
        $this->ligar($this->datos($salida, $this->puerto('organizer', 'in')));
        // El puerto está usado, pero sin cliente: la regla no aplica.
        $this->ligar($this->datos($salida, $this->cliente(1)));
        $this->assertSame(3, $this->total());
    }

    public function test_un_hilo_solo_recibe_un_cliente(): void
    {
        $hilo = fn (int $puerto) => $this->datos($puerto, 0, ['from_type' => P::class, 'to_type' => F::class, 'to_id' => 990001, 'to_input' => 1]);
        $this->ligar($hilo($this->cliente(1)));
        $e = $this->choca(fn () => $this->ligar($hilo($this->cliente(2))));
        $this->assertSame(ConflictoClientePuerto::PUERTO_OCUPADO, $e->codigo);
        // La otra entrada del mismo hilo es otro lugar.
        $this->ligar(array_merge($hilo($this->cliente(2)), ['to_input' => 2]));
        $this->assertSame(2, $this->total());
    }

    public function test_lote_con_choque_no_guarda_nada(): void
    {
        $salida = $this->puerto();
        $lote = [$this->datos($this->puerto(), $this->cliente(1)), $this->datos($salida, $this->cliente(2)), $this->datos($salida, $this->cliente(3))];
        $e = $this->choca(fn () => $this->control()->connectionsMultiple(Request::create('/', 'POST', ['connections' => $lote]), $this->capa));
        $this->assertSame(ConflictoClientePuerto::PUERTO_OCUPADO, $e->codigo);
        $this->assertSame(0, $this->total());
    }

    public function test_por_http_responde_409_con_aviso_y_la_conexion_que_ocupa(): void
    {
        $this->withoutMiddleware();
        $salida = $this->puerto();
        $primera = $this->ligar($this->datos($salida, $this->cliente(1)));

        $this->postJson('/mapa-red/api/connections', $this->datos($salida, $this->cliente(2)))
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'puerto_ocupado')
            ->assertJsonPath('message', 'El puerto 03 ya tiene un cliente.')
            ->assertJsonPath('puerto_id', $salida)
            ->assertJsonPath('conflicto_con', $primera)
            ->assertJsonPath('cambio.delta', true)
            ->assertJsonPath('cambio.connections.0.id', $primera);
        $this->assertSame(1, $this->total());
    }

    public function test_editar_los_extremos_pasa_por_la_regla_y_editar_datos_no(): void
    {
        $salida = $this->puerto();
        $primera = $this->ligar($this->datos($salida, $this->cliente(1)));
        $segunda = $this->ligar($this->datos($this->puerto(), $this->cliente(2)));

        $this->control()->update(Request::create('/', 'PUT', ['data' => ['x' => 2]]), $primera);
        $this->control()->update(Request::create('/', 'PUT', ['from_id' => $salida]), $primera);
        $this->choca(fn () => $this->control()->update(Request::create('/', 'PUT', ['from_id' => $salida]), $segunda));
        $this->assertNotSame($salida, (int) DB::table('mapared_devices_ports_connections')->where('id', $segunda)->value('from_id'));
    }

    public function test_deshacer_no_restaura_si_el_puerto_se_ocupo_y_se_puede_reintentar(): void
    {
        $salida = $this->puerto();
        $primera = $this->ligar($this->datos($salida, $this->cliente(1)));
        $this->control()->destroy($primera);
        $nueva = $this->ligar($this->datos($salida, $this->cliente(2)));

        $e = $this->choca(fn () => $this->control()->restaurar($primera));
        $this->assertSame($nueva, $e->conflictoCon);
        $this->assertSame(1, $this->total());

        // Al liberarse el puerto, la copia sigue ahí.
        $this->control()->destroy($nueva);
        $this->assertSame(200, $this->control()->restaurar($primera)->getStatusCode());
        $this->assertNotNull(DB::table('mapared_devices_ports_connections')->find($primera));
    }

    public function test_deshacer_varias_restaura_las_libres_y_devuelve_las_que_chocan(): void
    {
        [$a, $b] = [$this->puerto(), $this->puerto()];
        $ids = [$this->ligar($this->datos($a, $this->cliente(1))), $this->ligar($this->datos($b, $this->cliente(2)))];
        $peticion = fn () => Request::create('/', 'POST', ['ids' => $ids]);
        $this->control()->quitarVarias($peticion(), $this->capa);
        $ocupa = $this->ligar($this->datos($a, $this->cliente(3)));

        $r = $this->control()->restaurarVarias($peticion(), $this->capa);
        $this->assertSame(200, $r->getStatusCode());
        $datos = $r->getData(true);
        $this->assertSame([$ids[0]], array_column($datos['rechazadas'], 'id'));
        $this->assertSame($ocupa, $datos['rechazadas'][0]['conflicto_con']);
        $this->assertEqualsCanonicalizing([$ocupa, $ids[1]], DB::table('mapared_devices_ports_connections')->where('layer_id', $this->capa)->pluck('id')->all());

        // Solo queda la que choca: 409 y nada cambia.
        $r = $this->control()->restaurarVarias($peticion(), $this->capa);
        $this->assertSame(409, $r->getStatusCode());
        $this->assertSame('El puerto 03 ya tiene un cliente.', $r->getData(true)['message']);
        $this->assertSame(2, $this->total());
    }

    public function test_deshacer_varias_no_mete_dos_veces_al_mismo_cliente(): void
    {
        $tarjeta = $this->cliente(1);
        $primera = $this->ligar($this->datos($this->puerto(), $tarjeta));
        $this->control()->destroy($primera);
        $segunda = $this->ligar($this->datos($this->puerto(), $tarjeta));
        $this->control()->destroy($segunda);

        $r = $this->control()->restaurarVarias(Request::create('/', 'POST', ['ids' => [$primera, $segunda]]), $this->capa)->getData(true);
        $this->assertSame('cliente_ocupado', $r['rechazadas'][0]['error_code']);
        $this->assertSame(1, $this->total());
    }
}
