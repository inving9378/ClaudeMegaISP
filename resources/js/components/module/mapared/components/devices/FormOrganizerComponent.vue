<template>
    <template v-if="object"
        ><q-btn
            color="primary"
            icon="edit"
            round
            size="sm"
            @click="dialog = true"
            ><q-tooltip>Editar</q-tooltip></q-btn
        ></template
    >
    <template v-else
        ><q-btn
            color="primary"
            icon="view_comfy"
            round
            style="font-size: 11px"
            @click="dialog = true"
            v-if="btn"
            ><q-tooltip>Agregar organizador</q-tooltip></q-btn
        >
        <q-item clickable style="padding: 5px" @click="dialog = true" v-else>
            <q-item-section avatar>
                <q-icon name="view_comfy" />
            </q-item-section>
            <q-item-section style="margin-left: 5px">
                Organizador
            </q-item-section>
        </q-item></template
    >

    <q-dialog v-model="dialog" persistent @before-show="onShowDialog">
        <q-card>
            <q-card-section class="q-pa-none">
                <q-item>
                    <q-item-section
                        ><h6>
                            {{ object ? "Editar" : "Adicionar" }}
                            organizador
                        </h6></q-item-section
                    >
                    <q-item-section avatar>
                        <q-btn
                            icon="close"
                            flat
                            round
                            dense
                            @click="dialog = false"
                        />
                    </q-item-section>
                </q-item>
            </q-card-section>

            <q-separator />
            <q-card-section>
                <q-form ref="form" greedy>
                    <div class="row">
                        <div class="col">
                            <label for="object-name">Nombre</label>
                            <q-input
                                v-model="currentObject.name"
                                for="object-name"
                                :rules="[(val) => !!val || 'Requerido']"
                                outlined
                                dense
                            />
                            <!-- #1657: la cuadrícula se dibuja EXACTA (una sola, numerada por filas). En un equipo que ya
                                 existe solo cambia si se vuelve a configurar (no se agregan ni quitan puertos). -->
                            <q-toggle
                                v-if="object"
                                v-model="reconfigurar"
                                dense
                                class="q-mt-sm"
                                label="Dibujar con esta cuadrícula (columnas × filas)"
                            />
                            <template v-if="!object || reconfigurar">
                                <label for="object-columns">Columnas</label
                                ><q-input
                                    v-model.number="currentObject.data.columns"
                                    type="number"
                                    min="1"
                                    for="object-columns"
                                    :rules="[(val) => val >= 1 || 'Requerido']"
                                    outlined
                                    dense />
                                <label for="object-rows">Filas</label
                                ><q-input
                                    v-model.number="currentObject.data.rows"
                                    type="number"
                                    min="1"
                                    for="object-rows"
                                    :rules="[(val) => val >= 1 || 'Requerido', () => alcanzaParaPuertos || `La cuadrícula tiene ${lugares} lugares y el equipo ${puertosPorLado} puertos por lado`]"
                                    outlined
                                    dense
                                />
                                <q-checkbox
                                    v-if="sugerirBuffer(currentObject.data.columns)"
                                    v-model="currentObject.data.buffer12"
                                    dense
                                    label="Buffer de 12 hilos por fila (cada fila es un buffer, rotulado «Buffer N»)"
                                    @update:model-value="bufferTocado = true"
                                />
                                <!-- #1673: origen del panel (fuera de modo buffer, donde las columnas son las fibras) -->
                                <div v-if="!conBuffer" class="q-mt-xs">
                                    <span class="text-caption">Puerto 1</span>
                                    <q-btn-toggle
                                        v-model="origenPanel"
                                        dense
                                        unelevated
                                        no-caps
                                        toggle-color="primary"
                                        :options="[{ label: 'a la izquierda', value: 'izq' }, { label: 'a la derecha', value: 'der' }]"
                                    />
                                    <div class="text-caption">Numeración por filas: {{ origenPanel === 'der' ? 'el 1 queda a la derecha de cada fila' : 'el 1 queda a la izquierda de cada fila' }}. Solo cambia cómo se dibuja.</div>
                                </div>
                                <!-- #1672: la franja de colores de fibra de abajo es opcional (apagarla ahorra una franja de altura) -->
                                <q-checkbox
                                    v-if="conBuffer"
                                    v-model="fibrasAbajo"
                                    dense
                                    label="Repetir los colores de fibra debajo del equipo"
                                />
                                <div v-if="sugerirBuffer(currentObject.data.columns) && currentObject.data.buffer12" class="q-mt-xs">
                                    <label for="object-colores">Colores del hilo</label>
                                    <q-select
                                        v-model="currentObject.data.colores_hilo"
                                        for="object-colores"
                                        :options="PRESETS_COLOR_HILO"
                                        option-value="id"
                                        option-label="nombre"
                                        emit-value
                                        map-options
                                        outlined
                                        dense
                                    />
                                </div>
                                <div class="mr-form-u text-caption q-mt-sm" :class="{ 'mr-form-u--aviso': avisoU || !ancho.cabe }">
                                    Con {{ filas }} {{ filas === 1 ? "fila" : "filas" }} de {{ columnas }} necesita
                                    <b>{{ uNecesarias }} U</b> (puerto mínimo {{ ancho.minimo.ancho }} × {{ ancho.minimo.alto }} px, número de 12 px{{ conBuffer ? (fibrasAbajo ? ", con los dos encabezados de colores de fibra" : ", con el encabezado de colores de fibra") : "" }}).
                                    <template v-if="!object"> Se crea con {{ uNecesarias }} U.</template>
                                    <div v-if="avisoU">
                                        Este equipo mide {{ object.alto_u }} U: no caben sus {{ filas }} filas. Súbelo a {{ uNecesarias }} U con el
                                        botón + de su cabecera en el rack (no se cambia solo).
                                    </div>
                                    <div v-if="!ancho.cabe">
                                        Con {{ columnas }} columnas el puerto queda de {{ ancho.anchoPuerto }} px de ancho, menos que el mínimo
                                        de {{ ancho.minimo.ancho }} px (o el número baja de 12 px): no cabe a lo ancho del rack.
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                    <!-- #1674: reconfigurar disposición (solo redibujar) de este equipo, con confirmación -->
                    <ReconfigurarDisposicion v-if="object && object.id" class="q-mt-md" :equipo-id="object.id" @cambio="refrescarClaves" />
                    <CampoTipoConector v-model="currentObject.tipo_conector" :equipo="object?.id ? object : null" />
                </q-form>
            </q-card-section>

            <q-separator />

            <q-card-actions align="right" style="margin: 0px !important">
                <q-btn no-caps color="primary" label="Guardar" @click="save" />
                <q-btn
                    no-caps
                    flat
                    color="primary"
                    label="Cancelar"
                    @click="dialog = false"
                />
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script setup>
import { computed, ref, watch } from "vue";
import { errorValidation, message } from "../../../../../helpers/toastMsg";
import { hideLoading, showLoading } from "../../../../../helpers/loading";
import CampoTipoConector from "./CampoTipoConector.vue";
import { saveDevice } from "../../helper/devices-request";
import ReconfigurarDisposicion from "../ReconfigurarDisposicion.vue";
import { uParaCuadricula } from "../../helper/disposicionRack";
import { PRESETS_COLOR_HILO, PRESET_COLOR_POR_DEFECTO, anchoCuadricula, sugerirBuffer } from "../../helper/placaRack";

