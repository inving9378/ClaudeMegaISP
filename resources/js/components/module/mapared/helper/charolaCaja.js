// #1699 (Caja de servicio · S4) — lógica PURA de la pestaña Charola: modelo del lienzo, barra
// superior, validación del popover «Fusionar» y las llamadas al servidor (una función por acción).
// Sin Vue ni DOM: se prueba con tests/Unit/js/charolaCaja.harness.mjs y la fixture ficticia.
// Entrada: contrato de vista (docs/mapared/caja-servicio.md). La capacidad y el reparto de buffers
// los valida el servidor (S1); aquí solo se muestran sus errores (`mensajeError`).
import { resolverColor, colorPorNumero } from "../../../../helpers/coloresFibra";
import { hilosDeCharola } from "./planoCaja";

export const CAPACIDADES = [12, 24];
export const ALCANCES = [
    { clave: "hilo", etiqueta: "Un hilo" },
    { clave: "buffer", etiqueta: "Buffer completo" },
    { clave: "fibra", etiqueta: "Fibra completa" },
];
export const DESTINOS = [
    { clave: "linea", etiqueta: "De línea (0 dB)", requierePerdida: false },
    { clave: "corte", etiqueta: "Corte (sin continuidad)", requierePerdida: false },
    { clave: "entrada", etiqueta: "Entrada de otra troncal", requierePerdida: true },
    { clave: "splitter", etiqueta: "Splitter", requierePerdida: true },
];

const redondea = (n) => Math.round(n * 100) / 100;

export const colorDe = (nombre, numero) =>
    resolverColor(nombre) ?? (numero ? colorPorNumero(numero) : { hex: "#9e9e9e", texto: "white", nombre: "—" });

/** Hilo listo para pintar: color, estado y texto de pérdida. «de línea» = 0 dB; «corte» = sin señal. */
export const hiloVista = (hilo, buffer) => {
    const c = colorDe(hilo.color, hilo.numero);
    return {
        id: hilo.id,
        numero: hilo.numero,
        bufferId: buffer.id,
        estado: hilo.estado,
        hex: c.hex,
        color: c.nombre ?? hilo.color,
        perdidaDb: hilo.estado === "fusionado" ? Number(hilo.perdida_db) : hilo.estado === "de_linea" ? 0 : null,
        conServicio: hilo.estado !== "corte" && hilo.servicio === true,
        textoPerdida: hilo.estado === "corte" ? "sin continuidad" : `${redondea(Number(hilo.perdida_db ?? 0)).toFixed(2)} dB`,
    };
};

/**
 * Modelo de una charola: entradas → buffers → hilos (columna 1), splitters raíz (columna 2) y
 * lo que hay en la columna 3 (clientes). `hilosDeCharola` reparte un buffer entre dos charolas.
 */
export const modeloCharola = (vista, charola) => {
    const dentro = hilosDeCharola(vista, charola.id);
    const entradas = [];
    (vista.entradas ?? []).forEach((e) => {
        const buffers = (vista.buffers ?? [])
            .filter((b) => b.entrada_id === e.id)
            .map((b) => {
                const c = colorDe(b.color, b.numero);
                const hilos = dentro.filter((x) => x.buffer.id === b.id).map((x) => hiloVista(x.hilo, b));
                return { id: b.id, numero: b.numero, hex: c.hex, color: c.nombre ?? b.color, repartido: (b.charolas ?? []).length > 1, hilos };
            })
            .filter((b) => b.hilos.length);
        if (buffers.length) entradas.push({ id: e.id, ruta: e.ruta, buffers });
    });
    const hilos = entradas.flatMap((e) => e.buffers.flatMap((b) => b.hilos));
    const splitters = (vista.splitters ?? []).filter((s) => s.charola_id === charola.id);
    const ids = new Set(splitters.map((s) => s.id));
    const clientes = (vista.salidas ?? [])
        .filter((s) => ids.has(s.splitter_id) && s.cliente_id != null)
        .map((s) => ({ salida: s, cliente: (vista.clientes ?? []).find((c) => c.id === s.cliente_id) ?? null }));
    return {
        charola,
        entradas,
        hilos,
        splitters: splitters.filter((s) => !ids.has(s.padre_id)),
        clientes,
        resumen: resumenBarra(hilos, charola.capacidad),
    };
};

