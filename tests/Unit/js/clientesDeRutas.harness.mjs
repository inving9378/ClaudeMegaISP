// #2152 — filtro de la capa Clientes por rutas encendidas. Uso: node clientesDeRutas.harness.mjs <raíz del repo>
import { readFileSync } from "node:fs";

const raiz = process.argv[2];
const dir = `${raiz}/resources/js/components/module/mapared/helper`;
const comoModulo = (codigo) => `data:text/javascript;base64,${Buffer.from(codigo).toString("base64")}`;
const leer = (n) => readFileSync(`${dir}/${n}.js`, "utf8");
const m = await import(comoModulo(leer("permitidoMapa")));

const a = m.clientesDeRuta({ clientes_mapa: [{ id: 1, lat: 1, lng: 2 }, { id: 2, lat: 3, lng: 4 }] });
const b = m.clientesDeRuta({ clientes_mapa: [{ id: 2, lat: 3, lng: 4 }, { id: 3, lat: 5, lng: 6 }] });
const union = { ...a, ...b };
const claves = ["client-1", "client-3", "client-9"];
const ver = (filtro, elegido) => claves.filter((k) => m.clienteVisible(k, filtro, elegido));
const memoria = new Map();
const almacen = { getItem: (k) => memoria.get(k) ?? null, setItem: (k, v) => memoria.set(k, v) };
const porDefecto = m.leerSoloDeRutas(almacen, 7);
m.guardarSoloDeRutas(almacen, 7, false);

console.log(JSON.stringify({
    unaRuta: Object.keys(a),
    union: Object.keys(union).sort(),
    sinCampo: m.clientesDeRuta({}),
    filtrado: ver(m.filtroDeClientes({ activo: true, hayRutas: true, clientes: union })),
    elegido: ver(m.filtroDeClientes({ activo: true, hayRutas: true, clientes: union }), "client-9"),
    interruptorApagado: ver(m.filtroDeClientes({ activo: false, hayRutas: true, clientes: union })),
    sinRutas: ver(m.filtroDeClientes({ activo: true, hayRutas: false, clientes: {} })),
    rutaSinClientes: ver(m.filtroDeClientes({ activo: true, hayRutas: true, clientes: {} })),
    filtra: [{ cargando: true }, { datos: { tramos: [1] } }, { datos: { cajas: [1] } }, { datos: { tramos: [], cajas: [] } }, { error: true }].map(m.rutaFiltraClientes),
    porDefecto,
    recordado: [m.leerSoloDeRutas(almacen, 7), m.leerSoloDeRutas(almacen, 8)],
    sinAlmacen: m.leerSoloDeRutas(null, 7),
}));
