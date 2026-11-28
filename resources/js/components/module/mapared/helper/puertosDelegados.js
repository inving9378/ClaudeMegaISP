// #2165 — un solo juego de escuchas por placa en lugar de varias por puerto. El puerto se marca con
// data-puerto="<element_id>" y su puntito de ruta, además, con data-punto.

/**
 * Objeto para `v-on` en el contenedor de los puertos. `alPuerto(elementId)` atiende el clic en un puerto;
 * `eventosPunto(elementId)` devuelve los manejadores del puntito (helper/rutasFijas.js: eventosDelPunto).
 * Lo que no sea puerto ni puntito pasa de largo (sigue subiendo igual que antes).
 */
export const eventosDelegados = ({ alPuerto, eventosPunto }) => {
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
            alPuerto(puerto.getAttribute("data-puerto"));
        },
        pointerdown: delPunto("pointerdown"),
        mousedown: delPunto("mousedown"),
        dblclick: delPunto("dblclick"),
        keydown: delPunto("keydown"),
        keyup: delPunto("keyup"),
    };
};
