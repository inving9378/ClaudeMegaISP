// node --test tests/js/disenadorPuertosOlt.test.mjs
// #3553 (pruebas de #2945): el diseñador de puertos está en el formulario de OLT igual que en switch y router.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const raiz = (ruta) => readFileSync(new URL(`../../${ruta}`, import.meta.url), 'utf8');
const dev = (n) => raiz(`resources/js/components/module/mapared/components/devices/${n}.vue`);

test('los tres formularios (switch, router, OLT) importan y usan DisenadorPuertos', () => {
    for (const f of ['FormSwitchComponent', 'FormRouterComponent', 'FormOltComponent']) {
        const src = dev(f);
        assert.match(src, /import DisenadorPuertos from "\.\/DisenadorPuertos\.vue";/, `${f} lo importa`);
        assert.match(src, /<DisenadorPuertos\b[^>]*:ports="object\.ports"/, `${f} le pasa los puertos del equipo`);
    }
});

test('en OLT el diseñador solo sale con equipo ya guardado', () => {
    assert.match(dev('FormOltComponent'), /<DisenadorPuertos v-if="object\?\.id"/);
});

test('OLT usa el mismo guardado por puerto (savePortDevice) que switch y router', () => {
    const d = dev('DisenadorPuertos');
    assert.match(d, /import \{ savePortDevice \} from/);
    assert.match(d, /savePortDevice\(\{ id, \.\.\.cambio \}\)/);
});

test('el endpoint save-port acepta fila, columna, etiqueta y tipo_puerto, sin distinguir tipo de equipo', () => {
    const c = raiz('app/Modules/Addons/MapaRed/Controllers/DevicesController.php');
    const m = c.match(/function savePort[\s\S]*?\n    }\n/)[0];
    for (const k of ['fila', 'columna', 'etiqueta', 'tipo_puerto']) assert.match(m, new RegExp(`'${k}' =>`));
    assert.doesNotMatch(m, /->type\b|'olt'|'switch'/, 'no filtra por tipo de equipo');
    assert.match(raiz('app/Modules/Addons/MapaRed/routes.php'), /devices\/save-port\/\{id\}/);
});

// Hallazgo (no se arregla aquí): switch y router pasan :layer-id al diseñador y OLT no; el modo «dual» del
// diseñador solo se muestra con layerId. Se deja registrado para que quede visible si cambia.
test('hallazgo: OLT no pasa layer-id al diseñador (modo dual no disponible en OLT)', () => {
    assert.doesNotMatch(dev('FormOltComponent'), /<DisenadorPuertos[^>]*layer-id/);
    assert.match(dev('FormSwitchComponent'), /<DisenadorPuertos[^>]*:layer-id/);
});
