<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\CobranzaBlaster\Services\AmiConnectionService;
use App\Modules\Addons\CobranzaBlaster\Services\AudienciaCampana as Audiencia;
use App\Modules\Addons\CobranzaBlaster\Services\ConmutadorCampana as C;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use App\Modules\Addons\VoIP\Services\HistorialLlamadasService;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

/**
 * Conmutador de las campañas y a qué número se le llama (6-dic, pedido de Irving). Sin BD ni central:
 * lo que se guarda, lo que oye el cliente, lo que viaja en la llamada y el plan de marcado que lo lee.
 * Datos inventados.
 */
class ConmutadorCampanasTest extends TestCase
{
    protected function setUp(): void
    {
        $app = new Container();
        Container::setInstance($app);
        $app->instance('config', new Repository([
            'requisitos-voip' => ['asterisk' => ['generados_dir' => '/tmp']],
            'voip'            => ['trunk_endpoint_id' => 'servnet'],
        ]));
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
    }

    // ── Lo que se guarda ────────────────────────────────────────────────────

    public function test_se_guarda_limpio_y_en_el_orden_del_teclado(): void
    {
        $c = C::normalizar(['opciones' => [
            ['tecla' => '0', 'accion' => 'colgar'],
            ['tecla' => 2, 'accion' => 'promociones', 'destino' => 9, 'frase' => '  Para escuchar   las ofertas. '],
            ['tecla' => '1', 'accion' => 'grupo', 'destino' => '3', 'frase' => ''],
            ['tecla' => '1', 'accion' => 'colgar'],             // tecla repetida: se queda la primera
            ['tecla' => '*', 'accion' => 'colgar'],             // no es tecla de opción
            ['tecla' => '5', 'accion' => 'transferir'],         // no es acción
            ['tecla' => '6', 'accion' => 'extension', 'destino' => 'x'],
        ], 'promociones' => '  Dos meses gratis.  ']);

        $this->assertSame(['1', '2', '6', '0'], array_column($c['opciones'], 'tecla'));
        $this->assertSame(['tecla' => '1', 'accion' => 'grupo', 'destino' => 3, 'frase' => 'hablar con un asesor'], $c['opciones'][0]);
        $this->assertNull($c['opciones'][1]['destino'], 'promociones no lleva destino');
        $this->assertSame('escuchar las ofertas', $c['opciones'][1]['frase'], 'sin «Para» ni punto: se arma «Para …, marque 2»');
        $this->assertNull($c['opciones'][2]['destino'], 'un destino que no es número no se toma');
        $this->assertSame('terminar la llamada', $c['opciones'][3]['frase']);
        $this->assertSame('Dos meses gratis.', $c['promociones']);
    }

    public function test_sin_opciones_no_hay_conmutador(): void
    {
        $this->assertNull(C::normalizar(null));
        $this->assertNull(C::normalizar([]));
        $this->assertNull(C::normalizar(['opciones' => [], 'promociones' => 'algo']));
        $this->assertNull(C::normalizar(['opciones' => [['tecla' => '#', 'accion' => 'colgar']]]));

        $sinPromo = C::normalizar(['opciones' => [['tecla' => '1', 'accion' => 'colgar']], 'promociones' => 'no se usa']);
        $this->assertNull($sinPromo['promociones'], 'el texto de promociones solo se guarda si alguna tecla las lee');
    }

    // ── Lo que oye el cliente ───────────────────────────────────────────────

    public function test_el_menu_dice_cada_opcion_con_su_tecla(): void
    {
        $c = C::normalizar(['opciones' => [
            ['tecla' => '1', 'accion' => 'extension', 'destino' => 4],
            ['tecla' => '2', 'accion' => 'promociones'],
            ['tecla' => '0', 'accion' => 'colgar', 'frase' => 'colgar'],
        ]]);

        $this->assertSame(
            'Para hablar con un asesor, marque 1. Para escuchar nuestras promociones, marque 2. Para colgar, marque cero.',
            C::textoMenu($c['opciones'])
        );
    }

