<?php

namespace Tests\Feature\Talento;

use App\Modules\Addons\Talento\Services\DepartamentoCatalogo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * 30-dic-2026: pruebas de los comandos talento:carpetas-exportar, talento:carpetas-importar y
 * talento:normalizar-departamentos, y de DepartamentoCatalogo. Datos sintéticos dentro de una transacción.
 * Correr SOLO por nombre de archivo contra megaisp_test.
 */
class ComandosCarpetasDepartamentosTest extends TestCase
{
    use CatalogoDeCarpetasDePrueba, CreatesApplication, DatabaseTransactions;

    private string $zip;

    private string $login;

    private int $carpeta;

    private string $titulo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        Storage::fake('local');
        $this->zip = tempnam(sys_get_temp_dir(), 'cmdcarp') . '.zip';
    }

    protected function tearDown(): void
    {
        @unlink($this->zip);
        parent::tearDown();
    }

    private function colaborador(string $departamento = 'Planta externa', ?string $login = null): array
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => $login ?? 'sint_cmd_' . Str::lower(Str::random(8)), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $col = DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $id, 'type' => 'interno', 'status' => 'active', 'department' => $departamento,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$id, $col];
    }

    /** Una carpeta del jefe con 2 puntos de ruta y 1 pin. */
    private function carpetaConPin(): void
    {
        $this->sembrarCatalogoDeCarpetas();
        $this->login = 'sint_cmd_' . Str::lower(Str::random(8));
        [$jefe, $col] = $this->colaborador('Planta externa', $this->login);
        $sufijo = Str::random(6);
        $this->titulo = "Carpeta sintética {$sufijo}";
        $cat = DB::table('talento_hallazgo_categorias')->insertGetId(['nombre' => "Corte {$sufijo}", 'grupo' => "Grupo {$sufijo}", 'activo' => true, 'created_at' => now(), 'updated_at' => now()]);
        $creada = now()->subDays(2)->startOfSecond();
        $this->carpeta = DB::table('talento_recorridos')->insertGetId([
            'colaborador_id' => $col, 'titulo' => $this->titulo, 'iniciado_por' => 'colaborador', 'modo' => 'a_pie', 'fuente' => 'app',
            'estado' => 'borrador', 'created_by' => $jefe, 'updated_by' => $jefe, 'created_at' => $creada, 'updated_at' => $creada,
        ]);
        DB::table('talento_recorrido_puntos')->insert([
            ['recorrido_id' => $this->carpeta, 'lat' => 19.73, 'lng' => -99.09, 't' => $creada->timestamp],
            ['recorrido_id' => $this->carpeta, 'lat' => 19.74, 'lng' => -99.08, 't' => $creada->timestamp + 60],
        ]);
        DB::table('talento_hallazgos')->insert([
            'recorrido_id' => $this->carpeta, 'categoria_id' => $cat, 'descripcion' => 'Pin sintético', 'lat' => 19.73, 'lng' => -99.09,
            'estado' => 'pendiente', 'orden' => 1, 'created_by' => $jefe, 'updated_by' => $jefe, 'created_at' => $creada, 'updated_at' => $creada,
        ]);
    }

    private function borrarCarpeta(): void
    {
        DB::table('talento_hallazgos')->where('recorrido_id', $this->carpeta)->delete();
        DB::table('talento_recorrido_puntos')->where('recorrido_id', $this->carpeta)->delete();
        DB::table('talento_recorridos')->where('id', $this->carpeta)->delete();
    }

    /** @return array{carpetas:int,puntos:int,pines:int} */
    private function estructura(): array
    {
        $ids = DB::table('talento_recorridos')->where('titulo', $this->titulo)->pluck('id');

        return [
            'carpetas' => $ids->count(),
            'puntos' => DB::table('talento_recorrido_puntos')->whereIn('recorrido_id', $ids)->count(),
            'pines' => DB::table('talento_hallazgos')->whereIn('recorrido_id', $ids)->where('descripcion', 'Pin sintético')->count(),
        ];
    }

    private function exportar(): void
    {
        $this->artisan('talento:carpetas-exportar', ['login' => $this->login, '--salida' => $this->zip])->assertExitCode(0);
        $this->assertFileExists($this->zip);
    }

    public function test_exportar_e_importar_devuelve_la_misma_estructura(): void
    {
        $this->carpetaConPin();
        $antes = $this->estructura();
        $this->assertSame(['carpetas' => 1, 'puntos' => 2, 'pines' => 1], $antes);

        $this->exportar();
        $this->borrarCarpeta();
        $this->assertSame(['carpetas' => 0, 'puntos' => 0, 'pines' => 0], $this->estructura());

        $this->artisan('talento:carpetas-importar', ['archivo' => $this->zip, '--aplicar' => true])->assertExitCode(0);

        $this->assertSame($antes, $this->estructura());
    }

    public function test_importar_dos_veces_no_duplica(): void
    {
        $this->carpetaConPin();
        $this->exportar();
        $this->borrarCarpeta();

        $this->artisan('talento:carpetas-importar', ['archivo' => $this->zip, '--aplicar' => true])->assertExitCode(0);
        $despues = $this->estructura();

        $this->artisan('talento:carpetas-importar', ['archivo' => $this->zip, '--aplicar' => true])->assertExitCode(1);
        $this->assertSame($despues, $this->estructura(), 'La segunda importación no escribe nada.');
    }

    public function test_importar_en_simulacion_no_escribe(): void
    {
        $this->carpetaConPin();
        $this->exportar();
        $this->borrarCarpeta();

        $this->artisan('talento:carpetas-importar', ['archivo' => $this->zip])->assertExitCode(0);

        $this->assertSame(['carpetas' => 0, 'puntos' => 0, 'pines' => 0], $this->estructura());
    }

    public function test_exportar_de_alguien_sin_ficha_falla_sin_crear_archivo(): void
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sin ficha', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_sf_' . Str::lower(Str::random(8)), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $login = DB::table('users')->where('id', $id)->value('login_user');

        $this->artisan('talento:carpetas-exportar', ['login' => $login, '--salida' => $this->zip])->assertExitCode(1);
        $this->assertSame(0, (int) @filesize($this->zip), 'No se exporta nada.');
    }

    public function test_el_catalogo_normaliza_acentos_mayusculas_y_equivalencias(): void
    {
        $this->assertSame('Planta externa', DepartamentoCatalogo::normalizar('PLANTA EXTERNA'));
        $this->assertSame('Planta externa', DepartamentoCatalogo::normalizar('  planta externa '));
        $this->assertSame('Planta interna', DepartamentoCatalogo::normalizar('TECNICO PI'));
        $this->assertSame('Planta externa', DepartamentoCatalogo::normalizar('Plánta Extérna'));
        $this->assertNull(DepartamentoCatalogo::normalizar('Cocina'));
        $this->assertNull(DepartamentoCatalogo::normalizar('   '));
        $this->assertNull(DepartamentoCatalogo::normalizar(null));
    }

    public function test_el_catalogo_incluye_los_departamentos_por_rol(): void
    {
        $dep = 'Depto Sintético ' . Str::random(5);
        DB::table('talento_role_departments')->insert(['role_name' => 'ROL_SINT_' . Str::random(5), 'department' => $dep, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertContains($dep, DepartamentoCatalogo::lista());
        $this->assertSame($dep, DepartamentoCatalogo::normalizar(Str::upper($dep)));
    }

    public function test_normalizar_en_simulacion_no_escribe(): void
    {
        [, $a] = $this->colaborador('PLANTA EXTERNA');
        [, $b] = $this->colaborador('Planta externa');
        [, $c] = $this->colaborador('Cocina');

        $this->artisan('talento:normalizar-departamentos')->assertExitCode(0);

        $this->assertSame('PLANTA EXTERNA', DB::table('talento_colaboradores')->where('id', $a)->value('department'));
        $this->assertSame('Planta externa', DB::table('talento_colaboradores')->where('id', $b)->value('department'));
        $this->assertSame('Cocina', DB::table('talento_colaboradores')->where('id', $c)->value('department'));
    }

    public function test_normalizar_con_apply_y_el_interruptor_apagado_no_escribe(): void
    {
        config(['unificacion.interruptores.departamentos_catalogo_c4b' => false]);
        [, $a] = $this->colaborador('PLANTA EXTERNA');

        $this->artisan('talento:normalizar-departamentos', ['--apply' => true])->assertExitCode(1);

        $this->assertSame('PLANTA EXTERNA', DB::table('talento_colaboradores')->where('id', $a)->value('department'));
    }

    public function test_normalizar_con_apply_cambia_solo_lo_que_tiene_equivalencia_y_se_revierte(): void
    {
        if (! trim((string) shell_exec('command -v mysqldump 2>/dev/null'))) {
            $this->markTestSkipped('Sin mysqldump no hay respaldo y el comando no escribe.');
        }
        $dir = sys_get_temp_dir() . '/resp-dep-' . Str::random(8);
        config(['unificacion.interruptores.departamentos_catalogo_c4b' => true, 'unificacion.departamentos.respaldo_dir' => $dir]);
        [, $a] = $this->colaborador('PLANTA EXTERNA');
        [, $b] = $this->colaborador('Ventás');
        [, $c] = $this->colaborador('Cocina');

        $this->artisan('talento:normalizar-departamentos', ['--apply' => true])->assertExitCode(0);

        $dep = fn ($id) => DB::table('talento_colaboradores')->where('id', $id)->value('department');
        $this->assertSame('Planta externa', $dep($a));
        $this->assertSame('Ventas', $dep($b));
        $this->assertSame('Cocina', $dep($c), 'Sin equivalencia se deja igual.');

        $json = glob($dir . '/talento_colaboradores-department-*.json')[0] ?? null;
        $this->assertNotNull($json, 'Dejó el respaldo JSON.');

        $this->artisan('talento:normalizar-departamentos', ['--revertir' => $json])->assertExitCode(0);
        $this->assertSame('PLANTA EXTERNA', $dep($a));
        $this->assertSame('Ventás', $dep($b));

        array_map('unlink', glob($dir . '/*'));
        @rmdir($dir);
    }

    public function test_revertir_con_un_respaldo_ilegible_falla(): void
    {
        $this->artisan('talento:normalizar-departamentos', ['--revertir' => '/tmp/no-existe-' . Str::random(8) . '.json'])->assertExitCode(1);
    }
}
