<template>
    <div class="arbol-grupos" :class="[dark ? 'arbol-grupos--oscuro' : null, enBarra ? 'arbol-grupos--barra' : null]">
        <!-- #2497: en la barra nueva el acceso es un botón con nombre «Ver por grupo» -->
        <button
            v-if="enBarra"
            type="button"
            class="mrb-btn"
            :class="{ 'mrb-on': abierto }"
            aria-label="Ver por grupo"
            :aria-expanded="abierto ? 'true' : 'false'"
            title="Encender en el mapa los elementos de un proyecto o los clientes de una colonia"
            @click="abierto = !abierto"
        >
            <q-icon name="account_tree" size="18px" /><span>Ver por grupo</span>
        </button>
        <q-btn
            v-else
            class="arbol-grupos__abrir"
            round
            dense
            color="primary"
            icon="account_tree"
            aria-label="Encender por grupos"
            title="Encender en el mapa los elementos de un proyecto o los clientes de una colonia"
            @click="abierto = !abierto"
        />
        <div v-if="abierto" class="arbol-grupos__panel">
            <q-btn-toggle
                v-model="agrupar"
                dense
                no-caps
                spread
                toggle-color="primary"
                :options="[
                    { label: 'Proyecto', value: 'zona' },
                    { label: 'Colonia', value: 'colonia' },
                ]"
            />
            <div class="text-caption q-mt-xs">Marca un grupo para ver sus puntos en el mapa. Proyecto: cajas, empalmes y postes. Colonia: clientes.</div>
            <q-input v-model="busqueda" dense outlined clearable placeholder="Buscar grupo…" class="q-mt-sm" />
            <div class="text-caption q-my-xs">
                {{ resumen }}
                <q-btn v-if="encendidosCount" flat dense no-caps size="sm" label="Apagar todo" @click="apagarTodo" />
            </div>
            <q-banner v-if="aviso" dense class="bg-orange-2 text-black q-mb-xs">{{ aviso }}</q-banner>
            <q-virtual-scroll class="arbol-grupos__lista" :items="grupos" :virtual-scroll-item-size="34" @virtual-scroll="alScroll">
                <template v-slot="{ item }">
                    <q-item :key="item.key" dense class="arbol-grupos__fila">
                        <q-item-section side>
                            <q-checkbox
                                dense
                                :model-value="!!encendidos[item.key]"
                                :disable="!item.total"
                                @update:model-value="(v) => alternar(item, v)"
                            />
                        </q-item-section>
                        <q-item-section>
                            <q-item-label lines="1">{{ item.name }}</q-item-label>
                        </q-item-section>
                        <q-item-section side>{{ item.total }}</q-item-section>
                    </q-item>
                </template>
            </q-virtual-scroll>
            <div v-if="cargando" class="text-caption text-center">Cargando…</div>
        </div>
    </div>
</template>

<script>
// #1948 — Encendido por grupos del árbol lateral. No dibuja: emite encender/apagar y el pintor
// (helper/arbolPintado.js, montado en LeafletMapRed) lo hace por lotes.
import { getArbolGrupos } from "../helper/arbol-request";
import { avisarMenu, alAbrirOtroMenu } from "../helper/menuBarra";

const POR_PAGINA = 50;

export default {
    name: "ArbolGruposPanel",
    props: { dark: { type: Boolean, default: false }, enBarra: { type: Boolean, default: false }, estado: { type: Object, default: () => ({ total: 0, grupos: 0 }) }, aviso: { type: String, default: "" } },
    emits: ["encender", "apagar"],
    data() {
        return { abierto: false, agrupar: "zona", busqueda: "", grupos: [], page: 1, total: 0, cargando: false, encendidos: {}, timer: null, abort: null };
    },
    computed: {
        encendidosCount() {
            return Object.keys(this.encendidos).length;
        },
        resumen() {
            return `${this.estado.total} elementos encendidos en ${this.estado.grupos} grupos`;
        },
    },
    watch: {
        abierto(v) {
            if (v && this.enBarra) avisarMenu("zonas"); // #2642: un solo menú abierto en la barra
            if (v && !this.grupos.length) this.cargar(true);
        },
        agrupar() {
            this.cargar(true);
        },
        busqueda() {
            clearTimeout(this.timer); // debounce: una sola petición al dejar de escribir
            this.timer = setTimeout(() => this.cargar(true), 300);
        },
    },
    mounted() {
        if (this.enBarra) this.quitarEscucha = alAbrirOtroMenu("zonas", () => { this.abierto = false; });
    },
    beforeUnmount() {
        this.quitarEscucha?.();
        clearTimeout(this.timer);
        this.abort?.abort();
    },
    methods: {
        async cargar(reiniciar) {
            if (reiniciar) {
                this.page = 1;
                this.grupos = [];
            }
            this.abort?.abort();
            this.abort = new AbortController();
            this.cargando = true;
            const r = await getArbolGrupos(this.agrupar, this.busqueda || "", this.page, POR_PAGINA, this.abort.signal);
            this.cargando = false;
            if (!r) return;
            this.total = r.meta.total;
            this.grupos = reiniciar ? r.data : [...this.grupos, ...r.data];
        },
        alScroll({ index }) {
            if (!this.cargando && this.grupos.length < this.total && index >= this.grupos.length - 8) {
                this.page++;
                this.cargar(false);
            }
        },
        alternar(item, on) {
            if (on) {
                this.encendidos = { ...this.encendidos, [item.key]: true };
                this.$emit("encender", { clave: item.key, agrupar: this.agrupar, id: item.id });
            } else {
                const { [item.key]: _, ...resto } = this.encendidos;
                this.encendidos = resto;
                this.$emit("apagar", { clave: item.key });
            }
        },
        apagarTodo() {
            Object.keys(this.encendidos).forEach((clave) => this.$emit("apagar", { clave }));
            this.encendidos = {};
        },
    },
};
</script>

<style scoped>
/* #2090: segunda fila, a la derecha de la columna de controles (antes tapaba el zoom) y bajo la barra de dibujo. */
.arbol-grupos {
    position: absolute;
    top: 58px;
    left: 56px;
    z-index: 1000;
}
.arbol-grupos__panel {
    width: 280px;
    max-height: 60vh;
    margin-top: 6px;
    padding: 8px;
    background: #fff;
    color: #222;
    border-radius: 6px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
}
.arbol-grupos--oscuro .arbol-grupos__panel {
    background: #1d1d1d;
    color: #eee;
}
.arbol-grupos__lista {
    height: 280px;
}
.arbol-grupos__fila {
    min-height: 34px;
}
</style>

<style>
/* #2497: dentro de la barra nueva el panel cuelga debajo del botón «Ver por grupo». */
.arbol-grupos.arbol-grupos--barra { position: relative; top: auto; left: auto; z-index: 1003; }
.arbol-grupos--barra .arbol-grupos__panel { position: absolute; top: 40px; left: 0; margin-top: 0; z-index: 1004; }
/* #2504: cada fila de la lista de grupos alinea casilla, nombre y total sobre el mismo eje y mismo margen izquierdo. */
.arbol-grupos__panel .arbol-grupos__fila { align-items: center; padding-left: 8px; padding-right: 8px; }
.arbol-grupos__panel .arbol-grupos__fila .q-item__label { margin: 0; text-align: left; line-height: 1.2; }
.arbol-grupos__panel .arbol-grupos__fila .q-item__section--main { padding-left: 0; }
</style>
