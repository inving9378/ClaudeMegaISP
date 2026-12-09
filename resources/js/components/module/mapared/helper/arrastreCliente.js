// #2324 — cliente de la bandeja inferior que se está arrastrando hacia un puerto del splitter (null = ninguno).
// Lo pone DropOut.vue y lo leen los puertos de SplitterBandera.vue.
import { ref } from "vue";

export const clienteArrastrado = ref(null);
