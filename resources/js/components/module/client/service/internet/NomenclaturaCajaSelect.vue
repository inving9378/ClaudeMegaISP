<template>
    <div class="row mb-3 align-items-start">
        <label class="col-sm-12 col-md-3 col-form-label text-md-end pr-2 text-sm-center">Nomenclatura</label>
        <div class="col-sm-12 col-md-9">
            <q-select
                :model-value="seleccion"
                :options="opciones"
                option-value="layer_id"
                option-label="etiqueta"
                option-disable="disabled"
                label="Busca la caja (nomenclatura)"
                outlined
                dense
                clearable
                use-input
                hide-selected
                fill-input
                input-debounce="300"
                :hint="actual && !seleccion ? 'Nomenclatura actual: ' + actual : ''"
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
                            <q-item-label caption>{{ scope.opt.ubicacion }}</q-item-label>
                        </q-item-section>
                        <q-item-section side>
                            <q-badge :color="scope.opt.disabled ? 'grey' : 'positive'" :label="scope.opt.disabled ? 'sin puertos libres' : scope.opt.libres + ' de ' + scope.opt.total + ' libres'" />
                        </q-item-section>
                    </q-item>
                </template>
                <template #no-option>
                    <q-item><q-item-section class="text-grey">{{ mensaje || "Sin cajas en Red con esa nomenclatura" }}</q-item-section></q-item>
                </template>
            </q-select>
        </div>
    </div>
</template>

<script>
import { ref, onMounted } from "vue";

/** #1931 — buscador remoto de cajas en Red con puertos libres; emite el id de la caja elegida. */
export default {
    name: "NomenclaturaCajaSelect",
    props: { error: { type: String, default: "" }, clientId: { type: [Number, String], default: null } },
    emits: ["update:modelValue"],
    setup(props, { emit }) {
        const opciones = ref([]);
        const seleccion = ref(null);
        const cargando = ref(false);
        const actual = ref(null);
        const mensaje = ref("");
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

        const elegir = (opt) => {
            seleccion.value = opt;
            emit("update:modelValue", opt ? opt.layer_id : null);
        };

        onMounted(() => props.clientId && cargar(true));

        return { opciones, seleccion, cargando, actual, mensaje, filtrar, alScroll, elegir };
    },
};
</script>
