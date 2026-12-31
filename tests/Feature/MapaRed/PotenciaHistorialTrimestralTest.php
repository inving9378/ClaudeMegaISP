<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\PotenciaCajaCalculoService;
use App\Modules\Addons\MapaRed\Services\PotenciaHistorialTrimestralService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #2874 (F2 de #2861) — historial trimestral: primera, trimestral, idempotencia y que no borra. Datos inventados; solo megaisp_test. */
class PotenciaHistorialTrimestralTest extends TestCase
{
    use DatabaseTransactions;

    private const CAJA = 987001;

    private function servicio(?float $rxMejor = -18.5): PotenciaHistorialTrimestralService
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $mejor = $rxMejor === null ? null : ['port_id' => 1, 'client_id' => 1, 'rx_dbm' => $rxMejor, 'real_dbm' => $rxMejor - 0.5];
        $this->mock(PotenciaCajaCalculoService::class)->shouldReceive('calcular')->with(self::CAJA)->andReturn([
            'esperada_dbm' => -19.9, 'real_dbm' => $mejor['real_dbm'] ?? null, 'mejor_cliente' => $mejor,
            'peor_cliente' => $mejor ? ['port_id' => 2, 'rx_dbm' => -22.1] : null, 'clientes_con_lectura' => $mejor ? 2 : 0,
        ]);

        return app(PotenciaHistorialTrimestralService::class);
    }

    private function correr(PotenciaHistorialTrimestralService $s, string $fecha): int
    {
        return $s->aplicar($s->pendientes(Carbon::parse($fecha), [self::CAJA]));
    }

    public function test_primera_luego_trimestral_e_idempotente_sin_borrar(): void
    {
        $s = $this->servicio();
        $this->assertSame(1, $this->correr($s, '2027-01-02'));
        $this->assertSame(0, $this->correr($s, '2027-02-10')); // mismo trimestre: nada
        $this->assertSame(1, $this->correr($s, '2027-04-01'));

        $f = DB::table(PotenciaHistorialTrimestralService::TABLA)->where('layer_id', self::CAJA)->orderBy('fecha')->get();
        $this->assertSame(['primera', 'trimestral'], $f->pluck('tipo')->all());
        $this->assertSame(['2027-1', '2027-2'], $f->pluck('periodo')->all());
        $this->assertEquals(-18.5, $f[0]->rx_mejor_dbm);
        $this->assertEquals(-22.1, $f[0]->rx_peor_dbm);
        $this->assertEquals(-19.9, $f[0]->esperada_dbm);
        $this->assertSame(2, (int) $f[0]->clientes_con_lectura);
        $this->assertCount(2, $s->serie(self::CAJA)['puntos']);
    }

    public function test_vista_previa_no_escribe_y_sin_lectura_se_omite(): void
    {
        $s = $this->servicio(null);
        $this->assertSame([], $s->pendientes(Carbon::parse('2027-01-02'), [self::CAJA]));
        $this->assertSame(0, DB::table(PotenciaHistorialTrimestralService::TABLA)->where('layer_id', self::CAJA)->count());
    }

    /** #3336 (decisión de #3307): en entorno protegido la programada escribe sin candado; la manual sigue negada. */
    public function test_en_entorno_protegido_la_programada_escribe_y_la_manual_se_niega(): void
    {
        $this->servicio();
        $this->partialMock(PotenciaHistorialTrimestralService::class, function ($m) {
            $m->shouldReceive('pendientes')->andReturn([[
                'layer_id' => self::CAJA, 'fecha' => '2027-01-01', 'tipo' => 'primera', 'periodo' => '2027-1',
                'rx_mejor_dbm' => -18.5, 'esperada_dbm' => -19.9, 'real_salida_dbm' => -19.0, 'rx_peor_dbm' => -22.1,
                'clientes_con_lectura' => 2, 'origen' => 'comando',
            ]]);
        });
        $bitacora = tempnam(sys_get_temp_dir(), 'candado3336-');
        config(['mapared.aplicar_produccion.permitir' => false, 'mapared.aplicar_produccion.bitacora' => $bitacora]);
        Artisan::call('list'); // la primera llamada arranca el kernel de consola y no devuelve salida
        $this->app['env'] = 'production';
        $filas = fn () => DB::table(PotenciaHistorialTrimestralService::TABLA)->where('layer_id', self::CAJA)->count();

        try {
            $this->assertSame(1, Artisan::call('mapared:potencia-historial-capturar', ['--aplicar' => true]));
            $this->assertSame(0, $filas());

            $this->assertSame(0, Artisan::call('mapared:potencia-historial-capturar', ['--aplicar' => true, '--programada' => true]));
            $this->assertSame(1, $filas());
            $this->assertStringContainsString('"programada":true', (string) file_get_contents($bitacora));
        } finally {
            $this->app['env'] = 'testing';
            @unlink($bitacora);
        }
    }

    public function test_unico_por_caja_y_periodo(): void
    {
        $s = $this->servicio();
        $filas = $s->pendientes(Carbon::parse('2027-07-05'), [self::CAJA]);
        $this->assertSame(1, $s->aplicar($filas));
        $this->assertSame(0, $s->aplicar($filas));
    }
}
