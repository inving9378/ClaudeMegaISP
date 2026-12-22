/**
 * Apps flotantes (fuera de #init-vue): cada una en su archivo; se descargan después de pintar la pantalla.
 */
import { defineAsyncComponent } from "vue";

export const HelpFloat = defineAsyncComponent(() => import(/* webpackChunkName: "ayuda" */ "../components/ayuda/HelpFloat.vue"));
export const IaChatFloat = defineAsyncComponent(() => import(/* webpackChunkName: "asistente" */ "../components/ia/IaChatFloat.vue"));
export const JarvisBurbuja = defineAsyncComponent(() => import(/* webpackChunkName: "jarvis" */ "../components/jarvis/JarvisBurbuja.vue"));
export const MegaVozTelefono = defineAsyncComponent(() => import(/* webpackChunkName: "telefono" */ "../components/megavoz/MegaVozTelefono.vue"));
