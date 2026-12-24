<template>
  <div class="q-pa-md">
    <q-card>
      <q-table
        v-table-resizable="visibleColumns"
        :id="idTable"
        :title="`${list}`"
        :rows="rows"
        :columns="columns"
        :visible-columns="visibleColumns"
        :filter="search"
        :dark="darkMode"
        no-data-label="No hay elementos para mostrar"
        :rows-per-page-label="'Elementos por página'"
        :rows-per-page-options="rowPerPageOptions"
        v-model:pagination="pagination"
        binary-state-sort
        @request="onRequest"
        :loading="loading"
        v-model:selected="selectedRows"
        :selection="selectedTableMultiple ? 'multiple' : 'single'"
        :selected-rows-label="
          (numberOfRows) =>
            `${numberOfRows} ${
              numberOfRows > 1 ? 'elementos seleccionados' : 'elemento seleccionado'
            }`
        "
        class="q-pa-sm tabla-listado tabla-listado-llena"
        @mouseover="tituloSiCorta"
      >
        <template v-slot:top="props">
          <div class="d-flex flex-wrap gap-2 mb-2">
            <div class="text-h6">{{ list }}</div>
            <div class="float-right">
              <VueDatePicker
                v-model="fechaCorte"
                position="right"
                locale="es"
                :teleport="true"
                placeholder="Fecha de Corte"
                range
                multi-calendars
                style="width: 350px"
                :dark="darkMode"
              >
              </VueDatePicker>
            </div>

            <select-filter
              v-if="prefsListas"
              :options="array_all_status"
              :id="idTable"
              name="client_main_information.estado"
              :initial="guardado.estado"
              @setFilter="setFilter"
            >
            </select-filter>
            <div v-if="array_tipos_cliente && prefsListas" class="d-flex align-items-center gap-2">
              <select-filter
                :options="array_tipos_cliente"
                :id="`${idTable}_tipo`"
                name="client_additional_information.tipo_cliente"
                label="Tipo de cliente"
                :initial="guardado.tipo"
                @setFilter="setFilter"
              >
              </select-filter>
            </div>
            <a
              class="btn btn-success waves-effect waves-light"
              v-if="add"
              :href="`/${module}/crear`"
            >
              {{ add }}
            </a>
          </div>
          <div class="d-flex ms-auto align-items-center">
            <div v-if="lengthButtons">
              <a
                v-for="button in buttons"
                :href="button.href"
                :class="button.class"
                :id="button.id"
              >
                <i :class="button.iclass"></i>
              </a>
            </div>
            <div class="d-flex align-items-center">
              <!-- Controles agrupados en un solo menú (3 puntos a la IZQUIERDA del buscador) -->
              <q-btn flat round dense icon="mdi-dots-vertical" class="dt-actions-toggle"
                :dark="darkMode" aria-label="Acciones de la tabla" style="margin-right: 4px">
                <q-menu anchor="bottom left" self="top left" :dark="darkMode"
                  transition-show="jump-down" transition-hide="jump-up">
                  <q-list style="min-width: 220px">
                    <q-item clickable v-close-popup data-bs-toggle="modal" data-bs-target="#modaleditcolumn">
                      <q-item-section avatar><q-icon name="mdi-view-column" style="color: #85B7EB" /></q-item-section>
                      <q-item-section>Ver columnas</q-item-section>
                    </q-item>
                    <q-item clickable v-close-popup @click="resetTable">
                      <q-item-section avatar><q-icon name="mdi-refresh" style="color: #34D399" /></q-item-section>
                      <q-item-section>Actualizar</q-item-section>
                    </q-item>
                    <q-item clickable v-close-popup @click="toogleBackgroundColor">
                      <q-item-section avatar><q-icon name="mdi-palette" style="color: #ED93B1" /></q-item-section>
                      <q-item-section>Alternar colores de estado</q-item-section>
                    </q-item>
                    <q-item clickable v-close-popup @click="guardarPredeterminados">
                      <q-item-section avatar><q-icon name="mdi-star-outline" style="color: #FBBF24" /></q-item-section>
                      <q-item-section>Usar filtros actuales como predeterminados</q-item-section>
                    </q-item>
                    <q-separator />
                    <q-item-label header class="q-py-xs">Estilo de estado</q-item-label>
                    <q-item clickable v-close-popup @click="setRowStatusStyle('underline')">
                      <q-item-section avatar>
                        <q-icon :name="rowStatusStyle === 'underline' ? 'mdi-check' : 'mdi-format-underline'"
                          :style="{ color: rowStatusStyle === 'underline' ? '#34D399' : '#85B7EB' }" />
                      </q-item-section>
                      <q-item-section>Subrayado</q-item-section>
                    </q-item>
                    <q-item clickable v-close-popup @click="setRowStatusStyle('filled')">
                      <q-item-section avatar>
                        <q-icon :name="rowStatusStyle === 'filled' ? 'mdi-check' : 'mdi-format-color-fill'"
                          :style="{ color: rowStatusStyle === 'filled' ? '#34D399' : '#ED93B1' }" />
                      </q-item-section>
                      <q-item-section>Relleno</q-item-section>
                    </q-item>
                    <q-separator />
                    <q-item clickable v-close-popup @click="props.toggleFullscreen">
                      <q-item-section avatar><q-icon name="mdi-fullscreen" style="color: var(--mn-principal-texto)" /></q-item-section>
                      <q-item-section>{{ props.inFullscreen ? 'Salir de pantalla completa' : 'Expandir pantalla' }}</q-item-section>
                    </q-item>
                    <q-item clickable v-close-popup @click="exportTable(columns, rows, list, visibleColumns)">
                      <q-item-section avatar><q-icon name="mdi-download" style="color: #EF9F27" /></q-item-section>
                      <q-item-section>Exportar</q-item-section>
                    </q-item>
                  </q-list>
                </q-menu>
              </q-btn>
              <q-input
                class="dt-search mb-0"
                dense
                v-model="search"
                :placeholder="placeholderBusqueda"
                outlined
                style="margin-left: 8px; margin-right: 10px"
                :dark="darkMode"
                @keyup.enter="searchNow"
              >
              </q-input>
            </div>
          </div>
        </template>

        <template v-slot:header="props">
          <q-tr :props="props">
            <q-th
              style="width: 20px !important"
              v-if="selectedTable && selectedTableMultiple"
            >
              <q-checkbox v-model="props.selected" dense :dark="darkMode" />
            </q-th>
            <q-th
              v-for="col in props.cols"
              :key="col.name"
              :props="props"
              :style="{ width: col.name === 'id' ? '20px' : '' }"
              class="max-w-200"
            >
              {{ col.label }}
            </q-th>
          </q-tr>
        </template>

        <template #body="props">
          <q-tr
            :props="props"
            :class="{
              Activo: checkClass(props['key'], 'Activo'),
              Bloqueado: checkClass(props['key'], 'Bloqueado'),
              Inactivo: checkClass(props['key'], 'Inactivo'),
              Nuevo: checkClass(props['key'], 'Nuevo'),
              Cancelado: checkClass(props['key'], 'Cancelado'),
              Desinstalado: checkClass(props['key'], 'Desinstalado'),
            }"
          >
            <q-td style="width: 20px !important" v-if="selectedTable">
              <q-checkbox v-model="props.selected" dense :dark="darkMode" />
            </q-td>
            <template v-for="col in columns">
              <q-td :key="col.name" v-if="visibleColumns.includes(col.name)">
                <span v-if="col.name === 'status_smart'"
                  ><q-icon
                    :name="getOnuStatusIcon(props.row.status_smart)"
                    :color="getOnuStatusClass(props.row.status_smart)"
                    size="sm"
                  >
                    <q-tooltip>
                      {{ props.row.status_smart }}
                    </q-tooltip>
                  </q-icon>
                </span>
                <span v-else-if="col.name === 'client_main_information.estado' && props.row[col.name]">
                  <span class="badge" :class="clientStatusMeta(props.row[col.name]).bsClass">
                    {{ props.row[col.name] }}
                  </span>
                </span>
                <span v-else-if="col.name === 'modem_sn'">
                  <template v-if="props.row.serie_equipo">
                    {{ props.row.serie_equipo.slice(-8) }}
                    <q-badge
                      rounded
                      :style="{ backgroundColor: origenBadgeColor(props.row.serie_equipo_origen) }"
                      class="q-ml-xs"
                    >
                      <q-tooltip>
                        Serial completo: {{ props.row.serie_equipo }} -- Origen: {{ origenLabel(props.row.serie_equipo_origen) }}
                      </q-tooltip>
                    </q-badge>
                  </template>
                  <span v-else>{{ props.row.modem_sn }}</span>
                </span>
                <span v-html="props.row[col.name]" v-else></span>
              </q-td>
            </template>
          </q-tr>
        </template>

        <template v-slot:no-data>
          <div class="full-width column flex-center q-gutter-sm q-py-md">
            <template v-if="busquedaV2 && search && !ampliadaYaIntentada">
              <div>Sin coincidencias en tus columnas visibles</div>
              <q-btn
                color="primary"
                outline
                dense
                no-caps
                label="Buscar en todos los campos"
                @click="buscarEnTodosLosCampos"
              />
            </template>
            <template v-else>
              <div>No hay elementos para mostrar</div>
            </template>
          </div>
        </template>

        <template v-slot:bottom-row>
          <q-tr>
            <q-td colspan="100%">
              <div>Nuevo - Cliente recien convertido sin servicios</div>
              <div>Activo - Clientes Activos</div>
              <div>Bloqueados - Clientes morosos que no han pagado sus servicios</div>
              <div>
                Inactivos - Clientes recurrentes, morosos, que se les vencio el periodo de
                gracia
              </div>
              <div>Cancelado - Cliente eliminado que hay esta en base de datos</div>
              <div>Desinstalado - Equipo retirado; no se factura ni se reactiva al pagar</div>
            </q-td>
          </q-tr>
        </template>

        <template v-slot:pagination="scope">
          <span class="pagination-text">
            {{ paginationText }}
          </span>

          <button
            v-if="scope.pagesNumber > 2"
            class="pagination-btn"
            :disabled="scope.isFirstPage"
            @click="scope.firstPage"
          >
            <i class="fas fa-angle-double-left"></i>
          </button>

          <button
            class="pagination-btn"
            :disabled="scope.isFirstPage"
            @click="scope.prevPage"
          >
            <i class="fas fa-angle-left"></i>
          </button>

          <button
            class="pagination-btn"
            :disabled="scope.isLastPage"
            @click="scope.nextPage"
          >
            <i class="fas fa-angle-right"></i>
          </button>

          <button
            v-if="scope.pagesNumber > 2"
            class="pagination-btn"
            :disabled="scope.isLastPage"
            @click="scope.lastPage"
          >
            <i class="fas fa-angle-double-right"></i>
          </button>
        </template>
      </q-table>
    </q-card>
  </div>

  <ModalCentrado
    id="modaleditcolumn"
    :modalTitle="modalTitle"
    labelledby="labelledby"
    @submit="onSubmit"
    style="z-index: 99999"
  >
    <div class="row">
      <div class="col-sm-12">
        <p>
          Para mostrar los campos de la tabla, seleccione la casilla de verificación
          correspondiente.
        </p>
        <p v-if="busquedaV2" class="text-muted small">
          <i class="fas fa-info-circle mr-1"></i>
          Las columnas activas también definen dónde busca el buscador.
        </p>
      </div>
      <div class="col-sm-12">
        <label for="search-column-datatable">Buscar</label>
        <div class="search-box">
          <input
            type="text"
            class="form-control"
            id="search-column-datatable"
            v-model="searchColumns"
          />
        </div>
      </div>
    </div>

    <form
      method="POST"
      @submit.prevent="onSubmit"
      @change="dataForm.data.errors.clear($event.target.name)"
      @keydown="dataForm.data.errors.clear($event.target.name)"
    >
      <template v-for="val in fieldsJson">
        <ComponentFormDefault
          v-if="val.include && val.field !== 'status_smart'"
          :json="val"
          :errors="dataForm.data.errors"
          :key="val"
          v-model="dataForm.data[val.field]"
          @update-field="updateThisField"
          @clear-error="clearError"
        />
      </template>
    </form>
  </ModalCentrado>

  <EditId :iDClient="iDClient" :module="module" @resetTable="resetTable"> </EditId>
