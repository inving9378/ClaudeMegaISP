// #1699 — corre el helper REAL helper/charolaCaja.js con la fixture ficticia y escribe JSON.
// Lo usa tests/Unit/MapaRedCharolaCajaJsTest.php. Uso: node charolaCaja.harness.mjs <raíz del repo>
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

const p = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/charolaCaja.js")).href);
const fixture = JSON.parse(readFileSync(path.join(raiz, "tests/Unit/js/cajaServicio.fixture.json"), "utf8"));
const m1 = p.modeloCharola(fixture, fixture.charolas[0]);
const m2 = p.modeloCharola(fixture, fixture.charolas[1]);
const ok = { alcance: "hilo", hiloId: 11, destino: "splitter", splitterId: 21, perdidaDb: 0.1 };

console.log(JSON.stringify({
    resumen1: m1.resumen,
    resumen2: m2.resumen,
    hilos1: m1.hilos.map((h) => [h.id, h.estado, h.textoPerdida]),
    buffer_repartido: m1.entradas[0].buffers.map((b) => [b.numero, b.repartido]),
    splitters1: m1.splitters.map((s) => s.id),
    clientes1: m1.clientes.map((c) => c.cliente?.id),
    curva: p.curvaCable(0, 0, 100, 50),
    anima: [p.animarCable({ conServicio: true }, false), p.animarCable({ conServicio: true }, true), p.animarCable({ conServicio: false }, false)],
    asig_ok: p.validarAsignacion({ entradaId: 1, bufferNumero: 1, desde: 1, hasta: 6 }, fixture.charolas[0], 6),
    asig_llena: p.validarAsignacion({ entradaId: 1, bufferNumero: 1, desde: 1, hasta: 6 }, fixture.charolas[0], 8),
    asig_rango: p.validarAsignacion({ entradaId: 1, bufferNumero: 1, desde: 5, hasta: 2 }, fixture.charolas[0], 0),
    fusion_ok: p.validarFusion(ok),
    fusion_perdida: p.validarFusion({ ...ok, perdidaDb: 9 }),
    fusion_entrada: p.validarFusion({ alcance: "buffer", bufferId: 1, destino: "entrada", perdidaDb: 0.1 }),
    fusion_corte_sin_perdida: p.validarFusion({ alcance: "hilo", hiloId: 1, destino: "corte" }),
    lienzo: (() => { const l = p.disposicionLienzo(m1); return { cables: l.cables.map((c) => [c.id, c.burbuja ? 1 : 0, c.corteEn ? 1 : 0]), splitters: l.splitters.length, clientes: l.clientes.length, alto: l.alto > 100, ys: l.tarjetas[0].buffers.flatMap((b) => b.hilos.map((h) => h.y)) }; })(),
    urls: [p.urlsCharola(9001, 1).fusionar, p.urlsCharola(9001, 1).deshacerFusion(12)],
    error422: p.mensajeError({ response: { data: { errors: { a: ["Capacidad excedida."], b: ["Buffer repartido inválido."] } } } }),
    errorMsg: p.mensajeError({ response: { data: { message: "Sin permiso." } } }),
}));
