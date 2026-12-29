<?php

namespace Tests\Unit\VoIP;

use PHPUnit\Framework\TestCase;

/**
 * 29-dic («al cambiar la troncal tarda demasiado en actualizarse»): después de guardar, la pantalla
 * esperaba 5 s para volver a preguntar el estado, o 30 s si la troncal todavía decía «Registrada».
 * Ahora las primeras revisiones van enseguida y cubren lo que Asterisk puede tardar en registrarla
 * (a los 1.5, 3, 5, 8 y 12 s). Corre en Node los métodos reales de VoipTroncales.vue con un reloj de
 * prueba: lo que se anota es cada espera que la pantalla programa.
 */
class TroncalesRevisionProntaVueTest extends TestCase
{
    /** @return array<string, mixed> */
    private function pantalla(string $pasos): array
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        $raiz = json_encode(dirname(__DIR__, 3));
        $base = tempnam(sys_get_temp_dir(), 'troncales');
        $archivo = $base . '.mjs';
        file_put_contents($archivo, <<<JS
import { readFileSync } from 'fs';
const vue = readFileSync({$raiz} + '/resources/js/components/module/voip/VoipTroncales.vue', 'utf8');
const codigo = vue.slice(vue.indexOf('<script>') + 8, vue.indexOf('</script>'))
    .replace(/^import .*\$/gm, '').replace('export default', 'return');
// Reloj de prueba: cada espera queda anotada y `pasa()` deja correr la que está viva (y avanza la hora).
const esperas = []; let vivo = null; let ahora = 1700000000000;
Date.now = () => ahora;
globalThis.setTimeout = (f, ms) => { vivo = { f, ms }; esperas.push(ms); return vivo; };
globalThis.clearTimeout = (t) => { if (t && t === vivo) { vivo = null; esperas.pop(); } };
globalThis.document = { hidden: false, removeEventListener() {} };
const comp = new Function('darkMode', codigo)({ value: false });
const vm = { baseUrl: '/voip', csrfToken: 'x', ...comp.methods };
Object.assign(vm, comp.data.call(vm));
const troncal = (id, estado) => ({ id, nombre: 'Prueba ' + id, activo: true, tipo: 'registro', estado: { estado, texto: estado, detalle: null } });
let contesta = {};
vm.pedir = async () => ({ ok: true, datos: { troncales: contesta, central: null } });
// Una consulta que tarda: no contesta hasta que se llama a `soltar()`.
let soltar = null;
const consultaLenta = () => { vm.pedir = () => new Promise((res) => { soltar = () => res({ ok: true, datos: { troncales: contesta, central: null } }); }); };
const pasa = async () => { const t = vivo; vivo = null; ahora += t.ms; t.f(); await new Promise((r) => setImmediate(r)); };
const r = {};
{$pasos}
r.esperas = esperas;
console.log(JSON.stringify(r));
JS);
        $salida = (string) shell_exec('timeout 60 ' . escapeshellarg($node) . ' --no-warnings ' . escapeshellarg($archivo) . ' 2>&1');
        @unlink($archivo);
        @unlink($base);
        $r = json_decode(trim($salida), true);
        $this->assertIsArray($r, $salida);

