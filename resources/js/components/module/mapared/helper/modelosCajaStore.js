// #3229 — catálogo de modelos de caja compartido entre el mapa, el selector y su ventana de administración.
import { ref } from "vue";
import { ponerModelos } from "./modeloCaja";

export const modelos = ref([]);
export const iconosDeCaja = ref([]);
let peticion = null;

const aplicar = (data) => {
    modelos.value = ponerModelos(data.modelos);
    if (data.iconos) iconosDeCaja.value = data.iconos;
};

/** `forzar` vuelve a pedirlo (con `usos`, cuántas cajas usa cada uno). Sin permiso o sin red queda vacío. */
export const cargarModelos = ({ forzar = false, usos = false } = {}) => {
    if (!peticion || forzar) {
        peticion = axios
            .get("/mapa-red/api/modelos-caja", { params: usos ? { usos: 1 } : {} })
            .then(({ data }) => aplicar(data))
            .catch(() => (peticion = null));
    }
    return peticion;
};