</template>

<script>
import { ref, watch, reactive, onMounted, computed, onUnmounted, getCurrentInstance } from "vue";
import { debounce } from "lodash";
import {
  requestColumnsDatatableByModule,
  requestAllColumnsDatatableByModule,
  requestColumnsDatatableByModuleExceptColumns,
} from "../../../helpers/Request";
import ComponentFormDefault from "../../../components/ComponentFormDefault";
import Form from "../../../helpers/Form";
import { tituloSiCorta } from "../../../helpers/tablaListado.js";
import { clientStatusMeta } from "../../../helpers/clientStatus";

import ModalCentrado from "../../../shared/ModalCentrado.vue";
import SelectFilter from "./helpers/SelectFilter.vue";
import { exportTable, dataToFindExport } from "../../../helpers/ExportTablaExcel";
import { showLoading, hideLoading } from "../../../helpers/loading";
import EditId from "./helpers/EditId.vue";
import VueDatePicker from "@vuepic/vue-datepicker";
import "@vuepic/vue-datepicker/dist/main.css";
import { darkMode, rowStatusStyle, setRowStatusStyle } from "../../../hook/appConfig";
import { useOlts } from "../../../composables/useOlts";
import { useTableUrlState } from "../../../hook/useTableUrlState";
import { usePreferenciasVista } from "../../../composables/usePreferenciasVista.js";

