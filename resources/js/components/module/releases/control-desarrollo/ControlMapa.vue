<template>
  <div>
    <div class="cd-caja">
      <form class="d-flex flex-wrap gap-2 mb-2 align-items-center" @submit.prevent="filtrarYa">
        <input v-model="filtros.q" type="search" class="form-control form-control-sm w-auto cd-control" maxlength="120"
               placeholder="Buscar componente o funcionalidad…" aria-label="Buscar en el mapa" @input="filtrarLuego" />
        <select v-model="filtros.clasificacion" class="form-select form-select-sm w-auto cd-control" aria-label="Clasificación" @change="filtrarYa">
          <option value="">Todas las clasificaciones</option>
          <option v-for="(c, clave) in CLASIFICACION" :key="clave" :value="clave">{{ c.texto }}</option>
        </select>
        <select v-model="filtros.tipo" class="form-select form-select-sm w-auto cd-control" aria-label="Tipo" @change="filtrarYa">
          <option value="">Todos los tipos</option>
          <option v-for="(texto, clave) in TIPO" :key="clave" :value="clave">{{ texto }}</option>
        </select>
        <select v-model="filtros.criticidad" class="form-select form-select-sm w-auto cd-control" aria-label="Criticidad" @change="filtrarYa">
          <option value="">Toda criticidad</option>
          <option v-for="v in CRITICIDADES" :key="v" :value="v">{{ estado(v) }}</option>
        </select>
        <select v-model="filtros.marca" class="form-select form-select-sm w-auto cd-control" aria-label="Marca" @change="filtrarYa">
          <option value="">Con o sin marcas</option>
          <option value="compartido">Compartidos</option>
          <option value="desaparecido">Fuera de las fuentes</option>
        </select>
        <button v-if="raiz === 'busqueda'" type="button" class="btn btn-sm btn-link" @click="limpiar">
          <i class="bi bi-x-lg me-1"></i>Quitar filtros
        </button>
      </form>

      <div class="d-flex flex-wrap gap-2 align-items-center">
        <div class="btn-group" role="group" aria-label="Vista">
          <button v-for="v in VISTAS" :key="v.clave" type="button" class="btn btn-sm"
                  :class="vista === v.clave ? 'btn-primary' : 'btn-outline-primary'" :aria-pressed="vista === v.clave" @click="vista = v.clave">
            <i class="bi me-1" :class="v.icono"></i>{{ v.texto }}
          </button>
        </div>
        <template v-if="vista !== 'tarjetas'">
          <button type="button" class="btn btn-sm btn-outline-secondary" @click="expandirNivel">
            <i class="bi bi-arrows-expand me-1"></i>Expandir un nivel
          </button>
          <button type="button" class="btn btn-sm btn-outline-secondary" @click="contraerTodo">
            <i class="bi bi-arrows-collapse me-1"></i>Contraer todo
          </button>
        </template>
        <div class="btn-group ms-auto" role="group" aria-label="Zoom">
          <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="zoom <= 70" aria-label="Alejar" @click="zoom -= 10">
            <i class="bi bi-zoom-out"></i>
          </button>
          <button type="button" class="btn btn-sm btn-outline-secondary" title="Volver a 100 %" @click="zoom = 100">{{ zoom }} %</button>
          <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="zoom >= 150" aria-label="Acercar" @click="zoom += 10">
            <i class="bi bi-zoom-in"></i>
          </button>
        </div>
      </div>
    </div>

    <div class="cd-caja">
      <nav v-if="vista === 'tarjetas'" class="small mb-2" aria-label="Ubicación en el mapa">
        <template v-for="(paso, i) in camino" :key="paso.id">
          <i v-if="i" class="bi bi-chevron-right mx-1 cd-muted"></i>
          <button v-if="i < camino.length - 1" type="button" class="btn btn-sm btn-link p-0 align-baseline" @click="volverA(i)">{{ paso.nombre }}</button>
          <strong v-else aria-current="location">{{ paso.nombre }}</strong>
        </template>
      </nav>
      <p v-else class="fw-bold mb-2">{{ raiz === 'busqueda' ? 'Resultados' : 'MegaISP' }}
        <span class="small cd-muted fw-normal" aria-live="polite">{{ totalRaiz }}</span>
      </p>
      <control-mapa-etiquetas v-if="vista !== 'tarjetas' && resumenRaiz" :nodo="resumenRaiz" class="d-block mb-2" />

      <p v-if="inventarioVacio" class="small cd-muted mb-0">
        El inventario está vacío: todavía no se ha corrido el descubrimiento
        (<code>php artisan roadmap:control-descubrir</code>).
      </p>

      <div v-else :style="{ zoom: zoom / 100 }">
        <!-- Tarjetas: el nivel en el que se está parado. -->
        <template v-if="vista === 'tarjetas'">
          <div class="cdm-tarjetas">
            <article v-for="nodo in tarjetas" :key="nodo.id" class="cdm-tarjeta">
              <h4 class="cdm-nombre mb-1">
                <i class="bi me-1" :class="icono(nodo)"></i>
                <a v-if="nodo.item_id" :href="`/roadmap/item/${nodo.item_id}`" target="_blank" rel="noopener">#{{ nodo.item_id }} · {{ nodo.nombre }}</a>
                <template v-else>{{ nodo.nombre }}</template>
              </h4>
              <div v-if="nodo.ubicacion" class="small cd-muted mb-1">{{ nodo.ubicacion }}</div>
              <control-mapa-etiquetas :nodo="nodo" />
              <div class="d-flex gap-2 mt-2">
                <button v-if="nodo.tiene_hijos" type="button" class="btn btn-sm btn-outline-primary" @click="entrar(nodo)">
                  <i class="bi bi-box-arrow-in-down-right me-1"></i>Ver contenido
                </button>
                <button v-if="nodo.nivel === 'componente'" type="button" class="btn btn-sm btn-outline-secondary" @click="$emit('abrir', nodo.componente_id)">Expediente</button>
              </div>
            </article>
          </div>
          <control-mapa-aviso v-if="avisoNivel" :clase="avisoNivel" :nivel="niveles[foco]" @mas="cargarMas(foco)" @reintentar="reintentar(foco)" />
        </template>

        <!-- Árbol -->
        <ul v-else-if="vista === 'arbol'" class="list-unstyled mb-0">
          <li v-for="f in filas" :key="f.clave" class="cdm-fila" :style="{ paddingLeft: `${f.profundidad * 20}px` }">
            <control-mapa-aviso v-if="f.aviso" :clase="f.aviso" :nivel="niveles[f.de]" @mas="cargarMas(f.de)" @reintentar="reintentar(f.de)" />
            <template v-else>
              <button v-if="f.nodo.tiene_hijos" type="button" class="cdm-caret" :aria-expanded="f.abierto"
                      :aria-label="`${f.abierto ? 'Contraer' : 'Expandir'} ${f.nodo.nombre}`" @click="alternar(f.nodo.id)">
                <i class="bi" :class="f.abierto ? 'bi-chevron-down' : 'bi-chevron-right'"></i>
              </button>
              <span v-else class="cdm-caret" aria-hidden="true"></span>
              <i class="bi me-1" :class="icono(f.nodo)"></i>
              <a v-if="f.nodo.item_id" class="cdm-nombre me-2" :href="`/roadmap/item/${f.nodo.item_id}`" target="_blank" rel="noopener">#{{ f.nodo.item_id }} · {{ f.nodo.nombre }}</a>
              <button v-else-if="f.nodo.nivel === 'componente'" type="button" class="btn btn-sm btn-link p-0 me-2 cdm-nombre"
                      title="Abrir expediente" @click="$emit('abrir', f.nodo.componente_id)">{{ f.nodo.nombre }}</button>
              <span v-else class="cdm-nombre me-2">{{ f.nodo.nombre }}</span>
              <span v-if="f.nodo.ubicacion" class="small cd-muted me-2">{{ f.nodo.ubicacion }}</span>
              <control-mapa-etiquetas :nodo="f.nodo" />
            </template>
          </li>
        </ul>

        <!-- Tabla -->
        <div v-else class="table-responsive">
          <table class="cd-tabla">
            <thead>
              <tr>
                <th>Elemento</th><th>Clasificación</th><th>Desarrollo</th><th>Operación</th><th>Criticidad</th>
                <th>Cobertura</th><th>Confianza</th><th>Pendientes</th><th>Bloqueos</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="f in filas" :key="f.clave">
                <td v-if="f.aviso" colspan="9" :style="{ paddingLeft: `${f.profundidad * 20 + 8}px` }">
                  <control-mapa-aviso :clase="f.aviso" :nivel="niveles[f.de]" @mas="cargarMas(f.de)" @reintentar="reintentar(f.de)" />
                </td>
                <template v-else>
                  <td :style="{ paddingLeft: `${f.profundidad * 20 + 8}px` }">
                    <button v-if="f.nodo.tiene_hijos" type="button" class="cdm-caret" :aria-expanded="f.abierto"
                            :aria-label="`${f.abierto ? 'Contraer' : 'Expandir'} ${f.nodo.nombre}`" @click="alternar(f.nodo.id)">
                      <i class="bi" :class="f.abierto ? 'bi-chevron-down' : 'bi-chevron-right'"></i>
                    </button>
                    <span v-else class="cdm-caret" aria-hidden="true"></span>
                    <i class="bi me-1" :class="icono(f.nodo)"></i>
                    <a v-if="f.nodo.item_id" class="cdm-nombre" :href="`/roadmap/item/${f.nodo.item_id}`" target="_blank" rel="noopener">#{{ f.nodo.item_id }} · {{ f.nodo.nombre }}</a>
                    <button v-else-if="f.nodo.nivel === 'componente'" type="button" class="btn btn-sm btn-link p-0 cdm-nombre"
                            title="Abrir expediente" @click="$emit('abrir', f.nodo.componente_id)">{{ f.nodo.nombre }}</button>
                    <span v-else class="cdm-nombre">{{ f.nodo.nombre }}</span>
                    <div v-if="f.nodo.ubicacion" class="small cd-muted">{{ f.nodo.ubicacion }}</div>
                    <control-mapa-etiquetas v-if="f.nodo.nivel === 'componente'" :nodo="f.nodo" solo-marcas class="ms-2" />
                  </td>
                  <template v-if="f.nodo.nivel === 'componente'">
                    <td>
                      <i class="bi me-1" :class="CLASIFICACION[f.nodo.clasificacion]?.icono"></i>{{ CLASIFICACION[f.nodo.clasificacion]?.texto || f.nodo.clasificacion }}
                    </td>
                    <td>{{ estado(f.nodo.estado_desarrollo) }}</td>
                    <td>{{ estado(f.nodo.estado_operativo) }}</td>
                    <td>{{ estado(f.nodo.criticidad) }}</td>
                    <td>{{ medida(f.nodo.cobertura, ' %') }}</td>
                    <td>{{ medida(f.nodo.verificado, ' %') }}</td>
                    <td>{{ medida(f.nodo.pendientes) }}</td>
                    <td>{{ medida(f.nodo.bloqueos) }}</td>
                  </template>
                  <td v-else colspan="8"><control-mapa-etiquetas :nodo="f.nodo" /></td>
                </template>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <p v-if="sinFuente.length" class="small cd-muted mt-3 mb-0">
        <i class="bi bi-info-circle me-1"></i>{{ textoSinFuente }}: sin información, ninguna fuente lo registra todavía.
      </p>
    </div>
  </div>
