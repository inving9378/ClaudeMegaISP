// node --test tests/js/catalogoArticulosError.test.mjs
// #2527: si la carga del catálogo en tarjetas falla, se avisa «No se pudo cargar el catálogo» con Reintentar,
// distinto de «No hay artículos con esos filtros» (que solo sale cuando la respuesta llega vacía).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const raiz = new URL('../../', import.meta.url).pathname;
const sfc = readFileSync(raiz + 'resources/js/components/module/inventory/inventory_item_stock/CatalogoArticulos.vue', 'utf8');
const plantilla = sfc.slice(sfc.indexOf('<template>'), sfc.lastIndexOf('</template>'));
const script = sfc.match(/<script>([\s\S]*?)<\/script>/)[1].replace('export default', 'return');

const componente = (respuesta) => {
    const axios = { get: async () => respuesta() };
    const opciones = new Function('axios', script)(axios);
    const vm = { ...opciones.data() };
    for (const [k, f] of Object.entries(opciones.methods)) vm[k] = f.bind(vm);
    return vm;
};

const pagina = (data) => () => ({ data: { data, pagina: 1, ultima: 1, total: data.length } });
const falla = () => { throw new Error('Request failed with status code 500'); };

test('una falla del servidor marca error y no deja tarjetas', async () => {
    const vm = componente(falla);
    await vm.cargar(1);
    assert.equal(vm.error, true);
    assert.equal(vm.cargando, false);
    assert.deepEqual(vm.items, []);
});

test('una respuesta vacía no es error: sale «No hay artículos»', async () => {
    const vm = componente(pagina([]));
    await vm.cargar(1);
    assert.equal(vm.error, false);
    assert.deepEqual(vm.items, []);
});

test('reintentar con éxito limpia el error y pinta las tarjetas', async () => {
    let n = 0;
    const vm = componente(() => (++n === 1 ? falla() : pagina([{ id: 1 }])()));
    await vm.cargar(1);
    assert.equal(vm.error, true);
    await vm.cargar(1);
    assert.equal(vm.error, false);
    assert.equal(vm.items.length, 1);
});

test('la plantilla muestra el aviso de error antes que el de vacío, con botón Reintentar', () => {
    const iError = plantilla.indexOf('No se pudo cargar el catálogo.');
    const iVacio = plantilla.indexOf('No hay artículos con esos filtros.');
    assert.ok(iError > 0 && iVacio > iError, 'el aviso de error va antes del de vacío');
    assert.match(plantilla, /v-else-if="error && !items\.length"/);
    assert.ok(plantilla.slice(iError, iVacio).includes('Reintentar'));
});
