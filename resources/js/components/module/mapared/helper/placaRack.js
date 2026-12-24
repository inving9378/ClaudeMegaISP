// #1595 — reglas puras de la placa de un equipo dentro del rack del site: alto por U, ancho del rack,
// bahías y columnas de puertos, numeración, tramos de U libres y el texto de detalle de un puerto.
// Sin imports de la app: se prueba tal cual con Node (tests/Unit/js/placaRack.harness.mjs). Solo importa su hermano
// disposicionRack.js (#1663: el motor único de disposición de puertos y su gemelo PHP viven ahí).
import { etiquetaRegla, lugaresGuardados, normalizarDisposicion, posicionesPuertos } from "./disposicionRack.js";
import { pulidoDePuerto } from "./tipoConector.js";

/** Ancho : alto de 1U de un equipo de 19" (19 : 1.75 ≈ 10.9). */
export const RELACION_U = 19 / 1.75;
/** Poste + relleno del bastidor: 12 px a cada lado del equipo. */
export const MARCO_RACK = 24;
/** Ancho de rack al que se apunta (se limita al espacio libre de cada site). */
export const ANCHO_RACK_OBJETIVO = 640;
/** Cabecera compacta de cada equipo, dentro de su altura en U. */
export const CABECERA = 20;
export const PAD_X = 10;
export const PAD_Y = 3;
export const GAP = 5;
export const GAP_BAHIA = 14;
/** #3146: separación entre puertos de un equipo activo (switch/router): pegados. */
export const GAP_ACTIVO = 2;
/** Alto de cada U libre con la franja expandida (sin equipo que dibujar). */
export const ALTO_U_LIBRE = 20;

export const MINIMO = { ancho: 36, alto: 30 };
/** ODF de muchos puertos: se acepta un puerto algo menor antes de avisar. */
export const MINIMO_ODF_DENSO = { ancho: 30, alto: 26 };
export const ODF_DENSO_DESDE = 73;
/** Hasta aquí un organizador cabe en una fila doble de una bahía; más allá, sin cuadrícula, va de 12 en 12. */
export const TOPE_FILA_DOBLE = 24;

export const COLOR_CONECTOR = { apc: "#639922", upc: "#1E88E5", cobre: "#888780", sindato: "#B4B2A9" };

const TIPOS_FIBRA = ["organizer", "splitter"];

/**
 * Piso del alto de 1U: cabecera (20) + relleno (6) + puerto mínimo de 30 px. Decisión de Irving
 * (17-nov): en 1U la cabecera va dentro y el puerto mide 30 px o más; en un site con racks
 * angostos la escala proporcional dejaría 1U sin puertos visibles.
 */
export const ALTO_U_MIN = 56;

/** Alto en px de 1U para un equipo de `anchoEquipo` px (19" : 1.75"), nunca menos de ALTO_U_MIN. */
export const altoU = (anchoEquipo) => Math.max(ALTO_U_MIN, anchoEquipo / RELACION_U);

/**
 * Ancho común de los racks de un site: `objetivo` px, limitado para que ningún rack invada el pasillo
 * del rack de su derecha ni se salga del cuarto. Nunca menos que `minimo` (el ancho que ya tenía).
 * No mueve racks: solo decide cuánto miden. Conservador: cuenta cualquier rack a la derecha, esté o no
 * a la misma altura.
 * @param {Array<{x:number}>} racks posición izquierda guardada de cada rack
 */
export const anchoRackObjetivo = (racks, { objetivo = ANCHO_RACK_OBJETIVO, pasillo = 80, minimo = 0, cuartoAncho = null } = {}) => {
    let disponible = objetivo;
    for (const r of racks) {
        if (cuartoAncho) disponible = Math.min(disponible, cuartoAncho - r.x);
        for (const s of racks) {
            if (s !== r && s.x > r.x) disponible = Math.min(disponible, s.x - r.x - pasillo);
        }
    }
    return Math.max(minimo, Math.floor(Math.min(objetivo, disponible)));
};

/** Ancho mínimo de un rack de 19" proporcional a su 1U mínima (ALTO_U_MIN × 19 : 1.75 + marco). Referencia; no se impone al rack. */
export const ANCHO_RACK_19 = Math.ceil(ALTO_U_MIN * RELACION_U) + MARCO_RACK;
/** Ancho estimado de una letra de la etiqueta de un puerto, en px. */
const PX_LETRA = 7;

/**
 * #2970 (fase 2a de #2968): ancho que pide un equipo para que quepan sus puertos de la fila más larga con su etiqueta
 * (celda = el mayor de MINIMO.ancho y el texto de la etiqueta) más el marco del rack. Usa las posiciones guardadas
 * (#2944) con respaldo a la fórmula. Sin puertos: 0.
 * @param {{ports?:Array, data?:object}} device
 */
export const anchoPedidoEquipo = (device) => {
    const puertos = (device?.ports || []).filter((p) => p.pos_x == null || p.pos_y == null);
    if (!puertos.length) return 0;
    const formula = posicionesPuertos(puertos.length, device?.data?.disposicion).posiciones;
    const { lugares, columnas } = lugaresGuardados(puertos, formula);
    const celdaFila = new Map();
    lugares.forEach((l, i) => {
        const texto = l.etiqueta ?? String(puertos[i]?.name ?? "").match(/(\d+)\s*$/)?.[1] ?? "";
        celdaFila.set(l.fila, (celdaFila.get(l.fila) ?? 0) + Math.max(MINIMO.ancho, texto.length * PX_LETRA + 8) + GAP);
    });
    const fila = Math.max(0, ...celdaFila.values()) - GAP;
    return columnas ? Math.ceil(fila + 2 * PAD_X + MARCO_RACK) : 0;
};

/** #2970: ancho uniforme mínimo del rack = el que pide su equipo más exigente (máx. de puertos por fila + etiquetas). */
export const anchoRackPorFila = (equiposPorRack) =>
    Math.min(ANCHO_RACK_OBJETIVO, Math.max(0, ...Object.values(equiposPorRack || {}).flat().map(anchoPedidoEquipo)));

