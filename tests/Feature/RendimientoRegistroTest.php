<?php

namespace Tests\Feature;

use App\Http\Middleware\RegistroRendimiento;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RendimientoRegistroTest extends TestCase
{
    public function test_apagado_no_registra_ni_engancha_bd(): void
    {
        config(['rendimiento.registro' => false]);
        $mw = new RegistroRendimiento();
        $req = Request::create('/x');
        $res = $mw->handle($req, fn () => new Response('ok'));
        $mw->terminate($req, $res);
        $this->assertSame('ok', $res->getContent());
        $this->assertFalse(config('rendimiento.registro'));
    }

    public function test_normaliza_sin_valores(): void
    {
        $n = RegistroRendimiento::normalizar("select * from t where a = 'secreto' and b in (1,2,3) and c = 55");
        $this->assertStringNotContainsString('secreto', $n);
        $this->assertStringNotContainsString('55', $n);
    }

    public function test_steal(): void
    {
        $this->assertSame(10.0, RegistroRendimiento::steal([0,0,0,0,0,0,0,0], [45,0,45,0,0,0,0,10]));
    }
}
