// #2161 — corre la regla real de vistas del site (helper/caraPuerto.js). Uso: node vistaConexiones.harness.mjs <raíz del repo>
import { readFileSync } from "node:fs";
import path from "node:path";

const fuente = readFileSync(path.join(process.argv[2], "resources/js/components/module/mapared/helper/caraPuerto.js"), "utf8");
const C = await import(`data:text/javascript,${encodeURIComponent(fuente)}`);

const odf = { tipo: "organizer", puerto: {} };
const olt = { tipo: "olt", puerto: {} };
const router = { tipo: "router", puerto: {} };
const declaradoAtras = { tipo: "router", puerto: { vista: "atras" } };
const casos = { equipoEquipo: [olt, router], conOrganizador: [{ tipo: "polyline", puerto: {} }, odf], declaradoAtras: [router, declaradoAtras] };

console.log(
    JSON.stringify({
        vistas: Object.fromEntries(Object.entries(casos).map(([k, e]) => [k, ["frente", "atras", null].map((c) => C.conexionEnCara(c, e))])),
        bloqueo: ["organizer", "odf", "router"].map((t) => [C.entradaBloqueada("frente", t), C.entradaBloqueada("atras", t)]),
        aviso: C.AVISO_SOLO_ATRAS,
    })
);
