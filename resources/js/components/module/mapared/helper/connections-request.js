export const saveConnection = async (params) => {
    let data = null;
    await axios[params.id ? "put" : "post"](
        `/mapa-red/api/connections${params.id ? `/${params.id}` : ""}`,
        params
    )
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const saveConnectionMultiple = async (id, connections) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/connections-multiple/${id}`, { connections })
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const destroyConnection = async (id) => {
    let data = null;
    await axios
        .delete(`/mapa-red/api/connections/${id}`)
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const cutConnections = async (layer_id, cuts, removed, updated) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/connections/cut/${layer_id}`, {
            cuts,
            removed,
            updated,
        })
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const removeClientFromDrop = async (id) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/service-box/remove-client-from-drop/${id}`)
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const restoreConnection = async (id) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/connections/${id}/restaurar`)
        .then((response) => {
            data = response.data;
        })
        .catch(() => {
            data = null;
        });
    return data;
};

// #1474 — quitar varias conexiones a la vez (con Deshacer) y volver a ponerlas.
const postVarias = async (siteId, accion, ids) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/layers/${siteId}/connections/${accion}`, { ids })
        .then((response) => {
            data = response.data;
        })
        .catch(() => {
            data = null;
        });
    return data;
};
export const quitarConexiones = (siteId, ids) => postVarias(siteId, "quitar-varias", ids);
export const restaurarConexiones = (siteId, ids) => postVarias(siteId, "restaurar-varias", ids);
