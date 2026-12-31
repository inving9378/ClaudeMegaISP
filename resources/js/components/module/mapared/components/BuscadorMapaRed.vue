<template>
    <div class="buscador-mapa-red">
        <q-input
            ref="campo"
            v-model="texto"
            dense
            filled
            clearable
            :dark="dark"
            :autofocus="enfocar"
            maxlength="80"
            placeholder="Buscar en la red..."
            aria-label="Buscar en la red"
            @update:model-value="onInput"
            @focus="abierto = true"
            @keydown="onTecla"
        >
            <template v-slot:prepend>
                <q-icon
                    name="search"
                    class="buscador-mapa-red__lupa cursor-pointer"
                    role="button"
                    tabindex="0"
                    aria-label="Buscar"
                    title="Buscar"
                    @click.stop="onLupa"
                    @keydown.enter.stop.prevent="onLupa"
                />
            </template>
            <template v-slot:append v-if="cargando">
                <q-spinner size="18px" color="primary" />
            </template>
        </q-input>

        <div v-if="mostrar" ref="lista" class="buscador-mapa-red__lista">
            <div v-if="error" class="buscador-mapa-red__aviso">{{ error }}</div>
            <div v-else-if="!grupos.length" class="buscador-mapa-red__aviso">
                {{ cargando ? "Buscando…" : `Sin resultados para «${buscado}»` }}
            </div>
            <q-list v-else dense>
                <template v-for="grupo in grupos" :key="grupo.grupo">
                    <q-item-label header class="buscador-mapa-red__grupo">{{ grupo.titulo }}</q-item-label>
                    <q-item
                        v-for="item in grupo.items"
                        :key="`${item.grupo}-${item.tipo}-${item.id}`"
                        clickable
                        class="buscador-mapa-red__item"
                        :class="{ 'buscador-mapa-red__item--activo': item.indice === resaltado }"
                        :aria-selected="item.indice === resaltado"
                        :data-indice="item.indice"
                        @mousemove="resaltado = item.indice"
                        @click="elegir(item)"
                    >
                        <q-item-section>
                            <div class="buscador-mapa-red__fila">
                                <span class="buscador-mapa-red__nombre" :title="item.nombre">{{ item.nombre }}</span>
                                <span class="buscador-mapa-red__tipo">{{ item.etiqueta }}</span>
                            </div>
                            <div
                                v-if="item.camino.length || item.numero"
                                class="buscador-mapa-red__camino"
                                :title="detalleCompleto(item)"
                            >
                                {{ detalle(item) }}
                            </div>
                        </q-item-section>
                    </q-item>
                    <q-item
                        v-if="grupo.hayMas"
                        clickable
                        class="buscador-mapa-red__mas"
                        @click="verMas(grupo.grupo)"
                    >
                        <q-item-section>Ver más en {{ grupo.titulo }}</q-item-section>
                    </q-item>
                </template>
            </q-list>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, nextTick, onBeforeUnmount } from "vue";
import { debounce } from "lodash";
import { buscarEnMapa, cancelarBusquedaEnMapa } from "../helper/buscar-request";
import {
    ESPERA_MS,
    consultaValida,
    agrupar,
    enOrden,
    moverResaltado,
    accionEscape,
    sumarPagina,
    caminoTexto,
    caminoFinal,
} from "../helper/buscadorArbol";

defineOptions({
    name: "BuscadorMapaRed",
});

// #2057: único buscador del Mapa de Red. Vive arriba del árbol y, con el árbol plegado, tras la lupa del mapa.
defineProps({
    dark: Boolean,
    enfocar: Boolean,
});

const emit = defineEmits(["elegir", "cerrar", "texto"]);

const campo = ref(null);
const lista = ref(null);
const texto = ref("");
const buscado = ref("");
const cargando = ref(false);
const abierto = ref(false);
const error = ref("");
const resultados = ref([]);
const mas = ref([]);
const resaltado = ref(-1);
const paginas = {};

