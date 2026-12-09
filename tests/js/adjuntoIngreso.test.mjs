import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const fuente = readFileSync(new URL('../../resources/js/components/module/inventory/ficha_articulo/helper/adjuntoIngreso.js', import.meta.url), 'utf8');
const { errorAdjunto, iconoAdjunto, tamanoKb, ADJUNTO_MAX_BYTES } = await import(`data:text/javascript,${encodeURIComponent(fuente)}`);

test('acepta PDF, JPG y PNG de hasta 10 MB', () => {
    assert.equal(errorAdjunto({ name: 'nota.pdf', type: 'application/pdf', size: 1000 }), '');
    assert.equal(errorAdjunto({ name: 'foto.jpg', type: 'image/jpeg', size: ADJUNTO_MAX_BYTES }), '');
    assert.equal(errorAdjunto({ name: 'foto.png', type: 'image/png', size: 10 }), '');
    assert.equal(errorAdjunto(null), '');
});

test('rechaza otro tipo y más de 10 MB', () => {
    assert.match(errorAdjunto({ name: 'hoja.xlsx', type: 'application/vnd.ms-excel', size: 10 }), /PDF, JPG o PNG/);
    assert.match(errorAdjunto({ name: 'gif.gif', type: '', size: 10 }), /PDF, JPG o PNG/);
    assert.match(errorAdjunto({ name: 'nota.pdf', type: 'application/pdf', size: ADJUNTO_MAX_BYTES + 1 }), /10 MB/);
});

test('icono y tamaño', () => {
    assert.equal(iconoAdjunto('application/pdf'), 'far fa-file-pdf');
    assert.equal(iconoAdjunto('image/jpeg'), 'far fa-file-image');
    assert.equal(tamanoKb(2048), '2 KB');
    assert.equal(tamanoKb(10), '1 KB');
});
