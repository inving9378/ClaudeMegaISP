<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\RutaDropService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Item #3274 — trazo caja→cliente por los postes cercanos, con recta de respaldo. Datos ficticios. Correr por nombre.
 */
class RutaDropPostesTest extends TestCase
{
    use DatabaseTransactions;

    /** 0.0001 grados son unos 11 m en el ecuador. */
    private const CAJA = 7000001;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        config(['mapared.drop_postes' => ['tramo_max_m' => 100, 'desvio_max_fraccion' => 0.30]]);
    }

    private function poste(float $lat, float $lng, bool $soloCoords = false): void
    {
        DB::table('mapared_layers')->insert(['type' => 'marker', 'dialog' => 'pole', 'text' => 'Poste', 'route' => 'poles', 'icon' => '', 'label' => '', 'data' => '{}',
            'coords' => json_encode(['lat' => $lat, 'lng' => $lng]), 'lat' => $soloCoords ? null : $lat, 'lng' => $soloCoords ? null : $lng]);
    }

    /** Un drop de unos 134 m, de la caja en (0,0) al cliente en (0,0.0012). */
    private function calcular(array $cliente = [0.0, 0.0012]): array
    {
        return app(RutaDropService::class)->deRuta(
            [['id' => self::CAJA, 'posicion' => ['lat' => 0.0, 'lng' => 0.0], 'cliente_ids' => [1]]],
            [['id' => 1, 'lat' => $cliente[0], 'lng' => $cliente[1]]],
        );
    }

    private function guardada(): ?float
    {
        $m = DB::table('mapared_drop_rutas')->where('caja_layer_id', self::CAJA)->where('client_main_information_id', 1)->value('longitud_ruta_m');

        return $m === null ? null : (float) $m;
    }

    public function test_con_postes_en_el_camino_pasa_por_ellos_y_guarda_la_longitud_aparte(): void
    {
        $this->poste(0.0001, 0.0008);
        $this->poste(0.0001, 0.0004, true); // sin columnas lat/lng: se lee de `coords`

        $r = $this->calcular();

        $this->assertCount(1, $r);
        $this->assertSame([[0.0, 0.0], [0.0001, 0.0004], [0.0001, 0.0008], [0.0, 0.0012]], $r[0]['coords']);
        $this->assertGreaterThan(134.0, $r[0]['longitud_m']); // más larga que la recta
        $this->assertSame($r[0]['longitud_m'], $this->guardada());
    }

    public function test_sin_postes_queda_recta_y_no_guarda_longitud(): void
    {
        $this->assertSame([], $this->calcular());
        $this->assertNull($this->guardada());
    }

    public function test_poste_lejos_de_la_recta_o_detras_de_la_caja_no_se_usa(): void
    {
        $this->poste(0.0005, 0.0003); // unos 55 m a un lado de una recta de 55 m
        $this->poste(0.0, -0.0002);   // detrás de la caja: sería regresar

        $this->assertSame([], $this->calcular([0.0, 0.0005]));
    }

    public function test_un_salto_mayor_al_tramo_maximo_deja_la_recta_y_olvida_la_longitud(): void
    {
        $this->poste(0.0, 0.0004);
        $this->poste(0.0, 0.0008);
        $this->calcular();
        $this->assertNotNull($this->guardada());

        config(['mapared.drop_postes.tramo_max_m' => 60]);
        DB::table('mapared_layers')->where('dialog', 'pole')->where('lng', 0.0008)->delete(); // queda un hueco de 89 m

        $this->assertSame([], $this->calcular());
        $this->assertNull($this->guardada());
    }

    public function test_una_sola_consulta_de_postes_para_varios_clientes(): void
    {
        $this->poste(0.0, 0.0004);
        $clientes = array_map(fn ($i) => ['id' => $i, 'lat' => 0.0, 'lng' => 0.0008], range(1, 20));
        DB::enableQueryLog();

        $r = app(RutaDropService::class)->deRuta([['id' => self::CAJA, 'posicion' => ['lat' => 0.0, 'lng' => 0.0], 'cliente_ids' => range(1, 20)]], $clientes);

        $this->assertCount(20, $r);
        $this->assertCount(1, array_filter(DB::getQueryLog(), fn ($q) => str_starts_with($q['query'], 'select') && str_contains($q['query'], 'mapared_layers')));
    }
}
