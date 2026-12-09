// #2455 — «Ir al otro extremo»: ruta de cajas, flujo de salto (una sola caja abierta) y cableado en las pantallas.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { agregarCaja, crearRutaCajas, destinosDeEntrada, leyendaDestinos, textoDestino, textoRuta } from "../../resources/js/components/module/mapared/helper/rutaCajas.js";

const leer = (r) => readFileSync(fileURLToPath(new URL(`../../${r}`, import.meta.url)), "utf8");
const base = "resources/js/components/module/mapared/";
const A = { id: 1, name: "Caja 1", classification: "network", dialog: "junction_box" };
const B = { id: 2, nombre: "Caja 2", tipo: "network", dialog: "service_box", es_caja: true, abrible: true, sentido: "despues", metros: 120 };
const C = { id: 3, nombre: "Caja 3", tipo: "network", dialog: "junction_box", es_caja: true, abrible: true };

test("la ruta agrega al final y al volver se corta, sin duplicar", () => {
    let r = agregarCaja([], { id: 1, nombre: "Caja 1" });
    r = agregarCaja(r, { id: 2, nombre: "Caja 2" });
    r = agregarCaja(r, { id: 3, nombre: "Caja 3" });
    assert.equal(textoRuta(r), "Caja 3 ‹ Caja 2 ‹ Caja 1");
    assert.deepEqual(agregarCaja(r, { id: 2, nombre: "Caja 2" }).map((c) => c.id), [1, 2]);
});

test("la leyenda dice el destino, «sin dato» o que aún carga", () => {
    assert.equal(leyendaDestinos(null), "…");
    assert.equal(leyendaDestinos([]), "sin dato");
    assert.equal(leyendaDestinos([B, C]), "Caja 2 · Caja 3");
    assert.equal(textoDestino(B), "hacia adelante · 120 m");
    assert.equal(textoDestino({ nombre: "Site", es_caja: false, abrible: true }), "no es caja");
    assert.deepEqual(destinosDeEntrada({ 7: { destinos: [B] } }, 7), [B]);
    assert.deepEqual(destinosDeEntrada({}, 7), [], "entrada sin otro extremo");
    assert.equal(destinosDeEntrada(null, 7), null);
});

test("saltar cierra la caja actual y abre la otra al terminar de cerrarse; volver corta la ruta", async () => {
    const abiertas = [];
    let cerradas = 0;
    const rc = crearRutaCajas({ cerrar: () => cerradas++, abrir: (c) => abiertas.push(c.id) });
    assert.equal(await rc.saltar(B, { desde: A, cableId: 50 }), true);
    assert.equal(cerradas, 1);
    assert.deepEqual(abiertas, [], "no abre hasta que la actual termina de cerrarse");
    assert.equal(await rc.saltar(C, { desde: A }), false, "no encima un salto sobre otro");
    assert.deepEqual(rc.estado.resaltar, { layerId: 2, cableId: 50 });
    rc.alCerrar();
    assert.deepEqual(abiertas, [2]);
    await rc.saltar(C, { desde: B, cableId: 51 });
    rc.alCerrar();
    assert.equal(textoRuta(rc.estado.ruta), "Caja 3 ‹ Caja 2 ‹ Caja 1");
    await rc.volverA(rc.estado.ruta[0]);
    rc.alCerrar();
    assert.deepEqual(abiertas, [2, 3, 1]);
    assert.equal(textoRuta(rc.estado.ruta), "Caja 1");
    assert.equal(rc.estado.resaltar, null, "volver no resalta");
    assert.equal(rc.alCerrar(), false, "cerrar sin salto limpia la ruta");
    assert.deepEqual(rc.estado.ruta, []);
});

test("con cambios sin guardar y «Cancelar» no cambia de caja; un destino que no se abre tampoco", async () => {
    let cerradas = 0;
    const rc = crearRutaCajas({ cerrar: () => cerradas++, abrir: () => {}, confirmar: async () => "cancelar" });
    assert.equal(await rc.saltar(B, { desde: A }), false);
    assert.equal(await crearRutaCajas({ cerrar: () => cerradas++, abrir: () => {} }).saltar({ ...B, abrible: false }, { desde: A }), false);
    assert.equal(cerradas, 0);
});

test("las pantallas lo usan detrás de la clave y el mapa abre la siguiente al cerrar", () => {
    const charola = leer(`${base}components/configuration/CharolaBanderas.vue`);
    assert.match(charola, /<ir-otro-extremo v-if="irOtroExtremo"/);
    assert.match(charola, /props\.completa\?\.caja_ir_otro_extremo/);
    assert.match(charola, /\/otros-extremos`/);
    const mapa = leer(`${base}LeafletMapRed.vue`);
    assert.equal((mapa.match(/rutaCajas\.alCerrar\(\);/g) ?? []).length, 3, "caja de servicio, de empalme y site");
    assert.match(mapa, /provide\("rutaCajas", rutaCajas\)/);
    for (const f of ["ServiceBoxConfiguration.vue", "JunctionBoxConfiguration.vue", "SiteConfiguration.vue"]) {
        assert.match(leer(`${base}components/configuration/${f}`), /<ruta-cajas :actual-id=/, f);
    }
    assert.match(leer(`${base}components/configuration/CajaInformacionForm.vue`), /registrarCambios\(`caja-informacion-/);
});
