<template>
    <div class="tarjeta-entrada" :style="{ top: t.y + 'px', height: t.alto + 'px', width: ancho + 'px' }">
        <div class="cab row items-center no-wrap" :style="{ height: cabecera + 'px' }">
            <q-icon name="cable" size="18px" class="q-mr-xs" />
            <span class="col ellipsis" :title="t.entrada.ruta">{{ t.entrada.ruta }}</span>
            <q-btn v-if="puede('fusion.crear')" flat dense round size="sm" icon="link" @click="$emit('fusionar', { bufferId: null })"><q-tooltip>Fusionar</q-tooltip></q-btn>
            <q-btn v-if="puede('corte.crear')" flat dense round size="sm" icon="content_cut" @click="$emit('corte-entrada', t.entrada)"><q-tooltip>Marcar corte en toda la entrada</q-tooltip></q-btn>
            <q-btn flat dense round size="sm" :icon="abierta ? 'visibility_off' : 'visibility'" @click="abierta = !abierta"><q-tooltip>Ver los hilos</q-tooltip></q-btn>
            <q-btn v-if="puede('entrada.eliminar')" flat dense round size="sm" icon="close" @click="$emit('quitar', t.entrada)"><q-tooltip>Quitar entrada</q-tooltip></q-btn>
        </div>
        <div v-for="b in t.buffers" :key="b.buffer.id" class="buffer" :style="{ top: b.y - t.y + 'px', height: bufferH + 'px', borderLeftColor: b.buffer.hex }">
            <span class="banda" :style="{ background: b.buffer.hex }"></span>
            <span class="col">Buffer {{ b.buffer.numero }} · {{ b.buffer.color }}<em v-if="b.buffer.repartido"> (repartido)</em></span>
            <!-- tira de 12 hilos al borde -->
            <span class="tira"><i v-for="f in b.hilos" :key="f.hilo.id" :style="{ background: f.hilo.hex }" :class="'e-' + f.hilo.estado"></i></span>
            <q-btn v-if="puede('corte.crear')" flat dense round size="xs" icon="content_cut" @click="$emit('corte-buffer', b.buffer)"><q-tooltip>Corte del buffer</q-tooltip></q-btn>
        </div>
        <div v-for="b in t.buffers" :key="'h' + b.buffer.id">
            <div v-for="f in b.hilos" :key="f.hilo.id" class="hilo row items-center no-wrap" :class="{ oculto: !abierta }" :style="{ top: f.y - t.y - hiloH / 2 + 'px', height: hiloH + 'px' }">
                <span class="punto" :style="{ background: f.hilo.hex }"></span>
                <span class="col ellipsis">h{{ f.hilo.numero }} · {{ f.hilo.color }}</span>
                <span :class="['estado', 'e-' + f.hilo.estado]">{{ etiqueta[f.hilo.estado] }} · {{ f.hilo.textoPerdida }}</span>
                <q-btn v-if="puede('corte.crear') && f.hilo.estado !== 'corte'" flat dense round size="xs" icon="content_cut" @click="$emit('corte', f.hilo)"><q-tooltip>Cortar el hilo</q-tooltip></q-btn>
                <q-btn v-if="puede('corte.eliminar') && f.hilo.estado === 'corte'" flat dense round size="xs" icon="restore" @click="$emit('quitar-corte', f.hilo)"><q-tooltip>Quitar el corte</q-tooltip></q-btn>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref } from "vue";
import { GEO } from "../../../helper/charolaCaja";

defineOptions({ name: "TarjetaEntrada" });
defineProps({
    t: { type: Object, required: true },
    puede: { type: Function, default: () => true },
});
defineEmits(["fusionar", "corte", "corte-buffer", "corte-entrada", "quitar-corte", "quitar"]);
const abierta = ref(true);
const { colW: ancho, cabecera, buffer: bufferH, hilo: hiloH } = GEO;
const etiqueta = { de_linea: "de línea", fusionado: "fusionado", corte: "corte" };
</script>

<style>
.tarjeta-entrada { position: absolute; left: 0; background: #fff; border: 1px solid #cfd8dc; border-radius: 6px; font-size: 12px; }
.tarjeta-entrada .cab { padding: 0 6px; background: #eceff1; border-radius: 6px 6px 0 0; font-weight: 600; }
.tarjeta-entrada .buffer { position: absolute; left: 0; right: 0; display: flex; align-items: center; padding: 0 6px; border-left: 4px solid; background: #fafafa; }
.tarjeta-entrada .banda { width: 18px; height: 8px; border-radius: 2px; margin-right: 6px; }
.tarjeta-entrada .tira { display: inline-flex; gap: 1px; margin: 0 4px; }
.tarjeta-entrada .tira i { width: 5px; height: 12px; display: block; }
.tarjeta-entrada .tira i.e-corte { opacity: .35; }
.tarjeta-entrada .hilo { position: absolute; left: 0; right: 0; padding: 0 6px; }
.tarjeta-entrada .hilo.oculto { display: none; }
.tarjeta-entrada .punto { width: 10px; height: 10px; border-radius: 50%; margin-right: 6px; border: 1px solid rgba(0,0,0,.25); }
.tarjeta-entrada .estado { font-size: 11px; margin-right: 2px; }
.tarjeta-entrada .estado.e-corte { color: #d32f2f; font-weight: 600; }
.tarjeta-entrada .estado.e-de_linea { color: #607d8b; }
</style>
