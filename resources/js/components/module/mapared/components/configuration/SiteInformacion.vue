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
                                <div class="col-12 col-md-6">
                                    <q-input v-model="f.name" label="Nombre" outlined dense :readonly="!hasEdit"
                                        :rules="[(v) => !!v || 'Requerido']" />
                                </div>
                                <div class="col-12 col-md-3">
                                    <q-select v-model="f.estado" :options="ESTADOS" emit-value map-options label="Estado"
                                        outlined dense :readonly="!hasEdit" />
                                </div>
                                <div class="col-12 col-md-3">
                                    <q-select v-model="f.tipo_id" :options="tipos" option-value="id" option-label="nombre"
                                        emit-value map-options clearable label="Tipo de site" outlined dense
                                        :readonly="!hasEdit">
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
                            <div class="si-titulo q-mt-lg">Apariencia en el mapa</div>
                            <div class="si-subtitulo">Colores con los que se ve este site</div>
                            <div class="si-apariencia">
                                <div class="si-apariencia__col">
                                    <div class="si-apariencia__titulo">
                                        Color de fondo
                                        <span class="si-hex">{{ (f.color || "—").toUpperCase() }}</span>
                                    </div>
                                    <div class="si-muestras" role="radiogroup" aria-label="Color de fondo">
                                        <button v-for="c in COLORES_FONDO" :key="c.hex" type="button" role="radio"
                                            class="si-muestra" :class="{ 'si-muestra--elegida': igual(f.color, c.hex), 'si-muestra--clara': c.clara }"
                                            :style="{ background: c.hex }" :aria-checked="igual(f.color, c.hex)" :aria-label="c.nombre"
                                            :title="c.nombre" :disabled="!hasEdit" @click="f.color = c.hex">
                                            <q-icon v-if="igual(f.color, c.hex)" name="check" size="18px" />
                                        </button>
                                    </div>
                                    <div v-if="f.color && !enMuestras(COLORES_FONDO, f.color)" class="si-fuera">
                                        Color personalizado
                                    </div>
                                </div>
                                <div class="si-apariencia__col">
                                    <div class="si-apariencia__titulo">
                                        Color del icono
                                        <span v-if="f.icon_color && !enMuestras(COLORES_ICONO, f.icon_color)" class="si-hex">{{ f.icon_color.toUpperCase() }}</span>
                                    </div>
                                    <div class="si-muestras" role="radiogroup" aria-label="Color del icono">
                                        <button v-for="c in COLORES_ICONO" :key="c.hex" type="button" role="radio"
                                            class="si-muestra" :class="{ 'si-muestra--elegida': igual(f.icon_color, c.hex), 'si-muestra--clara': c.clara }"
                                            :style="{ background: c.hex }" :aria-checked="igual(f.icon_color, c.hex)" :aria-label="c.nombre"
                                            :title="c.nombre" :disabled="!hasEdit" @click="f.icon_color = c.hex">
                                            <q-icon v-if="igual(f.icon_color, c.hex)" name="check" size="18px" />
                                        </button>
                                    </div>
                                    <q-btn no-caps unelevated class="si-otro-color" label="Elegir otro color…"
                                        :disable="!hasEdit" @click="paletaAbierta = true" />
                                </div>
                                <div class="si-apariencia__vista" aria-label="Vista previa del marcador">
                                    <div class="si-marcador" :style="{ background: f.color || '#3a76d0' }">
                                        <q-icon name="router" :style="{ color: f.icon_color || '#fff' }" size="22px" />
                                    </div>
                                    <div class="text-caption text-grey-7">Vista previa</div>
                                </div>
                            </div>
                            <q-dialog v-model="paletaAbierta">
                                <q-card style="min-width: 320px">
                                    <q-card-section class="si-titulo q-pb-none">Elegir otro color</q-card-section>
                                    <q-card-section>
                                        <awesome-marker-icon :color="f.color" :icon-color="f.icon_color" :disable="!hasEdit"
                                            @change-color="(v) => (f.color = v)" @change-icon-color="(v) => (f.icon_color = v)" />
                                    </q-card-section>
                                    <q-card-actions align="right">
                                        <q-btn flat no-caps color="primary" label="Listo" v-close-popup />
                                    </q-card-actions>
                                </q-card>
                            </q-dialog>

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
                    <div ref="mapaEl" class="si-mapa"></div>
                </q-card>
                <q-card flat bordered class="q-mt-md">
                    <q-card-section>
                        <div class="si-titulo">Ocupación de racks</div>
                        <div v-if="!f.racks.length" class="text-grey-7 text-caption">Este site aún no tiene racks.</div>
                        <div v-for="r in f.racks" :key="r.id" class="q-mb-sm">
                            <div class="row justify-between text-caption">
                                <span>{{ r.nombre || `Rack ${r.id}` }}</span>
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
        <div class="si-barra" v-if="hasEdit">
            <span class="text-caption text-grey-7" v-if="hayCambios">Tienes cambios sin guardar</span>
            <q-space />
            <q-btn no-caps flat label="Descartar" :disable="!hayCambios || guardando" @click="descartar" />
            <q-btn no-caps unelevated color="primary" label="Guardar cambios" :disable="!hayCambios"
                :loading="guardando" @click="guardar" />
        </div>
    </div>
    <div v-else class="q-pa-xl text-center"><q-spinner color="primary" size="32px" /></div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import L from "leaflet";
