<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePortConnection;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LatiguilloDatosTest extends TestCase
{
    public function test_columnas_del_latiguillo_existen_y_el_modelo_las_acepta(): void
    {
        foreach (['largo_calculado_m', 'holgura_m', 'largo_manual_m', 'conector_a', 'conector_b', 'etiqueta', 'nota', 'estado', 'instalado_por', 'instalado_at'] as $c) {
            $this->assertTrue(Schema::hasColumn('mapared_devices_ports_connections', $c), $c);
            $this->assertContains($c, (new MapaRedDevicePortConnection)->getFillable());
        }
    }
}
