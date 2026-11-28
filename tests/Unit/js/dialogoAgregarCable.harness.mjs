// #2060 — monta el componente REAL DialogoAgregarCable.vue ya abierto (como lo crea SiteRejillas) con un
// renderizador mínimo en memoria. Uso: node dialogoAgregarCable.harness.mjs <raíz>
import { createRequire } from "node:module";
import { readFileSync } from "node:fs";
import path from "node:path";

const raiz = path.resolve(process.argv[2] ?? ".");
const require = createRequire(path.join(raiz, "node_modules", "x.js"));
const Vue = require("@vue/runtime-core");
const sfc = require("@vue/compiler-sfc");

const fuente = readFileSync(path.join(raiz, "resources/js/components/module/mapared/components/others/DialogoAgregarCable.vue"), "utf8");
const { descriptor } = sfc.parse(fuente);
let codigo = sfc.compileScript(descriptor, { id: "t", inlineTemplate: true }).content;
// import { a as b } from "x" → const { a: b } = __mod["x"]
codigo = codigo
    .replace(/^import\s*\{([^}]*)\}\s*from\s*["']([^"']+)["'];?/gm, (_, n, m) => `const {${n.replace(/\s+as\s+/g, ": ")}} = __mod[${JSON.stringify(m)}];`)
    .replace(/export default/, "return");

const llamadas = [];
let respuesta = null;
const agregados = [];
const peticiones = {
    getTroncalesCercanasDucto: (...a) => { llamadas.push(a); return respuesta(a[2]); },
    agregarCableEntrada: async (...a) => { agregados.push(a[2]); return { ok: true, data: {} }; },
};
const Componente = new Function("__mod", codigo)({ vue: Vue, "../../helper/layers-request": peticiones });

const nodo = (tag, texto = "") => ({ tag, texto, props: {}, hijos: [], padre: null });
const quitar = (n) => { if (n.padre) n.padre.hijos.splice(n.padre.hijos.indexOf(n), 1); n.padre = null; };
const { createApp } = Vue.createRenderer({
    createElement: (t) => nodo(t),
    createText: (t) => nodo("#texto", t),
    createComment: () => nodo("#comentario"),
    setText: (n, t) => { n.texto = t; },
    setElementText: (n, t) => { n.hijos = []; n.texto = t; },
    patchProp: (n, k, _, v) => { n.props[k] = v; },
    insert: (n, p, ancla) => { quitar(n); n.padre = p; const i = ancla ? p.hijos.indexOf(ancla) : -1; i < 0 ? p.hijos.push(n) : p.hijos.splice(i, 0, n); },
    remove: quitar,
    parentNode: (n) => n.padre,
    nextSibling: (n) => n.padre?.hijos[n.padre.hijos.indexOf(n) + 1] ?? null,
});
const caja = (tag) => ({ inheritAttrs: false, setup: (_, { slots, attrs }) => () => Vue.h(tag, attrs, slots.default?.()) });
const texto = (n) => (n.tag === "#comentario" ? "" : [n.texto, ...n.hijos.map(texto), n.props.label ?? ""].filter(Boolean).join(" "));
const asentar = (ms = 0) => new Promise((r) => setTimeout(r, ms));
const todos = (n, tag) => [...(n.tag === tag ? [n] : []), ...n.hijos.flatMap((h) => todos(h, tag))];
const boton = (r, label) => todos(r, "q-btn").find((b) => b.props.label === label);

async function montar(responder, despues = null) {
    llamadas.length = 0;
    agregados.length = 0;
    respuesta = responder;
    const raizNodo = nodo("raiz");
    const app = createApp(Componente, { modelValue: true, siteId: 1, entrada: { id: 2, nombre: "Ducto 1", numero: 1 } });
    for (const t of ["q-dialog", "q-card", "q-card-section", "q-card-actions", "q-btn", "q-input", "q-list", "q-item", "q-item-section", "q-item-label", "q-radio", "q-badge"]) app.component(t, caja(t));
    app.mount(raizNodo);
    await asentar();
    const r = { llamadas: llamadas.length, texto: texto(raizNodo) };
    if (despues) Object.assign(r, await despues(raizNodo));
    app.unmount();
    return r;
}

const t = (ruta_id, nombre, extra = {}) => ({ ruta_id, cable_id: null, nombre, tipo: "FO12", hilos: 12, distancia_m: 40, fuera_de_rango: false, en_ducto: null, ...extra });
const lista = [
    t(10, "Troncal Cerca"),
    t(11, "Troncal Ocupada", { cable_id: 7, en_ducto: { entrada_id: 3, nombre: "Ducto 2", este: false } }),
    t(12, "Troncal Lejos", { distancia_m: 850, fuera_de_rango: true }),
];
const conLista = async (filtros) => ({ ok: true, data: { radio_max_m: 1000, vacio: false, troncales: lista.filter((x) => x.nombre.toLowerCase().includes((filtros.q ?? "").toLowerCase())) } });
const elegir = async (r, nombre) => { todos(r, "q-item").find((i) => texto(i).includes(nombre)).props.onClick(); await asentar(); };
const pulsar = async (r, label) => { boton(r, label).props.onClick(); await asentar(); };

const salida = {
    cargando: await montar(() => new Promise(() => {})),
    vacio: await montar(async () => ({ ok: true, data: { troncales: [], radio_max_m: 1000, vacio: true, mensaje_vacio: "Sin troncales cerca." } }), async (r) => {
        await pulsar(r, "Ampliar a 500 m");
        return { filtros: llamadas.map((l) => l[2]), despues: texto(r) };
    }),
    vacioSinMensaje: await montar(async () => ({ ok: true, data: { troncales: [] } })),
    error: await montar(async () => ({ ok: false, message: "El site no tiene coordenadas." })),
    errorSinMensaje: await montar(async () => ({ ok: false })),
    excepcion: await montar(async () => { throw new Error("x"); }),
    filtro: await montar(conLista, async (r) => {
        todos(r, "q-input")[0].props["onUpdate:modelValue"]("lejos");
        await asentar(450);
        return { filtro: llamadas.at(-1)[2].q, despues: texto(r) };
    }),
    agregar: await montar(conLista, async (r) => {
        await elegir(r, "Troncal Ocupada");
        const ocupadaElegible = !boton(r, "Agregar cable").props.disable;
        await elegir(r, "Troncal Lejos");
        await pulsar(r, "Agregar cable");
        const antes = agregados.length;
        const aviso = texto(r);
        await pulsar(r, "Sí, agregar");
        await elegir(r, "Troncal Cerca");
        await pulsar(r, "Agregar cable");
        return { ocupadaElegible, antes, aviso, agregados: [...agregados] };
    }),
};
console.log(JSON.stringify(salida));
process.exit(0);
