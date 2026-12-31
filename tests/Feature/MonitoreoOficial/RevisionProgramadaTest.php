<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Modules\Addons\MonitoreoOficial\Jobs\ReviewMonitoringCaseJob;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringCase;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringSource;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * Revisión programada de Monitoreo Oficial: comando `monitoring:revisar-expedientes`
 * y job ReviewMonitoringCaseJob. Datos inventados. Correr SOLO por nombre de archivo,
 * contra megaisp_test.
 */
class RevisionProgramadaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private MonitoringSource $fuente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fuente = MonitoringSource::create([
            'authority' => 'AUTORIDAD-PRUEBA', 'name' => 'Fuente sintética ' . Str::random(5),
            'source_type' => 'manual_pdf', 'status' => 'disponible',
        ]);
    }

    private function expediente(string $estado): MonitoringCase
    {
        return MonitoringCase::create([
            'source_id' => $this->fuente->id,
            'name' => 'Expediente sintético ' . Str::random(5),
            'authority' => 'AUTORIDAD-PRUEBA',
            'case_number' => 'EXP-' . Str::random(8),
            'monitoring_status' => $estado,
        ]);
    }

    public function test_comando_encola_solo_activos(): void
    {
        Bus::fake();
        $activo = $this->expediente('activo');
        $pausado = $this->expediente('pausado');

        $this->artisan('monitoring:revisar-expedientes')->assertExitCode(0);

        Bus::assertDispatched(ReviewMonitoringCaseJob::class, fn ($j) => $j->caseId === $activo->id);
        Bus::assertNotDispatched(ReviewMonitoringCaseJob::class, fn ($j) => $j->caseId === $pausado->id);
    }

    public function test_dry_run_no_encola_nada(): void
    {
        Bus::fake();
        $this->expediente('activo');

        $this->artisan('monitoring:revisar-expedientes', ['--dry-run' => true])->assertExitCode(0);

        Bus::assertNotDispatched(ReviewMonitoringCaseJob::class);
    }

    public function test_job_sella_ultima_revision_y_proxima_a_siete_dias(): void
    {
        $caso = $this->expediente('activo');

        (new ReviewMonitoringCaseJob($caso->id))->handle();

        $caso->refresh();
        $this->assertNotNull($caso->last_checked_at);
        $this->assertTrue($caso->last_checked_at->diffInSeconds(now()) < 60);
        $this->assertEquals(7, (int) round($caso->last_checked_at->floatDiffInDays($caso->next_check_at)));
    }

    public function test_job_con_expediente_borrado_no_truena(): void
    {
        $caso = $this->expediente('activo');
        $id = $caso->id;
        $caso->delete();

        (new ReviewMonitoringCaseJob($id))->handle();

        $this->assertNull(MonitoringCase::find($id));
    }
}
