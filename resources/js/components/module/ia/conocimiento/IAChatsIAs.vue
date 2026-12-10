<template>
    <div class="ia-kit ch" :class="{ 'cd-dark': darkMode, 'ch--detalle': abierto }">
        <header class="ik-cabecera">
            <div>
                <h1 class="ik-titulo">Chats de las IAs</h1>
                <p class="ik-sub">Todo lo que hablaron JARVIS, WhatsApp, María, Marketing y el chat de Asistente IA, en un solo lugar. Solo lectura.</p>
            </div>
            <div class="ik-acciones">
                <a class="ik-boton" href="/ia/conocimiento"><i class="bi bi-journal-text" aria-hidden="true"></i>Base de conocimiento</a>
            </div>
        </header>

        <div class="ch-filtros">
            <div class="ik-segmentos" role="group" aria-label="Por dónde">
                <button type="button" class="ik-segmento" :aria-pressed="filtros.canal === '' ? 'true' : 'false'" @click="ponerCanal('')">
                    Todos <span class="ik-segmento-n">{{ num(resumen.total) }}</span>
                </button>
                <button v-for="c in resumen.canales" :key="c.clave" type="button" class="ik-segmento" :aria-pressed="filtros.canal === c.clave ? 'true' : 'false'" @click="ponerCanal(c.clave)">
                    <i :class="ICONOS[c.clave]" aria-hidden="true"></i>{{ c.etiqueta }} <span class="ik-segmento-n">{{ num(c.total) }}</span>
                </button>
            </div>
            <div class="ch-filtros-fila">
                <label class="ik-buscar ch-buscar">
                    <span class="ik-sr">Buscar</span>
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input v-model="filtros.q" class="ik-campo" type="search" placeholder="Nombre, teléfono o algo que se dijo" @input="buscarLuego">
                </label>
                <label class="ch-filtro">
                    <span class="ik-sr">IA</span>
                    <select v-model="filtros.hija" class="ik-campo" @change="recargar">
                        <option value="">Todas las IAs</option>
                        <option v-for="h in resumen.hijas" :key="h.id" :value="h.id">{{ h.nombre }}</option>
                    </select>
                </label>
                <label class="ch-filtro">
                    <span class="ik-sr">Cómo terminó</span>
                    <select v-model="filtros.estado" class="ik-campo" @change="recargar">
                        <option value="">Cualquier estado</option>
                        <option v-for="(e, clave) in ESTADOS" :key="clave" :value="clave">{{ e }}</option>
                    </select>
                </label>
                <label class="ch-fecha">
                    <span class="ch-fecha-etiqueta">Desde</span>
                    <input v-model="filtros.desde" class="ik-campo" type="date" :max="filtros.hasta || null" @change="recargar">
                </label>
                <label class="ch-fecha">
                    <span class="ch-fecha-etiqueta">Hasta</span>
                    <input v-model="filtros.hasta" class="ik-campo" type="date" :min="filtros.desde || null" @change="recargar">
                </label>
                <button v-if="hayFiltros" type="button" class="ik-boton ik-boton--fantasma ik-boton--chico" @click="limpiar">Quitar filtros</button>
            </div>
        </div>

        <div class="ch-cuerpo">
            <!-- Lista -->
            <section class="ik-panel ch-lista" aria-label="Pláticas">
                <div class="ch-lista-cabeza ik-chico ik-tenue" aria-live="polite">
                    <span v-if="!cargando || chats.length">{{ total === null ? '' : plural(total, 'plática', 'pláticas') }}</span>
                    <span v-if="resumen.hoy" class="ik-num">{{ resumen.hoy }} con movimiento hoy</span>
                </div>
                <div v-if="cargando && !chats.length" class="ik-cargando"><span></span><span></span><span></span><span></span><span></span><span></span></div>
                <div v-else-if="error" class="ch-relleno"><div class="ik-aviso ik-aviso--alerta" role="alert"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><p>{{ error }} <button type="button" class="ik-enlace" @click="recargar">Reintentar</button></p></div></div>
                <div v-else-if="!chats.length" class="ik-vacio">
                    <i class="bi bi-chat-square-text" aria-hidden="true"></i>
                    <strong>{{ hayFiltros ? 'Nada con esos filtros' : 'Todavía no hay pláticas' }}</strong>
                    <p>{{ hayFiltros ? 'Prueba con otras palabras o fechas.' : 'Las pláticas de las IAs aparecen aquí conforme conversan. Lo de antes se importa solo en unos minutos.' }}</p>
                </div>
                <ul v-else class="ch-items">
                    <li v-for="c in chats" :key="c.id">
                        <button type="button" class="ch-item" :aria-current="sel && sel.id === c.id ? 'true' : null" @click="abrir(c.id)">
                            <span class="ch-item-icono" :class="`ch-canal--${c.canal}`" aria-hidden="true"><i :class="ICONOS[c.canal]"></i></span>
                            <span class="ch-item-texto">
                                <span class="ch-item-fila">
                                    <span class="ch-item-titulo">{{ tituloDe(c) }}</span>
                                    <span class="ch-item-cuando ik-num">{{ cuando(c.ultimo) }}</span>
                                </span>
                                <span class="ch-item-fila ch-item-meta">
                                    <span class="ch-item-de">{{ c.canal_etiqueta }}{{ c.hija ? ' · ' + c.hija : '' }}</span>
                                    <span class="ch-item-n ik-num" :title="plural(c.mensajes, 'mensaje', 'mensajes')"><i class="bi bi-chat" aria-hidden="true"></i>{{ c.mensajes }}</span>
                                </span>
                                <span v-if="c.resumen" class="ch-item-resumen">{{ c.resumen }}</span>
                                <span v-if="c.estado === 'transferido'" class="ik-pill ik-pill--aviso ch-item-estado">Pasó con una persona</span>
                            </span>
                        </button>
                    </li>
                </ul>
                <div v-if="pagina.actual < pagina.ultima" class="ch-mas">
                    <button type="button" class="ik-boton ik-boton--chico" :disabled="cargando" @click="cargarMas">
                        <i v-if="cargando" class="bi bi-arrow-repeat ik-girando" aria-hidden="true"></i>Ver más
                    </button>
                </div>
            </section>

            <!-- Plática -->
            <section class="ik-panel ch-platica" :aria-label="sel ? tituloDe(sel) : 'Plática'" aria-live="polite">
                <template v-if="sel">
                    <header class="ch-platica-cabeza">
                        <button type="button" class="ik-boton ik-boton--fantasma ik-boton--chico ch-volver" @click="cerrar"><i class="bi bi-arrow-left" aria-hidden="true"></i>Pláticas</button>
                        <div class="ch-platica-titulo">
                            <span class="ch-item-icono ch-item-icono--grande" :class="`ch-canal--${sel.canal}`" aria-hidden="true"><i :class="ICONOS[sel.canal]"></i></span>
                            <div class="ch-platica-titulo-texto">
                                <h2 class="ik-panel-titulo">{{ tituloDe(sel) }}</h2>
                                <p class="ik-chico ik-tenue">
                                    {{ sel.canal_etiqueta }}<template v-if="sel.hija"> · atendió {{ sel.hija }}</template>
                                    <template v-if="sel.contacto_telefono && sel.contacto_telefono !== tituloDe(sel)"> · <span class="ik-num">{{ sel.contacto_telefono }}</span></template>
                                    · {{ TIPOS_CONTACTO[sel.contacto_tipo] || '' }}
                                </p>
                            </div>
                            <span v-if="sel.estado" class="ik-pill ch-platica-estado" :class="{ 'ik-pill--aviso': sel.estado === 'transferido', 'ik-pill--ok': sel.estado === 'cerrado' }">{{ ESTADOS[sel.estado] }}</span>
                        </div>
                        <div class="ch-platica-datos">
                            <span class="ik-chico ik-tenue ik-num">{{ fecha(sel.inicio) }} {{ hora(sel.inicio) }} – {{ sel.ultimo && dia(sel.ultimo) !== dia(sel.inicio) ? fecha(sel.ultimo) + ' ' : '' }}{{ hora(sel.ultimo) }} · {{ plural(sel.mensajes, 'mensaje', 'mensajes') }}</span>
                            <span class="ch-enlaces">
                                <a v-for="e in sel.enlaces.filter(x => !x.audio)" :key="e.url" :href="e.url" class="ik-boton ik-boton--chico" target="_blank" rel="noopener">{{ e.etiqueta }}<i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
                            </span>
                        </div>
                        <div v-for="e in sel.enlaces.filter(x => x.audio)" :key="e.url" class="ch-audio">
                            <span class="ik-chico ik-fuerte"><i class="bi bi-soundwave" aria-hidden="true"></i> {{ e.etiqueta }}</span>
                            <audio :src="e.url" controls preload="none" :aria-label="e.etiqueta"></audio>
                        </div>
                        <p v-if="sel.resumen" class="ch-resumen"><span class="ik-fuerte">Resumen:</span> {{ sel.resumen }}</p>
                        <div v-if="sel.aprendido && sel.aprendido.length" class="ch-aprendio">
                            <span class="ik-chico ik-tenue">De aquí aprendió:</span>
                            <a v-for="a in sel.aprendido" :key="a.id" class="ik-pill" :class="a.automatica ? 'ik-pill--ok' : (a.estado === 'pendiente' ? 'ik-pill--aviso' : '')"
                               :href="`/ia/conocimiento#sugerencias`" :title="a.tipo_etiqueta">{{ a.titulo }}</a>
                        </div>
                    </header>

                    <div v-if="cargandoDetalle" class="ik-cargando"><span></span><span></span><span></span><span></span></div>
                    <ol v-else ref="mensajes" class="ch-mensajes">
                        <template v-for="(m, i) in sel.lista" :key="m.id">
                            <li v-if="i === 0 || dia(m.fecha) !== dia(sel.lista[i - 1].fecha)" class="ch-dia"><span>{{ dia(m.fecha) }}</span></li>
                            <li v-if="m.rol === 'herramienta' || m.rol === 'sistema'" class="ch-nota">
                                <details v-if="m.rol === 'herramienta'">
                                    <summary><i class="bi bi-gear" aria-hidden="true"></i> Resultado de {{ (m.meta && m.meta.herramienta) || 'una herramienta' }}</summary>
                                    <pre class="ik-caja-texto ch-nota-texto">{{ m.contenido }}</pre>
                                </details>
                                <span v-else>{{ m.contenido }}</span>
                            </li>
                            <li v-else class="ch-msj" :class="[`ch-msj--${m.rol}`, { 'ch-msj--borrador': m.meta && m.meta.borrador, 'ch-msj--seguido': seguido(i) }]">
                                <span v-if="!seguido(i)" class="ch-msj-quien">{{ quien(m) }}</span>
                                <div class="ch-burbuja">
                                    <span v-if="m.meta && m.meta.borrador" class="ch-borrador"><i class="bi bi-pencil" aria-hidden="true"></i>Borrador: no se envió, lo vio una persona</span>
                                    <div class="ik-texto">{{ m.contenido }}</div>
                                    <span class="ch-msj-pie">
                                        <span v-if="m.meta && m.meta.herramientas" class="ch-uso"><i class="bi bi-tools" aria-hidden="true"></i>{{ m.meta.herramientas.join(', ') }}</span>
                                        <span v-if="m.meta && m.meta.transfirio" class="ch-uso"><i class="bi bi-telephone-forward" aria-hidden="true"></i>Pasó la llamada</span>
                                        <span v-if="m.meta && m.meta.confianza != null" class="ch-uso">Seguridad {{ Math.round(m.meta.confianza * 100) }}%</span>
                                        <time class="ik-num" :datetime="m.fecha">{{ hora(m.fecha) }}</time>
                                    </span>
                                </div>
                            </li>
                        </template>
                    </ol>
                </template>
                <div v-else class="ik-vacio ch-elige">
                    <i class="bi bi-chat-left-text" aria-hidden="true"></i>
                    <strong>Elige una plática</strong>
                    <p>Ves lo que dijo cada quien, qué IA atendió, si pasó con una persona y qué aprendió la base de conocimiento de ahí.</p>
                </div>
            </section>
        </div>
    </div>
