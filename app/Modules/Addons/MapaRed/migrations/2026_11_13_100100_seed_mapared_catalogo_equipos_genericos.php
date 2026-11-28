<?php

use App\Modules\Addons\MapaRed\Models\MapaRedEquipoModelo;
use App\Modules\Core\Security\Services\PermissionSyncService;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Item #1399 (M-S3) — permiso del catálogo de equipos y modelos GENÉRICOS (sin marcas reales).
 * Idempotente: no duplica modelos si ya existen por tipo+nombre.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permiso = 'mapa_red_equipos_catalogo_manage';
        Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
        app(PermissionSyncService::class)->syncPermissionToBaseRoles($permiso);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (MapaRedEquipoModelo::genericos() as $m) {
            if (MapaRedEquipoModelo::where('tipo', $m['tipo'])->where('nombre', $m['nombre'])->exists()) {
                continue;
            }
            $modelo = MapaRedEquipoModelo::create([
                'tipo' => $m['tipo'], 'nombre' => $m['nombre'], 'alto_u' => $m['alto_u'],
            ]);
            foreach ($m['puertos'] as $p) {
                $modelo->plantillas()->create($p);
            }
        }
    }

    public function down(): void
    {
        // Forward-only: puede haber equipos instalados desde estos modelos.
    }
};
