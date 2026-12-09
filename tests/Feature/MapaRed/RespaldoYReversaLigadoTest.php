<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\LigadoClientesLotesService;
use App\Modules\Addons\MapaRed\Services\RespaldoNomenclaturaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #2391 — respaldo previo, apply registrado y reversa del ligado por lotes. Datos sintéticos. */
class RespaldoYReversaLigadoTest extends TestCase
{
    use DatabaseTransactions;

    private int $capa;
    private int $splitter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $now = now();
        $admin = \App\Models\User::forceCreate(['name' => 'Prueba 2391', 'login_user' => 'prueba_2391', 'email' => 'prueba_2391@sistema.local', 'estado' => 'activo'])->id;
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-2391', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->capa = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'service_box', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'network', 'coords' => '[]', 'data' => '{}', 'text' => 'SINT-CAJA-2391', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->splitter = DB::table('mapared_devices')->insertGetId(['name' => 'SPL', 'type' => 'splitter', 'layer_id' => $this->capa]);
        DB::table('mapared_devices_ports')->insert(['name' => '1', 'type' => 'out', 'device_id' => $this->splitter]);
        $cid = DB::table('clients')->insertGetId(['created_by' => $admin, 'updated_by' => $admin, 'created_at' => $now, 'updated_at' => $now]);
        $cmi = DB::table('client_main_information')->insertGetId(['client_id' => $cid, 'user' => 'sint2391', 'estado' => 'Activo', 'name' => 'PRUEBA', 'created_at' => $now, 'updated_at' => $now]);
        $this->fila = DB::table('nomenclatures')->insertGetId(['name' => 'SINT2391:1', 'client_id' => null, 'mapared_layer_id' => $this->capa, 'created_at' => $now, 'updated_at' => $now]);
        $this->cid = $cid;
        DB::table('client_additional_information')->insert(['client_id' => $cid, 'box_nomenclator' => (string) $this->fila, 'created_at' => $now, 'updated_at' => $now]);
        $dev = DB::table('mapared_devices')->insertGetId(['name' => 'CLI', 'type' => 'client', 'layer_id' => $this->capa]);
        DB::table('mapared_devices_ports')->insert(['name' => null, 'type' => 'in', 'device_id' => $dev, 'client_id' => $cmi]);
    }

    private int $fila;
    private int $cid;

    private function conexiones(): int
    {
        return DB::table('mapared_devices_ports_connections')->where('layer_id', $this->capa)->count();
    }

    private function aplicar(): array
    {
        $svc = new LigadoClientesLotesService();

        return $svc->aplicar($svc->seleccionar($svc->limpios(), 10, 1)['lote']);
    }

    public function test_respaldo_aborta_si_la_carpeta_no_existe(): void
    {
        $r = (new RespaldoNomenclaturaService())->respaldar('/tmp/no-existe-2391-'.uniqid());
        $this->assertFalse($r['ok']);
        $this->assertNull($r['archivo']);
    }

    public function test_respaldo_escribe_un_volcado_con_las_cinco_tablas(): void
    {
        $dir = sys_get_temp_dir().'/resp2391-'.uniqid();
        mkdir($dir);
        $r = (new RespaldoNomenclaturaService())->respaldar($dir);
        $this->assertTrue($r['ok'], (string) $r['error']);
        $sql = (string) shell_exec('gzip -dc '.escapeshellarg($r['archivo']));
        foreach (RespaldoNomenclaturaService::TABLAS as $t) {
            $this->assertStringContainsString("CREATE TABLE `$t`", $sql);
        }
        array_map('unlink', glob("$dir/*"));
        rmdir($dir);
    }

    public function test_apply_registra_y_la_reversa_restaura_solo_lo_registrado_e_idempotente(): void
    {
        $r = $this->aplicar();
        $this->assertSame(1, $r['unidos']);
        $this->assertSame(1, $this->conexiones());
        $this->assertSame($this->cid, (int) DB::table('nomenclatures')->where('id', $this->fila)->value('client_id'));
        $ajena = DB::table('mapared_devices_ports_connections')->insertGetId(['from_type' => 'X', 'from_id' => 1, 'to_type' => 'X', 'to_id' => 2, 'layer_id' => $this->capa, 'from_element' => 'a', 'to_element' => 'b']);

        $this->app['env'] = 'local';
        $this->artisan('mapared:ligar-clientes-revertir', ['lote' => $r['lote']])->assertExitCode(0);
        $this->assertSame(1, $this->conexiones(), 'solo queda la conexión ajena');
        $this->assertTrue(DB::table('mapared_devices_ports_connections')->where('id', $ajena)->exists());
        $this->assertNull(DB::table('nomenclatures')->where('id', $this->fila)->value('client_id'));
        $this->assertSame(0, DB::table('mapared_ligado_registro')->where('lote', $r['lote'])->whereNull('revertido_at')->count());

        $this->artisan('mapared:ligar-clientes-revertir', ['lote' => $r['lote']])->expectsOutputToContain('Revertidas: 0')->assertExitCode(0);
        $this->assertTrue(DB::table('mapared_devices_ports_connections')->where('id', $ajena)->exists());
    }

    public function test_la_reversa_no_pisa_un_dueno_cambiado_despues(): void
    {
        $r = $this->aplicar();
        $u = \App\Models\User::where('login_user', 'prueba_2391')->value('id');
        $otro = DB::table('clients')->insertGetId(['created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('nomenclatures')->where('id', $this->fila)->update(['client_id' => $otro]);
        $this->app['env'] = 'local';
        $this->artisan('mapared:ligar-clientes-revertir', ['lote' => $r['lote']])->assertExitCode(0);
        $this->assertSame($otro, (int) DB::table('nomenclatures')->where('id', $this->fila)->value('client_id'));
    }

    public function test_apply_por_comando_aborta_sin_respaldo_y_no_escribe(): void
    {
        $this->app['env'] = 'local';
        $this->artisan('mapared:ligar-clientes-lotes', ['--aplicar' => true, '--respaldo-dir' => '/tmp/no-existe-2391-'.uniqid()])->assertExitCode(1);
        $this->assertSame(0, $this->conexiones());
        $this->assertSame(0, DB::table('mapared_ligado_registro')->count());
    }
}
