<?php

namespace Tests\Feature\CrmEmpresarial;

use App\Modules\Addons\CrmEmpresarial\Services\PlantillaMarkdownService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Storage;
use Tests\CreatesApplication;

class PlantillaMarkdownServiceTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    public function test_renderiza_marca_desconocidas_y_no_ejecuta_nada(): void
    {
        $s = new PlantillaMarkdownService();
        $r = $s->renderizar("# T\n\n{{cliente.razon_social}} {{x.inventada}} {{ system(\"ls\") }} <script>alert(1)</script>", $s->contextoDemo('F-1'));
        $this->assertStringContainsString('EMPRESA DEMO', $r['html']);
        $this->assertStringContainsString('[falta: x.inventada]', $r['html']);
        $this->assertStringNotContainsString('<script>', $r['html']);
        $this->assertSame(['x.inventada'], $r['faltantes']);
    }

    public function test_importa_como_borrador_y_la_emision_es_copia_inmutable(): void
    {
        Storage::fake('local');
        $s = new PlantillaMarkdownService();
        $v = $s->importar('Plantilla de prueba ' . uniqid(), 'propuesta', "# Hola\n\nCliente: {{cliente.razon_social}}\n\nMensual: {{servicio.precio_mensual}}");
        $this->assertSame('borrador', $v->estado);
        $this->assertSame(['cliente.razon_social', 'servicio.precio_mensual'], $v->variables_requeridas);

        $e = $s->emitirDemo($v);
        $this->assertStringStartsWith('PROP-DEMO-', $e->folio);
        $this->assertTrue($e->datos_snapshot['demo']);
        $this->assertTrue($e->datos_snapshot['borrador']);
        $this->assertSame(1, $e->datos_snapshot['plantilla']['version']);
        $this->assertSame(2500, $e->datos_snapshot['precios']['precio_mensual']);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($e->pdf_path));

        // La plantilla cambia (versión 2): lo emitido no se altera.
        $v2 = $s->importar($v->template_id ? \DB::table('document_templates')->where('id', $v->template_id)->value('name') : 'x', 'propuesta', 'Otro texto {{cliente.rfc}}');
        $this->assertSame(2, $v2->version);
        $this->assertStringContainsString('EMPRESA DEMO', $e->fresh()->datos_snapshot['html']);
        $this->assertStringContainsString('Cliente:', $e->fresh()->datos_snapshot['markdown']);
    }
}
