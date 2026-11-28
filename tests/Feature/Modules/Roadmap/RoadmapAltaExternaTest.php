<?php

namespace Tests\Feature\Modules\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Models\RoadmapItemReport;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use App\Modules\Addons\Roadmap\Services\ValvulaContextoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\CreatesApplication;

/** #2099 parte A — reglas del alta externa (API y herramienta MCP `roadmap_crear_item`). */
class RoadmapAltaExternaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, RegistraRutasRoadmapExterno;

    private const TOKEN = 'test-create-tok-2099';
    private const SECRET = 'test-mcp-secret-2099';
    private const MARCA = '## Canal de respuesta (obligatorio)';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        $this->registrarRutasExternas();
        config([
            'roadmap_externo.create_token'  => self::TOKEN,
            'roadmap_externo.max_items_dia' => 0,
            'mcp_roadmap.secret'            => self::SECRET,
        ]);
    }

    private function titulo(string $base): string
    {
        return $base . ' ' . bin2hex(random_bytes(12));
    }

    private function crear(array $datos)
    {
        return $this->postJson('/api/roadmap-externo/' . self::TOKEN . '/item', $datos);
    }

    private function mcp(string $metodo, array $params = [])
    {
        return $this->postJson('/mcp/' . self::SECRET, [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => $metodo, 'params' => $params,
        ]);
    }

    private function crearPorMcp(array $args): array
    {
        $r = $this->mcp('tools/call', ['name' => 'roadmap_crear_item', 'arguments' => $args]);
        $r->assertStatus(200);
        $texto = (string) $r->json('result.content.0.text');

        return ['error' => (bool) $r->json('result.isError'), 'texto' => $texto, 'datos' => json_decode($texto, true)];
    }

    public function test_alta_valida_nace_b_sin_aprobar_y_con_canal_en_descripcion_y_plan(): void
    {
        $r = $this->crear(['titulo' => $this->titulo('Alta'), 'descripcion' => 'Ordenar una tabla', 'modulo' => 'Roadmap']);
        $r->assertStatus(201);

        $item = RoadmapItem::find($r->json('id'));
        $this->assertSame('pendiente_revision', $item->estado_aprobacion);
        $this->assertSame('B', $item->nivel_riesgo);
        $this->assertSame('manual', $item->tipo);
        $this->assertStringStartsWith('Ordenar una tabla', $item->description);
        $this->assertStringStartsWith('Ordenar una tabla', $item->prompt);
        $this->assertSame(1, substr_count($item->description, self::MARCA));
        $this->assertSame(1, substr_count($item->prompt, self::MARCA));
    }

    public function test_canal_ya_incluido_no_se_duplica(): void
    {
        $texto = "Ajustar un texto\n\n" . RoadmapItem::CANAL_RESPUESTA;
        $r = $this->crear(['title' => $this->titulo('Canal'), 'description' => $texto]);

        $this->assertSame(1, substr_count(RoadmapItem::find($r->json('id'))->description, self::MARCA));
    }

    public function test_sin_descripcion_ni_prompt_se_rechaza(): void
    {
        $this->crear(['title' => $this->titulo('Vacio')])->assertStatus(422);
    }

    public function test_un_a_externo_se_guarda_como_b_y_no_habilita_aprobado_claude(): void
    {
        $r = $this->crear(['title' => $this->titulo('Nivel A'), 'description' => 'x', 'nivel_riesgo' => 'A']);

        $item = RoadmapItem::find($r->json('id'));
        $this->assertSame('B', $item->nivel_riesgo);
        $this->assertSame('externo', $item->nivel_riesgo_origen);
        $this->assertNotNull(app(RoadmapCircuitoService::class)->guard($item, ['estado_aprobacion' => 'aprobado_claude']));
    }

    public function test_c_declarado_nace_requiere_irving(): void
    {
        $r = $this->crear(['title' => $this->titulo('Nivel C'), 'description' => 'x', 'nivel_riesgo' => 'C']);

        $item = RoadmapItem::find($r->json('id'));
        $this->assertSame(['C', 'requiere_irving'], [$item->nivel_riesgo, $item->estado_aprobacion]);
    }

    public function test_frontera_dura_sube_a_c(): void
    {
        $this->mock(ValvulaContextoService::class)->shouldReceive('evaluar')->andReturn([
            'ok' => false, 'afloja' => false, 'veredicto' => null, 'razon' => 'sin modelo', 'modelo' => null,
        ]);

        $r = $this->crear(['title' => $this->titulo('Borrado'), 'description' => 'Hacer truncate de una tabla en producción']);

        $item = RoadmapItem::find($r->json('id'));
        $this->assertSame(['C', 'requiere_irving'], [$item->nivel_riesgo, $item->estado_aprobacion]);
    }

    public function test_mismo_titulo_abierto_devuelve_el_existente_y_cerrado_permite_otro(): void
    {
        $titulo = $this->titulo('Revisión del Árbol');
        $id = $this->crear(['title' => $titulo, 'description' => 'x'])->json('id');

        $otra = $this->crear(['title' => '  ' . mb_strtoupper($titulo) . ' ', 'description' => 'y']);
        $otra->assertStatus(200)->assertJson(['ya_existia' => true, 'id' => $id]);

        RoadmapItem::find($id)->update(['estado_aprobacion' => 'cancelado', 'status' => 'cancelled']);
        $nueva = $this->crear(['title' => $titulo, 'description' => 'z']);
        $nueva->assertStatus(201);
        $this->assertNotSame($id, $nueva->json('id'));
    }

    public function test_respuesta_exige_origen_y_queda_requiere_irving(): void
    {
        $this->crear(['title' => $this->titulo('R sin origen'), 'description' => 'x', 'tipo' => 'respuesta'])
            ->assertStatus(422);
        $this->crear(['title' => $this->titulo('R origen falso'), 'description' => 'x', 'tipo' => 'respuesta',
            'origen_item_id' => 999999999])->assertStatus(422);

        $origen = $this->crear(['title' => $this->titulo('Origen'), 'description' => 'x'])->json('id');
        $r = $this->crear(['title' => $this->titulo('[RESPUESTA]'), 'description' => 'x', 'tipo' => 'respuesta',
            'origen_item_id' => $origen, 'nivel_riesgo' => 'A']);

        $item = RoadmapItem::find($r->json('id'));
        $this->assertSame(
            ['respuesta', 'requiere_irving', 'B', $origen],
            [$item->tipo, $item->estado_aprobacion, $item->nivel_riesgo, (int) $item->origen_item_id]
        );
    }

    public function test_mcp_lista_la_herramienta_crea_y_devuelve_el_id(): void
    {
        $nombres = array_column($this->mcp('tools/list')->json('result.tools'), 'name');
        $this->assertContains('roadmap_crear_item', $nombres);

        $titulo = $this->titulo('Desde el conector');
        $r = $this->crearPorMcp(['titulo' => $titulo, 'descripcion' => 'x', 'modulo' => 'Roadmap']);
        $this->assertFalse($r['error'], $r['texto']);

        $item = RoadmapItem::find($r['datos']['id']);
        $this->assertSame([$titulo, 'pendiente_revision', 'B'], [$item->title, $item->estado_aprobacion, $item->nivel_riesgo]);
        $this->assertStringContainsString(self::MARCA, $item->description);
    }

    public function test_mcp_rechaza_estado_no_permitido(): void
    {
        $titulo = $this->titulo('Estado');
        $r = $this->crearPorMcp(['titulo' => $titulo, 'descripcion' => 'x', 'estado_aprobacion' => 'aprobado_claude']);

        $this->assertTrue($r['error']);
        $this->assertDatabaseMissing('roadmap_items', ['title' => $titulo]);
    }

    public function test_mcp_respeta_el_rate_limit_de_creacion(): void
    {
        config(['roadmap_externo.rate_create_min' => 2]);

        foreach ([1, 2] as $n) {
            $this->assertFalse($this->crearPorMcp(['titulo' => $this->titulo("Tanda {$n}"), 'descripcion' => 'x'])['error']);
        }
        $r = $this->crearPorMcp(['titulo' => $this->titulo('Tanda 3'), 'descripcion' => 'x']);

        $this->assertTrue($r['error']);
        $this->assertStringContainsString('Límite de creación', $r['texto']);
    }

    // ── Parte B — historial de comentarios_claude ──────────────────────

    public function test_cada_escritura_de_comentarios_queda_en_el_historial_por_las_cuatro_vias(): void
    {
        config(['roadmap_externo.write_token' => self::TOKEN]);
        $id = $this->crear(['title' => $this->titulo('Historial'), 'description' => 'x'])->json('id');
        RoadmapItem::find($id)->forceFill(['comentarios_claude' => 'Sello interno previo'])->save();
        $base = '/api/roadmap-externo/' . self::TOKEN . "/item/{$id}";

        $this->postJson($base, ['comentarios_claude' => 'Primero por POST'])->assertStatus(200);
        $this->getJson($base . '/set?comentarios_claude=Segundo+por+set')->assertStatus(200);
        $b64 = rtrim(strtr(base64_encode('Tercero por setb64'), '+/', '-_'), '=');
        $this->getJson($base . "/setb64/-/-/{$b64}")->assertStatus(200);
        $this->mcp('tools/call', ['name' => 'roadmap_escribir_item',
            'arguments' => ['id' => $id, 'comentarios_claude' => 'Cuarto por MCP']])
            ->assertJson(['result' => ['isError' => false]]);

        $this->assertSame('Cuarto por MCP', RoadmapItem::find($id)->comentarios_claude);
        $cuerpos = RoadmapItemReport::where('roadmap_item_id', $id)->pluck('cuerpo')->all();
        foreach (['Sello interno previo', 'Primero por POST', 'Segundo por set', 'Tercero por setb64', 'Cuarto por MCP'] as $texto) {
            $this->assertSame(1, count(array_keys($cuerpos, $texto, true)), $texto);
        }
    }

    public function test_escritura_sin_comentario_no_agrega_reportes(): void
    {
        config(['roadmap_externo.write_token' => self::TOKEN]);
        $id = $this->crear(['title' => $this->titulo('Sin comentario'), 'description' => 'x'])->json('id');
        $antes = RoadmapItemReport::where('roadmap_item_id', $id)->count();

        $this->postJson('/api/roadmap-externo/' . self::TOKEN . "/item/{$id}",
            ['estado_aprobacion' => 'requiere_irving'])->assertStatus(200);

        $this->assertSame($antes, RoadmapItemReport::where('roadmap_item_id', $id)->count());
    }

    public function test_leer_item_devuelve_reportes_paginados(): void
    {
        $id = $this->crearPorMcp(['titulo' => $this->titulo('Lectura'), 'descripcion' => 'x'])['datos']['id'];
        foreach (['uno', 'dos', 'tres'] as $texto) {
            $this->mcp('tools/call', ['name' => 'roadmap_escribir_item',
                'arguments' => ['id' => $id, 'comentarios_claude' => $texto]]);
        }
        $leer = fn (array $args) => json_decode((string) $this->mcp('tools/call', [
            'name' => 'roadmap_leer_item', 'arguments' => ['id' => $id] + $args,
        ])->json('result.content.0.text'), true);

        $p1 = $leer(['reportes' => 2]);
        $this->assertSame('tres', $p1['item']['comentarios_claude']);
        $this->assertSame(['tres', 'dos'], array_column($p1['reportes']['filas'], 'cuerpo'));
        $this->assertGreaterThanOrEqual(3, $p1['reportes']['total']);
        $this->assertSame('uno', $leer(['reportes' => 2, 'pagina_reportes' => 2])['reportes']['filas'][0]['cuerpo']);
        $this->assertSame([], $leer(['reportes' => 0])['reportes']['filas']);
    }
}
