<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #3324 — mapared:caja-prueba escribe cmi.id en el puerto y --borrar limpia por la marca. */
class CajaPruebaCadenaCommandTest extends TestCase
{
    use DatabaseTransactions;

    private function sembrarBase(): void
    {
        DB::table('users')->insert(['name' => 'SISTEMA PRUEBA', 'login_user' => 'sistema_prueba_3324', 'is_system' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $proj = DB::table('mapared_layers')->max('project_id') ?? 1;
        DB::table('mapared_layers')->insert([
            'project_id' => $proj, 'classification' => 'network', 'type' => 'marker', 'dialog' => 'service_box', 'route' => 'serviceboxs',
            'text' => 'base', 'icon' => 'mdi-package', 'icon_color' => '#000', 'color' => '#666', 'weight' => 30, 'label' => 'name', 'inputs' => 1, 'level' => 1, 'lat' => 19.5, 'lng' => -99.1, 'coords' => '{}', 'data' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_crea_con_cmi_id_en_el_puerto_y_borra_sin_tocar_reales(): void
    {
        $this->sembrarBase();
        $uid = DB::table('users')->value('id');
        $realClient = DB::table('clients')->insertGetId(['is_test_data' => 0, 'created_by' => $uid, 'updated_by' => $uid, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('client_main_information')->insert(['client_id' => $realClient, 'name' => 'REAL', 'email' => 'real_3324@example.com', 'user' => 'real_3324', 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('mapared:caja-prueba')->assertExitCode(0);

        $cmiIds = DB::table('client_main_information')->where('email', 'like', 'fic\_1969\_%')->pluck('id')->all();
        $this->assertCount(2, $cmiIds);
        $dev = DB::table('mapared_devices')->where('name', 'like', 'Cliente %PRUEBA-1969')->pluck('id')->all();
        $puertos = DB::table('mapared_devices_ports')->whereIn('device_id', $dev)->pluck('client_id')->all();
        $this->assertEqualsCanonicalizing($cmiIds, $puertos);

        $this->artisan('mapared:caja-prueba', ['--borrar' => true])->assertExitCode(0);

        $this->assertSame(0, DB::table('client_main_information')->where('email', 'like', 'fic\_1969\_%')->count());
        $this->assertSame(0, DB::table('mapared_devices')->where('name', 'like', '%PRUEBA-1969')->count());
        $this->assertSame(1, DB::table('client_main_information')->where('client_id', $realClient)->count());
        $this->assertSame(1, DB::table('clients')->where('id', $realClient)->count());
    }
}
