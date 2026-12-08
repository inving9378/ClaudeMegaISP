<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 8-dic-2026: «Para qué es» de cada rol, que se escribe desde Administración → Roles. Solo agrega la columna
 * (vacía): el texto lo escribe quien sabe para qué es cada rol.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('roles', 'descripcion')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->string('descripcion', 500)->nullable()->after('guard_name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('roles', 'descripcion')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->dropColumn('descripcion');
            });
        }
    }
};
