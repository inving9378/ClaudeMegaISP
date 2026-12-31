<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Controllers\RoadmapController;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * #4482 (patrón de las pruebas de consultas constantes de Inventario/Usuarios): el listado de items de la
 * Hoja de Ruta (RoadmapController::index, GET /api/roadmap/items) no debe hacer consultas por fila.
 * Se mide con 1 y con 30 items. Solo pruebas, datos inventados. Correr SOLO por nombre de archivo (megaisp_test).
 */
class ConsultasRoadmapListadoTest extends TestCase
{
    use DatabaseTransactions;

    private array $ultimoLog = [];

    private function sembrar(int $desde, int $hasta): void
    {
        for ($i = $desde; $i <= $hasta; $i++) {
            RoadmapItem::create([
                'title' => "Prueba4482 item $i",
                'description' => "Descripción inventada $i",
                'status' => 'pending',
                'nivel_riesgo' => 'A',
                'estado_aprobacion' => 'pendiente_revision',
            ]);
        }
    }

    /** @return array{0:int,1:int} [filas de prueba devueltas, consultas] */
    private function medir(): array
    {
        $req = Request::create('/api/roadmap/items', 'GET', []);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = app(RoadmapController::class)->index($req)->getData(true);
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $this->ultimoLog = array_column($log, 'query');
        $lista = $r;
        $propias = array_filter($lista, fn ($i) => str_starts_with($i['title'] ?? '', 'Prueba4482'));

        return [count($propias), count($log)];
    }

    public function test_listado_de_la_hoja_de_ruta_no_hace_consultas_por_fila(): void
    {
        Gate::before(fn ($usuario = null) => true); // se prueba el rendimiento, no quién puede ver qué

        $this->sembrar(1, 1);
        [$filas1, $q1] = $this->medir();
        $this->sembrar(2, 30);
        [$filas30, $q30] = $this->medir();

        fwrite(STDERR, "\n[#4482] listado de la Hoja de Ruta: 1 fila = $q1 consultas; 30 filas = $q30 consultas\n");
        $this->assertSame(1, $filas1);
        $this->assertSame(30, $filas30);
        $repetidas = array_count_values($this->ultimoLog);
        arsort($repetidas);
        fwrite(STDERR, '[#4482] consultas que se repiten: ' . json_encode(array_slice(array_filter($repetidas, fn ($n) => $n > 1), 0, 4, true), JSON_UNESCAPED_UNICODE) . "\n");
        $this->assertSame($q1, $q30, "Con 30 items hizo $q30 consultas y con 1 hizo $q1. Consulta más repetida: " . array_key_first($repetidas) . ' x' . reset($repetidas));
    }
}
