// node --test tests/js/inventarioListados.test.mjs
// #3754: pruebas de los listados y formularios principales de Inventario. Mismo estilo que fichaArticulo.test.mjs:
// se lee el fuente y se ejecuta la lógica pura (sin tocar comportamiento). Solo datos inventados.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const raiz = new URL('../../', import.meta.url).pathname;
const leer = (ruta) => readFileSync(raiz + ruta, 'utf8');
const base = 'resources/js/components/module/inventory/';
const catalogo = leer(base + 'inventory_item_stock/CatalogoArticulos.vue');
const movimientos = leer(base + 'inventory_movement/InventoryMovementListar.vue');
const factura = leer(base + 'supplier_invoice/SupplierInvoiceCreate.vue');
const vendedor = leer('resources/js/components/module/sellers/inventory_items/index.vue');

// Extrae una función flecha `const nombre = (...) => {...};` y la devuelve ejecutable.
function extraerFuncion(fuente, nombre) {
    const ini = fuente.indexOf(`const ${nombre} = `);
    assert.notEqual(ini, -1, `no se encontró ${nombre}`);
    const fin = fuente.indexOf('\n        };', ini);
    const cuerpo = fuente.slice(ini + `const ${nombre} = `.length, fin + '\n        }'.length);
    return new Function(`return (${cuerpo});`)();
}

test('existencias: chips de filtro en el orden del catálogo', () => {
    const chips = [...catalogo.matchAll(/\{ id: "(\w+)", texto: "([^"]+)" \}/g)].map((m) => [m[1], m[2]]);
    assert.deepEqual(chips, [
        ['todos', 'Todos'], ['material', 'Material'], ['herramienta', 'Herramienta'], ['bajo_minimo', 'Bajo mínimo'],
    ]);
});

test('existencias: etiquetas de estado de existencia', () => {
    const m = catalogo.match(/etiqueta: \{ disponible: "([^"]+)", bajo: "([^"]+)", agotado: "([^"]+)" \}/);
    assert.ok(m, 'no se encontró el mapa de etiquetas');
    assert.deepEqual(m.slice(1), ['En existencia', 'Por agotarse', 'Agotado']);
    assert.ok(catalogo.includes('.est-agotado'), 'falta el estilo del estado agotado');
});

test('existencias: los filtros salen como parámetros y los vacíos no se mandan', () => {
    const ini = catalogo.indexOf('return {', catalogo.indexOf('params(page)'));
    const literal = catalogo.slice(ini + 'return '.length, catalogo.indexOf('};', ini) + 1).replace(/this\./g, 't.');
    const params = new Function('page', `const t = { q: "tuerca", chip: "todos", tipoId: "", almacenId: "3", userId: "" }; return (${literal});`);
    const r = params(2);
    assert.equal(r.q, 'tuerca');
    assert.equal(r.chip, 'todos');
    assert.equal(r.tipo_id, undefined);
    assert.equal(r.almacen_id, '3');
    assert.equal(r.user_id, undefined);
    assert.equal(r.page, 2);
});

test('movimientos: filtro por tipo solo Entrada o Salida', () => {
    const opciones = movimientos.slice(movimientos.indexOf("label: 'Tipo de Movimiento'"));
    assert.match(opciones, /options: \{\s*Entrada: 'Entrada',\s*Salida: 'Salida',\s*\}/);
});

test('movimientos: columnas Desde y Hacia en el listado del vendedor', () => {
    const cols = [...vendedor.matchAll(/label: "(Desde|Hacia)",\s*field: "(\w+)"/g)].map((m) => [m[1], m[2]]);
    assert.deepEqual(cols, [['Desde', 'desde'], ['Hacia', 'hacia']]);
});

test('factura de proveedor: subtotal por renglón', () => {
    const itemSubtotal = extraerFuncion(factura, 'itemSubtotal');
    assert.equal(itemSubtotal({ store_price: '12.5', quantity: '4' }), 50);
    assert.equal(itemSubtotal({ store_price: 10, quantity: 0 }), 0);
    assert.equal(itemSubtotal({ store_price: 'x', quantity: 3 }), 0);
    assert.equal(itemSubtotal({}), 0);
});

test('factura de proveedor: total suma los renglones', () => {
    const itemSubtotal = extraerFuncion(factura, 'itemSubtotal');
    assert.match(factura, /form\.value\.items\.reduce\(\(acc, i\) => acc \+ itemSubtotal\(i\), 0\)/);
    const items = [{ store_price: 10, quantity: 2 }, { store_price: '5.5', quantity: '2' }, { store_price: 0, quantity: 9 }];
    assert.equal(items.reduce((acc, i) => acc + itemSubtotal(i), 0), 31);
});

test('factura de proveedor: bajo el mínimo por volumen solo aplica a compra «bulk»', () => {
    const isBelowMin = extraerFuncion(factura, 'isBelowMin');
    const cd = { bulk_min_quantity: 10 };
    assert.equal(isBelowMin({ purchase_type: 'bulk', quantity: 5, catalog_data: cd }), true);
    assert.equal(isBelowMin({ purchase_type: 'bulk', quantity: 10, catalog_data: cd }), false);
    assert.equal(isBelowMin({ purchase_type: 'unit', quantity: 1, catalog_data: cd }), false);
    assert.equal(isBelowMin({ purchase_type: 'bulk', quantity: 1, catalog_data: {} }), false);
});
