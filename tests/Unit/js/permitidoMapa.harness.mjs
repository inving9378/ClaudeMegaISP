// #2048 — corre el helper real de «el árbol manda». Uso: node permitidoMapa.harness.mjs <raíz del repo>
import { readFileSync } from "node:fs";

const raiz = process.argv[2];
const fuente = readFileSync(`${raiz}/resources/js/components/module/mapared/helper/permitidoMapa.js`, "utf8");
const m = await import(`data:text/javascript;base64,${Buffer.from(fuente).toString("base64")}`);

const permitidos = m.conjuntoPermitido(["layer-1"], ["layer-2"]);
const datos = { tramos: [{ layer_id: 10 }], cajas: [{ id: 20 }, { id: 21 }], origen: { site_id: 30 } };
const claves = m.clavesDeRuta(datos);

// encender (layer-20 ya estaba marcada a mano) y apagar
const encendida = m.sincronizarMarcas({ marcados: ["layer-20"], ahora: claves });
const apagada = m.sincronizarMarcas({ marcados: encendida.marcados, porRuta: encendida.porRuta, antes: encendida.tocadas, ahora: [] });
// el usuario desmarca una de la ruta y la capa vuelve a avisar: no regresa sola
const sinUna = encendida.marcados.filter((k) => k !== "layer-21");
const respeta = m.sincronizarMarcas({ marcados: sinUna, porRuta: encendida.porRuta, antes: encendida.tocadas, ahora: claves });
// al recargar, con la ruta aún sin respuesta, no se desmarca nada
const cargando = m.sincronizarMarcas({ marcados: encendida.marcados, porRuta: encendida.porRuta, antes: encendida.tocadas, ahora: [], cargando: true });
// dos rutas que comparten un elemento: apagar una lo conserva
const dos = m.sincronizarMarcas({ marcados: [], ahora: ["layer-10", "layer-11"] });
const una = m.sincronizarMarcas({ marcados: dos.marcados, porRuta: dos.porRuta, antes: dos.tocadas, ahora: ["layer-10"] });

console.log(JSON.stringify({
    union: ["layer-1", "layer-2", "layer-3"].map((k) => m.estaPermitida(permitidos, k)),
    vacio: m.estaPermitida(m.conjuntoPermitido(), "layer-1"),
    sinClave: m.estaPermitida(m.conjuntoPermitido(), undefined),
    claves,
    sinDatos: m.clavesDeRuta(undefined),
    encendida,
    apagada,
    respeta: respeta.marcados.sort(),
    cargando: cargando.marcados.sort(),
    una: una.marcados,
}));
