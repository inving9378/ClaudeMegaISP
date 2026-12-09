// node --test tests/js/mapaRedMenuBarra.test.mjs
// #2642: barra nueva del mapa — un solo menú abierto a la vez.
import { test } from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = new EventTarget();
const { avisarMenu, cerrarMenus, alAbrirOtroMenu } = await import('../../resources/js/components/module/mapared/helper/menuBarra.js');

test('abrir uno cierra los demás, no a sí mismo', () => {
    const abiertos = { zonas: true, 'ruta-cliente': true, 'grupo:ver': true };
    const quitar = Object.keys(abiertos).map((id) => alAbrirOtroMenu(id, () => { abiertos[id] = false; }));
    avisarMenu('zonas');
    assert.deepEqual(abiertos, { zonas: true, 'ruta-cliente': false, 'grupo:ver': false });
    quitar.forEach((q) => q());
});

test('Esc / clic fuera (null) cierra todos', () => {
    const abiertos = { zonas: true, proyecto: true };
    const quitar = Object.keys(abiertos).map((id) => alAbrirOtroMenu(id, () => { abiertos[id] = false; }));
    cerrarMenus();
    assert.deepEqual(abiertos, { zonas: false, proyecto: false });
    quitar.forEach((q) => q());
});

test('al quitar la escucha ya no se cierra', () => {
    let abierto = true;
    const quitar = alAbrirOtroMenu('x', () => { abierto = false; });
    quitar();
    avisarMenu('y');
    assert.equal(abierto, true);
});
