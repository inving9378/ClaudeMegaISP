<template>
    <div class="row mb-3 align-items-start nomen-caja">
        <label class="col-sm-12 col-md-3 col-form-label text-md-end pr-2 text-sm-center">Nomenclatura</label>
        <div class="col-sm-12 col-md-9">
            <q-select
                :model-value="seleccion"
                :options="opciones"
                option-value="layer_id"
                option-label="etiqueta"
                option-disable="disabled"
                label="Caja"
                color="blue-7"
                popup-content-class="nomen-caja-menu"
                outlined
                dense
                clearable
                use-input
                hide-selected
                fill-input
                input-debounce="300"
                :hint="actual && !seleccion ? 'Nomenclatura actual: ' + actual : sinCoordenadas ? '' : 'Las cajas salen de la más cercana al domicilio a la más lejana'"
                persistent-hint
                :loading="cargando"
                :error="!!error"
                :error-message="error"
                @filter="filtrar"
                @virtual-scroll="alScroll"
                @update:model-value="elegir"
            >
                <template #option="scope">
                    <q-item v-bind="scope.itemProps">
                        <q-item-section>
                            <q-item-label>{{ scope.opt.nomenclatura }}</q-item-label>
                            <q-item-label caption>{{ detalle(scope.opt) }}</q-item-label>
                        </q-item-section>
                        <q-item-section side>
                            <q-badge :color="scope.opt.disabled ? 'grey' : 'blue-7'" :label="scope.opt.aviso || scope.opt.libres + ' de ' + scope.opt.total + ' libres'" />
                        </q-item-section>
                    </q-item>
                </template>
                <template #no-option>
                    <q-item><q-item-section class="text-grey">{{ mensaje || "Sin cajas en Red con esa nomenclatura" }}</q-item-section></q-item>
                </template>
            </q-select>
            <div v-if="sinCoordenadas" class="text-warning q-mt-xs">
                <i class="fa fa-exclamation-triangle"></i>
                Este cliente no tiene coordenadas en su ficha. Captúralas para poder trazar el drop hasta su domicilio.
            </div>
            <q-select
                v-if="seleccion"
                class="q-mt-sm"
                :model-value="puerto"
                :options="seleccion.puertos"
                option-value="id"
                option-label="etiqueta"
                label="Puerto"
                color="blue-7"
                popup-content-class="nomen-caja-menu"
                outlined
                dense
                clearable
                :hint="puerto ? '' : 'Elige el puerto para asignar la nomenclatura'"
                persistent-hint
                @update:model-value="elegirPuerto"
            />
        </div>
    </div>
</template>

<script>
import { ref, onMounted } from "vue";

/**
 * #1931 — buscador remoto de cajas en Red con puertos libres. #2331: la persona elige el puerto (solo los que
 * existen en el splitter y están libres) y se emite { cajaId, puertoId }; sin puerto elegido van ambos en null.
 */
export default {
    name: "NomenclaturaCajaSelect",
    props: { error: { type: String, default: "" }, clientId: { type: [Number, String], default: null } },
    emits: ["update:modelValue"],
    setup(props, { emit }) {
        const opciones = ref([]);
        const seleccion = ref(null);
        const puerto = ref(null);
        const cargando = ref(false);
        const actual = ref(null);
        const mensaje = ref("");
        const sinCoordenadas = ref(false);
        let termino = "";
        let pagina = 1;
        let hayMas = false;

        const cargar = async (reiniciar) => {
            if (reiniciar) {
                pagina = 1;
            }
            cargando.value = true;
            try {
                const { data } = await axios.get("/cliente/nomenclatura-cajas/buscar", {
                    params: { q: termino, page: pagina, limite: 20, client_id: props.clientId || undefined },
                });
                if (data.actual !== undefined) {
                    actual.value = data.actual;
                }
                sinCoordenadas.value = !!data.sin_coordenadas;
                if (reiniciar) {
                    mensaje.value = data.mensaje || "";
                }
                opciones.value = reiniciar ? data.data : opciones.value.concat(data.data);
                hayMas = data.has_more;
            } finally {
                cargando.value = false;
            }
        };

        const filtrar = async (valor, update) => {
            termino = valor || "";
            await cargar(true);
            update();
        };

        const alScroll = ({ index, to }) => {
            if (!cargando.value && hayMas && to >= opciones.value.length - 3) {
                pagina += 1;
                cargar(false);
            }
        };

        const elegirPuerto = (opt) => {
            puerto.value = opt;
            emit("update:modelValue", { cajaId: opt ? seleccion.value.layer_id : null, puertoId: opt ? opt.id : null });
        };

        const elegir = (opt) => {
            seleccion.value = opt;
            elegirPuerto(null);
        };

        const detalle = (caja) => {
            const m = caja.distancia_m;
            const distancia = m === null ? "" : m < 1000 ? `a ${m} m` : `a ${(m / 1000).toFixed(1)} km`;
            return [caja.zona || caja.ubicacion, distancia].filter(Boolean).join(" · ");
        };

        onMounted(() => props.clientId && cargar(true));

        return { opciones, seleccion, puerto, cargando, actual, mensaje, sinCoordenadas, filtrar, alScroll, elegir, elegirPuerto, detalle };
    },
};
</script>

<!-- Sin scoped porque el menú se monta fuera del componente; todo va prefijado con sus clases propias. -->
<style>
[data-layout-mode="dark"] .nomen-caja .q-field__label,
[data-layout-mode="dark"] .nomen-caja .q-field__bottom,
[data-layout-mode="dark"] .nomen-caja .q-field__marginal,
[data-layout-mode="dark"] .nomen-caja-menu .q-item__label--caption { color: var(--text-secondary) !important; }
[data-layout-mode="dark"] .nomen-caja .q-field__native,
[data-layout-mode="dark"] .nomen-caja .q-field__input { color: var(--text-primary) !important; }
[data-layout-mode="dark"] .nomen-caja .q-field--outlined:not(.q-field--focused):not(.q-field--error) .q-field__control::before { border-color: var(--border-default); }
/* #3393 — Bootstrap (`.row > *`) daba width:100% al bloque de iconos del q-select y dejaba el texto en «C…». */
.nomen-caja .q-field__append.row { width: auto !important; }
</style>
