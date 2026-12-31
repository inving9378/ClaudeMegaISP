// node --test tests/js/embajadoresModoOscuro.test.mjs
// Modo oscuro de Embajadores: sin colores fijos en <style>, sin table-light ni «bg-light text-dark»
// (salvo statusBadge de Clientes y la insignia de estado de la pestaña, por decisión del item #3587).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const dir = '../../resources/js/components/module/embajadores/';
const leer = (n) => readFileSync(new URL(dir + n, import.meta.url), 'utf8');
const archivos = ['EmbajadoresArbol.vue', 'EmbajadoresDashboard.vue', 'EmbajadoresClientTab.vue', 'EmbajadoresClientes.vue'];

for (const n of archivos) {
    test(`${n}: sin hex en <style>, sin table-light`, () => {
        const src = leer(n);
        const estilos = [...src.matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)].map((m) => m[1]).join('\n');
        assert.doesNotMatch(estilos, /#[0-9a-fA-F]{3,8}\b/);
        assert.doesNotMatch(src, /table-light/);
    });

    test(`${n}: bg-light text-dark solo en las excepciones`, () => {
        const lineas = leer(n).split('\n').filter((l) => /bg-light text-dark/.test(l));
        const permitidas = (l) =>
            (n === 'EmbajadoresClientes.vue' && l.includes('statusBadge') === false && l.includes("[s] ||")) ||
            (n === 'EmbajadoresClientTab.vue' && l.includes('{{ c.status }}'));
        for (const l of lineas) assert.ok(permitidas(l), `no permitido: ${l.trim()}`);
    });
}
