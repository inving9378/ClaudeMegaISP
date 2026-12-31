import { ref, watch } from "vue";
import { colorDeCampo, estiloDeColor } from "./colores.js";

export const tableShow = ref("one");

watch(tableShow, () => {
    if (tableShow.value == 'two') {
        $(".datatable_base").addClass("d-none");
        $(".task_grid_table").removeClass("d-none");
    } else {
        $(".datatable_base").removeClass("d-none");
        $(".task_grid_table").addClass("d-none");
    }
});


export const updateColorField = (value, field) => {
    if (value != undefined && value != "") {
        // Obtener el valor real (puede ser un Proxy)
        const actualValue = value.value || value;

        // Verificar si existe la configuración de colores
        const colores = colorDeCampo(field, actualValue);
        if (colores) {
            const { background, color } = colores;

            // Buscar los selects por name
            const selects = document.getElementsByName(field);

            for (let select of selects) {
                // Encontrar el contenedor principal que tiene los estilos
                const divContainer = select.closest('.choices__inner');
                if (divContainer) {
                    // Aplicar estilos con !important
                    divContainer.style.cssText += estiloDeColor(colores);
                }
            }
        } else {
            console.warn(`No hay colores definidos para ${field} = ${actualValue}`);
        }
    }
};
