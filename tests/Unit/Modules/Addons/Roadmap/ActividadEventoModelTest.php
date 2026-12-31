<?php

namespace Tests\Unit\Modules\Addons\Roadmap;

use App\Modules\Addons\Roadmap\Models\ActividadEvento;
use PHPUnit\Framework\TestCase; // TestCase PURO: no bootea Laravel ni toca BD (la tabla la crea F1a-1).

class ActividadEventoModelTest extends TestCase
{
    public function test_fillable_cubre_todas_las_columnas_de_negocio(): void
    {
        $e = new ActividadEvento();
        $this->assertSame('actividad_eventos', $e->getTable());
        foreach (['actor_tipo', 'actor_id', 'accion', 'roadmap_item_id', 'duracion_seg', 'ocurrido_at', 'meta'] as $c) {
            $this->assertContains($c, $e->getFillable());
        }
    }

    public function test_casts_meta_array_y_ocurrido_at_datetime(): void
    {
        $c = (new ActividadEvento())->getCasts();
        $this->assertSame('array', $c['meta']);
        $this->assertSame('datetime', $c['ocurrido_at']);
    }
}
