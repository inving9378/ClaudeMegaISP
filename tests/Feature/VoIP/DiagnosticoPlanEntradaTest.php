<?php

namespace Tests\Feature\VoIP;

use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Addons\VoIP\Services\DiagnosticoLlamadas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Revisión del 12-dic: el «Diagnóstico» de Troncales revisaba grupo-N tal cual. Desde que la entrada de una
 * troncal con su grupo apagado va al primer grupo activo (y sin ninguno avisa y cuelga), decía «NO EXISTE ✘»
 * aunque la llamada sí tuviera a dónde ir, y también del contexto que avisa y cuelga. Ahora dice lo que hace
 * el plan. Base de pruebas recién migrada (RefreshDatabase); Asterisk simulado: la consola contesta lo que
 * le da cada prueba (nada va a la central de dev).
 */
class DiagnosticoPlanEntradaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', (string) config('database.connections.mysql.database'));
        // Solo los grupos y troncales de cada prueba (se deshace con la transacción).
        DB::table('voip_grupos_timbrado')->update(['activo' => false]);
        DB::table('voip_troncales')->update(['activo' => false]);
    }

    private function grupo(bool $activo = true): GrupoTimbrado
    {
        return GrupoTimbrado::create(['nombre' => 'Prueba ' . Str::random(8), 'estrategia' => 'ringall', 'es_cola' => false,
            'ring_time' => 20, 'destino_fallback' => 'colgar', 'activo' => $activo]);
    }

    private function troncal(GrupoTimbrado $grupo): Troncal
    {
        return Troncal::create(['nombre' => 'Proveedor de prueba ' . Str::random(4), 'tipo' => 'ip', 'direccion' => 'entrante',
            'host' => 'sip.proveedor.test', 'puerto' => 5060, 'activo' => true, 'grupo_entrante_id' => $grupo->id]);
    }

    /** Lo que contesta «dialplan show s@<contexto>» cuando el contexto existe. */
    private static function contexto(string $nombre, array $pasos): string
    {
        $s = "[ Context '{$nombre}' created by 'pbx_config' ]\n";
        foreach ($pasos as $i => $paso) {
            $s .= ($i === 0 ? "  's' =>            " : '                    ') . ($i + 1) . ". {$paso}    [megaisp_grupos.conf:" . ($i + 3) . "]\n";
        }

        return $s . "\n-= 1 extension (" . count($pasos) . " priorities) in 1 context. =-\n";
    }

    /** Las líneas de la sección «Plan de marcado» con la consola contestando $salidas (comando => salida). */
    private function plan(array $salidas): array
    {
        $diag = new class ($salidas) extends DiagnosticoLlamadas {
            public function __construct(private array $salidas) {}

            public function cli(string $comando): string
            {
                return $this->salidas[$comando] ?? "There is no existence of '{$comando}' extension";
            }
        };
        $m = new \ReflectionMethod(DiagnosticoLlamadas::class, 'plan');
        $m->setAccessible(true);

        return $m->invoke($diag);
    }

    public function test_con_su_grupo_apagado_dice_a_que_grupo_va(): void
    {
        $apagado = $this->grupo(false);
        $activo = $this->grupo();
        $t = $this->troncal($apagado);

        $lineas = $this->plan([
            "dialplan show s@inbound-trunk-{$t->id}" => self::contexto("inbound-trunk-{$t->id}", ['NoOp(Entrante)', 'Answer()', "Goto(grupo-{$activo->id},s,1)"]),
            "dialplan show s@grupo-{$activo->id}"    => self::contexto("grupo-{$activo->id}", ['NoOp(Grupo)', 'Dial(PJSIP/1001,20)', 'Hangup()']),
        ]);
        $texto = implode("\n", $lineas);

        $this->assertContains("Entrada por «{$t->nombre}» (inbound-trunk-{$t->id}): va a grupo-{$activo->id} ✔"
            . " · su grupo #{$apagado->id} está apagado o ya no existe: va al primer grupo activo", $lineas);
        $this->assertContains("    grupo-{$activo->id}: NoOp → Dial → Hangup", $lineas);
        $this->assertStringNotContainsString('NO EXISTE', $texto);
        $this->assertStringNotContainsString("grupo-{$apagado->id}:", $texto, 'no revisa el grupo apagado: ahí no va nada');
    }

    public function test_sin_grupos_activos_avisa_y_cuelga_y_no_dice_que_no_existe(): void
    {
        $t = $this->troncal($this->grupo(false));

        $lineas = $this->plan([
            "dialplan show s@inbound-trunk-{$t->id}" => self::contexto("inbound-trunk-{$t->id}", ['NoOp(Entrante)', 'Answer()', 'Playback(megaisp/nadie)', 'Hangup()']),
        ]);

        $this->assertContains("Entrada por «{$t->nombre}» (inbound-trunk-{$t->id}): avisa y cuelga ✘ no hay ningún grupo activo", $lineas);
        $this->assertStringNotContainsString('NO EXISTE', implode("\n", $lineas));
    }

    public function test_lo_que_falta_en_el_plan_si_se_dice(): void
    {
        $activo = $this->grupo();
        $t = $this->troncal($activo);

        // Sin el contexto de entrada.
        $this->assertContains("Entrada por «{$t->nombre}» (inbound-trunk-{$t->id}): NO EXISTE ✘", $this->plan([]));

        // Con el plan viejo: va a otro grupo que no es el que toca, y ese ya no está.
        $lineas = $this->plan([
            "dialplan show s@inbound-trunk-{$t->id}" => self::contexto("inbound-trunk-{$t->id}", ['NoOp(Entrante)', 'Goto(grupo-999999,s,1)']),
        ]);
        $this->assertContains("Entrada por «{$t->nombre}» (inbound-trunk-{$t->id}): va a grupo-999999 ✘ debería ir a grupo-{$activo->id}", $lineas);
        $this->assertContains('    grupo-999999: NO EXISTE ✘', $lineas);
    }
}
