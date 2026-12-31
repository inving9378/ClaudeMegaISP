// node --test tests/js/mapaRedPestanaProyecto.test.mjs
// #4148 (fase 2 de #3665): cada botón de la pestaña «Proyecto» de la cinta dispara su acción existente y tiene tooltip.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const leer = (r) => readFileSync(new URL('../../resources/js/components/module/mapared/' + r, import.meta.url), 'utf8');
const cargar = (r) => import('data:text/javascript,' + encodeURIComponent(leer(r).replace(/^import .*$/gm, '')));
const { GRUPOS_CINTA, PESTANAS } = await cargar('helper/cintaMapa.js');
const { HERRAMIENTAS } = await cargar('helper/guiaHerramientas.js');
const barra = leer('components/BarraHerramientasMapa.vue');
const mapa = leer('LeafletMapRed.vue');

const items = GRUPOS_CINTA.filter((g) => g.pestana === 'proyecto').flatMap((g) => g.items);

test('la pestaña Proyecto existe y trae proyecto activo, zonas y cobertura', () => {
    assert.ok(PESTANAS.some((p) => p.id === 'proyecto'));
    assert.deepEqual(items, ['@proyecto', '@zonas', 'cobertura']);
});

test('«cobertura» es un botón del catálogo con tooltip y dispara su botón existente por selector', () => {
    const h = HERRAMIENTAS.find((x) => x.id === 'cobertura');
    assert.ok(h.nombre && h.texto, 'falta nombre o texto (tooltip)');
    assert.ok(h.sel, 'falta el selector del botón existente');
    // la cinta lo pinta con title (tooltip) y @click="usar(...)", que hace click() sobre h.sel
    assert.match(barra, /:title="porId\(id\)\.nombre \+ ': ' \+ porId\(id\)\.texto"[^>]*@click="usar\(porId\(id\)\)"/);
    assert.match(barra, /const usar = \(h\) => \{[\s\S]*querySelector\(h\.sel\)[\s\S]*\.click\(\)/);
});

test('«@proyecto» y «@zonas» son ranuras que la pantalla rellena con sus selectores existentes', () => {
    assert.match(barra, /id === '@proyecto'" name="proyecto"/);
    assert.match(barra, /id === '@zonas'" name="zonas"/);
    assert.match(mapa, /<template #proyecto>[\s\S]*<selector-proyecto-activo[\s\S]*@nuevo="nuevoProyecto"/);
    assert.match(mapa, /<template #zonas>[\s\S]*<selector-vista[\s\S]*<arbol-grupos-panel/);
});
