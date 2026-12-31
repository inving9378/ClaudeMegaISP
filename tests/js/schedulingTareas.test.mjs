// node --test tests/js/schedulingTareas.test.mjs
// #4071: colores de prioridad/estado de las tareas de Scheduling (funciones puras de task/colores.js).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { TASK_COLOR, colorDeCampo, estiloDeColor } from '../../resources/js/components/module/scheduling/task/colores.js';

test('colores por estado', () => {
    assert.deepEqual(colorDeCampo('status', 'Done'), { background: 'green', color: 'white' });
    assert.deepEqual(colorDeCampo('status', 'InProgress'), { background: 'yellow', color: 'black' });
    assert.deepEqual(Object.keys(TASK_COLOR.status), ['ToDo', 'InProgress', 'Done', 'Archivado', 'PostponedByClient']);
});

test('colores por prioridad', () => {
    assert.equal(colorDeCampo('priority', 'Alta').background, 'red');
    assert.equal(colorDeCampo('priority', 'Media').color, 'black');
    assert.equal(colorDeCampo('priority', 'Baja').background, 'blue');
});

test('valor o campo desconocido da null', () => {
    assert.equal(colorDeCampo('status', 'Nada'), null);
    assert.equal(colorDeCampo('otro', 'Done'), null);
});

test('el estilo lleva fondo y color con !important', () => {
    const css = estiloDeColor({ background: 'red', color: 'white' });
    assert.match(css, /background-color: red !important;/);
    assert.match(css, /color: white !important;/);
    assert.match(estiloDeColor({ background: 'red' }), /color: black !important;/);
});

test('helper.js usa las funciones puras', () => {
    const h = readFileSync(new URL('../../resources/js/components/module/scheduling/task/helper.js', import.meta.url), 'utf8');
    assert.match(h, /from "\.\/colores\.js"/);
});

// #4072: CalendarIndex.vue — conteo de filtros activos (única lógica calculada del componente).
import { contarFiltros } from '../../resources/js/components/module/scheduling/calendar/filtros.js';

test('contarFiltros: vacío o nulo da 0', () => {
    assert.equal(contarFiltros(undefined), 0);
    assert.equal(contarFiltros(null), 0);
    assert.equal(contarFiltros({}), 0);
});

test('contarFiltros: ignora null, undefined, "", false y arreglos vacíos', () => {
    assert.equal(contarFiltros({ a: null, b: undefined, c: '', d: false, e: [] }), 0);
});

test('contarFiltros: cuenta valores con contenido (0 y true cuentan)', () => {
    assert.equal(contarFiltros({ priority: 'Alta', archived: true, id: 0, project_id: [1, 2] }), 4);
});

test('CalendarIndex.vue usa contarFiltros', () => {
    const v = readFileSync(new URL('../../resources/js/components/module/scheduling/calendar/CalendarIndex.vue', import.meta.url), 'utf8');
    assert.match(v, /from "\.\/filtros"/);
    assert.match(v, /contarFiltros\(filters\.value\)/);
});
