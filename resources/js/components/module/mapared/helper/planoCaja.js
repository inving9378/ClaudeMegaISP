// #1701 (Caja de servicio · S6) — geometría PURA del plano SVG de una charola. Sin Vue ni DOM: la
// pestaña Diagrama solo pinta lo que devuelve `planoCharola` (vía `planoASvg`) y el arnés de Node
// (tests/Unit/js/planoCaja.harness.mjs) lo prueba con la fixture ficticia.
// Entrada: contrato de vista (helper/cajaServicio.js, docs/mapared/caja-servicio.md).
// Campos opcionales que el contrato puede traer y aquí se respetan: hilo.charola_id, splitter.hilo_id,
// splitter.padre_salida, salida.estado ('libre' | 'reservada' | 'otra_troncal').
import { colorPorNumero, resolverColor } from "../../../../helpers/coloresFibra";
import { nomenclatura, textoEstadoHilo } from "./cajaServicio";

export const ANCHO = 960;
const M = 24; // margen
const FILA_HILO = 30;
const FILA_PUERTO = 26;
const SANGRIA_CASCADA = 60;

const ROJO = "#d32f2f";
const GRIS_MANGA = "#cfd8dc";

const hexDe = (nombreOToken, numeroRespaldo) => {
    const c = resolverColor(nombreOToken) ?? (numeroRespaldo ? colorPorNumero(numeroRespaldo) : null);
    return c ?? { hex: "#9e9e9e", texto: "white", nombre: "—" };
};

const db = (v) => `${Number(v).toFixed(2)} dB`;

// Relación «1:8» → 8 puertos de salida.
export const puertosDeRelacion = (relacion) => {
    const n = Number(String(relacion ?? "").split(":")[1]);
    return Number.isFinite(n) && n > 0 ? n : 0;
};

// Hilos de una charola. Un buffer repartido entre dos charolas (h1–6 / h7–12) se parte en bloques
// consecutivos, uno por charola, según el orden de buffer.charolas. `hilo.charola_id` manda si existe.
export const hilosDeCharola = (vista, charolaId) => {
    const salida = [];
    (vista.buffers ?? []).forEach((b) => {
        const hilos = (vista.hilos ?? []).filter((h) => h.buffer_id === b.id).sort((x, y) => x.numero - y.numero);
        const charolas = b.charolas ?? [];
        hilos.forEach((h, i) => {
            let destino;
            if (h.charola_id !== undefined && h.charola_id !== null) destino = h.charola_id;
            else if (charolas.length <= 1) destino = charolas[0];
            else destino = charolas[Math.min(charolas.length - 1, Math.floor(i / Math.ceil(hilos.length / charolas.length)))];
            if (destino === charolaId) salida.push({ hilo: h, buffer: b });
        });
    });
    return salida;
};

// Árbol de splitters de la charola: raíces (sin padre) y, debajo, sus hijos en cascada.
const arbolSplitters = (vista, charolaId) => {
    const todos = (vista.splitters ?? []).filter((s) => s.charola_id === charolaId);
    const hijosDe = (id) => todos.filter((s) => s.padre_id === id);
    return todos.filter((s) => !todos.some((p) => p.id === s.padre_id)).map(function armar(s) {
        return { splitter: s, hijos: hijosDe(s.id).map(armar) };
    });
};

const puertosDe = (vista, nodo, padre, puertoEnlace) => {
    const s = nodo.splitter;
    const n = puertosDeRelacion(s.relacion);
    const prof = padre ? (padre.prof ?? 0) + 1 : 0;
    const propias = (vista.salidas ?? []).filter((x) => x.splitter_id === s.id);
    const heredadas = padre
        ? (vista.salidas ?? []).filter((x) => x.splitter_id === padre.splitter.id && (x.cascada ?? []).length > prof && x.cascada[prof - 1] === puertoEnlace)
        : [];
    const puertos = [];
    for (let p = 1; p <= Math.max(n, 1); p++) {
        let sal = null;
        if (padre) {
            sal = heredadas.find((x) => x.cascada[prof] === p) ?? propias.find((x) => x.salida === p) ?? null;
        } else {
            sal = (vista.salidas ?? []).find((x) => x.splitter_id === s.id && (x.cascada ?? [x.salida]).length <= 1 && x.salida === p) ?? null;
        }
        puertos.push({ n: p, salida: sal });
    }
    return puertos;
};

