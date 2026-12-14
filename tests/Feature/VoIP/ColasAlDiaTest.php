<?php

namespace Tests\Feature\VoIP;

use App\Modules\Addons\VoIP\Models\Extension;
use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Seeders\PlanNumeracionSeeder;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\Addons\VoIP\Services\SegmentosTelefono;
use App\Modules\Addons\VoIP\Services\SeparadorTelefonosWeb;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 12-dic (auditoría de llamadas, decisión de Irving): los miembros de la cola en Asterisk se desviaban
 * de MegaISP (en dev la cola timbraba a extensiones que ya no existían y no a las de ahora): solo se
 * ponían al guardar el grupo, al borrar una extensión o al sincronizar a mano. Ahora la vuelta de cada
 * hora (`voip:reconciliar-estados`) los pone al día, y «separar teléfonos web» deja la cola con los
 * números nuevos. MegaISP manda.
 *
 * Base de pruebas recién migrada (RefreshDatabase). La conexión de Asterisk apunta a una tabla TEMPORARY
 * de esa base (no se deshace con la transacción y nunca es la central de dev); la cola «se pone» en un
 * provisionador de prueba, sin AMI.
 */
class ColasAlDiaTest extends TestCase
{

    /** @var list<array{0: string, 1: list<string>}> nombre del grupo y números que se pusieron */
    public array $puestas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $base = config('database.connections.mysql');
        $this->assertStringEndsWith('_test', $base['database']);
        config(['database.connections.asterisk_rt' => $base]);
        DB::purge('asterisk_rt');
        DB::connection('asterisk_rt')->statement('CREATE TEMPORARY TABLE queue_members (uniqueid INT AUTO_INCREMENT PRIMARY KEY, '
            . 'queue_name VARCHAR(80), interface VARCHAR(80), membername VARCHAR(80) NULL)');

        $prueba = $this;
        $this->app->instance(AsteriskProvisioningService::class, new class($prueba) extends AsteriskProvisioningService {
            public function __construct(private $prueba)
            {
            }

            public function provisionarCola(GrupoTimbrado $grupo): void
            {
                $this->prueba->puestas[] = [$grupo->nombre, $grupo->extensiones->pluck('numero')->sort()->values()->all()];
            }

            public function provisionarExtension(Extension $ext): void {}

            public function desprovisionarExtension(Extension $ext): void {}
        });

