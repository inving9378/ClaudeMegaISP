// #4145: diálogo de confirmación al «Eliminar» desde la ventana emergente de una ruta.
// Puro (sin DOM) para poder probarlo con node:test.
export const opcionesConfirmarBorrado = (obj, titulo, target = "body") => {
    const esRuta = obj?.dialog === "route";
    const nombre = (obj?.name ?? "").toString().trim();
    return {
        title: esRuta && nombre ? `¿Eliminar la ruta «${nombre}»?` : "Confirmación!",
        text: esRuta ? "Esta acción quita la ruta del mapa." : `Seguro que deseas eliminar este(a) ${titulo}?`,
        icon: "question",
        showCancelButton: true,
        confirmButtonColor: esRuta ? "#d33" : "#3085d6",
        cancelButtonColor: esRuta ? "#1E88E5" : "#d33",
        confirmButtonText: esRuta ? "Eliminar" : "Si",
        cancelButtonText: esRuta ? "Cancelar" : "No",
        target,
    };
};

// Ejecuta el borrado solo si el diálogo se confirmó.
export const borrarSiConfirma = async (swal, opciones, borrar) => {
    const resultado = await swal.fire(opciones);
    if (!resultado?.isConfirmed) return false;
    await borrar();
    return true;
};
