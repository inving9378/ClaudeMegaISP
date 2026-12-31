<?php

namespace Tests\Feature\Asistente;

use App\Models\User;
use App\Modules\Addons\IA\Models\IAHija;
use App\Modules\Addons\IA\Services\Conocimiento\Orquestador;
use App\Services\Asistente\AsistenteService;
use App\Services\Asistente\ConocimientoAsistente;
use App\Services\Asistente\RegistroHerramientas;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/**
 * Catálogo de herramientas de JARVIS: nombres únicos, límites de limites.json (con su default),
 * herramientas bloqueadas fuera y consultar_conocimiento solo con la IA padre activa. Sin datos
 * propios: el usuario es un objeto inventado en memoria con acceso total.
 */
class RegistroHerramientasTest extends TestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        Orquestador::olvidar();
    }

    protected function tearDown(): void
    {
        Orquestador::olvidar();
        parent::tearDown();
    }

    private function usuario(): User
    {
        $u = \Mockery::mock(User::class)->makePartial();
        $u->shouldReceive('isAdmin')->andReturn(true);
        $u->shouldReceive('isDevelopment')->andReturn(true);
        $u->shouldReceive('isSuperAdmin')->andReturn(true);

        return $u;
    }

    /** Registro con limites.json sustituido por $herramientas (modo por nombre). */
    private function registroCon(array $herramientas): RegistroHerramientas
    {
        $conocimiento = new class(app(\App\Modules\Core\ModuleManager\Services\ModuleRegistry::class)) extends ConocimientoAsistente {
            public array $modos = [];

            public function limites(): array
            {
                return ['herramientas' => $this->modos];
            }
        };
        $conocimiento->modos = $herramientas;

        return new RegistroHerramientas($conocimiento);
    }

    private function hijaActiva(): void
    {
        $hija = new IAHija();
        $hija->activa = true;
        $hija->usar_conocimiento = true;
        $hija->capacidades = null;
        $r = new \ReflectionProperty(Orquestador::class, 'hijas');
        $r->setAccessible(true);
        $r->setValue(null, [AsistenteService::CLAVE_IA => [$hija, time()]]);
    }

    public function test_los_nombres_son_unicos(): void
    {
        $clases = (new \ReflectionClassConstant(RegistroHerramientas::class, 'CLASES'))->getValue();
        $todas = app(RegistroHerramientas::class)->todas();

        $this->assertCount(count($clases), $todas, 'Dos herramientas comparten nombre');
        $this->assertSame(array_keys($todas), array_map(fn ($h) => $h->nombre(), array_values($todas)));
    }

    public function test_cada_herramienta_tiene_limite_valido_o_usa_el_default(): void
    {
        $con = app(ConocimientoAsistente::class);
        $declarados = $con->limites()['herramientas'];

        foreach (app(RegistroHerramientas::class)->todas() as $nombre => $h) {
            $modo = $con->modoDe($nombre, $h->esCambio());
            $this->assertContains($modo, ['permitida', 'confirmar', 'bloqueada'], $nombre);
            if (!array_key_exists($nombre, $declarados)) {
                $this->assertSame($h->esCambio() ? 'confirmar' : 'permitida', $modo, "$nombre sin entrada: default");
            }
        }
        // Toda entrada de limites.json corresponde a una herramienta real.
        $this->assertSame([], array_values(array_diff(array_keys($declarados), array_keys(app(RegistroHerramientas::class)->todas()))));
    }

    public function test_default_sin_entrada_es_lectura_permitida_y_cambio_confirmar(): void
    {
        $con = $this->registroCon([]);
        foreach ($con->todas() as $nombre => $h) {
            $esperado = $h->esCambio() ? 'confirmar' : 'permitida';
            $this->assertSame($esperado, $this->modo($con, $nombre, $h->esCambio()));
        }
    }

    private function modo(RegistroHerramientas $r, string $nombre, bool $esCambio): string
    {
        $p = new \ReflectionProperty($r, 'conocimiento');
        $p->setAccessible(true);

        return $p->getValue($r)->modoDe($nombre, $esCambio);
    }

    public function test_una_herramienta_bloqueada_no_aparece(): void
    {
        $user = $this->usuario();
        $libre = $this->registroCon([])->disponiblesPara($user);
        $this->assertArrayHasKey('buscar_cliente', $libre);

        $bloq = $this->registroCon(['buscar_cliente' => 'bloqueada'])->disponiblesPara($user);
        $this->assertArrayNotHasKey('buscar_cliente', $bloq);
        $this->assertArrayHasKey('listar_clientes', $bloq);
    }

    public function test_consultar_conocimiento_solo_con_la_ia_padre_activa(): void
    {
        $user = $this->usuario();
        $registro = $this->registroCon([]);

        Orquestador::olvidar();
        $r = new \ReflectionProperty(Orquestador::class, 'hijas');
        $r->setAccessible(true);
        $r->setValue(null, [AsistenteService::CLAVE_IA => [null, time()]]);
        $this->assertArrayNotHasKey('consultar_conocimiento', $registro->disponiblesPara($user));

        $this->hijaActiva();
        $this->assertArrayHasKey('consultar_conocimiento', $registro->disponiblesPara($user));
    }
}
