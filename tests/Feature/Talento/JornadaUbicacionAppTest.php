<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 28-nov-2026 (David): desde «Iniciar mi día» el teléfono manda su ubicación y el encargado ve en el mapa de la app
 * dónde va su gente. Sin el día abierto no se guarda nada y el teléfono deja de mandar; el encargado solo ve a su
 * gente. 22-dic-2026 (David): administración ve a todos («Trabajadores activos»); quien no es administración y no
 * tiene a nadie a cargo no ve a nadie, aunque tenga permisos de Talento. Datos sintéticos en una transacción.
 */
class JornadaUbicacionAppTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function colaborador(string $nombre, ?TalentoColaborador $encargado = null): TalentoColaborador
    {
        $userId = DB::table('users')->insertGetId([
            'name' => $nombre, 'father_last_name' => 'Sintético', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'jornada_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::query()->forceCreate([
            'user_id' => $userId, 'type' => 'interno', 'status' => 'active', 'department' => 'Planta externa',
            'supervisor_id' => $encargado?->id,
        ]);
    }

    private function iniciaSuDia(TalentoColaborador $c, string $haceCuanto = '-1 hour', float $lat = 19.70, float $lng = -99.10): int
    {
        return DB::table('talento_attendances')->insertGetId([
            'colaborador_id' => $c->id, 'check_in_at' => now()->modify($haceCuanto), 'check_in_lat' => $lat, 'check_in_lng' => $lng,
            'check_in_location_source' => 'gps', 'day_type' => 'worked', 'status' => 'open',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function como(TalentoColaborador $c): void
    {
        Sanctum::actingAs(User::find($c->user_id));
    }

    private function manda(array $puntos)
    {
        return $this->postJson('/talento/api/asistencia/ubicacion', ['puntos' => $puntos])->assertOk();
    }

    public function test_sin_iniciar_su_dia_no_se_guarda_y_el_telefono_deja_de_mandar(): void
    {
        $tec = $this->colaborador('Tecnico');
        $this->como($tec);

        $this->manda([['lat' => 19.7, 'lng' => -99.1]])->assertExactJson(['abierta' => false, 'guardados' => 0]);
        $this->assertSame(0, DB::table('talento_location_pings')->where('colaborador_id', $tec->id)->count());

        // Con su día iniciado se guarda; un punto de antes de la entrada no.
        $dia = $this->iniciaSuDia($tec);
        $this->manda([
            ['lat' => 19.71, 'lng' => -99.11, 'precision' => 8, 't' => now()->subMinutes(10)->timestamp, 'bateria' => 80],
            ['lat' => 19.72, 'lng' => -99.12, 't' => now()->subMinute()->timestamp],
            ['lat' => 19.60, 'lng' => -99.00, 't' => now()->subHours(3)->timestamp],
        ])->assertExactJson(['abierta' => true, 'guardados' => 2]);
        $this->assertSame(2, DB::table('talento_location_pings')->where('attendance_id', $dia)->count());

        // Terminó su día (aunque haya sido desde otro lado): ya no se guarda.
        DB::table('talento_attendances')->where('id', $dia)->update(['check_out_at' => now(), 'status' => 'closed']);
        $this->manda([['lat' => 19.73, 'lng' => -99.13]])->assertJsonPath('abierta', false);
        $this->assertSame(2, DB::table('talento_location_pings')->where('attendance_id', $dia)->count());
    }

    public function test_el_encargado_ve_donde_va_su_gente_y_nadie_mas(): void
    {
        $jefe = $this->colaborador('Jefe');
        $uno = $this->colaborador('Tecnico', $jefe);
        $manuel = $this->colaborador('Manuel', $jefe);
        $otro = $this->colaborador('Otro');
        $this->iniciaSuDia($otro);
        $this->iniciaSuDia($manuel, '-30 minutes', 19.65, -99.05);
        $this->iniciaSuDia($uno);
        $this->como($uno);
        $this->manda([['lat' => 19.72, 'lng' => -99.12, 'bateria' => 55, 't' => now()->subMinutes(2)->timestamp]]);

        $this->como($jefe);
        $gente = collect($this->getJson('/talento/api/equipo/ubicaciones')->assertOk()->json('gente'))->keyBy('colaborador_id');
        $this->assertEqualsCanonicalizing([$uno->id, $manuel->id], $gente->keys()->all(), 'Solo su gente');
        $this->assertSame(['Tecnico Sintético', 19.72, -99.12, 55, 'gps'], [
            $gente[$uno->id]['nombre'], $gente[$uno->id]['lat'], $gente[$uno->id]['lng'], $gente[$uno->id]['bateria'], $gente[$uno->id]['fuente'],
        ]);
        // Manuel todavía no manda puntos: sale donde marcó su entrada.
        $this->assertSame([19.65, -99.05, 'entrada'], [$gente[$manuel->id]['lat'], $gente[$manuel->id]['lng'], $gente[$manuel->id]['fuente']]);
        $this->assertTrue($this->getJson('/talento/api/me')->assertOk()->json('ve_gente'));
        $this->assertSame('Mi gente', $this->getJson('/talento/api/me')->json('gente_titulo'));

        // Un técnico sin gente a su cargo no ve a nadie.
        $this->como($otro);
        $this->assertSame([], $this->getJson('/talento/api/equipo/ubicaciones')->assertOk()->json('gente'));
        $this->assertFalse($this->getJson('/talento/api/me')->assertOk()->json('ve_gente'));
    }

    public function test_administracion_ve_a_todos_los_activos_y_no_sale_una_entrada_vieja_sin_salida(): void
    {
        $admin = $this->colaborador('Admin');
        User::find($admin->user_id)->assignRole(Role::firstOrCreate(['name' => 'Administrador', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $a = $this->colaborador('Ana');
        $b = $this->colaborador('Beto');
        $this->iniciaSuDia($a);
        $this->iniciaSuDia($b, '-30 hours'); // no marcó su salida ayer

        $this->como($admin);
        $ids = collect($this->getJson('/talento/api/equipo/ubicaciones')->assertOk()->json('gente'))->pluck('colaborador_id');
        $this->assertContains($a->id, $ids);
        $this->assertNotContains($b->id, $ids);
        $this->assertNotContains($admin->id, $ids);
        $yo = $this->getJson('/talento/api/me')->assertOk();
        $this->assertTrue($yo->json('ve_gente'));
        $this->assertSame(['Trabajadores activos', 'Activos'], [$yo->json('gente_titulo'), $yo->json('gente_etiqueta')]);
    }

    /** 22-dic-2026: los permisos de Talento ya no dan la vista de todos; sin nadie a cargo no hay «Mi gente». */
    public function test_con_permisos_de_talento_pero_sin_ser_administracion_solo_ve_a_su_gente(): void
    {
        $rh = $this->colaborador('Recursos');
        foreach (['talento.employees.view', 'talento.attendance.manage'] as $permiso) {
            User::find($rh->user_id)->givePermissionTo(Permission::findOrCreate($permiso, 'web'));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $ajeno = $this->colaborador('Ajeno');
        $this->iniciaSuDia($ajeno);

        $this->como($rh);
        $this->assertSame([], $this->getJson('/talento/api/equipo/ubicaciones')->assertOk()->json('gente'));
        $this->assertFalse($this->getJson('/talento/api/me')->assertOk()->json('ve_gente'));

        $suyo = $this->colaborador('Suyo', $rh);
        $this->iniciaSuDia($suyo);
        $ids = collect($this->getJson('/talento/api/equipo/ubicaciones')->assertOk()->json('gente'))->pluck('colaborador_id')->all();
        $this->assertSame([$suyo->id], $ids);
        $this->assertTrue($this->getJson('/talento/api/me')->assertOk()->json('ve_gente'));
    }
}