// Puerto del padre por el que cuelga el hijo: `padre_salida`, o la primera cascada que pase por él.
const puertoEnlaceDe = (vista, padreNodo, hijo) => {
    if (hijo.splitter.padre_salida) return hijo.splitter.padre_salida;
    const prof = padreNodo.prof ?? 0;
    const c = (vista.salidas ?? []).find((x) => x.splitter_id === padreNodo.splitter.id && (x.cascada ?? []).length > prof + 1);
    return c ? c.cascada[prof] : null;
};

const lecturaDe = (vista, clienteId) => (vista.lecturas ?? []).find((l) => l.cliente_id === clienteId) ?? null;

const horaLectura = (iso) => (iso ? `${String(iso).slice(8, 10)}/${String(iso).slice(5, 7)} ${String(iso).slice(11, 16)}` : "sin lectura");

export const fechaHora = (d = new Date()) => {
    const p = (n) => String(n).padStart(2, "0");
    return `${p(d.getDate())}/${p(d.getMonth() + 1)}/${d.getFullYear()} ${p(d.getHours())}:${p(d.getMinutes())}`;
};

// Pérdida total de la charola = peor camino: fusión del hilo que alimenta cada splitter raíz + la
// suma de splitters hasta la hoja (decisión 3: la cascada suma). Sin splitters: suma de fusiones.
const perdidaTotal = (hilosCh, raices, hiloDeRaiz) => {
    const fus = (h) => (h?.estado === "fusionado" ? Number(h.perdida_db ?? 0) : 0);
    if (!raices.length) return hilosCh.reduce((a, x) => a + fus(x.hilo), 0);
    const peor = (nodo) => Number(nodo.splitter.perdida_db ?? 0) + Math.max(0, ...nodo.hijos.map(peor));
    return Math.max(...raices.map((r, i) => fus(hiloDeRaiz[i]) + peor(r)));
};

// #1746 (S11-c) — semáforo de la desviación declarada vs esperada: ≤1 dB verde, ≤3 dB ámbar, más rojo.
export const UMBRAL_VERDE_DB = 1;
export const UMBRAL_AMBAR_DB = 3;
export const semaforoDesviacion = (desviacionDb) => {
    if (desviacionDb === null || desviacionDb === undefined || !Number.isFinite(Number(desviacionDb))) return { estado: "sin_dato", hex: "#9e9e9e", texto: "sin dato" };
    const d = Math.abs(Number(desviacionDb));
    if (d <= UMBRAL_VERDE_DB) return { estado: "verde", hex: "#2e7d32", texto: "dentro de lo esperado" };
    if (d <= UMBRAL_AMBAR_DB) return { estado: "ambar", hex: "#ef6c00", texto: "desviación moderada" };
    return { estado: "rojo", hex: ROJO, texto: "desviación alta" };
};

// Contrato opcional `vista.presupuesto` (lo entrega S11-a): { tramos: [{ etiqueta, perdida_db }], esperada_dbm,
// declarada_dbm, desviacion_db? }. Sin él (o sin tramos) no se dibuja nada.
const dbm = (v) => (v === null || v === undefined || !Number.isFinite(Number(v)) ? "—" : `${Number(v).toFixed(1)} dBm`);

