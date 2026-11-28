<template>
  <!-- #2205 — grafo en SVG propio. La flecha apunta a lo que se necesita; la columna 0 no necesita nada. -->
  <div>
    <p class="small cd-muted mb-2">
      La flecha va hacia lo que se necesita. Línea continua: confirmada; discontinua: por confirmar;
      gruesa con ⛔: bloqueo pendiente. En cada caja se indica si está bloqueado o en un ciclo.
    </p>
    <div class="cd-grafo">
      <svg :width="dibujo.ancho" :height="dibujo.alto" role="group" aria-label="Grafo de dependencias entre componentes">
        <defs>
          <marker id="cd-flecha" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse" markerUnits="userSpaceOnUse">
            <path d="M0 0 L10 5 L0 10 z" class="cd-punta" />
          </marker>
        </defs>
        <g v-for="e in dibujo.aristas" :key="e.clave">
          <path :d="e.d" class="cd-arista" :class="{ 'cd-hipotetica': e.hipotetica, 'cd-bloqueo': e.bloqueo }" marker-end="url(#cd-flecha)">
            <title>{{ e.titulo }}</title>
          </path>
          <text v-if="e.bloqueo" :x="e.mx" :y="e.my" class="cd-marca" text-anchor="middle">⛔</text>
        </g>
        <g v-for="n in dibujo.nodos" :key="n.id" class="cd-nodo" tabindex="0" role="button"
           :aria-label="`${n.nombre}. ${n.nota}. Abrir expediente`" @click="$emit('abrir', n.id)" @keydown.enter="$emit('abrir', n.id)">
          <rect :x="n.x" :y="n.y" :width="ANCHO" :height="ALTO" rx="8" :class="{ 'cd-en-ciclo': n.ciclo }" />
          <text :x="n.x + 10" :y="n.y + 18" class="cd-nombre">{{ n.corto }}</text>
          <text :x="n.x + 10" :y="n.y + 35" class="cd-nota">{{ n.nota }}</text>
          <title>{{ n.nombre }} — {{ n.nota }}</title>
        </g>
      </svg>
    </div>
  </div>
</template>

<script>
import { computed } from "vue";

const ANCHO = 190;
const ALTO = 46;
const PASO_X = 280;
const PASO_Y = 66;
const MARGEN = 16;

export default {
    name: "ControlGrafo",
    props: {
        // [{ de, a, hipotetica, bloqueo, titulo }]: una por par de componentes.
        aristas: { type: Array, required: true },
        // id => columna (la calcula el servidor).
        capas: { type: [Object, Array], required: true },
        nombres: { type: Object, required: true },
        enCiclo: { type: Object, required: true },
    },
    emits: ["abrir"],
    setup(props) {
        const dibujo = computed(() => {
            const ids = [...new Set(props.aristas.flatMap((e) => [e.de, e.a]))];
            const bloqueados = new Set(props.aristas.filter((e) => e.bloqueo).map((e) => e.de));
            const nombre = (id) => props.nombres[id] || `Componente ${id}`;
            ids.sort((x, y) => nombre(x).localeCompare(nombre(y), "es") || x - y);

            // Al enfocar un componente quedan columnas vacías: se compactan.
            const columnas = [...new Set(ids.map((id) => props.capas[id] || 0))].sort((x, y) => x - y);
            const usadas = columnas.map(() => 0);
            const posicion = {};
            const nodos = ids.map((id) => {
                const c = columnas.indexOf(props.capas[id] || 0);
                const n = nombre(id);
                const ciclo = !!props.enCiclo[id];
                const marcas = [ciclo ? "⟳ en ciclo" : "", bloqueados.has(id) ? "⛔ bloqueado" : ""].filter(Boolean);
                posicion[id] = { x: MARGEN + c * PASO_X, y: MARGEN + usadas[c]++ * PASO_Y };

                return {
                    id, nombre: n, ciclo, ...posicion[id],
                    corto: n.length > 24 ? `${n.slice(0, 23)}…` : n,
                    nota: marcas.join(" · ") || "sin bloqueo registrado",
                };
            });

            const aristas = props.aristas.map((e) => {
                const o = posicion[e.de];
                const d = posicion[e.a];
                const y1 = o.y + ALTO / 2;
                const y2 = d.y + ALTO / 2;
                let x1 = o.x;
                let x2 = d.x + ANCHO;
                let c1 = x1 - 50;
                let c2 = x2 + 50;
                if (o.x <= d.x) { // misma columna (ciclo): la curva sale y entra por la derecha
                    x1 = o.x + ANCHO;
                    c1 = x1 + 60;
                    c2 = x2 + 60;
                }
                // La separación vertical distingue la ida y la vuelta de un ciclo de dos.
                const salto = e.de > e.a ? 7 : -7;

                return {
                    ...e, clave: `${e.de}|${e.a}`,
                    d: `M ${x1} ${y1 + salto} C ${c1} ${y1 + salto}, ${c2} ${y2 + salto}, ${x2} ${y2 + salto}`,
                    mx: (x1 + 3 * c1 + 3 * c2 + x2) / 8, my: (y1 + y2) / 2 + salto + 4,
                };
            });

            return {
                nodos, aristas,
                ancho: MARGEN * 2 + Math.max(0, columnas.length - 1) * PASO_X + ANCHO + 60,
                alto: MARGEN * 2 + Math.max(1, ...usadas) * PASO_Y,
            };
        });

        return { dibujo, ANCHO, ALTO };
    },
};
</script>

<style>
.cd-wrap .cd-grafo { overflow: auto; max-height: 70vh; border: 1px solid var(--cd-line); border-radius: 8px; }
.cd-wrap .cd-arista { fill: none; stroke: var(--cd-muted); stroke-width: 1.4; }
.cd-wrap .cd-arista.cd-hipotetica { stroke-dasharray: 6 4; }
.cd-wrap .cd-arista.cd-bloqueo { stroke: #dc2626; stroke-width: 2.8; }
.cd-wrap .cd-punta { fill: var(--cd-muted); }
.cd-wrap .cd-marca { font-size: 12px; }
.cd-wrap .cd-nodo { cursor: pointer; }
.cd-wrap .cd-nodo rect { fill: var(--cd-surface); stroke: var(--cd-muted); stroke-width: 1; }
.cd-wrap .cd-nodo rect.cd-en-ciclo { stroke: #d97706; stroke-width: 2.5; }
.cd-wrap .cd-nodo:hover rect, .cd-wrap .cd-nodo:focus-visible rect { stroke: #2563eb; stroke-width: 2.5; }
.cd-wrap .cd-nombre { fill: var(--cd-ink); font-size: 13px; font-weight: 600; }
.cd-wrap .cd-nota { fill: var(--cd-muted); font-size: 11px; }
</style>
