<template>
  <!-- #1679 (E2 de #1677): cable negro de la entrada al site hasta la TRASERA del ODF, con corchete por troncal,
       resaltado/atenuado y detalle hilo por hilo. Solo dibujo: se alimenta de `troncales` (ejemplo genérico por
       defecto), no escribe en la base. La liga con datos reales es E3. -->
  <div class="cable-entrada-odf">
    <svg :width="ancho" :height="alto" :viewBox="`0 0 ${ancho} ${alto}`" class="ceo-svg">
      <!-- Capa de abajo: cables negros con borde fino claro, por detrás del equipo -->
      <g v-for="(t, i) in troncalesDib" :key="'c' + t.id" :opacity="atenuada(t.id) ? 0.25 : 1"
         class="ceo-cable" @mouseenter="activa = t.id" @mouseleave="activa = null" @click="fijada = fijada === t.id ? null : t.id">
        <path :d="t.trazo.d" class="ceo-borde" />
        <path :d="t.trazo.d" class="ceo-negro" />
        <path :d="t.trazo.dPunteado" class="ceo-borde" />
        <path :d="t.trazo.dPunteado" class="ceo-negro ceo-punteado" />
      </g>
      <!-- Equipo: franja TRASERA + filas -->
      <rect :x="odfX - franja" :y="odfY" :width="franja" :height="altoOdf" class="ceo-trasera" />
      <text :x="odfX - franja / 2" :y="odfY + altoOdf / 2" class="ceo-trasera-txt"
            :transform="`rotate(-90 ${odfX - franja / 2} ${odfY + altoOdf / 2})`">TRASERA</text>
      <rect :x="odfX" :y="odfY" :width="anchoOdf" :height="altoOdf" class="ceo-odf" />
      <g v-for="f in filasY.length" :key="'f' + f">
        <rect :x="odfX" :y="filasY[f - 1].top" :width="anchoOdf" :height="filasY[f - 1].bottom - filasY[f - 1].top"
              class="ceo-fila" :fill="tinteFila(f)" :opacity="atenuadaFila(f) ? 0.25 : 1" />
        <text :x="odfX + anchoOdf + 6" :y="(filasY[f - 1].top + filasY[f - 1].bottom) / 2 + 4" class="ceo-buffer">B{{ f }}</text>
      </g>
      <!-- Corchetes + etiqueta -->
      <g v-for="t in troncalesDib" :key="'k' + t.id" :opacity="atenuada(t.id) ? 0.25 : 1"
         @mouseenter="activa = t.id" @mouseleave="activa = null" @click="fijada = fijada === t.id ? null : t.id" class="ceo-cable">
        <template v-if="t.llave">
          <path :d="`M${xLlave},${t.llave.y1} q10,0 10,10 V${t.llave.y2 - 10} q0,10 -10,10`" fill="none" :stroke="t.color" stroke-width="2.5" />
          <text :x="xLlave + 16" :y="t.llave.yMedio + 4" :fill="t.color" class="ceo-etiqueta">{{ t.texto }}</text>
        </template>
      </g>
    </svg>

    <div v-for="(a, i) in avisos" :key="'a' + i" class="ceo-aviso" :class="'ceo-aviso--' + a.nivel">{{ a.texto }}</div>

    <table v-if="detalle.length" class="ceo-detalle">
      <caption>{{ detalleTitulo }}</caption>
      <thead><tr><th>Hilo</th><th>Color de fibra</th><th>Puerto del ODF</th></tr></thead>
      <tbody>
        <tr v-for="h in detalle" :key="h.hilo">
          <td>{{ h.hilo }}</td>
          <td><span v-if="h.color" class="ceo-chip" :style="{ background: h.color.hex }"></span>{{ h.color ? h.color.nombre : "—" }}</td>
          <td>{{ h.puerto }} <small>(B{{ h.fila }} · col. {{ h.columna }})</small></td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<script>
import { coloresFibra } from "../../../../../helpers/coloresFibra.js";
import {
  COLORES_TRONCAL, ODF_EJEMPLO, TRONCALES_EJEMPLO, avisosDePlan, detalleHilos, etiquetaTroncal,
  geometriaLlave, rangoDeTroncal, trazoCable,
} from "../../helper/entradasOdf.js";

