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

const NoCargo = {
    name: "MegaispNoCargo",
    render: () =>
        h("div", { class: "megaisp-no-cargo", role: "alert" }, [
            h("p", "No se pudo cargar esta parte de la página."),
            h("button", { type: "button", class: "btn btn-primary btn-sm", onClick: () => window.location.reload() }, "Recargar la página"),
        ]),
};

export function diferido(cargar) {
    return defineAsyncComponent({
        loader: cargar,
        loadingComponent: Cargando,
        errorComponent: NoCargo,
        delay: 0,
        onError(error, reintentar, fallar, intentos) {
            if (intentos <= 2) setTimeout(reintentar, 800 * intentos);
            else fallar();
        },
    });
}
