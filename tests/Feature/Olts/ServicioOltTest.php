<?php

namespace Tests\Feature\Olts;

use App\Models\User;
use App\Modules\Addons\GestionRed\Models\OltAccion;
use App\Modules\Addons\GestionRed\Models\OltOnu;
use App\Modules\Addons\GestionRed\Olt\Contratos\ConectorOlt;
use App\Modules\Addons\GestionRed\Olt\Jobs\EjecutarAccionOlt;
use App\Modules\Addons\GestionRed\Olt\ResultadoOlt;
use App\Modules\Addons\GestionRed\Olt\ServicioOlt;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #2074 — servicio de OLT de MegaISP con un conector falso (sin red): paginación y filtros en el
 * servidor, «actualizado hace…» y cola de acciones con reintentos y bitácora. Datos sintéticos en
 * transacción; correr SOLO por nombre de archivo (megaisp_test).
 */
class ServicioOltTest extends TestCase
{
    use DatabaseTransactions;

    private ConectorFalso $conector;
    private int $olt;
    private int $otraOlt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        // La cola corre en el acto aunque el entorno traiga otra conexión configurada.
        config(['queue.default' => 'sync']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->conector = new ConectorFalso();
        $this->app->instance(ConectorOlt::class, $this->conector);

        DB::table('olt_onus')->delete();
        $this->olt = DB::table('olts')->insertGetId(['name' => 'OLT UNO']);
        $this->otraOlt = DB::table('olts')->insertGetId(['name' => 'OLT DOS']);

        $this->onu('PRUEBA0001', ['status' => 'Online', 'signal' => 'Very good', 'signal_1490' => '-19.5', 'signal_1310' => '3.0', 'odb_name' => 'CAJA A', 'last_synced_at' => '2026-01-01 10:00:00',
            'service_ports' => json_encode([['vlan' => '100', 'svlan' => '', 'upload_speed' => 'S10', 'download_speed' => 'B10']])]);
        $this->onu('PRUEBA0002', ['status' => 'LOS', 'signal' => '-', 'last_synced_at' => '2026-01-01 12:00:00']);
        $this->onu('PRUEBA0003', ['status' => 'Power fail', 'signal' => 'Critical']);
        $this->onu('PRUEBA0004', ['status' => 'Online', 'administrative_status' => 'Disabled']);
        $this->onu('PRUEBA0005', ['status' => 'Offline', 'olt_id' => $this->otraOlt, 'olt_name' => 'OLT DOS']);
    }

    private function onu(string $serie, array $datos = []): int
    {
        return DB::table('olt_onus')->insertGetId($datos + [
            'sn' => $serie, 'unique_external_id' => "ext-{$serie}", 'name' => "Equipo {$serie}", 'olt_id' => $this->olt,
            'olt_name' => 'OLT UNO', 'board' => '1', 'port' => '2', 'onu' => '1', 'administrative_status' => 'Enabled',
            'password' => null,
        ]);
    }

    private function servicio(): ServicioOlt
    {
        return app(ServicioOlt::class);
    }

