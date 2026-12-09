<?php

namespace Tests\Feature\MapaRed;

use App\Models\Nomenclature;
use App\Models\User;
use App\Modules\Core\Clientes\Services\BuscadorNomenclaturaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Item #1956 (nomenclatura 4b): la ficha usa la misma asignación que el modal. Por nombre, solo BD de pruebas. Datos sintéticos. */
class NomenclaturaFichaClienteTest extends TestCase
{
    use DatabaseTransactions;
    use ConSplitterDeCaja;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
    }

    private function caja(string $clasif, int $puertos, int $ocupados = 0): int
    {
        $id = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'classification' => $clasif, 'coords' => '[]',
            'dialog' => 'service_box', 'data' => '{}', 'text' => 'Caja prueba', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->splitter($id, $puertos);
        for ($i = 1; $i <= $puertos; $i++) {
            Nomenclature::forceCreate(['name' => "F{$id}:{$i}", 'mapared_layer_id' => $id, 'client_id' => $i <= $ocupados ? $this->cliente() : null]);
        }

        return $id;
    }

    private function cliente(): int
    {
        $u = (int) (DB::table('users')->value('id') ?: User::factory()->create()->id);

        return DB::table('clients')->insertGetId(['created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_la_ficha_asigna_un_puerto_libre_de_la_caja_elegida(): void
    {
        $caja = $this->caja('network', 3);
        $cli = $this->cliente();
        $fila = app(BuscadorNomenclaturaService::class)->ocupar($caja, $cli);
        $this->assertSame($cli, (int) $fila->client_id);
        $this->assertSame(1, Nomenclature::where('client_id', $cli)->count());
    }

    public function test_rechaza_caja_en_proyectos(): void
    {
        $caja = $this->caja('project', 3);
        $this->expectException(ValidationException::class);
        app(BuscadorNomenclaturaService::class)->ocupar($caja, $this->cliente());
    }

    public function test_rechaza_caja_llena(): void
    {
        $caja = $this->caja('network', 2, 2);
        $this->expectException(ValidationException::class);
        app(BuscadorNomenclaturaService::class)->ocupar($caja, $this->cliente());
    }

    public function test_cambiar_de_caja_libera_el_puerto_anterior(): void
    {
        $a = $this->caja('network', 2);
        $b = $this->caja('network', 2);
        $cli = $this->cliente();
        $svc = app(BuscadorNomenclaturaService::class);
        $svc->ocupar($a, $cli);
        $svc->ocupar($b, $cli);
        $this->assertSame(0, Nomenclature::where('mapared_layer_id', $a)->whereNotNull('client_id')->count());
        $this->assertSame(1, Nomenclature::where('mapared_layer_id', $b)->where('client_id', $cli)->count());
    }
}
