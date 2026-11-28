// #1898 — corre el helper REAL helper/rutasFijas.js (MapaRedRutasFijasJsTest). Uso: node rutasFijas.harness.mjs <raíz>
import { registerHooks } from "node:module";
import { readFileSync } from "node:fs";
import { fileURLToPath, pathToFileURL } from "node:url";
import path from "node:path";

const raiz = path.resolve(process.argv[2] ?? ".");
const recursos = pathToFileURL(path.join(raiz, "resources")).href;
registerHooks({
    resolve(spec, context, nextResolve) {
        if (spec.startsWith(".") && !/\.m?js$/.test(spec) && context.parentURL?.startsWith(recursos)) return nextResolve(spec + ".js", context);
        return nextResolve(spec, context);
    },
    load(url, context, nextLoad) {
        if (url.startsWith(recursos) && url.endsWith(".js")) {
            return { format: "module", source: readFileSync(fileURLToPath(url), "utf8"), shortCircuit: true };
        }
        return nextLoad(url, context);
    },
});
const R = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/rutasFijas.js")).href);
const mem = () => { const d = {}; return { getItem: (k) => (k in d ? d[k] : null), setItem: (k, v) => { d[k] = v; } }; };
const roto = { getItem() { throw new Error("x"); }, setItem() { throw new Error("x"); } };
const s = {};
let l = [];
l = R.alternarFija(l, "a").lista; s.enciende = [...l];
l = R.alternarFija(l, "b").lista; s.dos = [...l];
l = R.alternarFija(l, "a").lista; s.apagaA = [...l];
const conns = [{ visible: true, pathPasillo: "M0 0", from_element: "a", to_element: "b" }, { visible: true, pathPasillo: "M1 1", from_element: "c", to_element: "d" }];
s.independiente = [R.conexionesFijas(conns, ["a"]).length, R.conexionesFijas(conns, ["b"]).length, R.conexionesFijas(conns, []).length, R.conexionesFijas(conns, ["a", "b"]).length];
let t = []; for (let i = 0; i < 14; i++) t = R.alternarFija(t, "p" + i).lista;
s.tope = t.length; s.aviso = R.alternarFija(t, "extra").aviso; s.apagaConTope = R.alternarFija(t, "p0").lista.length;
const al = mem();
R.guardarFijas(al, R.claveAlmacen(1, 10), ["x"]);
s.persiste = R.cargarFijas(al, R.claveAlmacen(1, 10));
s.otroUsuario = R.cargarFijas(al, R.claveAlmacen(2, 10));
s.otroSite = R.cargarFijas(al, R.claveAlmacen(1, 11));
s.roto = [R.cargarFijas(roto, "k"), R.guardarFijas(roto, "k", [])];
al.setItem("k", "{no json"); s.corrupto = R.cargarFijas(al, "k");
s.contador = [R.textoContador(1), R.textoContador(2)];
// el hover no existe en el helper: conexionesFijas solo depende de la lista fija
s.hoverNoAltera = JSON.stringify(R.conexionesFijas(conns, ["a"])) === JSON.stringify(R.conexionesFijas(conns, ["a"]));
const M = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/rutasEncendidasMapa.js")).href);
const mezcla = ["splitter-port-in-123", "hilo-77", "hilos-5.9", "zona-41"];
s.refs = ["splitter-port-in-123", "hilo-77", "polyline-port-88-4", "hilos-5.9", "zona-41", "caja-6"].map((i) => { const r = R.refDeRuta(i); return [r.tipo, r.ref]; });
s.urlZona = R.urlDeRuta("zona-41");
s.idHilos = [R.idDeHilos([9, 5, 5]), R.idDeHilos([5]), R.idDeHilos([])];
R.guardarFijas(al, R.claveAlmacen(1, 20), mezcla);
s.guardadaMezclada = R.cargarFijas(al, R.claveAlmacen(1, 20));
s.etiquetas = [M.etiquetaDeElemento("polyline-port-77-2"), M.etiquetaConDatos("zona-41", { zona: "Z7", origen: { olt: "OLT A", puerto: "3" } }), M.textoConteo(2)];
s.motivos = [R.motivoSinRuta("switch-port-in-4", { sin_olt: true, tramos: [], cajas: [] }), R.motivoSinRuta("hilo-4", { motivo: "sin camino" }), R.motivoSinRuta("zona-4", { tramos: [{}] })];
console.log(JSON.stringify(s));
