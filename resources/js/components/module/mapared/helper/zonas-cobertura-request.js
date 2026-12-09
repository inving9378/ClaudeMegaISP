// #2529 (Z1): API de zonas de cobertura (cobertura declarada, MR-22). Mismo patrón que cobertura-request.js.
const BASE = "/mapa-red/api/cobertura-declarada";

export const getZonasCobertura = async () => {
    try {
        const { data } = await axios.get(BASE);
        return data;
    } catch (e) {
        return null;
    }
};

export const getZonaCobertura = (id) => axios.get(`${BASE}/${id}`).then((r) => r.data);

export const crearZonaCobertura = (datos) => axios.post(BASE, datos).then((r) => r.data);

export const actualizarZonaCobertura = (id, datos) => axios.put(`${BASE}/${id}`, datos).then((r) => r.data);

export const unirZonasCobertura = (ids, polygon, nombre) =>
    axios.post(`${BASE}/unir`, { ids, polygon, ...(nombre ? { nombre } : {}) }).then((r) => r.data);
