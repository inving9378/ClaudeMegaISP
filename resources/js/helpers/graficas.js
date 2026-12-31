/**
 * Gráficas (ApexCharts 7 + vue3-apexcharts) bajo demanda (#3431).
 *
 * Antes iban en app.js con `app.use(VueApexCharts)` y las bajaba cada página: 937 KB (266 KB comprimidos),
 * aunque solo unas 20 pantallas pintan gráficas. Ahora `<apexchart>` sigue siendo global (app.js lo registra
 * con este componente) y la librería sale a un archivo propio, `js/modulos/graficas.<huella>.js`, que el
 * navegador baja la primera vez que una pantalla pinta una gráfica. Un componente que la registre por su cuenta
 * usa este mismo `Apexchart`, nunca `import ... from "vue3-apexcharts"`: eso metería otra copia en su módulo.
 */
import { diferido } from "../registro/diferido";

export const Apexchart = diferido(() => import(/* webpackChunkName: "graficas" */ "./graficasCarga"));
