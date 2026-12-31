<template>
  <div>
    <div class="card mb-3">
      <div class="card-body py-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
          <i class="bi bi-search" style="color:#1E88E5"></i>
          <input v-model="bq" type="text" class="form-control form-control-sm w-auto" style="min-width:280px"
            placeholder="Buscar item por número o título" @input="buscarDebounce" @keyup.enter="buscarEnter" />
          <button v-if="bq" class="btn btn-sm btn-link" @click="limpiarBusqueda">Limpiar</button>
        </div>
        <div v-if="bq.trim()" class="mt-2">
          <div v-if="bCargando" class="small text-muted">Buscando…</div>
          <div v-else-if="!bItems.length" class="small text-muted">Sin resultados para «{{ bq.trim() }}».</div>
          <table v-else class="table table-sm mb-1 align-middle">
            <tbody>
              <tr v-for="it in bItems" :key="it.id">
                <td class="text-muted">#{{ it.id }}</td>
                <td><span class="badge" style="background:#1E88E5">{{ it.nivel_riesgo || '—' }}</span></td>
                <td>{{ it.title }}</td>
                <td class="small text-muted">{{ it.estado_aprobacion || '—' }}</td>
                <td><a :href="'/roadmap/item/' + it.id">Abrir detalle</a></td>
              </tr>
            </tbody>
          </table>
          <div v-if="bUltima > 1" class="d-flex align-items-center gap-2 small">
            <button class="btn btn-sm btn-outline-primary" :disabled="bPagina <= 1" @click="buscar(bPagina - 1)">‹</button>
            <span>Página {{ bPagina }} de {{ bUltima }}</span>
            <button class="btn btn-sm btn-outline-primary" :disabled="bPagina >= bUltima" @click="buscar(bPagina + 1)">›</button>
          </div>
        </div>
      </div>
    </div>
    <div class="d-flex align-items-center gap-2 mb-3 flex-wrap">
      <div class="btn-group btn-group-sm" role="group" aria-label="Vista de módulos">
        <button type="button" class="btn" :class="vista === 'modulo' ? 'btn-primary' : 'btn-outline-primary'" @click="vista = 'modulo'">
          <i class="bi bi-list-nested me-1"></i> Por módulo
        </button>
        <button type="button" class="btn" :class="vista === 'lista' ? 'btn-primary' : 'btn-outline-primary'" @click="vista = 'lista'">
          <i class="bi bi-map me-1"></i> Lista
        </button>
      </div>
      <span class="text-muted small" v-if="vista === 'lista'">Hoja de ruta completa: alta, edición, orden y subtareas.</span>
    </div>

    <template v-if="vista === 'modulo'">
      <div class="card mb-3">
        <div class="card-body py-2">
          <div class="d-flex align-items-center gap-2 flex-wrap">
            <strong class="small"><i class="bi bi-journal-text me-1"></i> Cómo debe funcionar</strong>
            <select v-model="moduloSel" class="form-select form-select-sm w-auto" @change="cargarFuncionamiento">
              <option value="">— elige un módulo —</option>
              <option v-for="m in modulos" :key="m" :value="m">{{ m }}</option>
            </select>
          </div>
          <div v-if="moduloSel" class="mt-2">
            <div v-if="cargando" class="small text-muted">Cargando…</div>
            <template v-else>
              <textarea v-model="texto" class="form-control form-control-sm" rows="5" :readonly="!puede"
                placeholder="Describe cómo debe funcionar este módulo…"></textarea>
              <div class="d-flex align-items-center gap-2 mt-2">
                <button v-if="puede" class="btn btn-sm btn-success" :disabled="guardando || !texto.trim() || texto === vigenteTexto" @click="guardar">
                  {{ guardando ? 'Guardando…' : 'Guardar nueva versión' }}
                </button>
                <span v-if="mensaje" class="small" :class="error ? 'text-danger' : 'text-success'">{{ mensaje }}</span>
                <button v-if="historial.length" class="btn btn-sm btn-link ms-auto" @click="verHistorial = !verHistorial">
                  Historial ({{ historial.length }})
                </button>
              </div>
              <ul v-if="verHistorial" class="list-unstyled small mt-2 mb-0">
                <li v-for="h in historial" :key="h.id" class="border-top py-1">
                  <span class="text-muted">{{ h.created_at }} · {{ h.autor_nombre || '—' }}</span>
                  <button class="btn btn-sm btn-link py-0" @click="texto = h.texto">cargar</button>
                  <div style="white-space:pre-wrap">{{ h.texto }}</div>
                </li>
              </ul>
            </template>
          </div>
        </div>
      </div>
      <torre-panorama-arbol />
    </template>

    <roadmap-tab v-else />
  </div>
