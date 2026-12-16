// #2737: carga el script de Google Maps UNA sola vez por página.
// Antes LeafletMapRed y LeafletMap agregaban su <script> en cada montaje; si el
// componente se montaba dos veces (o se pasaba de un mapa al otro por spa-nav),
// Google avisaba «You have included the Google Maps JavaScript API multiple
// times» y las dos copias de la API se pisaban.
const SELECTOR = 'script[src*="maps.googleapis.com/maps/api/js"]';

let pendiente = null;

export const cargarGoogleMaps = (apiKey) => {
    if (window.google?.maps) return Promise.resolve(window.google.maps);
    if (pendiente) return pendiente;

    pendiente = new Promise((resolve, reject) => {
        const listo = () => resolve(window.google?.maps);
        const existente = document.querySelector(SELECTOR);
        if (existente) {
            existente.addEventListener("load", listo, { once: true });
            existente.addEventListener("error", reject, { once: true });
            return;
        }
        const script = document.createElement("script");
        script.src = `https://maps.googleapis.com/maps/api/js?key=${apiKey}`;
        script.async = true;
        script.defer = true;
        script.addEventListener("load", listo, { once: true });
        script.addEventListener("error", (e) => {
            pendiente = null;
            script.remove();
            reject(e);
        }, { once: true });
        document.head.appendChild(script);
    });
    // Nadie está obligado a esperar la promesa: que un fallo de red no salga como «Uncaught (in promise)».
    pendiente.catch(() => {});
    return pendiente;
};
