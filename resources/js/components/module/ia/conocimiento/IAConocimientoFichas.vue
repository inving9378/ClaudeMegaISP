<template>
    <div class="bf">
        <section class="ik-panel">
            <div class="ik-panel-cabeza">
                <div>
                    <h2 class="ik-panel-titulo">Conocimiento</h2>
                    <p class="ik-chico ik-tenue bf-quieta">Cada ficha es una idea. A cada mensaje solo van las fichas que tienen que ver con la pregunta, más las marcadas «siempre».</p>
                </div>
                <button v-if="puedeEditar" type="button" class="ik-boton ik-boton--primario" @click="nueva"><i class="bi bi-plus-lg" aria-hidden="true"></i>Agregar ficha</button>
            </div>

            <div class="bf-filtros">
                <label class="ik-buscar">
                    <span class="ik-sr">Buscar</span>
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input v-model="filtros.q" class="ik-campo" type="search" placeholder="Buscar fichas" @input="buscarLuego">
                </label>
                <div class="ik-segmentos" role="group" aria-label="Nivel">
                    <button type="button" class="ik-segmento" :aria-pressed="filtros.nivel === '' ? 'true' : 'false'" @click="ponerNivel('')">
                        Todos <span class="ik-segmento-n">{{ totalFichas }}</span>
                    </button>
                    <button v-for="n in nivelesConConteo" :key="n.clave" type="button" class="ik-segmento" :aria-pressed="filtros.nivel === n.clave ? 'true' : 'false'" @click="ponerNivel(n.clave)">
                        {{ n.etiqueta }} <span class="ik-segmento-n">{{ n.fichas }}</span>
                    </button>
                </div>
                <label class="bf-filtro">
                    <span class="ik-sr">Tema</span>
                    <select v-model="filtros.tema" class="ik-campo" @change="recargar(1)">
                        <option value="">Todos los temas</option>
                        <option v-for="t in datos.temas" :key="t.tema" :value="t.tema">{{ t.tema }} ({{ t.total }})</option>
                    </select>
                </label>
                <label class="bf-filtro">
                    <span class="ik-sr">De dónde salió</span>
                    <select v-model="filtros.origen" class="ik-campo" @change="recargar(1)">
                        <option value="">De cualquier origen</option>
                        <option v-for="(etiqueta, clave) in datos.origenes" :key="clave" :value="clave">{{ etiqueta }}</option>
                    </select>
                </label>
                <label class="ik-check bf-quitadas">
                    <input v-model="filtros.borradas" type="checkbox" @change="recargar(1)">
                    <span>Ver las quitadas</span>
                </label>
            </div>

            <div v-if="cargando && !fichas.length" class="ik-cargando" aria-busy="true"><span></span><span></span><span></span><span></span><span></span></div>
            <div v-else-if="error" class="bf-relleno">
                <div class="ik-aviso ik-aviso--alerta" role="alert"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><p>{{ error }} <button type="button" class="ik-enlace" @click="recargar(pagina.actual)">Reintentar</button></p></div>
            </div>
            <div v-else-if="!fichas.length" class="ik-vacio">
                <i class="bi bi-journal" aria-hidden="true"></i>
                <strong>{{ hayFiltros ? 'Nada con esos filtros' : 'Todavía no hay fichas' }}</strong>
                <p>{{ hayFiltros ? 'Prueba con otras palabras o quita algún filtro.' : 'Agrega una a mano o usa Entrenar para sacarlas de un documento.' }}</p>
                <button v-if="hayFiltros" type="button" class="ik-boton" @click="limpiar">Quitar filtros</button>
            </div>
            <table v-else class="bf-tabla" :aria-busy="cargando ? 'true' : 'false'">
                <thead>
                    <tr><th scope="col">Ficha</th><th scope="col">Nivel</th><th scope="col">De dónde salió</th><th scope="col">Actualizada</th><th scope="col"><span class="ik-sr">Acciones</span></th></tr>
                </thead>
                <tbody>
                    <tr v-for="f in fichas" :key="f.id" :class="{ 'bf-fila--apagada': !f.activo || f.borrada }">
                        <td class="bf-ficha">
                            <button type="button" class="bf-titulo" @click="abrir(f)">
                                <i v-if="f.siempre" class="bi bi-pin-angle-fill bf-pin" title="Va en todos los mensajes" aria-label="Va en todos los mensajes"></i>{{ f.titulo }}
                            </button>
                            <span class="bf-extracto">{{ sinMarcas(f.contenido) }}</span>
                            <span class="bf-meta">
                                <span class="bf-tema">{{ f.tema }}</span>
                                <span v-if="f.borrada" class="ik-pill ik-pill--alerta">Quitada</span>
                                <span v-else-if="!f.activo" class="ik-pill">Apagada</span>
                            </span>
                        </td>
                        <td data-titulo="Nivel"><span class="ik-pill ik-nivel" :class="`ik-nivel--${f.nivel}`">{{ nivelEtiqueta(f.nivel) }}</span></td>
                        <td data-titulo="Origen" class="bf-origen">
                            <span>{{ datos.origenes[f.origen] || f.origen }}</span>
                            <span v-if="f.fuente" class="ik-chico ik-tenue bf-fuente" :title="f.fuente">{{ f.fuente }}</span>
                        </td>
                        <td data-titulo="Actualizada" class="ik-num ik-tenue">{{ fecha(f.actualizada) }}<span class="bf-version"> · v{{ f.version }}</span></td>
                        <td class="bf-acciones">
                            <button type="button" class="ik-icono" :aria-label="`Historial de ${f.titulo}`" title="Historial de cambios" @click="verVersiones(f)"><i class="bi bi-clock-history" aria-hidden="true"></i></button>
                            <button v-if="puedeEditar && !f.borrada" type="button" class="ik-icono ik-icono--peligro" :aria-label="`Quitar ${f.titulo}`" title="Quitar" @click="quitar(f)"><i class="bi bi-trash3" aria-hidden="true"></i></button>
                        </td>
                    </tr>
                </tbody>
            </table>

            <div v-if="pagina.total > 0" class="ik-paginacion">
                <span class="ik-num">{{ pagina.desde }}–{{ pagina.hasta }} de {{ pagina.total.toLocaleString('es-MX') }}</span>
                <div class="ik-paginacion-botones">
                    <button type="button" class="ik-boton ik-boton--chico" :disabled="pagina.actual <= 1 || cargando" @click="recargar(pagina.actual - 1)"><i class="bi bi-chevron-left" aria-hidden="true"></i>Anterior</button>
                    <button type="button" class="ik-boton ik-boton--chico" :disabled="pagina.actual >= pagina.ultima || cargando" @click="recargar(pagina.actual + 1)">Siguiente<i class="bi bi-chevron-right" aria-hidden="true"></i></button>
                </div>
            </div>
        </section>

        <!-- Editor -->
        <campanas-dialogo :abierto="!!editor" variante="cajon" :oscuro="oscuro" :titulo="editor && editor.id ? (puedeEditar && !editor.borrada ? 'Editar ficha' : 'Ficha') : 'Nueva ficha'"
                          :descripcion="editor && editor.id ? `${datos.origenes[editor.origen] || editor.origen}${editor.fuente ? ' · ' + editor.fuente : ''} · versión ${editor.version}` : 'Lo que escribas aquí lo van a saber las IAs que llegan a su nivel.'"
                          @cerrar="cerrarEditor">
            <form v-if="editor" id="bf-form" class="ik-dialogo" @submit.prevent="guardar">
                <div v-if="editor.origen === 'documentacion' && puedeEditar" class="ik-aviso bf-aviso">
                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                    <p>Viene de las guías de JARVIS y se actualiza sola. Si la editas, pasa a «Agregada a mano» y ya no se actualiza.</p>
                </div>
                <div class="ik-par">
                    <div class="ik-grupo">
                        <label class="ik-etiqueta" for="bf-tema">Tema</label>
                        <input id="bf-tema" v-model.trim="editor.tema" class="ik-campo" list="bf-temas" maxlength="80" required :readonly="soloLectura" data-autofoco>
                        <datalist id="bf-temas"><option v-for="t in datos.temas" :key="t.tema" :value="t.tema"></option></datalist>
                    </div>
                    <div class="ik-grupo">
                        <label class="ik-etiqueta" for="bf-titulo">Título</label>
                        <input id="bf-titulo" v-model.trim="editor.titulo" class="ik-campo" maxlength="190" required :readonly="soloLectura">
                    </div>
                </div>
                <div class="ik-grupo">
                    <label class="ik-etiqueta" for="bf-contenido">Contenido</label>
                    <textarea id="bf-contenido" v-model="editor.contenido" class="ik-campo bf-contenido" rows="14" required :readonly="soloLectura"></textarea>
                    <p class="ik-ayuda ik-num">{{ (editor.contenido || '').length.toLocaleString('es-MX') }} caracteres. Claro y completo, como se lo explicarías a alguien nuevo.</p>
                </div>
                <fieldset class="ik-grupo bf-niveles">
                    <legend class="ik-etiqueta">Quién lo puede saber</legend>
                    <label v-for="(n, i) in NIVELES" :key="n.clave" class="bf-nivel" :class="{ 'bf-nivel--activo': editor.nivel === n.clave }">
                        <input v-model="editor.nivel" type="radio" name="bf-nivel" :value="n.clave" :disabled="soloLectura">
                        <span class="ik-escalera" aria-hidden="true"><span v-for="k in 4" :key="k" :class="{ 'ik-ve': k <= i + 1 }"></span></span>
                        <span><strong>{{ n.etiqueta }}</strong><small>{{ n.ayuda }}</small></span>
                    </label>
                </fieldset>
                <div class="ik-grupo">
                    <label class="ik-etiqueta" for="bf-palabras">Palabras para encontrarla <span class="ik-opcional">(opcional)</span></label>
                    <input id="bf-palabras" v-model.trim="editor.palabras" class="ik-campo" maxlength="500" placeholder="recibo, comprobante, transferencia" :readonly="soloLectura">
                    <p class="ik-ayuda">Otras formas en que la gente pregunta por esto.</p>
                </div>
                <div class="bf-switches">
                    <label class="ik-switch">
                        <input v-model="editor.activo" type="checkbox" :disabled="soloLectura">
                        <span class="ik-switch-pista" aria-hidden="true"></span>
                        <span class="ik-switch-texto">Activa<small>Apagada, ninguna IA la usa.</small></span>
                    </label>
                    <label class="ik-switch">
                        <input v-model="editor.siempre" type="checkbox" :disabled="soloLectura">
                        <span class="ik-switch-pista" aria-hidden="true"></span>
                        <span class="ik-switch-texto">Siempre<small>Va en todos los mensajes, se pregunte lo que se pregunte. Úsalo poco.</small></span>
                    </label>
                </div>
            </form>
            <template #pie>
                <button v-if="editor && editor.id" type="button" class="ik-boton bf-pie-izq" @click="verVersiones(editor)"><i class="bi bi-clock-history" aria-hidden="true"></i>Historial</button>
                <button type="button" class="ik-boton" @click="cerrarEditor">{{ soloLectura ? 'Cerrar' : 'Cancelar' }}</button>
                <button v-if="!soloLectura" type="submit" form="bf-form" class="ik-boton ik-boton--primario" :disabled="guardando">
                    <i v-if="guardando" class="bi bi-arrow-repeat ik-girando" aria-hidden="true"></i>{{ editor && editor.id ? 'Guardar cambios' : 'Agregar ficha' }}
                </button>
            </template>
        </campanas-dialogo>

        <!-- Historial de versiones -->
        <campanas-dialogo :abierto="!!versiones" variante="cajon" :oscuro="oscuro" :titulo="versiones ? `Historial de «${versiones.ficha.titulo}»` : ''"
                          descripcion="Cada cambio guarda una copia. Puedes regresar a cualquiera; eso también queda en el historial." @cerrar="versiones = null">
            <div v-if="versiones" class="ik-dialogo">
                <div v-if="versiones.cargando" class="ik-cargando"><span></span><span></span><span></span></div>
                <ol v-else class="bf-versiones">
                    <li v-for="(v, i) in versiones.lista" :key="v.version + '-' + i" class="bf-version-item">
                        <div class="bf-version-cabeza">
                            <span class="ik-pill" :class="{ 'ik-pill--alerta': v.accion === 'borrada', 'ik-pill--ok': v.accion === 'restaurada', 'ik-pill--acento': v.accion === 'creada' }">{{ ACCIONES[v.accion] || v.accion }}</span>
                            <span class="ik-fuerte ik-num">v{{ v.version }}</span>
                            <span class="ik-tenue ik-chico">{{ v.por }} · {{ fecha(v.fecha) }} {{ hora(v.fecha) }}</span>
                            <button v-if="puedeEditar && puedeRegresar(v, i)" type="button" class="ik-boton ik-boton--chico bf-regresar" :disabled="restaurando" @click="restaurar(v)">
                                Regresar a esta
                            </button>
                        </div>
                        <details class="bf-version-detalle">
                            <summary>{{ v.titulo }} <span class="ik-pill ik-nivel" :class="`ik-nivel--${v.nivel}`">{{ nivelEtiqueta(v.nivel) }}</span></summary>
                            <pre class="ik-caja-texto">{{ v.contenido }}</pre>
                        </details>
                    </li>
                </ol>
            </div>
        </campanas-dialogo>
    </div>
