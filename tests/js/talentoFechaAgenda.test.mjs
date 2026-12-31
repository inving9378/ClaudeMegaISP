// Talento › día agendado de una orden (#3811). Correr: node --test tests/js/talentoFechaAgenda.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const js = readFileSync(new URL('../../resources/js/components/module/talento/fechaAgenda.js', import.meta.url), 'utf8');
const { fechaAgenda } = await import(`data:text/javascript;base64,${Buffer.from(js).toString('base64')}`);
const soloDia = (f) => f.toLocaleDateString('es-MX', { dateStyle: 'short' });
const conHora = (f) => f.toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' });

test('entrada vacía o inválida da raya', () => {
    for (const v of [null, undefined, '', 0, 'no es fecha', '2026-13-45 99:99:99']) assert.equal(fechaAgenda(v), '—');
    assert.equal(fechaAgenda(new Date('x')), '—');
});

test('medianoche se muestra como el día solo, sin hora', () => {
    const r = fechaAgenda('2026-03-02 00:00:00');
    assert.equal(r, soloDia(new Date(2026, 2, 2)));
    assert.doesNotMatch(r, /:/);
});

test('con hora distinta de medianoche se muestra día y hora', () => {
    assert.equal(fechaAgenda('2026-03-02 09:30:00'), conHora(new Date(2026, 2, 2, 9, 30)));
    assert.match(fechaAgenda('2026-03-02 09:30:00'), /:/);
    // Un minuto después de medianoche ya cuenta como hora.
    assert.equal(fechaAgenda('2026-03-02 00:01:00'), conHora(new Date(2026, 2, 2, 0, 1)));
});

test('límites de semana y de año', () => {
    // Domingo → lunes, y fin de año.
    assert.equal(fechaAgenda('2026-03-01 23:59:00'), conHora(new Date(2026, 2, 1, 23, 59)));
    assert.equal(fechaAgenda('2026-03-02 00:00:00'), soloDia(new Date(2026, 2, 2)));
    assert.equal(fechaAgenda('2026-12-31 23:59:00'), conHora(new Date(2026, 11, 31, 23, 59)));
    assert.equal(fechaAgenda('2027-01-01 00:00:00'), soloDia(new Date(2027, 0, 1)));
});

test('cambio de horario: la hora local se respeta, no se desplaza', () => {
    // Fechas de cambio de horario en EE. UU./Europa; en cualquier zona la hora escrita es la que se lee.
    for (const [s, f] of [['2026-03-08 12:00:00', new Date(2026, 2, 8, 12)], ['2026-10-25 12:00:00', new Date(2026, 9, 25, 12)], ['2026-11-01 12:00:00', new Date(2026, 10, 1, 12)]]) {
        assert.equal(fechaAgenda(s), conHora(f));
    }
});

test('acepta objetos Date y la forma con T', () => {
    assert.equal(fechaAgenda(new Date(2026, 5, 10, 14, 5)), conHora(new Date(2026, 5, 10, 14, 5)));
    assert.equal(fechaAgenda('2026-06-10T14:05:00'), conHora(new Date(2026, 5, 10, 14, 5)));
});
