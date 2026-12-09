<?php

use App\Modules\Core\Security\Services\PermissionSyncService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * #2612 — Compras: material pedido y recibido, abonos y saldo con el proveedor. Solo aditiva.
 * - inventario_compra_recepciones (+ _renglones): cada entrega del proveedor, con el precio con el que se recibió y
 *   el movimiento de entrada al almacén que generó. Cancelar = movimiento inverso; nada se borra.
 * - inventario_compra_abonos: pagos parciales al proveedor. Cancelar con motivo; nada se borra.
 * - supplier_invoice_items: cierre manual del pendiente (con motivo, quién y cuándo).
 * - Permiso inventory_supplier_invoice_cancelar_movimiento (cancelar abono o recepción): solo
 *   super-administrator + DESARROLLADOR (no termina en .view).
 * No toca compras, existencias ni pagos ya capturados. El down quita solo lo agregado.
 */
return new class extends Migration
{
    private const PERMISO = 'inventory_supplier_invoice_cancelar_movimiento';

    public function up(): void
    {
        if (! Schema::hasTable('inventario_compra_recepciones')) {
            Schema::create('inventario_compra_recepciones', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('supplier_invoice_id')->index();
                $t->date('fecha');
                $t->unsignedBigInteger('inventory_store_id');
                $t->unsignedBigInteger('store_zone_id')->nullable();
                $t->string('nota', 250)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('cancelada_at')->nullable();
                $t->unsignedBigInteger('cancelada_por')->nullable();
                $t->string('motivo_cancelacion', 250)->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('inventario_compra_recepcion_renglones')) {
            Schema::create('inventario_compra_recepcion_renglones', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('recepcion_id');
                $t->unsignedBigInteger('supplier_invoice_item_id');
                $t->decimal('cantidad', 15, 2);
                $t->decimal('precio_unitario', 15, 2);
                $t->unsignedBigInteger('inventory_movement_id')->nullable();
                $t->unsignedBigInteger('movimiento_reverso_id')->nullable();
                $t->timestamps();
                // Nombres cortos: los automáticos pasan de los 64 caracteres de MySQL (#2639).
                $t->index('recepcion_id', 'icrr_recepcion_idx');
                $t->index('supplier_invoice_item_id', 'icrr_supplier_invoice_item_idx');
                $t->index('inventory_movement_id', 'icrr_inventory_movement_idx');
            });
        }
        if (! Schema::hasTable('inventario_compra_abonos')) {
            Schema::create('inventario_compra_abonos', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('supplier_invoice_id')->index();
                $t->date('fecha');
                $t->string('forma', 20);
                $t->decimal('monto', 15, 2);
                $t->string('nota', 250)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('cancelado_at')->nullable();
                $t->unsignedBigInteger('cancelado_por')->nullable();
                $t->string('motivo_cancelacion', 250)->nullable();
                $t->timestamps();
            });
        }
        Schema::table('supplier_invoice_items', function (Blueprint $t) {
            if (! Schema::hasColumn('supplier_invoice_items', 'pendiente_cerrado_at')) {
                $t->timestamp('pendiente_cerrado_at')->nullable();
            }
            if (! Schema::hasColumn('supplier_invoice_items', 'pendiente_cerrado_por')) {
                $t->unsignedBigInteger('pendiente_cerrado_por')->nullable();
            }
            if (! Schema::hasColumn('supplier_invoice_items', 'pendiente_cerrado_motivo')) {
                $t->string('pendiente_cerrado_motivo', 250)->nullable();
            }
        });

        Permission::firstOrCreate(
            ['name' => self::PERMISO, 'guard_name' => 'web'],
            ['description' => 'Cancelar abonos y recepciones de compras a proveedor']
        );
        app(PermissionSyncService::class)->syncPermissionToBaseRoles(self::PERMISO);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('inventario_compra_recepcion_renglones');
        Schema::dropIfExists('inventario_compra_recepciones');
        Schema::dropIfExists('inventario_compra_abonos');
        foreach (['pendiente_cerrado_at', 'pendiente_cerrado_por', 'pendiente_cerrado_motivo'] as $c) {
            if (Schema::hasColumn('supplier_invoice_items', $c)) {
                Schema::table('supplier_invoice_items', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
        Permission::where('name', self::PERMISO)->where('guard_name', 'web')->first()?->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
