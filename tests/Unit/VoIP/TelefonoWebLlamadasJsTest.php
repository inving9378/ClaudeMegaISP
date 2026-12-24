<?php

namespace Tests\Unit\VoIP;

use PHPUnit\Framework\TestCase;

/**
 * 24-dic: las llamadas al teléfono web. Corre en Node los métodos reales de MegaVozTelefono.vue con una sesión
 * de JsSIP de mentira y un reloj a mano (nada espera de verdad).
 *
 * La vuelta siguiente: al terminar o cancelarse una llamada el teléfono se quedaba 2 s «ocupado» con el
 * mensaje final, y la llamada que llegara en ese rato se rechazaba sola (480). Un grupo que vuelve a timbrar lo
 * hace en el mismo segundo: el teléfono web sonaba una vuelta sí y otra no.
 *
 * Contestar y marcar: tras el clic en «Contestar» la pantalla seguía en «Llamada entrante…», sin timbre, hasta
 * que el navegador entregaba el micrófono (más de 10 s si la persona no veía el aviso de permiso) y la central
 * seguía timbrando sin enterarse; al marcar sonaba «timbrando» desde el clic aunque la llamada no hubiera salido.
 */
class TelefonoWebLlamadasJsTest extends TestCase
{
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
        $archivo = tempnam(sys_get_temp_dir(), 'telweb') . '.mjs';
        file_put_contents($archivo, $js);
        $salida = (string) shell_exec('timeout 30 ' . escapeshellarg($node) . ' --no-warnings ' . escapeshellarg($archivo) . ' 2>&1');
        @unlink($archivo);
        $r = json_decode(trim($salida), true);
        $this->assertIsArray($r, $salida);