/** Barra superior: n/cap fusiones, pérdida total y media (solo hilos fusionados cuentan). */
export const resumenBarra = (hilos, capacidad) => {
    const fusionados = hilos.filter((h) => h.estado === "fusionado");
    const total = redondea(fusionados.reduce((a, h) => a + h.perdidaDb, 0));
    return {
        capacidad,
        fusiones: fusionados.length,
        cortes: hilos.filter((h) => h.estado === "corte").length,
        perdidaTotal: total,
        perdidaMedia: fusionados.length ? redondea(total / fusionados.length) : 0,
        llena: hilos.length >= capacidad,
        texto: `${fusionados.length}/${capacidad} fusiones`,
    };
};

/** Cable curvo (Bézier cúbica horizontal) entre dos puntos del lienzo. */
export const curvaCable = (x1, y1, x2, y2) => {
    const dx = Math.max(40, Math.abs(x2 - x1) / 2);
    return `M ${x1} ${y1} C ${x1 + dx} ${y1}, ${x2 - dx} ${y2}, ${x2} ${y2}`;
};

/** Punto medio (burbuja de dB y X del corte). */
export const puntoMedio = (x1, y1, x2, y2) => ({ x: (x1 + x2) / 2, y: (y1 + y2) / 2 });

/** Hormigas animadas solo con servicio y si el usuario no pidió menos movimiento. */
export const animarCable = (hilo, reducirMovimiento) => !reducirMovimiento && hilo.conServicio === true;

/** Valida el formulario «＋ Asignar hilos». Devuelve los problemas (vacío = válido). */
export const validarAsignacion = ({ entradaId, bufferNumero, desde, hasta }, charola, hilosActuales) => {
    const p = [];
    if (!entradaId) p.push("Elige la entrada.");
    if (!bufferNumero) p.push("Elige el buffer.");
    if (!(Number(desde) >= 1) || !(Number(hasta) >= Number(desde))) p.push("El rango «desde–hasta» no es válido.");
    else if (hilosActuales + (Number(hasta) - Number(desde) + 1) > charola.capacidad)
        p.push(`La charola solo admite ${charola.capacidad} hilos.`);
    return p;
};

/** Valida el popover «Fusionar». Devuelve los problemas (vacío = válido). */
export const validarFusion = (f) => {
    const p = [];
    if (!ALCANCES.some((a) => a.clave === f.alcance)) p.push("Elige el alcance.");
    const destino = DESTINOS.find((d) => d.clave === f.destino);
    if (!destino) return [...p, "Elige el destino."];
    if (destino.requierePerdida) {
        const v = Number(f.perdidaDb);
        if (f.perdidaDb === "" || f.perdidaDb == null || !Number.isFinite(v) || v < 0 || v > 5) p.push("La pérdida debe estar entre 0 y 5 dB.");
    }
    if (f.destino === "entrada" && (!f.entradaId || !f.bufferNumero || !f.hiloInicial)) p.push("Indica la entrada, el buffer y el hilo inicial.");
    if (f.destino === "splitter" && !f.splitterId) p.push("Elige el splitter.");
    if (f.alcance === "hilo" && !f.hiloId) p.push("Elige el hilo.");
    if (f.alcance === "buffer" && !f.bufferId) p.push("Elige el buffer.");
    return p;
};

// ---- Servidor: UNA función por acción (S1 documenta el contrato; la guardia ajusta URLs al integrar) ----
export const baseCaja = (layerId) => `/mapa-red/api/cajas/${layerId}`;
export const urlsCharola = (layerId, charolaId) => {
    const b = baseCaja(layerId);
    const c = `${b}/charolas/${charolaId}`;
    return {
        asignarHilos: `${c}/hilos`,
        fusionar: `${c}/fusiones`,
        deshacerFusion: (hiloId) => `${c}/fusiones/${hiloId}`,
        marcarCorte: `${c}/cortes`,
        quitarCorte: (hiloId) => `${c}/cortes/${hiloId}`,
        crearSplitter: `${c}/splitters`,
        quitarEntrada: (entradaId) => `${b}/entradas/${entradaId}`,
    };
};

