// #2165 — un solo juego de escuchas por placa en lugar de varias por puerto. El puerto se marca con
// data-puerto="<element_id>". #3042: ya no hay puntito; el doble clic (helper/dobleClicPuerto.js) en cualquier
// parte del puerto lo enciende/apaga. Lo marcado con data-punto (si queda alguno) conserva su comportamiento.
import { crearDetectorDobleClic } from "./dobleClicPuerto";

/**
 * Objeto para `v-on` en el contenedor de los puertos. `alPuerto(elementId)` atiende el clic en un puerto;
 * `eventosPunto(elementId)` devuelve los manejadores del puntito (helper/rutasFijas.js: eventosDelPunto).
 * Lo que no sea puerto ni puntito pasa de largo (sigue subiendo igual que antes).
 */
export const eventosDelegados = ({ alPuerto, eventosPunto, alDobleClic }) => {
    const detector = crearDetectorDobleClic();
    const puertoDe = (ev) => ev.target?.closest?.("[data-puerto]") ?? null;
    const enPunto = (ev) => !!ev.target?.closest?.("[data-punto]");
    const delPunto = (tipo) => (ev) => {
        if (!enPunto(ev)) return;
        const puerto = puertoDe(ev);
        if (puerto) eventosPunto(puerto.getAttribute("data-puerto"))[tipo](ev);
    };
    const clicDelPunto = delPunto("click");
    return {
        click: (ev) => {
            if (enPunto(ev)) return clicDelPunto(ev);
            const puerto = puertoDe(ev);
            if (!puerto) return;
            ev.stopPropagation();
            const id = puerto.getAttribute("data-puerto");
            // #3042: el segundo clic rápido enciende/apaga y NO vuelve a seleccionar ni a armar el latiguillo.
            if (alDobleClic && !ev.target.closest("[data-no-arrastre]") && detector(ev, id)) return alDobleClic(id, ev);
            alPuerto(id, ev);
        },
        pointerdown: delPunto("pointerdown"),
        mousedown: delPunto("mousedown"),
        dblclick: (ev) => { if (alDobleClic && puertoDe(ev)) ev.preventDefault(); else delPunto("dblclick")(ev); },
        keydown: delPunto("keydown"),
        keyup: delPunto("keyup"),
    };
};
