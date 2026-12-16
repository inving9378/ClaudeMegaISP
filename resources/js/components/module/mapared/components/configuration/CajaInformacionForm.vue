<template>
    <!-- #2305 — pestaña «Información» de caja de empalme y caja de servicio: la misma estructura que la del site. -->
    <div class="si-pagina si-pagina--dialogo" v-if="f">
        <div class="si-columnas" :class="{ 'si-columnas--caja': esServicio }">
            <div class="si-principal">
                <!-- 1. Identidad -->
                <q-card flat bordered class="si-identidad">
                    <q-card-section class="si-identidad__fila">
                        <q-avatar size="40px" class="si-identidad__icono"
                            :style="{ background: f.color || '#1E88E5', color: f.icon_color || '#fff' }" icon="inventory_2" />
                        <div class="si-identidad__texto">
                            <div class="text-h6">{{ f.name || "Caja sin nombre" }}</div>
                            <div class="q-gutter-xs">
                                <q-chip dense outline color="primary">{{ tipoTexto }}</q-chip>
                            </div>
                        </div>
                    </q-card-section>
                </q-card>

                <q-card flat bordered class="q-mt-md">
                    <q-card-section>
                        <!-- 2. Identificación -->
                        <div class="si-titulo">Identificación</div>
                        <q-form ref="form" greedy>
                            <div class="si-campos">
                                <q-input v-model="f.name" label="Nombre" outlined dense
                                    :readonly="!hasEdit" :rules="[(v) => !!v || 'Requerido']" />
                                <q-input :model-value="tipoTexto" label="Tipo de caja" outlined dense
                                    readonly />
                                <q-input v-model="f.description" class="si-campos__todo" type="textarea" :rows="3"
                                    label="Descripción" outlined dense :readonly="!hasEdit" />
                                <q-select v-model="f.estado" :options="opcionesEstado" emit-value map-options
                                    label="Estado" outlined dense :readonly="!hasEdit" />
                                <q-input v-model="f.direccion" label="Dirección" outlined dense maxlength="255"
                                    :readonly="!hasEdit" />
                            </div>

                            <!-- 3. Ubicación (solo lectura: la caja se mueve desde el mapa, que ajusta sus cables) -->
                            <div class="si-titulo q-mt-lg">Ubicación</div>
                            <div class="si-campos">
                                <q-input :model-value="punto.lat ?? '—'" label="Latitud" outlined dense readonly />
                                <q-input :model-value="punto.lng ?? '—'" label="Longitud" outlined dense readonly />
                            </div>
                            <div class="text-caption text-grey-7 q-mt-xs">Para moverla, arrástrala en el mapa.</div>

                            <!-- 3b. Ubicación y datos de la caja (#2411, ficha caja-info de #2410; solo cajas de empalme) -->
                            <template v-if="info">
                                <div class="si-titulo q-mt-lg">Ubicación de la caja</div>
                                <div class="si-campos">
                                    <q-input v-model="info.direccion_referencia" class="si-campos__todo" label="Dirección / referencia"
                                        outlined dense maxlength="255" :readonly="!hasEdit" />
                                    <q-select v-model="info.montaje" :options="opcionesMontaje" emit-value map-options clearable
                                        label="Montaje" outlined dense :readonly="!hasEdit" />
                                    <q-input v-model="info.poste" label="Poste" outlined dense maxlength="60" :readonly="!hasEdit" />
                                    <q-input v-model="info.altura_m" label="Altura (m)" type="number" min="0" max="100" step="0.1"
                                        outlined dense :readonly="!hasEdit"
                                        :rules="[(v) => v === '' || v === null || (Number(v) >= 0 && Number(v) <= 100) || 'Entre 0 y 100']" />
                                </div>

                                <div class="si-titulo q-mt-lg">Datos de la caja</div>
                                <div class="si-campos">
                                    <q-select v-model="info.modelo_id" :options="opcionesModelo" emit-value map-options clearable
                                        label="Modelo" outlined dense :readonly="!hasEdit" />
                                    <q-input v-model="info.fecha_instalacion" label="Fecha de instalación" type="date"
                                        outlined dense :readonly="!hasEdit" />
                                    <q-input v-model="info.responsable" label="Responsable" outlined dense maxlength="120"
                                        :readonly="!hasEdit" />
                                    <q-input v-model="info.notas" class="si-campos__todo" type="textarea" :rows="3" label="Notas"
                                        outlined dense maxlength="5000" :readonly="!hasEdit" />
                                </div>
                            </template>

                            <!-- 4. Apariencia en el mapa -->
                            <apariencia-mapa v-model:color="f.color" v-model:icon-color="f.icon_color" :has-edit="hasEdit"
                                :subtitulo="subtituloApariencia" icono="circle" :colores-fondo="COLORES_FONDO_CAJA" />
                        </q-form>
                    </q-card-section>
                </q-card>

                <caja-nomenclatura v-if="object?.dialog === 'service_box'" :object="object" :has-edit="hasEdit" />
                <q-card flat bordered class="q-mt-md" v-if="conectado">
                    <q-card-section>
                        <div class="si-titulo">Lo conectado</div>
                        <div class="si-conectado" v-for="c in conectado" :key="c.etiqueta">
                            <span>{{ c.etiqueta }}</span>
                            <strong :class="{ 'si-alerta': c.alerta }"
                                >{{ c.valor }}<q-tooltip v-if="c.ayuda">{{ c.ayuda }}</q-tooltip></strong
                            >
                        </div>
                        <div class="si-detalle" v-for="c in conectado.filter((x) => x.detalle)" :key="`d-${c.etiqueta}`">
                            {{ c.detalle }}
                        </div>
                    </q-card-section>
                </q-card>
            </div>

            <!-- 5. Panel lateral -->
            <div class="si-lateral">
                <q-card flat bordered class="si-vista-previa">
                    <q-card-section class="q-pb-none"><div class="si-titulo">Vista previa del mapa</div></q-card-section>
                    <mapa-punto :lat="punto.lat" :lng="punto.lng" />
                </q-card>
                <!-- #2860 — ficha «Potencia de la caja» (solo caja de servicio) -->
                <ficha-potencia-caja v-if="esServicio" class="q-mt-md" :caja-id="object?.id" />
            </div>
        </div>

        <barra-guardar v-if="hasEdit" pegada :hay-cambios="hayCambios" :guardando="guardando" @descartar="descartar"
            @guardar="guardar" @cerrar="emits('cerrar')" />
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import AparienciaMapa from "../formulario/AparienciaMapa.vue";
import CajaNomenclatura from "./CajaNomenclatura.vue";
import BarraGuardar from "../formulario/BarraGuardar.vue";
import MapaPunto from "../formulario/MapaPunto.vue";
import FichaPotenciaCaja from "../caja-servicio/FichaPotenciaCaja.vue";
import { COLORES_FONDO_CAJA } from "../formulario/muestras";
import { cambiosDeCaja, cambiosLocales, fichaDeCaja, fotoDeCaja, puntoDeCaja, resumenConectado } from "../../helper/cajaFormulario";
import { estiloMarcadorCaja, tipoDeCaja } from "../../helper/cajaServicio";
import { saveObject } from "../../helper/request";
import { getLayerByKeyProperty, updateLayerFromObject } from "../../helper/mapUtils";
import { errorValidation, message } from "../../../../../helpers/toastMsg";
import { registrarCambios } from "../../helper/cambiosPendientes";

defineOptions({ name: "CajaInformacionForm" });

const props = defineProps({
    object: Object,
    hasEdit: Boolean,
});
const emits = defineEmits(["updated", "cerrar"]);

const esServicio = computed(() => props.object?.dialog === "service_box");
const f = ref(null);
const original = ref("");
const form = ref(null);
const guardando = ref(false);
const conectado = ref(null);

// #2411 — ficha caja-info (solo empalme). null = no aplica o no se pudo leer: la sección no se muestra.
const info = ref(null);
const infoOriginal = ref("");
const opcionesModelo = ref([]);
const opcionesMontaje = [
    { label: "Poste", value: "poste" },
    { label: "Pared", value: "pared" },
    { label: "Subterráneo", value: "subterraneo" },
    { label: "Aéreo", value: "aereo" },
    { label: "Otro", value: "otro" },
];
const CAMPOS_INFO = ["estado", "direccion_referencia", "montaje", "poste", "altura_m", "modelo_id", "fecha_instalacion", "responsable", "notas"];
const vacioANull = (v) => (v === undefined || v === null || v === "" ? null : v);
const fotoInfo = (i) => JSON.stringify(CAMPOS_INFO.map((c) => (vacioANull(i?.[c]) === null ? null : String(i[c]))));
const hayCambiosInfo = computed(() => !!info.value && fotoInfo(info.value) !== infoOriginal.value);
const hayCambios = computed(() => (!!f.value && fotoDeCaja(f.value) !== original.value) || hayCambiosInfo.value);
const hayCambiosCaja = computed(() => !!f.value && fotoDeCaja(f.value) !== original.value);
const opcionesEstado = [
    { label: "Activo", value: "activo" },
    { label: "En construcción", value: "en_construccion" },
    { label: "Inactivo", value: "inactivo" },
];
const tipoTexto = computed(() => `Caja de ${tipoDeCaja(props.object).etiqueta}`);
const punto = computed(() => puntoDeCaja(props.object));
// Con tipo guardado, el mapa pinta la caja con el color de su tipo (helper/cajaServicio.js).
const subtituloApariencia = computed(() =>
    estiloMarcadorCaja(props.object?.data?.tipo_caja)
        ? "En el mapa esta caja se pinta con el color de su tipo; estos colores quedan guardados."
        : "Colores con los que se ve esta caja"
);

const cargar = async () => {
    f.value = fichaDeCaja(props.object);
    original.value = fotoDeCaja(f.value);
    // Lo que los controles reescriban al montarse (mismo valor, otro formato) no cuenta como cambio.
    await nextTick();
    original.value = fotoDeCaja(f.value);
};

// Resumen de lo conectado: sale del GET que ya usa el panel lateral del mapa; sin permiso o sin datos, no se muestra.
const cargarConectado = async () => {
    const id = props.object?.id;
    conectado.value = null;
    if (!id) return;
    try {
        const { data } = await axios.get(`/mapa-red/api/layers/${id}/resumen`);
        if (props.object?.id === id) conectado.value = resumenConectado(data);
    } catch (e) {
        conectado.value = null;
    }
};

const cargarInfo = async () => {
    const id = props.object?.id;
    info.value = null;
    if (!id || props.object?.dialog !== "junction_box") return;
    try {
        const { data } = await axios.get(`/mapa-red/api/layers/${id}/caja-info`);
        if (props.object?.id !== id) return;
        opcionesModelo.value = (data.modelos ?? []).map((m) => ({ label: m.nombre, value: m.id }));
        info.value = Object.fromEntries(CAMPOS_INFO.map((c) => [c, data[c] ?? null]));
        infoOriginal.value = fotoInfo(info.value);
    } catch (e) {
        info.value = null;
    }
};

watch(
    () => props.object?.id,
    (id) => {
        if (!id) return;
        cargar();
        cargarConectado();
        cargarInfo();
    }
);

const descartar = () => {
    cargar();
    cargarInfo();
};

const guardar = async () => {
    if (!props.hasEdit || !hayCambios.value || guardando.value) return;
    if (!(await form.value.validate())) {
        errorValidation();
        return;
    }
    const objeto = props.object;
    guardando.value = true;
    // Ficha de la caja (#2411): PUT propio; si falla no se toca lo demás.
    if (hayCambiosInfo.value) {
        try {
            const cuerpo = Object.fromEntries(CAMPOS_INFO.map((c) => [c, vacioANull(info.value[c])]));
            const { data } = await axios.put(`/mapa-red/api/layers/${objeto.id}/caja-info`, cuerpo);
            info.value = Object.fromEntries(CAMPOS_INFO.map((c) => [c, data[c] ?? null]));
            infoOriginal.value = fotoInfo(info.value);
        } catch (e) {
            guardando.value = false;
            message(e?.response?.data?.message || "No se pudo guardar la ficha de la caja", "error");
            return;
        }
    }
    if (!hayCambiosCaja.value) {
        guardando.value = false;
        message("Caja de empalme modificada correctamente");
        return;
    }
    const cambios = cambiosDeCaja(objeto, f.value);
    const guardado = await saveObject({ ...objeto, ...cambios });
    guardando.value = false;
    if (!guardado) {
        message("Ha ocurrido un error interno. Consulte al administrador", "error");
        return;
    }
    // El objeto del mapa se actualiza en el lugar para que al volver a abrir la caja se vea lo guardado.
    Object.assign(objeto, cambiosLocales(objeto, cambios));
    original.value = fotoDeCaja(f.value);
    // #2381: repinta el marcador de inmediato (antes quedaba con el color viejo hasta recargar).
    const capa = getLayerByKeyProperty(`layer-${guardado.id ?? objeto.id}`);
    if (capa) updateLayerFromObject(capa, { ...objeto, ...guardado });
    emits("updated", guardado);
    message(`Caja de ${objeto.dialog === "junction_box" ? "empalme" : "servicio"} modificada correctamente`);
};

// Aviso al salir con cambios sin guardar (cerrar pestaña / recargar).
const antesDeSalir = (e) => {
    if (hayCambios.value) {
        e.preventDefault();
        e.returnValue = "";
    }
};

onMounted(() => {
    cargar();
    cargarConectado();
    cargarInfo();
    window.addEventListener("beforeunload", antesDeSalir);
});
// #2455 — «Ir al otro extremo» pregunta antes de cambiar de caja si esta ficha tiene cambios (guardar / descartar / cancelar).
const soltarCambios = registrarCambios(`caja-informacion-${props.object?.id ?? ""}`, { hayCambios: () => props.hasEdit && hayCambios.value, guardar, descartar });
onBeforeUnmount(() => {
    window.removeEventListener("beforeunload", antesDeSalir);
    soltarCambios();
});
</script>

<style src="../formulario/formulario.css"></style>
<style scoped>
/* #2860 — caja de servicio: dos columnas de ancho parecido; se apilan en angosto. Clase propia, no toca site ni caja de empalme. */
.si-pagina .si-columnas--caja .si-principal { flex: 1 1 360px; }
.si-pagina .si-columnas--caja .si-lateral { flex: 1 1 360px; }
/* Sin .row/.col (Bootstrap estira a los hijos de Quasar). */
.si-campos { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 16px; row-gap: 4px; align-items: start; }
.si-campos__todo { grid-column: 1 / -1; }
.si-alerta { background: #ffb300; color: #000; border-radius: 4px; padding: 0 6px; }
.si-detalle { font-size: 12px; color: #6b6b6b; word-break: break-word; }
.si-conectado { display: flex; justify-content: space-between; gap: 12px; padding: 4px 0; }
@media (max-width: 700px) {
    .si-campos { grid-template-columns: minmax(0, 1fr); }
}
.si-vista-previa :deep(.si-mapa) { height: 380px; }
</style>
