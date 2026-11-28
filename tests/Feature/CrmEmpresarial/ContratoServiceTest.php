<?php

namespace Tests\Feature\CrmEmpresarial;

use App\Modules\Addons\CrmEmpresarial\Models\CrmContrato;
use App\Modules\Addons\CrmEmpresarial\Models\CrmExpediente;
use App\Modules\Addons\CrmEmpresarial\Models\CrmPropuesta;
use App\Modules\Addons\CrmEmpresarial\Services\ContratoService;
use App\Modules\Addons\CrmEmpresarial\Services\PropuestaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\CreatesApplication;

class ContratoServiceTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private ContratoService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->svc = new ContratoService();
    }

    private function expediente(string $rfc = 'ECF010101AB1', string $nombre = 'EMPRESA FICTICIA CONTRATO SA DE CV'): CrmExpediente
    {
        $e = CrmExpediente::create([
            'tipo_persona' => 'moral', 'razon_social' => $nombre, 'rfc' => $rfc, 'regimen_fiscal' => '601',
            'domicilio_fiscal_cp' => '54900', 'domicilio_fiscal_calle' => 'Calle Falsa', 'email' => 'contrato-ficticio-564@example.test',
        ]);
        $e->representantes()->create(['nombre' => 'Representante Ficticio', 'estado_validacion' => 'validado']);

        return $e;
    }

    private function aceptada(CrmExpediente $e, array $cambios = ['precio' => 1000, 'plazo_meses' => 12]): CrmPropuesta
    {
        $ps = new PropuestaService();
        $p = $ps->crear($e, null);
        $ps->editarBorrador($p->vigente(), $cambios);
        foreach (['en_revision', 'aprobada', 'enviada', 'aceptada'] as $a) {
            $ps->transicionar($p->vigente(), $a);
        }

        return $p->fresh();
    }

    public function test_no_se_genera_sin_propuesta_aceptada(): void
    {
        $p = (new PropuestaService())->crear($this->expediente(), null);
        $this->expectException(ValidationException::class);
        $this->svc->generar($p);
    }

    public function test_no_se_genera_sin_representante_validado(): void
    {
        $e = $this->expediente();
        $p = $this->aceptada($e);
        $e->representantes()->delete();
        $this->expectException(ValidationException::class);
        $this->svc->generar($p);
    }

    public function test_genera_con_folio_precio_y_expediente_de_la_propuesta(): void
    {
        $p = $this->aceptada($this->expediente());
        $c = $this->svc->generar($p, ['numero_orden_compra' => 'OC-1']);
        $this->assertSame('borrador', $c->estado_firma);
        $this->assertSame($p->expediente_id, $c->expediente_id);
        $this->assertSame('1000.00', (string) $c->precio_pactado);
        $this->assertSame(12, $c->plazo_meses);
        $this->assertNotEmpty($c->uuid);
    }

    public function test_contrato_firmado_no_se_puede_modificar(): void
    {
        $c = $this->svc->generar($this->aceptada($this->expediente()));
        $this->svc->enviarAFirma($c);
        $f = $this->svc->firmar($c);
        $this->assertSame(64, strlen($f->hash_final));
        $this->assertNotNull($f->firmado_at);

        try {
            $f->update(['precio_pactado' => 1]);
            $this->fail('Debió rechazar la modificación.');
        } catch (LogicException) {
        }
        try {
            $this->svc->editar($f, ['precio_pactado' => 1]);
            $this->fail('Debió rechazar la edición.');
        } catch (ValidationException) {
        }
        try {
            $f->delete();
            $this->fail('Debió rechazar el borrado.');
        } catch (LogicException) {
        }
        $this->assertSame('1000.00', (string) CrmContrato::find($f->id)->precio_pactado);
    }

    public function test_cambio_posterior_es_adenda_ligada_al_padre(): void
    {
        $c = $this->svc->generar($this->aceptada($this->expediente()));
        $this->svc->enviarAFirma($c);
        $f = $this->svc->firmar($c);
        $a = $this->svc->derivar($f, 'adenda', ['precio_pactado' => 1500], 'Ajuste');
        $this->assertSame('adenda', $a->tipo);
        $this->assertSame($f->id, $a->contrato_padre_id);
        $this->assertSame('borrador', $a->estado_firma);
        $this->assertSame('1500.00', (string) $a->precio_pactado);
        $this->assertNotSame($f->folio, $a->folio);
    }

    public function test_no_se_deriva_de_un_borrador(): void
    {
        $c = $this->svc->generar($this->aceptada($this->expediente()));
        $this->expectException(ValidationException::class);
        $this->svc->derivar($c, 'adenda', [], 'x');
    }

    public function test_contrato_nunca_toma_datos_de_otro_cliente(): void
    {
        $pa = $this->aceptada($this->expediente('ECF010101AB1', 'CLIENTE A FICTICIO SA'), ['precio' => 111, 'plazo_meses' => 6]);
        $pb = $this->aceptada($this->expediente('ECF020202AB2', 'CLIENTE B FICTICIO SA'), ['precio' => 999, 'plazo_meses' => 36]);
        $ca = $this->svc->generar($pa);
        $cb = $this->svc->generar($pb);
        $this->assertSame($pa->expediente_id, $ca->expediente_id);
        $this->assertSame('111.00', (string) $ca->precio_pactado);
        $this->assertSame($pb->expediente_id, $cb->expediente_id);
        $this->assertSame('CLIENTE B FICTICIO SA', $cb->snapshot['expediente']['razon_social']);
        $this->assertSame(1, DB::table('crm_contratos')->where('expediente_id', $pa->expediente_id)->count());
    }

    public function test_reporta_contradicciones_sin_corregirlas(): void
    {
        $c = $this->svc->generar($this->aceptada($this->expediente(), [
            'precio' => 1000, 'plazo_meses' => 12,
        ]));
        $this->assertSame([], $this->svc->contradicciones($c));

        $s = $c->snapshot;
        $s['anexo_tecnico'] = ['precio' => 1200, 'plazo_meses' => 12, 'capacidad' => '100 Mbps'];
        $c->update(['snapshot' => $s]);
        $r = collect($this->svc->contradicciones($c->fresh()));
        $this->assertSame(['precio', 'prelacion'], $r->pluck('campo')->all());
        $this->assertSame('1000.00', (string) $c->fresh()->precio_pactado); // no se corrige
    }

    public function test_hash_estable(): void
    {
        $c = $this->svc->generar($this->aceptada($this->expediente()));
        $this->assertSame($this->svc->hash($c), $this->svc->hash($c->fresh()));
    }
}
