<template>
  <!-- #2200 — Control de desarrollo. La navegación muestra solo las secciones ya construidas. -->
  <div class="cd-wrap" :class="{ 'cd-dark': dark }">
    <ul class="nav nav-pills mb-3" v-if="!componenteId">
      <li class="nav-item">
        <button type="button" class="nav-link py-1" :class="{ active: seccion === 'resumen' }" @click="seccion = 'resumen'">
          <i class="bi bi-speedometer2 me-1"></i> Resumen
        </button>
      </li>
      <li class="nav-item">
        <button type="button" class="nav-link py-1" :class="{ active: seccion === 'matriz' }" @click="verMatriz({})">
          <i class="bi bi-grid-3x3 me-1"></i> Matriz
        </button>
      </li>
      <li class="nav-item">
        <button type="button" class="nav-link py-1" :class="{ active: seccion === 'inventario' }" @click="seccion = 'inventario'">
          <i class="bi bi-boxes me-1"></i> Inventario
        </button>
      </li>
      <li class="nav-item">
        <button type="button" class="nav-link py-1" :class="{ active: seccion === 'candidatos' }" @click="seccion = 'candidatos'">
          <i class="bi bi-question-circle me-1"></i> Candidatos por revisar
        </button>
      </li>
      <li class="nav-item">
        <button type="button" class="nav-link py-1" :class="{ active: seccion === 'mapa' }" @click="seccion = 'mapa'">
          <i class="bi bi-map me-1"></i> Mapa
        </button>
      </li>
      <li class="nav-item">
        <button type="button" class="nav-link py-1" :class="{ active: seccion === 'dependencias' }" @click="seccion = 'dependencias'">
          <i class="bi bi-diagram-3 me-1"></i> Dependencias
        </button>
      </li>
      <li class="nav-item">
        <button type="button" class="nav-link py-1" :class="{ active: seccion === 'plan' }" @click="seccion = 'plan'">
          <i class="bi bi-list-ol me-1"></i> Plan y prioridades
        </button>
      </li>
    </ul>

    <control-expediente v-if="componenteId" :key="componenteId" :id="componenteId" @volver="componenteId = null" />
    <!-- v-show: al volver del expediente se conservan búsqueda, filtros y página. -->
    <!-- El mapa se monta la primera vez que se abre y conserva lo desplegado al cambiar de sección. -->
    <control-mapa v-if="mapaVisto" v-show="!componenteId && seccion === 'mapa'" ref="mapa" @abrir="componenteId = $event" />
    <control-resumen v-if="seccion === 'resumen'" v-show="!componenteId" ref="resumen" @ver="verMatriz" @abrir="componenteId = $event" />
    <control-matriz
      v-if="seccion === 'matriz'"
      v-show="!componenteId"
      :key="vecesMatriz"
      ref="matriz"
      :filtro-inicial="filtroMatriz"
      @abrir="componenteId = $event"
    />
    <control-dependencias v-if="seccion === 'dependencias'" v-show="!componenteId" ref="lista" @abrir="componenteId = $event" />
    <control-plan v-if="seccion === 'plan'" v-show="!componenteId" ref="lista" @abrir="componenteId = $event" />
    <control-inventario
      v-if="seccion === 'inventario' || seccion === 'candidatos'"
      v-show="!componenteId"
      :key="seccion"
      ref="lista"
      :solo-candidatos="seccion === 'candidatos'"
      @abrir="componenteId = $event"
    />
  </div>
</template>

<script>
import { ref, watch } from "vue";
import { darkMode } from "../../../../hook/appConfig.js";
import ControlInventario from "./ControlInventario.vue";
import ControlExpediente from "./ControlExpediente.vue";
import ControlMapa from "./ControlMapa.vue";
import ControlResumen from "./ControlResumen.vue";
import ControlMatriz from "./ControlMatriz.vue";
import ControlDependencias from "./ControlDependencias.vue";
import ControlPlan from "./ControlPlan.vue";

