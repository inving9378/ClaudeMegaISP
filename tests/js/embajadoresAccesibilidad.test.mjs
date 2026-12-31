// node --test tests/js/embajadoresAccesibilidad.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const base = 'resources/js/components/module/embajadores/';
const archivos = ['EmbajadoresClientes.vue', 'EmbajadoresClientTab.vue', 'EmbajadoresArbol.vue'];

for (const archivo of archivos) {
    test(`${archivo}: todo botón de solo ícono o ✕ tiene aria-label`, () => {
        const src = readFileSync(base + archivo, 'utf8');
        const botones = [...src.matchAll(/<button\b([^>]*)>([\s\S]*?)<\/button>/g)];
        let revisados = 0;
        for (const [, attrs, cuerpo] of botones) {
            const sinIconos = cuerpo.replace(/<(i|span)\b[^>]*>(<\/(i|span)>)?/g, m => m.startsWith('<span') ? '✕' : '')
                .replace(/<\/span>/g, '').trim();
            const soloIcono = /^<i\b[^>]*>\s*<\/i>$/.test(cuerpo.trim()) || sinIconos === '' || sinIconos === '✕' || cuerpo.trim() === '✕';
            if (!soloIcono) continue;
            revisados++;
            assert.match(attrs, /aria-label=|:aria-label=/, `botón sin aria-label: ${attrs.trim().slice(0, 80)}`);
        }
        assert.ok(revisados > 0, 'no se encontró ningún botón de solo ícono');
    });
}

test('el árbol declara aria-expanded', () => {
    assert.match(readFileSync(base + 'EmbajadoresArbol.vue', 'utf8'), /:aria-expanded=/);
});
