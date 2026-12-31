// Lo que baja el archivo de gráficas (#3431). El orden de los import es el orden en que se ejecutan:
// apexSvgAntes deja window.SVG vacío justo antes de ApexCharts 7 (ver apexSvgCompat.js).
import { svgPrevio } from "./apexSvgAntes";
import VueApexCharts from "vue3-apexcharts";
import { protegerSvg } from "./apexSvgCompat";

protegerSvg(svgPrevio);

export default VueApexCharts;
