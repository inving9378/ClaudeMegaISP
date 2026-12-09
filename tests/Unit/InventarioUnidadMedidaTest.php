<?php

namespace Tests\Unit;

use App\Models\InventoryItem;
use PHPUnit\Framework\TestCase;

/** #2447 — formato de cantidad con unidad (artículos inventados). */
class InventarioUnidadMedidaTest extends TestCase
{
    public function test_pieza_y_metro(): void
    {
        $this->assertSame('12 pzas', InventoryItem::formatearCantidad(12, 'pieza'));
        $this->assertSame('150 m', InventoryItem::formatearCantidad(150, 'metro'));
        $this->assertSame('3 pzas', InventoryItem::formatearCantidad(3, null));
    }
}
