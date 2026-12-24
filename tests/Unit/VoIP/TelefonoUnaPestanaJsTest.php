<?php

namespace Tests\Unit\VoIP;

use PHPUnit\Framework\TestCase;

/**
 * 18-dic: una sola pestaña tiene el teléfono web. Con dos pestañas de la misma extensión, cada una le quitaba
 * el registro a la otra en Asterisk (un solo registro por extensión) y al cerrar la registrada la extensión se
 * quedaba sin teléfono hasta 10 min. Corre en Node el código real de turnoTelefono.js con el candado
 * (navigator.locks) y el canal (BroadcastChannel) de verdad: varias instancias en el mismo proceso comparten
 * candado como varias pestañas del navegador. También los métodos reales del teléfono (MegaVozTelefono.vue).
 */
class TelefonoUnaPestanaJsTest extends TestCase
{
    private const MODULO = 'resources/js/components/megavoz/turnoTelefono.js';
    private const TELEFONO = 'resources/js/components/megavoz/MegaVozTelefono.vue';

    private static function raiz(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function bloque(string $codigo, string $inicio): string
    {
        $i = strpos($codigo, $inicio);
        if ($i === false) {
            return '';
        }
        $i += strlen($inicio);
        for ($nivel = 1, $j = $i; $j < strlen($codigo) && $nivel > 0; $j++) {
            $nivel += ['{' => 1, '}' => -1][$codigo[$j]] ?? 0;
        }

        return substr($codigo, $i, $j - $i - 1);
    }

    private function node(string $js): array
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        $archivo = tempnam(sys_get_temp_dir(), 'turno') . '.mjs';
        file_put_contents($archivo, $js);
        $salida = (string) shell_exec('timeout 30 ' . escapeshellarg($node) . ' --no-warnings ' . escapeshellarg($archivo) . ' 2>&1');
        @unlink($archivo);
        $r = json_decode(trim($salida), true);
        $this->assertIsArray($r, $salida);

        return $r;
    }

    private function preparar(): string
    {
        $modulo = json_encode('file://' . self::raiz() . '/' . self::MODULO);

        return <<<JS
const { turnoTelefono } = await import({$modulo});
const espera = (ms) => new Promise((ok) => setTimeout(ok, ms));
const eventos = [];
// Como en el navegador: el turno (la función) llega un momento después de que se concede el candado.
const tardado = (ms = 5) => ({ request: (n, o, cb) => navigator.locks.request(n, o, (l) => espera(ms).then(() => cb(l))) });
const pestana = (nombre, numero = '9901', mas = {}) => turnoTelefono({
    numero,
    alTomar: () => eventos.push(nombre + ' toma'),
    alPerder: () => eventos.push(nombre + ' suelta'),
    alCambiarOtra: (ll) => eventos.push(nombre + ' ve ' + (ll?.fase ? ll.fase + ' ' + ll.remoto : 'nada')),
    ...mas,
});
JS;
    }

    public function test_solo_una_pestana_tiene_el_telefono_y_al_cerrarla_lo_toma_otra(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const a = pestana('A');
await espera(30);
const b = pestana('B');
await espera(30);
const r = { alAbrir: [...eventos], aTiene: a.tiene(), bTieneAlAbrir: b.tiene() };
eventos.length = 0;
a.soltar();                      // se cierra la pestaña que lo tiene
await espera(30);
r.alCerrar = [...eventos];
r.bTiene = b.tiene();
const otra = pestana('X', '9902');  // otra extensión en el mismo navegador: su propio candado
await espera(30);
r.otraExtension = otra.tiene();
b.soltar(); otra.soltar();
console.log(JSON.stringify(r));
JS);

