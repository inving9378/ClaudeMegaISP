<template>
    <div class="si-pagina" v-if="f">
        <div class="si-columnas">
            <div class="si-principal">
                <!-- Aviso propio (q-banner usa .row y el `.row > *` de Bootstrap lo aplastaba). -->
                <div v-if="errorCarga" class="si-error" role="alert">
                    <span>{{ errorCarga }} Puedes revisar y editar lo que ya se ve; al guardar se completa la ficha.</span>
                    <q-btn flat dense no-caps color="negative" label="Reintentar" @click="cargar" />
                </div>
                <!-- 1. Identidad -->
                <q-card flat bordered class="si-identidad">
                    <q-card-section class="si-identidad__fila">
                        <q-avatar
                            size="40px"
                            class="si-identidad__icono"
                            :style="{ background: f.color || '#3a76d0', color: f.icon_color || '#fff' }"
                            icon="router"
                        />
                        <div class="si-identidad__texto">
                            <div class="text-h6">{{ f.name || "Site sin nombre" }}</div>
                            <div class="q-gutter-xs">
                                <q-chip dense :color="estadoColor" text-color="white">{{ estadoTexto }}</q-chip>
                                <q-chip dense outline color="primary" v-if="tipoNombre">{{ tipoNombre }}</q-chip>
                            </div>
                        </div>
                    </q-card-section>
                </q-card>

                <!-- 2. Identificación -->
                <q-card flat bordered class="q-mt-md">
                    <q-card-section>
                        <div class="si-titulo">Identificación</div>
                        <q-form ref="form" greedy>
                            <div class="row q-col-gutter-md">
                                <div class="col-12 col-md-5">
                                    <q-input v-model="f.name" label="Nombre" outlined dense :readonly="!hasEdit"
                                        :rules="[(v) => !!v || 'Requerido']" />
                                </div>
                                <div class="col-12 col-md-3">
                                    <q-select v-model="f.estado" :options="ESTADOS" emit-value map-options label="Estado"
                                        outlined dense :readonly="!hasEdit" />
                                </div>
                                <div class="col-12 col-md-4">
                                    <q-select v-model="f.tipo_id" :options="tipos" option-value="id" option-label="nombre"
                                        emit-value map-options clearable stack-label label="Tipo de site" outlined dense
                                        class="si-tipo" :readonly="!hasEdit">
                                        <template v-slot:no-option>
                                            <q-item><q-item-section class="text-grey-7">No hay tipos de site cargados.</q-item-section></q-item>
                                        </template>
                                    </q-select>
                                </div>
                                <div class="col-12">
                                    <q-input v-model="f.description" type="textarea" :rows="3" label="Descripción"
                                        outlined dense :readonly="!hasEdit" />
                                </div>
                            </div>

                            <!-- 3. Ubicación -->
                            <div class="si-titulo q-mt-lg">Ubicación</div>
                            <div class="row q-col-gutter-md">
                                <div class="col-12">
                                    <q-input v-model="f.direccion" label="Dirección" outlined dense :readonly="!hasEdit"
                                        maxlength="255" />
                                </div>
                                <div class="col-6">
                                    <q-input v-model.number="f.lat" type="number" step="any" label="Latitud" outlined dense
                                        :readonly="!hasEdit" :rules="[reglaLat]" />
                                </div>
                                <div class="col-6">
                                    <q-input v-model.number="f.lng" type="number" step="any" label="Longitud" outlined dense
                                        :readonly="!hasEdit" :rules="[reglaLng]" />
                                </div>
                            </div>
                            <div class="text-caption text-grey-7">
                                {{ hasEdit ? "Haz clic en el mapa de la derecha para fijar el punto." : "" }}
                            </div>

                            <!-- 4. Apariencia en el mapa (muestras redondas; la paleta completa solo en el diálogo) -->
                            <apariencia-mapa v-model:color="f.color" v-model:icon-color="f.icon_color" :has-edit="hasEdit"
                                subtitulo="Colores con los que se ve este site" />

                            <!-- 5. Cuarto de equipos -->
                            <div class="si-titulo q-mt-lg">Cuarto de equipos</div>
                            <div class="row q-col-gutter-md">
                                <div class="col-12 col-md-4">
                                    <q-input v-model.number="f.largo_m" type="number" step="0.1" min="0.5" max="500"
                                        label="Largo (m)" outlined dense :readonly="!hasEdit" :rules="[reglaMedida]" />
                                </div>
                                <div class="col-12 col-md-4">
                                    <q-input v-model.number="f.ancho_m" type="number" step="0.1" min="0.5" max="500"
                                        label="Ancho (m)" outlined dense :readonly="!hasEdit" :rules="[reglaMedida]" />
                                </div>
                                <div class="col-12 col-md-4">
                                    <q-input v-model.number="f.holgura_m" type="number" step="0.1" min="0" max="50"
                                        label="Holgura de cable (m)" outlined dense :readonly="!hasEdit"
                                        :rules="[reglaHolgura]" />
                                </div>
                            </div>
                        </q-form>
                    </q-card-section>
                </q-card>
            </div>

            <!-- 6. Panel lateral -->
            <div class="si-lateral">
                <q-card flat bordered>
                    <q-card-section class="q-pb-none"><div class="si-titulo">Vista previa del mapa</div></q-card-section>
                    <mapa-punto :lat="f.lat" :lng="f.lng" :activa="activa" @punto="fijarPunto" />
                </q-card>
                <q-card flat bordered class="q-mt-md">
                    <q-card-section>
                        <div class="si-titulo">Ocupación de racks</div>
                        <div v-if="!f.racks.length" class="text-grey-7 text-caption">Este site aún no tiene racks.</div>
                        <div v-for="(r, i) in f.racks" :key="r.id" class="q-mb-sm">
                            <div class="row justify-between text-caption">
                                <span>{{ nombreRack(r, i) }}</span>
                                <span>{{ r.usadas_u }} de {{ r.total_u }} U</span>
                            </div>
                            <q-linear-progress rounded size="10px" color="primary" track-color="grey-3"
                                :value="Math.min(1, r.usadas_u / (r.total_u || 1))" />
                        </div>
                    </q-card-section>
                </q-card>
                <q-card flat bordered class="q-mt-md si-siguiente">
                    <q-card-section>
                        <div class="si-titulo">Siguiente paso</div>
                        <div class="text-body2 q-mb-sm">Acomoda los equipos y conecta sus puertos.</div>
                        <q-btn no-caps unelevated color="primary" label="Ir a Dispositivos y conexiones"
                            icon-right="arrow_forward" @click="emits('siguiente')" />
                    </q-card-section>
                </q-card>
            </div>
        </div>

        <!-- 7. Barra inferior fija -->
        <barra-guardar v-if="hasEdit" :hay-cambios="hayCambios" :guardando="guardando" @descartar="descartar"
            @guardar="guardar" @cerrar="emits('cerrar')" />
    </div>
    <div v-else class="q-pa-xl text-center"><q-spinner color="primary" size="32px" /></div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import AparienciaMapa from "../formulario/AparienciaMapa.vue";
