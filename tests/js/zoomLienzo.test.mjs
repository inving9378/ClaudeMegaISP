// #2456 — zoom de las cajas: misma matemática del site (panLienzo), una sola pieza (useZoomLienzo) y mediciones en px del lienzo.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { ZOOM_MAX, ZOOM_MIN, escalaDe, estiloLienzo, limitarZoom, seVeCompleto, useZoomLienzo } from "../../resources/js/components/module/mapared/helper/useZoomLienzo.js";

const leer = (r) => readFileSync(fileURLToPath(new URL(`../../${r}`, import.meta.url)), "utf8");
const base = "resources/js/components/module/mapared/";

/** Marco 1000×600 en (0,100) y lienzo 1400×900 cuyo rect sigue al pan y al zoom (transform-origin 0 0). */
const armar = (esFondo = () => false) => {
    let zl;
    const vista = { value: { getBoundingClientRect: () => ({ left: 0, top: 100, width: 1000, height: 600 }) } };
    const lienzo = {
        value: {
            scrollWidth: 1400,
            scrollHeight: 900,
            getBoundingClientRect: () => ({ left: zl.pan.value.x, top: 100 + zl.pan.value.y, width: 1400 * zl.zoom.value, height: 900 * zl.zoom.value }),
        },
    };
    zl = useZoomLienzo({ vista, lienzo, esFondo });
    return { zl, lienzo };
};
const aLienzo = (zl, lienzo, cx, cy) => {
    const r = lienzo.value.getBoundingClientRect();
    return { x: (cx - r.left) / zl.zoom.value, y: (cy - r.top) / zl.zoom.value };
};

test("límites de zoom legibles y estilo con origen en la esquina", () => {
    assert.equal(limitarZoom(0.1), ZOOM_MIN);
    assert.equal(limitarZoom(9), ZOOM_MAX);
    assert.equal(ZOOM_MIN, 0.5, "bajo 50 % los textos de las tarjetas no se leen");
    assert.deepEqual(estiloLienzo({ x: 5, y: -3 }, 1.5), { transformOrigin: "0 0", transform: "translate(5px, -3px) scale(1.5)" });
    // #2640 — pan con decimales se pinta en pixel entero (texto nítido).
    assert.deepEqual(estiloLienzo({ x: 5.4, y: -3.6 }, 0.8), { transformOrigin: "0 0", transform: "translate(5px, -4px) scale(0.8)" });
    assert.match(leer(`${base}components/configuration/CharolaBanderas.vue`), /\.mr-zoom-vista--moviendo \.mr-ban__columnas \{ will-change: transform; \}/);
    assert.doesNotMatch(leer(`${base}components/configuration/CharolaBanderas.vue`), /\.mr-zoom-vista--activa \.mr-ban__columnas \{ will-change/);
    assert.equal(escalaDe({ offsetWidth: 200, getBoundingClientRect: () => ({ width: 100 }) }), 0.5);
    assert.equal(escalaDe(null), 1);
});

test("la rueda y los botones acercan dejando fijo el punto bajo el cursor", () => {
    const { zl, lienzo } = armar();
    const antes = aLienzo(zl, lienzo, 300, 400);
    zl.zoomEn(2, 300, 400);
    assert.equal(zl.zoom.value, 2);
    const despues = aLienzo(zl, lienzo, 300, 400);
    assert.ok(Math.abs(antes.x - despues.x) < 1e-9 && Math.abs(antes.y - despues.y) < 1e-9, "el mismo punto del dibujo sigue bajo el cursor");
    zl.cambiar(-0.1);
    assert.equal(zl.zoom.value, 1.8);
});

test("«Ajustar a pantalla» ve toda la caja, centrada a lo ancho y pegada arriba, sin pasar de 100 %", () => {
    const { zl, lienzo } = armar();
    zl.zoomEn(2.5, 10, 10);
    assert.equal(zl.ajustar(), true);
    const z = Math.min(1000 / 1424, 600 / 924);
    assert.ok(Math.abs(zl.zoom.value - Math.round(z * 1000) / 1000) < 1e-9);
    const r = lienzo.value.getBoundingClientRect();
    assert.ok(Math.abs(r.left + r.width / 2 - 500) < 0.5, "centrada a lo ancho");
    assert.equal(r.top, 108, "pegada arriba del marco");
    zl.reiniciar();
    lienzo.value.scrollWidth = 400;
    lienzo.value.scrollHeight = 300;
    zl.ajustar();
    assert.equal(zl.zoom.value, 1, "una caja chica no se agranda");
});

test("pinza con dos dedos acerca; un dedo fuera del fondo no mueve nada", () => {
    const { zl } = armar();
    const ev = (id, x, y) => ({ pointerType: "touch", pointerId: id, clientX: x, clientY: y, button: 0, target: {}, preventDefault() {} });
    zl.alPulsar(ev(1, 400, 300));
    assert.deepEqual(zl.pan.value, { x: 0, y: 0 });
    zl.alPulsar(ev(2, 600, 300));
    zl.alMoverDedo(ev(2, 800, 300));
    assert.equal(zl.zoom.value, 2, "la distancia entre dedos se duplicó");
    zl.alSoltarDedo(ev(2, 800, 300));
    zl.alMoverDedo(ev(1, 420, 300));
    assert.equal(zl.zoom.value, 2, "con un dedo ya no hay pinza");
});

test("las cajas lo usan detrás de la clave y miden en px del lienzo", () => {
    const charola = leer(`${base}components/configuration/CharolaBanderas.vue`);
    assert.match(charola, /props\.completa\?\.caja_zoom/);
    assert.match(charola, /<barra-zoom v-if="zoomActivo && \(routes\.length \|\| splitters\.length\)" class="mr-barra-zoom--en-fila"/);
    assert.match(charola, /useZoomLienzo\(\{ vista: vistaZoom, lienzo/);
    assert.match(charola, /zoomActivo \? zl\.estilo\.value : null/);
    const lineas = leer(`${base}components/configuration/LineasBanderas.vue`);
    assert.match(lineas, /const k = raiz\.offsetWidth \? base\.width \/ raiz\.offsetWidth/);
    assert.equal((lineas.match(/- base\.(left|top)\) \/ k/g) ?? []).length, 11, "toda medida de pantalla se divide entre el zoom (incluye las banderas abiertas de #4267)");
    assert.match(leer(`${base}components/configuration/SplitterBandera.vue`), /const k = escalaDe\(tarjeta\.offsetParent\)/);
    assert.match(leer(`${base}helper/useZoomLienzo.js`), /from "\.\/panLienzo\.js"/, "misma matemática que el site");
});

test("el cable resaltado solo se recorre si no se ve completo", () => {
    const v = { left: 0, top: 0, right: 800, bottom: 600 };
    assert.equal(seVeCompleto({ left: 100, top: 100, right: 300, bottom: 200 }, v), true);
    assert.equal(seVeCompleto({ left: 700, top: 100, right: 900, bottom: 200 }, v), false);
    assert.equal(seVeCompleto({ left: 100, top: -20, right: 300, bottom: 80 }, v), false);
});

test("la caja de servicio también se cierra cuando el mapa apaga «show» (#2455)", () => {
    const vue = readFileSync(fileURLToPath(new URL("../../resources/js/components/module/mapared/components/configuration/ServiceBoxConfiguration.vue", import.meta.url)), "utf8");
    assert.match(vue, /\(\) => props\.show,[\s\S]{0,400}?dialog\.value = !!n;/);
});
