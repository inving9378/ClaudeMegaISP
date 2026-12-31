<?php

namespace Tests\Feature\Clientes;

use App\Models\Payment;
use App\Models\Transaction;
use App\Models\User;
use App\Modules\Core\Clientes\Models\Client;
use App\Modules\Core\Clientes\Models\ClientInvoice;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #3717: pagos, transacciones y facturas de la ficha del cliente (table / store / destroy).
 * Solo lectura del comportamiento actual; clientes y movimientos inventados, revertidos al terminar.
 * Ejecutar: php artisan test tests/Feature/Clientes/MovimientosFichaClienteTest.php
 */
class MovimientosFichaClienteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->admin = User::create(['name' => 'Prueba 3717', 'login_user' => 'prueba_3717_' . uniqid()])->fresh();
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->admin->fresh());
    }

    private function cliente(): Client
    {
        $u = $this->admin->id;
        $id = DB::table('clients')->insertGetId([
            'created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('client_main_information')->insert([
            'client_id' => $id, 'name' => 'Cliente Inventado 3717', 'estado' => 'Activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // El observer del pago corre PaymentClientJob, que necesita el saldo del cliente.
        DB::table('balances')->insert([
            'amount' => 0, 'balanceable_id' => $id, 'balanceable_type' => 'App\\Models\\Client',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Client::findOrFail($id);
    }

    private function pago(Client $c, float $monto): Payment
    {
        return Payment::create([
            'amount' => $monto, 'payment_method_id' => \App\Models\MethodOfPayment::query()->value('id') ?? 1, 'paymentable_id' => $c->id, 'paymentable_type' => 'App\\Models\\Client',
            'date' => now()->toDateString(), 'receipt' => 'R3717', 'add_by' => $this->admin->id,
        ]);
    }

    private function transaccion(Client $c, float $monto): Transaction
    {
        return Transaction::create(['client_id' => $c->id, 'type' => 'credit', 'credit' => $monto, 'account_balance' => 0, 'cantidad' => 1, 'price' => $monto, 'iva' => 0, 'add_to_invoice' => 0, 'company_balance' => 0, 'movement' => 'Prueba', 'transactionable_id' => $c->id, 'transactionable_type' => 'App\\Models\\Client', 'total' => $monto, 'description' => 'Inventada 3717', 'date' => now()->toDateString()]);
    }

    private function factura(Client $c, int $numero): ClientInvoice
    {
        return ClientInvoice::create(['client_id' => $c->id, 'number' => $numero, 'total' => 100, 'added_by' => 0]);
    }

    private function cuerpoTabla(Client $c): array
    {
        return ['data' => ['idModule' => $c->id, 'columns' => [['data' => 'id']]], 'limits' => 50, 'order' => 'id', 'dir' => 'asc', 'draw' => 1];
    }

    public function test_table_de_pagos_solo_devuelve_filas_del_cliente(): void
    {
        $a = $this->cliente();
        $b = $this->cliente();
        $pa = $this->pago($a, 10);
        $this->pago($b, 20);

        $r = $this->postJson('/cliente/billing/payment/table', $this->cuerpoTabla($a)); $r->assertOk();

        $this->assertSame(1, $r->json('recordsTotal'));
        $this->assertCount(1, $r->json('data'));
        $this->assertSame($pa->id, (int) $r->json('data.0.id'));
    }

    public function test_table_de_transacciones_solo_devuelve_filas_del_cliente(): void
    {
        $a = $this->cliente();
        $b = $this->cliente();
        $ta = $this->transaccion($a, 10);
        $this->transaccion($b, 20);

        $r = $this->postJson('/cliente/billing/transaction/table', $this->cuerpoTabla($a))->assertOk();

        $this->assertSame(1, $r->json('recordsTotal'));
        $this->assertSame($ta->id, (int) $r->json('data.0.id'));
    }

    public function test_table_de_facturas_solo_devuelve_filas_del_cliente(): void
    {
        $a = $this->cliente();
        $b = $this->cliente();
        $fa = $this->factura($a, 771701);
        $this->factura($b, 771702);

        $r = $this->postJson('/cliente/billing/invoice/table', $this->cuerpoTabla($a))->assertOk();

        $this->assertSame(1, $r->json('recordsTotal'));
        $this->assertSame($fa->id, (int) $r->json('data.0.id'));
    }

    public function test_store_de_transaccion_sin_monto_da_error_de_validacion(): void
    {
        $c = $this->cliente();

        $this->postJson("/cliente/billing/transaction/crear/{$c->id}", ['type' => 'credit', 'description' => 'x'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cantidad', 'price']);

        $this->assertSame(0, Transaction::where('client_id', $c->id)->count());
    }

    public function test_destroy_de_pago_de_otro_cliente_que_no_es_el_ultimo_no_lo_borra(): void
    {
        $a = $this->cliente();
        $p1 = $this->pago($a, 10);
        $this->pago($a, 20); // el último del cliente

        $this->postJson("/cliente/billing/payment/destroy/{$p1->id}")
            ->assertStatus(500)
            ->assertJsonPath('error', 'Error al eliminar el pago: Solo se puede eliminar el ultimo pago');

        $this->assertNotNull(Payment::find($p1->id));
    }

    public function test_destroy_de_pago_inexistente_no_borra_nada(): void
    {
        $a = $this->cliente();
        $p = $this->pago($a, 10);

        $this->postJson('/cliente/billing/payment/destroy/99999999')
            ->assertStatus(500)
            ->assertJsonPath('error', 'Error al eliminar el pago: Registro no encontrado');

        $this->assertNotNull(Payment::find($p->id));
    }
}
