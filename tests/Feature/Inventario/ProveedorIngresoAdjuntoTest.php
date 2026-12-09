<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemType;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Fotos\FotosPrivadasService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\CreatesApplication;

/**
 * #2619 — «Registrar ingreso» de la ficha de PROVEEDOR con «Factura o nota» (folio + archivo), reusando el guardado de
 * #2605 (tipo real, 10 MB, disco privado, 1600 px, bitácora). Datos genéricos; las claves se fijan con config().
 */
class ProveedorIngresoAdjuntoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        // Claves fijadas: el .env del 80 lo leen las pruebas.
        config(['inventario.proveedor_ficha_habilitado' => true, 'inventario.candado_por_nivel' => false]);
        Storage::fake(FotosPrivadasService::DISCO);
    }

    private function preparar(): array
    {
        $u = new User();
        $l = 'pia_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        foreach (['inventory_supplier_view_supplier', 'inventory_supplier_invoice_edit_supplier_invoice', 'inventory_store_view_all'] as $p) {
            $u->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $this->actingAs($u);
        $pid = DB::table('suppliers')->insertGetId(['name' => 'Proveedor genérico', 'status' => 'active', 'created_by' => $u->id,
            'created_at' => now(), 'updated_at' => now()]);
        $t = InventoryItemType::firstOrCreate(['name' => 'Tipo proveedor prueba'], ['type' => 'material', 'description' => 'x']);
        $i = InventoryItem::create(['name' => 'Cable adjunto prueba', 'inventory_item_type_id' => $t->id, 'unidad' => 'pieza']);
        $a = InventoryStore::create(['name' => 'Almacén adjunto ' . Str::random(4), 'description' => 'x']);

        return [Supplier::find($pid), $i, $a];
    }

    /** Igual que la pantalla: con archivo va multipart y los renglones como JSON; sin archivo, JSON. */
    private function registrar(Supplier $p, InventoryItem $i, InventoryStore $a, ?UploadedFile $archivo, string $nota = '')
    {
        $datos = ['almacen_id' => $a->id, 'proveedor_id' => $p->id, 'fecha' => '2026-12-07', 'nota' => $nota];
        $renglones = [['articulo_id' => $i->id, 'cantidad' => 2]];
        if (! $archivo) {
            return $this->postJson('/inventory/proveedores/ingreso', $datos + ['renglones' => $renglones]);
        }

        return $this->post('/inventory/proveedores/ingreso', $datos + ['renglones' => json_encode($renglones), 'archivo' => $archivo],
            ['Accept' => 'application/json']);
    }

    private function ultimo(InventoryItem $i): ?InventoryMovement
    {
        return InventoryMovement::where('inventory_item_id', $i->id)->latest('id')->first();
    }

    public function test_pdf_se_guarda_privado_con_bitacora(): void
    {
        [$p, $i, $a] = $this->preparar();
        $this->registrar($p, $i, $a, UploadedFile::fake()->createWithContent('nota-proveedor.pdf', self::PDF), 'F-200')->assertOk();

        $m = $this->ultimo($i);
        $this->assertSame('application/pdf', $m->adjunto_mime);
        $this->assertSame('nota-proveedor.pdf', $m->adjunto_nombre);
        $this->assertStringStartsWith('inventario/ingresos/', $m->adjunto_path);
        Storage::disk(FotosPrivadasService::DISCO)->assertExists($m->adjunto_path);
        $this->assertStringContainsString('F-200', $m->description);
        $this->assertSame(1, DB::table('activity_log')->where('log_name', 'inventario')->where('subject_id', $m->id)
            ->where('subject_type', InventoryMovement::class)->where('description', 'Adjuntó la factura o nota del ingreso')->count());
    }

    public function test_foto_se_reduce_a_1600_px(): void
    {
        [$p, $i, $a] = $this->preparar();
        $this->registrar($p, $i, $a, UploadedFile::fake()->image('foto-nota.png', 2400, 1200))->assertOk();

        $m = $this->ultimo($i);
        $this->assertSame('image/jpeg', $m->adjunto_mime);
        $info = getimagesizefromstring(Storage::disk(FotosPrivadasService::DISCO)->get($m->adjunto_path));
        $this->assertSame(1600, $info[0]);
        $this->assertSame(800, $info[1]);
    }

    public function test_sin_archivo_sigue_funcionando(): void
    {
        [$p, $i, $a] = $this->preparar();
        $this->registrar($p, $i, $a, null, 'Solo folio')->assertOk();
        $this->assertNull($this->ultimo($i)->adjunto_path);
    }

    public function test_tipo_falso_se_rechaza_sin_registrar(): void
    {
        [$p, $i, $a] = $this->preparar();
        // Extensión .pdf pero contenido de texto: el tipo real (finfo) manda.
        $this->registrar($p, $i, $a, UploadedFile::fake()->createWithContent('falso.pdf', 'esto no es un pdf'))
            ->assertStatus(422)->assertJsonValidationErrors(['archivo']);
        $this->assertNull($this->ultimo($i));
        $this->assertSame([], Storage::disk(FotosPrivadasService::DISCO)->allFiles());
    }
}
