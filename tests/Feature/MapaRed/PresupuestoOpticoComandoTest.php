<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Item #4077 (seguimiento de #3789) — mapared:validar-presupuesto-optico es de solo lectura:
 * correrlo no cambia ninguna tabla del mapa. Datos inventados.
 */
class PresupuestoOpticoComandoTest extends TestCase
{
    use DatabaseTransactions;

    private const TABLAS = [
        'mapared_enlaces_servicio',
        'mapared_cables',
        'mapared_hilos',
        'mapared_puertos',
        'mapared_empalmes',
        'mapared_splitters',
    ];

    private function conteos(): array
    {
        $c = [];
        foreach (self::TABLAS as $t) {
            $c[$t] = DB::table($t)->count();
        }

        return $c;
    }

    public function test_no_escribe_sin_enlaces_evaluables(): void
    {
        DB::table('mapared_enlaces_servicio')->delete();
        $antes = $this->conteos();

        $this->artisan('mapared:validar-presupuesto-optico')->assertExitCode(0);

        $this->assertSame($antes, $this->conteos());
    }

    public function test_no_escribe_con_un_enlace_inventado(): void
    {
        DB::table('mapared_enlaces_servicio')->insert([
            'cliente_nombre' => 'CLIENTE INVENTADO 4077',
            'ont_serie' => 'TEST4077000001',
            'puerto_nap_id' => 999999999,
            'fecha_alta' => '2026-01-01',
            'estado' => 'activo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $antes = $this->conteos();

        $this->artisan('mapared:validar-presupuesto-optico', ['--muestra' => 1])->assertExitCode(0);

        $this->assertSame($antes, $this->conteos());
    }
}
