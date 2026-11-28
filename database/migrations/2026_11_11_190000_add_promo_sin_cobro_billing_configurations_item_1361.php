<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * #1361 (parte 1 de la promo 3x6, #1356): meses sin cobro que le QUEDAN al cliente (0 a 6) y su
 * motivo, más el permiso propio para capturarlos. Aditiva: NO toca el cobro (eso es #1357) ni
 * migra clientes existentes (todos quedan en 0). El permiso se da con givePermissionTo, nunca sync.
 */
return new class extends Migration
{
    private const PERMISO = 'client_edit_promo_meses_sin_cobro';
    private const ROLES = ['Mostrador', 'super-administrator', 'DESARROLLADOR'];

    public function up(): void
    {
        // La tabla es anterior a las migraciones (no nace de ninguna): en una base armada solo con
        // migraciones —megaisp_fresh_test, la de las pruebas con RefreshDatabase— no existe y
        // Schema::table tronaba, tumbando esas pruebas. Sin la tabla no hay columnas que agregar.
        if (Schema::hasTable('billing_configurations') && ! Schema::hasColumn('billing_configurations', 'promo_meses_sin_cobro')) {
            Schema::table('billing_configurations', function (Blueprint $table) {
                $table->unsignedTinyInteger('promo_meses_sin_cobro')->default(0);
            });
        }
        if (Schema::hasTable('billing_configurations') && ! Schema::hasColumn('billing_configurations', 'promo_motivo')) {
            Schema::table('billing_configurations', function (Blueprint $table) {
                $table->string('promo_motivo')->nullable();
            });
        }

        $permiso = Permission::firstOrCreate(
            ['name' => self::PERMISO, 'guard_name' => 'web'],
            ['description' => 'Capturar los meses sin cobro (promoción 3x6) de un cliente en su configuración de facturación']
        );
        foreach (self::ROLES as $nombre) {
            $rol = Role::where('name', $nombre)->where('guard_name', 'web')->first();
            if ($rol) {
                $rol->givePermissionTo($permiso);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', self::PERMISO)->where('guard_name', 'web')->delete();
        foreach (['promo_meses_sin_cobro', 'promo_motivo'] as $col) {
            if (Schema::hasColumn('billing_configurations', $col)) {
                Schema::table('billing_configurations', function (Blueprint $table) use ($col) {
                    $table->dropColumn($col);
                });
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
