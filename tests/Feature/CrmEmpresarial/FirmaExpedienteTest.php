<?php

namespace Tests\Feature\CrmEmpresarial;

use App\Modules\Addons\CrmEmpresarial\Models\CrmContrato;
use App\Modules\Addons\CrmEmpresarial\Models\CrmExpediente;
use App\Modules\Addons\CrmEmpresarial\Models\CrmExpedienteDocumento;
use App\Modules\Addons\CrmEmpresarial\Models\CrmPropuesta;
use App\Modules\Addons\CrmEmpresarial\Services\ContratoService;
use App\Modules\Addons\CrmEmpresarial\Services\CrmFirmaService;
use App\Modules\Addons\CrmEmpresarial\Services\PropuestaService;
use App\Modules\Addons\FirmaElectronica\Models\FirmaSolicitud;
use App\Modules\Addons\FirmaElectronica\Services\FirmaSolicitudService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\CreatesApplication;

class FirmaExpedienteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function expediente(bool $conCorreo = true): CrmExpediente
    {
        $e = CrmExpediente::create([
            'tipo_persona' => 'moral', 'razon_social' => 'EMPRESA FICTICIA FIRMA SA DE CV', 'rfc' => 'EFF010101AB1', 'regimen_fiscal' => '601',
            'domicilio_fiscal_cp' => '54900', 'domicilio_fiscal_calle' => 'Calle Falsa', 'email' => 'firma-ficticia-566@example.test',
        ]);
        $e->representantes()->create(['nombre' => 'Representante Ficticio', 'estado_validacion' => 'validado',
            'correo_legal' => $conCorreo ? 'rep-ficticio-566@example.test' : null]);

        return $e;
    }

    private function aceptada(CrmExpediente $e): CrmPropuesta
    {
        $ps = new PropuestaService();
        $p = $ps->crear($e, null);
        $ps->editarBorrador($p->vigente(), ['precio' => 1000, 'plazo_meses' => 12]);
        foreach (['en_revision', 'aprobada', 'enviada', 'aceptada'] as $a) {
            $ps->transicionar($p->vigente(), $a);
        }

        return $p->fresh();
    }

    private function contrato(): CrmContrato
    {
        $e = $this->expediente();

        return (new ContratoService())->generar($this->aceptada($e), [
            'firmantes_meganet' => [['nombre' => 'Firmante Meganet Ficticio', 'correo' => 'meganet-ficticio-566@example.test']],
        ]);
    }

    private function firmarTodos(FirmaSolicitud $s): void
    {
        $svc = app(FirmaSolicitudService::class);
        foreach ($s->participantes as $p) {
            $svc->aplicarEvento($s, 'ev-' . $p->id . '-' . uniqid(), 'participante_firmado', ['participante_id' => $p->id]);
        }
    }

    public function test_enviar_firma_y_completar_deja_contrato_firmado_con_hash_e_inmutable(): void
    {
        $c = $this->contrato();
        $r = app(CrmFirmaService::class)->enviar($c, true, null);
        $s = FirmaSolicitud::find($r['vinculo']->solicitud_id);

        $this->assertSame('pendiente', $c->fresh()->estado_firma);
        $this->assertCount(2, $s->participantes); // representante validado + Meganet
        $this->assertTrue($s->orden_secuencial);

        $this->firmarTodos($s);

        $c = $c->fresh();
        $this->assertSame('firmado', $c->estado_firma);
        $this->assertNotEmpty($c->hash_final);
        $this->assertNotNull($r['vinculo']->fresh()->aplicado_at);
        $this->assertTrue(CrmExpedienteDocumento::where('expediente_id', $c->expediente_id)->where('tipo', 'contrato_firmado')->exists());

        $this->expectException(LogicException::class);
        $c->update(['precio_pactado' => 1]); // protección contra cambios posteriores a la firma
    }

    public function test_propuesta_firmada_pasa_a_aceptada(): void
    {
        $e = $this->expediente();
        $ps = new PropuestaService();
        $p = $ps->crear($e, null);
        $ps->editarBorrador($p->vigente(), ['precio' => 500, 'plazo_meses' => 6]);
        foreach (['en_revision', 'aprobada'] as $a) {
            $ps->transicionar($p->vigente(), $a);
        }
        config(['crm_empresarial.firmantes_meganet' => [['nombre' => 'Firmante Meganet Ficticio', 'correo' => 'meganet-ficticio-566@example.test']]]);

        $r = app(CrmFirmaService::class)->enviar($p->fresh());
        $this->firmarTodos(FirmaSolicitud::find($r['vinculo']->solicitud_id));

        $this->assertSame('aceptada', $p->fresh()->vigente()->estado);
    }

    public function test_no_envia_sin_firmantes_de_meganet_ni_correo_del_representante(): void
    {
        $e = $this->expediente(false);
        $p = $this->aceptada($e);
        try {
            app(CrmFirmaService::class)->enviar($p);
            $this->fail('Debió rechazar');
        } catch (ValidationException $ex) {
            $m = implode(' ', $ex->errors()['firma']);
            $this->assertStringContainsString('Firmantes de Meganet', $m);
            $this->assertStringContainsString('Correo del representante', $m);
        }
    }

    public function test_cancelar_devuelve_contrato_cancelado_y_no_se_firma_despues(): void
    {
        $c = $this->contrato();
        $svc = app(CrmFirmaService::class);
        $r = $svc->enviar($c);
        $svc->cancelar($r['vinculo'], 'Cliente pidió corrección');

        $this->assertSame('cancelado', $c->fresh()->estado_firma);
        $this->assertSame(FirmaSolicitud::CANCELADA, FirmaSolicitud::find($r['vinculo']->solicitud_id)->estado);
    }

    public function test_estado_expone_evidencias_solo_si_se_pide(): void
    {
        $c = $this->contrato();
        $svc = app(CrmFirmaService::class);
        $svc->enviar($c);

        $this->assertArrayNotHasKey('evidencias', $svc->estado($c->expediente_id, false)[0]);
        $this->assertArrayHasKey('evidencias', $svc->estado($c->expediente_id, true)[0]);
    }
}
