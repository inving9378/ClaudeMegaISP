<?php

namespace Tests\Feature\MapaRed;

use App\Models\Nomenclature;
use App\Models\User;
use App\Modules\Addons\MapaRed\Services\LigadoAutomaticoService;
use App\Modules\Core\Clientes\Services\BuscadorNomenclaturaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #2345 — ligado automático cliente → puerto de splitter. Correr por nombre de archivo, solo BD de pruebas. */
class LigadoAutomaticoNomenclaturaTest extends TestCase
{
    use DatabaseTransactions;
    use ConSplitterDeCaja;

    private int $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $u = User::forceCreate(['name' => 'Prueba ligado', 'login_user' => 'prueba_ligado_2345', 'email' => 'prueba_ligado_2345@sistema.local', 'estado' => 'activo']);
        $u->assignRole(\Spatie\Permission\Models\Role::findOrCreate('super-administrator', 'web'));
        $this->usuario = $u->id;
        $this->actingAs($u);
        config(['mapared.ligado_automatico_nomenclatura' => true]);
    }

    /** @return array{0:int,1:array<int,int>,2:array<int,int>} caja, salidas del splitter, filas del catálogo */
    private function caja(int $salidas = 4, string $tipo = 'service_box'): array
    {
        $id = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'classification' => 'network', 'coords' => '[]',
            'dialog' => $tipo, 'data' => '{}', 'text' => 'Caja prueba', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $filas = [];
        for ($i = 1; $i <= $salidas; $i++) {
            $filas[$i] = Nomenclature::forceCreate(['name' => "L{$id}:{$i}", 'mapared_layer_id' => $id, 'client_id' => null])->id;
        }

        return [$id, $this->splitter($id, $salidas), $filas];
    }

    /** @return array{0:int,1:int} [clients.id, client_main_information.id] */
    private function cliente(): array
    {
        $id = DB::table('clients')->insertGetId(['created_by' => $this->usuario, 'updated_by' => $this->usuario, 'created_at' => now(), 'updated_at' => now()]);

        return [$id, DB::table('client_main_information')->insertGetId(['client_id' => $id, 'name' => 'Cliente prueba'])];
    }

    /** Lo mismo que hacen el alta y la ficha: ocupar el puerto y, ya guardado, ligar. */
    private function asignar(int $caja, int $cliente, int $fila): ?string
    {
        $buscador = app(BuscadorNomenclaturaService::class);
        $n = $buscador->ocupar($caja, $cliente, $fila);

        return app(LigadoAutomaticoService::class)->alAsignar($n, $cliente, $buscador->nueva);
    }

    /** Ids de cliente del mapa conectados a ese puerto de salida. */
    private function en(int $salida): array
    {
        return DB::table('mapared_devices_ports_connections as c')->join('mapared_devices_ports as p', 'p.id', '=', 'c.to_id')
            ->where('c.from_id', $salida)->pluck('p.client_id')->map(fn ($i) => (int) $i)->all();
    }

    private function registro(int $cliente): array
    {
        return DB::table(LigadoAutomaticoService::TABLA)->where('client_id', $cliente)->orderBy('id')->pluck('estado')->all();
    }

    private function tarjetas(int $caja): int
    {
        return DB::table('mapared_devices')->where('layer_id', $caja)->whereIn('type', ['client', 'drop'])->count();
    }

    public function test_apagado_no_liga_ni_registra(): void
    {
        config(['mapared.ligado_automatico_nomenclatura' => false]);
        [$caja, $salidas, $filas] = $this->caja();
        [$cliente] = $this->cliente();

        $this->assertNull($this->asignar($caja, $cliente, $filas[1]));
        $this->assertSame([], $this->en($salidas[1]));
        $this->assertSame([], $this->registro($cliente));
        $this->assertSame(0, $this->tarjetas($caja));
    }

    public function test_el_interruptor_nace_apagado(): void
    {
        $this->assertFalse((require base_path('config/mapared.php'))['ligado_automatico_nomenclatura']);
    }

    public function test_puerto_libre_queda_ligado_con_registro_y_repetir_no_duplica(): void
    {
        [$caja, $salidas, $filas] = $this->caja();
        [$cliente, $mapa] = $this->cliente();

        $this->assertNull($this->asignar($caja, $cliente, $filas[2]));
        $this->assertNull($this->asignar($caja, $cliente, $filas[2]));
        // Aunque se pida como nueva, el puerto ya es suyo.
        $this->assertNull(app(LigadoAutomaticoService::class)->alAsignar(Nomenclature::find($filas[2]), $cliente, true));

        $this->assertSame([$mapa], $this->en($salidas[2]));
        $this->assertSame(['ligado'], $this->registro($cliente));
        $this->assertSame(2, $this->tarjetas($caja));
        $r = DB::table(LigadoAutomaticoService::TABLA)->where('client_id', $cliente)->first();
        $this->assertSame([$caja, 2, $this->usuario, 'automatico'], [(int) $r->layer_id, (int) $r->puerto, (int) $r->user_id, $r->origen]);
        $this->assertNotNull($r->created_at);
    }

    public function test_puerto_ocupado_en_el_mapa_avisa_y_queda_pendiente(): void
    {
        [$caja, $salidas, $filas] = $this->caja();
        [$cliente] = $this->cliente();
        $fila = app(BuscadorNomenclaturaService::class)->ocupar($caja, $cliente, $filas[1]);
        [, $otro] = $this->cliente();
        $ajeno = DB::table('mapared_devices_ports')->insertGetId(['type' => 'in', 'client_id' => $otro, 'device_id' => $this->equipo($caja, 'client')]);
        DB::table('mapared_devices_ports_connections')->insert(['layer_id' => $caja, 'connection_type' => 'port-to-port',
            'from_type' => \App\Modules\Addons\MapaRed\Models\MapaRedDevicePort::class, 'from_id' => $salidas[1], 'from_element' => 'a',
            'to_type' => \App\Modules\Addons\MapaRed\Models\MapaRedDevicePort::class, 'to_id' => $ajeno, 'to_element' => 'b']);

        $aviso = app(LigadoAutomaticoService::class)->alAsignar($fila, $cliente, true);

        $this->assertStringContainsString('pendiente de ligar', $aviso);
        $this->assertSame([$otro], $this->en($salidas[1]));
        $this->assertSame(['pendiente'], $this->registro($cliente));
        $this->assertSame($cliente, (int) Nomenclature::find($filas[1])->client_id);
    }

    public function test_sin_permiso_de_editar_el_mapa_queda_pendiente_y_se_liga_cuando_guarda_quien_si_puede(): void
    {
        [$caja, $salidas, $filas] = $this->caja();
        [$cliente, $mapa] = $this->cliente();
        $con = auth()->user();
        $this->actingAs(User::forceCreate(['name' => 'Sin mapa', 'login_user' => 'prueba_sinmapa_2345', 'email' => 'prueba_sinmapa_2345@sistema.local', 'estado' => 'activo']));

        $this->assertStringContainsString('No tienes permiso', $this->asignar($caja, $cliente, $filas[1]));
        $this->assertStringContainsString('No tienes permiso', $this->asignar($caja, $cliente, $filas[1]));
        $this->assertSame([], $this->en($salidas[1]));
        $this->assertSame(['pendiente'], $this->registro($cliente));
        $this->assertSame(0, $this->tarjetas($caja));

        $this->actingAs($con);
        $this->assertNull($this->asignar($caja, $cliente, $filas[1]));
        $this->assertSame([$mapa], $this->en($salidas[1]));
        $this->assertSame(['descartado', 'ligado'], $this->registro($cliente));
    }

    public function test_cambiar_de_puerto_y_de_caja_libera_el_anterior(): void
    {
        [$caja, $salidas, $filas] = $this->caja();
        [$otra, $salidasOtra, $filasOtra] = $this->caja();
        [$cliente, $mapa] = $this->cliente();
        $this->asignar($caja, $cliente, $filas[1]);

        $this->assertNull($this->asignar($caja, $cliente, $filas[3]));
        $this->assertSame([], $this->en($salidas[1]));
        $this->assertSame([$mapa], $this->en($salidas[3]));

        $this->assertNull($this->asignar($otra, $cliente, $filasOtra[2]));
        $this->assertSame([], $this->en($salidas[3]));
        $this->assertSame([$mapa], $this->en($salidasOtra[2]));
        $this->assertSame(['liberado', 'liberado', 'ligado'], $this->registro($cliente));
        $this->assertSame(0, DB::table('mapared_devices')->where('layer_id', $caja)->where('type', 'client')->count());
    }

    public function test_caja_de_empalme_no_se_liga(): void
    {
        [$caja] = $this->caja(2, 'junction_box');
        [$cliente] = $this->cliente();
        $fila = Nomenclature::where('mapared_layer_id', $caja)->first();

        $this->assertNull(app(LigadoAutomaticoService::class)->alAsignar($fila, $cliente, true));
        $this->assertSame([], $this->registro($cliente));
    }

    public function test_deshacer_revierte_solo_lo_automatico(): void
    {
        [$caja, $salidas, $filas] = $this->caja();
        [$auto] = $this->cliente();
        [$tocado, $mapaTocado] = $this->cliente();
        [, $mapaManual] = $this->cliente();
        $this->asignar($caja, $auto, $filas[1]);
        $this->asignar($caja, $tocado, $filas[2]);
        DB::table('mapared_devices_ports_connections')->where('from_id', $salidas[2])->update(['data' => json_encode(['type' => 'fusion'])]);
        $manual = DB::table('mapared_devices_ports')->insertGetId(['type' => 'in', 'client_id' => $mapaManual, 'device_id' => $this->equipo($caja, 'client')]);
        DB::table('mapared_devices_ports_connections')->insert(['layer_id' => $caja, 'connection_type' => 'port-to-port',
            'from_type' => \App\Modules\Addons\MapaRed\Models\MapaRedDevicePort::class, 'from_id' => $salidas[3], 'from_element' => 'a',
            'to_type' => \App\Modules\Addons\MapaRed\Models\MapaRedDevicePort::class, 'to_id' => $manual, 'to_element' => 'b']);

        $this->artisan('mapared:deshacer-ligados-automaticos', ['--todos' => true])->assertSuccessful();
        $this->assertSame(['ligado'], $this->registro($auto));
        $this->assertCount(1, $this->en($salidas[1]));

        $this->artisan('mapared:deshacer-ligados-automaticos', ['--todos' => true, '--aplicar' => true])->assertSuccessful();

        $this->assertSame([], $this->en($salidas[1]));
        $this->assertSame(['deshecho'], $this->registro($auto));
        $this->assertSame([$mapaTocado], $this->en($salidas[2]));
        $this->assertSame(['ligado'], $this->registro($tocado));
        $this->assertSame([$mapaManual], $this->en($salidas[3]));
        $this->assertSame($auto, (int) Nomenclature::find($filas[1])->client_id, 'la nomenclatura no se toca');
    }

    public function test_migracion_baja_y_vuelve_a_subir(): void
    {
        $nivel = DB::transactionLevel();
        DB::rollBack(0); // el DDL confirmaría los datos de setUp
        $m = require base_path('app/Modules/Addons/MapaRed/migrations/2026_11_28_235000_create_mapared_ligados_automaticos_table.php');
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable(LigadoAutomaticoService::TABLA));
        $m->down();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable(LigadoAutomaticoService::TABLA));
        $m->up();
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable(LigadoAutomaticoService::TABLA));
        for ($i = 0; $i < $nivel; $i++) {
            DB::beginTransaction(); // el cierre del rasgo revierte estas transacciones vacías
        }
    }
}
