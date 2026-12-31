<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoRecorrido;
use App\Modules\Addons\Talento\Services\GrabacionRecorridoService;
use App\Modules\Addons\Talento\Services\RecorridoImportService;
use App\Modules\Addons\Talento\Support\TrazaRecorrido;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\CreatesApplication;

/**
 * Servicios de recorridos (#3783): importación GPX/KML (RecorridoImportService) y grabación desde la app
 * (GrabacionRecorridoService). Archivos y coordenadas inventados dentro de la prueba; correr SOLO por nombre
 * contra megaisp_test (transacción que se deshace, disco 'local' falso).
 */
class RecorridoServiciosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $usuario;
    private TalentoColaborador $colaborador;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $cid = DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $id, 'type' => 'interno', 'status' => 'active', 'department' => 'Planta externa',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->usuario = User::find($id);
        $this->colaborador = TalentoColaborador::find($cid);
    }

    /** GPX de $n puntos hacia el norte (~11 m entre puntos), uno cada $paso s desde $t0; $recta=true los alinea. */
    private function gpx(int $n, int $t0 = 1_800_000_000, int $paso = 10, bool $conHora = true): string
    {
        $pts = '';
        for ($i = 0; $i < $n; $i++) {
            $hora = $conHora ? '<time>' . gmdate('Y-m-d\TH:i:s\Z', $t0 + $i * $paso) . '</time>' : '';
            $pts .= sprintf('<trkpt lat="%.6f" lon="-99.090000">%s</trkpt>', 19.7 + $i * 0.0001, $hora);
        }

        return '<?xml version="1.0"?><gpx version="1.1" creator="prueba"><trk><trkseg>' . $pts . '</trkseg></trk></gpx>';
    }

    private function subir(string $contenido, string $nombre): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, $contenido);
    }

    private function importar(string $contenido, string $nombre, string $modo = 'a_pie'): TalentoRecorrido
    {
        return app(RecorridoImportService::class)->crear($this->colaborador, $this->subir($contenido, $nombre), ['modo' => $modo, 'titulo' => 'Prueba'], $this->usuario);
    }

    public function test_importa_gpx_simplifica_la_linea_y_toma_las_horas(): void
    {
        $r = $this->importar($this->gpx(30), 'ruta.gpx');

        $this->assertSame('gpx', $r->fuente);
        $this->assertSame(30, $r->puntos_total);
        $this->assertSame(30, $r->puntos);
        $this->assertSame('borrador', $r->estado);
        $this->assertSame('colaborador', $r->iniciado_por);
        $this->assertCount(2, $r->geometria, 'Una recta de 30 puntos se reduce a sus dos extremos.');
        $this->assertEqualsWithDelta(29 * 11.1, $r->distancia_m, 15);
        $this->assertSame(1_800_000_000, $r->iniciado_at->getTimestamp());
        $this->assertSame(1_800_000_000 + 290, $r->terminado_at->getTimestamp());
        Storage::disk('local')->assertExists($r->archivo_ruta);
    }

    public function test_el_modo_vehiculo_usa_mas_tolerancia_que_a_pie(): void
    {
        // Zigzag de ~5 m: a pie (3 m) lo conserva; en vehículo (8 m) lo aplana.
        $pts = '';
        for ($i = 0; $i < 20; $i++) {
            $pts .= sprintf('<trkpt lat="%.6f" lon="%.6f"></trkpt>', 19.7 + $i * 0.0001, -99.09 + ($i % 2) * 0.00005);
        }
        $gpx = '<gpx><trk><trkseg>' . $pts . '</trkseg></trk></gpx>';

        $aPie = $this->importar($gpx, 'a.gpx', 'a_pie');
        $auto = $this->importar($gpx, 'b.gpx', 'vehiculo');

        $this->assertGreaterThan(count($auto->geometria), count($aPie->geometria));
        $this->assertNull($aPie->iniciado_at, 'Sin horas en el archivo no hay inicio ni fin.');
    }

    public function test_importa_kml_con_linestring(): void
    {
        $kml = '<?xml version="1.0"?><kml xmlns="http://www.opengis.net/kml/2.2"><Document><Placemark><LineString><coordinates>'
            . '-99.0900,19.7000,0 -99.0900,19.7010,0 -99.0900,19.7020,0</coordinates></LineString></Placemark></Document></kml>';
        $r = $this->importar($kml, 'ruta.kml');

        $this->assertSame('kml', $r->fuente);
        $this->assertSame(3, $r->puntos_total);
        $this->assertEqualsWithDelta(222, $r->distancia_m, 5);
    }

    public function test_archivo_invalido_o_sin_ruta_se_rechaza_sin_crear_nada(): void
    {
        $antes = DB::table('talento_recorridos')->count();

        try {
            $this->importar('esto no es una ruta', 'basura.txt');
            $this->fail('Debió rechazar el archivo.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('no es GPX', $e->getMessage());
        }

        try {
            $this->importar($this->gpx(1), 'uno.gpx');
            $this->fail('Debió pedir dos puntos.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('al menos dos puntos', $e->getMessage());
        }

        $this->assertSame($antes, DB::table('talento_recorridos')->count());
    }

    public function test_recortar_recalcula_y_valida_el_rango(): void
    {
        $svc = app(RecorridoImportService::class);
        $r = $this->importar($this->gpx(30), 'ruta.gpx');
        $completa = $r->distancia_m;

        $r = $svc->recortar($r, 10, 19, $this->usuario);
        $this->assertSame(10, $r->puntos);
        $this->assertSame(10, $r->recorte_desde);
        $this->assertLessThan($completa, $r->distancia_m);
        $this->assertSame(1_800_000_000 + 100, $r->iniciado_at->getTimestamp());

        $r = $svc->recortar($r, 0, 29, $this->usuario);
        $this->assertNull($r->recorte_desde, 'El recorte completo equivale a no recortar.');
        $this->assertSame(30, $r->puntos);

        $this->expectException(InvalidArgumentException::class);
        $svc->recortar($r, 5, 5, $this->usuario);
    }

    public function test_tolerancia_de_hora_ubica_por_hora_solo_dentro_del_margen(): void
    {
        $t0 = 1_800_000_000;
        $puntos = TrazaRecorrido::leer($this->gpx(10, $t0), 'gpx');

        $dentro = TrazaRecorrido::ubicarPorHora($puntos, $t0 + 45, 300);
        $this->assertNotNull($dentro);
        $this->assertEqualsWithDelta(19.7 + 4.5 * 0.0001, $dentro[0], 0.0002);

        $this->assertNotNull(TrazaRecorrido::ubicarPorHora($puntos, $t0 + 90 + 200, 300), 'Pasado el fin pero dentro de 300 s.');
        $this->assertNull(TrazaRecorrido::ubicarPorHora($puntos, $t0 + 90 + 400, 300), 'Fuera de la tolerancia.');
        $this->assertNull(TrazaRecorrido::ubicarPorHora($puntos, $t0 - 400, 300));
    }

    public function test_grabacion_filtra_puntos_malos_y_no_duplica(): void
    {
        $carpeta = TalentoRecorrido::create([
            'colaborador_id' => $this->colaborador->id, 'modo' => 'a_pie', 'iniciado_por' => 'colaborador',
            'estado' => 'borrador', 'fuente' => 'app', 'created_by' => $this->usuario->id, 'updated_by' => $this->usuario->id,
        ]);
        $t = time() - 3600;
        $buenos = array_map(fn ($i) => [19.7 + $i * 0.0001, -99.09, $t + $i * 10, 5], range(0, 9));
        $malos = [
            [19.7, -99.09, $t + 500, 400],            // precisión peor que 50 m
            [0, 0, $t + 510, 5],                      // 0,0
            [95, -99.09, $t + 520, 5],                // latitud imposible
            [19.7, -99.09, $t - 9 * 86400, 5],        // más de 7 días atrás
            [19.7, -99.09, time() + 3600, 5],         // del futuro
            ['x', 1, 2],                              // no numérico
        ];

        $svc = app(GrabacionRecorridoService::class);
        $r = $svc->agregar($carpeta, [...$buenos, ...$malos], true);
        $this->assertSame(['recibidos' => 16, 'guardados' => 10], $r);

        $r2 = $svc->agregar($carpeta, $buenos, false);
        $this->assertSame(0, $r2['guardados'], 'Reenviar la misma tanda no duplica.');

        $carpeta->refresh();
        $this->assertSame(10, $carpeta->puntos_total);
        $this->assertSame('terminada', $carpeta->grabacion);
        $this->assertSame($t, $carpeta->iniciado_at->getTimestamp());
        $this->assertSame($t + 90, $carpeta->terminado_at->getTimestamp());
    }

    public function test_grabacion_detecta_parada_minima_de_cuatro_minutos(): void
    {
        $carpeta = TalentoRecorrido::create([
            'colaborador_id' => $this->colaborador->id, 'modo' => 'a_pie', 'iniciado_por' => 'colaborador',
            'estado' => 'borrador', 'fuente' => 'app', 'created_by' => $this->usuario->id, 'updated_by' => $this->usuario->id,
        ]);
        $t = time() - 7200;
        $camina = fn (int $t0, float $lat) => array_map(fn ($i) => [$lat + $i * 0.001, -99.09, $t0 + $i * 10, 5], range(0, 4));
        // Quieto 3 min (no cuenta) y luego 5 min (sí cuenta), en dos lugares distintos.
        $quieto = fn (int $t0, float $lat, int $seg) => array_map(fn ($i) => [$lat, -99.09, $t0 + $i * 30, 5], range(0, intdiv($seg, 30)));

        $puntos = [
            ...$camina($t, 19.70),                       // ~440 m caminando
            ...$quieto($t + 100, 19.7100, 180),
            ...$camina($t + 300, 19.7200),
            ...$quieto($t + 400, 19.7400, 300),
            ...$camina($t + 750, 19.7500),
        ];
        app(GrabacionRecorridoService::class)->agregar($carpeta, $puntos, false);

        $carpeta->refresh();
        $this->assertCount(1, $carpeta->paradas, 'Solo la de 5 min supera el mínimo de 240 s.');
        $this->assertGreaterThanOrEqual(5, $carpeta->paradas[0]['minutos']);
        $this->assertNotEmpty($carpeta->geometria);
        $this->assertGreaterThan(0, $carpeta->distancia_m);
    }
}
