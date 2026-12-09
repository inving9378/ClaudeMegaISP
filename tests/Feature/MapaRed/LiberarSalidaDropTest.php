<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\PuertoClienteService;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

/** #2429 (drop A2): al liberar una salida se puede dejar el cable (estado 'dejado') en vez de retirarlo. */
class LiberarSalidaDropTest extends TestCase
{
    private function liberar(array $salidas, bool $retirar): int
    {
        $m = new ReflectionMethod(PuertoClienteService::class, 'liberarSalidasDeCaja');
        $m->setAccessible(true);

        return $m->invoke(app(PuertoClienteService::class), collect($salidas), $retirar);
    }

    public function test_dejar_el_cable_marca_el_drop_como_dejado_y_conserva_longitud(): void
    {
        DB::beginTransaction();
        try {
            $id = DB::table('mapared_drops')->insertGetId(['salida_id' => 987001, 'estado' => 'activo', 'longitud_m' => 42.5, 'created_at' => now(), 'updated_at' => now()]);
            $salida = (object) ['id' => 987001, 'drop_id' => null];
            $this->assertSame(1, $this->liberar([$salida], false));
            $d = DB::table('mapared_drops')->find($id);
            $this->assertSame('dejado', $d->estado);
            $this->assertEquals(42.5, (float) $d->longitud_m);
        } finally {
            DB::rollBack();
        }
    }

    public function test_dejar_sin_fila_previa_crea_el_registro_dejado(): void
    {
        DB::beginTransaction();
        try {
            $this->liberar([(object) ['id' => 987002, 'drop_id' => null]], false);
            $this->assertSame('dejado', DB::table('mapared_drops')->where('salida_id', 987002)->value('estado'));
        } finally {
            DB::rollBack();
        }
    }
}
