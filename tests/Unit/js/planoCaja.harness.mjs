// #1701 — corre el helper REAL helper/planoCaja.js con la fixture ficticia y escribe JSON.
// Lo usa tests/Unit/MapaRedPlanoCajaJsTest.php. Uso: node planoCaja.harness.mjs <raíz del repo>
import { registerHooks } from "node:module";
import { readFileSync } from "node:fs";
import { fileURLToPath, pathToFileURL } from "node:url";
import path from "node:path";

const raiz = path.resolve(process.argv[2] ?? ".");
const recursos = pathToFileURL(path.join(raiz, "resources")).href;
registerHooks({
    resolve(specifier, context, nextResolve) {
        if (specifier.startsWith(".") && path.extname(specifier) === "") return nextResolve(`${specifier}.js`, context);
        return nextResolve(specifier, context);
    },
    load(url, context, nextLoad) {
        if (url.startsWith(recursos) && url.endsWith(".json")) {
            return { format: "module", source: `export default ${readFileSync(fileURLToPath(url), "utf8")};`, shortCircuit: true };
        }
        if (url.startsWith(recursos) && url.endsWith(".js")) {
            return { format: "module", source: readFileSync(fileURLToPath(url), "utf8"), shortCircuit: true };
        }
        return nextLoad(url, context);
    },
});

const p = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/planoCaja.js")).href);
const fixture = JSON.parse(readFileSync(path.join(raiz, "tests/Unit/js/cajaServicio.fixture.json"), "utf8"));
const ahora = new Date(2026, 10, 18, 21, 5);
const c1 = p.planoCharola(fixture, fixture.charolas[0], { ahora });
const c2 = p.planoCharola(fixture, fixture.charolas[1], { ahora });
const svg1 = p.planoASvg(c1);
const textos = (pl) => pl.elementos.filter((e) => e.t === "text").map((e) => e.s);

const pres = { tramos: [{ etiqueta: "OLT → mufla", perdida_db: 3.2 }, { etiqueta: "mufla → caja", perdida_db: 1.1 }], esperada_dbm: -18, declarada_dbm: -21.5 };
const cp = p.planoCharola({ ...fixture, presupuesto: pres }, fixture.charolas[0], { ahora, presupuesto: true });
const cpOff = p.planoCharola({ ...fixture, presupuesto: pres }, fixture.charolas[0], { ahora });

console.log(JSON.stringify({
    pres_textos: textos(cp).filter((t) => /Presupuesto|tramo|Esperada|^\d\./.test(t)),
    pres_ids: cp.elementos.map((e) => e.id).filter((i) => i?.startsWith("presupuesto")),
    pres_off_igual: cpOff.alto === c1.alto,
    pres_alto_mayor: cp.alto > c1.alto,
    sem: [0.5, 2, 5, null].map((d) => p.semaforoDesviacion(d).estado),
    titulo: c1.titulo,
    hilos_c1: p.hilosDeCharola(fixture, 1).map((x) => x.hilo.id),
    hilos_c2: p.hilosDeCharola(fixture, 2).map((x) => x.hilo.id),
    perdida_c1: c1.perdidaTotal,
    textos_c1: textos(c1),
    ids_c1: c1.elementos.map((e) => e.id).filter(Boolean),
    ids_c2: c2.elementos.map((e) => e.id).filter(Boolean),
    textos_c2: textos(c2),
    svg_inicio: svg1.slice(0, 40),
    svg_cierra: svg1.endsWith("</svg>"),
    svg_con_texto: svg1.includes("Plano de caja · D1Z25C2"),
    alto_positivo: c1.alto > 100,
    puertos_1_8: p.puertosDeRelacion("1:8"),
}));
