// #3228/#3229 — desplegables de «Apariencia en el mapa», catálogo de modelos y su icono en el pin.
// Uso: node --test tests/js/modeloCaja.test.mjs
import test from "node:test";
import assert from "node:assert/strict";
import {
    alCambiarDesplegable, iconoDeModelo, modeloPorId, modelosElegibles, moverEnOrden, nombreDeColor, ponerModelos,
} from "../../resources/js/components/module/mapared/helper/modeloCaja.js";
import { htmlIconoCaja } from "../../resources/js/components/module/mapared/helper/iconoCaja.js";

const catalogo = [
    { id: 1, nombre: "A", icono: "mdi-lan", activo: true },
    { id: 2, nombre: "B", icono: "mdi-wall", activo: false },
];

test("solo un desplegable abierto a la vez", () => {
    let abierto = alCambiarDesplegable(null, "fondo", true);
    assert.equal(abierto, "fondo");
    abierto = alCambiarDesplegable(abierto, "icono", true);
    assert.equal(abierto, "icono");
    // El cierre tardío del anterior no cierra el nuevo.
    abierto = alCambiarDesplegable(abierto, "fondo", false);
    assert.equal(abierto, "icono");
    assert.equal(alCambiarDesplegable(abierto, "icono", false), null);
});

test("el catálogo llega de la API y se busca por id", () => {
    assert.equal(iconoDeModelo(1), null); // sin cargar
    ponerModelos(catalogo);
    assert.equal(modeloPorId("2").nombre, "B");
    assert.equal(iconoDeModelo(2), "mdi-wall"); // desactivado: la caja lo sigue mostrando
    assert.equal(iconoDeModelo(null), null);
    assert.equal(iconoDeModelo(99), null);
});

test("el selector ofrece los activos y el que la caja ya usa", () => {
    assert.deepEqual(modelosElegibles(catalogo, null).map((m) => m.id), [1]);
    assert.deepEqual(modelosElegibles(catalogo, 2).map((m) => m.id), [1, 2]);
});

test("subir y bajar en el orden", () => {
    assert.deepEqual(moverEnOrden([1, 2, 3], 1, -1), [2, 1, 3]);
    assert.deepEqual(moverEnOrden([1, 2, 3], 1, 1), [1, 3, 2]);
    assert.equal(moverEnOrden([1, 2, 3], 0, -1), null);
    assert.equal(moverEnOrden([1, 2, 3], 2, 1), null);
});

test("el pin conserva la forma y cambia solo el icono interior", () => {
    for (const dialog of ["service_box", "junction_box"]) {
        const sin = htmlIconoCaja({ dialog });
        const con = htmlIconoCaja({ dialog }, { iconoModelo: "mdi-wall" });
        assert.ok(!sin.includes("<i "), "sin modelo queda como hoy");
        assert.match(con, /class="mdi mdi-wall"/);
        assert.ok(con.includes('<circle cx="15" cy="14.5"'));
        assert.ok(!con.includes("M15 9.5l5 2.6"));
        assert.equal(htmlIconoCaja({ dialog }, { iconoModelo: 'x"><img' }), sin);
    }
});

test("nombre del color actual", () => {
    const muestras = [{ hex: "#5bc0de", nombre: "Azul" }];
    assert.equal(nombreDeColor(muestras, "#5BC0DE"), "Azul");
    assert.equal(nombreDeColor(muestras, "#123456"), "Personalizado");
    assert.equal(nombreDeColor(muestras, null), "Sin elegir");
});
