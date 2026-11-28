// #1948 — peticiones de solo lectura del árbol lateral (conteos, hijos paginados, grupos).
import axios from "axios";

const get = async (url, params, signal) => {
    try {
        return (await axios.get(`/mapa-red/api/arbol${url}`, { params, signal })).data;
    } catch (e) {
        return null; // cancelada o error: el llamador decide
    }
};

export const getArbolConteos = () => get("/conteos");
export const getArbolHijos = (parentKey, page = 1, perPage = 50) => get("/hijos", { parent_key: parentKey, page, per_page: perPage });
export const getArbolGrupos = (agrupar, q = "", page = 1, perPage = 50, signal) =>
    get("/grupos", { agrupar, q, page, per_page: perPage }, signal);
export const getArbolElementos = (agrupar, id, page = 1, perPage = 200) =>
    get(`/grupos/${agrupar}/${id ?? "sin"}/elementos`, { page, per_page: perPage });
