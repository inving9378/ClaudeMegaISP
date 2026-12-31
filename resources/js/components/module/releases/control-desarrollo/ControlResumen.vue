<template>
  <!-- #2203 — resumen ejecutivo: cada cifra abre la matriz con el mismo filtro con el que se contó. -->
  <div>
    <p v-if="cargando && !datos" class="small cd-muted">Cargando…</p>
    <p v-else-if="error" class="text-danger small">
      <i class="bi bi-exclamation-triangle me-1"></i>{{ error }}
      <button type="button" class="btn btn-sm btn-link" @click="cargar">Reintentar</button>
    </p>
    <p v-else-if="datos.inventario_vacio" class="cd-caja small cd-muted">
      {{ SIN_INFORMACION }}: el inventario está vacío (falta correr <code>php artisan roadmap:control-descubrir</code>).
    </p>
    <template v-else>
      <p class="small cd-muted">
        <template v-if="datos.metodologia">Metodología versión {{ datos.metodologia.version }}.</template>
        <template v-else>Sin metodología activa: madurez y preparación están sin información.</template>
        No hay cifra global del sistema.
        <template v-if="datos.candidatos_pendientes">
          Quedan {{ datos.candidatos_pendientes }} candidato(s) por revisar: no se promedia por área hasta resolverlos.
        </template>
        Las cifras son de candidatos y confirmados, salvo inventario y clasificación.
      </p>

      <div class="cd-rejilla mb-3">
        <section v-for="g in bloques" :key="g.clave" class="cd-caja">
          <h3 class="cd-titulo">{{ g.titulo }}</h3>
          <button v-for="i in datos.grupos[g.clave]" :key="i.clave" type="button" class="cd-indicador" @click="$emit('ver', i.filtro)">
            <span><i v-if="g.icono(i)" class="bi me-1" :class="g.icono(i)"></i>{{ g.texto(i) }}</span>
            <strong>{{ i.total }}</strong>
          </button>
        </section>
      </div>

      <section class="cd-caja">
        <h3 class="cd-titulo">Madurez por área</h3>
        <p v-if="!datos.areas.length" class="small cd-muted mb-0">{{ SIN_INFORMACION }}</p>
        <template v-else>
          <apexchart :key="'areas-' + dark" type="bar" height="330" :options="opcionesAreas" :series="seriesAreas" />
          <div class="table-responsive">
            <table class="cd-tabla">
              <thead>
                <tr>
                  <th>Área</th>
                  <th v-for="(e, clave) in ESTADO_DIMENSION" :key="clave">{{ e.texto }}</th>
                  <th>Promedio de confirmados</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="a in datos.areas" :key="a.clave">
                  <td>{{ a.nombre }}</td>
                  <td v-for="(e, clave) in ESTADO_DIMENSION" :key="clave">
                    <button type="button" class="cd-celda" :aria-label="`${a.nombre}: ${e.texto}`" @click="$emit('ver', a.estados[clave].filtro)">
                      <i class="bi me-1" :class="e.icono"></i>{{ a.estados[clave].total }}
                    </button>
                  </td>
                  <td>
                    <template v-if="a.promedio !== null">{{ a.promedio }}% <span class="cd-muted">de {{ a.promedio_sobre }}</span></template>
                    <span v-else class="cd-muted">{{ datos.candidatos_pendientes ? 'Sin cifra oficial' : SIN_INFORMACION }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </section>

      <section class="cd-caja">
        <h3 class="cd-titulo">Avance funcional contra madurez</h3>
        <button v-for="i in datos.grupos.avance_madurez" :key="i.clave" type="button" class="cd-indicador" @click="$emit('ver', i.filtro)">
          <span>{{ i.texto }}</span><strong>{{ i.total }}</strong>
        </button>
        <p v-if="!datos.puntos.length" class="small cd-muted mb-0 mt-2">
          {{ SIN_INFORMACION }}: ningún componente tiene a la vez avance y madurez.
        </p>
        <template v-else>
          <apexchart :key="'puntos-' + dark" type="scatter" height="320" :options="opcionesPuntos" :series="seriesPuntos" />
          <p class="small cd-muted mb-0">
            <button v-for="p in datos.puntos" :key="p.id" type="button" class="cd-celda me-1 mb-1" @click="$emit('abrir', p.id)">
              {{ p.nombre }}: avance {{ p.avance }}%, madurez {{ p.madurez }}%
            </button>
          </p>
        </template>
      </section>
    </template>
  </div>
</template>

<script>
import { ref, computed, onMounted } from "vue";
import axios from "axios";
import { Apexchart } from "../../../../helpers/graficas";
import { darkMode } from "../../../../hook/appConfig.js";
import {
    BASE, CLASIFICACION, ESTADO_DIMENSION, PREPARACION, SIN_INFORMACION, estado, mensajeError,
} from "./controlTextos.js";

// El valor de un indicador por valor va al final de su clave («produccion.listo»).
const valor = (i) => i.clave.split(".").pop();
const propio = (clave, titulo) => ({ clave, titulo, texto: (i) => i.texto, icono: () => "" });
const catalogo = (clave, titulo, tabla) => ({
    clave, titulo, texto: (i) => tabla[valor(i)]?.texto || valor(i), icono: (i) => tabla[valor(i)]?.icono,
});
const estados = (clave, titulo) => ({ clave, titulo, texto: (i) => estado(valor(i)), icono: () => "" });

export default {
    name: "ControlResumen",
    components: { apexchart: Apexchart },
    emits: ["ver", "abrir"],
    setup() {
        const datos = ref(null);
        const cargando = ref(true);
        const error = ref("");

        async function cargar() {
            cargando.value = true;
            error.value = "";
            try {
                datos.value = (await axios.get(`${BASE}/tablero/resumen`)).data;
            } catch (e) {
                error.value = mensajeError(e, "No se pudo cargar el resumen.");
            } finally {
                cargando.value = false;
            }
        }

        const bloques = [
            propio("inventario", "Inventario"),
            catalogo("clasificacion", "Clasificación", CLASIFICACION),
            propio("cobertura", "Cobertura"),
            propio("riesgos", "Riesgos"),
            catalogo("produccion", "Aptos para producción", PREPARACION),
            catalogo("comercializacion", "Aptos para comercialización", PREPARACION),
            estados("estado_desarrollo", "Estado de desarrollo"),
            estados("estado_operativo", "Estado operativo"),
            estados("estado_auditoria", "Estado de auditoría"),
        ];

        const base = computed(() => ({
            chart: { background: "transparent", toolbar: { show: false } },
            theme: { mode: darkMode.value ? "dark" : "light" },
        }));
        const seriesAreas = computed(() => Object.entries(ESTADO_DIMENSION).map(([clave, e]) => ({
            name: e.texto, data: (datos.value?.areas || []).map((a) => a.estados[clave].total),
        })));
        const opcionesAreas = computed(() => ({
            ...base.value,
            chart: { ...base.value.chart, stacked: true },
            plotOptions: { bar: { horizontal: true } },
            xaxis: { categories: (datos.value?.areas || []).map((a) => a.nombre), title: { text: "Componentes" } },
        }));
        const seriesPuntos = computed(() => [{
            name: "Componentes", data: (datos.value?.puntos || []).map((p) => [p.avance, p.madurez]),
        }]);
        const opcionesPuntos = computed(() => ({
            ...base.value,
            xaxis: { type: "numeric", min: 0, max: 100, tickAmount: 10, title: { text: "Avance funcional %" } },
            yaxis: { min: 0, max: 100, tickAmount: 5, title: { text: "Madurez %" } },
            tooltip: {
                custom: ({ dataPointIndex }) => {
                    const p = datos.value.puntos[dataPointIndex];
                    const nombre = String(p.nombre).replace(/[&<>"]/g, (c) => `&#${c.charCodeAt(0)};`);
                    return `<div class="p-2">${nombre}<br>Avance ${p.avance}% · Madurez ${p.madurez}%</div>`;
                },
            },
        }));

        onMounted(cargar);

        return {
            datos, cargando, error, cargar, bloques, seriesAreas, opcionesAreas, seriesPuntos, opcionesPuntos,
            dark: darkMode, ESTADO_DIMENSION, SIN_INFORMACION,
        };
    },
};
</script>
