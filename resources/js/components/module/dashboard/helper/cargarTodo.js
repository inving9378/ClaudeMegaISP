// Pide de nuevo tarjetas y bloques del Dashboard. Lo usan onMounted y el botón «Actualizar».
// `d` = { permiso(nombre)->bool, pedir{...}, poner{...} }. Sin recargar la página.
export function horaCorta(fecha = new Date()) {
    const p = (n) => String(n).padStart(2, "0");
    return `${p(fecha.getHours())}:${p(fecha.getMinutes())}`;
}

export async function cargarTodo(d) {
    const tareas = [
        d.cargarTarjetas(),
        d.cargarClientes(),
        d.cargarTickets(),
    ];
    if (d.permiso("dashboard_view_block_server_status")) tareas.push(d.cargarServidores());
    if (d.permiso("dashboard_view_block_finance")) tareas.push(d.cargarFinanzas(), d.cargarFacturacion());
    await Promise.all(tareas);
    return horaCorta();
}
