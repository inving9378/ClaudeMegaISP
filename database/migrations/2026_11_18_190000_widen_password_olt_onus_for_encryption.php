<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #1684 (H3 de #1606): el payload cifrado de olt_onus.password no cabe en varchar(255) con
 * contraseñas largas. Solo se ensancha a TEXT (aditivo, no toca datos). El cifrado de los
 * datos existentes lo hace `olt:cifrar-password-onus`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('olt_onus') && Schema::hasColumn('olt_onus', 'password')) {
            DB::statement('ALTER TABLE olt_onus MODIFY password TEXT NULL');
        }
    }

    public function down(): void
    {
        // Sin reversa: reducir a varchar(255) truncaría payloads cifrados.
    }
};
