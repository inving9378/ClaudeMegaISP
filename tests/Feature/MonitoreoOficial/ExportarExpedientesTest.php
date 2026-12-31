<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Models\User;
use App\Modules\Addons\MonitoreoOficial\Models\MonitoringCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** Exportar expedientes a CSV (#3857). Datos sintéticos. Correr SOLO por nombre de archivo, contra megaisp_test. */
class ExportarExpedientesTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(array $permisos): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $u->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    public function test_con_permiso_descarga_csv_sin_correos(): void
    {
        MonitoringCase::create([
            'name' => 'Caso Sintético', 'authority' => 'Autoridad Ficticia', 'case_number' => 'EXP-CSV-1',
            'current_legal_status' => 'En trámite', 'monitoring_status' => 'activo',
            'notify_email' => 'secreto@example.test', 'notify_whatsapp' => '5500000000',
        ]);

        $r = $this->actingAs($this->usuario(['monitoring.view']))->get('/monitoreo-oficial/expedientes/exportar');

        $r->assertOk();
        $this->assertStringContainsString('text/csv', $r->headers->get('Content-Type'));
        $csv = $r->streamedContent();
        $this->assertStringContainsString('Autoridad,Número,Nombre', $csv);
        $this->assertStringContainsString('EXP-CSV-1', $csv);
        $this->assertStringContainsString('En trámite', $csv);
        $this->assertStringNotContainsString('secreto@example.test', $csv);
        $this->assertStringNotContainsString('5500000000', $csv);
    }

    public function test_sin_permiso_es_403(): void
    {
        $this->actingAs($this->usuario([]))->get('/monitoreo-oficial/expedientes/exportar')->assertForbidden();
    }
}
