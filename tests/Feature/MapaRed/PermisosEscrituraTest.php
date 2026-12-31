<?php

namespace Tests\Feature\MapaRed;

use App\Http\Controllers\Utils\ComunConstantsController;
use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Item #1336 — con solo mapa_red_view se ve el mapa pero no se guarda nada; con el permiso de
 * edición del tipo se sigue guardando; super-administrator y DESARROLLADOR pasan sin revisión.
 * Usuarios y elementos sintéticos dentro de una transacción. Correr SOLO por nombre de archivo
 * (megaisp_test), nunca el directorio.
 */
class PermisosEscrituraTest extends TestCase
{
    use DatabaseTransactions;

    private const NO_EXISTE = 999999999;
    private const MENSAJE = 'No tienes permiso para hacer este cambio en el Mapa de Red.';

    private int $proyectoId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $this->proyectoId = DB::table('mapared_proyects')->insertGetId([
            'name' => 'PRUEBA-PERMISOS', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function usuario(array $permisos, ?string $rol = null): User
    {
        static $n = 0;
        $n++;
        $usuario = User::forceCreate([
            'name' => 'Prueba permisos mapa',
            'login_user' => "prueba_permisos_mapa_{$n}",
            'email' => "prueba_permisos_mapa_{$n}@sistema.local",
            'estado' => 'activo',
        ]);
        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
        }
        $usuario->givePermissionTo($permisos);
        if ($rol) {
            $usuario->assignRole(Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']));
        }

        return $usuario;
    }

    /** @return array<int, array{0:string,1:string,2:string}> verbo, uri con ids inexistentes, grupo */
    private function rutasQueEscriben(): array
    {
        $rutas = [];
        foreach (Route::getRoutes() as $ruta) {
            if (!str_starts_with($ruta->uri(), 'mapa-red/')) {
                continue;
            }
            $candado = collect($ruta->middleware())->first(fn ($m) => is_string($m) && str_starts_with($m, 'mapa_red.escribe:'));
            if (!$candado) {
                continue;
            }
            // Un parámetro con restricción de texto (p. ej. {accion} de la caja de servicio, #1696) no acepta un número:
            // se llena con el primer valor que su restricción permite, para que la ruta exista y responda el candado.
            $uri = '/' . preg_replace_callback('/\{([^}?]+)\??\}/', function ($m) use ($ruta) {
                $patron = $ruta->wheres[$m[1]] ?? null;
                if ($patron !== null && !preg_match('/^(' . $patron . ')$/', (string) self::NO_EXISTE)) {
                    return explode('|', $patron)[0];
                }

                return (string) self::NO_EXISTE;
            }, $ruta->uri());
            foreach (array_diff($ruta->methods(), ['HEAD']) as $verbo) {
                $rutas[] = [$verbo, $uri, substr($candado, strlen('mapa_red.escribe:'))];
            }
        }

        return $rutas;
    }

    private function poste(string $dialog = 'pole'): array
    {
        return [
            'project_id' => $this->proyectoId, 'type' => 'marker', 'dialog' => $dialog, 'route' => 'marker', 'icon' => 'fa-circle',
            'label' => 'name', 'text' => 'PRUEBA-ELEMENTO', 'color' => '#000000', 'icon_color' => '#ffffff',
            'coords' => ['lat' => 19.4, 'lng' => -99.1], 'data' => ['name' => 'PRUEBA-ELEMENTO'],
        ];
    }

    private function elemento(string $dialog): int
    {
        $now = now()->toDateTimeString();

        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => $dialog, 'icon' => '', 'label' => 'name',
            'project_id' => $this->proyectoId, 'classification' => 'project', 'coords' => json_encode(['lat' => 19.4, 'lng' => -99.1]),
            'data' => json_encode(['name' => 'PRUEBA-' . $dialog]), 'text' => 'PRUEBA-' . $dialog, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function test_solo_ver_ve_el_mapa_pero_ninguna_ruta_que_escribe_lo_deja_pasar(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));

        $this->getJson('/mapa-red/api/zones')->assertOk();
        $this->getJson('/mapa-red/api/catalogos/tipo-cable')->assertOk();
        $this->postJson('/mapa-red/api/layers/avaiables-routes')->assertOk();
        $this->postJson('/mapa-red/api/layers/configuration/' . $this->elemento('pole'))->assertOk();

        $rutas = $this->rutasQueEscriben();
        $this->assertCount(140, $rutas, 'Las 140 rutas que escriben llevan el candado (#3149 sumó el folio de etiqueta del drop; #3298 sumó capturar la potencia por hilo de la caja de empalme; #3251 sumó ligar el puerto PON de la región-zona; #3229 sumó crear, ordenar y editar modelos de caja; #3231 sumó crear, editar y quitar comentarios del historial de la caja; #3122 sumó el municipio de la zona; #3057 sumó el lado A/B del puerto dual; #2781 sumó el cable de la ruta desde la raqueta; #1331 sumó la disposición del site; #1397, la ficha de Información; #1398, entradas, rejillas y rutas; #1400, troncales; M-S3 y M-S6, catálogo y material; #1438, conectar entrada y asignar, desasignar y marcar hilos; #1478, guardar la ruta de una entrada; #1499, guardar y marcar latiguillo; M-S9 F3, restaurar una, quitar varias y restaurar varias conexiones; M-S8 F3a, deshacer asignación; #1582, lámpara de encendido del puerto; #1615, zona de un puerto PON, zonas en lote y código/prefijo de zonas del site; #1608, liga del equipo OLT con el módulo OLTs; #1650, nombre de una caja desde el panel de pendientes; #1674, aplicar y deshacer la reconfiguración de disposición (S8 de #1666); #1680, guardar el plan de entradas al ODF (E3 de #1677); #1696, las acciones de la caja de servicio (S1 de #1694, además con su permiso por acción); #1702, encender desde la zona de la caja (S7); #1706, presupuesto óptico: declarada, potencia PON, organizador, excepción por puerto y troncal (S10, además con su permiso por acción); #1660: el alta de mediciones de potencia del técnico (#1656) ya no usa este candado sino su permiso propio mapa_red_medicion_registrar, probado en MedicionesPotenciaTest; #2013, empalmes de la caja (4), charolas, splitters, cortes y cables; #1976 y #1983, varios cables por entrada (agregar, mover, quitar); #1987, ruta de cable manual por rejillas (guardar y volver a automática); #1953, conexión trasera de la punta y deshacer; #2177, lado y orden de las entradas de la caja; #2178, pérdida de fusión por hilo del organizador; #2182, mover un equipo a otro rack del site; #2183, crear, cambiar y quitar unidades libres de un rack; #2332, nomenclatura de la caja: distrito, zona y número; #2360, evidencias: subir, editar y borrar; #2410, ficha de la caja de empalme; #2439, alta de ducto y túnel desde la barra nueva; #2796, raquetas de un cable: crear, editar y borrar; #2840, conexión SFP dual a dos puertos del ODF)');
        foreach ($rutas as [$verbo, $uri, $grupo]) {
            $respuesta = $this->json($verbo, $uri);
            $this->assertSame(403, $respuesta->status(), "{$verbo} {$uri} ({$grupo})");
            $this->assertSame(self::MENSAJE, $respuesta->json('message'), "{$verbo} {$uri} ({$grupo})");
        }
    }

    public function test_quien_edita_postes_sigue_guardando_pero_solo_postes(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_pole_add', 'maps_pole_edit', 'maps_pole_remove']));

        $id = $this->postJson('/mapa-red/api/layers', $this->poste())->assertOk()->json('id');
        $this->assertSame('pole', MapaRedLayer::find($id)?->dialog);

        $this->putJson("/mapa-red/api/layers/{$id}", ['data' => ['name' => 'PRUEBA-EDITADO']])->assertOk();
        $this->assertSame('PRUEBA-EDITADO', MapaRedLayer::find($id)->data['name']);
        $this->postJson("/mapa-red/api/layers/coords/{$id}", ['coords' => ['lat' => 19.5, 'lng' => -99.2], 'distance' => 0])->assertOk();
        $this->assertEquals(19.5, MapaRedLayer::find($id)->coords['lat']);

        // Otro tipo, un tipo inventado o convertir el poste en site: no.
        $this->postJson('/mapa-red/api/layers', $this->poste('site'))->assertForbidden();
        $this->postJson('/mapa-red/api/layers', $this->poste('inventado'))->assertForbidden();
        $this->putJson("/mapa-red/api/layers/{$id}", ['dialog' => 'site'])->assertForbidden();
        $site = $this->elemento('site');
        $this->putJson("/mapa-red/api/layers/{$site}", ['data' => ['name' => 'X']])->assertForbidden();
        $this->deleteJson("/mapa-red/api/layers/{$site}")->assertForbidden();

        // El borrado múltiple revisa toda la selección antes de borrar nada.
        $this->postJson('/mapa-red/api/layers/destroy-multiple', ['layers' => [$id, $site]])->assertForbidden();
        $this->assertNotNull(MapaRedLayer::find($id));

        $this->putJson('/mapa-red/api/layers/' . self::NO_EXISTE, ['data' => ['name' => 'X']])->assertNotFound();
        $this->deleteJson("/mapa-red/api/layers/{$id}")->assertOk();
        $this->assertNull(MapaRedLayer::find($id));
    }

    public function test_la_acometida_se_gobierna_como_ruta(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_route_edit']));
        $drop = $this->elemento('drop');

        $this->putJson("/mapa-red/api/layers/{$drop}", ['data' => ['name' => 'PRUEBA-DROP']])->assertOk();
        $this->deleteJson("/mapa-red/api/layers/{$drop}")->assertForbidden();
    }

    public function test_cada_grupo_deja_pasar_solo_a_su_permiso(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));

        // Pasa el candado y llega al controlador (el registro no existe).
        $this->deleteJson('/mapa-red/api/empalmes/' . self::NO_EXISTE)->assertNotFound();
        // Otros grupos siguen cerrados.
        $this->putJson('/mapa-red/api/hilos/' . self::NO_EXISTE)->assertForbidden();
        $this->postJson('/mapa-red/api/elementos/drop')->assertForbidden();
        $this->deleteJson('/mapa-red/api/sectores/' . self::NO_EXISTE)->assertForbidden();
    }

    public function test_super_administrator_y_desarrollador_pasan_sin_revision(): void
    {
        foreach (['super-administrator', ComunConstantsController::DEVELOPER_ROLE] as $rol) {
            $this->actingAs($this->usuario([], $rol));

            $this->deleteJson('/mapa-red/api/sectores/' . self::NO_EXISTE)->assertNotFound();
            $id = $this->postJson('/mapa-red/api/layers', $this->poste('site'))->assertOk()->json('id');
            $this->deleteJson("/mapa-red/api/layers/{$id}")->assertOk();
        }
    }
}
