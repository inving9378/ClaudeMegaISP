/**
 * Componente que se descarga cuando la página lo usa (el archivo js de su módulo), no con app.js.
 *
 * - Mientras baja muestra el mismo «Cargando…» que la página al arrancar (clase `megaisp-cargando`
 *   de core-layout::head, que aparece a los 0.4 s para no parpadear si la descarga es rápida).
 * - Si la descarga falla (red o una versión nueva publicada a media sesión), reintenta dos veces y
 *   luego ofrece recargar la página.
 */
import { defineAsyncComponent, h } from "vue";

const Cargando = { name: "MegaispCargando", render: () => h("div", { class: "megaisp-cargando" }) };

// Para un campo de formulario: un hueco de la altura de un input en lugar del «Cargando…» de pantalla
// completa (#3434), para que el formulario no brinque mientras baja la librería del campo.
const CargandoCampo = { name: "MegaispCargandoCampo", render: () => h("div", { class: "megaisp-cargando-campo", style: "min-height: 2.375rem" }) };

const NoCargo = {
    name: "MegaispNoCargo",
    render: () =>
        h("div", { class: "megaisp-no-cargo", role: "alert" }, [
            h("p", "No se pudo cargar esta parte de la página."),
            h("button", { type: "button", class: "btn btn-primary btn-sm", onClick: () => window.location.reload() }, "Recargar la página"),
        ]),
};

export function diferido(cargar, { enLinea = false } = {}) {
    return defineAsyncComponent({
        loader: cargar,
        loadingComponent: enLinea ? CargandoCampo : Cargando,
        errorComponent: NoCargo,
        delay: 0,
        onError(error, reintentar, fallar, intentos) {
            if (intentos <= 2) setTimeout(reintentar, 800 * intentos);
            else fallar();
        },
    });
}
