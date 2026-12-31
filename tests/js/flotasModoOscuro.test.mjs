// node --test tests/js/flotasModoOscuro.test.mjs
// Flotas en modo oscuro (#3618): toda clase .flt-* con fondo claro fijo tiene su regla en panel (dark y alto-contraste)
// y en portal dentro de flotas-oscuro.css, y todo .vue que la usa importa ese archivo.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';

const dir = new URL('../../resources/js/components/module/flotas/', import.meta.url);
const archivos = readdirSync(dir).filter((f) => /\.(vue|css)$/.test(f) && f !== 'flotas-oscuro.css');
const claros = new Set(['#fff', '#f9fafb', '#f3f4f6', '#f8fafc', '#eff6ff', '#fef2f2', '#fffbeb', '#f0fdf4', '#dbeafe', '#fee2e2', '#dcfce7', '#e0f2fe', '#fef3c7']);
const texto = Object.fromEntries(archivos.map((f) => [f, readFileSync(new URL(f, dir), 'utf8')]));
const oscuro = readFileSync(new URL('flotas-oscuro.css', dir), 'utf8');

const clases = new Set();
for (const t of Object.values(texto)) {
    for (const m of t.matchAll(/^\s*\.(flt-[\w-]+(?:\.[\w-]+)?)\s*\{([^}]*)\}/gm)) {
        const b = m[2].match(/background:\s*(#[0-9a-fA-F]{3,6})/);
        if (b && claros.has(b[1].toLowerCase())) clases.add(m[1]);
    }
}

test('hay clases claras que cubrir', () => assert.ok(clases.size > 20));

test('cada clase clara tiene regla en panel (dark, alto contraste) y portal', () => {
    for (const c of clases) {
        for (const pre of ['body[data-layout-mode="dark"] ', 'body[data-layout-mode="alto-contraste"] ', 'html.dark #portal-flotas-app ']) {
            assert.ok(oscuro.includes(`${pre}.${c} {`), `falta ${pre}.${c}`);
        }
    }
});

test('todo .vue que usa una de esas clases importa flotas-oscuro.css', () => {
    for (const [f, t] of Object.entries(texto)) {
        if (!f.endsWith('.vue')) continue;
        const usa = [...clases].some((c) => new RegExp(`(?<![\\w-])${c.split('.')[0]}(?![\\w-])`).test(t));
        if (usa) assert.match(t, /import '\.\/flotas-oscuro\.css'/, `${f} no lo importa`);
    }
});