</template>

<script>
import { ref, computed, onMounted } from "vue";
import axios from "axios";
import RoadmapTab from "./RoadmapTab.vue";
import TorrePanoramaArbol from "./TorrePanoramaArbol.vue";

// #1145 — pestaña «Módulos»: selector Por módulo (árbol) / Lista (Hoja de ruta) + «cómo debe funcionar».
export default {
  name: "TorreModulos",
  components: { RoadmapTab, TorrePanoramaArbol },
  setup() {
    const vista = ref("modulo");
    const modulos = ref([]);
    const moduloSel = ref("");
    const texto = ref("");
    const vigenteTexto = ref("");
    const historial = ref([]);
    const puede = ref(false);
    const cargando = ref(false);
    const guardando = ref(false);
    const mensaje = ref("");
    const error = ref(false);
    const verHistorial = ref(false);

    const cargarModulos = async () => {
      try {
        const { data } = await axios.get("/api/roadmap/torre/panorama-jerarquia", { params: { nivel: "modulo" } });
        modulos.value = (data.nodos || []).map((n) => n.titulo || n.id);
      } catch (e) { /* el árbol muestra su propio error */ }
    };
    const cargarFuncionamiento = async () => {
      mensaje.value = ""; verHistorial.value = false;
      if (!moduloSel.value) return;
      cargando.value = true;
      try {
        const { data } = await axios.get("/api/roadmap/torre/modulos/funcionamiento", { params: { modulo: moduloSel.value } });
        historial.value = data.historial || [];
        vigenteTexto.value = data.vigente ? data.vigente.texto : "";
        texto.value = vigenteTexto.value;
        puede.value = !!data.puede;
      } catch (e) {
        error.value = true; mensaje.value = "No se pudo cargar.";
      } finally { cargando.value = false; }
    };
    const guardar = async () => {
      guardando.value = true; mensaje.value = ""; error.value = false;
      try {
        await axios.post("/api/roadmap/torre/modulos/funcionamiento", { modulo: moduloSel.value, texto: texto.value });
        mensaje.value = "Versión guardada.";
        await cargarFuncionamiento();
        mensaje.value = "Versión guardada.";
      } catch (e) {
        error.value = true; mensaje.value = "No se pudo guardar.";
      } finally { guardando.value = false; }
    };

    // Buscador de items (lista general, todos los estados) — reusa GET /api/roadmap/items/buscar.
    const bq = ref("");
    const bItems = ref([]);
    const bPagina = ref(1);
    const bUltima = ref(1);
    const bCargando = ref(false);
    let bTimer = null;
    let bSeq = 0;
    const buscar = async (pagina = 1) => {
      const q = bq.value.trim();
      if (!q) { bItems.value = []; return; }
      const seq = ++bSeq;
      bCargando.value = true;
      try {
        const { data } = await axios.get("/api/roadmap/items/buscar", { params: { q, todos: 1, page: pagina } });
        if (seq !== bSeq) return;
        bItems.value = data.data || [];
        bPagina.value = data.current_page || 1;
        bUltima.value = data.last_page || 1;
      } catch (e) {
        if (seq === bSeq) bItems.value = [];
      } finally { if (seq === bSeq) bCargando.value = false; }
    };
    const buscarDebounce = () => {
      clearTimeout(bTimer);
      if (!bq.value.trim()) { bSeq++; bItems.value = []; bCargando.value = false; return; }
      bTimer = setTimeout(() => buscar(1), 250);
    };
    const buscarEnter = () => {
      const q = bq.value.trim();
      if (/^#?\d+$/.test(q)) window.location.href = "/roadmap/item/" + q.replace("#", "");
    };
    const limpiarBusqueda = () => { bq.value = ""; bSeq++; bItems.value = []; bCargando.value = false; };

    onMounted(cargarModulos);
    return { bq, bItems, bPagina, bUltima, bCargando, buscar, buscarDebounce, buscarEnter, limpiarBusqueda, vista, modulos, moduloSel, texto, vigenteTexto, historial, puede, cargando, guardando, mensaje, error, verHistorial, cargarFuncionamiento, guardar };
  },
};
</script>
