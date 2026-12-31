<template>
    <div class="olt-ui olt-onus" :class="{ 'olt-oscuro': darkMode }">
        <aviso-datos-viejos :origen="origen" :sincronizado-en="sincronizadoEn" />

        <header class="olt-onus__encabezado">
            <div>
                <h2 class="olt-onus__titulo">{{ diagnostico ? "Diagnósticos" : "ONUs configuradas" }}</h2>
                <actualizado-hace :origen="origen" :sincronizado-en="sincronizadoEn" />
            </div>
            <q-btn-dropdown
                v-if="puede('sync_from_api')"
                split
                no-caps
                outline
                color="primary"
                icon="refresh"
                label="Recargar"
                :content-class="claseFlotante"
                :loading="cargando"
                @click="cargar()"
            >
                <q-list dense>
                    <q-item clickable v-close-popup @click="sincronizar">
                        <q-item-section>Actualizar desde {{ origen || "el origen" }}</q-item-section>
                    </q-item>
                </q-list>
            </q-btn-dropdown>
            <q-btn v-else no-caps outline color="primary" icon="refresh" label="Recargar" :loading="cargando" @click="cargar()" />
        </header>

        <section class="olt-onus__tarjetas">
            <tarjeta-olt
                titulo="Total de ONUs"
                icono="router"
                :numero="resumen.total"
                :total="resumen.total"
                clicable
                :activa="!(filtros.estado || []).length"
                @click="filtrarEstado(null)"
            >
                <etiqueta-olt v-if="resumen.estados.desconocido" :texto="`Sin dato ${resumen.estados.desconocido}`" />
                <etiqueta-olt v-if="resumen.estados.deshabilitada" :texto="`Deshabilitadas ${resumen.estados.deshabilitada}`" />
            </tarjeta-olt>
            <tarjeta-olt
                v-for="clave in TARJETAS"
                :key="clave"
                :titulo="ESTADOS_ONU[clave].texto"
                :icono="ESTADOS_ONU[clave].icono"
                :tono="ESTADOS_ONU[clave].tono"
                :numero="resumen.estados[clave] || 0"
                :total="resumen.total"
                clicable
                :activa="(filtros.estado || []).includes(clave)"
                @click="filtrarEstado(clave)"
            >
                <etiqueta-olt :tono="ESTADOS_ONU[clave].tono" :texto="porcentaje(clave)" />
            </tarjeta-olt>
        </section>

        <section class="olt-onus__filtros">
            <div class="olt-campo olt-onus__buscar">
                <span class="olt-campo__etiqueta" aria-hidden="true">Buscar</span>
                <q-input
                    v-model="buscar"
                    dense
                    outlined
                    clearable
                    debounce="350"
                    :dark="darkMode"
                    placeholder="Nombre, serie, ID externo o dirección"
                    aria-label="Buscar por nombre, serie, ID externo o dirección"
                >
                    <template v-slot:prepend><q-icon name="search" /></template>
                </q-input>
            </div>
            <filtro-servidor
                v-for="f in filtrosVisibles"
                :key="f.nombre"
                :nombre="f.nombre"
                :etiqueta="f.etiqueta"
                :fijas="f.fijas"
                :filtros="filtros"
                :model-value="filtros[f.nombre] || []"
                @update:model-value="(v) => cambiarFiltro(f.nombre, v)"
            />
        </section>
        <div class="olt-onus__barra">
            <q-btn
                flat
                no-caps
                dense
                color="primary"
                :icon="masFiltros ? 'expand_less' : 'tune'"
                :label="masFiltros ? 'Menos filtros' : 'Más filtros'"
                @click="masFiltros = !masFiltros"
            />
            <q-btn
                v-if="hayFiltros"
                flat
                no-caps
                dense
                color="primary"
                icon="filter_alt_off"
                label="Quitar filtros"
                @click="limpiar"
            />
            <q-btn flat no-caps dense color="primary" icon="view_column" label="Columnas">
                <q-menu :class="claseFlotante">
                    <q-list dense style="min-width: 220px">
                        <q-item v-for="c in columnas" :key="c.name" tag="label">
                            <q-item-section side>
                                <q-checkbox v-model="c.visible" dense @update:model-value="guardarColumnas" />
                            </q-item-section>
                            <q-item-section>{{ c.label || "Acciones" }}</q-item-section>
                        </q-item>
                    </q-list>
                </q-menu>
            </q-btn>
        </div>

        <q-banner v-if="error" rounded class="olt-onus__error olt-tono-rojo">
            {{ error }}
            <template v-slot:action>
                <q-btn flat no-caps label="Reintentar" @click="cargar()" />
            </template>
        </q-banner>

        <q-table
            v-model:pagination="paginacion"
            v-table-resizable="columnasVisibles"
            class="tabla-listado olt-onus__tabla"
            row-key="id"
            flat
            bordered
            :dark="darkMode"
            :columns="columnasVisibles"
            :rows="filas"
            :loading="cargando"
            :rows-per-page-options="[20, 30, 50, 100]"
            rows-per-page-label="ONUs por página"
            :pagination-label="(a, b, total) => `${a}-${b} de ${total}`"
            loading-label="Cargando ONUs…"
            no-data-label="No hay ONUs que coincidan con la búsqueda y los filtros"
            @request="alPaginar"
            @mouseover="tituloSiCorta"
        >
            <template v-slot:body-cell-estado="props">
                <q-td :props="props">
                    <etiqueta-olt
                        :texto="ESTADOS_ONU[props.row.estado].texto"
                        :tono="ESTADOS_ONU[props.row.estado].tono"
                        :icono="ESTADOS_ONU[props.row.estado].icono"
                    />
                </q-td>
            </template>
            <template v-slot:body-cell-nombre="props">
                <q-td :props="props">
                    <div class="olt-onus__principal">{{ props.row.nombre || "Sin nombre" }}</div>
                    <div class="olt-onus__secundario">{{ props.row.numero_serie }}</div>
                </q-td>
            </template>
            <template v-slot:body-cell-ubicacion="props">
                <q-td :props="props">
                    <div class="olt-onus__principal">{{ props.row.olt || "—" }}</div>
                    <div class="olt-onus__secundario">
                        Tarjeta {{ props.row.tarjeta ?? "—" }} · puerto {{ props.row.puerto ?? "—" }} · ONU {{ props.row.posicion ?? "—" }}
                    </div>
                </q-td>
            </template>
            <template v-slot:body-cell-zona="props">
                <q-td :props="props">
                    <div class="olt-onus__principal">{{ props.row.zona || "—" }}</div>
                    <div class="olt-onus__secundario" v-if="props.row.caja">{{ props.row.caja }}</div>
                </q-td>
            </template>
            <template v-slot:body-cell-senal="props">
                <q-td :props="props">
                    <etiqueta-olt :texto="SENALES[props.row.senal].texto" :tono="SENALES[props.row.senal].tono" />
                    <div class="olt-onus__secundario" v-if="props.row.rx_dbm !== null">{{ props.row.rx_dbm }} dBm</div>
                </q-td>
            </template>
            <template v-slot:body-cell-servicios="props">
                <q-td :props="props">
                    <etiqueta-olt v-if="props.row.voz" texto="VoIP" tono="primario" />
                    <etiqueta-olt v-if="props.row.tv" texto="CATV" tono="primario" class="q-ml-xs" />
                    <span v-if="!props.row.voz && !props.row.tv">—</span>
                </q-td>
            </template>
            <template v-slot:body-cell-acciones="props">
                <q-td :props="props" auto-width>
                    <q-btn flat round dense color="primary" icon="settings" aria-label="Administrar ONU" @click="administrar(props.row)">
                        <q-tooltip>{{ puede("onu_edit") ? "Administrar ONU" : "Ver detalles" }}</q-tooltip>
                    </q-btn>
                    <q-btn
                        v-if="puede('onu_reboot')"
                        flat
                        round
                        dense
                        color="primary"
                        icon="restart_alt"
                        aria-label="Reiniciar ONU"
                        :loading="ocupadas.has(props.row.id)"
                        @click="reiniciar(props.row)"
                    >
                        <q-tooltip>Reiniciar</q-tooltip>
                    </q-btn>
                    <q-btn
                        v-if="puede('onu_edit')"
                        flat
                        round
                        dense
                        color="primary"
                        icon="speed"
                        aria-label="Cambiar perfil de velocidad"
                        :loading="ocupadas.has(props.row.id)"
                        @click="onuPerfil = props.row"
                    >
                        <q-tooltip>Cambiar perfil de velocidad</q-tooltip>
                    </q-btn>
                </q-td>
            </template>
        </q-table>

        <dialogo-perfil :onu="onuPerfil" @cerrar="onuPerfil = null" @aplicar="cambiarPerfil" />

        <!-- Panel completo de la ONU: se abre desde «Administrar»; su botón propio queda oculto. -->
        <div v-show="false">
            <panel-onu
                v-if="panel"
                :key="panel.id"
                :onu="panel"
                :show="mostrarPanel"
                :has-permission="hasPermission"
                @hide="cerrarPanel"
                @update="(datos) => Object.assign(panel, datos)"
                @enabled="cargar()"
                @removed="cargar()"
                @filter="filtrarDesdePanel"
            />
        </div>
    </div>