import BarraGuardar from "../formulario/BarraGuardar.vue";
import MapaPunto from "../formulario/MapaPunto.vue";
import { message } from "../../../../../helpers/toastMsg";

defineOptions({ name: "SiteInformacion" });

const props = defineProps({
    object: Object,
    hasEdit: Boolean,
    activa: { type: Boolean, default: true },
});
const emits = defineEmits(["updated", "siguiente", "dirty", "cerrar"]);

const ESTADOS = [
    { label: "Activo", value: "activo" },
    { label: "En construcción", value: "en_construccion" },
    { label: "Inactivo", value: "inactivo" },
];

const f = ref(null);
const original = ref("");
const tipos = ref([]);
const form = ref(null);
const guardando = ref(false);

const CAMPOS = ["name", "description", "estado", "tipo_id", "direccion", "lat", "lng", "largo_m", "ancho_m", "holgura_m", "color", "icon_color"];
const NUMERICOS = ["tipo_id", "lat", "lng", "largo_m", "ancho_m", "holgura_m"];
// Foto NORMALIZADA: «12» y 12, «#F0AD4E» y «#f0ad4e», «» y null son lo mismo. Así cargar los datos (o un
// componente que reescribe el valor igual) no marca «cambios sin guardar»; solo lo que toca el usuario.
const normal = (c, v) => {
    if (v === undefined || v === null || v === "") return null;
    if (NUMERICOS.includes(c)) return isNaN(Number(v)) ? String(v) : Number(v);
    if (c === "color" || c === "icon_color") return String(v).toLowerCase();
    return String(v);
};
const foto = (o) => JSON.stringify(CAMPOS.map((c) => normal(c, o[c])));

const hayCambios = computed(() => !!f.value && foto(f.value) !== original.value);

const tipoNombre = computed(() => tipos.value.find((t) => t.id === f.value?.tipo_id)?.nombre);
const estadoTexto = computed(() => ESTADOS.find((e) => e.value === f.value?.estado)?.label);
const estadoColor = computed(() => ({ activo: "positive", en_construccion: "warning", inactivo: "grey-6" })[f.value?.estado] || "grey");

