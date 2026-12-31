// ApexCharts 7 (bundle) y ApexCharts 3.26 (global, tabla packages) comparten window.SVG.
// El 3.26 pisa el SVG de la v7 → "t.put is not a function".
// La v7 solo llama window.SVG() sin argumentos; el 3.26 solo lee propiedades (Doc, Filter, xlink).
//
// Desde #3431 la v7 se carga bajo demanda (helpers/graficas.js), así que el 3.26 puede llegar antes o después.
// graficasCarga.js llama a protegerSvg justo después de cargar la v7, con el window.SVG que había antes
// (el del 3.26 si ya estaba): queda envuelto igual que si el 3.26 hubiera cargado después.
export function protegerSvg(previo) {
    const svgV7 = window.SVG;
    if (typeof svgV7 !== "function") return;

    let actual = svgV7;
    Object.defineProperty(window, "SVG", {
        configurable: true,
        get() {
            return actual;
        },
        set(viejo) {
            if (viejo === svgV7 || typeof viejo !== "function") {
                actual = viejo;
                return;
            }
            actual = new Proxy(viejo, {
                apply(target, thisArg, args) {
                    return args.length === 0
                        ? Reflect.apply(svgV7, thisArg, args)
                        : Reflect.apply(target, thisArg, args);
                },
            });
        },
    });

    if (typeof previo === "function" && previo !== svgV7) window.SVG = previo;
}
