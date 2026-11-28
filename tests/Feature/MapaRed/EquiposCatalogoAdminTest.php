<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedEquipoMarca;
use App\Modules\Addons\MapaRed\Models\MapaRedEquipoModelo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** #1405 (M-S3 F3) — admin del catálogo: alta/desactivar marca y modelo, imagen. Correr por nombre (megaisp_test). */
class EquiposCatalogoAdminTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        Gate::before(fn () => true); // el permiso se prueba en la ruta real; aquí interesa el CRUD
        $this->withoutMiddleware();
        $this->actingAs(User::factory()->create());
    }

    public function test_alta_marca_modelo_y_desactivacion_logica(): void
    {
        $marca = $this->postJson('/mapa-red/api/equipos-catalogo/marcas', ['nombre' => 'MarcaPRUEBA'])->assertCreated()->json();
        $modelo = $this->postJson('/mapa-red/api/equipos-catalogo/modelos', [
            'marca_id' => $marca['id'], 'tipo' => 'switch', 'nombre' => 'SW PRUEBA', 'alto_u' => 1,
            'plantillas' => [['grupo' => 'ETH', 'cantidad' => 4, 'conector_defecto' => 'lc_upc']],
        ])->assertCreated()->json();

        $this->putJson("/mapa-red/api/equipos-catalogo/modelos/{$modelo['id']}", ['activo' => false])->assertOk();
        $this->assertFalse(MapaRedEquipoModelo::find($modelo['id'])->activo);
        $this->assertNotNull(MapaRedEquipoModelo::find($modelo['id'])); // sin borrado físico
        $this->putJson("/mapa-red/api/equipos-catalogo/marcas/{$marca['id']}", ['activa' => false])->assertOk();
        $this->assertFalse(MapaRedEquipoMarca::find($marca['id'])->activa);

        $ids = collect($this->getJson('/mapa-red/api/equipos-catalogo?todos=1')->json('modelos'))->pluck('id');
        $this->assertTrue($ids->contains($modelo['id']));
    }

    public function test_sube_imagen_frontal(): void
    {
        Storage::fake('public');
        $m = MapaRedEquipoModelo::create(['tipo' => 'otro', 'nombre' => 'IMG PRUEBA', 'alto_u' => 1]);
        $r = $this->postJson("/mapa-red/api/equipos-catalogo/modelos/{$m->id}/imagen", [
            'lado' => 'frontal', 'imagen' => UploadedFile::fake()->image('f.png'),
        ])->assertOk();
        $this->assertStringStartsWith('/storage/mapared/equipos/', $r->json('imagen_frontal'));
    }
}
