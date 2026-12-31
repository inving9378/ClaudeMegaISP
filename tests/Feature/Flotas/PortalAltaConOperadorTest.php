<?php

namespace Tests\Feature\Flotas;

use App\Modules\Addons\Flotas\Models\FleetSubscription;
use Illuminate\Support\Facades\Auth;
use Tests\Feature\Portal\PortalTestCase;

/** #3614: alta de vehículo desde el portal y luego asignación con operador escrito a mano. */
class PortalAltaConOperadorTest extends PortalTestCase
{
    private function llama(string $metodo, string $uri, $cmi, array $datos = []): \Illuminate\Testing\TestResponse
    {
        Auth::forgetGuards();
        Auth::guard('cliente')->setUser($cmi);
        $entorno = app()['env'];
        app()['env'] = 'testing'; // salta CSRF dentro de la prueba, como AntiIdorTestCommand
        try {
            return $this->withHeaders(['Accept' => 'application/json'])->json($metodo, $uri, $datos);
        } finally {
            app()['env'] = $entorno;
        }
    }

    public function test_alta_y_asignacion_con_nombre_libre(): void
    {
        $cmi = $this->crearClientePortal();
        FleetSubscription::create(['client_id' => $cmi->client_id, 'plan' => 'basico', 'status' => 'active']);
        $base = '/portal/flotas/api';

        $alta = $this->llama('POST', "$base/vehiculos", $cmi, ['plates' => 'ZZZ' . random_int(100, 999), 'brand' => 'Marca', 'model' => 'Modelo']);
        $alta->assertSuccessful();
        $id = $alta->json('vehicle.id');
        $this->assertNotEmpty($id);

        $asig = $this->llama('POST', "$base/vehiculos/$id/asignaciones", $cmi, ['operator_name' => 'Operador Inventado', 'since' => now()->toDateString()]);
        $asig->assertStatus(201);

        $ficha = $this->llama('GET', "$base/vehiculos/$id", $cmi);
        $ficha->assertOk();
        $this->assertSame('Operador Inventado', $ficha->json('vehicle.current_assignment.operator_name'));
    }
}
