<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use App\Modules\Addons\CobranzaBlaster\Services\CalificacionAtencion as C;
use App\Modules\Addons\Talento\Services\CalificacionLlamadasService;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use Illuminate\Container\Container;
use Illuminate\Config\Repository;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

/** Calificación de atención (25-dic-2026): lo que se dice, a qué hora toca y qué guarda la central. Sin base. */
class CalificacionAtencionTest extends TestCase
{
    public function test_lo_capturado_queda_completo_y_en_sus_limites(): void
    {
        $this->assertSame(['horas' => 2, 'dias_sin_repetir' => 7, 'segundos_minimos' => 10], C::normalizar(null));
        $this->assertSame(['horas' => 72, 'dias_sin_repetir' => 0, 'segundos_minimos' => 600], C::normalizar(['horas' => '900', 'dias_sin_repetir' => 0, 'segundos_minimos' => 9999]));
        $this->assertSame(1, C::normalizar(['horas' => 0])['horas']);
        $this->assertSame(2, C::normalizar(['horas' => 'x'])['horas']);
    }

    public function test_el_mensaje_dice_nombre_y_apellido_y_cuando(): void
    {
        $t = C::texto('Hola {nombre}, usted habló {cuando} con {Atendió}.', 'Ana López', 'ayer', 'Juan');
        $this->assertSame('Hola Juan, usted habló ayer con Ana López.', $t);
        $this->assertSame('Hola, usted habló ayer con Ana López.', C::texto('Hola {nombre}, usted habló {cuando} con {atendio}.', 'Ana López', 'ayer', null));
        $this->assertStringContainsString('Ana López', C::texto('', 'Ana López', 'hoy', null), 'sin mensaje, el de siempre');
        $this->assertStringContainsString('cinco es excelente', C::textoDeEjemplo(C::PLANTILLA));
        $this->assertNull(C::problemaDelMensaje(C::PLANTILLA), 'el de siempre es válido');
    }

    public function test_el_mensaje_pide_a_quien_lo_atendio_y_no_acepta_otras_variables(): void
    {
        $this->assertStringContainsString('{atendio}', C::problemaDelMensaje('Hola, ¿cómo lo atendimos?'));
        $this->assertStringContainsString('{saldo}', C::problemaDelMensaje('{atendio} y {saldo}'));
        $this->assertNotNull(C::problemaDelMensaje('  '));
        $this->assertNull(C::problemaDelMensaje('Habló con { ATENDIÓ } {cuando}, {nombre}.'));
    }

    public function test_cuando_fue(): void
    {
        $hoy = Carbon::parse('2026-12-25 09:00');   // viernes
        $this->assertSame('hoy', C::cuandoFue(Carbon::parse('2026-12-25 08:00'), $hoy));
        $this->assertSame('ayer', C::cuandoFue(Carbon::parse('2026-12-24 23:59'), $hoy));
        $this->assertSame('el martes', C::cuandoFue(Carbon::parse('2026-12-22 10:00'), $hoy));
        $this->assertSame('el 10 de diciembre', C::cuandoFue(Carbon::parse('2026-12-10 10:00'), $hoy));
    }

    public function test_el_nombre_se_dice_bien_aunque_este_en_mayusculas(): void
    {
        $this->assertSame('Ana María López', CalificacionLlamadasService::nombreHablado('ANA  MARÍA', 'LÓPEZ'));
        $this->assertSame('Ana López', CalificacionLlamadasService::nombreHablado('ana', 'lópez '));
        $this->assertSame('Ana de la O', CalificacionLlamadasService::nombreHablado('Ana', 'de la O'), 'bien escrito se queda igual');
        $this->assertSame('', CalificacionLlamadasService::nombreHablado(null, null));
    }

    public function test_que_llamadas_tocan_en_cada_pasada(): void
    {
        $ahora = Carbon::parse('2026-12-25 12:00');
        // Con 2 horas: las que terminaron hasta las 10:00, desde donde se quedó la vez pasada.
        [$de, $a] = C::ventana($ahora, 2, Carbon::parse('2026-12-25 09:55'));
        $this->assertSame(['2026-12-25 09:55:00', '2026-12-25 10:00:00'], [$de->toDateTimeString(), $a->toDateTimeString()]);
        // Recién activada: todavía no cumple nadie.
        $this->assertNull(C::ventana($ahora, 2, Carbon::parse('2026-12-25 11:30')));
        // Estuvo días en pausa: solo lo del último día.
        [$de] = C::ventana($ahora, 2, Carbon::parse('2026-12-01 10:00'));
        $this->assertSame('2026-12-24 10:00:00', $de->toDateTimeString());
    }

    public function test_que_calificacion_quedo_en_el_registro(): void
    {
        $this->assertSame(4, C::calificacionDe('calificacion-4'));
        foreach (['calificacion-0', 'calificacion-6', 'calificacion-45', 'inbound', '', null] as $otro) {
            $this->assertNull(C::calificacionDe($otro));
        }
    }

    public function test_la_central_guarda_la_tecla_antes_de_agradecer(): void
    {
        $antes = Container::getInstance();
        $app = new Container();
        Container::setInstance($app);
        $app->instance('config', new Repository(['requisitos-voip' => ['asterisk' => ['generados_dir' => '/tmp']], 'voip' => ['trunk_endpoint_id' => 'servnet']]));
        try {
            $plan = (new DialplanGeneratorService())->planCampanas('from-servnet', 'cobranza-blaster', 3, 'Atención');
        } finally {
            Container::setInstance($antes);
        }
        $guarda = strpos($plan, 'Set(CDR(userfield)=calificacion-${EXTEN})');
        $this->assertNotFalse($guarda);
        $this->assertLessThan(strpos($plan, 'Playback(${CUT(COB_GRACIAS'), $guarda, 'si cuelga en cuanto marca, la nota ya quedó');
        $this->assertStringContainsString('"calificar"]?calificar)', $plan);
    }

    public function test_no_arma_lista_cada_dia(): void
    {
        $c = new CobranzaCampana(['tipo' => 'calificacion', 'clase' => 'temporal', 'repetir' => 'cada_dia', 'periodo' => 'diario']);
        $this->assertTrue($c->esCalificacion());
        $this->assertFalse($c->cargaCadaDia(), 'no tiene lista: nunca busca clientes por condiciones');
    }
}