    public function test_las_promociones_son_las_de_la_app_o_el_texto_propio(): void
    {
        $vigentes = [
            ['titulo' => 'Internet al doble 🚀', 'texto' => '<b>Dos meses</b> al doble de velocidad. Más en https://ejemplo.test/promo'],
            ['titulo' => 'Instalación gratis', 'texto' => null],
        ];

        $this->assertSame(
            'Estas son nuestras promociones. Internet al doble: Dos meses al doble de velocidad. Más en. Instalación gratis.',
            C::textoPromociones(null, $vigentes),
            'sin emojis, etiquetas ni ligas'
        );
        $this->assertSame('Esta es nuestra promoción. Instalación gratis.', C::textoPromociones('', [$vigentes[1]]));
        $this->assertSame('Solo hoy: 20% menos.', C::textoPromociones('Solo hoy: 20% menos.', $vigentes), 'el texto propio gana');
        $this->assertSame(C::TEXTO_SIN_PROMOCIONES, C::textoPromociones(null, []));

        $larga = C::textoPromociones(null, [['titulo' => 'X', 'texto' => str_repeat('a', 500)]]);
        $this->assertLessThan(340, mb_strlen($larga), 'cada promoción se corta');
    }

    // ── Lo que viaja en la llamada ──────────────────────────────────────────

    public function test_las_variables_de_la_llamada_y_los_destinos_que_ya_no_estan(): void
    {
        $c = C::normalizar(['opciones' => [
            ['tecla' => '1', 'accion' => 'grupo', 'destino' => 3],
            ['tecla' => '2', 'accion' => 'extension', 'destino' => 40],
            ['tecla' => '3', 'accion' => 'promociones'],
            ['tecla' => '4', 'accion' => 'colgar'],
            ['tecla' => '5', 'accion' => 'grupo', 'destino' => 99],      // ya no está activo
            ['tecla' => '6', 'accion' => 'extension', 'destino' => 41],  // ya no está activa
        ]]);
        $audios = ['menu' => '/s/menu.wav', 'adios' => '/s/adios.wav', 'promociones' => '/s/promos.wav', 'nadie' => '/s/nadie.wav'];

        $r = C::variables($c['opciones'], $audios, [3], [40 => '1001']);

        $this->assertSame([
            'COB_MENU'   => '/s/menu.wav',
            'COB_ADIOS'  => '/s/adios.wav',
            'COB_OP_1'   => 'grupo:3',
            'COB_NADIE'  => '/s/nadie.wav',
            'COB_OP_2'   => 'extension:1001',
            'COB_OP_3'   => 'promociones',
            'COB_PROMOS' => '/s/promos.wav',
            'COB_OP_4'   => 'colgar',
        ], $r['variables']);
        $this->assertSame(['5', '6'], $r['omitidas']);

        // El menú tampoco las dice.
        $this->assertSame(['1', '2', '3', '4'], array_column(C::vigentes($c['opciones'], [3], [40 => '1001']), 'tecla'));
    }

    public function test_la_orden_a_la_central_no_se_puede_romper_con_un_nombre(): void
    {
        $lineas = AmiConnectionService::lineasVariables([
            'COBRANZA_NOMBRE' => "Pérez, Juan\r\nAction: Hangup",
            'COBRANZA_AUDIO'  => '/var/lib/asterisk/sounds/campanas/slot_x.wav',
            'COB_OP_1'        => 'grupo:3',
            'COB_OP_2'        => 'extension:1001,Variable: X=1',
            'minusculas'      => 'no',
            'COB_OP_1;X'      => 'no',
        ]);

        $this->assertSame([
            'Variable: COBRANZA_NOMBRE=Pérez Juan Action Hangup',
            'Variable: COBRANZA_AUDIO=/var/lib/asterisk/sounds/campanas/slot_x.wav',
            'Variable: COB_OP_1=grupo:3',
            'Variable: COB_OP_2=extension:1001 Variable: X=1',
        ], $lineas, 'sin saltos de línea (otra orden) ni comas (otra variable)');
        foreach ($lineas as $l) {
            $this->assertStringNotContainsString("\n", $l);
            $this->assertStringNotContainsString(',', $l);
        }
    }

