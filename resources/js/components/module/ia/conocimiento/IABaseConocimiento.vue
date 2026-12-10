<template>
    <div class="ia-kit bc" :class="{ 'cd-dark': darkMode }">
        <header class="ik-cabecera">
            <div>
                <h1 class="ik-titulo">Base de conocimiento</h1>
                <p class="ik-sub">Lo que saben todas las IAs de Meganet y cómo se comporta cada una. Cada IA hija hereda lo de la IA padre y solo ve hasta su nivel.</p>
            </div>
            <div class="ik-acciones">
                <a v-if="puede.chats" class="ik-boton" href="/ia/chats"><i class="bi bi-chat-square-text" aria-hidden="true"></i>Chats de las IAs</a>
            </div>
        </header>

        <!-- La escalera: cuánto hay en cada nivel y qué IAs llegan hasta ahí. -->
        <section class="bc-escalera" aria-label="Niveles de conocimiento">
            <div v-for="(n, i) in niveles" :key="n.clave" class="bc-peldano" :class="`bc-peldano--${n.clave}`">
                <div class="bc-peldano-cabeza">
                    <span class="ik-escalera" aria-hidden="true"><span v-for="k in 4" :key="k" :class="{ 'ik-ve': k <= i + 1 }"></span></span>
                    <span class="bc-peldano-nombre">{{ n.etiqueta }}</span>
                    <span class="bc-peldano-fichas ik-num">{{ cargando ? '—' : plural(n.fichas, 'ficha', 'fichas') }}<template v-if="!cargando && n.modulos"> · {{ plural(n.modulos, 'módulo', 'módulos') }}</template></span>
                </div>
                <p class="bc-peldano-ayuda">{{ n.ayuda }}</p>
                <div class="bc-peldano-hijas">
                    <span class="ik-chico ik-tenue">Llegan hasta aquí:</span>
                    <template v-if="hijasEn(n.clave).length">
                        <button v-for="h in hijasEn(n.clave)" :key="h.id" type="button" class="bc-hija-chip" :class="{ 'bc-hija-chip--apagada': !h.activa }"
                                :title="h.activa ? `Ver ${h.nombre}` : `${h.nombre} (apagada)`" @click="abrirHija(h.id)">
                            {{ h.nombre }}
                        </button>
                    </template>
                    <span v-else class="ik-chico ik-tenue">ninguna</span>
                </div>
            </div>
        </section>

        <div class="ik-tabs" role="tablist" aria-label="Secciones de la base de conocimiento" @keydown="teclaTabs">
            <button v-for="t in pestanas" :id="`bc-tab-${t.clave}`" :key="t.clave" type="button" role="tab" class="ik-tab"
                    :aria-selected="tab === t.clave ? 'true' : 'false'" :aria-controls="`bc-panel-${t.clave}`"
                    :tabindex="tab === t.clave ? 0 : -1" @click="irA(t.clave)">
                <i :class="t.icono" aria-hidden="true"></i>{{ t.etiqueta }}
                <span v-if="t.n !== null && t.n !== undefined" class="ik-tab-n" :class="{ 'ik-tab-n--aviso': t.aviso && t.n > 0 }">{{ t.n }}</span>
            </button>
        </div>

        <div v-if="errorCarga" class="ik-aviso ik-aviso--alerta" role="alert">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            <p>{{ errorCarga }} <button type="button" class="ik-enlace" @click="cargar">Reintentar</button></p>
        </div>

        <div v-for="t in pestanas" v-show="tab === t.clave" :id="`bc-panel-${t.clave}`" :key="'p-' + t.clave" role="tabpanel"
             :aria-labelledby="`bc-tab-${t.clave}`" tabindex="0" class="bc-panel">
            <template v-if="visitadas[t.clave] && datos">
                <ia-conocimiento-padre v-if="t.clave === 'padre'" :padre="datos.padre" :puede-editar="puede.editar" :oscuro="darkMode" @guardado="cargar" />
                <ia-conocimiento-fichas v-else-if="t.clave === 'conocimiento'" :datos="datos" :puede-editar="puede.editar" :oscuro="darkMode" @cambio="cargar" />
                <ia-conocimiento-modulos v-else-if="t.clave === 'modulos'" ref="modulos" :puede-editar="puede.editar" :puede-hijas="puede.hijas" :oscuro="darkMode" :inicial="moduloInicial" @cambio="cargar" />
                <ia-conocimiento-hijas v-else-if="t.clave === 'hijas'" ref="hijas" :info="hijas" :puede-editar="puede.hijas" :oscuro="darkMode" :inicial="hijaInicial" @cambio="alCambiarHijas" />
                <ia-conocimiento-entrenar v-else-if="t.clave === 'entrenar'" :datos="datos" :puede-editar="puede.editar" :puede-hijas="puede.hijas" :oscuro="darkMode" @ir="irA" @guardado="cargar" />
                <ia-conocimiento-sugerencias v-else-if="t.clave === 'sugerencias'" :datos="datos" :puede-editar="puede.editar" :oscuro="darkMode" @ir="irA" @cambio="cargar" />
            </template>
            <div v-else-if="cargando" class="ik-panel ik-cargando" aria-busy="true" aria-label="Cargando"><span></span><span></span><span></span><span></span></div>
        </div>
    </div>
