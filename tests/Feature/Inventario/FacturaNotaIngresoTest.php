<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryItemType;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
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
 * #2605 — «Factura o nota» de Registrar ingreso: folio + un archivo (PDF, JPG o PNG, 10 MB) en el disco privado,
 * con tipo real (finfo), descarga con permiso de ver artículos y cambiar/quitar con bitácora.
 * Mismo patrón que FichaArticuloTest (megaisp_test con transacción; la clave se fija con config()).
 */
class FacturaNotaIngresoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        config(['inventario.ficha_articulo_completa' => true, 'inventario.candado_por_nivel' => false]);
        Storage::fake(FotosPrivadasService::DISCO);
    }

    private function usuario(array $permisos = []): User
    {
        $u = new User();
        $l = 'fn_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        foreach ($permisos as $p) {
            $u->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }

        return $u;
    }

    private function editor(): User
    {
        return $this->usuario(['inventory_item_view_inventory_item', 'inventory_item_edit_inventory_item']);
    }

    private function preparar(): array
    {
        $this->actingAs($this->editor());
        $alm = InventoryStore::create(['name' => 'Alm factura ' . Str::random(4), 'description' => 'x']);
        $t = InventoryItemType::create(['name' => 'Tipo factura ' . Str::random(5), 'type' => 'material', 'description' => 'x']);
        $i = InventoryItem::create(['name' => 'Cable prueba', 'inventory_item_type_id' => $t->id, 'middle_limit' => 1, 'high_limit' => 10, 'unidad' => 'pieza']);
        InventoryItemStock::create(['inventory_item_id' => $i->id, 'modelable_type' => InventoryStore::class, 'modelable_id' => $alm->id, 'current_stock' => 0]);

        return [$i, $alm];
    }

    private function registrar(InventoryItem $i, InventoryStore $alm, ?UploadedFile $archivo, string $nota = '')
    {
        $datos = [
            'inventory_store_id' => $alm->id, 'fecha' => '2026-12-07', 'nota' => $nota,
            'renglones' => json_encode([['inventory_item_id' => $i->id, 'quantity' => 3]]),
        ];
        if ($archivo) {
            $datos['archivo'] = $archivo;
        }

        return $this->post('/inventory/articulo/ingreso', $datos, ['Accept' => 'application/json']);
    }

    private function ultimo(InventoryItem $i): InventoryMovement
    {
        return InventoryMovement::where('inventory_item_id', $i->id)->latest('id')->firstOrFail();
    }

    public function test_pdf_se_guarda_privado_y_se_abre_desde_el_ingreso(): void
    {
        [$i, $alm] = $this->preparar();
        $this->registrar($i, $alm, UploadedFile::fake()->createWithContent('nota-proveedor.pdf', self::PDF), 'F-100')->assertOk();

        $m = $this->ultimo($i);
        $this->assertSame('application/pdf', $m->adjunto_mime);
        $this->assertSame('nota-proveedor.pdf', $m->adjunto_nombre);
        $this->assertStringStartsWith('inventario/ingresos/', $m->adjunto_path);
        Storage::disk(FotosPrivadasService::DISCO)->assertExists($m->adjunto_path);
        $this->assertStringContainsString('F-100', $m->description);

        $fila = $this->getJson("/inventory/articulo/{$i->id}/ingresos")->assertOk()->json('data.0');
        $this->assertSame('nota-proveedor.pdf', $fila['adjunto']['nombre']);
        $this->assertArrayNotHasKey('path', $fila['adjunto']);

        $r = $this->get("/inventory/articulo/ingreso/{$m->id}/adjunto")->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', $r->headers->get('Content-Disposition'));
        $this->assertSame(1, DB::table('activity_log')->where('log_name', 'inventario')->where('subject_id', $m->id)
            ->where('subject_type', InventoryMovement::class)->where('description', 'Adjuntó la factura o nota del ingreso')->count());
    }

    public function test_foto_se_reduce_a_1600_px(): void
    {
        [$i, $alm] = $this->preparar();
        $this->registrar($i, $alm, UploadedFile::fake()->image('foto-nota.png', 2400, 1200))->assertOk();

        $m = $this->ultimo($i);
        $this->assertSame('image/jpeg', $m->adjunto_mime);
        $this->assertStringEndsWith('.jpg', $m->adjunto_path);
        $info = getimagesizefromstring(Storage::disk(FotosPrivadasService::DISCO)->get($m->adjunto_path));
        $this->assertSame(1600, $info[0]);
        $this->assertSame(800, $info[1]);
    }

    public function test_tipo_falso_y_mas_de_10_mb_se_rechazan_sin_registrar(): void
    {
        [$i, $alm] = $this->preparar();
        // Extensión .pdf pero contenido de texto: el tipo real (finfo) manda.
        $this->registrar($i, $alm, UploadedFile::fake()->createWithContent('falso.pdf', 'esto no es un pdf'))
            ->assertStatus(422)->assertJsonValidationErrors(['archivo']);
        $this->registrar($i, $alm, UploadedFile::fake()->create('grande.pdf', 10241, 'application/pdf'))
            ->assertStatus(422)->assertJsonValidationErrors(['archivo']);
        $this->assertSame(0, InventoryMovement::where('inventory_item_id', $i->id)->count());
        $this->assertSame([], Storage::disk(FotosPrivadasService::DISCO)->allFiles());
    }

    public function test_sin_archivo_sigue_funcionando(): void
    {
        [$i, $alm] = $this->preparar();
        $this->registrar($i, $alm, null, 'Solo folio')->assertOk();
        $this->assertNull($this->ultimo($i)->adjunto_path);
        $this->assertNull($this->getJson("/inventory/articulo/{$i->id}/ingresos")->json('data.0.adjunto'));
    }

    public function test_cambiar_y_quitar_dejan_bitacora_y_conservan_el_archivo(): void
    {
        [$i, $alm] = $this->preparar();
        $this->registrar($i, $alm, UploadedFile::fake()->createWithContent('uno.pdf', self::PDF))->assertOk();
        $m = $this->ultimo($i);
        $primero = $m->adjunto_path;

        $this->post("/inventory/articulo/ingreso/{$m->id}/adjunto/cambiar", ['archivo' => UploadedFile::fake()->createWithContent('dos.pdf', self::PDF)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('adjunto.nombre', 'dos.pdf');
        $this->assertNotSame($primero, $m->fresh()->adjunto_path);

        $this->postJson("/inventory/articulo/ingreso/{$m->id}/adjunto/quitar")->assertOk();
        $this->assertNull($m->fresh()->adjunto_path);
        // Quitar solo desvincula: los archivos se conservan en disco.
        Storage::disk(FotosPrivadasService::DISCO)->assertExists($primero);
        $this->assertSame(1, DB::table('activity_log')->where('log_name', 'inventario')->where('subject_id', $m->id)
            ->where('description', 'Quitó la factura o nota del ingreso')->count());
        $this->getJson("/inventory/articulo/ingreso/{$m->id}/adjunto")->assertNotFound();
    }

    public function test_descarga_sin_permiso_da_403(): void
    {
        [$i, $alm] = $this->preparar();
        $this->registrar($i, $alm, UploadedFile::fake()->createWithContent('nota.pdf', self::PDF))->assertOk();
        $m = $this->ultimo($i);

        $this->actingAs($this->usuario());
        $this->getJson("/inventory/articulo/ingreso/{$m->id}/adjunto")->assertForbidden();
        // Solo ver: abre, pero no cambia ni quita.
        $this->actingAs($this->usuario(['inventory_item_view_inventory_item']));
        $this->get("/inventory/articulo/ingreso/{$m->id}/adjunto")->assertOk();
        $this->postJson("/inventory/articulo/ingreso/{$m->id}/adjunto/quitar")->assertForbidden();
        $this->assertNotNull($m->fresh()->adjunto_path);
    }
}
