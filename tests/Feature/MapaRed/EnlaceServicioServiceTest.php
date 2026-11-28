<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedEnlaceServicio;
use App\Modules\Addons\MapaRed\Models\MapaRedPuerto;
use App\Modules\Addons\MapaRed\Services\EnlaceServicioService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #1301 — EnlaceServicioService (M6 Fase 1): puerto libre, caja llena, sin caja, idempotencia. Datos inventados. */
class EnlaceServicioServiceTest extends TestCase
{
    use DatabaseTransactions;

    private const TIPO = 'App\\Prueba\\CajaSintetica1301';

    private function puertos(int $cajaId, int $cuantos, string $estado = 'libre'): array
    {
        $ids = [];
        for ($n = 1; $n <= $cuantos; $n++) {
            $ids[] = MapaRedPuerto::create([
                'puertable_type' => self::TIPO, 'puertable_id' => $cajaId, 'numero' => $n,
                'rol' => MapaRedPuerto::ROL_NAP_SALIDA, 'estado' => $estado,
            ])->id;
        }

        return $ids;
    }

    private function caja(int $id): array
    {
        return ['type' => self::TIPO, 'id' => $id];
    }

    public function test_puerto_libre_crea_enlace_y_ocupa_el_puerto(): void
    {
        [$p1, $p2] = $this->puertos(91301, 2);
        $r = app(EnlaceServicioService::class)->crear('CLIENTE SINTETICO A', 'ONT-1301-A', null, $this->caja(91301));

        $this->assertTrue($r['ok']);
        $this->assertTrue($r['creado']);
        $this->assertSame($p1, $r['enlace']->puerto_nap_id);
        $this->assertSame('ocupado', MapaRedPuerto::find($p1)->estado);
        $this->assertSame('libre', MapaRedPuerto::find($p2)->estado);
        $this->assertSame('activo', $r['enlace']->estado);
    }

    public function test_caja_llena(): void
    {
        $this->puertos(91302, 2, 'ocupado');
        $r = app(EnlaceServicioService::class)->crear('CLIENTE SINTETICO B', 'ONT-1301-B', null, $this->caja(91302));

        $this->assertFalse($r['ok']);
        $this->assertSame(EnlaceServicioService::MOTIVO_CAJA_LLENA, $r['motivo']);
        $this->assertNull($r['enlace']);
        $this->assertSame(0, MapaRedEnlaceServicio::where('cliente_nombre', 'CLIENTE SINTETICO B')->count());
    }

    public function test_sin_caja(): void
    {
        $svc = app(EnlaceServicioService::class);
        $this->assertSame(EnlaceServicioService::MOTIVO_SIN_CAJA, $svc->crear('CLIENTE SINTETICO C', 'ONT-1301-C')['motivo']);
        $this->assertSame(EnlaceServicioService::MOTIVO_SIN_CAJA, $svc->crear('CLIENTE SINTETICO C', 'ONT-1301-C', null, $this->caja(91399))['motivo']);
    }

    public function test_idempotencia_con_caja_y_con_puerto(): void
    {
        [$p1, $p2] = $this->puertos(91303, 2);
        $svc = app(EnlaceServicioService::class);

        $a = $svc->crear('CLIENTE SINTETICO D', 'ONT-1301-D', null, $this->caja(91303));
        $b = $svc->crear('CLIENTE SINTETICO D', 'ONT-1301-D', null, $this->caja(91303));
        $c = $svc->crear('CLIENTE SINTETICO D', 'ONT-1301-D', $p1);

        $this->assertTrue($a['creado']);
        $this->assertTrue($b['ok']);
        $this->assertFalse($b['creado']);
        $this->assertFalse($c['creado']);
        $this->assertSame($a['enlace']->id, $b['enlace']->id);
        $this->assertSame($a['enlace']->id, $c['enlace']->id);
        $this->assertSame(1, MapaRedEnlaceServicio::where('cliente_nombre', 'CLIENTE SINTETICO D')->count());
        $this->assertSame('libre', MapaRedPuerto::find($p2)->estado);
    }

    public function test_puerto_ocupado_por_otro_cliente_y_puerto_inexistente(): void
    {
        [$p1] = $this->puertos(91304, 1);
        $svc = app(EnlaceServicioService::class);
        $svc->crear('CLIENTE SINTETICO E', 'ONT-1301-E', $p1);

        $this->assertSame(EnlaceServicioService::MOTIVO_PUERTO_OCUPADO, $svc->crear('CLIENTE SINTETICO F', 'ONT-1301-F', $p1)['motivo']);
        $this->assertSame(EnlaceServicioService::MOTIVO_PUERTO_INEXISTENTE, $svc->crear('CLIENTE SINTETICO F', 'ONT-1301-F', 99999999)['motivo']);
    }
}
