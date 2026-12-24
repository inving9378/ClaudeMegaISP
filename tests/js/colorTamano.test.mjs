// node --test tests/js/colorTamano.test.mjs
// #3069: color de la línea fija por tamaño de cable y su paralela. Datos ficticios.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const src = readFileSync(new URL('../../resources/js/components/module/mapared/helper/colorTamano.js', import.meta.url), 'utf8');
const { tamanoDeCable, paralela, leyendaTamanos, cargarColoresTamano, GRIS_TAMANO } = await import(`data:text/javascript,${encodeURIComponent(src)}`);

const tabla = [{ numero_hilos: 24, etiqueta: 'FO24', color: '#1E88E5' }, { numero_hilos: 6, etiqueta: 'FO6', color: null }];

test('color y letrero según la tabla; sin color o sin dato sale gris', () => {
    assert.deepEqual(tamanoDeCable(24, tabla), { color: '#1E88E5', texto: 'FO24, 24 hilos', sinColor: false });
    assert.deepEqual(tamanoDeCable(36, tabla), { color: GRIS_TAMANO, texto: 'FO36, 36 hilos', sinColor: true });
    assert.equal(tamanoDeCable(6, tabla).color, GRIS_TAMANO);
    assert.equal(tamanoDeCable(1, []).texto, 'FO1, 1 hilo');
    assert.equal(tamanoDeCable(null, tabla).sinColor, true);
});

test('la paralela queda a la distancia pedida, también en un quiebre', () => {
    assert.deepEqual(paralela([{ x: 0, y: 0 }, { x: 10, y: 0 }], 7), [{ x: 0, y: 7 }, { x: 10, y: 7 }]);
    const [, esquina] = paralela([{ x: 0, y: 0 }, { x: 10, y: 0 }, { x: 10, y: 10 }], 2);
    assert.ok(Math.abs(esquina.x - 8) < 1e-9 && Math.abs(esquina.y - 2) < 1e-9);
    assert.equal(paralela([{ x: 1, y: 1 }, { x: 1, y: 1 }], 7).length, 1);
});

test('leyenda escapada y tabla vacía si el servidor falla', async () => {
    assert.match(leyendaTamanos([{ numero_hilos: 2, etiqueta: '<b>', color: '#EC407A' }]), /&lt;b&gt;.*Sin color/);
    assert.deepEqual(await cargarColoresTamano({ get: async () => { throw new Error('x'); } }), []);
});
