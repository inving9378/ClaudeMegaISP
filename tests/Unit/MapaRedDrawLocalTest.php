<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class MapaRedDrawLocalTest extends TestCase
{
    public function test_local_lang_declara_simpleshape_con_tooltip_end(): void
    {
        $src = file_get_contents(__DIR__ . '/../../resources/js/components/module/mapared/LeafletMapRed.vue');
        $this->assertNotFalse($src);
        $this->assertMatchesRegularExpression(
            '/simpleshape:\s*\{\s*tooltip:\s*\{\s*end:\s*"[^"]+"/s',
            $src,
            'localLang() debe declarar draw.handlers.simpleshape.tooltip.end'
        );
    }
}
