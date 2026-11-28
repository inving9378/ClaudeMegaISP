// node --test tests/js/fichaPanelEstado.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    limitarAncho, anchoPorArrastre, estadoDesdePreferencias, anchoOcupado,
    ANCHO_MIN, ANCHO_MAX, ANCHO_INICIAL, ANCHO_PESTANA,
} from '../../resources/js/composables/fichaPanelEstado.js';

test('el ancho respeta mínimo y máximo', () => {
    assert.equal(limitarAncho(100, 1920), ANCHO_MIN);
    assert.equal(limitarAncho(5000, 1920), ANCHO_MAX);
    assert.equal(limitarAncho(400, 1920), 400);
});

test('en una ventana angosta el mapa conserva espacio', () => {
    assert.equal(limitarAncho(640, 1000), 1000 - 420);
    assert.equal(limitarAncho(640, 800), 380);
    assert.equal(limitarAncho(640, 600), ANCHO_MIN);
});

test('valor inválido cae al inicial', () => {
    assert.equal(limitarAncho('x', 1920), ANCHO_INICIAL);
    assert.equal(limitarAncho(null, 1920), ANCHO_INICIAL);
});

test('arrastrar a la izquierda ensancha y a la derecha estrecha', () => {
    assert.equal(anchoPorArrastre(340, 1000, 900, 1920), 440);
    assert.equal(anchoPorArrastre(340, 1000, 1200, 1920), ANCHO_MIN);
    assert.equal(anchoPorArrastre(340, 1000, 0, 1920), ANCHO_MAX);
});

test('estado guardado se recupera y la basura se ignora', () => {
    assert.deepEqual(estadoDesdePreferencias({ ancho: 500, colapsado: true }, 1920), { ancho: 500, colapsado: true });
    assert.deepEqual(estadoDesdePreferencias({ ancho: 'zzz', colapsado: 'si' }, 1920), { ancho: ANCHO_INICIAL, colapsado: false });
    assert.deepEqual(estadoDesdePreferencias(undefined, 1920), { ancho: ANCHO_INICIAL, colapsado: false });
});

test('ancho ocupado: cerrada, colapsada y abierta', () => {
    assert.equal(anchoOcupado({ abierta: false, colapsada: false, ancho: 400 }, 1920), 0);
    assert.equal(anchoOcupado({ abierta: true, colapsada: true, ancho: 400 }, 1920), ANCHO_PESTANA);
    assert.equal(anchoOcupado({ abierta: true, colapsada: false, ancho: 400 }, 1920), 400);
});