const numeroDe = (nombre) => {
    const m = String(nombre ?? "").match(/(\d+)\s*$/);
    return m ? Number(m[1]) : null;
};

/** Ordena por el número del nombre (estable; los que no tienen número van al final en su orden). */
export const ordenarPorNumero = (puertos) =>
    puertos
        .map((p, i) => ({ p, i, n: numeroDe(p?.name) }))
        .sort((a, b) => (a.n === null) - (b.n === null) || (a.n ?? 0) - (b.n ?? 0) || a.i - b.i)
        .map((x) => x.p);

/** Una bahía de servicio aparte solo para pocos puertos (consola, uplink, entrada del splitter). */
export const MAX_SERVICIO = 4;

/**
 * Puertos de la bahía principal y los de servicio, ya ordenados por número. Si los «otros» son más
 * de MAX_SERVICIO no son de servicio (hay equipos con tantos puertos de consola como de datos):
 * van en la principal, después de los principales, y se marcan como servicio en la celda.
 */
export const separarPuertos = (tipo, puertos) => {
    const principalPorTipo = { olt: "out", router: "in", switch: "in", splitter: "out" };
    const principal = principalPorTipo[tipo];
    if (!principal) return { principales: ordenarPorNumero(puertos), secundarios: [] };
    const propios = ordenarPorNumero(puertos.filter((p) => p.type === principal));
    const otros = ordenarPorNumero(puertos.filter((p) => p.type !== principal));
    if (!propios.length || otros.length > MAX_SERVICIO) return { principales: [...propios, ...otros], secundarios: [] };
    return { principales: propios, secundarios: otros };
};

/** Número visible del puerto: el del nombre con ceros a la izquierda; sin número, el nombre; sin nombre, su posición. */
export const etiquetaPuerto = (nombre, indice, total) => {
    const digitos = Math.max(2, String(Math.max(1, total)).length);
    const m = String(nombre ?? "").match(/(\d+)\s*$/);
    if (m) return m[1].padStart(digitos, "0");
    const texto = String(nombre ?? "").trim();
    return texto !== "" ? texto : String(indice + 1).padStart(digitos, "0");
};

export const minimoPara = (tipo, n) => (tipo === "organizer" && n >= ODF_DENSO_DESDE ? MINIMO_ODF_DENSO : MINIMO);

const altoMaximo = (tipo, anchoPuerto) => (TIPOS_FIBRA.includes(tipo) ? Math.min(44, anchoPuerto) : 40);

/**
 * Bahías de los puertos principales: [{ n, cols }].
 *  - Organizador/ODF: ≤ 24 → 1 bahía de 12; más de 24 sin cuadrícula guardada → UNA bahía de 12 por fila
 *    (un buffer por fila, filas = ceil(n/12)). Splitter: ≤ 24 → 1 bahía de 12; 25 a 72 → 2 bahías con
 *    ceil((n/2) / filasDisponibles) columnas; ≥ 73 → 2 bahías de 8.
 *  - OLT: 1 bahía de 8 (2 filas para 16 PON); más de 16 → 2 filas con más columnas.
 *  - Router, switch y demás: 1 bahía de 10 columnas (hasta 10 por fila; con menos puertos los lugares
 *    sobrantes quedan vacíos, igual que el ODF chico, para que el puerto no se estire).
 */
export const reglaBahias = (tipo, n, filasDisponibles = 1) => {
    if (n <= 0) return [];
    if (TIPOS_FIBRA.includes(tipo)) {
        if (n <= TOPE_FILA_DOBLE) return [{ n, cols: 12 }];
        if (tipo === "organizer") return [{ n, cols: HILOS_POR_BUFFER }];
        const a = Math.ceil(n / 2);
        const cols = n >= ODF_DENSO_DESDE ? 8 : Math.ceil(a / Math.max(1, filasDisponibles));
        return [
            { n: a, cols },
            { n: n - a, cols },
        ];
    }
    if (tipo === "olt") return [{ n, cols: n <= 16 ? 8 : Math.ceil(n / 2) }];
    return [{ n, cols: 10 }];
};

const r1 = (v) => Math.round(v * 10) / 10;

/**
 * #3146: tamaño del puerto de un equipo activo (RJ45/SFP) a escala 1; único lugar donde se define. `PUERTO_PISO` es lo
 * menos que se acepta cuando ni repartiendo en más renglones caben a ese tamaño (p. ej. 19 o más en una fila de 1U);
 * por debajo del piso se avisa.
 */
export const PUERTO_FISICO = { ancho: 30, alto: 24 };
export const PUERTO_PISO = { ancho: 22, alto: 18 };
export const esEquipoActivo = (tipo) => !TIPOS_FIBRA.includes(tipo) && tipo !== "olt";

/** #3146: lugar (desde 1) de un puerto cuando cada renglón se parte en `k` renglones de `cols` columnas; solo dibujo. */
export const lugarEnvuelto = (fila, columna, envuelta) =>
    envuelta
        ? { fila: (fila - 1) * envuelta.k + Math.floor((columna - 1) / envuelta.cols) + 1, columna: ((columna - 1) % envuelta.cols) + 1 }
        : { fila, columna };

/**
 * #3146: si los puertos de un equipo activo no caben a lo ancho con su tamaño, saltan de renglón (sin achicarse) SIEMPRE
 * que el alto del equipo lo permita. Cambia `bahias` en sitio y devuelve {cols, k}; null = no hizo falta o no cabe.
 */