        // Solo los grupos y extensiones de cada prueba (se deshace con la transacción). Sin dueños: la vuelta
        // de cada hora no libera nada ni le pregunta a Asterisk por llamadas en curso.
        DB::table('voip_grupos_timbrado')->update(['activo' => false]);
        DB::table('voip_extensiones')->update(['user_id' => null]);
    }

    protected function tearDown(): void
    {
        DB::connection('asterisk_rt')->statement('DROP TEMPORARY TABLE IF EXISTS queue_members');
        parent::tearDown();
    }

    private function ext(string $numero, array $mas = []): Extension
    {
        DB::table('voip_extensiones')->where('numero', $numero)->delete();

        return Extension::create($mas + ['numero' => $numero, 'nombre' => "Prueba {$numero}", 'secret' => 'secreto-de-prueba-' . $numero,
            'contexto' => 'from-internal', 'activo' => true, 'es_webrtc' => false]);
    }

    private function grupo(string $nombre, array $miembros, bool $cola = true, bool $activo = true): GrupoTimbrado
    {
        $g = GrupoTimbrado::create(['nombre' => $nombre . ' ' . Str::random(5), 'estrategia' => 'ringall', 'es_cola' => $cola,
            'ring_time' => 20, 'destino_fallback' => 'colgar', 'activo' => $activo]);
        $g->extensiones()->sync(collect($miembros)->mapWithKeys(fn (Extension $e, $i) => [$e->id => ['orden' => $i]])->all());

        return $g->fresh('extensiones');
    }

    /** Lo que hoy tiene Asterisk en la cola del grupo. */
    private function enAsterisk(GrupoTimbrado $g, array $miembros): void
    {
        foreach ($miembros as $numero => $nombre) {
            DB::connection('asterisk_rt')->table('queue_members')->insert(['queue_name' => $g->nombreCola(), 'interface' => "PJSIP/{$numero}", 'membername' => $nombre]);
        }
    }

    public function test_compara_miembros_y_nombres(): void
    {
        $a = $this->ext('1971');
        $b = $this->ext('1972');
        $g = $this->grupo('Cola', [$a, $b]);
        $fila = fn ($n, $nombre) => (object) ['interface' => "PJSIP/{$n}", 'membername' => $nombre];

        $this->assertTrue(AsteriskProvisioningService::colaAlDia($g, [$fila('1972', 'Prueba 1972'), $fila('1971', 'Prueba 1971')]));
        $this->assertFalse(AsteriskProvisioningService::colaAlDia($g, [$fila('1971', 'Prueba 1971')]), 'le falta uno');
        $this->assertFalse(AsteriskProvisioningService::colaAlDia($g, [$fila('1971', 'Prueba 1971'), $fila('1972', 'Prueba 1972'), $fila('1800', 'Ya no existe')]), 'le sobra uno');
        $this->assertFalse(AsteriskProvisioningService::colaAlDia($g, [$fila('1971', 'Prueba 1971'), $fila('1972', 'Otro nombre')]), 'nombre viejo');
    }

    /** Nombre de 100 caracteres (lo más que acepta la pantalla), con letras de dos bytes. */
    private static function nombreLargo(): string
    {
        return mb_substr(str_repeat('Ñandú de guardia ', 10), 0, 100);
    }

    /**
     * Revisión del 12-dic: el nombre de una extensión llega a 100 caracteres y queue_members.membername es
     * VARCHAR(80). Asterisk lo guarda cortado (su base no es estricta) y la cola nunca quedaba «al día»: cada
     * hora se volvía a poner y se recargaba app_queue. Se compara con el mismo corte.
     */
    public function test_un_nombre_largo_se_compara_cortado_como_lo_guarda_asterisk(): void
    {
        $nombre = self::nombreLargo();
        $g = $this->grupo('Cola', [$this->ext('1974', ['nombre' => $nombre])]);
        $fila = fn ($nombre) => (object) ['interface' => 'PJSIP/1974', 'membername' => $nombre];

        $this->assertTrue(AsteriskProvisioningService::colaAlDia($g, [$fila(mb_substr($nombre, 0, 80))]), 'lo que guardó Asterisk');
        $this->assertFalse(AsteriskProvisioningService::colaAlDia($g, [$fila(mb_substr($nombre, 0, 79))]), 'otro nombre sigue sin estar al día');
    }

    /** Al poner la cola el nombre se escribe ya cortado: la base de prueba es estricta y con 100 caracteres fallaba. */
    public function test_al_poner_la_cola_el_nombre_va_cortado_y_queda_al_dia(): void
    {
        $ast = DB::connection('asterisk_rt');
        $ast->statement('DROP TEMPORARY TABLE queue_members');
        $ast->statement('CREATE TEMPORARY TABLE queue_members (uniqueid INT AUTO_INCREMENT PRIMARY KEY, queue_name VARCHAR(80), '
            . 'interface VARCHAR(80), membername VARCHAR(80) NULL, state_interface VARCHAR(80) NULL, penalty INT NULL, paused INT NULL) '
            . 'DEFAULT CHARSET=utf8mb4');
        $ast->statement('CREATE TEMPORARY TABLE queues (name VARCHAR(128) PRIMARY KEY, strategy VARCHAR(32) NULL, timeout INT NULL, '
            . 'wrapuptime INT NULL, ringinuse VARCHAR(8) NULL, joinempty VARCHAR(128) NULL, leavewhenempty VARCHAR(128) NULL) DEFAULT CHARSET=utf8mb4');

        try {
            $nombre = self::nombreLargo();
            $g = $this->grupo('Cola', [$this->ext('1974', ['nombre' => $nombre])]);
            // El provisionador real, sin recargar app_queue (nada va a la central).
            $prov = new class extends AsteriskProvisioningService {
                public function reloadQueues(): bool
                {
                    return true;
                }
            };

            $prov->provisionarCola($g);

            $filas = $ast->table('queue_members')->where('queue_name', $g->nombreCola())->get(['interface', 'membername']);
            $this->assertSame([mb_substr($nombre, 0, 80)], $filas->pluck('membername')->all());
            $this->assertTrue(AsteriskProvisioningService::colaAlDia($g, $filas), 'la vuelta de cada hora ya no la vuelve a poner');
        } finally {
            $ast->statement('DROP TEMPORARY TABLE IF EXISTS queues');
        }
    }

    public function test_cada_hora_se_ponen_al_dia_solo_las_colas_desviadas(): void
    {
        $a = $this->ext('1971');
        $b = $this->ext('1972');
        $desviada = $this->grupo('Desviada', [$a, $b]);
        $this->enAsterisk($desviada, ['1971' => 'Prueba 1971', '1800' => 'Ya no existe']);
        $alDia = $this->grupo('Al día', [$a]);
        $this->enAsterisk($alDia, ['1971' => 'Prueba 1971']);
        $this->grupo('Apagada', [$a], cola: true, activo: false);
        $this->grupo('Sin cola', [$a, $b], cola: false);

        // Revisión sin cambios.
        $this->artisan('voip:reconciliar-estados', ['--dry-run' => true])
            ->expectsOutputToContain("Cola «{$desviada->nombre}»: sus miembros en Asterisk no son los de MegaISP")
            ->expectsOutputToContain('Colas revisadas: 2.')
            ->assertSuccessful();
        $this->assertSame([], $this->puestas, '--dry-run no toca nada');

        $this->artisan('voip:reconciliar-estados')
            ->expectsOutputToContain("Cola «{$desviada->nombre}»: se pusieron en Asterisk los miembros de MegaISP.")
            ->expectsOutputToContain('1 cola(s) puesta(s) al día.')
            ->assertSuccessful();
        $this->assertSame([[$desviada->nombre, ['1971', '1972']]], $this->puestas, 'solo la desviada, con los miembros de MegaISP');
    }

    public function test_sin_central_la_vuelta_sigue(): void
    {
        $this->grupo('Cola', [$this->ext('1971')]);
        DB::connection('asterisk_rt')->statement('DROP TEMPORARY TABLE queue_members');

        $this->artisan('voip:reconciliar-estados')
            ->expectsOutputToContain('Colas: no se pudieron revisar')
            ->assertSuccessful();
        DB::connection('asterisk_rt')->statement('CREATE TEMPORARY TABLE queue_members (uniqueid INT AUTO_INCREMENT PRIMARY KEY, '
            . 'queue_name VARCHAR(80), interface VARCHAR(80), membername VARCHAR(80) NULL)');
    }

    /** «Separar teléfonos web» cambia el número de una línea que está en una cola: la cola se pone al día. */
    public function test_separar_telefonos_web_deja_la_cola_con_el_numero_nuevo(): void
    {
        (new PlanNumeracionSeeder())->run();
        $uid = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('voip_extensiones')->where('es_webrtc', true)->delete();   // solo la gemela de esta prueba
        $aparato = $this->ext('1973');
        $gemela = $this->ext('web1973', ['user_id' => $uid, 'es_webrtc' => true, 'callerid' => '1973', 'transporte' => 'transport-wss']);
        $cola = $this->grupo('Cola', [$aparato, $gemela]);
        $this->grupo('Sin cola', [$gemela], cola: false);

        $r = $this->app->make(SeparadorTelefonosWeb::class)->revisar(true);

        $this->assertSame([], $r['fallas']);
        $nuevo = $gemela->fresh()->numero;
        $this->assertTrue(SegmentosTelefono::esNumeroWeb($nuevo), (string) $nuevo);
        $this->assertSame([[$cola->nombre, collect(['1973', $nuevo])->sort()->values()->all()]], $this->puestas, 'solo la cola, con el número nuevo');
        $this->assertContains("Cola «{$cola->nombre}»: poner en Asterisk sus miembros de ahora", $r['tareas']);
    }
}
