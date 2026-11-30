// #2312 — «Solo de rutas encendidas» sobre NAPs y Mufas. Uso: node cajasDeRutas.harness.mjs <raíz del repo>
import { readFileSync } from "node:fs";

const raiz = process.argv[2];
const fuente = readFileSync(`${raiz}/resources/js/components/module/mapared/helper/permitidoMapa.js`, "utf8");
const m = await import(`data:text/javascript;base64,${Buffer.from(fuente).toString("base64")}`);

const nap = (n) => ({ key: `layer-${n}`, dialog: "service_box" });
const mufa = (n) => ({ key: `layer-${n}`, dialog: "junction_box" });
const cliente = (n) => ({ key: `client-${n}`, dialog: "client" });
const capas = [nap(1), nap(2), mufa(3), mufa(4), cliente(1), cliente(2), { key: "layer-9", dialog: "route" }, { key: "layer-8", dialog: "site" }];
const elementos = m.clavesDeRuta({ cajas: [{ id: 1 }, { id: 3 }] });
const filtros = (activo, hayRutas) => ({
    clientes: m.filtroDeClientes({ activo, hayRutas, clientes: { "client-1": [1, 2] } }),
    cajas: m.filtroDeCajas({ activo, hayRutas, elementos }),
});
const ver = (f, elegidos) => capas.filter((c) => m.visiblePorRutas(c, f, elegidos)).map((c) => c.key);
const recordar = (lista, hayRutas) => [...lista.reduce((s, n) => m.recordarElegido(s, n, hayRutas), new Set())];
const mismo = new Set(["layer-2"]);

console.log(JSON.stringify({
    conRuta: ver(filtros(true, true)),
    elegidos: ver(filtros(true, true), new Set(["layer-2", "client-2"])),
    apagado: ver(filtros(false, true)).length,
    sinRutas: ver(filtros(true, false)).length,
    cargando: ver({ cajas: m.filtroDeCajas({ activo: true, hayRutas: true }) }),
    conRutasAcumula: recordar([nap(2), mufa(4), cliente(1), cliente(2)], true),
    sinRutasUltimo: recordar([nap(2), cliente(1), mufa(4)], false),
    ignora: recordar([{ key: "layer-9", dialog: "route" }, { dialog: "service_box" }], true),
    sinCambio: m.recordarElegido(mismo, nap(2), true) === mismo,
}));
