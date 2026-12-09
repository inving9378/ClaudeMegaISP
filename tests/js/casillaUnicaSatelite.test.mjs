// node --test tests/js/casillaUnicaSatelite.test.mjs
// #2681 (seguimiento de #2680): casilla única «Lugares y nombres de calles» del menú Ver del Mapa de Red.
// Verifica el contrato que la casilla depende de capasMapaBase.js y que la plantilla la ata bien.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { leerCapas, guardarCapas, tipoSatelite } from '../../resources/js/components/module/mapared/helper/capasMapaBase.js';

const memoria = () => { const m = new Map(); return { getItem: (k) => m.get(k) ?? null, setItem: (k, v) => m.set(k, v) }; };
const vue = readFileSync(new URL('../../resources/js/components/module/mapared/components/BarraHerramientasMapa.vue', import.meta.url), 'utf8');

test('encendida = hybrid (lugares y nombres); apagada = satellite limpio', () => {
    assert.equal(tipoSatelite({ base: 'satelite', lugares: true, nombres: true }), 'hybrid');
    assert.equal(tipoSatelite({ base: 'satelite', lugares: false, nombres: false }), 'satellite');
});

test('estado viejo a medias (lugares=true, nombres=false) sale marcado y apagarlo limpia ambos', () => {
    const s = memoria();
    guardarCapas(7, { base: 'satelite', lugares: true, nombres: false, red: true }, s);
    const c = leerCapas(7, s);
    assert.equal(c.lugares || c.nombres, true); // la casilla usa :checked="capas.lugares || capas.nombres"
    const apagada = { ...c, lugares: false, nombres: false }; // lo que emite la casilla al apagarse
    guardarCapas(7, apagada, s);
    const r = leerCapas(7, s);
    assert.deepEqual([r.lugares, r.nombres], [false, false]);
    assert.equal(tipoSatelite(r), 'satellite');
});

test('la plantilla: una sola casilla, solo en Satélite, que emite ambos valores juntos', () => {
    assert.match(vue, /v-if="capas\.base === 'satelite'"[^>]*>\s*<input[^>]*:checked="capas\.lugares \|\| capas\.nombres"/);
    assert.match(vue, /\$emit\('capas', \{ lugares: \$event\.target\.checked, nombres: \$event\.target\.checked \}\)/);
    assert.equal((vue.match(/Lugares y nombres de calles<\/span>/g) ?? []).length, 1);
    assert.doesNotMatch(vue, /Lugares de interés \(gasolineras/);
});
