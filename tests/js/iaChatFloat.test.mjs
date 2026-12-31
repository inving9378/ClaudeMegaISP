// node --test tests/js/iaChatFloat.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    tipoDe, extension, peso, icono, fmt, errorDeArchivo, recortarAdjuntos, contextoDe,
    armarMensajeUsuario, mensajeDeAccion, accionPendiente, estaSubiendo, textoCabecera,
} from '../../resources/js/helpers/iaChatEstado.js';

const limites = { max_mb: 100, max_mb_hoja: 40 };

test('tipo y extensión por nombre', () => {
    assert.equal(extension('Foto.JPG'), 'jpg');
    assert.equal(tipoDe('a.xlsx'), 'hoja');
    assert.equal(tipoDe('a.mp3'), 'audio');
    assert.equal(tipoDe('a.exe'), null);
});

test('peso e icono', () => {
    assert.equal(peso(500), '500 B');
    assert.equal(peso(2048), '2 KB');
    assert.equal(peso(1572864), '1.5 MB');
    assert.equal(peso(null), '');
    assert.equal(icono('hoja', 'x.csv'), 'fa-file-csv');
    assert.equal(icono('documento', 'x.docx'), 'fa-file-word');
    assert.equal(icono(null, 'x'), 'fa-file-alt');
});

test('fmt escapa HTML y arma listas, tablas y enlaces internos', () => {
    assert.equal(fmt(''), '');
    assert.match(fmt('<script>x</script>'), /&lt;script&gt;/);
    assert.match(fmt('- uno\n- dos'), /<ul><li>uno<\/li><li>dos<\/li><\/ul>/);
    assert.match(fmt('| a | b |\n|---|---|\n| 1 | x |'), /<th class="is-num">|<th>a<\/th>/);
    assert.match(fmt('[ver](/clientes)'), /<a class="ia-link" href="\/clientes">ver<\/a>/);
    assert.doesNotMatch(fmt('[x](http://malo.test)'), /<a /);
    assert.match(fmt('[f](/ia/asistente/adjuntos/3/descargar)'), /ia-download/);
});

test('recorte de adjuntos al tope por mensaje', () => {
    assert.deepEqual(recortarAdjuntos([1, 2, 3], 0, 10), { aceptados: [1, 2, 3], sobran: 0 });
    assert.deepEqual(recortarAdjuntos([1, 2, 3], 9, 10), { aceptados: [1], sobran: 2 });
    assert.deepEqual(recortarAdjuntos([1], 10, 10), { aceptados: [], sobran: 1 });
});

test('validación de archivo', () => {
    assert.equal(errorDeArchivo({ name: 'a.pdf', size: 10 }, limites), null);
    assert.match(errorDeArchivo({ name: 'a.exe', size: 10 }, limites), /tipo de archivo/);
    assert.match(errorDeArchivo({ name: 'a.pdf', size: 0 }, limites), /vacío/);
    assert.equal(errorDeArchivo({ name: 'a.xlsx', size: 41 * 1048576 }, limites), 'Pesa más de 40 MB');
    assert.equal(errorDeArchivo({ name: 'a.pdf', size: 41 * 1048576 }, limites), null);
});

test('el contexto no lleva el término de búsqueda', () => {
    assert.equal(contextoDe('/clientes', '?search=juan&page=2'), '/clientes?page=2');
    assert.equal(contextoDe('/clientes', '?search=juan'), '/clientes');
    assert.equal(contextoDe('/x', ''), '/x');
});

test('armado de mensajes y estado esperando confirmación', () => {
    const t = new Date(0);
    assert.deepEqual(armarMensajeUsuario('hola', [{ id: 1 }], t), { role: 'user', content: 'hola', adjuntos: [{ id: 1 }], timestamp: t });
    assert.equal(mensajeDeAccion('confirmar', t).content, 'Sí, hazlo');
    assert.equal(mensajeDeAccion('cancelar', t).content, 'Cancelar');
    assert.deepEqual(accionPendiente({ accion_pendiente: { id: 5 } }), { id: 5 });
    assert.equal(accionPendiente({}), null);
    assert.equal(accionPendiente(undefined), null);
});

test('estado de subida y cabecera', () => {
    assert.equal(estaSubiendo([{ estado: 'listo' }]), false);
    assert.equal(estaSubiendo([{ estado: 'listo' }, { estado: 'leyendo' }]), true);
    assert.equal(textoCabecera(true, true), 'Pensando…');
    assert.equal(textoCabecera(false, true), 'Recibiendo archivos…');
    assert.equal(textoCabecera(false, false), 'En línea');
});
