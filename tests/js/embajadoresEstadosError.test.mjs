// node --test tests/js/embajadoresEstadosError.test.mjs
// #3580: un error de red ya no se ve como «sin datos»; hay aviso con Reintentar y los filtros vuelven a página 1.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const lee = (n) => readFileSync(new URL(`../../resources/js/components/module/embajadores/${n}.vue`, import.meta.url), 'utf8');

for (const n of ['EmbajadoresClientes', 'EmbajadoresClientTab', 'EmbajadoresDashboard']) {
    test(`${n}: bloque de error con Reintentar y catch que asigna error`, () => {
        const v = lee(n);
        assert.match(v, /alert alert-danger/);
        assert.match(v, /No se pudo cargar la información\./);
        assert.match(v, /@click="[^"]+">Reintentar</);
        assert.match(v, /catch \(e\) \{[^}]*this\.(detalle\.)?error = true/);
    });
}

test('EmbajadoresClientes: los select llaman aplicarFiltro, que vuelve a página 1', () => {
    const v = lee('EmbajadoresClientes');
    assert.equal((v.match(/@change="aplicarFiltro"/g) || []).length, 2);
    assert.match(v, /aplicarFiltro\(\) \{\s*this\.filters\.page = 1;\s*this\.cargar\(\);/);
});
