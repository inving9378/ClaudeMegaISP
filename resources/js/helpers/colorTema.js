// #2066: para lo que no entiende var() (canvas, Leaflet, ApexCharts). La fuente sigue siendo
// public/assets/css/tema-color.css; el respaldo solo aplica sin documento o sin la hoja cargada.
export function colorTema(variable = "--mn-principal", respaldo = "#1E88E5") {
    if (typeof document === "undefined" || !document.body) return respaldo;
    return getComputedStyle(document.body).getPropertyValue(variable).trim() || respaldo;
}