const dibujarPresupuesto = (add, pres, y) => {
    const tramos = pres.tramos ?? [];
    const esperada = pres.esperada_dbm;
    const declarada = pres.declarada_dbm;
    const desv = pres.desviacion_db ?? (Number.isFinite(Number(declarada)) && declarada !== null && Number.isFinite(Number(esperada)) && esperada !== null ? Number(declarada) - Number(esperada) : null);
    const sem = semaforoDesviacion(desv);
    const alto = tramos.length * 20 + 70;
    add({ t: "rect", x: M, y, w: ANCHO - 2 * M, h: alto, fill: "#fafafa", stroke: "#b0bec5", rx: 6, id: "presupuesto" });
    add({ t: "text", x: M + 12, y: y + 20, s: "Presupuesto óptico · ruta OLT → caja", size: 13, weight: "bold" });
    let yy = y + 40;
    let acum = 0;
    tramos.forEach((t, i) => {
        acum += Number(t.perdida_db ?? 0);
        add({ t: "text", x: M + 12, y: yy, s: `${i + 1}. ${t.etiqueta ?? "tramo"}`, size: 11, fill: "#37474f", id: `presupuesto-tramo-${i + 1}` });
        add({ t: "text", x: ANCHO - M - 12, y: yy, s: `${db(t.perdida_db ?? 0)} · acumulado ${db(acum)}`, size: 11, fill: "#455a64", anchor: "end" });
        yy += 20;
    });
    add({ t: "circle", cx: M + 20, cy: yy + 6, r: 7, fill: sem.hex, stroke: "#333", id: "presupuesto-semaforo" });
    add({
        t: "text", x: M + 36, y: yy + 10, size: 11, weight: "bold", fill: sem.hex,
        s: `Esperada ${dbm(esperada)} · declarada ${dbm(declarada)} · desviación ${desv === null ? "—" : (desv > 0 ? "+" : "") + Number(desv).toFixed(1) + " dB"} (${sem.texto})`,
    });
    return alto;
};