const envolverRenglones = (bahias, zonaAncho, zonaAlto) => {
    const [principal, ...otras] = bahias;
    if (!principal || principal.secundaria) return null;
    const anchoCon = (lista) =>
        (zonaAncho - lista.reduce((t, b) => t + (b.cols - 1) * GAP_ACTIVO, 0) - (lista.length - 1) * GAP_BAHIA) / lista.reduce((t, b) => t + b.cols, 0);
    if (anchoCon(bahias) >= PUERTO_FISICO.ancho) return null;
    for (let k = 2; k <= principal.cols; k++) {
        const cols = Math.ceil(principal.cols / k);
        const filas = principal.filas * k;
        if (filas * PUERTO_FISICO.alto + (filas - 1) * GAP_ACTIVO > zonaAlto) return null;
        const lista = [
            { ...principal, cols, filas },
            ...otras.map((b) => ({ ...b, cols: Math.ceil(b.n / filas), filas: Math.ceil(b.n / Math.ceil(b.n / filas)) })),
        ];
        if (anchoCon(lista) >= PUERTO_FISICO.ancho) {
            lista.forEach((b, i) => Object.assign(bahias[i], b));
            return { cols, k };
        }
    }
    return null;
};

/**
 * Cómo se acomodan los puertos en la zona de puertos de un equipo de `ancho` × `alto` px (el alto
 * SIN la cabecera). El tamaño del puerto sale del espacio; si queda bajo el mínimo NO se encoge:
 * `aviso` = true y se dibuja con el mínimo (lo que no quepa queda recortado).
 * @returns {{bahias: Array<{n:number, cols:number, filas:number, desde:number, secundaria:boolean, ancho:number}>,
 *            filas:number, anchoPuerto:number, altoPuerto:number, minimo:{ancho:number, alto:number}, aviso:boolean}}
 */
export const disposicionPuertos = ({ tipo, principales, secundarios = 0, ancho, alto, cuadricula = null, motor = null, fibrasAbajo = true }) => {
    const minimo = esEquipoActivo(tipo) ? PUERTO_PISO : minimoPara(tipo, principales); // #3146: el equipo activo acepta hasta el piso
    // #1657: con cuadrícula pedida y rótulos de buffer, la columna de rótulos sale del ancho de los puertos.
    // #1672: el rótulo es SIEMPRE el corto («B1…B8»); el nombre completo va en el tooltip.
    const anchoRotulo = cuadricula?.buffer ? ANCHO_BUFFER_CORTO : 0;
    const rotulos = anchoRotulo ? anchoRotulo + GAP : 0;
    const zonaAncho = Math.max(0, ancho - 2 * PAD_X - rotulos);
    // #1663: en modo buffer, los encabezados de colores de fibra (arriba y abajo) salen del alto de los puertos.
    const encabezados = cuadricula?.buffer ? (fibrasAbajo ? 2 : 1) * ENCABEZADO_FIBRA : 0;
    const zonaAlto = Math.max(0, alto - 2 * PAD_Y - encabezados);
    const filasDisponibles = Math.max(1, Math.floor((zonaAlto + GAP) / (minimo.alto + GAP)));
    // #1657: la cuadrícula que pidió el usuario se dibuja tal cual, UNA sola, sin partirla en bahías.
    // #1663: router/switch con su disposición (motor único): una bahía de las columnas y filas que da el motor.
    const forma = cuadricula ?? (motor ? { cols: Math.max(1, motor.columnas), filas: motor.filas } : null);
    const reglas = forma && principales > 0 ? [{ n: principales, cols: forma.cols }] : reglaBahias(tipo, principales, filasDisponibles);
    const bahias = reglas.map((b) => ({ ...b, filas: Math.max(Math.ceil(b.n / b.cols), forma ? forma.filas : 0), secundaria: false }));
    const filasPrincipales = bahias.length ? Math.max(...bahias.map((b) => b.filas)) : 1;
    if (secundarios > 0) {
        const cols = Math.ceil(secundarios / filasPrincipales);
        bahias.push({ n: secundarios, cols, filas: Math.ceil(secundarios / cols), secundaria: true });
    }
    if (!bahias.length) {
        return { bahias: [], filas: 0, anchoPuerto: 0, anchoLibre: 0, altoPuerto: 0, minimo, aviso: false, anchoRotulo: 0 };
    }
    let desde = 0;
    for (const b of bahias) {
        b.desde = b.secundaria ? 0 : desde;
        if (!b.secundaria) desde += b.n;
    }
    // #2992: equipo activo (switch/router…). #3146: puertos de PUERTO_FISICO o más, pegados (GAP_ACTIVO), a todo lo
    // ancho; si no caben saltan de renglón, y si el alto no lo permite se reparte el ancho (nunca menos del piso).
    const fisico = esEquipoActivo(tipo);
    const gap = fisico ? GAP_ACTIVO : GAP;
    const envuelta = fisico ? envolverRenglones(bahias, zonaAncho, zonaAlto) : null;
    const filas = Math.max(...bahias.map((b) => b.filas));
    const totalCols = bahias.reduce((t, b) => t + b.cols, 0);
    const huecos = bahias.reduce((t, b) => t + (b.cols - 1) * gap, 0) + (bahias.length - 1) * GAP_BAHIA;
    const anchoLibre = (zonaAncho - huecos) / totalCols;
    const altoFila = (zonaAlto - (filas - 1) * gap) / filas;
    const aviso = anchoLibre < minimo.ancho || altoFila < minimo.alto;
    const anchoPuerto = Math.max(minimo.ancho, anchoLibre);
    const altoPuerto = Math.max(minimo.alto, Math.min(altoFila, fisico ? Math.min(anchoPuerto, 40) : altoMaximo(tipo, anchoPuerto)));
    for (const b of bahias) {
        if (fisico) {
            b.gap = gap;
            b.ancho = r1(Math.max(b.cols * anchoPuerto + (b.cols - 1) * gap, (zonaAncho - huecos) * (b.cols / totalCols) + (b.cols - 1) * gap));
        } else b.ancho = r1(b.cols * anchoPuerto + (b.cols - 1) * GAP + (b.secundaria ? 0 : rotulos));
    }
    return { bahias, filas, anchoPuerto: r1(anchoPuerto), anchoLibre: r1(anchoLibre), altoPuerto: r1(altoPuerto), minimo, aviso, anchoRotulo, fisico, gap, envuelta };
};