</template>

<script setup>
import axios from "axios";
import Swal from "sweetalert2";
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from "vue";
import { darkMode } from "../../../../hook/appConfig";
import { tituloSiCorta } from "../../../../helpers/tablaListado.js";
import { useDataTable } from "../../../../composables/useDataTable";
import { message } from "../../../../helpers/toastMsg";
import PanelOnu from "../components/onus/PanelOnu.vue";
import ActualizadoHace from "../ui/ActualizadoHace.vue";
import AvisoDatosViejos from "../ui/AvisoDatosViejos.vue";
import EtiquetaOlt from "../ui/EtiquetaOlt.vue";
import TarjetaOlt from "../ui/TarjetaOlt.vue";
import { ESTADOS_ONU, SENALES, duracion, fechaCorta, haceCuanto, segundosDesde } from "../ui/formato";
import { traducirFiltros } from "../ui/filtrosHeredados";
import DialogoPerfil from "./DialogoPerfil.vue";
import FiltroServidor from "./FiltroServidor.vue";
import "../ui/tema.css";

defineOptions({ name: "OnusConfiguradas" });

const props = defineProps({
    defaultFilters: { type: Object, default: () => ({}) },
    hasPermission: Object,
    // Pestaña Diagnósticos (#3484): la misma lista, abierta en las ONUs con señal por atender.
    diagnostico: { type: Boolean, default: false },
});

