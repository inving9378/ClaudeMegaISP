<?php

namespace Tests\Feature\CentroProyecto;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Gate;
use Tests\CreatesApplication;

/** #3821. Correr SOLO por nombre, contra megaisp_test. */
class MapaArquitecturaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function entrar(bool $conPermiso): void
    {
        $u = new User();
        $u->id = 999999;
        $this->actingAs($u);
        Gate::before(fn () => $conPermiso ? true : false);
    }

    public function test_lista_el_addon_centro_proyecto_como_activo(): void
    {
        $this->entrar(true);

        $r = $this->getJson('/centro-proyecto/arquitectura');
        $r->assertOk()->assertJsonStructure(['total', 'grupos' => ['core', 'addon']]);

        $slugs = collect($r->json('grupos.addon'))->pluck('slug');
        $this->assertTrue($slugs->contains('addon-centro-proyecto'));
        $item = collect($r->json('grupos.addon'))->firstWhere('slug', 'addon-centro-proyecto');
        $this->assertIsArray($item['dependencies']);
    }

    public function test_sin_permiso_es_403(): void
    {
        $this->entrar(false);
        $this->getJson('/centro-proyecto/arquitectura')->assertForbidden();
    }
}
