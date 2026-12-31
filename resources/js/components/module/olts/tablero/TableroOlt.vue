<template>
    <div class="olt-ui olt-tablero" :class="{ 'olt-oscuro': darkMode }">
        <aviso-datos-viejos :origen="datos.origen" :sincronizado-en="datos.sincronizado_en" />

        <header class="olt-tablero__encabezado">
            <div>
                <h2 class="olt-tablero__titulo">
                    Dashboard<span v-if="oltActual"> · {{ oltActual.nombre }}</span>
                </h2>
                <actualizado-hace :origen="datos.origen" :sincronizado-en="datos.sincronizado_en" />
            </div>
            <q-btn no-caps outline color="primary" icon="refresh" label="Recargar" :loading="cargando" @click="cargar" />
        </header>

        <q-banner v-if="error" rounded class="olt-tablero__error olt-tono-rojo">
            {{ error }}
            <template v-slot:action>
                <q-btn flat no-caps label="Reintentar" @click="cargar" />
            </template>
        </q-banner>

        <section class="olt-tablero__tarjetas">
            <tarjeta-olt
                v-for="t in tarjetas"
                :key="t.titulo"
                class="olt-tarjeta--clicable"
                role="button"
                tabindex="0"
                :titulo="t.titulo"
                :icono="t.icono"
                :tono="t.tono"
                :numero="t.numero"
                :total="t.total"
                @click="ir(t.destino)"
                @keydown.enter.self="ir(t.destino)"
            >
                <button
                    v-for="d in t.desglose"
                    :key="d.texto"
                    type="button"
                    class="olt-tablero__enlace"
                    @click.stop="ir(d.destino)"
                >
                    <etiqueta-olt :tono="d.tono" :texto="`${d.texto} ${numero(d.numero)}`" />
                </button>
            </tarjeta-olt>
        </section>

        <div class="olt-tablero__cuerpo">
            <section class="olt-tablero__bloque">
                <div class="olt-tablero__bloque-titulo">
                    <h3>Puertos con problemas</h3>
                    <actualizado-hace :origen="datos.origen" :sincronizado-en="puertos.sincronizado_en" />
                </div>
                <q-table
                    class="olt-tablero__tabla"
                    flat
                    dense
                    :dark="darkMode"
                    :columns="COLUMNAS"
                    :rows="puertos.filas"
                    :row-key="(f) => `${f.olt}-${f.tarjeta}-${f.puerto}`"
                    :loading="cargando"
                    :pagination="{ rowsPerPage: 0 }"
                    hide-pagination
                    loading-label="Cargando puertos…"
                    no-data-label="No hay puertos con problemas"
                >
                    <template v-slot:body-cell-puerto="p">
                        <q-td :props="p">
                            <button
                                type="button"
                                class="olt-tablero__enlace olt-tablero__puerto"
                                title="Ver en Diagnósticos"
                                @click="verPuerto(p.row)"
                            >
                                {{ p.row.tarjeta }}/{{ p.row.puerto }}
                            </button>
                        </q-td>
                    </template>
                    <template v-slot:body-cell-causa="p">
                        <q-td :props="p">
                            <etiqueta-olt :tono="causa(p.row).tono" :texto="causa(p.row).texto" />
                        </q-td>
                    </template>
                </q-table>
            </section>

            <section class="olt-tablero__bloque">
                <div class="olt-tablero__bloque-titulo">
                    <h3>OLTs</h3>
                    <actualizado-hace :origen="datos.origen" :sincronizado-en="datos.olts_sincronizado_en" />
                </div>
                <button
                    v-if="oltId"
                    type="button"
                    class="olt-tablero__enlace olt-tablero__todas"
                    @click="elegir(null)"
                >
                    <etiqueta-olt tono="primario" icono="arrow_back" texto="Ver todas las OLTs" />
                </button>
                <button
                    v-for="o in datos.olts"
                    :key="o.id"
                    type="button"
                    class="olt-tablero__olt"
                    :class="{ 'olt-tablero__olt--activa': o.id === oltId }"
                    :aria-pressed="o.id === oltId"
                    @click="elegir(o.id === oltId ? null : o.id)"
                >
                    <span class="olt-tablero__olt-fila">
                        <strong>{{ o.nombre }}</strong>
                        <etiqueta-olt
                            icono="thermostat"
                            :tono="tonoTemperatura(o.temperatura)"
                            :texto="o.temperatura === null ? 'Sin dato' : `${o.temperatura} °C`"
                        />
                    </span>
                    <span class="olt-tablero__olt-fila olt-tablero__tenue">
                        <span>Encendida {{ o.encendida_segundos ? duracion(o.encendida_segundos) : "sin dato" }}</span>
                        <span>{{ numero(o.onus_en_linea) }} de {{ numero(o.onus) }} ONUs en línea</span>
                    </span>
                    <barra-proporcion :valor="o.onus_en_linea" :total="o.onus" tono="verde" />
                </button>
                <p v-if="!cargando && !datos.olts.length" class="olt-tablero__tenue">No hay OLTs registradas</p>
            </section>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from "vue";
