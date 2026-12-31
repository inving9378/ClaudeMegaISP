// Funciones puras de colores de tareas (extraídas de helper.js, #4071).
/* TODO Si se Cambia aqui Cambiarlo en el Modelo Task.php */
export const TASK_COLOR = {
    priority: {
        Alta: {
            background: "red",
            color: "white",
        },
        Media: {
            background: "yellow",
            color: "black",
        },
        Baja: {
            background: "blue",
            color: "white",
        },
    },
    status: {
        ToDo: {
            background: "blue",
            color: "white",
        },
        InProgress: {
            background: "yellow",
            color: "black",
        },
        Done: {
            background: "green",
            color: "white",
        },
        Archivado: {
            background: "gray",
            color: "white",
        },
        PostponedByClient: {
            background: "red",
            color: "white",
        },
    },
};


// Colores {background, color} de un valor de prioridad/estado, o null si no hay.
export const colorDeCampo = (field, valor) => (TASK_COLOR[field] && TASK_COLOR[field][valor]) || null;

// CSS que se anexa al contenedor del select.
export const estiloDeColor = ({ background, color }) => `
                        background-color: ${background || ""} !important;
                        color: ${color || "black"} !important;
                    `;
