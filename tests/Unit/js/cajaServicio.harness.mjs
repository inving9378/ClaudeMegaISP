// #1697 — corre el helper REAL resources/js/components/module/mapared/helper/cajaServicio.js en Node
// con la fixture ficticia y escribe el resultado en JSON. Lo usa tests/Unit/MapaRedCajaServicioJsTest.php.
// Uso: node cajaServicio.harness.mjs <raíz del repo>
import { readFileSync } from "node:fs";
import path from "node:path";
import { pathToFileURL } from "node:url";

const raiz = path.resolve(process.argv[2] ?? ".");
const h = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/cajaServicio.js")).href);
const fixture = JSON.parse(readFileSync(path.join(raiz, "tests/Unit/js/cajaServicio.fixture.json"), "utf8"));

const roto = structuredClone(fixture);
roto.hilos[0].estado = "raro";
delete roto.lecturas;

console.log(JSON.stringify({
    nomenclatura_simple: h.nomenclatura({ distrito: 1, zona: 25, caja: 2, salidas: [3] }),
    nomenclatura_cascada: h.nomenclatura({ distrito: 1, zona: 25, caja: 2, salidas: [6, 1] }),
    nomenclatura_caja: h.nomenclatura({ distrito: 1, zona: 25, caja: 2 }),
    titulo: h.tituloVentana(h.TIPOS_CAJA[fixture.caja.tipo], fixture.caja.codigo),
    pestanas: h.construirPestanas(fixture.charolas).map((p) => p.etiqueta),
    chip: h.textoChipPotencia(fixture.caja.potencia_entrada_dbm),
    chip_sin_dato: h.textoChipPotencia(null),
    estados: fixture.hilos.map(h.textoEstadoHilo),
    problemas_fixture: h.validarContrato(fixture),
    problemas_roto: h.validarContrato(roto),
    tipo_empalme: h.tipoDeCaja({ dialog: "junction_box", data: {} }).clave,
    tipo_nivel2: h.tipoDeCaja({ dialog: "service_box", data: { nivel: 2 } }).clave,
    tipo_default: h.tipoDeCaja({ dialog: "service_box", data: {} }).clave,
    data_tipo: h.dataParaTipo("segundo_nivel"),
}));
