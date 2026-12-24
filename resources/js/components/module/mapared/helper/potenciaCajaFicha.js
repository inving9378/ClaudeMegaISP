// #2834 (F3b de #2808) — textos de la ficha «Potencia de la caja». Solo formatea lo que entrega
// PotenciaCajaCalculoService (GET /mapa-red/api/service-box/{id}/potencia-calculo); no calcula ninguna pérdida.
const NOMBRES = { olt: "OLT y latiguillo", fibra: "Fibra", empalmes: "Empalmes", conectores: "Conectores", splitters: "Splitters", acometida: "Acometida" };
const ESTADOS = {
    verde: { texto: "En rango", color: "positive", nivel: "verde", icono: "check_circle" },
    ambar: { texto: "Atención", color: "warning", nivel: "ambar", icono: "warning" },
    rojo: { texto: "Fuera de rango", color: "negative", nivel: "rojo", icono: "report" },
};
const ORIGEN_OLT = { olt: "leída de la OLT", captura: "capturada en Presupuesto", catalogo: "del catálogo" };

export const dbm = (v) => (v === null || v === undefined || Number.isNaN(Number(v)) ? "Sin dato" : `${Number(v).toFixed(1)} dBm`);
const db = (v) => `${Number(v).toFixed(2)} dB`;

export const urlPotenciaCalculo = (layerId) => `/mapa-red/api/service-box/${layerId}/potencia-calculo`;

const ETIQUETA = { verde: "Normal", ambar: "Atención", rojo: "Revisar la planta" };
const n1 = (v) => Number(v).toFixed(1);
const plural = (n, uno, varios) => `${n} ${n === 1 ? uno : varios}`;

// #2860 — etiqueta del estado: «Normal» / «Atención · X dB peor» / «Revisar la planta · X dB peor».
export const etiquetaEstado = (d) => {
    const base = ETIQUETA[d?.semaforo];
    if (!base) return "Sin datos suficientes";
    if (d.semaforo === "verde" || d.diferencia_db == null) return base;
    return `${base} · ${n1(Math.abs(d.diferencia_db))} dB ${d.diferencia_db < 0 ? "peor" : "mejor"}`;
};

// #2860 — línea de contexto: «14.0 km desde el site · 5 empalmes · 2 splitters». Solo con lo que el servidor sí trae.
export const contextoFicha = (d) => {
    const t = d?.desglose?.detalle;
    if (!t) return null;
    const partes = [];
    if (t.fibra_m > 0) partes.push(`${n1(t.fibra_m / 1000)} km desde el site`);
    partes.push(plural(t.empalmes ?? 0, "empalme", "empalmes"));
    partes.push(plural((t.splitters ?? []).length, "splitter", "splitters"));
    return partes.join(" · ");
};

// #2860 — filas de «Cómo sale la esperada»: una por splitter y el detalle de fibra/empalmes/conectores.
const filasEsperada = (d) => {
    const f = d.desglose?.filas ?? {};
    const t = d.desglose?.detalle ?? {};
    const sp = t.splitters ?? [];
    const out = [];
    for (const [k, v] of Object.entries(f)) {
        if (k === "splitters") {
            if (sp.length) sp.forEach((s, i) => out.push({ clave: `sp${i}`, nombre: s.relacion ? `Splitter ${s.relacion}` : `Splitter ${i + 1}`, db: db(s.db) }));
            else out.push({ clave: k, nombre: NOMBRES[k], db: db(v) });
            continue;
        }
        let nombre = NOMBRES[k] ?? k;
        if (k === "fibra" && t.fibra_m > 0 && t.fibra_db_km != null) nombre = `Fibra (${n1(t.fibra_m / 1000)} km × ${Number(t.fibra_db_km)} dB/km)`;
        else if (k === "empalmes" && t.empalmes > 0) nombre = `Empalmes (${t.empalmes} × ${n1(v / t.empalmes)} dB)`;
        else if (k === "conectores" && t.conectores > 0) nombre = `Conectores (${t.conectores} × ${n1(v / t.conectores)} dB)`;
        else if (k === "olt") nombre = "Puerto de la OLT";
        out.push({ clave: k, nombre, db: db(v) });
    }
    return out;
};

