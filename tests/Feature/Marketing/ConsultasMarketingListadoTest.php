<?php

namespace Tests\Feature\Marketing;

use App\Models\Marketing\Lead;
use App\Models\Marketing\LeadSource;
use App\Modules\Addons\Marketing\Controllers\MarketingLeadController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Marketing\Fase1\Qa\Concerns\EscenarioFase1;

/**
 * #4480 (patrón de las pruebas de consultas constantes de Inventario): el listado principal de Marketing
 * (leads: MarketingLeadController::index, GET /api/marketing/leads) no debe hacer consultas por fila.
 * Se mide con 1 y con 30 leads con origen y asignado distintos. Solo pruebas, datos inventados.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class ConsultasMarketingListadoTest extends MarketingTestCase
{
    use EscenarioFase1;

    private array $ultimoLog = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->montarEscenarioFase1();
    }

    protected function tearDown(): void
    {
        $this->contexto()->limpiar();
        parent::tearDown();
    }

    private function sembrar(int $desde, int $hasta): void
    {
        for ($i = $desde; $i <= $hasta; $i++) {
            $fuente = LeadSource::query()->firstOrCreate(
                ['company_id' => 1, 'code' => "p4480_$i"], ['name' => "Prueba4480 fuente $i"]
            );
            Lead::create([
                'company_id' => 1, 'source_id' => $fuente->id, 'full_name' => "Prueba4480 $i",
                'status' => 'new', 'score' => $i, 'captured_at' => now(),
                'assigned_to' => $i % 2 ? $this->marketingA->id : $this->ventasA->id,
            ]);
        }
    }

    /** @return array{0:int,1:int} [filas devueltas, consultas] */
    private function medir(): array
    {
        $this->como($this->adminA);
        $req = Request::create('/api/marketing/leads', 'GET', ['search' => 'Prueba4480', 'per_page' => 100]);
        $req->setUserResolver(fn () => $this->adminA);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = app(MarketingLeadController::class)->index($req)->response($req)->getData(true);
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $this->ultimoLog = array_column($log, 'query');

        return [count($r['data']), count($log)];
    }

    public function test_listado_de_leads_no_hace_consultas_por_fila(): void
    {
        $this->sembrar(1, 1);
        [$filas1, $q1] = $this->medir();
        $this->sembrar(2, 30);
        [$filas30, $q30] = $this->medir();

        fwrite(STDERR, "\n[#4480] listado de leads: 1 fila = $q1 consultas; 30 filas = $q30 consultas\n");
        $this->assertSame(1, $filas1);
        $this->assertSame(30, $filas30);
        $repetidas = array_count_values($this->ultimoLog);
        arsort($repetidas);
        fwrite(STDERR, '[#4480] consultas que se repiten: ' . json_encode(array_slice(array_filter($repetidas, fn ($n) => $n > 1), 0, 4, true), JSON_UNESCAPED_UNICODE) . "\n");
        $this->assertSame($q1, $q30, "Con 30 leads hizo $q30 consultas y con 1 hizo $q1. Consulta más repetida: " . array_key_first($repetidas) . ' x' . reset($repetidas));
    }
}
