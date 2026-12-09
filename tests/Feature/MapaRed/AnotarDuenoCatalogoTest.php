<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #2392 — anotar dueño en el catálogo (simulación por defecto, solo ya unidos, reversible). Datos sintéticos. */
class AnotarDuenoCatalogoTest extends TestCase
{
    use DatabaseTransactions;

    private int $capa;
    private int $splitter;
    private int $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->admin = \App\Models\User::forceCreate(['name' => 'Prueba 2392', 'login_user' => 'prueba_2392', 'email' => 'prueba_2392@sistema.local', 'estado' => 'activo'])->id;
        $now = now();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-2392', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->capa = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'service_box', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'network', 'coords' => '[]', 'data' => '{}', 'text' => 'SINT-CAJA-2392', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->splitter = DB::table('mapared_devices')->insertGetId(['name' => 'SPL', 'type' => 'splitter', 'layer_id' => $this->capa]);
    }

    /** Cliente con ficha → fila sin dueño; $unido=true lo une a la salida $unidoA (por omisión $n). */
    private function cliente(int $n, bool $unido = true, ?int $unidoA = null): array
    {
        $now = now();
        $salida = DB::table('mapared_devices_ports')->insertGetId(['name' => (string) ($unidoA ?? $n), 'type' => 'out', 'device_id' => $this->splitter]);
        $cid = DB::table('clients')->insertGetId(['created_by' => $this->admin, 'updated_by' => $this->admin, 'created_at' => $now, 'updated_at' => $now]);
        $cmi = DB::table('client_main_information')->insertGetId(['client_id' => $cid, 'user' => 'sint2392_'.$n, 'estado' => 'Activo', 'name' => 'PRUEBA', 'created_at' => $now, 'updated_at' => $now]);
        $fila = DB::table('nomenclatures')->insertGetId(['name' => "SINT2392:$n", 'mapared_layer_id' => $this->capa, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('client_additional_information')->insert(['client_id' => $cid, 'box_nomenclator' => (string) $fila, 'created_at' => $now, 'updated_at' => $now]);
        $dev = DB::table('mapared_devices')->insertGetId(['name' => 'CLI', 'type' => 'client', 'layer_id' => $this->capa]);
        $entrada = DB::table('mapared_devices_ports')->insertGetId(['name' => null, 'type' => 'in', 'device_id' => $dev, 'client_id' => $cmi]);
        if ($unido) {
            DB::table('mapared_devices_ports_connections')->insert([
                'from_type' => MapaRedDevicePort::class, 'from_id' => $salida, 'from_input' => 0, 'from_element' => 's'.$salida,
                'to_type' => MapaRedDevicePort::class, 'to_id' => $entrada, 'to_input' => 0, 'to_element' => 'c'.$entrada,
                'connection_type' => 'port-to-port', 'type' => 'default', 'width' => 4, 'animate' => 'default', 'layer_id' => $this->capa,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        return ['cid' => $cid, 'fila' => $fila];
    }

    private function dueno(int $fila): ?int
    {
        $v = DB::table('nomenclatures')->where('id', $fila)->value('client_id');

        return $v === null ? null : (int) $v;
    }

    public function test_simulacion_no_escribe(): void
    {
        $this->app['env'] = 'local';
        $a = $this->cliente(1);
        $this->artisan('mapared:anotar-dueno-catalogo')->expectsOutputToContain('SIMULACIÓN')->assertExitCode(0);
        $this->assertNull($this->dueno($a['fila']));
        $this->assertSame(0, DB::table('mapared_ligado_registro')->count());
    }

    public function test_solo_ya_unidos_al_puerto_correcto_y_exclusion(): void
    {
        $ok = $this->cliente(1);
        $sinUnir = $this->cliente(2, false);
        $otro = $this->cliente(3, true, 9); // unido a la salida 9, no a la 3
        $excl = $this->cliente(4);
        $svc = new \App\Modules\Addons\MapaRed\Services\AnotarDuenoCatalogoService();
        $this->assertEqualsCanonicalizing([$ok['fila'], $excl['fila']], array_keys($svc->candidatos()));

        $cand = array_filter($svc->candidatos(), fn ($c) => $c['client_id'] !== $excl['cid']);
        $svc->aplicar($cand);
        $this->assertSame($ok['cid'], $this->dueno($ok['fila']));
        foreach ([$sinUnir, $otro, $excl] as $x) {
            $this->assertNull($this->dueno($x['fila']));
        }
    }

    public function test_registra_y_se_revierte(): void
    {
        $a = $this->cliente(1);
        $conex = DB::table('mapared_devices_ports_connections')->count();
        (new \App\Modules\Addons\MapaRed\Services\AnotarDuenoCatalogoService())->aplicar((new \App\Modules\Addons\MapaRed\Services\AnotarDuenoCatalogoService())->candidatos());
        $reg = DB::table('mapared_ligado_registro')->where('accion', 'dueno_anotado')->first();
        $this->assertNotNull($reg);
        $this->assertSame($conex, DB::table('mapared_devices_ports_connections')->count());

        $this->app['env'] = 'local';
        $this->artisan('mapared:ligar-clientes-revertir', ['lote' => $reg->lote])->assertExitCode(0);
        $this->assertNull($this->dueno($a['fila']));
    }
}
