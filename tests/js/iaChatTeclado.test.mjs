// node --test tests/js/iaChatTeclado.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { decidirTecla } from '../../resources/js/helpers/iaChatEstado.js';

test('Esc cierra el panel', () => assert.equal(decidirTecla({ key: 'Escape' }), 'cerrar'));
test('Enter envía', () => assert.equal(decidirTecla({ key: 'Enter' }), 'enviar'));
test('Shift+Enter deja el salto de línea', () => assert.equal(decidirTecla({ key: 'Enter', shiftKey: true }), 'salto'));
test('Enter durante composición no envía', () => assert.equal(decidirTecla({ key: 'Enter', isComposing: true }), 'nada'));
test('otras teclas y vacío no hacen nada', () => {
    assert.equal(decidirTecla({ key: 'a' }), 'nada');
    assert.equal(decidirTecla(null), 'nada');
});
