<template>
    <q-dialog
        v-model="dialog"
        persistent
        @before-show="onShowDialog"
        @hide="emits('hide', currentObject)"
    >
        <q-card>
            <q-card-section class="q-pa-none">
                <q-item>
                    <q-item-section
                        ><h6>
                            {{ object ? "Editar" : "Configurar" }}
                            región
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
                        <div
                            class="col-lg-6 col-xl-6 col-md-6 col-sm-12 col-xs-12"
                        >
                            <label for="object-name">Nombre</label>
                            <q-input
                                v-model="currentObject.data.name"
                                for="object-name"
                                :rules="[(val) => !!val || 'Requerido']"
                                outlined
                                dense
                            />

                            <label for="object-description" class="q-mt-md"
                                >Descripción</label
                            ><q-input
                                v-model="currentObject.data.description"
                                type="textarea"
                                for="object-description"
                                :rows="3"
                                outlined
                                dense
                            />

                            <label for="object-municipality" class="q-mt-md"
                                >Municipio</label
                            >
                            <q-select
                                :model-value="municipio"
                                for="object-municipality"
                                :options="municipiosVisibles"
                                :loading="cargandoMunicipios"
                                :disable="!municipiosCargados"
                                :readonly="!puedeMunicipio"
                                :clearable="puedeMunicipio"
                                emit-value
                                map-options
                                use-input
                                hide-selected
                                fill-input
                                input-debounce="0"
                                behavior="menu"
                                outlined
                                dense
                                @filter="filtrarOpciones"
                                @update:model-value="(v) => (municipio = v ?? null)"
                            >
                                <template #no-option>
                                    <q-item>
                                        <q-item-section>Sin coincidencias</q-item-section>
                                    </q-item>
                                </template>
                            </q-select>
                            <small v-if="errorMunicipios" class="text-negative"
                                >No se pudieron cargar los municipios.</small
                            >
                            <small v-else-if="!puedeMunicipio" class="text-grey"
                                >Solo lectura: no tienes permiso para editar regiones.</small
                            >

                            <label for="object-pon-port" class="q-mt-md block"
                                >Puerto PON</label
                            >
                            <q-select
                                :model-value="puertoPon"
                                for="object-pon-port"
                                :options="puertosVisibles"
                                :loading="cargandoPuertos"
                                :disable="!puertosCargados"
                                :readonly="!puedeMunicipio"
                                :clearable="puedeMunicipio"
                                emit-value
                                map-options
                                use-input
                                hide-selected
                                fill-input
                                input-debounce="0"
                                behavior="menu"
                                outlined
                                dense
                                @filter="filtrarPuertos"
                                @update:model-value="(v) => (puertoPon = v ?? null)"
                            >
                                <template #no-option>
                                    <q-item>
                                        <q-item-section>Sin coincidencias</q-item-section>
                                    </q-item>
                                </template>
                            </q-select>
                            <small v-if="errorPuertos" class="text-negative"
                                >No se pudieron cargar los puertos PON.</small
                            >
                        </div>
                        <div
                            class="col-lg-6 col-xl-6 col-md-6 col-sm-12 col-xs-12"
                        >
                            <label for="object-color"
                                >Color
                                <q-badge
                                    :style="{
                                        'background-color': currentObject.color,
                                    }"
                                    >{{ currentObject.color }}</q-badge
                                ></label
                            >
                            <q-color
                                v-model="currentObject.color"
                                no-header
                                no-footer
                                default-view="palette"
                                class="no-gutter-x"
                            />
                        </div>
                    </div>
                </q-form>
            </q-card-section>

            <q-separator />

            <q-card-actions align="right" style="margin: 0px !important">
                <q-btn
                    no-caps
                    color="primary"
                    label="Guardar"
                    :loading="loading"
                    @click="save"
                />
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
import { ref, watch } from "vue";
import { saveObject } from "../helper/request";
import {
    getCatalogoMunicipios,
    getPuertoPonZona,
    getPuertosPon,
    getRegionesZona,
    putMunicipioZona,
    putPuertoPonZona,
} from "../helper/regiones-zona-request";
import {
    filtrarMunicipios,
    hayQueGuardarMunicipio,
    municipioDeZona,
    opcionesMunicipio,
    opcionesPuertoPon,
} from "../helper/municipioZona";
import { errorValidation, message } from "../../../../helpers/toastMsg";
import AwesomeMarkerIcon from "./AwesomeMarkerIcon.vue";
import { currentNode } from "../../../../composables/useNodeMap";

defineOptions({
    name: "RegionComponent",
});

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    object: Object,
    project: Object,
    layer: Object,
    puedeMunicipio: {
        type: Boolean,
        default: false,
    },
});

const emits = defineEmits(["created", "updated", "cancel", "hide"]);

const dialog = ref(false);
const loading = ref(false);
const currentObject = ref(null);
const form = ref(null);

watch(
    () => props.show,
    (n) => {
        if (n) {
            dialog.value = true;
        }
    }
);

const setDefaultData = () => {
    currentObject.value = props.object
        ? { ...props.object }
        : {
              ...props.layer,
              data: {
                  name: null,
                  description: null,
              },
          };
};

