// node --test tests/js/warroomUtils.test.mjs
// Funciones puras del tablero de KPIs (warroom): variación vs. período anterior, formato y cronómetro.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    pctChange, deltaStr, deltaDir, formatCurrency, formatNumber, transformWeeklySeries,
} from '../../resources/js/components/module/warroom/utils.js';
import { useMeeting } from '../../resources/js/components/module/warroom/composables/useMeeting.js';

const norm = (s) => s.replace(/\u00a0/g, ' ');

test('pctChange calcula la variación y devuelve null sin base', () => {
    assert.equal(pctChange(150, 100), 50);
    assert.equal(pctChange(50, 100), -50);
    assert.equal(pctChange(10, -10), 200);
    assert.equal(pctChange(10, 0), null);
    assert.equal(pctChange(10, null), null);
    assert.equal(pctChange(10, undefined), null);
});

test('deltaStr y deltaDir', () => {
    assert.equal(deltaStr(110, 100), '+10.0%');
    assert.equal(deltaStr(90, 100), '-10.0%');
    assert.equal(deltaStr(100, 100), '+0.0%');
    assert.equal(deltaStr(5, 0), null);
    assert.equal(deltaDir(110, 100), 'up');
    assert.equal(deltaDir(100, 100), 'up');
    assert.equal(deltaDir(90, 100), 'down');
    assert.equal(deltaDir(5, 0), 'neutral');
});

test('formatCurrency y formatNumber', () => {
    assert.equal(formatCurrency(null), null);
    assert.equal(formatCurrency(undefined), null);
    assert.equal(norm(formatCurrency(1234.56)), '$1,235');
    assert.equal(norm(formatCurrency(0)), '$0');
    assert.equal(formatNumber(null), null);
    assert.equal(formatNumber(1234567), '1,234,567');
    assert.equal(formatNumber(0), '0');
});

test('transformWeeklySeries convierte periodos a etiquetas en español', () => {
    assert.deepEqual(transformWeeklySeries(null), { labels: [], series: [] });
    assert.deepEqual(transformWeeklySeries({ series: [] }), { labels: [], series: [] });
    const r = transformWeeklySeries({
        labels: ['Sem 1', 'Sem 2'],
        series: [{ period: '2026-06', data: [1, 2] }, { period: '', data: [3] }, { period: '2026-12' }, {}],
    });
    assert.deepEqual(r.labels, ['Sem 1', 'Sem 2']);
    assert.deepEqual(r.series, [
        { nombre: 'Jun 2026', datos: [1, 2] },
        { nombre: '', datos: [3] },
        { nombre: 'Dic 2026', datos: [] },
        { nombre: '?', datos: [] },
    ]);
});

test('cronómetro de la junta: formatTime mm:ss', () => {
    const { formatTime } = useMeeting();
    assert.equal(formatTime(0), '00:00');
    assert.equal(formatTime(5), '00:05');
    assert.equal(formatTime(65), '01:05');
    assert.equal(formatTime(3600), '60:00');
});
