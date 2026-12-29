<template>
    <div class="voip-troncales tc-wrap" :class="{ 'tc-dark': darkMode }">
        <header class="vt-head">
            <div class="vt-head-txt">
                <h4 class="vt-titulo"><i class="fa fa-sitemap" aria-hidden="true"></i> Troncales</h4>
                <p class="vt-sub">Las líneas con tu proveedor de telefonía: por aquí entran y salen las llamadas.</p>
            </div>
            <div class="vt-head-btns">
                <button v-if="canTest" type="button" class="btn btn-outline-secondary btn-sm" @click="probarConexion" :disabled="probando">
                    <i class="fa fa-plug me-1" aria-hidden="true"></i>{{ probando ? 'Probando…' : 'Probar central' }}
                </button>
                <button v-if="canTest" type="button" class="btn btn-outline-secondary btn-sm"
                        @click="abrirDiagnostico($event)" title="Por qué no entra o no sale una llamada, en texto para copiar">
                    <i class="fa fa-stethoscope me-1" aria-hidden="true"></i>Diagnóstico
                </button>
                <button v-if="canCreate" type="button" class="btn btn-primary btn-sm" @click="abrirModal(null, $event)">
                    <i class="fa fa-plus me-1" aria-hidden="true"></i>Nueva troncal
                </button>
            </div>
        </header>

        <div v-if="testConexion" class="vt-aviso" :class="testConexion.ok ? 'is-ok' : 'is-bad'" role="status">
            <i :class="testConexion.ok ? 'fa fa-check-circle' : 'fa fa-times-circle'" aria-hidden="true"></i>
            <div>
                <strong v-if="testConexion.ok">La central responde (Asterisk {{ testConexion.version ?? 'N/D' }}).</strong>
                <strong v-else>La central no responde.</strong>
                <p>{{ testConexion.ok ? 'El estado de cada línea está en la tabla de abajo.' : testConexion.error }}</p>
            </div>
            <button type="button" class="vt-cerrar" aria-label="Cerrar aviso" @click="testConexion = null"><i class="fa fa-times" aria-hidden="true"></i></button>
        </div>

        <div v-if="avisoCentral" class="vt-aviso" :class="avisoCentral.clase" role="status">
            <i :class="avisoCentral.icono" aria-hidden="true"></i>
            <div>
                <strong>{{ avisoCentral.titulo }}</strong>
                <p>{{ avisoCentral.texto }}</p>
            </div>
        </div>

        <section class="vt-card" aria-labelledby="vt-lista-titulo">
            <div class="vt-card-head">
                <h5 id="vt-lista-titulo" class="vt-card-titulo">Líneas</h5>
                <p v-if="comprobadoEn" class="vt-revisado" aria-live="off">
                    Estado revisado {{ haceTexto }}
                    <button type="button" class="vt-link" @click="revisarEstados(true)" :disabled="revisando">
                        {{ revisando ? 'revisando…' : 'Revisar ahora' }}
                    </button>
                </p>
            </div>

            <div v-if="cargando && ! troncales.length" class="vt-vacio" role="status">
                <i class="fa fa-spinner fa-spin" aria-hidden="true"></i> Cargando troncales…
            </div>
            <div v-else-if="errorLista && ! troncales.length" class="vt-vacio" role="alert">
                <p class="vt-vacio-titulo">No se pudo cargar la lista.</p>
                <p>{{ errorLista }}</p>
                <button type="button" class="btn btn-outline-secondary btn-sm" @click="cargar">Intentar de nuevo</button>
            </div>
            <div v-else-if="! troncales.length" class="vt-vacio">
                <p class="vt-vacio-titulo">Todavía no hay troncales.</p>
                <p>Una troncal es la línea con tu proveedor (por ejemplo, Servnet). Sin ella no entran ni salen llamadas a la calle.</p>
                <button v-if="canCreate" type="button" class="btn btn-primary btn-sm" @click="abrirModal(null, $event)">
                    <i class="fa fa-plus me-1" aria-hidden="true"></i>Nueva troncal
                </button>
            </div>

            <template v-else>
                <!-- Pantalla ancha: tabla -->
                <div class="table-responsive d-none d-md-block">
                    <table class="table mb-0 vt-tabla">
                        <thead>
                            <tr>
                                <th scope="col">Troncal</th>
                                <th scope="col">Estado</th>
                                <th scope="col">Llamadas</th>
                                <th scope="col">Servidor</th>
                                <th scope="col" class="text-center">Activa</th>
                                <th v-if="canEdit || canDelete" scope="col" class="text-end"><span class="visually-hidden">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="t in troncales" :key="t.id">
                                <td>
                                    <div class="vt-nombre">{{ t.nombre }}</div>
                                    <div v-if="t.proveedor" class="vt-tenue">{{ t.proveedor }}</div>
                                </td>
                                <td class="vt-col-estado">
                                    <strong class="vt-estado" :class="claseEstado(t)">
                                        <i :class="iconoEstado(t)" aria-hidden="true"></i>{{ estadoDe(t).texto }}
                                    </strong>
                                    <div v-if="detalleVisible(t)" class="vt-detalle">{{ estadoDe(t).detalle }}</div>
                                    <button v-if="puedeAplicar(t)" type="button" class="vt-link" @click="aplicar(t)" :disabled="!!ocupado[t.id]">
                                        <i class="fa fa-sync-alt me-1" aria-hidden="true"></i>Aplicar en Asterisk
                                    </button>
                                </td>
                                <td>
                                    <div>{{ direccionTexto(t.direccion) }}</div>
                                    <div v-if="t.did" class="vt-tenue">Número {{ t.did }}</div>
                                    <div v-if="t.grupo_entrante_nombre" class="vt-tenue">Timbra en «{{ t.grupo_entrante_nombre }}»</div>
                                </td>
                                <td>
                                    <div class="vt-host">{{ t.host }}<template v-if="t.puerto && t.puerto != 5060">:{{ t.puerto }}</template></div>
                                    <div class="vt-tenue">{{ t.tipo === 'registro' ? `Con usuario ${t.usuario || '(falta)'}` : 'Por IP fija' }}</div>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="vt-switch" role="switch"
                                            :aria-checked="t.activo ? 'true' : 'false'"
                                            :aria-label="`${t.nombre}: troncal activa`"
                                            :disabled="! canEdit || !! ocupado[t.id]"
                                            :title="canEdit ? (t.activo ? 'Apagar' : 'Prender') : ''"
                                            @click="toggleActivo(t)">
                                        <span class="vt-switch-knob" aria-hidden="true"></span>
                                    </button>
                                </td>
                                <td v-if="canEdit || canDelete" class="text-end text-nowrap">
                                    <div class="btn-group btn-group-sm">
                                        <button v-if="canEdit" type="button" class="btn btn-outline-secondary vt-icono"
                                                :aria-label="`Editar ${t.nombre}`" title="Editar" @click="abrirModal(t, $event)">
                                            <i class="fa fa-pen" aria-hidden="true"></i>
                                        </button>
                                        <button v-if="canDelete" type="button" class="btn btn-outline-danger vt-icono"
                                                :aria-label="`Eliminar ${t.nombre}`" title="Eliminar" @click="confirmarEliminar(t, $event)">
                                            <i class="fa fa-trash" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Celular: una tarjeta por troncal, el estado primero -->
                <ul class="vt-lista d-md-none">
                    <li v-for="t in troncales" :key="`m${t.id}`" class="vt-item">
                        <div class="vt-item-fila">
                            <div>
                                <div class="vt-nombre">{{ t.nombre }}</div>
                                <div class="vt-tenue">{{ direccionTexto(t.direccion) }} · {{ t.host }}</div>
                            </div>
                            <button type="button" class="vt-switch" role="switch"
                                    :aria-checked="t.activo ? 'true' : 'false'"
                                    :aria-label="`${t.nombre}: troncal activa`"
                                    :disabled="! canEdit || !! ocupado[t.id]"
                                    @click="toggleActivo(t)">
                                <span class="vt-switch-knob" aria-hidden="true"></span>
                            </button>
                        </div>
                        <strong class="vt-estado" :class="claseEstado(t)">
                            <i :class="iconoEstado(t)" aria-hidden="true"></i>{{ estadoDe(t).texto }}
                        </strong>
                        <div v-if="detalleVisible(t)" class="vt-detalle">{{ estadoDe(t).detalle }}</div>
                        <div class="vt-item-acciones">
                            <button v-if="puedeAplicar(t)" type="button" class="btn btn-outline-secondary btn-sm" @click="aplicar(t)" :disabled="!!ocupado[t.id]">
                                <i class="fa fa-sync-alt me-1" aria-hidden="true"></i>Aplicar en Asterisk
                            </button>
                            <button v-if="canEdit" type="button" class="btn btn-outline-secondary btn-sm" @click="abrirModal(t, $event)">
                                <i class="fa fa-pen me-1" aria-hidden="true"></i>Editar
                            </button>
                            <button v-if="canDelete" type="button" class="btn btn-outline-danger btn-sm" @click="confirmarEliminar(t, $event)">
                                <i class="fa fa-trash me-1" aria-hidden="true"></i>Eliminar
                            </button>
                        </div>
                    </li>
                </ul>
            </template>
        </section>

        <!-- Alta / edición -->
        <div class="modal fade" id="modalTroncal" tabindex="-1" ref="modalEl" aria-labelledby="vt-form-titulo" aria-modal="true" role="dialog">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <form class="modal-content" novalidate @submit.prevent="guardar">
                    <div class="modal-header">
                        <h5 id="vt-form-titulo" class="modal-title">{{ editando ? `Editar «${editando.nombre}»` : 'Nueva troncal' }}</h5>
                        <button type="button" class="btn-close" aria-label="Cerrar" data-bs-dismiss="modal" :disabled="guardando"></button>
                    </div>
                    <div class="modal-body">
                        <div v-if="errorModal" class="vt-aviso is-bad" role="alert">
                            <i class="fa fa-times-circle" aria-hidden="true"></i>
                            <div><strong>No se guardó.</strong><p>{{ errorModal }}</p></div>
                        </div>

                        <fieldset class="vt-grupo" :disabled="guardando">
                            <legend>Datos del proveedor</legend>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="vt-f-nombre">Nombre <span class="vt-req" aria-hidden="true">*</span></label>
                                    <input id="vt-f-nombre" ref="campo_nombre" class="form-control form-control-sm" v-model.trim="form.nombre"
                                           placeholder="ej. Servnet salida" required maxlength="100"
                                           :class="{ 'is-invalid': errores.nombre }" :aria-invalid="!! errores.nombre"
                                           aria-describedby="vt-e-nombre">
                                    <div id="vt-e-nombre" class="invalid-feedback">{{ errores.nombre }}</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="vt-f-proveedor">Proveedor <span class="vt-opc">(opcional)</span></label>
                                    <input id="vt-f-proveedor" class="form-control form-control-sm" v-model.trim="form.proveedor"
                                           placeholder="ej. Servnet" maxlength="100">
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="vt-f-tipo">Cómo se conecta</label>
                                    <select id="vt-f-tipo" class="form-select form-select-sm tc-select" v-model="form.tipo" aria-describedby="vt-a-tipo">
                                        <option value="registro">Con usuario y contraseña</option>
                                        <option value="ip">Por IP fija</option>
                                    </select>
                                    <div id="vt-a-tipo" class="form-text">
                                        {{ form.tipo === 'registro' ? 'El proveedor te dio un usuario y una contraseña para esta línea.' : 'El proveedor reconoce la IP de tu servidor; no hay contraseña.' }}
                                    </div>
                                </div>
                                <div class="col-8 col-md-9">
                                    <label class="form-label" for="vt-f-host">Servidor del proveedor <span class="vt-req" aria-hidden="true">*</span></label>
                                    <input id="vt-f-host" ref="campo_host" class="form-control form-control-sm" v-model.trim="form.host"
                                           placeholder="sip.proveedor.com o una IP" required maxlength="255" autocomplete="off"
                                           :class="{ 'is-invalid': errores.host }" :aria-invalid="!! errores.host"
                                           aria-describedby="vt-e-host">
                                    <div id="vt-e-host" class="invalid-feedback">{{ errores.host }}</div>
                                </div>
                                <div class="col-4 col-md-3">
                                    <label class="form-label" for="vt-f-puerto">Puerto</label>
                                    <input id="vt-f-puerto" ref="campo_puerto" class="form-control form-control-sm" v-model.number="form.puerto"
                                           type="number" min="1" max="65535" inputmode="numeric" placeholder="5060"
                                           :class="{ 'is-invalid': errores.puerto }" :aria-invalid="!! errores.puerto"
                                           aria-describedby="vt-e-puerto">
                                    <div id="vt-e-puerto" class="invalid-feedback">{{ errores.puerto }}</div>
                                </div>
                                <template v-if="form.tipo === 'registro'">
                                    <div class="col-md-6">
                                        <label class="form-label" for="vt-f-usuario">Usuario <span class="vt-req" aria-hidden="true">*</span></label>
                                        <input id="vt-f-usuario" ref="campo_usuario" class="form-control form-control-sm" v-model.trim="form.usuario"
                                               autocomplete="off" required maxlength="100" placeholder="el que te dio el proveedor"
                                               :class="{ 'is-invalid': errores.usuario }" :aria-invalid="!! errores.usuario"
                                               aria-describedby="vt-e-usuario">
                                        <div id="vt-e-usuario" class="invalid-feedback">{{ errores.usuario }}</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="vt-f-secret">
                                            Contraseña <span v-if="! secretOpcional" class="vt-req" aria-hidden="true">*</span>
                                        </label>
                                        <div class="input-group input-group-sm has-validation">
                                            <input id="vt-f-secret" ref="campo_secret" class="form-control" v-model="form.secret"
                                                   :type="mostrarSecret ? 'text' : 'password'" autocomplete="new-password"
                                                   :required="! secretOpcional"
                                                   :placeholder="secretOpcional ? 'Guardada: déjala vacía para no cambiarla' : ''"
                                                   :class="{ 'is-invalid': errores.secret }" :aria-invalid="!! errores.secret"
                                                   aria-describedby="vt-e-secret">
                                            <button class="btn btn-outline-secondary" type="button"
                                                    :aria-label="mostrarSecret ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                                                    :aria-pressed="mostrarSecret ? 'true' : 'false'"
                                                    @click="mostrarSecret = ! mostrarSecret">
                                                <i :class="mostrarSecret ? 'fa fa-eye-slash' : 'fa fa-eye'" aria-hidden="true"></i>
                                            </button>
                                            <div id="vt-e-secret" class="invalid-feedback">{{ errores.secret }}</div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </fieldset>

                        <fieldset class="vt-grupo" :disabled="guardando">
                            <legend>Llamadas</legend>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="vt-f-direccion">Qué llamadas pasan por aquí</label>
                                    <select id="vt-f-direccion" class="form-select form-select-sm tc-select" v-model="form.direccion">
                                        <option value="ambas">Entrantes y salientes</option>
                                        <option value="entrante">Solo entrantes</option>
                                        <option value="saliente">Solo salientes</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="vt-f-did">Número de la línea <span class="vt-opc">(opcional)</span></label>
                                    <input id="vt-f-did" class="form-control form-control-sm" v-model.trim="form.did"
                                           inputmode="tel" maxlength="50" placeholder="ej. 5551234567">
                                </div>
                                <div class="col-12" v-if="form.direccion !== 'saliente'">
                                    <label class="form-label" for="vt-f-grupo">Dónde timbran las llamadas que entran</label>
                                    <select id="vt-f-grupo" class="form-select form-select-sm tc-select" v-model="form.grupo_entrante_id"
                                            :class="{ 'is-invalid': errores.grupo_entrante_id }" :aria-invalid="!! errores.grupo_entrante_id"
                                            aria-describedby="vt-a-grupo vt-e-grupo">
                                        <option :value="null">En ningún grupo (las reparte el plan de marcado)</option>
                                        <option v-for="g in gruposEntrada" :key="g.id" :value="g.id">
                                            {{ g.nombre }} — {{ g.miembros?.length ?? 0 }} {{ (g.miembros?.length ?? 0) === 1 ? 'teléfono' : 'teléfonos' }}{{ g.activo ? '' : ' (apagado: elige otro)' }}
                                        </option>
                                    </select>
                                    <div id="vt-e-grupo" class="invalid-feedback">{{ errores.grupo_entrante_id }}</div>
                                    <div id="vt-a-grupo" class="form-text">Solo los grupos activos. Se arman en VoIP → Grupos de timbrado.</div>
                                </div>
                            </div>
                        </fieldset>

                        <details class="vt-tecnico" :open="tecnicoAbierto" @toggle="tecnicoAbierto = $event.target.open">
                            <summary>Opciones técnicas <span class="vt-opc">— normalmente no se tocan</span></summary>
                            <fieldset class="row g-3 mt-1" :disabled="guardando">
                                <div class="col-md-6">
                                    <label class="form-label" for="vt-f-contexto">Contexto de Asterisk</label>
                                    <input id="vt-f-contexto" class="form-control form-control-sm" v-model.trim="form.contexto" placeholder="from-trunk" maxlength="100">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="vt-f-transporte">Transporte</label>
                                    <input id="vt-f-transporte" class="form-control form-control-sm" v-model.trim="form.transporte"
                                           placeholder="transport-udp" maxlength="100" list="vt-transportes">
                                    <datalist id="vt-transportes">
                                        <option value="transport-udp">UDP (el normal)</option>
                                        <option value="transport-externo">IP pública del servidor</option>
                                    </datalist>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="vt-f-codecs">Codecs</label>
                                    <input id="vt-f-codecs" class="form-control form-control-sm" v-model.trim="form.codecs" placeholder="ulaw,alaw" maxlength="100">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="vt-f-proposito">Uso especial (MegaVoz)</label>
                                    <select id="vt-f-proposito" class="form-select form-select-sm tc-select" v-model="form.proposito">
                                        <option :value="null">Ninguno</option>
                                        <option value="registro_ucm">Registro UCM (entrada de llamadas)</option>
                                        <!-- Las campañas ya no eligen troncal: salen por la de Campañas/Blaster → Config. VoIP.
                                             Solo se muestra si la troncal ya lo tenía, para no perder el dato al editar. -->
                                        <option v-if="form.proposito && form.proposito.startsWith('saliente_')" :value="form.proposito">{{ propositoEtiqueta(form.proposito) }} (ya no se usa)</option>
                                    </select>
                                </div>
                            </fieldset>
                        </details>

                        <div class="vt-activa">
                            <button type="button" class="vt-switch" role="switch" id="vt-f-activo"
                                    :aria-checked="form.activo ? 'true' : 'false'" aria-labelledby="vt-f-activo-lbl"
                                    aria-describedby="vt-f-activo-ayuda" :disabled="guardando"
                                    @click="form.activo = ! form.activo">
                                <span class="vt-switch-knob" aria-hidden="true"></span>
                            </button>
                            <div>
                                <div id="vt-f-activo-lbl" class="vt-activa-lbl">{{ form.activo ? 'Prendida' : 'Apagada' }}</div>
                                <div id="vt-f-activo-ayuda" class="vt-tenue">
                                    {{ form.activo ? 'Al guardar se carga en Asterisk y se registra con el proveedor.' : 'Se guarda sin cargarla en Asterisk: no hace ni recibe llamadas.' }}
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <p v-if="guardando" class="vt-progreso me-auto" role="status">
                            <i class="fa fa-spinner fa-spin me-1" aria-hidden="true"></i>{{ progresoTexto }}
                        </p>
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal" :disabled="guardando">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-sm" :disabled="guardando">
                            {{ guardando ? 'Guardando…' : (editando ? 'Guardar cambios' : 'Crear troncal') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Eliminar -->
        <div class="modal fade" id="modalEliminar" tabindex="-1" ref="modalEliminarEl" aria-labelledby="vt-del-titulo" aria-modal="true" role="dialog">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 id="vt-del-titulo" class="modal-title">Eliminar troncal</h5>
                        <button type="button" class="btn-close" aria-label="Cerrar" data-bs-dismiss="modal" :disabled="eliminando"></button>
                    </div>
                    <div class="modal-body" v-if="troncalAEliminar">
                        <p>¿Eliminar <strong>{{ troncalAEliminar.nombre }}</strong>?</p>
                        <p class="vt-tenue mb-0">Se quita también de Asterisk: deja de hacer y recibir llamadas. No se puede deshacer.</p>
                        <div v-if="errorEliminar" class="vt-aviso is-bad mt-3 mb-0" role="alert">
                            <i class="fa fa-times-circle" aria-hidden="true"></i>
                            <div><strong>No se eliminó.</strong><p>{{ errorEliminar }}</p></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal" :disabled="eliminando">Cancelar</button>
                        <button type="button" class="btn btn-danger btn-sm" @click="ejecutarEliminar" :disabled="eliminando">
                            {{ eliminando ? 'Eliminando…' : 'Sí, eliminar' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Confirmar (genérico, devuelve una promesa) -->
        <div class="modal fade" id="modalConfirmar" tabindex="-1" ref="modalConfirmarEl" aria-labelledby="vt-conf-titulo" aria-modal="true" role="dialog">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 id="vt-conf-titulo" class="modal-title">{{ confirmacion.titulo }}</h5>
                        <button type="button" class="btn-close" aria-label="Cerrar" @click="responderConfirm(false)"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-0">{{ confirmacion.texto }}</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="responderConfirm(false)">Cancelar</button>
                        <button type="button" class="btn btn-primary btn-sm" @click="responderConfirm(true)">{{ confirmacion.boton }}</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Diagnóstico de llamadas: lo que en prod no se puede ver en la consola de Asterisk -->
        <div class="modal fade" id="modalDiagnostico" tabindex="-1" ref="modalDiagEl" aria-labelledby="vt-diag-titulo" aria-modal="true" role="dialog">
            <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 id="vt-diag-titulo" class="modal-title"><i class="fa fa-stethoscope me-2" aria-hidden="true"></i>Diagnóstico de llamadas</h5>
                        <button type="button" class="btn-close" aria-label="Cerrar" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small mb-2">
                            Para saber qué pasa con una llamada: pulsa <b>Grabar llamada de prueba</b>, haz la llamada
                            (que te llamen o marca afuera) y luego <b>Ver resultado</b>. Copia el texto y pásalo a soporte.
                        </p>
                        <div v-if="diag.grabando" class="vt-aviso is-warn" role="status">
                            <i class="fa fa-circle" aria-hidden="true"></i>
                            <div><strong>Grabando desde las {{ diag.grabando }}.</strong><p>Haz la llamada de prueba ahora (se apaga sola en 10 minutos).</p></div>
                        </div>
                        <pre class="vt-diag" aria-live="polite">{{ diag.cargando ? 'Consultando la central…' : diag.texto }}</pre>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="cargarDiagnostico" :disabled="diag.cargando">
                            <i class="fa fa-sync me-1" aria-hidden="true"></i>Actualizar
                        </button>
                        <button v-if="! diag.grabando" type="button" class="btn btn-outline-secondary btn-sm" @click="grabarDiagnostico('iniciar')" :disabled="diag.cargando">
                            <i class="fa fa-circle me-1" aria-hidden="true"></i>Grabar llamada de prueba
                        </button>
                        <button v-else type="button" class="btn btn-primary btn-sm" @click="grabarDiagnostico('detener')" :disabled="diag.cargando">
                            <i class="fa fa-stop me-1" aria-hidden="true"></i>Ver resultado
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="copiarDiagnostico" :disabled="! diag.texto">
                            <i class="fa fa-copy me-1" aria-hidden="true"></i>Copiar
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Avisos. Sin contenedor que tape clics: solo existe mientras hay un aviso (antes una
             caja invisible tapaba la burbuja del mini-teléfono de MegaVoz). -->
        <div v-if="aviso" class="vt-toast" :class="`is-${aviso.tipo}`" :role="aviso.tipo === 'error' ? 'alert' : 'status'">
            <i :class="aviso.tipo === 'error' ? 'fa fa-times-circle' : (aviso.tipo === 'info' ? 'fa fa-info-circle' : 'fa fa-check-circle')" aria-hidden="true"></i>
            <p>{{ aviso.texto }}</p>
            <button type="button" class="vt-cerrar" aria-label="Cerrar aviso" @click="cerrarAviso"><i class="fa fa-times" aria-hidden="true"></i></button>
        </div>
    </div>
</template>

<script>
import { darkMode } from '../../../hook/appConfig.js';

// Estados que vienen de EstadoTroncales (backend). Mientras alguno siga «en camino» la pantalla
// pregunta seguido; si no, cada 30 s.
const EN_CAMINO = ['cargando', 'registrando', 'sin_cargar'];
const REVISION_RAPIDA_MS = 5000;
const REVISION_NORMAL_MS = 30000;
// Cuánto tiempo después de un cambio se sigue revisando seguido (con la central saturada, cargar
// una troncal tardó ~2 min en dev el 3-dic).
const VENTANA_RAPIDA_MS = 5 * 60 * 1000;
// Justo después de un cambio las primeras revisiones van seguidas, diga lo que diga el estado: a los
// 1.5, 3, 5, 8 y 12 s. Asterisk registra la troncal un segundo después de guardar (hasta 10 s las que
// se cargaron antes del 29-dic) y el proveedor contesta enseguida. Antes la primera revisión llegaba a
// los 5 s, o a los 30 si la pantalla aún decía «Registrada» o «Rechazada».
const REVISIONES_PRONTAS_MS = [1500, 1500, 2000, 3000, 4000];
// Las que no se usaron en este tiempo se descartan (p. ej. la pestaña quedó oculta tras el cambio).
const VIGENCIA_PRONTAS_MS = 30000;

export default {
    name: 'VoipTroncales',

    props: {
        csrfToken: { type: String, required: true },
        baseUrl:   { type: String, required: true },
    },

    setup() {
        return { darkMode };
    },

    data() {
        return {
            troncales:       [],
            grupos:          [],
            central:         null,
            diag:            { texto: '', grabando: null, cargando: false },
            cargando:        false,
            errorLista:      '',
            revisando:       false,
            comprobadoEn:    null,
            ahora:           Date.now(),
            rapidoHasta:     0,
            prontas:         [],
            prontasHasta:    0,
            desmontado:      false,
            temporizador:    null,
            reloj:           null,
            guardando:       false,
            progresoTexto:   '',
            errorModal:      '',
            eliminando:      false,
            errorEliminar:   '',
            probando:        false,
            editando:        null,
            troncalAEliminar:null,
            mostrarSecret:   false,
            tecnicoAbierto:  false,
            testConexion:    null,
            // Troncales con una orden en curso (interruptor, aplicar): no se acepta otro clic hasta
            // que responda (un segundo clic mandaba otra orden y la regresaba a como estaba).
            ocupado:         {},
            confirmacion:    { titulo: '', texto: '', boton: 'Continuar' },
            confirmResolver: null,
            disparador:      null,
            aviso:           null,
            avisoTimer:      null,
            form:            this.formVacio(),
            errores:         {},
        };
    },

    computed: {
        // Solo un grupo activo recibe las llamadas de una troncal (12-dic). El que ya tenía, aunque esté
        // apagado, se sigue viendo para que el selector no quede en blanco.
        gruposEntrada() {
            return this.grupos.filter(g => g.activo || g.id === this.form.grupo_entrante_id);
        },
        canCreate()    { return this.$store?.getters?.hasPermission?.('voip.troncales.create')    ?? false; },
        canEdit()      { return this.$store?.getters?.hasPermission?.('voip.troncales.edit')      ?? false; },
        canDelete()    { return this.$store?.getters?.hasPermission?.('voip.troncales.delete')    ?? false; },
        canProvision() { return this.$store?.getters?.hasPermission?.('voip.troncales.provision') ?? false; },
        canTest()      { return this.$store?.getters?.hasPermission?.('voip.troncales.test')      ?? false; },

        // Al editar, la contraseña vacía conserva la guardada.
        secretOpcional() { return !! (this.editando && this.editando.tiene_secret && this.editando.tipo === 'registro'); },

        haceTexto() {
            const s = Math.max(0, Math.round((this.ahora - this.comprobadoEn) / 1000));
            if (s < 10) return 'hace un momento';
            if (s < 60) return `hace ${s} s`;
            return `hace ${Math.round(s / 60)} min`;
        },

        avisoCentral() {
            const a = this.central?.ataque;
            if (a?.ataque) {
                const ip = a.ips?.[0] ? ` (sobre todo desde ${a.ips[0].ip})` : '';
                return {
                    clase: 'is-bad', icono: 'fa fa-shield-alt',
                    titulo: 'La central está recibiendo un ataque.',
                    texto: `En el último minuto llegaron ${a.por_minuto.toLocaleString('es-MX')} intentos de entrar con usuarios falsos${ip}. ` +
                        'Mientras dure, Asterisk contesta lento y cargar una troncal puede tardar unos minutos. ' +
                        (a.protegida
                            ? 'La protección está instalada y bloquea a quien insiste; si este aviso no se quita en unos minutos, abre el Diagnóstico.'
                            : 'Para bloquearlo, en Módulos → VoIP pulsa «Instalar dependencias»: instala la protección.'),
                };
            }
            if (this.central?.pendientes?.length) {
                return {
                    clase: 'is-wait', icono: 'fa fa-hourglass-half',
                    titulo: 'Asterisk tiene cambios por aplicar.',
                    texto: 'Estaba ocupado con otra recarga. Se aplican solos en cuanto termine (se reintenta cada minuto).',
                };
            }
            return null;
        },
    },

    mounted() {
        this.cargar();
        this.cargarGrupos();
        this.reloj = setInterval(() => { this.ahora = Date.now(); }, 5000);
        document.addEventListener('visibilitychange', this.alCambiarVisibilidad);

        // Mientras se guarda no se cierra el formulario (antes Cancelar lo cerraba y el guardado
        // seguía por detrás; al reabrirlo el botón seguía en «Guardando…»).
        this.$refs.modalEl.addEventListener('hide.bs.modal', (e) => { if (this.guardando) e.preventDefault(); });
        this.$refs.modalEliminarEl.addEventListener('hide.bs.modal', (e) => { if (this.eliminando) e.preventDefault(); });
        this.$refs.modalConfirmarEl.addEventListener('hidden.bs.modal', () => this.responderConfirm(false));
        [this.$refs.modalEl, this.$refs.modalEliminarEl, this.$refs.modalDiagEl].forEach(el =>
            el.addEventListener('hidden.bs.modal', () => this.devolverFoco()));
        this.$refs.modalEl.addEventListener('shown.bs.modal', () => this.$refs.campo_nombre?.focus());
    },

    unmounted() {
        // Una consulta en camino termina después de salir de la pantalla: sin esta marca volvía a
        // programar revisiones que ya nadie cancelaba.
        this.desmontado = true;
        clearTimeout(this.temporizador);
        clearInterval(this.reloj);
        clearTimeout(this.avisoTimer);
        document.removeEventListener('visibilitychange', this.alCambiarVisibilidad);
    },

    methods: {
        formVacio() {
            return {
                nombre:            '',
                proveedor:         '',
                tipo:              'registro',
                direccion:         'saliente',
                proposito:         null,
                host:              '',
                puerto:            5060,
                usuario:           '',
                secret:            '',
                contexto:          'from-trunk',
                did:               '',
                grupo_entrante_id: null,
                codecs:            'ulaw,alaw',
                transporte:        'transport-udp',
                activo:            true,
            };
        },

        // ── Pedidos al servidor ─────────────────────────────────────────────
        // Nunca truena: con un 504 de nginx (HTML) o sin red devuelve un resultado que se puede
        // explicar. Antes `r.json()` fallaba callado y el botón volvía como si nada.
        async pedir(url, { method = 'GET', body = null, espera = 30000 } = {}) {
            const ctrl  = new AbortController();
            const timer = setTimeout(() => ctrl.abort(), espera);
            try {
                const r = await fetch(url, {
                    method,
                    headers: { ...this.headers(), ...(body ? { 'Content-Type': 'application/json' } : {}) },
                    body: body ? JSON.stringify(body) : null,
                    signal: ctrl.signal,
                });
                let datos = null;
                if ((r.headers.get('content-type') || '').includes('application/json')) {
                    try { datos = await r.json(); } catch { datos = null; }
                }
                return { ok: r.ok, status: r.status, datos: datos ?? {}, json: datos !== null };
            } catch (e) {
                return { ok: false, status: 0, datos: {}, json: false, falla: e?.name === 'AbortError' ? 'tiempo' : 'red' };
            } finally {
                clearTimeout(timer);
            }
        },

        porQueFallo(res) {
            if (res.falla === 'tiempo') return 'El servidor tardó demasiado en contestar.';
            if (res.falla === 'red') return 'No hay conexión con el servidor. Revisa tu internet e intenta de nuevo.';
            if (res.status === 403) return 'No tienes permiso para hacer esto.';
            if (res.status === 419) return 'Tu sesión venció: recarga la página (F5) e intenta de nuevo.';
            if (! res.json || res.status >= 502) return `El servidor tardó demasiado o falló (código ${res.status}).`;
            return res.datos.error || res.datos.message || `El servidor respondió con el código ${res.status}.`;
        },

        // ── Lista y estado ─────────────────────────────────────────────────
        async cargar() {
            this.cargando = true;
            const res = await this.pedir(`${this.baseUrl}/troncales/data`);
            this.cargando = false;
            if (res.ok && Array.isArray(res.datos)) {
                this.troncales  = res.datos;
                this.errorLista = '';
                this.comprobadoEn = Date.now();
                this.ahora = Date.now();
                this.revisarEstados();
            } else {
                this.errorLista = this.porQueFallo(res);
            }
        },

        async cargarGrupos() {
            const res = await this.pedir(`${this.baseUrl}/grupos-timbrado/data`);
            if (res.ok && Array.isArray(res.datos)) this.grupos = res.datos;
        },

        async revisarEstados(aMano = false) {
            clearTimeout(this.temporizador);
            if (this.revisando || this.desmontado) return;
            this.revisando = true;
            const res = await this.pedir(`${this.baseUrl}/troncales/estados`, { espera: 20000 });
            this.revisando = false;
            if (this.desmontado) return;
            if (res.ok && res.datos.troncales) {
                this.troncales.forEach(t => {
                    if (res.datos.troncales[t.id]) t.estado = res.datos.troncales[t.id];
                });
                this.central      = res.datos.central ?? null;
                this.comprobadoEn = Date.now();
                this.ahora        = Date.now();
            } else if (aMano) {
                this.avisar(`No se pudo revisar el estado: ${this.porQueFallo(res)}`, 'error');
            }
            this.programarRevision();
        },

        programarRevision() {
            clearTimeout(this.temporizador);
            if (this.desmontado || document.hidden) return;
            if (Date.now() > this.prontasHasta) this.prontas = [];
            const enCamino = this.troncales.some(t => t.activo && EN_CAMINO.includes(t.estado?.estado));
            const rapido = enCamino && Date.now() < this.rapidoHasta;
            const pronta = this.prontas[0];
            this.temporizador = setTimeout(() => {
                // Una revisión pronta se gasta cuando de verdad consulta: no al programarla (se
                // reprograma seguido) ni si hay otra consulta en camino (esa reprograma al terminar).
                if (pronta !== undefined && ! this.revisando) this.prontas.shift();
                this.revisarEstados();
            }, pronta ?? (rapido ? REVISION_RAPIDA_MS : REVISION_NORMAL_MS));
        },

        // Después de un cambio en Asterisk: unas revisiones enseguida y luego seguido unos minutos.
        seguirDeCerca() {
            this.prontas = [...REVISIONES_PRONTAS_MS];
            this.prontasHasta = Date.now() + VIGENCIA_PRONTAS_MS;
            this.rapidoHasta = Date.now() + VENTANA_RAPIDA_MS;
            this.programarRevision();
        },

        alCambiarVisibilidad() {
            if (document.hidden) clearTimeout(this.temporizador);
            else this.revisarEstados();
        },

        estadoDe(t) {
            return t.estado || { estado: 'desconocido', texto: 'Sin datos', detalle: null };
        },

        claseEstado(t) {
            return {
                registrada: 'is-ok', por_ip: 'is-ok',
                registrando: 'is-wait', cargando: 'is-wait',
                rechazada: 'is-bad', sin_central: 'is-bad',
                sin_cargar: 'is-warn',
                inactiva: 'is-off',
            }[this.estadoDe(t).estado] || 'is-off';
        },

        iconoEstado(t) {
            return {
                registrada: 'fa fa-check-circle', por_ip: 'fa fa-check-circle',
                registrando: 'fa fa-circle-notch fa-spin', cargando: 'fa fa-circle-notch fa-spin',
                rechazada: 'fa fa-times-circle', sin_central: 'fa fa-times-circle',
                sin_cargar: 'fa fa-exclamation-circle',
                inactiva: 'fa fa-power-off',
            }[this.estadoDe(t).estado] || 'fa fa-question-circle';
        },

        detalleVisible(t) {
            const e = this.estadoDe(t);
            return !! e.detalle && ! ['registrada', 'inactiva'].includes(e.estado);
        },

        puedeAplicar(t) {
            return this.canProvision && t.activo && ['sin_cargar', 'rechazada', 'sin_central'].includes(this.estadoDe(t).estado);
        },

        direccionTexto(d) {
            return { ambas: 'Entrantes y salientes', entrante: 'Solo entrantes', saliente: 'Solo salientes' }[d] || d;
        },

        // ── Alta / edición ─────────────────────────────────────────────────
        abrirModal(troncal = null, ev = null) {
            this.disparador    = ev?.currentTarget ?? document.activeElement;
            this.errores       = {};
            this.errorModal    = '';
            this.mostrarSecret = false;
            if (troncal) {
                this.editando = troncal;
                this.form = {
                    nombre:            troncal.nombre,
                    proveedor:         troncal.proveedor || '',
                    tipo:              troncal.tipo,
                    direccion:         troncal.direccion,
                    proposito:         troncal.proposito ?? null,
                    host:              troncal.host,
                    puerto:            troncal.puerto,
                    usuario:           troncal.usuario || '',
                    secret:            '',
                    contexto:          troncal.contexto,
                    did:               troncal.did || '',
                    grupo_entrante_id: troncal.grupo_entrante_id ?? null,
                    codecs:            troncal.codecs,
                    transporte:        troncal.transporte,
                    activo:            !! troncal.activo,
                };
                // Si alguien ya movió algo técnico, que se vea.
                const base = this.formVacio();
                this.tecnicoAbierto = ['contexto', 'codecs', 'transporte'].some(c => (troncal[c] || base[c]) !== base[c]) || !! troncal.proposito;
            } else {
                this.editando = null;
                this.form = this.formVacio();
                this.tecnicoAbierto = false;
            }
            bootstrap.Modal.getOrCreateInstance(this.$refs.modalEl).show();
        },

        validar() {
            const e = {};
            const f = this.form;
            if (! f.nombre) e.nombre = 'Ponle un nombre para reconocerla.';
            if (! f.host) e.host = 'Falta el servidor del proveedor.';
            else if (/\s/.test(f.host)) e.host = 'El servidor va sin espacios (ej. sip.proveedor.com).';
            if (f.puerto !== '' && f.puerto !== null && (! Number.isInteger(f.puerto) || f.puerto < 1 || f.puerto > 65535)) {
                e.puerto = 'Del 1 al 65535 (normalmente 5060).';
            }
            if (f.tipo === 'registro') {
                if (! f.usuario) e.usuario = 'Falta el usuario que te dio el proveedor.';
                if (! f.secret && ! this.secretOpcional) e.secret = 'Falta la contraseña que te dio el proveedor.';
                else if (f.secret && f.secret.length < 4) e.secret = 'Muy corta: mínimo 4 caracteres.';
            }
            return e;
        },

        enfocarPrimerError() {
            this.$nextTick(() => {
                const primero = ['nombre', 'host', 'puerto', 'usuario', 'secret'].find(c => this.errores[c]);
                this.$refs[`campo_${primero}`]?.focus();
            });
        },

        cambiaAsterisk() {
            if (! this.editando) return false;
            if (this.form.secret) return true; // contraseña nueva siempre se vuelve a cargar
            return ['host', 'puerto', 'usuario', 'tipo', 'codecs', 'transporte']
                .some(c => String(this.form[c] ?? '') !== String(this.editando[c] ?? ''));
        },

        async guardar() {
            if (this.guardando) return;
            this.errorModal = '';
            this.errores = this.validar();
            if (Object.keys(this.errores).length) {
                this.enfocarPrimerError();
                return;
            }

            if (this.editando && this.editando.activo && this.form.activo && this.cambiaAsterisk()) {
                const ok = await this.pedirConfirm({
                    titulo: 'Volver a cargar la troncal',
                    texto: 'Con estos cambios la troncal se vuelve a cargar en Asterisk y se registra de nuevo con el proveedor. ' +
                        'Las llamadas en curso no se cortan; las nuevas pueden esperar unos segundos (con la central saturada, unos minutos).',
                    boton: 'Guardar y volver a cargar',
                });
                if (! ok) return;
            }

            const editando = this.editando;
            this.guardando = true;
            this.progresoTexto = this.form.activo ? 'Guardando y cargando en Asterisk…' : 'Guardando…';
            const res = await this.pedir(
                editando ? `${this.baseUrl}/troncales/${editando.id}` : `${this.baseUrl}/troncales`,
                { method: editando ? 'PUT' : 'POST', body: this.form, espera: 45000 },
            );

            if (res.status === 422) {
                this.guardando = false;
                const errs = res.datos.errors ?? {};
                this.errores = Object.fromEntries(Object.entries(errs).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v]));
                // Con «Solo salientes» el grupo de entrada no se ve (12-dic): su error va arriba, no a un campo escondido.
                const conLugar = ['nombre', 'host', 'puerto', 'usuario', 'secret'].concat(this.form.direccion !== 'saliente' ? ['grupo_entrante_id'] : []);
                const sinCampo = Object.keys(this.errores).filter(k => ! conLugar.includes(k));
                if (sinCampo.length) this.errorModal = sinCampo.map(k => this.errores[k]).join(' ');
                this.enfocarPrimerError();
                return;
            }

            if (! res.ok && (res.falla === 'tiempo' || res.status >= 502 || (! res.json && res.status !== 0))) {
                // La central tardó: puede que sí se haya guardado. Se revisa antes de dejar reintentar
                // (un segundo «Crear» hacía una troncal duplicada).
                this.progresoTexto = 'El servidor tardó en contestar; revisando si se guardó…';
                await this.cargar();
                this.guardando = false;
                const quedo = editando
                    ? null
                    : this.troncales.find(t => t.nombre.toLowerCase() === this.form.nombre.toLowerCase());
                if (quedo) {
                    this.cerrarFormulario();
                    this.avisar(`«${quedo.nombre}» sí se guardó. Asterisk la sigue cargando: su estado se actualiza solo.`, 'info');
                    this.seguirDeCerca();
                } else {
                    this.errorModal = editando
                        ? 'El servidor tardó en contestar. Ya recargué la lista: revisa en la tabla si el cambio quedó antes de volver a guardar.'
                        : `${this.porQueFallo(res)} No quedó guardada: intenta de nuevo.`;
                    // Al editar no se sabe si el cambio entró: si entró, que su estado se vea enseguida.
                    if (editando) this.seguirDeCerca();
                }
                return;
            }

            this.guardando = false;
            if (! res.ok) {
                this.errorModal = this.porQueFallo(res);
                return;
            }

            this.cerrarFormulario();
            const nombre = res.datos.troncal?.nombre ?? this.form.nombre;
            const ast = res.datos.asterisk;
            if (ast?.estado === 'error') {
                this.avisar(`«${nombre}» se guardó, pero Asterisk no la cargó: ${ast.mensaje}`, 'error');
            } else if (ast?.estado === 'pendiente') {
                this.avisar(`«${nombre}» se guardó. ${ast.mensaje}`, 'info');
            } else if (ast) {
                this.avisar(res.datos.troncal?.activo
                    ? `«${nombre}» se guardó y ya está en Asterisk. En unos segundos se ve si el proveedor la acepta.`
                    : `«${nombre}» se guardó y quedó apagada.`);
            } else {
                this.avisar(`«${nombre}» se guardó.`);
            }
            await this.cargar();
            // Sin tocar Asterisk (cambio de nombre, de DID…) no hay registro que esperar.
            if (ast) this.seguirDeCerca();
        },

        cerrarFormulario() {
            bootstrap.Modal.getOrCreateInstance(this.$refs.modalEl).hide();
        },

        devolverFoco() {
            if (this.disparador && document.body.contains(this.disparador)) this.disparador.focus();
            this.disparador = null;
        },

        // ── Eliminar ──────────────────────────────────────────────────────
        confirmarEliminar(t, ev = null) {
            this.disparador       = ev?.currentTarget ?? document.activeElement;
            this.troncalAEliminar = t;
            this.errorEliminar    = '';
            bootstrap.Modal.getOrCreateInstance(this.$refs.modalEliminarEl).show();
        },

        async ejecutarEliminar() {
            const t = this.troncalAEliminar;
            if (! t || this.eliminando) return;
            this.eliminando = true;
            this.errorEliminar = '';
            const res = await this.pedir(`${this.baseUrl}/troncales/${t.id}`, { method: 'DELETE', espera: 45000 });
            this.eliminando = false;
            if (! res.ok) {
                this.errorEliminar = this.porQueFallo(res);
                return;
            }
            this.disparador = null; // su fila ya no existe
            bootstrap.Modal.getOrCreateInstance(this.$refs.modalEliminarEl).hide();
            const ast = res.datos.asterisk;
            if (ast?.estado === 'error') {
                this.avisar(`«${t.nombre}» se eliminó, pero Asterisk no confirmó que la quitó: ${ast.mensaje}`, 'error');
            } else {
                this.avisar(`«${t.nombre}» se eliminó.`);
            }
            await this.cargar();
        },

        // ── Aplicar en Asterisk y prender/apagar ───────────────────────────
        async aplicar(t) {
            if (this.ocupado[t.id]) return;
            this.ocupado = { ...this.ocupado, [t.id]: true };
            t.estado = { estado: 'cargando', texto: 'Cargando en Asterisk…', detalle: 'Mandando la troncal a la central.' };
            const res = await this.pedir(`${this.baseUrl}/troncales/${t.id}/provisionar`, { method: 'POST', espera: 45000 });
            const { [t.id]: _listo, ...resto } = this.ocupado;
            this.ocupado = resto;
            if (res.datos.estado) t.estado = res.datos.estado;
            if (res.ok) {
                const ast = res.datos.asterisk;
                this.avisar(ast?.estado === 'pendiente' ? `«${t.nombre}»: ${ast.mensaje}` : `«${t.nombre}» se mandó a Asterisk.`,
                    ast?.estado === 'pendiente' ? 'info' : 'ok');
            } else {
                this.avisar(`«${t.nombre}» no se pudo cargar: ${this.porQueFallo(res)}`, 'error');
            }
            this.seguirDeCerca();
            this.revisarEstados();
        },

        async toggleActivo(t) {
            if (! this.canEdit || this.ocupado[t.id]) return;
            if (t.activo) {
                const ok = await this.pedirConfirm({
                    titulo: `Apagar «${t.nombre}»`,
                    texto: 'Se quita de Asterisk: deja de hacer y recibir llamadas hasta que la vuelvas a prender. Las llamadas en curso no se cortan.',
                    boton: 'Apagar',
                });
                if (! ok || this.ocupado[t.id]) return;
            }
            this.ocupado = { ...this.ocupado, [t.id]: true };
            const res = await this.pedir(`${this.baseUrl}/troncales/${t.id}/toggle`, { method: 'PATCH', espera: 45000 });
            const { [t.id]: _listo, ...resto } = this.ocupado;
            this.ocupado = resto;
            if (! res.ok || ! res.datos.ok) {
                this.avisar(`«${t.nombre}» no cambió: ${this.porQueFallo(res)}`, 'error');
                return;
            }
            t.activo = res.datos.activo;
            if ('provisionado_at' in res.datos) t.provisionado_at = res.datos.provisionado_at;
            if (res.datos.estado) t.estado = res.datos.estado;
            const ast = res.datos.asterisk;
            if (ast?.estado === 'error') {
                // Antes decía «activada» aunque la central no la hubiera dado de alta.
                this.avisar(`«${t.nombre}» cambió aquí, pero Asterisk no lo aplicó: ${ast.mensaje}`, 'error');
            } else if (ast?.estado === 'pendiente') {
                this.avisar(`«${t.nombre}» ${t.activo ? 'prendida' : 'apagada'}. ${ast.mensaje}`, 'info');
            } else {
                this.avisar(t.activo ? `«${t.nombre}» prendida.` : `«${t.nombre}» apagada.`);
            }
            this.seguirDeCerca();
        },

        // ── Confirmación ──────────────────────────────────────────────────
        pedirConfirm({ titulo, texto, boton = 'Continuar' }) {
            this.responderConfirm(false); // una pendiente se da por cancelada
            return new Promise(resolve => {
                this.confirmacion    = { titulo, texto, boton };
                this.confirmResolver = resolve;
                bootstrap.Modal.getOrCreateInstance(this.$refs.modalConfirmarEl).show();
            });
        },

        responderConfirm(si) {
            const resolver = this.confirmResolver;
            this.confirmResolver = null;
            if (resolver) {
                bootstrap.Modal.getOrCreateInstance(this.$refs.modalConfirmarEl).hide();
                resolver(si);
            }
        },

        // ── Central y diagnóstico ─────────────────────────────────────────
        async probarConexion() {
            this.probando     = true;
            this.testConexion = null;
            const res = await this.pedir(`${this.baseUrl}/probar-conexion`, { espera: 20000 });
            this.probando = false;
            this.testConexion = res.ok && res.json ? res.datos : { ok: false, error: this.porQueFallo(res) };
        },

        propositoEtiqueta(valor) {
            const etiquetas = {
                registro_ucm:       'Registro UCM (entrada de llamadas)',
                saliente_cobranza:  'Saliente: Cobranza',
                saliente_avisos:    'Saliente: Avisos',
                saliente_anuncio:   'Saliente: Anuncios',
                saliente_corte:     'Saliente: Corte de servicio',
            };
            return etiquetas[valor] || valor;
        },

        headers() {
            return { 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json' };
        },

        abrirDiagnostico(ev = null) {
            this.disparador = ev?.currentTarget ?? document.activeElement;
            bootstrap.Modal.getOrCreateInstance(this.$refs.modalDiagEl).show();
            this.cargarDiagnostico();
        },

        async cargarDiagnostico() {
            this.diag.cargando = true;
            const res = await this.pedir(`${this.baseUrl}/troncales/diagnostico`, { espera: 60000 });
            this.diag.cargando = false;
            this.diag.texto    = res.ok ? (res.datos.texto ?? '') : `No se pudo consultar la central: ${this.porQueFallo(res)}`;
            if (res.ok) this.diag.grabando = res.datos.grabando_desde || null;
        },

        async grabarDiagnostico(accion) {
            this.diag.cargando = true;
            const res = await this.pedir(`${this.baseUrl}/troncales/diagnostico/grabar`, { method: 'POST', body: { accion }, espera: 60000 });
            this.diag.cargando = false;
            if (! res.ok) {
                this.avisar(`No se pudo ${accion === 'iniciar' ? 'empezar a grabar' : 'leer el resultado'}: ${this.porQueFallo(res)}`, 'error');
                return;
            }
            this.diag.grabando = res.datos.grabando_desde || null;
            if (res.datos.texto) this.diag.texto = res.datos.texto;
            if (accion === 'iniciar') this.avisar('Grabando: haz la llamada de prueba y luego «Ver resultado».', 'info');
        },

        async copiarDiagnostico() {
            try {
                await navigator.clipboard.writeText(this.diag.texto);
                this.avisar('Diagnóstico copiado.');
            } catch {
                this.avisar('No se pudo copiar: selecciona el texto y cópialo a mano.', 'error');
            }
        },

        // ── Avisos: los de error se quedan hasta cerrarlos ────────────────
        avisar(texto, tipo = 'ok') {
            clearTimeout(this.avisoTimer);
            this.aviso = { texto, tipo };
            if (tipo !== 'error') this.avisoTimer = setTimeout(() => { this.aviso = null; }, tipo === 'info' ? 9000 : 5000);
        },

        cerrarAviso() {
            clearTimeout(this.avisoTimer);
            this.aviso = null;
        },
    },
};
</script>

<style>
/* Pantalla de Troncales. Colores propios para el estado (los pills compartidos no llegaban a
   4.5:1 y en oscuro todo <span> sale blanco: aquí el estado va en <strong>). */
.voip-troncales {
    --vt-ok-tx: #166534;   --vt-ok-bg: #dcfce7;   --vt-ok-bd: #bbf7d0;
    --vt-wait-tx: #1e40af; --vt-wait-bg: #dbeafe; --vt-wait-bd: #bfdbfe;
    --vt-bad-tx: #991b1b;  --vt-bad-bg: #fee2e2;  --vt-bad-bd: #fecaca;
    --vt-warn-tx: #92400e; --vt-warn-bg: #fef3c7; --vt-warn-bd: #fde68a;
    --vt-off-tx: #334155;  --vt-off-bg: #f1f5f9;  --vt-off-bd: #e2e8f0;
    --vt-tenue: #4b5563;
    --vt-foco: #1d4ed8;
    --vt-sw-off: #94a3b8;  --vt-sw-off-bd: #64748b; --vt-sw-on: #15803d;
}
.voip-troncales.tc-dark {
    --vt-ok-tx: #86efac;   --vt-ok-bg: rgba(34, 197, 94, .14);   --vt-ok-bd: rgba(34, 197, 94, .38);
    --vt-wait-tx: #93c5fd; --vt-wait-bg: rgba(96, 165, 250, .14); --vt-wait-bd: rgba(96, 165, 250, .38);
    --vt-bad-tx: #fca5a5;  --vt-bad-bg: rgba(248, 113, 113, .14); --vt-bad-bd: rgba(248, 113, 113, .4);
    --vt-warn-tx: #fcd34d; --vt-warn-bg: rgba(245, 158, 11, .14); --vt-warn-bd: rgba(245, 158, 11, .4);
    --vt-off-tx: #cbd5e1;  --vt-off-bg: rgba(148, 163, 184, .12); --vt-off-bd: rgba(148, 163, 184, .3);
    --vt-tenue: #b6c0cf;
    --vt-foco: #93c5fd;
    --vt-sw-off: #475569;  --vt-sw-off-bd: #94a3b8; --vt-sw-on: #22c55e;
}

.voip-troncales .vt-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 12px 16px; margin-bottom: 16px; }
.voip-troncales .vt-titulo { font-size: 1.25rem; font-weight: 700; margin: 0; color: var(--tc-ink); }
.voip-troncales .vt-titulo .fa { color: var(--tc-accent); margin-right: 6px; }
.voip-troncales .vt-sub { margin: 4px 0 0; color: var(--vt-tenue); font-size: .875rem; max-width: 62ch; }
.voip-troncales .vt-head-btns { display: flex; flex-wrap: wrap; gap: 8px; }
.voip-troncales .vt-head-btns .btn { white-space: nowrap; }

.voip-troncales .vt-card { background: var(--tc-surface); border: 1px solid var(--tc-line); border-radius: 12px; overflow: hidden; }
.voip-troncales .vt-card-head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 4px 16px; padding: 14px 16px 10px; border-bottom: 1px solid var(--tc-line); }
.voip-troncales .vt-card-titulo { font-size: 1rem; font-weight: 700; margin: 0; color: var(--tc-ink); }
.voip-troncales .vt-revisado { margin: 0; font-size: .8125rem; color: var(--vt-tenue); }

.voip-troncales .vt-tabla { color: var(--tc-ink); font-size: .875rem; }
.voip-troncales .vt-tabla > thead > tr > th { background: var(--tc-thead); color: var(--tc-ink); font-size: .8125rem; font-weight: 600; border-bottom: 1px solid var(--tc-line); padding: 10px 12px; white-space: nowrap; }
.voip-troncales .vt-tabla > tbody > tr > td { background: transparent; color: var(--tc-ink); padding: 12px; vertical-align: top; border-color: var(--tc-line); }
.voip-troncales .vt-col-estado { min-width: 240px; max-width: 360px; }
.voip-troncales .vt-nombre { font-weight: 600; }
.voip-troncales .vt-tenue { color: var(--vt-tenue); font-size: .8125rem; line-height: 1.4; }
.voip-troncales .vt-host { font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }

.voip-troncales .vt-estado { display: inline-flex; align-items: center; gap: 6px; padding: 2px 10px; border-radius: 999px; border: 1px solid; font-size: .8125rem; font-weight: 600; line-height: 1.6; }
.voip-troncales .vt-estado.is-ok   { color: var(--vt-ok-tx);   background: var(--vt-ok-bg);   border-color: var(--vt-ok-bd); }
.voip-troncales .vt-estado.is-wait { color: var(--vt-wait-tx); background: var(--vt-wait-bg); border-color: var(--vt-wait-bd); }
.voip-troncales .vt-estado.is-bad  { color: var(--vt-bad-tx);  background: var(--vt-bad-bg);  border-color: var(--vt-bad-bd); }
.voip-troncales .vt-estado.is-warn { color: var(--vt-warn-tx); background: var(--vt-warn-bg); border-color: var(--vt-warn-bd); }
.voip-troncales .vt-estado.is-off  { color: var(--vt-off-tx);  background: var(--vt-off-bg);  border-color: var(--vt-off-bd); }
.voip-troncales .vt-detalle { margin-top: 6px; font-size: .8125rem; line-height: 1.45; color: var(--tc-ink); max-width: 46ch; }

.voip-troncales .vt-link { background: none; border: 0; padding: 0; margin-top: 6px; color: var(--vt-wait-tx); font-weight: 600; font-size: .8125rem; text-decoration: underline; text-underline-offset: 3px; cursor: pointer; }
.voip-troncales .vt-revisado .vt-link { margin: 0 0 0 6px; }
.voip-troncales .vt-link:disabled { opacity: .6; cursor: default; text-decoration: none; }

.voip-troncales .vt-switch { position: relative; display: inline-block; width: 40px; height: 22px; padding: 0; border-radius: 999px; border: 1px solid var(--vt-sw-off-bd); background: var(--vt-sw-off); cursor: pointer; transition: background-color .15s ease-out, border-color .15s ease-out; flex: none; }
.voip-troncales .vt-switch-knob { position: absolute; top: 2px; left: 2px; width: 16px; height: 16px; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgba(0, 0, 0, .3); transition: transform .15s ease-out; }
.voip-troncales .vt-switch[aria-checked="true"] { background: var(--vt-sw-on); border-color: var(--vt-sw-on); }
.voip-troncales .vt-switch[aria-checked="true"] .vt-switch-knob { transform: translateX(18px); }
.voip-troncales .vt-switch:disabled { cursor: default; opacity: .55; }

.voip-troncales .vt-icono { width: 32px; height: 32px; padding: 0; display: inline-flex; align-items: center; justify-content: center; }

.voip-troncales .vt-vacio { padding: 40px 16px; text-align: center; color: var(--tc-ink); }
.voip-troncales .vt-vacio p { margin: 0 auto 12px; max-width: 52ch; color: var(--vt-tenue); }
.voip-troncales .vt-vacio .vt-vacio-titulo { color: var(--tc-ink); font-weight: 600; font-size: 1rem; margin-bottom: 4px; }

.voip-troncales .vt-lista { list-style: none; margin: 0; padding: 0; }
.voip-troncales .vt-item { padding: 14px 16px; border-bottom: 1px solid var(--tc-line); }
.voip-troncales .vt-item:last-child { border-bottom: 0; }
.voip-troncales .vt-item-fila { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 8px; }
.voip-troncales .vt-item-acciones { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }

.voip-troncales .vt-aviso { display: flex; align-items: flex-start; gap: 10px; padding: 12px 14px; margin-bottom: 16px; border-radius: 10px; border: 1px solid; font-size: .875rem; }
.voip-troncales .vt-aviso > .fa { margin-top: 3px; }
.voip-troncales .vt-aviso > div { flex: 1; }
.voip-troncales .vt-aviso strong { display: block; }
.voip-troncales .vt-aviso p { margin: 2px 0 0; color: var(--tc-ink); }
.voip-troncales .vt-aviso.is-ok   { color: var(--vt-ok-tx);   background: var(--vt-ok-bg);   border-color: var(--vt-ok-bd); }
.voip-troncales .vt-aviso.is-wait { color: var(--vt-wait-tx); background: var(--vt-wait-bg); border-color: var(--vt-wait-bd); }
.voip-troncales .vt-aviso.is-bad  { color: var(--vt-bad-tx);  background: var(--vt-bad-bg);  border-color: var(--vt-bad-bd); }
.voip-troncales .vt-aviso.is-warn { color: var(--vt-warn-tx); background: var(--vt-warn-bg); border-color: var(--vt-warn-bd); }
.voip-troncales .vt-cerrar { background: none; border: 0; padding: 2px 4px; color: inherit; cursor: pointer; line-height: 1; }

.voip-troncales .vt-grupo { border: 0; margin: 0 0 20px; padding: 0; min-width: 0; }
.voip-troncales .vt-grupo legend, .voip-troncales .vt-tecnico summary { font-size: .9375rem; font-weight: 700; margin-bottom: 10px; color: var(--tc-ink); float: none; width: auto; }
.voip-troncales .vt-tecnico { margin: 0 0 20px; padding-top: 4px; }
.voip-troncales .vt-tecnico summary { cursor: pointer; margin-bottom: 0; }
.voip-troncales .vt-req { color: var(--vt-bad-tx); }
.voip-troncales .vt-opc { color: var(--vt-tenue); font-weight: 400; font-size: .8125rem; }
.voip-troncales .form-label { font-size: .875rem; font-weight: 500; margin-bottom: 4px; }
.voip-troncales .form-text { color: var(--vt-tenue); font-size: .8125rem; }
.voip-troncales .invalid-feedback { color: var(--vt-bad-tx); font-size: .8125rem; font-weight: 500; }
.voip-troncales .form-control.is-invalid, .voip-troncales .form-select.is-invalid { border-color: var(--vt-bad-tx); }
.voip-troncales .vt-activa { display: flex; align-items: flex-start; gap: 12px; padding-top: 14px; border-top: 1px solid var(--tc-line); }
.voip-troncales .vt-activa .vt-switch { margin-top: 2px; }
.voip-troncales .vt-activa-lbl { font-weight: 600; }
.voip-troncales .vt-progreso { margin: 0; font-size: .875rem; color: var(--tc-ink); }

.voip-troncales .vt-diag { font-size: 12px; line-height: 1.45; white-space: pre-wrap; word-break: break-word; background: rgba(127, 127, 127, .08); color: inherit; padding: 12px; border-radius: 8px; max-height: 60vh; overflow: auto; margin: 0; }

.voip-troncales .vt-toast { position: fixed; right: 16px; bottom: 16px; z-index: 11000; display: flex; align-items: flex-start; gap: 10px; max-width: min(440px, calc(100vw - 32px)); padding: 12px 14px; border-radius: 10px; color: #fff; box-shadow: 0 6px 20px rgba(0, 0, 0, .22); font-size: .875rem; }
.voip-troncales .vt-toast p { margin: 0; flex: 1; color: #fff; }
.voip-troncales .vt-toast > .fa { margin-top: 3px; }
.voip-troncales .vt-toast.is-ok    { background: #14532d; }
.voip-troncales .vt-toast.is-info  { background: #1e3a8a; }
.voip-troncales .vt-toast.is-error { background: #991b1b; }

.voip-troncales :is(button, a, input, select, summary):focus-visible { outline: 2px solid var(--vt-foco); outline-offset: 2px; box-shadow: none; }
.voip-troncales .btn-close:focus-visible { outline: 2px solid var(--vt-foco); outline-offset: 2px; }

@media (prefers-reduced-motion: reduce) {
    .voip-troncales .vt-switch, .voip-troncales .vt-switch-knob { transition: none; }
}
</style>
