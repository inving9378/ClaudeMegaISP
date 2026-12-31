<template>
    <!-- #2423: franja de drops (lo que existe físicamente en la caja). Detrás de mapared.franja_drops_enabled. -->
    <div class="mr-fd" :class="{ 'mr-fd--min': minimizado }" data-bloque-drops>
        <header class="mr-fd__enc">
            <b class="mr-fd__titulo">Drops · {{ banderitas.length }}</b>
            <q-btn flat round dense size="9px" :icon="minimizado ? 'expand_less' : 'expand_more'" :aria-expanded="!minimizado" :aria-label="minimizado ? 'Desplegar drops' : 'Plegar drops'" @click="alternarMin"><q-tooltip>{{ minimizado ? "Desplegar" : "Plegar" }}</q-tooltip></q-btn>
        </header>
        <div v-if="!minimizado" class="mr-fd__cuerpo">
        <div v-if="!banderitas.length" class="mr-fd__vacio">Sin drops todavía</div>
        <div v-else class="mr-fd__fila" role="list" aria-label="Cables drop de la caja">
            <div v-for="b in banderitas" :key="b.clave" class="mr-fd__item" role="listitem">
                <span class="mr-fd__puerto">{{ b.etiqueta }}</span>
                <div
                    class="mr-fd__ban"
                    :class="[`mr-fd__ban--${b.estado}`, tonoDe(b)]"
                    :draggable="ligable(b) ? 'true' : 'false'"
                    :data-drop-cliente="b.clienteId"
                    :data-estado="b.estado"
                    @dragstart="tomar($event, b)"
                    @dragend="clienteArrastrado = null"
                >
                    <q-tooltip class="mr-fd__tip">{{ tooltipBanderita(b) }}</q-tooltip>
                    <span class="mr-fd__hilo" :style="{ background: b.hilo }"></span>
                    <div class="mr-fd__botones">
                        <q-btn v-if="b.estado === 'inactivo' && hasEdit" round dense size="7px" color="grey-7" icon="link_off" aria-label="Desconectar del puerto" @click="emit('desconectar', b.salida)"><q-tooltip>Desconectar del puerto</q-tooltip></q-btn>
                        <q-btn v-else-if="b.estado === 'sin-puerto'" round dense size="7px" color="primary" icon="link" aria-label="Conectar" :disable="!ligable(b)"><q-tooltip>{{ ligable(b) ? "Arrastra la banderita a un puerto libre del splitter" : "Sin tarjeta en la caja: no se puede conectar" }}</q-tooltip></q-btn>
                        <q-btn v-else round dense size="7px" color="primary" icon="route" aria-label="Ruta"><q-tooltip>{{ b.estado === "libre" ? "Sin ruta" : `Splitter ${b.splitter ?? ""} · puerto ${b.puerto ?? ""}` }}</q-tooltip></q-btn>
                        <q-btn round dense size="7px" color="secondary" icon="sticky_note_2" aria-label="Nota">
                            <q-tooltip>Nota</q-tooltip>
                            <q-menu style="max-width: 320px">
                                <q-list dense>
                                    <q-item><q-item-section><q-item-label caption>Domicilio</q-item-label><q-item-label>{{ b.domicilio || "sin dato" }}</q-item-label></q-item-section></q-item>
                                    <q-item v-if="b.port.data?.reason"><q-item-section><q-item-label caption>Motivo</q-item-label><q-item-label>{{ b.port.data.reason }}</q-item-label></q-item-section></q-item>
                                </q-list>
                            </q-menu>
                        </q-btn>
                        <q-btn v-if="hasEdit && b.estado !== 'libre'" round dense size="7px" color="negative" icon="delete" aria-label="Quitar el cable de la caja" @click="porQuitar = b"><q-tooltip>Quitar el cable de la caja</q-tooltip></q-btn>
                    </div>
                    <span class="mr-fd__texto"><q-icon v-if="b.estado === 'sin-puerto' && b.domicilio" name="home" size="12px" />{{ b.texto }}</span>
                </div>
            </div>
        </div>
        <footer class="mr-fd__pie">{{ libres }} {{ libres === 1 ? "puerto libre" : "puertos libres" }}</footer>
        </div>
        <q-dialog :model-value="!!porQuitar" @update:model-value="(v) => !v && (porQuitar = null)">
            <q-card style="min-width: 300px">
                <q-card-section>
                    <div>{{ MENSAJE_QUITAR_DROP }}</div>
                    <div class="q-mt-md text-weight-medium">¿Se retiró el cable?</div>
                    <q-option-group v-model="cableRetirado" inline dense :options="[{ label: 'Sí', value: true }, { label: 'No', value: false }, { label: 'Sin dato', value: null }]" />
                    <input class="q-mt-md" type="file" accept="image/jpeg,image/png,image/webp" multiple aria-label="Capturas del retiro (opcional)" @change="capturas = Array.from($event.target.files)" />
                </q-card-section>
                <q-card-actions align="right">
                    <q-btn flat label="Cancelar" @click="porQuitar = null" />
                    <q-btn color="negative" label="Quitar" @click="quitar" />
                </q-card-actions>
            </q-card>
        </q-dialog>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref } from "vue";
