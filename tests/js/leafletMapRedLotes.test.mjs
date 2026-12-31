// node --test tests/js/leafletMapRedLotes.test.mjs
// #2913 / #3569: LeafletMapRed.vue pinta por lotes con el helper y un cuadro de animación entre lotes.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const fuente = readFileSync(new URL('../../resources/js/components/module/mapared/LeafletMapRed.vue', import.meta.url), 'utf8');

const cuerpoProcessInBatches = () => {
    const ini = fuente.indexOf('const processInBatches');
    assert.ok(ini >= 0, 'existe processInBatches');
    const fin = fuente.indexOf('\nconst removeLayerByKey', ini);
    assert.ok(fin > ini, 'se delimita el cuerpo de processInBatches');
    return fuente.slice(ini, fin);
};

test('importa marcadoresPorLotes y TAM_LOTE del helper', () => {
    assert.match(fuente, /import\s*\{[^}]*\bmarcadoresPorLotes\b[^}]*\}\s*from\s*["']\.\/helper\/marcadoresPorLotes["']/);
    assert.match(fuente, /import\s*\{[^}]*\bTAM_LOTE\b[^}]*\}\s*from\s*["']\.\/helper\/marcadoresPorLotes["']/);
});

test('processInBatches reparte con el helper', () => {
    assert.match(cuerpoProcessInBatches(), /marcadoresPorLotes\(\s*data\s*,\s*TAM_LOTE\s*\)/);
});

test('processInBatches espera un requestAnimationFrame entre lotes, no setTimeout', () => {
    const c = cuerpoProcessInBatches();
    assert.match(c, /requestAnimationFrame\(/);
    assert.doesNotMatch(c, /setTimeout/);
});
