<template>
    <q-dialog
        v-model="dialog"
        persistent
        @before-show="onShowDialog"
        @hide="emits('hide', currentObject)"
    >
        <q-card class="poste-card">
            <q-card-section class="poste-head">
                <q-icon name="place" size="28px" class="poste-head-icon" />
                <div class="poste-head-txt">
                    <div class="poste-title">
                        {{ object ? "Editar poste" : "Nuevo poste" }}
                    </div>
                    <div v-if="!object" class="poste-sub">
                        Poste número {{ numeroSerie }} de esta serie
                    </div>
                </div>
                <q-btn icon="close" flat round dense @click="dialog = false" />
            </q-card-section>
            <q-separator />

            <q-card-section class="poste-body">
                <q-form ref="form" greedy>
                    <div class="poste-seccion">Este poste</div>
                    <q-input
                        v-model="currentObject.data.name"
                        label="Nombre"
                        :rules="[(val) => !!val || 'Requerido']"
                        outlined
                        dense
                    />
                    <div class="poste-etiqueta">Altura (m)</div>
                    <div class="poste-alturas">
                        <q-btn
                            v-for="h in alturasRapidas"
                            :key="h"
                            no-caps
                            unelevated
                            dense
                            :color="currentObject.data.height === h ? 'primary' : 'grey-3'"
                            :text-color="currentObject.data.height === h ? 'white' : 'grey-9'"
                            :label="`${h} m`"
                            @click="currentObject.data.height = h"
                        />
                        <q-input
                            v-model.number="currentObject.data.height"
                            type="number"
                            min="0"
                            step="0.5"
                            placeholder="Otra"
                            :rules="[(v) => v === null || v === '' || v > 0 || 'Número mayor a 0']"
                            outlined
                            dense
                            class="poste-altura-input"
                        />
                    </div>
                    <div class="poste-fila-trafo">
                        <q-toggle
                            v-model="currentObject.data.has_transformer"
                            :label="currentObject.data.has_transformer ? 'Tiene transformador: Sí' : 'Tiene transformador: No'"
                            @update:model-value="
                                (v) => {
                                    if (!v) currentObject.data.transformer_kva = null;
                                }
                            "
                        />
                        <q-input
                            v-if="currentObject.data.has_transformer"
                            v-model.number="currentObject.data.transformer_kva"
                            type="number"
                            min="0"
                            label="kVA (opcional)"
                            outlined
                            dense
                            class="poste-kva"
                        />
                    </div>
                    <q-input
                        v-model="currentObject.data.description"
                        label="Descripción"
                        placeholder="Esquina con tienda, junto al tope"
                        outlined
                        dense
                    />

                    <div class="poste-color-fila">
                        <i
                            class="fa fa-map-marker"
                            :style="{ color: currentObject.color, fontSize: '28px' }"
                        ></i>
                        <div class="poste-color-txt">
                            {{
                                colorManual
                                    ? "Color elegido a mano para este poste."
                                    : "El color se asigna solo según altura y transformador."
                            }}
                            <a href="#" @click.prevent="verColores = !verColores"
                                >Cambiar color</a
                            >
                        </div>
                    </div>
                    <div v-if="verColores" class="poste-colores">
                        <span
                            v-for="c in coloresPoste"
                            :key="c"
                            class="poste-swatch"
                            :class="{ activo: currentObject.color === c }"
                            :style="{ background: c }"
                            @click="elegirColor(c)"
                        ></span>
                        <q-btn
                            no-caps
                            flat
                            dense
                            color="primary"
                            label="Automático"
                            @click="colorAutomatico"
                        />
                    </div>

                    <div class="poste-serie">
                        <div class="poste-seccion">
                            Datos de la serie, se repiten en cada poste
                        </div>
                        <q-input
                            v-model="serie.owner"
                            label="Propietario"
                            outlined
                            dense
                        />
                        <q-input
                            v-model="serie.monthly_rent"
                            label="Alquiler mensual (MXN)"
                            prefix="$"
                            inputmode="decimal"
                            :rules="[reglaDinero]"
                            outlined
                            dense
                        />
                        <q-input
                            v-model="serie.grantid"
                            label="ID de concesión"
                            outlined
                            dense
                        />
                        <q-input
                            v-model="serie.group"
                            label="Grupo"
                            outlined
                            dense
                        />
                    </div>
                </q-form>
            </q-card-section>

            <q-separator />
            <q-card-actions align="right">
                <q-btn
                    no-caps
                    flat
                    color="primary"
                    label="Cancelar"
                    @click="dialog = false"
                />
                <q-btn
                    no-caps
                    outline
                    color="primary"
                    label="Guardar"
                    :loading="loading"
                    @click="save(false)"
                />
                <q-btn
                    v-if="!object"
                    no-caps
                    color="primary"
                    label="Guardar y colocar otro"
                    :loading="loading"
                    @click="save(true)"
                />
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script setup>
import { ref, watch, computed } from "vue";
import { saveObject } from "../helper/request";
import { errorValidation, message } from "../../../../helpers/toastMsg";
import {
    coloresPoste,
    colorAutomaticoPoste,
} from "../helper/mapUtils";
import { currentNode } from "../../../../composables/useNodeMap";

defineOptions({
    name: "PoleComponent",
});

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    object: Object,
    project: Object,
    layer: Object,
    // #2695: datos del poste anterior (serie «Guardar y colocar otro»); el nombre ya viene con N+1.
    plantilla: { type: Object, default: null },
});

const emits = defineEmits(["created", "updated", "cancel", "hide"]);

