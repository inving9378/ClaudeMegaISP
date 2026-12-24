// #2853 — arma el payload de POST /mapa-red/api/connections/dual (SFP dual → dos puertos A y B del ODF).
// Lógica PURA (sin Vue ni DOM). Contrato: ConnectionsController::conectarDual y ConexionDualService.
// Solo guard defensivo: las reglas APC/UPC y de ocupación las valida el backend, no se duplican aquí.
import { colorRuta } from "./trazoSite.js";
import { esOrganizador, esTrasero, puertosDeCara } from "./caraPuerto.js";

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

/**
 * #3150 — qué hacer al tocar un puerto en «Dispositivos y conexiones» del site. Lógica PURA; todo por id.
 * @param {object|null} odfA puerto A del ODF ya elegido
 * @param {object|null} origen puerto origen seleccionado
 * @param {object} destino puerto que se acaba de tocar
 * @returns {{paso: "normal"|"elegirA"|"cancelarA"|"conectar"|"rechazar", error?: string}}
 */
export const pasoDualSite = (odfA, origen, destino) => {
    const esSfpDual = (p) => p?.transceiver_modo === "dual" && p.device_type !== "organizer";
    if (!esSfpDual(origen)) {
        // Orden inverso (ODF → SFP dual): también crearía una conexión simple.
        return origen?.device_type === "organizer" && esSfpDual(destino)
            ? { paso: "rechazar", error: "Para un SFP dual elige primero el puerto SFP y después los puertos A y B del ODF." }
            : { paso: "normal" };
    }
    // Tocar el propio puerto de origen conserva su comportamiento de siempre (deseleccionar).
    if (destino?.id === origen.id && destino.model_type === origen.model_type) return { paso: "normal" };
    if (destino?.device_type !== "organizer") {
        return { paso: "rechazar", error: "Un SFP dual solo se conecta a dos puertos de un ODF (A y B)." };
    }
    if (!odfA) return { paso: "elegirA" };
    if (odfA.id === destino.id) return { paso: "cancelarA" };
    if (odfA.device_id !== destino.device_id) return { paso: "rechazar", error: "Los puertos A y B deben ser del mismo ODF." };
    return { paso: "conectar" };
};

// #3151 — marcas A/B del par dual sobre los puertos del ODF (la dibuja la pieza 3). Lógica PURA, solo por ids.

/** Pulido del extremo `lado` («a»/«b») según su conector «SC/UPC»; null si no lo trae. */
const pulidoDe = (conexion, extremo) => /(apc|upc)$/i.exec(conexion?.[`conector_${extremo}`] ?? "")?.[1].toLowerCase() ?? null;

/**
 * El extremo SFP es el puerto que comparten las dos filas del mismo `par`. Con un solo lado conectado (#3057)
 * no hay con qué comparar y vale el contrato del backend (ConexionDualService): `from` = SFP, `to` = ODF.
 *
 * @returns {Map<number, {lado:'A'|'B', par:string, puertoEquipoId:number, conexionId:number, color:string}>}
 */
export const marcasDualOdf = (conexiones, modeloPuerto = MODELO_PUERTO) => {
    const duales = (conexiones ?? []).filter((c) => c?.data?.dual?.lado && c.from_type === modeloPuerto && c.to_type === modeloPuerto);
    const porPar = new Map();
    duales.forEach((c) => porPar.set(c.data.dual.par, [...(porPar.get(c.data.dual.par) ?? []), c]));

    const marcas = new Map();
    duales.forEach((c) => {
        const otra = porPar.get(c.data.dual.par).find((o) => o !== c);
        const enOtra = otra ? [Number(otra.from_id), Number(otra.to_id)] : [];
        const sfpEsTo = enOtra.includes(Number(c.to_id));
        const [sfp, odf, extremo] = sfpEsTo ? [c.to_id, c.from_id, "a"] : [c.from_id, c.to_id, "b"];
        marcas.set(Number(odf), {
            lado: c.data.dual.lado,
            par: c.data.dual.par,
            puertoEquipoId: Number(sfp),
            conexionId: Number(c.id),
            color: c.color || colorRuta(pulidoDe(c, extremo)),
        });
    });
    return marcas;
};

/** Número del puerto: los dígitos al final de su nombre (mismo criterio que placaRack.ordenarPorNumero). */
const numeroDePuerto = (puerto) => {
    const m = /(\d+)\s*$/.exec(String(puerto?.name ?? ""));
    return m ? Number(m[1]) : null;
};

/**
 * Marca que se pinta en `puerto` del ODF: la propia o, si es un puerto trasero, la del puerto frontal con el
 * mismo número del MISMO equipo. null si no le toca ninguna.
 */
export const marcaDualEnCara = (equipoOdf, puerto, marcas) => {
    const propia = marcas?.get(Number(puerto?.id));
    if (propia) return propia;
    const numero = numeroDePuerto(puerto);
    if (numero === null || !esOrganizador(equipoOdf?.type)) return null;

    const ids = (cara) => new Set(puertosDeCara(equipoOdf, cara).map((p) => Number(p.id)));
    const [frente, atras] = [ids("frente"), ids("atras")];
    // Un puerto sin `vista` de un `odf` sale en las dos caras: ahí decide esTrasero.
    const trasero = (p) => atras.has(Number(p.id)) && (!frente.has(Number(p.id)) || esTrasero(equipoOdf.type, p));
    if (!(equipoOdf.ports ?? []).some((p) => Number(p.id) === Number(puerto.id) && trasero(p))) return null;

    const frontal = equipoOdf.ports.find(
        (p) => frente.has(Number(p.id)) && !trasero(p) && numeroDePuerto(p) === numero && marcas?.has(Number(p.id))
    );
    return frontal ? marcas.get(Number(frontal.id)) : null;
};
