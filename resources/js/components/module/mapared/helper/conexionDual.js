// #2853 — arma el payload de POST /mapa-red/api/connections/dual (SFP dual → dos puertos A y B del ODF).
// Lógica PURA (sin Vue ni DOM). Contrato: ConnectionsController::conectarDual y ConexionDualService.
// Solo guard defensivo: las reglas APC/UPC y de ocupación las valida el backend, no se duplican aquí.

const idDe = (p) => (p && typeof p === "object" ? p.id : p);
const elementoDe = (p) => (p && typeof p === "object" ? p.element_id ?? null : null);

/**
 * @param {number|string} layerId capa del mapa
 * @param {object|number} puertoEquipo puerto SFP dual (objeto con `id` o el id)
 * @param {object|number} odfA puerto A del ODF (objeto con `id`[, `element_id`] o el id)
 * @param {object|number} odfB puerto B del ODF
 * @returns {{ok: true, payload: object} | {ok: false, error: string}}
 */
export const armarPayloadDual = (layerId, puertoEquipo, odfA, odfB) => {
    const layer = Number(layerId);
    const puerto = Number(idDe(puertoEquipo));
    const a = Number(idDe(odfA));
    const b = Number(idDe(odfB));
    if (!layer || !puerto) return { ok: false, error: "Falta la capa o el puerto del equipo." };
    if (!a || !b) return { ok: false, error: "Elige los dos puertos del ODF (A y B)." };
    if (a === b) return { ok: false, error: "Los puertos A y B del ODF deben ser distintos." };
    const ea = elementoDe(odfA);
    const eb = elementoDe(odfB);
    if (ea != null && eb != null && ea !== eb) return { ok: false, error: "Los puertos A y B deben ser del mismo ODF." };
    return { ok: true, payload: { layer_id: layer, puerto_id: puerto, odf_a_id: a, odf_b_id: b } };
};

const MODELO_PUERTO = "App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort";

const aplanar = (lista, salida = []) => {
    (lista ?? []).forEach((d) => {
        salida.push(d);
        aplanar(d.devices, salida);
    });
    return salida;
};

/**
 * #2908 — opciones de los selectores A y B del diálogo «Conectar al ODF» (panel del puerto SFP dual).
 * Solo puertos LIBRES de organizadores (ODF) del site, con el nombre del ODF y el número de puerto.
 * Lógica PURA. `conexiones` son las del estado (from_type/from_id/to_type/to_id).
 * @returns {{id:number, odf_id:number, odf:string, puerto:string, label:string}[]}
 */
export const opcionesOdfDual = (equipos, conexiones, modeloPuerto = MODELO_PUERTO) => {
    const ocupados = new Set();
    (conexiones ?? []).forEach((c) => {
        if (c.from_type === modeloPuerto) ocupados.add(Number(c.from_id));
        if (c.to_type === modeloPuerto) ocupados.add(Number(c.to_id));
    });
    const opciones = [];
    aplanar(equipos)
        .filter((d) => d?.type === "organizer")
        .forEach((d) => {
            (d.ports ?? []).forEach((p) => {
                if (ocupados.has(Number(p.id))) return;
                opciones.push({ id: p.id, odf_id: d.id, odf: d.name ?? `ODF ${d.id}`, puerto: String(p.name ?? p.id), label: `${d.name ?? `ODF ${d.id}`} · puerto ${p.name ?? p.id}` });
            });
        });
    return opciones;
};

/** Opciones válidas para B: las mismas que A, sin el puerto ya elegido en A y solo del mismo ODF. */
export const opcionesParaB = (opciones, idA) => {
    const a = (opciones ?? []).find((o) => o.id === idA);
    return (opciones ?? []).filter((o) => o.id !== idA && (!a || o.odf_id === a.odf_id));
};

/** Si el puerto SFP ya tiene su conexión dual → «Conectado a ODF X: A=n, B=m»; si no, null. */
export const textoConectadoDual = (puertoId, equipos, conexiones, modeloPuerto = MODELO_PUERTO) => {
    const otros = [];
    (conexiones ?? []).forEach((c) => {
        if (c.from_type === modeloPuerto && Number(c.from_id) === Number(puertoId) && c.to_type === modeloPuerto) otros.push(Number(c.to_id));
        else if (c.to_type === modeloPuerto && Number(c.to_id) === Number(puertoId) && c.from_type === modeloPuerto) otros.push(Number(c.from_id));
    });
    const info = [];
    aplanar(equipos).forEach((d) => {
        if (d?.type !== "organizer") return;
        (d.ports ?? []).forEach((p) => {
            if (otros.includes(Number(p.id))) info.push({ odf: d.name ?? `ODF ${d.id}`, puerto: String(p.name ?? p.id), id: Number(p.id) });
        });
    });
    if (info.length < 2) return null;
    info.sort((x, y) => x.id - y.id);
    return `Conectado a ${info[0].odf}: A=${info[0].puerto}, B=${info[1].puerto}`;
};
