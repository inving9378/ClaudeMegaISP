// #2535 — proyecto activo del usuario (endpoint de A1, #2534) y lista de proyectos para el selector.
import axios from "axios";
import { getArbolHijos } from "./arbol-request";

/** `{ id, name, parent_id }` o null. `undefined` si falló la petición. */
export const getProyectoActivo = async () => {
    try {
        return (await axios.get("/mapa-red/api/proyecto-activo")).data?.proyecto ?? null;
    } catch (e) {
        return undefined;
    }
};

/** Guarda el activo (null lo limpia). Devuelve `{ ok, proyecto, mensaje }`. */
export const fijarProyectoActivo = async (id) => {
    try {
        const r = await axios.put("/mapa-red/api/proyecto-activo", { proyecto_id: id });
        return { ok: true, proyecto: r.data?.proyecto ?? null };
    } catch (e) {
        const errores = e?.response?.data?.errors;
        return { ok: false, mensaje: errores?.proyecto_id?.[0] ?? "No se pudo cambiar el proyecto. Intenta de nuevo." };
    }
};

/** Carpetas de primer nivel de «Proyectos». */
export const getListaProyectos = async () => (await getArbolHijos("project-root", 1, 200))?.data ?? null;
