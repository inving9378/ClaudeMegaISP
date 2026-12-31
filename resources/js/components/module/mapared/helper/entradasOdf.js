// #1679 (E2 de #1677) — entradas al site hacia el ODF por la parte trasera: lógica PURA (sin DOM, sin red).
// Diseño: docs/mapared/entradas-site-odf.md. Mapeo: el hilo n de una troncal con desfase d ocupa el puerto d + n.
// Solo redibuja: nada de aquí renumera puertos ni escribe en la base.
import { rutearOrtogonal } from "../../../../composables/ruteoOrtogonal.js";

export const COLUMNAS_BUFFER = 12;
/** Colores de identificación por troncal (solo tintan sus puertos y su corchete; el cable es siempre negro). */
export const COLORES_TRONCAL = ["#2f80ed", "#e67e22", "#27ae60", "#9b59b6", "#16a085", "#c0392b"];

/** Datos de ejemplo GENÉRICOS: ODF de 6 filas × 12 columnas en modo buffer. */
export const ODF_EJEMPLO = { columnas: 12, filas: 6, buffer: true };
export const TRONCALES_EJEMPLO = [
    { id: "A", etiqueta: "Troncal A", hilos: 48, desfase: 0 },
    { id: "B", etiqueta: "Troncal B", hilos: 24, desfase: 48 },
];

export const puertoDeHilo = (n, desfase = 0) => Number(desfase) + Number(n);

/** Fila (1-based) de un puerto en una cuadrícula de `columnas`. */
export const filaDePuerto = (p, columnas) => Math.ceil(p / columnas);
export const columnaDePuerto = (p, columnas) => ((p - 1) % columnas) + 1;

/** Rango de puertos y de filas que ocupa la troncal. */
export const rangoDeTroncal = ({ hilos, desfase = 0 }, columnas = COLUMNAS_BUFFER) => {
    const primero = puertoDeHilo(1, desfase);
    const ultimo = puertoDeHilo(hilos, desfase);
    return { primero, ultimo, filaDesde: filaDePuerto(primero, columnas), filaHasta: filaDePuerto(ultimo, columnas) };
};

/** «Troncal A · hilos 1-48 → B1–B4» (con buffer) o «… → filas 1–4» (sin buffer). */
export const etiquetaTroncal = (t, { columnas = COLUMNAS_BUFFER, buffer = true } = {}) => {
    const r = rangoDeTroncal(t, columnas);
    const filas = r.filaDesde === r.filaHasta ? `${r.filaDesde}` : `${r.filaDesde}–${r.filaHasta}`;
    const destino = buffer ? (r.filaDesde === r.filaHasta ? `B${r.filaDesde}` : `B${r.filaDesde}–B${r.filaHasta}`) : `filas ${filas}`;
    return `${t.etiqueta ?? "Troncal"} · hilos 1-${t.hilos} → ${destino}`;
};

/** Hilo por hilo: [{hilo, puerto, fila, columna, color}]; `colores` = lista única de colores de fibra (o null). */
export const detalleHilos = (t, { columnas = COLUMNAS_BUFFER, colores = null } = {}) =>
    Array.from({ length: t.hilos }, (_, i) => {
        const hilo = i + 1;
        const puerto = puertoDeHilo(hilo, t.desfase);
        const columna = columnaDePuerto(puerto, columnas);
        return { hilo, puerto, fila: filaDePuerto(puerto, columnas), columna, color: colores?.length ? colores[(columna - 1) % colores.length] : null };
    });

/** El desfase por defecto es múltiplo de las columnas; cualquier otro pide confirmación explícita (y ámbar). */
export const desfaseNecesitaConfirmacion = (desfase, columnas = COLUMNAS_BUFFER) => Number(desfase) % columnas !== 0;

/**
 * Avisos de un plan: rojo si dos troncales comparten puerto, rojo si pasa del último puerto,
 * ámbar si el primer puerto no empieza en fila nueva.
 * @returns {Array<{nivel:'rojo'|'ambar', tipo:string, ids:string[], texto:string}>}
 */
