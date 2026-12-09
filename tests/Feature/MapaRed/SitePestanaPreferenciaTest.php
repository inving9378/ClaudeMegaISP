<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/** «Configurar site» (#2301): la última pestaña abierta se guarda por usuario. */
class SitePestanaPreferenciaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const RUTA = '/preferencias-vista/mapared_site';

    private function usuario(): User
    {
        return User::create([
            'name'       => 'Prueba Site',
            'login_user' => 'prueba_site_' . uniqid(),
            'estado'     => 'activo',
        ])->fresh();
    }

    public function test_cada_usuario_recupera_su_pestana(): void
    {
        [$uno, $dos, $nuevo] = [$this->usuario(), $this->usuario(), $this->usuario()];
        $this->actingAs($uno)->putJson(self::RUTA . '/pestana', ['valor' => 'marker-config'])->assertOk();
        $this->actingAs($dos)->putJson(self::RUTA . '/pestana', ['valor' => 'material'])->assertOk();

        $this->actingAs($uno)->getJson(self::RUTA)->assertOk()->assertJsonPath('preferencias.pestana', 'marker-config');
        $this->actingAs($dos)->getJson(self::RUTA)->assertOk()->assertJsonPath('preferencias.pestana', 'material');
        $this->actingAs($nuevo)->getJson(self::RUTA)->assertOk()->assertJsonMissingPath('preferencias.pestana');
    }

    public function test_rechaza_una_pestana_desconocida(): void
    {
        $u = $this->usuario();
        $this->actingAs($u)->putJson(self::RUTA . '/pestana', ['valor' => 'marker-information'])->assertOk();
        $this->actingAs($u)->putJson(self::RUTA . '/pestana', ['valor' => 'otra'])->assertStatus(422);
        // #2417: la pestaña Evidencias (#2360) también se recuerda.
        $this->actingAs($u)->putJson(self::RUTA . '/pestana', ['valor' => 'evidencias'])->assertOk();
        $this->actingAs($u)->getJson(self::RUTA)->assertJsonPath('preferencias.pestana', 'evidencias');
        $this->actingAs($u)->putJson(self::RUTA . '/pestana', ['valor' => 'marker-information'])->assertOk();

        $this->actingAs($u)->getJson(self::RUTA)->assertJsonPath('preferencias.pestana', 'marker-information');
    }
}
