// #2220 — punto único del tipo de conector (APC o UPC) de un puerto. Lógica PURA (sin Vue ni DOM), gemela de
// Support/TipoConector.php: tests/Unit/MapaRedTipoConectorTest.php. El dato es `conector_tipo` del puerto.

export const PULIDOS = [{ label: "APC (verde)", value: "apc" }, { label: "UPC (azul)", value: "upc" }];

/** #3056: forma + pulido, para el alta de equipos (SC cuadrado, LC estrecho). */
export const CONECTORES_ALTA = [
    { label: "SC/APC", value: "sc_apc" }, { label: "SC/UPC", value: "sc_upc" },
    { label: "LC/APC", value: "lc_apc" }, { label: "LC/UPC", value: "lc_upc" },
];

const EQUIPOS_DE_FIBRA = ["organizer", "odf", "splitter"];

/** ¿El puerto lleva fibra? Organizador, ODF y splitter completos; OLT salvo consola; en lo demás, solo SFP/PON. */
export const esOptico = (tipoEquipo, puerto = {}) => {
    if (EQUIPOS_DE_FIBRA.includes(tipoEquipo)) return true;
    if (puerto.type === "console") return false;
    return tipoEquipo === "olt" || !!puerto.transfer || /^\s*(SFP|QSFP|PON)/i.test(String(puerto.name ?? ""));
};

/** "apc" | "upc" | null (puerto que no es de fibra). Un puerto óptico sin dato es APC. */
export const pulidoDePuerto = (tipoEquipo, puerto = {}) => {
    if (!esOptico(tipoEquipo, puerto)) return null;
    return String(puerto.conector_tipo ?? "").toLowerCase().includes("upc") ? "upc" : "apc";
};

/** Tipo de un equipo completo: "apc", "upc", "mixto" o null si no tiene puertos ópticos. */
export const pulidoDeEquipo = (equipo) => {
    const tipos = new Set((equipo?.ports ?? []).map((p) => pulidoDePuerto(equipo.type, p)).filter(Boolean));
    return tipos.size > 1 ? "mixto" : [...tipos][0] ?? null;
};