// ── #2079: ningún puerto partido en el borde ─────────────────────────────────────────────────────
/** Franja que se reserva en el costado recortado para el aviso «+N» y la llegada de sus cables. */
export const AVISO_FUERA = 26;

/**
 * Cuando los puertos no caben a lo ancho, solo se ven las columnas ENTERAS: por cada bahía, la primera y la última
 * columna (desde 1) que caben completas dejando libre la franja del aviso en el lado recortado. null = caben todos
 * (o aún no se conoce el ancho) y no se oculta nada. Una bahía sin columnas enteras queda con desde > hasta.
 * @returns {Array<{desde:number, hasta:number}>|null}
 */
export const columnasEnteras = ({ bahias, anchoRotulo = 0, ancho, anclaDer = false }) => {
    if (!(ancho > 0) || !bahias.length) return null;
    const contenido = 2 * PAD_X + bahias.reduce((t, b) => t + b.ancho, 0) + (bahias.length - 1) * GAP_BAHIA;
    if (contenido - PAD_X <= ancho + 0.5) return null;
    const min = (anclaDer ? AVISO_FUERA : 0) - 0.5;
    const max = ancho - (anclaDer ? 0 : AVISO_FUERA) + 0.5;
    let x = PAD_X + (anclaDer ? ancho - contenido : 0);
    return bahias.map((b) => {
        const rotulo = anchoRotulo && !b.secundaria ? anchoRotulo + GAP : 0;
        const gap = b.gap ?? GAP;
        const w = (b.ancho - rotulo - (b.cols - 1) * gap) / b.cols;
        const x0 = x + rotulo;
        const paso = w + gap;
        x += b.ancho + GAP_BAHIA;
        return {
            desde: Math.max(1, Math.ceil((min - x0) / paso) + 1),
            hasta: Math.min(b.cols, Math.floor((max - x0 - w) / paso) + 1),
        };
    });
};

// ── #1657: ODF con la cuadrícula exacta, numeración por filas y buffer de 12 hilos ──────────────────
/** Ancho del rótulo «Buffer N» al costado de cada fila (modo buffer). */
export const ANCHO_BUFFER = 58;
/**
 * #1663: encabezado de colores de fibra del modo buffer, arriba y abajo del equipo: franja de color + etiqueta de dos
 * letras (para quien no distingue bien los colores y para imprimir en blanco y negro). 10 px + 1 px de separación. #1672: el de abajo es opcional (data.fibras_abajo).
 */
export const ENCABEZADO_FIBRA = 11;
export const CODIGOS_FIBRA = ["AZ", "NA", "VE", "CA", "GR", "BL", "RO", "NE", "AM", "VI", "RS", "AQ"];
/** Las 12 columnas del encabezado: {columna, codigo, nombre, hex}. Sin lista de colores → []. */
export const encabezadoFibras = (colores) =>
    colores?.length ? CODIGOS_FIBRA.map((codigo, i) => ({ columna: i + 1, codigo, nombre: colores[i % colores.length].nombre, hex: colores[i % colores.length].hex })) : [];

/** Rótulo corto («B1» con su color) cuando el rack es angosto: el puerto conserva su mínimo. */
export const ANCHO_BUFFER_CORTO = 26;
/** «Buffer 3» o, corto, «B3». */
export const textoBuffer = (n, corto = false) => (corto ? `B${n}` : `Buffer ${n}`);
export const HILOS_POR_BUFFER = 12;
/**
 * Presets del color del hilo. «TIA-598 12 hilos» usa la lista única de colores de fibra
 * (resources/data/colores-fibra.json, helpers/coloresFibra.js): este helper no la importa a propósito
 * (se prueba con Node tal cual), la recibe por parámetro.
 */
export const PRESETS_COLOR_HILO = [
    { id: "tia598_12", nombre: "TIA-598 12 hilos" },
    { id: "ninguno", nombre: "Sin colores" },
];
export const PRESET_COLOR_POR_DEFECTO = "tia598_12";

/** Se sugiere el modo buffer cuando cada fila tiene justo 12 puertos (un buffer completo). */
export const sugerirBuffer = (columnas) => Number(columnas) === HILOS_POR_BUFFER;

/**
 * Cuadrícula pedida de un ODF: solo si se guardó desde el formulario con la marca data.cuadricula (los equipos
 * anteriores conservan sus bahías hasta que alguien los vuelva a configurar). null = reglas de siempre.
 * @returns {{cols:number, filas:number, buffer:boolean, preset:string}|null}
 */
export const cuadriculaDe = (tipo, data) => {
    if (tipo !== "organizer" || !data?.cuadricula) return null;
    const cols = Math.floor(Number(data.columns) || 0);
    if (cols < 1) return null;
    const filas = Math.max(1, Math.floor(Number(data.rows) || 1));
    const preset = PRESETS_COLOR_HILO.some((p) => p.id === data.colores_hilo) ? data.colores_hilo : PRESET_COLOR_POR_DEFECTO;
    const buffer = !!data.buffer12 && sugerirBuffer(cols);
    // #1673: origen del panel (solo fuera de modo buffer, donde las columnas son las fibras).
    return { cols, filas, buffer, preset, origen: !buffer && data.origen_panel === "der" ? "der" : "izq" };
};

/**
 * #1673: con origen «der» el puerto 1 de cada fila queda a la derecha. Solo cambia el orden de dibujo dentro de
 * cada fila (la lista viene ordenada por número); los números y las conexiones no se tocan.
 */
export const espejarFilas = (lista, cols, origen) => {
    if (origen !== "der" || !(cols > 1)) return lista;
    const salida = [];
    for (let i = 0; i < lista.length; i += cols) salida.push(...lista.slice(i, i + cols).reverse());
    return salida;
};

/**
 * #1693: con origen «der», la ÚLTIMA fila incompleta también va pegada a la derecha. Devuelve la columna de la
 * rejilla (desde 1) de la celda en la posición `i` (ya espejada) o null si no hace falta fijarla. Solo dibujo.
 */
