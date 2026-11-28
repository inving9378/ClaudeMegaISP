// #2220 — corre el helper real (helper/tipoConector.js) con Node e imprime un JSON. Argumentos: raíz del repo y casos.
import { readFileSync } from "node:fs";
import { join } from "node:path";

const codigo = readFileSync(join(process.argv[2], "resources/js/components/module/mapared/helper/tipoConector.js"), "utf8");
const m = await import(`data:text/javascript;base64,${Buffer.from(codigo).toString("base64")}`);
const casos = JSON.parse(process.argv[3]);
const odf = (...v) => ({ type: "odf", ports: v.map((conector_tipo) => ({ conector_tipo, type: "in" })) });

console.log(JSON.stringify({
    pulidos: casos.map(([conector, equipo, tipo, transfer, nombre]) => m.pulidoDePuerto(equipo, { conector_tipo: conector, type: tipo, transfer, name: nombre })),
    equipos: [m.pulidoDeEquipo(odf(null, "sc_apc")), m.pulidoDeEquipo(odf("lc_upc")), m.pulidoDeEquipo(odf(null, "sc_upc")), m.pulidoDeEquipo({ type: "switch", ports: [] })],
}));