export const planoCharola = (vista, charola, { ahora = new Date(), presupuesto = false } = {}) => {
    const els = [];
    const add = (e) => els.push(e);
    const codigo = vista.caja?.codigo ?? nomenclatura(vista.caja ?? {});
    const tipo = String(vista.caja?.tipo ?? "").replace("_", " ");
    const hilosCh = hilosDeCharola(vista, charola.id);
    const raices = arbolSplitters(vista, charola.id);
    // Hilo que alimenta cada raíz: splitter.hilo_id o, en su defecto, los fusionados en orden.
    const fusionados = hilosCh.filter((x) => x.hilo.estado === "fusionado").map((x) => x.hilo);
    const hiloDeRaiz = raices.map((r, i) => (vista.hilos ?? []).find((h) => h.id === r.splitter.hilo_id) ?? fusionados[i] ?? null);
    const total = perdidaTotal(hilosCh, raices, hiloDeRaiz);
    const lecturas = vista.lecturas ?? [];
    const ultima = lecturas.map((l) => l.leida_at).filter(Boolean).sort().pop();
    const entradaDbm = vista.caja?.potencia_entrada_dbm;

    add({ t: "rect", x: 0, y: 0, w: ANCHO, h: 0, fill: "#fff", id: "fondo" });
    add({ t: "text", x: M, y: 30, s: `Plano de caja · ${codigo} · ${tipo}`, size: 20, weight: "bold" });
    add({
        t: "text", x: M, y: 52, size: 12, fill: "#455a64",
        s: `Charola ${charola.numero} · ${hilosCh.length} fusiones / ${charola.capacidad} de capacidad · pérdida total ${db(total)} · entrada ${
            entradaDbm === null || entradaDbm === undefined ? "sin dato" : Number(entradaDbm).toFixed(1) + " dBm"
        } · lectura ${ultima ? horaLectura(ultima) : "sin lectura"}`,
    });

    // --- Zona de hilos -----------------------------------------------------------------------
    const yHilos = 80;
    const altoHilos = Math.max(hilosCh.length, 1) * FILA_HILO + 24;
    const xMarco = 170;
    add({ t: "rect", x: M, y: yHilos, w: 110, h: altoHilos, fill: "#111", rx: 4, id: "cable" });
    // El rótulo va ARRIBA del bloque y las troncales DEBAJO: dentro se encimaban con «Buffer 1 · …» de la primera fila
    // y con una charola sin hilos el nombre de la troncal quedaba fuera del bloque.
    add({ t: "text", x: M, y: yHilos - 4, s: "Cable de entrada", size: 11, fill: "#37474f", weight: "bold" });
    const rutas = (vista.entradas ?? []).map((e) => e.ruta).filter(Boolean).join(" / ");
    if (rutas) add({ t: "text", x: M, y: yHilos + altoHilos + 13, s: rutas, size: 9, fill: "#546e7a" });
    add({ t: "rect", x: xMarco - 6, y: yHilos, w: ANCHO - xMarco - M + 6, h: altoHilos, fill: "none", stroke: "#78909c", dash: "6 4", rx: 6, id: "marco" });
    add({ t: "text", x: xMarco + 4, y: yHilos - 4, s: `Charola ${charola.numero}`, size: 11, fill: "#78909c" });

    const yHilo = {};
    let ultimoBuffer = null;
    hilosCh.forEach(({ hilo, buffer }, i) => {
        const y = yHilos + 24 + i * FILA_HILO;
        yHilo[hilo.id] = y;
        const cb = hexDe(buffer.color, buffer.numero);
        const ch = hexDe(hilo.color, hilo.numero);
        if (ultimoBuffer !== buffer.id) {
            add({ t: "rect", x: M + 110, y: y - 9, w: 14, h: 18, fill: cb.hex, stroke: "#333", id: `buffer-${buffer.id}` });
            add({ t: "text", x: M + 30, y: y + 4, s: `Buffer ${buffer.numero} · ${cb.nombre}`, size: 10, fill: "#fff", anchor: "start" });
            ultimoBuffer = buffer.id;
        }
        add({ t: "circle", cx: xMarco + 12, cy: y, r: 10, fill: ch.hex, stroke: "#333", id: `hilo-${hilo.id}` });
        add({ t: "text", x: xMarco + 12, y: y + 4, s: String(hilo.numero), size: 11, fill: ch.texto === "white" ? "#fff" : "#000", anchor: "middle", weight: "bold" });
        add({ t: "text", x: xMarco + 30, y: y + 4, s: ch.nombre, size: 10, fill: "#546e7a" });
        const x0 = xMarco + 80;
        if (hilo.estado === "de_linea") {
            // Termina antes del estado a la derecha (si no, la línea tachaba «De línea · 0 dB»).
            add({ t: "line", x1: x0, y1: y, x2: ANCHO - M - 140, y2: y, stroke: ch.hex === "#ffffff" ? "#999" : ch.hex, w: 3 });
            add({ t: "text", x: x0 + 90, y: y - 6, s: "de línea · 0 dB · no se abre", size: 11, fill: "#2e7d32" });
        } else if (hilo.estado === "fusionado") {
            add({ t: "line", x1: x0, y1: y, x2: x0 + 120, y2: y, stroke: ch.hex === "#ffffff" ? "#999" : ch.hex, w: 3 });
            add({ t: "ellipse", cx: x0 + 160, cy: y, rx: 34, ry: 10, fill: GRIS_MANGA, stroke: "#546e7a", id: `manga-${hilo.id}` });
            add({ t: "text", x: x0 + 160, y: y + 4, s: db(hilo.perdida_db ?? 0), size: 10, anchor: "middle" });
            add({ t: "line", x1: x0 + 194, y1: y, x2: x0 + 330, y2: y, stroke: ch.hex === "#ffffff" ? "#999" : ch.hex, w: 3 });
            add({ t: "path", d: `M${x0 + 330},${y - 6} L${x0 + 342},${y} L${x0 + 330},${y + 6} Z`, fill: "#37474f" });
            add({ t: "text", x: x0 + 350, y: y + 4, s: "a splitter", size: 11, fill: "#37474f" });
        } else {
            add({ t: "line", x1: x0, y1: y, x2: x0 + 150, y2: y, stroke: ch.hex === "#ffffff" ? "#999" : ch.hex, w: 3 });
            add({ t: "line", x1: x0 + 142, y1: y - 8, x2: x0 + 158, y2: y + 8, stroke: ROJO, w: 3, id: `corte-${hilo.id}` });
            add({ t: "line", x1: x0 + 158, y1: y - 8, x2: x0 + 142, y2: y + 8, stroke: ROJO, w: 3 });
            add({ t: "text", x: x0 + 172, y: y + 4, s: "sin continuidad", size: 11, fill: ROJO, weight: "bold" });
        }
        add({ t: "text", x: ANCHO - M - 8, y: y + 4, s: textoEstadoHilo(hilo), size: 9, fill: "#78909c", anchor: "end" });
    });

    // --- Splitters ---------------------------------------------------------------------------
    let y = yHilos + altoHilos + 30;
    const dibujar = (nodo, padreNodo, nivel, puertoEnlace, hiloEntrada) => {
        const s = nodo.splitter;
        nodo.prof = nivel;
        const puertos = puertosDe(vista, nodo, padreNodo, puertoEnlace);
        const x = M + nivel * SANGRIA_CASCADA;
        const alto = Math.max(puertos.length, 1) * FILA_PUERTO + 16;
        const y0 = y;
        add({ t: "rect", x: x + 110, y: y0, w: 130, h: alto, fill: "#e3f2fd", stroke: "#1565c0", rx: 6, id: `splitter-${s.id}` });
        add({ t: "text", x: x + 175, y: y0 + alto / 2 - 2, s: `PLC ${s.relacion}`, size: 13, weight: "bold", anchor: "middle" });
        add({ t: "text", x: x + 175, y: y0 + alto / 2 + 14, s: `pérdida ${db(s.perdida_db ?? 0)}`, size: 10, anchor: "middle", fill: "#455a64" });
        // Entrada: manga + origen.
        const yE = y0 + alto / 2;
        add({ t: "line", x1: x + 40, y1: yE, x2: x + 110, y2: yE, stroke: "#37474f", w: 2 });
        const origen = padreNodo
            ? `de salida ${puertoEnlace ?? "?"} · PLC ${padreNodo.splitter.relacion}`
            : hiloEntrada ? `hilo ${hiloEntrada.numero} · ${hexDe(hiloEntrada.color, hiloEntrada.numero).nombre}` : "origen sin definir";
        if (hiloEntrada?.estado === "fusionado" || padreNodo) {
            add({ t: "ellipse", cx: x + 70, cy: yE, rx: 26, ry: 9, fill: GRIS_MANGA, stroke: "#546e7a" });
            add({ t: "text", x: x + 70, y: yE + 3, s: padreNodo ? "cascada" : db(hiloEntrada.perdida_db ?? 0), size: 9, anchor: "middle" });
        }
        add({ t: "text", x: x + 20, y: yE - 14, s: origen, size: 10, fill: "#546e7a" });

        puertos.forEach((p, i) => {
            const yp = y0 + 12 + i * FILA_PUERTO;
            const col = colorPorNumero(p.n);
            add({ t: "line", x1: x + 240, y1: yp, x2: x + 280, y2: yp, stroke: col.hex === "#ffffff" ? "#999" : col.hex, w: 3 });
            add({ t: "circle", cx: x + 292, cy: yp, r: 10, fill: col.hex, stroke: "#333", id: `puerto-${s.id}-${p.n}` });
            add({ t: "text", x: x + 292, y: yp + 4, s: String(p.n), size: 11, anchor: "middle", weight: "bold", fill: col.texto === "white" ? "#fff" : "#000" });
            const sal = p.salida;
            const hijo = nodo.hijos.find((h) => puertoEnlaceDe(vista, nodo, h) === p.n);
            let texto;
            let fill = "#37474f";
            if (hijo) {
                texto = `cascada → PLC ${hijo.splitter.relacion} (abajo)`;
            } else if (sal?.cliente_id) {
                const cli = (vista.clientes ?? []).find((c) => c.id === sal.cliente_id);
                const lec = lecturaDe(vista, sal.cliente_id);
                const nom = nomenclatura({ ...(vista.caja ?? {}), salidas: sal.cascada ?? [sal.salida] });
                const rx = lec?.rx_dbm ?? cli?.rx_dbm;
                texto = `${nom} · ${cli?.nombre ?? "cliente"} · ${cli?.servicio ?? "—"} · ONU ${lec?.onu ?? cli?.onu ?? "—"} · Rx ${rx === null || rx === undefined ? "—" : Number(rx).toFixed(1) + " dBm"} (${horaLectura(lec?.leida_at)})`;
            } else if (sal?.estado === "reservada") {
                texto = "reservada"; fill = "#ef6c00";
            } else if (sal?.estado === "otra_troncal") {
                texto = "a otra troncal"; fill = "#6a1b9a";
            } else {
                texto = "libre"; fill = "#9e9e9e";
            }
            add({ t: "text", x: x + 312, y: yp + 4, s: texto, size: 11, fill });
        });
        y += alto + 18;
        nodo.hijos.forEach((h) => dibujar(h, nodo, nivel + 1, puertoEnlaceDe(vista, nodo, h), null));
    };
    if (!raices.length) {
        add({ t: "text", x: M, y: y + 10, s: "Esta charola no tiene splitters.", size: 12, fill: "#78909c" });
        y += 30;
    }
    raices.forEach((r, i) => dibujar(r, null, 0, null, hiloDeRaiz[i]));

    if (presupuesto && (vista.presupuesto?.tramos ?? []).length) y += dibujarPresupuesto(add, vista.presupuesto, y) + 18;

    add({ t: "text", x: M, y: y + 8, s: `Generado ${fechaHora(ahora)}`, size: 10, fill: "#90a4ae" });
    const alto = y + 24;
    els[0].h = alto;
    return { ancho: ANCHO, alto, elementos: els, titulo: `Plano de caja · ${codigo} · ${tipo}`, charola: charola.numero, perdidaTotal: total };
};

