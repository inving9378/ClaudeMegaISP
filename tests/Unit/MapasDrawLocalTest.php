<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #4271: localLang() debe declarar draw.handlers.simpleshape (lo lee leaflet-draw al armar la barra). */
class MapasDrawLocalTest extends TestCase
{
    public function test_local_lang_declara_simpleshape_con_tooltip_end()
    {
        $vue = file_get_contents(__DIR__ . '/../../resources/js/components/module/maps/LeafletMap.vue');
        $this->assertSame(1, preg_match('/const localLang = .*?simpleshape:\s*\{\s*tooltip:\s*\{\s*end:\s*"[^"]+"/s', $vue));
    }
}
