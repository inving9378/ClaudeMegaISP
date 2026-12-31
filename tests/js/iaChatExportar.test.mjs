// node --test tests/js/iaChatExportar.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { textoMensaje, conversacionATexto, nombreArchivoConversacion } from '../../resources/js/helpers/iaChatExportar.js';

const ahora = new Date(2026, 11, 30, 10, 5);

test('textoMensaje recorta y tolera vacíos', () => {
    assert.equal(textoMensaje({ content: '  hola ' }), 'hola');
    assert.equal(textoMensaje(null), '');
});

test('la conversación sale en texto plano con quién habló y los archivos nombrados', () => {
    const t = conversacionATexto([
        { role: 'user', content: 'Revisa esto', adjuntos: [{ nombre: 'lista.xlsx' }], timestamp: new Date(2026, 11, 30, 10, 1) },
        { role: 'assistant', content: 'Listo', timestamp: new Date(2026, 11, 30, 10, 2) },
        { role: 'assistant', content: '   ' },
    ], ahora);
    assert.match(t, /^Conversación con JARVIS — 2026-12-30 10:05/);
    assert.match(t, /Tú \(2026-12-30 10:01\):\n\[Archivos: lista\.xlsx\]\nRevisa esto/);
    assert.match(t, /JARVIS \(2026-12-30 10:02\):\nListo/);
    assert.equal((t.match(/JARVIS \(/g) || []).length, 1);
});

test('nombre del archivo con fecha', () => {
    assert.equal(nombreArchivoConversacion(ahora), 'conversacion-jarvis-2026-12-30_1005.txt');
});
