<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Modules\Addons\MapaRed\Services\DropOrdenService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #3149 — pregunta del drop anterior en un cambio de domicilio. Datos genéricos; correr por nombre de archivo. */
class DropOrdenPreguntaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        config([
            'mapared.pregunta_drop_domicilio' => true,
            'mapared.pregunta_drop_domicilio_app' => false,
            'mapared.tipos_orden_cambio_domicilio' => [4],
        ]);
    }

    private function servicio(): DropOrdenService
    {
        return app(DropOrdenService::class);
    }

    public function test_solo_pregunta_en_cambio_de_domicilio_y_por_un_canal_que_puede_contestar(): void
    {
        $s = $this->servicio();
        $this->assertTrue($s->faltaPreguntaRetiro('portal', 'task', 990001, 4));
        $this->assertFalse($s->faltaPreguntaRetiro('portal', 'task', 990001, 1));
        $this->assertFalse($s->faltaPreguntaRetiro('app', 'task', 990001, 4), 'la app tiene su interruptor');
        $this->assertFalse($s->faltaPreguntaRetiro(null, 'task', 990001, 4));
        config(['mapared.pregunta_drop_domicilio_app' => true]);
        $this->assertTrue($s->faltaPreguntaRetiro('app', 'task', 990001, 4));
    }

    public function test_si_retira_no_deja_instalado_sin_cliente_y_queda_contestada(): void
    {
        $a = MapaRedDrop::create(['client_id' => 990010, 'estado' => 'activo']);
        $b = MapaRedDrop::create(['client_id' => 990011, 'estado' => 'activo']);
        $creada = now()->addMinute();

        $this->assertSame(1, $this->servicio()->responderRetiro('task', 990001, 990010, true, $creada, null));
        $this->assertSame('retirado', $a->fresh()->estado);
        $this->assertSame(1, $this->servicio()->responderRetiro('task', 990002, 990011, false, $creada, null));
        $this->assertSame('dejado', $b->fresh()->estado);
        $this->assertFalse($this->servicio()->faltaPreguntaRetiro('portal', 'task', 990001, 4));
    }

    public function test_no_toca_un_drop_creado_o_movido_despues_de_la_orden(): void
    {
        $d = MapaRedDrop::create(['client_id' => 990012, 'estado' => 'activo']);

        $this->assertSame(0, $this->servicio()->responderRetiro('task', 990003, 990012, true, now()->subHour(), null));
        $this->assertSame('activo', $d->fresh()->estado);
        $this->assertFalse($this->servicio()->faltaPreguntaRetiro('portal', 'task', 990003, 4), 'la respuesta se guarda igual');
    }

    public function test_reconectar_se_aplica_al_cerrar_y_una_sola_vez(): void
    {
        $d = MapaRedDrop::create(['caja_layer_id' => 990001, 'estado' => 'dejado']);
        $this->servicio()->registrarDecision('task', 990004, $d->id, 'reconectar', 990013, null);
        $this->assertSame('dejado', $d->fresh()->estado, 'nada se mueve antes de cerrar');

        $this->assertTrue($this->servicio()->aplicarReconexion('task', 990004, 990013));
        $this->assertSame('activo', $d->fresh()->estado);
        $this->assertNotNull($d->fresh()->reconectado_at);
        $this->assertFalse($this->servicio()->aplicarReconexion('task', 990004, 990013));
    }

    public function test_instalar_uno_nuevo_no_toca_el_dejado(): void
    {
        $d = MapaRedDrop::create(['caja_layer_id' => 990001, 'estado' => 'dejado']);
        $this->servicio()->registrarDecision('task', 990005, $d->id, 'nuevo', 990014, null);

        $this->assertFalse($this->servicio()->aplicarReconexion('task', 990005, 990014));
        $this->assertSame('dejado', $d->fresh()->estado);
    }

    public function test_el_aviso_mide_desde_el_domicilio_y_no_dice_nada_del_cliente_anterior(): void
    {
        config(['mapared.aviso_drop_metros' => 30]);
        DB::table('client_main_information')->where('client_id', 990015)->delete();
        $columnas = ['client_id' => 990015, 'name' => 'Prueba', 'geodata' => '19.000000,-99.000000'];
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('client_main_information')->insert($columnas);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        $cerca = MapaRedDrop::create(['estado' => 'dejado', 'lat_fin' => 19.0001, 'lng_fin' => -99.0]);
        MapaRedDrop::create(['estado' => 'dejado', 'lat_fin' => 19.01, 'lng_fin' => -99.0]);

        $avisos = $this->servicio()->avisoInstalacion(990015);

        $this->assertSame([$cerca->id], array_column($avisos, 'drop_id'));
        $this->assertSame(['drop_id', 'caja', 'folio', 'metros'], array_keys($avisos[0]));
        $this->assertSame([], $this->servicio()->avisoInstalacion(990016), 'sin coordenadas no aparece');
    }
}
