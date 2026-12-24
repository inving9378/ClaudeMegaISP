import { desarmarEstructura } from "./estructuraSite";
/**
 * opciones.ligero (#1338, solo el site): sin las conexiones completas; se piden con getConexiones.
 * opciones.estructura (#2050, con ligero): la misma carga empaquetada y sin lo que el lienzo no dibuja.
 */
export const getLayerConfig = async (id, opciones = {}) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/layers/configuration/${id}`, opciones.ligero ? { ligero: 1, ...(opciones.estructura ? { estructura: 1 } : {}) } : {}, opciones.timeout ? { timeout: opciones.timeout } : {})
        .then((response) => {
            data = desarmarEstructura(response.data);
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const getLayerResumen = async (id) => {
    let data = null;
    await axios
        .get(`/mapa-red/api/layers/${id}/resumen`)
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const getAvaiablesRoutes = async (id, all = false) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/layers/avaiables-routes${id ? `/${id}` : ""}`, { all })
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const assignRoutes = async (id, routes) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/layers/assign-routes/${id}`, {
            routes,
        })
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const unassignRoute = async (id) => {
    let data = null;
    await axios
        .delete(`/mapa-red/api/layers/unassign-route/${id}`)
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const changeRoutePosition = async (id, params) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/layers/change-route-position/${id}`, params)
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const createInput = async (id, params) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/layers/create-input/${id}`, params)
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const updateInput = async (id, params) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/layers/update-input/${id}`, params)
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const updateMarkersDistanceFromRoute = async (id, markers) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/layers/update-markers-distance-from-route/${id}`, {
            markers,
        })
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

// #1331 — «Editar disposición» → Guardar: U de cada equipo en los racks del site, de un solo envío.
// Devuelve { ok: true, data } con la configuración nueva, o { ok: false, message, errores } (422).
export const saveDisposicion = async (siteId, payload) => {
    try {
        const response = await axios.put(`/mapa-red/api/layers/${siteId}/disposicion`, payload);
        return { ok: true, data: response.data };
    } catch (e) {
        return {
            ok: false,
            status: e?.response?.status ?? null,
            message: e?.response?.data?.message ?? "No se pudo guardar la disposición. Intenta de nuevo.",
            errores: e?.response?.data?.errores ?? [],
        };
    }
};

// #2182 — mover un equipo a la U pedida de un rack del site. { ok, data: {equipos, antes} } o { ok:false, message }.
export const moverEquipoRack = async (siteId, deviceId, rackId, rackU, restaurarLibres = []) => {
    huboEscritura();
    try {
        const response = await axios.post(`/mapa-red/api/layers/${siteId}/equipos/${deviceId}/mover-rack`, {
            rack_id: rackId,
            rack_u: rackU,
            ...(restaurarLibres.length ? { restaurar_libres: restaurarLibres } : {}),
        });
        return { ok: true, data: response.data };
    } catch (e) {
        return { ok: false, message: e?.response?.data?.message ?? "No se pudo mover el equipo. Intenta de nuevo." };
    }
};

// #2183 — bloques de unidades libres de los racks del site. Todas devuelven { ok, unidades } o { ok:false, message }.
const llamarLibres = async (metodo, siteId, id, payload) => {
    if (metodo !== "get") huboEscritura();
    try {
        const r = await axios({ method: metodo, url: `/mapa-red/api/layers/${siteId}/unidades-libres${id ? `/${id}` : ""}`, data: payload });
        return { ok: true, unidades: r.data?.unidades ?? [] };
    } catch (e) {
        return { ok: false, message: e?.response?.data?.message ?? "No se pudieron guardar las unidades libres. Intenta de nuevo." };
    }
};
export const getUnidadesLibres = (siteId) => llamarLibres("get", siteId);
/** Con `id` redimensiona ese bloque; sin él crea uno nuevo. */
export const saveUnidadesLibres = (siteId, { id, ...datos }) => llamarLibres(id ? "put" : "post", siteId, id, datos);
export const deleteUnidadesLibres = (siteId, id) => llamarLibres("delete", siteId, id);

// #1398 (M-S2) — entradas de fibra del site (`rejillas` es la ruta del API que las entrega). Todas devuelven { ok, data } o { ok:false, message }.
const llamarRejillas = async (metodo, url, payload) => {
    if (metodo !== "get") huboEscritura();
    try {
        const r = await axios({ method: metodo, url: `/mapa-red/api/layers/${url}`, data: payload });
        return { ok: true, data: r.data };
    } catch (e) {
        return { ok: false, message: e?.response?.data?.message ?? "No se pudo guardar. Intenta de nuevo." };
    }
};
export const getRejillas = (siteId) => llamarRejillas("get", `${siteId}/rejillas`);
export const saveEntradaSite = (siteId, p, id = null) =>
    llamarRejillas(id ? "put" : "post", `${siteId}/entradas-site${id ? `/${id}` : ""}`, p);
export const deleteEntradaSite = (siteId, id, decision = null) => llamarRejillas("delete", `${siteId}/entradas-site/${id}`, decision);

// #2050 — dos partes de la pantalla que piden lo mismo a la vez comparten UNA llamada. Solo mientras va en
// camino: al terminar se olvida, y cualquier escritura olvida lo pendiente para no devolver datos de antes.
const enCamino = new Map();
const compartida = (url, pedir) => {
    if (!enCamino.has(url)) {
        const p = pedir(url).finally(() => enCamino.get(url) === p && enCamino.delete(url));
        enCamino.set(url, p);
    }
    return enCamino.get(url);
};
let escrituras = 0;
const huboEscritura = () => (escrituras++, enCamino.clear());
/** #2179: cambia con cada escritura; sirve para saber si una lectura se pidió antes de la última. */
export const marcaDeEscritura = () => escrituras;

// #1479 (M-S8 F2b) — entradas del site con cable, tubos (color) e hilos asignados/instalados (#1478).
/** `{ entradas, troncales_organizador, avisos }` (#2037) o null si falla. */
export const getEntradasSite = (siteId) =>
    compartida(`/mapa-red/api/layers/${siteId}/entradas-detalle`, async (url) => {
        try {
            return (await axios.get(url)).data;
        } catch (e) {
            return null;
        }
    });

/**
 * #1338 — conexiones completas (misma forma que la configuración) de unos equipos y entradas, al
 * encender su ojo o con «Mostrar todos» (un solo envío). #2065: `{ connections, version }` o null, y dos
 * pedidos iguales a la vez comparten la llamada.
 */
export const getConexionesConVersion = (id, { equipos = [], entradas = [] } = {}) =>
    compartida(`/mapa-red/api/layers/${id}/conexiones?${JSON.stringify([equipos, entradas])}`, async () => {
        try {
            return (await axios.get(`/mapa-red/api/layers/${id}/conexiones`, { params: { equipos, entradas } })).data;
        } catch (e) {
            return null;
        }
    });
export const getConexiones = async (id, lote) => (await getConexionesConVersion(id, lote))?.connections ?? null;
// #2065 — marca de versión de las conexiones del site (sin bajarlas) o null.
export const getVersionConexiones = async (id) => {
    try {
        return (await axios.get(`/mapa-red/api/layers/${id}/conexiones`, { params: { solo_version: 1 } })).data?.version ?? null;
    } catch (e) {
        return null;
    }
};

// #2067 — tramos ducto → puerto del site: { cables, traseros } o null.
export const getLineasDucto = (siteId) =>
    compartida(`/mapa-red/api/layers/${siteId}/ducto-lineas`, async (url) => {
        try {
            return (await axios.get(url)).data;
        } catch (e) {
            return null;
        }
    });
export const getHilosCable = async (cableId) => {
    try {
        return (await axios.get(`/mapa-red/api/cables/${cableId}/hilos`)).data;
    } catch (e) {
        return null;
    }
};
// Devuelve la respuesta o { error } (mensaje del servidor) para que la UI lo muestre.
const postAsig = async (url, body) => {
    huboEscritura();
    try {
        return (await axios.post(url, body)).data;
    } catch (e) {
        return { error: e.response?.data?.message ?? "No se pudo completar la acción." };
    }
};
export const asignarHilos = (siteId, body) => postAsig(`/mapa-red/api/layers/${siteId}/asignaciones`, body);
export const desasignarHilos = (siteId, hiloIds) => postAsig(`/mapa-red/api/layers/${siteId}/asignaciones/desasignar`, { hilo_ids: hiloIds });
// #2178 — pérdida de la fusión de un hilo colocado (null = vuelve a «estimada»).
export const guardarFusionHilo = (siteId, hiloId, perdidaDb) => postAsig(`/mapa-red/api/layers/${siteId}/asignaciones/fusion`, { hilo_id: hiloId, perdida_db: perdidaDb });
// #1483 (M-S8 F3c) — marcar planeado/instalado, Deshacer en el servidor (token de 6 s) y resumen por cable.
export const marcarHilos = (siteId, body) => postAsig(`/mapa-red/api/layers/${siteId}/asignaciones/marcar`, body);
export const deshacerAccion = (siteId, token) => postAsig(`/mapa-red/api/layers/${siteId}/asignaciones/deshacer`, { token });
// #1953 (2/3) — conexión trasera consecutiva al soltar la punta: vista previa (verde/rojo), conectar y Deshacer persistente.
export const previsualizarConexionTrasera = (siteId, body) => postAsig(`/mapa-red/api/layers/${siteId}/conexion-trasera/previsualizar`, body);
export const conectarTrasero = (siteId, body) => postAsig(`/mapa-red/api/layers/${siteId}/conexion-trasera`, body);
export const deshacerConexionTrasera = (siteId) => postAsig(`/mapa-red/api/layers/${siteId}/conexion-trasera/deshacer`, {});
// #1900 (F1 de #1892) — plan de entradas de fibra de un ODF (backend #1680). GET → { plan, total_puertos, rangos } o null;
// PUT (plan completo) → { ok, data } o { ok:false, message }. La UI de edición llega en una fase posterior.
export const getEntradasOdf = async (siteId, deviceId) => {
    try {
        return (await axios.get(`/mapa-red/api/layers/${siteId}/equipos/${deviceId}/entradas-odf`)).data;
    } catch (e) {
        return null;
    }
};
export const saveEntradasOdf = (siteId, deviceId, entradas) => llamarRejillas("put", `${siteId}/equipos/${deviceId}/entradas-odf`, { entradas });

// #1975 — Entradas con varios cables (contrato del #1976): listar, agregar, vista previa y quitar con confirmación.
const llamarEntradasCables = async (metodo, ruta, body = null) => {
    if (metodo !== "get") huboEscritura();
    try {
        const r = await axios.request({ method: metodo, url: `/mapa-red/api/layers/${ruta}`, data: body });
        return { ok: true, data: r.data };
    } catch (e) {
        const errores = e.response?.data?.errors;
        return { ok: false, message: errores?.cable_id?.[0] ?? errores?.ruta_id?.[0] ?? e.response?.data?.message ?? "No se pudo completar la acción." };
    }
};
export const getEntradasCables = (siteId) => compartida(`${siteId}/entradas-cables`, (ruta) => llamarEntradasCables("get", ruta));
// #2050 — el plan de todos los ODF del site en una llamada: [{ id, plan }] o null.
export const getEntradasOdfSite = async (siteId) => {
    try {
        return (await axios.get(`/mapa-red/api/layers/${siteId}/entradas-odf`)).data?.equipos ?? null;
    } catch (e) {
        return null;
    }
};
// #2060 — `cual` = { cable_id } o { ruta_id } (troncal dibujada que aún no tiene cable: el servidor lo crea).
export const agregarCableEntrada = (siteId, entradaId, cual) => llamarEntradasCables("post", `${siteId}/entradas-site/${entradaId}/cables`, cual);
export const previsualizarQuitarCable = (siteId, entradaId, cableId) => llamarEntradasCables("get", `${siteId}/entradas-site/${entradaId}/cables/${cableId}/desconexion`);
export const quitarCableEntrada = (siteId, entradaId, cableId) => llamarEntradasCables("delete", `${siteId}/entradas-site/${entradaId}/cables/${cableId}`, { confirmar: true });
// #1983 — mover un cable entre entradas y vista previa del borrado de una entrada con cables.
export const moverCableEntrada = (siteId, entradaId, cableId, destinoId) => llamarEntradasCables("post", `${siteId}/entradas-site/${entradaId}/cables/${cableId}/mover`, { destino_id: destinoId });
export const previsualizarBorrarEntrada = (siteId, entradaId) => llamarEntradasCables("get", `${siteId}/entradas-site/${entradaId}/borrado`);
// #1990/#2060 — troncales dibujadas cerca del ducto (punto de la pared) o por nombre. filtros: { radio_m, q }.
export const getTroncalesCercanasDucto = (siteId, entradaId, filtros = {}) => {
    const consulta = new URLSearchParams(Object.entries(filtros).filter(([, v]) => v)).toString();
    return llamarEntradasCables("get", `${siteId}/entradas-site/${entradaId}/troncales-cercanas${consulta ? `?${consulta}` : ""}`);
};

/** #2177 — guarda las columnas ({ izq, der }) o la capacidad de entradas; devuelve la configuración de la caja o null. */
export const guardarColocacionEntradas = async (id, params) => {
    try {
        return (await axios.put(`/mapa-red/api/layers/${id}/entradas-colocacion`, params)).data;
    } catch (e) {
        return null;
    }
};

// #2768 (F3 de #2755) — bandeja de llegada: conectar buffer/hilo, desconectar y pérdida de fusión (endpoints de #2779).
const putBandeja = async (url, body) => {
    huboEscritura();
    try {
        return (await axios.put(url, body)).data;
    } catch (e) {
        return { error: e.response?.data?.message ?? "No se pudo completar la acción." };
    }
};
// Los 422 traen `ocupados`: se conserva en el error para nombrarlos en pantalla.
const postBandeja = async (url, body) => {
    huboEscritura();
    try {
        return (await axios.post(url, body)).data;
    } catch (e) {
        return { error: e.response?.data?.message ?? "No se pudo completar la acción.", ocupados: e.response?.data?.ocupados ?? [] };
    }
};
export const conectarBufferBandeja = (siteId, body) => postBandeja(`/mapa-red/api/layers/${siteId}/bandeja-llegada/conectar-buffer`, body);
export const conectarHiloBandeja = (siteId, body) => postBandeja(`/mapa-red/api/layers/${siteId}/bandeja-llegada/conectar-hilo`, body);
export const desconectarBandeja = (siteId, hiloIds) => postBandeja(`/mapa-red/api/layers/${siteId}/bandeja-llegada/desconectar`, { hilo_ids: hiloIds });
export const perdidaBandeja = (siteId, hiloIds, perdidaDb) => putBandeja(`/mapa-red/api/layers/${siteId}/bandeja-llegada/perdida`, { hilo_ids: hiloIds, perdida_db: perdidaDb });
