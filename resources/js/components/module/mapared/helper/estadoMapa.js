// #3101 — textos de la barra de estado del mapa (sin Vue ni Leaflet).
import { CAPAS_CONTEO, hayFiltros } from "./filtrosZona.js";

export const textoCoordenadas = (p) => (p ? `${p.lat.toFixed(6)}, ${p.lng.toFixed(6)}` : "—");

/** Distancia que cubren 100 px de pantalla a esa latitud y zoom (proyección web de Leaflet). */
export const textoEscala = (lat, zoom) => {
    if (!Number.isFinite(lat) || !Number.isFinite(zoom)) return "—";
    const metros = (100 * 156543.03392 * Math.cos((lat * Math.PI) / 180)) / 2 ** zoom;
    const corto = (n) => Number(n.toPrecision(2)).toLocaleString("es-MX");
    return `100 px ≈ ${metros >= 1000 ? `${corto(metros / 1000)} km` : `${corto(metros)} m`}`;
};

export const textoVista = (zonas) => (zonas ? `Por zona (${zonas})` : "Toda la red");

export const textoFiltros = (f = {}, proyectos = []) => {
    if (!hayFiltros(f)) return "Sin filtros";
    const partes = [];
    if (f.tipos?.length) partes.push(f.tipos.map((d) => CAPAS_CONTEO.find((c) => c.dialog === d)?.nombre ?? d).join(", "));
    if (f.proyecto != null) partes.push(proyectos.find((p) => p.id === f.proyecto)?.nombre ?? `Proyecto ${f.proyecto}`);
    if (f.estado) partes.push(`Estado: ${f.estado.replace("_", " ")}`);
    if (f.desde) partes.push(`Desde ${f.desde}`);
    if (f.hasta) partes.push(`Hasta ${f.hasta}`);
    return partes.join(" · ");
};

/** «quién · dd/mm hh:mm» del registro que devolvió el servidor. */
export const textoRegistro = (r) => {
    if (!r) return "sin registrar";
    const fecha = new Date(r.en);
    const cuando = Number.isNaN(fecha.getTime())
        ? ""
        : ` · ${fecha.toLocaleString("es-MX", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" })}`;
    return `${r.por}${cuando}`;
};
