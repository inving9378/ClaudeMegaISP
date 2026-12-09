// node --test tests/js/mapaRedAvisosDatos.test.mjs
// #2667: las herramientas del menú Datos nunca se quedan mudas.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';

registerHooks({
    load(url, context, nextLoad) {
        return nextLoad(url, url.includes('/mapared/helper/') ? { ...context, format: 'module' } : context);
    },
});
const { contarCajas, avisoFiltroLibres, avisoVistaCajas, avisoArbolDerivado } = await import('../../resources/js/components/module/mapared/helper/avisosDatos.js');
const { HERRAMIENTAS } = await import('../../resources/js/components/module/mapared/helper/guiaHerramientas.js');

const capas = (props) => ({ eachLayer: (fn) => props.forEach((p) => fn({ properties: p })) });
const caja = (usados, totales, salud) => ({ dialog: 'service_box', type: 'marker', ocupacion: { puertos_usados: usados, puertos_totales: totales }, salud });

test('cuenta solo marcadores de cajas de servicio', () => {
    const c = contarCajas(capas([caja(8, 8), caja(2, 8, { semaforo: 'verde' }), { dialog: 'client', type: 'marker' }]));
    assert.deepEqual(c, { total: 2, libres: 1, conOcupacion: 2, conSalud: 1 });
});

test('filtro: avisa sin cajas, sin libres, con libres y al apagar', () => {
    assert.equal(avisoFiltroLibres(true, contarCajas(capas([]))).message, 'No hay cajas de servicio en el mapa');
    assert.equal(avisoFiltroLibres(true, contarCajas(capas([caja(8, 8)]))).message, 'No hay cajas con puertos libres');
    assert.match(avisoFiltroLibres(true, contarCajas(capas([caja(1, 8), caja(8, 8)]))).message, /1 de 2/);
    assert.equal(avisoFiltroLibres(false).type, 'info');
});

test('vista de cajas: otro modo de color, sin dato y con dato', () => {
    const c = contarCajas(capas([caja(1, 8)]));
    assert.match(avisoVistaCajas('salud', c, 'zona').caption, /Color de cajas/);
    assert.match(avisoVistaCajas('salud', c, 'semaforo').message, /No hay datos de salud/);
    assert.equal(avisoVistaCajas('ocupacion', c, 'semaforo').type, 'positive');
});

test('árbol derivado: pide seleccionar nodo si no hay', () => {
    assert.match(avisoArbolDerivado(true, false).caption, /Selecciona un nodo/);
    assert.equal(avisoArbolDerivado(false).message, 'Árbol derivado oculto.');
});

test('las tres herramientas declaran cómo se ve que están activas', () => {
    for (const id of ['filtrar', 'salud', 'jerarquia']) assert.ok(HERRAMIENTAS.find((h) => h.id === id).activo, id);
});
