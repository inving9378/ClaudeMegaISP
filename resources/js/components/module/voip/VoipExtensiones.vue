<template>
    <div class="voip-extensiones tc-wrap" :class="{ 'tc-dark': darkMode }">
        <!-- Header -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h4 class="mb-0">
                <i class="fa fa-phone me-2 text-primary"></i>Extensiones VoIP (PJSIP)
            </h4>
            <div class="d-flex flex-wrap gap-2">
                <button v-if="canSync" class="btn btn-outline-secondary btn-sm text-nowrap" @click="abrirSincronizacion()"
                        title="Compara MegaISP con Asterisk y corrige lo que no coincida">
                    <i class="fa fa-sync-alt me-1"></i> Sincronizar con Asterisk
                </button>
                <button v-if="canCreate" class="btn btn-primary btn-sm text-nowrap" @click="abrirModal()">
                    <i class="fa fa-plus me-1"></i> Nueva extensión
                </button>
            </div>
        </div>

        <!-- Si no se puede consultar, que se diga: antes se quedaban todas en «Desconectada» (19-dic). -->
        <div v-if="estadosCargados === false" class="alert alert-warning py-2 small mb-3" role="status">
            <i class="fa fa-exclamation-triangle me-1"></i>No se pudo consultar qué teléfonos están conectados. Se vuelve a intentar solo cada 10 segundos.
        </div>

        <!-- Tabla -->
        <div class="card ve-listado" ref="listado">
            <!-- Buscar y filtrar (24-dic). Todo se resuelve aquí, con la lista que ya está cargada. -->
            <div v-if="extensiones.length" class="ve-barra" role="search" aria-label="Buscar y filtrar extensiones">
                <div class="ve-buscar">
                    <i class="fa fa-search" aria-hidden="true"></i>
                    <input type="search" class="form-control" v-model="filtros.buscar" ref="buscar"
                           placeholder="Número, nombre, agente o equipo"
                           aria-label="Buscar por número, nombre, agente o equipo"
                           autocomplete="off" spellcheck="false">
                </div>
                <select class="form-select tc-select" v-model="filtros.tipo" aria-label="Filtrar por tipo de teléfono">
                    <option value="">Tipo: todos</option>
                    <option value="web">Teléfono web</option>
                    <option value="ip">Teléfono IP</option>
                    <option value="softphone">Softphone</option>
                </select>
                <select class="form-select tc-select" v-model="filtros.conexion" aria-label="Filtrar por conexión"
                        :disabled="!estadosCargados"
                        :title="estadosCargados ? null : 'Todavía no se sabe qué teléfonos están conectados'">
                    <option value="">Conexión: todas</option>
                    <option value="si">Conectadas</option>
                    <option value="no">Desconectadas</option>
                </select>
                <select class="form-select tc-select" v-model="filtros.agente" aria-label="Filtrar por agente">
                    <option value="">Agente: todos</option>
                    <option value="con">Con agente</option>
                    <option value="libre">Libres</option>
                </select>
                <select class="form-select tc-select" v-model="filtros.estado" aria-label="Filtrar por estado">
                    <option value="">Estado: todos</option>
                    <option value="activa">Activas</option>
                    <option value="inactiva">Desactivadas</option>
                    <option value="falta">No están en Asterisk</option>
                    <option value="sin_provisionar">Sin provisionar</option>
                </select>
                <button v-if="hayFiltros" type="button" class="tc-btn" @click="quitarFiltros()">
                    <i class="fa fa-times" aria-hidden="true"></i> Quitar filtros
                </button>
            </div>
            <!-- Para el lector de pantalla: cuántas quedan al buscar o filtrar, también cuando no queda ninguna. -->
            <div v-if="extensiones.length" class="visually-hidden" role="status" data-anuncio>{{ anuncio }}</div>
            <div class="card-body p-0">
                <!-- Al recargar (guardar, eliminar, provisionar) la lista se queda a la vista: solo la primera carga espera. -->
                <div v-if="cargando && extensiones.length === 0" class="text-center py-5 text-muted">
                    <i class="fa fa-spinner fa-spin me-1"></i> Cargando…
                </div>
                <div v-else-if="extensiones.length === 0" class="text-center py-5 text-muted">
                    <i class="fa fa-phone-slash fa-2x mb-2 d-block"></i>
                    Aún no hay extensiones.<br>
                    <small>Crea la primera con el botón <strong>Nueva extensión</strong>.</small>
                </div>
                <div v-else-if="filtradas.length === 0" class="text-center py-5 text-muted" data-sin-resultados>
                    <i class="fa fa-search fa-2x mb-2 d-block" aria-hidden="true"></i>
                    Ninguna extensión coincide con lo que buscas.<br>
                    <button type="button" class="tc-btn mt-3" @click="quitarFiltros()">
                        <i class="fa fa-times" aria-hidden="true"></i> Quitar filtros
                    </button>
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
                            <tr v-for="e in visibles" :key="e.id">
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
                                    <small v-if="!estadosCargados" class="text-muted">—</small>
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
                                    <small v-else class="text-muted">
                                        <i class="fa fa-times-circle me-1" aria-hidden="true"></i>Sin registrar
                                    </small>
                                </td>
                                <!-- El estado va en <strong>: en oscuro todo <span> sale blanco y «No está en Asterisk» se veía igual que «Provisionada». -->
                                <td>
                                    <div class="ve-estado">
                                        <strong v-if="situacion(e) === 'falta'" class="ve-situacion is-bad"
                                                title="MegaISP la tiene pero Asterisk no: ningún teléfono puede usarla. Usa «Sincronizar con Asterisk».">
                                            <i class="fa fa-exclamation-triangle me-1" aria-hidden="true"></i>No está en Asterisk
                                        </strong>
                                        <strong v-else-if="situacion(e) === 'provisionada'" class="ve-situacion is-ok">
                                            <i class="fa fa-dot-circle me-1" aria-hidden="true"></i>Provisionada
                                        </strong>
                                        <strong v-else class="ve-situacion is-warn">
                                            <i class="fa fa-circle-notch me-1" aria-hidden="true"></i>Sin provisionar
                                        </strong>
                                        <template v-if="situacion(e) === 'provisionada'">
                                            <span v-if="!estadosCargados" class="tc-status is-slate">
                                                {{ estadosCargados === null ? 'Consultando…' : 'Sin dato' }}
                                            </span>
                                            <span v-else-if="conectadas.includes(e.numero)" class="tc-status is-ok">
                                                <i class="fa fa-wifi me-1" aria-hidden="true"></i>Conectada
                                            </span>
                                            <span v-else class="tc-status is-slate">
                                                Desconectada
                                            </span>
                                        </template>
                                        <span v-if="verificado(e)" class="tc-status" :class="verificado(e).tono" :title="verificado(e).detalle" data-verificacion>{{ verificado(e).texto }}</span>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <button v-if="canEdit" type="button" class="ve-interruptor" role="switch"
                                            :aria-checked="e.activo ? 'true' : 'false'"
                                            :aria-label="`Extensión ${e.numero} activa`"
                                            :title="e.activo ? 'Desactivar' : 'Activar'"
                                            :disabled="cambiando.includes(e.id)"
                                            @click="toggleActiva(e)">
                                        <i :class="e.activo ? 'fa fa-toggle-on text-success' : 'fa fa-toggle-off text-secondary'"
                                           class="fa-lg" aria-hidden="true"></i>
                                    </button>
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
                                                title="Provisionar en Asterisk" :aria-label="`Provisionar en Asterisk la extensión ${e.numero}`">
                                            <i class="fa fa-upload"></i>
                                        </button>
                                        <button v-if="canTest"
                                                class="btn btn-outline-secondary"
                                                :disabled="verificando === e.id"
                                                @click="verificar(e)"
                                                title="Verificar en Asterisk" :aria-label="`Verificar en Asterisk la extensión ${e.numero}`">
                                            <i class="fa fa-search"></i>
                                        </button>
                                        <button v-if="canEdit"
                                                class="btn btn-outline-secondary"
                                                @click="abrirModal(e)"
                                                title="Editar" :aria-label="`Editar la extensión ${e.numero}`">
                                            <i class="fa fa-pen"></i>
                                        </button>
                                        <button v-if="canDelete"
                                                class="btn btn-outline-danger"
                                                @click="confirmarEliminar(e)"
                                                title="Eliminar" :aria-label="`Eliminar la extensión ${e.numero}`">
                                            <i class="fa fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div v-if="filtradas.length" class="ve-pie">
                <div class="ve-resumen" data-resumen>{{ resumen }}</div>
                <div v-if="filtradas.length > tamanos[0]" class="ve-paginacion">
                    <label class="ve-por-pagina">
                        Por página
                        <select class="form-select tc-select" v-model.number="porPagina">
                            <option v-for="t in tamanos" :key="t" :value="t">{{ t }}</option>
                        </select>
                    </label>
                    <nav v-if="paginas > 1" class="ve-paginas" aria-label="Páginas de la lista de extensiones">
                        <button type="button" class="tc-btn" :disabled="paginaActual <= 1" @click="irAPagina(paginaActual - 1)">
                            <i class="fa fa-chevron-left" aria-hidden="true"></i> Anterior
                        </button>
                        <div class="ve-pagina-actual" data-pagina>Página {{ paginaActual }} de {{ paginas }}</div>
                        <button type="button" class="tc-btn" :disabled="paginaActual >= paginas" @click="irAPagina(paginaActual + 1)">
                            Siguiente <i class="fa fa-chevron-right" aria-hidden="true"></i>
                        </button>
                    </nav>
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
                                            title="Generar automáticamente" aria-label="Generar una contraseña automáticamente">
                                        <i class="fa fa-redo" aria-hidden="true"></i>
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

        <aviso-voip :aviso="aviso" @cerrar="aviso = null" />
    </div>