import { clienteArrastrado } from "../../helper/arrastreCliente";
import { banderitasDrop, tooltipBanderita } from "../../helper/franjaDrops";
import { clientStatusToneClass } from "../../../../../helpers/clientStatus";
import { MENSAJE_QUITAR_DROP } from "../../helper/derivacionCaja";
import { removeClientFromDrop, subirCapturasRetiro } from "../../helper/connections-request";
import { connections, devices, routes } from "../../../../../composables/useMapConnections";

defineOptions({ name: "FranjaDrops" });

const props = defineProps({ hasEdit: Boolean, layerId: { type: Number, default: null }, libres: { type: Number, default: 0 }, tipicas: { type: Object, default: () => ({}) }, porLigar: { type: Array, default: () => [] } });
const emit = defineEmits(["update", "desconectar", "plegado"]);

// Solo una cápsula por drop que existe: los puertos sin cliente ni domicilio no se dibujan.
const banderitas = computed(() => banderitasDrop(devices.value, routes.value, connections.value, props.tipicas).filter((b) => b.estado !== "libre"));

// #3148 — plegado o desplegado se recuerda por usuario en este navegador (sin tocar la base de datos).
const clave = `mapared.franja_drops.${document.querySelector('meta[name="user-id"]')?.content ?? "0"}`;
const leerPlegado = () => {
    try {
        return localStorage.getItem(clave) === "1";
    } catch (e) {
        return false;
    }
};
const minimizado = ref(leerPlegado());
const alternarMin = () => {
    minimizado.value = !minimizado.value;
    try {
        localStorage.setItem(clave, minimizado.value ? "1" : "0");
    } catch (e) {
        /* sin almacenamiento: vale solo mientras la caja está abierta */
    }
    emit("plegado", minimizado.value);
};
// Misma regla que DropOut (#2324): se arrastra el cliente con tarjeta en la caja y sin unión.
// #2453 — color por estado del cliente con el mapeo único del sistema (item #488): verde Activo, rojo Bloqueado,
// ámbar Inactivo, azul Nuevo, gris Cancelado y gris cálido Desinstalado, en claro y en oscuro (tokens de app.scss).
const tonoDe = (b) => {
    const tono = b.estadoCliente ? clientStatusToneClass(b.estadoCliente) : "";
    return tono ? `${tono} mr-fd__ban--tono` : "";
};
const ligable = (b) => props.hasEdit && b.estado === "sin-puerto" && props.porLigar.some((c) => c.clienteId === b.clienteId);
const tomar = (ev, b) => {
    if (!ligable(b)) return;
    ev.dataTransfer.effectAllowed = "link";
    ev.dataTransfer.setData("text/plain", String(b.numero ?? ""));
    clienteArrastrado.value = b.clienteId;
};
onBeforeUnmount(() => (clienteArrastrado.value = null));

