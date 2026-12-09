// #2605 — «Factura o nota» de Registrar ingreso: un archivo PDF, JPG o PNG de hasta 10 MB.
// Esta revisión solo ahorra la subida; el servidor vuelve a validar el tipo REAL del archivo.
export const ADJUNTO_MAX_BYTES = 10 * 1024 * 1024;
export const ADJUNTO_ACCEPT = "application/pdf,image/jpeg,image/png,.pdf,.jpg,.jpeg,.png";

const TIPOS = ["application/pdf", "image/jpeg", "image/png"];
const EXTENSIONES = ["pdf", "jpg", "jpeg", "png"];

export function errorAdjunto(archivo) {
    if (!archivo) return "";
    const ext = String(archivo.name || "").split(".").pop().toLowerCase();
    const tipoOk = archivo.type ? TIPOS.includes(archivo.type) : EXTENSIONES.includes(ext);
    if (!tipoOk) return "El archivo debe ser PDF, JPG o PNG.";
    if (archivo.size > ADJUNTO_MAX_BYTES) return "El archivo pasa de 10 MB.";
    return "";
}

export function esPdf(mime, nombre = "") {
    return mime === "application/pdf" || /\.pdf$/i.test(nombre);
}

export function iconoAdjunto(mime, nombre = "") {
    return esPdf(mime, nombre) ? "far fa-file-pdf" : "far fa-file-image";
}

export function tamanoKb(bytes) {
    return Math.max(1, Math.round((Number(bytes) || 0) / 1024)).toLocaleString("es-MX") + " KB";
}