</template>

<script>
import { darkMode } from '../../../hook/appConfig.js';
import { vigilarEstados } from './estadoTelefonos.js';
import { porQueFallo } from './porQueFallo.js';
import AvisoVoip from './AvisoVoip.vue';

// «Verificar» es una foto de ese momento: pasado este rato se quita de la fila.
const VERIFICACION_MS = 30 * 1000;

// Lista: cuántas por página se pueden elegir, y la búsqueda sin distinguir mayúsculas ni acentos.
const TAMANOS = [10, 25, 50, 100];
const POR_PAGINA = 25;
const sinAcentos = (t) => String(t ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
const tipoDe = (e) => (e.es_webrtc ? 'web' : (e.tipo_dispositivo === 'softphone' ? 'softphone' : 'ip'));
// Lo que dice la columna «Estado» de cada fila; los filtros «Estado» y «Conexión» usan esta misma regla.
const situacionDe = (e) => (e.en_asterisk === false ? 'falta' : ((e.provisionado_at || e.en_asterisk) ? 'provisionada' : 'sin_provisionar'));
const ESTADOS = {
    activa:          (e) => !! e.activo,
    inactiva:        (e) => ! e.activo,
    falta:           (e) => situacionDe(e) === 'falta',
    sin_provisionar: (e) => situacionDe(e) === 'sin_provisionar',
};
// Al cambiar de página desde el pie, la lista sube hasta quedar bajo la barra fija de arriba (scroll-margin-top del CSS).
const BAJO_LA_BARRA = 84;

export default {
    name: 'VoipExtensiones',

    components: { AvisoVoip },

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
            aviso:           null,   // lo que se le dice a la persona al terminar una acción
            form:           this.formVacio(),
            errores:        {},
            sync:           { cargando: false, resultado: null, error: '' },
            filtros:        { buscar: '', tipo: '', conexion: '', agente: '', estado: '' },
            pagina:         1,
            paginaDe:       '',      // con qué búsqueda y filtros se eligió esa página (firmaLista)
            fijas:          { de: '', ids: [] },   // filas que se quedan a la vista aunque dejen de pasar el filtro de estado
            cambiando:      [],      // extensiones con el interruptor «Activa» esperando respuesta
            porPagina:      POR_PAGINA,
            tamanos:        TAMANOS,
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

        hayFiltros() { return Object.values(this.filtros).some((v) => String(v).trim() !== ''); },

        // Las que pasan la búsqueda y los filtros, en el orden en que llegaron (por número).
        filtradas() {
            const palabras = sinAcentos(this.filtros.buscar).split(/\s+/).filter(Boolean);
            const { tipo, agente, estado } = this.filtros;
            // Sin saber quién está conectado no se filtra por conexión (saldría vacía una lista que no lo está) ni se
            // busca por equipo (la columna tampoco lo muestra).
            const conexion = this.estadosCargados ? this.filtros.conexion : '';
            const fijas = this.fijas.de === this.firmaLista() ? this.fijas.ids : [];
            return this.extensiones.filter((e) => {
                if (tipo && tipoDe(e) !== tipo) return false;
                // «Conectada» y «Desconectada» solo lo dicen las provisionadas: las demás no entran en ninguno de los dos.
                if (conexion && (situacionDe(e) !== 'provisionada'
                    || this.conectadas.includes(e.numero) !== (conexion === 'si'))) return false;
                if (agente && !! e.agente_nombre !== (agente === 'con')) return false;
                if (estado && ! ESTADOS[estado]?.(e) && ! fijas.includes(e.id)) return false;
                if (! palabras.length) return true;
                const texto = sinAcentos([e.numero, e.nombre, e.agente_nombre, e.numero_anterior,
                    this.estadosCargados ? this.equipos[e.numero]?.modelo : null].filter(Boolean).join(' '));
                return palabras.every((p) => texto.includes(p));
            });
        },

        tamano()       { return Number(this.porPagina) || POR_PAGINA; },
        paginas()      { return Math.max(1, Math.ceil(this.filtradas.length / this.tamano)); },
        // La página elegida vale para la búsqueda y los filtros con que se eligió: al cambiarlos se empieza por la
        // primera. Y si la lista se acorta (una extensión eliminada) no se queda fuera de rango.
        paginaActual() {
            return this.paginaDe === this.firmaLista() ? Math.min(Math.max(1, this.pagina), this.paginas) : 1;
        },
        visibles() {
            const desde = (this.paginaActual - 1) * this.tamano;
            return this.filtradas.slice(desde, desde + this.tamano);
        },

        resumen() {
            const n = this.filtradas.length;
            const total = this.extensiones.length;
            const desde = (this.paginaActual - 1) * this.tamano + 1;
            const rango = `${desde}–${desde + this.visibles.length - 1}`;
            if (! this.hayFiltros) return `${rango} de ${total} ${total === 1 ? 'extensión' : 'extensiones'}`;
            return `${rango} de ${n} ${n === 1 ? 'encontrada' : 'encontradas'} · ${total} en total`;
        },

        anuncio() {
            if (this.filtradas.length) return this.resumen;
            return this.hayFiltros ? 'Ninguna extensión coincide con lo que buscas.' : '';
        },
    },

    watch: {
        filtros:   { deep: true, handler: 'alCambiarLaLista' },
        porPagina: 'alCambiarLaLista',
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

        situacion(e) { return situacionDe(e); },

        // Cambió la búsqueda, un filtro o cuántas se ven: la página elegida y las filas retenidas se olvidan. Deshacer
        // el cambio no regresa a ellas: se empieza otra vez por la primera página, con el filtro valiendo para todas.
        alCambiarLaLista() {
            this.paginaDe = '';
            this.fijas = { de: '', ids: [] };
        },

        quitarFiltros() {
            this.filtros = { buscar: '', tipo: '', conexion: '', agente: '', estado: '' };
            this.alCambiarLaLista();
            // El botón desaparece al quitarlos: el foco pasa al buscador en vez de perderse.
            this.$nextTick(() => this.$refs.buscar?.focus());
        },

        // Con un filtro de estado puesto, la fila que se acaba de cambiar se queda donde está (hasta cambiar de filtro
        // o recargar): si desapareciera, la de abajo subiría bajo el cursor y un segundo clic la cambiaría también.
        fijar(id) {
            const de = this.firmaLista();
            this.fijas = { de, ids: this.fijas.de === de ? [...this.fijas.ids, id] : [id] };
        },

        firmaLista() { return JSON.stringify([this.filtros, this.porPagina]); },

        irAPagina(n) {
            this.pagina = n;
            this.paginaDe = this.firmaLista();
            // Los botones están al pie: la página nueva se lee desde arriba de la lista.
            this.$nextTick(() => {
                const lista = this.$refs.listado;
                if (lista && lista.getBoundingClientRect().top < BAJO_LA_BARRA) lista.scrollIntoView({ block: 'start', behavior: 'instant' });
            });
        },

        async cargar() {
            this.cargando = true;
            this.verificaciones = {};   // provisionar, sincronizar o editar cambian lo que se había verificado
            try {
                const r = await fetch(`${this.baseUrl}/extensiones/data`, { headers: this.headers() });
                if (r.ok) {
                    this.extensiones = await r.json();
                    this.fijas = { de: '', ids: [] };   // lista nueva: los filtros vuelven a valer para todas
                }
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
                           body.fallas?.length ? 'warning' : 'success');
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
                }).catch(() => null);
                const body = await r?.json().catch(() => ({}));

                if (r?.status === 422) {
                    // Laravel manda cada error como lista: se muestra el primero, como texto.
                    this.errores = Object.fromEntries(Object.entries(body.errors ?? {})
                        .map(([campo, msj]) => [campo, Array.isArray(msj) ? msj[0] : msj]));
                    return;
                }
                if (!r?.ok) { this.toast('No se pudo guardar la extensión', 'error', porQueFallo(r, body)); return; }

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
                }).catch(() => null);
                bootstrap.Modal.getOrCreateInstance(this.$refs.modalEliminarEl).hide();
                if (r?.ok) {
                    // Se quita de la vista ya: la recarga tarda lo que tarde Asterisk y la fila seguía ahí con sus botones.
                    const id = this.extAEliminar.id;
                    this.extensiones = this.extensiones.filter((x) => x.id !== id);
                    this.toast('Extensión eliminada');
                    await this.cargar();
                }
                else {
                    const body = await r?.json().catch(() => ({}));
                    this.toast(`No se pudo eliminar la extensión ${this.extAEliminar.numero}`, 'error', porQueFallo(r, body));
                }
            } finally {
                this.eliminando = false;
            }
        },

        async toggleActiva(e) {
            if (this.cambiando.includes(e.id)) return;   // un cambio a la vez por extensión
            const previo = e.activo;
            this.fijar(e.id);
            this.cambiando = [...this.cambiando, e.id];
            e.activo = !previo;  // feedback inmediato
            // La lista pudo recargarse mientras contesta el servidor: el resultado va a la fila de ahora, no a la vieja.
            const fila = () => this.extensiones.find((x) => x.id === e.id) ?? e;

            try {
                const r    = await fetch(`${this.baseUrl}/extensiones/${e.id}/toggle`, {
                    method: 'PATCH', headers: this.headers(),
                }).catch(() => null);
                const body = await r?.json().catch(() => ({}));
                if (!r?.ok || !body.ok) {
                    fila().activo = previo;  // rollback
                    this.toast(`No se pudo ${previo ? 'desactivar' : 'activar'} la extensión ${e.numero}`, 'error', porQueFallo(r, body));
                } else {
                    fila().activo = body.activo;
                    const listo = `Extensión ${e.numero} ${body.activo ? 'activada' : 'desactivada'}`;
                    if (body.warning) this.toast(`${listo}, pero Asterisk no tomó el cambio`, 'warning', body.warning);
                    else this.toast(listo);
                }
            } finally {
                this.cambiando = this.cambiando.filter((id) => id !== e.id);
            }
        },

        async provisionar(e) {
            this.provisionando = e.id;
            try {
                const r    = await fetch(`${this.baseUrl}/extensiones/${e.id}/provisionar`, {
                    method: 'POST', headers: this.headers(),
                }).catch(() => null);
                const body = await r?.json().catch(() => ({}));
                if (body?.ok) { this.toast(`Extensión ${e.numero} provisionada en Asterisk`); await this.cargar(); }
                else          { this.toast(`No se pudo provisionar la extensión ${e.numero}`, 'error', porQueFallo(r, body)); }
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

        toast(texto, tipo = 'success', detalle = '') {
            this.aviso = { texto, tipo, detalle };
        },
    },
};
</script>