export default {
  name: "CableEntradaOdf",
  props: {
    troncales: { type: Array, default: () => TRONCALES_EJEMPLO },
    odf: { type: Object, default: () => ODF_EJEMPLO }, // { columnas, filas, buffer }
    alto_fila: { type: Number, default: 20 },
  },
  data: () => ({ activa: null, fijada: null, franja: 22, odfX: 230, odfY: 10, anchoOdf: 220, xLlave: 500 }),
  computed: {
    ancho() { return 820; },
    alto() { return this.odfY * 2 + this.altoOdf; },
    altoOdf() { return this.odf.filas * this.alto_fila; },
    filasY() {
      return Array.from({ length: this.odf.filas }, (_, i) => ({ top: this.odfY + i * this.alto_fila, bottom: this.odfY + (i + 1) * this.alto_fila - 2 }));
    },
    resaltada() { return this.activa ?? this.fijada; },
    troncalesDib() {
      return this.troncales.map((t, i) => {
        const llave = geometriaLlave(t, this.filasY, this.odf.columnas);
        const entrada = { x: 10, y: this.odfY + this.altoOdf / 2 + (i - (this.troncales.length - 1) / 2) * 30 };
        return {
          ...t, llave, color: COLORES_TRONCAL[i % COLORES_TRONCAL.length],
          texto: etiquetaTroncal(t, { columnas: this.odf.columnas, buffer: this.odf.buffer }),
          trazo: llave ? trazoCable({ id: String(t.id), entrada, trasera: { x: this.odfX - this.franja, y: llave.yMedio }, llave }) : { d: "", dPunteado: "" },
        };
      });
    },
    avisos() { return avisosDePlan(this.troncales, { columnas: this.odf.columnas, filas: this.odf.filas }); },
    troncalMostrada() { return this.troncalesDib.find((t) => t.id === (this.resaltada ?? this.troncales[0]?.id)) ?? null; },
    detalle() {
      return this.troncalMostrada ? detalleHilos(this.troncalMostrada, { columnas: this.odf.columnas, colores: this.odf.buffer ? coloresFibra : null }) : [];
    },
    detalleTitulo() { return this.troncalMostrada ? `Detalle · ${this.troncalMostrada.etiqueta}` : ""; },
  },
  methods: {
    atenuada(id) { return this.resaltada !== null && this.resaltada !== id; },
    duenaDeFila(f) {
      return this.troncalesDib.find((t) => { const r = rangoDeTroncal(t, this.odf.columnas); return f >= r.filaDesde && f <= r.filaHasta; });
    },
    tinteFila(f) { const t = this.duenaDeFila(f); return t ? t.color + "55" : "#3a3a3a"; },
    atenuadaFila(f) { const t = this.duenaDeFila(f); return this.resaltada !== null && t && t.id !== this.resaltada; },
  },
};
</script>

<style scoped>
.ceo-borde { fill: none; stroke: #d8d8d8; stroke-width: 7; stroke-linejoin: round; }
.ceo-negro { fill: none; stroke: #111; stroke-width: 5; stroke-linejoin: round; }
.ceo-punteado { stroke-dasharray: 4 3; }
.ceo-cable { cursor: pointer; }
.ceo-trasera { fill: #1c1c1c; }
.ceo-trasera-txt { fill: #bbb; font-size: 10px; text-anchor: middle; letter-spacing: 2px; }
.ceo-odf { fill: #2a2a2a; }
.ceo-fila { stroke: #555; stroke-width: 0.5; }
.ceo-buffer { fill: #888; font-size: 10px; }
.ceo-etiqueta { font-size: 12px; font-weight: 600; }
.ceo-aviso { margin: 4px 0; padding: 4px 8px; border-radius: 4px; font-size: 12px; }
.ceo-aviso--rojo { background: #fdecea; color: #b71c1c; }
.ceo-aviso--ambar { background: #fff4e0; color: #8a5a00; }
.ceo-detalle { font-size: 12px; border-collapse: collapse; margin-top: 8px; }
.ceo-detalle caption { text-align: left; font-weight: 600; padding-bottom: 4px; }
.ceo-detalle th, .ceo-detalle td { padding: 2px 10px; border-bottom: 1px solid #ddd; text-align: left; }
.ceo-chip { display: inline-block; width: 10px; height: 10px; border-radius: 50%; margin-right: 6px; border: 1px solid #888; }
</style>
