// Campaña «Calificación de atención» (25-dic): lo que se propone, cómo se lee en la lista y qué le falta al mensaje.
// Correr: node --test tests/js/calificacionCampanas.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { copiaCalificacion, esCalificacion, horasTexto, problemaDelMensaje, textoCalificacion } from '../../resources/js/components/module/cobranza/calificacion.js';

test('lo que falta o se dejó vacío toma lo de siempre; el 0 se respeta', () => {
    assert.deepEqual(copiaCalificacion(null), { horas: 2, dias_sin_repetir: 7, segundos_minimos: 10 });
    assert.deepEqual(copiaCalificacion({ horas: '', dias_sin_repetir: 0, segundos_minimos: '15' }), { horas: 2, dias_sin_repetir: 0, segundos_minimos: 15 });
});

test('cómo se lee en la lista', () => {
    const c = { tipo: 'calificacion', calificacion: { horas: 1, dias_sin_repetir: 1 } };
    assert.equal(esCalificacion(c), true);
    assert.equal(esCalificacion({ tipo: 'aviso' }), false);
    assert.equal(horasTexto(c), '1 hora');
    assert.equal(horasTexto(c, true), '1 h');
    assert.equal(textoCalificacion(c), '1 hora después de hablar con Mostrador · una vez cada día por cliente');
    assert.match(textoCalificacion({ calificacion: { horas: 24, dias_sin_repetir: 0 } }), /^24 horas .* por cada llamada$/);
});

test('el mensaje pide a quien lo atendió y no acepta otras variables', () => {
    assert.equal(problemaDelMensaje('Habló {cuando} con { Atendió }, {nombre}.'), '');
    assert.match(problemaDelMensaje('¿Cómo lo atendimos?'), /\{atendio\}/);
    assert.match(problemaDelMensaje('{atendio} {saldo}'), /\{saldo\}/);
    assert.match(problemaDelMensaje(' '), /Escribe/);
});
