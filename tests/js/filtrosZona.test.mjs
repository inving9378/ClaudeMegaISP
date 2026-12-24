import test from "node:test";
import assert from "node:assert/strict";
import { filtrarElementos, contarPorCapa, hayFiltros, tamanosDeFibra, FILTROS_VACIOS, SIN_ESTADO } from "../../resources/js/components/module/mapared/helper/filtrosZona.js";

const datos = [
    { id: 1, dialog: "site", project_id: 1, estado_obra: null, fecha: "2026-01-10" },
    { id: 2, dialog: "route", project_id: 1, estado_obra: "planeado", fecha: "2026-03-01" },
    { id: 3, dialog: "service_box", project_id: 2, estado_obra: "ejecutado", fecha: null },
    { id: 4, dialog: "service_box", project_id: 2, estado_obra: null, fecha: "2026-05-20" },
];
const ids = (f) => filtrarElementos(datos, { ...FILTROS_VACIOS, ...f }).map((e) => e.id);

test("sin filtros pasa todo", () => {
    assert.deepEqual(ids({}), [1, 2, 3, 4]);
    assert.equal(hayFiltros(FILTROS_VACIOS), false);
});

test("tipo, proyecto, estado y fecha se combinan", () => {
    assert.deepEqual(ids({ tipos: ["service_box", "site"] }), [1, 3, 4]);
    assert.deepEqual(ids({ proyecto: "2" }), [3, 4]);
    assert.deepEqual(ids({ estado: SIN_ESTADO }), [1, 4]);
    assert.deepEqual(ids({ desde: "2026-02-01", hasta: "2026-05-20" }), [2, 4]);
    assert.deepEqual(ids({ tipos: ["service_box"], estado: "ejecutado" }), [3]);
    assert.equal(hayFiltros({ ...FILTROS_VACIOS, estado: "planeado" }), true);
});

test("conteo por capa: cero donde no hay y null donde no existe el dato", () => {
    const c = contarPorCapa(datos);
    assert.deepEqual(
        [c.olt, c.troncales, c.mufas, c.naps, c.postes, c.ductos, c.fibra_oscura, c.registros],
        [1, 1, 0, 2, 0, 0, null, null]
    );
});

test("tamaño de fibra y puertos libres: sin dato no pasa el filtro", () => {
    const red = [
        { id: 1, dialog: "route", hilos: 96, puertos_libres: null },
        { id: 2, dialog: "route", hilos: 24, puertos_libres: null },
        { id: 3, dialog: "service_box", hilos: null, puertos_libres: 2 },
        { id: 4, dialog: "service_box", hilos: null, puertos_libres: 0 },
    ];
    const con = (f) => filtrarElementos(red, { ...FILTROS_VACIOS, ...f }).map((e) => e.id);
    assert.deepEqual(con({ hilos: "24" }), [2]);
    assert.deepEqual(con({ puertosLibres: true }), [3]);
    assert.deepEqual(tamanosDeFibra(red), [24, 96]);
    assert.equal(hayFiltros({ ...FILTROS_VACIOS, puertosLibres: true }), true);
});
