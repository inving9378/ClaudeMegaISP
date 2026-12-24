<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #1246 — mapared:clientes-ficticios: dry-run no escribe, crear es idempotente y --borrar solo quita lo marcado. */
class ClientesFicticiosTest extends TestCase
{
    use DatabaseTransactions;

    private function sembrarCaja(): void
    {
        DB::table('users')->insert(['name' => 'SISTEMA PRUEBA', 'login_user' => 'sistema_prueba_1246', 'is_system' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('mapared_devices')->insert([
            'type' => 'drop', 'name' => 'CAJA PRUEBA', 'lat' => 19.5, 'lng' => -99.1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ficticios(): int
    {
        return DB::table('client_main_information')->where('email', 'like', '%@prueba.meganet.local')->count();
    }

    public function test_dry_run_no_escribe(): void
    {
        $this->sembrarCaja();
        $antes = DB::table('clients')->count();
        $this->artisan('mapared:clientes-ficticios', ['--cantidad' => 3, '--dry-run' => true])->assertExitCode(0);
        $this->assertSame($antes, DB::table('clients')->count());
        $this->assertSame(0, $this->ficticios());
    }

    public function test_crear_idempotente_y_borrar_solo_lo_marcado(): void
    {
        $this->sembrarCaja();
        $this->artisan('mapared:clientes-ficticios', ['--cantidad' => 3, '--sin-respaldo' => true])->assertExitCode(0);
        $this->assertSame(3, $this->ficticios());
        $this->artisan('mapared:clientes-ficticios', ['--cantidad' => 3, '--sin-respaldo' => true])->assertExitCode(0);
        $this->assertSame(3, $this->ficticios());
        $this->assertSame(3, DB::table('client_main_information')->whereNotNull('geodata')->where('user', 'like', 'fic\_%')->count());

        $this->artisan('mapared:clientes-ficticios', ['--borrar' => true, '--sin-respaldo' => true])->assertExitCode(0);
        $this->assertSame(0, $this->ficticios());
    }

    public function test_borrar_suelta_puertos_en_formato_nuevo_y_viejo_sin_tocar_clientes_reales(): void
    {
        // Ids explícitos: clients.id y cmi.id no deben coincidir por azar.
        // La base de pruebas puede no traer usuarios: clients.created_by no admite null.
        $uid = DB::table('users')->value('id') ?? DB::table('users')->insertGetId([
            'name' => 'SISTEMA PRUEBA', 'login_user' => 'sistema_prueba_3325', 'is_system' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $cliente = function (int $clientId, int $cmiId, string $name, ?string $email) use ($uid): void {
            DB::table('clients')->insert(['id' => $clientId, 'is_test_data' => $email ? 1 : 0, 'created_by' => $uid, 'updated_by' => $uid, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('client_main_information')->insert([
                'id' => $cmiId, 'client_id' => $clientId, 'name' => $name, 'email' => $email,
                'user' => 'prueba_3325_'.$cmiId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        };
        $cliente(9000001, 9100001, 'FICTICIO', 'fic_a@prueba.meganet.local');
        $cliente(9000002, 9100002, 'FICTICIO', 'fic_b@prueba.meganet.local');
        $cliente(9000003, 9100003, 'FICTICIO', 'fic_c@prueba.meganet.local');
        // Real (email NULL) cuyo cmi.id coincide con el clients.id del tercer ficticio.
        $cliente(9000009, 9000003, 'CLIENTE REAL', null);

        $disp = DB::table('mapared_devices')->insertGetId(['type' => 'client', 'name' => 'ONU PRUEBA', 'created_at' => now(), 'updated_at' => now()]);
        $puerto = fn (int $clientId) => DB::table('mapared_devices_ports')->insertGetId([
            'device_id' => $disp, 'client_id' => $clientId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $nuevo = $puerto(9100001);
        $viejo = $puerto(9000002);
        $real = $puerto(9000003);
        $de = fn (int $id) => DB::table('mapared_devices_ports')->where('id', $id)->value('client_id');

        $this->artisan('mapared:clientes-ficticios', ['--borrar' => true, '--dry-run' => true])
            ->expectsOutputToContain('puertos a desligar: 2')->assertExitCode(0);
        $this->assertEquals(9100001, $de($nuevo));

        $this->artisan('mapared:clientes-ficticios', ['--borrar' => true, '--sin-respaldo' => true])->assertExitCode(0);
        $this->assertNull($de($nuevo));
        $this->assertNull($de($viejo));
        $this->assertEquals(9000003, $de($real));
        $this->assertSame(0, $this->ficticios());
        $this->assertTrue(DB::table('clients')->where('id', 9000009)->exists());
    }

    public function test_crear_escribe_cmi_id_en_el_puerto_y_borrar_lo_suelta(): void
    {
        $this->sembrarCaja();
        $uid = DB::table('users')->value('id');
        // Fuerza que clients.id y cmi.id difieran: clients sube muy por encima de cmi.
        DB::table('clients')->insert(['id' => 8800000, 'is_test_data' => 1, 'created_by' => $uid, 'updated_by' => $uid, 'created_at' => now(), 'updated_at' => now()]);

        $disp = DB::table('mapared_devices')->insertGetId(['type' => 'client', 'name' => 'ONU F2', 'lat' => 19.5, 'lng' => -99.1, 'created_at' => now(), 'updated_at' => now()]);
        $puerto = DB::table('mapared_devices_ports')->insertGetId(['device_id' => $disp, 'created_at' => now(), 'updated_at' => now()]);
        $libres = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->where('d.type', 'client')->whereNull('p.client_id')->count();

        // Los puertos se ligan en orden de id: el nuestro es el último, así que se piden todos.
        $this->artisan('mapared:clientes-ficticios', ['--cantidad' => $this->ficticios() + $libres, '--sin-respaldo' => true])->assertExitCode(0);

        $valor = DB::table('mapared_devices_ports')->where('id', $puerto)->value('client_id');
        $cmi = DB::table('client_main_information')->where('id', $valor)->first();
        $this->assertNotNull($cmi, 'el puerto debe apuntar a un client_main_information.id');
        $this->assertStringEndsWith('@prueba.meganet.local', (string) $cmi->email);
        $this->assertNotEquals($cmi->client_id, $valor, 'cmi.id y clients.id deben diferir');

        $this->artisan('mapared:clientes-ficticios', ['--borrar' => true, '--sin-respaldo' => true])->assertExitCode(0);
        $this->assertNull(DB::table('mapared_devices_ports')->where('id', $puerto)->value('client_id'));
    }
}