        return $r;
    }

    public function test_despues_de_un_cambio_revisa_enseguida_aunque_diga_registrada(): void
    {
        $r = $this->pantalla(<<<'JS'
vm.troncales = [troncal(1, 'registrada')];
vm.seguirDeCerca();
for (let i = 0; i < 6; i++) await pasa();
JS);

        // Cinco revisiones prontas (a los 1.5, 3, 5, 8 y 12 s) y después, sin nada en camino, la de siempre cada 30 s.
        $this->assertSame([1500, 1500, 2000, 3000, 4000, 30000, 30000], $r['esperas']);
        $this->assertGreaterThanOrEqual(11000, array_sum(array_slice($r['esperas'], 0, 5)), 'cubren los 10 s que puede esperar Asterisk más la respuesta');
    }

    /** Una troncal rechazada no está «en camino»: sin las prontas la siguiente revisión sería a los 30 s. */
    public function test_tambien_si_la_pantalla_la_tenia_como_rechazada(): void
    {
        $r = $this->pantalla(<<<'JS'
vm.troncales = [troncal(1, 'rechazada')];
contesta = { 1: { estado: 'rechazada', texto: 'No registra', detalle: null } };
vm.seguirDeCerca();
for (let i = 0; i < 3; i++) await pasa();
contesta = { 1: { estado: 'registrada', texto: 'Registrada', detalle: null } };
await pasa();
r.estado = vm.troncales[0].estado.estado;
JS);

        $this->assertSame([1500, 1500, 2000, 3000, 4000], $r['esperas']);
        $this->assertSame('registrada', $r['estado'], 'se ve a los 8 s, no a los 30');
    }

    public function test_mientras_se_registra_sigue_revisando_cada_cinco_segundos(): void
    {
        $r = $this->pantalla(<<<'JS'
vm.troncales = [troncal(1, 'registrando')];
contesta = { 1: { estado: 'registrando', texto: 'Registrando…', detalle: null } };
vm.seguirDeCerca();
for (let i = 0; i < 6; i++) await pasa();
contesta = { 1: { estado: 'registrada', texto: 'Registrada', detalle: null } };
await pasa();
r.estado = vm.troncales[0].estado.estado;
JS);

        $this->assertSame([1500, 1500, 2000, 3000, 4000, 5000, 5000, 30000], $r['esperas']);
        $this->assertSame('registrada', $r['estado']);
    }

    public function test_una_respuesta_que_llega_tarde_no_gasta_las_revisiones_prontas(): void
    {
        $r = $this->pantalla(<<<'JS'
vm.troncales = [troncal(1, 'registrando')];
vm.seguirDeCerca();
// Lo que pasa al guardar: la lista recién cargada ya había mandado a revisar y contesta después.
await vm.revisarEstados();
r.quedan = vm.prontas.length;
JS);

        $this->assertSame(5, $r['quedan'], 'solo se gasta la que le tocó su turno');
        $this->assertSame([1500], $r['esperas'], 'la primera sigue siendo al segundo y medio');
    }

    public function test_si_le_toca_con_otra_consulta_en_camino_no_se_pierde(): void
    {
        $r = $this->pantalla(<<<'JS'
vm.troncales = [troncal(1, 'registrando')];
consultaLenta();
const enCamino = vm.revisarEstados();   // la que lanza la lista al recargarse; tarda
vm.seguirDeCerca();
await pasa();                           // vence la primera pronta con esa consulta todavía en camino
r.quedanMientras = vm.prontas.length;
soltar(); await enCamino;
r.quedan = vm.prontas.length;
JS);

        $this->assertSame(5, $r['quedanMientras'], 'no consultó: no se gasta');
        $this->assertSame(5, $r['quedan']);
        $this->assertSame([1500, 1500], $r['esperas'], 'al llegar la respuesta se vuelve a programar la misma');
    }

    public function test_las_prontas_que_no_se_usaron_caducan(): void
    {
        $r = $this->pantalla(<<<'JS'
vm.troncales = [troncal(1, 'registrada')];
vm.seguirDeCerca();
document.hidden = true; vm.alCambiarVisibilidad();    // se va a otra pestaña justo después del cambio
r.oculta = esperas.length;
ahora += 3600 * 1000;                                 // y vuelve una hora después
document.hidden = false; vm.alCambiarVisibilidad();
await new Promise((r) => setImmediate(r));
r.quedan = vm.prontas.length;
JS);

        $this->assertSame(0, $r['oculta']);
        $this->assertSame(0, $r['quedan']);
        $this->assertSame([30000], $r['esperas'], 'al volver revisa una vez y sigue al ritmo normal, no cinco seguidas');
    }

    public function test_al_salir_de_la_pantalla_una_consulta_en_camino_ya_no_programa_nada(): void
    {
        $r = $this->pantalla(<<<'JS'
vm.troncales = [troncal(1, 'registrando')];
vm.seguirDeCerca();
consultaLenta();
const enCamino = vm.revisarEstados();
comp.unmounted.call(vm);                // se navega a otra pantalla
contesta = { 1: { estado: 'registrada', texto: 'Registrada', detalle: null } };
soltar(); await enCamino;
r.estado = vm.troncales[0].estado.estado;
r.alContestar = esperas.length;
vm.seguirDeCerca();                     // lo que hace un guardado que termina después de salir
r.alSeguir = esperas.length;
await vm.revisarEstados();
JS);

        $this->assertSame(0, $r['alContestar'], 'la respuesta tardía no programa nada');
        $this->assertSame(0, $r['alSeguir'], 'ni un guardado que termina después de salir');
        $this->assertSame([], $r['esperas'], 'ningún temporizador queda vivo');
        $this->assertSame('registrando', $r['estado'], 'ni toca los datos de una pantalla que ya no está');
    }

    public function test_sin_cambios_no_hay_revisiones_prontas_y_con_la_pestana_oculta_ninguna(): void
    {
        $r = $this->pantalla(<<<'JS'
vm.troncales = [troncal(1, 'registrada')];
vm.programarRevision();
r.normal = [...esperas];
document.hidden = true;
vm.seguirDeCerca();
r.oculta = esperas.length;
JS);

        $this->assertSame([30000], $r['normal']);
        $this->assertSame(0, $r['oculta'], 'con la pestaña oculta no se programa nada');
    }

    /** Lo que hace la pantalla al guardar desde el formulario, según lo que contesta el servidor. */
    private function alGuardar(string $respuesta): array
    {
        return $this->pantalla(<<<JS
vm.troncales = [troncal(1, 'registrada')];
vm.editando = { ...vm.troncales[0], host: 'sip.proveedor.test', usuario: 'cuenta-prueba' };
vm.form = { nombre: 'Prueba 1', tipo: 'registro', host: 'sip.proveedor.test', usuario: 'cuenta-prueba', activo: true };
vm.validar = () => ({});
vm.cargar = async () => {};
vm.cerrarFormulario = () => {};
r.avisos = []; vm.avisar = (t) => r.avisos.push(t);
vm.porQueFallo = () => 'tardó';
vm.pedir = async () => ({$respuesta});
await vm.guardar();
JS);
    }

    public function test_al_guardar_un_cambio_que_toco_asterisk_revisa_enseguida(): void
    {
        $r = $this->alGuardar("{ ok: true, status: 200, datos: { troncal: { nombre: 'Prueba 1', activo: true }, asterisk: { estado: 'ok', mensaje: '' } } }");

        $this->assertSame([1500], $r['esperas']);
    }

    /** Un cambio de nombre o de DID no toca Asterisk: no hay registro que esperar ni consultas de más. */
    public function test_al_guardar_un_cambio_que_no_toco_asterisk_no_programa_revisiones_prontas(): void
    {
        $r = $this->alGuardar("{ ok: true, status: 200, datos: { troncal: { nombre: 'Prueba 1', activo: true }, asterisk: null } }");

        $this->assertSame([], $r['esperas']);
        $this->assertSame(['«Prueba 1» se guardó.'], $r['avisos']);
    }

    /** El servidor tardó al editar: no se sabe si el cambio entró; si entró, su estado se ve enseguida y no a los 30 s. */
    public function test_si_el_servidor_tarda_al_editar_tambien_revisa_enseguida(): void
    {
        $r = $this->alGuardar("{ ok: false, falla: 'tiempo', status: 0, datos: {} }");

        $this->assertSame([1500], $r['esperas']);
    }
}