    // ── El plan de marcado que lo lee ───────────────────────────────────────

    public function test_el_plan_de_campanas_lee_las_teclas_de_la_llamada(): void
    {
        $plan = (new DialplanGeneratorService())->planCampanas('from-servnet', 'cobranza-blaster', 3, 'Atención');
        [, $blaster] = explode('[cobranza-blaster]', $plan);

        $this->assertStringContainsString(DialplanGeneratorService::MARCA_CONMUTADOR, $plan, 'para saber si la central ya lo tiene');
        $this->assertStringContainsString('exten = _[0-9],1,', $blaster);
        $this->assertStringContainsString('Set(COB_OP=${COB_OP_${EXTEN}})', $blaster);
        $this->assertStringContainsString('Goto(grupo-${COB_DESTINO},s,1)', $blaster);
        $this->assertStringContainsString('DIALPLAN_EXISTS(grupo-${COB_DESTINO},s,1)', $blaster, 'un grupo que ya no existe no cuelga la llamada');
        $this->assertStringContainsString('Dial(PJSIP/${COB_DESTINO},30)', $blaster);
        $this->assertStringContainsString('FILTER(0-9,', $blaster, 'el destino solo lleva dígitos');
        $this->assertStringNotContainsString('vm-nobodyavail', $blaster, 'el «1» ya no dice «nadie disponible» y cuelga');

        // Antes de pasar la llamada, el que contesta ve el número del cliente.
        $grupo = substr($blaster, strpos($blaster, '(grupo)'));
        $this->assertLessThan(strpos($grupo, 'Goto(grupo-'), strpos($grupo, 'CALLERID(num)=${IF($["${COBRANZA_TELEFONO}" != ""]'));

        // El mensaje y luego las opciones; sin conmutador, como antes (espera 8 s y cuelga).
        $this->assertLessThan(strpos($blaster, 'Background(${CUT(COB_MENU,.,1)})'), strpos($blaster, 'Background(${AUDIO_BASE})'));
        $this->assertStringContainsString('WaitExten(${IF($["${COB_MENU}" = ""]?8:6)})', $blaster);
        $this->assertStringContainsString('exten = t,1,GotoIf($["${COB_MENU}" = ""]?fin)', $blaster);
        $this->assertStringContainsString('GotoIf($[0${COB_VUELTAS} < 3]?s,menu)', $blaster, 'las opciones se repiten hasta tres veces');
        $this->assertStringContainsString('Set(COB_VUELTAS=$[0${COB_VUELTAS} + 1])', $blaster, 'vacía cuenta como 0, sin error de sintaxis');
        $this->assertStringContainsString('exten = i,1,Goto(t,1)', $blaster);

        // Solo marca a extensiones: nunca a otra troncal.
        $this->assertSame(1, substr_count($blaster, 'Dial('));
        $this->assertStringNotContainsString('Dial(PJSIP/servnet', $blaster);
    }

    /**
     * En Asterisk, un WaitExten que se agota sigue a la prioridad de abajo si la hay; solo va a «t» si
     * no hay. Con Hangup() abajo, el cliente que no marcaba oía las opciones una vez y se colgaba sin
     * despedirse (visto en Asterisk 22 con el plan cargado, 6-dic).
     */
    public function test_si_no_marca_va_a_repetir_las_opciones(): void
    {
        $plan = (new DialplanGeneratorService())->planCampanas('from-servnet', 'cobranza-blaster', 3, 'Atención');
        [, $blaster] = explode('[cobranza-blaster]', $plan);
        $lineas = array_values(array_filter(array_map('trim', explode("\n", $blaster))));

        $waits = array_keys(array_filter($lineas, fn ($l) => str_contains($l, 'WaitExten(')));
        $this->assertNotEmpty($waits);
        foreach ($waits as $i) {
            $this->assertSame('same = n,Goto(t,1)', $lineas[$i + 1], 'lo que sigue a WaitExten es ir a «t»');
        }
        $this->assertSame(DialplanGeneratorService::MARCA_CONMUTADOR, 'plan-campanas: conmutador v4', 'otra versión del plan: la central lo regenera sola');
    }

