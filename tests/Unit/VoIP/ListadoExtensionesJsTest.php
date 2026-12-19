<?php

namespace Tests\Unit\VoIP;

use PHPUnit\Framework\TestCase;

/**
 * 19-dic: en Extensiones, mientras no llegaba el estado (o si la consulta a Asterisk fallaba) todas salían
 * «Desconectada», y lo que decía «Verificar» se quedaba pegado («offline» en verde junto a «Conectada»).
 * Dibuja en Node la pantalla real (VoipExtensiones.vue) con sus propios métodos. Números sintéticos.
 */
class ListadoExtensionesJsTest extends TestCase
{
    /** Corre $pasos con `vm` (los datos y métodos reales) y `fila(numero)` = texto de esa fila ya dibujada. */
    private function pantalla(string $pasos): array
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        $raiz = json_encode(dirname(__DIR__, 3));
        $archivo = tempnam(sys_get_temp_dir(), 'listado') . '.mjs';
        file_put_contents($archivo, <<<JS
import { createRequire } from 'module';
import { readFileSync } from 'fs';
const require = createRequire({$raiz} + '/package.json');
const { createSSRApp, ref } = require('vue');
const { renderToString } = require('@vue/server-renderer');
const vue = readFileSync({$raiz} + '/resources/js/components/module/voip/VoipExtensiones.vue', 'utf8');
const template = vue.slice(vue.indexOf('<template>') + 10, vue.lastIndexOf('</template>'));
const codigo = vue.slice(vue.indexOf('<script>') + 8, vue.indexOf('</script>'))
    .replace(/^import .*\$/gm, '').replace('export default', 'return');
const comp = new Function('darkMode', 'vigilarEstados', codigo)(ref(false), () => () => {});
const vm = { baseUrl: '/voip', csrfToken: 'x', ...comp.methods };
Object.assign(vm, comp.data.call(vm));
const extension = (id, numero) => ({ id, numero, nombre: 'Prueba ' + numero, activo: true, es_webrtc: false,
    tipo_dispositivo: 'softphone', provisionado_at: '2026-12-01 10:00:00', en_asterisk: true });
vm.extensiones = [extension(1, '8801'), extension(2, '8802')];
const datos = Object.keys(comp.data.call(vm));
const html = async () => {
    const app = createSSRApp({ ...comp, template, data: () => Object.fromEntries(datos.map((d) => [d, vm[d]])) },
        { baseUrl: '/voip', csrfToken: 'x' });
    app.config.globalProperties.\$store = { getters: { hasPermission: () => true } };
    return renderToString(app);
};
const texto = (h) => h.replace(/<!--.*?-->/gs, '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
const filaHtml = async (n) => (await html()).split('<tr').find((t) => t.includes('<code>' + n + '</code>'))?.split('</tr>')[0];
const fila = async (n) => texto('<tr' + await filaHtml(n));
const responde = (cuerpo, ok = true) => { globalThis.fetch = async () => ({ ok, status: ok ? 200 : 500, json: async () => cuerpo }); };
const estados = (...nums) => ({ conectadas: nums, equipos: Object.fromEntries(nums.map((n) =>
    [n, { tipo: 'softphone', modelo: 'Equipo de ' + n, user_agent: 'x' }])) });
const verifica = (v, ...nums) => { globalThis.fetch = async (url) => ({ ok: true, status: 200,
    json: async () => (String(url).endsWith('/verificar') ? v : estados(...nums)) }); };
const resultado = async (n) => {
    const m = (await filaHtml(n)).match(/<span class="([^"]*)"[^>]*data-verificacion[^>]*>([\s\S]*?)<\/span>/);
    return m ? [m[1].replace('tc-status', '').trim(), texto(m[2])] : null;
};
const r = {};
{$pasos}
console.log(JSON.stringify(r));
JS);
        $salida = (string) shell_exec('NODE_ENV=production timeout 60 ' . escapeshellarg($node) . ' --no-warnings ' . escapeshellarg($archivo) . ' 2>&1');
        @unlink($archivo);
        $r = json_decode(trim($salida), true);
        $this->assertIsArray($r, $salida);

