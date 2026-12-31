<?php

namespace Tests\Feature\CrmEmpresarial;

use App\Modules\Addons\CrmEmpresarial\Models\CrmContrato;
use App\Modules\Addons\CrmEmpresarial\Models\CrmExpediente;
use App\Modules\Addons\CrmEmpresarial\Models\CrmExpedienteDocumento;
use App\Modules\Addons\CrmEmpresarial\Services\ContratoService;
use App\Modules\Addons\CrmEmpresarial\Services\CrmFirmaService;
use App\Modules\Addons\CrmEmpresarial\Services\PropuestaService;
use App\Modules\Addons\FirmaElectronica\Models\FirmaSolicitud;
use App\Modules\Addons\FirmaElectronica\Services\FirmaSolicitudService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use LogicException;
use Tests\CreatesApplication;

/** Escenarios integrales del pedido de #569 (datos ficticios): propuesta → contrato → firma → resultado. */
class FlujoIntegralFirmaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function contrato(string $tipo = 'moral', string $rfc = 'EFI010101AB1'): CrmContrato
    {
        $e = CrmExpediente::create([
            'tipo_persona' => $tipo, 'razon_social' => 'EMPRESA FICTICIA INTEGRAL SA DE CV', 'rfc' => $rfc, 'regimen_fiscal' => '601',
            'domicilio_fiscal_cp' => '54900', 'domicilio_fiscal_calle' => 'Calle Falsa', 'email' => 'integral-ficticio-15a@example.test',
        ]);
        $e->representantes()->create(['nombre' => 'Representante Ficticio', 'estado_validacion' => 'validado', 'correo_legal' => 'rep-ficticio-15a@example.test']);
        $ps = new PropuestaService();
        $p = $ps->crear($e, null);
        $ps->editarBorrador($p->vigente(), ['precio' => 2000, 'plazo_meses' => 24]);
        foreach (['en_revision', 'aprobada', 'enviada', 'aceptada'] as $a) {
            $ps->transicionar($p->vigente(), $a);
        }

        return (new ContratoService())->generar($p->fresh(), [
            'firmantes_meganet' => [['nombre' => 'Firmante Meganet Ficticio', 'correo' => 'meganet-ficticio-15a@example.test']],
        ]);
    }

    public function test_firma_parcial_no_firma_el_contrato(): void
    {
        $c = $this->contrato();
        $r = app(CrmFirmaService::class)->enviar($c);
        $s = FirmaSolicitud::find($r['vinculo']->solicitud_id);
        $primero = $s->participantes->first();
        app(FirmaSolicitudService::class)->aplicarEvento($s, 'p-' . uniqid(), 'participante_firmado', ['participante_id' => $primero->id]);

        $this->assertSame(FirmaSolicitud::PARCIAL, $s->fresh()->estado);
        $this->assertSame('pendiente', $c->fresh()->estado_firma);
        $this->assertNull($r['vinculo']->fresh()->aplicado_at);
    }

    public function test_rechazo_deja_solicitud_rechazada_y_contrato_sin_firmar(): void
    {
        $c = $this->contrato();
        $r = app(CrmFirmaService::class)->enviar($c);
        $s = FirmaSolicitud::find($r['vinculo']->solicitud_id);
        app(FirmaSolicitudService::class)->aplicarEvento($s, 'r-' . uniqid(), 'rechazada');

        $this->assertSame(FirmaSolicitud::RECHAZADA, $s->fresh()->estado);
        $this->assertNotSame('firmado', $c->fresh()->estado_firma);
        $this->assertNull($c->fresh()->hash_final);
        $this->assertFalse(CrmExpedienteDocumento::where('expediente_id', $c->expediente_id)->where('tipo', 'contrato_firmado')->exists());
    }

    public function test_expiracion_marca_expirada_y_no_firma_el_contrato(): void
    {
        $c = $this->contrato();
        $r = app(CrmFirmaService::class)->enviar($c);
        $s = FirmaSolicitud::find($r['vinculo']->solicitud_id);
        $s->update(['expira_at' => now()->subMinute()]);

        $this->assertGreaterThanOrEqual(1, app(FirmaSolicitudService::class)->expirarVencidas());
        $this->assertSame(FirmaSolicitud::EXPIRADA, $s->fresh()->estado);
        $this->assertNotSame('firmado', $c->fresh()->estado_firma);
    }

    public function test_aplicar_resultado_es_idempotente_y_firmado_no_se_cancela(): void
    {
        $c = $this->contrato();
        $svc = app(CrmFirmaService::class);
        $r = $svc->enviar($c);
        $s = FirmaSolicitud::find($r['vinculo']->solicitud_id);
        foreach ($s->participantes as $p) {
            app(FirmaSolicitudService::class)->aplicarEvento($s, 'f-' . $p->id . uniqid(), 'participante_firmado', ['participante_id' => $p->id]);
        }
        $hash = $c->fresh()->hash_final;
        $svc->aplicarResultado($s->id); // segunda aplicación: no duplica

        $this->assertSame($hash, $c->fresh()->hash_final);
        $this->assertSame(1, CrmExpedienteDocumento::where('expediente_id', $c->expediente_id)->where('tipo', 'contrato_firmado')->count());

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $svc->cancelar($r['vinculo']->fresh(), 'Intento tardío');
    }

    public function test_tras_la_firma_el_cambio_es_adenda_y_el_original_no_se_toca(): void
    {
        $c = $this->contrato();
        $r = app(CrmFirmaService::class)->enviar($c);
        $s = FirmaSolicitud::find($r['vinculo']->solicitud_id);
        foreach ($s->participantes as $p) {
            app(FirmaSolicitudService::class)->aplicarEvento($s, 'a-' . $p->id . uniqid(), 'participante_firmado', ['participante_id' => $p->id]);
        }
        $firmado = $c->fresh();
        $adenda = (new ContratoService())->derivar($firmado, 'adenda', ['precio_pactado' => 2500], 'Ajuste ficticio');

        $this->assertSame($firmado->id, $adenda->contrato_padre_id);
        $this->assertSame('borrador', $adenda->estado_firma);
        $this->assertSame('2000.00', (string) $firmado->fresh()->precio_pactado);
        try {
            $firmado->update(['plazo_meses' => 1]);
            $this->fail('Debió rechazar la modificación.');
        } catch (LogicException) {
        }
    }

    public function test_persona_fisica_tambien_recorre_el_flujo(): void
    {
        $c = $this->contrato('fisica', 'XAXX010101000');
        $r = app(CrmFirmaService::class)->enviar($c);
        $this->assertSame('pendiente', $c->fresh()->estado_firma);
        $this->assertNotNull($r['vinculo']->solicitud_id);
    }
}
