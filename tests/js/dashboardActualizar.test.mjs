// node --test tests/js/dashboardActualizar.test.mjs
// Botón «Actualizar» del Dashboard: cargarTodo vuelve a pedir tarjetas y bloques y devuelve la hora HH:MM.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { cargarTodo, horaCorta } from '../../resources/js/components/module/dashboard/helper/cargarTodo.js';

const deps = (permisos) => {
    const llamadas = [];
    const f = (n) => async () => { llamadas.push(n); };
    return { llamadas, d: {
        permiso: (p) => permisos.includes(p),
        cargarTarjetas: f('tarjetas'), cargarClientes: f('clientes'), cargarTickets: f('tickets'),
        cargarServidores: f('servidores'), cargarFinanzas: f('finanzas'), cargarFacturacion: f('facturacion'),
    } };
};

test('con ambos permisos pide los seis bloques y devuelve HH:MM', async () => {
    const { d, llamadas } = deps(['dashboard_view_block_finance', 'dashboard_view_block_server_status']);
    const hora = await cargarTodo(d);
    assert.deepEqual([...llamadas].sort(), ['clientes', 'facturacion', 'finanzas', 'servidores', 'tarjetas', 'tickets']);
    assert.match(hora, /^\d{2}:\d{2}$/);
});

test('sin permisos de finanzas ni de servidores solo pide tarjetas, clientes y tickets', async () => {
    const { d, llamadas } = deps([]);
    await cargarTodo(d);
    assert.deepEqual([...llamadas].sort(), ['clientes', 'tarjetas', 'tickets']);
});

test('horaCorta rellena con ceros', () => {
    assert.equal(horaCorta(new Date(2026, 11, 30, 7, 5)), '07:05');
});

test('Dashboard.vue usa cargarTodo en onMounted y en el botón', () => {
    const v = readFileSync(new URL('../../resources/js/components/module/dashboard/Dashboard.vue', import.meta.url), 'utf8');
    assert.match(v, /@click="actualizar"/);
    assert.match(v, /Actualizado a las/);
    assert.equal((v.match(/await cargarTodo\(\)/g) || []).length, 2);
});
