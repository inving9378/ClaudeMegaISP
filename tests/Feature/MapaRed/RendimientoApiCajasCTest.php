<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Item #4217 (seguimiento de #3938) — consultas SQL constantes en GET de cajas del Mapa de red:
 * {id}/ordenes, ordenes-fotos, potencia/capturas(+estado/{token}), presupuesto, troncales-cercanas y zona.
 * Se compara una zona con 1 caja contra otra con 30; los tiempos solo se registran (informativo).
 * Datos 100% sintéticos. Correr SOLO por nombre de archivo (megaisp_test), nunca megaisp.
 */
class RendimientoApiCajasCTest extends TestCase
{
    use DatabaseTransactions;

    private const BASE = '/mapa-red/api/cajas';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class);
        $usuario = User::query()->first() ?? User::factory()->create();
        // El controlador revisa estos permisos por su cuenta (aunque se quite el middleware).
        foreach (['mapa_red.caja.view', 'mapa_red.caja.zona.view', 'mapa_red.caja.presupuesto.view'] as $permiso) {
            Permission::findOrCreate($permiso, 'web');
            $usuario->givePermissionTo($permiso);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($usuario);
    }

    /** Siembra $n cajas de servicio sintéticas y devuelve sus ids de capa. */
    private function sembrar(int $n, string $tag): array
    {
        $now = now()->toDateTimeString();
        $p = DB::table('mapared_proyects')->insertGetId(['name' => "SINT-4217-{$tag}", 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $ids = [];
        for ($i = 1; $i <= $n; $i++) {
            $nombre = sprintf('Z%dC%d', $tag === 'A' ? 93 : 94, $i);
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
        Log::info("RendimientoApiCajasC {$url}: {$n} consultas, {$ms} ms");
        fwrite(STDERR, "\n[rendimiento] {$url}: {$n} consultas, {$ms} ms\n");

        return [$n, $ms];
    }

    private function constante(string $rotulo, int $chica, int $grande, int $holgura = 3): void
    {
        $this->assertLessThanOrEqual($chica + $holgura, $grande, "{$rotulo}: {$chica} consultas con 1 caja vs {$grande} con 30");
    }

    /** Mide cada ruta con 1 caja y con 30 y exige consultas constantes. */
    private function comparar(string $sufijo, array $permitidos = [200]): void
    {
        $a = $this->sembrar(1, 'A');
        [$c1] = $this->medir(self::BASE . "/{$a[0]}/{$sufijo}", $permitidos);
        $b = $this->sembrar(30, 'B');
        [$c30] = $this->medir(self::BASE . "/{$b[29]}/{$sufijo}", $permitidos);
        $this->constante($sufijo, $c1, $c30);
    }

    public function test_ordenes_y_fotos_no_crecen_con_las_cajas(): void
    {
        $this->comparar('ordenes');
        $this->comparar('ordenes-fotos');
    }

    public function test_capturas_y_estado_no_crecen_con_las_cajas(): void
    {
        $this->comparar('potencia/capturas');
        $this->comparar('potencia/capturas/estado/tokeninventado123', [200, 404]);
    }

    public function test_presupuesto_no_crece_con_las_cajas(): void
    {
        $this->comparar('presupuesto');
    }

    public function test_troncales_cercanas_y_zona_no_crecen_con_las_cajas(): void
    {
        $this->comparar('troncales-cercanas');
        $this->comparar('zona');
    }
}
