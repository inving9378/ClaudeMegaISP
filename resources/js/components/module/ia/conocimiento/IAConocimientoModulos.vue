<template>
    <div class="bm">
        <div v-if="!elegir" class="ik-aviso bm-intro" role="note">
            <i class="bi bi-boxes" aria-hidden="true"></i>
            <p>Los registros de los módulos también son conocimiento. Todos los módulos instalados están en la base: aquí se dice qué tan delicado es cada uno y qué IAs lo consultan. Lo leen en vivo al contestar, sin copiarlo a fichas.</p>
        </div>

        <div v-if="error" class="ik-aviso ik-aviso--alerta" role="alert">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            <p>{{ error }} <button type="button" class="ik-enlace" @click="cargar">Reintentar</button></p>
        </div>

        <div v-if="cargando && !info" class="ik-panel ik-cargando" aria-busy="true" aria-label="Cargando"><span></span><span></span><span></span><span></span></div>

        <section v-else-if="info" class="ik-panel">
            <div class="ik-panel-cabeza">
                <template v-if="elegir">
                    <div class="bm-elegir">
                        <label class="ik-etiqueta" for="bm-elegir">Módulo</label>
                        <select id="bm-elegir" v-model="abierto" class="ik-campo" @change="alElegir">
                            <option value="">Elige el módulo que le vas a enseñar…</option>
                            <option v-for="m in info.modulos" :key="m.slug" :value="m.slug">{{ m.nombre }}{{ m.incluido ? '' : ' (fuera de la base)' }}</option>
                        </select>
                    </div>
                </template>
                <template v-else>
                    <h2 class="ik-panel-titulo">Módulos del sistema <span class="ik-tenue ik-num">{{ info.modulos.length }}</span></h2>
                    <div class="bm-filtros">
                        <div class="ik-segmentos" role="group" aria-label="Filtrar por nivel">
                            <button v-for="s in segmentos" :key="s.clave" type="button" class="ik-segmento" :aria-pressed="filtro === s.clave ? 'true' : 'false'" @click="filtro = s.clave">
                                {{ s.etiqueta }} <span class="ik-segmento-n">{{ s.n }}</span>
                            </button>
                        </div>
                        <label class="ik-buscar">
                            <i class="bi bi-search" aria-hidden="true"></i>
                            <input v-model.trim="buscar" class="ik-campo" type="search" placeholder="Buscar módulo" aria-label="Buscar módulo">
                        </label>
                    </div>
                </template>
            </div>

            <p v-if="elegir && !abierto" class="ik-panel-cuerpo ik-chico ik-tenue bm-quieta">
                Al elegirlo ves lo que la IA lee de él, quién lo puede saber y qué IAs lo consultan, y puedes escribir lo que el equipo quiere que la IA sepa de ese módulo.
            </p>

            <ul v-if="visibles.length" class="bm-lista">
                <li v-for="m in visibles" :key="m.slug" class="bm-fila" :class="{ 'bm-fila--fuera': !m.incluido, 'bm-fila--abierta': abierto === m.slug }">
                    <button v-if="!elegir" type="button" class="bm-resumen" :aria-expanded="abierto === m.slug ? 'true' : 'false'" :aria-controls="`bm-det-${m.id}`" @click="abrir(m)">
                        <span class="bm-nombre">
                            <strong>{{ m.nombre }}</strong>
                            <span class="ik-chico ik-tenue bm-slug">{{ m.slug }}</span>
                        </span>
                        <span class="bm-marcas">
                            <span class="ik-pill ik-nivel" :class="`ik-nivel--${m.nivel}`">{{ nivelEtiqueta(m.nivel) }}</span>
                            <span v-if="!m.incluido" class="ik-pill">Fuera de la base</span>
                            <span v-if="m.lectura" class="ik-pill ik-pill--acento" title="Las IAs que hablan con clientes también lo leen"><i class="bi bi-broadcast" aria-hidden="true"></i>Lectura para clientes</span>
                        </span>
                        <span class="bm-quienes ik-chico" :class="{ 'ik-tenue': !m.hijas.length }">{{ quienes(m) }}</span>
                        <i class="bi bi-chevron-down bm-flecha" aria-hidden="true"></i>
                    </button>

                    <div v-if="abierto === m.slug && f" :id="`bm-det-${m.id}`" class="bm-detalle">
                        <div class="ik-par">
                            <div class="ik-grupo">
                                <label class="ik-etiqueta" :for="`bm-nivel-${m.id}`">Quién lo puede saber</label>
                                <select :id="`bm-nivel-${m.id}`" v-model="f.nivel" class="ik-campo" :disabled="!puedeEditar">
                                    <option v-for="n in NIVELES" :key="n.clave" :value="n.clave">{{ n.etiqueta }} — {{ n.ayuda }}</option>
                                </select>
                                <p class="ik-ayuda">Una IA solo lo consulta si su nivel llega hasta aquí, aunque se lo marquen.</p>
                            </div>
                            <div class="ik-grupo">
                                <span class="ik-etiqueta">En la base</span>
                                <label class="ik-switch">
                                    <input v-model="f.incluido" type="checkbox" :disabled="!puedeEditar">
                                    <span class="ik-switch-pista" aria-hidden="true"></span>
                                    <span class="ik-switch-texto">{{ f.incluido ? 'Incluido' : 'Fuera de la base' }}
                                        <small>{{ f.incluido ? 'Lo consultan las IAs que lo tienen marcado.' : 'No lo consulta ninguna IA.' }}</small></span>
                                </label>
                            </div>
                        </div>

                        <div v-if="avisoJarvis" class="ik-aviso ik-aviso--aviso bm-aviso" role="status">
                            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                            <p>Así JARVIS deja de hacer consultas libres a la base de datos (no se pueden separar por módulo). Sigue usando las pantallas de los demás módulos.</p>
                        </div>

                        <div class="ik-grupo">
                            <label class="ik-etiqueta" :for="`bm-notas-${m.id}`">Lo que la IA debe saber de este módulo <span class="ik-opcional">(opcional)</span></label>
                            <textarea :id="`bm-notas-${m.id}`" v-model="f.notas" class="ik-campo bm-notas" rows="3" maxlength="4000" :disabled="!puedeEditar"
                                      placeholder="Por ejemplo: «La instalación es gratis en diciembre» o «Los reportes se atienden en 24 a 48 horas»."></textarea>
                            <p class="ik-ayuda">Le llega junto con lo que lee del módulo, a las IAs que lo consultan.</p>
                        </div>

                        <fieldset class="ik-grupo bm-hijas">
                            <legend class="ik-etiqueta">Qué IAs lo consultan</legend>
                            <p v-if="!info.hijas.length" class="ik-chico ik-tenue">No hay IAs que conversen.</p>
                            <label v-for="h in info.hijas" :key="h.id" class="ik-check bm-hija" :class="{ 'bm-hija--no': motivo(m, h) }">
                                <input v-model="f.hijas" type="checkbox" :value="h.id" :disabled="!puedeHijas || !!bloqueo(m, h)">
                                <span>
                                    {{ h.nombre }}<span v-if="!h.activa" class="ik-tenue"> (apagada)</span>
                                    <small class="bm-hija-nota">{{ motivo(m, h) || detalleHija(h) }}</small>
                                </span>
                            </label>
                        </fieldset>

                        <div class="ik-grupo">
                            <span class="ik-etiqueta">Lo que lee la IA</span>
                            <template v-if="m.lectura">
                                <p class="bm-lectura"><strong>{{ m.lectura.titulo }}.</strong> {{ m.lectura.descripcion }}</p>
                                <button type="button" class="ik-boton ik-boton--chico" :disabled="vista.cargando" @click="verQueLee(m)">
                                    <i :class="vista.cargando ? 'bi bi-arrow-repeat ik-girando' : 'bi bi-eye'" aria-hidden="true"></i>Ver qué lee ahora
                                </button>
                                <div v-if="vista.texto !== null" class="bm-vista">
                                    <p v-if="vista.porCliente" class="ik-ayuda">Es por cliente: lo que recibe cuando no sabe con quién habla (aquí no se muestra ninguna cuenta).</p>
                                    <pre v-if="vista.texto" class="ik-caja-texto">{{ vista.texto }}</pre>
                                    <p v-else class="ik-chico ik-tenue">Sin cliente no lee nada de este módulo.</p>
                                </div>
                            </template>
                            <p v-else class="ik-chico ik-tenue bm-lectura">JARVIS lo consulta por las pantallas del sistema, siempre con los permisos de quien le pregunta. Las IAs que hablan con clientes todavía no tienen lectura de este módulo.</p>
                        </div>

                        <div v-if="puedeEditar || puedeHijas" class="bm-pie">
                            <span class="ik-chico ik-tenue">{{ cambiado ? 'Tienes cambios sin guardar.' : (m.actualizado ? `Guardado ${cuando(m.actualizado)}.` : '') }}</span>
                            <button v-if="cambiado" type="button" class="ik-boton" @click="cargarForm(m)">Deshacer</button>
                            <button type="button" class="ik-boton ik-boton--primario" :disabled="!cambiado || guardando" @click="guardar(m)">
                                <i v-if="guardando" class="bi bi-arrow-repeat ik-girando" aria-hidden="true"></i>Guardar
                            </button>
                        </div>
                    </div>
                </li>
            </ul>
            <div v-else-if="!elegir" class="ik-vacio">
                <i class="bi bi-search" aria-hidden="true"></i>
                <strong>Ningún módulo con ese filtro</strong>
                <p><button type="button" class="ik-enlace" @click="filtro = 'todos'; buscar = ''">Ver todos</button></p>
            </div>
        </section>
    </div>