export const columnaUltimaFila = (i, total, cols, origen) => {
    if (origen !== "der" || !(cols > 1)) return null;
    const inicio = Math.floor((total - 1) / cols) * cols;
    const k = total - inicio;
    if (k >= cols || i < inicio) return null;
    return cols - k + 1 + (i - inicio);
};

/** Fila y columna (desde 1) del puerto número n en una cuadrícula de `cols`: n = (fila − 1) × cols + columna. */
export const filaColumna = (n, cols) => {
    const k = Math.max(1, Math.floor(Number(n) || 1)) - 1;
    const c = Math.max(1, cols);
    return { fila: Math.floor(k / c) + 1, columna: (k % c) + 1 };
};
export const numeroPorFilaColumna = (fila, columna, cols) => (fila - 1) * cols + columna;

/**
 * Color del hilo (por su columna) y de su buffer (por su fila), en el orden de `colores` (TIA-598: azul,
 * naranja, verde, café, gris, blanco, rojo, negro, amarillo, violeta, rosa, aqua). Sin colores → null.
 * @param {Array<{nombre:string, hex:string}>|null} colores
 */
export const colorHiloBuffer = (n, colores) => {
    if (!colores?.length) return null;
    const { fila, columna } = filaColumna(n, HILOS_POR_BUFFER);
    return { fila, columna, hilo: colores[(columna - 1) % colores.length], buffer: colores[(fila - 1) % colores.length] };
};

/**
 * ¿Cabe una cuadrícula de `cols` × `filas` con los mínimos ratificados en un rack de `anchoRack` px?
 * Ancho del puerto ocupando el ancho del equipo, letra del número y alto mínimo; las U las da
 * disposicionRack.uParaCuadricula (la misma regla que usa el servidor para el alto por defecto).
 */
export const anchoCuadricula = ({ cols, filas, anchoRack = ANCHO_RACK_OBJETIVO, buffer = false }) => {
    const minimo = minimoPara("organizer", cols * filas);
    const libre = (rotulo) => (anchoRack - MARCO_RACK - 2 * PAD_X - (rotulo ? rotulo + GAP : 0) - (cols - 1) * GAP) / Math.max(1, cols);
    // #1672: con buffer el rótulo es siempre el corto.
    const anchoPuerto = buffer ? libre(ANCHO_BUFFER_CORTO) : libre(0);
    const fuente = fuentesCelda(anchoPuerto).numero;
    return { anchoPuerto: r1(anchoPuerto), minimo, fuente, cabe: anchoPuerto >= minimo.ancho && fuente >= 12 };
};

/**
 * Tramos de un rack en orden: equipos y U libres entre ellos o al final.
 * @param {Array<{id:number, rack_u:number, alto_u:number}>} posiciones U efectiva de cada equipo
 * @returns {Array<{tipo:'equipo', id:number} | {tipo:'libre', desde:number, hasta:number, n:number}>}
 */
/**
 * #2183: lo que se dibuja de cada bloque de unidades libres: sus U dentro del rack que no tapa ningún
 * equipo (el servidor las recorta; esto solo cubre un dato viejo para no encimar nada).
 */
const partesMarcadas = (posiciones, capacidad, bloques) => {
    const ocupada = new Set();
    for (const p of posiciones) for (let u = p.rack_u; u < p.rack_u + p.alto_u; u++) ocupada.add(u);
    const partes = [];
    for (const b of bloques) {
        let parte = null;
        for (let u = b.unidad_inicial; u < b.unidad_inicial + b.cantidad && u <= capacidad; u++) {
            if (ocupada.has(u)) {
                parte = null;
                continue;
            }
            ocupada.add(u);
            if (parte) parte.alto_u++;
            else partes.push((parte = { id: b.id, rack_u: u, alto_u: 1, bloque: b }));
        }
    }
    return partes;
};

export const tramosRack = (posiciones, capacidad, bloques = []) => {
    const tramos = [];
    let u = 1;
    const orden = [...posiciones, ...partesMarcadas(posiciones, capacidad, bloques)].sort((a, b) => a.rack_u - b.rack_u || a.id - b.id);
    for (const p of orden) {
        if (p.rack_u > u && u <= capacidad) {
            const hasta = Math.min(p.rack_u - 1, capacidad);
            tramos.push({ tipo: "libre", desde: u, hasta, n: hasta - u + 1 });
        }
        tramos.push(
            p.bloque
                ? { tipo: "marcada", desde: p.rack_u, hasta: p.rack_u + p.alto_u - 1, n: p.alto_u, bloque: p.bloque }
                : { tipo: "equipo", id: p.id }
        );
        u = Math.max(u, p.rack_u + p.alto_u);
    }
    if (u <= capacidad) tramos.push({ tipo: "libre", desde: u, hasta: capacidad, n: capacidad - u + 1 });
    return tramos;
};

/** #2183/#2993: «U libre (2U)» o «U libre (2U) · Ventilación»: las U contiguas marcadas se dicen juntas. */
export const textoMarcadas = (t) => `U libre (${t.n}U)${t.bloque?.etiqueta ? ` · ${t.bloque.etiqueta}` : ""}`;

export const textoLibres = (t) => (t.n === 1 ? `U${t.desde} libre (1U)` : `U${t.desde} a U${t.hasta} libres (${t.n}U)`);

/**
 * Tipo de conector para color y leyenda. Qué puerto lleva fibra y su pulido salen del punto único
 * (helper/tipoConector.js: organizador, splitter, OLT y puertos SFP/PON); el resto, cobre/SFP.
 */
export const conectorDe = (tipoEquipo, conectorTipo, puerto = null) => {
    const clase = pulidoDePuerto(tipoEquipo, { ...puerto, conector_tipo: conectorTipo });
    if (!clase) return { clase: "cobre", texto: "Cobre/SFP", forma: "sc" };
    // #2772: fibra sin conector_tipo guardado → se dibuja «sin dato» (el cálculo de material también lo cuenta sin tipo).
    if (!conectorTipo) return { clase: "sindato", texto: "Sin conector definido", forma: "sc" };
    const forma = String(conectorTipo || "sc_apc").toLowerCase().startsWith("lc") ? "lc" : "sc";
    // #3055: un conector asumido (no capturado) se dice distinto.
    return { clase, texto: `${forma.toUpperCase()}/${clase.toUpperCase()}${puerto?.conector_asumido ? " (asumido)" : ""}`, forma };
};

