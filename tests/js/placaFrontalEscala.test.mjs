// node --test tests/js/placaFrontalEscala.test.mjs
// #3552 (pruebas de #2967): la placa frontal se reduce en proporción en vez de hacer scroll horizontal. Sin datos reales.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const vue = readFileSync(new URL('../../resources/js/components/module/mapared/components/others/PlacaFrontal.vue', import.meta.url), 'utf8');
const css = vue.slice(vue.indexOf('<style'));

// Se extrae la función real del componente y se ejecuta con un contenedor y una placa simulados.
const cuerpoFn = vue.match(/const recalcularEscala = \(\) => \{([\s\S]*?)\n\};/);
function simular(anchoContenedor, anchoNatural, escalaInicial = 1) {
    const ctx = {
        cuerpo: { value: { clientWidth: anchoContenedor } },
        puertosEl: { value: { scrollWidth: anchoNatural, style: { zoom: escalaInicial < 1 ? escalaInicial : '' } } },
        escala: { value: escalaInicial },
    };
    new Function('cuerpo', 'puertosEl', 'escala', cuerpoFn[1])(ctx.cuerpo, ctx.puertosEl, ctx.escala);
    // el zoom previo del elemento se restaura tras medir el ancho natural
    assert.equal(ctx.puertosEl.value.style.zoom, escalaInicial < 1 ? escalaInicial : '');
    return ctx.escala.value;
}

test('existe la función de escala en el componente', () => {
    assert.ok(cuerpoFn, 'recalcularEscala no encontrada');
});

test('si el equipo cabe, la escala es 1 (sin zoom)', () => {
    assert.equal(simular(800, 600), 1);
    assert.equal(simular(600, 600), 1);
});

test('si excede el ancho, la escala es proporcional contenedor/natural', () => {
    assert.equal(simular(500, 1000), 0.5);
    assert.equal(simular(900, 1200), 0.75);
    // sigue siendo correcta cuando ya venía reducido (el ancho natural se mide sin zoom, #2991)
    assert.equal(simular(500, 1000, 0.5), 0.5);
});

test('la escala nunca baja de 0.2 y el redondeo nunca deja pasarse del contenedor', () => {
    assert.equal(simular(50, 1000), 0.2);
    const e = simular(333, 1000);
    assert.ok(e * 1000 <= 333);
});

test('sin contenedor medido no cambia la escala', () => {
    assert.equal(simular(0, 1000), 1);
});

test('el zoom solo se aplica cuando la escala es menor a 1', () => {
    assert.match(vue, /escala\.value < 1 \? \{ zoom: escala\.value \} : \{\}/);
});

test('el cuerpo ya no tiene overflow-x y se reobserva con ResizeObserver', () => {
    assert.doesNotMatch(css, /overflow-x\s*:\s*auto/);
    assert.match(css, /overflow:\s*hidden;/);
    assert.match(vue, /new ResizeObserver\(\(\) => \{[\s\S]*?recalcularEscala\(\);/);
    assert.match(vue, /observador\.observe\(puertosEl\.value\)/);
    assert.match(vue, /ref="puertosEl"/);
});

test('la placa no usa colores morados', () => {
    assert.doesNotMatch(css, /#(7b1fa2|9c27b0|6a1b9a|8e24aa|ab47bc)/i);
});
