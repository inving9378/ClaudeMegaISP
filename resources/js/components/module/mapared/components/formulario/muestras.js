// Muestras de «Apariencia en el mapa» (diseño aprobado). La paleta completa queda en «Elegir otro color…».
export const COLORES_FONDO = [
    { hex: "#d9423e", nombre: "Rojo" }, { hex: "#b5322d", nombre: "Rojo oscuro" }, { hex: "#e8a54b", nombre: "Naranja" },
    { hex: "#5aad5e", nombre: "Verde" }, { hex: "#3f8a3f", nombre: "Verde oscuro" }, { hex: "#5bc0de", nombre: "Aqua" },
    { hex: "#8e5db8", nombre: "Morado" }, { hex: "#6f3f9c", nombre: "Morado oscuro" }, { hex: "#d63ac1", nombre: "Magenta" },
    { hex: "#808080", nombre: "Gris" }, { hex: "#1a1a1a", nombre: "Negro" },
];
export const COLORES_ICONO = [
    { hex: "#ffffff", nombre: "Blanco", clara: true }, { hex: "#d9dce3", nombre: "Gris claro", clara: true },
    { hex: "#f5e14a", nombre: "Amarillo", clara: true }, { hex: "#7ee07a", nombre: "Verde claro", clara: true },
    { hex: "#7fb3ff", nombre: "Azul claro" }, { hex: "#ff9ad5", nombre: "Rosa" }, { hex: "#14285a", nombre: "Azul marino" },
    { hex: "#1a1a1a", nombre: "Negro" },
];
// #2305 — muestras de las cajas: el mapa solo pinta los hex EXACTOS de la paleta de marcadores
// (helper/mapUtils.js → awesomeColors); cualquier otro cae al azul por defecto. El azul va primero.
export const COLORES_FONDO_CAJA = [
    { hex: "#5bc0de", nombre: "Azul" }, { hex: "#5f9ea0", nombre: "Azul grisáceo" }, { hex: "#5cb85c", nombre: "Verde" },
    { hex: "#3d8b3d", nombre: "Verde oscuro" }, { hex: "#f0ad4e", nombre: "Naranja" }, { hex: "#d93b3b", nombre: "Rojo" },
    { hex: "#b52b2b", nombre: "Rojo oscuro" }, { hex: "#d633c0", nombre: "Magenta" },
    { hex: "#ffffff", nombre: "Blanco", clara: true }, { hex: "#c0c0c0", nombre: "Gris claro", clara: true },
    { hex: "#808080", nombre: "Gris" }, { hex: "#000000", nombre: "Negro" },
];

export const igual = (a, b) => !!a && !!b && String(a).toLowerCase() === String(b).toLowerCase();
export const enMuestras = (lista, v) => lista.some((c) => igual(c.hex, v));