const TARJETAS = ["en_linea", "corte", "sin_energia", "fuera_de_linea"];
const fijas = (mapa) => Object.entries(mapa).map(([valor, { texto }]) => ({ valor, etiqueta: texto }));
const simple = (pares) => pares.map(([valor, etiqueta]) => ({ valor, etiqueta }));

const claseFlotante = computed(() => (darkMode.value ? "olt-ui olt-oscuro" : "olt-ui"));

const FILTROS = [
    { nombre: "olt", etiqueta: "OLT", principal: true },
    { nombre: "zona", etiqueta: "Zona", principal: true },
    { nombre: "caja", etiqueta: "ODB", principal: true },
    { nombre: "tipo", etiqueta: "Tipo de ONU", principal: true },
    { nombre: "estado", etiqueta: "Estado", principal: true, fijas: fijas(ESTADOS_ONU) },
    { nombre: "senal", etiqueta: "Señal", fijas: fijas(SENALES) },
    { nombre: "tarjeta", etiqueta: "Tarjeta" },
    { nombre: "puerto", etiqueta: "Puerto" },
    { nombre: "tipo_pon", etiqueta: "Tipo PON" },
    { nombre: "vlan", etiqueta: "VLAN" },
    { nombre: "perfil", etiqueta: "Perfil" },
    { nombre: "subida", etiqueta: "Subida" },
    { nombre: "bajada", etiqueta: "Bajada" },
    { nombre: "modo", etiqueta: "Modo", fijas: simple([["enrutador", "Enrutador"], ["puente", "Puente"]]) },
    { nombre: "ip_gestion", etiqueta: "IP de gestión" },
    { nombre: "tr069", etiqueta: "TR-069" },
    { nombre: "voz", etiqueta: "VoIP" },
];

const texto = (campo, label, visible = true, extra = {}) => ({
    name: campo,
    field: campo,
    label,
    align: "left",
    sortable: true,
    visible,
    format: (v) => v ?? "—",
    ...extra,
});

const columnas = ref([
    texto("estado", "Estado"),
    texto("nombre", "Nombre / serie", true, { classes: "olt-onus__col-nombre" }),
    { ...texto("ubicacion", "OLT / puerto"), name: "ubicacion", sortable: false },
    texto("zona", "Zona / ODB"),
    texto("tipo", "Tipo"),
    texto("senal", "Señal", true, { sortable: false, classes: "olt-onus__col-senal" }),
    texto("modo", "Modo", true, {
        sortable: false,
        format: (v, fila) => [v === "enrutador" ? "Enrutador" : v === "puente" ? "Puente" : "—", fila.wan === "PPPoE" ? "PPPoE" : null].filter(Boolean).join(" · "),
    }),
    texto("vlans", "VLAN", true, { sortable: false, format: (v) => v?.join(", ") || "—" }),
    texto("servicios", "Voz / TV", false, { sortable: false }),
    texto("ultimo_cambio", "Último cambio", true, {
        format: (v) => (v ? `hace ${duracion(segundosDesde(v))}` : "—"),
    }),
    texto("numero_serie", "SN / MAC", false),
    texto("id_externo", "ID externo", false),
    texto("olt", "OLT", false),
    texto("tarjeta", "Tarjeta", false),
    texto("puerto", "Puerto", false),
    texto("posicion", "ONU", false),
    texto("caja", "ODB", false),
    texto("tipo_pon", "Tipo PON", false),
    texto("estado_admin", "Estado admin.", false, { format: (v) => (v === "deshabilitada" ? "Deshabilitada" : "Habilitada") }),
    texto("direccion", "Dirección", false),
    texto("autorizada_en", "Autorizada", false, { format: fechaCorta }),
    texto("sincronizado_en", "Última sincronización", false, { format: (v) => haceCuanto(v) }),
    { name: "acciones", field: "id", label: "Acciones", align: "center", visible: true, headerClasses: "q-table--col-auto-width" },
]);
const columnasVisibles = computed(() => columnas.value.filter((c) => c.visible));

