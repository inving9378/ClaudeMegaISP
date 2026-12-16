// #1744 (Caja de servicio · S11-a) — lógica pura del presupuesto óptico de la «Caja de servicio». Sin Vue ni red:
// la corre también el arnés de Node (tests/Unit/js/presupuestoCaja.harness.mjs). El contrato de vista y de API (S10, #1706)
// está en docs/mapared/caja-servicio.md y docs/mapared/caja-servicio-presupuesto.md.

export const PERMISOS_PRESUPUESTO = {
    ver: "mapa_red.caja.presupuesto.view",
    editar: "mapa_red.caja.presupuesto.editar",
    declarar: "mapa_red.caja.declarada.crear",
};

// Una función por acción (rutas de S10).
export const urlPresupuesto = (layerId) => `/mapa-red/api/cajas/${layerId}/presupuesto`;
export const urlDeclarada = (layerId) => `/mapa-red/api/cajas/${layerId}/presupuesto/declarada`;
export const urlPuertoPon = (portId) => `/mapa-red/api/presupuesto/puertos-pon/${portId}`;
export const urlOrganizador = (deviceId) => `/mapa-red/api/presupuesto/organizadores/${deviceId}`;
export const urlExcepcionPuerto = (portId) => `/mapa-red/api/presupuesto/puertos/${portId}/excepcion`;
export const urlTroncal = (cableId) => `/mapa-red/api/presupuesto/troncales/${cableId}`;

export const CONCEPTOS = {
    pon: "Potencia del puerto PON",
    latiguillo_olt: "Latiguillo OLT → organizador",
    frontal_trasera: "Organizador · frontal-trasera",
    fusion_pigtail: "Organizador · fusión pigtail-troncal",
    troncal: "Troncal",
    empalme_intermedio: "Empalme intermedio",
    empalme_caja: "Empalme en caja",
    splitter: "Splitter",
    drop: "Drop al cliente",
};

const EMPALME_SUPUESTO = { paso: "de paso", entrada_equipo: "entrada al equipo" };

export const ORIGENES = {
    catalogo: "Catálogo",
    capturado: "Capturado",
    automatico: "Automático",
    olt: "OLT",
    sin_dato: "Sin dato",
};

export const SEMAFOROS = {
    verde: { clave: "verde", color: "positive", etiqueta: "Dentro de lo esperado" },
    ambar: { clave: "ambar", color: "warning", etiqueta: "Desviación moderada" },
    rojo: { clave: "rojo", color: "negative", etiqueta: "Desviación alta" },
};
const SEMAFORO_NULO = { clave: null, color: "grey-6", etiqueta: "Sin declarada" };

export const TOLERANCIAS_DEFAULT = { verde: 1.0, ambar: 2.0 };

const esNumero = (v) => typeof v === "number" && Number.isFinite(v);

// Semáforo de la desviación (declarada − esperada); bordes inclusivos, igual que el servidor.
export const semaforoDeDesviacion = (desviacionDb, tolerancias = TOLERANCIAS_DEFAULT) => {
    if (!esNumero(desviacionDb)) return SEMAFORO_NULO;
    const a = Math.abs(desviacionDb);
    if (a <= tolerancias.verde) return SEMAFOROS.verde;
    if (a <= tolerancias.ambar) return SEMAFOROS.ambar;
    return SEMAFOROS.rojo;
};

export const formatoDb = (v) => (esNumero(v) ? `${v.toFixed(2)} dB` : "—");
export const formatoDbm = (v) => (esNumero(v) ? `${v.toFixed(2)} dBm` : "—");
export const formatoDesviacion = (v) => (esNumero(v) ? `${v > 0 ? "+" : ""}${v.toFixed(2)} dB` : "—");

export const textoOrigen = (origen) => ORIGENES[origen] ?? "—";

// Texto del concepto; el detalle (relación del splitter, longitud de la troncal) se agrega entre paréntesis.
export const textoConcepto = (paso) => {
    const base = CONCEPTOS[paso?.concepto] ?? String(paso?.concepto ?? "—");
    const d = paso?.detalle ?? {};
    if (paso?.concepto === "splitter" && d.relacion) return `${base} ${d.relacion}`;
    if (paso?.concepto === "troncal" && esNumero(d.longitud_m)) return `${base} (${Math.round(d.longitud_m)} m)`;
    // #3003 — caja de empalme de la ruta sin fusión registrada del hilo: se cuenta con el valor de catálogo
    if (paso?.concepto === "empalme_caja" && EMPALME_SUPUESTO[d.caja_de_empalme]) return `${base} (${EMPALME_SUPUESTO[d.caja_de_empalme]})`;
    return base;
};

// Filas del cálculo tramo a tramo para la tabla de la vista. El paso `pon` no resta: muestra la potencia de salida.
export const filasCalculo = (presupuesto) =>
    (presupuesto?.pasos ?? []).map((p, i) => ({
        n: i + 1,
        concepto: textoConcepto(p),
        perdida: p.concepto === "pon" ? "—" : formatoDb(p.perdida_db),
        acumulada: p.concepto === "pon" ? "—" : formatoDb(p.perdida_acumulada_db),
        potencia: formatoDbm(p.potencia_dbm),
        origen: p.concepto === "drop" && p.origen === "catalogo" ? "Fijo (catálogo)" : textoOrigen(p.origen),
        origen_clave: p.origen ?? null,
        motivo: p.detalle?.motivo ?? null,
        sin_dato: p.origen === "sin_dato",
    }));

// Resumen esperada / declarada / desviación con su semáforo.
export const resumenPresupuesto = (presupuesto) => {
    const p = presupuesto ?? {};
    const sem = semaforoDeDesviacion(p.desviacion_db, p.tolerancias_db ?? TOLERANCIAS_DEFAULT);
    return {
        esperada: formatoDbm(p.esperada_dbm),
        declarada: formatoDbm(p.declarada?.dbm),
        desviacion: formatoDesviacion(p.desviacion_db),
        semaforo: sem,
        exacta: p.exacta !== false,
        motivo: p.motivo ?? null,
    };
};

// Potencia del puerto PON: valor y origen (capturada | OLT | catálogo).
export const textoPon = (pon) => {
    if (!pon || !esNumero(pon.dbm)) return "Valor de catálogo";
    return `${formatoDbm(pon.dbm)} · ${pon.origen === "olt" ? "de la OLT" : "capturada"}`;
};

// Validación local de las capturas (el servidor vuelve a validar).
export const validarExcepcionPuerto = (v) => {
    const trae = [v?.frontal_trasera_db, v?.fusion_pigtail_db].some((x) => x !== null && x !== undefined && x !== "");
    if (trae && String(v?.motivo ?? "").trim() === "") return "La excepción de un puerto necesita su motivo.";
    return null;
};
export const validarDeclarada = (dbm) => (esNumero(dbm) && dbm <= 10 && dbm >= -60 ? null : "Captura una potencia entre -60 y 10 dBm.");

// Alertas del servidor con su color.
export const alertasPresupuesto = (presupuesto) =>
    (presupuesto?.alertas ?? []).map((a) => ({ mensaje: a.mensaje, color: a.nivel === "rojo" ? "negative" : "warning", tipo: a.tipo }));

// Qué puede hacer el usuario (a partir de un `can(permiso)`).
export const accionesPermitidas = (can) => ({
    ver: !!can(PERMISOS_PRESUPUESTO.ver),
    editar: !!can(PERMISOS_PRESUPUESTO.editar),
    declarar: !!can(PERMISOS_PRESUPUESTO.declarar),
});