const dialog = ref(false);
const loading = ref(false);
const currentObject = ref(null);
const form = ref(null);
const alturasRapidas = [7, 9, 12];
const verColores = ref(false);
const colorManual = ref(false);

// #2694: datos de la serie (se repiten en cada poste), por usuario en localStorage.
const usuarioId = () =>
    document.querySelector('meta[name="user-id"]')?.content ?? "0";
const claveSerie = () => `mapared.poste.serie.${usuarioId()}`;
const serie = ref({ owner: "", monthly_rent: "", grantid: "", group: "", n: 0 });
const leerSerie = () => {
    try {
        const g = JSON.parse(localStorage.getItem(claveSerie()) ?? "null");
        if (g) serie.value = { ...serie.value, ...g };
    } catch (e) { /* sin persistencia */ }
};
const guardarSerie = () => {
    try { localStorage.setItem(claveSerie(), JSON.stringify(serie.value)); } catch (e) { /* sin persistencia */ }
};
const numeroSerie = computed(() => (Number(serie.value.n) || 0) + 1);
const reglaDinero = (v) =>
    v === null || v === "" || /^\d+(\.\d{1,2})?$/.test(String(v).replace(/,/g, "")) ||
    "Monto en pesos, ej. 150.50";
const elegirColor = (c) => {
    currentObject.value.color = c;
    colorManual.value = true;
};
const colorAutomatico = () => {
    colorManual.value = false;
    aplicarColorAuto();
};
const aplicarColorAuto = () => {
    const d = currentObject.value.data;
    currentObject.value.color = colorAutomaticoPoste(d.height, d.has_transformer);
};
watch(
    () => [currentObject.value?.data?.height, currentObject.value?.data?.has_transformer],
    () => {
        if (currentObject.value && !colorManual.value) aplicarColorAuto();
    }
);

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
        ? { ...props.object, data: { ...(props.object.data ?? {}) } }
        : {
              ...props.layer,
              data: {
                  name: null,
                  description: null,
                  height: null,
                  has_transformer: false,
                  transformer_kva: null,
                  ...(props.plantilla ?? {}),
              },
          };
    // #2694: poste nuevo → datos de la serie y nombre sugerido; editar → los suyos.
    verColores.value = false;
    colorManual.value = !!props.object;
    if (!props.object) {
        leerSerie();
        const d = currentObject.value.data;
        d.name = `Poste ${numeroSerie.value}`;
        d.owner = serie.value.owner;
        d.monthly_rent = serie.value.monthly_rent;
        d.grantid = serie.value.grantid;
        d.group = serie.value.group;
    }
    // #2693: el toggle necesita un booleano; los postes viejos no traen la clave.
    currentObject.value.data.has_transformer =
        currentObject.value.data.has_transformer === true ||
        currentObject.value.data.has_transformer === 1 ||
        currentObject.value.data.has_transformer === "1" ||
        currentObject.value.data.has_transformer === "true";
};

const onShowDialog = () => {
    setDefaultData();
    loading.value = false;
};

const save = (otro = false) => {
    form.value.validate().then((success) => {
        if (success) {
            storeOrSave(otro === true);
        } else {
            errorValidation();
        }
    });
};

const storeOrSave = async (otro = false) => {
    loading.value = true;
    const object = await saveObject(currentObject.value);
    loading.value = false;
    if (object !== null) {
        currentNode.value = object;
        if (currentObject.value.id) {
            emits("updated", object);
            message("Poste modificado correctamente");
        } else {
            emits("created", object, otro);
            if (!otro) message("Poste guardado");
        }
        if (!props.object) {
            const d = currentObject.value.data;
            serie.value = {
                owner: d.owner ?? "",
                monthly_rent: d.monthly_rent ?? "",
                grantid: d.grantid ?? "",
                group: d.group ?? "",
                n: (Number(serie.value.n) || 0) + 1,
            };
            guardarSerie();
        }
        currentObject.value = object;
        dialog.value = false;
    } else {
        // #2695: la ventana sigue abierta con lo capturado; se muestra el motivo real.
        message(
            saveObject.ultimoError ||
                "Ha ocurrido un error interno. Consulte al administrador",
            "error"
        );
    }
};
</script>

<style>
.poste-card { width: 100%; max-width: 520px; border-radius: 12px; }
.poste-head { display: flex; align-items: center; gap: 12px; }
.poste-head-icon { color: #1E88E5; }
.poste-head-txt { flex: 1; }
.poste-title { font-size: 18px; font-weight: 600; }
.poste-sub { font-size: 12px; opacity: .7; }
.poste-body { max-height: 70vh; overflow-y: auto; }
.poste-seccion { font-weight: 600; margin: 4px 0 8px; }
.poste-etiqueta { font-size: 12px; opacity: .7; margin: 8px 0 4px; }
.poste-alturas { display: flex; flex-wrap: wrap; gap: 8px; align-items: flex-start; }
.poste-altura-input { width: 110px; }
.poste-fila-trafo { display: flex; align-items: center; gap: 12px; margin: 4px 0 8px; }
.poste-kva { width: 150px; }
.poste-color-fila { display: flex; align-items: center; gap: 10px; margin-top: 12px; }
.poste-color-txt { font-size: 12px; }
.poste-colores { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 8px; }
.poste-swatch { width: 26px; height: 26px; border-radius: 50%; cursor: pointer; border: 2px solid transparent; }
.poste-swatch.activo { border-color: #1E88E5; box-shadow: 0 0 0 2px rgba(30,136,229,.4); }
.poste-serie { background: rgba(128,128,128,.12); border-radius: 12px; padding: 12px; margin-top: 16px; display: flex; flex-direction: column; gap: 8px; }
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
