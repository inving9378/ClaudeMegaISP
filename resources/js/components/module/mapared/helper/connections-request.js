// #2350 (une #2324 y #2337) — un solo aviso al fallar: `alFallar(mensaje, cambio)`.
// - mensaje: el texto del servidor en un rechazo 4xx (409 puerto/cliente ocupado, 422 validación, 403 permiso);
//   en un 5xx o sin respuesta va null y cada pantalla pone su propio texto (no se enseña el error interno).
// - cambio: solo en el 409; pone al día la pantalla con lo que ocupa el lugar.
const avisarFallo = (e, alFallar) => {
    const status = e?.response?.status ?? 0;
    const mensaje = status >= 400 && status < 500 ? e.response.data?.message || null : null;
    alFallar?.(mensaje, status === 409 ? e.response.data?.cambio ?? null : null);
};

/** #2337 — aviso cuando el Deshacer restauró solo una parte. */
export const textoRechazadas = (rechazadas) =>
    `No se restaur${rechazadas.length === 1 ? "ó 1 conexión" : `aron ${rechazadas.length} conexiones`}: ${[...new Set(rechazadas.map((r) => r.message))].join(" ")}`;

export const saveConnection = async (params, alFallar = null) => {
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
            avisarFallo(e, alFallar);
        });
    return data;
};

/** #2852 — SFP dual a dos puertos del ODF (A y B); el servidor aplica las reglas y pone el color por pulido. */
export const saveConnectionDual = async (params, alFallar = null) => {
    let data = null;
    await axios
        .post("/mapa-red/api/connections/dual", params)
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
            const msg422 = e?.response?.status === 422 ? Object.values(e.response.data?.errors ?? {}).flat()[0] : null;
            if (msg422) alFallar?.(msg422, null);
            else avisarFallo(e, alFallar);
        });
    return data;
};

/** #3060 — un solo lado (A o B) de un puerto dual a un puerto libre del ODF (endpoint de #3057). */
export const saveConnectionLadoDual = async (params, alFallar = null) => {
    let data = null;
    await axios
        .post("/mapa-red/api/connections/dual/lado", params)
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
            const msg422 = e?.response?.status === 422 ? Object.values(e.response.data?.errors ?? {}).flat()[0] : null;
            if (msg422) alFallar?.(msg422, null);
            else avisarFallo(e, alFallar);
        });
    return data;
};

export const saveConnectionMultiple = async (id, connections, alFallar = null, bitacora = null) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/connections-multiple/${id}`, bitacora ? { connections, bitacora } : { connections })
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
            avisarFallo(e, alFallar);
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

export const removeClientFromDrop = async (id, cableRetirado = null) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/service-box/remove-client-from-drop/${id}`, cableRetirado === null ? {} : { cable_retirado: cableRetirado })
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const restoreConnection = async (id, alFallar = null) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/connections/${id}/restaurar`)
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
            avisarFallo(e, alFallar);
        });
    return data;
};

// #1474 — quitar varias conexiones a la vez (con Deshacer) y volver a ponerlas.
const postVarias = async (siteId, accion, ids, alFallar = null) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/layers/${siteId}/connections/${accion}`, { ids })
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
            avisarFallo(e, alFallar);
        });
    return data;
};
export const quitarConexiones = (siteId, ids, alFallar) => postVarias(siteId, "quitar-varias", ids, alFallar);
export const restaurarConexiones = (siteId, ids, alFallar) => postVarias(siteId, "restaurar-varias", ids, alFallar);

// #3522 — capturas del retiro: mismas evidencias de la caja (disco privado, mismo permiso).
export const subirCapturasRetiro = async (layerId, archivos) => {
    if (!layerId || !archivos.length) return true;
    const form = new FormData();
    archivos.forEach((a) => form.append("fotos[]", a));
    form.append("tipo_evidencia", "despues");
    form.append("nota", "Retiro de drop");
    try {
        await axios.post(`/mapa-red/api/evidencias/caja_servicio/${layerId}`, form);
        return true;
    } catch (e) {
        return false;
    }
};
