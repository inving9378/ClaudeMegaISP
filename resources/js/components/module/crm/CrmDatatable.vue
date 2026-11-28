<template>
    <div
        class="d-flex flex-wrap gap-2 mb-2 justify-content-end multiple-filters-datatable"
        v-if="lengthMultipleFilters"
    >
        <button
            type="button"
            class="btn btn-outline-primary waves-effect waves-light ms-3"
            data-bs-toggle="modal"
            :data-bs-target="`#multipleFilers_${idTable}`"
        >
            Filtros
        </button>
    </div>
    <FilterDataTable
        :filters="multipleFilters"
        :id="`multipleFilers_${idTable}`"
        title="Filters"
        :key="filtersM"
        @resetFilters="resetTable"
    >
    </FilterDataTable>
    <div class="datatable_base">
        <q-banner
            v-if="loadError"
            class="bg-negative text-white rounded-borders q-mb-md"
            dense
        >
            No se pudieron cargar los datos. Intenta de nuevo.
        </q-banner>
        <q-card>
            <q-table
                v-table-resizable="visibleColumns"
                :id="idTable"
                :rows="rows"
                :columns="columns"
                :visible-columns="visibleColumns"
                :filter="search"
                :row-key="rowKey"
                :dark="darkMode"
                :no-data-label="noDataLabel"
                rows-per-page-label="Elementos por página"
                :loading-label="loadingLabel"
                :selected-rows-label="
                    (numberOfRows) =>
                        `${numberOfRows} ${
                            numberOfRows > 1
                                ? 'elementos seleccionados'
                                : 'elemento seleccionado'
                        }`
                "
                v-model:selected="selectedRows"
                v-model:pagination="pagination"
                binary-state-sort
                @request="onRequest"
                :rows-per-page-options="rowPerPageOptions"
                :loading="loading"
                :selection="selectedTableMultiple ? 'multiple' : 'single'"
                class="q-pa-sm tabla-listado"
                @mouseover="tituloSiCorta"
            >
                <template v-slot:top="props">
                    <div class="d-flex flex-wrap gap-2 mb-2">
                        <div class="text-h6">{{ list }}</div>
                        <template
                            v-for="{ option, indexOpt } in optionsFilters"
                            :key="`opt-filter-${indexOpt}`"
                        >
                            <select-filter
                                :options="option"
                                @setFilter="setFilter"
                            >
                            </select-filter>
                        </template>
                        <a
                            class="btn btn-success waves-effect waves-light ms-auto"
                            v-if="add"
                            :href="`/${module}/crear`"
                        >
                            {{ add }}
                        </a>
                        <slot name="header-extra"></slot>
                    </div>
                    <div class="row">
                        <div class="col d-flex justify-content-end">
                            <template v-if="lengthButtons">
                                <q-btn
                                    v-for="(button, key) in buttons"
                                    :key="key"
                                    no-caps
                                    :class="
                                        button.class || 'btn btn-outline-info'
                                    "
                                    :id="button.id"
                                    :icon="button.iclass"
                                    :label="button.text"
                                    style="margin-right: 15px"
                                    :tag="
                                        isValidHref(button.href)
                                            ? 'a'
                                            : 'button'
                                    "
                                    :href="
                                        isValidHref(button.href)
                                            ? button.href
                                            : undefined
                                    "
                                    :target="
                                        isValidHref(button.href)
                                            ? button.target || '_self'
                                            : undefined
                                    "
                                    :data-bs-target="
                                        !isValidHref(button.href)
                                            ? button.dataBsTarget
                                            : undefined
                                    "
                                    :data-bs-toggle="
                                        !isValidHref(button.href)
                                            ? button.dataBsToogle
                                            : undefined
                                    "
                                />
                            </template>
                            <!-- Controles agrupados en un solo menú (3 puntos a la IZQUIERDA del buscador) -->
                            <q-btn
                                flat round dense
                                icon="mdi-dots-vertical"
                                class="dt-actions-toggle"
                                :dark="darkMode"
                                aria-label="Acciones de la tabla"
                                style="margin-right: 4px"
                            >
                                <q-menu anchor="bottom left" self="top left" :dark="darkMode"
                                    transition-show="jump-down" transition-hide="jump-up">
                                    <q-list style="min-width: 210px">
                                        <q-item clickable v-close-popup @click="showModal = true">
                                            <q-item-section avatar>
                                                <q-icon name="mdi-view-column" style="color: #85B7EB" />
                                            </q-item-section>
                                            <q-item-section>Ver columnas</q-item-section>
                                        </q-item>
                                        <q-item clickable v-close-popup @click="reloadDataTable">
                                            <q-item-section avatar>
                                                <q-icon name="mdi-refresh" style="color: #34D399" />
                                            </q-item-section>
                                            <q-item-section>Actualizar</q-item-section>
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
                                            <q-item-section avatar>
                                                <q-icon name="mdi-fullscreen" style="color: var(--mn-principal-texto)" />
                                            </q-item-section>
                                            <q-item-section>
                                                {{ props.inFullscreen ? 'Salir de pantalla completa' : 'Expandir pantalla' }}
                                            </q-item-section>
                                        </q-item>
                                        <q-item clickable v-close-popup
                                            @click="exportTable(columns, rows, list, visibleColumns)">
                                            <q-item-section avatar>
                                                <q-icon name="mdi-download" style="color: #EF9F27" />
                                            </q-item-section>
                                            <q-item-section>Exportar</q-item-section>
                                        </q-item>
                                    </q-list>
                                </q-menu>
                            </q-btn>
                            <q-input
                                class="dt-search"
                                dense
                                v-model="search"
                                placeholder="Buscar..."
                                outlined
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
                            v-if="
                                selectedTable &&
                                selectedTableMultiple &&
                                headerColumns.length > 0
                            "
                        >
                            <q-checkbox
                                v-model="props.selected"
                                dense
                                :dark="darkMode"
                            />
                        </q-th>
                        <q-th
                            style="width: 20px !important"
                            v-if="expandedTable && expandedRows.length > 0"
                        />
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
                <template v-slot:body="props">
                    <q-tr :props="props">
                        <q-td
                            style="width: 20px !important"
                            v-if="selectedTable && headerColumns.length > 0"
                        >
                            <q-checkbox
                                v-model="props.selected"
                                dense
                                :dark="darkMode"
                            />
                        </q-td>
                        <q-td
                            style="width: 20px !important"
                            v-if="expandedTable && expandedRows.length > 0"
                        >
                            <q-btn
                                size="sm"
                                color="primary"
                                round
                                dense
                                @click="props.expand = !props.expand"
                                :icon="props.expand ? 'remove' : 'add'"
                            />
                        </q-td>
                        <q-td
                            v-for="col in props.cols"
                            :key="col.name"
                            :props="props"
                            :class="getTdClass(props.row, col)"
                            :style="{
                                width: col.name === 'id' ? '20px' : '',
                                'max-width': '250px',
                            }"
                        >
                            <span
                                v-if="isStatusCol(col.name)"
                                class="tc-status"
                                :class="statusClass(props.row[col.name])"
                                >{{ statusText(props.row[col.name]) }}</span
                            >
                            <q-item-label v-else lines="1"
                                ><span v-html="props.row[col.name]"></span
                            ></q-item-label>
                        </q-td>
                    </q-tr>
                    <q-tr
                        v-show="props.expand"
                        :props="props"
                        v-if="expandedTable && expandedRows.length > 0"
                    >
                        <q-td colspan="100%">
                            <q-list dense>
                                <q-item
                                    v-for="(exp, indexExp) in expandedRows"
                                    :key="`expanded-${indexExp}`"
                                >
                                    <q-item-section avatar>
                                        <b>{{ exp.label }}: </b>
                                    </q-item-section>
                                    <q-item-section>
                                        <span
                                            v-html="props.row[exp.name]"
                                        ></span>
                                    </q-item-section>
                                </q-item>
                            </q-list>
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

                <template v-slot:bottom-row="scope">
                    <slot name="bottom-row" v-bind="scope"></slot>
                </template>
            </q-table>
        </q-card>
    </div>

    <modal
        :show="showModal"
        :size="'xs'"
        @update:show="showModal = $event"
        title="Mostrar columnas/Ocultar columnas"
    >
        <template #body>
            <div class="my-3">
                <p>
                    Para mostrar los campos de la tabla, seleccione la casilla
                    de verificación correspondiente.
                </p>
            </div>
            <div
                class="form-check form-switch form-switch-md"
                v-for="(column, index) in defaultColumns"
                :key="index"
            >
                <input
                    class="form-check-input"
                    type="checkbox"
                    v-model="column.visible"
                />
                <label
                    class="form-check-label"
                    @click="column.visible = !column.visible"
                    >{{ column.label }}</label
                >
            </div>
        </template>
        <template #footer>
            <button class="btn btn-primary" @click="saveColumnsTable">
                Guardar
            </button>
        </template>
    </modal>
