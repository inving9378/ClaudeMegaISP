// #1697 (Caja de servicio · S2) — tipos, insignias, nomenclatura y CONTRATO DE VISTA de la ventana
// «Configurar caja de <tipo> · D1Z25C2». Sin dependencias de Vue ni de Leaflet: lo corre también
// el arnés de Node (tests/Unit/js/cajaServicio.harness.mjs). El contrato se documenta en
// docs/mapared/caja-servicio.md; S1 implementa el GET que lo entrega.

// Tipo de caja → insignia. `dialog` es el marcador existente de mapared_layers.
export const TIPOS_CAJA = {
    empalme: {
        clave: "empalme",
        dialog: "junction_box",
        etiqueta: "empalme",
        insignia: { forma: "cuadro", color: "grey-7", texto: "" },
        marcador: { color: "gray", icono: "mdi-package-variant-closed" },
    },
    primer_nivel: {
        clave: "primer_nivel",
        dialog: "service_box",
        nivel: 1,
        etiqueta: "primer nivel",
        insignia: { forma: "circulo", color: "purple", texto: "1" },
        marcador: { color: "purple", icono: "mdi-numeric-1-circle" },
    },
    segundo_nivel: {
        clave: "segundo_nivel",
        dialog: "service_box",
        nivel: 2,
        etiqueta: "segundo nivel",
        insignia: { forma: "hexagono", color: "green", texto: "2" },
        marcador: { color: "green", icono: "mdi-numeric-2-circle" },
    },
};

export const ESTADOS_HILO = ["de_linea", "fusionado", "corte"];

export const PESTANAS_FIJAS = [
    { clave: "diagrama", etiqueta: "Diagrama" },
    { clave: "informacion", etiqueta: "Información" },
    { clave: "zona", etiqueta: "Zona y clientes" },
];

// Mensaje que ve el usuario mientras S1 (el GET del contrato) no esté en main.
export const MODELO_NO_DISPONIBLE = "Modelo de caja aún no disponible";

// Ruta del GET que entrega el contrato (la implementa S1). Un 404 = «aún no disponible».
export const urlModeloCaja = (layerId) => `/mapa-red/api/cajas/${layerId}/modelo`;

// Tipo de una caja a partir de su marcador: el tipo/nivel viven en el JSON `data` (sin migración).
// Sin tipo guardado: junction_box = empalme; service_box = primer nivel.
export const tipoDeCaja = (marcador) => {
    const dialog = marcador?.dialog ?? marcador?.properties?.dialog;
    const data = marcador?.data ?? marcador?.properties?.data ?? {};
    if (data.tipo_caja && TIPOS_CAJA[data.tipo_caja]) {
        return TIPOS_CAJA[data.tipo_caja];
    }
    if (dialog === "junction_box") return TIPOS_CAJA.empalme;
    if (Number(data.nivel) === 2) return TIPOS_CAJA.segundo_nivel;
    return TIPOS_CAJA.primer_nivel;
};

// Lo que se guarda en `data` al crear/cambiar el tipo de una caja.
export const dataParaTipo = (clave) => {
    const t = TIPOS_CAJA[clave];
    if (!t) return {};
    return t.nivel ? { tipo_caja: t.clave, nivel: t.nivel } : { tipo_caja: t.clave };
};

// Estilo del marcador en el mapa por tipo (color de AwesomeMarkers + ícono). No oculta nada.
// Solo aplica a cajas con `data.tipo_caja` guardado: las cajas viejas conservan su estilo.
export const estiloMarcadorCaja = (clave) => TIPOS_CAJA[clave]?.marcador ?? null;

// NOMENCLATURA — única función: D1 (distrito) Z25 (zona/PON) C2 (caja) :3 (salida).
// Cascada: [6, 1] → «D1Z25C2:6.1» (con PUNTO; formato confirmado por Irving en S0 #1695, 18-nov):
// se cambia solo aquí (y en su gemelo PHP).
export const nomenclatura = ({ distrito, zona, caja, salidas = [] }) => {
    const base = `D${distrito}Z${zona}C${caja}`;
    const lista = (Array.isArray(salidas) ? salidas : [salidas]).filter((s) => s !== null && s !== undefined && s !== "");
    return lista.length ? `${base}:${lista.join(".")}` : base;
};

export const tituloVentana = (tipo, codigo) => `Configurar caja de ${tipo.etiqueta} · ${codigo}`;

export const nombrePestanaCharola = (n) => `Charola ${n}`;

// Pestañas en el orden pedido: Diagrama (predeterminada), Información, Zona y clientes, Charola 1..n.
export const construirPestanas = (charolas = []) => [
    ...PESTANAS_FIJAS,
    ...charolas.map((c, i) => ({ clave: `charola-${c.id ?? i + 1}`, etiqueta: nombrePestanaCharola(c.numero ?? i + 1), charola: c })),
];

// Formato del chip «Caja: [-3.0] dBm entrada»; sin dato no inventa nada.
export const textoChipPotencia = (dbm) =>
    dbm === null || dbm === undefined || Number.isNaN(Number(dbm)) ? "Caja: entrada sin dato" : `Caja: ${Number(dbm).toFixed(1)} dBm entrada`;

// Pérdida legible de un hilo según su estado (decisión 2 de la especificación).
export const textoEstadoHilo = (hilo) => {
    if (hilo.estado === "de_linea") return "De línea · 0 dB";
    if (hilo.estado === "fusionado") return `Fusionado · ${Number(hilo.perdida_db ?? 0).toFixed(2)} dB`;
    if (hilo.estado === "corte") return "Corte · sin continuidad";
    return "—";
};

// CONTRATO DE VISTA — secciones obligatorias y campos mínimos de cada una. Devuelve la lista de
// problemas (vacía = válido). No valida valores de negocio, solo la forma que la ventana consume.
const SECCIONES = ["caja", "entradas", "buffers", "hilos", "charolas", "splitters", "salidas", "clientes", "lecturas"];

export const validarContrato = (vista) => {
    const problemas = [];
    if (!vista || typeof vista !== "object") return ["El contrato no es un objeto"];
    SECCIONES.forEach((s) => {
        if (vista[s] === undefined || vista[s] === null) problemas.push(`Falta la sección «${s}»`);
    });
    if (vista.caja && !TIPOS_CAJA[vista.caja.tipo]) problemas.push(`Tipo de caja desconocido: ${vista.caja?.tipo}`);
    (vista.hilos ?? []).forEach((h, i) => {
        if (!ESTADOS_HILO.includes(h.estado)) problemas.push(`Hilo ${i}: estado inválido «${h.estado}»`);
        if (h.estado === "fusionado" && typeof h.perdida_db !== "number") problemas.push(`Hilo ${i}: fusionado sin perdida_db`);
        if (h.estado === "de_linea" && Number(h.perdida_db ?? 0) !== 0) problemas.push(`Hilo ${i}: de línea debe ser 0 dB`);
    });
    (vista.lecturas ?? []).forEach((l, i) => {
        if (!l.leida_at) problemas.push(`Lectura ${i}: falta la hora (leida_at)`);
    });
    return problemas;
};
