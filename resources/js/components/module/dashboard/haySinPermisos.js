// Decide si el usuario no tiene NINGÚN permiso del dashboard (para mostrar el aviso en vez de una pantalla en blanco).
// `permisos` es el objeto que devuelve allViewHasPermission() (claves = nombre del permiso).
export function haySinPermisosDashboard(permisos) {
    const p = permisos || {};
    if (Object.prototype.hasOwnProperty.call(p, "super-administrator")) return false;
    return !Object.keys(p).some((k) => k.startsWith("dashboard_view_"));
}
