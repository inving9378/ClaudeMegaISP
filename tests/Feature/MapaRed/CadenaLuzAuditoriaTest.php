<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Console\CadenaLuzAuditarCommand;
use App\Modules\Addons\MapaRed\Jobs\CadenaLuzAuditarJob;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Services\CadenaLuzAuditoriaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #1655 — auditoría de la cadena de luz por PON. Datos sintéticos. Por nombre de archivo (megaisp_test). */
class CadenaLuzAuditoriaTest extends TestCase
{
    use DatabaseTransactions;

    private function nodo(string $id, string $tipo, ?string $padre, ?int $caja = null, array $extra = []): array
    {
        return array_merge(['id' => $id, 'tipo' => $tipo, 'padre' => $padre, 'caja_id' => $caja, 'etiqueta' => null, 'relacion' => null, 'sin_distancia' => null], $extra);
    }

    private function arbol(array $nodos, int $clientes = 0, bool $trunc = false): array
    {
        return ['puerto_id' => 7, 'origen' => ['olt' => 'OLT-GEN', 'puerto' => '3', 'tarjeta' => '2'], 'nodos' => $nodos, 'total_clientes' => $clientes, 'truncado' => $trunc];
    }

    public function test_clasifica_completa_parcial_y_sin_salida(): void
    {
        $svc = app(CadenaLuzAuditoriaService::class);
        $pon = $this->nodo('n1', 'olt_pon', null);

        $completa = $svc->resumirArbol($this->arbol([
            $pon, $this->nodo('n2', 'tramo', 'n1', null, ['sin_distancia' => false]),
            $this->nodo('n3', 'splitter', 'n2', 10, ['relacion' => '1:8']),
            $this->nodo('n4', 'puerto_cliente', 'n3', 10),
        ], 1));
        $this->assertSame('completa', $completa['estado']);
        $this->assertSame(1, $completa['cajas']);

        $parcial = $svc->resumirArbol($this->arbol([
            $pon, $this->nodo('n2', 'tramo', 'n1', null, ['sin_distancia' => true]),
            $this->nodo('n3', 'splitter', 'n2', 10),
            $this->nodo('n4', 'tramo', 'n3', null, ['sin_distancia' => true]),
            $this->nodo('n5', 'empalme', 'n4', null),
        ], 0));
        $this->assertSame('parcial', $parcial['estado']);
        $this->assertSame(2, $parcial['tramos_sin_distancia']);
        $this->assertSame(1, $parcial['splitters_sin_relacion']);
        $this->assertSame(1, $parcial['hojas_sin_cliente']);
        $this->assertSame(10, $parcial['cortes'][0]['caja_id']); // la caja del ancestro más cercano

        $sin = $svc->resumirArbol($this->arbol([$pon]));
        $this->assertSame('sin_salida', $sin['estado']);

        $trunc = $svc->resumirArbol($this->arbol([$pon, $this->nodo('n2', 'puerto_cliente', 'n1')], 1, true));
        $this->assertSame('parcial', $trunc['estado']);

        // Llega a un cliente y además tiene una rama que termina sin cliente (salida libre): cuenta como completa,
        // con la rama sin cliente contada aparte.
        $conRamaLibre = $svc->resumirArbol($this->arbol([
            $pon, $this->nodo('n2', 'splitter', 'n1', 10, ['relacion' => '1:8']),
            $this->nodo('n3', 'puerto_cliente', 'n2', 10),
            $this->nodo('n4', 'tramo', 'n2', null, ['sin_distancia' => true]),
        ], 1));
        $this->assertSame('completa', $conRamaLibre['estado']);
        $this->assertSame(1, $conRamaLibre['hojas_sin_cliente']);
    }

