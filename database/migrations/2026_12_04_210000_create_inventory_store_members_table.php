<?php

use App\Modules\Core\Security\Services\PermissionSyncService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Inventario · Fase 1 (#2374): personas con acceso a cada almacén, con nivel visor / operador /
 * responsable, y el permiso general «Ver todos los almacenes» (solo lectura).
 *
 * ADITIVA: tabla nueva + el `user_id` actual de cada almacén pasa a ser su responsable (la columna
 * `user_id` NO se toca). down() quita la tabla y el permiso; `user_id` sigue intacto, así que no se
 * pierde ningún responsable.
 */
return new class extends Migration
{
    private const PERMISO = 'inventory_store_view_all';

    public function up(): void
    {
        if (! Schema::hasTable('inventory_store_members')) {
            Schema::create('inventory_store_members', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('inventory_store_id');
                $table->unsignedBigInteger('user_id');
                $table->string('level', 20); // visor | operador | responsable
                $table->timestamps();
                $table->unique(['inventory_store_id', 'user_id'], 'inv_store_members_unique');
                $table->index('user_id');
            });
        }

        $now = now();
        DB::table('inventory_stores')->whereNotNull('user_id')->orderBy('id')->each(function ($s) use ($now) {
            DB::table('inventory_store_members')->updateOrInsert(
                ['inventory_store_id' => $s->id, 'user_id' => $s->user_id],
                ['level' => 'responsable', 'created_at' => $now, 'updated_at' => $now]
            );
        });

        Permission::firstOrCreate(
            ['name' => self::PERMISO, 'guard_name' => 'web'],
            ['description' => 'Inventario: ver todos los almacenes (solo lectura)']
        );
        app(PermissionSyncService::class)->syncPermissionToBaseRoles(self::PERMISO);
        // Decisión Irving (#2374 q1): el Administrador conserva la vista general vía este permiso.
        $admin = Role::where('name', 'Administrador')->where('guard_name', 'web')->first();
        if ($admin) {
            $admin->givePermissionTo(self::PERMISO);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_store_members');
        Permission::where('name', self::PERMISO)->delete();
    }
};