</template>

<script>
import './ia-kit.css';
import { darkMode } from '../../../../hook/appConfig.js';
import { api, errorDe, NIVELES, nivelIndice, plural } from './api.js';
import IAConocimientoPadre from './IAConocimientoPadre.vue';
import IAConocimientoFichas from './IAConocimientoFichas.vue';
import IAConocimientoModulos from './IAConocimientoModulos.vue';
import IAConocimientoHijas from './IAConocimientoHijas.vue';
import IAConocimientoEntrenar from './IAConocimientoEntrenar.vue';
import IAConocimientoSugerencias from './IAConocimientoSugerencias.vue';

const TABS = ['padre', 'conocimiento', 'modulos', 'hijas', 'entrenar', 'sugerencias'];

// Asistente IA → Base de conocimiento (2026-12-03): la IA padre, las fichas, los módulos del sistema
// (10-dic), las hijas, entrenar y sugerencias.
export default {
    name: 'IABaseConocimiento',
    components: {
        'ia-conocimiento-padre': IAConocimientoPadre,
        'ia-conocimiento-fichas': IAConocimientoFichas,
        'ia-conocimiento-modulos': IAConocimientoModulos,
        'ia-conocimiento-hijas': IAConocimientoHijas,
        'ia-conocimiento-entrenar': IAConocimientoEntrenar,
        'ia-conocimiento-sugerencias': IAConocimientoSugerencias,
    },
    props: {
        puede: { type: Object, default: () => ({ editar: false, hijas: false, chats: false }) },
    },
    setup() {
        return { darkMode, plural };
    },
    data() {
        const desdeHash = this.leerHash();
        return {
            tab: desdeHash.tab,
            hijaInicial: desdeHash.hija,
            moduloInicial: desdeHash.modulo,
            visitadas: { [desdeHash.tab]: true },
            datos: null,
            hijas: null,
            cargando: true,
            errorCarga: '',
        };
    },
    computed: {
        niveles() {
            const porClave = Object.fromEntries((this.datos?.niveles ?? []).map(n => [n.clave, n]));
            return NIVELES.map(n => ({ ...n, fichas: porClave[n.clave]?.fichas ?? 0, modulos: porClave[n.clave]?.modulos ?? 0 }));
        },
        pestanas() {
            const r = this.datos?.resumen ?? {};
            return [
                { clave: 'padre', etiqueta: 'IA padre', icono: 'bi bi-diagram-3', n: null },
                { clave: 'conocimiento', etiqueta: 'Conocimiento', icono: 'bi bi-journal-text', n: r.fichas ?? null },
                { clave: 'modulos', etiqueta: 'Módulos', icono: 'bi bi-boxes', n: r.modulos ?? null },
                { clave: 'hijas', etiqueta: 'Hijas', icono: 'bi bi-people', n: r.hijas ?? null },
                { clave: 'entrenar', etiqueta: 'Entrenar', icono: 'bi bi-mortarboard', n: null },
                { clave: 'sugerencias', etiqueta: 'Sugerencias', icono: 'bi bi-lightbulb', n: r.sugerencias ?? null, aviso: true },
            ];
        },
    },
    mounted() {
        this.cargar();
        window.addEventListener('hashchange', this.alCambiarHash);
    },
    beforeUnmount() {
        window.removeEventListener('hashchange', this.alCambiarHash);
    },
    methods: {
        leerHash() {
            const [tab, cual] = window.location.hash.replace('#', '').split('/');
            return {
                tab: TABS.includes(tab) ? tab : 'padre',
                hija: tab === 'hijas' && cual ? Number(cual) : null,
                modulo: tab === 'modulos' && cual ? decodeURIComponent(cual) : '',
            };
        },
        alCambiarHash() {
            const { tab, hija } = this.leerHash();
            if (tab !== this.tab) this.irA(tab, false);
            if (hija) this.abrirHija(hija);
        },
        irA(tab, escribirHash = true) {
            this.tab = tab;
            this.visitadas[tab] = true;
            if (escribirHash) history.replaceState(null, '', `#${tab}`);
        },
        teclaTabs(e) {
            const i = TABS.indexOf(this.tab);
            const siguiente = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: TABS.length - 1 }[e.key];
            if (siguiente === undefined) return;
            e.preventDefault();
            const tab = TABS[(siguiente + TABS.length) % TABS.length];
            this.irA(tab);
            this.$nextTick(() => document.getElementById(`bc-tab-${tab}`)?.focus());
        },
        abrirHija(id) {
            this.hijaInicial = id;
            this.irA('hijas');
            history.replaceState(null, '', `#hijas/${id}`);
            this.$nextTick(() => this.$refs.hijas?.[0]?.seleccionar?.(id));
        },
        hijasEn(nivel) {
            return (this.hijas?.hijas ?? []).filter(h => h.nivel === nivel)
                .sort((a, b) => Number(b.activa) - Number(a.activa) || a.nombre.localeCompare(b.nombre));
        },
        async cargar() {
            this.errorCarga = '';
            try {
                const [d] = await Promise.all([api.get('/ia/conocimiento/datos'), this.cargarHijas()]);
                this.datos = d.data;
            } catch (e) {
                this.errorCarga = errorDe(e, 'No se pudo cargar la base de conocimiento.');
            } finally {
                this.cargando = false;
            }
        },
        /** Cambió una hija (y con ella, qué módulos consulta): también lo que dice la pestaña Módulos. */
        async alCambiarHijas() {
            await this.cargarHijas();
            this.$refs.modulos?.[0]?.cargar?.();
        },
        async cargarHijas() {
            const h = await api.get('/ia/conocimiento/hijas');
            this.hijas = h.data;
            if (this.datos) this.datos.resumen.hijas = h.data.hijas.length;
        },
        nivelIndice,
    },
};
</script>

