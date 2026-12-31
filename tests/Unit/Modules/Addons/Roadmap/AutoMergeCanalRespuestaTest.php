<?php

namespace Tests\Unit\Modules\Addons\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use PHPUnit\Framework\TestCase; // TestCase PURO: sin Laravel ni BD.

/**
 * #4299 — el auto-merge ignora el bloque «Canal de respuesta» al revisar la frontera dura.
 */
class AutoMergeCanalRespuestaTest extends TestCase
{
    private const BLOQUE = "## Canal de respuesta (obligatorio)\n\nSolo si aparece algo fuera de alcance (dinero, llaves, permisos, producción u otro módulo).";

    public function test_la_mencion_solo_en_el_bloque_desaparece(): void
    {
        $r = RoadmapItem::sinBloqueCanalDeRespuesta("Cambiar el color del botón.\n\n" . self::BLOQUE);
        $this->assertStringNotContainsString('producción', $r);
        $this->assertStringNotContainsString('dinero', $r);
        $this->assertStringContainsString('Cambiar el color del botón.', $r);
    }

    public function test_produccion_fuera_del_bloque_se_conserva(): void
    {
        $r = RoadmapItem::sinBloqueCanalDeRespuesta("Tocar producción ahora.\n\n" . self::BLOQUE);
        $this->assertStringContainsString('producción', $r);
    }

    public function test_el_texto_tras_el_bloque_se_conserva_y_sin_bloque_queda_igual(): void
    {
        $r = RoadmapItem::sinBloqueCanalDeRespuesta("A\n\n## Canal de respuesta\nproducción\n\n## Otro\nborrar datos");
        $this->assertStringNotContainsString('producción', $r);
        $this->assertStringContainsString('borrar datos', $r);

        $plano = "Texto sin bloque con producción.";
        $this->assertSame($plano, RoadmapItem::sinBloqueCanalDeRespuesta($plano));
    }
}