</template>

<script>
import './ia-kit.css';
import { darkMode } from '../../../../hook/appConfig.js';
import { api, cuando, dia, errorDe, fecha, hora, plural } from './api.js';

const ICONOS = { chat_interno: 'bi bi-stars', whatsapp: 'bi bi-whatsapp', voz: 'bi bi-telephone', chat_ia: 'bi bi-chat-square-dots' };
const ESTADOS = { abierto: 'Abierta', cerrado: 'Terminó', transferido: 'Pasó con una persona' };
const TIPOS_CONTACTO = { usuario: 'Empleado', cliente: 'Cliente', prospecto: 'Prospecto', desconocido: 'Sin identificar' };

// Asistente IA → Chats de las IAs (2026-12-03): historial central, solo lectura.
export default {
    name: 'IAChatsIAs',
    setup() {
        return { darkMode, ICONOS, ESTADOS, TIPOS_CONTACTO, plural };
    },
    data() {
        return {
            filtros: { canal: '', q: '', hija: '', estado: '', desde: '', hasta: '' },
            resumen: { canales: [], hijas: [], total: 0, hoy: 0 },
            chats: [],
            total: null,
            pagina: { actual: 1, ultima: 1 },
            cargando: false,
            error: '',
            sel: null,
            abierto: false,
            cargandoDetalle: false,
            temporizador: null,
        };
    },
    computed: {
        hayFiltros() {
            const f = this.filtros;
            return !!(f.canal || f.q || f.hija || f.estado || f.desde || f.hasta);
        },
    },
    mounted() {
        this.cargarResumen();
        this.recargar();
        const id = Number(window.location.hash.replace('#', ''));
        if (id) this.abrir(id);
    },
    methods: {
        cuando, dia, fecha, hora,
        num(n) { return Number(n || 0).toLocaleString('es-MX'); },
        tituloDe(c) {
            return c.contacto_nombre || c.titulo || c.contacto_telefono || `Plática #${c.id}`;
        },
        quien(m) {
            if (m.rol === 'ia') return this.sel.hija || 'IA';
            if (m.rol === 'persona') return 'Persona del equipo';
            return this.sel.contacto_nombre || TIPOS_CONTACTO[this.sel.contacto_tipo] || 'Cliente';
        },
        seguido(i) {
            const a = this.sel.lista[i - 1];
            const m = this.sel.lista[i];
            return !!a && a.rol === m.rol && dia(a.fecha) === dia(m.fecha);
        },
        async cargarResumen() {
            try {
                this.resumen = (await api.get('/ia/chats/filtros')).data;
            } catch (e) {
                // La lista sigue funcionando sin los conteos.
            }
        },
        buscarLuego() {
            clearTimeout(this.temporizador);
            this.temporizador = setTimeout(() => this.recargar(), 350);
        },
        ponerCanal(c) {
            this.filtros.canal = c;
            this.recargar();
        },
        limpiar() {
            this.filtros = { canal: '', q: '', hija: '', estado: '', desde: '', hasta: '' };
            this.recargar();
        },
        recargar() {
            this.chats = [];
            return this.cargar(1);
        },
        cargarMas() {
            return this.cargar(this.pagina.actual + 1);
        },
        async cargar(p) {
            this.cargando = true;
            this.error = '';
            try {
                const r = await api.get('/ia/chats/lista', { ...this.filtros, page: p });
                this.chats = p === 1 ? r.data : [...this.chats, ...r.data];
                this.total = r.total;
                this.pagina = { actual: r.current_page, ultima: r.last_page };
            } catch (e) {
                this.error = errorDe(e, 'No se pudieron cargar las pláticas.');
            } finally {
                this.cargando = false;
            }
        },
        async abrir(id) {
            this.abierto = true;
            this.cargandoDetalle = true;
            const previa = this.chats.find(c => c.id === id);
            this.sel = previa ? { ...previa, lista: [], aprendido: [], enlaces: [] } : this.sel;
            history.replaceState(null, '', `#${id}`);
            try {
                this.sel = (await api.get(`/ia/chats/${id}`)).data;
                this.$nextTick(() => {
                    const ol = this.$refs.mensajes;
                    if (ol) ol.scrollTop = ol.scrollHeight;
                });
            } catch (e) {
                this.sel = null;
                this.abierto = false;
                this.error = errorDe(e, 'No se pudo abrir la plática.');
            } finally {
                this.cargandoDetalle = false;
            }
        },
        cerrar() {
            this.abierto = false;
            history.replaceState(null, '', window.location.pathname);
        },
    },
};
</script>