</template>

<script>
import Swal from 'sweetalert2';
import { message } from '../../../../helpers/toastMsg.js';
import { api, errorDe, NIVELES, nivelIndice, nivelEtiqueta, cuando } from './api.js';

const formDe = (m) => ({
    nivel: m.nivel,
    incluido: !!m.incluido,
    notas: m.notas || '',
    hijas: [...(m.marcado_por || [])].sort((a, b) => a - b),
});

// Asistente IA → Base de conocimiento → Módulos (corrección de Irving, 10-dic): los módulos del sistema
// como conocimiento. También se usa en Entrenar («Un módulo»), con `elegir`.
export default {
    name: 'IAConocimientoModulos',
    props: {
        puedeEditar: { type: Boolean, default: false },
        puedeHijas: { type: Boolean, default: false },
        oscuro: { type: Boolean, default: false },
        elegir: { type: Boolean, default: false },
        inicial: { type: String, default: '' },
    },
    emits: ['cambio'],
    setup() {
        return { NIVELES, nivelEtiqueta, cuando };
    },
    data() {
        return {
            info: null,
            cargando: true,
            error: '',
            filtro: 'todos',
            buscar: '',
            abierto: this.inicial || '',
            f: null,
            original: '',
            guardando: false,
            vista: { texto: null, porCliente: false, cargando: false },
        };
    },
    computed: {
        segmentos() {
            const ms = this.info?.modulos ?? [];
            return [
                { clave: 'todos', etiqueta: 'Todos', n: ms.length },
                ...NIVELES.map(n => ({ clave: n.clave, etiqueta: n.etiqueta, n: ms.filter(m => m.incluido && m.nivel === n.clave).length })),
                { clave: 'fuera', etiqueta: 'Fuera de la base', n: ms.filter(m => !m.incluido).length },
            ].filter(s => s.clave !== 'fuera' || s.n > 0 || this.filtro === 'fuera');
        },
        visibles() {
            const ms = this.info?.modulos ?? [];
            if (this.elegir) return ms.filter(m => m.slug === this.abierto);
            const q = this.buscar.toLowerCase();
            return ms.filter(m => (this.filtro === 'todos'
                || (this.filtro === 'fuera' ? !m.incluido : (m.incluido && m.nivel === this.filtro)))
                && (!q || m.nombre.toLowerCase().includes(q) || m.slug.includes(q)));
        },
        cambiado() {
            return !!this.f && JSON.stringify({ ...this.f, hijas: [...this.f.hijas].sort((a, b) => a - b) }) !== this.original;
        },
        /** Las que consultan todos los módulos (JARVIS): sacar uno les quita las consultas libres. */
        conTodos() {
            return (this.info?.hijas ?? []).filter(h => h.todos);
        },
        avisoJarvis() {
            if (!this.abiertoModulo || !this.f || !this.conTodos.length) return false;
            return !this.f.incluido || this.conTodos.some(h => !this.f.hijas.includes(h.id));
        },
        abiertoModulo() {
            return (this.info?.modulos ?? []).find(m => m.slug === this.abierto) || null;
        },
    },
    mounted() {
        this.cargar();
    },
    methods: {
        async cargar() {
            this.error = '';
            try {
                const r = await api.get('/ia/conocimiento/modulos');
                this.info = r.data;
                const m = this.abiertoModulo;
                if (m && !this.cambiado) this.cargarForm(m);
                if (m && !this.elegir) this.$nextTick(() => document.getElementById(`bm-det-${m.id}`)?.scrollIntoView({ block: 'nearest' }));
            } catch (e) {
                this.error = errorDe(e, 'No se pudieron cargar los módulos.');
            } finally {
                this.cargando = false;
            }
        },
        cargarForm(m) {
            this.f = formDe(m);
            this.original = JSON.stringify(this.f);
            this.vista = { texto: null, porCliente: false, cargando: false };
        },
        async seguroDeDejar() {
            if (!this.cambiado) return true;
            const r = await Swal.fire({
                icon: 'question', title: '¿Dejar los cambios sin guardar?', text: `Los cambios de «${this.abiertoModulo?.nombre}» se pierden.`,
                showCancelButton: true, confirmButtonText: 'Dejarlos', cancelButtonText: 'Seguir editando', reverseButtons: true, focusCancel: true,
            });
            return r.isConfirmed;
        },
        async abrir(m) {
            if (this.abierto === m.slug) {
                if (!(await this.seguroDeDejar())) return;
                this.abierto = '';
                this.f = null;
                history.replaceState(null, '', '#modulos');
                return;
            }
            if (!(await this.seguroDeDejar())) return;
            this.abierto = m.slug;
            this.cargarForm(m);
            history.replaceState(null, '', `#modulos/${m.slug}`);
        },
        alElegir() {
            const m = this.abiertoModulo;
            if (m) this.cargarForm(m); else this.f = null;
        },
        /** Por qué esta IA no lo consulta (aunque esté marcada), o ''. */
        motivo(m, h) {
            if (!this.f?.incluido) return 'Está fuera de la base.';
            if (nivelIndice(h.nivel) < nivelIndice(this.f.nivel)) return `Su nivel no alcanza: ve hasta ${nivelEtiqueta(h.nivel)}.`;
            if (h.externa && !m.lectura) return 'Habla con clientes y este módulo no tiene lectura para ellas.';
            return '';
        },
        /** Lo que impide marcarla o desmarcarla aquí. */
        bloqueo(m, h) {
            return h.externa && !m.lectura ? 'sin lectura' : '';
        },
        detalleHija(h) {
            return `${{ chat_interno: 'Con el personal', whatsapp: 'Por WhatsApp', voz: 'En llamadas' }[h.canal] ?? ''} · ve hasta ${nivelEtiqueta(h.nivel)}`;
        },
        quienes(m) {
            if (!m.incluido) return 'Ninguna IA';
            const nombres = (this.info?.hijas ?? []).filter(h => m.hijas.includes(h.id)).map(h => h.nombre);
            if (!nombres.length) return 'Ninguna IA';
            return nombres.length <= 3 ? nombres.join(', ') : `${nombres.slice(0, 2).join(', ')} y ${nombres.length - 2} más`;
        },
        async verQueLee(m) {
            this.vista.cargando = true;
            try {
                const r = await api.get(`/ia/conocimiento/modulos/${m.id}/vista-previa`);
                this.vista = { texto: r.data.texto || '', porCliente: !!r.data.por_cliente, cargando: false };
            } catch (e) {
                this.vista.cargando = false;
                message(errorDe(e, 'No se pudo leer el módulo.'), 'error');
            }
        },
        async guardar(m) {
            this.guardando = true;
            const antes = JSON.parse(this.original);
            const hijasCambiaron = JSON.stringify([...this.f.hijas].sort((a, b) => a - b)) !== JSON.stringify(antes.hijas);
            const datosCambiaron = this.f.nivel !== antes.nivel || this.f.incluido !== antes.incluido || this.f.notas !== antes.notas;
            try {
                let r = null;
                if (datosCambiaron && this.puedeEditar) {
                    r = await api.post(`/ia/conocimiento/modulos/${m.id}`, { nivel: this.f.nivel, incluido: this.f.incluido, notas: this.f.notas });
                }
                if (hijasCambiaron && this.puedeHijas) {
                    r = await api.post(`/ia/conocimiento/modulos/${m.id}/hijas`, { hijas: this.f.hijas });
                }
                if (r) message(r.message);
                this.original = JSON.stringify(this.f);
                await this.cargar();
                const nuevo = this.abiertoModulo;
                if (nuevo) this.cargarForm(nuevo);
                this.$emit('cambio');
            } catch (e) {
                message(errorDe(e, 'No se pudo guardar el módulo.'), 'error');
            } finally {
                this.guardando = false;
            }
        },
    },
};
</script>

