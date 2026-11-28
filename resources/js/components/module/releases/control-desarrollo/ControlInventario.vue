<template>
  <div>
  <control-crecimiento v-if="!soloCandidatos" @abrir="$emit('abrir', $event)" />
  <div class="cd-caja">
    <div class="d-flex flex-wrap gap-2 mb-2 align-items-center">
      <input v-model="q" type="search" class="form-control form-control-sm w-auto cd-control" placeholder="Buscar por nombre o id…"
             aria-label="Buscar componente" @input="buscar" />
      <select v-if="!soloCandidatos" v-model="clasificacion" class="form-select form-select-sm w-auto cd-control" aria-label="Clasificación" @change="irA(1)">
        <option value="">Todas las clasificaciones</option>
        <option v-for="(c, clave) in CLASIFICACION" :key="clave" :value="clave">{{ c.texto }} ({{ conteos[clave] ?? '—' }})</option>
      </select>
      <select v-model="tipo" class="form-select form-select-sm w-auto cd-control" aria-label="Tipo" @change="irA(1)">
        <option value="">Todos los tipos</option>
        <option v-for="(texto, clave) in TIPO" :key="clave" :value="clave">{{ texto }}</option>
      </select>
      <select v-model="presencia" class="form-select form-select-sm w-auto cd-control" aria-label="Presencia en las fuentes" @change="irA(1)">
        <option value="">Presentes y desaparecidos</option>
        <option value="presentes">Solo presentes</option>
        <option value="desaparecidos">Solo desaparecidos</option>
      </select>
      <span class="small cd-muted ms-auto" aria-live="polite">
        <template v-if="cargando">Cargando…</template>
        <template v-else-if="!error">{{ paginacion.total }} componente(s)</template>
      </span>
    </div>

    <p v-if="error" class="text-danger small mb-0">
      <i class="bi bi-exclamation-triangle me-1"></i>{{ error }}
      <button type="button" class="btn btn-sm btn-link" @click="cargar">Reintentar</button>
    </p>
    <p v-else-if="!cargando && inventarioVacio" class="small cd-muted mb-0">
      El inventario está vacío: todavía no se ha corrido el descubrimiento
      (<code>php artisan roadmap:control-descubrir</code>).
    </p>
    <p v-else-if="!cargando && !filas.length" class="small cd-muted mb-0">
      {{ soloCandidatos && !conteos.candidato ? 'No quedan candidatos por revisar.' : 'Ningún componente coincide con la búsqueda.' }}
    </p>

    <div v-else class="table-responsive">
      <table class="cd-tabla">
        <thead>
          <tr>
            <th>Componente</th><th>Tipo</th><th>Clasificación</th><th>Desarrollo</th><th>Operación</th>
            <th>Auditoría</th><th>Items confirmados</th><th>Items sugeridos</th><th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="c in filas" :key="c.id">
            <td>
              <strong>{{ c.nombre }}</strong>
              <div class="small cd-muted">{{ c.clave }}</div>
              <span v-if="c.desaparecido" class="cd-etiqueta"><i class="bi bi-exclamation-triangle me-1"></i>Ya no está en las fuentes</span>
            </td>
            <td>{{ TIPO[c.tipo] || c.tipo }}</td>
            <td>
              <span class="cd-etiqueta">
                <i class="bi me-1" :class="CLASIFICACION[c.clasificacion]?.icono"></i>{{ CLASIFICACION[c.clasificacion]?.texto || c.clasificacion }}
              </span>
            </td>
            <td>{{ estado(c.estado_desarrollo) }}</td>
            <td>{{ estado(c.estado_operativo) }}</td>
            <td>{{ estado(c.estado_auditoria) }}</td>
            <td>{{ c.items_confirmados }}</td>
            <td>{{ c.items_sugeridos }}</td>
            <td><button type="button" class="btn btn-sm btn-outline-primary" @click="$emit('abrir', c.id)">Expediente</button></td>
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
  </div>
</template>

<script>
import { ref, computed, onMounted, onBeforeUnmount } from "vue";
import axios from "axios";
import { debounce } from "lodash";
import { BASE, CLASIFICACION, TIPO, estado, mensajeError } from "./controlTextos.js";
import ControlCrecimiento from "./ControlCrecimiento.vue";

export default {
    name: "ControlInventario",
    components: { ControlCrecimiento },
    props: { soloCandidatos: { type: Boolean, default: false } },
    emits: ["abrir"],
    setup(props) {
        const q = ref("");
        const clasificacion = ref("");
        const tipo = ref("");
        const presencia = ref("");
        const pagina = ref(1);
        const filas = ref([]);
        const conteos = ref({});
        const paginacion = ref({ pagina: 1, paginas: 1, total: 0 });
        const cargando = ref(true);
        const error = ref("");
        let turno = 0;

        async function cargar() {
            const mio = ++turno;
            cargando.value = true;
            error.value = "";
            try {
                const params = { page: pagina.value };
                if (q.value.trim()) params.q = q.value.trim();
                const filtro = props.soloCandidatos ? "candidato" : clasificacion.value;
                if (filtro) params.clasificacion = filtro;
                if (tipo.value) params.tipo = tipo.value;
                if (presencia.value) params.presencia = presencia.value;
                const { data } = await axios.get(`${BASE}/componentes`, { params });
                if (mio !== turno) return; // llegó una respuesta vieja
                filas.value = data.componentes;
                conteos.value = data.conteos;
                paginacion.value = data.paginacion;
                // La revisión puede dejar la página actual fuera de rango.
                if (pagina.value > data.paginacion.paginas) irA(data.paginacion.paginas);
            } catch (e) {
                if (mio !== turno) return;
                filas.value = [];
                error.value = mensajeError(e, "No se pudo cargar el inventario.");
            } finally {
                if (mio === turno) cargando.value = false;
            }
        }

        function irA(n) {
            pagina.value = n;
            cargar();
        }

        const buscar = debounce(() => irA(1), 350);
        const inventarioVacio = computed(() => Object.keys(conteos.value).length > 0
            && Object.values(conteos.value).every((n) => n === 0));

        onMounted(cargar);
        onBeforeUnmount(() => buscar.cancel());

        return {
            q, clasificacion, tipo, presencia, pagina, filas, conteos, paginacion, cargando, error,
            inventarioVacio, cargar, irA, buscar, CLASIFICACION, TIPO, estado,
        };
    },
};
</script>
