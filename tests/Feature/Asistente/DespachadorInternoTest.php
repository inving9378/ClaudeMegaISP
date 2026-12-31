<?php

namespace Tests\Feature\Asistente;

use App\Http\Middleware\SoloLectura;
use App\Models\User;
use App\Services\Asistente\Sistema\CatalogoFunciones;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Collection;
use Tests\CreatesApplication;

/**
 * Lo que decide qué puede usar JARVIS del sistema: rutas bloqueadas (CatalogoFunciones::bloqueada),
 * permisos del usuario (puedeUsar) y consulta/cambio (SoloLectura::esLectura). Sin datos en la base:
 * el usuario es un objeto en memoria con permisos inventados.
 */
class DespachadorInternoTest extends TestCase
{
    use CreatesApplication;

    private CatalogoFunciones $catalogo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->catalogo = app(CatalogoFunciones::class);
    }

    /** Usuario sin roles de administrador que solo tiene los permisos dados. */
    private function usuario(array $permisos, int $id = 987001): User
    {
        $u = new class extends User {
            public array $permisosFalsos = [];

            public function isAdmin() { return false; }
            public function isSuperAdmin() { return false; }
            public function isDevelopment() { return false; }
            public function getAllPermissions(): Collection
            {
                return collect($this->permisosFalsos)->map(fn ($n) => (object) ['name' => $n]);
            }
        };
        $u->id = $id;
        $u->permisosFalsos = $permisos;

        return $u;
    }

    public function test_rutas_bloqueadas_se_rechazan_aunque_haya_permiso(): void
    {
        foreach (['/logout', '/ia/asistente/acciones/5/cancelar', '/devtools/chat', '/admin/modules/x/system/runs/1/password'] as $uri) {
            $this->assertTrue($this->catalogo->bloqueada($uri), "$uri debería estar bloqueada");
        }
        $this->assertFalse($this->catalogo->bloqueada('/cliente/listar'));
    }

    public function test_catalogo_no_incluye_rutas_bloqueadas(): void
    {
        foreach ($this->catalogo->rutas() as $r) {
            $this->assertFalse($this->catalogo->bloqueada($r['uri']), $r['uri'] . ' no debe estar en el catálogo');
        }
    }

    public function test_ruta_bloqueada_no_se_encuentra_en_el_catalogo(): void
    {
        $this->assertNull($this->catalogo->encontrar('POST', '/logout'));
        $this->assertNull($this->catalogo->encontrar('GET', '/devtools'));
    }

    public function test_ruta_permitida_respeta_el_permiso(): void
    {
        $ruta = [
            'uri' => '/administracion/colonia', 'metodo' => 'GET', 'controlador' => null,
            'middleware' => ['App\Http\Middleware\CheckRoutePermission'],
        ];
        $this->assertFalse($this->catalogo->puedeUsar($this->usuario([]), $ruta));
        $this->assertFalse($this->catalogo->puedeUsar($this->usuario(['otro_permiso']), $ruta));
        $this->assertTrue($this->catalogo->puedeUsar($this->usuario(['colony_view_colony'], 987002), $ruta));
    }

    public function test_permiso_de_middleware_explicito(): void
    {
        $ruta = [
            'uri' => '/x', 'metodo' => 'GET', 'controlador' => null,
            'middleware' => ['Spatie\Permission\Middlewares\PermissionMiddleware:permiso.inventado'],
        ];
        $this->assertFalse($this->catalogo->puedeUsar($this->usuario([], 987003), $ruta));
        $this->assertTrue($this->catalogo->puedeUsar($this->usuario(['permiso.inventado'], 987004), $ruta));
    }

    public function test_es_lectura_clasifica_consulta_y_cambio(): void
    {
        $this->assertTrue(SoloLectura::esLectura('GET', 'index'));
        $this->assertTrue(SoloLectura::esLectura('GET', null));
        $this->assertTrue(SoloLectura::esLectura('HEAD', 'show'));
        $this->assertFalse(SoloLectura::esLectura('GET', 'destroy'));
        $this->assertFalse(SoloLectura::esLectura('POST', 'store'));
        $this->assertFalse(SoloLectura::esLectura('POST', null));
        $this->assertFalse(SoloLectura::esLectura('PUT', 'update'));
        $this->assertFalse(SoloLectura::esLectura('DELETE', 'destroy'));
        // POST que solo busca (tablas, búsquedas) sigue siendo consulta.
        $this->assertTrue(SoloLectura::esLectura('POST', 'table'));
    }
}
