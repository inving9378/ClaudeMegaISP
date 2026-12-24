// node --test tests/js/mapaRedDualOdfMarcas.test.mjs
// #3151: marcas A/B del par dual en los puertos del ODF (Frente y Atrás).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { marcasDualOdf, marcaDualEnCara } from '../../resources/js/components/module/mapared/helper/conexionDual.js';

const PUERTO = 'App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort';

const conexion = (id, from, to, lado, extra = {}) => ({
    id, from_type: PUERTO, from_id: from, to_type: PUERTO, to_id: to,
    data: { dual: { par: 'par-1', lado } }, color: '#111111', ...extra,
});

/** ODF con puertos 1 y 2: frontales `in`, traseros `out`. */
const odf = (id, base, type = 'organizer') => ({
    id, type, ports: [
        { id: base + 1, name: '1', type: 'in' }, { id: base + 2, name: '2', type: 'in' },
        { id: base + 11, name: '1', type: 'out' }, { id: base + 12, name: '2', type: 'out' },
    ],
});

test('par A/B en el mismo ODF', () => {
    const marcas = marcasDualOdf([conexion(1, 10, 101, 'A'), conexion(2, 10, 102, 'B')]);
    assert.equal(marcas.size, 2);
    assert.deepEqual(marcas.get(101), { lado: 'A', par: 'par-1', puertoEquipoId: 10, conexionId: 1, color: '#111111' });
    assert.equal(marcas.get(102).lado, 'B');
});

test('una conexión sin data.dual se ignora', () => {
    const marcas = marcasDualOdf([conexion(1, 10, 101, 'A', { data: null }), conexion(2, 11, 102, 'B', { data: {} })]);
    assert.equal(marcas.size, 0);
});

test('extremos invertidos (from/to): el puerto del ODF es el que no comparten las dos filas', () => {
    for (const filas of [
        [conexion(1, 101, 10, 'A'), conexion(2, 102, 10, 'B')],
        [conexion(1, 101, 10, 'A'), conexion(2, 10, 102, 'B')],
    ]) {
        const marcas = marcasDualOdf(filas);
        assert.deepEqual([...marcas.keys()].sort(), [101, 102]);
        assert.equal(marcas.get(101).puertoEquipoId, 10);
        assert.equal(marcas.get(102).puertoEquipoId, 10);
    }
});

test('un solo lado conectado: vale from = SFP, to = ODF', () => {
    const marcas = marcasDualOdf([conexion(1, 10, 102, 'B')]);
    assert.deepEqual([...marcas.keys()], [102]);
});

test('ids como texto y como número', () => {
    const marcas = marcasDualOdf([conexion('1', '10', '101', 'A'), conexion(2, 10, 102, 'B')]);
    assert.equal(marcas.get(101).puertoEquipoId, 10);
    assert.equal(marcas.get(101).conexionId, 1);
    assert.equal(marcaDualEnCara(odf(5, 100), { id: '101', name: '1', type: 'in' }, marcas).lado, 'A');
    assert.equal(marcaDualEnCara(odf(5, 100), { id: '111', name: '1', type: 'out' }, marcas).lado, 'A');
});

test('el puerto trasero del mismo número hereda la marca', () => {
    const marcas = marcasDualOdf([conexion(1, 10, 101, 'A'), conexion(2, 10, 102, 'B')]);
    for (const type of ['organizer', 'odf']) {
        const equipo = odf(5, 100, type);
        assert.equal(marcaDualEnCara(equipo, equipo.ports[2], marcas).lado, 'A');
        assert.equal(marcaDualEnCara(equipo, equipo.ports[3], marcas).lado, 'B');
    }
});

test('con `vista` declarada el trasero también hereda', () => {
    const equipo = { id: 5, type: 'odf', ports: [{ id: 101, name: 'P1', vista: 'frente' }, { id: 111, name: 'P1', vista: 'atras' }] };
    const marcas = marcasDualOdf([conexion(1, 10, 101, 'A')]);
    assert.equal(marcaDualEnCara(equipo, equipo.ports[1], marcas).lado, 'A');
});

test('un puerto de otro ODF con el mismo número NO hereda', () => {
    const marcas = marcasDualOdf([conexion(1, 10, 101, 'A'), conexion(2, 10, 102, 'B')]);
    const otro = odf(6, 200);
    for (const p of otro.ports) assert.equal(marcaDualEnCara(otro, p, marcas), null);
});

test('color de la conexión y, si falta, del pulido del extremo ODF', () => {
    const sin = { color: null, conector_a: 'LC/APC', conector_b: 'SC/UPC' };
    assert.equal(marcasDualOdf([conexion(1, 10, 101, 'A')]).get(101).color, '#111111');
    assert.equal(marcasDualOdf([conexion(1, 10, 101, 'A', sin)]).get(101).color, '#1e88e5');
    const invertidas = [conexion(1, 101, 10, 'A', sin), conexion(2, 102, 10, 'B', sin)];
    assert.equal(marcasDualOdf(invertidas).get(101).color, '#2e9e44');
});
