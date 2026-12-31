<?php

namespace Tests\Feature\WhatsAppAgent;

use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppFunction;
use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppInstance;
use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppInstanceFunction;
use App\Modules\Addons\WhatsAppAgent\Services\WhatsAppFunctionService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * #4097: catálogo de funciones por línea (asignar, quitar, exclusiva, reasignar).
 * Datos inventados creados por la propia prueba; sin llamadas externas.
 */
class FuncionesLineaWhatsAppAgentTest extends TestCase
{
    private WhatsAppFunctionService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->svc = new WhatsAppFunctionService();
    }

    private function linea(string $n): WhatsAppInstance
    {
        return WhatsAppInstance::forceCreate([
            'name' => "Linea $n", 'slug' => 'lin-' . Str::lower(Str::random(8)),
            'instance_id' => 'x', 'api_url' => 'http://localhost', 'api_key' => 'x', 'webhook_secret' => 'x',
        ]);
    }

    private function funcion(bool $exclusiva): WhatsAppFunction
    {
        $s = 'fn-' . Str::lower(Str::random(8));

        return WhatsAppFunction::forceCreate([
            'name' => "Funcion $s", 'slug' => $s, 'exclusive' => $exclusiva, 'active' => true, 'position' => 99,
        ]);
    }

    private function lineasDe(WhatsAppFunction $f): array
    {
        return WhatsAppInstanceFunction::where('function_id', $f->id)->orderBy('instance_id')->pluck('instance_id')->all();
    }

    public function test_asignar_y_es_idempotente(): void
    {
        [$a, $f] = [$this->linea('A'), $this->funcion(false)];

        $r = $this->svc->assign($a, $f, null);
        $this->assertFalse($r['moved']);
        $this->assertFalse($r['already']);

        $r2 = $this->svc->assign($a, $f, null);
        $this->assertTrue($r2['already']);
        $this->assertSame([$a->id], $this->lineasDe($f));
    }

    public function test_funcion_no_exclusiva_puede_estar_en_dos_lineas(): void
    {
        [$a, $b, $f] = [$this->linea('A'), $this->linea('B'), $this->funcion(false)];

        $this->svc->assign($a, $f);
        $r = $this->svc->assign($b, $f);

        $this->assertFalse($r['moved']);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $this->lineasDe($f));
    }

    public function test_funcion_exclusiva_se_mueve_y_no_queda_en_dos_lineas(): void
    {
        [$a, $b, $f] = [$this->linea('A'), $this->linea('B'), $this->funcion(true)];

        $this->svc->assign($a, $f);
        $r = $this->svc->assign($b, $f);

        $this->assertTrue($r['moved']);
        $this->assertSame($a->id, $r['from']);
        $this->assertSame([$b->id], $this->lineasDe($f));
        $this->assertFalse(WhatsAppFunctionService::$reassigning);
    }

    public function test_quitar_puede_dejar_la_funcion_sin_linea(): void
    {
        [$a, $f] = [$this->linea('A'), $this->funcion(true)];

        $this->svc->assign($a, $f);
        $this->svc->unassign($a, $f);

        $this->assertSame([], $this->lineasDe($f));
        // quitar de nuevo no falla
        $this->svc->unassign($a, $f);
        $this->assertSame([], $this->lineasDe($f));
    }

    public function test_reasignar_mueve_de_origen_a_destino(): void
    {
        [$a, $b, $f] = [$this->linea('A'), $this->linea('B'), $this->funcion(true)];

        $this->svc->assign($a, $f);
        $this->svc->reassign($f, $a, $b, null);

        $this->assertSame([$b->id], $this->lineasDe($f));
        $this->assertFalse(WhatsAppFunctionService::$reassigning);
    }

    public function test_reasignar_no_toca_otras_funciones_de_la_linea(): void
    {
        [$a, $b] = [$this->linea('A'), $this->linea('B')];
        [$f1, $f2] = [$this->funcion(true), $this->funcion(true)];

        $this->svc->assign($a, $f1);
        $this->svc->assign($a, $f2);
        $this->svc->reassign($f1, $a, $b);

        $this->assertSame([$b->id], $this->lineasDe($f1));
        $this->assertSame([$a->id], $this->lineasDe($f2));
    }

    public function test_reasignar_a_linea_que_ya_la_tiene_no_duplica(): void
    {
        [$a, $b, $f] = [$this->linea('A'), $this->linea('B'), $this->funcion(false)];

        $this->svc->assign($a, $f);
        $this->svc->assign($b, $f);
        $this->svc->reassign($f, $a, $b);

        $this->assertSame([$b->id], $this->lineasDe($f));
    }

    public function test_pivote_rechaza_duplicado_misma_linea_y_funcion(): void
    {
        [$a, $f] = [$this->linea('A'), $this->funcion(false)];
        $this->svc->assign($a, $f);

        $this->expectException(QueryException::class);
        WhatsAppInstanceFunction::create(['instance_id' => $a->id, 'function_id' => $f->id]);
    }

    public function test_relaciones_del_pivote(): void
    {
        [$a, $f] = [$this->linea('A'), $this->funcion(false)];
        $this->svc->assign($a, $f, null);

        $fila = WhatsAppInstanceFunction::where('function_id', $f->id)->first();
        $this->assertSame($a->id, $fila->instance->id);
        $this->assertSame($f->id, $fila->function->id);
        $this->assertSame([$a->id], $f->instances()->pluck('whatsapp_instances.id')->all());
    }
}
