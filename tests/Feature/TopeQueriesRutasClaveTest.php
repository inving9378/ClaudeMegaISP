<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Item #1491 (F4e de #1457) — tope de NÚMERO de consultas SQL (no de ms: el steal del hipervisor los
 * vuelve inestables) en rutas clave. Mismo patrón que MapaRed/RendimientoApiTest: medir con DB::listen,
 * tope = baseline medido × 1.5 (tolerancia de RendimientoMetas). Correr SOLO por nombre de archivo
 * (megaisp_test).
 */
class TopeQueriesRutasClaveTest extends TestCase
{
    use DatabaseTransactions;

    /** ruta => consultas medidas hoy con la BD de pruebas vacía (torre midió 0: piso 2; cada una se topa en baseline × 1.5). */
    private const BASELINE = [
        '/flotas/api/vehiculos' => 2,
        '/api/roadmap/torre'    => 2,
        '/cliente/listar'       => 12,
        '/talento'              => 2,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class);
        $this->actingAs(User::query()->first() ?? User::factory()->create());
    }

    private function verificar(string $url): void
    {
        $n = 0;
        DB::listen(function () use (&$n) { $n++; });
        $resp = $this->get($url, ['Accept' => 'application/json']);
        $this->assertLessThan(500, $resp->getStatusCode(), "{$url}: error de servidor");
        fwrite(STDERR, "\n[queries] {$url}: {$n} consultas (status {$resp->getStatusCode()})\n");
        $tope = (int) ceil(self::BASELINE[$url] * (1 + \Tests\Feature\MapaRed\RendimientoMetas::TOLERANCIA));
        $this->assertLessThanOrEqual($tope, $n, "{$url}: demasiadas consultas SQL (tope {$tope})");
    }

    public function test_flotas_vehiculos(): void { $this->verificar('/flotas/api/vehiculos'); }
    public function test_roadmap_torre(): void { $this->verificar('/api/roadmap/torre'); }
    public function test_cliente_listar(): void { $this->verificar('/cliente/listar'); }
    public function test_talento(): void { $this->verificar('/talento'); }
}
