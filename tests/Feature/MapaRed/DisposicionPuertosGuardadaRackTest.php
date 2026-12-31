<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #3567 (seguimiento de #3554) — lo que llega al rack por POST /mapa-red/api/layers/configuration/{site}
 * incluye fila/columna/etiqueta/tipo_puerto guardados por #2892; un puerto sin valores llega con null
 * para que el front (disposicionRack.js, #2944) use el respaldo. Datos inventados.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class DisposicionPuertosGuardadaRackTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;
    private int $equipo = 0;
    private int $conGuardado = 0;
    private int $sinGuardado = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $p = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-DISPOSICION', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'site', 'icon' => '', 'label' => 'name', 'project_id' => $p,
            'classification' => 'project', 'coords' => json_encode(['lat' => 19.4, 'lng' => -99.1]),
            'data' => json_encode(['name' => 'PRUEBA']), 'text' => 'PRUEBA', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->equipo = DB::table('mapared_devices')->insertGetId(['name' => 'SW PRUEBA', 'type' => 'switch', 'layer_id' => $this->site, 'data' => '[]', 'created_at' => $now, 'updated_at' => $now]);
        $this->conGuardado = DB::table('mapared_devices_ports')->insertGetId([
            'name' => '1', 'type' => 'out', 'device_id' => $this->equipo,
            'fila' => 2, 'columna' => 5, 'etiqueta' => 'Gi0/1', 'tipo_puerto' => 'sfp', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->sinGuardado = DB::table('mapared_devices_ports')->insertGetId([
            'name' => '2', 'type' => 'out', 'device_id' => $this->equipo, 'created_at' => $now, 'updated_at' => $now,
        ]);

        Permission::firstOrCreate(['name' => 'mapa_red_view', 'guard_name' => 'web']);
        $u = User::forceCreate(['name' => 'Prueba disposicion', 'login_user' => 'prueba_disposicion_rack',
            'email' => 'prueba_disposicion_rack@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo('mapa_red_view');
        $this->actingAs($u);
    }

    /** Desarma la tabla empaquetada de EstructuraSite::tabla() a filas asociativas. */
    private function desempaquetar(array $t): array
    {
        return array_map(fn ($fila) => array_merge((array) $t['comun'], array_combine($t['campos'], $fila)), $t['filas']);
    }

    private function puertos(array $payload, bool $empaquetado): array
    {
        $equipo = collect($payload['devices'])->firstWhere('id', $this->equipo);
        $this->assertNotNull($equipo, 'El equipo debe venir en la configuración del site');
        $ports = $empaquetado ? $this->desempaquetar($equipo['ports']) : $equipo['ports'];

        return collect($ports)->keyBy('id')->all();
    }

    private function verificar(array $puertos): void
    {
        $a = $puertos[$this->conGuardado];
        $this->assertSame(2, (int) $a['fila']);
        $this->assertSame(5, (int) $a['columna']);
        $this->assertSame('Gi0/1', $a['etiqueta']);
        $this->assertSame('sfp', $a['tipo_puerto']);

        $b = $puertos[$this->sinGuardado];
        foreach (['fila', 'columna', 'etiqueta', 'tipo_puerto'] as $campo) {
            $this->assertArrayHasKey($campo, $b);
            $this->assertNull($b[$campo], "Un puerto sin guardado debe llegar con {$campo} null");
        }
    }

    public function test_carga_completa_entrega_posicion_guardada_y_null_sin_guardado(): void
    {
        $r = $this->postJson("/mapa-red/api/layers/configuration/{$this->site}")->assertOk();
        $this->verificar($this->puertos($r->json(), false));
    }

    public function test_carga_ligera_empaquetada_conserva_posicion_guardada(): void
    {
        $r = $this->postJson("/mapa-red/api/layers/configuration/{$this->site}", ['ligero' => true, 'estructura' => true])->assertOk();
        $this->verificar($this->puertos($r->json(), true));
    }
}
