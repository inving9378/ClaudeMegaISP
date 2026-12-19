<template>
    <div class="voip-extensiones tc-wrap" :class="{ 'tc-dark': darkMode }">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 class="mb-0">
                <i class="fa fa-phone me-2 text-primary"></i>Extensiones VoIP (PJSIP)
            </h4>
            <div class="d-flex gap-2">
                <button v-if="canSync" class="btn btn-outline-secondary btn-sm" @click="abrirSincronizacion()"
                        title="Compara MegaISP con Asterisk y corrige lo que no coincida">
                    <i class="fa fa-sync-alt me-1"></i> Sincronizar con Asterisk
                </button>
                <button v-if="canCreate" class="btn btn-primary btn-sm" @click="abrirModal()">
                    <i class="fa fa-plus me-1"></i> Nueva extensión
                </button>
            </div>
        </div>

        <!-- Si no se puede consultar, que se diga: antes se quedaban todas en «Desconectada» (19-dic). -->
        <div v-if="estadosCargados === false" class="alert alert-warning py-2 small mb-3" role="status">
            <i class="fa fa-exclamation-triangle me-1"></i>No se pudo consultar qué teléfonos están conectados. Se vuelve a intentar solo cada 10 segundos.
        </div>

        <!-- Tabla -->
        <div class="card">
            <div class="card-body p-0">
                <div v-if="cargando" class="text-center py-5 text-muted">
                    <i class="fa fa-spinner fa-spin me-1"></i> Cargando…
                </div>
                <div v-else-if="extensiones.length === 0" class="text-center py-5 text-muted">
                    <i class="fa fa-phone-slash fa-2x mb-2 d-block"></i>
                    Aún no hay extensiones.<br>
                    <small>Crea la primera con el botón <strong>Nueva extensión</strong>.</small>
                </div>
                <div v-else class="table-responsive">
                    <table class="table table-hover mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Número</th>
                                <th>Nombre</th>
                                <th>Agente</th>
                                <th>Tipo</th>
                                <th>Equipo</th>
                                <th>Estado</th>
                                <th class="text-center">Activa</th>
                                <th class="text-end" style="min-width:180px">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="e in extensiones" :key="e.id">
                                <td class="fw-medium"><code>{{ e.numero }}</code></td>
                                <td>{{ e.nombre }}</td>
                                <!-- Sin dueño = libre para asignarla (28-nov: también al bloquear o dar de baja a su usuario). -->
                                <td class="text-muted">
                                    <template v-if="e.agente_nombre">{{ e.agente_nombre }}</template>
                                    <span v-else class="tc-status is-slate" style="font-size:0.72rem">Libre</span>
                                </td>
                                <td>
                                    <span v-if="e.es_webrtc" class="tc-status is-ok"
                                          :title="e.numero_anterior ? `Antes ${e.numero_anterior}` : 'Teléfono del navegador'">
                                        <i class="fa fa-globe me-1"></i>Teléfono web
                                    </span>
                                    <span v-else class="tc-status" :class="e.tipo_dispositivo === 'softphone' ? 'is-info' : 'is-slate'">
                                        {{ e.tipo_dispositivo === 'softphone' ? 'Softphone' : 'Teléfono IP' }}
                                    </span>
                                </td>
                                <td style="white-space:nowrap">
                                    <span v-if="!estadosCargados" class="text-muted small">—</span>
                                    <template v-else-if="equipos[e.numero]">
                                        <template v-if="equipos[e.numero].tipo === 'fisico'">
                                            <i class="fa fa-phone text-secondary me-1"
                                               :title="equipos[e.numero].user_agent"></i>
                                            <span :title="equipos[e.numero].user_agent" style="cursor:default">
                                                {{ equipos[e.numero].modelo }}
                                            </span>
                                        </template>
                                        <template v-else-if="equipos[e.numero].tipo === 'web'">
                                            <i class="fa fa-globe text-success me-1"
                                               :title="equipos[e.numero].user_agent"></i>
                                            <span :title="equipos[e.numero].user_agent" style="cursor:default">
                                                {{ equipos[e.numero].modelo }}
                                            </span>
                                        </template>
                                        <template v-else-if="equipos[e.numero].tipo === 'softphone'">
                                            <i class="fa fa-laptop text-info me-1"
                                               :title="equipos[e.numero].user_agent"></i>
                                            <span :title="equipos[e.numero].user_agent"
                                                  class="text-info" style="cursor:default">
                                                {{ equipos[e.numero].modelo }}
                                            </span>
                                        </template>
                                        <template v-else>
                                            <i class="fa fa-question-circle text-muted me-1"
                                               :title="equipos[e.numero].user_agent"></i>
                                            <span :title="equipos[e.numero].user_agent"
                                                  class="text-muted small" style="cursor:default">
                                                Desconocido
                                            </span>
                                        </template>
                                    </template>
                                    <span v-else class="text-muted small">
                                        <i class="fa fa-times-circle me-1"></i>Sin registrar
                                    </span>
                                </td>
                                <td>
                                    <span v-if="e.en_asterisk === false" class="text-danger"
                                          title="MegaISP la tiene pero Asterisk no: ningún teléfono puede usarla. Usa «Sincronizar con Asterisk».">
                                        <i class="fa fa-exclamation-triangle me-1"></i>No está en Asterisk
                                    </span>
                                    <span v-else-if="e.provisionado_at || e.en_asterisk" class="text-success">
                                        <i class="fa fa-dot-circle me-1"></i>Provisionada
                                    </span>
                                    <span v-else class="text-warning">
                                        <i class="fa fa-circle-notch me-1"></i>Sin provisionar
                                    </span>
                                    <span v-if="e.en_asterisk !== false && (e.provisionado_at || e.en_asterisk)" class="ms-2">
                                        <span v-if="!estadosCargados" class="tc-status is-slate">
                                            {{ estadosCargados === null ? 'Consultando…' : 'Sin dato' }}
                                        </span>
                                        <span v-else-if="conectadas.includes(e.numero)" class="tc-status is-ok">
                                            <i class="fa fa-wifi me-1"></i>Conectada
                                        </span>
                                        <span v-else class="tc-status is-slate">
                                            Desconectada
                                        </span>
                                    </span>
                                    <span v-if="verificado(e)" class="ms-2">
                                        <span class="tc-status" :class="verificado(e).tono" :title="verificado(e).detalle" data-verificacion>{{ verificado(e).texto }}</span>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <i v-if="canEdit"
                                       :class="e.activo ? 'fa fa-toggle-on text-success' : 'fa fa-toggle-off text-secondary'"
                                       class="fa-lg"
                                       style="cursor:pointer"
                                       :title="e.activo ? 'Desactivar' : 'Activar'"
                                       @click="toggleActiva(e)"></i>
                                    <i v-else
                                       :class="e.activo ? 'fa fa-toggle-on text-success' : 'fa fa-toggle-off text-secondary'"
                                       class="fa-lg"></i>
                                </td>
                                <td class="text-end">
                                    <div class="btn-group btn-group-sm">
                                        <button v-if="canProvision"
                                                class="btn btn-outline-primary"
                                                :disabled="provisionando === e.id"
                                                @click="provisionar(e)"
                                                title="Provisionar en Asterisk">
                                            <i class="fa fa-upload"></i>
                                        </button>
                                        <button v-if="canTest"
                                                class="btn btn-outline-secondary"
                                                :disabled="verificando === e.id"
                                                @click="verificar(e)"
                                                title="Verificar en Asterisk">
                                            <i class="fa fa-search"></i>
                                        </button>
                                        <button v-if="canEdit"
                                                class="btn btn-outline-secondary"
                                                @click="abrirModal(e)"
                                                title="Editar">
                                            <i class="fa fa-pen"></i>
                                        </button>
                                        <button v-if="canDelete"
                                                class="btn btn-outline-danger"
                                                @click="confirmarEliminar(e)"
                                                title="Eliminar">
                                            <i class="fa fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Modal Crear/Editar -->
        <div class="modal fade" id="modalExtension" tabindex="-1" ref="modalEl">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="fa fa-phone me-2"></i>
                            {{ editando ? 'Editar extensión' : 'Nueva extensión' }}
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label small">Tipo</label>
                                <!-- Un aparato no se convierte en teléfono web ni al revés: son segmentos distintos. -->
                                <select class="form-select form-select-sm tc-select" v-model="form.tipo">
                                    <option value="softphone" :disabled="!!editando?.es_webrtc">Softphone (aparato o app con usuario y contraseña)</option>
                                    <option value="telefono_ip" :disabled="!!editando?.es_webrtc">Teléfono IP (aparato físico)</option>
                                    <option value="web" :disabled="!!editando && !editando.es_webrtc">Teléfono web (el del navegador, uno por persona)</option>
                                </select>
                                <div class="form-text small">
                                    <template v-if="esWeb">Teléfonos web: del <strong>2000</strong> al <strong>2999</strong>. Es otro lugar distinto del aparato: lleva un número que no se parezca al de ningún aparato (si existe la 1003, no la 2003). Deja el número vacío y se le da uno disponible; la contraseña se pone sola.</template>
                                    <template v-else>Aparatos: del <strong>1000</strong> al <strong>1999</strong>. Del 2000 al 2999 son teléfonos web, y ninguno se parece al número de un aparato.</template>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Número <span v-if="!esWeb || editando" class="text-danger">*</span></label>
                                <input class="form-control form-control-sm" v-model="form.numero"
                                       :placeholder="esWeb ? (editando ? 'ej. 2101' : 'Automático: uno disponible') : 'ej. 1001'"
                                       :class="{'is-invalid': errores.numero}">
                                <div class="invalid-feedback">{{ errores.numero }}</div>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small">Nombre / descripción <span class="text-danger">*</span></label>
                                <input class="form-control form-control-sm" v-model="form.nombre"
                                       placeholder="ej. Diana Recepción"
                                       :class="{'is-invalid': errores.nombre}">
                                <div class="invalid-feedback">{{ errores.nombre }}</div>
                            </div>

                            <div class="col-md-6" v-if="!esWeb">
                                <label class="form-label small">
                                    Secret / Password <span class="text-danger">*</span>
                                    <small class="text-muted">mínimo 12 caracteres</small>
                                    <small v-if="editando" class="text-muted">(dejar vacío = sin cambio)</small>
                                </label>
                                <div class="input-group input-group-sm">
                                    <input class="form-control" v-model="form.secret"
                                           :type="mostrarSecret ? 'text' : 'password'"
                                           autocomplete="new-password"
                                           :class="{'is-invalid': errores.secret}">
                                    <button class="btn btn-outline-secondary" type="button"
                                            @click="mostrarSecret = !mostrarSecret"
                                            title="Mostrar/ocultar">
                                        <i :class="mostrarSecret ? 'fa fa-eye-slash' : 'fa fa-eye'"></i>
                                    </button>
                                    <button class="btn btn-outline-secondary" type="button"
                                            @click="generarSecret"
                                            title="Generar automáticamente">
                                        <i class="fa fa-rotate-right"></i>
                                    </button>
                                    <div class="invalid-feedback">{{ errores.secret }}</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small">
                                    Agente (usuario del sistema) <span v-if="esWeb" class="text-danger">*</span>
                                </label>
                                <select class="form-select form-select-sm tc-select" v-model="form.user_id"
                                        :class="{'is-invalid': errores.user_id}">
                                    <option :value="null">— Sin asignar —</option>
                                    <option v-for="u in usuarios" :key="u.id" :value="u.id">
                                        {{ u.nombre }}
                                    </option>
                                </select>
                                <div class="invalid-feedback">{{ errores.user_id }}</div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label small">CallerID (opcional)</label>
                                <input class="form-control form-control-sm" v-model="form.callerid"
                                       placeholder='ej. "Diana" <1001>'>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label small">A dónde puede llamar</label>
                                <select class="form-select form-select-sm tc-select" v-model="form.contexto">
                                    <option value="from-internal">Puede llamar a la calle</option>
                                    <option value="from-internal-restringido">Solo internas</option>
                                </select>
                            </div>
                            <div class="col-md-4" v-if="!esWeb">
                                <label class="form-label small">Codecs</label>
                                <input class="form-control form-control-sm" v-model="form.codecs"
                                       placeholder="ulaw,alaw">
                            </div>
                            <div class="col-md-4" v-if="!esWeb">
                                <label class="form-label small">Transporte PJSIP</label>
                                <input class="form-control form-control-sm" v-model="form.transporte"
                                       placeholder="transport-udp" list="voip-transportes">
                                <datalist id="voip-transportes">
                                    <option value="transport-udp">En la oficina (red local)</option>
                                    <option value="transport-externo">Desde fuera de la oficina (Zoiper, celular)</option>
                                </datalist>
                                <div class="form-text small" v-if="form.transporte === 'transport-externo'">
                                    Para teléfonos que se conectan por internet. En el teléfono usa el puerto del transporte externo.
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" v-model="form.activo" id="chkActivoExt">
                                    <label class="form-check-label" for="chkActivoExt">Extensión activa</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="button" class="btn btn-primary btn-sm" @click="guardar" :disabled="guardando">
                            <i class="fa fa-save me-1"></i>
                            {{ guardando ? 'Guardando…' : (editando ? 'Actualizar' : 'Crear extensión') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Sincronizar con Asterisk -->
        <div class="modal fade" tabindex="-1" ref="modalSyncEl">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fa fa-sync-alt me-2"></i>Sincronizar con Asterisk</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div v-if="sync.cargando" class="text-center py-4 text-muted">
                            <i class="fa fa-spinner fa-spin me-1"></i>
                            {{ sync.resultado ? 'Aplicando…' : 'Comparando MegaISP con Asterisk…' }}
                        </div>
                        <template v-else-if="sync.resultado">
                            <p v-if="!sync.resultado.aplicado" class="small text-muted mb-2">
                                Esto es lo que se haría. Nada cambia hasta que presiones «Aplicar».
                            </p>
                            <h6 class="mb-1">{{ sync.resultado.aplicado ? 'Hecho' : 'Cambios' }}
                                <span class="badge bg-secondary ms-1">{{ sync.resultado.tareas.length }}</span></h6>
                            <ul class="small mb-3">
                                <li v-for="(t, i) in sync.resultado.tareas" :key="'t' + i">
                                    <i v-if="sync.resultado.aplicado" class="fa fa-check text-success me-1"></i>{{ t }}
                                </li>
                                <li v-if="!sync.resultado.tareas.length" class="text-muted">Nada que cambiar: ya coinciden.</li>
                            </ul>
                            <template v-if="sync.resultado.pendientes.length">
                                <h6 class="mb-1 text-warning">Necesita a una persona
                                    <span class="badge bg-warning text-dark ms-1">{{ sync.resultado.pendientes.length }}</span></h6>
                                <ul class="small mb-3">
                                    <li v-for="(p, i) in sync.resultado.pendientes" :key="'p' + i">{{ p }}</li>
                                </ul>
                            </template>
                            <template v-if="sync.resultado.fallas.length">
                                <h6 class="mb-1 text-danger">Fallaron</h6>
                                <ul class="small mb-0">
                                    <li v-for="(f, i) in sync.resultado.fallas" :key="'f' + i">{{ f }}</li>
                                </ul>
                            </template>
                        </template>
                        <div v-else-if="sync.error" class="alert alert-danger mb-0">{{ sync.error }}</div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
                        <button v-if="sync.resultado && !sync.resultado.aplicado && sync.resultado.tareas.length"
                                type="button" class="btn btn-primary btn-sm" :disabled="sync.cargando" @click="aplicarSincronizacion()">
                            <i class="fa fa-check me-1"></i> Aplicar {{ sync.resultado.tareas.length }} cambios
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Eliminar -->
        <div class="modal fade" id="modalEliminarExt" tabindex="-1" ref="modalEliminarEl">
            <div class="modal-dialog">
                <div class="modal-content border-danger">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title"><i class="fa fa-trash me-2"></i>Eliminar extensión</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body" v-if="extAEliminar">
                        <p>¿Eliminar la extensión <strong>{{ extAEliminar.numero }} — {{ extAEliminar.nombre }}</strong>?</p>
                        <p v-if="extAEliminar.provisionado_at" class="text-warning small">
                            <i class="fa fa-exclamation-triangle me-1"></i>
                            Se desprovisionará automáticamente de Asterisk.
                        </p>
                        <p class="text-danger small">Esta acción no se puede deshacer.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                        <button type="button" class="btn btn-danger btn-sm"
                                @click="ejecutarEliminar" :disabled="eliminando">
                            {{ eliminando ? 'Eliminando…' : 'Sí, eliminar' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Toast. pointer-events:none en el contenedor: vacío/inactivo (fuera de los ~3.5s
             que dura mostrado) NO debe bloquear clics de nada que ande cerca en esa esquina —
             pasó con la burbuja del mini-teléfono de MegaVoz, tapada por esta misma caja aun
             sin ningún mensaje visible. auto en el .toast mismo para que, cuando sí se muestra,
             su botón de cerrar siga siendo clickeable. -->
        <div class="position-fixed bottom-0 end-0 p-3" style="z-index:11000; pointer-events:none">
            <div ref="toastEl" class="toast align-items-center border-0" role="alert"
                 style="pointer-events:auto"
                 :class="toastTipo === 'error' ? 'text-bg-danger' : 'text-bg-success'">
                <div class="d-flex">
                    <div class="toast-body">{{ toastMsg }}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto"
                            data-bs-dismiss="toast"></button>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import { darkMode } from '../../../hook/appConfig.js';
import { vigilarEstados } from './estadoTelefonos.js';

// «Verificar» es una foto de ese momento: pasado este rato se quita de la fila.
const VERIFICACION_MS = 30 * 1000;

export default {
    name: 'VoipExtensiones',

    props: {
        csrfToken: { type: String, required: true },
        baseUrl:   { type: String, required: true },
    },

    setup() {
        return { darkMode };
    },

    data() {
        return {
            extensiones:    [],
            usuarios:       [],
            cargando:       false,
            guardando:      false,
            eliminando:     false,
            provisionando:  null,
            verificando:    null,
            editando:       null,
            extAEliminar:   null,
            mostrarSecret:  false,
            verificaciones:  {},
            conectadas:      [],
            estadosCargados: null,   // null: aún no contesta la primera consulta; false: falló la última
            equipos:         {},
            dejarDeVigilar:  null,
            toastMsg:        '',
            toastTipo:      'success',
            form:           this.formVacio(),
            errores:        {},
            sync:           { cargando: false, resultado: null, error: '' },
        };
    },

    computed: {
        esWeb()        { return this.form.tipo === 'web'; },
        canCreate()    { return this.$store?.getters?.hasPermission?.('voip.extensiones.create')    ?? false; },
        canEdit()      { return this.$store?.getters?.hasPermission?.('voip.extensiones.edit')      ?? false; },
        canDelete()    { return this.$store?.getters?.hasPermission?.('voip.extensiones.delete')    ?? false; },
        canProvision() { return this.$store?.getters?.hasPermission?.('voip.extensiones.provision') ?? false; },
        canTest()      { return this.$store?.getters?.hasPermission?.('voip.extensiones.test')      ?? false; },
        canSync()      {
            const g = this.$store?.getters;
            return !!(g?.hasPermission?.('voip.extensiones.provision') && g?.hasPermission?.('voip.troncales.provision'));
        },
    },

    mounted() {
        this.cargar();
        this.cargarUsuarios();
        this.dejarDeVigilar = vigilarEstados(() => this.cargarEstados());
    },

    unmounted() {
        this.dejarDeVigilar?.();
    },

    methods: {
        generarSecret() {
            const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789!@#$%';
            this.form.secret = Array.from({ length: 14 }, () =>
                chars[Math.floor(Math.random() * chars.length)]
            ).join('');
            this.mostrarSecret = true;
        },

        formVacio() {
            const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789!@#$%';
            const secret = Array.from({ length: 14 }, () =>
                chars[Math.floor(Math.random() * chars.length)]
            ).join('');
            return {
                numero:          '',
                nombre:          '',
                secret,
                user_id:         null,
                tipo:            'softphone',
                contexto:        'from-internal',
                codecs:          'ulaw,alaw',
                transporte:      'transport-udp',
                callerid:        '',
                activo:          true,
            };
        },

        async cargar() {
            this.cargando = true;
            this.verificaciones = {};   // provisionar, sincronizar o editar cambian lo que se había verificado
            try {
                const r = await fetch(`${this.baseUrl}/extensiones/data`, { headers: this.headers() });
                if (r.ok) this.extensiones = await r.json();
            } finally {
                this.cargando = false;
            }
        },

        async abrirSincronizacion() {
            this.sync = { cargando: true, resultado: null, error: '' };
            bootstrap.Modal.getOrCreateInstance(this.$refs.modalSyncEl).show();
            try {
                const r = await fetch(`${this.baseUrl}/sincronizacion`, { headers: this.headers() });
                const body = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(body.error ?? r.statusText);
                this.sync.resultado = body;
            } catch (e) {
                this.sync.error = 'No se pudo comparar con Asterisk: ' + e.message;
            } finally {
                this.sync.cargando = false;
            }
        },

        async aplicarSincronizacion() {
            this.sync.cargando = true;
            try {
                const r = await fetch(`${this.baseUrl}/sincronizacion`, { method: 'POST', headers: this.headers() });
                const body = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(body.error ?? r.statusText);
                this.sync.resultado = body;
                this.toast(body.fallas?.length ? 'Sincronizado con fallas: revisa la lista' : 'Sincronizado con Asterisk',
                           body.fallas?.length ? 'error' : 'success');
                await this.cargar();
                await this.cargarEstados();
            } catch (e) {
                this.sync.error = 'No se pudo aplicar: ' + e.message;
                this.sync.resultado = null;
            } finally {
                this.sync.cargando = false;
            }
        },

        async cargarUsuarios() {
            const r = await fetch(`${this.baseUrl}/extensiones/usuarios`, { headers: this.headers() });
            if (r.ok) this.usuarios = await r.json();
        },

        async cargarEstados() {
            // La consulta de cada 10 s y la de «Verificar» pueden ir a la vez: si la más vieja contesta al último, no cuenta.
            const turno = this._turnoEstados = (this._turnoEstados ?? 0) + 1;
            let body = null;
            try {
                const r = await fetch(`${this.baseUrl}/extensiones/estados`, { headers: this.headers() });
                if (r.ok) body = await r.json();
            } catch (e) {
                // Sin red o respuesta ilegible: igual que un error, lo dice el aviso de arriba de la tabla.
            }
            if (turno < (this._turnoAplicado ?? 0)) return;
            this._turnoAplicado = turno;
            this.estadosCargados = !! body;
            if (body) {
                this.conectadas = body.conectadas ?? [];
                this.equipos    = body.equipos    ?? {};
            }
            const ahora = Date.now();
            this.verificaciones = Object.fromEntries(Object.entries(this.verificaciones).filter(([, v]) => v.hasta > ahora));
        },

        // La lista sale del registro guardado; «Verificar» le pregunta a Asterisk si lo alcanza en ese momento. Lo
        // verificado solo vale mientras la fila siga como estaba entonces (19-dic: se quedaba pegado al cambiar).
        verificado(e) {
            const v = this.verificaciones[e.id];
            if (! v || v.numero !== e.numero) return null;
            if (v.estado === 'not_found' || (v.estado === 'offline' && e.en_asterisk === false)) {
                return { tono: 'is-bad', texto: 'No existe en Asterisk' };
            }
            if (! ['online', 'offline'].includes(v.estado)) return { tono: 'is-bad', texto: 'No se pudo verificar' };

            const conectada = this.estadosCargados ? this.conectadas.includes(e.numero) : null;
            if (conectada !== null && v.conectada !== null && conectada !== v.conectada) return null;
            if (v.estado === 'online') return conectada === false ? null : { tono: 'is-ok', texto: 'Verificada: conectada' };
            return conectada
                ? { tono: 'is-bad', texto: 'No responde', detalle: 'El teléfono está registrado, pero Asterisk no logra comunicarse con él: puede estar apagado o sin internet.' }
                : { tono: 'is-slate', texto: 'Verificada: desconectada' };
        },

        abrirModal(ext = null) {
            this.errores      = {};
            this.mostrarSecret = false;
            if (ext) {
                this.editando = ext;
                this.form = {
                    numero:          ext.numero,
                    nombre:          ext.nombre,
                    secret:          '',
                    user_id:         ext.user_id,
                    tipo:            ext.es_webrtc ? 'web' : (ext.tipo_dispositivo || 'softphone'),
                    contexto:        ext.contexto,
                    codecs:          ext.codecs,
                    transporte:      ext.transporte,
                    callerid:        ext.callerid || '',
                    activo:          ext.activo,
                };
            } else {
                this.editando = null;
                this.form = this.formVacio();
            }
            bootstrap.Modal.getOrCreateInstance(this.$refs.modalEl).show();
        },

        async guardar() {
            this.errores  = {};
            this.guardando = true;
            const url    = this.editando
                ? `${this.baseUrl}/extensiones/${this.editando.id}`
                : `${this.baseUrl}/extensiones`;
            const method = this.editando ? 'PUT' : 'POST';

            try {
                const r    = await fetch(url, {
                    method,
                    headers: { ...this.headers(), 'Content-Type': 'application/json' },
                    body: JSON.stringify(this.payload()),
                });
                const body = await r.json();

                if (r.status === 422) {
                    // Laravel manda cada error como lista: se muestra el primero, como texto.
                    this.errores = Object.fromEntries(Object.entries(body.errors ?? {})
                        .map(([campo, msj]) => [campo, Array.isArray(msj) ? msj[0] : msj]));
                    return;
                }
                if (!r.ok)           { this.toast('Error: ' + (body.error ?? r.statusText), 'error'); return; }

                bootstrap.Modal.getOrCreateInstance(this.$refs.modalEl).hide();
                this.toast(this.editando ? 'Extensión actualizada'
                    : (this.esWeb ? `Teléfono web ${body.numero} creado` : 'Extensión creada'));
                await this.cargar();
            } finally {
                this.guardando = false;
            }
        },

        // «tipo» del formulario → lo que guarda el servidor (es_webrtc + tipo_dispositivo).
        payload() {
            const { tipo, ...resto } = this.form;
            const esWeb = tipo === 'web';
            return {
                ...resto,
                es_webrtc:        esWeb,
                tipo_dispositivo: esWeb ? 'softphone' : tipo,
                secret:           esWeb && !this.editando ? '' : resto.secret,
            };
        },

        confirmarEliminar(e) {
            this.extAEliminar = e;
            bootstrap.Modal.getOrCreateInstance(this.$refs.modalEliminarEl).show();
        },

        async ejecutarEliminar() {
            if (!this.extAEliminar) return;
            this.eliminando = true;
            try {
                const r = await fetch(`${this.baseUrl}/extensiones/${this.extAEliminar.id}`, {
                    method: 'DELETE', headers: this.headers(),
                });
                bootstrap.Modal.getOrCreateInstance(this.$refs.modalEliminarEl).hide();
                if (r.ok) { this.toast('Extensión eliminada'); await this.cargar(); }
                else      { this.toast('Error al eliminar', 'error'); }
            } finally {
                this.eliminando = false;
            }
        },

        async toggleActiva(e) {
            const previo = e.activo;
            e.activo = !previo;  // feedback inmediato

            try {
                const r    = await fetch(`${this.baseUrl}/extensiones/${e.id}/toggle`, {
                    method: 'PATCH', headers: this.headers(),
                });
                const body = await r.json();
                if (!r.ok || !body.ok) {
                    e.activo = previo;  // rollback
                    this.toast('Error al cambiar estado', 'error');
                } else {
                    e.activo = body.activo;
                    this.toast(body.activo ? `Extensión ${e.numero} activada` : `Extensión ${e.numero} desactivada`);
                    if (body.warning) this.toast('Advertencia: ' + body.warning, 'error');
                }
            } catch {
                e.activo = previo;  // rollback si falla la red
                this.toast('Error de comunicación', 'error');
            }
        },

        async provisionar(e) {
            this.provisionando = e.id;
            try {
                const r    = await fetch(`${this.baseUrl}/extensiones/${e.id}/provisionar`, {
                    method: 'POST', headers: this.headers(),
                });
                const body = await r.json();
                if (body.ok) { this.toast(`Extensión ${e.numero} provisionada`); await this.cargar(); }
                else         { this.toast('Error: ' + (body.error ?? 'Sin detalle'), 'error'); }
            } finally {
                this.provisionando = null;
            }
        },

        async verificar(e) {
            this.verificando = e.id;
            let body = {};
            try {
                const r = await fetch(`${this.baseUrl}/extensiones/${e.id}/verificar`, { headers: this.headers() });
                body = await r.json();
            } catch (err) {
                // Sin red: queda como «No se pudo verificar».
            } finally {
                this.verificando = null;
            }
            // Que la lista diga lo mismo que la verificación (18-dic: decía «online» junto a «Desconectada»). El
            // resultado se apunta después, con lo que la lista dice ya al día.
            await this.cargarEstados();
            this.verificaciones = { ...this.verificaciones, [e.id]: {
                estado: body.estado ?? null, numero: e.numero, hasta: Date.now() + VERIFICACION_MS,
                conectada: this.estadosCargados ? this.conectadas.includes(e.numero) : null,
            } };
        },

        headers() {
            return { 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json' };
        },

        toast(msg, tipo = 'success') {
            this.toastMsg  = msg;
            this.toastTipo = tipo;
            bootstrap.Toast.getOrCreateInstance(this.$refs.toastEl, { delay: 3500 }).show();
        },
    },
};
</script>
