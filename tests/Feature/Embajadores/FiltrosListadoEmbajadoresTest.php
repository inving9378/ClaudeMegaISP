<?php

namespace Tests\Feature\Embajadores;

use App\Models\Referrals\ClientReferralProfile;
use App\Modules\Addons\Embajadores\Controllers\ClientesController;
use App\Modules\Core\Clientes\Models\Client;
use App\Modules\Core\Clientes\Models\ClientMainInformation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as LaravelTestCase;
use Illuminate\Http\Request;
use Tests\CreatesApplication;

/** #3579: filtros del listado de embajadores. Datos inventados; correr solo por nombre de archivo. */
class FiltrosListadoEmbajadoresTest extends LaravelTestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function embajador(string $codigo, string $plan, bool $elegible, array $info = []): Client
    {
        $client = Client::factory()->create();
        ClientMainInformation::factory()->forClient($client)->create($info);
        ClientReferralProfile::create([
            'client_id' => $client->id,
            'referral_code' => $codigo,
            'plan_type' => $plan,
            'is_eligible' => $elegible,
        ]);

        return $client;
    }

    private function codigos(array $params): array
    {
        $resp = app(ClientesController::class)->data(Request::create('/x', 'GET', $params + ['per_page' => 100]));

        return collect($resp->getData(true)['data'])->pluck('referral_code')->sort()->values()->all();
    }

    private function sembrar(): void
    {
        ClientReferralProfile::query()->whereNotNull('plan_type')->delete();
        $this->embajador('ZZA0001', 'multilevel', true, ['name' => 'Zulmira', 'father_last_name' => 'Quispe', 'phone' => '5550001111']);
        $this->embajador('ZZB0002', 'single_reward', false, ['name' => 'Berenice', 'father_last_name' => 'Ortuno', 'phone' => '5550002222']);
    }

    public function test_filtro_eligible(): void
    {
        $this->sembrar();
        $this->assertSame(['ZZA0001'], $this->codigos(['eligible' => '1']));
        $this->assertSame(['ZZB0002'], $this->codigos(['eligible' => '0']));
        $this->assertSame(['ZZA0001', 'ZZB0002'], $this->codigos(['eligible' => '']));
    }

    public function test_filtro_plan_type(): void
    {
        $this->sembrar();
        $this->assertSame(['ZZB0002'], $this->codigos(['plan_type' => 'single_reward']));
    }

    public function test_busqueda_por_nombre_telefono_y_codigo(): void
    {
        $this->sembrar();
        $this->assertSame(['ZZA0001'], $this->codigos(['search' => 'Zulmira']));
        $this->assertSame(['ZZB0002'], $this->codigos(['search' => '5550002222']));
        $this->assertSame(['ZZB0002'], $this->codigos(['search' => 'ZZB0002']));
    }
}
