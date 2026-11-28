<?php

namespace Tests\Feature\Roadmap;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlComponentHistory;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\Control\DescubridorComponentes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #2200 — API de Control de desarrollo (inventario, expediente, revisión y vínculos), dentro de una
 * transacción que se deshace. Requiere las migraciones devctl_* aplicadas en la base de pruebas.
 */
class ControlInventarioApiTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const BASE = '/api/roadmap/control';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('roadmap_control.habilitado', true);
        DB::table('devctl_component_items')->delete();
        DB::table('devctl_component_history')->delete();
        DB::table('devctl_components')->update(['padre_id' => null]);
        DB::table('devctl_components')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['view', 'tecnico', 'inventario'] as $p) {
            Permission::firstOrCreate(['name' => "roadmap.control.{$p}", 'guard_name' => 'web']);
        }
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->refreshApplication();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(string ...$permisos): User
    {
        $sufijo = uniqid();
        $u = User::forceCreate([
            'name' => 'Prueba', 'login_user' => "devctl_{$sufijo}", 'email' => "devctl_{$sufijo}@example.test",
            'password' => 'x',
        ]);
        foreach ($permisos as $p) {
            $u->givePermissionTo("roadmap.control.{$p}");
        }

        return $u;
    }

    private function componente(string $clave, array $extra = []): DevctlComponent
    {
        return DevctlComponent::create($extra + [
            'clave' => $clave, 'nombre' => ucfirst($clave), 'tipo' => 'modulo', 'origen' => 'carpeta',
            'ruta' => "app/Modules/Addons/{$clave}", 'clasificacion' => 'candidato',
        ])->refresh();
    }

    private function item(string $titulo): RoadmapItem
    {
        return RoadmapItem::create(['title' => $titulo, 'status' => 'pending']);
    }

    private function urlClasificar(DevctlComponent $c): string
    {
        return self::BASE . "/inventario/componentes/{$c->id}/clasificacion";
    }

    private function urlVincular(DevctlComponent $c): string
    {
        return self::BASE . "/inventario/componentes/{$c->id}/items";
    }

    public function test_sin_permiso_de_vista_responde_403_en_toda_la_api(): void
    {
        $c = $this->componente('alfa');
        $this->actingAs($this->usuario());

        $this->getJson(self::BASE . '/componentes')->assertForbidden();
        $this->getJson(self::BASE . "/componentes/{$c->id}")->assertForbidden();
        $this->getJson(self::BASE . "/componentes/{$c->id}/items")->assertForbidden();
        $this->getJson(self::BASE . '/inventario/items-buscar?q=1')->assertForbidden();
        $this->postJson($this->urlClasificar($c), ['clasificacion' => 'confirmado', 'motivo' => 'Revisado'])->assertForbidden();
        $this->postJson($this->urlVincular($c), ['item_id' => 1, 'estado' => 'confirmado'])->assertForbidden();
    }

    public function test_sin_sesion_no_entra(): void
    {
        $this->getJson(self::BASE . '/componentes')->assertUnauthorized();
    }

    public function test_apagada_en_la_instancia_responde_404(): void
    {
        config()->set('roadmap_control.habilitado', false);
        $this->actingAs($this->usuario('view'));

        $this->getJson(self::BASE . '/componentes')->assertNotFound();
    }

    public function test_sin_valor_forzado_se_apaga_en_produccion(): void
    {
        config()->set('roadmap_control.habilitado', null);
        config()->set('updates.enabled', true);
        $this->actingAs($this->usuario('view'));

        $this->getJson(self::BASE . '/componentes')->assertNotFound();
    }

    public function test_el_inventario_pagina_filtra_y_cuenta_con_cero_explicito(): void
    {
        foreach (range(1, 12) as $n) {
            $this->componente(sprintf('mod%02d', $n));
        }
        $this->componente('especial', ['clasificacion' => 'excluido', 'desaparecido_at' => now()]);
        $this->actingAs($this->usuario('view'));

        $r = $this->getJson(self::BASE . '/componentes?por_pagina=10')->assertOk();
        $r->assertJsonPath('paginacion.total', 13)->assertJsonPath('paginacion.paginas', 2)
            ->assertJsonPath('conteos.candidato', 12)->assertJsonPath('conteos.confirmado', 0);
        $this->assertCount(10, $r->json('componentes'));
        $this->assertSame('sin_informacion', $r->json('componentes.0.estado_desarrollo'));
        $this->assertStringNotContainsStringIgnoringCase('porcentaje', $r->getContent());

        $this->getJson(self::BASE . '/componentes?q=especial')->assertJsonPath('paginacion.total', 1);
        $this->getJson(self::BASE . '/componentes?q=%25')->assertJsonPath('paginacion.total', 0);
        $this->getJson(self::BASE . '/componentes?clasificacion=candidato')->assertJsonPath('paginacion.total', 12);
        $this->getJson(self::BASE . '/componentes?presencia=desaparecidos')->assertJsonPath('paginacion.total', 1);
        $this->getJson(self::BASE . '/componentes?clasificacion=inventada')->assertStatus(422);
        $this->getJson(self::BASE . '/componentes?orden=ruta')->assertStatus(422);
    }

    public function test_el_numero_de_consultas_no_crece_con_el_inventario(): void
    {
        $this->actingAs($this->usuario('view'));
        $contar = function (): int {
            $this->getJson(self::BASE . '/componentes?por_pagina=100')->assertOk();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::BASE . '/componentes?por_pagina=100')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->componente('uno');
        $conUno = $contar();
        foreach (range(1, 20) as $n) {
            $this->componente("otro{$n}");
        }

        $this->assertSame($conUno, $contar());
    }

    public function test_confirmar_candidatos_exige_el_permiso_de_inventario(): void
    {
        $c = $this->componente('alfa');
        $this->actingAs($this->usuario('view', 'tecnico'));

        $this->postJson($this->urlClasificar($c), ['clasificacion' => 'confirmado', 'motivo' => 'Revisado'])
            ->assertForbidden();

        $this->assertSame('candidato', $c->fresh()->clasificacion);
        $this->assertSame(0, DevctlComponentHistory::where('component_id', $c->id)->count());
    }

    public function test_clasificar_exige_motivo_marca_revisado_y_deja_historial(): void
    {
        $c = $this->componente('alfa');
        $u = $this->usuario('view', 'inventario');
        $this->actingAs($u);

        $this->postJson($this->urlClasificar($c), ['clasificacion' => 'confirmado'])->assertStatus(422);
        $this->postJson($this->urlClasificar($c), ['clasificacion' => 'borrado', 'motivo' => 'No existe'])->assertStatus(422);

        $this->postJson($this->urlClasificar($c), ['clasificacion' => 'confirmado', 'motivo' => 'Es parte del producto'])
            ->assertOk();
        $this->postJson($this->urlClasificar($c), ['clasificacion' => 'confirmado', 'motivo' => 'Otra vez'])
            ->assertStatus(422);
        $this->postJson($this->urlClasificar($c), ['clasificacion' => 'obsoleto', 'motivo' => 'Se retiró'])->assertOk();

        $c->refresh();
        $this->assertSame('obsoleto', $c->clasificacion);
        $this->assertNotNull($c->revisado_at);
        $this->assertSame($u->id, (int) $c->revisado_por_id);

        $historial = DevctlComponentHistory::where('component_id', $c->id)->orderBy('id')->get();
        $this->assertCount(2, $historial);
        $this->assertSame(['candidato', 'confirmado'], $historial[0]->cambios['clasificacion']);
        $this->assertSame('Es parte del producto', $historial[0]->cambios['motivo']);
        $this->assertSame('persona', $historial[1]->origen);
        $this->assertSame($u->id, (int) $historial[1]->user_id);
    }

    public function test_el_expediente_separa_los_estados_y_reserva_el_detalle_tecnico(): void
    {
        $c = $this->componente('alfa', ['datos_descubiertos' => ['slug' => 'addon-alfa']]);
        DevctlComponentHistory::create([
            'component_id' => $c->id, 'evento' => 'actualizado', 'origen' => 'descubrimiento',
            'cambios' => ['ruta' => ['vieja', 'nueva'], 'nombre' => ['A', 'Alfa']],
        ]);

        $this->actingAs($this->usuario('view'));
        $r = $this->getJson(self::BASE . "/componentes/{$c->id}")->assertOk();
        $r->assertJsonPath('tecnico', null)->assertJsonPath('puede.revisar', false)
            ->assertJsonPath('componente.estado_desarrollo', 'sin_informacion')
            ->assertJsonPath('componente.estado_operativo', 'sin_informacion')
            ->assertJsonPath('componente.estado_auditoria', 'sin_informacion')
            ->assertJsonPath('componente.responsable_tecnico', null)
            ->assertJsonPath('componente.entornos', null)
            ->assertJsonPath('vinculos.confirmado', 0);
        $this->assertSame(['nombre'], array_keys($r->json('historial.0.cambios')));
        $this->assertStringNotContainsString('app/Modules', $r->getContent());

        $this->actingAs($this->usuario('view', 'tecnico'));
        $r = $this->getJson(self::BASE . "/componentes/{$c->id}")->assertOk();
        $r->assertJsonPath('tecnico.ruta', 'app/Modules/Addons/alfa');
        $this->assertArrayHasKey('ruta', $r->json('historial.0.cambios'));

        $this->getJson(self::BASE . '/componentes/999999999')->assertNotFound();
    }

    public function test_vincular_y_desvincular_sin_tocar_el_item_ni_borrar_el_vinculo(): void
    {
        $c = $this->componente('alfa');
        $item = $this->item('Prueba de vínculo de control');
        $antes = (array) DB::table('roadmap_items')->where('id', $item->id)->first();

        $this->actingAs($this->usuario('view'));
        $this->postJson($this->urlVincular($c), ['item_id' => $item->id, 'estado' => 'confirmado'])->assertForbidden();

        $this->actingAs($this->usuario('view', 'inventario'));
        $this->postJson($this->urlVincular($c), ['item_id' => $item->id, 'estado' => 'rechazado'])->assertStatus(422);
        $this->postJson($this->urlVincular($c), ['item_id' => 999999999, 'estado' => 'confirmado'])->assertStatus(422);
        $this->postJson($this->urlVincular($c), ['item_id' => $item->id, 'estado' => 'sugerido'])->assertStatus(422);

        $this->postJson($this->urlVincular($c), ['item_id' => $item->id, 'estado' => 'confirmado'])
            ->assertOk()->assertJsonPath('cambio', true);
        $this->postJson($this->urlVincular($c), ['item_id' => $item->id, 'estado' => 'confirmado'])
            ->assertOk()->assertJsonPath('cambio', false);
        $this->getJson(self::BASE . "/componentes/{$c->id}/items")
            ->assertJsonPath('paginacion.total', 1)->assertJsonPath('items.0.id', $item->id);

        $this->postJson($this->urlVincular($c), ['item_id' => $item->id, 'estado' => 'rechazado'])->assertOk();
        $this->getJson(self::BASE . "/componentes/{$c->id}/items")->assertJsonPath('paginacion.total', 0);
        $this->getJson(self::BASE . "/componentes/{$c->id}/items?estado=rechazado")->assertJsonPath('paginacion.total', 1);

        $this->assertSame(1, DB::table('devctl_component_items')->where('component_id', $c->id)->count());
        $this->assertSame(2, DevctlComponentHistory::where('component_id', $c->id)->where('evento', 'vinculo')->count());
        $this->assertSame($antes, (array) DB::table('roadmap_items')->where('id', $item->id)->first());
        // Vincular no es revisar el componente.
        $this->assertNull($c->fresh()->revisado_at);
    }

    public function test_el_descubrimiento_no_vuelve_a_sugerir_un_vinculo_desvinculado(): void
    {
        $c = $this->componente('core-dashboard', ['ruta' => 'app/Modules/Core/Dashboard']);
        $item = $this->item('Prueba de desvinculación persistente');
        DB::table('roadmap_items')->where('id', $item->id)->update(['modulo_slug' => 'core-dashboard']);
        DB::table('devctl_component_items')->insert([
            'component_id' => $c->id, 'roadmap_item_id' => $item->id, 'estado' => 'rechazado',
        ]);

        $plan = app(DescubridorComponentes::class)->planear();

        $this->assertNotContains(
            ['clave' => 'core-dashboard', 'roadmap_item_id' => $item->id],
            $plan['vinculos']
        );
    }

    public function test_el_buscador_de_items_va_por_numero_o_titulo(): void
    {
        $item = $this->item('Zzyzx buscador de control');
        $this->actingAs($this->usuario('view', 'inventario'));

        $this->getJson(self::BASE . "/inventario/items-buscar?q=%23{$item->id}")->assertJsonPath('items.0.id', $item->id);
        $this->getJson(self::BASE . '/inventario/items-buscar?q=Zzyzx')->assertJsonPath('items.0.id', $item->id);
        $this->getJson(self::BASE . '/inventario/items-buscar?q=Zz')->assertJsonPath('items', []);
        $this->assertArrayNotHasKey('log', $this->getJson(self::BASE . '/inventario/items-buscar?q=Zzyzx')->json('items.0'));
    }
}
