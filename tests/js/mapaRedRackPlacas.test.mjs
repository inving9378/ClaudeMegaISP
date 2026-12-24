// #3010 — pruebas del Rack del Mapa de red: placas de 1U (24 y 18 puertos), 2U (14), OLT con dos tarjetas de 16,
// rack vacío y lleno, sin desplazamiento horizontal y posiciones guardadas sin cambio. Helpers puros: no tocan BD.
import { test } from "node:test";
import assert from "node:assert/strict";
import { CABECERA, MARCO_RACK, ANCHO_RACK_OBJETIVO, PUERTO_FISICO, PUERTO_PISO, lugarEnvuelto, altoU, columnasEnteras, disposicionPuertos, disposicionTarjetas } from "../../resources/js/components/module/mapared/helper/placaRack.js";
import { capacidadDe, layoutEfectivo, validar, altoPorDefecto } from "../../resources/js/components/module/mapared/helper/disposicionRack.js";
import { numeroEnPuerto, LETRA_MINIMA } from "../../resources/js/components/module/mapared/helper/numeroPuerto.js";

const ANCHO = ANCHO_RACK_OBJETIVO - MARCO_RACK; // cuerpo del equipo en un rack de 640 px
const altoCuerpo = (u) => u * altoU(ANCHO) - CABECERA;
const placa = (n, filas, u) =>
    disposicionPuertos({ tipo: "switch", principales: n, ancho: ANCHO, alto: altoCuerpo(u), motor: { filas, columnas: Math.ceil(n / filas) } });

test("1U de 24 puertos: 2 filas de 12, el puerto en su piso o más (#3146) y no hay desplazamiento horizontal", () => {
    const d = placa(24, 2, 2);
    assert.deepEqual(d.bahias.map((b) => [b.n, b.cols, b.filas]), [[24, 12, 2]]);
    assert.ok(d.anchoPuerto >= PUERTO_PISO.ancho);
    assert.ok(d.altoPuerto >= PUERTO_PISO.alto);
    assert.equal(columnasEnteras({ bahias: d.bahias, anchoRotulo: d.anchoRotulo, ancho: ANCHO }), null, "caben todas las columnas");
});

test("1U de 18 puertos: 2 filas de 9, sin desplazamiento horizontal", () => {
    const d = placa(18, 2, 2);
    assert.deepEqual(d.bahias.map((b) => [b.n, b.cols, b.filas]), [[18, 9, 2]]);
    assert.equal(columnasEnteras({ bahias: d.bahias, anchoRotulo: d.anchoRotulo, ancho: ANCHO }), null);
});

test("2 filas no caben en 1U con el puerto mínimo (avisa) y sí en 2U; el alto por defecto con 2 filas ya es 2U", () => {
    assert.equal(placa(14, 2, 1).aviso, true);
    const d = placa(14, 2, 2);
    assert.equal(d.aviso, false);
    assert.deepEqual(d.bahias.map((b) => [b.n, b.cols, b.filas]), [[14, 7, 2]]);
    assert.equal(altoPorDefecto("switch", { disposicion: { filas: 2 } }), 2);
    assert.equal(altoPorDefecto("switch", {}), 1);
});

test("piso de tamaño (#3146): 14 y 18 puertos en una fila de 1U miden 30x24 o más, sin aviso", () => {
    assert.deepEqual(PUERTO_FISICO, { ancho: 30, alto: 24 });
    for (const n of [14, 18]) {
        const d = placa(n, 1, 1);
        assert.ok(d.anchoPuerto >= 30 && d.altoPuerto >= 24, `${n}: ${d.anchoPuerto}x${d.altoPuerto}`);
        assert.equal(d.gap, 2);
        assert.equal(d.envuelta, null);
        assert.equal(d.aviso, false);
    }
});

test("19 y 22 puertos: en 2U saltan de renglón sin achicarse; en 1U se reparte el ancho sin ocultar puertos", () => {
    for (const n of [19, 22]) {
        const alto = placa(n, 1, 2);
        assert.equal(alto.envuelta.k, 2);
        assert.equal(alto.filas, 2);
        assert.ok(alto.anchoPuerto >= 30 && alto.altoPuerto >= 24);
        const lugares = Array.from({ length: n }, (_, i) => lugarEnvuelto(1, i + 1, alto.envuelta));
        assert.equal(new Set(lugares.map((l) => `${l.fila},${l.columna}`)).size, n, "nadie se encima");
        assert.ok(lugares.every((l) => l.fila <= 2 && l.columna <= alto.envuelta.cols));
        const bajo = placa(n, 1, 1);
        assert.equal(bajo.envuelta, null);
        assert.equal(bajo.aviso, false);
        assert.ok(bajo.anchoPuerto >= PUERTO_PISO.ancho && bajo.anchoPuerto < 30);
        assert.equal(columnasEnteras({ bahias: bajo.bahias, anchoRotulo: bajo.anchoRotulo, ancho: ANCHO }), null);
    }
    assert.deepEqual(lugarEnvuelto(2, 7, null), { fila: 2, columna: 7 });
});

