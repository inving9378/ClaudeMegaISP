// node --test tests/js/mapaRedPantalla.test.mjs
// #2090: acomodo de la pantalla /mapa-red (lo medido en navegador: deploy/circuito/medicion/hueco-mapa-2090.cjs).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const leer = (f) => readFileSync(new URL(`../../${f}`, import.meta.url), 'utf8');
const mapared = 'resources/js/components/module/mapared';
const mapa = leer(`${mapared}/LeafletMapRed.vue`);
const regla = (css, selector) => {
    const m = new RegExp(`^${selector.replace(/[.#]/g, '\\$&')} \\{([^}]*)\\}`, 'm').exec(css);
    assert.ok(m, `falta la regla ${selector}`);
    return m[1];
};
const px = (css, selector, prop) => Number(new RegExp(`\\s${prop}: (\\d+)px`).exec(regla(css, selector))?.[1]);

test('los botones propios del mapa no tapan el zoom ni la barra de dibujo', () => {
    const grupos = leer(`${mapared}/components/ArbolGruposPanel.vue`);
    for (const [css, sel] of [[grupos, '.arbol-grupos'], [mapa, '.mapared-recientes-btn'], [mapa, '.mapared-lupa-btn']]) {
        assert.ok(px(css, sel, 'left') >= 50, `${sel} cae sobre la columna del zoom`);
        assert.ok(px(css, sel, 'top') >= 50, `${sel} cae sobre la barra de dibujo`);
    }
});

test('el mapa llega hasta el pie y el crédito libra los botones flotantes', () => {
    assert.doesNotMatch(mapa, /83vh/);
    assert.match(regla(mapa, '#fullscreen-map #map'), /height: calc\(100vh - 150px\)/);
    assert.match(mapa, /body:has\(#fullscreen-map\) \.footer \.text-sm-end \{\s*padding-right: \d+px/);
});

// #3124: en /mapa-red solo se resalta su propia entrada («Mapa de red → Mapa»); «Mapas» es el módulo viejo y
// ya no se enciende ahí. El mecanismo data-activo-en se conserva para otras entradas.
test('en /mapa-red el menú NO marca Mapas y Desarrollador no se ve activo', () => {
    assert.doesNotMatch(leer('resources/views/module-sidebar/mapas.blade.php'), /data-activo-en="\/mapa-red"/);
    assert.match(leer('app/Modules/Core/Layout/views/vendor-scripts.blade.php'), /getAttribute\('data-activo-en'\)/);
    const menu = leer('app/Modules/Core/Layout/views/sidebar.blade.php');
    const fija = /a\.link-desarrollador \{([^}]*)\}/.exec(menu)[1];
    assert.doesNotMatch(fija, /background|border-left: 3px solid #ff8c00/);
});
