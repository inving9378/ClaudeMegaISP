<?php

namespace Tests\Feature\CobranzaBlaster;

use App\Modules\Addons\CobranzaBlaster\Jobs\BlastCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Jobs\ProbarCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamada;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;
use Tests\Feature\CobranzaBlaster\Apoyo\AmiFalso;
use Tests\Feature\CobranzaBlaster\Apoyo\CampanasDePrueba;
use Tests\Feature\CobranzaBlaster\Apoyo\VozFalsa;

/**
 * 12-dic (decisión de Irving): una llamada contestada sigue ocupando un canal de la troncal mientras no
 * cuelgue. Antes solo contaban las «marcando» y la pasada siguiente volvía a marcar hasta el tope.
 */
class CanalesEnUsoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, CampanasDePrueba;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararCampanas();
    }

    /** Una contestada de otra campaña, marcada hace $minutos; con $colgo, con su HANGUP en la bitácora. */
    private function contestada(int $minutos, bool $colgo = false, string $uid = ''): int
    {
        $otra = $this->campana(['nombre' => 'Otra campaña', 'estado' => 'pausada']);
        $id = $this->llamada($otra, $this->cliente('0000000090'), '0000000090', [
            'estado' => 'contestada', 'intentos' => 1, 'ultimo_intento_at' => now()->subMinutes($minutos),
            'ami_uniqueid' => $uid ?: 'cob-' . mt_rand(1000, 9999) . '-1',
        ]);
        if ($colgo) {
            $this->evento($id, 'HANGUP', ['Event' => 'Hangup'], now()->subMinutes(max(0, $minutos - 2)));
        }

        return $id;
    }

    private function pendientes(int $campana, int $cuantas): array
    {
        $ids = [];
        for ($i = 1; $i <= $cuantas; $i++) {
            $tel = sprintf('00000001%02d', $i);
            $ids[] = $this->llamada($campana, $this->cliente($tel), $tel);
        }

        return $ids;
    }

    public function test_una_contestada_que_sigue_en_la_linea_ocupa_un_canal(): void
    {
        $campana = $this->campana(['max_canales_simultaneos' => 3]);
        $this->pendientes($campana, 4);
        $this->contestada(5);                 // sigue hablando: ocupa canal
        $this->contestada(8, colgo: true);    // ya colgó: no
        $this->contestada(CobranzaLlamada::MINUTOS_MAX_EN_LINEA + 30);   // hace más de una hora y sin noticia: ya no cuenta

        $this->assertSame(1, CobranzaLlamada::canalesEnUso());

        $ami = new AmiFalso();
        (new BlastCampanaJob($campana))->handle($ami, new VozFalsa());

        $this->assertCount(2, $ami->marcadas, 'tope 3 menos la que sigue en la línea');
    }

    public function test_el_sandbox_cuenta_los_canales_igual(): void
    {
        $campana = $this->campana(['max_canales_simultaneos' => 1, 'estado' => 'borrador']);
        $this->contestada(3);
        $prueba = DB::table('cobranza_llamadas')->insertGetId([
            'campana_id' => $campana, 'prueba' => 1, 'telefono' => '0000000009', 'intentos' => 0,
            'estado' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $ami = new AmiFalso();

        (new ProbarCampanaJob($campana, [$prueba]))->handle($ami, new VozFalsa());

        $this->assertSame([], $ami->marcadas, 'el único canal lo ocupa la contestada');
        $this->assertSame(['pendiente'], $this->estados([$prueba]), 'espera un canal libre');
    }

    public function test_si_el_cdr_dice_que_colgo_se_libera_el_canal(): void
    {
        // El listener se reinició a media llamada y no se enteró del Hangup: el CDR ya lo dice.
        $uid = 'cob-777001-1';
        $sigue = $this->contestada(5, uid: 'cob-777002-1');
        $colgo = $this->contestada(5, uid: $uid);
        $this->cdrDePrueba([['uniqueid' => $uid, 'disposition' => 'ANSWERED', 'duration' => 120, 'billsec' => 110]]);
        $this->assertSame(2, CobranzaLlamada::canalesEnUso());

        BlastCampanaJob::recuperarSinNoticias();

        $this->assertSame(1, CobranzaLlamada::canalesEnUso());
        $this->assertTrue(DB::table('cobranza_llamada_eventos')->where('llamada_id', $colgo)->where('evento', 'HANGUP')->exists());
        $this->assertFalse(DB::table('cobranza_llamada_eventos')->where('llamada_id', $sigue)->where('evento', 'HANGUP')->exists());
        $this->assertSame(['contestada', 'contestada'], $this->estados([$sigue, $colgo]), 'siguen contestadas');
    }

    public function test_una_marcando_que_el_cdr_resuelve_como_contestada_no_queda_ocupando_canal(): void
    {
        $campana = $this->campana();
        $uid = 'cob-777003-1';
        $id = $this->llamada($campana, $this->cliente('0000000070'), '0000000070', [
            'estado' => 'marcando', 'intentos' => 1, 'ultimo_intento_at' => now()->subMinutes(3), 'ami_uniqueid' => $uid,
        ]);
        $this->cdrDePrueba([['uniqueid' => $uid, 'disposition' => 'ANSWERED', 'duration' => 60, 'billsec' => 50]]);

        BlastCampanaJob::recuperarSinNoticias();

        $this->assertSame(['contestada'], $this->estados([$id]));
        $this->assertSame(0, CobranzaLlamada::canalesEnUso(), 'con CDR ya colgó');
    }

    public function test_en_curso_y_eliminar_cuentan_la_contestada_que_sigue_en_la_linea(): void
    {
        Permission::firstOrCreate(['name' => 'cobranza.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'cobranza.manage', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $u = $this->usuario(['cobranza.view', 'cobranza.manage']);
        $campanaDe = fn (int $llamada) => (int) DB::table('cobranza_llamadas')->where('id', $llamada)->value('campana_id');

        $sigue = $campanaDe($this->contestada(5));
        $colgo = $campanaDe($this->contestada(8, colgo: true));
        $vieja = $campanaDe($this->contestada(CobranzaLlamada::MINUTOS_MAX_EN_LINEA + 30));
        $pausada = $this->campana(['estado' => 'pausada']);
        $this->llamada($pausada, $this->cliente('0000000071'), '0000000071', [
            'estado' => 'marcando', 'intentos' => 1, 'ultimo_intento_at' => now()->subMinute(), 'ami_uniqueid' => 'cob-777004-1',
        ]);

        $this->actingAs($u)->getJson('/cobranza/campanas/kpis')->assertOk()
            ->assertJsonPath('en_curso', 2);   // la que se marca y la contestada que sigue hablando

        $this->actingAs($u)->deleteJson("/cobranza/campanas/{$sigue}")->assertStatus(422);
        $this->assertNull(DB::table('cobranza_campanas')->where('id', $sigue)->value('deleted_at'), 'no se elimina a media llamada');
        $this->actingAs($u)->deleteJson("/cobranza/campanas/{$pausada}")->assertStatus(422);
        $this->actingAs($u)->deleteJson("/cobranza/campanas/{$colgo}")->assertOk();
        $this->actingAs($u)->deleteJson("/cobranza/campanas/{$vieja}")->assertOk();
    }

    public function test_con_los_dos_numeros_no_se_marca_el_otro_mientras_habla(): void
    {
        $campana = $this->campana();
        $cliente = $this->cliente('0000000081', '0000000082');
        $primero = $this->llamada($campana, $cliente, '0000000081', [
            'estado' => 'contestada', 'intentos' => 1, 'ultimo_intento_at' => now()->subMinutes(2), 'ami_uniqueid' => 'cob-777005-1',
        ]);
        $segundo = $this->llamada($campana, $cliente, '0000000082');
        $otro = $this->llamada($campana, $this->cliente('0000000083'), '0000000083');

        $this->assertSame([$otro], BlastCampanaJob::porMarcar($campana, 5)->pluck('id')->all(), 'habla por el primer número');

        $this->evento($primero, 'HANGUP', ['Event' => 'Hangup'], now()->subMinute());
        $this->assertSame([$segundo, $otro], BlastCampanaJob::porMarcar($campana, 5)->pluck('id')->all(), 'ya colgó');
    }

    public function test_a_quien_ya_esta_en_la_linea_no_se_le_marca_desde_otra_campana_ni_por_su_numero(): void
    {
        // Revisión (14-dic): antes solo se veía la misma campaña y el mismo cliente.
        $a = $this->campana(['nombre' => 'Campaña A']);
        $b = $this->campana(['nombre' => 'Campaña B']);
        $x = $this->cliente('0000000071', '0000000075');
        $this->llamada($a, $x, '0000000071', ['estado' => 'marcando', 'intentos' => 1, 'ultimo_intento_at' => now(), 'ami_uniqueid' => 'cob-777101-1']);
        $habla = $this->llamada($b, $this->cliente('0000000072'), '0000000072', [
            'estado' => 'contestada', 'intentos' => 1, 'ultimo_intento_at' => now()->subMinutes(2), 'ami_uniqueid' => 'cob-777102-1',
        ]);
        DB::table('cobranza_llamadas')->insert([
            'campana_id' => $a, 'prueba' => 1, 'telefono' => '0000000073', 'intentos' => 1, 'estado' => 'marcando',
            'ultimo_intento_at' => now(), 'ami_uniqueid' => 'cob-777103-1', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $mismoCliente = $this->llamada($b, $x, '0000000075'); // su otro número: lo salta por ser el mismo cliente
        $mismoNumero  = $this->llamada($b, $this->cliente('0000000072'), '0000000072');
        $deAntes      = $this->llamada($b, $this->cliente('0000000072'), '000-000-0072');
        $numeroEnPrueba = $this->llamada($b, $this->cliente('0000000073'), '0000000073');
        $libre        = $this->llamada($b, $this->cliente('0000000074'), '0000000074');

        $this->assertSame([$libre], BlastCampanaJob::porMarcar($b, 10)->pluck('id')->all(),
            'el cliente suena en otra campaña, su número habla por otra ficha o está en una prueba');

        // Cuando cuelgan, salen; las dos fichas con el mismo número no suenan a la vez.
        DB::table('cobranza_llamadas')->whereIn('estado', ['marcando'])->whereIn('ami_uniqueid', ['cob-777101-1', 'cob-777103-1'])
            ->update(['estado' => 'fallida']);
        $this->evento($habla, 'HANGUP', ['Event' => 'Hangup'], now()->subMinute());
        $this->assertSame([$mismoCliente, $mismoNumero, $numeroEnPrueba, $libre], BlastCampanaJob::porMarcar($b, 10)->pluck('id')->all());
        $this->assertNotContains($deAntes, BlastCampanaJob::porMarcar($b, 10)->pluck('id')->all(), 'mismo número que otra ficha del lote');
    }
}
