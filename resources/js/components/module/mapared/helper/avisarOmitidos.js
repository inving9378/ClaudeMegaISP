import Swal from "sweetalert2";
import { isFullScreen } from "../../../../composables/useFullScreen";

// #2240 — lista los elementos de un archivo importado que se omitieron y por qué.
// Los nombres vienen del archivo: se escriben como texto, nunca como HTML.
export const avisarOmitidos = (omitidos) => {
    if (!omitidos?.length) return;

    const lista = document.createElement("ul");
    lista.style.cssText = "text-align:left;max-height:50vh;overflow:auto";
    omitidos.forEach(({ nombre, motivo }) => {
        const fila = document.createElement("li");
        fila.textContent = `${nombre || "(sin nombre)"}: ${motivo}`;
        lista.appendChild(fila);
    });

    Swal.fire({
        icon: "warning",
        title: `No se importaron ${omitidos.length} elemento(s)`,
        html: lista,
        confirmButtonText: "Entendido",
        target: isFullScreen.value ? "#map" : "body",
        didOpen: () => {
            Swal.getContainer().style.zIndex = 10000;
        },
    });
};