defineOptions({
    name: "FormOrganizerComponent",
});

const props = defineProps({
    object: Object,
    layer_id: {
        type: Number,
        default: null,
    },
    parent_id: {
        type: Number,
        default: null,
    },
    btn: {
        type: Boolean,
        default: false,
    },
});

const emits = defineEmits(["update"]);

const dialog = ref(false);
const currentObject = ref(null);
// #1674: tras aplicar/deshacer la reconfiguración, el formulario abierto toma las claves de disposición nuevas para no pisarlas al guardar.
const CLAVES_DISPOSICION = ["cuadricula", "columns", "rows", "buffer12", "colores_hilo", "fibras_abajo", "disposicion"];
const refrescarClaves = (claves) => {
    const nuevas = claves?.[object_id()] || claves?.[String(object_id())];
    if (!nuevas || !currentObject.value) return;
    const data = { ...(currentObject.value.data || {}) };
    CLAVES_DISPOSICION.forEach((k) => (k in nuevas ? (data[k] = nuevas[k]) : delete data[k]));
    currentObject.value.data = data;
};
const object_id = () => props.object?.id;
const form = ref(null);
// #1657: reconfigurar la cuadrícula de un equipo existente (por defecto no: los existentes no cambian solos).
const reconfigurar = ref(false);
const bufferTocado = ref(false);
const columnas = computed(() => Math.max(1, Math.floor(Number(currentObject.value?.data?.columns) || 1)));
const filas = computed(() => Math.max(1, Math.floor(Number(currentObject.value?.data?.rows) || 1)));
const lugares = computed(() => columnas.value * filas.value);
const puertosPorLado = computed(() => (props.object?.ports ?? []).filter((p) => p.type === "in").length);
const alcanzaParaPuertos = computed(() => !props.object || lugares.value >= puertosPorLado.value);
const conBuffer = computed(() => sugerirBuffer(columnas.value) && !!currentObject.value?.data?.buffer12);
// #1672: data.fibras_abajo (por defecto true); apagada, cuenta un solo encabezado de colores de fibra.
const fibrasAbajo = computed({
    get: () => currentObject.value?.data?.fibras_abajo !== false,
    set: (v) => {
        currentObject.value.data.fibras_abajo = !!v;
    },
});
// #1663: en modo buffer cuentan también los encabezados de colores de fibra (arriba y, si se pide, abajo).
// #1673: data.origen_panel («izq» por defecto). Solo dibujo: no renumera ni toca conexiones, por eso se puede cambiar sin reconfigurar.
const origenPanel = computed({
    get: () => (currentObject.value?.data?.origen_panel === "der" ? "der" : "izq"),
    set: (v) => {
        currentObject.value.data.origen_panel = v;
    },
});
const uNecesarias = computed(() => uParaCuadricula(filas.value, columnas.value, conBuffer.value, fibrasAbajo.value));
const ancho = computed(() => anchoCuadricula({ cols: columnas.value, filas: filas.value, buffer: conBuffer.value }));
/** Solo se avisa si las U ya guardadas del equipo no alcanzan; nunca se cambian en silencio. */
const avisoU = computed(() => !!props.object && Number(props.object.alto_u) > 0 && Number(props.object.alto_u) < uNecesarias.value);
// Con 12 columnas se sugiere el modo buffer (y se quita si deja de haber 12), salvo que la persona ya lo eligió.
watch(
    () => currentObject.value?.data?.columns,
    (c) => {
        if (!currentObject.value || bufferTocado.value) return;
        currentObject.value.data.buffer12 = sugerirBuffer(c);
    }
);

