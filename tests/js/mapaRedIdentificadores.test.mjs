// node --test tests/js/mapaRedIdentificadores.test.mjs
// #2090: un identificador sin declarar en el <script> de un componente del mapa truena su setup al
// montar (el árbol quedó vacío) y la compilación de producción no deja ver el error.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);
const { parse: parseSfc } = require('@vue/compiler-sfc');
const { parse } = require('@babel/parser');
const traverse = require('@babel/traverse').default;

const raiz = fileURLToPath(new URL('../../resources/js/', import.meta.url));
const carpetas = ['components/module/mapared', 'composables'];

// Lo que existe sin importarse: navegador, macros de <script setup> y librerías cargadas por <script>.
const GLOBALES = new Set([
    ...Object.getOwnPropertyNames(globalThis),
    'window', 'document', 'localStorage', 'sessionStorage', 'location', 'history', 'screen', 'alert', 'confirm',
    'getComputedStyle', 'requestAnimationFrame', 'cancelAnimationFrame', 'matchMedia', 'Image', 'FileReader',
    'DOMParser', 'XMLSerializer', 'MutationObserver', 'ResizeObserver', 'IntersectionObserver', 'HTMLElement',
    'Node', 'NodeFilter', 'DOMRect', 'KeyboardEvent', 'MouseEvent', 'CustomEvent', 'FormData', 'Blob', 'File',
    'defineProps', 'defineEmits', 'defineExpose', 'defineOptions', 'withDefaults',
    'require', 'axios',
    'L', 'domtoimage', 'Quasar', // cargados con <script> en la vista
]);

const sinDeclarar = (codigo) => {
    const ast = parse(codigo, { sourceType: 'module', plugins: ['jsx'] });
    let globales = {};
    traverse(ast, { Program(ruta) { globales = ruta.scope.globals; } });
    return Object.entries(globales)
        .filter(([nombre]) => !GLOBALES.has(nombre))
        .map(([nombre, nodo]) => `${nombre} (línea ${nodo.loc.start.line} del script)`);
};

const scriptDe = (ruta) => {
    const texto = readFileSync(ruta, 'utf8');
    if (!ruta.endsWith('.vue')) return texto;
    const { descriptor } = parseSfc(texto);
    // <script> y <script setup> comparten ámbito.
    return [descriptor.script?.content, descriptor.scriptSetup?.content].filter(Boolean).join('\n');
};

test('el detector encuentra un watch sobre algo que no existe', () => {
    assert.equal(sinDeclarar('import { watch } from "vue"; watch(filter, () => {});').length, 1);
});

for (const carpeta of carpetas) {
    test(`sin identificadores sin declarar en ${carpeta}`, () => {
        const fallos = readdirSync(raiz + carpeta, { recursive: true })
            .filter((f) => /\.(vue|js)$/.test(f))
            .flatMap((f) => sinDeclarar(scriptDe(`${raiz}${carpeta}/${f}`)).map((x) => `${carpeta}/${f}: ${x}`));
        assert.deepEqual(fallos, []);
    });
}
