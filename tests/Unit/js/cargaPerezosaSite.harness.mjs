// #2050 — carga perezosa de «Configurar site»: corre el código REAL (extraído de los archivos, no copiado) y
// reporta en JSON qué se pide al abrir, al entrar a «Dispositivos y conexiones» y al pedir las líneas.
// Uso: node cargaPerezosaSite.harness.mjs <raíz del repo>   (lo llama tests/Unit/MapaRedCargaPerezosaSiteJsTest.php)
import { readFileSync } from "node:fs";
import path from "node:path";

const raiz = path.resolve(process.argv[2] ?? ".");
const leer = (r) => readFileSync(path.join(raiz, "resources/js/components/module/mapared", r), "utf8");
const vue = leer("components/configuration/SiteConfiguration.vue");

/** Desde `inicio` hasta la primera línea «};» sin sangría. */
const bloque = (fuente, inicio) => {
    const i = fuente.indexOf(inicio);
    if (i < 0) throw new Error(`no se encontró «${inicio}»`);
    return fuente.slice(i, fuente.indexOf("\n};", i) + 3);
};
const ref = (v) => ({ value: v });

// ── Abrir y entrar a la pestaña ──────────────────────────────────────────────────────────────────
async function apertura(pestanaInicial) {
    let cargas = 0;
    const ctx = {
        props: { pestanaInicial, object: { id: 1 } },
        tabDevice: ref("marker-information"), lienzoMontado: ref(false), cargandoEstructura: ref(false),
        loadData: () => cargas++, setToLocalStorage: () => {}, currentNode: ref(null),
    };
    // #2301: la ventana real de pestañas, para un usuario sin preferencia guardada.
    const { recuerdoDePestana } = await import(`data:text/javascript,${encodeURIComponent(leer("helper/pestanaSite.js"))}`);
    ctx.recuerdoPestana = recuerdoDePestana({
        preferencias: { cargar: async () => ({}), guardar: async () => {} },
        tab: ctx.tabDevice, siteAbierto: () => 1, alRestaurar: () => {},
    });
    const nombres = Object.keys(ctx);
    const codigo = ["const onShowDialog = () => {", "const entrarAlLienzo = () => {"].map((n) => bloque(vue, n)).join("\n");
    const { onShowDialog, entrarAlLienzo } = new Function(...nombres, `let encuadreHecho, lienzoCargado;\n${codigo}\nreturn { onShowDialog, entrarAlLienzo };`)(...nombres.map((n) => ctx[n]));
    onShowDialog();
    const alAbrir = cargas;
    entrarAlLienzo();
    const alEntrar = cargas;
    entrarAlLienzo(); // volver a la pestaña no recarga
    return { alAbrir, alEntrar, alVolver: cargas };
}

// ── Pedir las líneas ─────────────────────────────────────────────────────────────────────────────
async function lineas() {
    const pedidos = [];
    const devices = ref([{ id: 7, type: "organizer", data: { rows: 1 } }, { id: 8, type: "olt" }]);
    const ctx = {
        props: { object: { id: 1 } }, devices, lineasPedidas: ref(false), cargandoLineas: ref(false),
        getEntradasOdfSite: async () => { pedidos.push("entradas-odf"); return [{ id: 7, plan: [{ entrada_id: 1 }] }]; },
        mostrarTodasLasConexiones: async () => pedidos.push("conexiones"),
        nextTick: () => {}, redrawConnections: () => {}, workspace: ref(null),
        // #2065: «Ver conexiones» pasa por la caché (aquí vacía).
        mostrarConCache: (await import(`data:text/javascript,${encodeURIComponent(leer("helper/cacheConexiones.js"))}`)).mostrarConCache,
        cacheConexiones: { leer: async () => null, traer: async () => null }, lienzoMontado: ref(true),
        loteDelSite: () => ({ equipos: [], entradas: [] }), aplicarConexiones: () => {},
    };
    const nombres = Object.keys(ctx);
    const codigo = ["const cargarEntradasOdf = () => {", "const mostrarTodos = async () => {"].map((n) => bloque(vue, n)).join("\n");
    const { cargarEntradasOdf, mostrarTodos } = new Function(...nombres, `let odfPedidas = null;\n${codigo}\nreturn { cargarEntradasOdf, mostrarTodos };`)(...nombres.map((n) => ctx[n]));
    const antes = pedidos.length;
    await mostrarTodos();
    await cargarEntradasOdf();
    return { antes, pedidos: pedidos.sort(), plan: devices.value[0].data.entradas_odf?.length ?? 0, otrosDatos: devices.value[0].data.rows, cargando: ctx.cargandoLineas.value };
}

// ── Una sola llamada cuando dos piden lo mismo a la vez ──────────────────────────────────────────
async function compartidas() {
    const req = leer("helper/layers-request.js");
    const ini = req.indexOf("const enCamino = new Map();");
    const codigo = req.slice(ini, req.indexOf("const huboEscritura", ini)) + "const huboEscritura = () => enCamino.clear();";
    const { compartida, huboEscritura } = new Function(`${codigo}\nreturn { compartida, huboEscritura };`)();
    let n = 0;
    const pedir = async () => ++n;
    await Promise.all([compartida("a", pedir), compartida("a", pedir)]);
    const juntas = n;
    await compartida("a", pedir);
    const despues = n;
    const p = compartida("a", pedir);
    huboEscritura();
    await Promise.all([p, compartida("a", pedir)]);
    return { juntas, despues, trasEscritura: n };
}

// ── Desarmar la estructura ───────────────────────────────────────────────────────────────────────
async function estructura() {
    const m = await import(`data:text/javascript,${encodeURIComponent(leer("helper/estructuraSite.js"))}`);
    const tabla = { tabla: 2, comun: { type: "in" }, campos: ["id", "name"], filas: [[1, "01"], [2, "02"]] };
    const d = m.desarmarEstructura({ devices: [{ ports: tabla }], routes: [{ fibers: { tabla: 0, comun: {}, campos: [], filas: [] } }], conexiones_ligeras: tabla });
    const normal = { devices: [{ ports: [{ id: 3 }] }] };
    return { puertos: d.devices[0].ports, hilos: d.routes[0].fibers, conexiones: d.conexiones_ligeras.length, normal: m.desarmarEstructura(normal).devices[0].ports };
}

console.log(JSON.stringify({
    info: await apertura(null),
    directo: await apertura("marker-config"),
    lineas: await lineas(),
    compartidas: await compartidas(),
    estructura: await estructura(),
}));
