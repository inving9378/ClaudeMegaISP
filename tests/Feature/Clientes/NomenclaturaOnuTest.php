<?php

namespace Tests\Feature\Clientes;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #3727: reconciliación de nomenclatura ONU (NomenclaturaOnuController).
 * Clientes inventados creados aquí; todo se revierte. Sin SmartOLT ni red.
 * Ejecutar: php artisan test tests/Feature/Clientes/NomenclaturaOnuTest.php
 */
class NomenclaturaOnuTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->admin = User::create(['name' => 'Prueba 3727', 'login_user' => 'prueba_3727_' . uniqid()])->fresh();
        $this->admin->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->admin->fresh());
    }

    private function cliente(string $nombre, ?string $vieja, ?string $nueva = null): int
    {
        $u = $this->admin->id;
        $id = DB::table('clients')->insertGetId([
            'created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('client_main_information')->insert([
            'client_id' => $id, 'name' => $nombre, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('client_additional_information')->insert([
            'client_id' => $id, 'box_nomenclator_old' => $vieja, 'box_nomenclator' => $nueva,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function fila(int $id)
    {
        return DB::table('client_additional_information')->where('client_id', $id)->first();
    }

    public function test_pendientes_lista_solo_clientes_sin_caja_ligada(): void
    {
        $pend = $this->cliente('Pendiente Inventado 3727', 'ZZ3727-VIEJA');
        $ligado = $this->cliente('Ligado Inventado 3727', 'ZZ3727-OTRA', 'CAJA-LIGADA');
        $sinVieja = $this->cliente('SinVieja Inventado 3727', null);

        $ids = collect($this->getJson('/cliente/nomenclatura-onu/pendientes?buscar=Inventado 3727')
            ->assertOk()->json('data'))->pluck('client_id')->all();

        $this->assertContains($pend, $ids);
        $this->assertNotContains($ligado, $ids);
        $this->assertNotContains($sinVieja, $ids);
    }

    public function test_previsualizar_no_escribe_en_la_base(): void
    {
        $a = $this->cliente('A Inventado 3727', 'ZZ3727-WIFI-1');
        $antes = $this->fila($a);

        $this->postJson('/cliente/nomenclatura-onu/regla/previsualizar', ['patron' => 'ZZ3727-WIFI', 'tipo' => 'wifi'])
            ->assertOk()->assertJsonPath('total', 1);

        $despues = $this->fila($a);
        $this->assertEquals($antes->box_nomenclator, $despues->box_nomenclator);
        $this->assertEquals($antes->tipo_nomenclatura ?? null, $despues->tipo_nomenclatura ?? null);
        $this->assertEquals($antes->updated_at, $despues->updated_at);
    }

    public function test_aplicar_actualiza_solo_los_previsualizados(): void
    {
        $coincide = $this->cliente('B Inventado 3727', 'ZZ3727-FIB-1');
        $noCoincide = $this->cliente('C Inventado 3727', 'ZZ3727-OTRO-9');
        $yaLigado = $this->cliente('D Inventado 3727', 'ZZ3727-FIB-2', 'CAJA-PROPIA');

        $this->postJson('/cliente/nomenclatura-onu/regla/aplicar', ['patron' => 'ZZ3727-FIB', 'tipo' => 'fibra'])
            ->assertOk()->assertJsonPath('afectados', 1);

        $f = $this->fila($coincide);
        $this->assertSame('ZZ3727-FIB-1', $f->box_nomenclator);
        $this->assertSame('fibra', $f->tipo_nomenclatura);
        $this->assertEmpty($this->fila($noCoincide)->box_nomenclator);
        $this->assertSame('CAJA-PROPIA', $this->fila($yaLigado)->box_nomenclator);
    }

    public function test_actualizar_con_id_inexistente_da_404(): void
    {
        $this->putJson('/cliente/nomenclatura-onu/987654321', ['box_nomenclator' => 'ZZ3727-X'])
            ->assertNotFound();
    }

    public function test_actualizar_guarda_el_texto_capturado(): void
    {
        $id = $this->cliente('E Inventado 3727', 'ZZ3727-VIEJA-E');

        $this->putJson("/cliente/nomenclatura-onu/{$id}", ['box_nomenclator' => 'ZZ3727-NUEVA', 'tipo_nomenclatura' => 'wifi'])
            ->assertOk()->assertJsonPath('ok', true);

        $this->assertSame('ZZ3727-NUEVA', $this->fila($id)->box_nomenclator);
    }
}
