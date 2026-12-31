// node --test tests/js/hormigasCaja.test.mjs
// #2520: dentro de la caja de empalme, las hormigas de la ruta encendida llevan el color del buffer y el del hilo
// (misma función que el mapa de afuera), no ámbar con negro.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';
import { readFileSync } from 'node:fs';

registerHooks({
    resolve(spec, context, nextResolve) {
        const deMapared = context.parentURL?.includes('/mapared/helper/');
        return nextResolve(deMapared && spec.startsWith('.') && !spec.endsWith('.js') ? `${spec}.js` : spec, context);
    },
    load(url, context, nextLoad) {
        return nextLoad(url, url.includes('/mapared/helper/') ? { ...context, format: 'module' } : context);
    },
});
const raiz = new URL('../../', import.meta.url).pathname;
const { hormigasDeLinea, parDeHilo, necesitaBorde, mitadesDeCurva } = await import('../../resources/js/components/module/mapared/helper/hormigasCaja.js');
const { colorDeRayas } = await import('../../resources/js/components/module/mapared/helper/rutasEncendidasMapa.js');

// Mismo catálogo que helpers/coloresFibra (se inyecta igual que en el componente).
const colores = JSON.parse(readFileSync(raiz + 'resources/data/colores-fibra.json', 'utf8')).colores;
const colorPorNumero = (n) => colores[(Math.max(n, 1) - 1) % colores.length];
const resolverColor = (v) => colores.find((c) => [c.nombre, c.token, ...c.alias].some((x) => x.toLowerCase() === String(v).trim().toLowerCase())) || null;
const cf = { colorPorNumero, resolverColor };
const hex = (nombre) => resolverColor(nombre).hex;

const extremo = (buffer, number, color) => ({ fibra: { buffer, number, color } });
const linea = (uniones, luz = 1) => ({ luz, paso: false, uniones });

test('buffer 4 (café) con hilo azul: par café + azul, sin borde', () => {
    const p = parDeHilo(extremo(4, 1, 'Azul'), cf);
    assert.deepEqual(p, { tipo: 'dos', buffer: hex('Café'), hilo: hex('Azul'), borde: false });
    assert.notEqual(p.buffer, '#ffb300');
});

test('cada lado de la fusión con los colores de SU hilo', () => {
    const h = hormigasDeLinea(linea([{ a: extremo(4, 1, 'Azul'), b: extremo(2, 3, 'Verde') }]), cf);
    assert.equal(h.a.buffer, hex('Café'));
    assert.equal(h.a.hilo, hex('Azul'));
    assert.equal(h.b.buffer, hex('Naranja'));
    assert.equal(h.b.hilo, hex('Verde'));
});

test('hilo blanco o negro lleva borde fino', () => {
    assert.equal(parDeHilo(extremo(1, 6, 'Blanco'), cf).borde, true);
    assert.equal(parDeHilo(extremo(8, 1, 'Azul'), cf).borde, true); // buffer negro
    assert.equal(necesitaBorde('#6d4c41'), false);
});

test('sin color guardado toma el del número del hilo', () => {
    assert.equal(parDeHilo(extremo(1, 2, null), cf).hilo, hex('Naranja'));
});

test('varias rutas encendidas: cada línea con sus colores', () => {
    const r1 = hormigasDeLinea(linea([{ a: extremo(1, 1, 'Azul'), b: extremo(1, 1, 'Azul') }]), cf);
    const r2 = hormigasDeLinea(linea([{ a: extremo(3, 7, 'Rojo'), b: extremo(3, 7, 'Rojo') }], -1), cf);
    assert.equal(r1.a.hilo, hex('Azul'));
    assert.equal(r2.a.buffer, hex('Verde'));
    assert.equal(r2.a.hilo, hex('Rojo'));
});

test('sin luz, de paso, sin dato o hilos mezclados: se queda el ámbar (null)', () => {
    const u = { a: extremo(1, 1, 'Azul'), b: extremo(1, 1, 'Azul') };
    assert.equal(hormigasDeLinea(linea([u], 0), cf), null);
    assert.equal(hormigasDeLinea({ ...linea([u]), paso: true }, cf), null);
    assert.equal(hormigasDeLinea(linea([{ a: extremo(null, 1, 'Azul'), b: u.b }]), cf), null);
    assert.equal(hormigasDeLinea(linea([u, { a: extremo(1, 2, 'Naranja'), b: u.b }]), cf), null);
});

test('las mitades siguen el sentido de la luz', () => {
    const pts = [[0, 0], [10, 0], [10, 20], [20, 20]];
    const ida = mitadesDeCurva(pts, 1);
    assert.match(ida.a, /^M0 0C/);
    assert.match(ida.b, /20 20$/);
    const vuelta = mitadesDeCurva(pts, -1);
    assert.match(vuelta.b, /^M20 20C/);
    assert.match(vuelta.a, /0 0$/);
});

test('#3265: buffer e hilo del mismo color llevan rayas de contraste; los demás pares no cambian', () => {
    const rayas = (buffer, hilo) => colorDeRayas({ buffer: hex(buffer), hilo: hex(hilo) });
    for (const c of ['Azul', 'Naranja', 'Negro', 'Rojo']) assert.equal(rayas(c, c), '#ffffff', c);
    for (const c of ['Blanco', 'Amarillo', 'Gris']) assert.equal(rayas(c, c), '#212121', c);
    assert.equal(rayas('Azul', 'Naranja'), hex('Azul'));
});

test('#4251: línea con 12 uniones y luz en una sola usa el par de esa unión (unionesLuz)', () => {
    const colorN = ['Azul', 'Naranja', 'Verde', 'Café', 'Gris', 'Blanco', 'Rojo', 'Negro', 'Amarillo', 'Violeta', 'Rosa', 'Aqua'];
    const uniones = colorN.map((c, i) => ({ a: extremo(1, i + 1, c), b: extremo(2, i + 1, c) }));
    const sinLuz = hormigasDeLinea(linea(uniones), cf);
    assert.equal(sinLuz, null);
    const h = hormigasDeLinea({ ...linea(uniones), unionesLuz: [uniones[2]] }, cf);
    assert.equal(h.a.hilo, hex('Verde'));
    assert.equal(h.b.hilo, hex('Verde'));
});

test('#4251: luz en dos uniones de colores distintos -> null (ámbar)', () => {
    const u1 = { a: extremo(1, 1, 'Azul'), b: extremo(2, 1, 'Azul') };
    const u2 = { a: extremo(1, 2, 'Naranja'), b: extremo(2, 2, 'Naranja') };
    assert.equal(hormigasDeLinea({ ...linea([u1, u2]), unionesLuz: [u1, u2] }, cf), null);
});

test('#4251: conLuz llena unionesLuz solo con las uniones en los pasos', async () => {
    const { conLuz } = await import('../../resources/js/components/module/mapared/helper/banderasCaja.js');
    const hilo = (id) => ({ fibra: { id }, cable: { current_input: 1 } });
    const mk = (i) => ({ a: hilo(i), b: hilo(100 + i), conexion: {} });
    const uniones = [mk(1), mk(2), mk(3)];
    const [l] = conLuz([{ paso: false, uniones }], [], [{ de: 'F2@1', a: 'F102@1' }]);
    assert.deepEqual(l.unionesLuz, [uniones[1]]);
    assert.equal(l.luz, 1);
    const [p] = conLuz([{ paso: true, uniones }], [], [{ de: 'F2@1', a: 'F102@1' }]);
    assert.deepEqual(p.unionesLuz, []);
});