        return $r;
    }

    /** El teléfono con sus métodos reales, una sesión de mentira y el reloj a mano (avanzar(ms)). */
    private function preparar(): string
    {
        $vue = file_get_contents(self::raiz() . '/' . self::TELEFONO);
        $metodos = [];
        foreach ([
            'alLlegarSesion(data, ua)', 'engancharSesion()', 'terminarConMensaje(mensaje, despues = null)',
            'limpiarSesion()', 'mensajeDeFallo(data)', 'contestar()', 'colgar()', 'llamar()',
            'abrirMicrofono(intento)', 'soltarMicrofono()', 'mensajeMicrofono(error)',
            'async revisarMicrofono()', 'async permitirMicrofono()',
        ] as $firma) {
            $cuerpo = self::bloque($vue, $firma . ' {');
            $this->assertNotSame('', $cuerpo, $firma);
            $metodos[] = "    {$firma} { {$cuerpo} },";
        }
        // Lo que la pantalla calcula (computed), como propiedades de lectura.
        foreach (['faseVentana', 'sonando', 'textoEstado', 'etiquetaEstado', 'faltaMicro'] as $calculado) {
            $cuerpo = self::bloque($vue, $calculado . '() {');
            $this->assertNotSame('', $cuerpo, $calculado);
            $metodos[] = "    get {$calculado}() { {$cuerpo} },";
        }
        $metodos = implode("\n", $metodos);

        return <<<JS
// Como Vue: un objeto simple guardado en el teléfono se lee envuelto (no es «el mismo» al compararlo),
// salvo que se haya marcado con markRaw. Así las pruebas ven lo que pasa en el navegador.
const markRaw = (x) => { Object.defineProperty(x, '__crudo', { value: true }); return x; };
const comoVue = (obj) => new Proxy(obj, { get(t, k, r) {
    const v = Reflect.get(t, k, r);
    return v && typeof v === 'object' && Object.getPrototypeOf(v) === Object.prototype && ! v.__crudo ? new Proxy(v, {}) : v;
} });
// Reloj a mano: nada espera de verdad.
let ahora = 0, sig = 1; const pendientes = new Map();
globalThis.setTimeout = (fn, ms = 0) => { pendientes.set(sig, { fn, en: ahora + ms }); return sig++; };
globalThis.clearTimeout = (id) => { pendientes.delete(id); };
globalThis.setInterval = (fn, ms) => { pendientes.set(sig, { fn, en: ahora + ms, cada: ms }); return sig++; };
globalThis.clearInterval = globalThis.clearTimeout;
const avanzar = (ms) => {
    const fin = ahora + ms;
    for (;;) {
        const [id, t] = [...pendientes].filter(([, t]) => t.en <= fin).sort((a, b) => a[1].en - b[1].en)[0] || [];
        if (! id) break;
        ahora = t.en;
        if (t.cada) t.en += t.cada; else pendientes.delete(id);
        t.fn();
    }
    ahora = fin;
};
console.error = () => {};
const pasa = () => new Promise((ok) => setImmediate(ok));    // deja correr las promesas pendientes
// El micrófono del navegador: cada petición se queda esperando hasta que la prueba la resuelve.
const micros = [];
let permiso = { state: 'granted' };
const microfono = () => ({ pistas: [{ parada: false, stop() { this.parada = true; } }], getTracks() { return this.pistas; } });
Object.defineProperty(globalThis, 'navigator', { configurable: true, value: {
    mediaDevices: { getUserMedia: () => new Promise((ok, mal) => micros.push({ ok, mal })) },
    permissions: { query: async () => permiso },
} });
globalThis.location = { hostname: 'central.test' };
const sesion = (numero = '1001') => ({
    numero, oyentes: {}, terminada: false, connection: null, contestada: null, acabada: false,
    remote_identity: { uri: { user: numero } },
    isEnded() { return this.acabada; },
    on(ev, fn) { (this.oyentes[ev] ||= []).push(fn); },
    emit(ev, dato) { (this.oyentes[ev] || []).forEach((fn) => fn(dato)); },
    terminate() { this.terminada = true; },
    answer(opciones) { this.contestada = opciones; },
});
const ua = markRaw({ nombre: 'ua' });   // el de verdad también va con markRaw
const telefono = () => comoVue({
    ua, sesion: null, remotoId: '', estadoLlamada: null, abierto: false, minimizada: false, finalizando: false,
    mensajeFinal: '', silenciado: false, inicioLlamada: null, destino: '',
    destinoDisponible: null, fichaCliente: null, avisoFicha: '', cargandoFicha: false, _pedidoFicha: 0,
    _timerId: null, _finTimer: null, _contestando: false, \$refs: {},
    contestando: false, pasoSaliente: null, avisoLlamada: '', permisoMicro: 'granted', _intento: 0, _avisoTimer: null,
    _micro: null, _turnMudo: false, pcConfig: markRaw({ iceServers: [] }), estado: 'registrado', enOtraPestana: false,
    postLlamada: null, duracionTexto: '00:00', sinHttps: false,
    get marcado() { return { tipo: 'interno', numero: this.destino }; }, get puedeMarcar() { return this.destino !== ''; },
    get estadoBurbuja() { return this.estado; },
    timbres: 0, tonos: 0, callados: 0, post: [],
    cerrarPostLlamada() {}, cargarFicha() {}, reintentarFicha() {}, tick() {}, onRemoteTrack() {},
    fuera: 0, avisarFueraDeLaPagina() { this.fuera++; },
    iniciarTimbreEntrante() { this.timbres++; }, iniciarTonoLlamando() { this.tonos++; },
    detenerTonoLlamando() { this.callados++; },
    datosPostLlamada() { return this.estadoLlamada === 'activa' ? { numero: this.remotoId } : null; },
    iniciarPostLlamada(post) { this.post.push(post.numero); },
{$metodos}
});
const vista = (t) => ({ fase: t.estadoLlamada, fin: t.finalizando, mensaje: t.mensajeFinal, de: t.sesion?.numero ?? null });
const pantalla = (t) => ({ texto: t.textoEstado, aviso: t.avisoLlamada, sonando: t.sonando, contestando: t.contestando });
JS;
    }

    public function test_la_llamada_que_llega_justo_despues_de_cancelarse_otra_se_toma(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = telefono();
const a = sesion('1001'), b = sesion('1001');
t.alLlegarSesion({ session: a, originator: 'remote' }, ua);
const r = { sonando: vista(t) };
a.emit('failed', { cause: 'Canceled' });            // se acabó la vuelta: la central cancela
r.cancelada = vista(t);
t.alLlegarSesion({ session: b, originator: 'remote' }, ua);   // …y vuelve a timbrar en el mismo segundo
r.segunda = vista(t);
r.rechazada = b.terminada;
r.timbres = t.timbres;
avanzar(2500);                                       // el mensaje final de la primera ya no limpia nada
r.despues = vista(t);
console.log(JSON.stringify(r));
JS);

        $this->assertSame(['fase' => 'entrante', 'fin' => false, 'mensaje' => '', 'de' => '1001'], $r['sonando']);
        $this->assertSame(['fase' => 'entrante', 'fin' => true, 'mensaje' => 'Llamada cancelada', 'de' => null], $r['cancelada'], 'al cancelarse, el teléfono queda libre en el acto; el mensaje se queda en pantalla');
        $this->assertFalse($r['rechazada'], 'la vuelta siguiente no se rechaza');
        $this->assertSame(['fase' => 'entrante', 'fin' => false, 'mensaje' => '', 'de' => '1001'], $r['segunda']);
        $this->assertSame(2, $r['timbres'], 'vuelve a sonar');
        $this->assertSame($r['segunda'], $r['despues'], 'el mensaje de la primera no borra la segunda dos segundos después');
    }

    public function test_un_aviso_tardio_de_la_llamada_anterior_no_toca_la_nueva(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = telefono();
const a = sesion('1001'), b = sesion('1002');
t.alLlegarSesion({ session: a, originator: 'remote' }, ua);
a.emit('getusermediafailed');
t.alLlegarSesion({ session: b, originator: 'remote' }, ua);
const r = { nueva: vista(t) };
a.emit('failed', { cause: 'USER_DENIED_MEDIA_ACCESS' });    // JsSIP avisa dos veces del mismo fallo
a.emit('ended');
a.emit('accepted');
r.trasAvisos = vista(t);
avanzar(2500);
r.despues = vista(t);
b.emit('accepted');
r.activa = vista(t);
console.log(JSON.stringify(r));
JS);

        $this->assertSame(['fase' => 'entrante', 'fin' => false, 'mensaje' => '', 'de' => '1002'], $r['nueva']);
        $this->assertSame($r['nueva'], $r['trasAvisos']);
        $this->assertSame($r['nueva'], $r['despues']);
        $this->assertSame('activa', $r['activa']['fase']);
    }

    public function test_con_una_llamada_viva_la_nueva_se_rechaza(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = telefono();
const a = sesion('1001'), b = sesion('1002'), c = sesion('1003'), d = sesion('1004');
t.alLlegarSesion({ session: a, originator: 'remote' }, ua);
t.alLlegarSesion({ session: b, originator: 'remote' }, ua);   // timbrando otra
const r = { timbrando: [b.terminada, vista(t)] };
a.emit('accepted');
t.alLlegarSesion({ session: c, originator: 'remote' }, ua);   // hablando
r.hablando = [c.terminada, vista(t)];
t.alLlegarSesion({ session: d, originator: 'remote' }, { nombre: 'otro' });   // de un teléfono ya soltado
r.soltado = d.terminada;
console.log(JSON.stringify(r));
JS);

        $this->assertSame([true, ['fase' => 'entrante', 'fin' => false, 'mensaje' => '', 'de' => '1001']], $r['timbrando']);
        $this->assertSame([true, ['fase' => 'activa', 'fin' => false, 'mensaje' => '', 'de' => '1001']], $r['hablando']);
        $this->assertTrue($r['soltado']);
    }

    public function test_el_mensaje_final_dura_dos_segundos_y_lo_de_tickets_no_se_abre_sobre_otra_llamada(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = telefono();
const a = sesion('5500000001');
t.alLlegarSesion({ session: a, originator: 'remote' }, ua);
a.emit('accepted');
a.emit('ended');
const r = { alColgar: vista(t) };
avanzar(1900);
r.casi = vista(t);
avanzar(200);
r.limpio = [vista(t), [...t.post]];

// Otra llamada hablada que termina, y entra una nueva antes de los 2 s: lo de Tickets de la anterior no sale.
const b = sesion('5500000002'), c = sesion('1001');
t.alLlegarSesion({ session: b, originator: 'remote' }, ua);
b.emit('confirmed');
b.emit('ended');
t.alLlegarSesion({ session: c, originator: 'remote' }, ua);
avanzar(3000);
r.conOtra = [vista(t), [...t.post]];
console.log(JSON.stringify(r));
JS);

        $this->assertSame(['fase' => 'activa', 'fin' => true, 'mensaje' => 'Llamada finalizada', 'de' => null], $r['alColgar']);
        $this->assertSame($r['alColgar'], $r['casi']);
        $this->assertSame([['fase' => null, 'fin' => false, 'mensaje' => '', 'de' => null], ['5500000001']], $r['limpio']);
        $this->assertSame([['fase' => 'entrante', 'fin' => false, 'mensaje' => '', 'de' => '1001'], ['5500000001']], $r['conOtra']);
    }

    public function test_contestar_lo_dice_en_pantalla_y_le_responde_a_la_central_cuando_hay_microfono(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = telefono();
const a = sesion('1001');
t.alLlegarSesion({ session: a, originator: 'remote' }, ua);
const r = { sonando: pantalla(t) };
t.contestar();
t.contestar();                                        // doble clic
r.alClic = [pantalla(t), micros.length, a.contestada, t.callados > 0];
avanzar(1400);
r.casi = pantalla(t).aviso;
avanzar(200);
r.tarda = pantalla(t);
t.permisoMicro = 'prompt';
const b = telefono(); const s2 = sesion('1002');     // otro teléfono, sin permiso todavía
b.permisoMicro = 'prompt'; b.alLlegarSesion({ session: s2, originator: 'remote' }, ua); b.contestar(); avanzar(1600);
r.sinPermiso = b.avisoLlamada;
const micro = microfono();
micros[0].ok(micro); await pasa();
r.conMicro = [pantalla(t), a.contestada?.mediaStream === micro, a.contestada?.pcConfig === t.pcConfig];
a.emit('accepted');
r.activa = [t.estadoLlamada, pantalla(t)];
a.emit('ended');
r.alColgar = micro.pistas[0].parada;
console.log(JSON.stringify(r));
JS);

        $this->assertSame(['texto' => 'Llamada entrante…', 'aviso' => '', 'sonando' => true, 'contestando' => false], $r['sonando']);
        $this->assertSame([['texto' => 'Contestando…', 'aviso' => '', 'sonando' => false, 'contestando' => true], 1, null, true], $r['alClic'], 'desde el clic dice «Contestando…», calla el timbre y pide el micrófono una sola vez; a la central aún no se le contesta');
        $this->assertSame('', $r['casi']);
        $this->assertSame('El micrófono está tardando en abrir…', $r['tarda']['aviso'], 'si el micrófono tarda, la pantalla dice por qué');
        $this->assertStringContainsString('pidiendo permiso para el micrófono', $r['sinPermiso']);
        $this->assertSame([['texto' => 'Contestando…', 'aviso' => '', 'sonando' => false, 'contestando' => true], true, true], $r['conMicro'], 'con el micrófono en la mano se le contesta a la central con ese mismo micrófono');
        $this->assertSame(['activa', ['texto' => '00:00', 'aviso' => '', 'sonando' => false, 'contestando' => false]], $r['activa']);
        $this->assertTrue($r['alColgar'], 'al terminar se suelta el micrófono');
    }

    public function test_si_cancelan_mientras_abre_el_microfono_no_se_contesta_nada(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = telefono();
const a = sesion('1001'), b = sesion('1002');
t.alLlegarSesion({ session: a, originator: 'remote' }, ua);
t.contestar();
a.emit('failed', { cause: 'Canceled' });              // se acabó la vuelta mientras el navegador pedía permiso
const r = { cancelada: [vista(t), pantalla(t).contestando] };
t.alLlegarSesion({ session: b, originator: 'remote' }, ua);   // vuelve a timbrar
const micro = microfono();
micros[0].ok(micro); await pasa();                    // el micrófono de la primera llega tarde
r.tarde = [a.contestada, b.contestada, micro.pistas[0].parada, vista(t), pantalla(t)];
t.contestar();                                        // la segunda sí se puede contestar
r.segunda = [micros.length, pantalla(t).contestando];
console.log(JSON.stringify(r));
JS);

        $this->assertSame([['fase' => 'entrante', 'fin' => true, 'mensaje' => 'Llamada cancelada', 'de' => null], false], $r['cancelada']);
        $this->assertSame([null, null, true, ['fase' => 'entrante', 'fin' => false, 'mensaje' => '', 'de' => '1002'], ['texto' => 'Llamada entrante…', 'aviso' => '', 'sonando' => true, 'contestando' => false]], $r['tarde'], 'el micrófono que llega tarde se suelta y no contesta ni la llamada vieja ni la nueva');
        $this->assertSame([2, true], $r['segunda']);
    }

    public function test_sin_microfono_la_llamada_se_rechaza_y_se_dice_por_que(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const r = {};
for (const [nombre, clave] of [['NotAllowedError', 'bloqueado'], ['NotFoundError', 'ninguno'], ['NotReadableError', 'ocupado'], ['Otro', 'otro']]) {
    const t = telefono(); const a = sesion('1001');
    t.alLlegarSesion({ session: a, originator: 'remote' }, ua);
    t.contestar();
    micros.at(-1).mal(Object.assign(new Error('x'), { name: nombre })); await pasa();
    r[clave] = [t.mensajeFinal, a.terminada, a.contestada, t.finalizando];
    a.emit('failed', { cause: 'Rejected' });          // el aviso de JsSIP por ese rechazo no cambia el mensaje
    r[clave].push(t.mensajeFinal);
}
console.log(JSON.stringify(r));
JS);

        $bloqueado = 'El micrófono está bloqueado en el navegador — permítelo para este sitio';
        $this->assertSame([$bloqueado, true, null, true, $bloqueado], $r['bloqueado'], 'la central sabe que aquí no se pudo (sigue con los demás) y la pantalla dice por qué');
        $this->assertSame('No se encontró ningún micrófono en este equipo', $r['ninguno'][0]);
        $this->assertSame('El micrófono está ocupado o no responde', $r['ocupado'][0]);
        $this->assertSame('No se pudo acceder al micrófono — revisa el permiso en el navegador', $r['otro'][0]);
    }

    public function test_al_marcar_dice_timbrando_solo_cuando_alla_suena(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = telefono();
const salidas = [];
ua.call = (destino, opciones) => { const s = sesion('2001'); salidas.push({ destino, opciones, s }); t.alLlegarSesion({ session: s, originator: 'local' }, ua); return s; };
t.destino = '2001';
t.llamar();
t.llamar();                                           // doble clic
const r = { alClic: [vista(t), pantalla(t), t.remotoId, salidas.length, micros.length, t.tonos] };
const micro = microfono();
micros[0].ok(micro); await pasa();
const s = salidas[0].s;
r.conMicro = [salidas.length, salidas[0].destino, salidas[0].opciones.mediaStream === micro, pantalla(t), t.tonos, t.sesion === s];
s.emit('sending');
r.enviada = [pantalla(t), t.tonos];
s.emit('progress', { originator: 'remote', response: { status_code: 180, body: '' } });
s.emit('progress', { originator: 'remote', response: { status_code: 180, body: '' } });   // lo avisa dos veces
r.timbrando = [pantalla(t), t.tonos];
s.emit('accepted');
r.activa = [t.estadoLlamada, pantalla(t)];

// El aviso de «intentando» de aquí mismo (originator local) no es que allá suene.
const t2 = telefono(); const salidas2 = [];
const ua2 = markRaw({ call: (destino, opciones) => { const x = sesion('5500000000'); salidas2.push(x); t2.alLlegarSesion({ session: x, originator: 'local' }, ua2); return x; } });
t2.ua = ua2; t2.destino = '5500000000'; t2.llamar(); micros.at(-1).ok(microfono()); await pasa();
salidas2[0].emit('sending');
salidas2[0].emit('progress', { originator: 'local', response: null });
r.propio = [pantalla(t2), t2.tonos];
console.log(JSON.stringify(r));
JS);

        $this->assertSame([['fase' => 'saliente', 'fin' => false, 'mensaje' => '', 'de' => null], ['texto' => 'Conectando…', 'aviso' => '', 'sonando' => false, 'contestando' => false], '2001', 0, 1, 0], $r['alClic'], 'la ventana sale con el clic, sin tono: la llamada todavía no sale de aquí');
        $this->assertSame([1, 'sip:2001@central.test', true, ['texto' => 'Conectando…', 'aviso' => '', 'sonando' => false, 'contestando' => false], 0, true], $r['conMicro']);
        $this->assertSame([['texto' => 'Llamando…', 'aviso' => '', 'sonando' => false, 'contestando' => false], 0], $r['enviada']);
        $this->assertSame([['texto' => 'Timbrando…', 'aviso' => '', 'sonando' => true, 'contestando' => false], 1], $r['timbrando'], 'el tono suena cuando la central avisa que allá timbra');
        $this->assertSame(['activa', ['texto' => '00:00', 'aviso' => '', 'sonando' => false, 'contestando' => false]], $r['activa']);
        $this->assertSame([['texto' => 'Llamando…', 'aviso' => '', 'sonando' => false, 'contestando' => false], 0], $r['propio']);
    }

    public function test_colgar_antes_de_que_la_llamada_salga_y_entrante_mientras_se_marca(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = telefono(); const salidas = [];
ua.call = (destino, opciones) => { const s = sesion(destino); salidas.push(s); t.alLlegarSesion({ session: s, originator: 'local' }, ua); return s; };
t.destino = '2001';
t.llamar();
const entra = sesion('1005');
t.alLlegarSesion({ session: entra, originator: 'remote' }, ua);     // le llaman mientras marca
const r = { mientrasMarca: [entra.terminada, vista(t)] };
avanzar(1600);
r.aviso = t.avisoLlamada;
t.colgar();                                            // se arrepiente antes de que abra el micrófono
r.colgado = [vista(t), pantalla(t)];
const micro = microfono();
micros[0].ok(micro); await pasa();
r.tarde = [salidas.length, micro.pistas[0].parada, vista(t)];

// Sin micrófono al marcar.
t.destino = '2001'; t.llamar();
micros[1].mal(Object.assign(new Error('x'), { name: 'NotAllowedError' })); await pasa();
r.sinMicro = [salidas.length, t.mensajeFinal, t.finalizando];
avanzar(2100);
r.limpio = vista(t);
console.log(JSON.stringify(r));
JS);

        $this->assertSame([true, ['fase' => 'saliente', 'fin' => false, 'mensaje' => '', 'de' => null]], $r['mientrasMarca'], 'mientras marca, la que entra se rechaza');
        $this->assertSame('El micrófono está tardando en abrir…', $r['aviso']);
        $this->assertSame([['fase' => null, 'fin' => false, 'mensaje' => '', 'de' => null], ['texto' => '', 'aviso' => '', 'sonando' => false, 'contestando' => false]], $r['colgado']);
        $this->assertSame([0, true, ['fase' => null, 'fin' => false, 'mensaje' => '', 'de' => null]], $r['tarde'], 'no sale ninguna llamada después de colgar y el micrófono se suelta');
        $this->assertSame([0, 'El micrófono está bloqueado en el navegador — permítelo para este sitio', true], $r['sinMicro']);
        $this->assertSame(['fase' => null, 'fin' => false, 'mensaje' => '', 'de' => null], $r['limpio']);
    }

    public function test_si_el_servidor_de_audio_no_contesta_la_siguiente_llamada_no_lo_espera_entero(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = telefono();
const llamada = (rutas) => {
    const s = sesion('1001'); const listo = { en: null };
    t.alLlegarSesion({ session: s, originator: 'remote' }, ua);
    const t0 = ahora;
    for (const [ms, tipo] of rutas) { avanzar(ms); s.emit('icecandidate', { candidate: { candidate: `candidate:1 1 udp 1 10.0.0.1 5 typ ${tipo}` }, ready: () => { listo.en ??= ahora - t0; } }); }
    avanzar(4000);
    s.emit('failed', { cause: 'Canceled' }); avanzar(2100);
    return listo.en;
};
const r = {};
r.primera = [llamada([[0, 'host']]), t._turnMudo];             // el TURN no da nada: 3 s
r.segunda = [llamada([[0, 'host']]), t._turnMudo];             // ya se sabe: 0.7 s
r.vuelve = [llamada([[0, 'host'], [100, 'relay']]), t._turnMudo];   // volvió a contestar
r.despues = [llamada([[0, 'host']]), t._turnMudo];             // se le vuelve a esperar entero
console.log(JSON.stringify(r));
JS);

        $this->assertSame([3000, true], $r['primera']);
        $this->assertSame([700, true], $r['segunda']);
        $this->assertSame([100, false], $r['vuelve']);
        $this->assertSame([3000, true], $r['despues']);
    }

    /**
     * Revisión del 24-dic: «el servidor de audio no contesta» se quedaba pegado. Una llamada que se colgó antes de
     * que venciera la espera no dice nada del servidor; y si la ruta útil llega tarde (el servidor contesta, pero
     * lento), la siguiente llamada lo vuelve a esperar entero en vez de salir siempre a los 0.7 s sin esa ruta.
     */
    public function test_el_servidor_de_audio_lento_no_se_da_por_muerto(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = telefono();
const cand = (tipo) => ({ candidate: `candidate:1 1 udp 1 10.0.0.1 5 typ ${tipo}` });
const conexion = () => ({ oyentes: new Set(), addEventListener(ev, fn) { if (ev === 'icecandidate') this.oyentes.add(fn); }, removeEventListener(ev, fn) { this.oyentes.delete(fn); },
    llega(tipo) { [...this.oyentes].forEach((fn) => fn({ candidate: tipo ? cand(tipo) : null })); } });
const r = {};

// 1) Colgaron al segundo: la espera vence con la llamada ya terminada.
let s = sesion('1001'); s.connection = conexion();
t.alLlegarSesion({ session: s, originator: 'remote' }, ua);
s.emit('icecandidate', { candidate: cand('host'), ready() {} });
avanzar(1000); s.acabada = true; s.emit('failed', { cause: 'Canceled' });
avanzar(3000);
r.colgadaAntes = t._turnMudo;

// 2) La espera vence sin ruta útil y la ruta llega medio segundo después.
s = sesion('1002'); const pc = s.connection = conexion(); let listo = null; const t0 = ahora;
t.alLlegarSesion({ session: s, originator: 'remote' }, ua);
s.emit('icecandidate', { candidate: cand('host'), ready() { listo ??= ahora - t0; } });
avanzar(3000);
r.vencio = [listo, t._turnMudo, pc.oyentes.size];
pc.llega('host'); pc.llega(null);
r.sigueMudo = [t._turnMudo, pc.oyentes.size];
pc.llega('relay');
r.llegoTarde = [t._turnMudo, pc.oyentes.size];
s.acabada = true; s.emit('failed', { cause: 'Canceled' }); avanzar(2100);

// 3) La siguiente lo vuelve a esperar entero.
s = sesion('1003'); s.connection = conexion(); listo = null; const t1 = ahora;
t.alLlegarSesion({ session: s, originator: 'remote' }, ua);
s.emit('icecandidate', { candidate: cand('host'), ready() { listo ??= ahora - t1; } });
avanzar(800); r.aLos800 = listo;
avanzar(2200); r.aLos3000 = listo;
console.log(JSON.stringify(r));
JS);

        $this->assertFalse($r['colgadaAntes'], 'una llamada colgada antes no marca al servidor como mudo');
        $this->assertSame([3000, true, 1], $r['vencio'], 'se manda con lo que hay y se sigue escuchando');
        $this->assertSame([true, 1], $r['sigueMudo'], 'una ruta local o el fin de la búsqueda no cambian nada');
        $this->assertSame([false, 0], $r['llegoTarde'], 'la ruta útil que llega tarde: el servidor sí contesta');
        $this->assertNull($r['aLos800'], 'la siguiente ya no sale a los 0.7 s');
        $this->assertSame(3000, $r['aLos3000']);
    }

    /** Revisión del 24-dic: las demás pestañas se quedaban con el número de la llamada anterior. */
    public function test_la_entrante_pegada_a_otra_tambien_se_avisa_a_las_demas_pestanas(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = telefono(); const avisos = [];
t._turno = markRaw({ avisarLlamada(fase, remoto) { avisos.push([fase, remoto]); } });
const a = sesion('1001'); t.alLlegarSesion({ session: a, originator: 'remote' }, ua);
a.emit('failed', { cause: 'Canceled' });
avanzar(300);
const b = sesion('1002'); t.alLlegarSesion({ session: b, originator: 'remote' }, ua);
console.log(JSON.stringify({ avisos, de: t.remotoId, fase: t.estadoLlamada }));
JS);

        $this->assertSame(['entrante', '1002'], end($r['avisos']), 'sin depender de que la fase «cambie»');
        $this->assertSame('1002', $r['de']);
        $this->assertSame('entrante', $r['fase']);
    }

    /** Las causas llegan con el texto de JsSIP, no con el nombre de su constante (antes salía el mensaje genérico). */
    public function test_los_fallos_de_microfono_y_de_audio_dicen_que_fue(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = telefono();
console.log(JSON.stringify([t.mensajeDeFallo({ cause: 'User Denied Media Access' }), t.mensajeDeFallo({ cause: 'RTP Timeout' }), t.mensajeDeFallo({ cause: 'Otra cosa' })]));
JS);
        $constantes = file_get_contents(self::raiz() . '/node_modules/jssip/lib/Constants.js');
        if ($constantes !== false) {
            $this->assertStringContainsString("USER_DENIED_MEDIA_ACCESS: 'User Denied Media Access'", $constantes);
            $this->assertStringContainsString("RTP_TIMEOUT: 'RTP Timeout'", $constantes);
        }

        $this->assertStringContainsString('micrófono', $r[0]);
        $this->assertStringContainsString('audio', $r[1]);
        $this->assertSame('No se pudo completar la llamada', $r[2]);
    }

    public function test_el_panel_avisa_si_falta_el_permiso_del_microfono(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = telefono(); t.permisoMicro = 'desconocido';
const r = {};
permiso = { state: 'prompt' };
await t.revisarMicrofono();
r.falta = [t.permisoMicro, t.etiquetaEstado, t.faltaMicro];
// Le llaman sin el permiso dado: se le dice mientras suena, y al contestar que lo acepte.
const a = sesion('1001');
t.alLlegarSesion({ session: a, originator: 'remote' }, ua);
r.alSonar = t.avisoLlamada;
t.contestar(); avanzar(1600);
r.alContestar = t.avisoLlamada;
a.emit('failed', { cause: 'Canceled' }); avanzar(2100);
r.libre = t.avisoLlamada;
t.estado = 'registrando'; r.sinLinea = t.faltaMicro; t.estado = 'registrado';
permiso.state = 'granted'; permiso.onchange();        // la persona lo permite desde el navegador
r.cambio = [t.permisoMicro, t.etiquetaEstado, t.faltaMicro];
const b = sesion('1001');
t.alLlegarSesion({ session: b, originator: 'remote' }, ua);
r.conPermiso = t.avisoLlamada;
b.emit('failed', { cause: 'Canceled' }); avanzar(2100);
permiso = { state: 'prompt' };
const p = t.permitirMicrofono(); await pasa();
const micro = microfono(); permiso = { state: 'granted' };
micros.at(-1).ok(micro); await p;
r.boton = [t.permisoMicro, micro.pistas[0].parada];
permiso = { state: 'denied' }; await t.revisarMicrofono();
r.bloqueado = [t.permisoMicro, t.etiquetaEstado, t.faltaMicro];
const c = sesion('1001');
t.alLlegarSesion({ session: c, originator: 'remote' }, ua);
r.bloqueadoAlSonar = t.avisoLlamada;
c.emit('failed', { cause: 'Canceled' }); avanzar(2100);
navigator.permissions.query = async () => { throw new TypeError('no se puede saber'); };
await t.revisarMicrofono();
r.noSeSabe = [t.permisoMicro, t.etiquetaEstado];
console.log(JSON.stringify(r));
JS);

        $this->assertSame(['prompt', 'En línea — falta permitir el micrófono', true], $r['falta']);
        $this->assertSame('Al contestar, el navegador va a pedir permiso para el micrófono: acéptalo.', $r['alSonar'], 'se avisa mientras suena');
        $this->assertStringContainsString('pidiendo permiso para el micrófono', $r['alContestar']);
        $this->assertSame('', $r['libre']);
        $this->assertFalse($r['sinLinea'], 'sin línea, el aviso que importa es el de la conexión');
        $this->assertSame(['granted', 'En línea — listo para llamar', false], $r['cambio']);
        $this->assertSame('', $r['conPermiso']);
        $this->assertSame(['granted', true], $r['boton'], '«Permitir micrófono» lo pide ahora y lo suelta enseguida');
        $this->assertSame(['denied', 'En línea — micrófono bloqueado', true], $r['bloqueado']);
        $this->assertSame('El micrófono está bloqueado en este navegador: aquí no se va a poder contestar.', $r['bloqueadoAlSonar']);
        $this->assertSame(['desconocido', 'En línea — listo para llamar'], $r['noSeSabe']);

        $vue = file_get_contents(self::raiz() . '/' . self::TELEFONO);
        $this->assertStringContainsString('<div v-if="permisoMicro === \'prompt\' || permisoMicro === \'denied\'" class="mv-micro">', $vue);
        $this->assertStringContainsString('@click="permitirMicrofono"', $vue);
        $this->assertStringContainsString('<span v-else-if="faltaMicro" class="mv-badge mv-badge--micro">', $vue);
        $this->assertStringContainsString('<div v-if="avisoLlamada" class="mv-aviso-llamada">{{ avisoLlamada }}</div>', $vue);
        $this->assertStringContainsString('this.revisarMicrofono();', self::bloque($vue, 'async mounted() {'));
    }

    public function test_el_telefono_lo_usa(): void
    {
        $vue = file_get_contents(self::raiz() . '/' . self::TELEFONO);
        $this->assertStringContainsString("this.ua.on('newRTCSession', (data) => this.alLlegarSesion(data, ua));", self::bloque($vue, 'iniciarUA(cred) {'));
        $this->assertStringContainsString('clearTimeout(this._finTimer);', self::bloque($vue, 'beforeUnmount() {'));
        // La entrante también se avisa fuera de la página (ver TelefonoWebTimbreJsTest); la saliente no.
        $this->assertMatchesRegularExpression('/if \(! propia\) \{\s*this\.iniciarTimbreEntrante\(\);\s*this\.avisarFueraDeLaPagina\(\);/', self::bloque($vue, 'alLlegarSesion(data, ua) {'));
    }
}