export const avisosDePlan = (troncales, { columnas = COLUMNAS_BUFFER, filas = 1 } = {}) => {
    const total = columnas * filas;
    const avisos = [];
    troncales.forEach((t, i) => {
        const r = rangoDeTroncal(t, columnas);
        if (r.ultimo > total) {
            avisos.push({ nivel: "rojo", tipo: "excede", ids: [t.id], texto: `${t.etiqueta} termina en el puerto ${r.ultimo} y el equipo solo tiene ${total}.` });
        }
        if (desfaseNecesitaConfirmacion(t.desfase, columnas)) {
            avisos.push({ nivel: "ambar", tipo: "media_fila", ids: [t.id], texto: `${t.etiqueta} empieza en el puerto ${r.primero}, a media fila: el color del hilo ya no coincide con el de la columna.` });
        }
        for (let j = i + 1; j < troncales.length; j++) {
            const o = rangoDeTroncal(troncales[j], columnas);
            const desde = Math.max(r.primero, o.primero);
            const hasta = Math.min(r.ultimo, o.ultimo);
            if (desde <= hasta) {
                avisos.push({ nivel: "rojo", tipo: "choque", ids: [t.id, troncales[j].id], texto: `${t.etiqueta} y ${troncales[j].etiqueta} ocupan el mismo puerto (${desde}${hasta > desde ? `–${hasta}` : ""}).` });
            }
        }
    });
    return avisos;
};

/**
 * Llave/corchete de una troncal. `filasY` = [{top, bottom}] por fila del ODF (1-based por posición).
 * La llave cubre EXACTAMENTE de la primera a la última fila que alimenta (se recorta a las filas existentes).
 */
export const geometriaLlave = (t, filasY, columnas = COLUMNAS_BUFFER) => {
    const r = rangoDeTroncal(t, columnas);
    const desde = Math.max(1, r.filaDesde);
    const hasta = Math.min(filasY.length, r.filaHasta);
    if (!filasY.length || desde > hasta) return null;
    return { filaDesde: desde, filaHasta: hasta, y1: filasY[desde - 1].top, y2: filasY[hasta - 1].bottom, yMedio: (filasY[desde - 1].top + filasY[hasta - 1].bottom) / 2 };
};

/**
 * Trazado del cable: de la entrada del site al borde izquierdo de la franja TRASERA, con ruteo ortogonal
 * (el mismo de los cables de puerto); el último tramo, por detrás del equipo, va aparte y punteado.
 * @returns {{ d:string, dPunteado:string }}
 */
export const trazoCable = ({ id = "c", entrada, trasera, llave, penetracion = 14 }) => {
    const d = rutearOrtogonal([{ id, startX: entrada.x, startY: entrada.y, endX: trasera.x, endY: llave.yMedio }])[id];
    return { d, dPunteado: `M${trasera.x},${llave.yMedio} H${trasera.x + penetracion}` };
};

/** ¿La fila `fila` la alimenta alguna de las troncales? → índice de la troncal o -1. */
export const troncalDeFila = (troncales, fila, columnas = COLUMNAS_BUFFER) =>
    troncales.findIndex((t) => {
        const r = rangoDeTroncal(t, columnas);
        return fila >= r.filaDesde && fila <= r.filaHasta;
    });

/**
 * #1688 (E2b): troncales de un ODF a partir de su plan guardado `data.entradas_odf` (docs/mapared/entradas-site-odf.md §2).
 * Solo lectura: descarta lo inválido y NO inventa nada; sin plan devuelve [] (entonces no se dibuja el cable).
 * `entradas` (opcional) = mapared_site_entradas del site, para nombrar la troncal si el plan no trae etiqueta.
 */
