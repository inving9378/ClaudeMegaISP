import { ref } from "vue";
import { usePreferenciasVista } from "./usePreferenciasVista";
import { ANCHO_INICIAL, estadoDesdePreferencias, limitarAncho } from "./fichaPanelEstado";

// Estado compartido de la ficha lateral del elemento (MR-23, item #959).
// Un solo panel para todo el módulo Mapa de Red: cualquier vista que
// seleccione un elemento (árbol, mapa) llama a openElementSidePanel().
export const sidePanelNode = ref(null);
export const sidePanelOpen = ref(false);
// #2050: con un diálogo a pantalla completa encima (Configurar site) la ficha no pide resumen, fotos ni historial.
export const fichaTapada = ref(false);

// Pila de elementos vistos antes del actual (solo en memoria) para el botón «Volver» (#1574).
export const sidePanelHistorial = ref([]);
const LIMITE_HISTORIAL = 30;
const claveNodo = (n) => `${n?.classification ?? n?.dialog ?? ""}:${n?.id ?? ""}`;

// Quien tenga el mapa (LeafletMapRed) se registra aquí para centrarse al volver.
let alVolver = null;
export const registrarAlVolver = (fn) => {
    alVolver = fn;
};

// «Vistos recientemente» (#1575): últimos 10 elementos {tipo,id,etiqueta}, por usuario en localStorage.
export const sidePanelRecientes = ref([]);
const LIMITE_RECIENTES = 10;
let claveRecientes = null;
export const iniciarRecientes = (userId) => {
    claveRecientes = userId ? `mapared-vistos-recientes:${userId}` : null;
    sidePanelRecientes.value = [];
    if (!claveRecientes) return;
    try {
        const g = JSON.parse(window.localStorage.getItem(claveRecientes) || "[]");
        sidePanelRecientes.value = Array.isArray(g)
            ? g.filter((r) => r && r.tipo && r.id != null).slice(0, LIMITE_RECIENTES)
            : [];
    } catch (e) {
        sidePanelRecientes.value = [];
    }
};
const registrarReciente = (node) => {
    if (!claveRecientes || !node?.classification || node.id == null) return;
    const r = { tipo: node.classification, id: node.id, etiqueta: String(node.text_node ?? `${node.classification} ${node.id}`) };
    sidePanelRecientes.value = [
        r,
        ...sidePanelRecientes.value.filter((x) => !(x.tipo === r.tipo && x.id === r.id)),
    ].slice(0, LIMITE_RECIENTES);
    try {
        window.localStorage.setItem(claveRecientes, JSON.stringify(sidePanelRecientes.value));
    } catch (e) {
        /* almacenamiento lleno o bloqueado: la lista sigue en memoria */
    }
};

export const openElementSidePanel = (node) => {
    if (!node) return;
    registrarReciente(node);
    const actual = sidePanelNode.value;
    if (sidePanelOpen.value && actual && claveNodo(actual) !== claveNodo(node)) {
        const h = [...sidePanelHistorial.value, actual];
        sidePanelHistorial.value = h.slice(-LIMITE_HISTORIAL);
    }
    sidePanelNode.value = node;
    sidePanelOpen.value = true;
};

export const volverElementSidePanel = () => {
    const h = sidePanelHistorial.value;
    if (!h.length) return;
    const anterior = h[h.length - 1];
    sidePanelHistorial.value = h.slice(0, -1);
    sidePanelNode.value = anterior;
    sidePanelOpen.value = true;
    if (alVolver) alVolver(anterior);
};

export const closeElementSidePanel = () => {
    sidePanelOpen.value = false;
    sidePanelHistorial.value = [];
};

// Ancho y colapsado de la ficha (#1995), recordados por usuario (vista «mapared_ficha»).
export const sidePanelAncho = ref(ANCHO_INICIAL);
export const sidePanelColapsado = ref(false);
// #2696: por defecto la ficha flota sobre el mapa (no lo encoge); «Fijar ficha» la deja empujándolo.
// Preferencia solo visual: localStorage, sin tabla ni migración.
const CLAVE_FIJADA = "mapared:ficha-fijada";
const leerFijada = () => {
    try { return localStorage.getItem(CLAVE_FIJADA) === "1"; } catch (e) { return false; }
};
export const sidePanelFijada = ref(leerFijada());
export const fijarFichaEmpujando = (fijada) => {
    sidePanelFijada.value = !!fijada;
    try { localStorage.setItem(CLAVE_FIJADA, fijada ? "1" : "0"); } catch (e) { /* sin persistencia */ }
};
const prefs = usePreferenciasVista("mapared_ficha");
const ventana = () => (typeof window !== "undefined" ? window.innerWidth : 1366);

export const cargarPreferenciasFicha = async () => {
    try {
        const e = estadoDesdePreferencias(await prefs.cargar(), ventana());
        sidePanelAncho.value = e.ancho;
        sidePanelColapsado.value = e.colapsado;
    } catch (err) {
        /* sin preferencias: valores iniciales */
    }
};
const guardarPref = (k, v) => prefs.guardar(k, v).catch(() => {});

export const fijarAnchoFicha = (ancho, guardar = false) => {
    sidePanelAncho.value = limitarAncho(ancho, ventana());
    if (guardar) guardarPref("ancho", sidePanelAncho.value);
};

export const fijarColapsadoFicha = (colapsado) => {
    sidePanelColapsado.value = !!colapsado;
    guardarPref("colapsado", sidePanelColapsado.value);
};
