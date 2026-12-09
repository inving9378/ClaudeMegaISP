import { message } from "../../../../helpers/toastMsg";

export const saveDevice = async (object) => {
    let data = null;
    await axios[object.id ? "put" : "post"](
        `/mapa-red/api/devices${object.id ? `/${object.id}` : ""}`,
        object
    )
        .then((response) => {
            data = response.data;
            // #2332 — avisos de la nomenclatura de puertos al guardar un splitter (no se borró nada).
            const aviso = response.headers?.["x-aviso-nomenclatura"];
            if (aviso) message(decodeURIComponent(aviso), "warning");
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const destroyDevice = async (id) => {
    let data = null;
    await axios
        .delete(`/mapa-red/api/devices/${id}`)
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const savePortDevice = async (object) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/devices/save-port/${object.id}`, object)
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const addPorts = async (id, ports) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/devices/add-ports/${id}`, { ports })
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};

export const changeCardOLTDirection = async (id, card, order) => {
    let data = null;
    await axios
        .post(`/mapa-red/api/devices/change-card-olt-direction/${id}`, { card, order })
        .then((response) => {
            data = response.data;
        })
        .catch((e) => {
            data = null;
        });
    return data;
};
