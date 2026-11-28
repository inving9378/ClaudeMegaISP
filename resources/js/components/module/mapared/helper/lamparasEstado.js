// #1368: estado en sesión (solo memoria del navegador) de los puertos PON con lámpara encendida.
// id de puerto -> color. Lo escribe LeafletMapRed y lo leen los botones de OltComponent.
import { reactive } from "vue";

export const lamparasPuerto = reactive({});
export const TOPE_LAMPARAS = 8;
