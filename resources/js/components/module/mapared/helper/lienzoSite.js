// #1332 (Fase B de #1330) — reglas del lienzo del site (racks y entradas se arrastran directo y se
// guardan al soltar; decisión de Irving del 2026-11-12). Gemela de
// app/Modules/Addons/MapaRed/Support/DisposicionLienzo.php. Sin imports: se prueba con Node.
//
// Una caja: { clave: "rack-12" | "entrada-7", tipo: "rack" | "entrada", nombre, x, y, ancho, alto }

/** Ajusta a la cuadrícula y no deja pasar de la orilla mínima. */
export const ajustar = (v, paso = 10, min = 20) => Math.max(min, Math.round(v / paso) * paso);

/** ¿Los rectángulos se tocan dejando `sep` px de separación? (sep = 0: se enciman) */
export const seTocan = (a, b, sep = 0) =>
    a.x < b.x + b.ancho + sep &&
    b.x < a.x + a.ancho + sep &&
    a.y < b.y + b.alto + sep &&
    b.y < a.y + a.alto + sep;

/** El cuarto empieza en la esquina del lienzo y mide { ancho, alto } px. */
export const fueraDelCuarto = (c, cuarto) => c.x + c.ancho > cuarto.ancho || c.y + c.alto > cuarto.alto;

/**
 * Revisa SOLO lo que se movió contra todo lo demás (lo que ya estaba encimado de antes no bloquea).
 * @returns {Array<{clave:string, motivo:string}>} vacío = válido
 */
export const conflictos = (cajas, movidas, pasillo = 80, margen = 10, min = 20, cuarto = null) => {
    const errores = [];
    for (const clave of movidas) {
        // El cuarto cambió de tamaño: no puede dejar fuera a ningún rack (las entradas van libres).
        if (clave === "cuarto") {
            const fuera = cuarto && cajas.find((c) => c.tipo === "rack" && fueraDelCuarto(c, cuarto));
            if (fuera) errores.push({ clave, motivo: `El cuarto dejaría fuera a «${fuera.nombre}».` });
            continue;
        }
        const m = cajas.find((c) => c.clave === clave);
        if (!m) continue;
        if (m.x < min || m.y < min) {
            errores.push({ clave, motivo: `Se sale del lienzo: la orilla es ${min} px arriba y a la izquierda.` });
            continue;
        }
        if (cuarto && m.tipo === "rack" && fueraDelCuarto(m, cuarto)) {
            errores.push({ clave, motivo: "Se sale del cuarto: agrándalo desde su esquina o acomódalo dentro." });
            continue;
        }
        for (const o of cajas) {
            if (o.clave === clave) continue;
            const sep = m.tipo === "rack" && o.tipo === "rack" ? pasillo : margen;
            if (seTocan(m, o, 0)) {
                errores.push({ clave, motivo: `Quedaría encima de «${o.nombre}».` });
                break;
            }
            if (seTocan(m, o, sep)) {
                errores.push({
                    clave,
                    motivo:
                        sep === pasillo
                            ? `Quedaría a menos de ${pasillo} px de «${o.nombre}»: deja el pasillo para las líneas.`
                            : `Quedaría pegado a «${o.nombre}» (mínimo ${margen} px).`,
                });
                break;
            }
        }
    }
    return errores;
};

/**
 * Primer lugar libre para una caja nueva de `ancho`×`alto` (rack nuevo): se prueban la orilla y los
 * puntos justo a la derecha y justo debajo de cada caja, de arriba a abajo y de izquierda a derecha,
 * respetando el pasillo entre racks; si nada cabe dentro de `anchoMax`, va debajo de todo.
 */
export const primerHueco = (cajas, ancho, alto, { pasillo = 80, margen = 10, min = 20, paso = 10, anchoMax = Infinity } = {}) => {
    const xs = new Set([min]);
    const ys = new Set([min]);
    for (const c of cajas) {
        const sep = c.tipo === "rack" ? pasillo : margen;
        xs.add(Math.ceil((c.x + c.ancho + sep) / paso) * paso);
        ys.add(Math.ceil((c.y + c.alto + sep) / paso) * paso);
    }
    const candidatos = [];
    for (const y of ys) for (const x of xs) candidatos.push({ x, y });
    candidatos.sort((a, b) => a.y - b.y || a.x - b.x);
    for (const p of candidatos) {
        if (p.x + ancho > anchoMax) continue;
        const nueva = { tipo: "rack", x: p.x, y: p.y, ancho, alto };
        const choca = cajas.some((c) => seTocan(nueva, c, c.tipo === "rack" ? pasillo : margen));
        if (!choca) return p;
    }
    const fondo = cajas.reduce((m, c) => Math.max(m, c.y + c.alto), 0);
    return { x: min, y: Math.ceil((fondo + pasillo) / paso) * paso };
};

/**
 * Decisión de Irving (12-nov, tras probar): si lo soltado choca, NO regresa a su lugar: se acomoda en
 * el lugar válido más cercano a donde se soltó, pegado al límite de la separación (80 px entre racks,
 * 10 px con entradas), dentro del cuarto y de la orilla. Se prueban los puntos justo a la izquierda,
 * derecha, arriba y abajo de cada caja con la que choca (y de nuevo desde ahí, unos pasos).
 * @returns {{x:number, y:number, ajustada:boolean} | null} null = no hay lugar cerca
 */
