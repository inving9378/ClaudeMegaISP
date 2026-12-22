<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Oculta «Categoría» en el alta y la edición de proyectos (Agenda → Proyectos).
 *
 * El campo existe desde 2024 sin opciones ni fuente de datos: el select salía vacío y pedía
 * opciones al servidor sin modelo, que contestaba 422 «Modelo no permitido». Ningún proyecto la
 * tiene llenada. Solo se deja de mostrar: la columna projects.category y la fila de field_modules
 * se conservan, y down() la vuelve a mostrar.
 *
 * El módulo se resuelve por nombre: los ids de modules no coinciden entre dev y prod.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->incluir(0);
    }

    public function down(): void
    {
        $this->incluir(1);
    }

    private function incluir(int $valor): void
    {
        $modulo = DB::table('modules')->where('name', 'Project')->value('id');
        if (! $modulo) {
            return;
        }
        DB::table('field_modules')
            ->where('module_id', $modulo)
            ->where('name', 'category')
            ->whereNull('options')
            ->whereNull('search')
            ->update(['include' => $valor, 'updated_at' => now()]);
    }
};
