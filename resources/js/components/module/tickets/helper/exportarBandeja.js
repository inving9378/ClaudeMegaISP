import { cargarExcel } from "../../../../helpers/excel";

/**
 * #3852: baja el Excel de una bandeja de tickets ("abiertos" | "cerrados" | "reciclados").
 * Pide GET /tickets/exportar/{bandeja} (permiso ticket_export_*) y arma el .xlsx con cargarExcel().
 */
export const exportarBandeja = async (bandeja) => {
    const libreria = cargarExcel();
    libreria.catch(() => {});
    const { data } = await axios.get(`/tickets/exportar/${bandeja}`);
    const XLSX = await libreria;
    const hoja = XLSX.utils.aoa_to_sheet([data.encabezados, ...data.filas]);
    const libro = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(libro, hoja, "Tickets");
    XLSX.writeFile(libro, `tickets-${bandeja}.xlsx`);
};
