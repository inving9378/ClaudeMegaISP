// #1595 — corre el helper REAL de la placa del rack (resources/js/components/module/mapared/helper/
// placaRack.js) con casos genéricos y escribe los resultados en JSON. Lo usa
// tests/Unit/MapaRedPlacaRackJsTest.php. Uso: node placaRack.harness.mjs <raíz del repo>
import { registerHooks } from "node:module";
import { readFileSync } from "node:fs";
import { fileURLToPath, pathToFileURL } from "node:url";
import path from "node:path";

const raiz = path.resolve(process.argv[2] ?? ".");
const recursos = pathToFileURL(path.join(raiz, "resources")).href;

registerHooks({
    load(url, context, nextLoad) {
        if (url.startsWith(recursos) && url.endsWith(".js")) {
            return { format: "module", source: readFileSync(fileURLToPath(url), "utf8"), shortCircuit: true };
        }
        return nextLoad(url, context);
    },
});

const h = await import(pathToFileURL(path.join(raiz, "resources/js/components/module/mapared/helper/placaRack.js")).href);

// Rack de 640 px → equipo de 616 px; alto de la zona de puertos = U × alto_U − cabecera.
const equipo = 640 - h.MARCO_RACK;
const u = h.altoU(equipo);
const zona = (us) => us * u - h.CABECERA;
const disp = (tipo, principales, us, secundarios = 0, ancho = equipo) => h.disposicionPuertos({ tipo, principales, secundarios, ancho, alto: zona(us) });
const nombres = (n, ceros = 2) => Array.from({ length: n }, (_, i) => ({ name: String(i + 1).padStart(ceros, "0"), type: "in" }));