<style>
/* Extensiones: buscar, filtrar y paginar la lista. Colores del tema de la pantalla (--tc-*); los del
   estado son propios porque los compartidos no llegan a 4.5:1 como texto sobre la fila. */
.voip-extensiones { --ve-ok: #15803d; --ve-warn: #b45309; --ve-bad: #b91c1c; }
.voip-extensiones.tc-dark { --ve-ok: #4ade80; --ve-warn: #fbbf24; --ve-bad: #fca5a5; }

.voip-extensiones .ve-listado { overflow: hidden; scroll-margin-top: 84px; container-type: inline-size; }

.voip-extensiones .ve-barra {
    display: flex; flex-wrap: wrap; align-items: center; gap: 8px;
    padding: 12px 16px; border-bottom: 1px solid var(--tc-line);
}
.voip-extensiones .ve-barra .form-control,
.voip-extensiones .ve-barra .form-select,
.voip-extensiones .ve-pie .form-select {
    height: 36px; padding-top: 0; padding-bottom: 0; font-size: 13px; border-radius: 9px;
}
.voip-extensiones .ve-buscar { position: relative; flex: 1 1 240px; min-width: 200px; }
.voip-extensiones .ve-buscar > i {
    position: absolute; left: 12px; top: 50%; transform: translateY(-50%);
    font-size: 12px; color: var(--tc-muted); pointer-events: none;
}
.voip-extensiones .ve-buscar > .form-control { padding-left: 32px; }
.voip-extensiones .ve-barra > .form-select { flex: 0 1 auto; width: auto; min-width: 0; text-overflow: ellipsis; }
.voip-extensiones .ve-barra > .form-select:disabled { opacity: .55; cursor: not-allowed; }
.voip-extensiones .ve-barra > .tc-btn { height: 36px; white-space: nowrap; }

.voip-extensiones .ve-pie {
    display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px 20px;
    padding: 12px 16px; border-top: 1px solid var(--tc-line);
    font-size: 13px; color: var(--tc-muted); font-variant-numeric: tabular-nums;
}
.voip-extensiones .ve-paginacion { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 20px; margin-left: auto; }
.voip-extensiones .ve-por-pagina { display: inline-flex; align-items: center; gap: 8px; margin: 0; font-weight: 400; }
.voip-extensiones .ve-por-pagina .form-select { width: auto; }
.voip-extensiones .ve-paginas { display: inline-flex; align-items: center; gap: 10px; }
.voip-extensiones .ve-pagina-actual { white-space: nowrap; }

/* El foco se ve también en oscuro, donde el borde de foco del tema queda tapado por el del modo oscuro. */
.voip-extensiones .tc-btn:focus-visible,
.voip-extensiones .ve-interruptor:focus-visible,
.voip-extensiones .ve-barra .form-control:focus-visible,
.voip-extensiones .ve-barra .form-select:focus-visible,
.voip-extensiones .ve-pie .form-select:focus-visible { outline: 2px solid var(--tc-accent); outline-offset: 2px; }

.voip-extensiones td code {
    padding: 0; background: none; color: var(--tc-ink);
    font-size: 13px; font-weight: 600; font-variant-numeric: tabular-nums;
}
.voip-extensiones td .tc-status { white-space: nowrap; }
/* Provisionada y conectada: una sobre otra; en una sola línea cuando la lista es ancha y caben sin apretar los nombres. */
.voip-extensiones .ve-estado { display: flex; flex-direction: column; align-items: flex-start; gap: 6px; }
@container (min-width: 1320px) {
    .voip-extensiones .ve-estado { flex-direction: row; flex-wrap: wrap; align-items: center; gap: 6px 8px; }
}
.voip-extensiones .ve-situacion { font-weight: 500; white-space: nowrap; }
.voip-extensiones .ve-situacion.is-ok,   .voip-extensiones .ve-situacion.is-ok i   { color: var(--ve-ok); }
.voip-extensiones .ve-situacion.is-warn, .voip-extensiones .ve-situacion.is-warn i { color: var(--ve-warn); }
.voip-extensiones .ve-situacion.is-bad,  .voip-extensiones .ve-situacion.is-bad i  { color: var(--ve-bad); }
.voip-extensiones .ve-interruptor {
    padding: 4px 6px; border: 0; border-radius: 8px; background: none; line-height: 1; cursor: pointer;
}
.voip-extensiones .ve-interruptor:disabled { opacity: .5; cursor: progress; }
/* «Sin registrar»: el texto y su icono del mismo tamaño (una regla global fija el icono en 12px). */
.voip-extensiones td small.text-muted { font-size: 12px; }

@media (max-width: 575.98px) {
    .voip-extensiones .ve-buscar { flex-basis: 100%; }
    .voip-extensiones .ve-barra > .form-select { flex: 1 1 calc(50% - 4px); padding-left: 10px; padding-right: 28px; background-position: right 9px center; }
    .voip-extensiones .ve-barra .form-control,
    .voip-extensiones .ve-barra .form-select,
    .voip-extensiones .ve-barra > .tc-btn { height: 40px; }
    .voip-extensiones .ve-barra > .tc-btn { flex: 1 1 100%; justify-content: center; }
    .voip-extensiones .ve-paginacion { margin-left: 0; width: 100%; justify-content: space-between; }
}
/* Cuando la tabla no cabe en la lista (teléfono, tableta, ventana angosta) no se aprieta palabra por palabra:
   conserva su ancho, se recorre de lado y el número se queda a la vista. */
/* Lista angosta (tableta): el buscador en su renglón y los cuatro filtros parejos en el siguiente, sin uno colgando. */
@container (min-width: 576px) and (max-width: 1020px) {
    .voip-extensiones .ve-buscar { flex-basis: 100%; }
    .voip-extensiones .ve-barra > .form-select { flex: 1 1 0; }
}
@container (max-width: 1020px) {
    .voip-extensiones .ve-listado table { min-width: 1080px; }
    .voip-extensiones .ve-listado thead th:first-child,
    .voip-extensiones .ve-listado tbody td:first-child { position: sticky; left: 0; z-index: 1; }
    /* La raya que la separa de lo que pasa por debajo va aparte: la sombra de la celda es de Bootstrap (con ella pinta su fondo). */
    .voip-extensiones .ve-listado thead th:first-child::after,
    .voip-extensiones .ve-listado tbody td:first-child::after {
        content: ""; position: absolute; top: 0; right: 0; bottom: 0; width: 1px; background: var(--tc-line);
    }
    .voip-extensiones .ve-listado tbody td:first-child { background: var(--tc-surface); }
    .voip-extensiones .ve-listado tbody tr:nth-child(even) td:first-child { background: var(--tc-zebra); }
    .voip-extensiones .ve-listado tbody tr:hover td:first-child { background: var(--tc-line); }
}
</style>