    /**
     * 12-dic (decisión de Irving): la tecla que pasa a un grupo que es cola sin nadie libre ya no le pasa
     * la llamada (entraba y, con «colgar», se colgaba tras un pitido): «nadie puede atenderle» y de
     * vuelta a las opciones. La misma revisión que hace el grupo (QUEUE_MEMBER(…,ready)). Los grupos que
     * no son cola, igual que antes.
     *
     * 24-dic: «nadie libre» contaba como ocupados a los que solo tenían el teléfono timbrando con otra
     * llamada. Si alguno está timbrando, la llamada pasa al grupo y espera en la cola; con todos en llamada
     * o desconectados sigue siendo «nadie». Probado en un Asterisk aparte con colas de 1 y 3 miembros.
     */
    public function test_un_grupo_cola_sin_nadie_libre_no_recibe_la_llamada(): void
    {
        $plan = (new DialplanGeneratorService())->planCampanas('from-servnet', 'cobranza-blaster', 3, 'Atención', [3 => 'cola_3', 8 => 'cola_8']);
        [, $blaster] = explode('[cobranza-blaster]', $plan);
        $lineas = array_values(array_filter(array_map('trim', explode("\n", $blaster))));

        $grupo = array_search('same = n(grupo),GotoIf($[${DIALPLAN_EXISTS(grupo-${COB_DESTINO},s,1)} = 0]?nadie)', $lineas, true);
        $this->assertNotFalse($grupo);
        $this->assertSame([
            // Cuál es la cola del grupo que marcó; se limpia cada vez (puede marcar otra tecla después).
            'same = n,Set(COB_COLA=)',
            'same = n,ExecIf($["${COB_DESTINO}" = "3"]?Set(COB_COLA=cola_3))',
            'same = n,ExecIf($["${COB_DESTINO}" = "8"]?Set(COB_COLA=cola_8))',
            'same = n,GotoIf($["${COB_COLA}" = ""]?pasa)',
            // Alguien libre → pasa. Si no, uno por uno: el que esté timbrando también cuenta.
            'same = n,GotoIf($[${QUEUE_MEMBER(${COB_COLA},ready)} > 0]?pasa)',
            'same = n,Set(COLA_MIEMBROS=${QUEUE_MEMBER_LIST(${COB_COLA})})',
            'same = n(otro_miembro),GotoIf($["${COLA_MIEMBROS}" = ""]?nadie)',
            'same = n,Set(COLA_MIEMBRO=${CUT(COLA_MIEMBROS,\,,1)})',
            'same = n,Set(COLA_MIEMBROS=${CUT(COLA_MIEMBROS,\,,2-)})',
            'same = n,GotoIf($["${DEVICE_STATE(${COLA_MIEMBRO})}" = "RINGING"]?pasa:otro_miembro)',
            'same = n(pasa),Set(CALLERID(num)=${IF($["${COBRANZA_TELEFONO}" != ""]?${COBRANZA_TELEFONO}:${CALLERID(num)})})',
        ], array_slice($lineas, $grupo + 1, 11), 'antes de pasarle la llamada');
        $pasa = array_search('same = n,Goto(grupo-${COB_DESTINO},s,1)', $lineas, true);
        $this->assertGreaterThan($grupo + 11, $pasa);
        $this->assertContains('same = n(nadie),GotoIf($["${COB_NADIE}" = ""]?s,menu)', $lineas, '«nadie» dice el aviso y vuelve a las opciones');

        // Sin colas (o grupos que no son cola), como antes.
        $sinColas = (new DialplanGeneratorService())->planCampanas('from-servnet', 'cobranza-blaster', 3, 'Atención');
        $this->assertStringNotContainsString('QUEUE_MEMBER', $sinColas);
    }

