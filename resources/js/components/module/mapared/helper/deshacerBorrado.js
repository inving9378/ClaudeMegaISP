// #2657 (opción A): «Deshacer» después de borrar un dibujo del Mapa de Red.
// El DELETE de la capa sigue siendo duro (mismo endpoint y permiso de siempre). Antes de borrar se
// guarda una copia del elemento y durante SEGUNDOS_DESHACER se ofrece «Deshacer», que lo vuelve a
// crear con el alta normal (POST /mapa-red/api/layers, permiso maps_<tipo>_add). Solo para dibujos
// SIN conexiones; cables, cajas, sites y demás elementos con conexiones siguen con solo confirmación.
import { saveObject } from "./request";
import { message } from "../../../../helpers/toastMsg";

export const DIALOGS_CON_DESHACER = ["ducto_tunel", "note", "region"];
export const SEGUNDOS_DESHACER = 10;

/** Copia lista para volver a crear el elemento, o null si este tipo no admite «Deshacer». */
export const copiaParaDeshacer = (obj) => {
    if (!obj || !obj.coords || !obj.dialog || !DIALOGS_CON_DESHACER.includes(obj.dialog)) return null;
    // El alta siempre crea en el árbol de Proyectos: lo que vive en Red queda solo con confirmación.
    if (obj.classification && obj.classification !== "project") return null;
    const copia = {
        project_id: obj.parent_id ?? null,
        type: obj.type,
        coords: obj.coords,
        color: obj.color,
        weight: obj.weight,
        distance: obj.distance,
        text: obj.text,
        dialog: obj.dialog,
        icon: obj.icon,
        icon_color: obj.icon_color,
        label: "name",
        level: obj.level,
        data: obj.data ?? obj.properties ?? {},
    };
    return JSON.parse(JSON.stringify(copia));
};

/** Vuelve a crear el elemento y avisa al mapa (evento mapared:dibujo-restaurado) para pintarlo. */
export const restaurarCopia = async (copia) => {
    const nuevo = await saveObject(copia);
    if (!nuevo) {
        message("No se pudo deshacer el borrado", "error");
        return null;
    }
    window.dispatchEvent(new CustomEvent("mapared:dibujo-restaurado", { detail: nuevo }));
    message("Borrado deshecho: el elemento volvió al mapa", "success");
    return nuevo;
};

/** Aviso con botón «Deshacer» durante SEGUNDOS_DESHACER. Sin copia, el aviso normal de siempre. */
export const avisarBorradoConDeshacer = (copia, texto = "Objeto eliminado correctamente") => {
    const Notify = window.Quasar?.Notify;
    if (!copia || !Notify) {
        message(texto, "success");
        return;
    }
    let usado = false;
    Notify.create({
        message: texto,
        color: "white",
        textColor: "dark",
        icon: "delete_outline",
        iconColor: "negative",
        position: "bottom",
        timeout: SEGUNDOS_DESHACER * 1000,
        progress: true,
        classes: "mapared-aviso-deshacer",
        actions: [
            {
                label: "Deshacer",
                color: "white",
                style: "background:#1E88E5",
                noCaps: true,
                handler: () => {
                    if (usado) return;
                    usado = true;
                    restaurarCopia(copia);
                },
            },
        ],
    });
};
