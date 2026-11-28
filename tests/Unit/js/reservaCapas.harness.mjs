// #2048 — lo oculto sale del grupo agrupador (no solo del mapa). Uso: node reservaCapas.harness.mjs <raíz del repo>
import { readFileSync } from "node:fs";

const raiz = process.argv[2];
const { crearReserva } = await import(`data:text/javascript;base64,${readFileSync(`${raiz}/resources/js/components/module/mapared/helper/reservaCapas.js`).toString("base64")}`);

const conjunto = (...i) => {
    const s = new Set(i);
    return { s, hasLayer: (c) => s.has(c), addLayer: (c) => s.add(c), removeLayer: (c) => s.delete(c), getLayers: () => [...s] };
};
const grupo = conjunto("nap", "mufa", "site");
const mapa = conjunto("mufa");
const r = crearReserva(grupo);

r.aplicar("nap", false, mapa);
r.aplicar("mufa", false, mapa);
r.aplicar("ajena", false, mapa);
const oculto = { grupo: [...grupo.s], mapa: [...mapa.s], todas: r.todas().sort() };
r.aplicar("nap", true, mapa);
r.aplicar("site", true, mapa);
r.aplicar("ajena", true, mapa);
const visible = { grupo: [...grupo.s].sort(), mapa: [...mapa.s] };
r.quitar("mufa", mapa);
r.quitar("site", mapa);
r.aplicar("mufa", true, mapa);

const quitado = r.todas();
// #2082 — repintar vuelve a meter solo lo que está en el grupo y sin dibujar.
const metidas = [];
const meter = grupo.addLayer;
grupo.addLayer = (c) => { metidas.push(c.id); meter(c); };
const sinDibujar = { id: "sinDibujar" };
const dibujada = { id: "dibujada", _map: mapa };
grupo.s.add(sinDibujar).add(dibujada);
[sinDibujar, dibujada, { id: "fuera" }].forEach((c) => r.repintar(c));

console.log(JSON.stringify({ oculto, visible, quitado, metidas }));
