// node tests/js/marketingUtilidades.test.mjs
// Marketing: insignias de score/estado de lead y formato de fechas de la línea de actividad.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { valorScore, nivelScore, tonoScore, iconoActividad, tonoActividad, ICONOS_ACTIVIDAD }
    from '../../resources/js/components/module/marketing/kit/utilidades.js';
import { etiquetaEstadoLead, tonoEstadoLead, ESTADOS_LEAD, formatoFecha, formatoDia }
    from '../../resources/js/components/module/marketing/kit/formato.js';

test('score: límites de nivel y tono', () => {
    assert.equal(nivelScore(61), 'alto');
    assert.equal(nivelScore(60), 'medio');
    assert.equal(nivelScore(31), 'medio');
    assert.equal(nivelScore(30), 'bajo');
    assert.equal(tonoScore(90), 'activo');
    assert.equal(tonoScore(45), 'inactivo');
    assert.equal(tonoScore(0), 'bloqueado');
});

test('score: valores no numéricos valen 0', () => {
    assert.equal(valorScore(undefined), 0 );
    assert.equal(valorScore('abc'), 0);
    assert.equal(valorScore('75'), 75);
    assert.equal(tonoScore('abc'), 'bloqueado');
});

test('estado de lead: etiqueta y tono, con respaldo', () => {
    for (const e of ESTADOS_LEAD) {
        assert.equal(etiquetaEstadoLead(e.value), e.label);
        assert.equal(tonoEstadoLead(e.value), e.tono);
    }
    assert.equal(etiquetaEstadoLead('won'), 'Ganado');
    assert.equal(tonoEstadoLead('lost'), 'peligro');
    assert.equal(etiquetaEstadoLead('raro'), 'raro');
    assert.equal(tonoEstadoLead('raro'), 'neutro');
    assert.equal(etiquetaEstadoLead(null), '—');
});

test('actividad: icono y tono con respaldo', () => {
    for (const k of Object.keys(ICONOS_ACTIVIDAD)) assert.ok(iconoActividad(k));
    assert.equal(iconoActividad('call'), 'call');
    assert.equal(iconoActividad('nada'), 'circle');
    assert.equal(tonoActividad('lost'), 'peligro');
    assert.equal(tonoActividad('note'), 'neutro');
});

test('fechas de la línea de actividad', () => {
    assert.equal(formatoFecha(null), '—');
    assert.equal(formatoFecha('no es fecha'), '—');
    // 16:00 UTC = 10:00 en Ciudad de México (UTC-6, sin horario de verano)
    const f = formatoFecha('2026-11-12T16:00:00Z', { conHora: true });
    assert.match(f, /12 nov 2026/);
    assert.match(f, /10:00/);
    assert.doesNotMatch(formatoFecha('2026-11-12T16:00:00Z'), /10:00/);
    assert.equal(formatoDia('2026-11-01'), '1 nov 2026');
});
