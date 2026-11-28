<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Rol «Supervisor de área» (item #1863). Aditivo: solo crea el rol si falta. */
return new class extends Migration
{
    public function up(): void
    {
        Role::firstOrCreate(['name' => 'Supervisor de área', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::where('name', 'Supervisor de área')->where('guard_name', 'web')->delete();
    }
};
