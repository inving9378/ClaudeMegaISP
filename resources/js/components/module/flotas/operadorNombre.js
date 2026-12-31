// Nombre del operador de una asignación: primero el escrito a mano (portal, user_id null), luego el usuario del sistema.
export const nombreOperador = (a) => a?.operator_name || a?.operator?.name || null;
