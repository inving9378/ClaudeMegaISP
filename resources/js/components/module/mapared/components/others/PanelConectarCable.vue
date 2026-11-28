<template>
    <!-- #2036: previsualización antes de conectar el cable completo; flotante y sin velo para ver los puertos en verde. -->
    <Teleport to="body">
        <section class="mr-pcc" :class="{ 'mr-pcc--izq': izquierda }" role="dialog" aria-label="Conectar cable completo">
            <header class="mr-pcc__cab">
                <strong class="mr-pcc__titulo">Conectar cable completo</strong>
                <button type="button" class="mr-pcc__icono" title="Mover al otro lado" aria-label="Mover el panel al otro lado" @click="izquierda = !izquierda">⇆</button>
                <button type="button" class="mr-pcc__icono" title="Cerrar" aria-label="Cerrar" @click="emit('cerrar')">✕</button>
            </header>
            <div class="mr-pcc__cuerpo">
                <div class="mr-pcc__sub">{{ nombre }}</div>
                <label class="mr-pcc__campo">
                    Equipo
                    <select v-model.number="equipoId" aria-label="Equipo destino" @change="elegirEquipo">
                        <option :value="null" disabled>Elige un equipo…</option>
                        <option v-for="e in equipos" :key="e.id" :value="e.id">{{ e.name }}</option>
                    </select>
                </label>
                <div v-if="cargando" class="mr-pcc__sub">Calculando…</div>
                <template v-else-if="previa">
                    <div v-if="previa.error" class="mr-pcc__no">{{ previa.error }}</div>
                    <template v-else>
                        <div v-if="previa.cabe" class="mr-pcc__ok">
                            {{ solo ? `Solo los buffers completos: ${previa.completos.buffers} de ${previa.completos.total_buffers}` : "Cabe" }} · {{ previa.pares.length }} hilos
                        </div>
                        <div v-else class="mr-pcc__no">
                            {{ previa.mensaje }}
                            <div v-if="previa.faltan">Caben {{ previa.caben }} hilo(s) y faltan {{ previa.faltan }}. No se conecta nada a medias.</div>
                            <button v-if="dondeIds.length" type="button" class="mr-pcc__liga" @click="emit('ver', dondeIds)">Ver dónde</button>
                        </div>
                        <div v-if="previa.omitidos && !previa.ya_conectado" class="mr-pcc__sub">Se saltan {{ previa.omitidos }} hilo(s) ya conectados.</div>
                        <ol v-if="lineas.length" class="mr-pcc__lista">
                            <li v-for="l in lineas" :key="l">{{ l }}</li>
                        </ol>
                        <template v-if="pares.length">
                            <div class="mr-pcc__sub">Hilo → puerto</div>
                            <ol class="mr-pcc__lista mr-pcc__lista--pares">
                                <li v-for="l in pares" :key="l">{{ l }}</li>
                            </ol>
                        </template>
                    </template>
                </template>
            </div>
            <footer class="mr-pcc__pie">
                <span v-if="razon" class="mr-pcc__razon">{{ razon }}</span>
                <button type="button" class="mr-pcc__btn" @click="solo ? verTodo() : emit('cerrar')">{{ solo ? "Volver" : "Cancelar" }}</button>
                <button v-if="ofrece" type="button" class="mr-pcc__btn mr-pcc__btn--aviso" @click="verCompletos">
                    Conectar solo los buffers que caben completos ({{ previa.completos.buffers }} de {{ previa.completos.total_buffers }})
                </button>
                <button v-else type="button" class="mr-pcc__btn mr-pcc__btn--si" :disabled="cargando || ocupado || !previa?.cabe" :title="razon" @click="confirmar">
                    {{ solo ? "Confirmar y conectar" : "Conectar" }}{{ previa?.cabe ? ` ${previa.pares.length} hilos` : "" }}
                </button>
            </footer>
        </section>
    </Teleport>
</template>

<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { previsualizarConexionTrasera } from "../../helper/layers-request";
import { lineasPrevia, ofreceCompletos } from "../../helper/cascadaEntradas";
import { lineasPares, puertosDeDonde } from "../../helper/hilosPuerto";

const props = defineProps({
    siteId: { type: Number, required: true },
    // { cableId, entradaId, nombre, equipoId, puertoId }
    cable: { type: Object, required: true },
    equipos: { type: Array, default: () => [] },
    ocupado: { type: Boolean, default: false },
});
const emit = defineEmits(["cerrar", "previa", "conectar", "ver"]);

const nombre = computed(() => props.cable.nombre);
const equipoId = ref(null);
const puertoId = ref(null);
const solo = ref(false);
const previa = ref(null);
const cargando = ref(false);
const izquierda = ref(false);
const lineas = computed(() => lineasPrevia(previa.value));
const ofrece = computed(() => !solo.value && ofreceCompletos(previa.value));
const pares = computed(() => lineasPares(previa.value));
const dondeIds = computed(() => puertosDeDonde(previa.value));
// #2158: por qué «Conectar» está apagado, a la vista junto al botón.
const razon = computed(() => {
    if (!equipoId.value) return "Elige un equipo para conectar.";
    if (cargando.value || !previa.value || previa.value.cabe) return "";
    if (previa.value.ya_conectado) return "No queda ningún hilo por conectar.";
    return previa.value.error ? "" : "No se puede conectar así.";
});

