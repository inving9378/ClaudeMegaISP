// node --test tests/js/flotasFichaAcciones.test.mjs
// Ficha de vehículo de Flotas: la barra de acciones no debe volver a ser una barra fija pegada a la izquierda
// (position:fixed + left:0), y deben seguir el borrado y el regreso a la lista.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const vue = readFileSync(new URL('../../resources/js/components/module/flotas/FleetVehicleShow.vue', import.meta.url), 'utf8');
const estilos = vue.slice(vue.indexOf('<style'));

test('ninguna regla position:fixed lleva left:0', () => {
    const reglas = [...estilos.matchAll(/([^{}]+)\{([^}]*)\}/g)];
    const malas = reglas.filter(([, , cuerpo]) => /position\s*:\s*fixed/.test(cuerpo) && /(^|[;\s])left\s*:\s*0(px)?\s*(;|$)/.test(cuerpo));
    assert.deepEqual(malas.map(([, sel]) => sel.trim()), []);
});

test('sigue existiendo openDeleteModal (definido, expuesto y usado)', () => {
    assert.match(vue, /function openDeleteModal\s*\(/);
    assert.match(vue, /@click(\.prevent)?="openDeleteModal"/);
    assert.match(vue, /showDeleteModal,[^}]*openDeleteModal/s);
});

test('sigue el texto «Volver a Flotas»', () => {
    assert.ok(vue.includes('Volver a Flotas'));
});
