// #3231 — Historial de la caja: subpestañas, textos y datos del formulario de comentarios.
export const SUBPESTANAS = [
    { name: "potencia", label: "Potencia" },
    { name: "ordenes", label: "Órdenes de servicio" },
];
// Mismo modelo que las pestañas principales de la caja (ServiceBoxConfiguration), solo más chicas.
export const CLASES_SUBPESTANAS = "mr-carpetas mr-pestanas-caja mr-carpetas-chicas";

// #3232 — la caja de empalme no tiene mediciones de potencia: solo órdenes.
export const subpestanasDe = (tipo) => (tipo === "empalme" ? SUBPESTANAS.filter((s) => s.name === "ordenes") : SUBPESTANAS);

export const subpestanaValida = (v, tipo) => {
    const lista = subpestanasDe(tipo);
    return lista.some((s) => s.name === v) ? v : lista[0].name;
};

export const urlHistorialCaja = (layerId) => `/mapa-red/api/cajas/${layerId}/ordenes`;
export const urlComentarios = (layerId, id = null) => `/mapa-red/api/cajas/${layerId}/comentarios${id ? `/${id}` : ""}`;

export const hoy = (d = new Date()) => {
    const p = (n) => String(n).padStart(2, "0");
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
};

// «2027-01-31» → «31/01/2027»; con hora («2027-01-31 14:05:00») la conserva sin segundos.
export const fechaCorta = (v) => {
    if (!v) return "—";
    const [dia, hora] = String(v).split(/[ T]/);
    const [a, m, d] = dia.split("-");
    return `${d}/${m}/${a}${hora ? ` ${hora.slice(0, 5)}` : ""}`;
};

export const claveRenglon = (f) => {
    if (f.tipo === "orden") return f.ref;
    return f.tipo === "fusion" ? `f${f.fecha}-${f.responsable}` : `c${f.comentario.id}`;
};