    public function test_auditar_desde_la_base_y_orden_de_peor_a_mejor(): void
    {
        $now = now()->toDateTimeString();
        $oltId = DB::table('olts')->insertGetId(['name' => 'OLT PRUEBA', 'olt_hardware_version' => 'M', 'created_at' => $now, 'updated_at' => $now]);
        $site = DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => 'site', 'text' => 'SITE-GEN', 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 0, 'lng' => 0]);
        $dev = DB::table('mapared_devices')->insertGetId(['name' => 'OLT-GEN', 'type' => 'olt', 'layer_id' => $site, 'olt_id' => $oltId]);
        $pon = DB::table('mapared_devices_ports')->insertGetId(['name' => '1', 'type' => 'out', 'device_id' => $dev, 'card' => '1']);

        $svc = app(CadenaLuzAuditoriaService::class);
        $puertos = $svc->puertosPon($dev);
        $this->assertSame([['puerto_id' => $pon, 'olt_id' => $dev]], $puertos);
        $filas = $svc->auditar($puertos);
        $this->assertSame('sin_salida', $filas[0]['estado']);
        $this->assertSame('SITE-GEN', $filas[0]['site']);
        $this->assertSame(['completa' => 0, 'parcial' => 0, 'sin_salida' => 1, 'total' => 1], $svc->totales($filas));
    }

    public function test_endpoint_404_sin_archivo_y_200_con_archivo(): void
    {
        Storage::fake('local');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'mapa_red_view', 'guard_name' => 'web']);
        $u = User::forceCreate(['name' => 'Prueba cadena luz', 'login_user' => 'prueba_cadena_luz', 'email' => 'prueba_cadena_luz@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo('mapa_red_view');

        $this->actingAs($u)->getJson('/mapa-red/api/luz/cadena-auditoria')->assertOk()->assertJsonPath('disponible', false)->assertJsonMissingPath('comando')->assertJsonPath('en_curso', null);

        Storage::disk('local')->put(CadenaLuzAuditarCommand::ARCHIVO, json_encode(['calculado_en' => '2026-11-18T10:00:00-06:00', 'totales' => ['total' => 0], 'filas' => []]));
        $this->actingAs($u)->getJson('/mapa-red/api/luz/cadena-auditoria')->assertOk()->assertJsonPath('calculado_en', '2026-11-18T10:00:00-06:00');
    }

    /** #2667 — «Correr auditoría ahora»: lanza el job en segundo plano, una corrida a la vez, y el tramo final publica el resultado. */
    public function test_correr_desde_pantalla_encola_y_publica(): void
    {
        Storage::fake('local');
        \Illuminate\Support\Facades\Queue::fake();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'mapa_red_view', 'guard_name' => 'web']);
        $u = User::forceCreate(['name' => 'Prueba correr luz', 'login_user' => 'prueba_correr_luz', 'email' => 'prueba_correr_luz@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo('mapa_red_view');

        $this->actingAs($u)->postJson('/mapa-red/api/luz/cadena-auditoria/correr')->assertStatus(202)->assertJsonPath('en_curso.hechos', 0);
        \Illuminate\Support\Facades\Queue::assertPushed(CadenaLuzAuditarJob::class, 1);
        $this->actingAs($u)->postJson('/mapa-red/api/luz/cadena-auditoria/correr')->assertStatus(409);
        $this->actingAs($u)->getJson('/mapa-red/api/luz/cadena-auditoria')->assertOk()->assertJsonPath('disponible', false)->assertJsonPath('en_curso.hechos', 0);

        // Tramo final con un servicio sin PON: publica el resultado y limpia el avance.
        $corrida = CadenaLuzAuditarJob::progreso()['corrida'];
        $svc = $this->partialMock(CadenaLuzAuditoriaService::class, fn ($m) => $m->shouldReceive('puertosPon')->andReturn([]));
        (new CadenaLuzAuditarJob($corrida, 0))->handle($svc);
        $this->assertNull(CadenaLuzAuditarJob::progreso());
        $this->actingAs($u)->getJson('/mapa-red/api/luz/cadena-auditoria')->assertOk()->assertJsonPath('disponible', true)->assertJsonPath('totales.total', 0)->assertJsonPath('en_curso', null);
    }
}