const cuerpo = () => ({
    cable_id: props.cable.cableId,
    entrada_id: props.cable.entradaId,
    equipo_id: equipoId.value,
    ...(puertoId.value ? { puerto_inicial_id: puertoId.value } : {}),
    ...(solo.value ? { solo_completos: true } : {}),
});
let turno = 0;
const cargar = async () => {
    const mio = ++turno;
    emit("previa", null);
    previa.value = null;
    if (!equipoId.value) return;
    cargando.value = true;
    const r = await previsualizarConexionTrasera(props.siteId, cuerpo());
    if (mio !== turno) return;
    cargando.value = false;
    previa.value = r;
    emit("previa", r.error ? null : { ...r, equipoId: equipoId.value });
};
const elegirEquipo = () => {
    puertoId.value = null;
    solo.value = false;
    cargar();
};
const verCompletos = () => {
    solo.value = true;
    cargar();
};
const verTodo = () => {
    solo.value = false;
    cargar();
};
const confirmar = () => emit("conectar", cuerpo());

watch(
    () => props.cable,
    (c) => {
        equipoId.value = c.equipoId ?? (props.equipos.length === 1 ? props.equipos[0].id : null);
        puertoId.value = c.puertoId ?? null;
        solo.value = false;
        cargar();
    }
);
onMounted(() => {
    equipoId.value = props.cable.equipoId ?? (props.equipos.length === 1 ? props.equipos[0].id : null);
    puertoId.value = props.cable.puertoId ?? null;
    cargar();
});
</script>

<style>
.mr-pcc { --pcc-bg: #fff; --pcc-fg: #1e1e1e; --pcc-sub: #555; --pcc-borde: #0003; --pcc-ok: #1b5e20; --pcc-no: #b71c1c;
    position: fixed; z-index: 6600; right: 16px; top: 120px; width: 320px; max-width: calc(100vw - 32px); max-height: calc(100vh - 220px);
    display: flex; flex-direction: column; background: var(--pcc-bg); color: var(--pcc-fg); border: 1px solid var(--pcc-borde); border-radius: 8px; box-shadow: 0 8px 28px #0006; }
.body--dark .mr-pcc { --pcc-bg: #1e1e1e; --pcc-fg: #eee; --pcc-sub: #bbb; --pcc-borde: #fff3; --pcc-ok: #81c784; --pcc-no: #ef9a9a; }
.mr-pcc--izq { right: auto; left: 16px; }
.mr-pcc__cab { display: flex; align-items: center; gap: 4px; padding: 6px 8px 6px 12px; border-bottom: 1px solid var(--pcc-borde); }
.mr-pcc__titulo { flex: 1; font-size: 14px; }
.mr-pcc__icono { background: none; border: 0; color: var(--pcc-sub); cursor: pointer; font-size: 15px; padding: 2px 6px; }
.mr-pcc__cuerpo { overflow-y: auto; padding: 8px 12px; display: flex; flex-direction: column; gap: 6px; font-size: 13px; }
.mr-pcc__sub { color: var(--pcc-sub); }
.mr-pcc__campo { display: flex; flex-direction: column; gap: 2px; margin: 0; font-size: 12px; color: var(--pcc-sub); }
.mr-pcc__campo select { background: var(--pcc-bg); color: var(--pcc-fg); border: 1px solid var(--pcc-borde); border-radius: 4px; padding: 5px; font-size: 13px; }
.mr-pcc__ok { color: var(--pcc-ok); font-weight: 600; }
.mr-pcc__no { color: var(--pcc-no); font-weight: 600; }
.mr-pcc__lista { margin: 0; padding: 0; list-style: none; font-size: 12px; }
.mr-pcc__lista--pares { font-variant-numeric: tabular-nums; }
.mr-pcc__liga { display: block; background: none; border: 0; padding: 2px 0; color: #1e88e5; font-size: 13px; font-weight: 600; text-decoration: underline; cursor: pointer; }
.mr-pcc__razon { flex-basis: 100%; text-align: right; font-size: 12px; color: var(--pcc-sub); }
.mr-pcc__lista li { padding: 2px 0; border-bottom: 1px solid var(--pcc-borde); }
.mr-pcc__pie { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; padding: 8px 12px; border-top: 1px solid var(--pcc-borde); }
.mr-pcc__btn { background: none; color: var(--pcc-fg); border: 1px solid var(--pcc-borde); border-radius: 4px; padding: 6px 10px; font-size: 13px; cursor: pointer; }
.mr-pcc__btn--si { background: #2e7d32; border-color: #2e7d32; color: #fff; font-weight: 600; }
.mr-pcc__btn--aviso { background: #ef6c00; border-color: #ef6c00; color: #fff; font-weight: 600; }
.mr-pcc__btn:disabled { background: transparent; border-color: var(--pcc-borde); color: var(--pcc-sub); opacity: 0.6; cursor: not-allowed; }
</style>