import { colorTema } from "../../../../../helpers/colorTema";
import AwesomeMarkerIcon from "../AwesomeMarkerIcon.vue";
import { message } from "../../../../../helpers/toastMsg";

defineOptions({ name: "SiteInformacion" });

const props = defineProps({
    object: Object,
    hasEdit: Boolean,
    activa: { type: Boolean, default: true },
});
const emits = defineEmits(["updated", "siguiente", "dirty"]);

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
const mapaEl = ref(null);
let mapa = null;
let marcador = null;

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

// Muestras de «Apariencia en el mapa» (diseño aprobado). La paleta completa queda en «Elegir otro color…».
const COLORES_FONDO = [
    { hex: "#d9423e", nombre: "Rojo" }, { hex: "#b5322d", nombre: "Rojo oscuro" }, { hex: "#e8a54b", nombre: "Naranja" },
    { hex: "#5aad5e", nombre: "Verde" }, { hex: "#3f8a3f", nombre: "Verde oscuro" }, { hex: "#5bc0de", nombre: "Aqua" },
    { hex: "#8e5db8", nombre: "Morado" }, { hex: "#6f3f9c", nombre: "Morado oscuro" }, { hex: "#d63ac1", nombre: "Magenta" },
    { hex: "#808080", nombre: "Gris" }, { hex: "#1a1a1a", nombre: "Negro" },
];
const COLORES_ICONO = [
    { hex: "#ffffff", nombre: "Blanco", clara: true }, { hex: "#d9dce3", nombre: "Gris claro", clara: true },
    { hex: "#f5e14a", nombre: "Amarillo", clara: true }, { hex: "#7ee07a", nombre: "Verde claro", clara: true },
    { hex: "#7fb3ff", nombre: "Azul claro" }, { hex: "#ff9ad5", nombre: "Rosa" }, { hex: "#14285a", nombre: "Azul marino" },
    { hex: "#1a1a1a", nombre: "Negro" },
];
const igual = (a, b) => !!a && !!b && String(a).toLowerCase() === String(b).toLowerCase();
const enMuestras = (lista, v) => lista.some((c) => igual(c.hex, v));
const paletaAbierta = ref(false);
const hayCambios = computed(() => !!f.value && foto(f.value) !== original.value);

