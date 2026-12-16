<template>
    <div v-if="raqueta" class="mr-raqpanel" role="dialog" aria-label="Raqueta en la troncal" @click.stop @dblclick.stop @mousedown.stop>
        <div class="mr-raqpanel__tit">Raqueta en la troncal</div>
        <div class="mr-raqpanel__sub">Fibra de reserva para mantenimiento</div>
        <label>Largo de la raqueta (m)
            <input v-model.number="form.largo_m" type="number" step="1" min="0" inputmode="decimal" />
        </label>
        <label>Posición desde el sitio principal (m)
            <input v-model.number="form.posicion_m" type="number" step="1" min="0" inputmode="decimal" @change="$emit('mover', form.posicion_m)" />
        </label>
        <label>Nota
            <input v-model="form.nota" type="text" maxlength="500" placeholder="Poste frente a la escuela" />
        </label>
        <div class="mr-raqpanel__ayuda">Al guardar, solo cambian las cajas que están después de esta raqueta.</div>
        <div v-if="error" class="mr-raqpanel__error">{{ error }}</div>
        <div class="mr-raqpanel__botones">
            <button v-if="raqueta.id" type="button" class="mr-raqpanel__eliminar" @click="$emit('eliminar')">Eliminar</button>
            <span style="flex:1"></span>
            <button type="button" class="mr-raqpanel__guardar" :disabled="guardando" @click="accion">{{ hayCambios ? "Guardar" : "Cerrar" }}</button>
        </div>
        <div v-if="raqueta.editor || raqueta.editada" class="mr-raqpanel__hist">
            Editada por {{ raqueta.editor || "—" }}<span v-if="raqueta.editada"> · {{ cuando }}</span>
        </div>
    </div>
</template>

<script setup>
import { computed, reactive, watch } from "vue";

const props = defineProps({ raqueta: { type: Object, default: null }, posicion: { type: Number, default: null }, guardando: Boolean, error: { type: String, default: "" } });
const emit = defineEmits(["guardar", "cerrar", "eliminar", "mover"]);

const form = reactive({ largo_m: 0, posicion_m: 0, nota: "" });
watch(() => props.raqueta, (r) => {
    if (r) Object.assign(form, { largo_m: Number(r.largo_m) || 0, posicion_m: Number(r.posicion_m) || 0, nota: r.nota ?? "" });
}, { immediate: true });
// El arrastre del icono actualiza el campo.
watch(() => props.posicion, (p) => { if (p !== null && p !== undefined) form.posicion_m = p; });

const hayCambios = computed(() => !!props.raqueta && (!props.raqueta.id
    || Number(props.raqueta.largo_m) !== Number(form.largo_m) || Number(props.raqueta.posicion_m) !== Number(form.posicion_m)
    || (props.raqueta.nota ?? "") !== (form.nota ?? "")));
const cuando = computed(() => { try { return new Date(props.raqueta.editada).toLocaleString("es-MX"); } catch { return ""; } });
const accion = () => (hayCambios.value ? emit("guardar", { ...form, nota: form.nota || null }) : emit("cerrar"));
</script>

<style>
.mr-raqpanel { position: absolute; z-index: 1200; top: 70px; right: 16px; width: 280px; max-width: calc(100% - 32px); background: #fff; color: #1e1e1e; border: 1px solid #0000002b; border-radius: 8px; box-shadow: 0 4px 16px #0003; padding: 12px; display: flex; flex-direction: column; gap: 8px; font-size: 13px; }
[data-layout-mode="dark"] .mr-raqpanel { background: var(--bg-surface); color: var(--text-primary); border-color: var(--border-default); }
.mr-raqpanel__tit { font-weight: 700; font-size: 14px; }
.mr-raqpanel__sub, .mr-raqpanel__ayuda, .mr-raqpanel__hist { font-size: 11px; color: #5f6368; }
.mr-raqpanel label { display: flex; flex-direction: column; gap: 2px; font-size: 12px; }
.mr-raqpanel input { border: 1px solid #0000003d; border-radius: 4px; padding: 5px 8px; font-size: 13px; background: transparent; color: inherit; }
.mr-raqpanel__error { color: #d32f2f; font-size: 12px; }
.mr-raqpanel__botones { display: flex; align-items: center; gap: 8px; }
.mr-raqpanel__eliminar { background: none; border: 0; color: #d32f2f; cursor: pointer; padding: 6px 4px; }
.mr-raqpanel__guardar { background: #1E88E5; color: #fff; border: 0; border-radius: 4px; padding: 6px 16px; cursor: pointer; }
.mr-raqpanel__guardar:disabled { opacity: .6; cursor: default; }
</style>
