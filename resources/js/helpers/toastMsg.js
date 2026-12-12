import Swal from "sweetalert2";
import { isFullScreen } from "../composables/useFullScreen";

// `accion` (opcional, #2725): { texto, alHacer } agrega un botón al aviso; sin ella queda igual que siempre.
export const message = (msg, icon = "success", accion = null) => {
    const Toast = Swal.mixin({
        toast: true,
        position: "top-end",
        showConfirmButton: !!accion,
        confirmButtonText: accion?.texto,
        timer: accion ? 6000 : 3000,
        timerProgressBar: true,
        target: isFullScreen.value ? "#map" : "body",
        didOpen: (toast) => {
            toast.onmouseenter = Swal.stopTimer;
            toast.onmouseleave = Swal.resumeTimer;
        },
    });
    const aviso = Toast.fire({
        icon: icon,
        text: msg,
    });
    if (accion) aviso.then((r) => r.isConfirmed && accion.alHacer());
};

export const errorValidation = () => {
    message("Rectifique los errores", "error");
};

export const error500 = () => {
    message(
        "Ha ocurrido un error al realizar esta operación. Consulte al administrador",
        "error"
    );
};
