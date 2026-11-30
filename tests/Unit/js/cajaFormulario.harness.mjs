// #2305 — corre helper/cajaFormulario.js real en Node con datos ficticios. Uso: node cajaFormulario.harness.mjs <raíz>
import path from "node:path";
import { pathToFileURL } from "node:url";
const raiz = path.resolve(process.argv[2] ?? ".");
const h = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/cajaFormulario.js")).href);
const caja = {
    id: 1, name: "CAJA-DEMO", color: "#9467bd", icon_color: "#FFFFFF", coords: { lat: "19.5", lng: -99.1 },
    data: { name: "CAJA-DEMO", description: null, tipo_caja: "segundo_nivel", nivel: 2 },
    properties: { name: "CAJA-DEMO", id: 1 },
};
const ficha = h.fichaDeCaja(caja);
const nueva = { ...ficha, name: "CAJA-NUEVA", description: "texto", color: null };
const cambios = h.cambiosDeCaja(caja, nueva);
console.log(JSON.stringify({
    sin_cambios: h.fotoDeCaja(ficha) === h.fotoDeCaja({ ...ficha, description: "", icon_color: "#ffffff" }),
    con_cambios: h.fotoDeCaja(ficha) !== h.fotoDeCaja(nueva),
    cambios,
    original_intacto: caja.data.name,
    locales: h.cambiosLocales(caja, cambios),
    punto: h.puntoDeCaja(caja),
    sin_punto: h.puntoDeCaja({}),
    resumen: h.resumenConectado({ puertos: { total: 8, ocupados: 3 }, empalmes: { total: 2 }, clientes: { total: 3, activos: 2 } }).map((x) => x.valor),
    sin_resumen: h.resumenConectado({}),
}));
