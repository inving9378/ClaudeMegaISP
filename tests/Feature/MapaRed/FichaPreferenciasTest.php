<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/** Preferencias de la ficha lateral del Mapa de red (#1995): ancho y colapsada, por usuario. */
class FichaPreferenciasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(): User
    {
        return User::create([
            'name'       => 'Prueba Ficha',
            'login_user' => 'prueba_ficha_' . uniqid(),
            'estado'     => 'activo',
        ])->fresh();
    }

    public function test_guarda_y_recupera_ancho_y_colapsado(): void
    {
        $u = $this->usuario();
        $this->actingAs($u)->putJson('/preferencias-vista/mapared_ficha/ancho', ['valor' => 460])->assertOk();
        $this->actingAs($u)->putJson('/preferencias-vista/mapared_ficha/colapsado', ['valor' => true])->assertOk();

        $this->actingAs($u)->getJson('/preferencias-vista/mapared_ficha')
            ->assertOk()
            ->assertJsonPath('preferencias.ancho', 460)
            ->assertJsonPath('preferencias.colapsado', true);
    }

    public function test_rechaza_ancho_fuera_de_limites(): void
    {
        $u = $this->usuario();
        $this->actingAs($u)->putJson('/preferencias-vista/mapared_ficha/ancho', ['valor' => 100])->assertStatus(422);
        $this->actingAs($u)->putJson('/preferencias-vista/mapared_ficha/ancho', ['valor' => 9000])->assertStatus(422);
    }
}
