/**
 * 7-dic-2026: buscador de la ventana de permisos de un rol.
 *
 * Encuentra un permiso por lo que dice su etiqueta, su descripción, su módulo, su grupo o su nombre técnico:
 * - sin importar acentos ni mayúsculas;
 * - por inicio de palabra: «modif» ya encuentra «modificar»;
 * - todas las palabras escritas deben aparecer: «modificar colaborador» deja solo los de colaboradores;
 * - con sinónimos de las acciones: «modificar» también encuentra «Editar …» y «Actualizar …», porque las
 *   etiquetas no usan siempre la misma palabra (en el catálogo de dev, 103 dicen «Editar» y 18 «Modificar»).
 *
 * Sin dependencias de Vue, para probarlo con `node --test tests/js/buscarPermisos.test.mjs`.
 */

export const normalizar = (texto) =>
    String(texto ?? "")
        .normalize("NFD")
        .replace(/[̀-ͯ]/g, "")
        .toLowerCase();

const palabrasDe = (texto) => normalizar(texto).split(/[^a-z0-9]+/).filter(Boolean);

/**
 * Grupos de palabras equivalentes. Incluyen el inglés de los nombres técnicos (`client_edit_client`).
 * Un sinónimo corto (3 letras o menos) solo cuenta como palabra completa, para que «crear» no traiga los
 * `additional_fields_*` por «add» ni «consultar» traiga «verificar» por «ver».
 */
export const SINONIMOS = [
    ["editar", "edita", "edicion", "modificar", "modifica", "modificacion", "actualizar", "actualiza", "cambiar", "cambia", "edit", "update"],
    ["eliminar", "elimina", "eliminacion", "borrar", "borra", "quitar", "delete", "remove"],
    ["crear", "crea", "creacion", "agregar", "agrega", "anadir", "alta", "altas", "nuevo", "nueva", "registrar", "add", "create"],
    ["ver", "consultar", "consulta", "mostrar", "listar", "listado", "view", "show"],
    ["exportar", "exporta", "descargar", "descarga", "export", "download"],
    ["importar", "importa", "cargar", "subir", "import", "upload"],
    ["imprimir", "print"],
    ["enviar", "envia", "mandar", "send"],
    ["asignar", "asigna", "assign"],
    ["aprobar", "autorizar", "validar", "approve"],
    ["administrar", "gestionar", "manage"],
    ["orden", "ordenes", "tarea", "tareas", "task", "tasks"],
    ["colaborador", "colaboradores", "empleado", "empleados"],
    ["cliente", "clientes", "client"],
    ["factura", "facturas", "invoice"],
    ["pago", "pagos", "payment", "payments"],
];

// Lo escrito se expande con su grupo cuando ya tiene 4 letras y es el inicio de alguna palabra del grupo
// («edit» → editar, modificar, actualizar…). Con menos letras solo cuenta lo escrito.
const alternativas = (palabra) => {
    const alts = [{ texto: palabra, exacta: false, sinonimo: false }];
    if (palabra.length < 4) return alts;
    for (const grupo of SINONIMOS) {
        if (!grupo.some((s) => s.startsWith(palabra))) continue;
        for (const s of grupo) {
            if (s === palabra) continue;
            alts.push({ texto: s, exacta: s.length <= 3, sinonimo: true });
        }
    }
    return alts;
};

const coincide = (palabraTexto, alt) =>
    alt.exacta ? palabraTexto === alt.texto : palabraTexto.startsWith(alt.texto);

/** Qué tan bien una palabra buscada cae en una lista de palabras: 0 = literal, 1 = sinónimo, null = no está. */
const nivel = (palabrasTexto, alts) => {
    let mejor = null;
    for (const alt of alts) {
        if (palabrasTexto.some((p) => coincide(p, alt))) {
            const n = alt.sinonimo ? 1 : 0;
            if (mejor === null || n < mejor) mejor = n;
            if (mejor === 0) break;
        }
    }
    return mejor;
};

/** Las palabras de lo escrito, ya normalizadas y sin repetir. */
export const palabrasDeConsulta = (consulta) => [...new Set(palabrasDe(consulta))];