</template>

<script>
import { ref, computed, onMounted, onBeforeUnmount } from "vue";
import { debounce } from "lodash";
import useMapa from "./useMapa.js";
import ControlMapaEtiquetas from "./ControlMapaEtiquetas.vue";
import ControlMapaAviso from "./ControlMapaAviso.vue";
import { CLASIFICACION, TIPO, estado } from "./controlTextos.js";

const VISTAS = [
    { clave: "arbol", texto: "Árbol", icono: "bi-diagram-3" },
    { clave: "tarjetas", texto: "Tarjetas", icono: "bi-grid" },
    { clave: "tabla", texto: "Tabla", icono: "bi-table" },
];
const ICONOS = {
    area: "bi-folder", componente: "bi-box", funcionalidad: "bi-puzzle", tarea: "bi-card-checklist",
    evidencia: "bi-file-earmark-check", grupo: "bi-collection",
};

export default {
    name: "ControlMapa",
    components: { ControlMapaEtiquetas, ControlMapaAviso },
    emits: ["abrir"],
    setup() {
        const mapa = useMapa();
        const vista = ref("arbol");
        const zoom = ref(100);
        const ruta = ref([]); // por dónde se bajó en la vista de tarjetas

        const camino = computed(() => [
            { id: mapa.raiz.value, nombre: mapa.raiz.value === "busqueda" ? "Resultados" : "MegaISP" },
            ...ruta.value,
        ]);
        const foco = computed(() => camino.value[camino.value.length - 1].id);
        const tarjetas = computed(() => {
            const n = mapa.niveles[foco.value];
            return n ? [...n.fijos, ...n.nodos] : [];
        });
        const avisoNivel = computed(() => {
            const n = mapa.niveles[foco.value];
            if (!n || n.cargando) return "cargando";
            if (n.error) return "error";
            if (!tarjetas.value.length) return "vacio";
            return n.pagina < n.paginas ? "mas" : null;
        });

        function entrar(nodo) {
            ruta.value.push({ id: nodo.id, nombre: nodo.nombre });
            mapa.asegurar(nodo.id);
        }
        const volverA = (i) => { ruta.value = ruta.value.slice(0, i); };

        function filtrarYa() {
            filtrarLuego.cancel();
            ruta.value = [];
            mapa.filtrar();
        }
        const filtrarLuego = debounce(() => { ruta.value = []; mapa.filtrar(); }, 350);
        function limpiar() {
            filtrarLuego.cancel();
            ruta.value = [];
            mapa.limpiar();
        }

        const nivelRaiz = computed(() => mapa.niveles[mapa.raiz.value]);
        const totalRaiz = computed(() => {
            const n = nivelRaiz.value;
            if (!n || !n.pagina) return "";
            return mapa.raiz.value === "busqueda" ? `${n.total} componente(s)` : `${n.total} área(s)`;
        });
        const resumenRaiz = computed(() => (mapa.raiz.value === "raiz" && nivelRaiz.value?.padre?.resumen
            ? nivelRaiz.value.padre : null));
        const inventarioVacio = computed(() => resumenRaiz.value?.resumen.total === 0);
        const textoSinFuente = computed(() => mapa.sinFuente.value
            .map((s) => s.charAt(0).toUpperCase() + s.slice(1)).join(" y "));

        onMounted(() => mapa.asegurar("raiz"));
        onBeforeUnmount(() => filtrarLuego.cancel());

        return {
            ...mapa, vista, zoom, camino, foco, tarjetas, avisoNivel, entrar, volverA, filtrarYa, filtrarLuego, limpiar,
            totalRaiz, resumenRaiz, inventarioVacio, textoSinFuente,
            recargarVisible: () => mapa.recargar([mapa.raiz.value, foco.value]),
            icono: (n) => ICONOS[n.nivel] || "bi-dot",
            medida: (v, sufijo = "") => (v === null || v === undefined ? "Sin información" : `${v}${sufijo}`),
            VISTAS, CLASIFICACION, TIPO, estado, CRITICIDADES: ["baja", "media", "alta", "critica"],
        };
    },
};
</script>
