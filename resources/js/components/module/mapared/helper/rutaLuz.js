// Item #1627 (luz F2): convierte la respuesta de F1 (/mapa-red/api/ruta-luz/...) en tramos para pintar.
// Solo toma los tramos con coordenadas recortadas por F1 (no la troncal completa) y les asigna el
// nivel de splitter del ancestro más cercano (N0 = antes de cualquier splitter).

export const AVISO_RUTA_LUZ = "Topología guardada, no estado en vivo de la OLT";
export const TOPE_TRAMOS_RUTA_LUZ = 2000;

const nivelNumero = (nivel) => {
    const m = /^N(\d+)$/.exec(nivel ?? "");
    return m ? Number(m[1]) : 0;
};

// nodos: arreglo de nodos de F1 (id, padre, tipo, nivel, recorte.coords). Devuelve [{coords, nivel}].
export const tramosDeNodos = (nodos) => {
    const porId = new Map((nodos ?? []).map((n) => [n.id, n]));
    const nivelDe = (n) => {
        const visto = new Set();
        for (let x = n; x && !visto.has(x.id); x = porId.get(x.padre)) {
            visto.add(x.id);
            if (x.nivel) return nivelNumero(x.nivel);
        }
        return 0;
    };
    const tramos = [];
    for (const n of nodos ?? []) {
        const c = n.recorte?.coords;
        if (n.tipo === "tramo" && Array.isArray(c) && c.length >= 2) {
            tramos.push({ id: n.id, coords: c, nivel: nivelDe(n) });
        }
    }
    return tramos.slice(0, TOPE_TRAMOS_RUTA_LUZ);
};

// Respuesta de /ruta-luz/puerto/{id} ({nodos}) o /ruta-luz/caja/{id} ({puertos_pon:[{camino}]}).
// Cada PON de /caja numera sus nodos desde n1: al juntarlos se antepone el índice del PON («0:n3») para que
// ni el nivel (padres) ni la potencia de un PON se crucen con los de otro (#1654).
const conPrefijo = (i, n) => ({ ...n, id: `${i}:${n.id}`, padre: n.padre == null ? null : `${i}:${n.padre}` });
export const tramosDeRespuesta = (r) => {
    const nodos = r?.puertos_pon ? r.puertos_pon.flatMap((p, i) => (p.camino ?? []).map((n) => conPrefijo(i, n))) : r?.nodos ?? [];
    return tramosDeNodos(nodos);
};

// Color por nivel de splitter (N0 → N3+); la forma, no solo el color, la da el grosor.
export const COLORES_NIVEL = ["#00bcd4", "#7c4dff", "#ff9800", "#e91e63"];
export const colorNivel = (n) => COLORES_NIVEL[Math.min(n, COLORES_NIVEL.length - 1)];

// #1654 (luz F2+F4): coloreo por margen de potencia esperada en bajada (1490 nm).
export const MARGEN_VERDE_DB = 6; // >= verde
export const MARGEN_AMBAR_DB = 3; // >= ámbar, por debajo rojo
export const COLOR_MARGEN = { verde: "#2e7d32", ambar: "#f9a825", rojo: "#c62828", gris: "#757575" };
export const ROTULO_MARGEN = "esperada (topología + catálogo), no medida";
export const MODOS_COLOR_RUTA = ["nivel", "margen"];
const CLAVE_MODO = "mapared.rutaLuz.modoColor";

export const colorMargen = (margenDb) => {
    if (typeof margenDb !== "number" || Number.isNaN(margenDb)) return COLOR_MARGEN.gris;
    if (margenDb >= MARGEN_VERDE_DB) return COLOR_MARGEN.verde;
    if (margenDb >= MARGEN_AMBAR_DB) return COLOR_MARGEN.ambar;
    return COLOR_MARGEN.rojo;
};

export const leerModoColor = () => {
    try {
        const m = window.sessionStorage.getItem(CLAVE_MODO);
        return MODOS_COLOR_RUTA.includes(m) ? m : "nivel";
    } catch (e) {
        return "nivel";
    }
};
export const guardarModoColor = (modo) => {
    try {
        window.sessionStorage.setItem(CLAVE_MODO, modo);
    } catch (e) {
        /* sessionStorage no disponible: el modo solo vale para esta carga */
    }
};

// Nodos de potencia de /ruta-luz/puerto (r.potencia.nodos) o /caja (puertos_pon[].potencia[]) → Map id → nodo.
export const potenciaPorId = (r) => {
    const lista = r?.puertos_pon ? r.puertos_pon.flatMap((p, i) => (p.potencia ?? []).map((n) => conPrefijo(i, n))) : r?.potencia?.nodos ?? [];
    return new Map(lista.map((n) => [n.id, n]));
};

const fmt = (v) => (typeof v === "number" ? v.toFixed(1) : "—");

// tramo + nodo de potencia → {color, dashArray, tooltip}. Sin dato exacto: gris punteado con la cota.
export const estiloMargen = (nodoPotencia) => {
    const b = nodoPotencia?.bajada;
    if (!b) return { color: COLOR_MARGEN.gris, dashArray: "6 6", tooltip: `Sin cálculo para este tramo · ${ROTULO_MARGEN}` };
    if (nodoPotencia.exacta && typeof b.margen_db === "number") {
        return {
            color: colorMargen(b.margen_db),
            dashArray: null,
            tooltip: `Potencia ${fmt(b.potencia_dbm)} dBm · margen ${fmt(b.margen_db)} dB · ${ROTULO_MARGEN}`,
        };
    }
    return {
        color: COLOR_MARGEN.gris,
        dashArray: "6 6",
        tooltip: `Hasta ${fmt(b.potencia_max_dbm)} dBm, falta la distancia de un tramo · ${ROTULO_MARGEN}`,
    };
};
