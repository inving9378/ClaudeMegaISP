<?php

namespace Tests\Feature\Talento;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\CreatesApplication;

/**
 * Item #2270: talento:rellenar-proyecto-tipos — simula por defecto, solo rellena NULL por nombre único
 * y se puede revertir. Datos sintéticos; correr SOLO por nombre (megaisp_test, transacción que se deshace).
 */
class RellenarProyectoTiposTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        // Aparta lo que traiga la base de pruebas para que los nombres sembrados sean los únicos.
        DB::table('talento_work_order_types')->update(['name' => DB::raw("CONCAT('previo-', id)")]);
        DB::table('projects')->update(['title' => DB::raw("CONCAT('previo-', id)")]);
        $this->dir = sys_get_temp_dir() . '/rellenar-proyecto-' . uniqid();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function proyecto(string $titulo, bool $borrado = false): int
    {
        return DB::table('projects')->insertGetId([
            'title' => $titulo, 'project_lead' => '1', 'deleted_at' => $borrado ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function tipo(string $nombre, ?int $proyecto = null): int
    {
        return DB::table('talento_work_order_types')->insertGetId([
            'name' => $nombre, 'project_id' => $proyecto, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function proyectoDe(int $tipo): ?int
    {
        return DB::table('talento_work_order_types')->where('id', $tipo)->value('project_id');
    }

    private function correr(array $opciones = []): string
    {
        $this->assertSame(0, Artisan::call('talento:rellenar-proyecto-tipos', $opciones + ['--dir' => $this->dir]));

        return Artisan::output();
    }

    public function test_sin_banderas_solo_simula(): void
    {
        $this->proyecto('INSTALACIONES');
        $tipo = $this->tipo('Instalación nueva');

        $salida = $this->correr();

        $this->assertStringContainsString('Simulación', $salida);
        $this->assertNull($this->proyectoDe($tipo));
        $this->assertDirectoryDoesNotExist($this->dir);
    }

    public function test_aplica_por_nombre_normalizado_y_se_revierte(): void
    {
        $this->proyecto('Reparación', true); // borrado: no cuenta
        $reparacion = $this->proyecto('  Reparacion ');
        $otro = $this->proyecto('Otro');
        $nulo = $this->tipo('SOPORTE/REPARACION (GARANTIA) ');
        $this->proyecto('INSTALACIONES');
        $asignado = $this->tipo('Instalación nueva', $otro);

        $this->correr(['--aplicar' => true]);

        $this->assertSame($reparacion, $this->proyectoDe($nulo));
        $this->assertSame($otro, $this->proyectoDe($asignado), 'no pisa un proyecto ya asignado');

        $archivos = File::files($this->dir);
        $this->assertCount(1, $archivos);
        $filas = json_decode(File::get($archivos[0]), true)['filas'];
        $this->assertSame([$nulo], array_column($filas, 'id'));
        $this->assertNull($filas[0]['valor_anterior']);
        $this->assertSame($reparacion, $filas[0]['valor_nuevo']);

        // Segunda corrida: idempotente, sin respaldo nuevo.
        $this->correr(['--aplicar' => true]);
        $this->assertCount(1, File::files($this->dir));

        $this->correr(['--revertir' => $archivos[0]->getPathname()]);
        $this->assertNull($this->proyectoDe($nulo));
        $this->assertSame($otro, $this->proyectoDe($asignado));
    }

    public function test_sin_match_o_ambiguo_queda_nulo_y_se_reporta(): void
    {
        $this->proyecto('INSTALACIONES');
        $this->proyecto('Instalaciones');
        $ambiguo = $this->tipo('Instalación nueva');
        $sinProyecto = $this->tipo('Reubicación');
        $this->proyecto('Inventado');
        $desconocido = $this->tipo('Inventado');
        $this->proyecto('ORDEN DE SERVICIO');
        $repetidoA = $this->tipo('Cambio de equipo');
        $repetidoB = $this->tipo('cambio de equipo');

        $salida = $this->correr(['--aplicar' => true]);

        foreach ([$ambiguo, $sinProyecto, $desconocido, $repetidoA, $repetidoB] as $tipo) {
            $this->assertNull($this->proyectoDe($tipo));
        }
        $this->assertStringContainsString('ambiguo', $salida);
        $this->assertStringContainsString('sin proyecto con ese título', $salida);
        $this->assertStringContainsString('sin correspondencia', $salida);
        $this->assertDirectoryDoesNotExist($this->dir);
    }
}
