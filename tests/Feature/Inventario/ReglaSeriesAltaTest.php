<?php

namespace Tests\Feature\Inventario;

use App\Http\Requests\module\inventory\inventory_item\InventoryItemCreateRequest;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/** #4242: regla de series del alta (#4241). Datos sintéticos; correr por nombre de archivo contra megaisp_test. */
class ReglaSeriesAltaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function error(string $valor, ?int $tipo): ?string
    {
        $regla = InventoryItemCreateRequest::reglaSeries(fn () => $tipo);
        $msg = null;
        $regla('serial_number', $valor, function ($m) use (&$msg) { $msg = $m; });
        return $msg;
    }

    private function usuario(): int
    {
        return DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function tipo(): int
    {
        return DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo ' . Str::random(5), 'type' => 'material', 'created_by' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_serie_repetida_en_la_lista_se_rechaza(): void
    {
        $this->assertStringContainsString('repetida', $this->error('AB1, ab1', null));
    }

    public function test_serie_vacia_se_rechaza(): void
    {
        $this->assertStringContainsString('vacías', $this->error('AB1,,AB2', null));
        $this->assertStringContainsString('vacías', $this->error('AB1,', null));
    }

    public function test_serie_existente_del_mismo_tipo_se_rechaza_y_de_otro_tipo_pasa(): void
    {
        $tipo = $this->tipo();
        $otro = $this->tipo();
        $serie = 'SN' . strtoupper(Str::random(8));
        DB::table('inventory_items')->insert(['name' => 'Eq ' . Str::random(4), 'serial_number' => $serie, 'inventory_item_type_id' => $tipo, 'created_by' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);

        $this->assertStringContainsString($serie, $this->error("NUEVA" . Str::random(5) . ", $serie", $tipo));
        $this->assertNull($this->error($serie, $otro));
    }

    public function test_alta_valida_pasa_con_espacios_recortados(): void
    {
        $tipo = $this->tipo();
        $this->assertNull($this->error(' ZX' . Str::random(6) . ' , ZY' . Str::random(6), $tipo));
    }
}
