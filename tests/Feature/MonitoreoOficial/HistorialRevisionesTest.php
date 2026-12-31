<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Models\User;
use App\Modules\Addons\MonitoreoOficial\Jobs\ReviewMonitoringCaseJob;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringCase;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringSource;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** #3854: historial de revisiones por expediente. Datos inventados; correr solo por nombre de archivo. */
class HistorialRevisionesTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function expediente(string $tipo): MonitoringCase
    {
        $f = MonitoringSource::create([
            'authority' => 'AUTORIDAD-PRUEBA', 'name' => 'Fuente sintética ' . Str::random(5),
            'source_type' => $tipo, 'status' => 'disponible',
        ]);

        return MonitoringCase::create([
            'source_id' => $f->id, 'name' => 'Expediente sintético ' . Str::random(5),
            'authority' => 'AUTORIDAD-PRUEBA', 'case_number' => 'EXP-' . Str::random(6),
        ]);
    }

    private function usuario(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        Permission::firstOrCreate(['name' => 'monitoring.view', 'guard_name' => 'web']);
        $u->givePermissionTo('monitoring.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    public function test_job_registra_revision_y_omision(): void
    {
        $a = $this->expediente('manual_pdf');
        $b = $this->expediente('siga');
        (new ReviewMonitoringCaseJob($a->id))->handle();
        (new ReviewMonitoringCaseJob($b->id))->handle();

        $ra = Activity::where('log_name', 'monitoreo')->where('subject_type', MonitoringCase::class)->where('subject_id', $a->id)->first();
        $rb = Activity::where('log_name', 'monitoreo')->where('subject_type', MonitoringCase::class)->where('subject_id', $b->id)->first();
        $this->assertSame('revisada', $ra->properties['resultado']);
        $this->assertSame('omitida', $rb->properties['resultado']);
        $this->assertSame('siga', $rb->properties['source_type']);
    }

    public function test_ficha_muestra_solo_las_ultimas_cinco(): void
    {
        $c = $this->expediente('manual_pdf');
        for ($i = 0; $i < 7; $i++) {
            (new ReviewMonitoringCaseJob($c->id))->handle();
        }
        $r = $this->actingAs($this->usuario())->get("/monitoreo-oficial/expedientes/{$c->id}");
        $r->assertOk()->assertSee('Últimas revisiones');
        $this->assertSame(5, substr_count($r->getContent(), 'Revisión realizada'));
    }
}
