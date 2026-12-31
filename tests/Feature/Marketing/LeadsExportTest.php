<?php

namespace Tests\Feature\Marketing;

use App\Models\Marketing\Lead;
use App\Models\Marketing\LeadSource;
use App\Models\User;
use Tests\Feature\Marketing\Fase1\Qa\Concerns\EscenarioFase1;

/** Exportación CSV de leads (#3790): mismos filtros que index, columnas fijas, escape de fórmulas, tope 5,000. */
class LeadsExportTest extends MarketingTestCase
{
    use EscenarioFase1;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->montarEscenarioFase1();
        $this->usuario = $this->crearUsuario('qa_export_leads', [1 => 'admin'], [], ['marketing.leads.view']);
    }

    protected function tearDown(): void
    {
        $this->contexto()->limpiar();
        parent::tearDown();
    }

    private function lead(string $nombre, string $status = 'new', int $score = 10): Lead
    {
        return Lead::create(['company_id' => 1, 'source_id' => $this->fuente->id, 'full_name' => $nombre,
            'status' => $status, 'score' => $score, 'captured_at' => now()]);
    }

    private function csv($r): array
    {
        return array_map('str_getcsv', array_filter(explode("\n", ltrim($r->streamedContent(), "\xEF\xBB\xBF"))));
    }

    public function test_exporta_csv_con_columnas_fijas_y_filtros(): void
    {
        $this->lead('Ana Prueba', 'new');
        $this->lead('Beto Prueba', 'lost');

        $r = $this->como($this->usuario, 1)->get('/api/marketing/leads/export?status=lost');
        $r->assertOk();
        $this->assertStringContainsString('text/csv', $r->headers->get('Content-Type'));
        $filas = $this->csv($r);
        $this->assertSame(['id', 'nombre', 'origen', 'estado', 'score', 'asignado', 'creado'], $filas[0]);
        $nombres = array_column(array_slice($filas, 1), 1);
        $this->assertContains('Beto Prueba', $nombres);
        $this->assertNotContains('Ana Prueba', $nombres);
    }

    public function test_escapa_formulas(): void
    {
        $this->lead('=HYPERLINK("x")');
        $this->lead('@cmd');
        $nombres = array_column(array_slice($this->csv($this->como($this->usuario, 1)->get('/api/marketing/leads/export')), 1), 1);
        $this->assertContains("'=HYPERLINK(\"x\")", $nombres);
        $this->assertContains("'@cmd", $nombres);
    }

    public function test_sin_permiso_es_403(): void
    {
        $sin = $this->crearUsuario('qa_export_sin', [1 => 'admin'], [], ['marketing.forms.view']);
        $this->como($sin, 1)->get('/api/marketing/leads/export')->assertStatus(403);
    }
}