<style scoped>
.bc { container: bc / inline-size; }
.bc-panel:focus-visible { outline: none; }

/* Escalera de niveles: el peldaño de la derecha es el más delicado. */
.bc-escalera {
    display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1px; margin-bottom: 20px;
    background: var(--cp-borde); border: 1px solid var(--cp-borde); border-radius: 12px; overflow: hidden; box-shadow: var(--cp-sombra);
}
.bc-peldano { position: relative; padding: 14px 16px 14px; background: var(--cp-superficie); min-width: 0; }
.bc-peldano::before { content: ""; position: absolute; inset: 0 0 auto 0; height: 3px; }
.bc-peldano--publico::before { background: var(--ik-n1); }
.bc-peldano--clientes::before { background: var(--ik-n2); }
.bc-peldano--interno::before { background: var(--ik-n3); }
.bc-peldano--confidencial::before { background: var(--ik-n4); }
.bc-peldano-cabeza { display: flex; align-items: center; gap: 8px; }
.bc-peldano-nombre { font-weight: 600; font-size: 14px; }
.bc-peldano-fichas { margin-left: auto; font-size: 12.5px; color: var(--cp-tenue); }
.bc-peldano-ayuda { margin: 6px 0 10px; font-size: 12.5px; color: var(--cp-tenue); line-height: 1.45; min-height: 36px; }
.bc-peldano-hijas { display: flex; flex-wrap: wrap; gap: 5px; align-items: center; }
.bc-hija-chip {
    border: 1px solid var(--cp-borde); background: var(--cp-cabecera); color: var(--cp-tinta); font: inherit; font-size: 12px; font-weight: 500;
    padding: 2px 8px; border-radius: 999px; cursor: pointer; white-space: nowrap; max-width: 100%; overflow: hidden; text-overflow: ellipsis;
}
.bc-hija-chip:hover { border-color: var(--cp-acento); color: var(--cp-acento); }
.bc-hija-chip--apagada { color: var(--cp-tenue); text-decoration: line-through; text-decoration-color: var(--cp-borde-campo); }

@container bc (max-width: 900px) {
    .bc-escalera { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@container bc (max-width: 520px) {
    .bc-escalera { grid-template-columns: 1fr; }
    .bc-peldano-ayuda { min-height: 0; }
}
</style>