    public function test_solo_los_grupos_que_son_cola_se_revisan(): void
    {
        $g = function (int $id, bool $cola) {
            $grupo = new \App\Modules\Addons\VoIP\Models\GrupoTimbrado(['nombre' => "G{$id}", 'es_cola' => $cola]);
            $grupo->id = $id;

            return $grupo;
        };

        $this->assertSame([2 => 'cola_2', 5 => 'cola_5'], DialplanGeneratorService::colasActivas(collect([$g(5, true), $g(1, false), $g(2, true)])));
        $this->assertSame([], DialplanGeneratorService::colasActivas(collect()));
    }

    public function test_lo_que_hace_el_grupo_si_nadie_contesta(): void
    {
        $this->assertSame('cuelga', C::siNadieContesta('colgar'));
        $this->assertSame('le pide dejar un mensaje, que queda en la grabación de la llamada', C::siNadieContesta('buzon'));
        $this->assertSame('vuelve a timbrar al grupo hasta 3 veces más y luego regresa a las opciones', C::siNadieContesta('repetir'));
        $this->assertSame(3, \App\Modules\Addons\VoIP\Services\DialplanGeneratorService::VUELTAS_REPETIR, 'lo que dice el formulario');
        $this->assertSame('cuelga', C::siNadieContesta(null));
    }

    public function test_cada_etiqueta_del_plan_existe(): void
    {
        $this->etiquetasExisten((new DialplanGeneratorService())->planCampanas('from-servnet', 'cobranza-blaster', 3, 'Atención'));
        // Con colas (12-dic): sus revisiones saltan a «nadie».
        $this->etiquetasExisten((new DialplanGeneratorService())->planCampanas('from-servnet', 'cobranza-blaster', 3, 'Atención', [3 => 'cola_3']));
    }

    private function etiquetasExisten(string $plan): void
    {
        [, $blaster] = explode('[cobranza-blaster]', $plan);

        // Etiquetas por extensión: «same = n(etiqueta),…» bajo su «exten = X,1».
        $etiquetas = [];
        $actual = null;
        foreach (explode("\n", $blaster) as $l) {
            if (preg_match('/^exten = ([^,]+),1,/', $l, $m)) {
                $actual = $m[1];
            } elseif ($actual && preg_match('/^ same = n\((\w+)\)/', $l, $m)) {
                $etiquetas[$actual][] = $m[1];
            }
        }
        // Saltos: «?etiqueta», «?ext,etiqueta», «:etiqueta», Goto(ext,etiqueta).
        preg_match_all('/(?:GotoIf\([^?]*\?|Goto\()(?:(\w+|_\[0-9\]),)?(\w+)\)/', $blaster, $saltos, PREG_SET_ORDER);
        $this->assertNotEmpty($saltos);
        foreach ($saltos as $s) {
            [$ext, $etiqueta] = [$s[1] ?: null, $s[2]];
            if ($etiqueta === '1' || str_starts_with($etiqueta, 'grupo')) {
                continue;
            }
            $donde = $ext ?? array_key_last(array_filter($etiquetas, fn ($e) => in_array($etiqueta, $e, true))) ?? '?';
            $this->assertContains($etiqueta, $etiquetas[$donde] ?? [], "falta la etiqueta «{$etiqueta}» en «{$donde}»");
        }
    }

    // ── El tiempo de una llamada que se pasó a un asesor ───────────────────

