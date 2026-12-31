<?php

namespace Tests\Feature\MapaRed;

use App\Models\ClientMainInformation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #3127 — `geodata` es la única columna de coordenadas (#4447: `geo_data` ya no se lee ni escribe). Datos sintéticos. */
class CoordenadasUnificadasTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
    }

    private function fila(int $clientId, array $datos): int
    {
        return DB::table('client_main_information')->insertGetId($datos + [
            'client_id' => $clientId, 'name' => 'Cliente sintético', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function punto(int $id): ?string
    {
        return DB::table('client_main_information')->where('id', $id)
            ->selectRaw(ClientMainInformation::sqlCoordenadas().' AS punto')->value('punto');
    }

    public function test_la_lectura_solo_usa_geodata(): void
    {
        $this->assertSame('19.1,-99.1', $this->punto($this->fila(930001, ['geodata' => '19.1,-99.1', 'geo_data' => '19.2,-99.2'])));
        $this->assertNull($this->punto($this->fila(930002, ['geodata' => ' ', 'geo_data' => '19.2,-99.2'])));
        $this->assertNull($this->punto($this->fila(930003, [])));
    }

    public function test_guardar_por_el_modelo_ya_no_toca_geo_data(): void
    {
        $id = $this->fila(930004, ['geodata' => '19.1,-99.1', 'geo_data' => '19.1,-99.1']);

        $ficha = ClientMainInformation::findOrFail($id);
        $ficha->geodata = '19.4,-99.4';
        $ficha->save();
        $this->assertSame('19.4,-99.4', $ficha->fresh()->geodata);
        $this->assertSame('19.1,-99.1', DB::table('client_main_information')->where('id', $id)->value('geo_data'));

        $ficha->geodata = null;
        $ficha->save();
        $this->assertNull($ficha->fresh()->coordenadas, 'borrar geodata no debe revivir la legada');
    }

    public function test_el_comando_en_seco_no_escribe_y_al_aplicar_solo_llena_vacias(): void
    {
        $vacia = $this->fila(930005, ['geo_data' => '19.5,-99.5']);
        $conflicto = $this->fila(930006, ['geodata' => '19.6,-99.6', 'geo_data' => '19.7,-99.7']);

        Artisan::call('mapared:unificar-coordenadas');
        $this->assertNull(DB::table('client_main_information')->where('id', $vacia)->value('geodata'));

        Artisan::call('mapared:unificar-coordenadas', ['--aplicar' => true]);
        $this->assertSame('19.5,-99.5', DB::table('client_main_information')->where('id', $vacia)->value('geodata'));
        $this->assertSame('19.6,-99.6', DB::table('client_main_information')->where('id', $conflicto)->value('geodata'));
        if (preg_match('/Respaldo: (\S+)/', Artisan::output(), $m)) {
            @unlink($m[1]);
        }
    }
}
