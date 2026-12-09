<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\LigadoClientesLotesService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #2390 — ligado por lotes (simulación por defecto, selección, lotes, exclusiones, registro). Datos sintéticos. */
class LigarClientesLotesTest extends TestCase
{
    use DatabaseTransactions;

    private int $capa;
    private int $salidas = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->admin = \App\Models\User::forceCreate(['name' => 'Prueba 2390', 'login_user' => 'prueba_2390', 'email' => 'prueba_2390@sistema.local', 'estado' => 'activo'])->id;
        $now = now();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-2390', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->capa = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'service_box', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'network', 'coords' => '[]', 'data' => '{}', 'text' => 'SINT-CAJA-2390', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->splitter = DB::table('mapared_devices')->insertGetId(['name' => 'SPL', 'type' => 'splitter', 'layer_id' => $this->capa]);
    }

    private int $splitter;
    private int $admin;

    /** Cliente limpio: fila del catálogo «:N» con dueño, ficha que apunta a ella, equipo en la bandeja y salida N libre. */
    private function limpio(int $n, string $estado = 'Activo', bool $enBandeja = true): array
    {
        $now = now();
        DB::table('mapared_devices_ports')->insert(['name' => (string) $n, 'type' => 'out', 'device_id' => $this->splitter]);
        $cid = DB::table('clients')->insertGetId(['created_by' => $this->admin, 'updated_by' => $this->admin, 'created_at' => $now, 'updated_at' => $now]);
        $cmi = DB::table('client_main_information')->insertGetId(['client_id' => $cid, 'user' => 'sint2390_'.$n, 'estado' => $estado, 'name' => 'PRUEBA', 'created_at' => $now, 'updated_at' => $now]);
        $fila = DB::table('nomenclatures')->insertGetId(['name' => "SINT2390:$n", 'client_id' => $cid, 'mapared_layer_id' => $this->capa, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('client_additional_information')->insert(['client_id' => $cid, 'box_nomenclator' => (string) $fila, 'created_at' => $now, 'updated_at' => $now]);
        if ($enBandeja) {
            $dev = DB::table('mapared_devices')->insertGetId(['name' => 'CLI', 'type' => 'client', 'layer_id' => $this->capa]);
            DB::table('mapared_devices_ports')->insert(['name' => null, 'type' => 'in', 'device_id' => $dev, 'client_id' => $cmi]);
        }

        return ['cid' => $cid, 'fila' => $fila];
    }

    private function conexiones(): int
    {
        return DB::table('mapared_devices_ports_connections')->where('layer_id', $this->capa)->count();
    }

    public function test_simulacion_no_escribe_y_lista_solo_activos(): void
    {
        $a = $this->limpio(1);
        $this->limpio(2, 'Bloqueado');
        $this->limpio(3, 'Inactivo');

        $this->artisan('mapared:ligar-clientes-lotes')->expectsOutputToContain('SIMULACIÓN')->assertExitCode(0);
        $this->assertSame(0, $this->conexiones());
        $this->assertSame(0, DB::table('mapared_ligado_registro')->count());

        $svc = new LigadoClientesLotesService();
        $limpios = $svc->limpios();
        $this->assertCount(3, $limpios);
        $this->assertSame([$a['fila']], array_column($svc->seleccionar($limpios, 10, 1)['lote'], 'fila'));
    }

    public function test_estados_exclusiones_lotes_y_tope(): void
    {
        $x = [];
        for ($i = 1; $i <= 5; $i++) {
            $x[$i] = $this->limpio($i);
        }
        $this->limpio(6, 'Bloqueado');
        $this->limpio(7, 'Inactivo');
        $svc = new LigadoClientesLotesService();
        $l = $svc->limpios();

        $this->assertSame(5, $svc->seleccionar($l, 10, 1)['total']);
        $this->assertSame(6, $svc->seleccionar($l, 10, 1, [], true)['total']);
        $this->assertSame(7, $svc->seleccionar($l, 10, 1, [], true, true)['total']);
        $this->assertSame(4, $svc->seleccionar($l, 10, 1, [$x[2]['cid']])['total']);

        $p1 = $svc->seleccionar($l, 2, 1);
        $p3 = $svc->seleccionar($l, 2, 3);
        $this->assertSame(3, $p1['lotes']);
        $this->assertCount(2, $p1['lote']);
        $this->assertCount(1, $p3['lote']);
        $this->assertSame(60, $svc->seleccionar($l, 60, 1)['tamano'] === 50 ? 60 : 0, 'el tope duro baja a 50');
        $this->assertSame(60, $svc->seleccionar($l, 60, 1, [], false, false, true)['tamano']);
    }

    public function test_no_son_limpios_puerto_ocupado_y_cliente_sin_ficha_consistente(): void
    {
        $a = $this->limpio(1);
        $b = $this->limpio(2);
        // La salida 1 ya tiene a otro cliente unido; la ficha del cliente 2 apunta a otra fila.
        $otro = DB::table('mapared_devices')->insertGetId(['name' => 'CLI', 'type' => 'client', 'layer_id' => $this->capa]);
        $pOtro = DB::table('mapared_devices_ports')->insertGetId(['name' => null, 'type' => 'in', 'device_id' => $otro, 'client_id' => 9190001]);
        $salida1 = DB::table('mapared_devices_ports')->where('device_id', $this->splitter)->where('name', '1')->value('id');
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => 'App\Modules\Addons\MapaRed\Models\MapaRedDevicePort', 'from_id' => $salida1, 'to_type' => 'App\Modules\Addons\MapaRed\Models\MapaRedDevicePort', 'to_id' => $pOtro, 'layer_id' => $this->capa, 'from_element' => 'a', 'to_element' => 'b']);
        DB::table('client_additional_information')->where('client_id', $b['cid'])->update(['box_nomenclator' => '999999999']);

        $this->assertSame([], (new LigadoClientesLotesService())->limpios());
    }

    public function test_aplicar_une_registra_y_no_repite(): void
    {
        $a = $this->limpio(1);
        $b = $this->limpio(2, 'Activo', false); // sin equipo en la bandeja: se omite
        $svc = new LigadoClientesLotesService();
        $lote = $svc->seleccionar($svc->limpios(), 10, 1)['lote'];

        $r = $svc->aplicar($lote);
        $this->assertSame(1, $r['unidos']);
        $this->assertSame('sin_poner_en_caja', $r['omitidos'][$b['fila']]);
        $this->assertSame(1, $this->conexiones());
        $this->assertSame(1, DB::table('mapared_ligado_registro')->where('lote', $r['lote'])->where('accion', 'conexion_creada')->count());

        // Ya unido: deja de ser limpio y una segunda corrida no duplica.
        $this->assertArrayNotHasKey($a['fila'], $svc->limpios());
        $svc->aplicar($lote);
        $this->assertSame(1, $this->conexiones());
    }

    public function test_aplicar_anota_dueno_cuando_la_fila_no_lo_tenia(): void
    {
        $a = $this->limpio(1);
        DB::table('nomenclatures')->where('id', $a['fila'])->update(['client_id' => null]);
        $svc = new LigadoClientesLotesService();
        $lote = $svc->seleccionar($svc->limpios(), 10, 1)['lote'];
        $this->assertTrue($lote[0]['dueno']);

        $r = $svc->aplicar($lote);
        $this->assertSame(1, $r['unidos']);
        $this->assertSame($a['cid'], (int) DB::table('nomenclatures')->where('id', $a['fila'])->value('client_id'));
        $this->assertSame(1, DB::table('mapared_ligado_registro')->where('lote', $r['lote'])->where('accion', 'dueno_anotado')->count());
    }

    /** #2399 — con --poner-en-caja se crea el equipo en la bandeja, se une y la reversa lo borra. */
    public function test_poner_en_caja_crea_equipo_une_y_revierte(): void
    {
        $b = $this->limpio(2, 'Activo', false);
        $svc = new LigadoClientesLotesService();
        $lote = $svc->seleccionar($svc->limpios(), 10, 1)['lote'];
        $this->assertFalse($lote[0]['en_caja']);
        $equipos = DB::table('mapared_devices')->where('layer_id', $this->capa)->where('type', 'client')->count();

        $r = $svc->aplicar($lote, true);
        $this->assertSame(1, $r['unidos']);
        $this->assertSame(1, $r['puestos']);
        $this->assertSame($equipos + 1, DB::table('mapared_devices')->where('layer_id', $this->capa)->where('type', 'client')->count());
        $this->assertSame(1, $this->conexiones());
        $this->assertSame(1, DB::table('mapared_ligado_registro')->where('lote', $r['lote'])->where('accion', 'equipo_creado')->count());

        $this->app['env'] = 'local'; // la reversa solo corre en dev
        $this->artisan('mapared:ligar-clientes-revertir', ['lote' => $r['lote']])->assertExitCode(0);
        $this->assertSame(0, $this->conexiones());
        $this->assertSame($equipos, DB::table('mapared_devices')->where('layer_id', $this->capa)->where('type', 'client')->count());
    }
}