    private function porSerie(string $serie): OltOnu
    {
        return OltOnu::where('sn', $serie)->firstOrFail();
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba OLT', 'login_user' => "prueba_servicio_olt_{$n}", 'email' => "prueba_servicio_olt_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    public function test_el_tablero_reparte_por_estado_y_senal_y_describe_las_olts(): void
    {
        DB::table('olts')->where('id', $this->olt)->update(['uptime' => '31 days, 12:48', 'env_temp' => "48\u{00B0}C"]);
        DB::table('olt_unconfigured_onus')->delete();
        DB::table('olt_unconfigured_onus')->insert(['sn' => 'NUEVA0001', 'olt_id' => $this->olt, 'board' => 1, 'port' => 1]);
        DB::table('olt_interruption_pons')->delete();
        DB::table('olt_interruption_pons')->insert([
            'olt_id' => $this->olt, 'board' => 1, 'port' => 2, 'cause' => 'LOS', 'total_onus' => 4,
            'los_count' => 3, 'power_count' => 0, 'last_synced_at' => '2026-01-01 12:00:00',
        ]);

        $r = $this->servicio()->tablero();

        $this->assertSame(5, $r['onus']['total']);
        $this->assertSame(1, $r['onus']['estados']['en_linea']);
        $this->assertSame(['buena' => 1, 'advertencia' => 0, 'critica' => 1, 'sin_dato' => 3], $r['senales']);
        $this->assertSame(1, $r['sin_configurar']);
        $olt = collect($r['olts'])->firstWhere('id', $this->olt);
        $this->assertSame(31 * 86400 + 12 * 3600 + 48 * 60, $olt['encendida_segundos']);
        $this->assertSame(48.0, $olt['temperatura']);
        $this->assertSame([4, 1], [$olt['onus'], $olt['onus_en_linea']]);
        $this->assertSame('OLT UNO', $r['puertos_con_problemas']['filas'][0]['olt_nombre']);

        $this->assertSame('corte', $r['puertos_con_problemas']['filas'][0]['causa_estado']);

        $otra = $this->servicio()->tablero($this->otraOlt);
        $this->assertSame(1, $otra['onus']['total']);
        $this->assertSame(0, $otra['sin_configurar']);
        $this->assertSame([], $otra['puertos_con_problemas']['filas']);
        $this->assertNull(collect($otra['olts'])->firstWhere('id', $this->otraOlt)['temperatura']);
        $this->assertGreaterThanOrEqual(2, count($otra['olts']), 'La lista de OLTs no se filtra: es el selector');
    }

    public function test_el_listado_usa_nombres_de_megaisp_y_no_expone_credenciales(): void
    {
        $fila = $this->servicio()->listarOnus(buscar: 'PRUEBA0001')['filas'][0];

        $this->assertSame('en_linea', $fila['estado']);
        $this->assertSame('buena', $fila['senal']);
        $this->assertSame(-19.5, $fila['rx_dbm']);
        $this->assertNull($fila['tx_dbm'], 'Una potencia positiva no es una lectura válida');
        $this->assertSame(['100'], $fila['vlans']);
        $this->assertSame('CAJA A', $fila['caja']);
        $this->assertArrayNotHasKey('password', $fila);
        $this->assertArrayNotHasKey('username', $fila);
    }

    public function test_el_resumen_reparte_por_estado_y_no_cambia_al_filtrar_por_estado(): void
    {
        $r = $this->servicio()->listarOnus(['estado' => 'corte']);

        $this->assertSame(1, $r['total']);
        $this->assertSame('PRUEBA0002', $r['filas'][0]['numero_serie']);
        $this->assertSame(5, $r['resumen']['total']);
        $this->assertSame(
            ['en_linea' => 1, 'corte' => 1, 'sin_energia' => 1, 'fuera_de_linea' => 1, 'deshabilitada' => 1, 'desconocido' => 0],
            $r['resumen']['estados']
        );
    }

    public function test_filtros_combinados_se_resuelven_en_el_servidor(): void
    {
        $series = fn (array $f) => array_column($this->servicio()->listarOnus($f)['filas'], 'numero_serie');

        $this->assertSame(['PRUEBA0005'], $series(['olt' => [$this->otraOlt]]));
        $this->assertSame(['PRUEBA0001'], $series(['caja' => 'CAJA A']));
        $this->assertSame(['PRUEBA0001'], $series(['vlan' => ['100']]));
        $this->assertSame(['PRUEBA0001'], $series(['subida' => 'S10']));
        $this->assertSame(['PRUEBA0003'], $series(['senal' => 'critica']));
        $this->assertSame(['PRUEBA0004'], $series(['estado' => 'deshabilitada']));
        $this->assertSame(['PRUEBA0001', 'PRUEBA0002'], $series(['estado' => ['en_linea', 'corte']]));
        $this->assertSame([], $series(['estado' => 'no_existe']));
    }

    public function test_pagina_y_ordena_en_el_servidor(): void
    {
        for ($i = 10; $i < 22; $i++) {
            $this->onu("PRUEBA00{$i}");
        }
        $r = $this->servicio()->listarOnus(orden: 'numero_serie', descendente: true, pagina: 2, porPagina: 10);

        $this->assertSame(17, $r['total']);
        $this->assertCount(7, $r['filas']);
        // La primera página (descendente) va de 0021 a 0012; la segunda sigue en 0011.
        $this->assertSame(
            ['PRUEBA0011', 'PRUEBA0010', 'PRUEBA0005', 'PRUEBA0004', 'PRUEBA0003', 'PRUEBA0002', 'PRUEBA0001'],
            array_column($r['filas'], 'numero_serie')
        );
        // Un orden fuera de la lista no llega a la consulta.
        $this->assertSame(17, $this->servicio()->listarOnus(orden: 'password')['total']);
    }

    public function test_la_busqueda_trata_los_comodines_como_texto(): void
    {
        $this->assertSame(0, $this->servicio()->listarOnus(buscar: '%')['total']);
        $this->assertSame(1, $this->servicio()->listarOnus(buscar: '0003')['total']);
    }

    public function test_informa_el_origen_y_la_ultima_sincronizacion(): void
    {
        $r = $this->servicio()->listarOnus();

        $this->assertSame('Conector falso', $r['origen']);
        $this->assertStringStartsWith('2026-01-01T12:00:00', $r['sincronizado_en']);
        $this->assertSame([], $this->conector->llamadas, 'Listar lee la copia local: no llama al origen');
    }

    public function test_las_listas_de_filtros_traen_conteo_y_respetan_los_demas_filtros(): void
    {
        $olts = $this->servicio()->opcionesFiltro('olt');
        $this->assertSame(['OLT DOS' => 1, 'OLT UNO' => 4], array_column($olts, 'total', 'etiqueta'));
        $this->assertSame([], $this->servicio()->opcionesFiltro('caja', ['olt' => $this->otraOlt]));
        $this->assertSame([['valor' => '100', 'etiqueta' => '100', 'total' => 1]], $this->servicio()->opcionesFiltro('vlan'));
        $this->expectException(\InvalidArgumentException::class);
        $this->servicio()->opcionesFiltro('password');
    }

    public function test_solicitar_una_accion_la_registra_y_la_encola_sin_duplicar(): void
    {
        Bus::fake();
        $onu = $this->porSerie('PRUEBA0001');

        $a = $this->servicio()->solicitarAccion('reiniciar', $onu, [], 77);
        $b = $this->servicio()->solicitarAccion('reiniciar', $onu, [], 77);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(OltAccion::PENDIENTE, $a->estado);
        $this->assertSame(77, (int) $a->solicitada_por);
        Bus::assertDispatchedTimes(EjecutarAccionOlt::class, 1);
    }

    public function test_con_la_red_en_solo_lectura_queda_bloqueada_y_nada_sale(): void
    {
        Bus::fake();
        $this->conector->escribe = false;

        $accion = $this->servicio()->solicitarAccion('reiniciar', $this->porSerie('PRUEBA0001'));

        $this->assertSame(OltAccion::BLOQUEADA, $accion->estado);
        Bus::assertNothingDispatched();
        $this->assertSame([], $this->conector->llamadas);
    }

    public function test_reintenta_un_fallo_de_red_y_termina_completada(): void
    {
        Bus::fake();
        $accion = $this->servicio()->solicitarAccion('reiniciar', $this->porSerie('PRUEBA0001'));
        $this->conector->resultados = [ResultadoOlt::fallo('sin respuesta', true), ResultadoOlt::exito()];

        try {
            (new EjecutarAccionOlt($accion->id))->handle($this->servicio());
            $this->fail('El fallo reintentable debe devolver el trabajo a la cola');
        } catch (\RuntimeException) {
            $this->assertSame(OltAccion::PENDIENTE, $accion->refresh()->estado);
            $this->assertSame(1, $accion->intentos);
        }
        (new EjecutarAccionOlt($accion->id))->handle($this->servicio());

        $this->assertSame(OltAccion::COMPLETADA, $accion->refresh()->estado);
        $this->assertSame(2, $accion->intentos);
        $this->assertCount(2, $this->conector->llamadas);
    }

    public function test_agotados_los_intentos_o_rechazada_queda_fallida(): void
    {
        Bus::fake();
        $accion = $this->servicio()->solicitarAccion('reiniciar', $this->porSerie('PRUEBA0001'));
        $this->conector->resultados = array_fill(0, 3, ResultadoOlt::fallo('sin respuesta', true));
        for ($i = 0; $i < 3; $i++) {
            try {
                (new EjecutarAccionOlt($accion->id))->handle($this->servicio());
            } catch (\RuntimeException) {
            }
        }
        $this->assertSame(OltAccion::FALLIDA, $accion->refresh()->estado);
        $this->assertSame(3, $accion->intentos);

        $rechazada = $this->servicio()->solicitarAccion('reiniciar', $this->porSerie('PRUEBA0002'));
        $this->conector->resultados = [ResultadoOlt::fallo('ONU inexistente')];
        (new EjecutarAccionOlt($rechazada->id))->handle($this->servicio());
        $this->assertSame(OltAccion::FALLIDA, $rechazada->refresh()->estado);
        $this->assertSame('ONU inexistente', $rechazada->mensaje);
    }

    public function test_cambiar_perfil_actualiza_la_copia_local_y_guarda_los_parametros_cifrados(): void
    {
        $onu = $this->porSerie('PRUEBA0001');

        // La cola de pruebas es síncrona: la acción se ejecuta al solicitarla.
        $accion = $this->servicio()->solicitarAccion('cambiar_perfil', $onu, ['perfil_subida' => 'S50', 'perfil_bajada' => 'B50']);

        $this->assertSame(OltAccion::COMPLETADA, $accion->estado);
        $this->assertSame('B50', $onu->refresh()->service_ports[0]['download_speed']);
        $this->assertStringNotContainsString('B50', DB::table('olt_acciones')->where('id', $accion->id)->value('parametros'));
        $this->assertArrayNotHasKey('parametros', $accion->toArray());
    }

    public function test_autorizar_agrega_la_onu_a_la_copia_y_la_quita_de_las_desconfiguradas(): void
    {
        DB::table('olt_unconfigured_onus')->insert(['sn' => 'PRUEBA0099', 'olt_id' => $this->olt, 'board' => 1, 'port' => 2]);
        $this->conector->resultados = [ResultadoOlt::exito('ONU autorizada.', [
            'sn' => 'PRUEBA0099', 'unique_external_id' => 'ext-99', 'olt_id' => $this->olt, 'status' => 'Online',
        ])];

        $accion = $this->servicio()->solicitarAccion('autorizar', null, ['numero_serie' => 'PRUEBA0099', 'olt' => $this->olt]);

        $this->assertSame(OltAccion::COMPLETADA, $accion->estado);
        $this->assertSame($this->porSerie('PRUEBA0099')->id, (int) $accion->onu_id);
        $this->assertFalse(DB::table('olt_unconfigured_onus')->where('sn', 'PRUEBA0099')->exists());
    }

    public function test_los_endpoints_respetan_los_permisos_y_dejan_quien_pidio_la_accion(): void
    {
        $id = $this->porSerie('PRUEBA0001')->id;
        $lector = $this->usuario(['olt_view']);
        $this->actingAs($lector);

        $this->postJson('/olts/servicio/onus', ['filtros' => ['estado' => 'en_linea']])->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('origen', 'Conector falso');
        $this->postJson('/olts/servicio/onus/filtros/olt')->assertOk()->assertJsonCount(2);
        $this->postJson('/olts/servicio/onus/filtros/password')->assertStatus(422);
        $this->postJson("/olts/servicio/onus/{$id}/reiniciar")->assertStatus(403);
        $this->postJson('/olts/servicio/onus/sincronizar')->assertStatus(403);
        $this->assertSame(0, OltAccion::count());

        $operador = $this->usuario(['olt_view', 'onu_reboot']);
        $this->actingAs($operador)->postJson("/olts/servicio/onus/{$id}/reiniciar")->assertOk()->assertJsonPath('estado', 'completada');
        $this->assertSame($operador->id, (int) OltAccion::firstOrFail()->solicitada_por);
    }
}
