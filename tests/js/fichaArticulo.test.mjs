// node --test tests/js/fichaArticulo.test.mjs
// #2518: ficha de artículo en pantalla completa. Pestañas en el orden del mockup, cada una pide sus datos
// al abrirse (una sola vez), azul #1E88E5 sin morado, y el listado solo la abre con la clave encendida.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const raiz = new URL('../../', import.meta.url).pathname;
const leer = (ruta) => readFileSync(raiz + ruta, 'utf8');
const ficha = leer('resources/js/components/module/inventory/ficha_articulo/FichaArticulo.vue');

test('las seis pestañas en el orden del mockup', () => {
    const titulos = [...ficha.matchAll(/\{ id: "(\w+)", titulo: "([^"]+)" \}/g)].map((m) => m[2]);
    assert.deepEqual(titulos, ['General', 'Fotos', 'Características', 'Existencias', 'Ingresos', 'Proveedores y precios']);
});

test('botones de arriba: Cancelar y Guardar artículo, más Registrar ingreso y Entregar a una persona', () => {
    for (const t of ['Cancelar', 'Guardar artículo', 'Registrar ingreso', 'Entregar a una persona']) {
        assert.ok(ficha.includes(t), `falta «${t}»`);
    }
});

test('cada pestaña pesada se pide solo al abrirla y solo una vez', () => {
    const irA = ficha.slice(ficha.indexOf('irA(id) {'), ficha.indexOf('async cargar(que)'));
    for (const p of ['existencias', 'ingresos', 'proveedores']) {
        assert.match(irA, new RegExp(`id === "${p}" && !this\\.${p}`), `${p} no se carga bajo demanda`);
    }
    // Al montar solo se piden opciones y General, nunca las pestañas pesadas.
    const montado = ficha.slice(ficha.indexOf('async mounted()'), ficha.indexOf('methods: {'));
    assert.doesNotMatch(montado, /existencias|ingresos|proveedores/);
});

test('diseño plano azul #1E88E5, sin morado', () => {
    const css = ficha.slice(ficha.indexOf('<style'));
    assert.match(css, /#1e88e5/i);
    for (const morado of [/#7e57c2/i, /#673ab7/i, /#9c27b0/i, /#6f42c1/i, /purple/i, /#8e44ad/i]) {
        assert.doesNotMatch(css, morado);
    }
});

test('con la clave apagada el listado sigue con el modal de siempre', () => {
    const blade = leer('resources/views/meganet/module/inventory/inventory_item_stock/listar.blade.php');
    assert.ok(blade.includes(":ficha=\"{{ config('inventario.ficha_articulo_completa') ? 'true' : 'false' }}\""));
    const listar = leer('resources/js/components/module/inventory/inventory_item_stock/InventoryItemStockListar.vue');
    assert.match(listar, /ficha: \{ type: Boolean, default: false \}/);
    assert.match(listar, /v-if="puedeCrear && ficha"[\s\S]*href="\/inventory\/articulo\/nuevo"/);
    assert.match(listar, /if \(props\.ficha\) \{\s*window\.location\.href = `\/inventory\/articulo\/\$\{id\}`/);
});

test('fotos: sin «Quitar» (se conservan todas) y la subida va a /fotos/subir', () => {
    assert.doesNotMatch(ficha, /fotos\/\$\{f\.id\}\/quitar|async quitar\(/);
    assert.match(ficha, /\/fotos\/subir`/);
});
