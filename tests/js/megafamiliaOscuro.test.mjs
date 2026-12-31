// node --test tests/js/megafamiliaOscuro.test.mjs
// Modo oscuro de MegaFamilia: cada selector de sus .vue con fondo #fff fijo necesita su regla
// [data-layout-mode="dark"] en dark_mode.scss (mismo patrón que badgesOscuro.test.mjs).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';

const dirVue = new URL('../../resources/js/components/module/megafamilia/', import.meta.url);
const scss = readFileSync(new URL('../../resources/sass/base/dark_mode/dark_mode.scss', import.meta.url), 'utf8');

// Selectores (clase simple o compuesta final) cuya regla pone background: #fff (o #ffffff) liso.
function selectoresBlancos() {
    const out = new Map();
    for (const f of readdirSync(dirVue).filter((n) => n.endsWith('.vue'))) {
        const src = readFileSync(new URL(f, dirVue), 'utf8');
        for (const estilo of src.matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)) {
            for (const r of estilo[1].matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
                if (!/background(-color)?\s*:\s*#(fff|ffffff)\s*(;|!important|$)/i.test(r[2])) continue;
                for (const sel of r[1].split(',')) {
                    const clase = sel.trim().match(/\.([\w-]+)\s*$/);
                    if (clase) out.set(clase[1], f);
                }
            }
        }
    }
    return out;
}

test('hay selectores con fondo #fff que revisar', () => {
    assert.ok(selectoresBlancos().size > 0);
});

test('cada selector con #fff de MegaFamilia tiene su regla en modo oscuro', () => {
    for (const [clase, archivo] of selectoresBlancos()) {
        const re = new RegExp(`\\[data-layout-mode="dark"\\][^{,]*\\.${clase}\\b[^{]*\\{`);
        assert.match(scss, re, `.${clase} (${archivo}) no tiene regla [data-layout-mode="dark"]`);
    }
});
