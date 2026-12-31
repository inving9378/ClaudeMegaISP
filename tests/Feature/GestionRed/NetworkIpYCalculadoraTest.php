<?php

namespace Tests\Feature\GestionRed;

use App\Models\Network;
use App\Models\NetworkIp;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #3707: IPs de una red (show/table/update) y calculadora CIDR de GestionRed.
 * Datos inventados (rango de documentación 192.0.2.0/24). Rol exento del middleware de permisos.
 * Ejecutar: php artisan test tests/Feature/GestionRed/NetworkIpYCalculadoraTest.php
 */
class NetworkIpYCalculadoraTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $rol = Role::firstOrCreate(['name' => 'DESARROLLADOR', 'guard_name' => 'web']);
        $user = User::create(['name' => 'Prueba 3707', 'login_user' => 'prueba_3707_' . uniqid()])->fresh();
        $user->assignRole($rol);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($user->fresh());
    }

    private function red(): Network
    {
        $datos = ['title' => 'Red prueba 3707', 'network' => '192.0.2.0', 'bm' => 24];
        $datos = array_intersect_key($datos, array_flip(Schema::getColumnListing('networks')));

        return Network::create($datos);
    }

    private function ip(Network $red, string $ip): NetworkIp
    {
        $datos = ['network_id' => $red->id, 'ip' => $ip, 'used' => 0];

        return NetworkIp::create($datos);
    }

    private function calc(array $datos)
    {
        return $this->postJson('/red/ipv4/calculator', $datos);
    }

    public function test_calculadora_24(): void
    {
        $r = $this->calc(['network_calculator' => '192.0.2.0', 'bm_calculator' => 24])->assertOk();
        $this->assertSame(254, (int) $r->json('number_of_addressable_hosts'));
        $this->assertSame('192.0.2.255', $r->json('broadcast_address'));
        $this->assertSame('255.255.255.0', $r->json('subnet_mask.quads'));
    }

    public function test_calculadora_30(): void
    {
        $r = $this->calc(['network_calculator' => '192.0.2.4', 'bm_calculator' => 30])->assertOk();
        $this->assertSame(2, (int) $r->json('number_of_addressable_hosts'));
        $this->assertSame('192.0.2.7', $r->json('broadcast_address'));
    }

    public function test_calculadora_32(): void
    {
        $r = $this->calc(['network_calculator' => '192.0.2.9', 'bm_calculator' => 32])->assertOk();
        $this->assertSame(1, (int) $r->json('number_of_addressable_hosts'));
        $this->assertSame('255.255.255.255', $r->json('subnet_mask.quads'));
    }

    public function test_calculadora_entrada_invalida(): void
    {
        $this->calc(['network_calculator' => 'no-es-ip', 'bm_calculator' => 24])->assertStatus(422);
        $this->calc(['network_calculator' => '192.0.2.0'])->assertStatus(422);
    }

    public function test_show_muestra_la_vista_de_la_ip(): void
    {
        $ip = $this->ip($this->red(), '192.0.2.10');
        $this->get('/red/ipv4/ver/' . $ip->id)->assertOk();
    }

    public function test_table_lista_solo_las_ips_de_la_red(): void
    {
        $a = $this->red();
        $b = $this->red();
        $this->ip($a, '192.0.2.10');
        $this->ip($a, '192.0.2.11');
        $this->ip($b, '192.0.2.12');
        $r = $this->postJson('/red/ipv4/ip/table', [
            'draw' => 1, 'limits' => 10, 'start' => 0, 'order' => 'ip', 'dir' => 'asc',
            'buttons' => '{}',
            'data' => ['idModule' => $a->id, 'columns' => [['data' => 'ip'], ['data' => 'used']]],
        ])->assertOk();
        $this->assertSame(2, (int) $r->json('recordsTotal'));
        $this->assertCount(2, $r->json('data'));
    }

    public function test_update_cambia_la_ip(): void
    {
        $ip = $this->ip($this->red(), '192.0.2.20');
        $r = $this->postJson('/red/ipv4/ip/update/' . $ip->id, ['ip' => '192.0.2.21', 'used_by' => 'prueba']);
        $r->assertOk()->assertJson(['success' => true]);
        $this->assertSame('192.0.2.21', $ip->fresh()->ip);
    }

    public function test_update_sin_ip_es_422(): void
    {
        $ip = $this->ip($this->red(), '192.0.2.30');
        $this->postJson('/red/ipv4/ip/update/' . $ip->id, [])->assertStatus(422);
        $this->assertSame('192.0.2.30', $ip->fresh()->ip);
    }
}