        $this->assertSame(['A toma'], array_values(array_filter($r['alAbrir'], fn ($e) => ! str_contains($e, ' ve '))), 'la segunda pestaña no se registra');
        $this->assertTrue($r['aTiene']);
        $this->assertFalse($r['bTieneAlAbrir']);
        $this->assertContains('A suelta', $r['alCerrar']);
        $this->assertContains('B toma', $r['alCerrar'], 'al cerrar la que lo tiene, la otra lo toma sola');
        $this->assertTrue($r['bTiene']);
        $this->assertTrue($r['otraExtension'], 'otra extensión no espera a esta');
    }

    public function test_usar_aqui_se_lo_quita_a_la_otra_que_vuelve_a_la_fila(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const a = pestana('A');
await espera(30);
const c = pestana('C');           // en fila antes que B
const b = pestana('B');
await espera(30);
eventos.length = 0;
b.pasarAqui();
await espera(40);
const r = { alPasar: [...eventos], aTiene: a.tiene(), bTiene: b.tiene(), cTiene: c.tiene() };
eventos.length = 0;
b.soltar();                       // se cierra B: la toma la primera en la fila (C), no A
await espera(40);
r.alCerrarB = [...eventos];
eventos.length = 0;
c.soltar();
await espera(40);
r.alCerrarC = [...eventos];       // A volvió a la fila al perderlo: ahora le toca
a.soltar();
console.log(JSON.stringify(r));
JS);

        // B se registra un instante antes de que A suelte el suyo: cada pestaña tiene su propio contacto en
        // Asterisk y la baja de A solo quita el de A.
        $pasar = array_values(array_filter($r['alPasar'], fn ($e) => ! str_contains($e, ' ve ')));
        sort($pasar);
        $this->assertSame(['A suelta', 'B toma'], $pasar);
        $this->assertFalse($r['aTiene']);
        $this->assertTrue($r['bTiene']);
        $this->assertFalse($r['cTiene']);
        $this->assertContains('C toma', $r['alCerrarB']);
        $this->assertNotContains('A toma', $r['alCerrarB']);
        $this->assertContains('A toma', $r['alCerrarC']);
    }

    /** Al pedirlo con «Usar aquí», la pestaña deja su lugar en la fila: después no se cuela por delante. */
    public function test_al_pedirlo_deja_su_lugar_en_la_fila(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const a = pestana('A');
await espera(30);
const b = pestana('B');           // fila: B, C
const c = pestana('C');
await espera(30);
b.pasarAqui();                    // B lo toma; A va al final: C, A
await espera(40);
a.pasarAqui();                    // A lo recupera; B va al final: C, B
await espera(40);
eventos.length = 0;
a.soltar();                       // le toca a C, no a B
await espera(40);
const r = { alCerrarA: eventos.filter((e) => e.endsWith('toma')) };
b.soltar(); c.soltar();
console.log(JSON.stringify(r));
JS);

        $this->assertSame(['C toma'], $r['alCerrarA']);
    }

    public function test_las_demas_pestanas_saben_si_hay_una_llamada(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const a = pestana('A');
await espera(30);
a.avisarLlamada('activa', '5500000000');   // ya estaba en una llamada…
const b = pestana('B');                    // …cuando se abre otra pestaña: pregunta y se entera
await espera(40);
const r = { alAbrir: eventos.filter((e) => e.startsWith('B ve')) };
eventos.length = 0;
a.avisarLlamada(null);
await espera(30);
a.avisarLlamada('entrante', '5511111111');
await espera(30);
b.avisarLlamada('saliente', '1');          // la que no tiene el teléfono no avisa nada
await espera(30);
r.despues = eventos.filter((e) => e.includes(' ve '));
eventos.length = 0;
a.soltar();
await espera(40);
r.alCerrarA = eventos.filter((e) => e.includes(' ve '));
b.soltar();
console.log(JSON.stringify(r));
JS);

        $this->assertSame(['B ve activa 5500000000'], $r['alAbrir']);
        $this->assertSame(['B ve nada', 'B ve entrante 5511111111'], $r['despues']);
        $this->assertSame([], $r['alCerrarA'], 'B ya tiene el teléfono: no ve llamadas de otra');
    }

    /** Una pestaña que se cierra de golpe a media llamada no alcanza a avisar: quien toma el teléfono lo borra. */
    public function test_la_que_toma_el_telefono_borra_la_llamada_de_la_que_se_cerro_de_golpe(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
class CanalMudo extends BroadcastChannel {
    postMessage(m) { if (! CanalMudo.mudo) super.postMessage(m); }
}
const a = pestana('A', '9901', { Canal: CanalMudo });
await espera(30);
const b = pestana('B');
const c = pestana('C');
await espera(30);
a.avisarLlamada('activa', '5500000000');
await espera(30);
b.avisarLlamada('saliente', '1');          // B no tiene el teléfono: no avisa nada a C
await espera(30);
const r = { conLlamada: eventos.filter((e) => e.startsWith('C ve')) };
eventos.length = 0;
CanalMudo.mudo = true;                     // A se cierra de golpe: no alcanza a avisar
a.soltar();
await espera(40);
r.alCerrarA = eventos.filter((e) => e.startsWith('C ve') || e.endsWith('toma'));
b.soltar(); c.soltar();
console.log(JSON.stringify(r));
JS);

        $this->assertSame('C ve activa 5500000000', end($r['conLlamada']));
        $this->assertNotContains('C ve saliente 1', $r['conLlamada'], 'B no tiene el teléfono: no avisa');
        $this->assertSame(['B toma', 'C ve nada'], $r['alCerrarA']);
    }

    /** Decisión del usuario: el teléfono no se mueve solo, ni al abrir una pestaña a la vista. */
    public function test_abrir_una_pestana_a_la_vista_no_se_lleva_el_telefono(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const vista = { visibilityState: 'visible', addEventListener() {}, removeEventListener() {} };
const a = pestana('A', '9901', { documento: vista });
await espera(30);
const f = pestana('F', '9901', { documento: vista });     // otra pestaña a la vista
await espera(400);
const r = { quien: [a.tiene(), f.tiene()] };
eventos.length = 0;
a.soltar();                                               // al cerrar A, la siguiente de la fila
await espera(40);
r.alCerrarA = eventos.filter((e) => e.endsWith('toma'));
f.soltar();
console.log(JSON.stringify(r));
JS);

        $this->assertSame([true, false], $r['quien']);
        $this->assertSame(['F toma'], $r['alCerrarA']);
    }

    /** Si le quitan el turno justo cuando le llega (concedido y robado antes de correr), vuelve a la fila. */
    public function test_si_le_quitan_el_turno_al_llegar_vuelve_a_la_fila(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const a = pestana('A');
await espera(20);
const b = pestana('B', '9901', { locks: tardado(30) });
await espera(20);
const c = pestana('C');
await espera(20);
a.soltar();            // a B se le concede; su turno le llega 30 ms después
await espera(5);
c.pasarAqui();         // C se lo quita en ese rato
await espera(60);
const r = { quien: [b.tiene(), c.tiene()] };
eventos.length = 0;
c.soltar();            // al cerrar C, B lo toma: no se quedó fuera de la fila
await espera(80);
r.alCerrarC = [b.tiene(), eventos.filter((e) => e.endsWith('toma'))];
b.soltar();
console.log(JSON.stringify(r));
JS);

        $this->assertSame([false, true], $r['quien']);
        $this->assertSame([true, ['B toma']], $r['alCerrarC']);
    }

    /** Si la que tiene el teléfono no está conectada, las demás lo saben (si no, se pierden llamadas sin notarlo). */
    public function test_las_demas_saben_si_la_que_lo_tiene_esta_conectada(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const vistos = [];
const a = pestana('A');
await espera(30);
const b = pestana('B', '9901', { alCambiarOtra: (o) => vistos.push(o) });
await espera(30);
a.avisarConexion('registrado');
await espera(20);
a.avisarConexion('error');
await espera(20);
const c = pestana('C', '9901', { alCambiarOtra: (o) => vistos.push({ c: true, ...o }) });   // se entera al abrir
await espera(40);
b.avisarConexion('registrado');                 // B no lo tiene: no avisa
await espera(30);
a.soltar(); b.soltar(); c.soltar();
console.log(JSON.stringify(vistos));
JS);

        $this->assertSame([
            ['registro' => null, 'fase' => null, 'remoto' => ''],
            ['registro' => 'registrado', 'fase' => null, 'remoto' => ''],
            ['registro' => 'error', 'fase' => null, 'remoto' => ''],
            ['registro' => 'error', 'fase' => null, 'remoto' => ''],   // A le contesta a C para todas
            ['c' => true, 'registro' => 'error', 'fase' => null, 'remoto' => ''],
        ], $r);
    }

    /** Doble clic en «Usar el teléfono aquí»: un solo teléfono, que no se queda colgado. */
    public function test_doble_clic_en_usar_aqui_no_arranca_dos_telefonos(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
let pedidos = 0;
const lento = tardado();
const contados = { request: (...x) => { pedidos++; return lento.request(...x); } };
const a = pestana('A');
await espera(30);
const b = pestana('B', '9901', { locks: contados });
await espera(30);
eventos.length = 0;
b.pasarAqui(); b.pasarAqui(); b.pasarAqui();
await espera(50);
const r = { alPasar: eventos.filter((e) => ! e.includes(' ve ')).sort(), bTiene: b.tiene(), pedidos };
eventos.length = 0;
b.soltar();                                         // al cerrar B, A lo recupera
await espera(40);
r.alCerrarB = eventos.filter((e) => ! e.includes(' ve '));
a.soltar();
console.log(JSON.stringify(r));
JS);

        $this->assertSame(['A suelta', 'B toma'], $r['alPasar']);
        $this->assertTrue($r['bTiene']);
        $this->assertSame(2, $r['pedidos'], 'la fila al abrir y un solo «Usar aquí»');
        $this->assertSame(['B suelta', 'A toma'], $r['alCerrarB']);
    }

    /** Si el turno le llega dos veces a la misma pestaña, no arranca un segundo teléfono. */
    public function test_el_turno_repetido_no_arranca_otro_telefono(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
// Un candado que se lo da a todos los que lo piden: la pestaña no debe confiar en que no pase.
const generoso = { request: (nombre, opciones, cb) => new Promise((ok) => queueMicrotask(() => cb().then(ok))) };
const t = pestana('A', '9901', { locks: generoso });   // pide su lugar en la fila…
t.pasarAqui();                                         // …y «Usar aquí» antes de que le llegue
await espera(20);
const r = { tomas: eventos.filter((e) => e === 'A toma').length, tiene: t.tiene() };
t.soltar();
console.log(JSON.stringify(r));
JS);

        $this->assertSame(1, $r['tomas']);
        $this->assertTrue($r['tiene']);
    }

    /** Si dos pestañas piden «Usar aquí» a la vez, la que pierde vuelve a la fila en ese momento. */
    public function test_la_que_pierde_el_usar_aqui_vuelve_a_la_fila(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const a = pestana('A');
await espera(30);
const b = pestana('B', '9901', { locks: tardado() });
const c = pestana('C');
await espera(30);
b.pasarAqui(); c.pasarAqui();                      // C le gana a B antes de que a B le llegue el turno
await espera(40);
const r = { quien: [a.tiene(), b.tiene(), c.tiene()], alPedir: eventos.filter((e) => e.endsWith('toma')) };
eventos.length = 0;
c.soltar();
await espera(40);
const primero = [a, b].find((p) => p.tiene());
primero?.soltar();
await espera(40);
r.despues = eventos.filter((e) => e.endsWith('toma')).sort();
a.soltar(); b.soltar();
console.log(JSON.stringify(r));
JS);

        $this->assertSame([false, false, true], $r['quien'], 'a B le llega tarde el turno que ya le quitaron: no arranca otro teléfono');
        $this->assertNotContains('B toma', $r['alPedir']);
        $this->assertSame(['A toma', 'B toma'], $r['despues'], 'A y B siguen en la fila');
    }

    /** Si deja la fila justo cuando le llega el turno (se congela) y luego se lo quitan, lo suelta igual. */
    public function test_si_se_lo_quitan_despues_de_dejar_la_fila_lo_suelta(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const doc = new EventTarget();
const b = pestana('B');
await espera(30);
const a = pestana('A', '9901', { locks: tardado(30), documento: doc });
await espera(30);
b.soltar();                                  // a A se le concede el candado, pero el turno le llega después…
await espera(5);
doc.dispatchEvent(new Event('freeze'));      // …y en ese rato deja la fila
await espera(50);
const r = { aTiene: a.tiene() };
eventos.length = 0;
const c = pestana('C');
c.pasarAqui();                               // C se lo quita
await espera(30);
r.alQuitarselo = [eventos.filter((e) => e.startsWith('A ') && ! e.includes(' ve ')), a.tiene()];
a.soltar(); c.soltar();
console.log(JSON.stringify(r));
JS);

        $this->assertTrue($r['aTiene']);
        $this->assertSame([['A suelta'], false], $r['alQuitarselo']);
    }

    /** Si el teléfono no arranca, se reintenta en un rato: no se lo pasan en bucle. */
    public function test_si_el_telefono_no_arranca_no_se_lo_pasan_en_bucle(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
let intentos = 0;
const falla = (nombre) => turnoTelefono({
    numero: '9901', reintentoMs: 150,
    alTomar: () => { intentos++; eventos.push(nombre + ' toma'); throw new Error('sin WebSocket'); },
    alPerder: () => eventos.push(nombre + ' suelta'),
});
const a = falla('A');
const b = falla('B');
await espera(100);
const r = { enCienMs: intentos };
await espera(150);
r.despues = intentos;
a.soltar(); b.soltar();
console.log(JSON.stringify(r));
JS);

        $this->assertSame(2, $r['enCienMs'], 'cada una lo intenta una vez y espera');
        $this->assertGreaterThan(2, $r['despues'], 'y lo vuelve a intentar después');
        $this->assertLessThanOrEqual(4, $r['despues']);
    }

    /** Una pestaña que el navegador congela sale de la fila (no puede registrarse) y vuelve al despertar. */
    public function test_la_pestana_congelada_sale_de_la_fila(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const doc = new EventTarget();
doc.visibilityState = 'hidden';
const a = pestana('A');
await espera(30);
const b = pestana('B', '9901', { documento: doc });
const c = pestana('C');
await espera(30);
doc.dispatchEvent(new Event('freeze'));
eventos.length = 0;
a.soltar();                                         // le tocaba a B, pero está congelada: la toma C
await espera(40);
const r = { alCerrarA: eventos.filter((e) => e.endsWith('toma')) };
doc.dispatchEvent(new Event('resume'));             // B vuelve a la fila
await espera(20);
eventos.length = 0;
c.soltar();
await espera(40);
r.alCerrarC = eventos.filter((e) => e.endsWith('toma'));
b.soltar();
console.log(JSON.stringify(r));
JS);

        $this->assertSame(['C toma'], $r['alCerrarA']);
        $this->assertSame(['B toma'], $r['alCerrarC']);
    }

    public function test_sin_candado_en_el_navegador_se_registra_como_antes(): void
    {
        $modulo = json_encode('file://' . self::raiz() . '/' . self::MODULO);
        $r = $this->node(<<<JS
const { turnoTelefono } = await import({$modulo});
const eventos = [];
const t = turnoTelefono({ numero: '9901', locks: null, alTomar: () => eventos.push('toma'), alPerder: () => eventos.push('suelta') });
const r = { conCandado: t.conCandado, alAbrir: [...eventos] };
t.soltar();
r.alCerrar = eventos;
console.log(JSON.stringify(r));
JS);

        $this->assertFalse($r['conCandado']);
        $this->assertSame(['toma'], $r['alAbrir']);
        $this->assertSame(['toma', 'suelta'], $r['alCerrar']);
    }

    public function test_el_telefono_espera_su_turno_y_suelta_el_registro_al_perderlo(): void
    {
        $vue = file_get_contents(self::raiz() . '/' . self::TELEFONO);
        $tomar = self::bloque($vue, 'tomarTurno(cred) {');
        $soltar = self::bloque($vue, 'soltarUA() {');
        $usar = self::bloque($vue, 'usarAqui() {');
        foreach ([$tomar, $soltar, $usar] as $b) {
            $this->assertNotSame('', $b);
        }
        $modulo = json_encode('file://' . self::raiz() . '/' . self::MODULO);
        $estados = json_encode('file://' . self::raiz() . '/resources/js/components/module/voip/estadoTelefonos.js');

        $r = $this->node(<<<JS
const { turnoTelefono } = await import({$modulo});
const { avisarRegistro } = await import({$estados});
globalThis.window = new EventTarget();
const avisos = [];
window.addEventListener('megavoz:registro', (e) => avisos.push(e.detail));
const espera = (ms) => new Promise((ok) => setTimeout(ok, ms));
const detenidos = [];
const telefono = (nombre) => ({
    nombre, numero: '9901', ua: null, sesion: null, estadoLlamada: null, estado: 'inactivo',
    enOtraPestana: false, llamadaEnOtra: null, registroEnOtra: null, limpias: 0,
    iniciarUA(cred) { this.ua = { stop: () => detenidos.push(this.nombre) }; this.estado = 'registrando'; },
    limpiarSesion() { this.limpias++; this.sesion = null; this.estadoLlamada = null; },
    dejarDeVigilar() {},
    tomarTurno(cred) { {$tomar} },
    soltarUA() { {$soltar} },
    usarAqui() { {$usar} },
});
const vista = (t) => ({ estado: t.estado, otra: t.enOtraPestana, conUA: !! t.ua });
const a = telefono('A'); a.tomarTurno({ numero: '9901' });
await espera(30);
const b = telefono('B'); b.tomarTurno({ numero: '9901' });
await espera(30);
const r = { alAbrir: [vista(a), vista(b)], llamadaAlAbrir: b.llamadaEnOtra };
a._turno.avisarConexion('error');
await espera(20);
r.conexion = [b.registroEnOtra, b.llamadaEnOtra];
a._turno.avisarLlamada('activa', '5500000000');
await espera(20);
r.llamada = b.llamadaEnOtra;
b.usarAqui();                                  // con una llamada en A: no se la quita
await espera(30);
r.conLlamada = [vista(a), vista(b)];
a._turno.avisarLlamada(null);
await espera(20);
r.sinLlamada = b.llamadaEnOtra;
b.usarAqui();
await espera(40);
r.alPasar = [vista(a), vista(b)];
r.detenidos = [...detenidos];
r.avisos = [...avisos];
a._turno.soltar(); b._turno.soltar();
console.log(JSON.stringify(r));
JS);

        $this->assertSame([['estado' => 'registrando', 'otra' => false, 'conUA' => true], ['estado' => 'otra_pestana', 'otra' => true, 'conUA' => false]], $r['alAbrir']);
        $this->assertNull($r['llamadaAlAbrir']);
        $this->assertSame(['error', null], $r['conexion'], 'sabe que allá no está conectado; eso no es una llamada');
        $this->assertSame(['fase' => 'activa', 'remoto' => '5500000000'], $r['llamada']);
        $this->assertSame($r['alAbrir'], $r['conLlamada'], 'no se le quita el teléfono a una pestaña con una llamada');
        $this->assertNull($r['sinLlamada']);
        $this->assertSame([['estado' => 'otra_pestana', 'otra' => true, 'conUA' => false], ['estado' => 'registrando', 'otra' => false, 'conUA' => true]], $r['alPasar']);
        $this->assertSame(['A'], $r['detenidos'], 'A suelta su registro');
        $this->assertSame([['numero' => '9901', 'registrado' => false]], $r['avisos']);
    }

    /** Panel que abre la llamada de otra pestaña, burbuja si allá no está conectado y «Atrás» del navegador. */
    public function test_el_panel_la_burbuja_y_el_atras_del_navegador(): void
    {
        $vue = file_get_contents(self::raiz() . '/' . self::TELEFONO);
        $partes = [];
        foreach (['llamadaEnOtra(llamada, antes) {', 'estadoBurbuja() {', 'alOcultarPagina(e) {', 'alMostrarPagina(e) {', 'abierto(v) {', 'etiquetaEstado() {'] as $inicio) {
            $partes[] = self::bloque($vue, $inicio);
            $this->assertNotSame('', end($partes), $inicio);
        }
        [$watch, $burbuja, $ocultar, $mostrar, $abierto, $etiqueta] = $partes;

        $r = $this->node(<<<JS
globalThis.document = { visibilityState: 'visible' };
const t = {
    _abierto: false, enOtraPestana: true, registroEnOtra: null, estado: 'otra_pestana', _turno: null, _cred: null, tomas: 0,
    timbres: 0, timbreSonando: false,
    get abierto() { return this._abierto; },
    set abierto(v) { const antes = this._abierto; this._abierto = v; if (antes !== v) this.alCambiarAbierto(v); },   // como el watch de Vue
    alCambiarAbierto(v) { {$abierto} },
    iniciarTimbreEntrante() { this.timbres++; this.timbreSonando = true; },
    detenerTonoLlamando() { this.timbreSonando = false; },
    get estadoBurbuja() { return this.burbuja(); },
    etiqueta() { {$etiqueta} },
    tomarTurno(cred) { this.tomas++; this._turno = { soltar: () => { this.soltado = true; } }; },
    watch(llamada, antes) { {$watch} },
    burbuja() { {$burbuja} },
    alOcultarPagina(e) { {$ocultar} },
    alMostrarPagina(e) { {$mostrar} },
};
const r = {};
t.watch({ fase: 'entrante', remoto: '1' }, null);           r.suena = [t.abierto, t.timbreSonando];
t.abierto = false;                                           // lo cierra mientras suena
t.watch({ fase: 'entrante', remoto: '1' }, { fase: 'entrante', remoto: '1' });   r.noSeReabre = t.abierto;
t.watch({ fase: 'activa', remoto: '1' }, { fase: 'entrante', remoto: '1' });     r.alContestarAlla = [t.abierto, t.timbreSonando];
t.watch(null, { fase: 'activa', remoto: '1' });
t.watch({ fase: 'entrante', remoto: '2' }, null);
t.watch(null, { fase: 'entrante', remoto: '2' });            r.alColgarAlla = [t.abierto, t.timbreSonando];
t.watch({ fase: 'entrante', remoto: '4' }, null);
t.abierto = false; t.abierto = true;                         // lo cierra y lo vuelve a abrir a mano
t.watch({ fase: 'activa', remoto: '4' }, { fase: 'entrante', remoto: '4' });     r.reabiertoAMano = t.abierto;
t.watch(null, { fase: 'activa', remoto: '4' });
document.visibilityState = 'hidden';
t.abierto = false; const antes = t.timbres;
t.watch({ fase: 'entrante', remoto: '5' }, null);           r.deFondo = [t.timbres - antes, t.abierto];
t.watch(null, { fase: 'entrante', remoto: '5' });
t.abierto = true;                                            // abierto por la persona
t.watch({ fase: 'entrante', remoto: '3' }, null);
t.watch(null, { fase: 'entrante', remoto: '3' });            r.abiertoPorLaPersona = t.abierto;
r.burbuja = [];
for (const reg of [null, 'registrando', 'registrado', 'error', 'inactivo']) { t.registroEnOtra = reg; r.burbuja.push(t.burbuja()); }
r.etiquetas = [];
for (const reg of [null, 'error']) { t.registroEnOtra = reg; r.etiquetas.push(t.etiqueta()); }
t.enOtraPestana = false; t.estado = 'registrado'; t.registroEnOtra = 'error'; r.burbuja.push(t.burbuja());
t._cred = { numero: '9901' }; t.tomarTurno(t._cred); t.tomas = 0;
t.alOcultarPagina({ persisted: false });                     r.alCerrar = [!! t.soltado, !! t._turno];
t.alOcultarPagina({ persisted: true });                      r.alGuardar = [!! t.soltado, !! t._turno];
t.alMostrarPagina({ persisted: true });                      r.alVolver = [t.tomas, !! t._turno];
t.alMostrarPagina({ persisted: true });                      r.otraVez = t.tomas;
console.log(JSON.stringify(r));
JS);

        $this->assertSame([true, true], $r['suena'], 'si suena allá, aquí se abre el panel y suena también la pestaña que se ve');
        $this->assertFalse($r['noSeReabre'], 'si lo cerró mientras suena, no se reabre');
        $this->assertSame([false, false], $r['alContestarAlla']);
        $this->assertSame([false, false], $r['alColgarAlla']);
        $this->assertTrue($r['reabiertoAMano'], 'si lo cerró y lo volvió a abrir a mano, no se le cierra');
        $this->assertSame([0, true], $r['deFondo'], 'una pestaña de fondo no suena; solo abre el panel');
        $this->assertTrue($r['abiertoPorLaPersona'], 'si lo abrió la persona, no se le cierra');
        $this->assertSame(['otra_pestana', 'otra_pestana', 'otra_pestana', 'error', 'error', 'registrado'], $r['burbuja']);
        $this->assertSame(['Abierto en otra pestaña', 'En otra pestaña, sin conexión'], $r['etiquetas']);
        $this->assertSame([false, true], $r['alCerrar'], 'al cerrar la pestaña el navegador suelta el candado solo');
        $this->assertSame([true, false], $r['alGuardar']);
        $this->assertSame([1, true], $r['alVolver']);
        $this->assertSame(1, $r['otraVez']);
    }

    public function test_el_telefono_lo_usa(): void
    {
        $vue = file_get_contents(self::raiz() . '/' . self::TELEFONO);

        $this->assertStringContainsString("import { turnoTelefono } from './turnoTelefono.js';", $vue);
        $this->assertStringContainsString('this.tomarTurno(body);', self::bloque($vue, 'async mounted() {'));
        $this->assertStringNotContainsString('this.iniciarUA(body)', self::bloque($vue, 'async mounted() {'));
        $this->assertStringContainsString('if (this._turno) this._turno.soltar();', self::bloque($vue, 'beforeUnmount() {'));
        $this->assertStringContainsString('this._turno?.avisarLlamada(fase, this.remotoId);', self::bloque($vue, 'estadoLlamada(fase) {'));
        // Los avisos de un registro ya soltado no pisan «en otra pestaña».
        foreach (['registered', 'unregistered', 'registrationFailed'] as $evento) {
            $this->assertMatchesRegularExpression("/this\.ua\.on\('{$evento}', \(\) => \{\s*if \(this\.ua !== ua\) return;/", $vue);
        }
        $this->assertMatchesRegularExpression('/<div v-if="enOtraPestana" class="mv-otra">.*?@click="usarAqui" :disabled="!! llamadaEnOtra"/s', $vue);
        $this->assertStringContainsString('this._turno?.avisarConexion(e);', self::bloque($vue, 'estado(e) {'));
        $this->assertStringContainsString("'mv-bubble--' + estadoBurbuja", $vue);
        $this->assertStringContainsString("<span class=\"mv-dot\" :class=\"'mv-dot--' + estadoBurbuja\"></span>", $vue);
        $this->assertMatchesRegularExpression("/this\.ua\.on\('disconnected', \(\) => \{\s*if \(this\.ua !== ua\) return;\s*const estaba = this\.estado;\s*this\.estado = 'error';\s*if \(estaba === 'registrado'\) avisarRegistro\(cred\.numero, false\);/", $vue);
        // (24-dic: se arma con las credenciales más recientes; ver TelefonoWebConexionJsTest.)
        $this->assertStringContainsString('this.registroEnOtra = null; this._fallosRegistro = 0; this.iniciarUA(this._cred);', self::bloque($vue, 'tomarTurno(cred) {'));
        foreach (['pagehide' => 'alOcultarPagina', 'pageshow' => 'alMostrarPagina'] as $evento => $metodo) {
            $this->assertStringContainsString("window.addEventListener('{$evento}', this.{$metodo});", self::bloque($vue, 'async mounted() {'));
            $this->assertStringContainsString("window.removeEventListener('{$evento}', this.{$metodo});", self::bloque($vue, 'beforeUnmount() {'));
        }
        // Nunca dos teléfonos en la misma pestaña, y uno ya soltado no toma llamadas.
        $iniciar = self::bloque($vue, 'iniciarUA(cred) {');
        $this->assertMatchesRegularExpression('/^\s*\/\/[^\n]*\n\s*if \(this\.ua\) \{\s*const viejo = this\.ua;\s*this\.ua = null;\s*try \{ viejo\.stop\(\); \}/', $iniciar);
        // (24-dic: el manejador de llamadas nuevas pasó a alLlegarSesion; ver TelefonoWebLlamadasJsTest.)
        $this->assertStringContainsString("this.ua.on('newRTCSession', (data) => this.alLlegarSesion(data, ua));", $iniciar);
        $this->assertMatchesRegularExpression("/^\s*\/\/[^\n]*\n\s*if \(this\.ua !== ua\) \{\s*data\.session\.terminate\(\);\s*return;/", self::bloque($vue, 'alLlegarSesion(data, ua) {'));
        $this->assertStringContainsString('<p v-else-if="[\'error\', \'inactivo\'].includes(registroEnOtra)" class="mv-otra-txt mv-otra-txt--mal">', $vue);
    }
}
