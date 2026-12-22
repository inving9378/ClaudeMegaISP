<?php

namespace Tests\Feature;

use App\Http\Traits\IncludeLibraryTrait;
use App\Models\Module;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Las librerías JS viejas de config/librerias.php ya no salen en cada pantalla: el layout no las imprime
 * y quien las usa las pide con cargarLibreria() (resources/js/helpers/librerias.js). Desde el 22-dic,
 * tampoco sus hojas de estilo.
 */
class LibreriasBajoDemandaTest extends TestCase
{
    use DatabaseTransactions;

    public function test_el_modulo_ya_no_imprime_las_librerias_viejas_pero_si_lo_demas(): void
    {
        $modulo = 'ModuloPruebaLibrerias';
        $moduloId = DB::table('modules')->insertGetId(['name' => $modulo, 'is_main' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $paquetes = [
            ['select2', '/plugins/select2/js/select2.min.js', 'js'],
            ['pdfmake', '/assets/libs/pdfmake/build/pdfmake.min.js', 'js'],
            ['otra', '/plugins/otra-libreria/otra.min.js', 'js'],
            ['select2 css', '/plugins/select2/css/select2.min.css', 'css'],
            ['choices css', 'assets/libs/choices.js/public/assets/styles/choices.min.css', 'css'],
            ['toastr css', '/plugins/toastr/build/toastr.min.css', 'css'],
            ['datatables css', '/assets/libs/datatables.net-bs4/css/dataTables.bootstrap4.min.css', 'css'],
            ['otra css', '/plugins/otra-libreria/otra.min.css', 'css'],
        ];
        foreach ($paquetes as [$nombre, $url, $tipo]) {
            $id = DB::table('packages')->insertGetId(['name' => $nombre, 'url' => $url, 'type' => $tipo, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('crud_packages')->insert(['package_id' => $id, 'crud_package_id' => $moduloId, 'crud_package_type' => Module::class]);
        }

        $vista = new class {
            use IncludeLibraryTrait;

            public array $data = [];
        };
        $vista->includeLibraryDinamic('App\\Models\\' . $modulo);

        $this->assertSame(['/plugins/otra-libreria/otra.min.js'], collect($vista->data['packages']['js'])->pluck('url')->all());
        $this->assertSame(['/plugins/otra-libreria/otra.min.css'], collect($vista->data['packages']['css'])->pluck('url')->all());
    }

    public function test_las_rutas_bajo_demanda_coinciden_con_el_cargador_y_existen(): void
    {
        $cargador = file_get_contents(resource_path('js/helpers/librerias.js'));
        preg_match('/const LIBRERIAS = \{(.*?)^\};/ms', $cargador, $bloque);
        preg_match_all('/^\s{4}(\w+): \{(.*?)^\s{4}\},/ms', $bloque[1] ?? '', $m, PREG_SET_ORDER);
        $enJs = ['js' => [], 'css' => []];
        foreach ($m as [, $nombre, $cuerpo]) {
            foreach (['js', 'css'] as $tipo) {
                if (preg_match('/^\s{8}' . $tipo . ': \[([^\]]*)\]/m', $cuerpo, $lista)) {
                    preg_match_all('/"([^"]+)"/', $lista[1], $rutas);
                    $enJs[$tipo][$nombre] = $rutas[1];
                }
            }
        }

        $this->assertNotEmpty($enJs['js'], 'No se pudo leer la lista de resources/js/helpers/librerias.js');
        $this->assertSame(config('librerias.bajo_demanda'), $enJs['js']);
        $this->assertEquals(config('librerias.estilos_bajo_demanda'), $enJs['css']);
        foreach (array_merge(...array_values($enJs['js']), ...array_values($enJs['css'])) as $ruta) {
            $this->assertFileExists(public_path(ltrim($ruta, '/')));
        }
    }
}
