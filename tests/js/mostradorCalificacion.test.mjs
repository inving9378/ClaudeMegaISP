// Rendimiento de Mostrador › Sus llamadas (28-dic): lo que se lee en la columna «Calificación».
// Correr: node --test tests/js/mostradorCalificacion.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const js = readFileSync(new URL('../../resources/js/components/module/talento/mostradorCalificacion.js', import.meta.url), 'utf8');
const { vistaCalificacion } = await import(`data:text/javascript;base64,${Buffer.from(js).toString('base64')}`);
const vue = readFileSync(new URL('../../resources/js/components/module/talento/TalentoMostrador.vue', import.meta.url), 'utf8');
const contestada = { direccion: 'entrante', estado: 'contestada', cliente_id: 7 };

test('con nota, dice cuánto', () => {
    assert.deepEqual(vistaCalificacion({ estado: 'calificada', valor: 4, intentos: 1 }, contestada), { valor: 4, texto: '4 de 5', nota: null, ayuda: null });
});

test('sin nota dice que aún no está calificada, y en qué va', () => {
    assert.deepEqual(vistaCalificacion({ estado: 'sin_calificar', intentos: 0 }, contestada), { valor: null, texto: 'Aún no calificada', nota: null, ayuda: null });
    assert.equal(vistaCalificacion({ estado: 'por_llamar', intentos: 0 }, contestada).nota, 'se le va a preguntar');
    assert.equal(vistaCalificacion({ estado: 'sin_respuesta', intentos: 2 }, contestada).nota, 'se le llamó y no calificó');
    // Se canceló antes de llamarle: no se dice que se le llamó.
    assert.equal(vistaCalificacion({ estado: 'sin_respuesta', intentos: 0 }, contestada).nota, null);
});

test('las que nunca se preguntan no prometen una calificación, y dicen por qué', () => {
    const porque = (l) => { const v = vistaCalificacion({ estado: 'no_aplica' }, l); assert.equal(v.texto, 'No se califica'); return v.ayuda; };
    assert.match(porque({ ...contestada, direccion: 'saliente' }), /recibe/);
    assert.match(porque({ ...contestada, estado: 'no_atendida' }), /Nadie la contestó/);
    assert.match(porque({ ...contestada, cliente_id: null }), /cliente registrado/);
    assert.match(porque(contestada), /grupo de timbrado/);
    assert.equal(vistaCalificacion(undefined, contestada).texto, 'No se califica');
});

test('la grabación abierta ocupa todas las columnas', () => {
    const tabla = vue.slice(vue.indexOf('tm-tabla--llamadas">'), vue.indexOf('</audio>'));
    assert.equal((tabla.match(/<th scope="col"/g) || []).length, 6);
    assert.match(tabla, /<td colspan="6"/);
});

test('entrada vacía (null, objeto sin estado) y llamada ausente no revientan', () => {
    assert.equal(vistaCalificacion(null).texto, 'No se califica');
    assert.match(vistaCalificacion(null).ayuda, /Nadie la contestó/);
    assert.equal(vistaCalificacion({}, contestada).texto, 'Aún no calificada');
    assert.equal(vistaCalificacion({ estado: 'sin_calificar' }, contestada).nota, null);
});
