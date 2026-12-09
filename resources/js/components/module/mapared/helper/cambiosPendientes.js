// #2455 — registro de «cambios sin guardar» de las ventanas del mapa, para preguntar antes de cambiar de caja.
// Cada formulario se registra con { hayCambios(), guardar?(), descartar() } y se da de baja al desmontarse.
import Swal from "sweetalert2";

const registro = new Map();

export const registrarCambios = (clave, api) => {
    registro.set(clave, api);
    return () => registro.get(clave) === api && registro.delete(clave);
};

const conCambios = () => [...registro.values()].filter((a) => a.hayCambios());
export const hayCambiosPendientes = () => conCambios().length > 0;

/** "seguir" o "cancelar". Guardar solo se ofrece si todos los formularios con cambios saben guardar desde aquí. */
export const confirmarCambios = async (ancla = null) => {
    const pendientes = conCambios();
    if (!pendientes.length) return "seguir";
    const puedeGuardar = pendientes.every((a) => typeof a.guardar === "function");
    const r = await Swal.fire({
        icon: "question",
        title: "Hay cambios sin guardar",
        text: "Antes de cambiar de caja, ¿qué hago con ellos?",
        showConfirmButton: puedeGuardar,
        confirmButtonText: "Guardar",
        showDenyButton: true,
        denyButtonText: "Descartar",
        showCancelButton: true,
        cancelButtonText: "Cancelar",
        // Dentro de la ventana abierta (un menú de Quasar vive fuera de ella): si no, el aviso queda detrás.
        target: ancla?.closest?.(".q-dialog__inner") ?? [...document.querySelectorAll(".q-dialog__inner")].pop() ?? "body",
    });
    if (r.isConfirmed) {
        for (const a of pendientes) await a.guardar();
        return hayCambiosPendientes() ? "cancelar" : "seguir"; // no se pudo guardar (validación o error): se queda
    }
    if (r.isDenied) {
        pendientes.forEach((a) => a.descartar());
        return "seguir";
    }
    return "cancelar";
};