</template>

<script>
import Swal from 'sweetalert2';
import { message } from '../../../../helpers/toastMsg.js';
import CampanasDialogo from '../../cobranza/CampanasDialogo.vue';
import { api, errorDe, fecha, hora, NIVELES, nivelEtiqueta } from './api.js';

const ACCIONES = { creada: 'Creada', editada: 'Editada', borrada: 'Quitada', restaurada: 'Regresada' };
const vacia = () => ({ id: null, tema: '', titulo: '', contenido: '', palabras: '', nivel: 'clientes', activo: true, siempre: false });

export default {
    name: 'IAConocimientoFichas',
    components: { CampanasDialogo },
    props: {
        datos: { type: Object, required: true },
        puedeEditar: { type: Boolean, default: false },
        oscuro: { type: Boolean, default: false },
    },
    emits: ['cambio'],
    setup() {
        return { NIVELES, ACCIONES };
    },
    data() {
        return {
            filtros: { q: '', nivel: '', tema: '', origen: '', borradas: false },
            fichas: [],
            pagina: { actual: 1, ultima: 1, total: 0, desde: 0, hasta: 0 },
            cargando: false,
            error: '',
            editor: null,
            original: '',
            guardando: false,
            versiones: null,
            restaurando: false,
            temporizador: null,
        };
    },
    computed: {
        nivelesConConteo() {
            const porClave = Object.fromEntries((this.datos.niveles ?? []).map(n => [n.clave, n.fichas]));
            return NIVELES.map(n => ({ ...n, fichas: porClave[n.clave] ?? 0 }));
        },
        totalFichas() {
            return (this.datos.niveles ?? []).reduce((s, n) => s + n.fichas, 0);
        },
        hayFiltros() {
            return !!(this.filtros.q || this.filtros.nivel || this.filtros.tema || this.filtros.origen || this.filtros.borradas);
        },
        soloLectura() {
            return !this.puedeEditar || !!this.editor?.borrada;
        },
    },
    mounted() {
        this.recargar(1);
    },
    methods: {
        fecha, hora, nivelEtiqueta,
        // Las guías vienen en markdown: en la lista solo el texto.
        sinMarcas(t) {
            return String(t || '')
                .replace(/\[([^\]]+)\]\([^)]*\)/g, '$1')
                .replace(/^#{1,6}\s+/gm, '')
                .replace(/\*\*|__|`/g, '')
                .replace(/^\s*[-*]\s+/gm, '· ');
        },
        buscarLuego() {
            clearTimeout(this.temporizador);
            this.temporizador = setTimeout(() => this.recargar(1), 300);
        },
        ponerNivel(n) {
            this.filtros.nivel = n;
            this.recargar(1);
        },
        limpiar() {
            this.filtros = { q: '', nivel: '', tema: '', origen: '', borradas: false };
            this.recargar(1);
        },
        async recargar(p = 1) {
            this.cargando = true;
            this.error = '';
            try {
                const r = await api.get('/ia/conocimiento/fichas', { ...this.filtros, borradas: this.filtros.borradas ? 1 : '', page: p, por_pagina: 25 });
                this.fichas = r.data;
                this.pagina = { actual: r.current_page, ultima: r.last_page, total: r.total, desde: r.from ?? 0, hasta: r.to ?? 0 };
            } catch (e) {
                this.error = errorDe(e, 'No se pudieron cargar las fichas.');
            } finally {
                this.cargando = false;
            }
        },
        nueva() {
            this.editor = vacia();
            this.original = JSON.stringify(this.editor);
        },
        abrir(f) {
            this.editor = { ...f, palabras: f.palabras || '' };
            this.original = JSON.stringify(this.editor);
        },
        async cerrarEditor() {
            if (this.editor && !this.soloLectura && JSON.stringify(this.editor) !== this.original) {
                const r = await Swal.fire({
                    icon: 'question', title: '¿Salir sin guardar?', text: 'Los cambios de esta ficha se pierden.',
                    showCancelButton: true, confirmButtonText: 'Salir sin guardar', cancelButtonText: 'Seguir editando', reverseButtons: true, focusCancel: true,
                });
                if (!r.isConfirmed) return;
            }
            this.editor = null;
        },
        async guardar() {
            this.guardando = true;
            const f = this.editor;
            try {
                const r = await api.post(f.id ? `/ia/conocimiento/fichas/${f.id}` : '/ia/conocimiento/fichas', {
                    tema: f.tema, titulo: f.titulo, contenido: f.contenido, palabras: f.palabras || null, nivel: f.nivel, activo: !!f.activo, siempre: !!f.siempre,
                });
                message(r.message);
                this.editor = null;
                await this.recargar(f.id ? this.pagina.actual : 1);
                this.$emit('cambio');
            } catch (e) {
                message(errorDe(e, 'No se pudo guardar la ficha.'), 'error');
            } finally {
                this.guardando = false;
            }
        },
        async quitar(f) {
            const r = await Swal.fire({
                icon: 'warning', title: `¿Quitar «${f.titulo}»?`, text: 'Ninguna IA la va a usar. Se puede regresar desde su historial.',
                showCancelButton: true, confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', confirmButtonColor: '#b42318', reverseButtons: true, focusCancel: true,
            });
            if (!r.isConfirmed) return;
            try {
                const res = await api.borrar(`/ia/conocimiento/fichas/${f.id}`);
                message(res.message);
                await this.recargar(this.pagina.actual);
                this.$emit('cambio');
            } catch (e) {
                message(errorDe(e, 'No se pudo quitar la ficha.'), 'error');
            }
        },
        async verVersiones(f) {
            this.versiones = { ficha: f, lista: [], cargando: true };
            try {
                const r = await api.get(`/ia/conocimiento/fichas/${f.id}/versiones`);
                this.versiones = { ficha: r.data.ficha, lista: r.data.versiones, cargando: false };
            } catch (e) {
                this.versiones = null;
                message(errorDe(e, 'No se pudo cargar el historial.'), 'error');
            }
        },
        // La de arriba es como está hoy (salvo que la quitaron: entonces se puede regresar).
        puedeRegresar(v, i) {
            if (v.accion === 'borrada') return false;
            return i > 0 || this.versiones.ficha.borrada;
        },
        async restaurar(v) {
            this.restaurando = true;
            try {
                const r = await api.post(`/ia/conocimiento/fichas/${this.versiones.ficha.id}/restaurar/${v.version}`);
                message(r.message);
                this.editor = null;
                await this.verVersiones(r.data);
                await this.recargar(this.pagina.actual);
                this.$emit('cambio');
            } catch (e) {
                message(errorDe(e, 'No se pudo regresar a esa versión.'), 'error');
            } finally {
                this.restaurando = false;
            }
        },
    },
};
</script>

<style scoped>
.bf { container: bf / inline-size; }
.bf-quieta { margin: 2px 0 0; max-width: 80ch; }
.bf-filtros { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 12px 18px; border-bottom: 1px solid var(--cp-borde); }
.bf-filtro { margin: 0; flex: 0 1 200px; }
.bf-quitadas { margin-left: auto; font-size: 13px; color: var(--cp-tenue); }
.bf-relleno { padding: 18px; }

.bf-tabla { width: 100%; border-collapse: collapse; }
.bf-tabla th {
    text-align: left; font-size: 12px; font-weight: 600; color: var(--cp-tenue); padding: 9px 14px; background: var(--cp-cabecera);
    border-bottom: 1px solid var(--cp-borde); white-space: nowrap;
}
.bf-tabla td { padding: 12px 14px; border-bottom: 1px solid var(--cp-borde); vertical-align: top; }
.bf-tabla tbody tr:last-child td { border-bottom: 0; }
.bf-tabla tbody tr:hover { background: var(--cp-hover); }
.bf-tabla th:first-child, .bf-tabla td:first-child { padding-left: 18px; }
.bf-ficha { width: 52%; min-width: 0; }
.bf-titulo {
    display: inline; border: 0; background: none; padding: 0; font: inherit; font-weight: 600; color: var(--cp-tinta); text-align: left; cursor: pointer;
}
.bf-titulo:hover { color: var(--cp-acento); text-decoration: underline; text-underline-offset: 3px; }
.bf-pin { color: var(--cp-acento); margin-right: 5px; font-size: 12px; }
.bf-extracto {
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
    margin-top: 3px; font-size: 12.5px; color: var(--cp-tenue); line-height: 1.45; white-space: pre-line; max-width: 80ch;
}
.bf-meta { display: flex; gap: 6px; align-items: center; margin-top: 6px; flex-wrap: wrap; }
.bf-tema { font-size: 12px; font-weight: 500; color: var(--cp-tinta); padding: 1px 7px; border-radius: 6px; background: var(--cp-cabecera); border: 1px solid var(--cp-borde); }
.bf-fila--apagada .bf-titulo, .bf-fila--apagada .bf-extracto { opacity: .6; }
.bf-origen { max-width: 220px; }
.bf-origen > span { display: block; }
.bf-fuente { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.bf-version { color: var(--cp-tenue); }
.bf-acciones { text-align: right; white-space: nowrap; padding-right: 14px !important; }

/* Editor */
.bf-aviso { margin-bottom: 16px; }
.bf-contenido { min-height: 260px; }
.bf-niveles { border: 0; padding: 0; margin: 0 0 16px; min-width: 0; }
.bf-niveles legend { float: left; width: 100%; }
.bf-nivel {
    display: flex; gap: 10px; align-items: flex-start; padding: 9px 12px; margin-bottom: 6px; border-radius: 9px; cursor: pointer;
    border: 1px solid var(--cp-borde); transition: border-color .15s, background .15s; clear: both;
}
.bf-nivel:hover { border-color: var(--cp-borde-campo); }
.bf-nivel input { margin-top: 3px; accent-color: var(--cp-acento); }
.bf-nivel .ik-escalera { margin-top: 2px; }
.bf-nivel strong { display: block; font-size: 13px; }
.bf-nivel small { display: block; color: var(--cp-tenue); font-size: 12.5px; line-height: 1.4; }
.bf-nivel--activo { border-color: var(--cp-acento); background: var(--cp-acento-suave); }
.bf-switches { display: grid; gap: 14px; }
.bf-pie-izq { margin-right: auto; }

/* Historial */
.bf-versiones { list-style: none; margin: 0; padding: 0; }
.bf-version-item { padding: 12px 0; border-bottom: 1px solid var(--cp-borde); }
.bf-version-item:first-child { padding-top: 0; }
.bf-version-cabeza { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.bf-regresar { margin-left: auto; }
.bf-version-detalle { margin-top: 8px; }
.bf-version-detalle summary { cursor: pointer; font-weight: 500; display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.bf-version-detalle pre { margin-top: 8px; max-height: 300px; }

/* Con poco espacio, cada ficha es un bloque. */
@container bf (max-width: 760px) {
    .bf-tabla thead { display: none; }
    .bf-tabla, .bf-tabla tbody, .bf-tabla tr, .bf-tabla td { display: block; width: 100%; }
    .bf-tabla tr { position: relative; padding: 12px 18px; border-bottom: 1px solid var(--cp-borde); }
    .bf-tabla td { border: 0; padding: 0 !important; }
    .bf-tabla td + td { margin-top: 6px; }
    .bf-tabla td[data-titulo]::before { content: attr(data-titulo) ": "; color: var(--cp-tenue); font-size: 12px; }
    .bf-origen > span { display: inline; }
    .bf-origen .bf-fuente { display: none; }
    .bf-acciones { position: absolute; top: 8px; right: 8px; width: auto !important; }
    .bf-ficha { padding-right: 76px !important; }
    .bf-quitadas { margin-left: 0; }
}
</style>