/** «Puerto 87 · Buffer 8 negro · fibra 3 verde · SC/APC · ocupado → ODF B · Puerto 13» (#1672: buffer y fibra antes del conector). */
export const textoDetalle = ({ etiqueta, conector, ocupado, destino = null, hilo = null }) =>
    `Puerto ${etiqueta}${hilo ? ` · ${textoHilo(hilo)}` : ""} · ${conector} · ${ocupado ? "ocupado" : "libre"}${destino ? ` → ${destino}` : ""}`;

/**
 * #1691: con el puerto 1 a la derecha y recorte por falta de ancho, la rejilla se ancla al borde derecho del equipo:
 * lo recortado queda a la izquierda (los números altos y los grupos extra), nunca los puertos 1, 2…
 * @returns {"der"|"izq"} lado del que se ancla la rejilla (el recorte cae del lado contrario)
 */
export const anclaRejilla = (origen, aviso) => (origen === "der" && aviso ? "der" : "izq");

/** «Buffer 3 naranja · fibra 5 gris» a partir de colorHiloBuffer (#1663). */
export const textoHilo = (h) => `Buffer ${h.fila} ${h.buffer.nombre.toLowerCase()} · fibra ${h.columna} ${h.hilo.nombre.toLowerCase()}`;

// ── #1607: OLT por tarjetas (chasis) ─────────────────────────────────────────────────────────────
/**
 * Encabezado de cada tarjeta, relleno (+1 px de borde) de su bloque, separación entre bloques y entre
 * puertos, y relleno lateral del cuerpo de la OLT. #1614 (ajuste de Irving): cada tarjeta de 16 puertos
 * va en UNA sola fila de 16; con rack de 640 px el puerto mide ~36 px.
 */
export const CAB_TARJETA = 14;
export const PAD_TARJETA = 1;
export const GAP_TARJETAS = 4;
export const GAP_TARJETA = 2;
export const PAD_X_OLT = 6;
export const COLS_TARJETA = 16;

/**
 * Bloques de puertos apilados (un bloque por tarjeta de la OLT, más uplink y consola), todos con las
 * mismas columnas para que el puerto mida igual en todo el chasis. Si no caben con el mínimo, no se
 * encogen: `aviso` = true (lo que sobra se recorta).
 * @param {Array<{n:number}>} bloques puertos de cada bloque, en orden
 * @returns {{bloques:Array<{n:number, filas:number}>, cols:number, anchoPuerto:number, altoPuerto:number, aviso:boolean}}
 */
export const disposicionTarjetas = ({ bloques, ancho, alto, cols = COLS_TARJETA }) => {
    const borde = PAD_TARJETA + 1;
    const zonaAncho = Math.max(0, ancho - 2 * PAD_X_OLT - 2 * borde);
    const zonaAlto = Math.max(0, alto - 2 * PAD_Y);
    const lista = bloques.filter((b) => b.n > 0).map((b) => ({ ...b, filas: Math.ceil(b.n / cols) }));
    if (!lista.length) return { bloques: [], cols, anchoPuerto: 0, anchoLibre: 0, altoPuerto: 0, aviso: false };
    const anchoLibre = (zonaAncho - (cols - 1) * GAP_TARJETA) / cols;
    const filas = lista.reduce((t, b) => t + b.filas, 0);
    const fijo = lista.reduce((t, b) => t + CAB_TARJETA + 2 * borde + (b.filas - 1) * GAP_TARJETA, 0) + (lista.length - 1) * GAP_TARJETAS;
    const altoLibre = (zonaAlto - fijo) / filas;
    // «~36 px»: se compara redondeado (35.6 px en rack de 640 px cuenta como 36).
    const aviso = Math.round(anchoLibre) < MINIMO.ancho || Math.round(altoLibre) < MINIMO.alto;
    return {
        bloques: lista,
        cols,
        anchoPuerto: r1(Math.max(MINIMO.ancho, anchoLibre)),
        anchoLibre: r1(anchoLibre),
        altoPuerto: r1(Math.max(MINIMO.alto, Math.min(40, altoLibre))),
        aviso,
    };
};

/** «2/09»: tarjeta/puerto, como el slot/puerto de Huawei (la tarjeta 0 también se rotula). */
export const etiquetaTarjetaPuerto = (tarjeta, nombre) => {
    const m = String(nombre ?? "").match(/(\d+)\s*$/);
    const puerto = m ? m[1].padStart(2, "0") : String(nombre ?? "");
    return tarjeta !== null && tarjeta !== undefined ? `${tarjeta}/${puerto}` : puerto;
};

/**
 * #1615 — número de tarjeta que se MUESTRA: «card» se guarda 1..N; cada OLT dice si su primera tarjeta
 * se rotula 0 o 1 (data.primera_tarjeta, por defecto 1, como hasta ahora) para coincidir con su rótulo físico.
 */
export const numeroTarjeta = (card, primera = 1) => (card ? Number(card) - 1 + (Number(primera) === 0 ? 0 : 1) : null);

/** Número del puerto dentro de su tarjeta (base 0: la fuente crea los PON «00»..«15»), o null. */
const numeroEnTarjeta = (p) => {
    const m = String(p?.name ?? "").match(/(\d+)\s*$/);
    return m ? Number(m[1]) : null;
};

/**
 * #1614 — sentido de numeración de una tarjeta, a simple vista: «0 → 15» (izquierda→derecha, orden «asc»,
 * el de por defecto) o «15 ← 0» (derecha→izquierda, «desc»). Solo cambia el orden VISUAL: el número y las
 * conexiones de cada puerto no cambian. Se guarda en data.service_cards[i].order del equipo (ya existía).
 */