</template>

<script setup>
import { ref, watch, reactive, onMounted, computed, onUnmounted, getCurrentInstance } from "vue";
import { debounce } from "lodash";
import { initHelperFormField } from "../../../helpers/module/setting_additional_field/helper";
import {
    requestColumnsDatatableByModule,
    requestColumnExpandDtByModule,
    requestAllColumnsDatatableByModule,
} from "../../../helpers/Request";
import Form from "../../../helpers/Form";
import Modal from "../../../shared/ModalSimple.vue";
import { filters, resetDatatable, comunRows } from "../../../helpers/filters";
import {
    exportTable,
    dataToFindExport,
} from "../../../helpers/ExportTablaExcel";
import { showLoading, hideLoading } from "../../../helpers/loading";
import SelectFilter from "../../base/shared/SelectFilter.vue";
import { tituloSiCorta } from "../../../helpers/tablaListado.js";
import FilterDataTable from "../../base/shared/FilterDataTable.vue";
import Swal from "sweetalert2";
import { darkMode, rowStatusStyle, setRowStatusStyle } from "../../../hook/appConfig";
import { useDataTable } from "../../../composables/useDataTable";
import { useTableUrlState } from "../../../hook/useTableUrlState";
import { cloneDeep } from "lodash";

const ns = `.leak983-crmDatatable-${getCurrentInstance().uid}`;
onUnmounted(() => {
    $(document).off(ns);
});

