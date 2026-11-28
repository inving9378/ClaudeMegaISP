<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlComponentHistory;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\Control\DescubridorComponentes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use LogicException;
use RuntimeException;
use Tests\CreatesApplication;

/**
 * #2199 — `roadmap:control-descubrir` sobre un árbol de módulos ficticio y una transacción que se
 * deshace. Requiere las migraciones devctl_* aplicadas en la base de pruebas.
 */
class ControlDescubrimientoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private string $raiz;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('devctl_component_items')->delete();
        DB::table('devctl_component_history')->delete();
        DB::table('devctl_components')->update(['padre_id' => null]);
        DB::table('devctl_components')->delete();
        DB::table('module_registry')->delete();

        $this->raiz = sys_get_temp_dir() . '/devctl-' . uniqid();
        $this->manifiesto('Core/Alfa', ['slug' => 'core-alfa', 'name' => 'Alfa', 'type' => 'core', 'version' => '1.0.0']);
        $this->manifiesto('Addons/Beta', ['slug' => 'addon-beta', 'name' => 'Beta', 'type' => 'addon', 'version' => '0.1.0']);
        File::makeDirectory("{$this->raiz}/app/Modules/Core/SinManifiesto", 0775, true);
        File::makeDirectory("{$this->raiz}/app/Services/Ejemplo", 0775, true);

        $this->registrar('core-alfa', 'Alfa', 'core');
        $this->registrar('addon-huerfano', 'Huérfano', 'addon');

        config()->set('roadmap_control.ext', [
            'ext:ejemplo' => ['nombre' => 'Ejemplo', 'tipo' => 'servicio', 'rutas' => ['app/Services/Ejemplo']],
            'ext:fuera'   => ['nombre' => 'Fuera del repo', 'tipo' => 'modulo', 'rutas' => []],
        ]);
        config()->set('roadmap_modulos.alias', ['Etiqueta Alfa' => 'core-alfa']);
        $this->app->instance(DescubridorComponentes::class, new DescubridorComponentes($this->raiz));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->raiz);
        parent::tearDown();
    }

    private function manifiesto(string $carpeta, array $datos): void
    {
        File::ensureDirectoryExists("{$this->raiz}/app/Modules/{$carpeta}");
        File::put("{$this->raiz}/app/Modules/{$carpeta}/module.json", json_encode($datos, JSON_UNESCAPED_UNICODE));
    }

    private function registrar(string $slug, string $nombre, string $tipo): void
    {
        DB::table('module_registry')->insert([
            'slug' => $slug, 'name' => $nombre, 'type' => $tipo, 'installed_version' => '0.1.0', 'active' => 1,
        ]);
    }

    private function aplicar(): void
    {
        $this->artisan('roadmap:control-descubrir', ['--aplicar' => true])->assertExitCode(0);
    }

    private function foto(): array
    {
        return array_map(
            fn (string $t) => DB::table($t)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            ['devctl_components', 'devctl_component_history', 'devctl_component_items']
        );
    }

    private function componente(string $clave): DevctlComponent
    {
        return DevctlComponent::where('clave', $clave)->firstOrFail();
    }

    public function test_la_simulacion_no_escribe(): void
    {
        RoadmapItem::create(['title' => 'Prueba de vínculo', 'modulo' => 'Etiqueta Alfa']);

        $this->artisan('roadmap:control-descubrir')->assertExitCode(0);

        $this->assertSame([[], [], []], $this->foto());
    }

    public function test_cubre_carpetas_registro_huerfano_y_areas_externas_como_candidatos(): void
    {
        $this->aplicar();

        $this->assertEqualsCanonicalizing(
            ['core-alfa', 'addon-beta', 'dir:core-sin-manifiesto', 'addon-huerfano', 'ext:ejemplo', 'ext:fuera'],
            DevctlComponent::pluck('clave')->all()
        );
        $this->assertSame(['candidato'], DevctlComponent::distinct()->pluck('clasificacion')->all());
        foreach (['estado_desarrollo', 'estado_operativo', 'estado_auditoria', 'criticidad'] as $campo) {
            $this->assertSame(['sin_informacion'], DevctlComponent::distinct()->pluck($campo)->all(), $campo);
        }
        $this->assertSame('registro', $this->componente('addon-huerfano')->origen);
        $this->assertTrue($this->componente('addon-huerfano')->datos_descubiertos['sin_carpeta']);
        $this->assertFalse($this->componente('addon-beta')->datos_descubiertos['registrado']);
        $this->assertNull($this->componente('addon-beta')->datos_descubiertos['activo']);
        $this->assertSame(6, DevctlComponentHistory::where('evento', 'creado')->count());
    }

    public function test_el_arbol_real_queda_cubierto(): void
    {
        config()->set('roadmap_control', require base_path('config/roadmap_control.php'));
        $plan = (new DescubridorComponentes())->planear();

        $rutas = array_filter(array_column($plan['nuevos'], 'ruta'));
        $carpetas = array_map(
            fn ($r) => str_replace(base_path() . '/', '', $r),
            glob(base_path('app/Modules/{Core,Addons}/*'), GLOB_BRACE | GLOB_ONLYDIR)
        );
        $this->assertEqualsCanonicalizing($carpetas, array_values($rutas));

        $externas = array_keys((require base_path('config/roadmap_control.php'))['ext']);
        $this->assertSame([], array_diff($externas, array_column($plan['nuevos'], 'clave')));
        $this->assertSame([], $plan['avisos']);
    }

    public function test_segunda_corrida_no_crea_ni_cambia_nada(): void
    {
        RoadmapItem::create(['title' => 'Prueba de vínculo', 'modulo' => 'Etiqueta Alfa']);
        $this->aplicar();
        $antes = $this->foto();

        $this->travel(1)->hours();
        $this->aplicar();

        $this->assertSame($antes, $this->foto());
    }

    public function test_un_componente_revisado_no_se_sobrescribe(): void
    {
        $this->aplicar();
        $this->componente('core-alfa')->update([
            'nombre' => 'Nombre revisado', 'tipo' => 'compartido', 'clasificacion' => 'confirmado',
            'criticidad' => 'alta', 'revisado_at' => now(),
        ]);
        $this->componente('addon-beta')->update(['clasificacion' => 'excluido']);
        $this->manifiesto('Core/Alfa', ['slug' => 'core-alfa', 'name' => 'Alfa nuevo', 'type' => 'core', 'version' => '2.0.0']);
        $this->manifiesto('Addons/Beta', ['slug' => 'addon-beta', 'name' => 'Beta nuevo', 'type' => 'addon']);

        $this->aplicar();

        $alfa = $this->componente('core-alfa');
        $this->assertSame(
            ['Nombre revisado', 'compartido', 'confirmado', 'alta'],
            [$alfa->nombre, $alfa->tipo, $alfa->clasificacion, $alfa->criticidad]
        );
        $this->assertSame('2.0.0', $alfa->datos_descubiertos['version_manifiesto'], 'Los hechos técnicos sí se mantienen.');
        $beta = $this->componente('addon-beta');
        $this->assertSame(['Beta nuevo', 'excluido'], [$beta->nombre, $beta->clasificacion]);
    }

    public function test_lo_desaparecido_se_marca_sin_borrar_y_puede_reaparecer(): void
    {
        $this->aplicar();
        File::deleteDirectory("{$this->raiz}/app/Modules/Addons/Beta");
        File::deleteDirectory("{$this->raiz}/app/Services/Ejemplo");

        $this->aplicar();

        $this->assertSame(6, DevctlComponent::count());
        $this->assertNotNull($this->componente('addon-beta')->desaparecido_at);
        $this->assertNotNull($this->componente('ext:ejemplo')->desaparecido_at);
        $antes = $this->foto();
        $this->aplicar();
        $this->assertSame($antes, $this->foto(), 'Marcar lo desaparecido también es idempotente.');

        $this->manifiesto('Addons/Beta', ['slug' => 'addon-beta', 'name' => 'Beta', 'type' => 'addon', 'version' => '0.1.0']);
        $this->aplicar();

        $this->assertNull($this->componente('addon-beta')->desaparecido_at);
        $this->assertSame(1, DevctlComponentHistory::where('evento', 'reaparecido')->count());
    }

    public function test_el_id_se_conserva_cuando_una_carpeta_gana_manifiesto(): void
    {
        $this->aplicar();
        $this->manifiesto('Core/SinManifiesto', ['slug' => 'core-ya-declarado', 'name' => 'Ya declarado', 'type' => 'core']);

        $this->aplicar();

        $this->assertSame(6, DevctlComponent::count());
        $this->assertSame('Ya declarado', $this->componente('dir:core-sin-manifiesto')->nombre);
        $this->assertNull($this->componente('dir:core-sin-manifiesto')->desaparecido_at);
    }

    public function test_sugiere_vinculos_sin_copiar_estado_ni_pisar_los_revisados(): void
    {
        $item = RoadmapItem::create(['title' => 'Prueba de vínculo', 'modulo' => 'Etiqueta Alfa']);
        $sinModulo = RoadmapItem::create(['title' => 'Prueba sin módulo', 'modulo' => 'Etiqueta desconocida']);
        $actualizado = DB::table('roadmap_items')->where('id', $item->id)->value('updated_at');

        $this->aplicar();

        $alfa = $this->componente('core-alfa');
        $this->assertSame('sugerido', $alfa->items()->findOrFail($item->id)->pivot->estado);
        $this->assertSame(0, DB::table('devctl_component_items')->where('roadmap_item_id', $sinModulo->id)->count());
        $this->assertSame($actualizado, DB::table('roadmap_items')->where('id', $item->id)->value('updated_at'));

        $alfa->items()->updateExistingPivot($item->id, ['estado' => 'rechazado']);
        $this->aplicar();

        $this->assertSame('rechazado', $alfa->items()->findOrFail($item->id)->pivot->estado);
    }

    public function test_el_historial_es_append_only(): void
    {
        $this->aplicar();
        $fila = DevctlComponentHistory::firstOrFail();

        $this->expectException(LogicException::class);
        $fila->delete();
    }

    public function test_una_raiz_sin_modulos_no_marca_nada(): void
    {
        $this->expectException(RuntimeException::class);

        (new DescubridorComponentes("{$this->raiz}/no-existe"))->planear();
    }
}
