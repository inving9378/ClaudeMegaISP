// «A quién se le llama» de Campañas/Blaster (27-nov): estados del cliente, distrito, zona y caja de su
// nomenclatura (D1Z54C7, en cascada desde el 18-dic) y la deuda. Lo comparten el alta, la revisión y el detalle.

export const ESTADOS_CLIENTE = { Activo: 'Activos', Bloqueado: 'Bloqueados', Inactivo: 'Inactivos' };
// Lo que se lee de una campaña guardada sin estados (de antes del 27-nov). Igual que el servidor.
export const ESTADOS_POR_OMISION = ['Activo', 'Bloqueado'];
// Una campaña nueva abre sin filtros (18-dic, pedido de Irving): todos los estados, deban o no.
export const ESTADOS_NUEVA = Object.keys(ESTADOS_CLIENTE);

// La deuda (18-dic): «deben» = `solo_deudores` de la campaña; «no deben» = `audiencia.no_deben`.
// Con los mismos días son complementarias: entre las dos está todo el que entra.
export const DEUDAS = { todos: 'Todos', deben: 'Los que deben', no_deben: 'Los que no deben' };
export function deudaDe(soloDeudores, noDeben) {
    return soloDeudores ? 'deben' : (noDeben ? 'no_deben' : 'todos');
}
// «solo los que deben (1 día o más)» · «solo los que no deben (ninguna factura vencida hace 1 día o más)»
// · '' (a todos)
export function textoDeuda(soloDeudores, noDeben, dias) {
    const deuda = deudaDe(soloDeudores, noDeben);
    if (deuda === 'todos') return '';
    const d = Number(dias || 0);
    const cuanto = `${d} ${d === 1 ? 'día' : 'días'} o más`;
    if (deuda === 'deben') return d > 0 ? `solo los que deben (${cuanto})` : 'solo los que deben';
    return d > 0 ? `solo los que no deben (ninguna factura vencida hace ${cuanto})` : 'solo los que no deben';
}

// A qué número se le llama (6-dic). Igual que AudienciaCampana::NUMEROS y ::numerosALlamar del servidor:
// sin el elegido, el otro; «los dos» con uno solo, ese.
export const NUMEROS = { telefono: 'Teléfono', telefono2: 'Teléfono 2', ambos: 'Los dos' };
export function numerosALlamar(t1, t2, eleccion) {
    const e = NUMEROS[eleccion] ? eleccion : 'telefono';
    const lista = e === 'telefono2' ? [t2 || t1] : (e === 'ambos' ? [t1, t2] : [t1 || t2]);
    return lista.filter((t, i) => t && lista.indexOf(t) === i);
}

export function filtrosDe(campana) {
    const a = (campana && campana.audiencia) || {};
    const estados = Array.isArray(a.estados) ? a.estados.filter(e => e in ESTADOS_CLIENTE) : [...ESTADOS_POR_OMISION];
    // Las guardadas antes del 18-dic no tienen distrito: sale de su zona.
    const deZona = leerClave(a.zona);
    const distrito = a.distrito || (deZona ? `D${deZona.d}` : null);
    return { estados, distrito, zona: a.zona || null, caja: a.caja || null, no_deben: !!a.no_deben };
}

// Lo que solo se puede leer con «Solo los que deben» (se cambia por los datos de cada cliente).
const VARIABLES = ['{nombre}', '{saldo}', '{fecha}', '{numero_cliente}'];
export const tieneVariables = texto => VARIABLES.some(v => String(texto || '').includes(v));

// «D1Z54C7» → { d: 1, l: 'Z', z: 54, c: 7 }. W = zona de WiFi (otra zona aunque tenga el mismo número).
export function leerClave(clave) {
    const m = /^D(\d+)([ZW])(\d+)(?:C(\d+))?$/.exec(String(clave || ''));
    return m ? { d: +m[1], l: m[2], z: +m[3], c: m[4] != null ? +m[4] : null } : null;
}

// «D1» → «Distrito 1».
export function nombreDistrito(clave) {
    const m = /^D(\d+)$/.exec(String(clave || ''));
    return m ? `Distrito ${+m[1]}` : '';
}

// El número de zona se repite en cada distrito (Z1 está en D1, D2 y D21): suelta, la zona va con su
// distrito. Sin él solo donde el distrito ya está dicho al lado (el selector, el resumen).
export function nombreZona(clave, conDistrito = true) {
    const k = leerClave(clave);
    if (!k) return '';
    const nombre = k.l === 'W' ? `WiFi ${k.z}` : `Zona ${k.z}`;
    return conDistrito ? `${nombre} · D${k.d}` : nombre;
}

export function nombreCaja(clave) {
    const k = leerClave(clave);
    return k && k.c != null ? `Caja ${k.c}` : '';
}

function lista(palabras) {
    if (palabras.length <= 1) return palabras.join('');
    return `${palabras.slice(0, -1).join(', ')} y ${palabras[palabras.length - 1]}`;
}

// «Activos y Bloqueados · Distrito 1 · Zona 54 · Caja 7 · solo los que deben (1 día o más)»
// La deuda «no deben» viaja en los filtros (`no_deben`), como en el servidor. La zona ya va con su
// distrito al lado: no se repite el «· D1».
export function resumenAudiencia(filtros, soloDeudores, dias) {
    const f = filtros || {};
    const estados = (f.estados || []).map(e => ESTADOS_CLIENTE[e]).filter(Boolean);
    const partes = [estados.length ? lista(estados) : 'Ningún estado'];
    const zona = leerClave(f.zona);
    const distrito = f.distrito || (zona ? `D${zona.d}` : null);
    partes.push(distrito ? nombreDistrito(distrito) : 'todos los distritos');
    if (f.zona) partes.push(nombreZona(f.zona, false));
    if (f.caja) partes.push(nombreCaja(f.caja));
    const deuda = textoDeuda(soloDeudores, f.no_deben, dias);
    if (deuda) partes.push(deuda);
    return partes.join(' · ');
}
