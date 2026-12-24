<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 24-dic-2026: con el permiso de marcar se podía mandar la ubicación de otra persona, y el buscador de Asistencia no
 * buscaba. Datos sintéticos.
 */
class AsistenciaPropiaYBuscadorTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function persona(array $permisos = [], string $nombre = 'Sintético', ?string $apellido = null): TalentoColaborador
    {
        $id = DB::table('users')->insertGetId([
            'name' => $nombre, 'father_last_name' => $apellido ?? Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        User::find($id)->givePermissionTo($permisos);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return TalentoColaborador::query()->forceCreate(['user_id' => $id, 'type' => 'interno', 'status' => 'active']);
    }

    private function marca(TalentoColaborador $c): int
    {
        return DB::table('talento_attendances')->insertGetId(['colaborador_id' => $c->id, 'check_in_at' => now()->subHour(), 'check_in_lat' => 1,
            'check_in_lng' => 1, 'day_type' => 'worked', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_cada_quien_manda_solo_su_ubicacion(): void
    {
        $yo   = $this->persona(['talento.attendance.checkin']);
        $otro = $this->persona();
        $this->marca($yo);
        $marcaDeOtro = $this->marca($otro);
        $ping = fn (TalentoColaborador $c) => $this->postJson('/talento/api/asistencia/ping', ['colaborador_id' => $c->id, 'latitude' => 1, 'longitude' => 1]);

        $this->actingAs(User::find($yo->user_id));
        $ping($otro)->assertForbidden();
        $this->assertSame(0, DB::table('talento_location_pings')->where('attendance_id', $marcaDeOtro)->count());
        $ping($yo)->assertOk()->assertJsonPath('stored', true);
        // La entrada y la salida por esta vía ya eran solo de quien gestiona asistencias.
        $this->postJson('/talento/api/asistencia/check-in', ['colaborador_id' => $otro->id, 'latitude' => 1, 'longitude' => 1])->assertForbidden();
        $this->postJson('/talento/api/asistencia/check-out', ['colaborador_id' => $otro->id])->assertForbidden();

        $this->actingAs(User::find($this->persona(['talento.attendance.checkin', 'talento.attendance.manage'])->user_id));
        $ping($otro)->assertOk()->assertJsonPath('stored', true);
    }

    /** El puesto Mostrador ve la lista de personal, pero de asistencia solo lo suyo y lo de su equipo. */
    public function test_ver_la_lista_de_personal_no_da_la_asistencia_de_todos(): void
    {
        $permisos = ['talento.view', 'talento.attendance.view', 'talento.employees.view', 'talento.location.view'];
        $yo    = $this->persona($permisos);
        $suyo  = $this->persona();
        $suyo->forceFill(['supervisor_id' => $yo->id])->save();
        $ajeno = $this->persona();
        $marcas = collect([$yo, $suyo, $ajeno])->mapWithKeys(fn ($c) => [$c->id => $this->marca($c)]);
        $lista = fn (string $filtro = '') => collect($this->getJson('/talento/api/asistencia?per_page=500' . $filtro)->assertOk()->json('data'))
            ->pluck('colaborador_id')->intersect($marcas->keys())->sort()->values()->all();
        $pestana = fn (TalentoColaborador $c) => $this->get("/talento/colaborador/{$c->id}")->assertOk()->viewData('permisos')['asistencia'];

        $this->actingAs(User::find($yo->user_id));
        $this->assertSame([$yo->id, $suyo->id], $lista());
        $this->assertSame([], $lista("&colaborador_id={$ajeno->id}"));
        foreach ([[$yo, 200], [$suyo, 200], [$ajeno, 403]] as [$c, $codigo]) {
            $this->getJson('/talento/api/asistencia/' . $marcas[$c->id])->assertStatus($codigo);
            $this->getJson("/talento/api/asistencia/ausencias?colaborador_id={$c->id}")->assertStatus($codigo);
            $this->getJson("/talento/api/asistencia/semanas?colaborador_id={$c->id}")->assertStatus($codigo);
            $this->assertSame($codigo === 200, $pestana($c));
        }
        // El mapa en vivo no cambia: con él se ubica a los técnicos.
        $this->assertContains($ajeno->id, collect($this->getJson('/talento/api/ubicacion/en-vivo')->assertOk()->json())->pluck('colaborador_id'));

        $this->actingAs(User::find($this->persona([...$permisos, 'talento.attendance.manage'])->user_id));
        $this->assertSame($marcas->keys()->sort()->values()->all(), $lista());
        $this->getJson('/talento/api/asistencia/' . $marcas[$ajeno->id])->assertOk();
        $this->assertTrue($pestana($ajeno));
    }

    public function test_en_la_app_tampoco(): void
    {
        $yo    = $this->persona(['talento.attendance.view', 'talento.employees.view']);
        $ajeno = $this->persona();
        $this->marca($yo);
        $this->marca($ajeno);
        $historial = fn (int $id) => $this->getJson("/talento/api/portal/asistencia?colaborador_id={$id}");

        \Laravel\Sanctum\Sanctum::actingAs(User::find($yo->user_id), ['*']);
        $historial($ajeno->id)->assertForbidden();
        $this->assertCount(1, $historial($yo->id)->assertOk()->json('historial'));

        \Laravel\Sanctum\Sanctum::actingAs(User::find($this->persona(['talento.attendance.manage'])->user_id), ['*']);
        $this->assertCount(1, $historial($ajeno->id)->assertOk()->json('historial'));
    }

    public function test_el_buscador_encuentra_por_nombre_apellido_o_usuario(): void
    {
        $uno = $this->persona([], 'Zutana', 'Qwertiana');
        $dos = $this->persona([], 'Zutana', 'Asdfgiana');
        $this->marca($uno);
        $this->marca($dos);
        $this->actingAs(User::find($this->persona(['talento.attendance.view', 'talento.attendance.manage'])->user_id));
        $busca = fn (string $t) => collect($this->getJson('/talento/api/asistencia?search=' . urlencode($t))->assertOk()->json('data'))
            ->pluck('colaborador_id')->sort()->values()->all();

        $this->assertSame([$uno->id, $dos->id], $busca('zutana'));
        $this->assertSame([$uno->id], $busca('zutana qwerti'));
        $this->assertSame([$dos->id], $busca(User::find($dos->user_id)->login_user));
        $this->assertSame([], $busca('zutana%iana'));
    }
}
