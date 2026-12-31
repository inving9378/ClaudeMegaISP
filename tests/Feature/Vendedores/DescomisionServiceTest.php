<?php

namespace Tests\Feature\Vendedores;

use App\Models\User;
use App\Modules\Addons\Vendedores\Models\SellerDecommissionEvent;
use App\Modules\Addons\Vendedores\Services\DescomisionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * #3850: motor de descomisión con datos inventados creados por la propia prueba.
 * El flag solo se enciende dentro de la prueba (nunca en config). DatabaseTransactions: nada queda escrito.
 */
class DescomisionServiceTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $sellerId;

    private int $userId;

    private int $statusActivo;

    private int $statusBloqueado;

    private int $base = 98000000;

    protected function setUp(): void
    {
        parent::setUp();
        config(['descomision.enabled' => true, 'descomision.ventana_dias' => 30, 'descomision.status_bloqueado' => 'Bloqueado']);

        $this->statusActivo = $this->estadoVendedor('Activo');
        $this->statusBloqueado = $this->estadoVendedor('Bloqueado');
        $tipo = DB::table('seller_types')->insertGetId(['name' => 'Tipo prueba descomision', 'created_at' => now(), 'updated_at' => now()]);
        $this->userId = User::create([
            'name' => 'Prueba Descomision', 'login_user' => 'prueba_descom_' . uniqid(), 'estado' => 'activo',
        ])->id;
        $this->sellerId = DB::table('sellers')->insertGetId([
            'user_id' => $this->userId, 'status_id' => $this->statusActivo, 'type_id' => $tipo,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function estadoVendedor(string $nombre): int
    {
        return DB::table('seller_status')->where('name', $nombre)->orderBy('id')->value('id')
            ?? DB::table('seller_status')->insertGetId(['name' => $nombre, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Venta cancelada a los 5 días de activar (dentro de la ventana de 30). */
    private function ventaCancelada(int $n): int
    {
        $id = $this->base + $n;
        DB::table('client_main_information')->insert([
            'client_id' => $id, 'name' => 'Cliente inventado ' . $n, 'estado' => 'Cancelado',
            'seller_id' => $this->userId, 'activation_date' => '2025-03-01',
            'created_at' => '2025-03-01 10:00:00', 'updated_at' => '2025-03-06 10:00:00',
        ]);

        return $id;
    }

    private function pagar(int $clientId): void
    {
        $pago = DB::table('payment_by_rule')->insertGetId([
            'payment_date' => '2025-03-20', 'seller_id' => $this->sellerId, 'payment_method_id' => 1,
            'invoice_number' => 'PRUEBA-DESCOM', 'created_by' => $this->userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $regla = DB::table('commissions_rules')->insertGetId(['name' => 'Regla prueba descomision', 'created_at' => now(), 'updated_at' => now()]);
        $historial = DB::table('history_sellers_rules')->insertGetId([
            'seller_id' => $this->sellerId, 'rule_id' => $regla, 'data' => json_encode([]), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('payment_by_rule_commissions')->insert([
            'start_date' => '2025-03-01', 'end_date' => '2025-03-15', 'payment_id' => $pago, 'rule_id' => $historial, 'amount' => 100,
            'type' => DescomisionService::TIPO_COMISION, 'data' => json_encode([]),
            'sales' => json_encode([['id' => $clientId]]), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function eventos(int $clientId)
    {
        return SellerDecommissionEvent::where('comision_tipo', DescomisionService::TIPO_COMISION)->where('comision_id', $clientId);
    }

    public function test_venta_pendiente_se_descomisiona_y_bloquea_al_vendedor(): void
    {
        $id = $this->ventaCancelada(1);

        $r = (new DescomisionService)->ejecutar();

        $this->assertTrue($r['enabled']);
        $this->assertContains($id, array_column($r['detalle'], 'client_id'));
        $evento = $this->eventos($id)->first();
        $this->assertNotNull($evento);
        $this->assertSame($this->sellerId, (int) $evento->seller_id);
        $this->assertSame(DescomisionService::ESTADO_DESCOMISIONADA, $evento->estado);
        $seller = DB::table('sellers')->where('id', $this->sellerId)->first();
        $this->assertSame($this->statusBloqueado, (int) $seller->status_id);
        $this->assertSame($this->statusActivo, (int) $seller->status_id_antes_de_inactivar);
    }

    public function test_venta_ya_pagada_se_omite(): void
    {
        $id = $this->ventaCancelada(2);
        $this->pagar($id);

        $r = (new DescomisionService)->ejecutar();

        $this->assertGreaterThanOrEqual(1, $r['omitidas_pagadas']);
        $this->assertNotContains($id, array_column($r['detalle'], 'client_id'));
        $this->assertSame(0, $this->eventos($id)->count());
        $this->assertSame($this->statusActivo, (int) DB::table('sellers')->where('id', $this->sellerId)->value('status_id'));
    }

    public function test_es_idempotente(): void
    {
        $id = $this->ventaCancelada(3);
        $svc = new DescomisionService;

        $svc->ejecutar();
        $r2 = $svc->ejecutar();

        $this->assertNotContains($id, array_column($r2['detalle'], 'client_id'));
        $this->assertSame(1, $this->eventos($id)->count());
    }

    public function test_dry_run_no_escribe(): void
    {
        $id = $this->ventaCancelada(4);

        $r = (new DescomisionService)->ejecutar(true);

        $this->assertTrue($r['dry_run']);
        $this->assertContains($id, array_column($r['detalle'], 'client_id'));
        $this->assertSame(0, $this->eventos($id)->count());
        $this->assertSame($this->statusActivo, (int) DB::table('sellers')->where('id', $this->sellerId)->value('status_id'));
    }
}