// #3191 — el municipio no viaja en el árbol: se lee aparte y se guarda por su propio endpoint.
const municipio = ref(null);
const municipioOriginal = ref(null);
const municipiosVisibles = ref([]);
const municipiosCargados = ref(false);
const cargandoMunicipios = ref(false);
const errorMunicipios = ref(false);
let opciones = [];
let pedido = 0;

const cargarMunicipios = async () => {
    const actual = ++pedido;
    const zonaId = currentObject.value.id;
    municipio.value = municipioOriginal.value = null;
    municipiosVisibles.value = opciones = [];
    municipiosCargados.value = errorMunicipios.value = false;
    cargandoMunicipios.value = true;
    const [catalogo, regiones] = await Promise.all([
        getCatalogoMunicipios(),
        zonaId ? getRegionesZona() : { zonas: [] },
    ]);
    if (actual !== pedido) return;
    cargandoMunicipios.value = false;
    errorMunicipios.value = !catalogo || !regiones;
    if (errorMunicipios.value) return;
    municipiosVisibles.value = opciones = opcionesMunicipio(catalogo.municipios);
    municipio.value = municipioOriginal.value = municipioDeZona(regiones.zonas, zonaId);
    // Sin esto, «Guardar» reenviaría con la región un municipio viejo.
    if (zonaId) currentObject.value.municipality_id = municipioOriginal.value;
    municipiosCargados.value = true;
};

const filtrarOpciones = (texto, update) => {
    update(() => {
        municipiosVisibles.value = filtrarMunicipios(opciones, texto);
    });
};

const guardarMunicipio = async (object) => {
    const cambio = hayQueGuardarMunicipio({
        puede: props.puedeMunicipio,
        cargado: municipiosCargados.value,
        original: municipioOriginal.value,
        elegido: municipio.value,
    });
    if (!cambio) return;
    const respuesta = await putMunicipioZona(object.id, municipio.value);
    if (respuesta.error) {
        message(`La región se guardó, pero no el municipio: ${respuesta.error}`, "error");
        return;
    }
    object.municipality_id = respuesta.zona.municipality_id;
};

// #3251 — el puerto PON se liga por id con su propio endpoint; sin vínculo, la región queda sin puerto.
const puertoPon = ref(null);
const puertoPonOriginal = ref(null);
const puertosVisibles = ref([]);
const puertosCargados = ref(false);
const cargandoPuertos = ref(false);
const errorPuertos = ref(false);
let puertos = [];
let pedidoPuertos = 0;

const cargarPuertos = async () => {
    const actual = ++pedidoPuertos;
    const zonaId = currentObject.value.id;
    puertoPon.value = puertoPonOriginal.value = null;
    puertosVisibles.value = puertos = [];
    puertosCargados.value = errorPuertos.value = false;
    cargandoPuertos.value = true;
    const [lista, ligado] = await Promise.all([
        getPuertosPon(),
        zonaId ? getPuertoPonZona(zonaId) : { puerto: null },
    ]);
    if (actual !== pedidoPuertos) return;
    cargandoPuertos.value = false;
    errorPuertos.value = !lista || !ligado;
    if (errorPuertos.value) return;
    puertosVisibles.value = puertos = opcionesPuertoPon(lista.puertos);
    puertoPon.value = puertoPonOriginal.value = ligado.puerto?.id ?? null;
    puertosCargados.value = true;
};

const filtrarPuertos = (texto, update) => {
    update(() => {
        puertosVisibles.value = filtrarMunicipios(puertos, texto);
    });
};

const guardarPuerto = async (object) => {
    const cambio = hayQueGuardarMunicipio({
        puede: props.puedeMunicipio,
        cargado: puertosCargados.value,
        original: puertoPonOriginal.value,
        elegido: puertoPon.value,
    });
    if (!cambio) return;
    const respuesta = await putPuertoPonZona(object.id, puertoPon.value);
    if (respuesta.error) {
        message(`La región se guardó, pero no el puerto PON: ${respuesta.error}`, "error");
    }
};

const onShowDialog = () => {
    setDefaultData();
    loading.value = false;
    cargarMunicipios();
    cargarPuertos();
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
    loading.value = true;
    const object = await saveObject(currentObject.value);
    if (object !== null) await guardarMunicipio(object);
    if (object !== null) await guardarPuerto(object);
    loading.value = false;
    if (object !== null) {
        currentNode.value = object;
        if (currentObject.value.id) {
            emits("updated", object);
            message("Región modificada correctamente");
        } else {
            emits("created", object);
            message("Región agregada correctamente");
        }
        currentObject.value = object;
        dialog.value = false;
    } else {
        message(
            "Ha ocurrido un error interno. Consulte al administrador",
            "error"
        );
    }
};
</script>

<style>
.q-field.row,
.q-field__control.row {
    margin-left: 0px !important;
    margin-right: 0px !important;
    --bs-gutter-x: 0px !important;
}
.q-item__section.column {
    width: auto !important;
}
.q-item__section.column {
    min-width: 10px !important;
}
</style>
