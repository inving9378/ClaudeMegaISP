// #2332 — lógica pura de la sección «Nomenclatura de puertos» de la ficha de la caja. Sin Vue ni red.

const CAMPOS = ["distrito", "zona", "caja"];

// Lo que se manda y lo que se copia al objeto del mapa: números; lo vacío va en null.
export const camposDeNomenclatura = (f) =>
    Object.fromEntries(CAMPOS.map((c) => [c, f?.[c] === null || f?.[c] === undefined || f?.[c] === "" ? null : Number(f[c])]));

// Texto de la propuesta que todavía llenaría algún campo vacío («D1 Z2 C3»); "" si no hay nada que proponer.
export const propuestaPendiente = (f, propuesta) => {
    if (!propuesta || !CAMPOS.some((c) => !f?.[c] && propuesta[c])) return "";
    const prefijos = { distrito: "D", zona: "Z", caja: "C" };
    return CAMPOS.filter((c) => propuesta[c]).map((c) => `${prefijos[c]}${propuesta[c]}`).join(" ");
};
