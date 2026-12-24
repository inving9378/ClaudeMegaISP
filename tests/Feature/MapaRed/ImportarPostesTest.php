<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * #3174 — mapared:importar-postes (KML/KMZ/Excel) y su reversa por lote.
 * Datos sintéticos dentro de una transacción. Correr SOLO por nombre de archivo (megaisp_test).
 */
class ImportarPostesTest extends TestCase
{
    use DatabaseTransactions;

    private array $archivos = [];

    private int $proyecto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-POSTES']);
    }

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->archivos, 'is_file'));
        parent::tearDown();
    }

    private function archivo(string $extension): string
    {
        return $this->archivos[] = sys_get_temp_dir().'/postes-'.uniqid().'.'.$extension;
    }

    private function kmz(): string
    {
        $punto = fn ($nombre, $lng, $lat) => "<Placemark><name>{$nombre}</name><Point><coordinates>{$lng},{$lat},0</coordinates></Point></Placemark>";
        $kml = '<?xml version="1.0" encoding="UTF-8"?><kml xmlns="http://www.opengis.net/kml/2.2"><Document><name>Levantamiento</name>'
            .$punto('P-1', -99.1001, 19.1001)
            .$punto('P-2', -99.1005, 19.1005)
            .$punto('P-2 bis', -99.1005, 19.1005)
            .'<Placemark><Point><coordinates>-99.2,19.2,0</coordinates></Point></Placemark>'
            .'<Placemark><name>Calle</name><LineString><coordinates>-99.1,19.1,0 -99.2,19.2,0</coordinates></LineString></Placemark>'
            .'</Document></kml>';
        $ruta = $this->archivo('kmz');
        $zip = new \ZipArchive();
        $zip->open($ruta, \ZipArchive::CREATE);
        $zip->addFromString('doc.kml', $kml);
        $zip->close();

        return $ruta;
    }

    private function postes()
    {
        return DB::table('mapared_layers')->where('dialog', 'pole')->where('project_id', $this->proyecto)->orderBy('id')->get();
    }

    private function correr(array $parametros): string
    {
        // Buffer propio: en la primera llamada del proceso Artisan::output() puede llegar vacío.
        $buffer = new BufferedOutput();
        $codigo = Artisan::call('mapared:importar-postes', $parametros, $buffer);
        $salida = $buffer->fetch();
        $this->assertSame(0, $codigo, $salida);

        return $salida;
    }

    public function test_sin_aplicar_no_escribe(): void
    {
        $salida = $this->correr(['archivo' => $this->kmz(), '--proyecto' => $this->proyecto]);

        $this->assertStringContainsString('nuevos: 2', $salida);
        $this->assertStringContainsString('sin nombre o sin coordenadas', $salida);
        $this->assertCount(0, $this->postes());
    }

    public function test_importa_el_kmz_una_sola_vez_y_revierte_solo_lo_que_no_se_usa(): void
    {
        $kmz = $this->kmz();
        $this->correr(['archivo' => $kmz, '--proyecto' => $this->proyecto, '--aplicar' => true]);
        $postes = $this->postes();
        $this->assertSame(['P-1', 'P-2'], $postes->map(fn ($f) => json_decode($f->data, true)['name'])->all());
        $lote = json_decode($postes[0]->data, true)['importacion_lote'];

        $this->assertStringContainsString('nuevos: 0', $this->correr(['archivo' => $kmz, '--proyecto' => $this->proyecto, '--aplicar' => true]));
        $this->assertCount(2, $this->postes());

        DB::table('mapared_layers')->where('id', $postes[1]->id)->update(['updated_at' => now()->addMinute()]);
        $this->correr(['--revertir' => $lote]);
        $this->assertCount(2, $this->postes());
        $this->correr(['--revertir' => $lote, '--aplicar' => true]);
        $this->assertSame([$postes[1]->id], $this->postes()->pluck('id')->all());
    }

    public function test_importa_excel(): void
    {
        $nombre = 'postes-'.uniqid().'.xlsx';
        $bytes = Excel::raw(new class implements FromArray {
            public function array(): array
            {
                return [['Nombre', 'Latitud', 'Longitud', 'Propietario'], ['E-1', 19.3001, -99.3001, 'CFE']];
            }
        }, \Maatwebsite\Excel\Excel::XLSX);
        $ruta = $this->archivos[] = sys_get_temp_dir().'/'.$nombre;
        file_put_contents($ruta, $bytes);

        $this->correr(['archivo' => $ruta, '--proyecto' => $this->proyecto, '--aplicar' => true]);

        $datos = json_decode($this->postes()->sole()->data, true);
        $this->assertSame(['E-1', 'CFE'], [$datos['name'], $datos['propietario']]);
    }

    public function test_aplicar_sin_proyecto_no_escribe(): void
    {
        $this->assertSame(1, Artisan::call('mapared:importar-postes', ['archivo' => $this->kmz(), '--aplicar' => true]));
        $this->assertCount(0, DB::table('mapared_layers')->where('data', 'like', '%importacion_lote%')->get());
    }
}