const setDefaultData = () => {
    reconfigurar.value = false;
    bufferTocado.value = false;
    // Copia de data: editar columnas/filas en el formulario no debe cambiar el equipo en pantalla antes de guardar.
    currentObject.value = props.object
        ? { ...props.object, data: { ...(props.object.data ?? {}) } }
        : {
              name: "Organizador",
              layer_id: props.layer_id,
              parent_id: props.parent_id,
              type: "organizer",
              position_x: 20,
              position_y: 20,
              data: {
                  rows: 8,
                  columns: 12,
                  cuadricula: true,
                  buffer12: true,
                  fibras_abajo: true,
                  colores_hilo: PRESET_COLOR_POR_DEFECTO,
              },
          };
};

const onShowDialog = () => {
    setDefaultData();
    if (props.object && currentObject.value.data.cuadricula) bufferTocado.value = true; // respeta lo ya guardado
};

const save = () => {
    form.value.validate().then((success) => {
        if (success) {
            storeOrSave();
        } else {
            errorValidation();
        }
    });
};

const storeOrSave = async () => {
    const d = currentObject.value.data;
    if (!props.object || reconfigurar.value) {
        d.cuadricula = true;
        d.buffer12 = conBuffer.value;
        d.fibras_abajo = d.fibras_abajo !== false;
        d.colores_hilo = d.colores_hilo || PRESET_COLOR_POR_DEFECTO;
        d.origen_panel = d.buffer12 ? "izq" : origenPanel.value;
    } else if (props.object) {
        // Sin reconfigurar no se toca la cuadrícula guardada (salvo el origen del panel, que solo es dibujo).
        const origen = origenPanel.value;
        currentObject.value.data = { ...(props.object.data ?? {}) };
        if (props.object.data?.cuadricula && !props.object.data?.buffer12) currentObject.value.data.origen_panel = origen;
    }
    showLoading();
    const result = await saveDevice(currentObject.value);
    hideLoading();
    if (result) {
        if (currentObject.value.id) {
            message("Dispositivo modificado correctamente");
        } else {
            message("Dispositivo agregado correctamente");
        }
        emits("update", result);
        dialog.value = false;
    } else {
        message(
            "Ha ocurrido un error interno. Consulte al administrador",
            "error"
        );
    }
};
</script>

<style scoped>
.mr-form-u {
    max-width: 320px;
    color: #555;
}
.mr-form-u--aviso {
    color: #b26a00;
}
</style>
<style scoped>
:deep(.q-field.row),
:deep(.q-field__control.row) {
    margin-left: 0px !important;
    margin-right: 0px !important;
    --bs-gutter-x: 0px !important;
}
:deep(.q-item__section.column) {
    width: auto !important;
    min-width: 10px !important;
}
</style>
