// #1986 — U libres de los racks a escala (funciones puras, sin imports: se prueban con Node).
export const U_DEFECTO = 42;

/** «N U libres de 42» bajo cada rack. */
export const textoULibres = (usadas, capacidadU) => {
    const cap = Number(capacidadU) || U_DEFECTO;
    return `${Math.max(0, cap - (Number(usadas) || 0))} U libres de ${cap}`;
};
