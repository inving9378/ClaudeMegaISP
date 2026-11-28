<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Controllers\DevicesController;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

/**
 * #1673 — lo que el servidor guarda en data de un panel (ODF): el origen se normaliza (izq|der) y en modo
 * buffer de 12 siempre es «izq». Sin base de datos: llama a la normalización del controlador.
 */
class MapaRedPanelOrigenGuardadoTest extends TestCase
{
    private function guardado(array $data): array
    {
        $m = new \ReflectionMethod(DevicesController::class, 'datosNormalizados');
        $m->setAccessible(true);
        $c = (new \ReflectionClass(DevicesController::class))->newInstanceWithoutConstructor();

        return $m->invoke($c, Request::create('/x', 'POST', ['type' => 'organizer', 'data' => $data]))['data'];
    }

    public function test_panel_guarda_origen_derecha_normalizado(): void
    {
        $this->assertSame('der', $this->guardado(['cuadricula' => true, 'columns' => 8, 'rows' => 2, 'origen_panel' => 'der'])['origen_panel']);
        $this->assertSame('izq', $this->guardado(['cuadricula' => true, 'origen_panel' => '<script>'])['origen_panel']);
        $this->assertSame('izq', $this->guardado(['cuadricula' => true, 'columns' => 12, 'buffer12' => true, 'origen_panel' => 'der'])['origen_panel']);
    }

    public function test_sin_origen_no_inventa_el_campo(): void
    {
        $this->assertArrayNotHasKey('origen_panel', $this->guardado(['cuadricula' => true]));
    }
}