defineOptions({
    name: "Datatable",
});

const props = defineProps({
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
    // #9990601 — mensaje de «sin datos» personalizable. El default conserva EXACTAMENTE el
    // texto anterior, así que el CRM y cualquier otro consumidor no cambian. Existe porque un
    // «No hay elementos para mostrar» genérico no distingue «este vendedor no tiene prospectos»
    // de «la carga falló», y esa ambigüedad hizo diagnosticar un módulo sano como roto.
    noDataLabel: {
        type: String,
        default: "No hay elementos para mostrar",
    },
    persistentFilters: {
        type: Object,
        default: {},
    },
    // Opt-in (#1175, patrón de #1162): conserva búsqueda, página, orden y filas por página al
    // entrar a un registro y volver. La búsqueda va en history.state, nunca en la URL.
    urlState: {
        type: Boolean,
        default: false,
    },
    urlStatePrefix: {
        type: String,
        default: "",
    },
    status: {
        type: String,
    },
    select_filter: {
        type: String,
    },
    multipleFilters: {
        type: Object,
        default: {},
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
    emitsRows: {
        type: Boolean,
        default: false,
    },
    excludeDefaultColumns: {
        type: Array,
        default: [],
    },
    // OPCIONAL (opt-in): pinta una columna como pill de estado (.tc-status). Default null →
    // el CRM y demás consumidores NO cambian. Forma:
    // { column: 'crm_status', map: { Nuevo: 'is-info', Ganado: 'is-ok', ... } }.
    statusBadge: {
        type: Object,
        default: null,
    },
    // OPCIONAL: overlay de carga a pantalla completa. Default true = comportamiento actual
    // (CRM igual). En false, la carga se muestra SOLO con el loading del q-table (no tapa la vista).
    overlayLoading: {
        type: Boolean,
        default: true,
    },
    // Texto del loading del q-table (default conserva el del CRM).
    loadingLabel: {
        type: String,
        default: "Obteniendo datos",
    },
});

const emits = defineEmits([
    "item-delete",
    "table",
    "clientbillingtable",
    "bundleservicetable",
    "internetservicetable",
    "vozservicetable",
    "cabletvtable",
    "bundle",
    "customservicetable",
    "emitsRows",
]);

const { getColumns, saveColumns } = useDataTable();

// Helpers del pill de estado (solo activos si se pasa el prop opcional `statusBadge`).
// El nombre de columna del datatable puede traer sufijo (p.ej. "crm_status/datatable123"),
// por eso el match es por igualdad o por prefijo "columna/".
const isStatusCol = (name) => {
    if (!props.statusBadge) return false;
    const c = props.statusBadge.column;
    return name === c || String(name).startsWith(c + "/");
};
const statusText = (v) => String(v ?? "").replace(/<[^>]*>/g, "").trim();
const statusClass = (v) => {
    const map = props.statusBadge?.map || {};
    return map[statusText(v)] || "is-slate";
};

const showModal = ref(false);
const lengthButtons = _.values(props.buttons).length;
const lengthMultipleFilters = _.values(props.multipleFilters).length;
const headers = ref(null);
const allHeaders = ref({});
const data = ref(null);
const fieldsJson = ref({});
const dataForm = reactive({
    data: new Form({}),
});
const search = ref("");
const searchColumns = ref("");
const loading = ref(false);
// #9990603 — distingue "error de carga" (rojo) de "sin registros" (noDataLabel);
// antes un error en la petición era indistinguible de una tabla vacía.
const loadError = ref(false);

const tempToFilter = ref({});
const columns = ref([]);
const rows = ref([]);
const selectFilters = ref();
const ffilters = ref();

const filtersM = ref(true);

const rowPerPageOptions = ref([5, 10, 15, 25, 50, 100, 500, 1000, 10000, 0]);

const headerColumns = ref([]);
const expandedRows = ref([]);
const selectedRows = ref([]);

const isInitial = ref(true);
const defaultColumns = ref([]);

watch(resetDatatable, () => {
    if (resetDatatable.value) {
        resetDatatable.value = false;
        resetFieldJson();
        search.value = "";
        getRowsByModule(columns.value, filters.value);
    }
});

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

watch(filters, () => {
    const isEmpty = Object.values(filters.value).every((value) => {
        if (Array.isArray(value)) return value.length === 0;
        if (typeof value === "string") return value.trim() === "";
        return value === null || value === undefined || value === "";
    });

    if (!isEmpty || isInitial.value == false) {
        getRowsByModule(columns.value, filters.value);
        getTemp();
    }
});

const resetFieldJson = () => {
    fieldsJson.value = tempToFilter.value;
};

onMounted(async () => {
    columns.value = await requestColumnsDatatableByModule(props.model);
    await getColumnsTable();
    // La URL puede editarse o quedar vieja: ordenar por una columna inexistente daría error.
    const ordenValido =
        ordenGuardado &&
        columns.value.some((c) => c.name === ordenGuardado.sortBy && c.name !== "action");
    if (ordenValido) {
        currentSortColumn.value = ordenGuardado.sortBy;
        pagination.value.sortBy = ordenGuardado.sortBy;
        pagination.value.descending = ordenGuardado.descending;
    }
    await getRowsByModule(
        columns.value,
        filters.value,
        ordenValido ? ordenGuardado.sortBy : undefined,
        ordenValido ? ordenGuardado.descending : undefined
    );
    $(document).on("click" + ns, `#${props.idTable} .fa-trash`, function (e) {
        Swal.fire({
            title: "Esta seguro que desea eliminar?",
            text: "No podrás deshacer esta acción.",
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#3085d6",
            cancelButtonColor: "#d33",
            confirmButtonText: "Sí, continuar",
            cancelButtonText: "Cancelar",
        }).then(async (result) => {
            if (result.isConfirmed) {
                showLoading("showTextDef");
                await axios
                    .post(
                        `/${props.module}/destroy/${$(e.target)
                            .parent()
                            .attr("id-item")}`,
                        {
                            module: props.module,
                        }
                    )
                    .then((response) => {
                        hideLoading();
                        emits("item-delete");
                        getRowsByModule(columns.value, filters.value);
                        getTemp();
                        Swal.fire(
                            "Éxito",
                            "Elemento eliminado correctamente",
                            "success"
                        );
                    })
                    .catch((error) => {
                        hideLoading();
                        // Verificar si es el error de restricción de clave foránea (código 23000)
                        if (
                            error.response &&
                            error.response.data &&
                            error.response.data.message.includes(
                                "SQLSTATE[23000]"
                            )
                        ) {
                            Swal.fire(
                                "Error",
                                "No se puede eliminar este elemento porque tiene registros asociados. Elimine primero los elementos relacionados.",
                                "error"
                            );
                        } else {
                            Swal.fire(
                                "Error",
                                error.response?.data?.message ||
                                    "Ocurrió un error inesperado.",
                                "error"
                            );
                        }
                    });
                hideLoading();
            }
        });
    });
    if (props.select_filter) {
        selectFilters.value = JSON.parse(props.select_filter);
    }

    let temp = getTemp();
    tempToFilter.value = temp;

    if (isModuleFieldModule(props.model)) {
        initHelperFormField(props, rows);
    }
});

const getColumnsTable = async () => {
    try {
        const response = await getColumns(props.model);
        const storedColumns = response;
        if (storedColumns?.length > 0) {
            columns.value.forEach((c) => {
                const stored = storedColumns.find((col) => col.name === c.name);
                if (stored) {
                    c.visible = stored.visible;
                }
            });
        } else {
            columns.value.forEach((c) => {
                c.visible = true;
            });
        }
        columns.value = columns.value
            .sort((a, b) => {
                return parseInt(a.order) - parseInt(b.order);
            })
            .map((c) => {
                return {
                    name: c.name,
                    field: c.name,
                    label: c.label,
                    align: c.name !== "action" ? "left" : "right",
                    sortable: c.name !== "action",
                    visible: Object.hasOwn(c, "visible") ? c.visible : true,
                };
            });

        defaultColumns.value = cloneDeep(columns.value);
    } catch (error) {
        console.log(error);
    }
};

const saveColumnsTable = async () => {
    try {
        const columnsData = defaultColumns.value.map((col) => ({
            name: col.name,
            visible: col.visible,
        }));
        await saveColumns(props.model, columnsData);
        await getRowsByModule(columnsData, filters.value);
        columns.value.forEach((c) => {
            const stored = columnsData.find((col) => col.name === c.name);
            if (stored) {
                c.visible = stored.visible;
            }
        });
        showModal.value = false;
    } catch (error) {
        console.log(error);
    }
};

const visibleColumns = computed(() =>
    columns.value.filter((c) => c.visible).map((c) => c.name)
);

const isModuleFieldModule = (model) => {
    return model == "FieldModule";
};

const getTemp = () => {
    let temp = _.mapKeys(allHeaders.value, (h) => h.name);
    let activeColumns = _.map(headers.value, (v) => v.name);
    temp = _.mapValues(temp, (h) => ({
        value: activeColumns.includes(h.name),
        field: h.name + "/datatable" + props.idTable,
        include: true,
        label: h.label,
        type: "input-checkbox-left-order",
    }));

    temp = Object.keys(temp).reduce((acc, key) => {
        acc[key + "/datatable" + props.idTable] = temp[key];
        return acc;
    }, {});

    temp.module = {
        value: props.model,
        include: false,
    };

    fieldsJson.value = temp;
    dataForm.data = new Form(fieldsJson.value);
    return temp;
};

const currentSortColumn = ref(null);

const pagination = ref({
    descending: false,
    page: 1,
    rowsPerPage: 50,
    rowsNumber: 1,
});
const startPagination = ref(0);

// #1175: estado guardado. Se lee en el setup (antes de montar) para que q-table no vea cambiar el
// filtro después y reinicie la página; el orden se valida en onMounted, cuando ya hay columnas.
const PAGINACION_URL = { page: 1, rowsPerPage: 50 };
const tablaUrl = props.urlState
    ? useTableUrlState({
          parametros: ["page", "rowsPerPage", "sortBy", "descending"],
          prefijo: props.urlStatePrefix,
      })
    : null;
let ordenGuardado = null;
if (tablaUrl) {
    const { url, privado } = tablaUrl.leer();
    if (/^\d+$/.test(url.rowsPerPage ?? "") && rowPerPageOptions.value.includes(Number(url.rowsPerPage))) {
        pagination.value.rowsPerPage = Number(url.rowsPerPage);
    }
    if (/^[1-9]\d*$/.test(url.page ?? "") && pagination.value.rowsPerPage !== 0) {
        pagination.value.page = Number(url.page);
        startPagination.value = (pagination.value.page - 1) * pagination.value.rowsPerPage;
    }
    if (url.sortBy) ordenGuardado = { sortBy: url.sortBy, descending: url.descending !== "0" };
    if (typeof privado.search === "string") search.value = privado.search;

    watch(
        [
            search,
            () => pagination.value.page,
            () => pagination.value.rowsPerPage,
            () => pagination.value.sortBy,
            () => pagination.value.descending,
        ],
        () => {
            const { page, rowsPerPage, sortBy, descending } = pagination.value;
            tablaUrl.guardar(
                {
                    page: page !== PAGINACION_URL.page ? String(page) : null,
                    rowsPerPage: rowsPerPage !== PAGINACION_URL.rowsPerPage ? String(rowsPerPage) : null,
                    sortBy: sortBy || null,
                    descending: sortBy ? (descending ? "1" : "0") : null,
                },
                search.value !== "" ? { search: search.value } : {}
            );
        }
    );
}

const paginationText = computed(() => {
    const startItem = startPagination.value + 1;
    const endItem = Math.min(
        pagination.value.page * pagination.value.rowsPerPage,
        pagination.value.rowsNumber
    );
    return `${startItem}-${endItem} of ${pagination.value.rowsNumber}`;
});

const reloadDataTable = () => {
    resetDatatable.value = true;
};

const getRowsByModule = async (cols, filters, order, dir) => {
    loading.value = true;
    loadError.value = false;
    let columnS = _.map(
        cols.filter((c) => c.visible),
        (e) => e.name
    );
    const url = `/${props.module}/table`;
    let allRows = null;
    let modal = _.forEach(props.editButton, (v, k) => {
        if (v) data[k] = v;
    });

    try {
        const response = await axios.post(url, {
            data: {
                columns: columnS,
                filters: filters,
                additionalFilter: ffilters.value,
                idModule: props.id,
                search: search.value,
            },
            buttons: JSON.stringify(props.buttonsInsideDatatable.value),
            modal,
            order: order,
            limits: pagination.value.rowsPerPage,
            start: startPagination.value,
            dir: dir,
            persistentFilter: props.persistentFilters,
            module: props.model,
        });

        dataToFindExport.value = {
            data: {
                columns: columnS,
                filters: filters,
                additionalFilter: ffilters.value,
                idModule: props.id,
                search: search,
            },
            buttons: JSON.stringify(props.buttonsInsideDatatable.value),
            modal,
            order: order,
            limits: pagination.value.rowsPerPage,
            start: startPagination.value,
            dir: dir,
            url: url,
        };
        allRows = response.data.data;
        pagination.value.rowsNumber = response.data.recordsFiltered;
    } catch (error) {
        loading.value = false;
        loadError.value = true;
        console.error(error);
        return;
    }

    rows.value = Object.values(allRows);
    comunRows.value = rows.value;
    if (isModuleFieldModule(props.model)) {
        rows.value = rows.value.map((element) => {
            const rowId = getIdItem(element.action);
            return { ...element, rowId: rowId };
        });
    }
    if (props.emitsRows) {
        emits("emitsRows", rows.value);
    }
    isInitial.value = false;
    loading.value = false;
};

const getIdItem = (action) => {
    const match = action.match(/id-item="(\d+)"/);
    return match ? match[1] : "";
};

const resetTable = () => {
    filtersM.value = !filtersM.value;
    getRowsByModule(
        columns.value,
        filters.value,
        currentSortColumn.value,
        pagination.value.descending
    );
};

const onRequestDebounced = debounce((props) => {
    search.value = props.filter;
    currentSortColumn.value = props.pagination.sortBy;
    const { page, rowsPerPage, sortBy, descending } = props.pagination;
    pagination.value.page = page;
    pagination.value.rowsPerPage = rowsPerPage;
    pagination.value.sortBy = sortBy;
    pagination.value.descending = descending;
    pagination.value.rowsPerPage = props.pagination.rowsPerPage;
    startPagination.value = (page - 1) * rowsPerPage;

    resetTable();
}, 3000);

function onRequest(props) {
    if (props.filter != "") {
        onRequestDebounced(props);
    } else {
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

// Enter en el buscador → búsqueda inmediata (conserva el debounce al teclear).
function searchNow() {
    onRequestDebounced.cancel();
    pagination.value.page = 1;
    startPagination.value = 0;
    resetTable();
}

const optionsFilters = ref([]);
watch(selectFilters, () => {
    selectFilters.value.forEach((element) => {
        optionsFilters.value.push(element);
    });
});

const setFilter = (obj) => {
    ffilters.value = obj;
    resetTable();
};

watch(loading, () => {
    // Con overlayLoading=false, la carga se muestra SOLO con el loading del q-table
    // (no se tapa la vista). Default true conserva el comportamiento del CRM.
    if (!props.overlayLoading) return;
    if (loading.value) {
        showLoading();
    } else {
        hideLoading();
    }
});

const isValidHref = (href) => {
    if (!href) return false; // Si es null, undefined o ""
    if (href === "#") return false;
    if (href === "javascript:void(0)") return false;
    return true; // En cualquier otro caso, es válido
};

const getTdClass = (row, col) => {
    // Si quieres aplicar la clase a todas las columnas de esa fila:
    if (row.class_table_row && row.class_table_row.td) {
        return row.class_table_row.td;
    }

    // O si solo quieres aplicarla a una columna específica (por ejemplo, "current_stock"):
    // if (col.name === 'current_stock' && row.class_table_row?.td) {
    //   return row.class_table_row.td;
    // }

    return ""; // Sin clase por defecto
};
</script>

<style scoped></style>
