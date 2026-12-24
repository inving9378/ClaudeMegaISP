// #3148 — la franja de drops es parte de la caja: sin alto fijo, sin recorte, pegada abajo, a todo el ancho y plegable.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

const leer = (r) => readFileSync(fileURLToPath(new URL(`../../resources/js/components/module/mapared/${r}`, import.meta.url)), "utf8");
const franja = leer("components/configuration/FranjaDrops.vue");
const charola = leer("components/configuration/CharolaBanderas.vue");
const regla = (vue, selector) => vue.split("\n").find((l) => l.startsWith(`${selector} {`)) ?? "";

test("la franja no tiene alto fijo ni recorta su contenido", () => {
    for (const s of [".mr-fd", ".mr-fd__cuerpo", ".mr-fd__fila"]) {
        const r = regla(franja, s);
        assert.ok(r, `existe ${s}`);
        assert.doesNotMatch(r, /[ {;](max-|min-)?height:|overflow/, s);
    }
    assert.match(regla(franja, ".mr-fd__fila"), /flex-wrap: wrap/, "salta de renglón sin achicar");
    assert.match(regla(franja, ".mr-fd__item"), /flex: 0 0 auto/);
});

test("pegada abajo y a todo el ancho; el dibujo toma el resto", () => {
    assert.match(regla(franja, ".mr-fd"), /flex: none; margin: auto -12px 0/);
    assert.doesNotMatch(regla(franja, ".mr-fd"), /width/);
    assert.match(charola, /\.mr-ban \{[^}]*\n\s*display: flex; flex-direction: column; padding: 0 12px;/);
    assert.match(charola, /\.mr-ban > \.mr-zoom-vista--activa \{ flex: 1 1 0;/);
    assert.doesNotMatch(charola, /altoVista/);
});

test("se pliega con un botón, se recuerda por usuario y el dibujo se vuelve a ajustar", () => {
    assert.match(franja, /<div v-if="!minimizado" class="mr-fd__cuerpo">/);
    assert.match(franja, /aria-label="minimizado \? 'Desplegar drops' : 'Plegar drops'"/);
    assert.match(franja, /mapared\.franja_drops\.\$\{document\.querySelector\('meta\[name="user-id"\]'\)/);
    assert.match(charola, /@plegado="ajustarAlAbrir"/);
});
