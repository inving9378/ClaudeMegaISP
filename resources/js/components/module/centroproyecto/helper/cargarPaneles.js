/**
 * Lógica de petición de los paneles del Centro de Proyecto (#3823).
 * Cada panel tiene estado: cargando | error | vacio | listo. Se separa del .vue para poder probarla.
 */
export const PANELES = [
    { clave: "salud", titulo: "Salud del sistema", url: "/centro-proyecto/salud" },
    { clave: "colas", titulo: "Colas y tareas programadas", url: "/centro-proyecto/colas" },
    { clave: "kpis", titulo: "KPIs de negocio", url: "/centro-proyecto/kpis" },
    { clave: "arquitectura", titulo: "Mapa de arquitectura", url: "/centro-proyecto/arquitectura" },
    { clave: "roadmap", titulo: "Superficie de trabajo del Roadmap", url: "/centro-proyecto/roadmap" },
];

/** Un JSON sin contenido útil (vacío, o `{error:true}` del servidor) no es «listo». */
export function esVacio(datos) {
    if (datos === null || datos === undefined) return true;
    if (Array.isArray(datos)) return datos.length === 0;
    if (typeof datos === "object") return Object.keys(datos).length === 0;
    return false;
}

export function estadoInicial() {
    return Object.fromEntries(PANELES.map((p) => [p.clave, { estado: "cargando", datos: null }]));
}

export async function pedirJson(url, fetchFn = globalThis.fetch) {
    const r = await fetchFn(url, { headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" }, credentials: "same-origin" });
    if (!r.ok) throw new Error("HTTP " + r.status);
    return r.json();
}

/** Carga un panel y devuelve su estado; nunca lanza. */
export async function cargarPanel(panel, fetchFn) {
    try {
        const datos = await pedirJson(panel.url, fetchFn);
        if (datos && datos.error === true) return { estado: "error", datos: null };
        return esVacio(datos) ? { estado: "vacio", datos: null } : { estado: "listo", datos };
    } catch (e) {
        return { estado: "error", datos: null };
    }
}

/** Carga todos (o solo `claves`) en paralelo; `alCambiar(clave, estado)` se llama al marcar «cargando» y al terminar. */
export async function cargarPaneles(alCambiar, { fetchFn, claves } = {}) {
    const lista = PANELES.filter((p) => !claves || claves.includes(p.clave));
    await Promise.all(
        lista.map(async (p) => {
            alCambiar(p.clave, { estado: "cargando", datos: null });
            alCambiar(p.clave, await cargarPanel(p, fetchFn));
        })
    );
}

export function horaActualizado(fecha = new Date()) {
    const dos = (n) => String(n).padStart(2, "0");
    return "Actualizado a las " + dos(fecha.getHours()) + ":" + dos(fecha.getMinutes());
}
