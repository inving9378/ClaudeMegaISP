<?php

namespace Tests\Unit\Subastas;

use App\Modules\Addons\Subastas\Events\AvisoMartillero;
use App\Modules\Addons\Subastas\Services\SalaVivoService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Events\Dispatcher;
use PHPUnit\Framework\TestCase as Base;

class SalaVivoServiceTest extends Base
{
    private SalaVivoService $sala;
    private array $eventos = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-01-01 12:00:00');
        $this->sala = new SalaVivoService(new Repository(new ArrayStore()), $d = new Dispatcher());
        $d->listen(AvisoMartillero::class, function ($e) {
            $this->eventos[] = $e;
        });
        $this->eventos = [];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_aviso_fija_hora_de_fin_del_servidor(): void
    {
        $this->sala->iniciar(1, 100);
        $e = $this->sala->aLaUna(1);
        $this->assertSame(SalaVivoService::UNA, $e['estado']);
        $this->assertSame(Carbon::now()->timestamp + 10, $e['vence_en']);
        $this->assertSame($e, $this->sala->estado(1));
        $this->assertCount(1, $this->eventos);
        $this->assertSame($e['vence_en'], $this->eventos[0]->venceEn);
    }

    public function test_puja_valida_cancela_el_aviso(): void
    {
        $this->sala->iniciar(1, 100, 15);
        $this->sala->aLasDos(1);
        $this->assertFalse($this->sala->pujar(1, 100));
        $this->assertSame(SalaVivoService::DOS, $this->sala->estado(1)['estado']);
        $this->assertTrue($this->sala->pujar(1, 150));
        $e = $this->sala->estado(1);
        $this->assertSame(SalaVivoService::RECIBIENDO, $e['estado']);
        $this->assertNull($e['vence_en']);
        $this->assertSame(150.0, (float) $e['puja_actual']);
        $this->assertSame(SalaVivoService::RECIBIENDO, end($this->eventos)->aviso);
    }

    public function test_vendido_bloqueado_antes_de_tiempo_y_permitido_despues(): void
    {
        $this->sala->iniciar(1, 100);
        $this->assertFalse($this->sala->puedeVender(1));

        $this->sala->aLaUna(1);
        $this->assertFalse($this->sala->puedeVender(1));
        try {
            $this->sala->vender(1);
            $this->fail('Debió bloquear Vendido.');
        } catch (DomainException $ex) {
            $this->assertStringContainsString('Aún no', $ex->getMessage());
        }

        Carbon::setTestNow(Carbon::now()->addSeconds(10));
        $this->assertTrue($this->sala->puedeVender(1), 'Contador vencido permite vender.');

        $this->sala->pujar(1, 200);
        $this->sala->aLasDos(1);
        $this->assertTrue($this->sala->puedeVender(1), 'Tras «A las dos» se permite.');
        $this->assertSame(SalaVivoService::VENDIDO, $this->sala->vender(1)['estado']);
        $this->assertFalse($this->sala->pujar(1, 300));
    }
}
