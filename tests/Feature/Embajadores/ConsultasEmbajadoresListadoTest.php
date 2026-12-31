<?php

namespace Tests\Feature\Embajadores;

use App\Models\Referrals\ClientReferralProfile;
use App\Modules\Addons\Embajadores\Controllers\ClientesController;
use App\Modules\Core\Clientes\Models\Client;
use App\Modules\Core\Clientes\Models\ClientMainInformation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as LaravelTestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * #3536: el listado de embajadores (ClientesController::data) no debe hacer consultas por fila.
 * Datos inventados con fábricas; correr SOLO por nombre de archivo (megaisp_test).
 */
class ConsultasEmbajadoresListadoTest extends LaravelTestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function sembrar(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $client = Client::factory()->create();
            ClientMainInformation::factory()->forClient($client)->create();
            // Sin fábrica: ClientReferralProfileFactory aún escribe threshold_covered_at (columna ya eliminada).
            ClientReferralProfile::create([
                'client_id' => $client->id,
                'referral_code' => 'T' . str_pad((string) $client->id, 7, '0', STR_PAD_LEFT),
                'plan_type' => 'multilevel',
                'is_eligible' => true,
            ]);
        }
    }

    /** Consultas del listado por la ruta real (controlador + serialización JSON). */
    private function consultas(): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $resp = app(ClientesController::class)->data(Request::create('/embajadores/clientes/data', 'GET', ['per_page' => 100]));
        $filas = count($resp->getData(true)['data']);
        $log = DB::getQueryLog();
        if (getenv('DEBUG_Q')) { $c = []; foreach ($log as $q) { $k = preg_replace('/\d+/', 'N', $q['query']); $c[$k] = ($c[$k] ?? 0) + 1; } arsort($c); foreach (array_slice($c, 0, 6, true) as $k => $v) fwrite(STDERR, "$v x $k\n"); }
        $n = count($log);
        DB::disableQueryLog();

        return [$filas, $n];
    }

    public function test_el_listado_no_hace_consultas_por_fila(): void
    {
        ClientReferralProfile::query()->whereNotNull('plan_type')->delete();

        $this->sembrar(1);
        [$filas1, $n1] = $this->consultas();

        $this->sembrar(29);
        [$filas30, $n30] = $this->consultas();

        fwrite(STDERR, "\n[#3536] embajadores: 1 fila={$n1} consultas; 30 filas={$n30} consultas\n");

        $this->assertSame(1, $filas1);
        $this->assertSame(30, $filas30);
        $this->assertLessThanOrEqual($n1 + 2, $n30);
    }
}