const grupos = computed(() => agrupar(resultados.value, mas.value));
const mostrar = computed(() => abierto.value && consultaValida(texto.value) && buscado.value !== "");

const detalle = (item) =>
    [item.numero ? `N.º ${item.numero}` : null, caminoFinal(item.camino)].filter(Boolean).join(" · ");
const detalleCompleto = (item) =>
    [item.numero ? `N.º ${item.numero}` : null, caminoTexto(item.camino)].filter(Boolean).join(" · ");

const vaciar = () => {
    resultados.value = [];
    mas.value = [];
    resaltado.value = -1;
    error.value = "";
    Object.keys(paginas).forEach((k) => delete paginas[k]);
};

const ejecutar = async (q) => {
    cargando.value = true;
    const respuesta = await buscarEnMapa(q, { canal: "arbol" });
    if (respuesta.cancelado) return; // reemplazada por una búsqueda más nueva
    vaciar();
    if (respuesta.ok) {
        resultados.value = respuesta.data?.resultados ?? [];
        mas.value = respuesta.data?.mas ?? [];
        resaltado.value = resultados.value.length ? 0 : -1;
    } else {
        error.value = respuesta.message;
    }
    buscado.value = q;
    cargando.value = false;
};

const buscarConEspera = debounce(ejecutar, ESPERA_MS);

const onInput = (valor) => {
    abierto.value = true;
    emit("texto", valor || ""); // #2096: el árbol abre las ramas con coincidencias
    const q = (valor || "").trim();
    // Lo que se ve mientras llega la respuesta nueva no se puede elegir con Enter.
    resaltado.value = -1;
    if (!consultaValida(q)) {
        buscarConEspera.cancel();
        cancelarBusquedaEnMapa("arbol");
        cargando.value = false;
        buscado.value = "";
        vaciar();
        return;
    }
    cargando.value = true;
    buscarConEspera(q);
};

const verMas = async (grupo) => {
    const pagina = (paginas[grupo] ?? 1) + 1;
    cargando.value = true;
    const respuesta = await buscarEnMapa(buscado.value, { grupo, page: pagina, canal: "arbol" });
    if (respuesta.cancelado) return;
    cargando.value = false;
    if (!respuesta.ok) return;
    paginas[grupo] = pagina;
    const suma = sumarPagina(resultados.value, mas.value, grupo, respuesta.data);
    resultados.value = suma.resultados;
    mas.value = suma.mas;
};

const elegir = (item) => {
    abierto.value = false;
    campo.value?.blur();
    emit("elegir", item);
};

// La lupa del cuadro enfoca la búsqueda y vuelve a mostrar (o pide) los resultados de lo escrito.
const onLupa = () => {
    campo.value?.focus();
    abierto.value = true;
    if (consultaValida(texto.value) && buscado.value !== texto.value.trim()) onInput(texto.value);
};

const onTecla = (e) => {
    if (e.key === "Escape") {
        if (accionEscape(texto.value) === "cerrar") return emit("cerrar");
        e.preventDefault();
        e.stopPropagation(); // que Escape no cierre además la herramienta o ficha del mapa
        texto.value = "";
        onInput(""); // mismo camino que la X: cancela las esperas y restaura el árbol
        return;
    }
    if (!["ArrowDown", "ArrowUp", "Enter"].includes(e.key)) return;
    e.preventDefault();
    if (!mostrar.value) {
        abierto.value = true;
        return;
    }
    const items = enOrden(grupos.value);
    if (e.key === "Enter") {
        const item = items[resaltado.value];
        if (item) elegir(item);
        return;
    }
    resaltado.value = moverResaltado(resaltado.value, e.key, items.length);
    nextTick(() =>
        lista.value?.querySelector(`[data-indice="${resaltado.value}"]`)?.scrollIntoView({ block: "nearest" })
    );
};