const tipoNombre = computed(() => tipos.value.find((t) => t.id === f.value?.tipo_id)?.nombre);
const estadoTexto = computed(() => ESTADOS.find((e) => e.value === f.value?.estado)?.label);
const estadoColor = computed(() => ({ activo: "positive", en_construccion: "warning", inactivo: "grey-6" })[f.value?.estado] || "grey");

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
    await nextTick();
    pintarMapa();
    // Lo que los controles reescriban al montarse (mismo valor, otro formato) no cuenta como cambio.
    await nextTick();
    if (f.value) original.value = foto(f.value);
};

const pintarMapa = () => {
    if (!mapaEl.value) return;
    if (!mapa) {
        mapa = L.map(mapaEl.value, { zoomControl: true }).setView([f.value.lat ?? 23.6, f.value.lng ?? -102.5], f.value.lat != null ? 15 : 4);
        L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
            maxZoom: 19,
            attribution: "&copy; OpenStreetMap",
        }).addTo(mapa);
        mapa.on("click", (e) => {
            if (!props.hasEdit) return;
            f.value.lat = Number(e.latlng.lat.toFixed(7));
            f.value.lng = Number(e.latlng.lng.toFixed(7));
        });
    }
    ponerMarcador();
    setTimeout(() => mapa && mapa.invalidateSize(), 50);
};

const ponerMarcador = () => {
    if (!mapa || !f.value) return;
    const { lat, lng } = f.value;
    if (typeof lat !== "number" || typeof lng !== "number" || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
        if (marcador) {
            marcador.remove();
            marcador = null;
        }
        return;
    }
    if (marcador) marcador.setLatLng([lat, lng]);
    else marcador = L.circleMarker([lat, lng], { radius: 9, color: colorTema(), fillColor: colorTema("--mn-principal-claro", "#64B5F6"), fillOpacity: 0.9 }).addTo(mapa);
    mapa.setView([lat, lng], Math.max(mapa.getZoom(), 15));
};

watch(() => [f.value?.lat, f.value?.lng], ponerMarcador);
watch(() => props.activa, async (v) => {
    if (v) {
        await nextTick();
        mapa && mapa.invalidateSize();
    }
});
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
    if (mapa) mapa.remove();
});

defineExpose({ hayCambios });
</script>

