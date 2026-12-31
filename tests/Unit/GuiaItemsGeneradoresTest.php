<?php

namespace Tests\Unit;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Support\GuiaItems;
use PHPUnit\Framework\TestCase;

class GuiaItemsGeneradoresTest extends TestCase
{
    public function test_bloque_comun_es_idempotente(): void
    {
        $una = GuiaItems::conBloque('Cuerpo de ejemplo');
        $this->assertStringContainsString('guia-items-autoejecutables.md', $una);
        $this->assertSame($una, GuiaItems::conBloque($una));
    }

    public function test_canal_de_respuesta_referencia_la_guia(): void
    {
        $this->assertStringContainsString('guia-items-autoejecutables.md', RoadmapItem::CANAL_RESPUESTA);
    }

    public function test_prompt_del_auditor_lleva_el_bloque(): void
    {
        $m = new \ReflectionMethod(\App\Modules\Addons\Roadmap\Services\AuditorService::class, 'promptEjecutable');
        $svc = (new \ReflectionClass(\App\Modules\Addons\Roadmap\Services\AuditorService::class))->newInstanceWithoutConstructor();
        $m->setAccessible(true);
        $txt = $m->invoke($svc, ['modulo' => 'Ejemplo', 'detalle' => 'Detalle de ejemplo']);
        $this->assertStringContainsString(GuiaItems::BLOQUE, $txt);
    }
}
