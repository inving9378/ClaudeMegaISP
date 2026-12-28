<template>
    <!-- Sandbox de Campañas/Blaster (4-dic, pedido de Irving): clientes de prueba (no son clientes: no se
         registran en Clientes) para llamarles ya con el mensaje y la voz de cualquier campaña. -->
    <div class="cd cp-raiz sb" :class="{ 'cd-dark': darkMode }">
        <header class="sb-cabecera">
            <div>
                <h1 class="sb-titulo">Sandbox</h1>
                <p class="sb-sub">Llama a clientes de prueba con el mensaje y la voz de cualquier campaña. No son clientes: no aparecen en Clientes, ni en la campaña, ni en el Dashboard.</p>
            </div>
            <a class="sb-boton" :href="campanasUrl"><i class="fa fa-arrow-left" aria-hidden="true"></i> Campañas</a>
        </header>

        <div class="sb-rejilla">
            <!-- ── Probar ── -->
            <section class="sb-panel" aria-labelledby="sb-probar-titulo">
                <div class="sb-panel-cabeza">
                    <h2 id="sb-probar-titulo" class="sb-panel-titulo">Probar una campaña</h2>
                </div>
                <div class="sb-panel-cuerpo">
                    <div class="cp-campo-grupo">
                        <label for="sb-campana" class="cp-etiqueta">Campaña</label>
                        <select id="sb-campana" v-model="campanaId" class="cp-campo" :disabled="!campanas.length">
                            <option :value="null" disabled>{{ cargandoCampanas ? 'Cargando campañas…' : (campanas.length ? 'Elige la campaña' : 'No hay campañas') }}</option>
                            <option v-for="c in campanas" :key="c.id" :value="c.id">{{ c.nombre }} · {{ estadoCampana(c.estado) }}</option>
                        </select>
                        <p v-if="errorCampanas" class="cp-error">{{ errorCampanas }} <button type="button" class="sb-enlace" @click="cargarCampanas">Reintentar</button></p>
                        <template v-if="campana">
                            <p class="sb-cita">{{ campana.mensaje || 'El mensaje de cobranza de siempre, con el nombre y el saldo de cada cliente.' }}</p>
                            <p v-if="campana.sin_mensaje" class="cp-error" role="alert">{{ campana.sin_mensaje }}</p>
                            <p v-else-if="campana.solo_deudores" class="cp-ayuda">Dice el nombre, el saldo y el número de cada cliente de prueba.</p>
                        </template>
                    </div>

                    <div class="sb-contactos-cabeza">
                        <span id="sb-contactos-titulo" class="cp-etiqueta">Clientes de prueba</span>
                        <span v-if="contactos.length" class="cp-tenue cp-num">{{ elegidos.length }} de {{ MAX }} elegidos</span>
                    </div>
                    <p v-if="errorContactos" class="cp-error">{{ errorContactos }} <button type="button" class="sb-enlace" @click="cargarContactos">Reintentar</button></p>
                    <ul v-if="contactos.length" class="sb-contactos" aria-labelledby="sb-contactos-titulo">
                        <li v-for="ct in contactos" :key="ct.id" class="sb-contacto" :class="{ 'sb-contacto--elegido': elegido(ct.id) }">
                            <label class="sb-elegir">
                                <input type="checkbox" :checked="elegido(ct.id)" :disabled="!elegido(ct.id) && elegidos.length >= MAX" @change="alternar(ct.id)">
                                <span class="sb-contacto-datos">
                                    <span class="sb-contacto-nombre">{{ ct.nombre }}</span>
                                    <span class="sb-contacto-sub">
                                        <span class="cp-num">{{ telefono(ct.telefono) }}</span>
                                        <span v-if="ct.numero_cliente" class="cp-num">n.º {{ ct.numero_cliente }}</span>
                                        <span class="cp-num">saldo {{ dinero(ct.saldo) }}</span>
                                    </span>
                                </span>
                            </label>
                            <button type="button" class="sb-icono" :aria-label="`Editar a ${ct.nombre}`" title="Editar" @click="editarContacto(ct)">
                                <i class="fa fa-pen" aria-hidden="true"></i>
                            </button>
                            <button type="button" class="sb-icono sb-icono--peligro" :aria-label="`Borrar a ${ct.nombre}`" title="Borrar" @click="borrarContacto(ct)">
                                <i class="fa fa-trash-alt" aria-hidden="true"></i>
                            </button>
                        </li>
                    </ul>
                    <p v-else-if="!cargandoContactos && !errorContactos && !form.abierto" class="sb-vacio">
                        Todavía no hay clientes de prueba. Agrega tu celular o el de alguien del equipo.
                    </p>

                    <form v-if="form.abierto" class="sb-form" novalidate @submit.prevent="guardarContacto">
                        <p class="sb-form-titulo">{{ form.id ? 'Editar cliente de prueba' : 'Nuevo cliente de prueba' }}</p>
                        <div class="sb-form-campos">
                            <div class="cp-campo-grupo">
                                <label for="sb-f-nombre" class="cp-etiqueta">Nombre</label>
                                <input id="sb-f-nombre" ref="formNombre" v-model="form.nombre" class="cp-campo" maxlength="120" autocomplete="off"
                                       :aria-invalid="!!form.errores.nombre" placeholder="Ej. Prueba Juan Pérez">
                                <p v-if="form.errores.nombre" class="cp-error">{{ form.errores.nombre[0] }}</p>
                            </div>
                            <div class="cp-campo-grupo">
                                <label for="sb-f-telefono" class="cp-etiqueta">Teléfono</label>
                                <input id="sb-f-telefono" v-model="form.telefono" class="cp-campo cp-num" type="tel" inputmode="tel" maxlength="20" autocomplete="off"
                                       :aria-invalid="!!form.errores.telefono" placeholder="10 dígitos">
                                <p v-if="form.errores.telefono" class="cp-error">{{ form.errores.telefono[0] }}</p>
                            </div>
                            <div class="cp-campo-grupo">
                                <label for="sb-f-numero" class="cp-etiqueta">N.º de cliente <span class="cp-opcional">· de mentiras</span></label>
                                <input id="sb-f-numero" v-model="form.numero_cliente" class="cp-campo cp-num" inputmode="numeric" maxlength="12" autocomplete="off"
                                       :aria-invalid="!!form.errores.numero_cliente" placeholder="Ej. 1234">
                                <p v-if="form.errores.numero_cliente" class="cp-error">{{ form.errores.numero_cliente[0] }}</p>
                            </div>
                            <div class="cp-campo-grupo">
                                <label for="sb-f-saldo" class="cp-etiqueta">Saldo <span class="cp-opcional">· de mentiras</span></label>
                                <input id="sb-f-saldo" v-model="form.saldo" class="cp-campo cp-num" type="number" min="0" step="0.01" inputmode="decimal"
                                       :aria-invalid="!!form.errores.saldo" placeholder="0.00">
                                <p v-if="form.errores.saldo" class="cp-error">{{ form.errores.saldo[0] }}</p>
                            </div>
                        </div>
                        <p v-if="form.error" class="cp-error" role="alert">{{ form.error }}</p>
                        <div class="sb-form-acciones">
                            <button type="button" class="sb-boton" @click="cerrarForm">Cancelar</button>
                            <button type="submit" class="sb-boton sb-boton--primario" :disabled="form.guardando">
                                <i class="fa" :class="form.guardando ? 'fa-spinner fa-spin' : 'fa-check'" aria-hidden="true"></i>
                                {{ form.guardando ? 'Guardando…' : 'Guardar' }}
                            </button>
                        </div>
                    </form>
                    <button v-else type="button" class="sb-boton sb-agregar" @click="nuevoContacto">
                        <i class="fa fa-plus" aria-hidden="true"></i> Agregar cliente de prueba
                    </button>
                    <p v-if="aviso" class="sb-aviso" role="status"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i><span>{{ aviso }}</span></p>
                </div>
                <footer class="sb-panel-pie">
                    <p v-if="errorProbar" class="cp-error sb-pie-error" role="alert">{{ errorProbar }}</p>
                    <p v-else class="sb-pie-nota">Se les llama una sola vez y ya, sin esperar el horario de la campaña.</p>
                    <button type="button" class="sb-boton sb-boton--primario" :disabled="!puedeLlamar" @click="llamar">
                        <i class="fa" :class="llamando ? 'fa-spinner fa-spin' : 'fa-phone-alt'" aria-hidden="true"></i>{{ textoLlamar }}
                    </button>
                </footer>
            </section>

            <!-- ── Resultados ── -->
            <section class="sb-panel" aria-labelledby="sb-res-titulo">
                <div class="sb-panel-cabeza">
                    <h2 id="sb-res-titulo" class="sb-panel-titulo">Llamadas de prueba</h2>
                    <span v-if="enCurso" class="sb-vivo" aria-live="polite"><span class="sb-latido" aria-hidden="true"></span>{{ enCurso === 1 ? '1 en curso' : `${enCurso} en curso` }}</span>
                    <button type="button" class="sb-icono" aria-label="Actualizar" title="Actualizar" :disabled="cargandoLlamadas" @click="cargarLlamadas()">
                        <i class="fa fa-sync-alt" :class="{ 'fa-spin': cargandoLlamadas }" aria-hidden="true"></i>
                    </button>
                </div>
                <p v-if="central === false" class="sb-aviso sb-aviso--panel"><i class="fa fa-info-circle" aria-hidden="true"></i><span>No se pudo leer la central: por ahora sin duración ni grabación.</span></p>
                <p v-if="errorLlamadas" class="cp-error sb-error-panel">{{ errorLlamadas }}</p>
                <ul v-if="llamadas.length" class="sb-llamadas">
                    <li v-for="l in llamadas" :key="l.id" class="sb-llamada">
                        <div class="sb-ll-quien">
                            <span class="sb-ll-nombre">{{ l.contacto || 'Cliente de prueba borrado' }}</span>
                            <span class="cp-tenue"><span class="cp-num">{{ telefono(l.telefono) }} ·</span> <span class="cp-num">{{ fechaHora(l.marcada || l.creada) }}</span></span>
                        </div>
                        <div class="sb-ll-campana">
                            <span class="sb-punto" :style="{ background: colorDe(l.color) }" aria-hidden="true"></span>
                            <span class="sb-ll-campana-nombre">{{ l.campana || 'Campaña' }}</span>
                        </div>
                        <div class="sb-ll-resultado">
                            <span class="sb-estado" :class="`sb-ll--${l.estado}`">
                                <i class="fa" :class="estadoLlamada(l.estado).icono" aria-hidden="true"></i>{{ estadoLlamada(l.estado).label }}
                            </span>
                            <span v-if="l.marco_1" class="sb-marco"><i class="fa fa-hand-pointer" aria-hidden="true"></i> Marcó 1</span>
                            <!-- Calificación de atención (25-dic): en una prueba la nota solo se ve aquí, no cuenta para nadie. -->
                            <span v-if="l.calificacion" class="sb-marco"><i class="fa fa-star" aria-hidden="true"></i> Calificó {{ l.calificacion }} de 5</span>
                            <span v-else-if="l.es_calificacion && l.estado === 'contestada' && l.segundos != null" class="cp-tenue">No marcó calificación</span>
                            <span v-if="l.segundos != null" class="cp-tenue cp-num">{{ duracion(l.segundos) }}</span>
                            <span v-if="l.error" class="sb-ll-error">{{ l.error }}</span>
                        </div>
                        <div class="sb-ll-oir">
                            <button v-if="l.grabacion" type="button" class="sb-boton sb-boton--chico" :aria-pressed="sonando === l.id ? 'true' : 'false'"
                                    :aria-label="sonando === l.id ? 'Detener la grabación' : `Escuchar la grabación de ${l.contacto || 'la prueba'}`" @click="oir(l)">
                                <i class="fa" :class="sonando === l.id ? 'fa-stop' : 'fa-play'" aria-hidden="true"></i>{{ sonando === l.id ? 'Detener' : 'Escuchar' }}
                            </button>
                            <span v-else-if="l.tiene_grabacion" class="cp-tenue" title="No tienes permiso para escuchar grabaciones">Grabada</span>
                            <button type="button" class="sb-boton sb-boton--chico" :aria-label="`Ver el registro de la llamada a ${l.contacto || 'la prueba'}`" @click="verRegistro = l">
                                <i class="fa fa-file-alt" aria-hidden="true"></i>Registro
                            </button>
                        </div>
                    </li>
                </ul>
                <div v-else-if="!cargandoLlamadas && !errorLlamadas" class="sb-vacio sb-vacio--panel">
                    <strong>Todavía no hay llamadas de prueba</strong>
                    <span>Aquí aparecen con cómo les fue, si marcaron 1 y su grabación.</span>
                </div>
                <p v-if="errorAudio" class="cp-error sb-error-panel" role="alert">{{ errorAudio }}</p>
            </section>
        </div>
        <audio ref="audio" preload="none" @ended="sonando = null" @pause="sonando = null" @error="alFallarAudio"></audio>
        <sandbox-registro :llamada="verRegistro" :base-url="baseUrl" @cerrar="verRegistro = null" />
    </div>