// #3023 — «Lectura: en vivo · 14/12 18:30» / «guardada»; con enfriamiento activo avisa cuándo se puede pedir otra.
export const textoLectura = (l) => {
    if (!l || !l.hora) return null;
    const f = new Date(String(l.hora).replace(" ", "T"));
    const hora = Number.isNaN(f.getTime()) ? String(l.hora) : f.toLocaleString("es-MX", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" });
    const origen = l.origen === "vivo" ? "en vivo" : "guardada";
    const esp = l.enfriamiento_restante_seg > 0 ? ` · nueva lectura en vivo en ${Math.ceil(l.enfriamiento_restante_seg / 60)} min` : "";
    return `Lectura ${origen} · ${hora}${esp}`;
};

// #3047 — semáforo de una diferencia con las tolerancias del catálogo. Dato estimado o ausente = gris, nunca verde ni rojo.
const calificar = (dif, t, estimado) => {
    if (dif == null || estimado || !t) return { color: "grey", texto: "Sin calificar" };
    const a = Math.abs(dif);
    if (a <= t.verde) return { color: "positive", texto: ESTADOS.verde.texto };
    if (a <= t.ambar) return { color: "warning", texto: ESTADOS.ambar.texto };
    return { color: "negative", texto: ESTADOS.rojo.texto };
};
const signo = (v) => `${v > 0 ? "+" : ""}${Number(v).toFixed(1)} dB`;

// #3047 — tabla de 4 columnas: Concepto · Teórico (norma) · Técnicos (solo lectura) · Real (medido) y sus dos comparaciones.
export const tablaPotencia = (d) => {
    if (!d?.desglose) return null;
    const g = d.desglose;
    const det = g.detalle ?? {};
    const teo = g.teorico ?? { filas: {}, total_db: null, total_dbm: null };
    const tec = g.tecnicos ?? { capturados: {}, estimado: true, total_dbm: null };
    const fila = (clave, nombre, grupo) => ({ clave, nombre, teorico: teo.filas?.[grupo] == null ? "—" : db(teo.filas[grupo]), tecnicos: g.filas?.[grupo] == null ? "—" : db(g.filas[grupo]), nota: null, real: "—" });
    const filas = [{ clave: "olt", nombre: "Puerto de la OLT", teorico: dbm(g.potencia_inicial_dbm), tecnicos: dbm(g.potencia_inicial_dbm), nota: null, real: "—" }];
    if (g.filas?.conectores != null) filas.push(fila("conectores", `Conectores (${det.conectores ?? 0})`, "conectores"));
    if (g.filas?.fibra != null) filas.push(fila("fibra", `Fibra (${n1((det.fibra_m ?? 0) / 1000)} km)`, "fibra"));
    if (g.filas?.empalmes != null) {
        const f = fila("empalmes", `Empalmes (${det.empalmes ?? 0})`, "empalmes");
        const c = tec.capturados?.empalmes;
        if (c) f.nota = `${c.capturados} de ${c.total} capturados${c.capturados < c.total ? " · resto estimado" : ""}`;
        filas.push(f);
    }
    const sp = det.splitters ?? [];
    if (sp.length) sp.forEach((s, i) => filas.push({ clave: `sp${i}`, nombre: `Splitter ${s.relacion ?? i + 1}`, teorico: db(s.db), tecnicos: db(s.db), nota: null, real: "—" }));
    else if (g.filas?.splitters != null) filas.push(fila("splitters", "Splitters", "splitters"));
    const m = d.mejor_cliente;
    filas.push({ clave: "salida", destacada: true, nombre: "Salida del splitter", teorico: dbm(teo.total_dbm), tecnicos: dbm(tec.total_dbm), nota: tec.estimado ? "estimado" : null, real: d.real_dbm == null ? "Sin dato" : dbm(d.real_dbm) });
    filas.push({ clave: "mejor", nombre: "Mejor cliente recibe", teorico: "—", tecnicos: "—", nota: null, real: m ? dbm(m.rx_dbm) : "Sin dato" });
    const difReal = d.real_dbm != null && teo.total_dbm != null ? d.real_dbm - teo.total_dbm : null;
    const difTec = tec.total_dbm != null && teo.total_dbm != null ? tec.total_dbm - teo.total_dbm : null;
    const cmp = (titulo, dif, estimado) => ({ titulo, diferencia: dif == null ? "Sin dato" : signo(dif), ...calificar(dif, d.tolerancias_db, estimado) });
    return { filas, comparaciones: [cmp("Real contra teórico", difReal, false), cmp("Técnicos contra teórico", difTec, tec.estimado)] };
};

// #3338 — declarado (manual) contra real (ONT) y teórico, con la suma renglón por renglón. Solo formatea.
const INSIGNIAS = { dentro: { texto: "Dentro de margen", color: "positive" }, revisar: { texto: "Revisar", color: "warning" } };
export const resumenDeclarado = (d) => {
    const x = d?.declarado;
    if (!x) return null;
    const faltan = x.sin_dato ? `${x.sin_dato} sin dato` : null;
    return {
        cifras: [
            { clave: "real", titulo: "Real · ONT", valor: dbm(x.ont_dbm) },
            { clave: "teorico", titulo: "Teórico", valor: dbm(d.desglose?.teorico?.total_dbm) },
            { clave: "declarado", titulo: "Declarado · suma", valor: dbm(x.total_dbm), destacada: true },
        ],
        diferencia: x.diferencia_db == null ? "Sin dato" : `${x.diferencia_db > 0 ? "+" : ""}${Number(x.diferencia_db).toFixed(2)} dB`,
        insignia: INSIGNIAS[x.estado] ?? null,
        renglones: (x.renglones ?? []).map((r, i) => ({
            clave: `${r.clave}${i}`,
            concepto: r.concepto,
            sinDato: r.valor == null,
            valor: r.valor == null ? "sin dato" : r.unidad === "dBm" ? `${Number(r.valor).toFixed(2)} dBm` : db(r.valor),
            fuente: r.valor == null ? "No suma" : r.fuente,
        })),
        total: x.total_dbm == null ? "sin dato" : `${Number(x.total_dbm).toFixed(2)} dBm`,
        faltan,
    };
};

export const resumenFicha = (d) => {
    if (!d) return null;
    const estado = ESTADOS[d.semaforo] ?? { texto: "Sin datos suficientes", color: "grey", nivel: "gris", icono: "info" };
    const filas = filasEsperada(d);
    const peor = d.peor_cliente;
    const m = d.mejor_cliente;
    return {
        estado: { ...estado, texto: etiquetaEstado(d) },
        contexto: contextoFicha(d),
        mejorRx: m ? dbm(m.rx_dbm) : null,
        acometida: m ? db(m.acometida_db) : null,
        acometidaOrigen: m?.acometida_origen ?? null,
        salida: dbm(d.real_dbm),
        peorDato: peor && m ? `peor cliente ${dbm(peor.rx_dbm)}, ${n1(Math.abs(m.rx_dbm - peor.rx_dbm))} dB bajo el mejor` : null,
        esperada: dbm(d.esperada_dbm),
        real: dbm(d.real_dbm),
        diferencia: d.diferencia_db === null || d.diferencia_db === undefined ? null : `${d.diferencia_db > 0 ? "+" : ""}${Number(d.diferencia_db).toFixed(1)} dB`,
        olt: `${dbm(d.origen_olt?.dbm)} · ${ORIGEN_OLT[d.origen_olt?.origen] ?? d.origen_olt?.origen ?? ""}`,
        inicial: d.desglose?.potencia_inicial_dbm == null ? null : dbm(d.desglose.potencia_inicial_dbm),
        filas,
        tabla: tablaPotencia(d),
        total: filas.length ? db(d.desglose.total_db) : null,
        mejor: d.mejor_cliente
            ? `Cliente ${d.mejor_cliente.client_id}: Rx ${dbm(d.mejor_cliente.rx_dbm)} + acometida ${db(d.mejor_cliente.acometida_db)} (${d.mejor_cliente.acometida_origen})`
            : null,
        peor: peor ? `Cliente ${peor.client_id}: Rx ${dbm(peor.rx_dbm)}` : null,
        lectura: textoLectura(d.lectura),
        leyenda: leyenda(d.tolerancias_db),
        conLectura: d.clientes_con_lectura ?? 0,
        faltantes: (d.faltantes ?? []).map((f) => f.motivo),
        sinDatos: d.esperada_dbm == null && d.real_dbm == null,
    };
};

// #2835 (F3c) — leyenda del semáforo con las tolerancias del catálogo (desviacion_verde_db / desviacion_ambar_db).
export const leyenda = (t) => {
    if (!t || t.verde == null || t.ambar == null) return null;
    const n = (v) => Number(v).toFixed(1).replace(/\.0$/, "");
    return `En rango: hasta ${n(t.verde)} dB de diferencia · Atención: hasta ${n(t.ambar)} dB · Fuera de rango: más de ${n(t.ambar)} dB`;
};
