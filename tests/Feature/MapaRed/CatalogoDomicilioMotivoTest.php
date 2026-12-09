<?php

namespace Tests\Feature\MapaRed;

use App\Http\Controllers\SearchModelController;
use App\Models\State;
use Illuminate\Http\Request;
use Tests\TestCase;

/** #2413 — las listas de domicilio del motivo «cambio de domicilio». */
class CatalogoDomicilioMotivoTest extends TestCase
{
    private function pedir(array $datos)
    {
        return (new SearchModelController())->search(Request::create('/get-options-select', 'POST', $datos));
    }

    public function test_estado_sin_filtro_carga_la_lista()
    {
        State::query()->create(['name' => 'Estado de prueba']);
        $r = $this->pedir(['model' => 'App\\Models\\State', 'id' => 'id', 'text' => 'name']);
        $this->assertContains('Estado de prueba', $r->values()->all());
    }

    public function test_filtro_vacio_es_rechazado_por_el_servidor()
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->pedir(['model' => 'App\\Models\\State', 'id' => 'id', 'text' => 'name',
            'filter' => [['field_relation' => null, 'field' => null, 'value' => null]]]);
    }
}