const esc = (s) => String(s).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");

// Serializa el plano a SVG (la pantalla lo inyecta con v-html, «Descargar SVG» lo baja tal cual): todo texto y todo
// valor de atributo pasa por esc(), aunque hoy los colores salgan de la lista TIA, porque el modelo llega del servidor.
export const planoASvg = (plano) => {
    const a = (e, extra = "") => `${extra}${e.stroke ? ` stroke="${esc(e.stroke)}"` : ""}${e.dash ? ` stroke-dasharray="${esc(e.dash)}"` : ""}${e.id ? ` data-id="${esc(e.id)}"` : ""}`;
    const cuerpo = plano.elementos.map((e) => {
        switch (e.t) {
            case "rect": return `<rect x="${e.x}" y="${e.y}" width="${e.w}" height="${e.h}" fill="${esc(e.fill ?? "none")}"${e.rx ? ` rx="${e.rx}"` : ""}${a(e)}/>`;
            case "circle": return `<circle cx="${e.cx}" cy="${e.cy}" r="${e.r}" fill="${esc(e.fill)}"${a(e)}/>`;
            case "ellipse": return `<ellipse cx="${e.cx}" cy="${e.cy}" rx="${e.rx}" ry="${e.ry}" fill="${esc(e.fill)}"${a(e)}/>`;
            case "line": return `<line x1="${e.x1}" y1="${e.y1}" x2="${e.x2}" y2="${e.y2}" stroke="${esc(e.stroke)}" stroke-width="${e.w ?? 1}"/>`;
            case "path": return `<path d="${esc(e.d)}" fill="${esc(e.fill)}"/>`;
            default: return `<text x="${e.x}" y="${e.y}" font-size="${e.size ?? 12}" fill="${esc(e.fill ?? "#212121")}"${e.weight ? ` font-weight="${e.weight}"` : ""}${e.anchor ? ` text-anchor="${e.anchor}"` : ""}>${esc(e.s)}</text>`;
        }
    });
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${plano.ancho} ${plano.alto}" width="${plano.ancho}" height="${plano.alto}" font-family="Arial, Helvetica, sans-serif">${cuerpo.join("")}</svg>`;
};