export const sentidoTarjeta = (orden, puertos) => {
    const nums = puertos.map(numeroEnTarjeta).filter((n) => n !== null);
    const min = nums.length ? Math.min(...nums) : 0;
    const max = nums.length ? Math.max(...nums) : 0;
    const invertido = orden === "desc";
    // #1663: el sentido de la tarjeta ES el origen del motor único (desc = el primero a la derecha).
    return { orden: invertido ? "desc" : "asc", invertido, texto: etiquetaRegla({ filas: 1, origen: invertido ? "der" : "izq" }, min, max) };
};

/**
 * Bloques de una OLT: uno por tarjeta (puertos PON con su tarjeta en «card»; orden visual según el sentido
 * de la tarjeta), más uplink (WAN) y consola. Etiquetas únicas en la OLT: «2/09», «U01», «C01».
 * @param {Array} puertos puertos del equipo (name, type, card)
 * @param {Array<{order?:string}>} tarjetas data.service_cards del equipo
 */
export const tarjetasDeOlt = (puertos, tarjetas = [], primera = 1) => {
    const porTarjeta = new Map();
    const otros = { in: [], console: [], resto: [] };
    for (const p of puertos) {
        if (p.type === "out") {
            const k = Number(p.card) || 0;
            if (!porTarjeta.has(k)) porTarjeta.set(k, []);
            porTarjeta.get(k).push(p);
        } else (otros[p.type] ?? otros.resto).push(p);
    }
    const bloques = [];
    for (const k of [...porTarjeta.keys()].sort((a, b) => (a || 99) - (b || 99))) {
        const ordenados = ordenarPorNumero(porTarjeta.get(k));
        const sentido = sentidoTarjeta(k ? tarjetas[k - 1]?.order : "asc", ordenados);
        const ps = sentido.invertido ? [...ordenados].reverse() : ordenados;
        const visible = numeroTarjeta(k, primera);
        bloques.push({
            clave: `t${k}`,
            indice: k ? k - 1 : null,
            titulo: `${k ? `Tarjeta ${visible}` : "Sin tarjeta"} · PON · ${ps.length} p`,
            sentido,
            puertos: ps,
            etiquetas: ps.map((p) => etiquetaTarjetaPuerto(visible, p.name)),
            secundaria: false,
        });
    }
    const extra = (clave, titulo, lista, prefijo) => {
        if (!lista.length) return;
        const ps = ordenarPorNumero(lista);
        bloques.push({ clave, indice: null, titulo: `${titulo} · ${ps.length} p`, sentido: null, puertos: ps, etiquetas: ps.map((p) => `${prefijo}${etiquetaTarjetaPuerto(null, p.name)}`), secundaria: true });
    };
    extra("uplink", "Uplink (WAN)", otros.in, "U");
    extra("consola", "Consola", otros.console, "C");
    extra("otros", "Otros", otros.resto, "");
    return bloques;
};

/** ¿Es el puerto 0 de su tarjeta? (lleva una marca distinta). */
export const esPuertoCero = (p) => p?.type === "out" && numeroEnTarjeta(p) === 0;

// ── #1615: zonas por puerto PON ─────────────────────────────────────────────────────────────────
// Cada puerto PON de una OLT es una zona: «código del site» + prefijo + número (ej. genérico S1Z1). La zona
// se GUARDA en el puerto (mapared_devices_ports.zone, ya existía) y no se renumera sola: la propuesta solo
// se aplica al pedirla, con vista previa. Uplink/WAN y consola no llevan zona.
export const PREFIJO_ZONA = "Z";

/** «S1» + «Z12» → «S1Z12» (sin código configurado, solo la zona). */
export const etiquetaZona = (codigo, zona) => (zona ? `${codigo ?? ""}${zona}` : "");

/** Zona con forma válida: letras del prefijo + número (1 a 4 cifras). */
export const zonaValida = (zona) => /^[A-Za-z]{1,5}[0-9]{1,4}$/.test(String(zona ?? ""));

/**
 * OLTs del site en ORDEN VISUAL: racks de izquierda a derecha (y de arriba abajo), y dentro de cada rack
 * de arriba hacia abajo por su U. olts: [{ id, rackX, rackY, rackU, puertos, tarjetas, primera }]
 */
export const ordenarOltsVisual = (olts) =>
    [...olts].sort((a, b) => (a.rackX ?? 0) - (b.rackX ?? 0) || (a.rackY ?? 0) - (b.rackY ?? 0) || (a.rackU ?? 0) - (b.rackU ?? 0) || a.id - b.id);

/**
 * Propuesta de zonas en orden visual: OLT por OLT, tarjeta por tarjeta y, dentro de cada tarjeta, de
 * izquierda a derecha como se ve (respeta el sentido de la tarjeta). Numeración continua por site.
 * @returns {Array<{portId:number, zona:string, olt:number, etiqueta:string}>}
 */
export const proponerZonas = (olts, { prefijo = PREFIJO_ZONA, inicio = 1 } = {}) => {
    const out = [];
    let n = inicio;
    for (const o of ordenarOltsVisual(olts)) {
        for (const b of tarjetasDeOlt(o.puertos ?? [], o.tarjetas ?? [], o.primera ?? 1)) {
            if (b.secundaria) continue;
            b.puertos.forEach((p, i) => out.push({ portId: p.id, zona: `${prefijo}${n++}`, olt: o.id, etiqueta: b.etiquetas[i] }));
        }
    }
    return out;
};

/** Puertos cuya zona guardada no coincide con la propuesta (lo que cambiaría al «reproponer»). */
export const diferenciasZonas = (propuesta, actualPorPuerto) =>
    propuesta
        .filter((x) => String(actualPorPuerto[x.portId] ?? "").toUpperCase() !== x.zona.toUpperCase())
        .map((x) => ({ ...x, actual: actualPorPuerto[x.portId] ?? null }));

