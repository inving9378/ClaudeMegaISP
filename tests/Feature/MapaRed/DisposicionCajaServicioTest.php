<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1334 (Fase D de #1330) — arrastre directo en la caja de servicio: PUT .../disposicion con
 * splitters y clientes («dispositivos»), entradas y «movidas». Datos sintéticos en una transacción.
 * Correr SOLO por nombre de archivo (megaisp_test), nunca el directorio.
 */
class DisposicionCajaServicioTest extends TestCase
{
    use DatabaseTransactions;

    private int $caja = 0;
    private int $splitter = 0;
    private int $cliente = 0;
    private int $entrada = 0;
    private int $ajeno = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-CAJA', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $capa = fn (array $extra) => DB::table('mapared_layers')->insertGetId($extra + [
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'project', 'coords' => '[]', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->caja = $capa(['dialog' => 'service_box', 'data' => json_encode(['name' => 'PRUEBA-CAJA']), 'text' => 'PRUEBA-CAJA']);
        $otraCaja = $capa(['dialog' => 'service_box', 'data' => json_encode(['name' => 'PRUEBA-CAJA-2']), 'text' => 'PRUEBA-CAJA-2']);
        $troncal = $capa(['type' => 'polyline', 'dialog' => 'route', 'data' => json_encode(['name' => 'PRUEBA-TRONCAL']), 'text' => 'PRUEBA-TRONCAL']);

        $equipo = fn (string $tipo, int $layer, ?int $padre, int $x) => DB::table('mapared_devices')->insertGetId([
            'name' => "PRUEBA-{$tipo}", 'type' => $tipo, 'layer_id' => $layer, 'parent_id' => $padre,
            'position_x' => $x, 'position_y' => 20, 'data' => '[]', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $charola = $equipo('charole', $this->caja, null, 20);
        $this->splitter = $equipo('splitter', $this->caja, $charola, 20);
        $this->cliente = $equipo('client', $this->caja, $charola, 400);
        $this->ajeno = $equipo('splitter', $otraCaja, null, 20);
        $this->entrada = DB::table('mapared_layers_routes')->insertGetId([
            'route_id' => $troncal, 'layer_id' => $this->caja, 'position_x' => 800, 'position_y' => 20, 'direction' => 'left', 'input' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba caja', 'login_user' => "prueba_caja_{$n}", 'email' => "prueba_caja_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    private function editor(): User
    {
        return $this->usuario(['mapa_red_view', 'maps_service_box_edit']);
    }

    /** Como lo arma la pantalla: lo que se ve como obstáculo y solo lo movido se guarda. */
    private function mover(string $movida, int $xSplitter, int $xCliente, int $xEntrada = 800, array $extra = [])
    {
        return $this->putJson("/mapa-red/api/layers/{$this->caja}/disposicion", [
            'dispositivos' => [
                ['id' => $this->splitter, 'position_x' => $xSplitter, 'position_y' => 20, 'ancho_px' => 200, 'alto_px' => 150],
                ['id' => $this->cliente, 'position_x' => $xCliente, 'position_y' => 20, 'ancho_px' => 250, 'alto_px' => 40],
            ],
            'entradas' => [['id' => $this->entrada, 'position_x' => $xEntrada, 'position_y' => 20, 'ancho_px' => 150, 'alto_px' => 100]],
            'movidas' => [$movida],
        ] + $extra);
    }

    private function x(int $id): int
    {
        return (int) MapaRedDevice::find($id)->position_x;
    }

    public function test_mover_un_splitter_guarda_solo_ese(): void
    {
        $this->actingAs($this->editor());

        // El cliente llega en otra posición, pero solo se movió el splitter.
        $this->mover("dispositivo-{$this->splitter}", 100, 500)->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(100, $this->x($this->splitter));
        $this->assertSame(400, $this->x($this->cliente));
    }

    public function test_encimado_o_pegado_se_rechaza_y_no_guarda(): void
    {
        $this->actingAs($this->editor());

        $this->assertStringContainsString('encima', $this->mover("dispositivo-{$this->splitter}", 300, 400)->assertStatus(422)->json('errores.0.motivo'));
        // El cliente empieza en 400: el splitter (200 de ancho) a 195 queda a 5 px; a 190, a 10 px.
        $this->assertStringContainsString('pegado', $this->mover("dispositivo-{$this->splitter}", 195, 400)->assertStatus(422)->json('errores.0.motivo'));
        $this->assertSame(20, $this->x($this->splitter));
        $this->mover("dispositivo-{$this->splitter}", 190, 400)->assertOk();
        $this->assertSame(190, $this->x($this->splitter));
    }

    public function test_la_entrada_se_mueve_dentro_de_la_caja(): void
    {
        $this->actingAs($this->editor());

        $this->mover("entrada-{$this->entrada}", 20, 400, 1000)->assertOk();
        $this->assertSame(1000, (int) DB::table('mapared_layers_routes')->where('id', $this->entrada)->value('position_x'));
    }

    public function test_un_splitter_de_otra_caja_se_rechaza(): void
    {
        $this->actingAs($this->editor());

        $this->putJson("/mapa-red/api/layers/{$this->caja}/disposicion", [
            'dispositivos' => [['id' => $this->ajeno, 'position_x' => 600, 'position_y' => 300, 'ancho_px' => 200, 'alto_px' => 150]],
            'movidas' => ["dispositivo-{$this->ajeno}"],
        ])->assertStatus(422)->assertJsonPath('errores.0.id', $this->ajeno);
        $this->assertSame(20, $this->x($this->ajeno));
    }

    public function test_en_la_caja_no_hay_cuarto_ni_racks(): void
    {
        $this->actingAs($this->editor());

        $this->mover('cuarto', 20, 400, 800, ['cuarto' => ['ancho_px' => 900, 'alto_px' => 500, 'metros' => 9]])
            ->assertStatus(422);
    }

    public function test_sin_permiso_de_edicion_no_se_mueve_nada(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));

        $this->mover("dispositivo-{$this->splitter}", 100, 400)->assertStatus(403);
        $this->assertSame(20, $this->x($this->splitter));
    }
}