const { saveColumns, getColumns } = useDataTable();
const TABLA = props.diagnostico ? "olt-diagnosticos-v2" : "olt-configured-v2";

const filtros = ref({});
const buscar = ref("");
const masFiltros = ref(false);
const filas = ref([]);
const resumen = ref({ total: 0, estados: {} });
const origen = ref("");
const sincronizadoEn = ref(null);
const cargando = ref(false);
const error = ref("");
const paginacion = ref({ page: 1, rowsPerPage: 20, rowsNumber: 0, sortBy: "nombre", descending: false });

const filtrosVisibles = computed(() =>
    FILTROS.filter((f) => f.principal || masFiltros.value || (filtros.value[f.nombre] || []).length)
);
const hayFiltros = computed(() => !!buscar.value || Object.keys(filtros.value).length > 0);

const puede = (permiso) => !!props.hasPermission?.data.canView(permiso);

const porcentaje = (estado) => {
    const total = resumen.value.total;
    return total ? `${(((resumen.value.estados[estado] || 0) / total) * 100).toFixed(1)} %` : "0 %";
};

// Solo se pinta la respuesta de la última petición.
let pedido = 0;
const cargar = async (silencioso = false) => {
    const numero = ++pedido;
    if (!silencioso) cargando.value = true;
    try {
        const { data } = await axios.post("/olts/servicio/onus", {
            filtros: filtros.value,
            buscar: buscar.value || null,
            orden: paginacion.value.sortBy || "nombre",
            descendente: paginacion.value.descending,
            pagina: paginacion.value.page,
            por_pagina: paginacion.value.rowsPerPage,
        });
        if (numero !== pedido) return;
        filas.value = data.filas;
        resumen.value = data.resumen;
        origen.value = data.origen;
        sincronizadoEn.value = data.sincronizado_en;
        paginacion.value.rowsNumber = data.total;
        error.value = "";
    } catch (e) {
        if (numero !== pedido) return;
        error.value =
            e.response?.status === 403
                ? "No tienes permiso para ver las ONUs."
                : "No se pudo leer la lista de ONUs.";
    } finally {
        if (numero === pedido) cargando.value = false;
    }
};

const desdeElInicio = () => {
    paginacion.value.page = 1;
    cargar();
};

const alPaginar = ({ pagination }) => {
    paginacion.value = pagination;
    cargar();
};

const cambiarFiltro = (nombre, valores) => {
    const nuevos = { ...filtros.value };
    if (valores.length) nuevos[nombre] = valores;
    else delete nuevos[nombre];
    filtros.value = nuevos;
    desdeElInicio();
};

const filtrarEstado = (estado) => {
    const actual = filtros.value.estado || [];
    cambiarFiltro("estado", !estado || (actual.length === 1 && actual[0] === estado) ? [] : [estado]);
};

const limpiar = () => {
    filtros.value = {};
    if (buscar.value) buscar.value = "";
    else desdeElInicio();
};

watch(buscar, desdeElInicio);

const sincronizar = async () => {
    try {
        const { data } = await axios.post("/olts/servicio/onus/sincronizar");
        message(data.mensaje, "info");
    } catch (e) {
        message("No se pudo iniciar la actualización.", "error");
    }
};

// ── Acciones por fila ──
const ocupadas = reactive(new Set());
const onuPerfil = ref(null);
let desmontado = false;

const avisos = {
    completada: ["Acción realizada.", "success"],
    pendiente: ["La acción quedó en cola; se reintentará sola.", "info"],
};

