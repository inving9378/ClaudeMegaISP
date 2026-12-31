// Duplicar un plan (#3693): el formulario de alta se precarga con los datos del plan cargado desde
// /editar/{id}; no hay endpoint nuevo, el usuario guarda con el alta normal.
export const SUFIJO_COPIA = " (copia)";

// Plan editado → plan "duplicado": mismo contenido, título con sufijo, sin id propio.
export function prepararDuplicado(datos) {
    if (!datos) return datos;
    const titulo = datos.title == null ? "" : String(datos.title);
    if (titulo !== "" && !titulo.endsWith(SUFIJO_COPIA)) {
        datos.title = titulo + SUFIJO_COPIA;
    }
    if ("id" in datos) datos.id = null;
    return datos;
}

// Un duplicado se guarda como alta: acción "add" y sin id.
export const accionPlan = (action, duplicar) => (duplicar ? "add" : action);
export const idPlan = (id, duplicar) => (duplicar ? null : id);