<style scoped>
.si-pagina { padding: 16px 24px 88px; font-family: Inter, system-ui, sans-serif; }
.si-columnas { display: flex; gap: 16px; align-items: flex-start; flex-wrap: wrap; }
.si-principal { flex: 1 1 520px; min-width: 0; }
.si-lateral { flex: 0 0 340px; max-width: 100%; }
.si-titulo { font-weight: 600; color: var(--mn-principal-texto); margin-bottom: 10px; }
.si-identidad { border-left: 4px solid #3a76d0; }
/* Sin .row: el `.row > *` de Bootstrap estiraba el icono a todo el ancho (elipse). */
.si-identidad__fila { display: flex; align-items: center; gap: 16px; flex-wrap: nowrap; }
.si-identidad__icono { flex: 0 0 40px; width: 40px !important; height: 40px !important; }
.si-identidad__texto { flex: 1 1 auto; min-width: 0; }
.si-mapa { height: 220px; margin: 8px 16px 16px; border-radius: 6px; overflow: hidden; z-index: 0; }
.si-marcador { width: 44px; height: 44px; border-radius: 50% 50% 50% 0; transform: rotate(-45deg); display: flex; align-items: center; justify-content: center; margin: 12px 0 10px; }
.si-marcador .q-icon { transform: rotate(45deg); }
.si-siguiente { border-color: var(--mn-principal); }
.si-subtitulo { color: #6b7280; font-size: 13px; margin: -6px 0 12px; }
/* Dos columnas que pasan a una en pantallas angostas (sin .row/.col: Bootstrap estira a sus hijos). */
.si-apariencia { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px 28px; align-items: start; }
.si-apariencia__titulo { font-weight: 500; margin-bottom: 8px; display: flex; align-items: center; }
.si-apariencia__vista { display: flex; flex-direction: column; align-items: center; justify-content: center; }
.si-muestras { display: flex; flex-wrap: wrap; gap: 10px; }
.si-muestra { width: 32px; height: 32px; flex: 0 0 32px; border-radius: 50%; border: none; padding: 0; cursor: pointer;
    display: inline-flex; align-items: center; justify-content: center; color: #fff; box-shadow: inset 0 0 0 1px rgba(0, 0, 0, .12); }
.si-muestra--clara { box-shadow: inset 0 0 0 1px #b9bec9; }
.si-muestra--elegida { box-shadow: 0 0 0 2px #fff, 0 0 0 4px var(--mn-principal); }
.si-muestra .q-icon { color: #fff; filter: drop-shadow(0 0 1px rgba(0, 0, 0, .8)); }
.si-muestra:disabled { cursor: default; }
.si-muestra:focus-visible { outline: 2px solid var(--mn-principal); outline-offset: 4px; }
.si-hex { font-family: ui-monospace, monospace; font-size: 12px; padding: 1px 6px; margin-left: 8px; border-radius: 4px;
    border: 1px solid #d9dce3; background: #f5f6f8; color: #333; }
.si-fuera { font-size: 12px; color: #6b7280; margin-top: 6px; }
.si-error { display: flex; align-items: center; gap: 12px; margin-bottom: 16px; padding: 10px 14px; border-radius: 6px;
    background: #fdecea; color: #b3261e; }
.si-error > span { flex: 1 1 auto; min-width: 0; }
.si-otro-color { margin-top: 14px; height: 36px; border: 1px solid #c5c9d3; background: #fff; color: #333; }
/* padding derecho: los botones flotantes de la esquina (teléfono, ayuda y JARVIS, que no se mueven) tapaban
   «Guardar cambios». */
.si-barra { position: fixed; left: 0; right: 0; bottom: 0; z-index: 2000; display: flex; gap: 8px; align-items: center; padding: 10px 230px 10px 24px; background: #fff; border-top: 1px solid #ddd; box-shadow: 0 -2px 8px rgba(0, 0, 0, .06); }
</style>

<style>
/* #1799 — modo oscuro: formulario de Información del site legible (etiquetas, placeholders, texto y bordes). */
[data-layout-mode="dark"] .si-pagina .q-card { background: var(--bg-surface); color: var(--text-primary); border-color: var(--border-default); }
[data-layout-mode="dark"] .si-pagina .si-titulo { color: var(--mn-200); }
[data-layout-mode="dark"] .si-pagina .si-subtitulo,
[data-layout-mode="dark"] .si-pagina .si-fuera { color: var(--text-secondary); }
[data-layout-mode="dark"] .si-pagina .q-field__label,
[data-layout-mode="dark"] .si-pagina .q-field__native::placeholder,
[data-layout-mode="dark"] .si-pagina .q-field__input::placeholder,
[data-layout-mode="dark"] .si-pagina .q-field__marginal,
[data-layout-mode="dark"] .si-pagina .q-field__bottom { color: var(--text-secondary); }
[data-layout-mode="dark"] .si-pagina .q-field__native,
[data-layout-mode="dark"] .si-pagina .q-field__input,
[data-layout-mode="dark"] .si-pagina .q-field__prefix,
[data-layout-mode="dark"] .si-pagina .q-field__suffix { color: var(--text-primary); }
[data-layout-mode="dark"] .si-pagina .q-field--outlined .q-field__control:before { border-color: var(--border-default); }
[data-layout-mode="dark"] .si-pagina .q-field--outlined .q-field__control:hover:before { border-color: var(--text-secondary); }
[data-layout-mode="dark"] .si-pagina .si-hex { background: var(--bg-hover); color: var(--text-primary); border-color: var(--border-default); }
[data-layout-mode="dark"] .si-pagina .si-otro-color { background: var(--bg-surface); color: var(--text-primary); border-color: var(--border-default); }
[data-layout-mode="dark"] .si-pagina .si-barra { background: var(--bg-surface); border-top-color: var(--border-default); }
</style>
