<?php

namespace Tests\Feature\WhatsAppAgent;

use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppFunction;
use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppInstance;
use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppInstanceFunction;
use App\Modules\Addons\WhatsAppAgent\Services\WhatsAppLineResolver;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * #4111: WhatsAppLineResolver::lineForFunction. Datos inventados; sin proveedores externos.
 */
class LineResolverWhatsAppAgentTest extends TestCase
{
    private function linea(bool $activa = true): WhatsAppInstance
    {
        return WhatsAppInstance::forceCreate([
            'name' => 'Linea ' . Str::random(4), 'slug' => 'lin-' . Str::lower(Str::random(8)),
            'instance_id' => 'x', 'api_url' => 'http://localhost', 'api_key' => 'x', 'webhook_secret' => 'x',
            'active' => $activa,
        ]);
    }

    private function funcion(bool $activa = true): WhatsAppFunction
    {
        $s = 'fn-' . Str::lower(Str::random(8));

        return WhatsAppFunction::forceCreate([
            'name' => "Funcion $s", 'slug' => $s, 'exclusive' => false, 'active' => $activa, 'position' => 99,
        ]);
    }

    private function asignar(WhatsAppFunction $f, WhatsAppInstance $i): void
    {
        WhatsAppInstanceFunction::forceCreate(['instance_id' => $i->id, 'function_id' => $f->id]);
    }

    public function test_funcion_inexistente_devuelve_null(): void
    {
        $this->assertNull((new WhatsAppLineResolver())->lineForFunction('no-existe-' . Str::random(6)));
    }

    public function test_funcion_inactiva_devuelve_null(): void
    {
        $f = $this->funcion(false);
        $this->asignar($f, $this->linea());

        $this->assertNull((new WhatsAppLineResolver())->lineForFunction($f->slug));
    }

    public function test_funcion_sin_instancias_devuelve_null(): void
    {
        $f = $this->funcion();

        $this->assertNull((new WhatsAppLineResolver())->lineForFunction($f->slug));
    }

    public function test_ignora_lineas_inactivas(): void
    {
        $f = $this->funcion();
        $this->asignar($f, $this->linea(false));

        $this->assertNull((new WhatsAppLineResolver())->lineForFunction($f->slug));
    }

    public function test_con_varias_activas_devuelve_la_de_menor_id(): void
    {
        $f = $this->funcion();
        $inactiva = $this->linea(false);
        $a = $this->linea();
        $b = $this->linea();
        $this->asignar($f, $b);
        $this->asignar($f, $inactiva);
        $this->asignar($f, $a);

        $r = (new WhatsAppLineResolver())->lineForFunction($f->slug);

        $this->assertNotNull($r);
        $this->assertSame($a->id, $r->id);
    }

    public function test_lines_funcion_inexistente_devuelve_coleccion_vacia(): void
    {
        $r = (new WhatsAppLineResolver())->linesForFunction('no-existe-' . Str::random(6));

        $this->assertCount(0, $r);
    }

    public function test_lines_funcion_inactiva_devuelve_coleccion_vacia(): void
    {
        $f = $this->funcion(false);
        $this->asignar($f, $this->linea());

        $this->assertCount(0, (new WhatsAppLineResolver())->linesForFunction($f->slug));
    }

    public function test_lines_devuelve_solo_lineas_activas(): void
    {
        $f = $this->funcion();
        $a = $this->linea();
        $b = $this->linea();
        $inactiva = $this->linea(false);
        $this->asignar($f, $a);
        $this->asignar($f, $b);
        $this->asignar($f, $inactiva);

        $r = (new WhatsAppLineResolver())->linesForFunction($f->slug);

        $this->assertEqualsCanonicalizing([$a->id, $b->id], $r->pluck('id')->all());
    }

    public function test_lines_linea_exclusiva_de_una_funcion_no_aparece_en_otra(): void
    {
        $a = $this->funcion();
        $b = $this->funcion();
        $a->forceFill(['exclusive' => true])->save();
        $exclusiva = $this->linea();
        $this->asignar($a, $exclusiva);

        $resolver = new WhatsAppLineResolver();

        $this->assertSame([$exclusiva->id], $resolver->linesForFunction($a->slug)->pluck('id')->all());
        $this->assertCount(0, $resolver->linesForFunction($b->slug));
        $this->assertNull($resolver->lineForFunction($b->slug));
    }
}