// Rack sin nombre propio (vacío o el genérico «Rack») se numera por orden: «Rack 1», «Rack 2»…
const nombreRack = (r, i) => {
    const n = String(r.nombre ?? "").trim();
    return !n || n.toLowerCase() === "rack" ? `Rack ${i + 1}` : n;
};
const vacio = (v) => v === null || v === undefined || v === "";
const reglaLat = (v) => vacio(v) || (v >= -90 && v <= 90) || "Entre -90 y 90";
const reglaLng = (v) => vacio(v) || (v >= -180 && v <= 180) || "Entre -180 y 180";
const reglaMedida = (v) => vacio(v) || (v >= 0.5 && v <= 500) || "Entre 0.5 y 500 m";
const reglaHolgura = (v) => vacio(v) || (v >= 0 && v <= 50) || "Entre 0 y 50 m";

const errorCarga = ref(null);

/** Si la ficha no se pudo leer, el formulario se arma con lo que el mapa ya sabe del site. */
const desdeObjeto = () => {
    const o = props.object || {};
    const d = o.data || {};
    const c = o.coords || {};
    const num = (v) => (v === null || v === undefined || v === "" || isNaN(Number(v)) ? null : Number(v));
    return {
        id: o.id, name: d.name ?? o.text ?? "", description: d.description ?? "", color: o.color ?? null,
        icon_color: o.icon_color ?? null, lat: num(c.lat), lng: num(c.lng), estado: "activo", tipo_id: null,
        direccion: null, largo_m: null, ancho_m: null, holgura_m: 1, racks: [],
    };
};

// Toda carga termina en el finally (éxito o error): nunca deja la pestaña «cargando».
const cargar = async () => {
    errorCarga.value = null;
    try {
        const { data } = await axios.get(`/mapa-red/api/layers/${props.object.id}/info`);
        tipos.value = Array.isArray(data?.tipos) ? data.tipos : [];
        f.value = { racks: [], ...data };
    } catch (e) {
        errorCarga.value = e?.response?.data?.message || "No se pudo cargar la información del site.";
        if (!f.value) f.value = desdeObjeto();
    } finally {
        if (f.value) original.value = foto(f.value);
    }
    // Lo que los controles reescriban al montarse (mismo valor, otro formato) no cuenta como cambio.
    await nextTick();
    if (f.value) original.value = foto(f.value);
};

const fijarPunto = ({ lat, lng }) => {
    if (!props.hasEdit) return;
    f.value.lat = lat;
    f.value.lng = lng;
};

watch(hayCambios, (v) => emits("dirty", v));

const descartar = () => {
    const base = JSON.parse(original.value);
    CAMPOS.forEach((c, i) => (f.value[c] = base[i]));
};

const guardar = async () => {
    if (!(await form.value.validate())) return;
    guardando.value = true;
    try {
        const { data } = await axios.put(`/mapa-red/api/layers/${props.object.id}/info`, f.value);
        tipos.value = data.tipos;
        f.value = { ...data };
        original.value = foto(f.value);
        // El objeto del mapa se actualiza en el lugar y se avisa para que el mapa repinte sin recargar.
        const o = props.object;
        o.data = { ...(o.data || {}), name: data.name, description: data.description };
        o.text = data.name;
        o.color = data.color;
        o.icon_color = data.icon_color;
        if (data.lat != null) o.coords = { lat: data.lat, lng: data.lng };
        emits("updated", o);
        message("Información del site guardada");
    } catch (e) {
        const errs = e?.response?.data?.errors;
        message(errs ? Object.values(errs).flat()[0] : "No se pudo guardar. Revisa los datos.", "error");
    } finally {
        guardando.value = false;
    }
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
    window.addEventListener("beforeunload", antesDeSalir);
});
onBeforeUnmount(() => {
    window.removeEventListener("beforeunload", antesDeSalir);
});

defineExpose({ hayCambios });
</script>

<style src="../formulario/formulario.css"></style>

<style>
/* #1874 — «Tipo de site» sin recortar, y muestras de color visibles en modo oscuro (anillo claro y marca fuerte en la elegida). */
.si-pagina .si-tipo { min-width: 0; }
[data-layout-mode="dark"] .si-pagina .si-muestra { box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .55); }
[data-layout-mode="dark"] .si-pagina .si-muestra--elegida { box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .55), 0 0 0 2px var(--bg-surface), 0 0 0 4px var(--mn-principal); }
</style>