const llamar = async (metodo, url, datos) => (await axios.request({ method: metodo, url, data: datos })).data;
export const asignarHilos = (layerId, charolaId, datos) => llamar("post", urlsCharola(layerId, charolaId).asignarHilos, datos);
export const fusionar = (layerId, charolaId, datos) => llamar("post", urlsCharola(layerId, charolaId).fusionar, datos);
export const deshacerFusion = (layerId, charolaId, hiloId) => llamar("delete", urlsCharola(layerId, charolaId).deshacerFusion(hiloId));
export const marcarCorte = (layerId, charolaId, datos) => llamar("post", urlsCharola(layerId, charolaId).marcarCorte, datos);
export const quitarCorte = (layerId, charolaId, hiloId) => llamar("delete", urlsCharola(layerId, charolaId).quitarCorte(hiloId));
export const crearSplitter = (layerId, charolaId, datos) => llamar("post", urlsCharola(layerId, charolaId).crearSplitter, datos);
export const quitarEntrada = (layerId, charolaId, entradaId) => llamar("delete", urlsCharola(layerId, charolaId).quitarEntrada(entradaId));

/** Error del servidor (422 de capacidad o de reparto de buffer) en texto para mostrar tal cual. */
export const mensajeError = (e) => {
    const d = e?.response?.data;
    if (d?.errors) return Object.values(d.errors).flat().join(" ");
    return d?.message ?? e?.message ?? "No se pudo completar la acción.";
};

// ---- Lienzo: geometría fija (px). Cada hilo ocupa una fila; la columna 1 se apila de arriba abajo ----
export const GEO = { colW: 250, gap: 190, cabecera: 44, buffer: 26, hilo: 26, margen: 12, cardSep: 14, splitterH: 120, splitterW: 170, clienteH: 44 };

/**
 * Posiciones del lienzo para `modeloCharola`: tarjetas de entrada (col. 1), un hueco por splitter
 * (col. 2, lo dibuja S5) y un hueco por cliente (col. 3). Devuelve también los cables: del borde
 * derecho de cada hilo al splitter (o al destino de la col. 3 si no hay splitter). Los cortes llevan
 * `corteEn` (punto medio) para la X roja.
 */
export const disposicionLienzo = (modelo) => {
    const G = GEO;
    let y = G.margen;
    const tarjetas = modelo.entradas.map((e) => {
        const top = y;
        y += G.cabecera;
        const buffers = e.buffers.map((b) => {
            const btop = y;
            y += G.buffer;
            const hilos = b.hilos.map((h) => {
                const fila = { hilo: h, y: y + G.hilo / 2 };
                y += G.hilo;
                return fila;
            });
            return { buffer: b, y: btop, hilos };
        });
        const t = { entrada: e, y: top, alto: y - top, buffers };
        y += G.cardSep;
        return t;
    });
    const alto = Math.max(y, G.margen * 2 + Math.max(modelo.splitters.length * (G.splitterH + G.cardSep), modelo.clientes.length * (G.clienteH + G.cardSep)));
    const x2 = G.colW + G.gap; // inicio de la col. 2
    const splitters = modelo.splitters.map((s, i) => ({ splitter: s, x: x2, y: G.margen + i * (G.splitterH + G.cardSep), w: G.splitterW, h: G.splitterH }));
    const x3 = x2 + G.splitterW + G.gap;
    const clientes = modelo.clientes.map((c, i) => ({ ...c, x: x3, y: G.margen + i * (G.clienteH + G.cardSep), h: G.clienteH }));
    const destinoY = splitters.length ? splitters[0].y + 24 : G.margen + 20;
    const destinoX = splitters.length ? x2 : x3;
    const cables = tarjetas.flatMap((t) =>
        t.buffers.flatMap((b) =>
            b.hilos.map(({ hilo, y: hy }) => ({
                id: hilo.id,
                hilo,
                d: curvaCable(G.colW, hy, destinoX, destinoY),
                burbuja: hilo.estado === "fusionado" ? puntoMedio(G.colW, hy, destinoX, destinoY) : null,
                corteEn: hilo.estado === "corte" ? puntoMedio(G.colW, hy, destinoX, destinoY) : null,
            }))
        )
    );
    return { tarjetas, splitters, clientes, cables, ancho: x3 + 240, alto };
};
