<template>
    <!-- #3184: selector «Vista» de la barra (por zona, toda la red, mi tarea). -->
    <div ref="raiz" class="mrb-menu msv-raiz">
        <button type="button" class="mrb-btn" :class="{ 'mrb-on': modo === 'zona' }" :aria-expanded="abierto ? 'true' : 'false'"
            aria-haspopup="dialog" :aria-label="'Vista: ' + nombreModo" :title="'Vista: ' + nombreModo" @click.stop="alternar">
            <q-icon name="travel_explore" size="18px" /><span class="msv-texto">Vista</span><q-icon name="expand_more" size="16px" />
        </button>
        <div v-if="abierto" class="mrb-lista msv-lista" role="dialog" aria-label="Vista del mapa">
            <label v-for="m in MODOS_VISTA" :key="m.value" class="mrb-op" :class="{ 'msv-apagada': m.disable }">
                <input type="radio" name="msv-modo" :value="m.value" :checked="modo === m.value" :disabled="m.disable" @change="cambiarModo(m.value)" />
                <span>{{ m.label }}</span><small v-if="m.caption">{{ m.caption }}</small>
            </label>
            <div v-if="modo === 'zona'" class="msv-seleccion">
                <div v-if="cargando" class="mrb-nota">Cargando zonas…</div>
                <div v-else-if="error" class="mrb-nota" role="alert">No se pudieron cargar las zonas. Cierra y vuelve a abrir «Vista».</div>
                <template v-else>
                    <div class="mrb-capas-tit">Municipios</div>
                    <div v-if="!listaMunicipios.length" class="mrb-nota">Ninguna zona tiene municipio asignado todavía.</div>
                    <label v-for="m in listaMunicipios" :key="'m' + m.id" class="mrb-op">
                        <input type="checkbox" :checked="municipios.includes(m.id)" @change="marcar('municipios', m.id, $event.target.checked)" />
                        <span>{{ m.name }}</span><small>{{ m.zonas }}</small>
                    </label>
                    <div class="mrb-capas-tit">Zonas</div>
                    <input v-if="catalogo.length > 8" v-model="filtro" type="search" class="msv-buscar" placeholder="Buscar zona…" aria-label="Buscar zona" />
                    <div v-if="!catalogo.length" class="mrb-nota">No hay zonas en el mapa.</div>
                    <label v-for="z in visibles" :key="'z' + z.id" class="mrb-op">
                        <input type="checkbox" :checked="zonas.includes(z.id)" @change="marcar('zonas', z.id, $event.target.checked)" />
                        <span>{{ z.nombre || 'Zona ' + z.id }}</span>
                    </label>
                </template>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from "vue";
import { MODOS_VISTA, regionesDeVista } from "../helper/seleccionVista";
import { getRegionesZona, getMunicipiosConZonas } from "../helper/regiones-zona-request";
import { avisarMenu, alAbrirOtroMenu } from "../helper/menuBarra";

const props = defineProps({
    // Enciende y encuadra las regiones dadas; null = sin filtro por zona.
    aplicar: { type: Function, required: true },
    usuarioId: { type: [String, Number], default: null },
});

const clave = () => `mapared:vista:${props.usuarioId ?? ""}`;
const leer = () => {
    try {
        return JSON.parse(localStorage.getItem(clave())) ?? {};
    } catch (e) {
        return {};
    }
};
const guardado = leer();

const raiz = ref(null);
const abierto = ref(false);
const cargando = ref(false);
const error = ref(false);
const filtro = ref("");
const catalogo = ref([]);
const listaMunicipios = ref([]);
const modo = ref(guardado.modo === "zona" ? "zona" : "todo");
const municipios = ref(guardado.municipios ?? []);
const zonas = ref(guardado.zonas ?? []);
const nombreModo = computed(() => MODOS_VISTA.find((m) => m.value === modo.value)?.label);
const visibles = computed(() => {
    const q = filtro.value.trim().toLowerCase();
    return catalogo.value.filter((z) => !q || (z.nombre ?? "").toString().toLowerCase().includes(q));
});

const guardar = () => {
    try {
        localStorage.setItem(clave(), JSON.stringify({ modo: modo.value, municipios: municipios.value, zonas: zonas.value }));
    } catch (e) {
        /* sin almacenamiento, la selección dura lo que la página */
    }
};
const cargar = async () => {
    cargando.value = true;
    const [regiones, conZonas] = await Promise.all([getRegionesZona(), getMunicipiosConZonas()]);
    cargando.value = false;
    error.value = !regiones || !conZonas;
    catalogo.value = regiones?.zonas ?? [];
    listaMunicipios.value = conZonas?.municipios ?? [];
};
const aplicarSeleccion = () => {
    guardar();
    props.aplicar(regionesDeVista({ modo: modo.value, municipios: municipios.value, zonas: zonas.value, catalogo: catalogo.value }));
};
let carga = null;
const cambiarModo = async (valor) => {
    modo.value = valor;
    await carga; // sin el catálogo, «Por zona» apagaría lo guardado
    if (error.value && valor === "zona") return;
    aplicarSeleccion();
};
const marcar = (cual, id, si) => {
    const lista = cual === "municipios" ? municipios : zonas;
    lista.value = si ? [...lista.value, id] : lista.value.filter((x) => x !== id);
    aplicarSeleccion();
};

const cerrar = () => { abierto.value = false; };
const alternar = () => {
    if (abierto.value) return cerrar();
    avisarMenu("vista");
    abierto.value = true;
    filtro.value = "";
    carga = cargar();
};
const fuera = (e) => { if (abierto.value && !(e.composedPath?.() ?? []).includes(raiz.value)) cerrar(); };
const esc = (e) => { if (e.key === "Escape") cerrar(); };
let quitarEscucha = () => {};
onMounted(() => { document.addEventListener("click", fuera); document.addEventListener("keydown", esc); quitarEscucha = alAbrirOtroMenu("vista", cerrar); });
onBeforeUnmount(() => { document.removeEventListener("click", fuera); document.removeEventListener("keydown", esc); quitarEscucha(); });
</script>

<style>
.msv-lista { min-width: 260px; max-width: 320px; max-height: min(420px, 60vh); overflow-y: auto; padding: 6px 10px; }
.msv-lista small { margin-left: auto; opacity: .7; }
.msv-apagada { opacity: .55; cursor: default; }
.msv-seleccion { border-top: 1px solid var(--mrb-borde); margin-top: 4px; padding-top: 4px; }
.msv-buscar { width: 100%; margin-bottom: 4px; padding: 6px 8px; border: 1px solid var(--mrb-borde); border-radius: 6px; background: transparent; color: inherit; font: inherit; }
.msv-buscar:focus-visible { outline: 2px solid #1e88e5; outline-offset: 0; }
.mrb-solo-iconos .msv-texto { display: none; }
</style>
