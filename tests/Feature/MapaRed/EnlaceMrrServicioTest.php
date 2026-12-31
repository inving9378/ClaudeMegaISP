<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedEnlaceServicio;
use App\Modules\Addons\MapaRed\Services\MapaRedEnlaceMrrService;
use App\Modules\Core\Clientes\Models\ClientMainInformation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Item #4369/#4370 — MapaRedEnlaceMrrService: cliente resuelto por NOMBRE (nunca por id) y MRR
 * agregado de varios enlaces. Clientes, planes y montos inventados; no lee facturación real.
 */
class EnlaceMrrServicioTest extends TestCase
{
    use DatabaseTransactions;

    private ?int $usuarioId = null;

    private function cliente(string $nombre, string $estado = 'Activo'): int
    {
        $this->usuarioId ??= \App\Models\User::factory()->create()->id;
        $id = DB::table('clients')->insertGetId(['created_by' => $this->usuarioId, 'updated_by' => $this->usuarioId]);
        DB::table('client_main_information')->insert([
            'client_id' => $id, 'name' => $nombre, 'father_last_name' => 'PRUEBA', 'mother_last_name' => 'SINTETICO',
            'estado' => $estado,
        ]);

        return $id;
    }

    private function servicioActivo(int $clientId, int $precio): void
    {
        $bundleId = DB::table('bundles')->insertGetId(['title' => 'PLAN PRUEBA 4370 ' . uniqid(), 'price' => $precio]);
        DB::table('client_bundle_services')->insert([
            'client_id' => $clientId, 'bundle_id' => $bundleId, 'price' => $precio, 'estado' => 'Activo',
            'contract_start_date' => '01/01/2026', 'automatic_renewal' => 0,
        ]);
    }

    private function enlace(string $nombre): MapaRedEnlaceServicio
    {
        return MapaRedEnlaceServicio::create([
            'cliente_nombre' => $nombre, 'ont_serie' => 'ONT-4370-' . uniqid(),
            'puerto_nap_id' => 0, 'fecha_alta' => '2026-01-01', 'estado' => 'activo',
        ]);
    }

    public function test_enlace_sin_cliente_suma_cero(): void
    {
        $r = app(MapaRedEnlaceMrrService::class)->calcular([$this->enlace('NADIE INVENTADO 4370 X')]);

        $this->assertSame(0, $r['total_clientes']);
        $this->assertSame(1, $r['clientes_sin_vincular']);
        $this->assertSame(0.0, $r['mrr_total']);
        $this->assertSame('sin_match', $r['detalle'][0]['motivo_sin_vincular']);
    }

    public function test_cliente_se_resuelve_por_nombre_y_no_por_id(): void
    {
        $id = $this->cliente('ANA SINTETICA 4370');
        $this->servicioActivo($id, 300);

        $r = app(MapaRedEnlaceMrrService::class)->calcular([$this->enlace('  ana   sintética 4370 prueba sintetico ')]);

        $this->assertSame($id, $r['detalle'][0]['cliente_id']);
        $this->assertTrue($r['detalle'][0]['vinculado']);
        $this->assertSame(1, $r['total_clientes']);
        $this->assertSame(300.0, $r['mrr_total']);
    }

    public function test_mrr_agregado_de_tres_enlaces(): void
    {
        $a = $this->cliente('LUIS SINTETICO 4370A');
        $b = $this->cliente('MARTA SINTETICA 4370B', 'Bloqueado');
        $c = $this->cliente('PEDRO SINTETICO 4370C', 'Cancelado');
        $this->servicioActivo($a, 400);
        $this->servicioActivo($b, 250);
        $this->servicioActivo($c, 999); // Cancelado: aparece en detalle pero no suma

        $r = app(MapaRedEnlaceMrrService::class)->calcular([
            $this->enlace('LUIS SINTETICO 4370A PRUEBA SINTETICO'),
            $this->enlace('MARTA SINTETICA 4370B PRUEBA SINTETICO'),
            $this->enlace('PEDRO SINTETICO 4370C PRUEBA SINTETICO'),
        ]);

        $this->assertSame(2, $r['total_clientes']);
        $this->assertSame(0, $r['clientes_sin_vincular']);
        $this->assertSame(650.0, $r['mrr_total']);
        $this->assertCount(3, $r['detalle']);
        $this->assertFalse(collect($r['detalle'])->firstWhere('cliente_id', $c)['cuenta_en_mrr']);
    }
}
