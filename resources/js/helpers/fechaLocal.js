// Fecha del calendario de quien usa la pantalla, en YYYY-MM-DD. `toISOString()` la da en hora universal: en México,
// después de las 6 de la tarde ya dice mañana.
const dos = (n) => String(n).padStart(2, "0");

export const fechaLocal = (d = new Date()) => `${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())}`;

/** Lunes y domingo de la semana de esa fecha (el domingo cierra la semana, no abre la siguiente). */
export const semanaLocal = (d = new Date()) => {
    const lunes = new Date(d.getFullYear(), d.getMonth(), d.getDate() - ((d.getDay() + 6) % 7));
    const domingo = new Date(lunes.getFullYear(), lunes.getMonth(), lunes.getDate() + 6);
    return { desde: fechaLocal(lunes), hasta: fechaLocal(domingo) };
};