export default {
    name: "ControlDesarrollo",
    components: {
        ControlInventario, ControlExpediente, ControlResumen, ControlMatriz, ControlMapa, ControlDependencias, ControlPlan,
    },
    setup() {
        const seccion = ref("resumen");
        const componenteId = ref(null);
        const lista = ref(null);
        const resumen = ref(null);
        const matriz = ref(null);
        const filtroMatriz = ref({});
        const vecesMatriz = ref(0);
        const mapa = ref(null);
        const mapaVisto = ref(false);
        watch(seccion, (s) => { if (s === "mapa") mapaVisto.value = true; });
        // Cada enlace del resumen abre la matriz con exactamente su filtro.
        function verMatriz(filtro) {
            filtroMatriz.value = { ...filtro };
            vecesMatriz.value += 1;
            seccion.value = "matriz";
        }
        // Tras revisar en el expediente, la pantalla de la que se venía se vuelve a pedir.
        watch(componenteId, (id) => {
            if (id !== null) return;
            lista.value?.cargar();
            resumen.value?.cargar();
            matriz.value?.cargar();
            mapa.value?.recargarVisible();
        });

        return {
            seccion, componenteId, lista, resumen, matriz, filtroMatriz, vecesMatriz, verMatriz,
            mapa, mapaVisto, dark: darkMode,
        };
    },
};
</script>

<style>
/* Sin scoped a propósito: lo comparten los componentes hijos; todo cuelga de .cd-wrap. */
.cd-wrap { --cd-surface: #fff; --cd-ink: #0f172a; --cd-muted: #64748b; --cd-line: #e5e7eb; color: var(--cd-ink); }
.cd-wrap.cd-dark { --cd-surface: #0f172a; --cd-ink: #e2e8f0; --cd-muted: #94a3b8; --cd-line: #1e293b; }
.cd-wrap .cd-muted { color: var(--cd-muted); }
.cd-wrap .cd-caja { background: var(--cd-surface); border: 1px solid var(--cd-line); border-radius: 12px; padding: 14px 16px; margin-bottom: 14px; }
.cd-wrap .cd-titulo { font-size: 14px; font-weight: 700; margin: 0 0 8px; }
.cd-wrap .cd-control { background-color: var(--cd-surface); color: var(--cd-ink); border-color: var(--cd-line); }
.cd-wrap .cd-control::placeholder { color: var(--cd-muted); }
.cd-wrap .cd-tabla { width: 100%; border-collapse: collapse; font-size: 13px; }
.cd-wrap .cd-tabla th { text-align: left; padding: 6px 8px; border-bottom: 1px solid var(--cd-line); color: var(--cd-muted); font-size: 11px; text-transform: uppercase; }
.cd-wrap .cd-tabla td { padding: 6px 8px; border-bottom: 1px solid var(--cd-line); vertical-align: top; }
.cd-wrap .cd-etiqueta { display: inline-block; border: 1px solid var(--cd-line); border-radius: 999px; padding: 1px 9px; font-size: 12px; white-space: nowrap; }
.cd-wrap .cd-datos { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 10px; margin: 0; }
.cd-wrap .cd-datos dt { font-size: 11px; text-transform: uppercase; color: var(--cd-muted); font-weight: 600; }
.cd-wrap .cd-datos dd { margin: 0; font-size: 13px; overflow-wrap: anywhere; }
/* #2204 — mapa */
.cd-wrap .cdm-etiquetas { display: inline-flex; flex-wrap: wrap; gap: 4px; }
.cd-wrap .cdm-etiquetas.d-block { display: flex !important; }
.cd-wrap .cdm-fila { padding-top: 4px; padding-bottom: 4px; border-bottom: 1px solid var(--cd-line); }
.cd-wrap .cdm-caret { display: inline-block; width: 24px; border: 0; background: none; color: inherit; padding: 0; }
.cd-wrap .cdm-nombre { font-size: 13px; font-weight: 600; overflow-wrap: anywhere; text-align: left; }
.cd-wrap .cdm-tarjetas { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 10px; margin-bottom: 8px; }
.cd-wrap .cdm-tarjeta { border: 1px solid var(--cd-line); border-radius: 10px; padding: 10px 12px; }
.cd-wrap .cd-indicador { display: flex; justify-content: space-between; gap: 10px; width: 100%; text-align: left; background: transparent; border: 0; border-bottom: 1px solid var(--cd-line); color: inherit; padding: 5px 2px; font-size: 13px; }
.cd-wrap .cd-indicador:hover, .cd-wrap .cd-indicador:focus-visible { text-decoration: underline; }
.cd-wrap .cd-rejilla { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 14px; }
.cd-wrap .cd-rejilla > .cd-caja { margin-bottom: 0; }
.cd-wrap .cd-celda { background: transparent; border: 1px solid var(--cd-line); border-radius: 8px; color: inherit; padding: 2px 8px; font-size: 12px; white-space: nowrap; }
.cd-wrap .cd-celda.activa { border-width: 2px; border-color: #3b82f6; }
</style>