</template>

<script>
import './campanas.css';
import Swal from 'sweetalert2';
import { darkMode } from '../../../hook/appConfig.js';
import { currentSearch } from '../../../hook/comunValues.js';
import { message } from '../../../helpers/toastMsg.js';
import { colorCampana } from './colores.js';
import SandboxRegistro from './SandboxRegistro.vue';

const MAX = 10;
const ESTADOS_CAMPANA = { activa: 'activa', pausada: 'en pausa', borrador: 'borrador', completada: 'terminada' };
const ESTADOS_LLAMADA = {
    pendiente:   { label: 'Esperando canal', icono: 'fa-clock' },
    marcando:    { label: 'Marcando',        icono: 'fa-phone-alt' },
    contestada:  { label: 'Contestó',        icono: 'fa-check' },
    no_contesto: { label: 'No contestó',     icono: 'fa-phone-slash' },
    ocupado:     { label: 'Ocupado',         icono: 'fa-ban' },
    fallida:     { label: 'Falló',           icono: 'fa-exclamation-triangle' },
};
const formVacio = () => ({ abierto: false, id: null, nombre: '', telefono: '', numero_cliente: '', saldo: '', errores: {}, error: '', guardando: false });

export default {
    name: 'CobranzaSandbox',
    components: { SandboxRegistro },
    props: {
        baseUrl:        { type: String, required: true },
        csrfToken:      { type: String, required: true },
        campanasUrl:    { type: String, default: '/cobranza/campanas' },
        grabacionesUrl: { type: String, required: true },
        puedeEscuchar:  { type: Boolean, default: false },
    },
    setup() {
        return { darkMode, MAX };
    },
    data() {
        const q = new URLSearchParams(currentSearch());
        return {
            campanas: [], campanaId: Number(q.get('campana')) || null, cargandoCampanas: true, errorCampanas: '',
            contactos: [], elegidos: [], cargandoContactos: true, errorContactos: '',
            form: formVacio(), aviso: '',
            llamadas: [], central: true, cargandoLlamadas: false, errorLlamadas: '',
            llamando: false, errorProbar: '',
            sonando: null, errorAudio: '', temporizador: null,
            verRegistro: null,
        };
    },
    computed: {
        campana() {
            return this.campanas.find(c => c.id === this.campanaId) || null;
        },
        puedeLlamar() {
            return !!(this.campana && !this.campana.sin_mensaje && this.elegidos.length && !this.llamando);
        },
        textoLlamar() {
            if (this.llamando) return 'Llamando…';
            const k = this.elegidos.length;
            if (!k) return 'Llamar ahora';
            return k === 1 ? 'Llamar ahora a 1' : `Llamar ahora a ${k}`;
        },
        enCurso() {
            return this.llamadas.filter(l => l.estado === 'pendiente' || l.estado === 'marcando').length;
        },
    },
    watch: {
        campanaId() { this.errorProbar = ''; },
    },
    mounted() {
        this.cargarCampanas();
        this.cargarContactos();
        this.cargarLlamadas();
    },
    beforeUnmount() {
        clearTimeout(this.temporizador);
        this.$refs.audio?.pause();
    },
    methods: {
        n(x) { return Number(x || 0).toLocaleString('es-MX'); },
        dinero(x) { return Number(x || 0).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' }); },
        telefono(t) {
            const d = String(t || '').replace(/\D/g, '');
            return d.length === 10 ? `${d.slice(0, 2)} ${d.slice(2, 6)} ${d.slice(6)}` : (t || '—');
        },
        fechaHora(d) {
            if (!d) return '—';
            return new Date(String(d).replace(' ', 'T')).toLocaleString('es-MX', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
        },
        duracion(s) {
            const t = Math.max(0, Math.round(Number(s) || 0));
            return `${Math.floor(t / 60)}:${String(t % 60).padStart(2, '0')}`;
        },
        estadoCampana(e) { return ESTADOS_CAMPANA[e] || e; },
        estadoLlamada(e) { return ESTADOS_LLAMADA[e] || { label: e, icono: 'fa-circle' }; },
        colorDe(lugar) { return colorCampana(lugar, this.darkMode); },
        errorDe(e, porOmision) {
            const r = e?.response;
            return r?.data?.error || (r && r.status < 500 ? r.data?.message : '') || porOmision;
        },
        config() { return { headers: { 'X-CSRF-TOKEN': this.csrfToken } }; },

        // ── Campañas ──
        async cargarCampanas() {
            this.cargandoCampanas = true;
            this.errorCampanas = '';
            try {
                const { data } = await axios.get(`${this.baseUrl}/campanas`);
                this.campanas = data.campanas || [];
                if (this.campanaId && !this.campana) this.campanaId = null;
            } catch (e) {
                this.errorCampanas = this.errorDe(e, 'No se pudieron cargar las campañas.');
            } finally {
                this.cargandoCampanas = false;
            }
        },

        // ── Clientes de prueba ──
        async cargarContactos() {
            this.cargandoContactos = true;
            this.errorContactos = '';
            try {
                const { data } = await axios.get(`${this.baseUrl}/contactos`);
                this.contactos = data.contactos || [];
                const ids = new Set(this.contactos.map(c => c.id));
                this.elegidos = this.elegidos.filter(id => ids.has(id));
                if (!this.elegidos.length && this.contactos.length === 1) this.elegidos = [this.contactos[0].id];
            } catch (e) {
                this.errorContactos = this.errorDe(e, 'No se pudieron cargar los clientes de prueba.');
            } finally {
                this.cargandoContactos = false;
            }
        },
        elegido(id) { return this.elegidos.includes(id); },
        alternar(id) {
            this.elegidos = this.elegido(id) ? this.elegidos.filter(x => x !== id) : [...this.elegidos, id].slice(0, MAX);
        },
        nuevoContacto() {
            this.form = { ...formVacio(), abierto: true };
            this.aviso = '';
            this.$nextTick(() => this.$refs.formNombre?.focus());
        },
        editarContacto(ct) {
            this.form = { ...formVacio(), abierto: true, id: ct.id, nombre: ct.nombre, telefono: ct.telefono,
                          numero_cliente: ct.numero_cliente || '', saldo: ct.saldo ? String(ct.saldo) : '' };
            this.aviso = '';
            this.$nextTick(() => this.$refs.formNombre?.focus());
        },
        cerrarForm() {
            this.form = formVacio();
        },
        async guardarContacto() {
            const f = this.form;
            if (f.guardando) return;
            f.guardando = true;
            f.errores = {};
            f.error = '';
            const datos = { nombre: f.nombre, telefono: f.telefono, numero_cliente: String(f.numero_cliente || '').trim() || null,
                            saldo: f.saldo === '' ? null : f.saldo };
            try {
                const { data } = f.id
                    ? await axios.put(`${this.baseUrl}/contactos/${f.id}`, datos, this.config())
                    : await axios.post(`${this.baseUrl}/contactos`, datos, this.config());
                const nuevo = !f.id;
                this.form = formVacio();
                this.aviso = data.aviso || '';
                await this.cargarContactos();
                if (nuevo && data.contacto && this.elegidos.length < MAX && !this.elegido(data.contacto.id)) this.elegidos.push(data.contacto.id);
                message(nuevo ? `«${data.contacto.nombre}» quedó como cliente de prueba.` : 'Cambios guardados.');
            } catch (e) {
                if (e.response?.status === 422 && e.response.data?.errors) f.errores = e.response.data.errors;
                else f.error = this.errorDe(e, 'No se pudo guardar. Inténtalo otra vez.');
            } finally {
                f.guardando = false;
            }
        },
        async borrarContacto(ct) {
            const r = await Swal.fire({
                icon: 'warning',
                titleText: `¿Borrar a «${ct.nombre}»?`, // texto, no HTML (11-dic, auditoría)
                text: 'Es un cliente de prueba: sus llamadas de prueba se quedan en la lista, sin su nombre.',
                showCancelButton: true,
                confirmButtonText: 'Borrar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#b42318',
                reverseButtons: true,
                focusCancel: true,
            });
            if (!r.isConfirmed) return;
            try {
                await axios.delete(`${this.baseUrl}/contactos/${ct.id}`, this.config());
                this.elegidos = this.elegidos.filter(id => id !== ct.id);
                if (this.form.id === ct.id) this.cerrarForm();
                await this.cargarContactos();
                message(`«${ct.nombre}» se borró.`);
            } catch (e) {
                message(this.errorDe(e, 'No se pudo borrar.'), 'error');
            }
        },

        // ── Llamar ──
        async llamar() {
            if (!this.puedeLlamar) return;
            this.llamando = true;
            this.errorProbar = '';
            try {
                const { data } = await axios.post(`${this.baseUrl}/probar`, { campana_id: this.campanaId, contactos: this.elegidos }, this.config());
                const k = data.llamadas?.length || 0;
                message(k === 1 ? 'Llamando al cliente de prueba.' : `Llamando a ${k} clientes de prueba.`);
                await this.cargarLlamadas();
            } catch (e) {
                const errores = e.response?.status === 422 && e.response.data?.errors;
                this.errorProbar = errores ? Object.values(errores)[0][0]
                    : (e.response?.status === 429 ? 'Muchas pruebas seguidas: espera un minuto.' : this.errorDe(e, 'No se pudo llamar.'));
            } finally {
                this.llamando = false;
            }
        },

        // ── Resultados ──
        async cargarLlamadas() {
            clearTimeout(this.temporizador);
            this.cargandoLlamadas = true;
            try {
                const { data } = await axios.get(`${this.baseUrl}/llamadas`);
                this.llamadas = data.llamadas || [];
                this.central = data.central !== false;
                this.errorLlamadas = '';
            } catch (e) {
                this.errorLlamadas = this.errorDe(e, 'No se pudieron cargar las llamadas de prueba.');
            } finally {
                this.cargandoLlamadas = false;
                this.programar();
            }
        },
        // Mientras hay una en curso se actualiza solo; la duración y la grabación de una que acaba de
        // contestar llegan unos segundos después (la central las escribe al colgar).
        programar() {
            clearTimeout(this.temporizador);
            const hace5min = Date.now() - 5 * 60 * 1000;
            const reciente = this.llamadas.some(l => l.estado === 'contestada' && l.segundos == null
                && new Date(String(l.marcada || l.creada).replace(' ', 'T')).getTime() > hace5min);
            // Y el motivo de una que falló, en cuanto se guarda su registro.
            const espera = this.enCurso || this.llamadas.some(l => l.registro_pendiente) ? 4000 : (reciente && this.central ? 10000 : 0);
            if (espera) {
                this.temporizador = setTimeout(() => {
                    if (document.visibilityState === 'visible') this.cargarLlamadas();
                    else this.programar();
                }, espera);
            }
        },
        oir(l) {
            const audio = this.$refs.audio;
            if (!audio) return;
            this.errorAudio = '';
            if (this.sonando === l.id) {
                audio.pause();
                return;
            }
            audio.src = `${this.grabacionesUrl}/${encodeURIComponent(l.grabacion)}`;
            audio.play().then(() => { this.sonando = l.id; }).catch(e => {
                if (e && e.name !== 'AbortError') this.errorAudio = 'No se pudo reproducir la grabación.';
            });
        },
        alFallarAudio() {
            if (this.$refs.audio?.getAttribute('src')) this.errorAudio = 'No se pudo cargar la grabación (quizá ya no está en la central).';
            this.sonando = null;
        },
    },
};
</script>

<style scoped>
.sb { font-size: 13.5px; container: sb / inline-size; }

/* Cabecera */
.sb-cabecera { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
.sb-titulo { margin: 0; font-size: 1.375rem; font-weight: 600; letter-spacing: -.01em; color: var(--cp-tinta); }
.sb-sub { margin: 4px 0 0; max-width: 72ch; font-size: 13.5px; line-height: 1.45; color: var(--cp-tenue); }

/* Botones */
.sb-boton {
    display: inline-flex; align-items: center; justify-content: center; gap: 7px; min-height: 34px;
    border: 1px solid var(--cp-borde-campo); background: var(--cp-superficie); color: var(--cp-tinta);
    border-radius: 8px; padding: 6px 13px; font-size: 13px; font-weight: 500; line-height: 1.2;
    cursor: pointer; text-decoration: none; white-space: nowrap; transition: background .15s, border-color .15s, color .15s;
}
.sb-boton i { font-size: 12px; }
.sb-boton:hover:not(:disabled) { border-color: var(--cp-acento); color: var(--cp-acento); }
.sb-boton:disabled { opacity: .5; cursor: default; }
.sb-boton--primario { background: var(--cp-acento); border-color: var(--cp-acento); color: var(--cp-acento-texto); font-weight: 600; }
.sb-boton--primario:hover:not(:disabled) { filter: brightness(1.08); color: var(--cp-acento-texto); }
.sb-boton--chico { min-height: 30px; padding: 4px 11px; font-size: 12.5px; }
.sb-boton[aria-pressed="true"] { border-color: var(--cp-acento); color: var(--cp-acento); background: var(--cp-acento-suave); }
.sb-icono {
    width: 34px; height: 34px; flex: none; border-radius: 8px; border: 1px solid transparent; background: transparent;
    color: var(--cp-tenue); display: inline-flex; align-items: center; justify-content: center; font-size: 12.5px; cursor: pointer;
    transition: background .15s, color .15s;
}
.sb-icono:hover:not(:disabled) { background: var(--cp-acento-suave); color: var(--cp-acento); }
.sb-icono:disabled { opacity: .45; cursor: default; }
.sb-icono--peligro:hover:not(:disabled) { background: rgba(180, 35, 24, .1); color: var(--cp-alerta); }
.sb-enlace { border: 0; background: none; padding: 0; color: var(--cp-acento); font-weight: 600; text-decoration: underline; text-underline-offset: 3px; cursor: pointer; }

/* Paneles: probar a la izquierda, resultados a la derecha */
.sb-rejilla { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.25fr); gap: 20px; align-items: start; }
.sb-panel { background: var(--cp-superficie); border: 1px solid var(--cp-borde); border-radius: 12px; box-shadow: var(--cp-sombra); overflow: hidden; min-width: 0; }
.sb-panel-cabeza { display: flex; align-items: center; gap: 12px; padding: 14px 20px; border-bottom: 1px solid var(--cp-borde); }
.sb-panel-titulo { margin: 0 auto 0 0; font-size: 15px; font-weight: 600; color: var(--cp-tinta); }
.sb-panel-cuerpo { padding: 16px 20px 18px; }
.sb-panel-pie {
    display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;
    padding: 12px 20px; border-top: 1px solid var(--cp-borde); background: var(--cp-cabecera);
}
.sb-pie-nota, .sb-pie-error { margin: 0; flex: 1 1 220px; font-size: 12.5px; line-height: 1.45; color: var(--cp-tenue); }
.sb-pie-error { color: var(--cp-alerta); }

.sb-cita { margin: 8px 0 0; padding-left: 10px; border-left: 2px solid var(--cp-borde-campo); color: var(--cp-tinta); line-height: 1.5; white-space: pre-line; overflow-wrap: anywhere; }

/* Clientes de prueba */
.sb-contactos-cabeza { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; margin-top: 18px; }
.sb-contactos { list-style: none; margin: 0 0 12px; padding: 0; border: 1px solid var(--cp-borde); border-radius: 10px; overflow: hidden; }
.sb-contacto { display: flex; align-items: center; gap: 4px; padding: 4px 8px 4px 0; border-bottom: 1px solid var(--cp-borde); transition: background .15s; }
.sb-contacto:last-child { border-bottom: 0; }
.sb-contacto--elegido { background: var(--cp-acento-suave); }
.sb-elegir { display: flex; align-items: center; gap: 11px; flex: 1 1 auto; min-width: 0; margin: 0; padding: 8px 4px 8px 14px; cursor: pointer; }
.sb-elegir input { flex: none; width: 16px; height: 16px; margin: 0; accent-color: var(--cp-acento); cursor: pointer; }
.sb-elegir input:disabled { cursor: not-allowed; }
.sb-elegir:has(input:disabled) { cursor: not-allowed; opacity: .6; }
.sb-contacto-datos { display: grid; min-width: 0; }
.sb-contacto-nombre { font-weight: 600; color: var(--cp-tinta); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sb-contacto-sub { display: flex; flex-wrap: wrap; gap: 0 12px; font-size: 12.5px; color: var(--cp-tenue); }
.sb-agregar { margin-top: 2px; }

.sb-form { margin: 0 0 4px; padding: 14px 16px; border: 1px solid var(--cp-borde); border-radius: 10px; background: var(--cp-cabecera); }
.sb-form-titulo { margin: 0 0 12px; font-size: 13.5px; font-weight: 600; color: var(--cp-tinta); }
.sb-form-campos { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 0 14px; }
.sb-form-campos .cp-campo-grupo { margin-bottom: 12px; }
.sb-form-acciones { display: flex; justify-content: flex-end; gap: 8px; margin-top: 2px; }

.sb-vacio { margin: 0 0 12px; padding: 14px; border: 1px dashed var(--cp-borde-campo); border-radius: 10px; color: var(--cp-tenue); font-size: 13px; line-height: 1.45; text-align: center; }
.sb-vacio--panel { display: grid; gap: 4px; margin: 20px; padding: 32px 20px; }
.sb-vacio--panel strong { color: var(--cp-tinta); font-size: 14.5px; }

.sb-aviso {
    display: flex; gap: 10px; align-items: flex-start; margin: 12px 0 0; padding: 10px 14px; border-radius: 10px;
    background: #fff7ed; color: #7c2d12; border: 1px solid #fed7aa; font-size: 13px; line-height: 1.45;
}
.sb-aviso i { margin-top: 3px; }
.sb-aviso--panel { margin: 14px 20px 0; }
.cd-dark .sb-aviso { background: rgba(234, 88, 12, .12); color: #fdba74; border-color: rgba(234, 88, 12, .3); }
.sb-error-panel { margin: 12px 20px; }

/* Resultados */
.sb-vivo { display: inline-flex; align-items: center; gap: 7px; font-size: 12.5px; font-weight: 500; color: var(--cp-acento); }
.sb-latido { width: 8px; height: 8px; border-radius: 50%; background: var(--cp-acento); }
@media (prefers-reduced-motion: no-preference) {
    .sb-latido { animation: sb-latido 1.4s ease-in-out infinite; }
}
@keyframes sb-latido { 50% { opacity: .35; } }

.sb-llamadas { list-style: none; margin: 0; padding: 0; }
.sb-llamada {
    display: grid; align-items: center; gap: 6px 16px; padding: 12px 20px; border-bottom: 1px solid var(--cp-borde);
    /* La última columna con ancho fijo: cada llamada es su propia rejilla y así se alinean. */
    grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr) minmax(0, 1.3fr) 108px;
}
.sb-llamada:last-child { border-bottom: 0; }
.sb-ll-quien { display: grid; min-width: 0; }
.sb-ll-nombre { font-weight: 600; color: var(--cp-tinta); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sb-ll-campana { display: flex; align-items: center; gap: 8px; min-width: 0; font-size: 13px; color: var(--cp-tinta); }
.sb-ll-campana-nombre { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sb-punto { width: 10px; height: 10px; border-radius: 50%; flex: none; }
.sb-ll-resultado { display: flex; align-items: center; flex-wrap: wrap; gap: 4px 10px; min-width: 0; }
.sb-ll-error { flex: 1 1 100%; font-size: 12.5px; line-height: 1.4; color: var(--cp-alerta); }
.sb-ll-oir { justify-self: end; display: flex; flex-direction: column; align-items: stretch; gap: 6px; text-align: center; }
.sb-marco { display: inline-flex; align-items: center; gap: 5px; font-size: 12.5px; font-weight: 600; color: var(--cp-tinta); }
.sb-marco i { font-size: 11px; color: var(--cp-acento); }

/* Estado: ícono + texto, nunca solo color (los mismos tonos que Campañas) */
.sb-estado { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-size: 12.5px; font-weight: 600; white-space: nowrap; }
.sb-estado i { font-size: 11px; }
.sb-ll--contestada { background: #dcfce7; color: #166534; }
.sb-ll--ocupado, .sb-ll--no_contesto { background: #fef3c7; color: #92400e; }
.sb-ll--pendiente { background: #eef1f5; color: #475569; }
.sb-ll--marcando { background: #dbeafe; color: #1e40af; }
.sb-ll--fallida { background: #fee2e2; color: #991b1b; }
.cd-dark .sb-ll--contestada { background: rgba(34, 197, 94, .16); color: #86efac; }
.cd-dark .sb-ll--ocupado, .cd-dark .sb-ll--no_contesto { background: rgba(245, 158, 11, .16); color: #fcd34d; }
.cd-dark .sb-ll--pendiente { background: rgba(148, 163, 184, .16); color: #cbd5e1; }
.cd-dark .sb-ll--marcando { background: rgba(59, 130, 246, .18); color: #93c5fd; }
.cd-dark .sb-ll--fallida { background: rgba(239, 68, 68, .18); color: #fca5a5; }

/* Menos ancho: los resultados debajo, y cada llamada en dos renglones */
@container sb (max-width: 1099px) {
    .sb-rejilla { grid-template-columns: minmax(0, 1fr); }
}
@container sb (max-width: 699px) {
    .sb-llamada { grid-template-columns: minmax(0, 1fr) auto; grid-template-areas: "quien oir" "campana campana" "resultado resultado"; padding: 12px 14px; }
    .sb-ll-quien { grid-area: quien; }
    .sb-ll-campana { grid-area: campana; }
    .sb-ll-resultado { grid-area: resultado; }
    .sb-ll-oir { grid-area: oir; flex-direction: row; align-items: center; }
    .sb-panel-cabeza, .sb-panel-cuerpo, .sb-panel-pie { padding-left: 14px; padding-right: 14px; }
    .sb-form-campos { grid-template-columns: 1fr; }
}
@media (max-width: 767px) {
    .sb-titulo { font-size: 1.25rem; }
    .sb-boton, .sb-icono { min-height: 44px; }
    .sb-icono { width: 44px; }
    .sb-elegir { min-height: 44px; }
    .sb-panel-pie .sb-boton { flex: 1 1 100%; }
}
</style>
