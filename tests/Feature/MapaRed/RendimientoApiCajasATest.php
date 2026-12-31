<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Item #4215 (seguimiento de #3938) — consultas SQL constantes en seis GET de cajas del Mapa de red:
 * auditoria, pendientes-nombre, qr/{codigo}, trazabilidad-lote, {id}/propuesta-nombre y {id}/sugerir-libre.
 * Se compara una zona con 1 caja contra otra con 30; los tiempos solo se registran (informativo).
 * Datos 100% sintéticos. Correr SOLO por nombre de archivo (megaisp_test), nunca megaisp.
 */
class RendimientoApiCajasATest extends TestCase
{
    use DatabaseTransactions;

    private const BASE = '/mapa-red/api/cajas';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class);
        $this->actingAs(User::query()->first() ?? User::factory()->create());
    }

    /** Siembra $n cajas de servicio sintéticas y devuelve sus ids de capa. */
    private function sembrar(int $n, string $tag): array
    {
        $now = now()->toDateTimeString();
        $p = DB::table('mapared_proyects')->insertGetId(['name' => "SINT-4215-{$tag}", 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $ids = [];
        for ($i = 1; $i <= $n; $i++) {
            $nombre = sprintf('Z%dC%d', $tag === 'A' ? 91 : 92, $i);
            $ids[] = DB::table('mapared_layers')->insertGetId([
                'type' => 'marker', 'route' => '', 'dialog' => 'service_box', 'icon' => '', 'label' => 'name', 'project_id' => $p,
                'classification' => 'project', 'coords' => json_encode(['lat' => 19.4 + $i / 10000, 'lng' => -99.1]),
                'data' => json_encode(['name' => $nombre]), 'text' => $nombre, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        Cache::flush();

        return $ids;
    }

    /** @return array{0:int,1:int} consultas, ms */
    private function medir(string $url, array $permitidos = [200]): array
    {
        $n = 0;
        DB::listen(function () use (&$n) { $n++; });
        $t = microtime(true);
        $resp = $this->getJson($url);
        $ms = (int) round((microtime(true) - $t) * 1000);
        $this->assertContains($resp->getStatusCode(), $permitidos, "{$url} respondió {$resp->getStatusCode()}");
        Log::info("RendimientoApiCajasA {$url}: {$n} consultas, {$ms} ms");
        fwrite(STDERR, "\n[rendimiento] {$url}: {$n} consultas, {$ms} ms\n");

        return [$n, $ms];
    }

    private function constante(string $rotulo, int $chica, int $grande, int $holgura = 3): void
    {
        $this->assertLessThanOrEqual($chica + $holgura, $grande, "{$rotulo}: {$chica} consultas con 1 caja vs {$grande} con 30");
    }

    public function test_auditoria_y_pendientes_no_crecen_con_las_cajas(): void
    {
        $this->sembrar(1, 'A');
        [$aud1] = $this->medir(self::BASE . '/auditoria');
        [$pen1] = $this->medir(self::BASE . '/pendientes-nombre');
        $this->sembrar(30, 'B');
        [$aud30] = $this->medir(self::BASE . '/auditoria');
        [$pen30] = $this->medir(self::BASE . '/pendientes-nombre');

        $this->constante('auditoria', $aud1, $aud30);
        $this->constante('pendientes-nombre', $pen1, $pen30);
    }

    public function test_propuesta_nombre_y_sugerir_libre_no_crecen_con_las_cajas(): void
    {
        $a = $this->sembrar(1, 'A');
        [$pro1] = $this->medir(self::BASE . "/{$a[0]}/propuesta-nombre");
        [$sug1] = $this->medir(self::BASE . "/{$a[0]}/sugerir-libre");
        $b = $this->sembrar(30, 'B');
        [$pro30] = $this->medir(self::BASE . "/{$b[29]}/propuesta-nombre");
        [$sug30] = $this->medir(self::BASE . "/{$b[29]}/sugerir-libre");

        $this->constante('propuesta-nombre', $pro1, $pro30);
        $this->constante('sugerir-libre', $sug1, $sug30);
    }

    public function test_qr_resuelve_con_consultas_constantes(): void
    {
        $a = $this->sembrar(1, 'A');
        $b = $this->sembrar(30, 'B');
        // Un código inválido (404) y uno válido sin caja (404): ambos cuestan lo mismo con 1 o 30 cajas.
        [$q1] = $this->medir(self::BASE . '/qr/ZZZZZZZZ', [404]);
        DB::table('mapared_layers')->where('id', $b[0])->update(['codigo_qr' => 'ABCD2345']);
        [$q30] = $this->medir(self::BASE . '/qr/ABCD2345', [200, 404]);
        $this->constante('qr', $q1, $q30);
    }

    public function test_trazabilidad_lote_no_crece_con_las_cajas(): void
    {
        $a = $this->sembrar(1, 'A');
        [$t1] = $this->medir(self::BASE . '/trazabilidad-lote?' . http_build_query(['ids' => $a]));
        $b = $this->sembrar(30, 'B');
        [$t30] = $this->medir(self::BASE . '/trazabilidad-lote?' . http_build_query(['ids' => $b]));
        $this->constante('trazabilidad-lote', $t1, $t30);
    }
}
