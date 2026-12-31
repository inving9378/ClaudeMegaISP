/**
 * Campos de formulario que traen una librería pesada (#3434). Bajan la primera vez que un formulario los
 * pinta, no con app.js: ComponentFormDefault va en el núcleo (lo jala Datatable), así que importarlos fijo
 * metía en cada página el calendario (@vuepic/vue-datepicker), el mapa (Leaflet + buscador de direcciones)
 * y el selector de color, unos 107 KB comprimidos, aunque la página no tuviera ninguno.
 *
 * Quien use uno de estos campos lo importa de aquí, nunca el .vue directo: así todos comparten el mismo
 * archivo (js/modulos/campos-fecha|campo-mapa|campo-color.<huella>.js) en lugar de copiarlo en su módulo.
 * Cada .vue sigue importando su CSS.
 */
import { diferido } from "../registro/diferido";

const campo = (cargar) => diferido(cargar, { enLinea: true });

export const InputVuePickerSingle = campo(() => import(/* webpackChunkName: "campos-fecha" */ "./InputVuePickerSingle.vue"));
export const InputVuePickerMultiple = campo(() => import(/* webpackChunkName: "campos-fecha" */ "./InputVuePickerMultiple.vue"));
export const InputVueHourPicker = campo(() => import(/* webpackChunkName: "campos-fecha" */ "./InputVueHourPicker.vue"));
export const InputModalWithGoogleMapForm = campo(() => import(/* webpackChunkName: "campo-mapa" */ "./InputModalWithGoogleMapForm.vue"));
export const QColorPicker = campo(() => import(/* webpackChunkName: "campo-color" */ "./QColorPicker.vue"));
