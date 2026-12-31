// node --test tests/js/iaChatColores.test.mjs
// JARVIS (IaChatFloat.vue): los morados/índigos salen de las variables del tema (--mn-*),
// el hex solo vive como respaldo dentro de var(); y el modo oscuro cubre panel, mensajes y entrada.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const vue = readFileSync(new URL('../../resources/js/components/ia/IaChatFloat.vue', import.meta.url), 'utf8');
const css = vue.slice(vue.indexOf('<style'));

// Familias índigo/violeta de Tailwind (sin tocar las neutras, verdes, rojos ni ámbar).
const MORADOS = ['6366f1', '8b5cf6', '4f46e5', '4338ca', 'e0e7ff', 'c7d2fe', 'c4b5fd', '6d28d9', 'ede9fe', 'a78bfa', '7c3aed'];

test('ningún morado en hex queda fuera de un var(--mn-…, respaldo)', () => {
    // quita los respaldos legítimos y revisa lo que sobre
    const sinRespaldos = css.replace(/var\(--mn-[\w-]+,\s*#[0-9a-fA-F]{3,8}\)/g, '');
    for (const h of MORADOS) {
        // .ia-t-video es el tipo "video" (semántico), se permite su par fijo en claro
        const resto = sinRespaldos.replace(/\.ia-t-video\{[^}]*\}/g, '');
        assert.ok(!new RegExp('#' + h + '\\b', 'i').test(resto), `#${h} escrito a mano fuera de var()`);
    }
});

test('los rgba del color principal usan --mn-principal-rgb', () => {
    assert.doesNotMatch(css, /rgba\(\s*99\s*,\s*102\s*,\s*241/);
});

test('el modo oscuro cubre panel, mensajes, entrada y confirmación', () => {
    for (const sel of ['.ia-chat-panel', '.ia-msg-ai .ia-msg-text', '.ia-input', '.ia-input-area', '.ia-confirm', '.ia-chip', '.ia-file']) {
        const esc = sel.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        assert.match(css, new RegExp('\\[data-layout-mode=dark\\] ' + esc), `falta override oscuro de ${sel}`);
    }
});
