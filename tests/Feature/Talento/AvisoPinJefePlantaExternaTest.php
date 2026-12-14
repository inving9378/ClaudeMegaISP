<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 14-dic-2026 (David): cada pin de planta externa le avisa a quien está al frente del área (el supervisor de Planta
 * externa, sea quien sea; si cambia, al nuevo), que es quien saca las órdenes. Lo ve desde que se crea, sin esperar a
 * que se envíe la carpeta. El aviso lo arma la app 1.62 con GET /talento/api/avisos → pines. Datos sintéticos.
 */
class AvisoPinJefePlantaExternaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, FotoDePinDePrueba;

    private TalentoArea $area;

    private TalentoColaborador $jefe;

    private TalentoColaborador $tecnico;

    private int $categoriaId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->categoriaId = (int) DB::table('talento_hallazgo_categorias')->insertGetId([
            'nombre' => 'Categoría sintética ' . Str::random(5), 'severidad_sugerida' => 'alta', 'activo' => true, 'orden' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->area = TalentoArea::activas()->get()->first(fn ($a) => Str::lower(Str::ascii($a->nombre)) === 'planta externa')
            ?? TalentoArea::query()->forceCreate(['nombre' => 'Planta externa', 'active' => true]);
        // Al frente del área: sin ningún permiso propio; el observer le da el de revisar pines.
        $this->jefe = $this->colaborador();
        $this->area->update(['supervisor_colaborador_id' => $this->jefe->id]);
        $this->tecnico = $this->colaborador(['talento_area_id' => $this->area->id]);
    }

    private function colaborador(array $datos = []): TalentoColaborador
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::query()->forceCreate(array_merge(['user_id' => $userId, 'type' => 'interno', 'status' => 'active'], $datos));
    }

    private function user(TalentoColaborador $c): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return User::find($c->user_id);
    }

    /** El técnico crea su carpeta y pone un pin por la app. @return array{0: int, 1: int} [carpeta, pin] */
    private function pinDe(TalentoColaborador $quien): array
    {
        Sanctum::actingAs($this->user($quien));
        $carpeta = $this->postJson('/talento/api/carpetas', ['titulo' => 'Troncal sintética'])->assertCreated()->json('carpeta.id');
        $pin = $this->post("/talento/api/carpetas/{$carpeta}/pines", [
            'lat' => 19.7301, 'lng' => -99.0902, 'categoria_id' => $this->categoriaId, 'descripcion' => 'Caja caída en el poste',
            'foto' => $this->fotoDePin(),
        ], ['Accept' => 'application/json'])->assertCreated()->json('pin_id');

        return [(int) $carpeta, (int) $pin];
    }

    private function avisos(TalentoColaborador $quien)
    {
        Sanctum::actingAs($this->user($quien));

        return collect($this->getJson('/talento/api/avisos')->assertOk()->json('pines'));
    }

    public function test_el_pin_nuevo_le_avisa_al_que_esta_al_frente_y_no_a_los_demas(): void
    {
        $this->assertTrue($this->user($this->jefe)->hasPermissionTo('talento.recorridos.manage'), 'Al quedar al frente recibe el permiso.');
        // Otro administrador con el permiso, que no está al frente ni es jefe directo del técnico.
        $otro = $this->colaborador();
        $this->user($otro)->givePermissionTo('talento.recorridos.manage');

        [, $pin] = $this->pinDe($this->tecnico);

        $aviso = $this->avisos($this->jefe)->firstWhere('id', $pin);
        $this->assertNotNull($aviso, 'Al que está al frente le llega el pin.');
        $this->assertStringStartsWith('Sintético', $aviso['quien']);
        $this->assertStringStartsWith('Categoría sintética', $aviso['categoria']);
        $this->assertSame('Troncal sintética', $aviso['carpeta']);
        $this->assertFalse($this->avisos($otro)->contains('id', $pin), 'No a todos los que tienen el permiso.');
        $this->assertFalse($this->avisos($this->tecnico)->contains('id', $pin), 'Ni a quien lo puso.');

        // Lo ve y lo revisa desde que se crea, sin que se envíe la carpeta.
        Sanctum::actingAs($this->user($this->jefe));
        $this->assertTrue(collect($this->getJson('/talento/api/pines/por-revisar')->assertOk()->json('pines'))->contains('id', $pin));
        $me = $this->getJson('/talento/api/me')->assertOk();
        $this->assertTrue($me->json('puede_revisar_pines'));
        $this->assertGreaterThanOrEqual(1, $me->json('pines_por_revisar'));
    }

    /** «Si mañana se va, debe seguir todo funcionando igual»: el nuevo supervisor del área recibe todo, sin tocar nada más. */
    public function test_si_cambia_el_que_esta_al_frente_el_nuevo_recibe_los_avisos_y_puede_revisar(): void
    {
        $anterior = $this->jefe;
        $nuevo = $this->colaborador();
        $this->assertFalse($this->user($nuevo)->hasPermissionTo('talento.recorridos.manage'));
        $this->area->refresh()->update(['supervisor_colaborador_id' => $nuevo->id]);

        $this->assertTrue($this->user($nuevo)->hasPermissionTo('talento.recorridos.manage'));
        [, $pin] = $this->pinDe($this->tecnico);

        $this->assertTrue($this->avisos($nuevo)->contains('id', $pin));
        $this->assertFalse($this->avisos($anterior)->contains('id', $pin), 'El anterior ya no está al frente.');
        Sanctum::actingAs($this->user($nuevo));
        $this->postJson("/talento/api/pines/{$pin}/hecho")->assertOk();
        $this->assertSame('hecho', DB::table('talento_hallazgos')->where('id', $pin)->value('estado'));
    }

    public function test_al_jefe_directo_le_llega_solo_si_revisa_pines(): void
    {
        $directo = $this->colaborador();
        $this->tecnico->forceFill(['supervisor_id' => $directo->id])->save();

        [, $pin] = $this->pinDe($this->tecnico);
        $this->assertFalse($this->avisos($directo)->contains('id', $pin), 'Sin el permiso de revisar pines, no.');

        $this->user($directo)->givePermissionTo('talento.recorridos.manage');
        $this->assertTrue($this->avisos($directo)->contains('id', $pin));
    }

    public function test_su_propio_pin_y_los_de_carpetas_archivadas_no_le_avisan(): void
    {
        [, $suyo] = $this->pinDe($this->jefe);
        [$carpeta, $archivado] = $this->pinDe($this->tecnico);
        Sanctum::actingAs($this->user($this->tecnico));
        $this->postJson("/talento/api/carpetas/{$carpeta}/archivar")->assertOk();

        $avisos = $this->avisos($this->jefe);
        $this->assertFalse($avisos->contains('id', $suyo));
        $this->assertFalse($avisos->contains('id', $archivado));
        $porRevisar = collect($this->getJson('/talento/api/pines/por-revisar')->assertOk()->json('pines'));
        $this->assertFalse($porRevisar->contains('id', $suyo), 'Los suyos sin enviar los ve en sus carpetas.');
        $this->assertFalse($porRevisar->contains('id', $archivado));
    }

    public function test_si_ya_reviso_todos_los_pines_al_enviar_la_carpeta_queda_evaluada(): void
    {
        [$carpeta, $pin] = $this->pinDe($this->tecnico);
        Sanctum::actingAs($this->user($this->jefe));
        $this->postJson("/talento/api/pines/{$pin}/hecho")->assertOk();
        $this->assertSame('borrador', DB::table('talento_recorridos')->where('id', $carpeta)->value('estado'));

        Sanctum::actingAs($this->user($this->tecnico));
        $this->deleteJson("/talento/api/carpetas/{$carpeta}/pines/{$pin}")->assertStatus(422);
        $this->postJson("/talento/api/carpetas/{$carpeta}/enviar")->assertOk();
        $r = DB::table('talento_recorridos')->find($carpeta);
        $this->assertSame(['evaluado', $this->jefe->user_id], [$r->estado, (int) $r->evaluado_por]);
    }
}