import axios from "axios";
import ActualizadoHace from "../ui/ActualizadoHace.vue";
import AvisoDatosViejos from "../ui/AvisoDatosViejos.vue";
import BarraProporcion from "../ui/BarraProporcion.vue";
import EtiquetaOlt from "../ui/EtiquetaOlt.vue";
import TarjetaOlt from "../ui/TarjetaOlt.vue";
import { duracion, ESTADOS_ONU, haceCuanto, tonoTemperatura } from "../ui/formato";
import { darkMode } from "../../../../hook/appConfig";

defineOptions({ name: "TableroOlt" });

const emits = defineEmits(["change-tab", "change-olt"]);

const vacio = () => ({
    onus: { total: 0, estados: {} },
    senales: {},
    sin_configurar: 0,
    olts: [],
    puertos_con_problemas: { filas: [], sincronizado_en: null },
    origen: null,
    sincronizado_en: null,
    olts_sincronizado_en: null,
});

const datos = ref(vacio());
const oltId = ref(null);
const cargando = ref(false);
const error = ref("");

const numero = (n) => (n || 0).toLocaleString("es-MX");
const oltActual = computed(() => datos.value.olts.find((o) => o.id === oltId.value));
const puertos = computed(() => datos.value.puertos_con_problemas);

// Los destinos usan los nombres de filtro que ya entienden las otras pestañas.
const configuradas = (status) => ["configured", status ? { status } : {}];
const diagnosticos = (signal) => ["diagnostics", { signal }];

const tarjetas = computed(() => {
    const e = datos.value.onus.estados;
    const s = datos.value.senales;
    const total = datos.value.onus.total;
    const nuevas = datos.value.sin_configurar;
    const enLinea = e.en_linea || 0;
    const fuera = (e.fuera_de_linea || 0) + (e.corte || 0) + (e.sin_energia || 0);
    const malas = (s.advertencia || 0) + (s.critica || 0);
    const d = (texto, n, tono, destino) => ({ texto, numero: n || 0, tono, destino });

    return [
        {
            titulo: "Esperando autorización",
            icono: "auto_fix_high",
            tono: "primario",
            numero: nuevas,
            total: nuevas,
            destino: ["unconfigured"],
            desglose: [d("Nuevas", nuevas, "primario", ["unconfigured"])],
        },
        {
            titulo: "En línea",
            icono: "check_circle",
            tono: "verde",
            numero: enLinea,
            total,
            destino: configuradas("Online"),
            desglose: [
                d("Total autorizadas", total, "primario", configuradas()),
                ...(e.deshabilitada ? [d("Deshabilitadas", e.deshabilitada, "gris", configuradas("Disabled"))] : []),
            ],
        },
        {
            titulo: "Fuera de línea",
            icono: "cloud_off",
            tono: "gris",
            numero: fuera,
            total,
            destino: configuradas("Offline"),
            desglose: [
                d("Sin energía", e.sin_energia, "ambar", configuradas("Power fail")),
                d("Corte", e.corte, "rojo", configuradas("LOS")),
                d("Sin causa", e.fuera_de_linea, "gris", configuradas("Offline")),
            ],
        },
        {
            titulo: "Señales malas",
            icono: "signal_cellular_connected_no_internet_4_bar",
            tono: "ambar",
            numero: malas,
            total,
            destino: diagnosticos(["Warning", "Critical"]),
            desglose: [
                d("Advertencia", s.advertencia, "ambar", diagnosticos("Warning")),
                d("Crítica", s.critica, "rojo", diagnosticos("Critical")),
            ],
        },
    ];
});

const COLUMNAS = [
    { name: "olt", field: "olt_nombre", label: "OLT", align: "left", sortable: true },
    {
        name: "puerto",
        field: (f) => f.tarjeta * 1000 + Number(f.puerto),
        label: "Tarjeta/puerto",
        align: "center",
        sortable: true,
    },
    { name: "onus", field: "onus", label: "ONUs", align: "center", sortable: true },
    { name: "corte", field: "en_corte", label: "Corte", align: "center", sortable: true },
    { name: "energia", field: "sin_energia", label: "Sin energía", align: "center", sortable: true },
    { name: "causa", field: "causa", label: "Causa", align: "left", sortable: true },
    {
        name: "desde",
        field: "desde",
        label: "Desde",
        align: "left",
        sortable: true,
        format: (v) => (v ? haceCuanto(v) : "—"),
    },
];

