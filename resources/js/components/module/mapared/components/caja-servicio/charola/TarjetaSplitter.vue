<template>
    <div class="tarjeta-splitter">
        <div class="row items-center q-mb-xs">
            <q-badge color="blue-grey-7" :label="`Splitter ${splitter.relacion}`" />
            <span class="q-ml-sm text-caption">pérdida {{ Number(splitter.perdida_db ?? 0).toFixed(1) }} dB</span>
            <span class="q-ml-sm text-caption">· acumulada {{ acumulada }} dB</span>
        </div>
        <div class="text-caption text-grey-8">
            Entrada fusionada: {{ entradaFusionada || "—" }} · Salida: {{ potencia === null ? "— dBm" : `${potencia.toFixed(1)} dBm` }}
        </div>
        <div v-for="f in filas" :key="f.numero" class="fila-puerto row items-center no-wrap" :class="`salida-${f.estado}`">
            <q-btn flat dense round size="sm" :icon="f.visible ? 'visibility' : 'visibility_off'" :disable="!puede(PERMISOS_SALIDA.ocultar_cable) || !f.salida"
                @click="emit('accion', { clave: 'ocultar_cable', fila: f })" />
            <span class="q-mx-xs text-weight-medium">{{ f.numero }}</span>
            <span class="text-caption text-grey-8 q-mr-sm">{{ f.codigo }}</span>
            <span class="text-caption ellipsis col">{{ f.etiqueta || textoEstado(f.estado) }}</span>
            <q-btn v-if="menu(f).length" flat dense round size="sm" icon="more_vert">
                <q-menu>
                    <q-list dense style="min-width: 220px">
                        <q-item v-for="a in menu(f)" :key="a.clave" clickable v-close-popup @click="emit('accion', { clave: a.clave, fila: f })">
                            <q-item-section>{{ a.texto }}</q-item-section>
                        </q-item>
                    </q-list>
                </q-menu>
            </q-btn>
        </div>
    </div>
</template>

<script setup>
// #1700 (S5) — Tarjeta de splitter. Autónoma (la monta CajaTabCharola de S4 o la guardia).
// Props: vista (contrato de vista completo), splitter (objeto de vista.splitters),
//        entradaFusionada (texto, p. ej. «h3 · Troncal A»), permisos (función permiso => boolean; por defecto todo).
// Evento: `accion` con { clave, fila } — clave ∈ cliente | cliente_editar | fusionar | cascada | reservar |
//        liberar | quitar_reserva | ocultar_cable. El padre llama la URL de urlsSalida (helper/splitterCaja.js).
import { computed } from "vue";
import { PERMISOS_SALIDA, filasSplitter, accionesSalida, perdidaAcumulada, potenciaSalida } from "../../../helper/splitterCaja.js";

defineOptions({ name: "TarjetaSplitter" });
const props = defineProps({
    vista: { type: Object, required: true },
    splitter: { type: Object, required: true },
    entradaFusionada: { type: String, default: "" },
    permisos: { type: Function, default: () => true },
});
const emit = defineEmits(["accion"]);
const puede = (p) => props.permisos(p);
const filas = computed(() => filasSplitter(props.vista, props.splitter));
const acumulada = computed(() => perdidaAcumulada(props.vista, props.splitter.id).toFixed(1));
const potencia = computed(() => potenciaSalida(props.vista, props.splitter.id));
const menu = (f) => accionesSalida(f.estado, props.permisos);
const textoEstado = (e) => ({ libre: "Libre", reservada: "Reservada", cliente: "Cliente", cascada: "Cascada" })[e];
</script>

<style scoped>
.tarjeta-splitter { border: 1px solid #b0bec5; border-radius: 4px; padding: 8px; background: #fafafa; }
.fila-puerto { border-top: 1px dashed #ddd; padding: 2px 0; }
.salida-libre { opacity: 0.75; }
</style>