/** Zonas repetidas dentro del site: { «Z12»: [portId, portId] } (sin importar mayúsculas). */
export const zonasRepetidas = (actualPorPuerto) => {
    const por = {};
    for (const [id, z] of Object.entries(actualPorPuerto)) {
        if (!z) continue;
        const k = String(z).toUpperCase();
        (por[k] ??= []).push(Number(id));
    }
    return Object.fromEntries(Object.entries(por).filter(([, ids]) => ids.length > 1));
};

/** Para «proponer faltantes»: la zona de la regla solo para puertos SIN zona y si nadie más la usa. */
export const zonasFaltantes = (propuesta, actualPorPuerto) => {
    const usadas = new Set(Object.values(actualPorPuerto).filter(Boolean).map((z) => String(z).toUpperCase()));
    return propuesta
        .filter((x) => !actualPorPuerto[x.portId])
        .map((x) => ({ ...x, conflicto: usadas.has(x.zona.toUpperCase()) }));
};

/**
 * #1615 — tamaño de letra de la celda: 12 px el número y 8.5 px la zona con el ancho normal; si la celda queda
 * angosta (rack sin espacio: ya hay aviso en la cabecera) baja con el ancho para no encimarse con la vecina.
 */
export const fuentesCelda = (anchoCelda) => {
    const w = Number(anchoCelda) || 36;
    if (w >= 30) return { numero: 12, zona: 8.5 };
    return { numero: Math.max(9, r1(w * 0.4)), zona: Math.max(6.5, r1(w * 0.28)) };
};

// ── #1663: router y switch con el motor único de disposición ────────────────────────────────────────────────────
/** Grupos de un router/switch: cobre primero y luego SFP (1 G), SFP+ (10 G) y QSFP (100 G), como los crea el alta. */
export const TIPOS_GRUPO = [
    { clave: "cobre", texto: "Cobre", transfer: null },
    { clave: "sfp", texto: "SFP", transfer: 1 },
    { clave: "sfp_plus", texto: "SFP+", transfer: 10 },
    { clave: "qsfp", texto: "QSFP", transfer: 100 },
];
const grupoDe = (p) => {
    if (!p?.transfer_type) return TIPOS_GRUPO[0];
    return TIPOS_GRUPO.find((g) => g.transfer !== null && Number(p.transfer) === g.transfer) ?? TIPOS_GRUPO[1];
};

/**
 * #1673: grupos de puertos con su rango de números en el camino de numeración («1–24 Cobre», «25–28 SFP+»).
 * Con equipo guardado sale de sus puertos reales; al crear, de las cantidades del formulario
 * (ports_eth → cobre, ports_1_gb → SFP, ports_10_gb → SFP+, ports_100_gb → QSFP). Solo lectura: no cambia nada.
 */
export const gruposConRango = (puertos, data) => {
    let cuentas;
    if (puertos?.length) {
        const datos = puertos.filter((p) => p.type !== "console");
        cuentas = TIPOS_GRUPO.map((g) => datos.filter((p) => grupoDe(p).clave === g.clave).length);
    } else {
        cuentas = ["ports_eth", "ports_1_gb", "ports_10_gb", "ports_100_gb"].map((k) => Math.max(0, Math.floor(Number(data?.[k]) || 0)));
    }
    let desde = 1;
    const salida = [];
    TIPOS_GRUPO.forEach((g, i) => {
        if (!cuentas[i]) return;
        salida.push({ clave: g.clave, texto: g.texto, cantidad: cuentas[i], desde, hasta: desde + cuentas[i] - 1, rango: cuentas[i] === 1 ? `${desde}` : `${desde}–${desde + cuentas[i] - 1}` });
        desde += cuentas[i];
    });
    return salida;
};

/**
 * Puertos de un router/switch con data.disposicion (los demás → null: se dibujan como siempre). Cada puerto de datos
 * recibe su número en el camino de numeración (cobre 1..n y los grupos extra siguen: 25, 26…) y su lugar (fila,
 * columna) del motor; la consola va aparte. El puerto en sí (su id, sus conexiones) no cambia.
 */
export const puertosConDisposicion = (tipo, puertos, data) => {
    if (!["router", "switch"].includes(tipo) || !data?.disposicion) return null;
    const disp = normalizarDisposicion(data.disposicion);
    const datos = (puertos ?? []).filter((p) => p.type !== "console");
    const consolas = ordenarPorNumero((puertos ?? []).filter((p) => p.type === "console"));
    // Igual que separarPuertos: si hay más de MAX_SERVICIO «consolas» no son de servicio (hay equipos con tantos
    // puertos de consola como de datos): siguen la numeración al final del camino.
    const consolaEnDatos = consolas.length > MAX_SERVICIO;
    const secuencia = [];
    for (const g of TIPOS_GRUPO) {
        for (const p of ordenarPorNumero(datos.filter((x) => grupoDe(x).clave === g.clave))) secuencia.push({ p, tipo: g });
    }
    if (consolaEnDatos) for (const p of consolas) secuencia.push({ p, tipo: { clave: "consola", texto: "Consola", transfer: null } });
    const formula = posicionesPuertos(secuencia.length, disp);
    // #2944: fila/columna/etiqueta guardadas por puerto (#2892) mandan sobre la fórmula; sin ellas todo sigue igual.
    const hayGuardadas = secuencia.some((x) => x.p?.fila != null && x.p?.columna != null);
    const guardadas = hayGuardadas ? lugaresGuardados(secuencia.map((x) => x.p), formula.posiciones) : null;
    const filas = guardadas ? Math.max(formula.filas, guardadas.filas) : formula.filas;
    const columnas = guardadas ? Math.max(formula.columnas, guardadas.columnas) : formula.columnas;
    return {
        disposicion: disp,
        filas,
        columnas,
        regla: etiquetaRegla(disp, 1, secuencia.length),
        principales: secuencia.map((x, i) => {
            const l = guardadas ? guardadas.lugares[i] : formula.posiciones[i];
            return { ...x, numero: i + 1, fila: l.fila, columna: l.columna, ...(guardadas ? { etiqueta: l.etiqueta } : {}) };
        }),
        secundarios: consolaEnDatos ? [] : consolas,
    };
};
