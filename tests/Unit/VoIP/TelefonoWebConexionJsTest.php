<?php

namespace Tests\Unit\VoIP;

use PHPUnit\Framework\TestCase;

/**
 * 24-dic: el teléfono web se quedaba fuera sin que nadie lo notara. JsSIP solo vuelve a hablar con la central
 * cuando le toca renovar el registro (5 a 9 min) y, si esa renovación falla, no reintenta; la opción
 * «keepalive_interval» que se le pasaba no existe en esa librería. Con la red caída en silencio el teléfono
 * seguía diciendo «En línea» y no le sonaba nada.
 *
 * Corre en Node los métodos reales de MegaVozTelefono.vue con un JsSIP de mentira y el reloj a mano.
 */
class TelefonoWebConexionJsTest extends TestCase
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
        $archivo = tempnam(sys_get_temp_dir(), 'telcon') . '.mjs';
        file_put_contents($archivo, $js);
        $salida = (string) shell_exec('timeout 30 ' . escapeshellarg($node) . ' --no-warnings ' . escapeshellarg($archivo) . ' 2>&1');
        @unlink($archivo);
        $r = json_decode(trim($salida), true);
        $this->assertIsArray($r, $salida);

        return $r;
    }

    /** El teléfono con sus métodos reales, un JsSIP de mentira y el reloj a mano (avanzar(ms)). */
    private function preparar(): string
    {
        $vue = file_get_contents(self::raiz() . '/' . self::TELEFONO);
        $metodos = [];
        foreach ([
            'iniciarUA(cred)', 'soltarUA()', 'vigilarConexion()', 'dejarDeVigilar()', 'revisarConexion()', 'latido()',
            'alFallarRegistro(ua)', 'reintentarRegistro(ua)', 'async reconectar(motivo)',
        ] as $firma) {
            $cuerpo = self::bloque($vue, $firma . ' {');
            $this->assertNotSame('', $cuerpo, $firma);
            $metodos[] = "    {$firma} { {$cuerpo} },";
        }
        $metodos = implode("\n", $metodos);
        // Las constantes del componente, tal cual están escritas.
        preg_match_all('/^const (?:LATIDO_MS|LATIDO_ESPERA_MS|RENOVAR_REGISTRO_MS|ESPERAS_REINTENTO|ESPERAS_LATIDO) = [^;]+;/m', $vue, $m);
        $this->assertCount(5, $m[0]);
        $constantes = implode("\n", $m[0]);

        return <<<JS
{$constantes}
// Como Vue: un objeto simple guardado en el teléfono se lee envuelto (no es «el mismo» al compararlo),
// salvo que se haya marcado con markRaw. Así las pruebas ven lo que pasa en el navegador.
const markRaw = (x) => { Object.defineProperty(x, '__crudo', { value: true }); return x; };
const comoVue = (obj) => new Proxy(obj, { get(t, k, r) {
    const v = Reflect.get(t, k, r);
    return v && typeof v === 'object' && Object.getPrototypeOf(v) === Object.prototype && ! v.__crudo ? new Proxy(v, {}) : v;
} });
console.warn = () => {};
const pasa = async () => { for (let i = 0; i < 5; i++) await new Promise((ok) => setImmediate(ok)); };
// Reloj a mano: nada espera de verdad.
let ahora = 1000000, sig = 1; const pendientes = new Map();
Date.now = () => ahora;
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
// La página.
const oyentes = { document: {}, window: {} };
const oir = (quien) => ({
    addEventListener(ev, fn) { (oyentes[quien][ev] ||= new Set()).add(fn); },
    removeEventListener(ev, fn) { oyentes[quien][ev]?.delete(fn); },
});
globalThis.document = { visibilityState: 'visible', ...oir('document') };
globalThis.window = oir('window');
const avisar = (quien, ev) => [...(oyentes[quien][ev] || [])].forEach((fn) => fn());
// La central: qué contesta cuando se le piden las credenciales.
const base = () => ({ tiene_telefono: true, numero: '2001', realm: 'central.test', wss_url: 'wss://central.test/ws', secret: 'clave-1', nombre: 'Prueba' });
let credenciales = () => ({ ok: true, body: base() });
const pedidas = [];
globalThis.fetch = async (url) => { pedidas.push(url); const r = credenciales(); if (r.falla) throw new Error('sin red'); return { ok: r.ok, json: async () => r.body }; };
// JsSIP de mentira: cada teléfono armado queda en `armados`.
const armados = [];
const JsSIP = {
    WebSocketInterface: class { constructor(url) { this.url = url; } },
    UA: class {
        constructor(config) { this.config = config; this.oyentes = {}; this.conectado = true; this.registros = 0; this.preguntas = []; this.detenido = false; armados.push(this); }
        on(ev, fn) { (this.oyentes[ev] ||= []).push(fn); }
        emit(ev, dato) { (this.oyentes[ev] || []).forEach((fn) => fn(dato)); }
        start() { this.iniciado = true; }
        stop() { this.detenido = true; }
        register() { this.registros++; }
        isConnected() { return this.conectado; }
        sendOptions(destino, cuerpo, opciones) { this.preguntas.push({ destino, ...opciones.eventHandlers }); }
    },
};
const registros = [];
const avisarRegistro = (numero, en) => registros.push(en);
const telefono = () => comoVue({
    ua: null, sesion: null, estadoLlamada: null, estado: 'otra_pestana', enOtraPestana: false, numero: '2001', pcConfig: null,
    _cred: null, _latidoId: null, _alVolver: null, _latidoTimer: null, _latidoTurno: 0, _ultimoRegistro: 0, _fallosRegistro: 0,
    _latidoRearmados: 0, _ultimoRearmado: 0,
    _reintentoTimer: null, _reconectando: false, limpiezas: 0,
    limpiarSesion() { this.limpiezas++; }, alLlegarSesion() {},
{$metodos}
});
// Un teléfono ya en línea.
const enLinea = () => { const t = telefono(); t._cred = base(); t.iniciarUA(t._cred); armados.at(-1).emit('registered'); return t; };
JS;
    }

    public function test_cada_30_s_le_pregunta_a_la_central_y_renueva_el_registro_con_tiempo(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = enLinea(); const ua = armados[0];
const r = { alArrancar: [t.estado, ua.iniciado, ua.preguntas.length, 'keepalive_interval' in ua.config] };
avanzar(29000);
r.antes = ua.preguntas.length;
avanzar(1000);
r.pregunta = [ua.preguntas.length, ua.preguntas[0].destino];
avanzar(5000); t.latido();                            // la anterior sigue sin respuesta: no se apilan
r.sinApilar = ua.preguntas.length;
ua.preguntas[0].succeeded();
r.contesto = [t.estado, ua.registros, armados.length];
for (let i = 0; i < 6; i++) { avanzar(30000); ua.preguntas.at(-1).succeeded(); }   // hasta los 3.5 min
r.aLos4min = ua.registros;
avanzar(30000); ua.preguntas.at(-1).succeeded();     // ya pasaron 4 min: renueva
r.renovo = ua.registros;
avanzar(30000); ua.preguntas.at(-1).succeeded();
r.unaVez = ua.registros;
// Un «no» de la central también es respuesta: la conexión sirve.
avanzar(30000); ua.preguntas.at(-1).failed({ response: { status_code: 404 }, cause: 'Not Found' });
r.conUnNo = [t.estado, armados.length];
console.log(JSON.stringify(r));
JS);

        $this->assertSame(['registrado', true, 0, false], $r['alArrancar'], 'la opción keepalive_interval no existe en JsSIP: ya no se le pasa');
        $this->assertSame(0, $r['antes']);
        $this->assertSame([1, 'sip:2001@central.test'], $r['pregunta']);
        $this->assertSame(1, $r['sinApilar']);
        $this->assertSame(['registrado', 0, 1], $r['contesto']);
        $this->assertSame(0, $r['aLos4min']);
        $this->assertSame(1, $r['renovo'], 'pasados 4 min renueva el registro sin esperar al reloj de JsSIP');
        $this->assertSame(1, $r['unaVez']);
        $this->assertSame(['registrado', 1], $r['conUnNo']);
    }

    public function test_si_la_central_no_contesta_el_telefono_se_arma_de_nuevo_con_credenciales_frescas(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = enLinea(); const ua = armados[0];
credenciales = () => ({ ok: true, body: { tiene_telefono: true, numero: '2001', realm: 'central.test', wss_url: 'wss://central.test/ws', secret: 'clave-2', nombre: 'Prueba' } });
avanzar(30000);
avanzar(9000);
const r = { esperando: [armados.length, pedidas.length] };
avanzar(1000); await pasa();                          // 10 s sin respuesta y la conexión «sigue abierta»
r.rearmado = [armados.length, ua.detenido, [...pedidas], armados[1].config.password, armados[1].iniciado, t.estado, t.ua === armados[1]];
ua.preguntas[0].succeeded();                          // la respuesta vieja llega tarde: ya no cuenta
ua.emit('registered');                                // …ni los avisos del teléfono viejo
r.viejoNoCuenta = t.estado;
armados[1].emit('registered');
r.enLinea = t.estado;
avanzar(30000);
r.sigueVigilando = armados[1].preguntas.length;

// Sin red para pedir las credenciales: se arma con las que hay. (Recién armado no se vuelve a armar a los 40 s:
// hay que esperar un minuto; ver la prueba de la central lenta.)
credenciales = () => ({ falla: true });
avanzar(10000); await pasa();
r.frenado = armados.length;
avanzar(30000); await pasa();
r.sinRed = [armados.length, armados[2].config.password];
console.log(JSON.stringify(r));
JS);

        $this->assertSame([1, 0], $r['esperando']);
        $this->assertSame([2, true, ['/voip/mi-telefono/credenciales'], 'clave-2', true, 'registrando', true], $r['rearmado']);
        $this->assertSame('registrando', $r['viejoNoCuenta']);
        $this->assertSame('registrado', $r['enLinea']);
        $this->assertSame(1, $r['sigueVigilando']);
        $this->assertSame(2, $r['frenado']);
        $this->assertSame([3, 'clave-2'], $r['sinRed']);
    }

    /**
     * Revisión del 24-dic: una central que contesta pero tarda más de 10 s (saturada, bajo ataque, recargando) no
     * está muerta. Sin freno, cada teléfono web abierto se armaba de nuevo cada 40 s —conexión, registro y baja del
     * anterior—, justo cuando la central menos lo aguanta. Ahora: la primera vez de inmediato y después cada vez
     * más espaciado (1, 2 y 5 minutos). En cuanto un latido tiene respuesta, vuelve a empezar.
     */
    public function test_con_la_central_lenta_no_se_arma_el_telefono_una_y_otra_vez(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = enLinea(); const cuando = []; let vistos = 1; const t0 = ahora;
const correr = async (segundos) => {
    for (let s = 0; s < segundos; s++) {
        avanzar(1000); await pasa();
        if (armados.length > vistos) { vistos = armados.length; cuando.push(Math.round((ahora - t0) / 1000)); armados.at(-1).emit('registered'); }
    }
};
await correr(600);                                    // 10 minutos sin una sola respuesta a tiempo
const r = { cuando: [...cuando], enLinea: t.estado };

// La central se recupera: un latido con respuesta y, si vuelve a fallar, se arma de inmediato otra vez.
await correr(35); armados.at(-1).preguntas.at(-1).succeeded();   // el latido de los 630 s sí tiene respuesta
r.reinicia = t._latidoRearmados;
const antes = armados.length;
await correr(45);
r.otraVez = armados.length - antes;
console.log(JSON.stringify(r));
JS);

        $this->assertSame([40, 100, 220, 520], $r['cuando'], 'a los 40 s, y luego 1, 2 y 5 minutos después; sin freno serían 15 en 10 minutos');
        $this->assertSame('registrado', $r['enLinea']);
        $this->assertSame(0, $r['reinicia']);
        $this->assertSame(1, $r['otraVez']);
    }

    /** Revisión del 24-dic: un reintento que ya no hacía falta se quedaba «puesto» y provocaba armar el teléfono de más. */
    public function test_un_reintento_que_ya_no_hace_falta_no_arma_el_telefono_de_mas(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = enLinea(); const ua = armados[0];
ua.emit('registrationFailed'); avanzar(2000);         // primer reintento
ua.emit('registrationFailed');                        // segundo fallo: reintento en 5 s…
ua.emit('registered');                                // …pero JsSIP se registró solo antes
const r = { pendiente: t._reintentoTimer, fallos: t._fallosRegistro };
// Más tarde se cae la conexión, JsSIP la está recuperando y la persona vuelve a la pestaña.
t.estado = 'registrando';
avisar('document', 'visibilitychange'); avisar('window', 'online'); await pasa();
r.despues = [armados.length, ua.detenido, pedidas.length];
// Y sin ningún fallo, reintentar nunca arma un teléfono nuevo.
t.reintentarRegistro(ua); await pasa();
r.sinFallos = [armados.length, t.estado];
console.log(JSON.stringify(r));
JS);

        $this->assertNull($r['pendiente']);
        $this->assertSame(0, $r['fallos']);
        $this->assertSame([1, false, 0], $r['despues'], 'ni teléfono nuevo ni credenciales pedidas');
        $this->assertSame([1, 'registrando'], $r['sinFallos']);
    }

    /** Revisión del 24-dic: si al ir a armarlo de nuevo ya había una llamada, el reintento del registro se perdía. */
    public function test_si_entra_una_llamada_mientras_se_rearma_el_reintento_sigue_en_pie(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = enLinea(); const ua = armados[0];
ua.emit('registrationFailed'); avanzar(2000);         // 1.º → reintenta
ua.emit('registrationFailed'); avanzar(5000);         // 2.º → reintenta
ua.emit('registrationFailed'); avanzar(10000);        // 3.º → va a armarlo de nuevo (pide credenciales)…
t.estadoLlamada = 'saliente';                         // …y en ese instante la persona marca
await pasa();
const r = { noSeArmo: armados.length, pendiente: !! t._reintentoTimer, registros: ua.registros };
t.estadoLlamada = null;                               // cuelga
avanzar(20000); await pasa();
r.reintento = ua.registros - r.registros;
console.log(JSON.stringify(r));
JS);

        $this->assertSame(1, $r['noSeArmo']);
        $this->assertTrue($r['pendiente'], 'antes se quedaba sin registro hasta recargar la página');
        $this->assertSame(1, $r['reintento']);
    }

    public function test_no_se_toca_a_media_llamada_ni_cuando_jssip_ya_se_esta_reconectando(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = enLinea(); const ua = armados[0];
const r = {};
t.estadoLlamada = 'activa';
avanzar(60000);
r.enLlamada = ua.preguntas.length;
t.estadoLlamada = null;
avanzar(30000);                                       // pregunta…
t.estadoLlamada = 'entrante';                         // …y entra una llamada antes de que venza
avanzar(10000); await pasa();
r.entroLlamada = armados.length;
t.estadoLlamada = null;

avanzar(20000);
ua.conectado = false;                                 // JsSIP ya notó la caída: él la recupera
ua.preguntas.at(-1).failed({ response: null, cause: 'Connection Error' }); await pasa();
r.jssipSeEncarga = [armados.length, pedidas.length];
ua.emit('disconnected');
r.caido = t.estado;
avanzar(60000);
r.sinPreguntarCaido = ua.preguntas.length;
console.log(JSON.stringify(r));
JS);

        $this->assertSame(0, $r['enLlamada'], 'a media llamada no se pregunta');
        $this->assertSame(1, $r['entroLlamada'], 'si entra una llamada mientras se espera la respuesta, no se rearma');
        $this->assertSame([1, 0], $r['jssipSeEncarga']);
        $this->assertSame('error', $r['caido']);
        $this->assertSame(2, $r['sinPreguntarCaido']);
    }

    public function test_un_registro_fallido_se_reintenta_solo_cada_vez_mas_espaciado(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = enLinea(); let ua = armados[0];
const r = {};
ua.emit('registrationFailed', { cause: 'Request Timeout' }); ua.emit('unregistered');
r.fallo = [t.estado, ua.registros];
avanzar(1900); r.casi = ua.registros;
avanzar(100);  r.primero = [ua.registros, t.estado];           // a los 2 s
ua.emit('registrationFailed', {});
avanzar(4900); r.casi2 = ua.registros;
avanzar(100);  r.segundo = ua.registros;                        // a los 5 s
ua.emit('registrationFailed', {});
avanzar(10000); await pasa();                                   // tercero seguido: teléfono nuevo
r.tercero = [armados.length, ua.detenido, pedidas.length];
ua = armados[1];
ua.emit('registrationFailed', {});
avanzar(19900); r.casi4 = ua.registros;
avanzar(100);   r.cuarto = ua.registros;                        // a los 20 s
ua.emit('registered');
r.volvio = [t.estado, t._fallosRegistro];
ua.emit('registrationFailed', {});                              // vuelve a fallar: empieza de nuevo en 2 s
avanzar(2000); r.deNuevo = ua.registros;

// Sin conexión al momento de reintentar: JsSIP la recupera solo.
ua.emit('registrationFailed', {}); ua.conectado = false;
avanzar(5000); r.sinConexion = ua.registros;
// Regresa la red con un reintento pendiente: no espera (y como ya van tres fallos, teléfono nuevo).
ua.conectado = true; ua.emit('registrationFailed', {});
avisar('window', 'online'); await pasa();
r.alVolverLaRed = [ua.registros, armados.length, ua.detenido];
console.log(JSON.stringify(r));
JS);

        $this->assertSame(['inactivo', 0], $r['fallo']);
        $this->assertSame(0, $r['casi']);
        $this->assertSame([1, 'registrando'], $r['primero']);
        $this->assertSame(1, $r['casi2']);
        $this->assertSame(2, $r['segundo']);
        $this->assertSame([2, true, 1], $r['tercero'], 'al tercer fallo seguido se arma de nuevo con credenciales recién pedidas');
        $this->assertSame(0, $r['casi4']);
        $this->assertSame(1, $r['cuarto']);
        $this->assertSame(['registrado', 0], $r['volvio']);
        $this->assertSame(2, $r['deNuevo']);
        $this->assertSame(2, $r['sinConexion']);
        $this->assertSame([2, 3, true], $r['alVolverLaRed']);
    }

    public function test_al_volver_a_la_pestana_pregunta_de_inmediato_y_al_soltar_el_telefono_deja_de_vigilar(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = enLinea(); const ua = armados[0];
const r = {};
document.visibilityState = 'hidden'; avisar('document', 'visibilitychange');
r.alOcultar = ua.preguntas.length;
avanzar(5000);
document.visibilityState = 'visible'; avisar('document', 'visibilitychange');
r.alVolver = ua.preguntas.length;
ua.preguntas[0].succeeded();

t.soltarUA();                                          // otra pestaña tomó el teléfono
r.soltado = [t.ua, ua.detenido, t.estado, oyentes.document.visibilitychange.size, oyentes.window.online.size];
avanzar(120000); avisar('window', 'online');
r.sinVigilar = ua.preguntas.length;

t.iniciarUA(t._cred); armados[1].emit('registered');   // vuelve a tomarlo: vigila otra vez
avanzar(30000);
r.otraVez = armados[1].preguntas.length;
console.log(JSON.stringify(r));
JS);

        $this->assertSame(0, $r['alOcultar']);
        $this->assertSame(1, $r['alVolver']);
        $this->assertSame([null, true, 'otra_pestana', 0, 0], $r['soltado']);
        $this->assertSame(1, $r['sinVigilar']);
        $this->assertSame(1, $r['otraVez']);
    }

    public function test_si_le_quitaron_la_extension_deja_de_insistir(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
const t = enLinea(); const ua = armados[0];
credenciales = () => ({ ok: true, body: { tiene_telefono: false } });
avanzar(40000); await pasa();
const r = { sinExtension: [armados.length, ua.detenido, t.estado] };
avanzar(300000);
r.sinInsistir = [ua.preguntas.length, pedidas.length];

// Otra extensión distinta en la respuesta (no debería pasar): no se cambia de número a media sesión.
const t2 = enLinea(); const ua2 = armados.at(-1);
credenciales = () => ({ ok: true, body: { tiene_telefono: true, numero: '2999', realm: 'central.test', wss_url: 'wss://central.test/ws', secret: 'otra', nombre: 'Otra' } });
avanzar(40000); await pasa();
r.otroNumero = [armados.at(-1).config.uri, armados.at(-1).config.password];
console.log(JSON.stringify(r));
JS);

        $this->assertSame([1, true, 'inactivo'], $r['sinExtension']);
        $this->assertSame([1, 1], $r['sinInsistir']);
        $this->assertSame(['sip:2001@central.test', 'clave-1'], $r['otroNumero']);
    }
}
