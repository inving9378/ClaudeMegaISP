<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Services\LimitesMunicipioService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * Item #3196 — capa «Municipios», con geometría sintética. Correr por nombre de archivo.
 * No extiende Tests\TestCase: solo usa transacciones, así no reconstruye la base en cada corrida.
 */
class LimitesMunicipioTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->dir = sys_get_temp_dir().'/limites_'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        @unlink("{$this->dir}/09.geojson");
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function feature(string $cvegeo, array $anillo): array
    {
        return ['type' => 'Feature', 'properties' => ['cvegeo' => $cvegeo, 'nomgeo' => "Sintético {$cvegeo}"], 'geometry' => ['type' => 'Polygon', 'coordinates' => [$anillo]]];
    }

    private function escribir(): void
    {
        // Cuadro de 0.1° con un punto casi alineado a mitad de un lado (la simplificación lo quita).
        $anillo = [[-99.2, 19.3], [-99.15, 19.300001], [-99.1, 19.3], [-99.1, 19.4], [-99.2, 19.4], [-99.2, 19.3]];
        file_put_contents("{$this->dir}/09.geojson", json_encode(['type' => 'FeatureCollection', 'features' => [$this->feature('09999', $anillo)]]));
    }

    private function importar(array $opciones = []): void
    {
        $this->artisan('mapared:importar-limites-municipio', ['--entidad' => ['09'], '--dir' => $this->dir] + $opciones)->assertExitCode(0);
    }

    public function test_simula_importa_y_revierte(): void
    {
        DB::table(LimitesMunicipioService::TABLA)->delete();
        $this->escribir();

        $this->importar();
        $this->assertSame(0, DB::table(LimitesMunicipioService::TABLA)->count());

        $this->importar(['--aplicar' => true]);
        $this->importar(['--aplicar' => true]);
        $fila = DB::table(LimitesMunicipioService::TABLA)->sole();
        $this->assertSame('09999', $fila->cvegeo);
        $this->assertCount(5, json_decode($fila->geom_cerca, true)[0][0]);

        $this->artisan('mapared:importar-limites-municipio', ['--revertir' => true, '--aplicar' => true])->assertExitCode(0);
        $this->assertSame(0, DB::table(LimitesMunicipioService::TABLA)->count());
    }

    public function test_solo_entrega_lo_que_cae_en_la_vista(): void
    {
        DB::table(LimitesMunicipioService::TABLA)->delete();
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class);
        $login = 'prueba_limites_'.uniqid();
        $this->actingAs(User::forceCreate(['name' => 'Prueba límites', 'login_user' => $login, 'email' => "{$login}@sistema.local", 'estado' => 'activo']));
        $url = '/mapa-red/api/limites/municipios?zoom=12&';

        $this->getJson($url.'sur=19&norte=20&oeste=-100&este=-99')->assertOk()->assertJsonPath('hay_datos', false);

        $this->escribir();
        $this->importar(['--aplicar' => true]);

        $this->getJson($url.'sur=19&norte=20&oeste=-100&este=-99')->assertOk()
            ->assertJsonPath('features.0.properties.cvegeo', '09999')
            ->assertJsonPath('features.0.geometry.type', 'MultiPolygon')
            ->assertJsonPath('truncado', false);
        $this->getJson($url.'sur=25&norte=26&oeste=-101&este=-100')->assertOk()
            ->assertJsonCount(0, 'features')->assertJsonPath('hay_datos', true);
    }

    public function test_descarta_lo_que_no_trae_clave_o_no_viene_en_grados(): void
    {
        $servicio = app(LimitesMunicipioService::class);
        $this->assertNull($servicio->fila($this->feature('9', [[0, 0], [1, 0], [1, 1], [0, 0]])));
        $this->assertNull($servicio->fila($this->feature('09999', [[500000, 2000000], [500100, 2000000], [500100, 2000100], [500000, 2000000]])));
    }
}