export const resolverPosicion = (cajas, clave, { pasillo = 80, margen = 10, min = 20, paso = 10, cuarto = null, pasos = 4 } = {}) => {
    const m = cajas.find((c) => c.clave === clave);
    if (!m) return null;
    const otras = cajas.filter((c) => c.clave !== clave);
    const sepCon = (o) => (m.tipo === "rack" && o.tipo === "rack" ? pasillo : margen);
    const encajar = ({ x, y }) => {
        x = Math.max(min, x);
        y = Math.max(min, y);
        if (cuarto && m.tipo === "rack") {
            x = Math.max(min, Math.min(x, cuarto.ancho - m.ancho));
            y = Math.max(min, Math.min(y, cuarto.alto - m.alto));
        }
        return { x, y };
    };
    const choques = (p) => otras.filter((o) => seTocan({ ...m, ...p }, o, sepCon(o)));
    const valido = (p) => choques(p).length === 0 && !(cuarto && m.tipo === "rack" && fueraDelCuarto({ ...m, ...p }, cuarto));
    const haciaArriba = (v) => Math.ceil(v / paso) * paso;
    const haciaAbajo = (v) => Math.floor(v / paso) * paso;

    const inicio = encajar({ x: m.x, y: m.y });
    if (valido(inicio)) return { ...inicio, ajustada: inicio.x !== m.x || inicio.y !== m.y };

    const vistos = new Set([`${inicio.x},${inicio.y}`]);
    const validos = [];
    let frontera = [inicio];
    for (let n = 0; n < pasos && frontera.length; n++) {
        const siguiente = [];
        for (const p of frontera) {
            for (const o of choques(p)) {
                const s = sepCon(o);
                for (const c of [
                    { x: haciaAbajo(o.x - m.ancho - s), y: p.y },
                    { x: haciaArriba(o.x + o.ancho + s), y: p.y },
                    { x: p.x, y: haciaAbajo(o.y - m.alto - s) },
                    { x: p.x, y: haciaArriba(o.y + o.alto + s) },
                ]) {
                    const q = encajar(c);
                    const k = `${q.x},${q.y}`;
                    if (vistos.has(k)) continue;
                    vistos.add(k);
                    (valido(q) ? validos : siguiente).push(q);
                }
            }
        }
        frontera = siguiente;
    }
    if (!validos.length) return null;
    const dist = (q) => Math.hypot(q.x - m.x, q.y - m.y);
    validos.sort((a, b) => dist(a) - dist(b));
    return { ...validos[0], ajustada: true };
};

/**
 * #3000 (decisión de Irving, 14-dic: «racks legibles sin límite»): los racks del site van en una sola fila, en el
 * orden de la lista, todos con el mismo ancho legible y la misma separación (el pasillo). Solo es la vista: no se
 * guarda ni depende del ancho del cuarto. Devuelve la x de cada rack.
 * @returns {number[]}
 */
export const filaDeRacks = (n, { ancho, pasillo = 80, min = 20 } = {}) =>
    Array.from({ length: Math.max(0, n) }, (_, i) => min + i * (ancho + pasillo));

/**
 * #3000 (punto 6: «mantener el orden actual»): orden de la fila. La primera vez es el que se ve hoy, de izquierda a
 * derecha (y de arriba abajo) por la posición guardada; después se conserva y un rack nuevo va al final. Ids.
 * @param {Array<{id:number, x:number, y:number}>} racks
 * @param {number[]} previo
 * @returns {number[]}
 */
export const ordenDeFila = (racks, previo = []) => {
    const vivos = new Set(racks.map((r) => r.id));
    const orden = previo.filter((id) => vivos.has(id));
    const nuevos = racks.filter((r) => !orden.includes(r.id));
    if (!orden.length) nuevos.sort((a, b) => (Number(a.x) || 0) - (Number(b.x) || 0) || (Number(a.y) || 0) - (Number(b.y) || 0));
    return [...orden, ...nuevos.map((r) => r.id)];
};

/**
 * #3000: el borde del cuarto crece para envolver a todos los racks (ancho = el último rack + margen; alto = el rack
 * más alto + margen), con un mínimo. Sin racks: null (se queda el tamaño guardado). Los metros del cuarto no cambian.
 * @param {Array<{x:number, y:number, ancho:number, alto:number}>} racks
 * @returns {{ancho:number, alto:number} | null}
 */
export const cuartoDeFila = (racks, { margen = 80, minimo = { ancho: 400, alto: 300 } } = {}) => {
    if (!racks.length) return null;
    const ancho = Math.max(...racks.map((r) => r.x + r.ancho)) + margen;
    const alto = Math.max(...racks.map((r) => r.y + r.alto)) + margen;
    return { ancho: Math.max(minimo.ancho, Math.ceil(ancho)), alto: Math.max(minimo.alto, Math.ceil(alto)) };
};

/** #1430: ancho (px del viewBox = px en pantalla a 100 %) de la placa de un equipo; 480 mínimo (24 puertos por fila con su número). */
export const ANCHO_PLACA_MIN = 480;
export const anchoPlaca = (device) => {
    const ps = (device?.ports || []).filter((p) => p.pos_x != null && p.pos_y != null);
    if (!ps.length) return ANCHO_PLACA_MIN;
    return Math.max(ANCHO_PLACA_MIN, Math.ceil(Math.max(...ps.map((p) => Number(p.pos_x))) + 6 + 12 + 6));
};
/** Ancho común de todos los racks del site: el del equipo más ancho + el relleno del bastidor. */
export const anchoRackSite = (equiposPorRack, relleno = 40) => {
    const todos = Object.values(equiposPorRack || {}).flat();
    return Math.max(...todos.map((d) => anchoPlaca(d)), ANCHO_PLACA_MIN) + relleno;
};
