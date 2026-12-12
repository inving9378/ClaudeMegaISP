import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const fuente = readFileSync(new URL('../../resources/js/components/module/mapared/helper/arrastreSeparador.js', import.meta.url), 'utf8');
const { crearArrastre, anchoArrastrado } = await import(`data:text/javascript,${encodeURIComponent(fuente)}`);

const montar = () => {
    const linea = [], anchos = [], cuadros = new Map();
    let id = 0;
    const arrastre = crearArrastre({
        moverLinea: (px) => linea.push(px),
        aplicar: (a) => anchos.push(a),
        pedirCuadro: (fn) => (cuadros.set(++id, fn), id),
        cancelarCuadro: (i) => cuadros.delete(i),
    });
    const pintar = () => { const p = [...cuadros.values()]; cuadros.clear(); p.forEach((f) => f()); };
    return { arrastre, linea, anchos, cuadros, pintar };
};

test('mientras se arrastra solo se mueve la línea, una vez por cuadro; el ancho llega al soltar', () => {
    const { arrastre, linea, anchos, cuadros, pintar } = montar();
    arrastre.iniciar({ x: 350, ancho: 350, total: 1100 });
    for (let x = 355; x <= 450; x += 5) arrastre.mover(x);
    assert.equal(cuadros.size, 1);
    pintar();
    assert.deepEqual(linea, [100]);
    arrastre.mover(600);
    pintar();
    assert.deepEqual(anchos, []);
    arrastre.soltar(600);
    assert.deepEqual(anchos, [600]);
    assert.equal(linea.at(-1), 0);
});

test('soltar con un cuadro pendiente lo cancela y la línea vuelve a su lugar', () => {
    const { arrastre, linea, anchos, pintar } = montar();
    arrastre.iniciar({ x: 350, ancho: 350, total: 1100 });
    arrastre.mover(500);
    arrastre.soltar(500);
    pintar();
    assert.deepEqual(linea, [0]);
    assert.deepEqual(anchos, [500]);
});

test('cancelar no cambia el ancho; sin arrastre en curso no pasa nada', () => {
    const { arrastre, linea, anchos } = montar();
    arrastre.mover(10);
    arrastre.soltar(10);
    assert.deepEqual(linea, []);
    arrastre.iniciar({ x: 350, ancho: 350, total: 1100 });
    arrastre.mover(500);
    arrastre.cancelar();
    arrastre.soltar(500);
    assert.deepEqual(anchos, []);
});

test('un clic sin mover no aplica ancho', () => {
    const { arrastre, anchos } = montar();
    arrastre.iniciar({ x: 350, ancho: 350, total: 1100 });
    arrastre.soltar(350);
    assert.deepEqual(anchos, []);
});

test('el ancho respeta el mínimo del separador y el ancho disponible', () => {
    assert.equal(anchoArrastrado(350, -900, 1100), 50);
    assert.equal(anchoArrastrado(350, 900, 1100), 640); // #2696: tope del árbol
    assert.equal(anchoArrastrado(350, 10.4, 1100), 360);
});

test('la pantalla usa el arrastre propio e invalida el mapa al cambiar el ancho', () => {
    const vue = readFileSync(new URL('../../resources/js/components/module/mapared/LeafletMapRed.vue', import.meta.url), 'utf8');
    assert.match(vue, /disable\s+@pointerdown="iniciarArrastreSeparador"/);
    assert.match(vue, /watch\(splitterModel, \(ancho\) => \{[\s\S]*?nextTick\(\(\) => map\?\.invalidateSize\(\)\)/);
});
