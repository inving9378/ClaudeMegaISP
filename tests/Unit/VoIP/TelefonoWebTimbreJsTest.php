<?php

namespace Tests\Unit\VoIP;

use PHPUnit\Framework\TestCase;

/**
 * 24-dic: el timbre mudo. El navegador no deja sonar a una página que nadie ha tocado desde que cargó (recién
 * abierta, recargada, restaurada al abrir el navegador): el timbre de una llamada entrante quedaba armado pero
 * mudo y, con la pestaña al fondo, nadie se enteraba. Ahora la llamada también se avisa fuera de la página.
 *
 * Corre en Node los métodos reales de MegaVozTelefono.vue con una página de mentira y el reloj a mano.
 */
class TelefonoWebTimbreJsTest extends TestCase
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
        $archivo = tempnam(sys_get_temp_dir(), 'teltim') . '.mjs';
        file_put_contents($archivo, $js);
        $salida = (string) shell_exec('timeout 30 ' . escapeshellarg($node) . ' --no-warnings ' . escapeshellarg($archivo) . ' 2>&1');
        @unlink($archivo);
        $r = json_decode(trim($salida), true);
        $this->assertIsArray($r, $salida);

        return $r;
    }

    private function preparar(): string
    {
        $vue = file_get_contents(self::raiz() . '/' . self::TELEFONO);
        $metodos = [];
        foreach ([
            'avisarFueraDeLaPagina()', 'quitarAvisoFuera()', 'despertarTimbre()', 'detenerTonoLlamando()',
            'iniciarTimbreEntrante()', 'async activarAvisos()',
        ] as $firma) {
            $cuerpo = self::bloque($vue, $firma . ' {');
            $this->assertNotSame('', $cuerpo, $firma);
            $metodos[] = "    {$firma} { {$cuerpo} },";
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
// La página: su título, si se ve, y si el navegador la deja sonar.
globalThis.document = { title: 'Clientes | MegaISP', hidden: false };
let dejaSonar = true; const contextos = [];
class Contexto {
    constructor() { this.state = dejaSonar ? 'running' : 'suspended'; this.currentTime = 0; this.destination = {}; this.reanudado = 0; contextos.push(this); }
    resume() { this.reanudado++; if (dejaSonar) this.state = 'running'; return Promise.resolve(); }
    close() { this.state = 'closed'; return Promise.resolve(); }
    createGain() { return { gain: { value: 0, setValueAtTime() {} }, connect() {} }; }
    createOscillator() { return { frequency: {}, connect() {}, start() {} }; }
}
let enfocada = 0;
globalThis.window = { AudioContext: Contexto, focus() { enfocada++; } };
const avisos = [];
const conAvisos = (permiso) => {
    globalThis.Notification = class { static permission = permiso; static requestPermission = async () => (Notification.permission = 'granted');
        constructor(titulo, opciones) { Object.assign(this, { titulo, opciones, cerrada: false }); avisos.push(this); }
        close() { this.cerrada = true; } };
};
const telefono = () => comoVue({
    nombreRemoto: 'Ext. 1001', permisoAvisos: 'default',
    _audioCtx: null, _ringGain: null, _ringInterval: null,
    _tituloTimer: null, _tituloLlamada: '', _tituloAntes: '', _avisoFueraTimer: null, _notificacion: null,
    sonar() { this.iniciarTimbreEntrante(); this.avisarFueraDeLaPagina(); },
{$metodos}
});
JS;
    }

    public function test_el_titulo_de_la_pestana_parpadea_mientras_suena_y_vuelve_al_suyo(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
conAvisos('granted');
const t = telefono(); const r = {};
t.sonar();
r.alSonar = document.title;
avanzar(1000); r.unSegundo = document.title;
avanzar(1000); r.dosSegundos = document.title;
document.title = 'Tickets | MegaISP';                 // la persona navegó mientras sonaba
avanzar(1000); r.trasNavegar = document.title;
t.detenerTonoLlamando();                               // contesta, cuelgan o se cancela
r.alTerminar = document.title;
avanzar(5000);
r.despues = [document.title, avisos.length, contextos[0].state];
console.log(JSON.stringify(r));
JS);

        $this->assertSame('📞 Llamada de Ext. 1001', $r['alSonar']);
        $this->assertSame('Clientes | MegaISP', $r['unSegundo']);
        $this->assertSame('📞 Llamada de Ext. 1001', $r['dosSegundos']);
        $this->assertSame('📞 Llamada de Ext. 1001', $r['trasNavegar']);
        $this->assertSame('Tickets | MegaISP', $r['alTerminar'], 'se devuelve el título de la página donde está ahora');
        $this->assertSame(['Tickets | MegaISP', 0, 'closed'], $r['despues'], 'con la página a la vista y el timbre sonando no hace falta el aviso del sistema');
    }

    public function test_si_la_pagina_no_puede_sonar_o_no_se_ve_sale_el_aviso_del_sistema(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
conAvisos('granted');
const r = {};
// Página que nadie ha tocado: el navegador deja el timbre mudo.
dejaSonar = false;
let t = telefono(); t.sonar();
r.antes = avisos.length;
avanzar(500);
r.mudo = [avisos.length, avisos[0]?.titulo, avisos[0]?.opciones.body, avisos[0]?.opciones.tag, avisos[0]?.opciones.requireInteraction];
avisos[0].onclick();                                   // toca el aviso: lo lleva a la pestaña
r.alTocar = [enfocada, avisos[0].cerrada];
// Primer clic en la página: ahora sí suena.
dejaSonar = true; t.despertarTimbre();
r.despierta = [contextos.at(-1).reanudado, contextos.at(-1).state];
t.detenerTonoLlamando();

// Suena bien pero la pestaña está al fondo: también se avisa, y al terminar la llamada el aviso se quita.
document.hidden = true;
t = telefono(); t.sonar(); avanzar(500);
r.alFondo = avisos.length;
t.detenerTonoLlamando();
r.seQuita = avisos[1].cerrada;

// Cancelan antes del medio segundo: no llega a salir.
t = telefono(); t.sonar(); avanzar(300); t.detenerTonoLlamando(); avanzar(1000);
r.cancelada = avisos.length;

// Sin permiso de avisos: no se intenta (quedan el título y la ventana).
conAvisos('default');
t = telefono(); t.sonar(); avanzar(500);
r.sinPermiso = [avisos.length, document.title];
t.detenerTonoLlamando();
// Navegador sin avisos.
delete globalThis.Notification;
t = telefono(); t.sonar(); avanzar(500); t.detenerTonoLlamando();
r.sinSoporte = avisos.length;
console.log(JSON.stringify(r));
JS);

        $this->assertSame(0, $r['antes']);
        $this->assertSame([1, 'Llamada entrante', 'Te llama Ext. 1001. Toca aquí para ir al teléfono.', 'megavoz-llamada', true], $r['mudo']);
        $this->assertSame([1, true], $r['alTocar']);
        $this->assertSame([2, 'running'], $r['despierta'], 'con el primer clic en la página el timbre arranca');
        $this->assertSame(2, $r['alFondo']);
        $this->assertTrue($r['seQuita']);
        $this->assertSame(2, $r['cancelada']);
        $this->assertSame([2, '📞 Llamada de Ext. 1001'], $r['sinPermiso']);
        $this->assertSame(2, $r['sinSoporte']);
    }

    public function test_el_panel_ofrece_activar_los_avisos_una_vez(): void
    {
        $r = $this->node($this->preparar() . <<<'JS'
conAvisos('default');
const t = telefono();
await t.activarAvisos();
const r = { activados: t.permisoAvisos };
delete globalThis.Notification;
const t2 = telefono(); t2.permisoAvisos = 'sin_soporte';
await t2.activarAvisos();
r.sinSoporte = t2.permisoAvisos;
console.log(JSON.stringify(r));
JS);

        $this->assertSame('granted', $r['activados']);
        $this->assertSame('sin_soporte', $r['sinSoporte']);

        $vue = file_get_contents(self::raiz() . '/' . self::TELEFONO);
        $this->assertMatchesRegularExpression('/<div v-if="permisoAvisos === \'default\'" class="mv-avisos">.*?@click="activarAvisos"/s', $vue);
        $montar = self::bloque($vue, 'async mounted() {');
        $this->assertStringContainsString("if (typeof Notification !== 'undefined') this.permisoAvisos = Notification.permission;", $montar);
        foreach (['pointerdown', 'keydown'] as $gesto) {
            $this->assertStringContainsString("document.addEventListener('{$gesto}', this.despertarTimbre, true);", $montar);
            $this->assertStringContainsString("document.removeEventListener('{$gesto}', this.despertarTimbre, true);", self::bloque($vue, 'beforeUnmount() {'));
        }
    }
}