export const troncalesDePlan = (data, entradas = []) => {
    const plan = Array.isArray(data?.entradas_odf) ? data.entradas_odf : [];
    return plan
        .map((t, i) => {
            const hilos = Math.floor(Number(t?.hilos));
            const desfase = Math.floor(Number(t?.desfase ?? 0));
            if (!(hilos >= 1) || !(desfase >= 0)) return null;
            const entrada = (entradas ?? []).find((e) => t?.entrada_id != null && Number(e.id) === Number(t.entrada_id)) ?? null;
            return { id: String(t?.entrada_id ?? `p${i}`), etiqueta: t?.etiqueta || entrada?.nombre || `Troncal ${i + 1}`, hilos, desfase, entrada_id: t?.entrada_id ?? null };
        })
        .filter(Boolean);
};

/** #1690 (E2c): las troncales de un plan con su color de identificación (el mismo en el corchete, los puertos y el detalle). */
export const troncalesConColor = (troncales) => troncales.map((t, i) => ({ ...t, color: COLORES_TRONCAL[i % COLORES_TRONCAL.length] }));

/**
 * #1690 (E2c): tinte de un puerto del ODF. Solo tinta los puertos que alimenta una troncal; con una troncal
 * resaltada, los de las demás quedan atenuados. `null` = el puerto no es de ninguna troncal (no se toca).
 * @returns {{id:string, color:string, atenuado:boolean}|null}
 */
export const tinteDePuerto = (troncales, numero, resaltada = null) => {
    if (!(numero >= 1)) return null;
    const t = troncales.find((x) => numero >= puertoDeHilo(1, x.desfase) && numero <= puertoDeHilo(x.hilos, x.desfase));
    return t ? { id: t.id, color: t.color, atenuado: resaltada != null && resaltada !== t.id } : null;
};

/** Número de puerto de una celda en modo buffer (fila y columna del hilo, numeración por filas). */
export const numeroDeCelda = (hilo, columnas) => (hilo ? (hilo.fila - 1) * columnas + hilo.columna : null);

/**
 * #1894: avisos de una entrada del site según los hilos reales de su cable (`entrada.tubos` = [{tubo, hilos}]).
 * Sin hilos → rojo (no se liga); buffer con menos de `columnas` hilos → ámbar «buffer N: k de 12 hilos».
 * Solo avisa: ligar con los hilos que existen sigue permitido y el cable negro se dibuja igual.
 * @returns {Array<{nivel:'rojo'|'ambar', tipo:'sin_hilos'|'buffer_incompleto', tubo?:number, texto:string}>}
 */
export const avisosDeEntrada = (entrada, columnas = COLUMNAS_BUFFER) => {
    if (!entrada?.cable_id) return [];
    const nombre = entrada.nombre || "La entrada";
    const tubos = Array.isArray(entrada.tubos) ? entrada.tubos : [];
    if (!tubos.length || !(Number(entrada.hilos) > 0)) {
        return [{ nivel: "rojo", tipo: "sin_hilos", texto: `${nombre}: la troncal no tiene hilos registrados; no se puede ligar.` }];
    }
    return tubos
        .filter((t) => Number(t.hilos) < columnas)
        .map((t) => ({ nivel: "ambar", tipo: "buffer_incompleto", tubo: t.tubo, texto: `${nombre}: buffer ${t.tubo}: ${t.hilos} de ${columnas} hilos.` }));
};

/**
 * #1687: puertos de una troncal con buffer incompleto. Cada buffer ocupa su propia fila de `columnas` puertos
 * (un buffer de 8 hilos deja 4 huecos). `tubos` = [{tubo, hilos:[numeros]}] o [{tubo, hilos:n}] (se asume 1..n).
 * @returns {Array<{tubo:number, numero:number, puerto:number}>}
 */
export const puertosPorBuffer = (tubos, desfase = 0, columnas = COLUMNAS_BUFFER) =>
    [...(tubos || [])]
        .sort((a, b) => a.tubo - b.tubo)
        .flatMap((t, orden) => {
            const numeros = Array.isArray(t.hilos) ? t.hilos : Array.from({ length: Number(t.hilos) || 0 }, (_, i) => i + 1);
            return numeros.map((n) => ({ tubo: t.tubo, numero: n, puerto: Number(desfase) + orden * columnas + n }));
        });
