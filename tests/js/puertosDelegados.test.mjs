// node --test tests/js/puertosDelegados.test.mjs
// #2165: un solo juego de escuchas por placa; cada puerto y su puntito se comportan igual que con escuchas propias.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const fuente = (ruta) => readFileSync(new URL(`../../resources/js/components/module/mapared/${ruta}`, import.meta.url), 'utf8');
// #3042: puertosDelegados importa ./dobleClicPuerto (sin extensión, la resuelve webpack); aquí se cambia esa
// ruta por el propio archivo como data: para que node lo cargue igual.
const comoData = (codigo) => `data:text/javascript,${encodeURIComponent(codigo)}`;
const importar = (ruta, deps = {}) => {
    let codigo = fuente(ruta);
    for (const [especificador, archivo] of Object.entries(deps)) {
        codigo = codigo.replace(new RegExp(`(["'])${especificador.replace(/[.*+?^${}()|[\]\\/]/g, '\\$&')}\\1`), `"${comoData(fuente(archivo))}"`);
    }
    return import(comoData(codigo));
};
const { eventosDelegados } = await importar('helper/puertosDelegados.js', { './dobleClicPuerto': 'helper/dobleClicPuerto.js' });

// DOM mínimo: closest('[attr]') sube por los padres.
const nodo = (attrs, padre = null) => ({
    attrs,
    getAttribute: (n) => attrs[n] ?? null,
    closest(sel) {
        const a = sel.slice(1, -1);
        return a in attrs ? this : padre?.closest(sel) ?? null;
    },
});
const puerto = nodo({ 'data-puerto': 'odf-port-in-7' });
const numero = nodo({}, puerto);
const punto = nodo({ 'data-punto': '' }, puerto);
const fuera = nodo({});
const evento = (target, extra = {}) => {
    const ev = { target, parado: 0, prevenido: 0, ...extra };
    ev.stopPropagation = () => ev.parado++;
    ev.preventDefault = () => ev.prevenido++;
    return ev;
};
const montar = () => {
    const llamadas = [];
    const h = eventosDelegados({
        alPuerto: (id) => llamadas.push(['puerto', id]),
        eventosPunto: (id) => Object.fromEntries(['click', 'pointerdown', 'mousedown', 'dblclick', 'keydown', 'keyup'].map((t) => [t, () => llamadas.push([t, id])])),
    });
    return { h, llamadas };
};

test('clic en el número de un puerto: atiende el puerto y no sube', () => {
    const { h, llamadas } = montar();
    const ev = evento(numero);
    h.click(ev);
    assert.deepEqual(llamadas, [['puerto', 'odf-port-in-7']]);
    assert.equal(ev.parado, 1);
});

test('el puntito recibe sus seis eventos y su clic no abre el puerto', () => {
    const { h, llamadas } = montar();
    for (const t of Object.keys(h)) h[t](evento(punto));
    assert.deepEqual(llamadas, Object.keys(h).map((t) => [t, 'odf-port-in-7']));
});

test('doble clic, teclado y arrastre fuera del puntito siguen subiendo sin tocarse', () => {
    const { h, llamadas } = montar();
    for (const objetivo of [puerto, numero, fuera])
        for (const t of ['pointerdown', 'mousedown', 'dblclick', 'keydown', 'keyup']) {
            const ev = evento(objetivo, { key: 'Enter' });
            h[t](ev);
            assert.equal(ev.parado + ev.prevenido, 0);
        }
    const ev = evento(fuera);
    h.click(ev);
    assert.equal(ev.parado, 0);
    assert.deepEqual(llamadas, []);
});

test('la placa no vuelve a poner escuchas ni botones por puerto', () => {
    const vue = fuente('components/others/PlacaFrontal.vue');
    assert.doesNotMatch(vue, /@click\.stop="clicPuerto/);
    assert.doesNotMatch(vue, /v-on="eventosPunto/);
    assert.match(vue, /v-on="eventosDeCuerpo"/);
    assert.equal((vue.match(/:data-puerto="c\.p\.element_id"/g) ?? []).length, 2);
});
