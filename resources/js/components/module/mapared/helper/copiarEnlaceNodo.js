import Swal from "sweetalert2";
import { message } from "../../../../helpers/toastMsg";
import { isFullScreen } from "../../../../composables/useFullScreen";
import { enlaceNodo } from "./enlaceNodo";

// #2147: única función de «Copiar enlace» (menú de clic derecho y ficha). En HTTP plano
// navigator.clipboard lo cubre bootstrap.js (#16); si aun así falla, se muestra para copiarlo a mano.
export const copiarEnlaceNodo = async (nodo) => {
    const url = enlaceNodo(location.origin, nodo);
    if (!url) return;
    try {
        await navigator.clipboard.writeText(url);
        message("Enlace copiado");
    } catch (e) {
        Swal.fire({
            title: "Copia el enlace",
            text: "El navegador no permitió copiarlo. Selecciónalo y cópialo a mano.",
            input: "text",
            inputValue: url,
            inputAttributes: { readonly: "readonly", "aria-label": "Enlace del elemento" },
            confirmButtonText: "Cerrar",
            confirmButtonColor: "#1e88e5", // azul del sistema (el de fábrica es morado)
            target: isFullScreen.value ? "#map" : "body",
            didOpen: () => Swal.getInput()?.select(),
        });
    }
};
