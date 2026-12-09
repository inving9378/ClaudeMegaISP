<template>
    <!-- #2332 — distrito, zona y número de la caja de clientes; guardar genera o liga sus puertos de nomenclatura. -->
    <q-card flat bordered class="q-mt-md" v-if="info">
        <q-card-section>
            <div class="si-titulo">Nomenclatura de puertos</div>
            <q-form ref="form" greedy @submit.prevent="guardar">
                <div class="cn-campos">
                    <q-input v-for="c in CAMPOS" :key="c.clave" v-model="f[c.clave]" :label="c.etiqueta" type="number" outlined dense
                        :readonly="!hasEdit" :rules="[(v) => reglaNumero(v, c)]" />
                </div>
                <div class="text-caption" v-if="info.codigo">
                    <strong>{{ info.codigo }}</strong> · {{ info.puertos.total }} puerto(s), {{ info.puertos.ocupados }} con cliente
                </div>
                <div class="text-caption text-grey-7" v-if="!info.salidas">
                    Los puertos se generan cuando la caja tenga un splitter.
                </div>
                <q-banner v-for="a in info.avisos" :key="a" dense rounded class="cn-aviso q-mt-sm">{{ a }}</q-banner>
                <div class="q-mt-sm q-gutter-sm" v-if="hasEdit">
                    <q-btn v-if="textoPropuesta" flat dense no-caps color="primary" icon="auto_fix_high"
                        :label="`Usar propuesta (${textoPropuesta})`" @click="usarPropuesta" />
                    <q-btn type="submit" unelevated dense no-caps color="primary" class="q-px-md" label="Guardar nomenclatura"
                        :loading="guardando" />
                </div>
            </q-form>
        </q-card-section>
    </q-card>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from "vue";
import { camposDeNomenclatura, propuestaPendiente } from "../../helper/cajaNomenclatura";
import { error500, errorValidation, message } from "../../../../../helpers/toastMsg";

defineOptions({ name: "CajaNomenclatura" });

const props = defineProps({
    object: Object,
    hasEdit: Boolean,
});

const CAMPOS = [
    { clave: "distrito", etiqueta: "Distrito", max: 999, requerido: true },
    { clave: "zona", etiqueta: "Zona", max: 999, requerido: true },
    { clave: "caja", etiqueta: "Número (vacío = siguiente)", max: 9999, requerido: false },
];

const info = ref(null);
const f = reactive({ distrito: null, zona: null, caja: null });
const form = ref(null);
const guardando = ref(false);

const textoPropuesta = computed(() => propuestaPendiente(f, info.value?.propuesta));

const reglaNumero = (v, c) => {
    if (v === null || v === undefined || v === "") return !c.requerido || "Requerido";
    return (Number.isInteger(Number(v)) && Number(v) >= 1 && Number(v) <= c.max) || `De 1 a ${c.max}`;
};

const aplicar = (data) => {
    info.value = data;
    Object.assign(f, data.guardado);
};

// Sin permiso o si la caja ya no existe, la sección no se muestra.
const cargar = async () => {
    const id = props.object?.id;
    info.value = null;
    if (!id) return;
    try {
        const { data } = await axios.get(`/mapa-red/api/cajas/${id}/nomenclatura`);
        if (props.object?.id === id) aplicar(data);
    } catch (e) {
        info.value = null;
    }
};

const usarPropuesta = () => {
    for (const c of CAMPOS) {
        if (!f[c.clave] && info.value.propuesta[c.clave]) f[c.clave] = info.value.propuesta[c.clave];
    }
};

const guardar = async () => {
    if (!props.hasEdit || guardando.value) return;
    if (!(await form.value.validate())) {
        errorValidation();
        return;
    }
    const objeto = props.object;
    guardando.value = true;
    try {
        const { data } = await axios.put(`/mapa-red/api/cajas/${objeto.id}/nomenclatura`, camposDeNomenclatura(f));
        aplicar(data);
        // El objeto del mapa se actualiza en el lugar para que el guardado general de la caja no pise estos datos.
        objeto.data = { ...(objeto.data ?? {}), ...camposDeNomenclatura(data.guardado) };
        const r = data.resultado;
        if (r.estado === "conflicto" || r.estado === "error") message(`Se guardó, pero ${r.avisos.join(" ")}`, "warning");
        else message(r.estado === "ok" ? `Nomenclatura guardada: ${r.creadas} puerto(s) creados y ${r.ligadas} ligados` : "Nomenclatura guardada");
    } catch (e) {
        error500();
    }
    guardando.value = false;
};

watch(() => props.object?.id, cargar);
onMounted(cargar);
</script>

<style scoped>
/* Sin .row/.col (Bootstrap estira a los hijos de Quasar). */
.cn-campos { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); column-gap: 16px; align-items: start; }
.cn-aviso { background: rgba(242, 192, 55, 0.18); border: 1px solid #f2c037; }
@media (max-width: 700px) {
    .cn-campos { grid-template-columns: minmax(0, 1fr); }
}
</style>
