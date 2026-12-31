<?php

namespace Tests\Feature\Clientes;

use App\Models\ClientInvoiceCfdi;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #3714: adjuntar CFDI ya timbrado a una factura (ClientInvoiceCfdiController).
 * Rutas reales: /facturacion/cfdi, /facturacion/cfdi/buscar, /facturacion/cfdi/{id}/adjuntar.
 * Facturas inventadas creadas aquí; sin timbrado ni llamadas externas.
 * Ejecutar: php artisan test tests/Feature/Clientes/CfdiFacturaClienteTest.php
 */
class CfdiFacturaClienteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->admin = User::create(['name' => 'Prueba 3714', 'login_user' => 'prueba_3714_' . uniqid()])->fresh();
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->admin->fresh());
    }

    private function factura(string $numero): int
    {
        $u = $this->admin->id;
        $cid = DB::table('clients')->insertGetId([
            'created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('client_main_information')->insert([
            'client_id' => $cid, 'name' => 'Cliente Inventado 3714',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('client_invoices')->insertGetId([
            'number' => $numero, 'total' => 100, 'client_id' => $cid, 'added_by' => $u,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function xml(): UploadedFile
    {
        $contenido = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4"><cfdi:Complemento>'
            . '<tfd:TimbreFiscalDigital xmlns:tfd="http://www.sat.gob.mx/TimbreFiscalDigital" UUID="AAAAAAAA-0000-0000-0000-000000003714"/>'
            . '</cfdi:Complemento></cfdi:Comprobante>';

        return UploadedFile::fake()->createWithContent('cfdi.xml', $contenido);
    }

    public function test_index_responde_200(): void
    {
        $this->get('/facturacion/cfdi')->assertOk();
    }

    public function test_buscar_devuelve_la_factura_y_no_otra(): void
    {
        $num = (string) random_int(900000000, 999999999);
        $id = $this->factura($num);
        $this->factura((string) random_int(800000000, 899999999));

        $r = $this->getJson('/facturacion/cfdi/buscar?numero=' . $num)->assertOk();

        $this->assertCount(1, $r->json('data'));
        $this->assertSame($id, $r->json('data.0.id'));
        $this->assertFalse($r->json('data.0.tiene_cfdi'));
    }

    public function test_buscar_sin_termino_devuelve_vacio(): void
    {
        $this->getJson('/facturacion/cfdi/buscar')->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_adjuntar_xml_y_pdf_lo_guarda(): void
    {
        $id = $this->factura((string) random_int(900000000, 999999999));

        $this->post("/facturacion/cfdi/{$id}/adjuntar", [
            'xml' => $this->xml(),
            'pdf' => UploadedFile::fake()->create('cfdi.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk();

        $cfdi = ClientInvoiceCfdi::where('client_invoice_id', $id)->firstOrFail();
        $this->assertSame('AAAAAAAA-0000-0000-0000-000000003714', $cfdi->uuid_fiscal);
        Storage::disk('local')->assertExists($cfdi->xml_path);
        Storage::disk('local')->assertExists($cfdi->pdf_path);
    }

    public function test_adjuntar_archivo_que_no_es_xml_da_422(): void
    {
        $id = $this->factura((string) random_int(900000000, 999999999));

        $this->post("/facturacion/cfdi/{$id}/adjuntar", [
            'xml' => UploadedFile::fake()->create('nota.txt', 1, 'text/plain'),
            'pdf' => UploadedFile::fake()->create('cfdi.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->assertSame(0, ClientInvoiceCfdi::where('client_invoice_id', $id)->count());
    }

    public function test_adjuntar_a_factura_inexistente_da_404(): void
    {
        $this->post('/facturacion/cfdi/999999999/adjuntar', [
            'xml' => $this->xml(),
            'pdf' => UploadedFile::fake()->create('cfdi.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(404);
    }
}
