<template>
    <!-- #2535: chip «Dibujando en: <proyecto>» de la barra nueva y su lista de proyectos. -->
    <div ref="raiz" class="mrb-menu mrp-raiz">
        <button type="button" class="mrp-chip" :class="{ 'mrp-chip--vacio': !proyecto }" :aria-expanded="abierto ? 'true' : 'false'"
            aria-haspopup="listbox" :title="proyecto ? 'Proyecto donde se guarda lo que dibujas' : 'Elige en qué proyecto dibujar'"
            @click.stop="alternar">
            <q-icon name="folder" size="18px" /><span class="mrp-texto">{{ textoChip(proyecto) }}</span><q-icon name="expand_more" size="16px" />
        </button>
        <div v-if="abierto" class="mrb-lista mrp-lista" role="listbox" aria-label="Proyectos">
            <!-- #3083: el alta sin destino abre esta lista con el aviso aquí, junto a la barra (antes era un toast en la esquina). -->
            <div v-if="aviso" class="mrp-aviso" role="alert"><q-icon name="info" size="18px" /><span>{{ aviso }}</span></div>
            <input v-if="conBuscador(opciones)" ref="buscador" v-model="filtro" type="search" class="mrp-buscar"
                placeholder="Buscar proyecto…" aria-label="Buscar proyecto" />
            <div v-if="cargando" class="mrb-nota">Cargando proyectos…</div>
            <div v-else-if="opciones === null" class="mrb-nota">No se pudo cargar la lista de proyectos.</div>
            <div v-else class="mrp-opciones">
                <button v-for="o in visibles" :key="o.id" type="button" role="option" class="mrb-item"
                    :aria-selected="o.activo ? 'true' : 'false'" :disabled="guardando" @click="elegir(o)">
                    <q-icon :name="o.activo ? 'check' : 'folder_open'" size="18px" :class="{ 'mrp-palomita': o.activo }" />
                    <span>{{ o.name }}</span>
                </button>
                <div v-if="!visibles.length" class="mrb-nota">Sin proyectos que coincidan.</div>
            </div>
            <button type="button" class="mrb-item mrp-nuevo" :disabled="!puedeCrear" :title="puedeCrear ? 'Crear una carpeta de proyecto' : 'Próximamente'"
                @click="nuevo">
                <q-icon name="create_new_folder" size="18px" /><span>Nuevo proyecto</span><small v-if="!puedeCrear">Próximamente</small>
            </button>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, nextTick, onMounted, onBeforeUnmount } from "vue";
import { textoChip, opcionesProyectos, conBuscador, filtrarProyectos } from "../helper/proyectoActivo";
import { getListaProyectos } from "../helper/proyecto-activo-request";
import { avisarMenu, alAbrirOtroMenu } from "../helper/menuBarra";

const props = defineProps({
    proyecto: { type: Object, default: null },
    puedeCrear: { type: Boolean, default: false },
    // Guarda el activo; devuelve true si se cambió.
    fijar: { type: Function, required: true },
});
const emit = defineEmits(["nuevo"]);

const raiz = ref(null);
const buscador = ref(null);
const abierto = ref(false);
const cargando = ref(false);
const guardando = ref(false);
const filtro = ref("");
const aviso = ref("");
const filas = ref([]);
const opciones = computed(() => (filas.value === null ? null : opcionesProyectos(filas.value, props.proyecto)));
const visibles = computed(() => filtrarProyectos(opciones.value ?? [], filtro.value));

const cargar = async () => {
    cargando.value = true;
    filas.value = await getListaProyectos();
    cargando.value = false;
    await nextTick();
    buscador.value?.focus();
};
// #2642: cierra los demás menús de la barra. #3083: `aviso` (opcional) se muestra arriba de la lista.
const abrir = ({ aviso: texto = "" } = {}) => { avisarMenu("proyecto"); abierto.value = true; filtro.value = ""; aviso.value = texto; cargar(); };
const cerrar = () => { abierto.value = false; aviso.value = ""; };
const alternar = () => (abierto.value ? cerrar() : abrir());

const elegir = async (o) => {
    if (o.activo) { cerrar(); return; }
    guardando.value = true;
    const ok = await props.fijar(o.id);
    guardando.value = false;
    if (ok) cerrar();
};
const nuevo = () => { cerrar(); emit("nuevo"); };

const fuera = (e) => { if (abierto.value && !(e.composedPath?.() ?? []).includes(raiz.value)) cerrar(); };
const esc = (e) => { if (e.key === "Escape") cerrar(); };
let quitarEscucha = () => {};
onMounted(() => { document.addEventListener("click", fuera); document.addEventListener("keydown", esc); quitarEscucha = alAbrirOtroMenu("proyecto", cerrar); });
onBeforeUnmount(() => { document.removeEventListener("click", fuera); document.removeEventListener("keydown", esc); quitarEscucha(); });

defineExpose({ abrir });
</script>

<style>
.mrp-chip { display: inline-flex; align-items: center; gap: 4px; min-height: 34px; max-width: 260px; padding: 0 10px; border: 1px solid #bbdefb; border-radius: 8px;
    background: #e3f2fd; color: #0d47a1; cursor: pointer; font: inherit; font-weight: 600; }
.mrp-chip:hover { background: #bbdefb; }
.mrp-chip:focus-visible { outline: 2px solid #1e88e5; outline-offset: 1px; }
.mrp-chip--vacio { background: #1e88e5; border-color: #1e88e5; color: #fff; box-shadow: 0 0 0 3px rgba(30,136,229,.3); }
.mrp-chip--vacio:hover { background: #1565c0; }
.mrp-texto { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.mrp-lista { min-width: 280px; max-width: 340px; }
.mrp-aviso { display: flex; align-items: center; gap: 6px; margin: 0 0 6px; padding: 6px 8px; border-radius: 6px; background: #e3f2fd; color: #0d47a1; font-weight: 600; }
.mrb-oscuro .mrp-aviso { background: #0d3a63; color: #e3f2fd; }
.mrp-opciones { display: flex; flex-direction: column; max-height: 300px; overflow-y: auto; }
.mrp-buscar { margin: 2px 2px 6px; padding: 6px 8px; border: 1px solid var(--mrb-borde); border-radius: 6px; background: transparent; color: inherit; font: inherit; }
.mrp-buscar:focus-visible { outline: 2px solid #1e88e5; outline-offset: 0; }
.mrp-palomita { color: #1e88e5; }
.mrp-nuevo { border-top: 1px solid var(--mrb-borde); margin-top: 4px; border-radius: 0 0 6px 6px; }
.mrp-nuevo:disabled { opacity: .55; cursor: default; }
.mrp-nuevo small { margin-left: auto; opacity: .8; }
.mrb-oscuro .mrp-chip:not(.mrp-chip--vacio) { background: #0d3a63; border-color: #1e88e5; color: #e3f2fd; }
.mrb-solo-iconos .mrp-texto { max-width: 120px; }
/* #2522: con el mapa muy angosto (Capas ya solo icono) el chip también queda solo con la carpeta; antes se salía de la barra. */
.mrb-capas-icono .mrp-texto { display: none; }
.mrb-capas-icono .mrp-chip { padding: 0 6px; }
</style>
