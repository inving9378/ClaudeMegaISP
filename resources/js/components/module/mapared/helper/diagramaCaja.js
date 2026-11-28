// #2014 (tramo d de #2010) — lógica PURA del dibujo de la caja de servicio: entrada izquierda, charola al centro,
// entrada derecha. Sin Vue ni Leaflet: la corre también tests/Unit/js/diagramaCaja.harness.mjs.
// Consume la lectura de GET /mapa-red/api/cajas/{id}/completa (#2013).

// Estado de un puerto de splitter / cliente → clase de color (paleta --mr-icono-*, sin paleta paralela).
export const ESTADOS_PUERTO = {
    activo: { clase: "mr-caja-ok", etiqueta: "Con luz" },
    suspendido: { clase: "mr-caja-susp", etiqueta: "Suspendido" },
    cortado: { clase: "mr-caja-corte", etiqueta: "Cortado" },
    libre: { clase: "mr-caja-libre", etiqueta: "Libre" },
};

const ALIAS = { con_luz: "activo", ok: "activo", ocupado: "activo", suspendida: "suspendido", corte: "cortado", cortada: "cortado", reservado: "libre" };

// Normaliza el estado de un puerto; sin cliente → libre; hilo cortado domina.
export const estadoPuerto = (salida, hiloCortado = false) => {
    if (hiloCortado) return "cortado";
    const crudo = String(salida?.estado ?? "").toLowerCase();
    const e = ALIAS[crudo] ?? crudo;
    if (ESTADOS_PUERTO[e]) return e === "activo" && salida?.cliente_id == null ? "libre" : e;
    return salida?.cliente_id != null ? "activo" : "libre";
};

// Puertos de un splitter ordenados por número (1..N), con su estado y clase.
export const puertosOrdenados = (splitter, hilosCortados = new Set()) =>
    [...(splitter?.salidas ?? [])]
        .sort((a, b) => a.puerto - b.puerto)
        .map((s) => {
            const estado = estadoPuerto(s, hilosCortados.has(s.empalme_id));
            return { ...s, estado, clase: ESTADOS_PUERTO[estado].clase, etiqueta: ESTADOS_PUERTO[estado].etiqueta };
        });

// Dirección de las hormigas. Los puertos 1..mitad alimentan el lado izquierdo (corren de derecha a izquierda);
// el resto, el derecho. Un hilo en línea (paso de largo) corre de la entrada izquierda a la derecha.
// -1 = derecha→izquierda, 1 = izquierda→derecha, 0 = sin hormigas.
export const direccionHormigas = ({ conLuz, lado = null, puerto = null, total = 0 }) => {
    if (!conLuz) return 0;
    if (puerto != null && total > 0) return puerto <= Math.ceil(total / 2) ? -1 : 1;
    if (lado === "derecha") return 1;
    return lado === "izquierda" ? 1 : 0;
};

// Hilo con luz: no cortado y con potencia calculada mayor al piso, o sin cálculo y no cortado.
export const hiloConLuz = (hilo, potenciaDbm = null, piso = -30) =>
    hilo?.estado !== "corte" && (potenciaDbm == null || potenciaDbm > piso);

// Cada empalme como punto clicable: tipo legible, pérdida en dB y si es estimada.
const TIPOS = { fusion: "Fusión", mecanico: "Mecánico", conector: "Conector" };
const UNIONES = { buffer_buffer: "Buffer con buffer", hilo_hilo: "Hilo con hilo", hilo_splitter: "Hilo con puerto de splitter" };
export const puntoEmpalme = (e) => {
    const db = Number(e?.perdida_db ?? 0);
    return {
        id: e.id,
        titulo: `${TIPOS[e.tipo] ?? e.tipo ?? "Empalme"} · ${UNIONES[e.union] ?? e.union ?? ""}`.replace(/ · $/, ""),
        perdida: `${db.toFixed(2)} dB`,
        estimado: e.estimado === true || e.estimado === 1 || e.medida === false,
    };
};

// Quiebres (rombos) y corte (X con distancia) a partir de los hilos de una entrada.
export const marcasDeHilos = (entrada) => {
    const cortes = [];
    for (const b of entrada?.buffers ?? []) {
        for (const h of b.hilos ?? []) {
            if (h.estado === "corte") {
                cortes.push({ hilo_id: h.id, buffer: b.buffer, numero: h.numero, distancia: h.corte_distancia_m == null ? "" : `${h.corte_distancia_m} m` });
            }
        }
    }
    return cortes;
};

// Entradas por lado; una troncal en las dos entradas es UN solo cable (se une por troncal_id).
export const cablesDeCaja = (completa) => {
    const mapa = new Map();
    for (const en of completa?.entradas ?? []) {
        const clave = en.troncal_id != null ? `t${en.troncal_id}` : `e${en.id}`;
        const c = mapa.get(clave) ?? { clave, nombre: en.troncal ?? "Cable", extremos: {} };
        c.extremos[en.lado === "derecha" ? "B" : "A"] = en;
        mapa.set(clave, c);
    }
    return [...mapa.values()];
};

export const entradasPorLado = (completa) => ({
    izquierda: (completa?.entradas ?? []).filter((e) => e.lado !== "derecha"),
    derecha: (completa?.entradas ?? []).filter((e) => e.lado === "derecha"),
});

// Visibilidad por interruptores de la leyenda.
export const visibilidad = ({ hormigas = true, quiebres = true } = {}) => ({ hormigas, quiebres });
