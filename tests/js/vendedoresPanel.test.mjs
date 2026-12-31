import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

// Los helpers solo envuelven axios: se prueban con un axios falso (sin red, sin montar Vue).
const base = '../../resources/js/components/module/vendors/';
const cargar = async (ruta) => {
    const fuente = readFileSync(new URL(base + ruta, import.meta.url), 'utf8')
        .replace(/import axios from ["']axios["'];?/, 'const axios = globalThis.axios;');
    return import(`data:text/javascript,${encodeURIComponent(fuente)}`);
};
globalThis.axios = {};
const estados = await cargar('status-sellers/helper/helper.js');
const gastos = await cargar('billing/helper/cutSuppliersExpenses.js');

let llamadas, respuesta, falla;
beforeEach(() => {
    llamadas = [];
    respuesta = { data: 'ok' };
    falla = false;
    const metodo = (m) => (url, cuerpo) => {
        llamadas.push({ m, url, cuerpo });
        return falla ? Promise.reject(new Error('x')) : Promise.resolve(respuesta);
    };
    Object.assign(globalThis.axios, { get: metodo('get'), post: metodo('post'), put: metodo('put'), delete: metodo('delete') });
});

test('estados de vendedor: rutas, verbos y datos devueltos', async () => {
    respuesta = { data: [{ id: 1 }] };
    assert.deepEqual(await estados.getAll(), [{ id: 1 }]);
    assert.deepEqual(llamadas.at(-1), { m: 'get', url: '/configuracion/estados-vendedores/get-all-status', cuerpo: undefined });
    await estados.getById(7);
    assert.equal(llamadas.at(-1).url, '/configuracion/estados-vendedores/7/edit');
    await estados.createStatusSeller({ nombre: 'Activo' });
    assert.deepEqual(llamadas.at(-1), { m: 'post', url: '/configuracion/estados-vendedores/create', cuerpo: { nombre: 'Activo' } });
    await estados.updateStatusSeller(7, { nombre: 'B' });
    assert.deepEqual(llamadas.at(-1), { m: 'post', url: '/configuracion/estados-vendedores/7/update', cuerpo: { nombre: 'B' } });
    respuesta = { data: { ok: true } };
    assert.deepEqual(await estados.deleteStatusSeller(7), { ok: true });
    assert.deepEqual(llamadas.at(-1), { m: 'delete', url: '/configuracion/estados-vendedores/7/destroy', cuerpo: undefined });
});

test('gastos de proveedores del corte: rutas y verbos', async () => {
    respuesta = { data: [1, 2] };
    assert.deepEqual(await gastos.listSuppliersExpenses(3), [1, 2]);
    assert.deepEqual(llamadas.at(-1), { m: 'post', url: '/sellers/cuts/suppliers-expenses-list/3', cuerpo: undefined });
    await gastos.storeSuppliersExpenses({ monto: 10 });
    assert.deepEqual(llamadas.at(-1), { m: 'post', url: '/sellers/cuts/suppliers-expenses', cuerpo: { monto: 10 } });
    await gastos.updateSuppliersExpenses(4, { monto: 20 });
    assert.deepEqual(llamadas.at(-1), { m: 'put', url: '/sellers/cuts/suppliers-expenses/4', cuerpo: { monto: 20 } });
    await gastos.destroySuppliersExpenses(4);
    assert.deepEqual(llamadas.at(-1), { m: 'delete', url: '/sellers/cuts/suppliers-expenses/4', cuerpo: undefined });
});

test('gastos de proveedores: un error de red devuelve null en vez de lanzar', async () => {
    falla = true;
    assert.equal(await gastos.listSuppliersExpenses(1), null);
    assert.equal(await gastos.storeSuppliersExpenses({}), null);
    assert.equal(await gastos.updateSuppliersExpenses(1, {}), null);
    assert.equal(await gastos.destroySuppliersExpenses(1), null);
});
