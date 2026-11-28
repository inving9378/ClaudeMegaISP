<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El seed de junio (2026_06_08_100200) ligó TECNICO_INSTALADOR a «Planta externa» y TECNICO_PLANTA a «Planta
 * interna», al revés de lo que define la migración del 17-nov-2026 con la que se pone el puesto a cada técnico
 * (instalador = planta interna; planta = planta externa). Se corrige la tabla y la ficha de quien ya tenga uno
 * solo de esos dos roles con el departamento equivocado. Quien tenga los dos se deja como está.
 */
return new class extends Migration
{
    // rol => [departamento equivocado, departamento correcto]
    private const CAMBIOS = [
        'TECNICO_INSTALADOR' => ['Planta externa', 'Planta interna'],
        'TECNICO_PLANTA'     => ['Planta interna', 'Planta externa'],
    ];

    public function up(): void
    {
        $this->aplicar(0, 1);
    }

    public function down(): void
    {
        $this->aplicar(1, 0);
    }

    private function aplicar(int $de, int $a): void
    {
        if (! Schema::hasTable('talento_role_departments')) {
            return;
        }

        foreach (self::CAMBIOS as $rol => $departamentos) {
            DB::table('talento_role_departments')
                ->where('role_name', $rol)
                ->where('department', $departamentos[$de])
                ->update(['department' => $departamentos[$a], 'updated_at' => now()]);

            if (! Schema::hasTable('talento_colaboradores')) {
                continue;
            }

            $otro = array_values(array_diff(array_keys(self::CAMBIOS), [$rol]))[0];
            $usuarios = $this->usuariosConRol($rol)->diff($this->usuariosConRol($otro));

            DB::table('talento_colaboradores')
                ->whereIn('user_id', $usuarios->all())
                ->where('department', $departamentos[$de])
                ->update(['department' => $departamentos[$a], 'updated_at' => now()]);
        }
    }

    private function usuariosConRol(string $rol)
    {
        return DB::table('model_has_roles as m')
            ->join('roles as r', 'r.id', '=', 'm.role_id')
            ->where('r.name', $rol)
            ->where('m.model_type', 'App\\Models\\User')
            ->pluck('m.model_id');
    }
};
