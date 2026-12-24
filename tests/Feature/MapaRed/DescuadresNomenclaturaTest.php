<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #3131 — puertos con más de un cliente y nomenclaturas sin coordenadas: solo lectura (datos sintéticos). */
class DescuadresNomenclaturaTest extends TestCase
{
    use DatabaseTransactions;

    private function cliente(?string $coordenadas): int
    {
        $u = (int) (DB::table('users')->value('id') ?: User::factory()->create()->id);
        $id = DB::table('clients')->insertGetId(['created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('client_main_information')->insert(['client_id' => $id, 'name' => 'Nombre Sintetico', 'estado' => 'Activo', 'geo_data' => $coordenadas]);

        return $id;
    }

    public function test_reporta_los_dos_casos_con_ids_sin_nombres_y_sin_escribir(): void
    {
        DB::table('client_main_information')->update(['deleted_at' => now()]);
        DB::table('nomenclatures')->delete();

        $con = $this->cliente('19.1,-99.1');
        $sin = $this->cliente(null);
        $fila = DB::table('nomenclatures')->insertGetId(['name' => 'DX9Z9C9:1', 'client_id' => $con]);
        DB::table('client_additional_information')->insert(['client_id' => $sin, 'box_nomenclator' => (string) $fila]);
        $antes = $this->foto();

        $salida = $this->correr(['--caso' => ['puerto_compartido', 'nomenclatura_sin_coordenadas'], '--listar' => true]);

        $this->assertStringContainsString("puerto_compartido\tcliente {$con}\t", $salida);
        $this->assertStringContainsString("puerto_compartido\tcliente {$sin}\t", $salida);
        $this->assertStringContainsString("nomenclatura_sin_coordenadas\tcliente {$sin}\tDX9Z9C9:1 · fila {$fila}", $salida);
        $this->assertStringNotContainsString("nomenclatura_sin_coordenadas\tcliente {$con}\t", $salida);
        $this->assertStringNotContainsString('sin_drop', $salida);
        $this->assertStringNotContainsString('Nombre Sintetico', $salida);
        $this->assertEquals($antes, $this->foto());
    }

    public function test_rechaza_un_caso_desconocido(): void
    {
        $this->artisan('mapared:descuadres-nomenclatura', ['--caso' => ['no_existe']])->assertExitCode(1);
    }

    private function correr(array $opciones): string
    {
        $this->withoutMockingConsoleOutput();
        $this->assertSame(0, $this->artisan('mapared:descuadres-nomenclatura', $opciones));

        return Artisan::output();
    }

    private function foto(): array
    {
        return array_map(fn ($t) => DB::table($t)->orderBy('id')->get()->toArray(),
            ['nomenclatures', 'client_additional_information', 'client_main_information']);
    }
}