onBeforeUnmount(() => {
    buscarConEspera.cancel();
    cancelarBusquedaEnMapa("arbol");
});

defineExpose({ enfocar: () => campo.value?.focus() });
</script>

<style scoped>
.buscador-mapa-red {
    width: 100%;
    min-width: 0;
}

/* #2096: el `.row > *` de Bootstrap (ancho 100 % y relleno de canal) estiraba el icono de la lupa y dejaba
   el cuadro de texto en 10 px. Dentro del campo de Quasar se devuelven sus medidas. */
.buscador-mapa-red :deep(.q-field .row) {
    --bs-gutter-x: 0;
    --bs-gutter-y: 0;
}

.buscador-mapa-red :deep(.q-field .row > *) {
    width: auto;
    max-width: none;
    padding-left: 0;
    padding-right: 0;
}

.buscador-mapa-red :deep(.q-field .row > .q-field__prepend) {
    flex: 0 0 auto;
    padding-right: 12px;
}

.buscador-mapa-red :deep(.q-field .row > .q-field__append) {
    flex: 0 0 auto;
    padding-left: 12px;
}

.buscador-mapa-red :deep(.q-field .row > .q-field__control-container) {
    flex: 10000 1 0%;
    min-width: 0;
}

.buscador-mapa-red :deep(.q-field .row > .q-field__native) {
    width: 100%;
    min-width: 0;
}

.buscador-mapa-red :deep(.q-field .row > .q-icon) {
    width: 1em;
}

.buscador-mapa-red__lista {
    max-height: 55vh;
    overflow-y: auto;
    overflow-x: hidden;
    border: 1px solid rgba(0, 0, 0, 0.15);
    border-top: 0;
}

.buscador-mapa-red__aviso {
    padding: 8px 12px;
    font-size: 12px;
    opacity: 0.75;
    overflow-wrap: anywhere;
}

.buscador-mapa-red__grupo {
    font-weight: 700;
    padding-top: 8px;
    padding-bottom: 4px;
}

.buscador-mapa-red__item--activo {
    background: rgba(25, 118, 210, 0.16);
}

.buscador-mapa-red__fila {
    display: flex;
    align-items: center;
    gap: 6px;
    min-width: 0;
}

.buscador-mapa-red__nombre,
.buscador-mapa-red__camino {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.buscador-mapa-red__nombre {
    font-weight: 700;
    min-width: 0;
}

.buscador-mapa-red__tipo {
    flex: 0 0 auto;
    font-size: 10px;
    line-height: 16px;
    padding: 0 6px;
    border: 1px solid currentColor;
    border-radius: 8px;
    opacity: 0.7;
}

.buscador-mapa-red__camino {
    font-size: 11px;
    opacity: 0.65;
}

.buscador-mapa-red__mas {
    font-size: 12px;
    color: var(--q-primary);
}
</style>

<style>
/* Modo oscuro del buscador (mismas variables de tema que el resto del panel). */
[data-layout-mode="dark"] .buscador-mapa-red__lista { background: var(--bg-surface); color: var(--text-primary); border-color: var(--border-default); }
[data-layout-mode="dark"] .buscador-mapa-red__item--activo { background: var(--bg-hover); box-shadow: inset 3px 0 0 var(--q-primary); }
[data-layout-mode="dark"] .buscador-mapa-red__grupo,
[data-layout-mode="dark"] .buscador-mapa-red__mas { color: var(--text-primary); }
[data-layout-mode="dark"] .buscador-mapa-red .q-field--filled .q-field__native::placeholder,
[data-layout-mode="dark"] .buscador-mapa-red .q-field__input::placeholder { color: var(--text-secondary); opacity: 1; }
[data-layout-mode="dark"] .buscador-mapa-red .q-field__native,
[data-layout-mode="dark"] .buscador-mapa-red .q-icon { color: var(--text-primary); }
[data-layout-mode="dark"] .mapared-lupa-panel { background: var(--bg-surface); }
</style>
