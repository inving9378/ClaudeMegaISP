<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\CobranzaBlaster\Jobs\BlastCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Jobs\ProbarCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Jobs\ProcessCallResultJob;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana as Campana;
use App\Modules\Addons\CobranzaBlaster\Services\AudienciaCampana as Audiencia;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaCampanaService as Servicio;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaTtsService as Tts;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

/**
 * Campañas fijas y temporales, periodo (un día, rango o diario) y Sandbox (4-dic, pedido de
 * Irving). Sin BD. Datos inventados (el repo es público).
 */
class CampanasFijasTemporalesTest extends TestCase
{
    private function f(?string $d): ?Carbon
    {
        return $d ? Carbon::parse($d) : null;
    }

    public function test_que_dias_llama_segun_el_periodo(): void
    {
        $hoy = Carbon::parse('2026-12-10 11:00:00');

        // Un día: solo ese día.
        $this->assertSame('no_empieza', Campana::diaDeLlamada('dia', $this->f('2026-12-11'), $this->f('2026-12-11'), $hoy));
        $this->assertSame('si', Campana::diaDeLlamada('dia', $this->f('2026-12-10'), $this->f('2026-12-10'), $hoy));
        $this->assertSame('termino', Campana::diaDeLlamada('dia', $this->f('2026-12-09'), $this->f('2026-12-09'), $hoy));
        $this->assertSame('si', Campana::diaDeLlamada('dia', $this->f('2026-12-10'), null, $hoy), 'el día va en la fecha de inicio');

        // Rango: del día al día (el último cuenta completo).
        $this->assertSame('si', Campana::diaDeLlamada('rango', $this->f('2026-12-01'), $this->f('2026-12-10'), Carbon::parse('2026-12-10 23:59:00')));
        $this->assertSame('termino', Campana::diaDeLlamada('rango', $this->f('2026-12-01'), $this->f('2026-12-09'), $hoy));
        $this->assertSame('no_empieza', Campana::diaDeLlamada('rango', $this->f('2026-12-11'), $this->f('2026-12-20'), $hoy));
        $this->assertSame('si', Campana::diaDeLlamada('rango', null, $this->f('2026-12-20'), $hoy), 'sin inicio: desde que se activa');

        // Diario: todos los días desde que empieza, sin fin (una fecha fin vieja no lo termina).
        $this->assertSame('si', Campana::diaDeLlamada('diario', $this->f('2026-12-01'), $this->f('2026-12-05'), $hoy));
        $this->assertSame('si', Campana::diaDeLlamada('diario', null, null, $hoy));
        $this->assertSame('no_empieza', Campana::diaDeLlamada('diario', $this->f('2026-12-15'), null, $hoy));

        // El marcador de antes (enFechas) es el rango.
        $this->assertSame('termino', BlastCampanaJob::enFechas(null, $this->f('2026-12-09'), $hoy));
        $this->assertSame('si', BlastCampanaJob::enFechas(null, null, $hoy));
    }

    public function test_quien_carga_una_lista_nueva_cada_dia(): void
    {
        // Temporales: siempre (cada día a quien cumpla ese día, aunque ya se le haya llamado).
        $this->assertTrue(Campana::cargaCadaDiaPara('temporal', 'una_vez'));
        $this->assertTrue(Campana::cargaCadaDiaPara('temporal', 'cada_dia'));
        // Fijas: según lo que se eligió.
        $this->assertFalse(Campana::cargaCadaDiaPara('fija', 'una_vez'));
        $this->assertTrue(Campana::cargaCadaDiaPara('fija', 'cada_dia'));
    }

    public function test_lo_de_ayer_sin_terminar_se_cierra_con_lo_que_paso(): void
    {
        $this->assertSame('sin_marcar', Servicio::estadoAlCerrar(0, null), 'nunca se alcanzó a marcar');
        $this->assertSame('no_contesto', Servicio::estadoAlCerrar(1, 'NOANSWER'));
        $this->assertSame('ocupado', Servicio::estadoAlCerrar(2, 'BUSY'));
        $this->assertSame('fallida', Servicio::estadoAlCerrar(1, 'FAILED'));
        $this->assertSame('no_contesto', Servicio::estadoAlCerrar(1, null), 'marcada sin noticia del resultado');
    }

