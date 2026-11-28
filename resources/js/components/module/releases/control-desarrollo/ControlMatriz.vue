<template>
  <!-- #2203 — matriz componentes × dimensiones, con el detalle de criterios y evidencias por celda. -->
  <div>
    <div class="cd-caja">
      <div class="d-flex flex-wrap gap-2 mb-2 align-items-center">
        <input v-model="q" type="search" class="form-control form-control-sm w-auto cd-control" placeholder="Buscar por nombre o id…"
               aria-label="Buscar componente" @input="buscar" />
        <select v-for="s in selectores" :key="s.campo" v-model="filtro[s.campo]" class="form-select form-select-sm w-auto cd-control"
                :aria-label="s.todos" @change="irA(1)">
          <option :value="undefined">{{ s.todos }}</option>
          <option v-for="(texto, clave) in s.opciones" :key="clave" :value="clave">{{ texto }}</option>
        </select>
        <button v-if="hayFiltros" type="button" class="btn btn-sm btn-link" @click="limpiar">Quitar filtros</button>
        <span class="small cd-muted ms-auto" aria-live="polite">
          <template v-if="cargando">Cargando…</template>
          <template v-else-if="!error">{{ paginacion.total }} componente(s)</template>
        </span>
        <template v-if="puedeExportar">
          <a v-for="f in ['xlsx', 'csv']" :key="f" class="btn btn-sm btn-outline-primary" :href="urlExportar(f)" download data-spa-skip>
            <i class="bi bi-download me-1"></i>{{ f === 'xlsx' ? 'Excel' : 'CSV' }}
          </a>
        </template>
      </div>
      <div v-if="otrosFiltros.length" class="d-flex flex-wrap gap-1 mb-2">
        <button v-for="o in otrosFiltros" :key="o.campo" type="button" class="cd-celda" :aria-label="'Quitar filtro ' + o.texto" @click="quitar(o.campo)">
          {{ o.texto }} <i class="bi bi-x"></i>
        </button>
      </div>

      <p v-if="error" class="text-danger small mb-0">
        <i class="bi bi-exclamation-triangle me-1"></i>{{ error }}
        <button type="button" class="btn btn-sm btn-link" @click="cargar">Reintentar</button>
      </p>
      <p v-else-if="!cargando && !filas.length" class="small cd-muted mb-0">
        {{ inventarioVacio ? 'Sin información: el inventario está vacío.' : 'Ningún componente coincide con los filtros.' }}
      </p>
      <div v-else class="table-responsive">
        <p v-if="!cargando && !dimensiones.length" class="small cd-muted">Sin metodología activa: no hay dimensiones que mostrar.</p>
        <table class="cd-tabla">
          <thead>
            <tr>
              <th>Componente</th><th>Avance</th><th>Madurez</th><th>Producción</th><th>Comercialización</th>
              <th v-for="d in dimensiones" :key="d.clave">{{ d.nombre }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="c in filas" :key="c.id">
              <td>
                <button type="button" class="btn btn-link btn-sm p-0 text-start" @click="$emit('abrir', c.id)">{{ c.nombre }}</button>
                <div class="small cd-muted">{{ TIPO[c.tipo] || c.tipo }} · {{ CLASIFICACION[c.clasificacion]?.texto }}</div>
                <span v-for="r in c.riesgos" :key="r" class="cd-etiqueta me-1"><i class="bi bi-exclamation-triangle me-1"></i>{{ RIESGO[r] }}</span>
              </td>
              <td>{{ porcentaje(c.avance) }}</td>
              <td>{{ porcentaje(c.madurez) }}</td>
              <td><i class="bi me-1" :class="PREPARACION[c.produccion].icono"></i>{{ PREPARACION[c.produccion].texto }}</td>
              <td><i class="bi me-1" :class="PREPARACION[c.comercializacion].icono"></i>{{ PREPARACION[c.comercializacion].texto }}</td>
              <td v-for="d in dimensiones" :key="d.clave">
                <button type="button" class="cd-celda" :class="{ activa: esActiva(c, d) }"
                        :aria-label="`${c.nombre}, ${d.nombre}: ver criterios y evidencias`" @click="abrirCelda(c, d)">
                  <i class="bi me-1" :class="ESTADO_DIMENSION[c.dimensiones[d.clave].estado].icono"></i>
                  {{ c.dimensiones[d.clave].estado === 'calculado'
                    ? porcentaje(c.dimensiones[d.clave].porcentaje) : ESTADO_DIMENSION[c.dimensiones[d.clave].estado].texto }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="paginacion.paginas > 1" class="d-flex gap-2 align-items-center justify-content-end mt-2">
        <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="cargando || pagina <= 1" @click="irA(pagina - 1)">Anterior</button>
        <span class="small cd-muted">Página {{ paginacion.pagina }} de {{ paginacion.paginas }}</span>
        <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="cargando || pagina >= paginacion.paginas" @click="irA(pagina + 1)">Siguiente</button>
      </div>
    </div>

    <section v-if="celda" ref="panel" class="cd-caja">
      <div class="d-flex justify-content-between gap-2">
        <h3 class="cd-titulo">{{ celda.componente }} · {{ celda.dimension }}</h3>
        <button type="button" class="btn btn-sm btn-outline-secondary" @click="celda = null">Cerrar</button>
      </div>
      <p v-if="celda.error" class="text-danger small mb-0">{{ celda.error }}</p>
      <p v-else-if="!celda.criterios" class="small cd-muted mb-0">Cargando…</p>
      <p v-else-if="!celda.criterios.length" class="small cd-muted mb-0">Esta dimensión no tiene criterios para este tipo de componente.</p>
      <div v-for="k in celda.criterios || []" :key="k.clave" class="mb-3">
        <strong class="small">{{ k.nombre }}</strong>
        <span class="cd-etiqueta ms-1">{{ RESULTADO[k.resultado] || k.resultado }}</span>
        <span v-if="k.bloqueante" class="cd-etiqueta ms-1"><i class="bi bi-shield-exclamation me-1"></i>Bloqueante</span>
        <div v-if="k.justificacion" class="small">{{ k.justificacion }}</div>
        <div v-if="k.motivo" class="small cd-muted">{{ k.motivo }}</div>
        <p v-if="!k.evidencias.length" class="small cd-muted mb-0">Sin evidencia.</p>
        <ul v-else class="small mb-0">
          <li v-for="e in k.evidencias" :key="e.id">
            <i class="bi me-1" :class="VIGENCIA[e.vigencia]?.icono"></i>{{ VIGENCIA[e.vigencia]?.texto }} ·
            {{ TIPO_EVIDENCIA[e.tipo] || e.tipo }} · {{ e.fecha }} · versión {{ e.version }} · vigente hasta {{ e.vigente_hasta }}
            <div>{{ e.origen }}: {{ e.alcance }}</div>
            <div v-if="e.referencia" class="cd-muted">{{ e.referencia }}</div>
          </li>
        </ul>
      </div>
    </section>
  </div>
</template>

<script>
import { ref, reactive, computed, nextTick, onMounted, onBeforeUnmount } from "vue";
import axios from "axios";
import { debounce } from "lodash";
import {
    BASE, CLASIFICACION, TIPO, PREPARACION, ESTADO_DIMENSION, RIESGO, CERTIFICACION, SIN_CERTIFICAR, RESULTADO,
    VIGENCIA, TIPO_EVIDENCIA, SIN_INFORMACION, estado, porcentaje, mensajeError,
} from "./controlTextos.js";

const textos = (tabla) => Object.fromEntries(Object.entries(tabla).map(([k, v]) => [k, v.texto]));
const CON_DATO = { calculado: "con dato", sin_informacion: "sin información" };

export default {
    name: "ControlMatriz",
    props: { filtroInicial: { type: Object, default: () => ({}) } },
    emits: ["abrir"],
    setup(props) {
        const { q: textoInicial, ...inicial } = props.filtroInicial;
        const q = ref(textoInicial || "");
        const filtro = reactive({ ...inicial });
        const pagina = ref(1);
        const filas = ref([]);
        const dimensiones = ref([]);
        const paginacion = ref({ pagina: 1, paginas: 1, total: 0 });
        const inventarioVacio = ref(false);
        const puedeExportar = ref(false);
        const cargando = ref(true);
        const error = ref("");
        const celda = ref(null);
        const panel = ref(null);
        let turno = 0;

        const selectores = [
            { campo: "ambito", todos: "Todo el inventario", opciones: { vigentes: "Candidatos y confirmados" } },
            { campo: "clasificacion", todos: "Todas las clasificaciones", opciones: textos(CLASIFICACION) },
            { campo: "tipo", todos: "Todos los tipos", opciones: TIPO },
            { campo: "madurez", todos: "Madurez: todas", opciones: { calculado: "Con madurez", sin_informacion: "Sin información de madurez" } },
            { campo: "riesgo", todos: "Riesgo: sin filtrar", opciones: RIESGO },
            { campo: "produccion", todos: "Producción: todos", opciones: textos(PREPARACION) },
            { campo: "comercializacion", todos: "Comercialización: todos", opciones: textos(PREPARACION) },
        ];

        // Filtros que solo llegan desde el resumen: se muestran para poder quitarlos.
        const otrosFiltros = computed(() => {
            const nombres = {
                estado_desarrollo: ["Desarrollo", estado], estado_operativo: ["Operación", estado],
                estado_auditoria: ["Auditoría", estado], criticidad: ["Criticidad", estado],
                avance: ["Avance", (v) => CON_DATO[v]],
                certificacion: ["Certificación", (v) => (CERTIFICACION[v] || SIN_CERTIFICAR).texto],
                dimension: ["Área", (v) => dimensiones.value.find((d) => d.clave === v)?.nombre || v],
                dimension_estado: ["Estado del área", (v) => ESTADO_DIMENSION[v]?.texto || SIN_INFORMACION],
            };
            return Object.entries(nombres).filter(([campo]) => filtro[campo])
                .map(([campo, [nombre, f]]) => ({ campo, texto: `${nombre}: ${f(filtro[campo])}` }));
        });

        const parametros = () => {
            const p = Object.fromEntries(Object.entries(filtro).filter(([, v]) => v));
            if (q.value.trim()) p.q = q.value.trim();
            return p;
        };
        const hayFiltros = computed(() => Object.keys(parametros()).length > 0);
        const urlExportar = (formato) => `${BASE}/exportar?${new URLSearchParams({ ...parametros(), formato })}`;

        async function cargar() {
            const mio = ++turno;
            cargando.value = true;
            error.value = "";
            try {
                const { data } = await axios.get(`${BASE}/tablero/matriz`, { params: { ...parametros(), page: pagina.value } });
                if (mio !== turno) return; // llegó una respuesta vieja
                dimensiones.value = data.metodologia?.dimensiones || [];
                filas.value = data.filas;
                paginacion.value = data.paginacion;
                inventarioVacio.value = data.inventario_vacio;
                puedeExportar.value = data.puede.exportar;
                if (pagina.value > data.paginacion.paginas) irA(data.paginacion.paginas);
            } catch (e) {
                if (mio !== turno) return;
                filas.value = [];
                error.value = mensajeError(e, "No se pudo cargar la matriz.");
            } finally {
                if (mio === turno) cargando.value = false;
            }
        }

        function irA(n) {
            pagina.value = n;
            celda.value = null;
            cargar();
        }

        function quitar(campo) {
            delete filtro[campo];
            // El estado del área no significa nada sin el área.
            if (campo === "dimension") delete filtro.dimension_estado;
            irA(1);
        }

        function limpiar() {
            Object.keys(filtro).forEach((k) => delete filtro[k]);
            q.value = "";
            irA(1);
        }

        const esActiva = (c, d) => celda.value?.id === c.id && celda.value?.clave === d.clave;

        async function abrirCelda(c, d) {
            const abierta = { id: c.id, clave: d.clave, componente: c.nombre, dimension: d.nombre, criterios: null, error: "" };
            celda.value = abierta;
            await nextTick();
            panel.value?.scrollIntoView({ behavior: "smooth", block: "nearest" });
            try {
                const { data } = await axios.get(`${BASE}/tablero/matriz/${c.id}/${encodeURIComponent(d.clave)}`);
                if (esActiva(c, d)) celda.value = { ...abierta, criterios: data.criterios };
            } catch (e) {
                if (esActiva(c, d)) celda.value = { ...abierta, error: mensajeError(e, "No se pudo cargar el detalle.") };
            }
        }

        const buscar = debounce(() => irA(1), 350);

        onMounted(cargar);
        onBeforeUnmount(() => buscar.cancel());

        return {
            q, filtro, pagina, filas, dimensiones, paginacion, inventarioVacio, puedeExportar, cargando, error, celda, panel,
            selectores, otrosFiltros, hayFiltros, urlExportar, cargar, irA, quitar, limpiar, esActiva, abrirCelda, buscar,
            CLASIFICACION, TIPO, PREPARACION, ESTADO_DIMENSION, RIESGO, RESULTADO, VIGENCIA, TIPO_EVIDENCIA, porcentaje,
        };
    },
};
</script>
