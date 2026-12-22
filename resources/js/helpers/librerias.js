// Librerías viejas (globales de jQuery y compañía) que se piden solo cuando un componente las usa.
//
// Antes salían de la tabla `packages` (IncludeLibraryTrait) y cerca de 97 módulos las bajaban en cada
// visita, las usaran o no: unos 3.5 MB de JavaScript. Ahora el layout ya no las imprime
// (config/librerias.php) y quien las necesita las pide aquí:
//
//     await cargarLibreria("select2");
//
// Cada una se baja una sola vez por pestaña; si ya estaba (otra página la trajo), no se vuelve a pedir.
// Su hoja de estilos (`css`) viene con ella; antes también salía en cada página. Choices.js llega de npm
// y aquí solo pide su CSS, con cargarEstilos("choices").
// Las rutas tienen que coincidir con config/librerias.php → bajo_demanda y estilos_bajo_demanda; lo
// revisa tests/Feature/LibreriasBajoDemandaTest.php.

const LIBRERIAS = {
    ckeditor: {
        js: ["/assets/libs/@ckeditor/ckeditor5-build-classic/build/ckeditor.js"],
        lista: () => window.ClassicEditor,
    },
    multiselect: {
        js: ["/plugins/bootstrap-multiselect/js/bootstrap-multiselect.min.js"],
        css: ["/plugins/bootstrap-multiselect/css/bootstrap-multiselect.min.css"],
        lista: () => window.jQuery?.fn?.multiselect,
    },
    select2: {
        js: ["/plugins/select2/js/select2.min.js"],
        css: ["/plugins/select2/css/select2.min.css"],
        lista: () => window.jQuery?.fn?.select2,
    },
    apexcharts: {
        js: ["/assets/libs/apexcharts/apexcharts.min.js"],
        lista: () => window.ApexCharts,
    },
    daterangepicker: {
        js: ["/plugins/date-range-picker/date_range_picker.min.js"],
        css: ["/plugins/date-range-picker/date_range_picker.css"],
        lista: () => window.jQuery?.fn?.daterangepicker,
    },
    choices: {
        css: ["/assets/libs/choices.js/public/assets/styles/choices.min.css"],
    },
};

const enCurso = {};
const hojas = {};

// Los plugins de jQuery se cuelgan del jQuery del layout, que es un <script> normal: hasta que el
// documento termina de leerse puede no estar todavía.
function documentoListo() {
    if (document.readyState !== "loading") return Promise.resolve();
    return new Promise((listo) => document.addEventListener("DOMContentLoaded", listo, { once: true }));
}

function cargarScript(src) {
    return new Promise((listo, falla) => {
        const script = document.createElement("script");
        script.src = src;
        script.async = false;
        script.onload = () => listo();
        script.onerror = () => {
            script.remove();
            falla(new Error(`No se pudo cargar ${src}`));
        };
        document.head.appendChild(script);
    });
}

// Va antes del primer <style> del <head>, justo después de las hojas del layout: donde salía cuando venía de
// la tabla `packages`. Así lo que el layout y los componentes le ajustan sigue ganando.
function cargarHoja(href) {
    const url = new URL(href, window.location.origin).href;
    if (hojas[url]) return hojas[url];

    const enPagina = [...document.querySelectorAll('link[rel="stylesheet"]')];
    if (enPagina.some((link) => link.href === url)) return (hojas[url] = Promise.resolve());

    hojas[url] = new Promise((listo) => {
        const link = document.createElement("link");
        link.rel = "stylesheet";
        link.href = href;
        link.onload = () => listo();
        // Sin su hoja la librería funciona, solo se ve sin estilo: no se detiene por ella, y el siguiente
        // intento la vuelve a pedir.
        link.onerror = () => {
            link.remove();
            delete hojas[url];
            listo();
        };
        const primerEstilo = document.head.querySelector("style");
        if (primerEstilo) primerEstilo.before(link);
        else document.head.appendChild(link);
    });
    return hojas[url];
}

export function cargarEstilos(nombre) {
    const libreria = LIBRERIAS[nombre];
    if (!libreria) return Promise.reject(new Error(`Librería desconocida: ${nombre}`));
    return documentoListo().then(() => Promise.all((libreria.css || []).map(cargarHoja))).then(() => {});
}

export function cargarLibreria(nombre) {
    const libreria = LIBRERIAS[nombre];
    if (!libreria) return Promise.reject(new Error(`Librería desconocida: ${nombre}`));
    const estilos = cargarEstilos(nombre);
    if (!libreria.lista || libreria.lista()) return estilos;

    if (enCurso[nombre]) return enCurso[nombre];

    enCurso[nombre] = Promise.all([estilos, documentoListo()])
        .then(() => {
            if (libreria.lista()) return;
            return libreria.js.reduce((previa, src) => previa.then(() => cargarScript(src)), Promise.resolve());
        })
        .catch((error) => {
            // Si falló (red), el siguiente intento vuelve a pedirla en vez de quedarse con el error.
            delete enCurso[nombre];
            throw error;
        });

    return enCurso[nombre];
}
