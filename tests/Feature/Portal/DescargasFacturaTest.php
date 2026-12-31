<?php

namespace Tests\Feature\Portal;

use App\Models\Invoice;
use App\Services\Finance\Billing\PrefacturaPdfService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

/**
 * #3884: descargas de CFDI (xml/pdf) y del documento vigente de una factura en el Portal Cliente.
 * Datos inventados, DatabaseTransactions; el archivo de prueba se borra al terminar.
 */
class DescargasFacturaTest extends PortalTestCase
{
    private array $archivos = [];

    protected function tearDown(): void
    {
        foreach ($this->archivos as $a) {
            Storage::disk('local')->delete($a);
        }
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('documentos-prueba');
    }

    private function cfdi(int $facturaId, bool $conArchivo): void
    {
        $xml = $pdf = '';
        if ($conArchivo) {
            $xml = 'pruebas-3884/cfdi_' . uniqid() . '.xml';
            $pdf = 'pruebas-3884/cfdi_' . uniqid() . '.pdf';
            Storage::disk('local')->put($xml, '<cfdi>prueba</cfdi>');
            Storage::disk('local')->put($pdf, '%PDF-prueba');
            $this->archivos = [...$this->archivos, $xml, $pdf];
        }
        DB::table('client_invoice_cfdi')->insert([
            'client_invoice_id' => $facturaId,
            'uuid_fiscal'       => 'UUID-' . uniqid(),
            'xml_path'          => $xml,
            'pdf_path'          => $pdf,
            'timbrado_at'       => now(),
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);
    }

    private function invoiceNueva(int $clientId): int
    {
        return DB::table('invoices')->insertGetId([
            'client_id'  => $clientId,
            'number'     => 'T3884-' . uniqid(),
            'period'     => '2026-12',
            'subtotal'   => 100,
            'tax'        => 0,
            'total'      => 100,
            'pending_balance' => 100,
            'status'     => Invoice::STATUS_ISSUED,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_factura_propia_con_archivo_descarga_xml_y_pdf(): void
    {
        $cliente = $this->crearClientePortal();
        $f = $this->crearFactura($cliente->client_id);
        $this->cfdi($f, true);

        $xml = $this->actingAs($cliente, 'cliente')->get("/portal/facturas/{$f}/cfdi/xml")->assertOk();
        $this->assertSame('<cfdi>prueba</cfdi>', $xml->streamedContent());
        $pdf = $this->get("/portal/facturas/{$f}/cfdi/pdf")->assertOk();
        $this->assertSame('%PDF-prueba', $pdf->streamedContent());
    }

    public function test_factura_ajena_da_404(): void
    {
        $a = $this->crearClientePortal();
        $b = $this->crearClientePortal();
        $fAjena = $this->crearFactura($b->client_id);
        $this->cfdi($fAjena, true);

        $this->actingAs($a, 'cliente');
        $this->get("/portal/facturas/{$fAjena}/cfdi/xml")->assertNotFound();
        $this->get("/portal/facturas/{$fAjena}/cfdi/pdf")->assertNotFound();
        $this->get('/portal/documentos/' . $this->invoiceNueva($b->client_id))->assertNotFound();
    }

    public function test_factura_sin_archivo_o_sin_cfdi_responde_404_y_no_500(): void
    {
        $cliente = $this->crearClientePortal();
        $sinCfdi = $this->crearFactura($cliente->client_id);
        $sinArchivo = $this->crearFactura($cliente->client_id);
        $this->cfdi($sinArchivo, false);

        $this->actingAs($cliente, 'cliente');
        foreach ([$sinCfdi, $sinArchivo] as $f) {
            $this->get("/portal/facturas/{$f}/cfdi/xml")->assertNotFound();
            $this->get("/portal/facturas/{$f}/cfdi/pdf")->assertNotFound();
        }
    }

    public function test_documento_propio_entrega_pdf_y_si_no_se_puede_generar_responde_503(): void
    {
        $cliente = $this->crearClientePortal();
        $id = $this->invoiceNueva($cliente->client_id);

        $mock = $this->createMock(PrefacturaPdfService::class);
        $mock->method('generar')->willReturnOnConsecutiveCalls(
            ['status' => 'ok', 'pdf' => '%PDF-doc', 'filename' => 'doc.pdf'],
            ['status' => 'error', 'keys' => ['x']],
        );
        $this->app->instance(PrefacturaPdfService::class, $mock);

        $this->actingAs($cliente, 'cliente');
        $this->get("/portal/documentos/{$id}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/portal/documentos/{$id}")->assertStatus(503);
    }

    public function test_documentos_ver_limita_a_20_por_minuto(): void
    {
        $cliente = $this->crearClientePortal();
        $this->actingAs($cliente, 'cliente');
        $id = 999999999; // inexistente: 404 cuenta igual contra el límite

        for ($i = 0; $i < 20; $i++) {
            $this->get("/portal/documentos/{$id}")->assertNotFound();
        }
        $this->get("/portal/documentos/{$id}")->assertStatus(429);
    }
}
