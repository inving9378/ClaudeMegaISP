// node --test tests/js/erroresFormularioCampana.test.mjs
// Cuando guardar una campaña no pasa, el pie del diálogo dice por qué y la pantalla lleva al campo
// (resources/js/components/module/cobranza/erroresFormulario.js). 9-dic: editar un borrador de antes
// del 4-dic (periodo «rango» sin fecha fin) no guardaba nada y el aviso quedaba fuera de la vista.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { primerMensaje, primerElementoConError, llevarAlError } from '../../resources/js/components/module/cobranza/erroresFormulario.js';

test('primerMensaje: el 422 de Laravel ({ campo: [mensajes] })', () => {
    assert.equal(primerMensaje({ fecha_fin: ['Elige hasta qué día llama (o elige «Diario»).'] }), 'Elige hasta qué día llama (o elige «Diario»).');
    assert.equal(primerMensaje({ nombre: ['Falta el nombre.'], notas: ['Escribe la nota.'] }), 'Falta el nombre.');
});

test('primerMensaje: el aviso propio de la pantalla y los vacíos', () => {
    assert.equal(primerMensaje({ general: ['Elige a qué grupo o extensión pasa cada tecla del conmutador.'] }), 'Elige a qué grupo o extensión pasa cada tecla del conmutador.');
    assert.equal(primerMensaje({ estado: 'La campaña cambió de estado.' }), 'La campaña cambió de estado.');
    assert.equal(primerMensaje({ a: [], b: ['  '], c: ['Sí este.'] }), 'Sí este.');
    assert.equal(primerMensaje({}), '');
    assert.equal(primerMensaje(null), '');
    assert.equal(primerMensaje(undefined), '');
    assert.equal(primerMensaje('texto'), '');
});

// Una raíz de mentiras: cada selector devuelve lo que haya en el mapa (como querySelector: el primero o null).
function raizCon(mapa) {
    return { querySelector: sel => mapa[sel] || null };
}

test('primerElementoConError: primero el campo marcado, luego el aviso general, luego cualquier error', () => {
    const campo = { id: 'cp-n-hasta' }, aviso = { id: 'aviso' }, rojo = { id: 'rojo' };
    assert.equal(primerElementoConError(raizCon({ '[aria-invalid="true"]': campo, '.cp-aviso--error': aviso, '.cp-error': rojo })), campo);
    assert.equal(primerElementoConError(raizCon({ '.cp-aviso--error': aviso, '.cp-error': rojo })), aviso);
    assert.equal(primerElementoConError(raizCon({ '.cp-error': rojo })), rojo);
    assert.equal(primerElementoConError(raizCon({})), null);
    assert.equal(primerElementoConError(null), null);
    assert.equal(primerElementoConError({}), null);
});

function elemento(etiqueta) {
    const hechos = [];
    return {
        hechos,
        matches: sel => sel.split(',').map(s => s.trim()).includes(etiqueta),
        scrollIntoView: opciones => hechos.push(['scroll', opciones]),
        focus: opciones => hechos.push(['focus', opciones]),
    };
}

test('llevarAlError: lo pone a la vista y, si es un campo, le pone el cursor sin volver a mover la vista', () => {
    const input = elemento('input');
    assert.equal(llevarAlError(raizCon({ '[aria-invalid="true"]': input })), input);
    assert.deepEqual(input.hechos, [['scroll', { block: 'center', behavior: 'smooth' }], ['focus', { preventScroll: true }]]);

    const select = elemento('select');
    llevarAlError(raizCon({ '[aria-invalid="true"]': select }), { suave: false });
    assert.deepEqual(select.hechos[0], ['scroll', { block: 'center', behavior: 'auto' }]);
});

test('llevarAlError: un aviso en texto solo se pone a la vista; sin errores no hace nada', () => {
    const p = elemento('p');
    assert.equal(llevarAlError(raizCon({ '.cp-error': p })), p);
    assert.deepEqual(p.hechos, [['scroll', { block: 'center', behavior: 'smooth' }]]);
    assert.equal(llevarAlError(raizCon({})), null);
});