export default {
  name: "DatatableClient",
  props: {
    idTable: {
      type: String,
      default: "table",
    },
    buttons: {
      type: Object,
      default: {},
    },
    module: String,
    model: {
      type: String,
      default: "",
    },
    list: {
      type: String,
      default: "",
    },
    add: {
      type: String,
      default: "",
    },
    editButton: {
      type: Object,
      default: {},
    },
    cssCard: {
      type: Boolean,
      default: true,
    },
    buttonsInsideDatatable: {
      type: Array,
      default: [],
    },
    id: {
      type: String,
      default: null,
    },
    filters: {
      type: Object,
      default: {},
    },
    status: {
      type: String,
    },
    array_all_status: {
      type: String,
    },
    array_tipos_cliente: {
      type: String,
    },
    color_datatable: {
      type: String,
    },
    rowKey: {
      type: String,
      default: "id",
    },
    selectedTableMultiple: {
      type: Boolean,
      default: true,
    },
    selectedTable: {
      type: Boolean,
      default: true,
    },
    expandedTable: {
      type: Boolean,
      default: true,
    },
    all_columns_by_module: {
      type: String,
    },
    header_columns_by_module: {
      type: String,
    },
    busqueda_v2_habilitado: {
      type: String,
      default: "0",
    },
    busqueda_campos_buscables: {
      type: String,
      default: "[]",
    },
  },
  components: {
    VueDatePicker,
    ComponentFormDefault,
    ModalCentrado,
    SelectFilter,
    EditId,
  },
  emits: [
    "item-delete",
    "table",
    "clientbillingtable",
    "bundleservicetable",
    "internetservicetable",
    "vozservicetable",
    "cabletvtable",
    "bundle",
    "customservicetable",
  ],
  setup(props, { emit }) {
      const ns = `.leak983-datatableClient-${getCurrentInstance().uid}`;
      onUnmounted(() => {
          $(document).off(ns);
      });
    const { getOnuStatusClass, getOnuStatusIcon } = useOlts();
    const lengthButtons = _.values(props.buttons).length;
    const headers = ref(JSON.parse(props.header_columns_by_module));
    const allHeaders = ref(JSON.parse(props.all_columns_by_module));

    // Buscador v2 (item #9990812, Fase 2/3 de #9990803). Con el flag apagado (default)
    // ninguno de estos refs cambia el comportamiento visible del datatable.
    const busquedaV2 = ref(props.busqueda_v2_habilitado === "1");
    const camposBuscables = ref(JSON.parse(props.busqueda_campos_buscables || "[]"));
    const ampliadaActiva = ref(false);
    const ampliadaYaIntentada = ref(false);

    const placeholderBusqueda = computed(() => {
      if (!busquedaV2.value) return "Buscar";
      const visibles = headers.value
        .filter((h) => camposBuscables.value.includes(h.name))
        .map((h) => h.label);
      if (visibles.length === 0) return "Buscar";
      const mostrar = visibles.slice(0, 4);
      const sufijo = visibles.length > 4 ? "…" : "";
      return `Buscar en: ${mostrar.join(", ")}${sufijo}`;
    });
    const data = ref(null);
    const modalTitle = ref("Mostrar Columnas / Ocultar Columnas");
    const fieldsJson = ref({});
    const dataForm = reactive({
      data: new Form({}),
    });

    // Estado que sobrevive a entrar a un cliente y volver (spa-nav remonta la vista) y a F5. Se lee
    // antes de crear los refs para que la PRIMERA petición ya salga con estos valores. El término
    // de búsqueda nunca va en la URL (#9990815): tablaUrl lo guarda en history.state.
    const OPCIONES_POR_PAGINA = [5, 10, 15, 25, 50, 100, 500, 1000, 10000, 0];
    // Orden por defecto explícito: cliente más nuevo (id más alto) primero.
    // descending:true → la primera petición manda dir=true → backend ORDER BY id DESC,
    // y la flecha de Quasar (↓) queda coherente con los datos (fix #110).
    const PAGINACION_INICIAL = { sortBy: "id", descending: true, page: 1, rowsPerPage: 50 };
    const CAMPO_ESTADO = "client_main_information.estado";
    const CAMPO_TIPO = "client_additional_information.tipo_cliente";

    const tablaUrl = useTableUrlState({
      parametros: ["page", "rowsPerPage", "sortBy", "descending", "estado", "tipo", "fechaCorte", "ampliada"],
    });

    // La URL se puede editar o quedar vieja: lo que no sea válido vuelve a su valor por defecto.
    // Ordenar por una columna oculta daría error en el servidor, que solo une las visibles.
    const leerEstadoGuardado = () => {
      const { url, privado } = tablaUrl.leer();
      const paginacion = { ...PAGINACION_INICIAL };

      if (/^\d+$/.test(url.rowsPerPage ?? "") && OPCIONES_POR_PAGINA.includes(Number(url.rowsPerPage))) {
        paginacion.rowsPerPage = Number(url.rowsPerPage);
      }
      if (/^[1-9]\d*$/.test(url.page ?? "") && paginacion.rowsPerPage !== 0) {
        paginacion.page = Number(url.page);
      }
      const ordenables = headers.value.map((h) => h.name).filter((name) => name !== "action");
      if (ordenables.includes(url.sortBy)) {
        paginacion.sortBy = url.sortBy;
      }
      if (url.descending === "0") {
        paginacion.descending = false;
      }

      const estadosValidos = Object.keys(JSON.parse(props.array_all_status || "{}"));
      const estado = (url.estado ?? "").split(",").filter((e) => estadosValidos.includes(e));
      const tiposValidos = Object.keys(JSON.parse(props.array_tipos_cliente || "{}"));
      const tipo = (url.tipo ?? "").split(",").filter((t) => tiposValidos.includes(t));

      // Se guarda el instante exacto: el servidor interpreta estas fechas en UTC, así que rehacerlas
      // solo con el día podría cambiar el resultado del filtro.
      // Un solo día elegido con un clic llega como una fecha: el selector lo maneja como [día, null].
      const fechas = (url.fechaCorte ?? "").split(",").filter(Boolean).map((f) => new Date(f));
      const fechasValidas = fechas.length <= 2 && fechas.length > 0 && fechas.every((f) => !isNaN(f));
      const fechaCorte = fechasValidas ? (fechas.length === 1 ? [fechas[0], null] : fechas) : "";

      const filtros = {};
      if (estado.length > 0) filtros[CAMPO_ESTADO] = estado;
      if (tipo.length > 0) filtros[CAMPO_TIPO] = tipo;
      if (fechaCorte) filtros.fecha_corte = fechaCorte;

      const search = typeof privado.search === "string" ? privado.search : "";

      return {
        hayFiltroEnUrl: estado.length > 0 || tipo.length > 0,
        paginacion,
        estado,
        tipo,
        fechaCorte,
        filtros,
        search,
        ampliada: url.ampliada === "1" && search !== "" && busquedaV2.value,
      };
    };
    const guardado = leerEstadoGuardado();
    const prefsListas = ref(false);
    const preferencias = usePreferenciasVista("clientes");
    ampliadaActiva.value = guardado.ampliada;

    const fechaCorte = ref(guardado.fechaCorte);
    const search = ref(guardado.search);
    const loading = ref(false);
    let currentAbortController = null;

    const searchColumns = ref("");
    const ffilters = ref(guardado.filtros);

    const columns = ref([]);
    const rows = ref([]);
    const visibleColumns = ref([]);
    const showHeaders = ref();
    const rowPerPageOptions = ref(OPCIONES_POR_PAGINA);
    const iDClient = ref(null);
    const isUpdatedColorDatatable = ref(false);

    const headerColumns = ref([]);
    const expandedRows = ref([]);
    const selectedRows = ref([]);
    const expandAfterColumn = ref(null);
    const menuChangeExpand = ref(null);
    const columnsToExpand = ref([]);

    onMounted(async () => {
      try {
        const guardadas = await preferencias.cargar();
        const validos = (campo, json) => {
          const lista = Array.isArray(guardadas[campo]) ? guardadas[campo] : [];
          const claves = Object.keys(JSON.parse(json || "{}"));
          return lista.filter((v) => claves.includes(v));
        };
        if (!guardado.hayFiltroEnUrl) {
          const estado = validos("estado", props.array_all_status);
          const tipo = validos("tipo", props.array_tipos_cliente);
          guardado.estado = estado;
          guardado.tipo = tipo;
          const filtros = { ...ffilters.value };
          if (estado.length) filtros[CAMPO_ESTADO] = estado;
          if (tipo.length) filtros[CAMPO_TIPO] = tipo;
          ffilters.value = filtros;
        }
        if (typeof guardadas.colores_estado === "boolean") colorBlackAndWhite.value = guardadas.colores_estado;
      } catch (error) {
        window.console.error("No se pudieron leer las preferencias del listado:", error);
      }
      prefsListas.value = true;

      // FR-02 (#536): eliminar ya no pasa por «Cancelado» (que ahora es un estado de baja que se
      // elige en la ficha): borra definitivamente y exige escribir ELIMINAR.
      $(document).on("click" + ns, `#${props.idTable} .fa-trash`, async function (e) {
        const id = $(e.target).parent().attr("id-item");
        const escrito = window.prompt(
          `Eliminar al cliente #${id} borra su registro y todo su historial de forma definitiva. No se puede deshacer.\n\n` +
            "Para darlo de baja sin borrar nada, cambia su estado a «Cancelado» en su ficha.\n\n" +
            "Escribe ELIMINAR para confirmar:"
        );
        if (escrito === null) {
          return;
        }
        if (escrito.trim() !== "ELIMINAR") {
          toastr.warning("No se eliminó: hay que escribir ELIMINAR.", "Clientes");
          return;
        }
        try {
          await axios.post(`/${props.module}/destroy/${id}`, { confirmacion: "ELIMINAR" });
          toastr.success("Cliente eliminado definitivamente.", "Clientes");
          emit("item-delete");
          resetTable();
        } catch (error) {
          toastr.error(error.response?.data?.error || "No se pudo eliminar al cliente.", "Clientes");
        }
      });

      $(document).on("click" + ns, `#${props.idTable} .edit_id`, function (e) {
        iDClient.value = $(e.target).parent().attr("id-item");
        window.bootstrap.Modal.getOrCreateInstance(document.getElementById('modaleditIdClient')).show();
      });

      let showInHedaer = headers.value.length;
      showHeaders.value = showInHedaer;
      visibleColumns.value = _.map(headers.value, (v) => v.name);
      let temp = _.mapKeys(allHeaders.value, (h) => h.name);
      temp = _.mapValues(temp, (h) => {
        return {
          value: visibleColumns.value.includes(h.name),
          field: h.name,
          include: true,
          label: h.label,
          type: "input-checkbox-left-order",
        };
      });

      temp.module = {
        value: props.model,
        include: false,
      };
      tempToFilter.value = temp;
      fieldsJson.value = temp;
      dataForm.data = new Form(fieldsJson.value);

      if (headers.value) {
        await getRowsByModule(
          _.map(headers.value, (v) => v.name),
          showHeaders.value,
          props.filters,
          currentSortColumn.value,
          pagination.value.descending,
          search.value
        );
      }
    });
    const tempToFilter = ref({});

    // Colores de estado: preferencia del usuario (clientes.colores_estado); sin ella rige el valor
    // que traía el módulo, como antes.
    const colorBlackAndWhite = ref(props.color_datatable == 1);
    const toogleBackgroundColor = async () => {
      colorBlackAndWhite.value = !colorBlackAndWhite.value;
      resetTable();
      try {
        await preferencias.guardar("colores_estado", colorBlackAndWhite.value);
      } catch (error) {
        toastr.error("No se pudo guardar la preferencia de colores.", "Clientes");
      }
    };

    // Estado/tipo predeterminados: se aplican solo si la URL no trae filtros (URL > preferencia).
    const guardarPredeterminados = async () => {
      try {
        for (const [nombre, campo] of [["estado", CAMPO_ESTADO], ["tipo", CAMPO_TIPO]]) {
          const valores = ffilters.value[campo] ?? [];
          if (valores.length) await preferencias.guardar(nombre, valores);
          else await preferencias.restablecer(nombre);
        }
        toastr.success("Al entrar a Clientes verás estos filtros de estado y tipo.", "Clientes");
      } catch (error) {
        toastr.error("No se pudieron guardar los predeterminados.", "Clientes");
      }
    };
    watch(searchColumns, () => {
      const searchTerm = searchColumns.value.toLowerCase();
      const filteredFields = Object.keys(fieldsJson.value)
        .filter((key) => {
          const field = fieldsJson.value[key];
          return (
            key.toLowerCase().includes(searchTerm) ||
            (field.label && field.label.toLowerCase().includes(searchTerm))
          );
        })
        .reduce((filtered, key) => {
          filtered[key] = fieldsJson.value[key];
          return filtered;
        }, {});

      if (searchColumns.value == "") {
        fieldsJson.value = tempToFilter.value;
      } else {
        fieldsJson.value = filteredFields;
      }
    });

    const onSubmit = () => {
      dataForm.data
        .submit("post", "/update-column-by-user", "update")
        .then((response) => {
          if (response.columns) {
            let columns = response.columns;
            const trueProperties = Object.entries(columns)
              .filter(([key, value]) => value === true)
              .map(([key]) => key);
            visibleColumns.value = trueProperties;
            location.reload();

            window.bootstrap.Modal.getInstance(document.getElementById('modaleditcolumn'))?.hide();
          }
        });
    };

    const updateThisField = ({ field, value }) => {
      dataForm.data[field] = value;
    };

    const clearError = ({ field }) => {
      dataForm.data.errors.clear(field);
    };

    const hasActionColumn = (requestedColumns) => {
      return _.filter(requestedColumns, (v) => {
        return v.label == "Acciones";
      }).length;
    };

    const getActionColumn = (requestedColumns) => {
      return _.filter(requestedColumns, (v) => {
        return v.label == "Acciones";
      })[0];
    };

    const currentSortColumn = ref(guardado.paginacion.sortBy);

    const pagination = ref({ ...guardado.paginacion, rowsNumber: 0 });

    const startPagination = ref((guardado.paginacion.page - 1) * guardado.paginacion.rowsPerPage);
    const paginationText = computed(() => {
      const startItem = startPagination.value + 1;
      const endItem = Math.min(
        pagination.value.page * pagination.value.rowsPerPage,
        pagination.value.rowsNumber
      );
      return `${startItem}-${endItem} of ${pagination.value.rowsNumber}`;
    });

    const getRowsByModule = async (colss, showInHeader, filters, order = currentSortColumn.value, dir = pagination.value.descending, searchTerm = "") => {
      let taked = _.take(colss, showInHeader);
      let columnS = _.map(colss, (e) => {
        return { data: e };
      });
      const url = `/${props.module}/table`;
      let allRows = null;
      let col = [];

      if (currentAbortController) {
        currentAbortController.abort();
      }
      currentAbortController = new AbortController();

      loading.value = true;
      try {
        const response = await axios.post(url, {
          data: {
            columns: columnS,
            search: searchTerm,
            filters: filters,
            additionalFilter: ffilters.value,
            ampliada: ampliadaActiva.value,
          },
          order: order,
          limits: pagination.value.rowsPerPage,
          start: startPagination.value,
          dir: dir,
          color_active: colorBlackAndWhite.value,
          is_update_color: false,
        }, { signal: currentAbortController.signal });

        // Descarta la respuesta si el input ya tiene un término diferente.
        if (searchTerm !== search.value) {
          loading.value = false;
          return;
        }

        dataToFindExport.value = {
          data: {
            columns: columnS,
            search: searchTerm,
            filters: filters,
            additionalFilter: ffilters.value,
            ampliada: ampliadaActiva.value,
          },
          order: order,
          limits: pagination.value.rowsPerPage,
          start: startPagination.value,
          dir: dir,
          color_active: colorBlackAndWhite.value,
          is_update_color: false,
          url: url,
        };
        allRows = response.data.data;
        if (ampliadaActiva.value) {
          // Ya se intentó "buscar en todos los campos" para este término: no repetir el
          // botón aunque siga sin haber coincidencias (evita el ciclo D3.3).
          ampliadaYaIntentada.value = true;
        }
        colorBlackAndWhite.value = response.data.color_datatable;
        allHeaders.value.sort((a, b) => {
          return parseInt(a.order) - parseInt(b.order);
        });
        allHeaders.value.forEach((header) => {
          if (visibleColumns.value.includes(header.name)) {
            let val = {
              name: header.name,
              label: header.label,
              align: "left",
              field: (row) => row[header.name],
              format: (val) => `${val}`,
              sortable: header.name != "action",
            };
            col.push(val);
          }
        });

        pagination.value.rowsNumber = response.data.recordsFiltered;
      } catch (error) {
        if (axios.isCancel(error) || error.name === 'CanceledError') {
          loading.value = false;
          return;
        }
        console.error(error);
        toastr.error("No se pudo cargar el listado de clientes.", "Clientes");
        loading.value = false;
        return;
      }

      columns.value = Object.values(col);
      rows.value = Object.values(allRows);

      loading.value = false;
      tablaUrl.restaurarScroll();
    };

    const pagesNumber = computed(() => {
      return Math.ceil(rows.length / pagination.value.rowsPerPage);
    });

    const onRequestDebounced = debounce((props) => {
      currentSortColumn.value = props.pagination.sortBy;
      const { page, rowsPerPage, sortBy, descending } = props.pagination;
      pagination.value.page = page;
      pagination.value.rowsPerPage = rowsPerPage;
      pagination.value.sortBy = sortBy;
      pagination.value.descending = descending;

      startPagination.value = (page - 1) * rowsPerPage;

      resetTable();
    }, 1000);

    // spa-nav desmonta esta vista al navegar: si no se cancela, la petición sale igual, ya sin tabla.
    onUnmounted(() => onRequestDebounced.cancel());

    function onRequest(props) {
      if (props.filter != "") {
        onRequestDebounced(props);
      } else {
        onRequestDebounced.cancel();
        currentSortColumn.value = props.pagination.sortBy;
        const { page, rowsPerPage, sortBy, descending } = props.pagination;
        pagination.value.page = page;
        pagination.value.rowsPerPage = rowsPerPage;
        pagination.value.sortBy = sortBy;
        pagination.value.descending = descending;
        pagination.value.rowsPerPage = props.pagination.rowsPerPage;
        startPagination.value = (page - 1) * rowsPerPage;

        resetTable();
      }
    }

    const resetTable = () => {
      getRowsByModule(
        _.map(headers.value, (v) => v.name),
        showHeaders.value,
        props.filters,
        currentSortColumn.value,
        pagination.value.descending,
        search.value
      );
    };

    // Enter en el buscador → búsqueda inmediata (conserva el debounce al teclear).
    const searchNow = () => {
      onRequestDebounced.cancel();
      pagination.value.page = 1;
      startPagination.value = 0;
      resetTable();
    };

    // Buscador v2 (D3.3): un término nuevo olvida el intento de búsqueda ampliada anterior.
    watch(search, () => {
      ampliadaActiva.value = false;
      ampliadaYaIntentada.value = false;
      // La petición sale con debounce: sin esto, la página anterior quedaría guardada con el término nuevo.
      pagination.value.page = 1;
      startPagination.value = 0;
    });

    // Botón "Buscar en todos los campos" del estado de cero resultados (D3.3).
    const buscarEnTodosLosCampos = () => {
      ampliadaActiva.value = true;
      resetTable();
    };

    watch(fechaCorte, () => {
      ffilters.value = {
        ...ffilters.value,
        fecha_corte: fechaCorte.value,
      };
      resetTable();
    });

    // #988: hay más de un filtro de este tipo: se juntan, y el que queda vacío ya no filtra.
    const setFilter = (obj) => {
      const siguiente = { ...ffilters.value, ...obj };
      Object.keys(obj).forEach((clave) => {
        if (Array.isArray(siguiente[clave]) && !siguiente[clave].length) delete siguiente[clave];
      });
      ffilters.value = siguiente;
      resetTable();
    };

    // Los valores por defecto se omiten para mantener la URL limpia.
    const guardarEstadoTabla = () => {
      const { page, rowsPerPage, sortBy, descending } = pagination.value;
      const estado = ffilters.value[CAMPO_ESTADO] ?? [];
      const tipo = ffilters.value[CAMPO_TIPO] ?? [];
      const fechas = Array.isArray(fechaCorte.value) ? fechaCorte.value.filter(Boolean) : [];

      tablaUrl.guardar(
        {
          page: page !== PAGINACION_INICIAL.page ? String(page) : null,
          rowsPerPage: rowsPerPage !== PAGINACION_INICIAL.rowsPerPage ? String(rowsPerPage) : null,
          sortBy: sortBy && sortBy !== PAGINACION_INICIAL.sortBy ? sortBy : null,
          descending: descending === false ? "0" : null,
          estado: estado.length > 0 ? estado.join(",") : null,
          tipo: tipo.length > 0 ? tipo.join(",") : null,
          fechaCorte: fechas.length > 0 ? fechas.map((f) => new Date(f).toISOString()).join(",") : null,
          ampliada: ampliadaActiva.value ? "1" : null,
        },
        search.value !== "" ? { search: search.value } : {}
      );
    };

    watch(
      [
        search,
        () => pagination.value.page,
        () => pagination.value.rowsPerPage,
        () => pagination.value.sortBy,
        () => pagination.value.descending,
        ffilters,
        fechaCorte,
        ampliadaActiva,
      ],
      guardarEstadoTabla
    );

    watch(loading, () => {
      if (loading.value) {
        showLoading();
      } else {
        hideLoading();
      }
    });

    const checkClass = (html, classSelected) => {
      return $(html).hasClass(classSelected);
    };

    watch(expandAfterColumn, () => {
      setExpandFromColumn();
    });

    watch(visibleColumns, () => {
      setExpandFromColumn();
    });

    const getIndexFromColumn = (c) => {
      for (let index = 0; index < expandedRows.value.length; index++) {
        if (c === expandedRows.value[index].name) {
          return index + 1;
        }
      }
      return -1;
    };

    const setExpandFromColumn = () => {
      let cols = columns.value;
      if (
        expandAfterColumn.value !== null &&
        visibleColumns.value.length > getIndexFromColumn(expandAfterColumn.value)
      ) {
        expandedRows.value = cols.filter((c) => visibleColumns.value.includes(c.name));
        headerColumns.value = expandedRows.value.splice(
          0,
          getIndexFromColumn(expandAfterColumn.value)
        );
        const actions = cols.find((c) => c.name === "action");
        if (actions !== undefined && actions !== null) {
          headerColumns.value.push(actions);
          expandedRows.value.splice(expandedRows.value.length - 1, 1);
        }
      } else {
        headerColumns.value = cols;
        expandedRows.value = [];
      }
      columnsToExpand.value = [];
      headerColumns.value.forEach((c) => {
        columnsToExpand.value.push(c);
      });
      expandedRows.value.forEach((c) => {
        columnsToExpand.value.push(c);
      });
    };

    const onChangeColumnExpand = async (c) => {
      showLoading();
      await axios
        .post("/set-column-expand-by-module", {
          module: props.model,
          column: c,
        })
        .then((response) => {
          expandAfterColumn.value = expandAfterColumn.value === c ? null : c;
          menuChangeExpand.value.hide();
          hideLoading();
        })
        .catch((err) => {
          hideLoading();
        });
    };

    const origenBadgeColor = (origen) => {
      switch (origen) {
        case "manual":
          return "#9e9e9e";
        case "olt":
          return "#7dd3fc";
        case "auto":
          return "#34D399";
        default:
          return "#9e9e9e";
      }
    };

    const origenLabel = (origen) => {
      switch (origen) {
        case "manual":
          return "Manual";
        case "olt":
          return "OLT";
        case "auto":
          return "Automatico";
        default:
          return "Sin origen";
      }
    };

    return {
      tituloSiCorta,
      headers,
      allHeaders,
      lengthButtons,
      onSubmit,
      modalTitle,
      fieldsJson,
      dataForm,
      updateThisField,
      clearError,
      search,
      toogleBackgroundColor,
      columns,
      rows,
      visibleColumns,
      pagesNumber,
      pagination,
      rowPerPageOptions,
      onRequest,
      searchColumns,
      setFilter,
      loading,
      exportTable,
      searchNow,
      paginationText,
      iDClient,
      resetTable,
      guardado,
      prefsListas,
      guardarPredeterminados,
      fechaCorte,
      checkClass,
      expandAfterColumn,
      headerColumns,
      expandedRows,
      columnsToExpand,
      onChangeColumnExpand,
      menuChangeExpand,
      selectedRows,
      darkMode,
      rowStatusStyle,
      setRowStatusStyle,
      getOnuStatusClass,
      getOnuStatusIcon,
      busquedaV2,
      placeholderBusqueda,
      ampliadaYaIntentada,
      buscarEnTodosLosCampos,
      origenBadgeColor,
      origenLabel,
    };
  },
};
</script>

<style scoped></style>