const salida = {
    altoU616: Math.round(u * 10) / 10,
    odf60_4u: disp("organizer", 60, 4),
    odf96_4u: disp("organizer", 96, 4),
    odf96_2u: disp("organizer", 96, 2),
    odf24_1u: disp("organizer", 24, 1),
    odf4_1u: disp("organizer", 4, 1),
    odf8_1u: disp("organizer", 8, 1),
    olt16_2u: disp("olt", 16, 2, 3),
    router10_1u: disp("router", 10, 1, 2),
    router4_1u: disp("router", 4, 1),
    switch24_1u: disp("switch", 24, 1),
    vacio: disp("organizer", 0, 1),
    odf60_rackAngosto: disp("organizer", 60, 4, 0, 530 - h.MARCO_RACK),
    reglas: {
        odf30: h.reglaBahias("organizer", 30, 5),
        odf61: h.reglaBahias("organizer", 61, 5),
        olt8: h.reglaBahias("olt", 8),
        olt32: h.reglaBahias("olt", 32),
    },
    etiquetas: {
        de60: nombres(60).map((p, i) => h.etiquetaPuerto(p.name, i, 60)),
        sinCeros: h.etiquetaPuerto("7", 6, 48),
        tresCifras: h.etiquetaPuerto("7", 6, 144),
        conTexto: h.etiquetaPuerto("Puerto 3", 2, 24),
        sinNumero: h.etiquetaPuerto("IN", 0, 1),
        sinNombre: h.etiquetaPuerto(null, 4, 12),
        oltDesdeCero: h.etiquetaPuerto("00", 0, 16),
    },
    orden: h.ordenarPorNumero([{ name: "10" }, { name: "2" }, { name: "IN" }, { name: "1" }]).map((p) => p.name),
    separar: (() => {
        const s = h.separarPuertos("router", [{ name: "01", type: "in" }, { name: "01", type: "console" }, { name: "02", type: "in" }]);
        return { principales: s.principales.length, secundarios: s.secundarios.length };
    })(),
    separarSwitchConsolas: (() => {
        const ps = [...nombres(16).map((p) => ({ ...p, type: "in" })), ...nombres(16).map((p) => ({ ...p, type: "console" }))];
        const s = h.separarPuertos("switch", ps);
        return { principales: s.principales.length, secundarios: s.secundarios.length, primero: s.principales[0].type, ultimo: s.principales[31].type };
    })(),
    altoU496: h.altoU(496),
    // #1607: OLT de 5 tarjetas de 16 + uplink (1) + consola (2), en 2U, en 10U y en una de 1 tarjeta en 4U.
    olt5_2u: h.disposicionTarjetas({ bloques: [16, 16, 16, 16, 16, 1, 2].map((n) => ({ n })), ancho: equipo, alto: zona(2) }),
    olt5_10u: h.disposicionTarjetas({ bloques: [16, 16, 16, 16, 16, 1, 2].map((n) => ({ n })), ancho: equipo, alto: zona(10) }),
    olt5_7u: h.disposicionTarjetas({ bloques: [16, 16, 16, 16, 16, 1, 2].map((n) => ({ n })), ancho: equipo, alto: zona(7) }),
    olt5_7u_rack520: h.disposicionTarjetas({ bloques: [16, 16, 16, 16, 16, 1, 2].map((n) => ({ n })), ancho: 520 - h.MARCO_RACK, alto: zona(7) }),
    tarjetas: (() => {
        const pon = (card, n) => Array.from({ length: n }, (_, i) => ({ name: String(i).padStart(2, "0"), type: "out", card }));
        const b = h.tarjetasDeOlt(
            [...pon(1, 16), ...pon(2, 16), { name: "01", type: "in" }, { name: "01", type: "console" }, { name: "02", type: "console" }],
            [{ order: "asc", ports: 16 }, { order: "desc", ports: 16 }]
        );
        return b.map((x) => ({ titulo: x.titulo, sentido: x.sentido && x.sentido.texto, indice: x.indice, primeras: x.etiquetas.slice(0, 2), ultima: x.etiquetas[x.etiquetas.length - 1], cero: x.puertos.findIndex((p) => h.esPuertoCero(p)) }));
    })(),
    olt1_4u: h.disposicionTarjetas({ bloques: [16, 4, 2].map((n) => ({ n })), ancho: equipo, alto: zona(4) }),
    etiquetasOlt: [h.etiquetaTarjetaPuerto(2, "09"), h.etiquetaTarjetaPuerto(1, "0"), h.etiquetaTarjetaPuerto(null, "7"), h.etiquetaTarjetaPuerto(0, "3")],
    // #1615: zonas en orden visual (ejemplo de Irving con datos genéricos)
    zonas: (() => {
        let id = 1000;
        const pon = (card, n) => Array.from({ length: n }, (_, i) => ({ id: ++id, name: String(i).padStart(2, "0"), type: "out", card }));
        const oltA = { id: 1, rackX: 20, rackY: 20, rackU: 1, primera: 0, tarjetas: [{ order: "asc" }, { order: "asc" }], puertos: [...pon(1, 16), ...pon(2, 16), { id: 1, name: "01", type: "in" }] };
        const oltB = { id: 2, rackX: 20, rackY: 20, rackU: 3, primera: 1, tarjetas: [{ order: "desc" }, { order: "desc" }], puertos: [...pon(1, 16), ...pon(2, 16), { id: 2, name: "01", type: "console" }] };
        const prop = h.proponerZonas([oltB, oltA], { prefijo: "Z" });
        const zonaDe = (olt, card, name) => prop.find((x) => x.portId === olt.puertos.find((p) => p.card === card && p.name === name).id).zona;
        const actual = Object.fromEntries(prop.map((x) => [x.portId, x.zona]));
        const movida = h.proponerZonas([{ ...oltB, rackU: 1 }, { ...oltA, rackU: 3 }]);
        const conHueco = { ...actual }; delete conHueco[oltA.puertos[0].id]; conHueco[oltA.puertos[1].id] = null;
        return {
            total: prop.length,
            a00: zonaDe(oltA, 1, "00"), a15: zonaDe(oltA, 1, "15"), a2_00: zonaDe(oltA, 2, "00"), a2_15: zonaDe(oltA, 2, "15"),
            b15: zonaDe(oltB, 1, "15"), b00: zonaDe(oltB, 1, "00"), b2_15: zonaDe(oltB, 2, "15"), b2_00: zonaDe(oltB, 2, "00"),
            primeraEtiquetaA: prop[0].etiqueta, primeraEtiquetaB: prop[32].etiqueta,
            sinCambios: h.diferenciasZonas(prop, actual).length,
            alMoverOlt: h.diferenciasZonas(movida, actual).length,
            repetidas: h.zonasRepetidas({ 1: "Z1", 2: "z1", 3: "Z2", 4: null }),
            faltantes: h.zonasFaltantes(prop, conHueco).map((x) => ({ zona: x.zona, conflicto: x.conflicto })),
            etiqueta: [h.etiquetaZona("S1", "Z12"), h.etiquetaZona(null, "Z3"), h.etiquetaZona("S1", null)],
            validas: ["Z1", "ZN12", "Z", "1Z", "Z12345", "S1Z1"].map(h.zonaValida),
            tarjetaVisible: [h.numeroTarjeta(1, 0), h.numeroTarjeta(1, 1), h.numeroTarjeta(5, 0), h.numeroTarjeta(null, 0)],
            fuentes: [h.fuentesCelda(36), h.fuentesCelda(27.8), h.fuentesCelda(10)],
        };
    })(),
    tramos: {
        vacio: h.tramosRack([], 42),
        criterio1: h.tramosRack(
            [
                { id: 1, rack_u: 1, alto_u: 1 },
                { id: 2, rack_u: 2, alto_u: 4 },
                { id: 3, rack_u: 6, alto_u: 2 },
            ],
            42
        ),
        huecoViejo: h.tramosRack(
            [
                { id: 1, rack_u: 1, alto_u: 2 },
                { id: 2, rack_u: 10, alto_u: 1 },
            ],
            12
        ),
        lleno: h.tramosRack([{ id: 1, rack_u: 1, alto_u: 2 }], 2),
        // #2183: un bloque entre dos equipos, otro partido por un equipo y recortado por la capacidad.
        marcadas: h.tramosRack(
            [
                { id: 1, rack_u: 1, alto_u: 1 },
                { id: 2, rack_u: 6, alto_u: 1 },
            ],
            9,
            [
                { id: 7, unidad_inicial: 3, cantidad: 2, etiqueta: "Ventilación" },
                { id: 8, unidad_inicial: 5, cantidad: 9, etiqueta: null },
            ]
        ),
    },
    textos: {
        libres35: h.textoLibres({ desde: 8, hasta: 42, n: 35 }),
        libre1: h.textoLibres({ desde: 5, hasta: 5, n: 1 }),
        marcadas: [h.textoMarcadas({ n: 2, bloque: { etiqueta: "Ventilación" } }), h.textoMarcadas({ n: 1, bloque: { etiqueta: null } })],
        detalle: h.textoDetalle({ etiqueta: "08", conector: "SC/APC", ocupado: true, destino: "ODF B · Puerto 13" }),
        detalleLibre: h.textoDetalle({ etiqueta: "02", conector: "Cobre/SFP", ocupado: false }),
    },
    conectores: {
        vacio: h.conectorDe("organizer", null),
        lcUpc: h.conectorDe("organizer", "lc_upc"),
        router: h.conectorDe("router", "sc_upc"),
        olt: h.conectorDe("olt", null, { type: "out", name: "1" }),
        oltConsola: h.conectorDe("olt", null, { type: "console", name: "1" }),
        sfpUpc: h.conectorDe("switch", "lc_upc", { type: "in", name: "SFP1" }),
    },
    ancho: {
        solo: h.anchoRackObjetivo([{ x: 20 }], { pasillo: 80, minimo: 520 }),
        juntos610: h.anchoRackObjetivo([{ x: 20 }, { x: 630 }], { pasillo: 80, minimo: 520 }),
        muyJuntos: h.anchoRackObjetivo([{ x: 20 }, { x: 400 }], { pasillo: 80, minimo: 520 }),
        lejos: h.anchoRackObjetivo([{ x: 20 }, { x: 1200 }], { pasillo: 80, minimo: 520 }),
        cuarto: h.anchoRackObjetivo([{ x: 100 }], { pasillo: 80, minimo: 520, cuartoAncho: 700 }),
        mismaColumna: h.anchoRackObjetivo([{ x: 20 }, { x: 20 }], { pasillo: 80, minimo: 520 }),
    },
    // #1657: ODF con la cuadrícula pedida (12 × 8 = 96, modo buffer de 12): una sola cuadrícula, por filas.
    cuadricula: (() => {
        const cq = h.cuadriculaDe("organizer", { columns: 12, rows: 8, cuadricula: true, buffer12: true });
        const tia = ["Azul", "Naranja", "Verde", "Café", "Gris", "Blanco", "Rojo", "Negro", "Amarillo", "Violeta", "Rosa", "Aqua"].map((nombre, i) => ({ nombre, hex: `#${String(i).padStart(6, "0")}` }));
        const forma = (d) => ({ bahias: d.bahias.map((b) => [b.n, b.cols, b.filas]), anchoPuerto: d.anchoPuerto, altoPuerto: d.altoPuerto, aviso: d.aviso });
        return {
            cq,
            sinMarca: h.cuadriculaDe("organizer", { columns: 12, rows: 8 }),
            noOdf: h.cuadriculaDe("switch", { columns: 12, rows: 8, cuadricula: true }),
            buffer10: h.cuadriculaDe("organizer", { columns: 10, rows: 8, cuadricula: true, buffer12: true }).buffer,
            presetRaro: h.cuadriculaDe("organizer", { columns: 12, rows: 8, cuadricula: true, colores_hilo: "x" }).preset,
            sinColores: h.cuadriculaDe("organizer", { columns: 12, rows: 8, cuadricula: true, colores_hilo: "ninguno" }).preset,
            u5: forma(h.disposicionPuertos({ tipo: "organizer", principales: 96, ancho: equipo, alto: zona(5), cuadricula: cq })),
            u4: forma(h.disposicionPuertos({ tipo: "organizer", principales: 96, ancho: equipo, alto: zona(4), cuadricula: cq })),
            // #1663: con los dos encabezados de fibra, 12 × 8 ya no cabe en 5U y sí en 6U.
            u6: forma(h.disposicionPuertos({ tipo: "organizer", principales: 96, ancho: equipo, alto: zona(6), cuadricula: cq })),
            u5SinAbajo: forma(h.disposicionPuertos({ tipo: "organizer", principales: 96, ancho: equipo, alto: zona(5), cuadricula: cq, fibrasAbajo: false })),
            sinBuffer5u: forma(h.disposicionPuertos({ tipo: "organizer", principales: 96, ancho: equipo, alto: zona(5), cuadricula: { ...cq, buffer: false } })),
            legado4u: forma(disp("organizer", 96, 4)),
            cols16: forma(h.disposicionPuertos({ tipo: "organizer", principales: 96, ancho: equipo, alto: zona(5), cuadricula: h.cuadriculaDe("organizer", { columns: 16, rows: 6, cuadricula: true }) })),
            filaColumna: [1, 12, 13, 24, 96].map((n) => h.filaColumna(n, 12)),
            numero: [h.numeroPorFilaColumna(1, 1, 12), h.numeroPorFilaColumna(2, 1, 12), h.numeroPorFilaColumna(8, 12, 12)],
            colores: [1, 2, 12, 13, 25, 96].map((n) => { const c = h.colorHiloBuffer(n, tia); return [c.hilo.nombre, c.fila, c.buffer.nombre]; }),
            sinLista: h.colorHiloBuffer(5, null),
            texto: h.textoDetalle({ etiqueta: "08", conector: "SC/APC", ocupado: false, hilo: h.colorHiloBuffer(8, tia) }),
            textoSinHilo: h.textoDetalle({ etiqueta: "08", conector: "SC/APC", ocupado: false }),
            ancho: h.anchoCuadricula({ cols: 12, filas: 8, buffer: true }),
            anchoAngosto: h.anchoCuadricula({ cols: 24, filas: 4, buffer: false, anchoRack: 520 }),
            sugerir: [h.sugerirBuffer(12), h.sugerirBuffer("12"), h.sugerirBuffer(8)],
            // Rack angosto (516 px, como el de un site real de dev): con «Buffer N» el puerto quedaba en 29.5 px.
            angosto: (() => { const d = h.disposicionPuertos({ tipo: "organizer", principales: 96, ancho: 516 - h.MARCO_RACK, alto: zona(6), cuadricula: cq }); return { anchoRotulo: d.anchoRotulo, anchoPuerto: d.anchoPuerto, aviso: d.aviso }; })(),
            anchoRotuloNormal: h.disposicionPuertos({ tipo: "organizer", principales: 96, ancho: equipo, alto: zona(5), cuadricula: cq }).anchoRotulo,
            textoBuffer: [h.textoBuffer(3), h.textoBuffer(3, true)],
            tooltip87: h.textoDetalle({ etiqueta: "87", conector: "SC/APC", ocupado: true, destino: "ODF B · Puerto 13", hilo: h.colorHiloBuffer(87, tia) }),
            encabezado: h.encabezadoFibras(tia).map((f) => f.codigo + ":" + f.nombre),
            encabezadoSinColores: h.encabezadoFibras(null),
            tooltip29: h.textoHilo(h.colorHiloBuffer(29, tia)),
        };
    })(),
    // #1691: 24 puertos con el puerto 1 a la derecha en un ancho donde no caben: se avisa y la rejilla se ancla a la derecha.
    anclaDer: (() => {
        const ps = Array.from({ length: 24 }, (_, i) => ({ id: i + 1, name: String(i + 1).padStart(2, "0"), type: "in" }));
        const mDer = h.puertosConDisposicion("switch", ps, { disposicion: { filas: 1, origen: "der" } });
        const mIzq = h.puertosConDisposicion("switch", ps, { disposicion: { filas: 1, origen: "izq" } });
        const angosto = 24 * h.MINIMO.ancho / 2;
        const estrecho = h.disposicionPuertos({ tipo: "switch", principales: 24, ancho: angosto, alto: zona(1), motor: mDer });
        const holgado = h.disposicionPuertos({ tipo: "switch", principales: 24, ancho: 2400, alto: zona(1), motor: mDer });
        return {
            aviso: estrecho.aviso, avisoHolgado: holgado.aviso,
            anchoRejilla: estrecho.bahias[0].ancho, anchoZona: angosto - 20,
            primeroALaDerecha: mDer.principales[0].columna === mDer.columnas, ultimoALaIzquierda: mDer.principales[23].columna === 1,
            ancla: [h.anclaRejilla("der", true), h.anclaRejilla("der", false), h.anclaRejilla("izq", true), h.anclaRejilla("izq", false)],
            izqPrimero: mIzq.principales[0].columna,
        };
    })(),
    // #2079: 18 puertos en una fila donde no caben todos: ninguno queda partido. #3067: con los puertos pegados (GAP_ACTIVO)
    // los 18 ya caben en 490 px, así que el caso usa 400 px; el hueco es el que devuelve la disposición.
    columnasEnteras: (() => {
        const ps = Array.from({ length: 18 }, (_, i) => ({ id: i + 1, name: String(i + 1).padStart(2, "0"), type: "in" }));
        const motor = h.puertosConDisposicion("switch", ps, { disposicion: { filas: 1, origen: "izq" } });
        const ancho = 400;
        const d = h.disposicionPuertos({ tipo: "switch", principales: 18, ancho, alto: zona(1), motor });
        const caso = (anclaDer, w = ancho) => h.columnasEnteras({ bahias: d.bahias, anchoRotulo: d.anchoRotulo, ancho: w, anclaDer });
        return { ancho, anchoPuerto: d.anchoPuerto, gap: d.gap ?? h.GAP, padX: h.PAD_X, franja: h.AVISO_FUERA, izq: caso(false), der: caso(true), holgado: caso(false, 1200), sinAncho: caso(false, 0) };
    })(),
    // #1663: router/switch con el motor único: 24 de cobre + 4 SFP+ con origen derecha, y una consola.
    motor: (() => {
        const ps = [
            ...Array.from({ length: 24 }, (_, i) => ({ id: i + 1, name: String(i + 1).padStart(2, "0"), type: "in" })),
            ...Array.from({ length: 4 }, (_, i) => ({ id: 100 + i, name: String(i + 1).padStart(2, "0"), type: "in", transfer: 10, transfer_type: "GB" })),
            { id: 200, name: "01", type: "console" },
        ];
        const m = h.puertosConDisposicion("switch", ps, { disposicion: { filas: 1, origen: "der" } });
        const dos = h.puertosConDisposicion("router", ps, { disposicion: { filas: 2, orden: "impares_arriba" } });
        const d2 = h.disposicionPuertos({ tipo: "switch", principales: 28, secundarios: 1, ancho: equipo, alto: zona(1), motor: dos });
        const d2u2 = h.disposicionPuertos({ tipo: "switch", principales: 28, secundarios: 1, ancho: equipo, alto: zona(2), motor: dos });
        return {
            regla: m.regla, columnas: m.columnas, secundarios: m.secundarios.length,
            lugares: [1, 24, 25, 28].map((n) => { const x = m.principales[n - 1]; return [x.p.id, x.numero, x.tipo.texto, x.fila, x.columna]; }),
            dos: { regla: dos.regla, filas: dos.filas, columnas: dos.columnas, p2: [dos.principales[1].fila, dos.principales[1].columna] },
            bahia1u: { bahias: d2.bahias.map((b) => [b.n, b.cols, b.filas]), aviso: d2.aviso },
            aviso2u: d2u2.aviso,
            sinDisposicion: h.puertosConDisposicion("switch", ps, {}),
            olt: h.puertosConDisposicion("olt", ps, { disposicion: { filas: 2 } }),
            sentidoOlt: [h.sentidoTarjeta("desc", [{ name: "00" }, { name: "15" }]).texto, h.sentidoTarjeta("asc", [{ name: "00" }, { name: "15" }]).texto],
            // Equipo con 2 de datos y 16 «consolas» (pasa en dev): como en separarPuertos, las consolas siguen la numeración.
            muchasConsolas: (() => {
                const x = h.puertosConDisposicion("switch", [{ id: 1, name: "01", type: "in" }, { id: 2, name: "02", type: "in" }, ...Array.from({ length: 16 }, (_, i) => ({ id: 10 + i, name: String(i + 1).padStart(2, "0"), type: "console" }))], { disposicion: { origen: "der" } });
                return { regla: x.regla, secundarios: x.secundarios.length, tercero: [x.principales[2].p.id, x.principales[2].tipo.texto] };
            })(),
        };
    })(),
};
// #1673: panel (ODF fuera de modo buffer) con el puerto 1 a la derecha de cada fila.
salida.panelOrigen = {
    der: h.cuadriculaDe("organizer", { cuadricula: true, columns: 4, rows: 2, origen_panel: "der" }).origen,
    izq: h.cuadriculaDe("organizer", { cuadricula: true, columns: 4, rows: 2 }).origen,
    bufferIgnora: h.cuadriculaDe("organizer", { cuadricula: true, columns: 12, rows: 2, buffer12: true, origen_panel: "der" }).origen,
    espejo: h.espejarFilas([1, 2, 3, 4, 5, 6, 7, 8], 4, "der"),
    sinEspejo: h.espejarFilas([1, 2, 3, 4, 5, 6], 3, "izq"),
    incompleta: h.espejarFilas([1, 2, 3, 4, 5], 3, "der"),
    // #1693: 30 puertos en 12 columnas → la fila 3 (25–30) va a la derecha: el 25 en la columna 7 al espejar, el 30 en la 12.
    columnasUltima: [0, 11, 12, 17, 18, 23, 24, 29].map((i) => h.columnaUltimaFila(i, 30, 12, "der")),
    columnasUltimaIzq: h.columnaUltimaFila(24, 30, 12, "izq"),
    columnasUltimaCompleta: h.columnaUltimaFila(5, 6, 3, "der"),
};
// #1673: grupos con rango al crear y al editar.
salida.gruposRango = {
    crear: h.gruposConRango(null, { ports_eth: 24, ports_1_gb: 0, ports_10_gb: 4 }).map((g) => [g.texto, g.rango]),
    editar: h.gruposConRango([...Array.from({ length: 8 }, (_, i) => ({ id: i, name: "0" + i, type: "in" })), { id: 50, name: "01", type: "in", transfer: 10, transfer_type: "GB" }, { id: 60, name: "01", type: "console" }], {}).map((g) => [g.texto, g.rango]),
};
process.stdout.write(JSON.stringify(salida));
