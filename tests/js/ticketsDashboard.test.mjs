// node --test tests/js/ticketsDashboard.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fechaIso, rangoUltimosDias, etiquetasYSerie } from '../../resources/js/components/module/tickets/helper/dashboardTicket.js';

test('fechaIso recorta a AAAA-MM-DD', () => {
    assert.equal(fechaIso(new Date('2026-03-05T12:00:00Z')), '2026-03-05');
});

test('rangoUltimosDias resta los días y no muta la fecha base', () => {
    const ahora = new Date('2026-03-31T12:00:00Z');
    const [ini, fin] = rangoUltimosDias(30, ahora);
    assert.equal(fechaIso(ini), '2026-03-01');
    assert.equal(fechaIso(fin), '2026-03-31');
    assert.equal(fechaIso(ahora), '2026-03-31');
});

test('etiquetasYSerie arma etiquetas y cantidades en orden', () => {
    const r = etiquetasYSerie([{ asignado: 'Ana', cantidad: 3 }, { asignado: 'Beto', cantidad: 1 }]);
    assert.deepEqual(r, { labels: ['Ana', 'Beto'], series: [3, 1] });
});

test('etiquetasYSerie devuelve null sin filas', () => {
    assert.equal(etiquetasYSerie([]), null);
    assert.equal(etiquetasYSerie(undefined), null);
});