    public function test_el_tiempo_cuenta_tambien_lo_que_hablo_con_el_asesor(): void
    {
        $fila = fn ($end, $billsec, $disp = 'ANSWERED') => ['start' => '2026-12-06 10:00:00', 'end' => $end, 'billsec' => $billsec, 'disposition' => $disp];

        $this->assertSame(65, HistorialLlamadasService::segundosContestada([$fila('2026-12-06 10:01:15', 65)]), 'una fila: su billsec');
        $this->assertSame(0, HistorialLlamadasService::segundosContestada([$fila('2026-12-06 10:00:30', 0, 'NO ANSWER')]));

        // Contestó a las 10:00:10; mensaje y menú hasta 10:00:50; el asesor contestó y hablaron hasta 10:03:00.
        $this->assertSame(170, HistorialLlamadasService::segundosContestada([
            $fila('2026-12-06 10:00:50', 40),
            $fila('2026-12-06 10:00:58', 0, 'NO ANSWER'),   // otra extensión del grupo que no contestó
            $fila('2026-12-06 10:03:00', 120),
        ]));
    }

    // ── A qué número se le llama ────────────────────────────────────────────

    public function test_a_que_numero_se_le_llama(): void
    {
        [$t1, $t2] = Audiencia::telefonosDe('(55) 1234-5601', '55 1234 5602');
        $this->assertSame(['5512345601', '5512345602'], [$t1, $t2]);
        $this->assertSame(['5512345601', null], Audiencia::telefonosDe('5512345601', '55-1234-5601'), 'el mismo número no es otro');
        $this->assertSame([null, '5512345602'], Audiencia::telefonosDe('123', '5512345602'));

        $this->assertSame(['5512345601'], Audiencia::numerosALlamar($t1, $t2, 'telefono'));
        $this->assertSame(['5512345602'], Audiencia::numerosALlamar($t1, $t2, 'telefono2'));
        $this->assertSame(['5512345601', '5512345602'], Audiencia::numerosALlamar($t1, $t2, 'ambos'));

        // Sin el elegido, el otro; «los dos» con uno solo, ese.
        $this->assertSame(['5512345601'], Audiencia::numerosALlamar($t1, null, 'telefono2'));
        $this->assertSame(['5512345602'], Audiencia::numerosALlamar(null, $t2, 'telefono'));
        $this->assertSame(['5512345602'], Audiencia::numerosALlamar(null, $t2, 'ambos'));
        $this->assertSame([], Audiencia::numerosALlamar(null, null, 'ambos'));
        $this->assertSame(['5512345601'], Audiencia::numerosALlamar($t1, $t2, 'otro'), 'lo que no se reconoce: el Teléfono');
    }

    public function test_solo_se_guarda_lo_elegido_distinto_y_de_la_lista(): void
    {
        $this->assertSame(
            [7 => 'ambos', 9 => 'telefono'],
            Audiencia::numerosElegidos(['9' => 'telefono', 7 => 'ambos', 8 => 'telefono2', 5 => 'ambos', 6 => 'x'], 'telefono2', [6, 7, 8, 9])
        );
    }

    public function test_el_cliente_con_solo_el_telefono_2_tambien_entra(): void
    {
        $c = fn (int $id, ?string $p1, ?string $p2) => (object) [
            'client_id' => $id, 'estado' => 'Activo', 'phone' => $p1, 'phone2' => $p2,
            'nombre' => "Cliente {$id}", 'nomenclatura' => null, 'monto' => 0,
        ];
        $r = Audiencia::resumir(collect([
            $c(1, '5500000101', '5500000201'),
            $c(2, null, '5500000202'),
            $c(3, 'sin número', ''),
        ]), ['estados' => ['Activo']], true);

        $this->assertSame(2, $r['clientes_n']);
        $this->assertSame(1, $r['sin_telefono']);
        $this->assertSame(['id' => 1, 'telefono' => '5500000101', 'telefono2' => '5500000201'], array_intersect_key($r['clientes'][0], array_flip(['id', 'telefono', 'telefono2'])));
        $this->assertSame([null, '5500000202'], [$r['clientes'][1]['telefono'], $r['clientes'][1]['telefono2']]);

        $f = Audiencia::resumirFija(collect([$c(2, null, '5500000202'), $c(3, null, null)]), true);
        $this->assertSame(1, $f['clientes_n']);
        $this->assertSame('5500000202', $f['clientes'][0]['telefono2']);
    }
}
