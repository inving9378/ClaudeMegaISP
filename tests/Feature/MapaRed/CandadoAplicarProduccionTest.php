<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\LigadoClientesLotesService;
use App\Modules\Addons\MapaRed\Support\CandadoAplicarProduccion;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Item #2461 — candado doble para `--aplicar` fuera de dev. Se prueba con `mapared:cajas-qr` (escribe solo
 * mapared_layers.codigo_qr) y datos sintéticos. Correr por nombre de archivo, solo sobre la BD de pruebas.
 */
class CandadoAplicarProduccionTest extends TestCase
{
    use DatabaseTransactions;

    private string $dir;
    private string $bitacora;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->dir = sys_get_temp_dir().'/candado2461-'.uniqid();
        mkdir($this->dir, 0775, true);
        $this->bitacora = $this->dir.'/bitacora.log';
        config(['mapared.aplicar_produccion.permitir' => false, 'mapared.aplicar_produccion.respaldo_dir' => $this->dir,
            'mapared.aplicar_produccion.respaldo_minutos' => 60, 'mapared.aplicar_produccion.bitacora' => $this->bitacora]);
        Artisan::call('list'); // la primera llamada arranca el kernel de consola y no devuelve salida
        $this->app['env'] = 'production';
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function caja(): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => 'service_box', 'text' => 'SINT-2461', 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 1, 'lng' => 1, 'codigo_qr' => null]);
    }

    private function qr(int $id): ?string
    {
        return DB::table('mapared_layers')->where('id', $id)->value('codigo_qr');
    }

    /** Respaldo falso pero íntegro (gzip real + manifiesto). */
    private function respaldo(array $cambios = [], ?int $haceMinutos = 5): void
    {
        $sello = uniqid();
        $archivo = "{$this->dir}/respaldo-{$sello}.sql.gz";
        file_put_contents($archivo, gzencode(str_repeat('-- volcado sintético 2461'.PHP_EOL, 20)));
        $m = ['creado' => now()->subMinutes($haceMinutos)->toIso8601String(), 'base' => app(CandadoAplicarProduccion::class)->base(),
            'tablas' => ['mapared_layers'], 'archivo' => $archivo, 'bytes' => filesize($archivo), 'sha256' => hash_file('sha256', $archivo)];
        file_put_contents("{$this->dir}/respaldo-{$sello}.json", json_encode($cambios + $m));
        if ($haceMinutos > 60) {
            touch($archivo, time() - $haceMinutos * 60);
        }
    }

    private function aplicar(bool $confirmar = true, bool $aplicar = true): int
    {
        return Artisan::call('mapared:cajas-qr', array_filter(['--aplicar' => $aplicar, '--confirmar-produccion' => $confirmar ? 'APLICAR EN PRODUCCION' : null]));
    }

    public function test_niega_sin_variable(): void
    {
        $id = $this->caja();
        $this->respaldo();
        $this->assertSame(1, $this->aplicar());
        $this->assertStringContainsString('MAPARED_PERMITIR_APLICAR_PRODUCCION', (string) file_get_contents($this->bitacora));
        $this->assertNull($this->qr($id));
    }

    public function test_niega_sin_confirmacion(): void
    {
        config(['mapared.aplicar_produccion.permitir' => true]);
        $id = $this->caja();
        $this->respaldo();
        $this->assertSame(1, $this->aplicar(false));
        $this->assertStringContainsString('--confirmar-produccion', Artisan::output());
        $this->assertNull($this->qr($id));
    }

    public function test_niega_sin_respaldo_y_muestra_como_crearlo(): void
    {
        config(['mapared.aplicar_produccion.permitir' => true]);
        $id = $this->caja();
        $this->assertSame(1, $this->aplicar());
        $this->assertStringContainsString('mapared:respaldar-tablas --para=mapared:cajas-qr', Artisan::output());
        $this->assertNull($this->qr($id));
    }

    public function test_niega_con_respaldo_viejo_alterado_o_de_otra_base(): void
    {
        config(['mapared.aplicar_produccion.permitir' => true]);
        $id = $this->caja();
        $this->respaldo([], 120);                                   // viejo
        $this->assertSame(1, $this->aplicar());
        $this->respaldo(['sha256' => str_repeat('0', 64)]);         // sha256 distinto
        $this->assertSame(1, $this->aplicar());
        $this->respaldo(['base' => 'otra_base']);                   // de otra base
        $this->assertSame(1, $this->aplicar());
        $this->respaldo(['tablas' => ['nomenclatures']]);           // no cubre las tablas
        $this->assertSame(1, $this->aplicar());
        $this->assertNull($this->qr($id));
    }

    public function test_permite_solo_con_los_tres_y_deja_bitacora(): void
    {
        config(['mapared.aplicar_produccion.permitir' => true]);
        $id = $this->caja();
        $this->respaldo();
        $this->assertSame(0, $this->aplicar());
        $this->assertNotNull($this->qr($id));
        $eventos = array_map(fn ($l) => json_decode($l, true)['evento'], array_filter(explode("\n", (string) file_get_contents($this->bitacora))));
        $this->assertSame(['autorizado', 'aplicado'], $eventos);
        $this->assertSame(2, DB::table('activity_log')->where('log_name', 'mapared-aplicar')->where('description', 'like', '%cajas-qr')->count());
    }

    public function test_el_negado_tambien_queda_en_bitacora(): void
    {
        $this->caja();
        $this->aplicar();
        $this->assertStringContainsString('"evento":"negado"', (string) file_get_contents($this->bitacora));
    }

    public function test_simulacion_siempre_permitida_y_no_escribe(): void
    {
        $id = $this->caja();
        $this->assertSame(0, $this->aplicar(false, false));
        $this->assertNull($this->qr($id));
        $this->assertFileDoesNotExist($this->bitacora);
    }

    public function test_dev_sin_candado(): void
    {
        $this->app['env'] = 'local';
        $id = $this->caja();
        $this->assertSame(0, $this->aplicar(false));
        $this->assertNotNull($this->qr($id));
        $this->assertFileDoesNotExist($this->bitacora);
    }

    public function test_veredicto_de_omitidos_del_5_por_ciento(): void
    {
        $this->assertTrue(LigadoClientesLotesService::veredictoOmitidos(20, 1)['pasa']);   // 5 %
        $this->assertFalse(LigadoClientesLotesService::veredictoOmitidos(20, 2)['pasa']);  // 10 %
        $this->assertTrue(LigadoClientesLotesService::veredictoOmitidos(0, 0)['pasa']);
    }
}
