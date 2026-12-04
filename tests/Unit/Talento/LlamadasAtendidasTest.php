<?php

namespace Tests\Unit\Talento;

use App\Modules\Addons\Talento\Services\LlamadasAtendidasService as L;
use App\Modules\Addons\VoIP\Services\HistorialLlamadasService;
use Illuminate\Container\Container;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Llamadas de grupo que suman puntos en Talento (29-nov): qué cuenta, cuánto vale y para quién.
 * Pura: las llamadas imitan lo que entrega HistorialLlamadasService.
 */
class LlamadasAtendidasTest extends TestCase
{
    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance(null);
        parent::tearDown();
    }

    private function llamada(array $c = []): array
    {
        return $c + ['direccion' => 'entrante', 'estado' => 'contestada', 'grupo_id' => 1,
            'trabajador_id' => 10, 'inicio' => '2026-11-25 10:00:00', 'segundos' => 2];
    }

    public function test_solo_cuentan_las_entrantes_de_grupo_contestadas_por_alguien(): void
    {
        $this->assertTrue(L::cuenta($this->llamada()));
        $this->assertTrue(L::cuenta($this->llamada(['segundos' => 0])), 'de cualquier duración');
        $this->assertFalse(L::cuenta($this->llamada(['estado' => 'no_atendida'])));
        $this->assertFalse(L::cuenta($this->llamada(['direccion' => 'saliente'])));
        $this->assertFalse(L::cuenta($this->llamada(['direccion' => 'interna'])));
        $this->assertFalse(L::cuenta($this->llamada(['direccion' => 'campana'])));
        $this->assertFalse(L::cuenta($this->llamada(['grupo_id' => null])), 'directa a una extensión, sin grupo');
        $this->assertFalse(L::cuenta($this->llamada(['trabajador_id' => null])), 'la atendió solo la asistente o una extensión sin dueño');
    }

    public function test_cada_llamada_vale_lo_que_estaba_vigente_cuando_entro(): void
    {
        $historial = [
            ['desde' => '2026-11-20 00:00:00', 'puntos' => 2],
            ['desde' => '2026-11-26 12:00:00', 'puntos' => 0.5],
        ];
        $this->assertSame(1.0, L::puntosEn([], '2026-11-25 10:00:00'), 'sin configurar: 1 punto');
        $this->assertSame(1.0, L::puntosEn($historial, '2026-11-19 23:59:59'));
        $this->assertSame(2.0, L::puntosEn($historial, '2026-11-25 10:00:00'));
        $this->assertSame(0.5, L::puntosEn($historial, '2026-11-26 12:00:00'));
    }

    public function test_se_suman_por_persona(): void
    {
        $r = L::contar([
            $this->llamada(['trabajador_id' => 10]),
            $this->llamada(['trabajador_id' => 10, 'inicio' => '2026-11-27 09:00:00']),
            $this->llamada(['trabajador_id' => 11]),
            $this->llamada(['trabajador_id' => 11, 'estado' => 'no_atendida']),
            $this->llamada(['trabajador_id' => 12, 'direccion' => 'saliente']),
        ], [['desde' => '2026-11-26 00:00:00', 'puntos' => 3]]);

        $this->assertSame(['llamadas' => 2, 'puntos' => 4.0], $r[10]);   // 1 (antes del cambio) + 3
        $this->assertSame(['llamadas' => 1, 'puntos' => 1.0], $r[11]);
        $this->assertArrayNotHasKey(12, $r);
    }

    /**
     * La ventana llega como la arma PayWeek (Carbon\Carbon) y la central se lee con
     * HistorialLlamadasService (pide Illuminate\Support\Carbon). Antes el tipo no cuadraba: la
     * lectura tronaba, se tomaba como «central caída» y la liquidación se detenía (#2371).
     */
    public function test_lee_la_central_con_la_ventana_de_pago(): void
    {
        $historial = new class extends HistorialLlamadasService {
            public array $pedido = [];

            public function centralDisponible(): bool
            {
                return true;
            }

            public function llamadas(Carbon $desde, Carbon $hasta): Collection
            {
                $this->pedido = [$desde->toDateTimeString(), $hasta->toDateTimeString()];

                return collect([
                    ['direccion' => 'entrante', 'estado' => 'contestada', 'grupo_id' => 1, 'trabajador_id' => 10, 'inicio' => '2026-12-01 10:00:00'],
                    ['direccion' => 'entrante', 'estado' => 'contestada', 'grupo_id' => 1, 'trabajador_id' => 10, 'inicio' => '2026-12-02 11:00:00'],
                    ['direccion' => 'entrante', 'estado' => 'no_atendida', 'grupo_id' => 1, 'trabajador_id' => 11, 'inicio' => '2026-12-02 12:00:00'],
                ]);
            }
        };
        $app = new Container();
        $app->instance(HistorialLlamadasService::class, $historial);
        $app->instance('log', new NullLogger());
        Container::setInstance($app);
        Facade::setFacadeApplication($app);

        // Sin base de datos: VoIP se toma por activo y los puntos por llamada quedan en 1.
        $servicio = new class extends L {
            public function historialPuntos(): array
            {
                return [];
            }
        };
        $r = $servicio->porUsuario([
            'start_instant' => \Carbon\Carbon::parse('2026-11-28 18:00:01'),
            'end_instant' => \Carbon\Carbon::parse('2026-12-05 18:00:00'),
        ]);

        $this->assertNotNull($r, 'la central se pudo leer: no debe tomarse como caída');
        $this->assertSame([10 => ['llamadas' => 2, 'puntos' => 2.0]], $r);
        $this->assertSame(['2026-11-28 18:00:01', '2026-12-05 18:00:00'], $historial->pedido);
    }
}
