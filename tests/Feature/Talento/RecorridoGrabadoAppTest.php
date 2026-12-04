<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Support\TrazaRecorrido;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\CreatesApplication;

/**
 * Ruta grabada en la app con sus paradas (#1313), el aviso de ubicación (#1314) y lo que se hace sin señal y
 * sube después: reintentos que no duplican (X-Idempotencia) y la hora real del teléfono (X-Hecho-En).
 * Datos sintéticos; correr SOLO por nombre (megaisp_test, transacción que se deshace).
 */
class RecorridoGrabadoAppTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, FotoDePinDePrueba;

    private int $tecnicoId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        User::find($id)->assignRole(Role::findByName('TECNICO_PLANTA', 'web'));
        DB::table('talento_colaboradores')->insert([
            'user_id' => $id, 'type' => 'interno', 'status' => 'active', 'department' => 'Planta externa',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->tecnicoId = $id;
        Sanctum::actingAs(User::find($id));
    }

    /** Camina hacia el norte ~1.4 m/s: un punto cada 5 s desde $t0, $n puntos, desde $lat. */
    private function caminar(float $lat, int $t0, int $n): array
    {
        return array_map(fn ($i) => [$lat + $i * 0.0000630, -99.0900, $t0 + $i * 5, 5], range(0, $n - 1));
    }

    /** Quieto en un lugar con temblor de GPS de pocos metros. */
    private function quieto(float $lat, int $t0, int $segundos): array
    {
        return array_map(fn ($i) => [$lat + (($i % 3) - 1) * 0.00003, -99.0900 + (($i % 2) * 0.00002), $t0 + $i * 20, 8], range(0, intdiv($segundos, 20)));
    }

    public function test_las_paradas_son_de_mas_de_cuatro_minutos_aunque_la_app_no_grabe_un_rato(): void
    {
        $t = 1_800_000_000;
        $puntos = [
            ...$this->caminar(19.70, $t, 60),                          // 5 min caminando
            ...$this->quieto(19.70378, $t + 300, 300),                 // 5 min parado: parada
            ...$this->caminar(19.70400, $t + 620, 60),
            ...$this->quieto(19.70760, $t + 920, 120),                 // 2 min: no es parada
            ...$this->caminar(19.70762, $t + 1060, 40),
            [19.71040, -99.0900, $t + 1300, 6], [19.71041, -99.0900, $t + 1900, 6], // 10 min sin grabar en el mismo lugar
        ];
        $paradas = TrazaRecorrido::paradas($puntos, 30, 240);

        $this->assertCount(2, $paradas);
        $this->assertSame([5, 10], array_column($paradas, 'minutos'));
        $this->assertEqualsWithDelta($t + 300, $paradas[0]['desde'], 30, 'Empieza al detenerse.');
    }

    public function test_la_ruta_sube_por_tandas_sin_duplicar_y_se_envia_sin_pines(): void
    {
        $carpeta = $this->postJson('/talento/api/carpetas', ['titulo' => 'Troncal norte'])->assertCreated()->json('carpeta.id');
        $t = now()->subMinutes(30)->timestamp;
        $tanda1 = [...$this->caminar(19.70, $t, 60), ...$this->quieto(19.70378, $t + 300, 300)];
        $tanda2 = [...array_slice($tanda1, -3), ...$this->caminar(19.70380, $t + 620, 60), [19.7, -99.09, $t + 700, 400]];

        $this->postJson("/talento/api/carpetas/{$carpeta}/puntos", ['puntos' => $tanda1, 'grabando' => true])
            ->assertOk()->assertJsonPath('paradas', 1);
        $r = $this->postJson("/talento/api/carpetas/{$carpeta}/puntos", ['puntos' => $tanda2, 'grabando' => false])->assertOk();
        $this->assertSame(count($tanda1) + 60, $r->json('puntos'), 'Los repetidos y el de mala precisión no se guardan.');
        $this->assertGreaterThan(700, $r->json('distancia_m'));
        $this->assertLessThan(1000, $r->json('distancia_m'), 'El temblor de estar parado no suma metros.');

        $lista = collect($this->getJson('/talento/api/carpetas')->assertOk()->json('carpetas'))->firstWhere('id', $carpeta);
        $this->assertSame('terminada', $lista['grabacion']);
        $this->assertCount(1, $lista['paradas']);
        $this->assertNotEmpty($lista['ruta']);

        $this->postJson("/talento/api/carpetas/{$carpeta}/enviar")->assertOk()->assertJsonPath('carpeta.estado', 'enviado');
        $rec = DB::table('talento_recorridos')->find($carpeta);
        $this->assertSame(date('Y-m-d H:i', $t), substr((string) $rec->iniciado_at, 0, 16), 'Empieza en el primer punto.');

        // La última tanda puede llegar después de enviar (subió tarde por falta de señal).
        $this->postJson("/talento/api/carpetas/{$carpeta}/puntos", ['puntos' => [[19.71, -99.09, $t + 1000, 5]], 'grabando' => false])->assertOk();
    }

    public function test_un_reintento_con_la_misma_llave_no_crea_otra_carpeta(): void
    {
        $llave = (string) Str::uuid();
        $antes = DB::table('talento_recorridos')->count();
        $a = $this->postJson('/talento/api/carpetas', ['titulo' => 'Sin señal'], ['X-Idempotencia' => $llave])->assertCreated();
        $b = $this->postJson('/talento/api/carpetas', ['titulo' => 'Sin señal'], ['X-Idempotencia' => $llave])->assertCreated()
            ->assertHeader('X-Idempotencia-Usada', '1');

        $this->assertSame($a->json('carpeta.id'), $b->json('carpeta.id'));
        $this->assertSame($antes + 1, DB::table('talento_recorridos')->count());
        $this->postJson('/talento/api/carpetas', ['titulo' => 'Otra'], ['X-Idempotencia' => (string) Str::uuid()])->assertCreated();
        $this->assertSame($antes + 2, DB::table('talento_recorridos')->count());
    }

    public function test_lo_hecho_sin_senal_guarda_la_hora_del_telefono(): void
    {
        $categoria = DB::table('talento_hallazgo_categorias')->insertGetId([
            'nombre' => 'Sintética ' . Str::random(6), 'severidad_sugerida' => 'media', 'activo' => true, 'orden' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $hace2h = now()->subHours(2)->startOfMinute();
        $carpeta = $this->postJson('/talento/api/carpetas', [], ['X-Hecho-En' => $hace2h->toIso8601String()])->json('carpeta');
        $this->assertStringContainsString($hace2h->format('d/m H:i'), $carpeta['titulo']);

        $pin = $this->postJson("/talento/api/carpetas/{$carpeta['id']}/pines", [
            'lat' => 19.73, 'lng' => -99.09, 'categoria_id' => $categoria, 'descripcion' => 'Poste caído', 'foto' => $this->fotoDePin(),
        ], ['X-Hecho-En' => $hace2h->toIso8601String()])->assertCreated()->json('pin_id');
        $this->assertSame($hace2h->format('Y-m-d H:i'), substr((string) DB::table('talento_hallazgos')->where('id', $pin)->value('capturado_at'), 0, 16));

        // Una hora del futuro o de hace semanas no se toma.
        $pin2 = $this->postJson("/talento/api/carpetas/{$carpeta['id']}/pines", [
            'lat' => 19.73, 'lng' => -99.09, 'categoria_id' => $categoria, 'descripcion' => 'Otro poste', 'foto' => $this->fotoDePin(),
        ], ['X-Hecho-En' => now()->addHours(3)->toIso8601String()])->json('pin_id');
        $this->assertLessThan(120, abs(strtotime((string) DB::table('talento_hallazgos')->where('id', $pin2)->value('capturado_at')) - time()));

        // Entrada marcada sin señal hace 40 minutos: queda con esa hora y señalada para el supervisor.
        $entrada = now()->subMinutes(40)->startOfMinute();
        $id = $this->postJson('/talento/api/asistencia/checkin', ['lat' => 19.73, 'lng' => -99.09, 'client_uuid' => (string) Str::uuid()], ['X-Hecho-En' => $entrada->toIso8601String()])
            ->assertCreated()->json('id');
        $fila = DB::table('talento_attendances')->find($id);
        $this->assertSame($entrada->format('Y-m-d H:i'), substr((string) $fila->check_in_at, 0, 16));
        $this->assertTrue((bool) $fila->check_in_flagged);
        $this->assertStringContainsString('Marcada sin señal a las ' . $entrada->format('H:i'), $fila->check_in_flag_reason);
    }

    public function test_el_aviso_de_ubicacion_queda_aceptado(): void
    {
        $this->getJson('/talento/api/me')->assertOk()->assertJsonPath('aviso_ubicacion.aceptado', false);
        $this->postJson('/talento/api/aviso-ubicacion', ['version' => 1])->assertOk();
        $this->postJson('/talento/api/aviso-ubicacion', ['version' => 1])->assertOk();
        $this->getJson('/talento/api/me')->assertJsonPath('aviso_ubicacion.aceptado', true);
        $this->assertSame(1, DB::table('talento_avisos_ubicacion')->where('user_id', $this->tecnicoId)->count());
    }
}