test("una sola fila de 26 en 640 px no cabe: avisa y solo muestra columnas enteras (sin puertos partidos)", () => {
    const d = placa(26, 1, 1);
    assert.equal(d.aviso, true);
    const c = columnasEnteras({ bahias: d.bahias, anchoRotulo: d.anchoRotulo, ancho: ANCHO });
    assert.equal(c.length, 1);
    assert.equal(c[0].desde, 1);
    assert.ok(c[0].hasta >= 1 && c[0].hasta < 26);
});

test("OLT con dos tarjetas de 16: cada tarjeta en una fila de 16 con el mismo ancho de puerto, sin desplazamiento horizontal", () => {
    const d = disposicionTarjetas({ bloques: [{ n: 16 }, { n: 16 }], ancho: ANCHO, alto: altoCuerpo(3) });
    assert.equal(d.bloques.length, 2);
    assert.ok(d.bloques.every((b) => b.n === 16 && b.filas === 1));
    assert.equal(d.cols, 16);
    assert.equal(Math.round(d.anchoLibre), 36, "16 puertos de ~36 px caben en el ancho");
    assert.equal(d.aviso, false);
});

test("OLT con tarjetas + uplink + consola: los bloques vacíos no cuentan", () => {
    const d = disposicionTarjetas({ bloques: [{ n: 16 }, { n: 0 }, { n: 16 }, { n: 2 }], ancho: ANCHO, alto: altoCuerpo(6) });
    assert.deepEqual(d.bloques.map((b) => b.n), [16, 16, 2]);
    assert.equal(disposicionTarjetas({ bloques: [], ancho: ANCHO, alto: 100 }).bloques.length, 0);
});

test("rack vacío: nada que acomodar, sin errores y con la capacidad por defecto", () => {
    assert.deepEqual(layoutEfectivo([], 42), {});
    assert.deepEqual(validar([], 42), []);
    assert.equal(capacidadDe({}), 42);
    assert.equal(capacidadDe({ capacidad_u: 12 }), 12);
});

test("rack lleno: apilado sin huecos, el que ya no cabe se marca y lo guardado no se mueve", () => {
    const equipos = Array.from({ length: 4 }, (_, i) => ({ id: i + 1, type: "switch", rack_u: null, alto_u: 1 }));
    const l = layoutEfectivo(equipos, 4);
    assert.deepEqual(equipos.map((e) => l[e.id].rack_u), [1, 2, 3, 4]);
    assert.ok(equipos.every((e) => l[e.id].cabe));
    const lleno = layoutEfectivo([...equipos, { id: 5, type: "switch", rack_u: null, alto_u: 1 }], 4);
    assert.equal(lleno[5].cabe, false);
    assert.deepEqual(validar([{ id: 1, rack_u: 1, alto_u: 2 }, { id: 2, rack_u: 2, alto_u: 1 }], 4).map((e) => e.id), [2]);
});

test("posiciones guardadas sin cambio: las U guardadas se respetan y lo nuevo cae en el primer hueco", () => {
    const entrada = [
        { id: 1, type: "olt", rack_u: 5, alto_u: 2 },
        { id: 2, type: "switch", rack_u: 1, alto_u: 1 },
        { id: 3, type: "switch", rack_u: null, alto_u: 1 },
    ];
    const copia = JSON.stringify(entrada);
    const l = layoutEfectivo(entrada, 12);
    assert.equal(JSON.stringify(entrada), copia, "no muta la entrada");
    assert.deepEqual([l[1].rack_u, l[1].guardado], [5, true]);
    assert.deepEqual([l[2].rack_u, l[2].guardado], [1, true]);
    assert.deepEqual([l[3].rack_u, l[3].guardado], [2, false]);
});

test("#3147: con 14, 18 y 22 puertos el número mide 12 px o más y no se sale del puerto", () => {
    for (const n of [14, 18, 22]) {
        for (const [filas, u] of [[1, 1], [1, 2], [2, 2]]) {
            const d = placa(n, filas, u);
            const texto = String(n);
            const r = numeroEnPuerto({ ancho: d.anchoPuerto, alto: d.altoPuerto, texto, lampara: false, piso: LETRA_MINIMA });
            assert.ok(r.fuente >= 12, `${n}p ${filas} filas ${u}U: ${r.fuente}px`);
            assert.ok(r.caja.w <= d.anchoPuerto && r.caja.h <= d.altoPuerto, `${n}p: se sale del puerto`);
        }
    }
    // El puerto más chico permitido también respeta el piso.
    const chico = numeroEnPuerto({ ancho: PUERTO_PISO.ancho, alto: PUERTO_PISO.alto, texto: "22", lampara: false, piso: LETRA_MINIMA });
    assert.equal(chico.fuente, LETRA_MINIMA);
});
