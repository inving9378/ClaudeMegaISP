// #2691 (fase 2 de #2686): capa «Cobertura vendible» del panel Capas. Lee el MISMO endpoint que la capa
// «Cobertura Wi-Fi» (MapaRedCoberturaService::capaGeoJson → un polígono por NAP con >=1 puerto
// nap_salida libre, el criterio de la consulta vendible); no duplica la query. Aquí solo se toma el
// centro de cada NAP y se dibuja un círculo con un radio visual propio, «Radio vendible (m)».
// El radio es solo de dibujo: no cambia config('mapared.cobertura.radio_metros') ni se guarda por usuario.
import { centroDeCobertura } from "./capaCoberturaWifi.js";

export const CAPA_COBERTURA_VENDIBLE = Object.freeze({
    key: "coberturaVendible",
    label: "Cobertura vendible",
    icon: "mdi-map-marker-radius",
    dialogs: [],
});

export const COBERTURA_VENDIBLE_ENCENDIDA_POR_DEFECTO = false;

export const RADIO_VENDIBLE_INICIAL_M = 300;
export const RADIO_VENDIBLE_MIN_M = 50;
export const RADIO_VENDIBLE_MAX_M = 1000;
export const COLOR_COBERTURA_VENDIBLE = "#1E88E5";

// Estilo: contorno fino y relleno muy suave. El relleno se pinta opaco dentro de un pane con opacidad
// propia (PANE_RELLENO_OPACIDAD) para que los traslapes no se oscurezcan: la silueta queda pareja.
export const PANE_RELLENO_VENDIBLE = "coberturaVendibleRelleno";
export const PANE_CONTORNO_VENDIBLE = "coberturaVendibleContorno";
export const PANE_RELLENO_OPACIDAD = 0.1;
export const CONTORNO_VENDIBLE = Object.freeze({ weight: 1, opacity: 0.6 });

// Valor del campo → metros válidos; lo que no sea número cae al inicial.
export function normalizarRadioVendible(valor) {
    const n = Math.round(Number(valor));
    if (!Number.isFinite(n) || n <= 0) return RADIO_VENDIBLE_INICIAL_M;
    return Math.min(RADIO_VENDIBLE_MAX_M, Math.max(RADIO_VENDIBLE_MIN_M, n));
}

// Features del endpoint de cobertura → centros {lat, lng} dibujables (descarta los que no tienen
// geometría usable).
export function centrosVendibles(features) {
    return (features ?? []).map((f) => centroDeCobertura(f)).filter(Boolean);
}
