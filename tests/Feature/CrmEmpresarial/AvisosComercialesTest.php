<?php

namespace Tests\Feature\CrmEmpresarial;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

class AvisosComercialesTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function doc(int $userId, string $vence): int
    {
        $eid = DB::table('crm_expedientes')->insertGetId(['razon_social' => 'EMPRESA FICTICIA', 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('crm_expediente_documentos')->insertGetId([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'expediente_id' => $eid, 'tipo' => 'acta',
            'titulo' => 'Acta ficticia', 'vigencia_fin' => $vence, 'subido_por' => $userId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function activar(bool $general, bool $doc): void
    {
        config(['crm_comercial.avisos.habilitado' => $general, 'crm_comercial.avisos.documento_legal_por_vencer' => $doc]);
    }

    public function test_por_defecto_todo_apagado(): void
    {
        $this->assertFalse(config('crm_comercial.avisos.habilitado'));
        foreach (['propuesta_por_vencer', 'documento_legal_por_vencer', 'documento_pendiente_validacion', 'correo_externo'] as $k) {
            $this->assertFalse(config("crm_comercial.avisos.$k"), $k);
        }
    }

    public function test_apagado_no_envia_nada(): void
    {
        $u = User::first();
        $this->doc($u->id, now()->addDays(3)->toDateString());
        $this->activar(false, true);
        $this->artisan('crm-empresarial:avisos')->assertExitCode(0);
        $this->assertSame(0, DB::table('crm_avisos_log')->count());
    }

    public function test_interruptor_individual_apagado_no_envia(): void
    {
        $u = User::first();
        $this->doc($u->id, now()->addDays(3)->toDateString());
        $this->activar(true, false);
        $this->artisan('crm-empresarial:avisos')->assertExitCode(0);
        $this->assertSame(0, DB::table('crm_avisos_log')->count());
    }

    public function test_envia_una_vez_y_no_duplica(): void
    {
        $u = User::first();
        $id = $this->doc($u->id, now()->addDays(3)->toDateString());
        $this->activar(true, true);
        $antes = $u->notifications()->count();
        $this->artisan('crm-empresarial:avisos')->assertExitCode(0);
        $this->artisan('crm-empresarial:avisos')->assertExitCode(0);
        $this->assertSame(1, DB::table('crm_avisos_log')->where(['entidad' => 'documento', 'entidad_id' => $id, 'umbral' => 7])->count());
        $this->assertSame($antes + 1, $u->notifications()->count());
    }

    public function test_dry_run_no_registra(): void
    {
        $u = User::first();
        $this->doc($u->id, now()->addDays(3)->toDateString());
        $this->activar(true, true);
        $this->artisan('crm-empresarial:avisos --dry-run')->assertExitCode(0);
        $this->assertSame(0, DB::table('crm_avisos_log')->count());
    }
}