    public function test_la_lista_fija_lleva_a_sus_clientes_con_cualquier_estado(): void
    {
        $c = fn (int $id, string $estado, ?string $tel, float $monto = 0) => (object) [
            'client_id' => $id, 'estado' => $estado, 'phone' => $tel, 'nombre' => "Cliente prueba {$id}",
            'nomenclatura' => $id === 1 ? 'D1Z54C7:3' : null, 'monto' => $monto,
        ];

        $r = Audiencia::resumirFija(collect([
            $c(1, 'Activo', '5512345601', 150),
            $c(2, 'cancelado', '55 1234 5602'),     // también los cancelados: la lista es la lista
            $c(3, 'Inactivo', '123'),               // sin teléfono que se pueda marcar
            $c(4, '', '5512345604'),
        ]), true);

        $this->assertSame([1, 2, 4], array_column($r['clientes'], 'id'));
        $this->assertSame(3, $r['clientes_n']);
        $this->assertSame(1, $r['sin_telefono']);
        $this->assertSame(['Activo' => 1, 'Cancelado' => 1, 'Sin estado' => 1], $r['por_estado']);
        $this->assertSame('5512345602', $r['clientes'][1]['telefono']);
        $this->assertSame('D1Z54C7:3', $r['clientes'][0]['nomenclatura']);
        $this->assertSame(150.0, $r['monto']);
        $this->assertSame([], $r['zonas']);

        $sinLista = Audiencia::resumirFija(collect([$c(1, 'Activo', '5512345601')]), false);
        $this->assertArrayNotHasKey('clientes', $sinLista);
        $this->assertSame(1, $sinLista['clientes_n']);
    }

    public function test_una_llamada_de_prueba_no_se_reintenta(): void
    {
        // El Sandbox pasa un solo intento: no contestó → queda así, no vuelve a la fila del marcador.
        $this->assertSame(['estado' => 'no_contesto', 'reintentar' => false], ProcessCallResultJob::siguienteEstado('NOANSWER', 'marcando', 1, 1));
        $this->assertSame(['estado' => 'contestada', 'reintentar' => false], ProcessCallResultJob::siguienteEstado('ANSWER', 'marcando', 1, 1));
    }

    public function test_el_sandbox_dice_por_que_no_salio_la_voz(): void
    {
        // 4-dic: en dev faltaba la carpeta de audios y el Sandbox solo decía «No se pudo generar la voz».
        $this->assertSame(
            'No se pudo generar la voz de esta llamada. Falta la carpeta de audios del servidor (/x). La crea «Instalar dependencias» de VoIP.',
            ProbarCampanaJob::motivoSinVoz('de esta llamada', 'Falta la carpeta de audios del servidor (/x). La crea «Instalar dependencias» de VoIP.')
        );
        // Sin el porqué, la frase de antes (sin espacio colgando).
        $this->assertSame('No se pudo generar la voz de la campaña.', ProbarCampanaJob::motivoSinVoz('de la campaña', null));
        $this->assertSame('No se pudo generar la voz de la campaña.', ProbarCampanaJob::motivoSinVoz('de la campaña', '  '));
    }

    public function test_la_carpeta_de_audios_dice_que_le_falta(): void
    {
        $base = sys_get_temp_dir() . '/cob-audios-' . uniqid();
        mkdir($base, 0775);
        try {
            // La que se puede crear, se crea y sirve.
            $this->assertNull(Tts::problemaCarpeta("{$base}/cobranza"));
            $this->assertDirectoryExists("{$base}/cobranza");

            if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
                $this->markTestIncomplete('como root todo se puede escribir');
            }

            // La que no se puede crear (como /var/lib/asterisk/sounds, que es de asterisk).
            mkdir("{$base}/sounds", 0555);
            $falta = Tts::problemaCarpeta("{$base}/sounds/cobranza");
            $this->assertStringStartsWith('Falta la carpeta de audios del servidor', $falta);
            $this->assertStringContainsString("{$base}/sounds/cobranza", $falta);
            $this->assertStringContainsString('«Instalar dependencias» de VoIP', $falta);

            // La que existe pero no deja escribir.
            mkdir("{$base}/ajena", 0555);
            $this->assertStringStartsWith('No se puede escribir en la carpeta de audios', Tts::problemaCarpeta("{$base}/ajena"));
        } finally {
            foreach (['sounds', 'ajena'] as $d) {
                @chmod("{$base}/{$d}", 0775);
            }
            foreach (["{$base}/cobranza", "{$base}/sounds", "{$base}/ajena", $base] as $d) {
                @rmdir($d);
            }
        }
    }
}