const ejecutar = async (fila, ruta, datos = {}) => {
    ocupadas.add(fila.id);
    try {
        let { data } = await axios.post(`/olts/servicio/onus/${fila.id}/${ruta}`, datos);
        for (let i = 0; i < 5 && data.estado === "pendiente" && !desmontado; i++) {
            await new Promise((r) => setTimeout(r, 2000));
            ({ data } = await axios.get(`/olts/servicio/acciones/${data.id}`));
        }
        const [aviso, icono] = avisos[data.estado] ?? [data.mensaje || "La acción no se pudo realizar.", data.estado === "bloqueada" ? "warning" : "error"];
        message(aviso, icono);
        if (data.estado === "completada") cargar(true);
    } catch (e) {
        message(e.response?.data?.message || "La acción no se pudo realizar.", "error");
    } finally {
        ocupadas.delete(fila.id);
    }
};

const reiniciar = async (fila) => {
    const r = await Swal.fire({
        title: "¿Reiniciar esta ONU?",
        text: `${fila.nombre || ""} ${fila.numero_serie}`,
        icon: "question",
        showCancelButton: true,
        confirmButtonColor: "#1e88e5",
        confirmButtonText: "Sí, reiniciar",
        cancelButtonText: "Cancelar",
    });
    if (r.isConfirmed) ejecutar(fila, "reiniciar");
};

const cambiarPerfil = (datos) => {
    const fila = onuPerfil.value;
    onuPerfil.value = null;
    ejecutar(fila, "perfil", datos);
};

// ── Panel de la ONU ──
const panel = ref(null);
const mostrarPanel = ref(false);

const administrar = async (fila) => {
    try {
        const { data } = await axios.get(`/olts/servicio/onus/${fila.id}/ficha`);
        mostrarPanel.value = false;
        panel.value = data;
        await nextTick();
        mostrarPanel.value = true;
    } catch (e) {
        message("No se pudo abrir la ONU.", "error");
    }
};

const cerrarPanel = () => {
    mostrarPanel.value = false;
    panel.value = null;
    cargar(true);
};

const filtrarDesdePanel = (heredados) => {
    filtros.value = traducirFiltros(heredados);
    cerrarPanel();
    desdeElInicio();
};

const guardarColumnas = () => {
    saveColumns(TABLA, columnas.value.map(({ name, visible }) => ({ name, visible }))).catch(() =>
        message("No se pudo guardar la selección de columnas.", "error")
    );
};

const leerColumnas = async () => {
    try {
        const guardadas = await getColumns(TABLA);
        (guardadas || []).forEach((g) => {
            const columna = columnas.value.find((c) => c.name === g.name);
            if (columna) columna.visible = g.visible;
        });
    } catch (e) {
        // Sin preferencia guardada se usan las columnas por defecto.
    }
};

let refresco = null;
onMounted(() => {
    filtros.value = traducirFiltros(props.defaultFilters);
    if (props.diagnostico && !Object.keys(filtros.value).length) {
        filtros.value = { senal: ["advertencia", "critica"] };
    }
    leerColumnas();
    cargar();
    refresco = setInterval(() => !cargando.value && !panel.value && cargar(true), 60000);
});
onUnmounted(() => {
    desmontado = true;
    clearInterval(refresco);
});
</script>

<style scoped>
.olt-onus { display: flex; flex-direction: column; gap: 12px; }
.olt-onus__encabezado { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
.olt-onus__titulo { margin: 0; font-size: 20px; font-weight: 700; line-height: 1.3; color: var(--olt-texto); letter-spacing: 0; }
.olt-onus__tarjetas { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
.olt-onus__filtros { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 8px; }
.olt-onus__buscar { grid-column: span 2; }
.olt-onus__barra { display: flex; gap: 16px; flex-wrap: wrap; justify-content: flex-end; }
.olt-onus__error { background: var(--olt-tono-fondo); color: var(--olt-tono); }
.olt-onus__tabla { background: var(--olt-superficie); }
/* .tabla-listado deja la tabla al ancho de sus columnas (#1342); aquí llena el contenedor. */
.olt-onus__tabla :deep(.q-table) { width: 100%; }
/* A 1366 las columnas hasta «Señal» caben sin quedar bajo la columna fija de acciones. */
.olt-onus__tabla :deep(.q-table th), .olt-onus__tabla :deep(.q-table td) { padding-right: 10px; padding-left: 10px; }
.olt-onus__tabla :deep(.olt-onus__col-nombre) { min-width: 200px; max-width: 220px; white-space: normal; }
.olt-onus__tabla :deep(.olt-onus__col-senal) { min-width: 116px; }
.olt-onus__principal { font-weight: 600; }
.olt-onus__secundario { font-size: 12px; color: var(--olt-texto-tenue); }
@media (max-width: 599px) {
    .olt-onus__buscar { grid-column: 1 / -1; }
}
</style>
