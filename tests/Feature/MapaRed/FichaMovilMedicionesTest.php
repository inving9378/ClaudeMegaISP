<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1659 + #1660 — ficha móvil del QR con mediciones: sesión y permiso PROPIO de mediciones; todo por el código del
 * QR; sin nombres de equipos de cliente ni de clientes. Datos sintéticos; por nombre de archivo (megaisp_test).
 */
class FichaMovilMedicionesTest extends TestCase
{
    use DatabaseTransactions;

    private const CODIGO = 'TST0AB12';

    private function usuario(array $permisos, string $n): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $u = User::forceCreate(['name' => 'Prueba ficha movil', 'login_user' => 'prueba_fmm_'.$n, 'email' => "prueba_fmm_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    /** Caja con un splitter de 1 salida y un equipo de cliente con nombre de persona ficticia. */
    private function caja(): array
    {
        $id = DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => 'service_box', 'text' => 'caja', 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 0, 'lng' => 0, 'codigo_qr' => self::CODIGO]);
        $sp = DB::table('mapared_devices')->insertGetId(['name' => 'splitter', 'type' => 'splitter', 'layer_id' => $id]);
        $puerto = DB::table('mapared_devices_ports')->insertGetId(['name' => '1', 'type' => 'out', 'device_id' => $sp]);
        $cli = DB::table('mapared_devices')->insertGetId(['name' => 'PERSONA FICTICIA PRUEBA', 'type' => 'client', 'layer_id' => $id]);
        DB::table('mapared_devices_ports')->insert(['name' => '1', 'type' => 'in', 'device_id' => $cli, 'client_id' => 990001]);

        return [$id, $puerto];
    }

    public function test_la_pagina_del_qr_pide_el_permiso_de_mediciones_y_no_lleva_datos_de_la_red(): void
    {
        [$id] = $this->caja();
        $this->actingAs($this->usuario(['mapa_red_medicion_registrar'], 'a'))->get('/mapa-red/c/'.self::CODIGO)
            ->assertOk()->assertSee('codigo="'.self::CODIGO.'"', false)->assertDontSee('PERSONA FICTICIA', false);
        $this->actingAs($this->usuario(['mapa_red_view'], 'b'))->get('/mapa-red/c/'.self::CODIGO)->assertForbidden();
        $this->assertSame(1, preg_match('/^[0-9A-HJKMNP-TV-Z]{8}$/', self::CODIGO), 'El QR solo lleva el código corto de la caja');
    }

    public function test_la_ficha_por_codigo_dice_que_puede_hacer_y_no_nombra_al_cliente(): void
    {
        [$id, $puerto] = $this->caja();
        $tec = $this->usuario(['mapa_red_medicion_registrar'], 'c');
        $r = $this->actingAs($tec)->getJson('/mapa-red/api/qr/'.self::CODIGO.'/ficha')->assertOk();
        $r->assertJsonPath('puede_registrar', true)->assertJsonPath('puede_marcar_dudosa', false)->assertJsonPath('puede_ver_mapa', false);
        $this->assertSame([['id' => $puerto, 'nombre' => 'Splitter · 1']], $r->json('puertos'), 'Solo salidas de la caja, sin el equipo del cliente');
        $this->assertStringNotContainsString('PERSONA FICTICIA', $r->getContent());

        $this->actingAs($tec)->postJson('/mapa-red/api/qr/'.self::CODIGO.'/mediciones', ['puerto_id' => $puerto, 'dbm' => '-18.5', 'longitud_onda' => 1490])
            ->assertCreated()->assertJsonPath('mediciones.0.puerto_id', $puerto)->assertJsonPath('mediciones.0.propia', true);
        $this->actingAs($this->usuario(['mapa_red_view', 'mapa_red_medicion_marcar_dudosa'], 'd'))->getJson('/mapa-red/api/qr/'.self::CODIGO.'/ficha')
            ->assertForbidden();
        $this->actingAs($tec)->getJson('/mapa-red/api/qr/ZZZZZZZZ/ficha')->assertNotFound();
    }
}