<style scoped>
.ch { container: ch / inline-size; }
.ch-filtros { display: grid; gap: 10px; margin-bottom: 16px; }
.ch-filtros-fila { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
.ch-buscar { max-width: 380px; }
.ch-filtro { margin: 0; flex: 0 1 190px; }
.ch-fecha { margin: 0; display: inline-flex; align-items: center; gap: 6px; }
.ch-fecha .ik-campo { width: 150px; }
.ch-fecha-etiqueta { font-size: 12.5px; color: var(--cp-tenue); }
.ik-segmento i { font-size: 12px; }

.ch-cuerpo { display: grid; grid-template-columns: minmax(300px, 380px) minmax(0, 1fr); gap: 16px; align-items: start; }
.ch-lista { position: sticky; top: 12px; display: flex; flex-direction: column; max-height: calc(100vh - 120px); overflow: hidden; }
.ch-lista-cabeza { display: flex; justify-content: space-between; gap: 8px; padding: 10px 14px; border-bottom: 1px solid var(--cp-borde); }
.ch-relleno { padding: 14px; }
.ch-items { list-style: none; margin: 0; padding: 4px; overflow-y: auto; flex: 1; }
.ch-item { display: flex; gap: 10px; width: 100%; text-align: left; border: 0; background: none; font: inherit; color: var(--cp-tinta); padding: 10px; border-radius: 9px; cursor: pointer; }
.ch-item:hover { background: var(--cp-hover); }
.ch-item[aria-current="true"] { background: var(--cp-acento-suave); }
.ch-item-icono { flex: none; width: 32px; height: 32px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 14px; }
.ch-item-icono--grande { width: 38px; height: 38px; font-size: 16px; }
.ch-canal--chat_interno { background: var(--cp-acento-suave); color: var(--cp-acento); }
.ch-canal--whatsapp { background: var(--ik-ok-suave); color: var(--ik-ok); }
.ch-canal--voz { background: var(--ik-n3-suave); color: var(--ik-n3); }
.ch-canal--chat_ia { background: var(--ik-n1-suave); color: var(--ik-n1); }
.ch-item-texto { flex: 1; min-width: 0; display: grid; gap: 2px; }
.ch-item-fila { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; min-width: 0; }
.ch-item-titulo { font-weight: 600; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ch-item-cuando { flex: none; font-size: 12px; color: var(--cp-tenue); }
.ch-item-meta { font-size: 12px; color: var(--cp-tenue); }
.ch-item-de { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ch-item-n { flex: none; display: inline-flex; gap: 4px; align-items: center; }
.ch-item-resumen { font-size: 12.5px; color: var(--cp-tenue); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; line-height: 1.4; }
.ch-item-estado { justify-self: start; margin-top: 2px; }
.ch-mas { padding: 10px; text-align: center; border-top: 1px solid var(--cp-borde); }

.ch-platica { display: flex; flex-direction: column; min-height: 520px; max-height: calc(100vh - 120px); overflow: hidden; }
.ch-platica-cabeza { padding: 14px 18px; border-bottom: 1px solid var(--cp-borde); display: grid; gap: 8px; }
.ch-volver { display: none; justify-self: start; margin-left: -8px; }
.ch-platica-titulo { display: flex; align-items: center; gap: 12px; min-width: 0; }
.ch-platica-titulo-texto { flex: 1; min-width: 0; }
.ch-platica-titulo-texto p { margin: 2px 0 0; }
.ch-platica-titulo .ik-panel-titulo { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ch-platica-datos { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
.ch-enlaces { display: inline-flex; gap: 6px; flex-wrap: wrap; }
.ch-enlaces i { font-size: 11px; }
.ch-audio { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 10px; }
.ch-audio audio { height: 34px; flex: 1; min-width: 220px; max-width: 420px; }
.ch-resumen { margin: 0; padding: 9px 12px; border-radius: 9px; background: var(--cp-cabecera); border: 1px solid var(--cp-borde); line-height: 1.5; max-width: 90ch; }
.ch-aprendio { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
.ch-aprendio a { text-decoration: none; }

.ch-mensajes { list-style: none; margin: 0; padding: 16px 18px 22px; overflow-y: auto; flex: 1; display: flex; flex-direction: column; gap: 2px; background: var(--cp-cabecera); }
.ch-dia { align-self: center; margin: 14px 0 8px; }
.ch-dia:first-child { margin-top: 0; }
.ch-dia span { display: inline-block; font-size: 12px; font-weight: 600; color: var(--cp-tenue); padding: 3px 10px; border-radius: 999px; background: var(--cp-superficie); border: 1px solid var(--cp-borde); }
.ch-dia span::first-letter { text-transform: uppercase; }
.ch-nota { align-self: center; max-width: min(640px, 92%); margin: 6px 0; font-size: 12.5px; color: var(--cp-tenue); }
.ch-nota summary { cursor: pointer; }
.ch-nota-texto { margin-top: 6px; max-height: 240px; font-size: 12px; }

.ch-msj { display: flex; flex-direction: column; align-items: flex-start; max-width: min(680px, 86%); margin-top: 10px; }
.ch-msj--seguido { margin-top: 3px; }
.ch-msj--ia, .ch-msj--persona { align-self: flex-end; align-items: flex-end; }
.ch-msj-quien { font-size: 12px; font-weight: 600; color: var(--cp-tenue); margin: 0 4px 3px; }
.ch-msj--ia .ch-msj-quien { color: var(--cp-acento); }
.ch-msj--persona .ch-msj-quien { color: var(--ik-ok); }
.ch-burbuja {
    padding: 9px 12px 6px; border-radius: 14px 14px 14px 4px; background: var(--cp-superficie); border: 1px solid var(--cp-borde);
    box-shadow: 0 1px 1px rgba(16, 24, 40, .04); min-width: 0; max-width: 100%;
}
.ch-msj--ia .ch-burbuja { border-radius: 14px 14px 4px 14px; background: var(--cp-acento-suave); border-color: transparent; }
.ch-msj--persona .ch-burbuja { border-radius: 14px 14px 4px 14px; background: var(--ik-ok-suave); border-color: transparent; }
.ch-msj--borrador .ch-burbuja { background: transparent; border: 1.5px dashed var(--cp-borde-campo); }
.ch-borrador { display: flex; gap: 5px; align-items: center; font-size: 12px; font-weight: 600; color: var(--cp-tenue); margin-bottom: 4px; }
.ch-msj-pie { display: flex; justify-content: flex-end; flex-wrap: wrap; gap: 4px 10px; margin-top: 4px; font-size: 11.5px; color: var(--cp-tenue); }
.ch-uso { display: inline-flex; gap: 4px; align-items: center; }
.ch-elige { margin: auto; }

/* Con poco espacio: la lista o la plática, una a la vez. */
@container ch (max-width: 900px) {
    .ch-cuerpo { grid-template-columns: 1fr; }
    .ch-lista { position: static; max-height: none; }
    .ch-platica { display: none; max-height: none; min-height: 0; }
    .ch--detalle .ch-lista { display: none; }
    .ch--detalle .ch-platica { display: flex; }
    .ch-volver { display: inline-flex; }
    .ch-mensajes { max-height: none; }
    .ch-msj { max-width: 94%; }
    .ch-fecha .ik-campo { width: 140px; }
}
@container ch (max-width: 600px) {
    .ch-filtros-fila { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
    .ch-buscar { grid-column: 1 / -1; max-width: none; }
    .ch-filtro { flex: none; }
    .ch-fecha { flex-direction: column; align-items: stretch; gap: 4px; }
    .ch-fecha .ik-campo { width: 100%; }
}
</style>
