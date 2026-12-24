<?php

namespace Tests\Unit\VoIP;

use PHPUnit\Framework\TestCase;

/**
 * 19-dic: en Extensiones, mientras no llegaba el estado (o si la consulta a Asterisk fallaba) todas salían
 * «Desconectada», y lo que decía «Verificar» se quedaba pegado («offline» en verde junto a «Conectada»).
 * Dibuja en Node la pantalla real (VoipExtensiones.vue) con sus propios métodos. Números sintéticos.
 *
 * 24-dic: la lista se busca, se filtra y se pagina (todo en la pantalla, con la lista ya cargada).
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
const comp = new Function('darkMode', 'vigilarEstados', 'porQueFallo', 'AvisoVoip', codigo)(ref(false), () => () => {}, () => '', { render: () => null });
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
// Lo que se ve de la lista: los números dibujados (en orden), el pie y la página.
const numeros = async () => [...(await html()).matchAll(/<code>(\d+)<\/code>/g)].map((m) => m[1]);
const trozo = async (marca) => { const m = (await html()).match(new RegExp(marca + '[^>]*>([^<]*)<')); return m ? texto(m[1]) : null; };
const pie = () => trozo('data-resumen');
const pagina = () => trozo('data-pagina');
const muchas = (n) => Array.from({ length: n }, (_, i) => extension(i + 1, String(8100 + i)));
// Lo que hace la persona en la barra: Vue avisa del cambio a la pantalla (watch) igual que aquí.
const filtrar = (cambios) => { Object.assign(vm.filtros, cambios); vm.alCambiarLaLista(); };
const porPagina = (n) => { vm.porPagina = n; vm.alCambiarLaLista(); };
vm.\$nextTick = () => {};
vm.toast = (m) => (r.avisos ??= []).push(m);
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

    public function test_la_lista_se_pagina_de_25_en_25(): void
    {
        $r = $this->pantalla(<<<'JS'
vm.extensiones = muchas(60);
r.p1 = await numeros(); r.pie1 = await pie(); r.pag1 = await pagina();
const apagados = async () => [...(await html()).matchAll(/<button[^>]*class="tc-btn"([^>]*)>\s*(?:<i[^>]*><\/i>)?\s*(Anterior|Siguiente)/g)]
    .filter((m) => m[1].includes('disabled')).map((m) => m[2]);
r.apagados1 = await apagados();
vm.irAPagina(2);
r.apagados2 = await apagados();
vm.irAPagina(3);
r.p3 = await numeros(); r.pie3 = await pie(); r.pag3 = await pagina(); r.apagados3 = await apagados();
vm.irAPagina(99);                       // fuera de rango: se queda en la última
r.pag99 = await pagina();
vm.extensiones = muchas(60).slice(0, 30);   // la lista se acorta (se eliminaron): la página no queda vacía
r.corta = await numeros(); r.pagCorta = await pagina();
vm.extensiones = muchas(60);
vm.porPagina = 100;                     // todas en una: ya no hay páginas que cambiar
r.todas = (await numeros()).length; r.pagTodas = await pagina(); r.pieTodas = await pie();
vm.porPagina = 10;                      // otra cantidad por página: se empieza por la primera
r.diez = await numeros(); r.pagDiez = await pagina();
vm.porPagina = '10';                    // el selector entrega texto si se pierde la conversión: sigue contando bien
vm.irAPagina(2);
r.texto = await numeros(); r.pieTexto = await pie();
JS);

        $this->assertSame(range(8100, 8124), array_map('intval', $r['p1']));
        $this->assertSame('1–25 de 60 extensiones', $r['pie1']);
        $this->assertSame('Página 1 de 3', $r['pag1']);
        $this->assertSame(range(8150, 8159), array_map('intval', $r['p3']));
        $this->assertSame('51–60 de 60 extensiones', $r['pie3']);
        $this->assertSame('Página 3 de 3', $r['pag3']);
        $this->assertSame('Página 3 de 3', $r['pag99']);
        $this->assertSame(range(8125, 8129), array_map('intval', $r['corta']));
        $this->assertSame('Página 2 de 2', $r['pagCorta']);
        $this->assertSame(60, $r['todas']);
        $this->assertNull($r['pagTodas']);
        $this->assertSame('1–60 de 60 extensiones', $r['pieTodas']);
        $this->assertSame(range(8100, 8109), array_map('intval', $r['diez']));
        $this->assertSame('Página 1 de 6', $r['pagDiez']);
        $this->assertSame(['Anterior'], $r['apagados1']);
        $this->assertSame([], $r['apagados2']);
        $this->assertSame(['Siguiente'], $r['apagados3']);
        $this->assertSame(range(8110, 8119), array_map('intval', $r['texto']));
        $this->assertSame('11–20 de 60 extensiones', $r['pieTexto']);
    }

    /** Estando en la página 2, buscar o filtrar empieza por la primera: si no, se vería una página a medias o vacía. */
    public function test_buscar_o_filtrar_empieza_por_la_primera_pagina(): void
    {
        $r = $this->pantalla(<<<'JS'
vm.extensiones = muchas(60).map((e, i) => ({ ...e, agente_nombre: i % 2 ? 'Agente ' + i : null }));
vm.irAPagina(2);
r.antes = await pagina();
vm.filtros.agente = 'con';
r.filtrada = await numeros(); r.pagFiltrada = await pagina(); r.pieFiltrada = await pie();
vm.irAPagina(2);
r.segunda = await numeros(); r.pieSegunda = await pie();
vm.filtros.buscar = '815';
r.buscada = await numeros(); r.pieBuscada = await pie(); r.pagBuscada = await pagina();
vm.quitarFiltros();
r.limpia = (await numeros())[0]; r.pieLimpia = await pie();
// Deshacer el cambio a mano tampoco regresa a la página de antes.
vm.irAPagina(2);
filtrar({ tipo: 'softphone' }); filtrar({ tipo: '' });
r.deshecho = await pagina();
vm.irAPagina(2); vm.quitarFiltros();
r.quitar = await pagina();
vm.irAPagina(3);
porPagina(10); porPagina(25);
r.tamano = await pagina();
JS);

        $this->assertSame('Página 2 de 3', $r['antes']);
        $this->assertSame('8101', $r['filtrada'][0]);
        $this->assertCount(25, $r['filtrada']);
        $this->assertSame('Página 1 de 2', $r['pagFiltrada']);
        $this->assertSame('1–25 de 30 encontradas · 60 en total', $r['pieFiltrada']);
        $this->assertSame(['8151', '8153', '8155', '8157', '8159'], $r['segunda']);
        $this->assertSame('26–30 de 30 encontradas · 60 en total', $r['pieSegunda']);
        $this->assertSame(['8151', '8153', '8155', '8157', '8159'], $r['buscada']);
        $this->assertSame('1–5 de 5 encontradas · 60 en total', $r['pieBuscada']);
        $this->assertNull($r['pagBuscada']);
        $this->assertSame('8100', $r['limpia'], 'al quitar los filtros también se empieza por la primera');
        $this->assertSame('1–25 de 60 extensiones', $r['pieLimpia']);
        $this->assertSame('Página 1 de 3', $r['deshecho']);
        $this->assertSame('Página 1 de 3', $r['quitar']);
        $this->assertSame('Página 1 de 3', $r['tamano']);
    }

    public function test_busca_por_numero_nombre_agente_y_equipo_sin_acentos_ni_mayusculas(): void
    {
        $r = $this->pantalla(<<<'JS'
vm.extensiones = [
    { ...extension(1, '8801'), nombre: 'Recepción Norte', agente_nombre: 'MARÍA LÓPEZ' },
    { ...extension(2, '8802'), nombre: 'Mostrador 2' },
    { ...extension(3, '8803'), nombre: 'Técnicos de campo', agente_nombre: 'Jose Pérez', numero_anterior: '7750' },
];
responde({ conectadas: ['8802'], equipos: { '8802': { tipo: 'fisico', modelo: 'Grandstream GXP1610', user_agent: 'x' } } });
await vm.cargarEstados();
for (const [clave, busca] of Object.entries({ nombre: 'recepcion', agente: 'LOPEZ maria', numero: '880', uno: '8803',
    equipo: 'grandstream', anterior: '7750', espacios: '   tecnicos   CAMPO ', nada: 'no existe' })) {
    vm.filtros.buscar = busca;
    r[clave] = await numeros();
}
r.vacia = texto(await html()); r.pieVacia = await pie(); r.anuncioVacia = await trozo('data-anuncio');
const barra = async () => (await html()).split('class="ve-barra"')[1].split('class="card-body')[0].includes('Quitar filtros');
r.botonCon = await barra();
vm.quitarFiltros();
r.botonSin = await barra(); r.anuncioTodas = await trozo('data-anuncio');
vm.extensiones.push({ ...extension(4, '8804'), nombre: 'Bodega', agente_nombre: 'Iñaki Muñoz' });
vm.filtros.buscar = 'inaki munoz';
r.enie = await numeros();
// Si deja de saberse quién está conectado, la columna Equipo ya no dice el modelo: tampoco se busca por él.
responde({}, false);
await vm.cargarEstados();
vm.filtros.buscar = 'grandstream';
r.equipoViejo = await numeros();
JS);

        $this->assertSame(['8801'], $r['nombre']);
        $this->assertSame(['8801'], $r['agente'], 'las palabras van en cualquier orden');
        $this->assertSame(['8801', '8802', '8803'], $r['numero']);
        $this->assertSame(['8803'], $r['uno']);
        $this->assertSame(['8802'], $r['equipo']);
        $this->assertSame(['8803'], $r['anterior'], 'también por el número que tenía antes');
        $this->assertSame(['8803'], $r['espacios']);
        $this->assertSame([], $r['nada']);
        $this->assertStringContainsString('Ninguna extensión coincide con lo que buscas', $r['vacia']);
        $this->assertStringContainsString('Quitar filtros', $r['vacia']);
        $this->assertStringNotContainsString('Aún no hay extensiones', $r['vacia']);
        $this->assertNull($r['pieVacia']);
        $this->assertSame('Ninguna extensión coincide con lo que buscas.', $r['anuncioVacia']);
        $this->assertTrue($r['botonCon']);
        $this->assertFalse($r['botonSin'], '«Quitar filtros» de la barra solo sale si hay algo que quitar');
        $this->assertSame('1–3 de 3 extensiones', $r['anuncioTodas']);
        $this->assertSame(['8804'], $r['enie'], 'la ñ se encuentra escribiendo n');
        $this->assertSame([], $r['equipoViejo']);
    }

    public function test_filtra_por_tipo_conexion_agente_y_estado(): void
    {
        $r = $this->pantalla(<<<'JS'
vm.extensiones = [
    { ...extension(1, '8801'), es_webrtc: true, agente_nombre: 'Agente Uno' },                    // web, conectada
    { ...extension(2, '8802'), tipo_dispositivo: 'ip_phone', agente_nombre: 'Agente Dos' },       // aparato
    { ...extension(3, '8803') },                                                                  // softphone libre
    { ...extension(4, '8804'), activo: false },                                                   // desactivada
    { ...extension(5, '8805'), en_asterisk: false },                                              // no está en Asterisk
    { ...extension(6, '8806'), en_asterisk: null, provisionado_at: null },                        // sin provisionar
    { ...extension(7, '8807'), en_asterisk: false, provisionado_at: null },                       // nunca se provisionó y no está
];
responde(estados('8801', '8803', '8805'));   // la 8805 ya no está en Asterisk pero su registro sigue vivo unos minutos
await vm.cargarEstados();
const con = async (filtros) => { vm.quitarFiltros(); Object.assign(vm.filtros, filtros); return numeros(); };
r.web = await con({ tipo: 'web' });
r.ip = await con({ tipo: 'ip' });
r.soft = await con({ tipo: 'softphone' });
r.conectadas = await con({ conexion: 'si' });
r.desconectadas = await con({ conexion: 'no' });
r.conAgente = await con({ agente: 'con' });
r.libres = await con({ agente: 'libre' });
r.activas = await con({ estado: 'activa' });
r.desactivadas = await con({ estado: 'inactiva' });
r.faltan = await con({ estado: 'falta' });
r.sinProvisionar = await con({ estado: 'sin_provisionar' });
r.juntos = await con({ tipo: 'softphone', conexion: 'si', agente: 'libre', buscar: 'prueba' });
r.pie = await pie();
vm.quitarFiltros();
r.falta = await fila('8805'); r.sinProv = await fila('8806');
JS);

        $this->assertSame(['8801'], $r['web']);
        $this->assertSame(['8802'], $r['ip']);
        $this->assertSame(['8803', '8804', '8805', '8806', '8807'], $r['soft']);
        $this->assertSame(['8801', '8803'], $r['conectadas'], 'la 8805 tiene registro pero su fila no dice «Conectada»');
        $this->assertSame(['8802', '8804'], $r['desconectadas'], 'solo las que dicen «Desconectada»: las que no están en Asterisk van en «Estado»');
        $this->assertSame(['8801', '8802'], $r['conAgente']);
        $this->assertSame(['8803', '8804', '8805', '8806', '8807'], $r['libres']);
        $this->assertSame(['8801', '8802', '8803', '8805', '8806', '8807'], $r['activas']);
        $this->assertSame(['8804'], $r['desactivadas']);
        $this->assertSame(['8805', '8807'], $r['faltan']);
        $this->assertSame(['8806'], $r['sinProvisionar'], 'la que no está en Asterisk se dice así, no «sin provisionar»');
        $this->assertSame(['8803'], $r['juntos']);
        $this->assertSame('1–1 de 1 encontrada · 7 en total', $r['pie']);
        // Los filtros de estado dicen lo mismo que la columna.
        $this->assertStringContainsString('No está en Asterisk', $r['falta']);
        $this->assertStringContainsString('Sin provisionar', $r['sinProv']);
    }

    /**
     * Con el filtro «Activas» puesto, desactivar una fila la sacaba de la lista al instante: la de abajo subía bajo el
     * cursor y un doble clic desactivaba dos extensiones. La fila se queda donde está y el interruptor espera su respuesta.
     */
    public function test_al_cambiar_activa_con_filtro_puesto_la_fila_se_queda_y_no_admite_otro_clic(): void
    {
        $r = $this->pantalla(<<<'JS'
vm.extensiones = [extension(1, '8801'), extension(2, '8802'), extension(3, '8803')];
filtrar({ estado: 'activa' });
let soltar; let peticiones = 0;
globalThis.fetch = () => { peticiones++; return new Promise((ok) => { soltar = () => ok({ ok: true, json: async () => ({ ok: true, activo: false }) }); }); };
const boton = async (n) => (await filaHtml(n)).match(/<button[^>]*role="switch"[^>]*>/)[0];
const primera = vm.extensiones[0];
const cambio = vm.toggleActiva(primera);
r.enVuelo = await numeros(); r.botonEnVuelo = await boton('8801'); r.otroBoton = await boton('8802');
vm.toggleActiva(primera);                                   // segundo clic mientras contesta: no cuenta
// Mientras tanto la lista se recarga (otra acción): el resultado va a la fila de ahora.
vm.extensiones = [extension(1, '8801'), extension(2, '8802'), extension(3, '8803')];
soltar(); await cambio;
r.peticiones = peticiones;
r.despues = await numeros(); r.botonDespues = await boton('8801'); r.vieja = primera.activo;
filtrar({ estado: 'inactiva' });
r.desactivadas = await numeros();
filtrar({ estado: 'activa' });
r.activas = await numeros();
JS);

        $this->assertSame(['8801', '8802', '8803'], $r['enVuelo'], 'la fila no se va mientras se cambia');
        $this->assertStringContainsString('disabled', $r['botonEnVuelo']);
        $this->assertStringNotContainsString('disabled', $r['otroBoton']);
        $this->assertSame(1, $r['peticiones']);
        $this->assertSame(['8801', '8802', '8803'], $r['despues'], 'ni al contestar el servidor: se queda hasta cambiar de filtro');
        $this->assertStringContainsString('aria-checked="false"', $r['botonDespues']);
        $this->assertStringNotContainsString('disabled', $r['botonDespues']);
        $this->assertSame(['8801'], $r['desactivadas']);
        $this->assertSame(['8802', '8803'], $r['activas'], 'al volver al filtro ya vale para todas');
        $this->assertContains('Extensión 8801 desactivada', $r['avisos']);
    }

    /** Si el servidor no acepta el cambio, el interruptor regresa y vuelve a poder usarse. */
    public function test_si_falla_el_cambio_de_activa_el_interruptor_regresa(): void
    {
        $r = $this->pantalla(<<<'JS'
globalThis.fetch = async () => ({ ok: false, json: async () => ({ ok: false }) });
await vm.toggleActiva(vm.extensiones[0]);
r.boton = (await filaHtml('8801')).match(/<button[^>]*role="switch"[^>]*>/)[0];
globalThis.fetch = async () => { throw new Error('sin red'); };
await vm.toggleActiva(vm.extensiones[0]);
r.sinRed = (await filaHtml('8801')).match(/<button[^>]*role="switch"[^>]*>/)[0];
JS);

        $this->assertStringContainsString('aria-checked="true"', $r['boton']);
        $this->assertStringNotContainsString('disabled', $r['boton']);
        $this->assertStringContainsString('aria-checked="true"', $r['sinRed']);
        $this->assertStringNotContainsString('disabled', $r['sinRed']);
        $this->assertSame(['No se pudo desactivar la extensión 8801', 'No se pudo desactivar la extensión 8801'], $r['avisos']);
    }

    /** La fila eliminada se quita de la vista en cuanto el servidor dice que sí, sin esperar a la recarga. */
    public function test_la_extension_eliminada_se_quita_de_la_vista_sin_esperar_la_recarga(): void
    {
        $r = $this->pantalla(<<<'JS'
globalThis.bootstrap = { Modal: { getOrCreateInstance: () => ({ hide() {}, show() {} }) } };
vm['$' + 'refs'] = {};
let soltar;
globalThis.fetch = (url, opciones) => (opciones?.method === 'DELETE'
    ? Promise.resolve({ ok: true, json: async () => ({ ok: true }) })
    : new Promise((ok) => { soltar = () => ok({ ok: true, json: async () => [extension(2, '8802')] }); }));
vm.extAEliminar = vm.extensiones[0];
const eliminar = vm.ejecutarEliminar();
await new Promise((ok) => setTimeout(ok, 20));
r.sinEsperar = await numeros();
soltar(); await eliminar;
r.recargada = await numeros();
JS);

        $this->assertSame(['8802'], $r['sinEsperar']);
        $this->assertSame(['8802'], $r['recargada']);
        $this->assertContains('Extensión eliminada', $r['avisos']);
    }

    /** Mientras no se sabe quién está conectado (primera consulta o Asterisk sin contestar) no se filtra por eso. */
    public function test_sin_saber_quien_esta_conectado_no_se_filtra_por_conexion(): void
    {
        $r = $this->pantalla(<<<'JS'
const selector = async () => (await html()).match(/<select[^>]*aria-label="Filtrar por conexión"[^>]*>/)[0];
vm.filtros.conexion = 'si';
r.antes = await numeros(); r.selAntes = await selector();
responde(estados('8802'));
await vm.cargarEstados();
r.despues = await numeros(); r.selDespues = await selector();
responde({}, false);
await vm.cargarEstados();
r.fallo = await numeros();
JS);

        $this->assertSame(['8801', '8802'], $r['antes'], 'sin el dato no se vacía la lista');
        $this->assertStringContainsString('disabled', $r['selAntes']);
        $this->assertSame(['8802'], $r['despues']);
        $this->assertStringNotContainsString('disabled', $r['selDespues']);
        $this->assertSame(['8801', '8802'], $r['fallo']);
    }

    public function test_el_pie_cuenta_en_singular_y_no_ofrece_paginas_que_no_hay(): void
    {
        $r = $this->pantalla(<<<'JS'
const todo = async () => texto(await html());
vm.extensiones = [extension(1, '8801')];
r.una = await pie(); r.unaTodo = await todo();
vm.extensiones = muchas(11);
r.once = await pie(); r.onceTodo = await todo();
vm.extensiones = [];
r.ninguna = await pie(); r.ningunaTodo = await todo();
JS);

        $this->assertSame('1–1 de 1 extensión', $r['una']);
        $this->assertStringNotContainsString('Por página', $r['unaTodo']);
        $this->assertStringNotContainsString('Siguiente', $r['unaTodo']);
        $this->assertSame('1–11 de 11 extensiones', $r['once']);
        $this->assertStringContainsString('Por página', $r['onceTodo']);
        $this->assertStringNotContainsString('Siguiente', $r['onceTodo']);
        $this->assertNull($r['ninguna']);
        $this->assertStringContainsString('Aún no hay extensiones', $r['ningunaTodo']);
        $this->assertStringNotContainsString('Número, nombre, agente o equipo', (string) json_encode($r['ningunaTodo'], JSON_UNESCAPED_UNICODE));
    }

    /** Al guardar, eliminar o provisionar se recarga la lista: se queda a la vista en vez de cambiarse por «Cargando…». */
    public function test_al_recargar_la_lista_se_queda_a_la_vista(): void
    {
        $r = $this->pantalla(<<<'JS'
vm.cargando = true;
r.recarga = await numeros(); r.recargaTodo = texto(await html());
vm.extensiones = [];
r.primera = texto(await html());
JS);

        $this->assertSame(['8801', '8802'], $r['recarga']);
        $this->assertStringNotContainsString('Cargando…', $r['recargaTodo']);
        $this->assertStringContainsString('Cargando…', $r['primera']);
    }

    /**
     * En modo oscuro todo <span> sale blanco: «No está en Asterisk» se veía igual que «Provisionada». El estado va
     * en otra etiqueta, con su color. Y «Activa» es un interruptor de verdad (teclado y lector de pantalla).
     */
    public function test_el_estado_conserva_su_color_y_activa_es_un_interruptor(): void
    {
        $r = $this->pantalla(<<<'JS'
vm.extensiones = [extension(1, '8801'), { ...extension(2, '8802'), en_asterisk: false, activo: false }];
r.bien = await filaHtml('8801'); r.mal = await filaHtml('8802');
JS);

        $this->assertMatchesRegularExpression('/<strong class="ve-situacion is-ok"[^>]*>.*Provisionada/s', $r['bien']);
        $this->assertMatchesRegularExpression('/<strong class="ve-situacion is-bad"[^>]*>.*No está en Asterisk/s', $r['mal']);
        $this->assertMatchesRegularExpression('/<button[^>]*role="switch"[^>]*aria-checked="true"[^>]*aria-label="Extensión 8801 activa"/', $r['bien']);
        $this->assertMatchesRegularExpression('/<button[^>]*role="switch"[^>]*aria-checked="false"/', $r['mal']);
        $this->assertStringContainsString('aria-label="Eliminar la extensión 8802"', $r['mal']);
    }

    /**
     * El botón «Generar automáticamente» del formulario salía vacío: su icono (fa-rotate-right) no existe en el
     * Font Awesome 5 que sirve el sistema. Todo icono de la pantalla tiene que existir en esa hoja de estilos.
     */
    public function test_los_iconos_de_la_pantalla_existen_en_los_que_sirve_el_sistema(): void
    {
        $raiz = dirname(__DIR__, 3);
        $vue = file_get_contents($raiz . '/resources/js/components/module/voip/VoipExtensiones.vue');
        $hoja = file_get_contents($raiz . '/public/assets/css/icons.min.css');
        preg_match_all('/\bfa-[a-z0-9-]+/', $vue, $m);
        $iconos = array_diff(array_unique($m[0]), ['fa-lg', 'fa-2x', 'fa-spin']);   // tamaño y giro: no son dibujos
        $this->assertGreaterThan(15, count($iconos));

        $faltan = array_values(array_filter($iconos, fn ($i) => ! preg_match('/\.' . preg_quote($i, '/') . ':{1,2}before/', $hoja)));

        $this->assertSame([], $faltan, 'iconos que no existen en public/assets/css/icons.min.css');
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
