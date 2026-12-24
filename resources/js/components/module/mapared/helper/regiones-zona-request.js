// #3183: lectura de las regiones-zona y sus municipios (#3122). Mismo patrón que zonas-cobertura-request.js.
const BASE = "/mapa-red/api/regiones-zona";

/** {zonas:[{id,project_id,nombre,municipality_id,municipio}]}; null si la petición falla. */
export const getRegionesZona = async (municipalityId = null) => {
    try {
        const { data } = await axios.get(BASE, {
            params: municipalityId ? { municipality_id: municipalityId } : {},
        });
        return data;
    } catch (e) {
        return null;
    }
};

/** {municipios:[{id,name,state_id,zonas}]}; null si la petición falla. */
export const getMunicipiosConZonas = async () => {
    try {
        const { data } = await axios.get(`${BASE}/municipios`);
        return data;
    } catch (e) {
        return null;
    }
};

/** #3191 — catálogo completo {municipios:[{id,name,state_id,estado}]}; null si la petición falla. */
export const getCatalogoMunicipios = async () => {
    try {
        const { data } = await axios.get(`${BASE}/municipios`, { params: { todos: 1 } });
        return data;
    } catch (e) {
        return null;
    }
};

/** Asigna (null quita) el municipio de la región. {zona} o {error} con el motivo del servidor. */
export const putMunicipioZona = async (zonaId, municipalityId) => {
    try {
        const { data } = await axios.put(`${BASE}/${zonaId}/municipio`, { municipality_id: municipalityId });
        return data;
    } catch (e) {
        return { error: e?.response?.data?.message || "Error interno" };
    }
};

/** #3100 — {elementos:[{id,dialog,project_id,estado_obra,fecha}]} dentro de las zonas; null si falla. */
export const getElementosDeZonas = async (zonas) => {
    try {
        const { data } = await axios.get(`${BASE}/elementos`, { params: { zonas } });
        return data;
    } catch (e) {
        return null;
    }
};

/** #3251 — puertos PON del mapa {puertos:[{id,puerto,tarjeta,zona,equipo,site}]}; null si falla. */
export const getPuertosPon = async () => {
    try {
        const { data } = await axios.get(`${BASE}/puertos-pon`);
        return data;
    } catch (e) {
        return null;
    }
};

/** {puerto} ligado a la región (null si no tiene); null si la petición falla. */
export const getPuertoPonZona = async (zonaId) => {
    try {
        const { data } = await axios.get(`${BASE}/${zonaId}/puerto-pon`);
        return data;
    } catch (e) {
        return null;
    }
};

/** Liga (null quita) el puerto PON de la región. {puerto} o {error} con el motivo del servidor. */
export const putPuertoPonZona = async (zonaId, devicePortId) => {
    try {
        const { data } = await axios.put(`${BASE}/${zonaId}/puerto-pon`, { device_port_id: devicePortId });
        return data;
    } catch (e) {
        return { error: e?.response?.data?.message || "Error interno" };
    }
};
