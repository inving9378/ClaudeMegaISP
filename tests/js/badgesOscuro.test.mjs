// node --test tests/js/badgesOscuro.test.mjs
// Modo oscuro: la línea de color de las etiquetas (verde, ámbar, rojo) le tiene que ganar a la gris.
// La regla gris con sus 7 :not() sueltos pesaba (0,9,0) y las de color (0,3,0): todas salían grises.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const scss = readFileSync(new URL('../../resources/sass/base/dark_mode/dark_mode.scss', import.meta.url), 'utf8');

// Especificidad (b = clases, atributos y pseudoclases) de un selector simple de este archivo.
// :where() no cuenta; :not() cuenta lo de adentro.
function clases(sel) {
    const sinWhere = sel.replace(/:where\((?:[^()]|\([^()]*\))*\)/g, '');
    const nots = [...sinWhere.matchAll(/:not\(([^()]*)\)/g)].map((m) => m[1]);
    const fuera = sinWhere.replace(/:not\([^()]*\)/g, '');
    const cuenta = (t) => (t.match(/\.[\w-]+|\[[^\]]+\]|:(?!not)[\w-]+/g) || []).length;
    return cuenta(fuera) + nots.reduce((a, n) => a + cuenta(n), 0);
}

test('la regla gris de .badge no sube la especificidad con sus exclusiones', () => {
    const gris = scss.match(/^\[data-layout-mode="dark"\] \.badge[^{]*\{[^}]*#B0B0B0/m);
    assert.ok(gris, 'no se encontró la regla gris');
    const selector = gris[0].split('{')[0].trim();
    assert.match(selector, /:where\(/);
    for (const variante of ['success', 'warning', 'danger']) {
        const color = scss.match(new RegExp(`^(\\[data-layout-mode="dark"\\] \\.badge\\.bg-${variante})\\s*\\{`, 'm'));
        assert.ok(color, `no está la regla de color ${variante}`);
        assert.ok(clases(color[1]) > clases(selector), `${variante}: ${clases(color[1])} no le gana a ${clases(selector)}`);
    }
});

test('siguen excluidas las pastillas de Vendedores y el encabezado', () => {
    for (const c of ['hdr-badge', 'badge-Interno', 'badge-Externo', 'badge-Distribuidor', 'badge-Activo', 'badge-Inactivo', 'badge-Bloqueado']) {
        assert.match(scss, new RegExp(`\\.badge:where\\([^{]*:not\\(\\.${c}\\)`));
    }
});