<style scoped>
.bm-intro { margin-bottom: 16px; }
.bm-filtros { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; flex: 1 1 auto; justify-content: flex-end; }
.bm-elegir { flex: 1 1 auto; max-width: 520px; }
.bm-elegir .ik-etiqueta { margin-bottom: 6px; }
.bm-quieta { margin: 0; }

.bm-lista { list-style: none; margin: 0; padding: 0; }
.bm-fila + .bm-fila { border-top: 1px solid var(--cp-borde); }
.bm-resumen {
    display: grid; grid-template-columns: minmax(180px, 1.2fr) auto minmax(140px, 1fr) 16px; align-items: center; gap: 12px;
    width: 100%; padding: 11px 18px; border: 0; background: none; font: inherit; color: inherit; text-align: left; cursor: pointer;
}
.bm-resumen:hover { background: var(--cp-hover); }
.bm-nombre { display: flex; align-items: baseline; gap: 8px; min-width: 0; }
.bm-nombre strong { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.bm-slug { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.bm-marcas { display: flex; gap: 6px; flex-wrap: wrap; }
.bm-quienes { min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; text-align: right; }
.bm-flecha { color: var(--cp-tenue); font-size: 12px; transition: transform .18s cubic-bezier(.16, 1, .3, 1); }
.bm-fila--abierta .bm-flecha { transform: rotate(180deg); }
.bm-fila--fuera .bm-nombre strong { color: var(--cp-tenue); }
.bm-fila--abierta { background: var(--cp-cabecera); }

.bm-detalle { padding: 6px 18px 18px; }
.bm-aviso { margin-bottom: 16px; }
.bm-notas { min-height: 72px; }
.bm-hijas { border: 0; padding: 0; margin: 0 0 16px; min-width: 0; }
.bm-hijas legend { padding: 0; }
.bm-hija { padding: 6px 0; }
.bm-hija + .bm-hija { border-top: 1px dashed var(--cp-borde); }
.bm-hija-nota { display: block; color: var(--cp-tenue); font-size: 12.5px; margin-top: 1px; }
.bm-hija--no .bm-hija-nota { color: var(--ik-aviso); }
.bm-lectura { margin: 0 0 8px; line-height: 1.5; max-width: 72ch; }
.bm-vista { margin-top: 10px; }
.bm-pie { display: flex; align-items: center; justify-content: flex-end; gap: 8px; flex-wrap: wrap; padding-top: 14px; border-top: 1px solid var(--cp-borde); }
.bm-pie > span { margin-right: auto; }

@media (max-width: 900px) {
    .bm-resumen { grid-template-columns: minmax(0, 1fr) 16px; gap: 6px 12px; }
    .bm-marcas, .bm-quienes { grid-column: 1; }
    .bm-flecha { grid-column: 2; grid-row: 1; }
    .bm-quienes { text-align: left; }
    .bm-filtros { justify-content: flex-start; }
}
@media (prefers-reduced-motion: reduce) { .bm-flecha { transition: none; } }
</style>
