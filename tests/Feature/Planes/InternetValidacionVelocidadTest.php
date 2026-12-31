<?php

namespace Tests\Feature\Planes;

use App\Http\Requests\module\plan\InternetCreateRequest;
use App\Http\Requests\module\plan\InternetUpdateRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/** #3694 — velocidades del alta/edición de planes de Internet (solo reglas, sin base de datos). */
class InternetValidacionVelocidadTest extends TestCase
{
    use CreatesApplication;

    private function errores(string $clase, array $datos): array
    {
        $req = Request::create('/', 'POST', $datos);
        $reglas = (new $clase())->rules($req);
        $v = Validator::make($datos, array_intersect_key($reglas, array_flip(['download_speed', 'upload_speed'])));

        return array_keys($v->errors()->toArray());
    }

    /** @dataProvider clases */
    public function test_acepta_velocidades_normales(string $c): void
    {
        $this->assertSame([], $this->errores($c, ['download_speed' => 10240, 'upload_speed' => 5120]));
    }

    /** @dataProvider clases */
    public function test_rechaza_cero_o_negativas(string $c): void
    {
        $this->assertContains('download_speed', $this->errores($c, ['download_speed' => 0, 'upload_speed' => 100]));
        $this->assertContains('upload_speed', $this->errores($c, ['download_speed' => 100, 'upload_speed' => -5]));
    }

    /** @dataProvider clases */
    public function test_rechaza_subida_mayor_a_diez_veces_la_bajada(string $c): void
    {
        $this->assertContains('upload_speed', $this->errores($c, ['download_speed' => 1000, 'upload_speed' => 10001]));
        $this->assertSame([], $this->errores($c, ['download_speed' => 1000, 'upload_speed' => 10000]));
    }

    public static function clases(): array
    {
        return [[InternetCreateRequest::class], [InternetUpdateRequest::class]];
    }
}