const porQuitar = ref(null);
const cableRetirado = ref(null);
const capturas = ref([]);
const quitar = async () => {
    const id = porQuitar.value.port.id;
    const archivos = capturas.value;
    const retirado = cableRetirado.value;
    porQuitar.value = null;
    cableRetirado.value = null;
    capturas.value = [];
    const r = await removeClientFromDrop(id, retirado);
    if (r) {
        await subirCapturasRetiro(props.layerId, archivos);
        emit("update", r);
    }
};
</script>

<style>
/* #2453 — con estado de cliente conocido, la banderita toma fondo, borde y texto del tono del estado (variables
   --estado-* de app.scss, las mismas del listado de clientes). Se conserva el estilo del borde (punteado = sin puerto). */
.mr-fd .mr-fd__ban.mr-fd__ban--tono { background: var(--estado-bg); border-color: var(--estado-border); color: var(--estado-text); box-shadow: inset 0 3px 0 var(--estado-accent); }
/* #3148 — parte de la caja: pegada abajo, a todo el ancho (compensa el relleno de .mr-ban) y con el alto de su contenido. */
.mr-fd { flex: none; margin: auto -12px 0; border-top: 1px solid #1e88e5; background: #fff; color: #1a1a1a; }
/* #3148 — el hueco derecho deja la flecha y las banderitas libres de los botones flotantes (asistente y ayuda). */
.mr-fd__enc { display: flex; align-items: center; gap: 6px; padding: 3px 200px 3px 12px; background: #1e88e5; color: #fff; }
.mr-fd__titulo { flex: 1; font-size: 13px; white-space: nowrap; }
.mr-fd__cuerpo { padding: 8px 200px 8px 8px; }
@media (max-width: 599px) { .mr-fd__cuerpo { padding-right: 8px; } }
.mr-fd__vacio { padding: 6px 12px; font-size: 12px; opacity: 0.75; text-align: center; }
.mr-fd__pie { margin-top: 6px; font-size: 11px; opacity: 0.8; text-align: center; }
[data-layout-mode="dark"] .mr-fd { background: var(--bg-surface); color: var(--text-primary); }
.mr-fd__fila { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; max-width: 100%; }
.mr-fd__item { display: flex; flex-direction: column; align-items: center; gap: 3px; flex: 0 0 auto; }
.mr-fd__puerto { font-size: 11px; opacity: 0.75; }
.mr-fd__ban { position: relative; width: 38px; height: 122px; box-sizing: border-box; border-radius: 8px; border: 0.5px solid #bbdefb; background: #f1f8fe; color: #1a1a1a; display: flex; flex-direction: column; align-items: center; overflow: hidden; }
.mr-fd__hilo { align-self: stretch; height: 3px; flex: 0 0 3px; }
.mr-fd__botones { display: flex; flex-direction: column; gap: 2px; margin-top: 3px; }
.mr-fd__botones .q-btn { width: 20px; height: 20px; min-width: 20px; min-height: 20px; }
.mr-fd__texto { flex: 1; min-height: 0; writing-mode: vertical-rl; transform: rotate(180deg); font-size: 12px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; padding: 2px 0; }
.mr-fd__ban--inactivo { background: #eceff1; border-color: #cfd8dc; }
.mr-fd__ban--sin-puerto { background: #fff8e1; border: 1px dashed #ffd54f; }
.mr-fd__ban--libre { background: transparent; border: 1px dashed currentColor; opacity: 0.7; }
[data-layout-mode="dark"] .mr-fd__ban { color: var(--text-primary); }
[data-layout-mode="dark"] .mr-fd__ban--activo { background: #10283a; border-color: #1e88e5; }
[data-layout-mode="dark"] .mr-fd__ban--inactivo { background: #2b3238; border-color: #455a64; }
[data-layout-mode="dark"] .mr-fd__ban--sin-puerto { background: #3a3218; border-color: #b8962e; }
.mr-fd__tip { white-space: pre-line; }
</style>
