// #2050 — estructura ligera del site: arma de vuelta las tablas { tabla, comun, campos, filas } que manda el
// servidor (Support/EstructuraSite.php). Una respuesta sin tablas se devuelve tal cual.
export const desarmarTabla = (t) => {
    if (!t || Array.isArray(t) || !Array.isArray(t.filas)) return t;
    const { comun = {}, campos = [], filas } = t;
    return filas.map((fila) => {
        const o = { ...comun };
        for (let i = 0; i < campos.length; i++) o[campos[i]] = fila[i];
        return o;
    });
};

export const desarmarEstructura = (data) => {
    if (!data) return data;
    (data.devices ?? []).forEach((d) => (d.ports = desarmarTabla(d.ports)));
    (data.routes ?? []).forEach((r) => (r.fibers = desarmarTabla(r.fibers)));
    if (data.conexiones_ligeras) data.conexiones_ligeras = desarmarTabla(data.conexiones_ligeras);
    return data;
};