        return $r;
    }

    public function test_conectada_y_desconectada_segun_asterisk(): void
    {
        $r = $this->pantalla(<<<'JS'
responde(estados('8801'));
await vm.cargarEstados();
r.con = await fila('8801'); r.sin = await fila('8802'); r.todo = texto(await html());
JS);

        $this->assertStringContainsString('Conectada', $r['con']);
        $this->assertStringContainsString('Equipo de 8801', $r['con']);
        $this->assertStringContainsString('Desconectada', $r['sin']);
        $this->assertStringContainsString('Sin registrar', $r['sin']);
        $this->assertStringNotContainsString('No se pudo consultar', $r['todo']);
    }

    /** El teléfono web conectado dice «Navegador», no «Desconocido». El aparato y la app siguen igual. */
    public function test_el_equipo_del_telefono_web_dice_navegador(): void
    {
        $clasificar = new \ReflectionMethod(\App\Modules\Addons\VoIP\Controllers\ExtensionController::class, 'clasificarEquipo');
        $clasificar->setAccessible(true);
        $equipos = array_map(fn ($ua) => $clasificar->invoke(null, $ua),
            ['8801' => 'JsSIP 3.13.8', '8802' => 'Grandstream GXP1610 1.0.4.10', '8803' => 'Z 5.6.6 v2.10.20.5', '8804' => 'Otro/1.0']);
        $datos = json_encode(['conectadas' => ['8801', '8802', '8803', '8804'], 'equipos' => $equipos]);

        $r = $this->pantalla(<<<JS
vm.extensiones = [1, 2, 3, 4].map((i) => extension(i, '880' + i));
responde({$datos});
await vm.cargarEstados();
for (const n of ['8801', '8802', '8803', '8804']) r['n' + n] = await fila(n);
r.globo = (await filaHtml('8801')).includes('fa-globe');
JS);

        $this->assertStringContainsString('Softphone Navegador Provisionada Conectada', $r['n8801']);
        $this->assertTrue($r['globo']);
        $this->assertStringContainsString('Grandstream GXP1610', $r['n8802']);
        $this->assertStringContainsString('Zoiper 5.6.6', $r['n8803']);
        $this->assertStringContainsString('Desconocido', $r['n8804']);
    }

    /** Antes de la primera respuesta no se sabe: no dice «Desconectada». */
    public function test_antes_de_la_primera_respuesta_dice_que_esta_consultando(): void
    {
        $r = $this->pantalla("r.fila = await fila('8801'); r.todo = texto(await html());");

        $this->assertStringContainsString('Consultando…', $r['fila']);
        $this->assertStringNotContainsString('Desconectada', $r['fila']);
        $this->assertStringNotContainsString('Sin registrar', $r['fila']);
        $this->assertStringNotContainsString('No se pudo consultar', $r['todo']);
    }

    /** Si Asterisk no contesta (error o sin red), lo dice; al contestar vuelve lo de siempre. */
    public function test_si_la_consulta_falla_lo_dice_y_no_las_da_por_desconectadas(): void
    {
        $r = $this->pantalla(<<<'JS'
responde(estados('8801'));
await vm.cargarEstados();
responde({ error: 'x' }, false);
await vm.cargarEstados();
r.error = [await fila('8801'), await fila('8802')]; r.errorTodo = texto(await html());
responde(estados('8801'));
await vm.cargarEstados();
r.vuelve = [await fila('8801'), await fila('8802')]; r.vuelveTodo = texto(await html());
globalThis.fetch = async () => { throw new Error('sin red'); };
await vm.cargarEstados();
r.sinRed = [await fila('8801'), await fila('8802')]; r.sinRedTodo = texto(await html());
JS);

        foreach (['error', 'sinRed'] as $caso) {
            foreach ($r[$caso] as $fila) {
                $this->assertStringContainsString('Sin dato', $fila, $caso);
                $this->assertDoesNotMatchRegularExpression('/Conectada|Desconectada|Sin registrar|Equipo de/', $fila, $caso);
            }
            $this->assertStringContainsString('No se pudo consultar qué teléfonos están conectados', $r["{$caso}Todo"]);
        }
        $this->assertStringContainsString('Conectada', $r['vuelve'][0]);
        $this->assertStringContainsString('Desconectada', $r['vuelve'][1]);
        $this->assertStringNotContainsString('No se pudo consultar', $r['vuelveTodo']);
    }

    /** «Verificar» en español y con su color: antes «offline» salía en verde. */
    public function test_verificar_dice_el_resultado_en_espanol_y_con_su_color(): void
    {
        $r = $this->pantalla(<<<'JS'
const casos = { online: [{ ok: true, estado: 'online' }, '8801'], offline: [{ ok: true, estado: 'offline' }],
    sinAlcance: [{ ok: true, estado: 'offline' }, '8801'], noExiste: [{ ok: false, estado: 'not_found', msg: 'x' }],
    error: [{ ok: false, error: 'x' }], sinPermiso: [{ error: 'Forbidden' }], desconocido: [{ ok: true, estado: 'unknown' }] };
for (const [caso, [v, ...nums]] of Object.entries(casos)) {
    verifica(v, ...nums);
    await vm.verificar(vm.extensiones[0]);
    r[caso] = await resultado('8801');
}
// Ya no está en la central aunque Asterisk la recuerde: no dice «desconectada» junto a «No está en Asterisk».
vm.extensiones[0].en_asterisk = false;
verifica({ ok: true, estado: 'offline' });
await vm.verificar(vm.extensiones[0]);
r.fueraDeLaCentral = await resultado('8801');
JS);

        $this->assertSame(['is-ok', 'Verificada: conectada'], $r['online']);
        $this->assertSame(['is-slate', 'Verificada: desconectada'], $r['offline']);
        // Registro vigente pero Asterisk no lo alcanza (p. ej. recién desenchufado): se explica, no se contradice.
        $this->assertSame(['is-bad', 'No responde'], $r['sinAlcance']);
        $this->assertSame(['is-bad', 'No existe en Asterisk'], $r['noExiste']);
        $this->assertSame(['is-bad', 'No se pudo verificar'], $r['error']);
        $this->assertSame(['is-bad', 'No se pudo verificar'], $r['sinPermiso']);
        $this->assertSame(['is-bad', 'No se pudo verificar'], $r['desconocido']);
        $this->assertSame(['is-bad', 'No existe en Asterisk'], $r['fueraDeLaCentral']);
    }

    /** El resultado de «Verificar» se quita cuando esa extensión se conecta o se cae; el de las demás se queda. */
    public function test_el_resultado_de_verificar_no_contradice_a_la_lista(): void
    {
        $r = $this->pantalla(<<<'JS'
responde(estados());
await vm.cargarEstados();
verifica({ ok: true, estado: 'online' }, '8801');          // la lista decía Desconectada: se pone al día y se queda el resultado
await vm.verificar(vm.extensiones[0]);
verifica({ ok: true, estado: 'offline' }, '8801');
await vm.verificar(vm.extensiones[1]);
await vm.cargarEstados();                                   // otra vuelta igual: no se quita nada
r.otraVuelta = [await fila('8801'), await fila('8802')];
responde({ error: 'x' }, false); await vm.cargarEstados();  // una falla en medio no cuenta como cambio
r.enFalla = await fila('8801');
responde(estados('8801')); await vm.cargarEstados();
r.trasFalla = [await fila('8801'), await fila('8802')];
responde(estados('8802')); await vm.cargarEstados();        // la 8801 se cayó y la 8802 se conectó
r.alCambiar = [await fila('8801'), await fila('8802')];
globalThis.fetch = async (url) => { if (String(url).endsWith('/verificar')) throw new Error('sin red'); return { ok: true, json: async () => estados() }; };
await vm.verificar(vm.extensiones[0]);
r.sinRed = await fila('8801'); r.libre = vm.verificando;
// La lista no contesta justo al verificar: vale lo verificado, y al volver la lista coincide y sigue.
globalThis.fetch = async (url) => String(url).endsWith('/verificar') ? { ok: true, json: async () => ({ ok: true, estado: 'online' }) } : { ok: false };
await vm.verificar(vm.extensiones[0]);
r.sinLista = await fila('8801');
responde(estados('8801')); await vm.cargarEstados();
r.vuelveLista = await fila('8801');
responde(estados()); await vm.cargarEstados();
r.vuelveCaida = await fila('8801');
JS);

        $this->assertStringContainsString('Conectada Verificada: conectada', $r['otraVuelta'][0]);
        $this->assertStringContainsString('Desconectada Verificada: desconectada', $r['otraVuelta'][1]);
        $this->assertStringContainsString('Sin dato Verificada: conectada', $r['enFalla']);
        $this->assertStringContainsString('Conectada Verificada: conectada', $r['trasFalla'][0]);
        $this->assertStringContainsString('Desconectada Verificada: desconectada', $r['trasFalla'][1]);
        $this->assertStringEndsWith('Desconectada', $r['alCambiar'][0], 'se cayó: lo verificado ya no vale');
        $this->assertStringEndsWith(' Conectada', $r['alCambiar'][1], 'se conectó: ni «desconectada» ni «No responde»');
        $this->assertStringContainsString('No se pudo verificar', $r['sinRed']);
        $this->assertNull($r['libre'], 'el botón se puede volver a usar');
        $this->assertStringContainsString('Sin dato Verificada: conectada', $r['sinLista']);
        $this->assertStringContainsString('Conectada Verificada: conectada', $r['vuelveLista']);
        $this->assertStringEndsWith('Desconectada', $r['vuelveCaida']);
    }

    /** Es una foto del momento: se quita a los 30 s, al volver a cargar la lista y si la fila cambia de número. */
    public function test_el_resultado_de_verificar_no_se_queda_pegado(): void
    {
        $r = $this->pantalla(<<<'JS'
const ahora = Date.now; let adelanto = 0; Date.now = () => ahora() + adelanto;
verifica({ ok: true, estado: 'offline' }, '8801');          // sin alcance: la lista no cambia, así que solo lo quita el tiempo
await vm.verificar(vm.extensiones[0]);
adelanto = 25000; await vm.cargarEstados(); r.a25 = await resultado('8801');
adelanto = 31000; await vm.cargarEstados(); r.a31 = await resultado('8801');

verifica({ ok: false, estado: 'not_found' });
await vm.verificar(vm.extensiones[0]);
r.antesDeProvisionar = await resultado('8801');
responde([extension(1, '8801'), extension(2, '8802')]);     // «Provisionar», «Sincronizar» y guardar vuelven a cargar la lista
await vm.cargar();
r.trasCargar = await resultado('8801');

verifica({ ok: true, estado: 'offline' });                  // ni la 8801 ni la 8809 están conectadas: solo cambia el número
await vm.verificar(vm.extensiones[0]);
r.mismoNumero = await resultado('8801');
vm.extensiones = [extension(1, '8809'), extension(2, '8802')];
r.otroNumero = await resultado('8809');
JS);

        $this->assertSame('No responde', $r['a25'][1]);
        $this->assertNull($r['a31']);
        $this->assertSame('No existe en Asterisk', $r['antesDeProvisionar'][1]);
        $this->assertNull($r['trasCargar']);
        $this->assertSame('Verificada: desconectada', $r['mismoNumero'][1]);
        $this->assertNull($r['otroNumero']);
    }

    /** Una consulta vieja y lenta que contesta después de la de «Verificar» no la pisa (ni siquiera si falló). */
    public function test_una_respuesta_vieja_no_pisa_a_la_nueva(): void
    {
        $r = $this->pantalla(<<<'JS'
for (const [caso, vieja] of Object.entries({ vieja: { ok: true, json: async () => estados() }, viejaFallida: { ok: false } })) {
    let soltar; const lenta = new Promise((ok) => { soltar = () => ok(vieja); });
    globalThis.fetch = () => lenta;
    const periodica = vm.cargarEstados();                    // salió antes de que el teléfono se registrara
    verifica({ ok: true, estado: 'online' }, '8801');
    await vm.verificar(vm.extensiones[0]);
    soltar(); await periodica;
    r[caso] = await fila('8801');
}
responde(estados()); await vm.cargarEstados();               // una nueva sí cuenta
r.nueva = await fila('8801');
JS);

        $this->assertStringContainsString('Conectada Verificada: conectada', $r['vieja']);
        $this->assertStringContainsString('Conectada Verificada: conectada', $r['viejaFallida']);
        $this->assertStringEndsWith('Desconectada', $r['nueva']);
    }
}