/** Los sinónimos que se usaron para lo escrito, para decirlo debajo del buscador. */
export const sinonimosUsados = (consulta) => {
    const usados = new Set();
    for (const palabra of palabrasDeConsulta(consulta)) {
        alternativas(palabra).filter((a) => a.sinonimo && a.texto.length > 3).forEach((a) => usados.add(a.texto));
    }
    return [...usados];
};

// 8-dic-2026: para decirlo debajo del buscador, sin los nombres técnicos en inglés ni las formas repetidas
// («edita» si ya está «editar») y con sus acentos.
const INGLES = new Set(SINONIMOS.flatMap((g) => g).filter((s) => /^(edit|update|delete|remove|create|view|show|export|download|import|upload|print|send|assign|approve|manage|task|tasks|client|invoice|payment|payments)$/.test(s)));
const CON_ACENTO = {
    edicion: "edición",
    modificacion: "modificación",
    eliminacion: "eliminación",
    creacion: "creación",
    anadir: "añadir",
    envia: "envía",
    ordenes: "órdenes",
};

/** Los sinónimos para mostrar: en español, con acentos y sin formas que repiten otra de la lista. */
export const sinonimosParaMostrar = (consulta) => {
    const usados = sinonimosUsados(consulta).filter((s) => !INGLES.has(s));
    return usados
        .filter((s) => !usados.some((otra) => otra !== s && otra.startsWith(s)))
        .map((s) => CON_ACENTO[s] || s);
};

/**
 * Parte la etiqueta en trozos y marca las palabras que coinciden con lo buscado, para resaltarlas.
 * Devuelve [{ texto, marca }].
 */
export const resaltar = (etiqueta, consulta) => {
    const altsPorPalabra = palabrasDeConsulta(consulta).map(alternativas);
    const trozos = [];
    for (const parte of String(etiqueta ?? "").split(/([\p{L}\p{N}]+)/u)) {
        if (!parte) continue;
        const normal = normalizar(parte);
        const marca = /[\p{L}\p{N}]/u.test(parte) && altsPorPalabra.some((alts) => alts.some((a) => coincide(normal, a)));
        const ultimo = trozos[trozos.length - 1];
        if (ultimo && ultimo.marca === marca) ultimo.texto += parte;
        else trozos.push({ texto: parte, marca });
    }
    return trozos;
};

/**
 * Prepara el índice una vez y devuelve la función de búsqueda.
 *
 * `entradas`: [{ field, label, description?, modulo?, grupo?, ... }] — se devuelven tal cual en los resultados.
 * La búsqueda devuelve las entradas que tienen todas las palabras escritas, primero las que las tienen en su
 * etiqueta y sin sinónimos, luego por módulo y etiqueta.
 */
export const crearBuscador = (entradas) => {
    const indice = entradas.map((entrada) => ({
        entrada,
        etiqueta: palabrasDe(entrada.label),
        resto: palabrasDe([entrada.description, entrada.field, entrada.modulo, entrada.grupo, entrada.alias].filter(Boolean).join(" ")),
    }));

    return (consulta, { minimo = 2 } = {}) => {
        const palabras = palabrasDeConsulta(consulta);
        if (!palabras.length || palabras.join("").length < minimo) return [];
        const altsPorPalabra = palabras.map(alternativas);

        const resultados = [];
        for (const item of indice) {
            let puntaje = 0;
            let todas = true;
            for (const alts of altsPorPalabra) {
                const enEtiqueta = nivel(item.etiqueta, alts);
                if (enEtiqueta !== null) {
                    puntaje += enEtiqueta;
                    continue;
                }
                const enResto = nivel(item.resto, alts);
                if (enResto === null) {
                    todas = false;
                    break;
                }
                puntaje += 2 + enResto;
            }
            if (todas) resultados.push({ entrada: item.entrada, puntaje });
        }

        return resultados.sort(
            (a, b) =>
                a.puntaje - b.puntaje ||
                String(a.entrada.modulo ?? "").localeCompare(String(b.entrada.modulo ?? ""), "es") ||
                String(a.entrada.label ?? "").localeCompare(String(b.entrada.label ?? ""), "es")
        );
    };
};