const causa = (fila) => {
    const conocida = ESTADOS_ONU[fila.causa_estado];
    if (conocida && fila.causa_estado !== "desconocido") return conocida;
    return { texto: fila.causa || "Sin dato", tono: "gris" };
};

const ir = ([pestana, filtros]) => emits("change-tab", pestana, filtros);

const verPuerto = (f) => ir(["diagnostics", { board: f.tarjeta, port: f.puerto, olt_id: f.olt }]);

const elegir = (id) => {
    oltId.value = id;
    emits("change-olt", id);
    cargar();
};

// Solo se pinta la respuesta de la última petición: al cambiar de OLT puede llegar tarde la anterior.
let turno = 0;
const cargar = async () => {
    const mio = ++turno;
    cargando.value = true;
    try {
        const { data } = await axios.post("/olts/servicio/tablero", { olt: oltId.value });
        if (mio !== turno) return;
        datos.value = data;
        error.value = "";
    } catch (e) {
        if (mio !== turno) return;
        error.value =
            e.response?.status === 403
                ? "No tienes permiso para ver esta información."
                : "No se pudo cargar el tablero.";
    } finally {
        if (mio === turno) cargando.value = false;
    }
};

let reloj;
onMounted(() => {
    cargar();
    reloj = setInterval(cargar, 60000);
});
onUnmounted(() => clearInterval(reloj));
</script>

<style scoped>
.olt-tablero { display: flex; flex-direction: column; gap: 14px; }
.olt-tablero__encabezado,
.olt-tablero__bloque-titulo {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
}
.olt-tablero__titulo { margin: 0; font-size: 20px; font-weight: 700; line-height: 1.3; color: var(--olt-texto); }
.olt-tablero__bloque-titulo h3 { margin: 0; font-size: 15px; font-weight: 700; line-height: 1.3; color: var(--olt-texto); }
.olt-tablero__error { background: var(--olt-tono-fondo); color: var(--olt-tono); }
.olt-tablero__tarjetas { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
.olt-tablero__cuerpo { display: grid; grid-template-columns: minmax(0, 2.4fr) minmax(260px, 1fr); gap: 14px; align-items: start; }
.olt-tablero__bloque {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 0;
    padding: 12px;
    border: 1px solid var(--olt-borde);
    border-radius: 10px;
    background: var(--olt-superficie);
}
.olt-tablero__tabla { background: transparent !important; color: var(--olt-texto); }
/* Los estilos globales de tablas fijan la última columna (pensada para acciones) y pintan su fondo. */
.olt-tablero__tabla :deep(table) { width: 100% !important; background: transparent !important; }
.olt-tablero__tabla :deep(th),
.olt-tablero__tabla :deep(td) {
    position: static !important;
    background: transparent !important;
    box-shadow: none !important;
    color: var(--olt-texto);
}
/* A 1366 la columna «Desde» cabe sin cortarse. */
.olt-tablero__tabla :deep(th),
.olt-tablero__tabla :deep(td) { padding-right: 8px !important; padding-left: 8px !important; }
.olt-tablero__tabla :deep(td) { white-space: nowrap; }
.olt-tablero__enlace { padding: 0; border: 0; background: none; font: inherit; cursor: pointer; }
.olt-tablero__enlace:focus-visible,
.olt-tablero__olt:focus-visible { outline: 2px solid var(--olt-primario); outline-offset: 2px; }
.olt-tablero__puerto { color: var(--olt-primario-texto); font-weight: 700; }
.olt-tablero__todas { align-self: flex-start; }
.olt-tablero__olt {
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 10px 12px;
    border: 1px solid var(--olt-borde);
    border-radius: 8px;
    background: transparent;
    color: var(--olt-texto);
    font: inherit;
    text-align: left;
    cursor: pointer;
}
.olt-tablero__olt:hover { border-color: var(--olt-primario-claro); }
.olt-tablero__olt--activa { border-color: var(--olt-primario); box-shadow: 0 0 0 1px var(--olt-primario); }
.olt-tablero__olt-fila { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 4px 8px; }
.olt-tablero__tenue { margin: 0; font-size: 12.5px; color: var(--olt-texto-tenue); }
@media (max-width: 1100px) {
    .olt-tablero__tarjetas { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .olt-tablero__cuerpo { grid-template-columns: minmax(0, 1fr); }
}
</style>
