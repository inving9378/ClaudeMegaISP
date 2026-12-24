// #3191 — lógica del selector «Municipio» de la ficha de región. Siempre por id; el nombre es solo etiqueta.

const plano = (t) => String(t ?? "").normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim();

/** El mismo nombre se repite entre estados: la etiqueta lleva el estado. */
export const opcionesMunicipio = (municipios = []) =>
    municipios.map((m) => ({ value: Number(m.id), label: m.estado ? `${m.name}, ${m.estado}` : String(m.name) }));

export const filtrarMunicipios = (opciones, texto) => {
    const q = plano(texto);
    return q ? opciones.filter((o) => plano(o.label).includes(q)) : opciones;
};

export const municipioDeZona = (zonas = [], zonaId) =>
    zonas.find((z) => Number(z.id) === Number(zonaId))?.municipality_id ?? null;

/** Solo se escribe si se puede editar, se leyó el valor actual y cambió. */
export const hayQueGuardarMunicipio = ({ puede, cargado, original, elegido }) =>
    Boolean(puede && cargado && (original ?? null) !== (elegido ?? null));

/** #3251 — opciones del selector «Puerto PON»; el valor es el id, lo demás es solo etiqueta. */
export const opcionesPuertoPon = (puertos = []) =>
    puertos.map((p) => ({
        value: Number(p.id),
        label: [p.zona || "Sin zona", p.site, p.equipo, p.tarjeta == null ? null : `tarjeta ${p.tarjeta}`, `puerto ${p.puerto}`]
            .filter(Boolean)
            .join(" · "),
    }));
