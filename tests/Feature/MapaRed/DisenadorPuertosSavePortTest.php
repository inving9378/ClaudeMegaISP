<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Controllers\DevicesController;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** #4347 — validación de DevicesController::savePort (fila, columna, etiqueta, tipo_puerto). Datos inventados, megaisp_test. */
class DisenadorPuertosSavePortTest extends TestCase
{
    private function puerto(): MapaRedDevicePort
    {
        return MapaRedDevicePort::create(['name' => 'P1 Equipo de prueba']);
    }

    private function guardar(MapaRedDevicePort $p, array $datos)
    {
        return app(DevicesController::class)->savePort(new Request($datos), $p->id);
    }

    public function test_valores_validos_se_guardan(): void
    {
        $p = $this->puerto();
        $r = $this->guardar($p, ['fila' => 2, 'columna' => 9, 'etiqueta' => 'MGMT', 'tipo_puerto' => 'cobre']);
        $this->assertSame(200, $r->getStatusCode());
        $p->refresh();
        $this->assertSame([2, 9, 'MGMT', 'cobre'], [(int) $p->fila, (int) $p->columna, $p->etiqueta, $p->tipo_puerto]);
    }

    public function test_limites_validos_y_nulos(): void
    {
        $p = $this->puerto();
        $this->guardar($p, ['fila' => 1, 'columna' => 1]);
        $this->guardar($p, ['fila' => 50, 'columna' => 100, 'etiqueta' => str_repeat('a', 60), 'tipo_puerto' => 'consola']);
        $this->guardar($p, ['fila' => null, 'columna' => null, 'etiqueta' => null, 'tipo_puerto' => null]);
        $p->refresh();
        $this->assertNull($p->fila);
        $this->assertNull($p->tipo_puerto);
    }

    /** @dataProvider invalidos */
    public function test_valores_invalidos_se_rechazan(string $campo, $valor): void
    {
        $p = $this->puerto();
        try {
            $this->guardar($p, [$campo => $valor]);
            $this->fail("Se aceptó $campo=" . json_encode($valor));
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($campo, $e->errors());
        }
    }

    public static function invalidos(): array
    {
        return [
            'fila 0' => ['fila', 0],
            'fila 51' => ['fila', 51],
            'fila texto' => ['fila', 'abc'],
            'columna 0' => ['columna', 0],
            'columna 101' => ['columna', 101],
            'columna decimal' => ['columna', 1.5],
            'etiqueta 61' => ['etiqueta', str_repeat('a', 61)],
            'etiqueta arreglo' => ['etiqueta', ['x']],
            'tipo desconocido' => ['tipo_puerto', 'usb'],
            'tipo mayúsculas' => ['tipo_puerto', 'SFP'],
        ];
    }
}
