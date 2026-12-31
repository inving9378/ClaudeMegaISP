<?php

namespace Tests\Feature\WhatsAppAgent;

use App\Modules\Addons\WhatsAppAgent\Services\WhatsAppContactMatcherService;
use App\Modules\Core\Clientes\Models\Client;
use App\Modules\Core\Clientes\Models\ClientMainInformation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * #4392: WhatsAppContactMatcherService::match con un número que ningún cliente tiene.
 * Caracteriza el comportamiento actual. Datos inventados.
 */
class ContactMatcherWhatsAppAgentTest extends TestCase
{
    use DatabaseTransactions;

    public function test_numero_sin_coincidencia_devuelve_cliente_y_vendedor_nulos(): void
    {
        $resultado = (new WhatsAppContactMatcherService())->match('5210000000001');

        $this->assertSame(['client' => null, 'seller_id' => null], $resultado);
    }

    /**
     * #4393: dos clientes inventados con el mismo número. Caracteriza el comportamiento actual:
     * match() usa ->first() sin orden explícito, así que devuelve uno solo (no avisa de la ambigüedad).
     */
    public function test_numero_con_dos_clientes_devuelve_solo_uno_de_ellos(): void
    {
        $usuario = User::factory()->create();
        $autor = ['created_by' => $usuario->id, 'updated_by' => $usuario->id];
        $a = Client::create($autor);
        $b = Client::create($autor);
        foreach ([[$a, 11], [$b, 22]] as [$cliente, $vendedor]) {
            ClientMainInformation::create([
                'client_id' => $cliente->id,
                'name' => 'Cliente inventado ' . $cliente->id,
                'father_last_name' => 'Paterno',
                'mother_last_name' => 'Materno',
                'phone' => '55-5000-0099',
                'seller_id' => $vendedor,
            ]);
        }

        $resultado = (new WhatsAppContactMatcherService())->match('525550000099');

        $this->assertNotNull($resultado['client']);
        $this->assertContains($resultado['client']->id, [$a->id, $b->id]);
        $esperado = $resultado['client']->id === $a->id ? 11 : 22;
        $this->assertSame($esperado, $resultado['seller_id']);
    }
}
