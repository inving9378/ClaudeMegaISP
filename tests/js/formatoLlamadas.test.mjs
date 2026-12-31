// node --test tests/js/formatoLlamadas.test.mjs
// #4188 (punto 2 de #3945): funciones puras del Dashboard de llamadas y de KPIs de VoIP.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import * as f from '../../resources/js/components/module/voip/formatoLlamadas.js';

test('duracion: m:ss, h:mm:ss y vacío', () => {
    assert.equal(f.duracion(null), '—');
    assert.equal(f.duracion(undefined), '—');
    assert.equal(f.duracion(0), '0:00');
    assert.equal(f.duracion(65), '1:05');
    assert.equal(f.duracion(59.6), '1:00');
    assert.equal(f.duracion(3600), '1:00:00');
    assert.equal(f.duracion(3725), '1:02:05');
});

test('duracionMinutos: sin horas', () => {
    assert.equal(f.duracionMinutos(null), '—');
    assert.equal(f.duracionMinutos(125), '2:05');
    assert.equal(f.duracionMinutos(3725), '62:05');
});

test('fechas', () => {
    assert.equal(f.fechaCorta('2026-12-30'), '30/12');
    assert.equal(f.fechaCorta(''), '');
    assert.equal(f.fechaHora('2026-12-30 14:05:59'), '30/12/2026 14:05');
    assert.equal(f.fechaHora('2026-12-30'), '30/12/2026 ');
    assert.equal(f.fechaHora(null), '');
    assert.equal(f.soloFecha('2026-12-30 14:05:59'), '30/12/2026');
    assert.equal(f.soloHora('2026-12-30 14:05:59'), '14:05');
    assert.equal(f.soloHora(null), '');
});

test('isoLocal usa la fecha local, no la UTC', () => {
    assert.equal(f.isoLocal(new Date(2026, 11, 30, 23, 59)), '2026-12-30');
    assert.equal(f.isoLocal(new Date(2026, 0, 1, 0, 1)), '2026-01-01');
});

test('formatoNumero agrupa 10 dígitos y deja lo demás', () => {
    assert.equal(f.formatoNumero('5512345678'), '55 1234 5678');
    assert.equal(f.formatoNumero('(55) 1234-5678'), '55 1234 5678');
    assert.equal(f.formatoNumero('1001'), '1001');
    assert.equal(f.formatoNumero(''), '—');
    assert.equal(f.formatoNumero(null), '—');
});

test('iconos y nombres con valor desconocido', () => {
    assert.equal(f.iconoDireccion('entrante'), 'fa-arrow-down');
    assert.equal(f.iconoDireccion('x'), 'fa-phone');
    assert.equal(f.nombreDireccion('campana'), 'Campaña');
    assert.equal(f.nombreDireccion('x'), 'x');
    assert.equal(f.iconoEstado('asistente'), 'fa-robot');
    assert.equal(f.iconoEstado('x'), 'fa-minus');
    assert.equal(f.nombreEstado('no_atendida'), 'No atendida');
    assert.equal(f.nombreEstado('x'), 'x');
});

test('nombreTrabajador quita la extensión; iniciales', () => {
    assert.equal(f.nombreTrabajador({ trabajador: 'Ana Pérez (1001)' }), 'Ana Pérez');
    assert.equal(f.nombreTrabajador({ trabajador: 'Ana' }), 'Ana');
    assert.equal(f.nombreTrabajador({}), '');
    assert.equal(f.iniciales('ana perez lopez'), 'AP');
    assert.equal(f.iniciales('Ana'), 'A');
    assert.equal(f.iniciales('  '), '?');
    assert.equal(f.iniciales(null), '?');
});
