<template>
  <div class="talento-ordenes tc-wrap" :class="{ 'tc-dark': darkMode }">

    <div class="tc-card">
      <div class="tc-cardhead d-flex flex-wrap align-items-center justify-content-between gap-2 p-3">
        <h5 class="tc-h1 mb-0"><i class="fa fa-clipboard-list me-2"></i>Órdenes de Trabajo</h5>
        <div class="d-flex flex-wrap align-items-center gap-2">
          <!-- Item #1158: la misma lista vista como agenda (mes/semana/día), con colores por tipo. -->
          <div class="ord-vista" role="group" aria-label="Ver como">
            <button type="button" :class="{ activo: !vistaAgenda && !vistaTiempos }" @click="ponerVista(false)"><i class="fa fa-list me-1"></i>Lista</button>
            <button type="button" :class="{ activo: vistaAgenda && !vistaTiempos }" @click="ponerVista(true)"><i class="fa fa-calendar-alt me-1"></i>Agenda</button>
            <!-- 2-dic-2026 (jefe de planta externa): el día de cada persona — órdenes, trayectos y otros. -->
            <button v-if="puedeVerTiempos" type="button" :class="{ activo: vistaTiempos }" @click="vistaTiempos = true"><i class="fa fa-stopwatch me-1"></i>Tiempos</button>
          </div>
          <!-- #1326: órdenes que el técnico no pudo completar y esperan al supervisor. -->
          <button v-if="conIncidencia > 0 && !vistaAgenda" type="button" class="tc-btn tc-btn-bad" @click="verIncidencias">
            <i class="fa fa-exclamation-triangle me-1"></i>{{ conIncidencia }} {{ conIncidencia === 1 ? 'pide' : 'piden' }} cancelar
          </button>
          <!-- #1286: terminadas que esperan la revisión del supervisor (solo con la revisión encendida). -->
          <button v-if="porValidar > 0 && !vistaAgenda" type="button" class="tc-btn tc-btn-warn" @click="verPorValidar">
            <i class="fa fa-clipboard-check me-1"></i>{{ porValidar }} por validar
          </button>
          <!-- #1286: correcciones que el técnico ya envió y esperan revisión. -->
          <button v-if="correccionesPorRevisar > 0 && !vistaAgenda" type="button" class="tc-btn tc-btn-info" @click="verCorrecciones">
            <i class="fa fa-camera me-1"></i>{{ correccionesPorRevisar }} {{ correccionesPorRevisar === 1 ? 'corrección' : 'correcciones' }} por revisar
          </button>
          <button v-if="puedeCrear" @click="openCreate" class="tc-btn tc-btn-ok">
            <i class="fa fa-plus me-1"></i> Nueva orden
          </button>
        </div>
      </div>

      <div class="p-3">
        <TiemposCampo v-if="vistaTiempos" />
        <TalentoAgenda v-else-if="vistaAgenda" ref="agenda" :colaborador-id="colaboradorId"
                       :puede-gestionar="puedeCrear" :puede-editar-colores="puedeEditarColores"
                       @ver="viewOrder" @mover="abrirReprogramarAgenda" />
        <template v-else>
        <!-- Filtros -->
        <div class="row g-2 mb-3">
          <div class="col-6 col-sm-6 col-md-2">
            <input v-model="filters.search" @input="debounceLoad" type="text"
                   class="form-control form-control-sm" placeholder="Buscar colaborador…">
          </div>
          <div class="col-6 col-sm-6 col-md-2">
            <input v-model="filters.prospecto" @input="debounceLoad" type="text"
                   class="form-control form-control-sm" placeholder="Buscar prospecto…">
          </div>
          <div class="col-6 col-sm-6 col-md-2">
            <select v-model="filters.status" @change="load()" class="form-select form-select-sm">
              <option value="">Todos los estados</option>
              <option value="pending">Pendiente</option>
              <option value="in_progress">En curso</option>
              <option value="completed">Por validar (terminada)</option>
              <option value="validated">Validada</option>
              <option value="cancelled">Cancelada</option>
              <option value="atrasadas">Atrasadas (ya pasó su día)</option>
              <option value="incidencia">Piden cancelar (esperan tu aprobación)</option>
              <option value="correccion_pedida">Corrección pedida (espera al técnico)</option>
              <option value="correccion_revisar">Corrección enviada (por revisar)</option>
            </select>
          </div>
          <div class="col-6 col-sm-6 col-md-2">
            <select v-model="filters.type_id" @change="load()" class="form-select form-select-sm">
              <option value="">Todos los tipos</option>
              <option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option>
            </select>
          </div>
          <div class="col-6 col-sm-3 col-md-2">
            <input v-model="filters.from" @change="load()" type="date" class="form-control form-control-sm" title="Desde">
          </div>
          <div class="col-6 col-sm-3 col-md-2">
            <input v-model="filters.to" @change="load()" type="date" class="form-control form-control-sm" title="Hasta">
          </div>
          <!-- #1225: órdenes eliminadas (borrado lógico), solo para quien puede eliminar. -->
          <div v-if="puedeEliminarOrden" class="col-12 col-md-auto d-flex align-items-center">
            <div class="form-check form-switch mb-0">
              <input id="ord_ver_eliminadas" v-model="filters.eliminadas" @change="load()" class="form-check-input" type="checkbox">
              <label class="form-check-label small" for="ord_ver_eliminadas">Ver eliminadas</label>
            </div>
          </div>
        </div>

        <!-- Tabla (#2222): mismo mecanismo de orden por columna que el listado de Clientes. -->
        <q-table
          v-model:pagination="pagination"
          :rows="orders"
          :columns="columnas"
          :row-key="claveFila"
          :loading="loading"
          :dark="darkMode"
          :rows-per-page-options="[25, 50, 100]"
          rows-per-page-label="Elementos por página"
          :pagination-label="etiquetaPagina"
          no-data-label="No hay órdenes que mostrar."
          loading-label="Cargando…"
          binary-state-sort
          wrap-cells
          dense
          flat
          class="ord-tabla"
          @request="alPedir"
        >
          <template #body="props">
            <!-- «o» es la fila; el v-for va en q-tr porque cada q-td usa su key como nombre de columna. -->
            <q-tr v-for="o in [props.row]" :key="claveFila(o)" :props="props">
                <q-td key="id" :props="props" class="text-muted small">{{ o.id }}</q-td>
                <q-td key="colaborador" :props="props">
                  <!-- #1200 Fase E4: con equipo, el nombre del equipo, el líder y todos los integrantes. -->
                  <div v-if="o.equipo" class="small fw-semibold ord-equipo"><i class="fa fa-users-cog me-1"></i>{{ o.equipo.nombre }}</div>
                  <div class="fw-semibold small">{{ fullName(o.colaborador?.user) }}<span v-if="o.equipo" class="text-muted fw-normal"> · líder</span></div>
                  <div v-if="o.equipo && o.auxiliares?.length" class="small text-muted">+ {{ nombresAuxiliares(o) }}</div>
                  <div v-else-if="o.auxiliares?.length" class="small text-muted" :title="'Auxiliares: ' + nombresAuxiliares(o)">
                    + {{ o.auxiliares.length === 1 ? o.auxiliares[0].nombre : `${o.auxiliares.length} auxiliares` }}
                  </div>
                </q-td>
                <q-td key="cliente" :props="props">
                  <!-- Las órdenes asignadas desde la ficha del cliente no decían de quién eran (2026-10-27). -->
                  <span v-if="o.cliente?.nombre" class="small">
                    <i class="fa fa-user text-muted me-1" title="Cliente"></i>
                    <a v-if="puedeAbrirCliente" :href="`/cliente/editar/${o.cliente.id}`">{{ o.cliente.nombre }}</a>
                    <template v-else>{{ o.cliente.nombre }}</template>
                    <span v-if="o.type?.area === 'planta_externa'" class="text-muted"> (referencia)</span>
                  </span>
                  <span v-else-if="o.prospecto?.nombre" class="small">
                    <i class="fa fa-user-clock text-muted me-1" title="Prospecto CRM (aún no es cliente)"></i>{{ o.prospecto.nombre }}
                  </span>
                  <span v-else class="text-muted small">—</span>
                </q-td>
                <q-td key="tipo" :props="props">
                  <span class="tc-status is-slate">{{ o.type?.name }}</span>
                  <i v-if="o.is_billable" class="fa fa-dollar-sign text-success ms-1" title="Pagable"></i>
                  <!-- Item #1200: una orden de planta externa se reconoce por su caja/zona, no por un cliente. -->
                  <div v-if="identificadorOrden(o)" class="small text-muted mt-1">{{ identificadorOrden(o) }}</div>
                </q-td>
                <q-td key="puntos" :props="props" class="fw-bold">{{ o.points }}</q-td>
                <q-td key="agendada" :props="props" class="small">{{ fechaAgenda(o.scheduled_at) }}</q-td>
                <q-td key="estado" :props="props">
                  <template v-if="o.eliminada">
                    <span class="tc-status is-bad">Eliminada</span>
                    <div class="small text-muted">{{ o.eliminada.motivo }}</div>
                    <div class="small text-muted">{{ o.eliminada.por || 'Alguien' }} · {{ formatDatetime(o.eliminada.cuando) }}</div>
                  </template>
                  <template v-else>
                    <span class="tc-status" :class="statusBadge(o.status)">{{ statusLabel(o.status) }}</span>
                    <span v-if="o.atrasada" class="ord-atrasada" title="Ya pasó su día y no se ha terminado">Atrasada</span>
                    <div v-if="o.incidencia" class="mt-1">
                      <span class="ord-incidencia">Pide cancelar</span>
                      <div class="small text-muted">{{ o.incidencia.motivo_texto }}</div>
                    </div>
                    <!-- #1286: devuelta al técnico, o corrección pedida sobre la ya validada. -->
                    <div v-if="o.correccion" class="mt-1">
                      <span class="ord-correccion">{{ etiquetaCorreccion(o.correccion) }}</span>
                    </div>
                  </template>
                </q-td>
                <q-td key="acciones" :props="props">
                  <button v-if="o.incidencia && !o.eliminada" @click="viewOrder(o)" class="tc-btn tc-btn-bad me-1">Atender</button>
                  <button v-else-if="(o.correccion?.estado === 'enviada' || (o.status === 'completed' && o._source === 'task')) && !o.eliminada"
                          @click="viewOrder(o)" class="tc-btn tc-btn-primary me-1">Revisar</button>
                  <button v-else @click="viewOrder(o)" class="tc-btn tc-btn-info me-1">Ver</button>
                  <button v-if="puedeCrear && o.atrasada && !o.eliminada" @click="abrirReprogramar(o)" class="tc-btn tc-btn-bad me-1">Reprogramar</button>
                  <!-- David (29-sep): "Validar"/"Iniciar"/"Completar" son
                       acciones de GESTIÓN (backend: talento.work_orders.
                       validate/manage, ninguna la tiene un técnico
                       autoservicio) — antes se mostraban a cualquiera que
                       viera la lista (con solo status como condición) y al
                       hacer clic 403eaban en silencio. El técnico avanza
                       SU PROPIA orden desde la app móvil de campo, no
                       desde aquí. Mismo flag que ya gatea "Nueva orden".
                       13-nov: «Validar» también para el supervisor que tiene el permiso de validar,
                       igual que en el detalle; antes solo lo veía ahí, detrás de «Revisar». -->
                  <button v-if="(puedeCrear || puedeValidar) && o.status === 'completed' && !o.eliminada" @click="openValidate(o)" class="tc-btn tc-btn-ok me-1">Validar</button>
                  <button v-if="puedeCrear && canAdvance(o.status) && !o.eliminada && !o.incidencia" @click="advanceStatus(o)" class="tc-btn tc-btn-primary">
                    {{ nextStatusLabel(o.status) }}
                  </button>
                  <!-- #1225: Editar y Eliminar solo mientras está Pendiente (Atrasada incluida), en un menú para no
                       apilar más botones. El servidor vuelve a revisar el estado y el permiso. -->
                  <button v-if="o.eliminada && puedeEliminarOrden" @click="restaurarOrden(o)" class="tc-btn tc-btn-ok ms-1">Restaurar</button>
                  <button v-if="tieneAccionesPendiente(o)" type="button" class="tc-btn tc-btn-info ord-mas ms-1"
                          title="Más acciones" aria-label="Más acciones" aria-haspopup="menu"
                          :aria-expanded="menuOrden?.id === o.id ? 'true' : 'false'" @click.stop="abrirMenu(o, $event)">
                    <i class="fa fa-ellipsis-v"></i>
                  </button>
                </q-td>
            </q-tr>
          </template>
        </q-table>
        </template>
      </div>
    </div>

    <!-- Modal crear orden -->
    <div v-if="createModal.show" class="modal d-block" tabindex="-1" style="background:rgba(0,0,0,.5);z-index:9999">
      <div class="modal-dialog modal-lg">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">{{ createModal.editId ? `Editar orden #${createModal.editId}` : 'Nueva Orden de Trabajo' }}</h5>
            <button @click="createModal.show=false" type="button" class="btn-close"></button>
          </div>
          <div class="modal-body">
            <!-- 19-nov-2026: la orden sale del pin que un técnico mandó en su carpeta (Recorridos). -->
            <div v-if="createModal.pin" class="alert alert-info py-2 small">
              <div class="fw-semibold"><i class="fa fa-map-marker-alt me-1"></i>Orden desde un pin de «{{ createModal.pin.carpeta }}»<span v-if="createModal.pin.reporto"> · lo reportó {{ createModal.pin.reporto }}</span></div>
              <div><strong>{{ createModal.pin.categoria || 'Sin categoría' }}:</strong> {{ createModal.pin.descripcion }}</div>
              <div class="text-muted">Ubicación {{ createModal.pin.lat }}, {{ createModal.pin.lng }}</div>
              <div v-if="createModal.pin.fotos.length" class="d-flex gap-1 mt-1 flex-wrap">
                <a v-for="f in createModal.pin.fotos" :key="f" :href="f" target="_blank" data-spa-skip><img :src="f" alt="Foto del pin" style="height:56px;border-radius:4px"></a>
              </div>
            </div>
            <!-- #3095: la orden sale de elementos de Proyectos del Mapa de Red. -->
            <div v-if="createModal.mapa" class="alert alert-info py-2 small">
              <div class="fw-semibold"><i class="fa fa-map me-1"></i>Orden desde el Mapa de Red · al crearla quedan «En ejecución»</div>
              <div>{{ createModal.mapa.map(e => e.nombre).join(', ') }}</div>
            </div>
            <div class="row g-3">
              <!-- #1322: primero el área y después el tipo de esa área, como en Tareas. Solo al crear y
                   cuando hay tipos de más de un área; los tipos de cliente son los de planta interna. -->
              <div v-if="eligeArea" class="col-md-6">
                <label class="form-label" for="no_area">Área <span class="text-danger">*</span></label>
                <select id="no_area" v-model="createModal.area" class="form-select tc-select">
                  <option :value="null">— Seleccionar —</option>
                  <option v-for="a in areasDisponibles" :key="a.valor" :value="a.valor">{{ a.texto }}</option>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="no_tipo">Tipo de orden <span class="text-danger">*</span></label>
                <!-- Al editar (#1225) solo salen los tipos a los que puede cambiar la orden. -->
                <select v-model="createModal.type_id" class="form-select tc-select" id="no_tipo" ref="tipoSelect"
                        :disabled="tipoFijo || (eligeArea && !createModal.area)">
                  <option :value="null">{{ eligeArea && !createModal.area ? '— Elige primero el área —' : '— Seleccionar —' }}</option>
                  <!-- #1200 Fase E6: los tipos de planta externa se agrupan por familia. -->
                  <template v-if="gruposTipo">
                    <optgroup v-for="g in gruposTipo" :key="g.familia" :label="g.familia">
                      <option v-for="t in g.tipos" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </optgroup>
                  </template>
                  <template v-else>
                    <option v-for="t in tiposDelFormulario" :key="t.id" :value="t.id">{{ t.name }}</option>
                  </template>
                </select>
                <div v-if="selectedType" class="mt-1 small text-muted">
                  {{ selectedType.points }} pts
                  · {{ selectedType.is_billable ? '💲 Pagable' : 'No pagable' }}
                  {{ selectedType.requires_validation ? '· Requiere validación' : '' }}
                </div>
                <div v-if="tipoFijo" class="form-text">Las órdenes de planta externa conservan el tipo con que se crearon.</div>
                <!-- #1225: al cambiar el tipo, los puntos se recalculan con los del tipo nuevo. -->
                <div v-if="createModal.editId && selectedType && createModal.type_id !== createModal.tipoOriginal"
                     class="mt-1 small fw-semibold ord-pts-cambio">
                  PTS: {{ createModal.puntosActuales }} → {{ selectedType.points }}
                </div>
              </div>
              <div v-if="!bloqueAsignacion" class="col-md-6">
                <label class="form-label">Colaborador <span class="text-danger">*</span></label>
                <!-- Dentro de la ficha de un colaborador (colaboradorId presente): fija,
                     sin buscador — un supervisor sin acceso al roster completo no puede
                     ni debe buscar A OTROS, solo crear para éste. -->
                <div v-if="colaboradorId && !createModal.editId" class="form-control-plaintext small">
                  <i class="fa fa-check-circle text-success me-1"></i>{{ createModal.colaborador_name }}
                </div>
                <template v-else>
                  <input v-model="colSearch" @input="debounceColSearch" @focus="abrirListaCol" @blur="cerrarListaColDespues"
                         type="text" class="form-control" placeholder="Buscar colaborador…">
                  <!-- #1324: sin escribir, quienes marcaron asistencia hoy; al buscar, ellos primero.
                       30-nov-2026 (Irving): sin escribir, abajo «Los demás», para que nadie falte aunque no haya marcado. -->
                  <ul v-if="listaColAbierta && gruposCol.length" class="list-group mt-1 position-absolute shadow" style="z-index:10001;max-height:260px;overflow-y:auto">
                    <template v-for="g in gruposCol" :key="g.titulo || 'busqueda'">
                      <li v-if="g.titulo" class="list-group-item prosp-group-header small fw-semibold py-1">{{ g.titulo }}</li>
                      <li v-for="c in g.items" :key="c.id" @mousedown.prevent="selectCol(c)"
                          class="list-group-item list-group-item-action small cursor-pointer">
                        {{ fullName(c.user) }} <span class="text-muted">· {{ c.type }}</span>
                        <span v-if="presente(c.id)" class="ord-presente ms-1" :class="{ salio: presente(c.id).salio }">
                          {{ presente(c.id).salio ? `Salió · llegó ${presente(c.id).entrada}` : `Llegó ${presente(c.id).entrada}` }}
                        </span>
                      </li>
                    </template>
                  </ul>
                  <div v-if="createModal.colaborador_id" class="mt-1 small text-success">
                    <i class="fa fa-check-circle me-1"></i>{{ createModal.colaborador_name }}
                  </div>
                  <div v-else-if="presentesCargados && !presentes.length" class="form-text">Nadie ha marcado asistencia hoy: elige de la lista o busca por nombre.</div>
                  <!-- 18-nov-2026: garantía del trabajo de alguien en los últimos 6 meses: le toca a esa persona. -->
                  <div v-if="garantiaOrden" class="alert py-2 px-2 mt-2 mb-0 small"
                       :class="Number(createModal.colaborador_id) === Number(garantiaOrden.responsable.colaborador_id) ? 'alert-warning' : 'alert-danger'">
                    <i class="fa fa-shield-alt me-1"></i>{{ garantiaOrden.mensaje }}
                  </div>
                </template>
              </div>
              <!-- #1325: auxiliares del responsable (equipos de 2 a 6). Solo con órdenes en equipo activas. -->
              <!-- #1200 Fase E3: asignar a un equipo fijo o a personas del área, con un líder. -->
              <div v-if="bloqueAsignacion" class="col-12">
                <label class="form-label">Asignación <span class="text-danger">*</span>
                  <span class="text-muted small">· área {{ asignacionEquipo.area.nombre }}</span></label>
                <div class="d-flex gap-2 mb-2" role="group" aria-label="Asignar a">
                  <button type="button" class="tc-btn" :class="{ 'tc-btn-primary': createModal.modo === 'equipo' }"
                          :disabled="!asignacionEquipo.equipos.length" @click="cambiarModo('equipo')">Equipo</button>
                  <button type="button" class="tc-btn" :class="{ 'tc-btn-primary': createModal.modo === 'personas' }"
                          @click="cambiarModo('personas')">Personas</button>
                </div>
                <template v-if="createModal.modo === 'equipo'">
                  <select v-model="createModal.equipo_id" class="form-select tc-select" aria-label="Equipo" @change="elegirEquipo">
                    <option :value="null">— Elegir equipo —</option>
                    <option v-for="e in asignacionEquipo.equipos" :key="e.id" :value="e.id">{{ e.nombre }} · {{ e.integrantes.length }} {{ e.integrantes.length === 1 ? 'integrante' : 'integrantes' }}</option>
                  </select>
                  <div v-if="equipoSel" class="d-flex flex-wrap gap-1 mt-2" role="radiogroup" aria-label="Líder">
                    <label v-for="i in equipoSel.integrantes" :key="i.colaborador_id" class="ord-aux ord-int" :class="{ 'ord-lider': createModal.colaborador_id === i.colaborador_id }">
                      <input type="radio" class="form-check-input me-1" name="ord_lider" :checked="createModal.colaborador_id === i.colaborador_id" @change="marcarLider(i)">
                      {{ i.nombre }}<span v-if="createModal.colaborador_id === i.colaborador_id">&nbsp;· líder</span>
                    </label>
                  </div>
                </template>
                <template v-else>
                  <div v-if="!asignacionEquipo.personas.length" class="text-muted small">No hay personas activas en esta área.</div>
                  <div class="d-flex flex-wrap gap-1">
                    <label v-for="p in asignacionEquipo.personas" :key="p.colaborador_id" class="ord-aux ord-int" :class="{ 'ord-off': !createModal.personas.includes(p.colaborador_id), 'ord-lider': createModal.colaborador_id === p.colaborador_id }">
                      <input type="checkbox" class="form-check-input me-1" :checked="createModal.personas.includes(p.colaborador_id)" @change="alternarPersona(p)">
                      {{ p.nombre }}
                      <button v-if="createModal.personas.includes(p.colaborador_id) && createModal.colaborador_id !== p.colaborador_id" type="button"
                              class="ord-aux-quitar small" title="Hacer líder" @click.prevent="marcarLider(p)">★</button>
                      <span v-if="createModal.colaborador_id === p.colaborador_id">&nbsp;· líder</span>
                    </label>
                  </div>
                  <!-- 17-dic-2026 (jefe de planta externa): gente de otras áreas, solo de auxiliar. -->
                  <div v-if="asignacionEquipo.otras.length" class="mt-2">
                    <label class="form-label small mb-1" for="no_otras">Otras áreas <span class="text-muted">(solo de auxiliar)</span></label>
                    <div v-if="otrasElegidas.length" class="d-flex flex-wrap gap-1 mb-1">
                      <span v-for="p in otrasElegidas" :key="p.colaborador_id" class="ord-aux">
                        {{ p.nombre }}
                        <button type="button" class="ord-aux-quitar" :aria-label="`Quitar a ${p.nombre}`" @click="alternarPersona(p, true)">&times;</button>
                      </span>
                    </div>
                    <select id="no_otras" class="form-select tc-select" @change="agregarOtra">
                      <option value="">— Agregar a alguien de otra área —</option>
                      <option v-for="p in otrasDisponibles" :key="p.colaborador_id" :value="p.colaborador_id">{{ p.nombre }}</option>
                    </select>
                  </div>
                </template>
                <div class="form-text">El líder queda como responsable de la orden; los demás la ven en su «Mi día» y reciben aviso. Hasta {{ asignacionEquipo.max }} personas. {{ textoReparto }}</div>
              </div>
              <div v-if="auxiliaresActivos && !bloqueAsignacion" class="col-12 position-relative">
                <label class="form-label" for="no_aux">Auxiliares <span class="text-muted small">(opcional, hasta {{ equipo.max_auxiliares }})</span></label>
                <div v-if="createModal.auxiliares.length" class="d-flex flex-wrap gap-1 mb-1">
                  <span v-for="a in createModal.auxiliares" :key="a.id" class="ord-aux">
                    {{ a.nombre }}
                    <button type="button" class="ord-aux-quitar" :aria-label="`Quitar a ${a.nombre}`" @click="quitarAuxiliar(a.id)">&times;</button>
                  </span>
                </div>
                <input v-if="createModal.auxiliares.length < equipo.max_auxiliares" id="no_aux" v-model="auxSearch"
                       @input="debounceAuxSearch" @focus="abrirListaAux" @blur="cerrarListaAuxDespues"
                       type="text" class="form-control" placeholder="Agregar auxiliar…">
                <ul v-if="listaAuxAbierta && sugerenciasAux.length" class="list-group mt-1 position-absolute shadow" style="z-index:10001;max-height:220px;overflow-y:auto">
                  <li v-if="!auxSearch.trim()" class="list-group-item prosp-group-header small fw-semibold py-1">Marcaron asistencia hoy</li>
                  <li v-for="c in sugerenciasAux" :key="c.id" @mousedown.prevent="agregarAuxiliar(c)"
                      class="list-group-item list-group-item-action small cursor-pointer">
                    {{ fullName(c.user) }} <span class="text-muted">· {{ c.type }}</span>
                    <span v-if="presente(c.id)" class="ord-presente ms-1" :class="{ salio: presente(c.id).salio }">
                      {{ presente(c.id).salio ? `Salió · llegó ${presente(c.id).entrada}` : `Llegó ${presente(c.id).entrada}` }}
                    </span>
                  </li>
                </ul>
                <div class="form-text">{{ textoReparto }}</div>
              </div>
              <!-- Item #1200: planta externa no lleva prospecto; el cliente es solo la referencia de la caja. -->
              <div v-if="esPlantaExterna" class="col-md-6 position-relative">
                <label class="form-label" for="no_cliente_ref">Cliente de referencia (opcional)</label>
                <div class="input-group">
                  <input id="no_cliente_ref" v-model="clienteRefSearch" @input="debounceClienteRef" @focus="clienteRefListOpen = true"
                         @blur="closeClienteRefDelayed" type="text" class="form-control" placeholder="Buscar por nombre, número o teléfono…"
                         :disabled="!!createModal.cliente_ref">
                  <button v-if="createModal.cliente_ref" @click="clearClienteRef" type="button"
                          class="btn btn-outline-secondary" title="Quitar cliente de referencia">
                    <i class="fa fa-times"></i>
                  </button>
                </div>
                <ul v-if="clienteRefListOpen && clienteRefSuggestions.length"
                    class="list-group mt-1 position-absolute shadow" style="z-index:10001;max-height:220px;overflow-y:auto;width:100%">
                  <li v-for="c in clienteRefSuggestions" :key="c.id" @mousedown.prevent="selectClienteRef(c)"
                      class="list-group-item list-group-item-action small cursor-pointer">
                    {{ c.nombre }} <span class="text-muted">· #{{ c.id }}<template v-if="c.direccion"> · {{ c.direccion }}</template></span>
                  </li>
                </ul>
                <div v-if="createModal.cliente_ref" class="mt-1 small text-success">
                  <i class="fa fa-check-circle me-1"></i>{{ createModal.cliente_ref.nombre }} · #{{ createModal.cliente_ref.id }}
                </div>
                <div class="form-text">Solo si la orden es por una caja reportada por un cliente.</div>
              </div>
              <!-- Cliente o prospecto. Al crear: solo prospecto, como siempre. Al editar (#1228): un solo buscador
                   de clientes y prospectos por nombre o teléfono (el de prospectos que ya existía + clientes con el
                   motor del listado de Clientes). Nunca los dos a la vez. -->
              <div v-else class="col-md-6 position-relative">
                <label class="form-label">{{ createModal.editId ? 'Cliente o prospecto' : 'Prospecto (CRM)' }}</label>
                <div class="input-group">
                  <input v-model="prospSearch" @input="debounceProspSearch" @focus="openProspList"
                         @blur="closeProspListDelayed"
                         type="text" class="form-control"
                         :placeholder="createModal.editId ? 'Buscar cliente o prospecto por nombre o teléfono…' : 'Buscar prospecto…'"
                         :disabled="vinculoElegido || bloqueoCambioCliente">
                  <button v-if="vinculoElegido && !bloqueoCambioCliente" @click="quitarVinculo" type="button"
                          class="btn btn-outline-secondary" :title="createModal.client_id ? 'Quitar cliente' : 'Quitar prospecto'">
                    <i class="fa fa-times"></i>
                  </button>
                </div>
                <div v-if="prospListOpen && haySugerencias"
                     class="list-group mt-1 position-absolute shadow" style="z-index:10001;max-height:260px;overflow-y:auto;width:100%">
                  <template v-if="createModal.editId && clientSuggestions.length">
                    <li class="list-group-item prosp-group-header small fw-semibold py-1">Clientes</li>
                    <li v-for="c in clientSuggestions" :key="'c'+c.id" @click="selectCliente(c)"
                        class="list-group-item list-group-item-action small cursor-pointer">
                      {{ c.nombre }}
                      <span class="text-muted">· #{{ c.id }}<template v-if="c.telefono"> · {{ c.telefono }}</template><template v-if="c.colonia"> · {{ c.colonia }}</template></span>
                    </li>
                  </template>
                  <template v-if="prospSuggestions.propios.length">
                    <li class="list-group-item prosp-group-header small fw-semibold py-1">
                      Prospectos de {{ createModal.colaborador_name || 'este colaborador' }}
                    </li>
                    <li v-for="p in prospSuggestions.propios" :key="'p'+p.id" @click="selectProspecto(p)"
                        class="list-group-item list-group-item-action small cursor-pointer">
                      {{ p.nombre }} <span class="text-muted">· {{ p.telefono }} · {{ p.status }}</span>
                    </li>
                  </template>
                  <template v-if="prospSuggestions.generales.length">
                    <li class="list-group-item prosp-group-header small fw-semibold py-1">Otros prospectos</li>
                    <li v-for="p in prospSuggestions.generales" :key="'g'+p.id" @click="selectProspecto(p)"
                        class="list-group-item list-group-item-action small cursor-pointer">
                      {{ p.nombre }} <span class="text-muted">· {{ p.telefono }} · {{ p.status }}</span>
                    </li>
                  </template>
                </div>
                <div v-if="createModal.client_id" class="mt-1 small text-success">
                  <i class="fa fa-user me-1"></i>Cliente #{{ createModal.client_id }} · {{ createModal.client_name }}
                </div>
                <div v-if="createModal.crm_lead_id" class="mt-1 small text-success">
                  <i class="fa fa-check-circle me-1"></i>{{ createModal.crm_lead_name }}
                </div>
                <div v-if="bloqueoCambioCliente" class="mt-1 small text-muted">
                  <i class="fa fa-lock me-1"></i>No se puede cambiar: la orden trae {{ createModal.vinculos.join(' y ') }}
                  del cliente actual. Si el cliente es otro, elimínala y créala de nuevo.
                </div>
                <div v-if="createModal.client_id && createModal.crm_lead_id" class="mt-1 small text-danger">
                  Una orden es para un cliente o un prospecto, no ambos.
                </div>
              </div>
              <!-- #1228: qué cambiará al guardar si se cambió el cliente o prospecto. -->
              <!-- #3149: en el domicilio quedó un drop instalado sin cliente. -->
              <div v-if="avisosDrop.length" class="col-12">
                <div v-for="a in avisosDrop" :key="a.drop_id" class="alert alert-warning py-2 small mb-1">
                  <div class="mb-1"><i class="fa fa-exclamation-triangle me-1"></i>Ya hay un drop aquí (caja {{ a.caja }}, folio {{ a.folio || 'sin folio' }}, {{ a.metros }} m)</div>
                  <button type="button" class="tc-btn btn-xs me-2" :class="{ 'tc-btn-primary': createModal.drop_id === a.drop_id && createModal.drop_decision === 'reconectar' }"
                          :aria-pressed="createModal.drop_id === a.drop_id && createModal.drop_decision === 'reconectar'" @click="elegirDrop(a, 'reconectar')">Reconectar</button>
                  <button type="button" class="tc-btn btn-xs" :class="{ 'tc-btn-primary': createModal.drop_id === a.drop_id && createModal.drop_decision === 'nuevo' }"
                          :aria-pressed="createModal.drop_id === a.drop_id && createModal.drop_decision === 'nuevo'" @click="elegirDrop(a, 'nuevo')">Instalar uno nuevo</button>
                </div>
              </div>
              <div v-if="cambioDeCliente" class="col-12">
                <div class="alert alert-info py-2 small mb-0">
                  <div class="fw-semibold mb-1"><i class="fa fa-info-circle me-1"></i>Al guardar cambiará:</div>
                  <div>{{ cambioDeCliente.de }} → <strong>{{ cambioDeCliente.a }}</strong></div>
                  <div v-if="cambioDeCliente.conDireccion">
                    Dirección que verá el técnico: {{ cambioDeCliente.dirDe || 'sin dirección' }} →
                    <strong>{{ cambioDeCliente.dirA || 'sin dirección' }}</strong>
                  </div>
                  <div class="text-muted mt-1">El cliente o prospecto anterior no se modifica.</div>
                </div>
              </div>
              <!-- Item #1200: campos de la plantilla del tipo de planta externa (solo los de creación). -->
              <div v-if="esPlantaExterna" class="col-12">
                <div class="border rounded p-3 no-datos-orden">
                  <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                    <h6 class="mb-0 fw-semibold">Datos de la orden</h6>
                    <select v-if="plantillas.length > 1" v-model="createModal.template_id" class="form-select form-select-sm w-auto"
                            aria-label="Plantilla" id="no_plantilla">
                      <option :value="null">— Plantilla —</option>
                      <option v-for="p in plantillas" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                  </div>
                  <div v-if="plantillasCargando" class="small text-muted"><span class="spinner-border spinner-border-sm me-1"></span>Cargando plantilla…</div>
                  <div v-else-if="!plantillas.length" class="alert alert-warning small mb-0">
                    Este tipo de orden todavía no tiene una plantilla activa.
                  </div>
                  <div v-else-if="!plantillaSel" class="small text-muted">Elige la plantilla de la orden.</div>
                  <template v-else>
                    <div v-if="plantillaSel.description" class="small text-muted mb-2" style="white-space:pre-line">{{ plantillaSel.description }}</div>
                    <CamposPlantilla v-model="createModal.datos" :campos="camposCreacion" :errores="erroresCampos" id-prefix="no" />
                    <div v-if="camposCierre.length" class="small text-muted mt-3">
                      <i class="fa fa-info-circle me-1"></i>El técnico capturará al cerrar: {{ textoCamposCierre }}.
                    </div>
                    <div v-if="plantillaSel.checklist?.length" class="mt-3">
                      <div class="small fw-semibold mb-1">Materiales</div>
                      <ul class="small mb-0 ps-3">
                        <li v-for="(m, i) in plantillaSel.checklist" :key="i">{{ textoMaterial(m) }}</li>
                      </ul>
                    </div>
                  </template>
                </div>
              </div>
              <div v-if="esPlantaExterna && !createModal.editId" class="col-12">
                <label class="form-label" for="no_caja">Caja que se va a trabajar <span class="text-muted">(opcional)</span></label>
                <CajaTrabajadaSelector v-model="createModal.caja" input-id="no_caja" />
              </div>
              <!-- Carga de trabajo (item #1158): cuántas órdenes tiene ya cada quien por día; tocar un día lo elige. -->
              <div class="col-12">
                <label class="form-label">Trabajo ya asignado</label>
                <CargaCalendario v-model="diaNuevaOrden" :colaborador-id="idsCarga" />
              </div>
              <!-- El día es obligatorio, igual que en «Asignar trabajo» (2026-10-27): sin él la orden no le
                   salía al técnico en «Mi día». La hora es opcional. -->
              <div class="col-md-6">
                <label class="form-label" for="no_fecha">Agendar para <span class="text-danger">*</span></label>
                <FechaHoraOrden v-model="createModal.scheduled_at" input-id="no_fecha" :colaborador-id="createModal.colaborador_id" :orden-id="createModal.editId" />
                <div class="form-text">La hora es opcional.</div>
              </div>
              <div v-if="!createModal.editId" class="col-md-6">
                <label class="form-label" for="no_prioridad">Prioridad</label>
                <select id="no_prioridad" v-model="createModal.prioridad" class="form-select tc-select">
                  <option v-for="p in PRIORIDADES" :key="p.valor" :value="p.valor">{{ p.texto }}</option>
                </select>
                <div class="form-text">Es el color con el que la ve el técnico en su calendario y en el mapa.</div>
              </div>
              <!-- 2-dic-2026 (jefe de planta externa): cuánto estima que tardan; contra eso se mide lo que tardan. -->
              <div class="col-md-6">
                <label class="form-label" for="no_estimado">Tiempo estimado<span v-if="esPlantaExterna" class="text-danger"> *</span></label>
                <div class="d-flex gap-2">
                  <select id="no_estimado" v-model="createModal.estimado" class="form-select tc-select" :disabled="!!createModal.estimadoOtro">
                    <option :value="null">{{ esPlantaExterna ? 'Elige el tiempo' : 'Sin estimar' }}</option>
                    <option v-for="e in ESTIMADOS" :key="e.valor" :value="e.valor">{{ e.texto }}</option>
                  </select>
                  <input v-model="createModal.estimadoOtro" type="number" min="0.1" step="0.5" class="form-control" style="max-width: 9rem" placeholder="Otro (horas)" aria-label="Otro tiempo estimado en horas">
                </div>
                <div class="form-text">Un día es una jornada de 8 h. Si tardan más, al cerrarla escriben por qué.<template v-if="esPlantaExterna"> En planta externa es obligatorio: de él salen los puntos.</template></div>
              </div>
              <div class="col-12">
                <label class="form-label">Notas</label>
                <textarea v-model="createModal.notes" class="form-control" rows="2"></textarea>
              </div>
              <div v-if="createModal.error" class="col-12">
                <!-- #1227: el choque de agenda se marca con su propio icono; se quita al cambiar fecha o persona. -->
                <div ref="errorOrden" class="alert alert-danger py-2 small mb-0" role="alert">
                  <i class="fa me-1" :class="createModal.choque ? 'fa-calendar-times' : 'fa-exclamation-circle'"></i>{{ createModal.error }}
                </div>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button @click="createModal.show=false" class="btn btn-secondary" :disabled="createModal.saving">Cancelar</button>
            <button @click="saveOrder" class="btn btn-primary" :disabled="createModal.saving">
              <span v-if="createModal.saving"><span class="spinner-border spinner-border-sm me-1"></span>Guardando…</span>
              <span v-else>{{ createModal.editId ? 'Guardar cambios' : 'Crear orden' }}</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal ver detalle -->
    <div v-if="detail.show" class="modal d-block" tabindex="-1" style="background:rgba(0,0,0,.5);z-index:9999">
      <div class="modal-dialog modal-lg">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Orden #{{ detail.order?.id }} — {{ fullName(detail.order?.colaborador?.user) }}</h5>
            <button @click="detail.show=false" type="button" class="btn-close"></button>
          </div>
          <div class="modal-body" v-if="detail.order">
            <div class="row g-3">
              <div class="col-md-4"><strong>Tipo:</strong> {{ detail.order.type?.name }}</div>
              <div class="col-md-2"><strong>Pts:</strong> {{ detail.order.points }}</div>
              <div class="col-md-3"><strong>Estado:</strong> <span class="tc-status" :class="statusBadge(detail.order.status)">{{ statusLabel(detail.order.status) }}</span></div>
              <div class="col-md-3"><strong>Agendada:</strong> {{ fechaAgenda(detail.order.scheduled_at) }}</div>
              <div class="col-12" v-if="detail.order.equipo">
                <strong>Equipo:</strong> {{ detail.order.equipo.nombre }}
                · <strong>Líder:</strong> {{ fullName(detail.order.colaborador?.user) }}
                <template v-if="detail.order.auxiliares?.length"> · <strong>Integrantes:</strong> {{ nombresAuxiliares(detail.order) }}</template>
              </div>
              <div class="col-12" v-else-if="detail.order.auxiliares?.length">
                <strong>Auxiliares:</strong> {{ nombresAuxiliares(detail.order) }}
              </div>
              <div class="col-md-4" v-if="detail.order.cliente?.nombre">
                <strong>{{ detail.order.type?.area === 'planta_externa' ? 'Cliente de referencia:' : 'Cliente:' }}</strong>
                <a v-if="puedeAbrirCliente" :href="`/cliente/editar/${detail.order.cliente.id}`">{{ detail.order.cliente.nombre }}</a>
                <template v-else>{{ detail.order.cliente.nombre }}</template>
              </div>
              <div class="col-md-4" v-if="detail.order.prospecto?.nombre">
                <strong>Prospecto (CRM):</strong> {{ detail.order.prospecto.nombre }}
              </div>
              <div class="col-md-4" v-if="detail.order.validated_at">
                <strong>Validada:</strong> {{ formatDatetime(detail.order.validated_at) }}<br>
                <small class="text-muted">por {{ detail.order.validated_by?.name }}</small>
              </div>
              <!-- #3255: la caja del mapa que se trabajó; con ella la orden sale en el Historial de la caja. -->
              <div class="col-12" v-if="detail.order.puede_editar_caja || detail.order.caja_trabajada">
                <strong>Caja trabajada:</strong>
                <CajaTrabajadaSelector v-if="detail.order.puede_editar_caja" :model-value="detail.order.caja_trabajada"
                  :disabled="cajaEdit.guardando" @update:model-value="guardarCaja" />
                <span v-else> {{ detail.order.caja_trabajada.tipo }} · {{ detail.order.caja_trabajada.nombre }}</span>
                <div v-if="cajaEdit.error" class="text-danger small mt-1">{{ cajaEdit.error }}</div>
              </div>
              <!-- Item #1200: en órdenes con plantilla, la descripción es el texto armado que ve el técnico. -->
              <div class="col-12" v-if="detail.order.notes && !detail.order.datos && !detail.order.puede_editar_nota"><strong>Notas:</strong> {{ detail.order.notes }}</div>
              <!-- 3-dic-2026 (jefe de planta externa): quien creó la orden o su jefe editan la nota hasta que se valide. -->
              <div class="col-12" v-if="detail.order.puede_editar_nota">
                <template v-if="!notaEdit.abierta">
                  <strong>Notas:</strong> {{ (detail.order.datos ? detail.order.nota_orden : detail.order.notes) || 'Sin nota' }}
                  <button type="button" class="tc-btn ms-2" @click="abrirNota"><i class="fa fa-pen me-1"></i>Editar nota</button>
                </template>
                <div v-else>
                  <label class="form-label small mb-1" for="ord-nota-editar">Nota de la orden</label>
                  <textarea id="ord-nota-editar" v-model="notaEdit.texto" class="form-control form-control-sm" rows="3" maxlength="5000"></textarea>
                  <div v-if="notaEdit.error" class="text-danger small mt-1">{{ notaEdit.error }}</div>
                  <div class="mt-2">
                    <button type="button" class="tc-btn tc-btn-ok" :disabled="notaEdit.guardando" @click="guardarNota">Guardar nota</button>
                    <button type="button" class="tc-btn ms-1" :disabled="notaEdit.guardando" @click="notaEdit.abierta = false">Cancelar</button>
                  </div>
                </div>
              </div>
              <div class="col-12" v-if="detail.order.eliminada">
                <div class="alert alert-secondary py-2 small mb-0">
                  <i class="fa fa-trash-alt me-1"></i>Eliminada el {{ formatDatetime(detail.order.eliminada.cuando) }}
                  por {{ detail.order.eliminada.por || 'alguien' }}. Motivo: {{ detail.order.eliminada.motivo }}
                </div>
              </div>
              <!-- #1326: el técnico no pudo completarla; la orden está con el supervisor. 21-nov-2026: el técnico pide
                   cancelarla y el supervisor aprueba (se elimina con su motivo) o rechaza (se la regresa). -->
              <div class="col-12" v-if="detail.order.incidencia && !detail.order.eliminada">
                <div class="alert alert-warning py-2 small mb-0">
                  <div class="fw-semibold"><i class="fa fa-exclamation-triangle me-1"></i>El técnico pide cancelarla: {{ detail.order.incidencia.motivo_texto }}</div>
                  <div v-if="detail.order.incidencia.nota">{{ detail.order.incidencia.nota }}</div>
                  <div class="text-muted">{{ detail.order.incidencia.por || 'El técnico' }} · {{ formatDatetime(detail.order.incidencia.cuando) }}</div>
                  <div class="mt-1">Aprueba la cancelación (la orden se elimina con su motivo) o recházala para regresársela al técnico. También puedes reprogramarla o pasarla a otra persona.</div>
                </div>
              </div>
              <!-- #1286: devuelta al técnico (revisión del supervisor) o corrección sobre la ya validada. -->
              <div class="col-12" v-if="detail.order.correccion && !detail.order.eliminada">
                <div class="alert py-2 small mb-0" :class="detail.order.correccion.estado === 'enviada' ? 'alert-info' : 'alert-warning'">
                  <div class="fw-semibold">
                    <i class="fa fa-camera me-1"></i>{{ tituloCorreccion(detail.order.correccion) }}
                  </div>
                  <div>{{ detail.order.correccion.motivo }}</div>
                  <div class="text-muted">
                    {{ detail.order.correccion.modo === 'devolucion' ? 'Devuelta por' : 'Pedida por' }}
                    {{ detail.order.correccion.pedida_por || 'alguien' }} · {{ formatDatetime(detail.order.correccion.pedida_at) }}
                    <template v-if="detail.order.correccion.enviada_at"> · {{ detail.order.correccion.modo === 'devolucion' ? 'terminada otra vez' : 'enviada' }} {{ formatDatetime(detail.order.correccion.enviada_at) }}</template>
                  </div>
                  <div v-if="detail.order.correccion.nota_tecnico" class="mt-1"><strong>Nota del técnico:</strong> {{ detail.order.correccion.nota_tecnico }}</div>
                  <div class="mt-1">{{ ayudaCorreccion(detail.order.correccion) }}</div>
                </div>
              </div>
              <!-- 30-nov-2026 (Irving): los avisos de la evidencia van al supervisor; aquí los autoriza o descarta. -->
              <div class="col-12" v-if="detail.order.avisos_evidencia && detail.order.avisos_evidencia.abiertos.length && !detail.order.eliminada">
                <div class="alert py-2 small mb-0" :class="detail.order.avisos_evidencia.semaforo === 'rojo' ? 'alert-danger' : 'alert-warning'">
                  <div class="fw-semibold mb-1">
                    <i class="fa fa-exclamation-triangle me-1"></i>Avisos de la evidencia ({{ detail.order.avisos_evidencia.abiertos.length }})
                  </div>
                  <div v-for="a in detail.order.avisos_evidencia.abiertos" :key="a.id" class="d-flex align-items-start gap-2 py-1 border-top">
                    <span class="ord-aviso-punto mt-1" :class="a.semaforo === 'rojo' ? 'rojo' : 'ambar'"></span>
                    <div class="flex-grow-1"><strong>{{ a.titulo }}:</strong> {{ a.mensaje }}</div>
                    <button type="button" class="tc-btn tc-btn-ok" :disabled="avisoGuardando === a.id" @click="resolverAviso(a, 'autorizada')">Autorizar</button>
                    <button type="button" class="tc-btn" :disabled="avisoGuardando === a.id" @click="resolverAviso(a, 'descartada')">Descartar</button>
                  </div>
                  <div v-if="avisoError" class="text-danger mt-1">{{ avisoError }}</div>
                </div>
              </div>
              <!-- 2-dic-2026 (jefe de planta externa): estimado contra lo que tardaron y por qué tardaron más. -->
              <div class="col-12" v-if="detail.order.tiempo && (detail.order.tiempo.estimado_min !== null || detail.order.tiempo.real_min !== null)">
                <div class="border rounded p-2 small" :class="tiempoExcedido(detail.order.tiempo) ? 'border-danger' : ''">
                  <strong><i class="fa fa-stopwatch me-1"></i>Tiempo:</strong>
                  estimado {{ duracionTexto(detail.order.tiempo.estimado_min) }}
                  <template v-if="detail.order.tiempo.real_min !== null">
                    · {{ detail.order.status === 'completed' || detail.order.status === 'validated' ? 'tardó' : 'lleva' }}
                    <strong :class="tiempoExcedido(detail.order.tiempo) ? 'text-danger' : ''">{{ duracionTexto(detail.order.tiempo.real_min) }}</strong>
                    <template v-if="tiempoExcedido(detail.order.tiempo)"> ({{ duracionTexto(detail.order.tiempo.real_min - detail.order.tiempo.estimado_min) }} más)</template>
                  </template>
                  <span v-if="detail.order.tiempo.pausada" class="text-muted"> · en pausa</span>
                  <div v-if="detail.order.tiempo.motivo_excedido" class="mt-1"><strong>Por qué tardó más:</strong> {{ detail.order.tiempo.motivo_excedido }}</div>
                </div>
              </div>
              <!-- 30-nov-2026: la velocidad medida en el MikroTik del cliente desde la app. -->
              <div class="col-12" v-if="detail.order.velocidad && !detail.order.eliminada">
                <div class="alert alert-light border py-2 small mb-0">
                  <div class="fw-semibold"><i class="fa fa-tachometer-alt me-1"></i>Velocidad medida en el MikroTik</div>
                  <div v-for="f in ['bajada', 'subida']" :key="f">
                    <template v-if="detail.order.velocidad[f]">
                      {{ f === 'bajada' ? 'Bajada' : 'Subida' }}:
                      <template v-if="detail.order.velocidad[f].mbps !== null">
                        <strong>{{ detail.order.velocidad[f].mbps }} Mbps</strong>
                        <template v-if="detail.order.velocidad[f].plan_mbps"> de {{ detail.order.velocidad[f].plan_mbps }} ({{ detail.order.velocidad[f].porcentaje }} %)</template>
                      </template>
                      <template v-else>{{ detail.order.velocidad[f].motivo || 'sin medir' }}</template>
                    </template>
                  </div>
                  <div class="text-muted">Medida {{ formatDatetime(detail.order.velocidad.medida_at) }} · aviso si queda debajo del {{ detail.order.velocidad.umbral }} %</div>
                </div>
              </div>
              <!-- 30-nov-2026 (Irving): lo que leyó la ONU al cerrarla. El técnico no lo ve en su app. -->
              <div class="col-12" v-if="detail.order.potencia_onu && !detail.order.eliminada">
                <div class="alert py-2 small mb-0" :class="clasePotencia(detail.order.potencia_onu)">
                  <div class="fw-semibold">
                    <i class="fa fa-signal me-1"></i>Potencia de la ONU: {{ textoPotencia(detail.order.potencia_onu) }}
                  </div>
                  <div v-if="detail.order.potencia_onu.resultado === 'sin_verificar'">
                    {{ detail.order.potencia_onu.motivo || 'No se pudo leer la ONU.' }} Revísala antes de validar.
                  </div>
                  <div v-else-if="detail.order.potencia_onu.resultado === 'fuera' && detail.order.potencia_onu.motivo">
                    {{ detail.order.potencia_onu.motivo }}
                  </div>
                  <!-- 30-nov-2026: contra lo que su caja del Mapa de Red debería entregar. -->
                  <div v-if="detail.order.potencia_onu.caja" :class="{ 'fw-semibold': Math.abs(detail.order.potencia_onu.caja.dif_db) > detail.order.potencia_onu.caja.tolerancia_db }">
                    Su caja: {{ dbm(detail.order.potencia_onu.caja.ref_dbm) }}
                    ({{ detail.order.potencia_onu.caja.fuente === 'esperada' ? 'esperada en el Mapa de Red' : 'lo que reciben sus vecinos' }})
                    · diferencia {{ detail.order.potencia_onu.caja.dif_db }} dB
                  </div>
                  <div class="text-muted">
                    Límite {{ dbm(detail.order.potencia_onu.limite_dbm) }}<template v-if="detail.order.potencia_onu.limite_subida_dbm != null">, subida {{ dbm(detail.order.potencia_onu.limite_subida_dbm) }}</template> · leída {{ formatDatetime(detail.order.potencia_onu.leida_at) }}
                    <template v-if="detail.order.potencia_onu.intentos > 1">
                      · {{ detail.order.potencia_onu.intentos }} intentos de cerrar<template v-if="detail.order.potencia_onu.intentos_fuera">, {{ detail.order.potencia_onu.intentos_fuera }} fuera de lo permitido</template>
                    </template>
                  </div>
                </div>
              </div>
              <!-- #1286: terminada, espera la revisión del supervisor. -->
              <div class="col-12" v-if="detail.order.puede_devolver && !detail.order.correccion">
                <div class="alert alert-warning py-2 small mb-0">
                  <i class="fa fa-clipboard-check me-1"></i>El técnico la terminó y espera tu revisión: revisa sus fotos en «Documentación»
                  y valídala (ahí cuentan sus puntos) o devuélvesela con una nota.
                </div>
              </div>
              <div class="col-12" v-if="detail.order.atrasada && !detail.order.eliminada">
                <div class="alert alert-danger py-2 small mb-0">
                  <i class="fa fa-exclamation-circle me-1"></i>Atrasada: ya pasó su día y no se ha terminado. Hay que terminarla o reprogramarla con un motivo.
                </div>
              </div>
            </div>
            <div v-if="detail.order.datos" class="mt-3 detalle-datos-orden">
              <h6 class="fw-semibold mb-2">
                Datos de la orden
                <small v-if="detail.order.datos.plantilla" class="text-muted fw-normal">· {{ detail.order.datos.plantilla }}</small>
              </h6>
              <CamposPlantilla solo-lectura id-prefix="det" :campos="camposDetalle('creacion')" :model-value="detail.order.datos.valores || {}" />
              <template v-if="camposDetalle('cierre').length">
                <div class="small fw-semibold mt-3 mb-2">Se captura al cerrar</div>
                <CamposPlantilla solo-lectura id-prefix="detc" texto-vacio="Pendiente" :campos="camposDetalle('cierre')" :model-value="detail.order.datos.valores || {}" />
              </template>
              <div v-if="detail.order.checklist?.length" class="mt-3">
                <div class="small fw-semibold mb-1">Materiales</div>
                <ul class="small mb-0 ps-3">
                  <li v-for="m in detail.order.checklist" :key="m.id">
                    <i v-if="m.checked" class="fa fa-check text-success me-1" title="Marcado por el técnico"></i>{{ textoMaterial(m) }}
                    <!-- #1202: lo que el técnico anotó que usó al cerrar. -->
                    <span v-if="m.cantidad_usada !== null && m.cantidad_usada !== undefined" class="text-muted">
                      · usó {{ Number(m.cantidad_usada) }}{{ m.unidad ? ' ' + m.unidad : '' }}
                    </span>
                    <!-- #1202 punto 4: el material por pieza sale de la custodia del responsable al validar. -->
                    <template v-if="m.inventory_item_id">
                      <span v-if="m.custodia_at" class="text-muted"> · descontado de la custodia: {{ m.custodia_descontada }}</span>
                      <span v-else class="text-muted"> · se descuenta de la custodia al validar</span>
                      <span v-if="m.custodia_faltante > 0" class="text-danger fw-semibold"> · faltaron {{ m.custodia_faltante }} en la custodia</span>
                    </template>
                  </li>
                </ul>
              </div>
              <details v-if="detail.order.notes" class="mt-3 small">
                <summary class="text-muted">Texto que ve el técnico en la app y el portal</summary>
                <div class="mt-2 p-2 border rounded" style="white-space:pre-line">{{ detail.order.notes }}</div>
              </details>
            </div>
            <OrdenDocumentacion :key="versionDocumentacion" :orden-id="detail.ref ?? detail.order.id" />
            <div v-if="detail.order.reprogramaciones?.length" class="mt-3">
              <h6>Cambios de día</h6>
              <ul class="list-group list-group-flush">
                <li v-for="(r, i) in detail.order.reprogramaciones" :key="i" class="list-group-item px-0 py-1 small">
                  <strong>{{ fechaAgenda(r.de) }} → {{ fechaAgenda(r.a) }}</strong>
                  <span v-if="r.atrasada" class="ord-atrasada">estaba atrasada</span>
                  <div>{{ r.motivo }}</div>
                  <div class="text-muted">{{ r.quien || 'Alguien' }} · {{ formatDatetime(r.cuando) }}</div>
                </li>
              </ul>
            </div>
            <div v-if="detail.order.activities?.length" class="mt-3">
              <h6>Actividades</h6>
              <ul class="list-group list-group-flush">
                <li v-for="a in detail.order.activities" :key="a.id" class="list-group-item px-0 py-1 small">
                  {{ a.description }}
                  <span v-if="a.duration_minutes" class="text-muted ms-1">({{ a.duration_minutes }} min)</span>
                </li>
              </ul>
            </div>
          </div>
          <div class="modal-footer">
            <button v-if="detail.order?.validated_at && puedeCorregir" @click="openCorregir(detail.order)" class="btn btn-warning">Corregir orden validada</button>
            <button v-if="puedeCrear && detail.order && detail.order._source === 'task' && !detail.order.eliminada && ['pending', 'in_progress'].includes(detail.order.status)"
                    @click="abrirReprogramar(detail.order)" class="btn btn-outline-danger">Reprogramar</button>
            <!-- #1225: también desde la vista Agenda, que abre este mismo detalle. -->
            <button v-if="esEditable(detail.order) && puedeEditarOrden" @click="abrirEditar(detail.order)" class="btn btn-outline-primary">
              <i class="fa fa-pencil-alt me-1"></i>Editar
            </button>
            <button v-if="detail.order?.incidencia && esEliminable(detail.order) && puedeEliminarOrden" @click="aprobarCancelacion(detail.order)" class="btn btn-danger">
              <i class="fa fa-check me-1"></i>Aprobar cancelación
            </button>
            <button v-if="detail.order?.incidencia && !detail.order.eliminada && puedeEditarOrden" @click="regresarAlTecnico(detail.order)"
                    class="btn btn-outline-secondary" :disabled="regresando" title="Se la regresa al técnico como estaba">
              <span v-if="regresando" class="spinner-border spinner-border-sm me-1"></span><i v-else class="fa fa-undo me-1"></i>Rechazar cancelación
            </button>
            <!-- #1286: revisión del supervisor: validar (cuentan los puntos) o devolver con una nota. -->
            <template v-if="puedeValidar && detail.order?.puede_devolver">
              <button @click="openValidate(detail.order)" class="btn btn-success">
                <i class="fa fa-check me-1"></i>Validar
              </button>
              <button @click="abrirCorreccion(detail.order, true)" class="btn btn-outline-danger">
                <i class="fa fa-undo me-1"></i>Devolver con nota
              </button>
            </template>
            <!-- #1286: fotos de corrección sobre la orden ya validada: pedirlas, darlas por buenas o cancelar. -->
            <template v-if="puedePedirCorreccion(detail.order)">
              <button v-if="detail.order.correccion?.estado === 'enviada'" @click="cerrarCorreccion(detail.order, 'aceptada')"
                      class="btn btn-success" :disabled="cerrandoCorreccion">
                <i class="fa fa-check me-1"></i>Dar por buena
              </button>
              <button v-if="detail.order.correccion?.estado !== 'pedida'" @click="abrirCorreccion(detail.order)"
                      class="btn btn-outline-primary" :disabled="cerrandoCorreccion">
                <i class="fa fa-camera me-1"></i>{{ detail.order.correccion ? 'Pedir otra corrección' : 'Pedir corrección al técnico' }}
              </button>
              <button v-else @click="cerrarCorreccion(detail.order, 'cancelada')" class="btn btn-outline-secondary" :disabled="cerrandoCorreccion">
                Cancelar corrección
              </button>
            </template>
            <button v-if="esEliminable(detail.order) && puedeEliminarOrden && !detail.order.incidencia" @click="abrirEliminar(detail.order)" class="btn btn-danger">
              <i class="fa fa-trash-alt me-1"></i>Eliminar orden
            </button>
            <button v-if="detail.order?.eliminada && puedeEliminarOrden" @click="restaurarOrden(detail.order)" class="btn btn-success">
              <i class="fa fa-undo me-1"></i>Restaurar
            </button>
            <button @click="detail.show=false" class="btn btn-secondary">Cerrar</button>
          </div>
        </div>
      </div>
    </div>

    <ReprogramarOrden v-if="reprogramar" :orden="reprogramar" :fecha-inicial="reprogramar.fechaInicial"
                      :url="`/talento/api/ordenes/${reprogramar.id}/reprogramar`"
                      :cancelacion="reprogramar.fuente === 'task' ? (puedeEliminarOrden ? 'eliminar' : 'supervisor') : null"
                      :url-cancelada="`/talento/api/ordenes/${reprogramar.id}/cancelada`"
                      @cerrar="reprogramar = null" @reprogramada="trasReprogramar" @cancelada="eliminarDesdeReprogramar" />

    <!-- Modal devolver con nota / pedir corrección al técnico (#1286) -->
    <div v-if="correccionModal.show" class="modal d-block" tabindex="-1" style="background:rgba(0,0,0,.5);z-index:9999"
         role="dialog" aria-modal="true" aria-labelledby="correccion-titulo">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 id="correccion-titulo" class="modal-title">
              {{ correccionModal.devolver ? 'Devolver al técnico' : (correccionModal.otra ? 'Pedir otra corrección' : 'Pedir corrección al técnico') }}
              · orden #{{ correccionModal.order?.id }}
            </h5>
            <button @click="correccionModal.show = false" type="button" class="btn-close" aria-label="Cerrar"></button>
          </div>
          <div class="modal-body">
            <p v-if="correccionModal.devolver" class="small text-muted">
              La orden regresa a «En curso» en la app del técnico con tu nota. La corrige, la vuelve a terminar y regresa a tu
              revisión. Sus puntos cuentan cuando la valides. Necesita la app 1.30.
            </p>
            <p v-else class="small text-muted">
              La orden sigue validada y con sus puntos. El técnico la vuelve a ver en «Mi día» de la app con este motivo,
              sube las fotos de la corrección y te la envía. Necesita la app 1.29 o más nueva.
            </p>
            <label for="correccion-motivo" class="form-label">¿Qué hay que corregir? *</label>
            <textarea id="correccion-motivo" v-model="correccionModal.motivo" class="form-control" rows="3" maxlength="1000"
                      placeholder="Ej. La foto del serial salió borrosa; tómala de nuevo."></textarea>
            <div v-if="correccionModal.error" class="text-danger small mt-2">{{ correccionModal.error }}</div>
          </div>
          <div class="modal-footer">
            <button @click="correccionModal.show = false" type="button" class="btn btn-secondary">Cancelar</button>
            <button @click="guardarCorreccion" type="button" class="btn btn-primary"
                    :disabled="correccionModal.saving || correccionModal.motivo.trim().length < 5">
              <span v-if="correccionModal.saving" class="spinner-border spinner-border-sm me-1"></span>{{ correccionModal.devolver ? 'Devolver' : 'Pedir corrección' }}
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal corregir orden validada (UNI-T D7.3) -->
    <div v-if="corregirModal.show" class="modal d-block" tabindex="-1" style="background:rgba(0,0,0,.5);z-index:9999">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Corregir orden validada #{{ corregirModal.order?.id }}</h5>
            <button @click="corregirModal.show=false" type="button" class="btn-close"></button>
          </div>
          <div class="modal-body">
            <div class="mb-2">
              <label class="form-label">Tipo</label>
              <select v-model="corregirModal.tipo_id" class="form-select">
                <option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option>
              </select>
            </div>
            <div class="mb-2">
              <label class="form-label">Puntos <small class="text-muted">(vacío = los del tipo)</small></label>
              <input v-model="corregirModal.puntos" type="number" min="0" class="form-control">
            </div>
            <div class="mb-2">
              <label class="form-label">Motivo <small class="text-muted">(obligatorio, mínimo 10 caracteres)</small></label>
              <textarea v-model="corregirModal.motivo" rows="3" class="form-control"></textarea>
            </div>
            <p class="text-muted small mb-0">Si la semana de pago ya está cerrada, la orden no se reescribe: se registra un ajuste en la siguiente semana abierta.</p>
            <div v-if="corregirModal.error" class="alert alert-danger py-1 mt-2 mb-0">{{ corregirModal.error }}</div>
            <div v-if="corregirModal.resultado" class="alert alert-success py-1 mt-2 mb-0">{{ corregirModal.resultado }}</div>
          </div>
          <div class="modal-footer">
            <button @click="corregirModal.show=false" class="btn btn-secondary" :disabled="corregirModal.saving">Cerrar</button>
            <button @click="confirmCorregir" class="btn btn-warning" :disabled="corregirModal.saving || !!corregirModal.resultado">
              <span v-if="corregirModal.saving"><span class="spinner-border spinner-border-sm me-1"></span></span>
              Corregir
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal validar -->
    <div v-if="validateModal.show" class="modal d-block" tabindex="-1" style="background:rgba(0,0,0,.5);z-index:9999">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Validar orden</h5>
            <button @click="validateModal.show=false" type="button" class="btn-close"></button>
          </div>
          <div class="modal-body">
            <p>¿Confirmar validación de la orden <strong>#{{ validateModal.order?.id }}</strong> — <em>{{ validateModal.order?.type?.name }}</em> ({{ validateModal.order?.points }} pts)?</p>
            <p class="text-muted small mb-0">Una vez validada se contabiliza para la liquidación semanal.</p>
            <!-- 18-nov-2026 (F2c): la regla del puesto de quien la hizo paga por la calidad del trabajo. -->
            <div v-if="validateModal.pideCalificacion" class="mt-3">
              <div class="fw-semibold small mb-1">¿Cómo quedó el trabajo? <span class="text-danger">*</span></div>
              <div class="d-flex gap-1" role="radiogroup" aria-label="Calificación del trabajo de 1 a 5">
                <button v-for="n in 5" :key="n" type="button" role="radio" :aria-checked="validateModal.calificacion === n"
                        class="btn btn-sm" :class="validateModal.calificacion >= n ? 'btn-warning' : 'btn-outline-secondary'"
                        :title="`${n} de 5`" @click="validateModal.calificacion = n">
                  <i class="fa fa-star"></i>
                </button>
                <span class="small text-muted align-self-center ms-2">{{ validateModal.calificacion ? `${validateModal.calificacion} de 5` : 'Elige de 1 a 5' }}</span>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button @click="validateModal.show=false" class="btn btn-secondary" :disabled="validateModal.saving">Cancelar</button>
            <button @click="confirmValidate" class="btn btn-success" :disabled="validateModal.saving || (validateModal.pideCalificacion && !validateModal.calificacion)">
              <span v-if="validateModal.saving"><span class="spinner-border spinner-border-sm me-1"></span></span>
              Sí, validar
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- #1225: eliminar una orden pendiente, con motivo obligatorio. -->
    <div v-if="eliminarModal.show" class="modal d-block" tabindex="-1" style="background:rgba(0,0,0,.5);z-index:9999"
         role="dialog" aria-modal="true" aria-labelledby="ord_eliminar_titulo">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 id="ord_eliminar_titulo" class="modal-title">Eliminar orden #{{ eliminarModal.order?.id }}</h5>
            <button @click="cerrarEliminar" type="button" class="btn-close" aria-label="Cerrar" :disabled="eliminarModal.saving"></button>
          </div>
          <div class="modal-body">
            <p class="mb-2">
              <strong>{{ eliminarModal.order?.type?.name }}</strong>
              · {{ fullName(eliminarModal.order?.colaborador?.user) || 'Sin asignar' }}
              · {{ fechaAgenda(eliminarModal.order?.scheduled_at) }}
            </p>
            <div v-if="ligaduras(eliminarModal.order)" class="alert alert-warning py-2 small">
              <i class="fa fa-exclamation-triangle me-1"></i>Esta orden está ligada a {{ ligaduras(eliminarModal.order) }}.
              <strong>Eliminar la orden no cancela el prospecto ni la venta.</strong>
            </div>
            <fieldset>
              <legend class="form-label fs-6 mb-1">Motivo <span class="text-danger">*</span></legend>
              <div v-for="m in motivosEliminacion" :key="m.valor" class="form-check">
                <input :id="`ord_motivo_${m.valor}`" v-model="eliminarModal.motivo" :value="m.valor" type="radio"
                       name="ord_motivo" class="form-check-input">
                <label :for="`ord_motivo_${m.valor}`" class="form-check-label">{{ m.texto }}</label>
              </div>
            </fieldset>
            <div v-if="eliminarModal.motivo === 'otro'" class="mt-2">
              <label for="ord_motivo_detalle" class="form-label small mb-1">¿Por qué? <span class="text-danger">*</span></label>
              <textarea id="ord_motivo_detalle" v-model="eliminarModal.detalle" maxlength="400" rows="2" class="form-control"></textarea>
            </div>
            <p class="text-muted small mt-2 mb-0">
              Sale de la agenda y del «Mi día» de la persona, y se le avisa. Queda registrada con su motivo en «Ver eliminadas».
            </p>
            <div v-if="eliminarModal.error" class="alert alert-danger py-2 small mt-2 mb-0">{{ eliminarModal.error }}</div>
          </div>
          <div class="modal-footer">
            <button @click="cerrarEliminar" class="btn btn-secondary" :disabled="eliminarModal.saving">Cancelar</button>
            <button @click="confirmarEliminar" class="btn btn-danger" :disabled="eliminarModal.saving || !motivoEliminacionListo">
              <span v-if="eliminarModal.saving" class="spinner-border spinner-border-sm me-1"></span>Eliminar
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- #1225: menú «⋮» de la fila. Fijo a la pantalla para que la tabla con scroll no lo recorte;
         el fondo transparente lo cierra al hacer clic o desplazarse fuera (sin escuchas globales). -->
    <template v-if="menuOrden">
      <div class="ord-menu-fondo" @click="cerrarMenu" @wheel="cerrarMenu" @touchmove="cerrarMenu"></div>
      <ul class="ord-menu" role="menu" :style="{ top: menuPos.top + 'px', left: menuPos.left + 'px' }" @keydown.esc="cerrarMenu">
        <li v-if="puedeEditarOrden && esEditable(menuOrden)" role="none">
          <button type="button" role="menuitem" @click="abrirEditar(menuOrden)"><i class="fa fa-pencil-alt me-2"></i>Editar</button>
        </li>
        <li v-if="puedeEliminarOrden" role="none">
          <button type="button" role="menuitem" class="ord-menu-peligro" @click="abrirEliminar(menuOrden)"><i class="fa fa-trash-alt me-2"></i>Eliminar orden</button>
        </li>
      </ul>
    </template>

  </div>
</template>

<script>
import Swal from "sweetalert2";
import { darkMode } from "../../../hook/appConfig.js";
import Permission from "../../../helpers/Permission.js";
import { allViewHasPermission } from "../../../helpers/Request.js";
import { currentSearch } from "../../../hook/comunValues.js";
import { useTableUrlState } from "../../../hook/useTableUrlState.js";
import FechaHoraOrden from "./FechaHoraOrden.vue";
import CargaCalendario from "./CargaCalendario.vue";
import ReprogramarOrden from "./ReprogramarOrden.vue";
import TalentoAgenda from "./TalentoAgenda.vue";
import TiemposCampo from "./TiemposCampo.vue";
import { fechaAgenda } from "./fechaAgenda.js";
import CamposPlantilla from "./campos/CamposPlantilla.vue";
import CajaTrabajadaSelector from "./CajaTrabajadaSelector.vue";
import OrdenDocumentacion from "./ordenes/OrdenDocumentacion.vue";
import {
  camposDe, validarCampos, limpiarValores, erroresDeServidor, textoMaterial, esVacio,
} from "./campos/camposPlantilla.js";

const VISTA_KEY = "talento.ordenes.vista";

// Mismos colores que el calendario (app y web): Alta rojo, Media naranja, Baja azul.
// 2-dic-2026 (jefe de planta externa): tiempos estimados de la lista; un día = jornada de 8 h.
const MINUTOS_DIA = 8 * 60;
const ESTIMADOS = [
  { valor: 30, texto: "30 min" }, { valor: 60, texto: "1 h" }, { valor: 90, texto: "1 h 30 min" }, { valor: 120, texto: "2 h" },
  { valor: 180, texto: "3 h" }, { valor: 240, texto: "4 h" }, { valor: 480, texto: "1 día" }, { valor: 960, texto: "2 días" },
  { valor: 1440, texto: "3 días" }, { valor: 2400, texto: "5 días" },
];
function duracionTexto(min) {
  if (min === null || min === undefined) return "—";
  const m = Math.max(0, Math.round(Number(min)));
  const dias = Math.floor(m / MINUTOS_DIA), h = Math.floor((m % MINUTOS_DIA) / 60), r = m % 60;
  const partes = [];
  if (dias) partes.push(`${dias} ${dias === 1 ? "día" : "días"}`);
  if (h) partes.push(`${h} h`);
  if (r || !partes.length) partes.push(`${r} min`);
  return partes.join(" ");
}

const PRIORIDADES = [
  { valor: "Alta", texto: "Alta (urgente)" },
  { valor: "Media", texto: "Media" },
  { valor: "Baja", texto: "Baja" },
];

// #1225: mismas claves que OrdenPendienteService::MOTIVOS_ELIMINACION.
const MOTIVOS_ELIMINACION = [
  { valor: "creada_por_error", texto: "Creada por error" },
  { valor: "duplicada", texto: "Duplicada" },
  { valor: "cliente_cancelo", texto: "Cliente canceló" },
  { valor: "otro", texto: "Otro" },
];

// #2222: los nombres son los que acepta el servidor (OrdenTrabajoUnifiedService::ORDEN_COLUMNAS).
const PAGINACION_INICIAL = { sortBy: "id", descending: true, page: 1, rowsPerPage: 25, rowsNumber: 0 };
const COLUMNAS = [
  ["id", "#"], ["colaborador", "Colaborador"], ["cliente", "Cliente / prospecto"], ["tipo", "Tipo"],
  ["puntos", "Pts", "center"], ["agendada", "Agendada"], ["estado", "Estado"], ["acciones", "", "right"],
].map(([name, label, align = "left"]) => ({ name, label, align, field: name, sortable: name !== "acciones" }));

export default {
  name: 'TalentoOrdenes',
  components: { FechaHoraOrden, CargaCalendario, ReprogramarOrden, TalentoAgenda, CamposPlantilla, OrdenDocumentacion, TiemposCampo, CajaTrabajadaSelector },
  props: {
    // Si viene, filtra la lista a este colaborador únicamente (uso: pestaña
    // "Órdenes de trabajo" de la ficha de un colaborador) — sin esto, se
    // comporta igual que siempre (lista global).
    colaboradorId: { type: [Number, String], default: null },
    // Nombre a mostrar cuando colaboradorId viene fijo (evita otra llamada
    // solo para mostrar el nombre — el padre, TalentoColaboradorFicha.vue,
    // ya lo tiene cargado).
    colaboradorNombre: { type: String, default: '' },
    // Resuelto server-side por la ficha (TalentoColaboradorController::ficha):
    // true si además de/en vez del permiso global talento.work_orders.manage,
    // quien mira ES el supervisor directo (talento_colaboradores.supervisor_id)
    // de este colaborador — David, 28-sep: "supervisor" no es un rol, es esa
    // relación asignada al crear/editar un colaborador. Solo tiene sentido
    // junto con colaboradorId (la lista global no tiene un "de quién" al que
    // supervisar).
    puedeGestionar: { type: Boolean, default: false },
  },
  setup() {
    // #2222: el orden elegido sobrevive a atrás y F5, como en Clientes. Prefijo propio: la ficha del
    // colaborador también usa parámetros en la URL.
    const tablaUrl = useTableUrlState({ parametros: ["sortBy", "descending"], prefijo: "ord_" });
    const { url } = tablaUrl.leer();
    const ordenGuardado = {};
    if (COLUMNAS.some((c) => c.sortable && c.name === url.sortBy)) ordenGuardado.sortBy = url.sortBy;
    if (url.descending === "0") ordenGuardado.descending = false;
    return { darkMode, PRIORIDADES, ESTIMADOS, tablaUrl, ordenGuardado };
  },
  data() {
    return {
      // 3-dic-2026: editar la nota desde el detalle.
      notaEdit: { abierta: false, texto: "", guardando: false, error: "" },
      cajaEdit: { guardando: false, error: "" },
      // "Nueva orden" es una acción de GESTIÓN, no de ver-lo-mío — un técnico
      // no debe poder crearse órdenes a sí mismo. talento.work_orders.manage
      // ya está acotado a super-administrator/DESARROLLADOR (David, 28-sep:
      // "si no eres admin, desarrollador, supervisor no deberías poder crear
      // órdenes" — el rol de supervisor de campo pendiente de sumarse a ese
      // permiso, ver bitácora).
      permisosOrdenes: {},
      vistaTiempos: false,
      orders: [],
      types: [],
      // #1326: órdenes con incidencia sin atender (lo manda la lista) y el botón «Regresar al técnico».
      conIncidencia: 0,
      regresando: false,
      // #1286: correcciones enviadas por revisar (lo manda la lista), el modal de «Pedir corrección» y
      // la versión de la documentación (se vuelve a cargar tras pedir o cerrar una).
      correccionesPorRevisar: 0,
      porValidar: 0,
      correccionModal: { show: false, order: null, motivo: '', saving: false, error: '', otra: false, devolver: false },
      cerrandoCorreccion: false,
      versionDocumentacion: 0,
      loading: true,
      // #2222: igual que Clientes; por defecto la orden más reciente (número mayor) arriba.
      pagination: { ...PAGINACION_INICIAL, ...this.ordenGuardado },
      columnas: COLUMNAS,
      filters: { search: '', prospecto: '', status: '', type_id: '', from: '', to: '', eliminadas: false },
      searchTimeout: null,
      createModal: { show: false, editId: null, colaborador_id: null, colaborador_name: '', type_id: null, scheduled_at: '', notes: '', saving: false, error: '', choque: null, crm_lead_id: null, crm_lead_name: '', client_id: null, client_name: '', client_dir: null, vinculos: [], original: null, tipoOriginal: null, puntosActuales: null, desdeDetalle: false, template_id: null, datos: {}, cliente_ref: null, conPlantilla: false, area: null, auxiliares: [], modo: null, equipo_id: null, personas: [] },
      avisosDrop: [], // #3149: drops «dejado» en el domicilio del cliente elegido
      garantiaOrden: null, // 18-nov-2026: { mensaje, responsable } si la orden es la garantía del trabajo de alguien
      // #1225: editar / eliminar una orden pendiente.
      eliminarModal: { show: false, order: null, motivo: '', detalle: '', saving: false, error: '' },
      motivosEliminacion: MOTIVOS_ELIMINACION,
      menuOrden: null,
      menuPos: { top: 0, left: 0 },
      // Item #1200: plantillas del tipo de planta externa elegido y sus errores.
      plantillas: [],
      plantillasCargando: false,
      plantillasToken: 0,
      intentoGuardar: false,
      erroresServidor: {},
      revirtiendoTipo: false,
      revirtiendoArea: false,
      clienteRefSearch: '',
      clienteRefSuggestions: [],
      clienteRefListOpen: false,
      clienteRefTimeout: null,
      clienteRefCloseTimeout: null,
      detail: { show: false, order: null },
      vistaAgenda: (() => { try { return localStorage.getItem(VISTA_KEY) === "agenda"; } catch (e) { return false; } })(),
      reprogramar: null,
      validateModal: { show: false, order: null, saving: false, pideCalificacion: false, calificacion: null },
      corregirModal: { show: false, order: null, tipo_id: null, puntos: '', motivo: '', saving: false, error: '', resultado: '' },
      colSearch: '',
      colSuggestions: [],
      colSearchTimeout: null,
      // #1324: quienes marcaron asistencia hoy (GET /talento/api/ordenes/asignacion).
      presentes: [],
      presentesCargados: false,
      todosCol: [],
      avisoGuardando: null,
      avisoError: '',
      listaColAbierta: false,
      colCloseTimeout: null,
      // #1325: órdenes en equipo (lo dice GET /talento/api/ordenes/asignacion) y el buscador de auxiliares.
      equipo: { activo: false, planta_externa: false, max_auxiliares: 5, reparto: { activo: false, responsable: 100, auxiliar: 100 } },
      // #1200 Fase E3: equipos y personas del área del tipo elegido (bloque «Asignación»).
      asignacionEquipo: { tipoId: null, area: null, equipos: [], personas: [], otras: [], max: 6 },
      auxSearch: '',
      auxSuggestions: [],
      auxSearchTimeout: null,
      listaAuxAbierta: false,
      auxCloseTimeout: null,
      // #9991201/#9991204: dropdown de prospecto CRM en el modal de crear orden.
      prospSearch: '',
      prospSuggestions: { propios: [], generales: [] },
      prospListOpen: false,
      prospSearchTimeout: null,
      prospCloseTimeout: null,
      // #1228: clientes del buscador del formulario de edición.
      clientSuggestions: [],
    };
  },
  computed: {
    // #1325: lo que se puede agregar como auxiliar: ni el responsable ni quien ya está.
    sugerenciasAux() {
      const fuera = new Set([this.createModal.colaborador_id, ...(this.createModal.auxiliares || []).map(a => a.id)]);
      const base = this.auxSearch.trim()
        ? [...this.auxSuggestions].sort((a, b) => (this.presente(b.id) ? 1 : 0) - (this.presente(a.id) ? 1 : 0))
        : this.presentes;
      return base.filter(c => !fuera.has(c.id));
    },
    // #1325: cómo se pagan los puntos con auxiliares, tal como está configurado hoy.
    textoReparto() {
      // 8-dic-2026: las de planta externa valen 0 puntos; la cuadrilla solo cuenta para tiempos, eficiencia y calidad.
      if (this.esPlantaExterna) {
        return 'Cada uno la ve en su app y cuenta para sus tiempos, su eficiencia y su calificación. El pago no cambia: estas órdenes no suman puntos.';
      }
      const r = this.equipo.reparto || {};
      if (r.activo) {
        // Regla de Irving (#1325): el % de auxiliares se reparte entre ellos; la orden nunca paga más del 100 %.
        const n = (this.createModal.auxiliares || []).length;
        const cada = n ? Math.round((r.auxiliar / n) * 10) / 10 : r.auxiliar;
        return `Los auxiliares ven la orden en su app. Puntos: el responsable recibe ${r.responsable} % y los auxiliares ${r.auxiliar} % entre todos`
          + (n > 1 ? ` (${cada} % cada uno).` : '.') + ' Sola, la persona recibe la orden completa.';
      }
      return 'Los auxiliares ven la orden en su app. Mientras no se active el reparto por rol, cada integrante recibe los puntos completos de la orden.';
    },
    // 30-nov-2026: la lista en grupos. Sin texto: quienes marcaron hoy y después «Los demás»; con texto, lo encontrado.
    gruposCol() {
      if (this.colSearch.trim()) return this.sugerenciasCol.length ? [{ titulo: null, items: this.sugerenciasCol }] : [];
      const resto = this.todosCol.filter(c => !this.presente(c.id));
      return [
        this.presentes.length ? { titulo: 'Marcaron asistencia hoy', items: this.presentes } : null,
        resto.length ? { titulo: this.presentes.length ? 'Los demás' : 'Colaboradores', items: resto } : null,
      ].filter(Boolean);
    },
    // #1324: sin texto, quienes marcaron asistencia hoy; con texto, lo encontrado con ellos primero.
    sugerenciasCol() {
      if (!this.colSearch.trim()) return this.presentes;
      return [...this.colSuggestions].sort((a, b) => (this.presente(b.id) ? 1 : 0) - (this.presente(a.id) ? 1 : 0));
    },
    // #1228: ya hay cliente o prospecto elegido (el buscador se bloquea hasta quitarlo).
    vinculoElegido() { return !!(this.createModal.crm_lead_id || this.createModal.client_id); },
    // La orden trae ticket, ONU o servicio del cliente actual: no se le cambia el cliente (el servidor también lo rechaza).
    bloqueoCambioCliente() { return !!(this.createModal.editId && this.createModal.vinculos?.length); },
    haySugerencias() {
      return (this.createModal.editId && this.clientSuggestions.length > 0)
        || this.prospSuggestions.propios.length > 0 || this.prospSuggestions.generales.length > 0;
    },
    // Qué cambiará al guardar: cliente/prospecto de antes → después y la dirección que verá el técnico.
    cambioDeCliente() {
      const m = this.createModal, o = m.original;
      if (!m.editId || !o) return null;
      if ((o.client_id || null) === (m.client_id || null) && (o.crm_lead_id || null) === (m.crm_lead_id || null)) return null;
      const texto = (cid, cnom, lid, lnom) => cid ? `Cliente #${cid} · ${cnom}` : (lid ? `Prospecto · ${lnom}` : 'Sin cliente ni prospecto');
      return {
        de: texto(o.client_id, o.client_name, o.crm_lead_id, o.crm_lead_name),
        a:  texto(m.client_id, m.client_name, m.crm_lead_id, m.crm_lead_name),
        conDireccion: !!(o.client_id || m.client_id),
        dirDe: o.client_id ? o.client_dir : null,
        dirA:  m.client_id ? m.client_dir : null,
      };
    },
    activeTypes() { return this.types.filter(t => t.active); },
    // Al editar, el tipo que ya tiene la orden sale en la lista aunque hoy esté inactivo.
    tiposFormulario() {
      return this.types.filter(t => t.active || (this.createModal.editId && t.id === this.createModal.tipoOriginal));
    },
    // Item #1200 (regla a): una orden de planta externa o con plantilla conserva su tipo, y una de
    // cliente no pasa a planta externa al editarla.
    tipoFijo() {
      if (!this.createModal.editId) return false;
      const original = this.types.find(t => t.id === this.createModal.tipoOriginal);
      return this.createModal.conPlantilla || original?.area === 'planta_externa';
    },
    tiposEdicion() {
      const original = this.types.find(t => t.id === this.createModal.tipoOriginal);
      if (original?.area === 'planta_externa' || this.createModal.conPlantilla) return original ? [original] : [];
      return this.tiposFormulario.filter(t => t.area !== 'planta_externa');
    },
    puedeEditarOrden() {
      return new Permission(this.permisosOrdenes).canDo('talento.ordenes.editar');
    },
    puedeEliminarOrden() {
      return new Permission(this.permisosOrdenes).canDo('talento.ordenes.eliminar');
    },
    motivoEliminacionListo() {
      const m = this.eliminarModal;
      return !!m.motivo && (m.motivo !== 'otro' || m.detalle.trim() !== '');
    },
    // #1322: áreas que tienen tipos activos; planta interna primero, que es la de casi todas las órdenes.
    // Los tipos de cliente (instalación, soporte, cambio de equipo, reubicación, baja) son los de planta interna.
    areasDisponibles() {
      const etiquetas = { cliente: 'Planta interna', planta_externa: 'Planta externa' };
      return [...new Set(this.activeTypes.map(t => t.area || 'cliente'))]
        .map(valor => ({ valor, texto: etiquetas[valor] || valor }))
        .sort((a, b) => (a.valor === 'cliente' ? -1 : b.valor === 'cliente' ? 1 : a.texto.localeCompare(b.texto, 'es')));
    },
    eligeArea() { return !this.createModal.editId && this.areasDisponibles.length > 1; },
    tiposDelFormulario() {
      if (this.createModal.editId) return this.tiposEdicion;
      if (!this.eligeArea) return this.activeTypes;
      return this.activeTypes.filter(t => (t.area || 'cliente') === this.createModal.area);
    },
    // #1200 Fase E6: grupos por familia cuando todos los tipos de la lista son de planta externa y
    // alguno tiene familia; los que no tienen van al final, en «Sin familia». Si no, lista simple.
    gruposTipo() {
      const tipos = this.tiposDelFormulario || [];
      if (!tipos.length || tipos.some(t => t.area !== 'planta_externa') || !tipos.some(t => t.familia)) return null;
      const grupos = {};
      tipos.forEach(t => { (grupos[t.familia || ''] = grupos[t.familia || ''] || []).push(t); });
      return Object.keys(grupos)
        .sort((a, b) => (a === '') - (b === '') || a.localeCompare(b))
        .map(f => ({ familia: f || 'Sin familia', tipos: grupos[f] }));
    },
    esPlantaExterna() { return this.selectedType?.area === 'planta_externa'; },
    // #1325 y 8-dic-2026: auxiliares con las órdenes en equipo encendidas o, en planta externa, con su propio interruptor.
    auxiliaresActivos() { return this.equipo.activo || (this.equipo.planta_externa && this.esPlantaExterna); },
    // #1200 Fase E3: el bloque «Asignación» sale al crear una orden de un tipo con área, si las órdenes
    // en equipo están activas y el usuario tiene talento.work_orders.assign_team. Si no, todo es como antes.
    puedeAsignarEquipo() { return new Permission(this.permisosOrdenes).canDo('talento.work_orders.assign_team'); },
    tipoParaAsignacion() { return this.createModal.show && !this.createModal.editId ? this.createModal.type_id : null; },
    bloqueAsignacion() {
      return !this.createModal.editId && this.esPlantaExterna && this.auxiliaresActivos && this.puedeAsignarEquipo
        && !!this.asignacionEquipo.area && this.asignacionEquipo.tipoId === this.createModal.type_id;
    },
    equipoSel() { return this.asignacionEquipo.equipos.find(e => e.id === this.createModal.equipo_id) || null; },
    // 17-dic-2026: las de otras áreas elegidas (van de auxiliares) y las que faltan por elegir.
    otrasElegidas() { return this.asignacionEquipo.otras.filter(p => this.createModal.personas.includes(p.colaborador_id)); },
    otrasDisponibles() { return this.asignacionEquipo.otras.filter(p => !this.createModal.personas.includes(p.colaborador_id)); },
    // Personas cuya carga se ve en el calendario: la del equipo o las elegidas, o la persona de siempre.
    idsCarga() {
      if (!this.bloqueAsignacion) return this.createModal.colaborador_id;
      if (this.createModal.modo === 'equipo') return this.equipoSel ? this.equipoSel.integrantes.map(i => i.colaborador_id) : null;
      return this.createModal.personas.length ? this.createModal.personas : null;
    },
    plantillaSel() { return this.plantillas.find(p => p.id === this.createModal.template_id) || null; },
    camposCreacion() { return camposDe(this.plantillaSel?.fields, 'creacion'); },
    camposCierre() { return camposDe(this.plantillaSel?.fields, 'cierre'); },
    textoCamposCierre() {
      return this.camposCierre.map(c => c.label + (c.unit ? ` (${c.unit})` : '')).join(', ');
    },
    // Errores junto a cada campo: los del navegador después del primer intento de guardar, y los
    // del servidor hasta que se cambie algún dato.
    erroresCampos() {
      const locales = this.intentoGuardar ? validarCampos(this.camposCreacion, this.createModal.datos) : {};
      return { ...this.erroresServidor, ...locales };
    },
    selectedType() { return this.types.find(t => t.id === this.createModal.type_id) || null; },
    consultaDrop() {
      const m = this.createModal;
      return m.show && !m.editId && m.type_id && m.client_id ? { type_id: m.type_id, client_id: m.client_id } : null;
    },
    consultaGarantia() {
      const m = this.createModal;
      return m.show && m.type_id && m.client_id ? { type_id: m.type_id, client_id: m.client_id, excluir: m.editId || undefined } : null;
    },
    // 2-dic-2026: los tiempos del personal los ve el jefe (revisa las carpetas) y quien administra órdenes.
    puedeVerTiempos() {
      const p = new Permission(this.permisosOrdenes);
      return !this.colaboradorId && (p.canDo('talento.recorridos.manage') || p.canDo('talento.work_orders.manage'));
    },
    puedeCrear() {
      // David (29-sep): mismo criterio de staff que el backend
      // (esStaffOrdenes en TalentoWorkOrderController) — talento.employees
      // .view cubre a Mostrador igual que talento.work_orders.manage.
      return this.puedeGestionar
        || new Permission(this.permisosOrdenes).canDo('talento.work_orders.manage')
        || new Permission(this.permisosOrdenes).canDo('talento.employees.view');
    },
    // Mismo permiso que abre /cliente/editar/{id}; sin él el nombre va sin enlace.
    puedeCorregir() {
      return new Permission(this.permisosOrdenes).canDo('talento.ordenes.corregir_validada');
    },
    // #1286: pedir fotos de corrección es del mismo permiso que validar órdenes.
    puedeValidar() {
      return new Permission(this.permisosOrdenes).canDo('talento.work_orders.validate');
    },
    puedeEditarColores() {
      return new Permission(this.permisosOrdenes).canDo('talento.work_orders.manage');
    },
    // El día del calendario de carga y el de «Agendar para» son el mismo (se conserva la hora).
    diaNuevaOrden: {
      get() { return this.createModal.scheduled_at ? this.createModal.scheduled_at.slice(0, 10) : null; },
      set(dia) {
        const v = this.createModal.scheduled_at || '';
        this.createModal.scheduled_at = dia ? dia + (v.length > 10 ? v.slice(10) : '') : '';
      },
    },
    puedeAbrirCliente() {
      return new Permission(this.permisosOrdenes).canDo('client_edit_client');
    },
  },
  watch: {
    // Al abrir otra orden se cierra el editor de la nota.
    'detail.order.id'() { this.notaEdit = { abierta: false, texto: "", guardando: false, error: "" }; },
    // #1227: el aviso de choque deja de ser cierto en cuanto se cambia la fecha o la persona. Hasta el
    // 11-nov este par vivía en un segundo `watch:` del componente, que este de abajo pisaba.
    'createModal.scheduled_at'() { this.limpiarChoque(); },
    // 19-nov-2026: al elegir plantilla se toma su prioridad (salvo que la orden venga de un pin) y, si la
    // plantilla pide coordenadas, se llenan con las del pin.
    'createModal.template_id'() {
      const p = this.plantillaSel;
      if (!p || this.createModal.editId) return;
      if (!this.createModal.pin && p.priority) this.createModal.prioridad = p.priority;
      if (p.estimated_minutes && !this.createModal.estimadoOtro) this.createModal.estimado = Number(p.estimated_minutes);
      const pin = this.createModal.pin;
      if (pin && pin.lat !== null) {
        for (const c of this.camposCreacion) {
          if (c.type === 'coordenadas' && !this.createModal.datos[c.key]) this.createModal.datos = { ...this.createModal.datos, [c.key]: `${pin.lat},${pin.lng}` };
        }
      }
    },
    'createModal.colaborador_id'() { this.limpiarChoque(); },
    // 18-nov-2026: si es la garantía del trabajo de alguien (6 meses), al crearla se deja elegida esa persona.
    consultaDrop: {
      handler(q) {
        const pedido = JSON.stringify(q);
        if (pedido === this.pedidoDrop) return;
        this.pedidoDrop = pedido;
        this.avisosDrop = [];
        this.createModal.drop_id = null;
        this.createModal.drop_decision = null;
        if (!q) return;
        axios.get('/talento/api/ordenes/aviso-drop', { params: q })
          .then(({ data }) => { if (this.pedidoDrop === pedido) this.avisosDrop = data.avisos || []; })
          .catch(() => {});
      },
    },
    consultaGarantia: {
      handler(q) {
        this.garantiaOrden = null;
        if (!q) return;
        const pedido = JSON.stringify(q);
        this.pedidoGarantia = pedido;
        axios.get('/talento/api/ordenes/garantia', { params: q }).then(({ data }) => {
          if (this.pedidoGarantia !== pedido || !data?.aplica || !data.responsable?.activo) return;
          this.garantiaOrden = data;
          if (!this.createModal.editId && !this.bloqueAsignacion) {
            this.createModal.colaborador_id = data.responsable.colaborador_id;
            this.createModal.colaborador_name = data.responsable.nombre;
          }
        }).catch(() => {}); // sin el aviso: el servidor lo revisa al guardar
      },
    },
    // Item #1200: al cambiar de tipo se limpian plantilla y datos; si se perdería algo ya capturado,
    // se pide confirmación. Entre tipos de cliente no se pierde nada: se comporta como siempre.
    'createModal.type_id'(nuevo, viejo) {
      if (this.revirtiendoTipo) { this.revirtiendoTipo = false; return; }
      // #1225: al editar, la plantilla y los datos vienen de la orden (el tipo de planta externa no cambia).
      if (!this.createModal.show || this.createModal.editId) return;
      const tipoViejo = this.types.find(t => t.id === viejo);
      const tipoNuevo = this.types.find(t => t.id === nuevo);
      const seBorra = (tipoViejo?.area === 'planta_externa' && (!esVacio(limpiarValores(this.camposCreacion, this.createModal.datos)) || this.createModal.cliente_ref))
        || (tipoNuevo?.area === 'planta_externa' && this.createModal.crm_lead_id);
      if (viejo != null && seBorra && !window.confirm('Al cambiar el tipo de orden se borran los datos de la orden que ya capturaste. ¿Continuar?')) {
        this.revirtiendoTipo = true;
        this.createModal.type_id = viejo;
        // El valor vuelve al anterior en el mismo ciclo, así que Vue no repinta el <select> y
        // seguiría mostrando el tipo que se canceló: se restaura a mano.
        this.$nextTick(() => {
          const sel = this.$refs.tipoSelect;
          if (sel) sel.selectedIndex = Array.from(sel.options).findIndex(o => o._value === viejo);
        });
        return;
      }
      this.prepararTipo();
    },
    // #1322: al cambiar de área, el tipo de otra área se quita (el watch del tipo pide confirmación si
    // se pierden datos; si la cancelan, el área vuelve a la anterior).
    'createModal.area'(nueva, vieja) {
      if (this.revirtiendoArea) { this.revirtiendoArea = false; return; }
      if (!this.createModal.show || this.createModal.editId) return;
      const tipo = this.selectedType;
      if (!tipo || (tipo.area || 'cliente') === nueva) return;
      this.createModal.type_id = null;
      this.$nextTick(() => {
        if (this.createModal.type_id === tipo.id) { this.revirtiendoArea = true; this.createModal.area = vieja; }
      });
    },
    'createModal.template_id'() {
      if (this.createModal.editId) return;
      this.createModal.datos = {};
      this.erroresServidor = {};
      this.intentoGuardar = false;
    },
    'createModal.datos'() { this.erroresServidor = {}; },
    tipoParaAsignacion(id) { this.cargarAsignacion(id); },
  },
  async mounted() {
    this.loadTypes();
    this.load();
    this.permisosOrdenes = await allViewHasPermission();
    this.abrirDesdePin();
    this.abrirDesdeEnlace();
    this.abrirDesdeMapa();
  },
  methods: {
    // #3255: la caja trabajada se guarda en cuanto se elige o se quita.
    async guardarCaja(caja) {
      this.cajaEdit = { guardando: true, error: "" };
      try {
        const { data } = await axios.put(`/talento/api/ordenes/${this.detail.ref ?? this.detail.order.id}/caja`, { caja_id: caja?.id ?? null });
        this.detail.order = data;
      } catch (e) {
        this.cajaEdit.error = e?.response?.data?.error ?? e?.response?.data?.message ?? "No se pudo guardar la caja.";
      } finally {
        this.cajaEdit.guardando = false;
      }
    },
    elegirDrop(aviso, decision) {
      const igual = this.createModal.drop_id === aviso.drop_id && this.createModal.drop_decision === decision;
      this.createModal.drop_id = igual ? null : aviso.drop_id;
      this.createModal.drop_decision = igual ? null : decision;
    },
    abrirNota() {
      const o = this.detail.order;
      this.notaEdit = { abierta: true, texto: (o.datos ? o.nota_orden : o.notes) || "", guardando: false, error: "" };
    },
    async guardarNota() {
      this.notaEdit.guardando = true;
      this.notaEdit.error = "";
      try {
        const { data } = await axios.put(`/talento/api/ordenes/${this.detail.ref ?? this.detail.order.id}/nota`, { nota: this.notaEdit.texto });
        this.detail = { ...this.detail, order: data };
        this.notaEdit.abierta = false;
        this.load();
      } catch (e) {
        this.notaEdit.error = e.response?.data?.error ?? e.response?.data?.message ?? "No se pudo guardar la nota.";
      } finally {
        this.notaEdit.guardando = false;
      }
    },
    // 30-nov-2026: el supervisor autoriza o descarta un aviso de la evidencia (queda en la bitácora de la orden).
    async resolverAviso(a, estado) {
      const motivo = window.prompt(estado === 'autorizada' ? `¿Por qué autorizas «${a.titulo}»?` : `¿Por qué descartas «${a.titulo}»?`);
      if (motivo === null) return;
      if (!motivo.trim()) { this.avisoError = 'Escribe el motivo.'; return; }
      this.avisoGuardando = a.id;
      this.avisoError = '';
      try {
        await axios.post(`/talento/api/evidencia-alertas/${a.id}/resolver`, { estado, motivo: motivo.trim() });
        const { data } = await axios.get(`/talento/api/ordenes/${this.detail.ref}`);
        this.detail.order = data;
      } catch (e) {
        this.avisoError = e?.response?.status === 403
          ? 'No tienes permiso para esto: pídeselo a quien administra los roles.'
          : (e?.response?.data?.message ?? 'No se pudo guardar.');
      } finally {
        this.avisoGuardando = null;
      }
    },
    // 30-nov-2026: potencia leída de la ONU al cerrar la orden.
    dbm(v) {
      return v === null || v === undefined ? '—' : `${Number(v).toFixed(2)} dBm`;
    },
    textoPotencia(p) {
      // 2-dic-2026: bajada (lo que recibe la ONU) y, si SmartOLT la dio, subida (lo que recibe la OLT).
      const lectura = p.dbm_subida != null ? `bajada ${this.dbm(p.dbm)} · subida ${this.dbm(p.dbm_subida)}` : this.dbm(p.dbm);
      // 14-dic-2026: la subida fuera ya no frena el cierre; se marca como aviso.
      if (p.resultado === 'ok' && p.subida_fuera) return `${lectura}: la bajada está bien y la subida salió fuera de su límite (solo aviso)`;
      if (p.resultado === 'ok') return `${lectura}, dentro de lo permitido`;
      if (p.resultado === 'fuera') return `${lectura}, fuera de lo permitido (el técnico todavía no la cierra)`;
      return 'sin verificar';
    },
    clasePotencia(p) {
      if (p.resultado === 'ok' && p.subida_fuera) return 'alert-warning';
      return { ok: 'alert-success', fuera: 'alert-danger' }[p.resultado] || 'alert-warning';
    },
    // #3071: «Abrir orden» desde el historial de una caja llega con ?orden=T-123 (o L-5): abre su detalle.
    async abrirDesdeEnlace() {
      const ref = new URLSearchParams(currentSearch()).get('orden');
      if (!ref || !/^([TL]-)?\d+$/i.test(ref)) return;
      try {
        await this.viewOrder({ id: ref });
      } catch (e) {
        Swal.fire({ icon: 'error', title: this.mensajeError(e, 'No se pudo abrir la orden.') });
      }
    },
    // 19-nov-2026: «Crear orden» en el pin de una carpeta (Recorridos) llega aquí con ?desde_pin=ID.
    async abrirDesdePin() {
      const id = new URLSearchParams(currentSearch()).get('desde_pin');
      if (!id || !this.puedeCrear) return;
      try {
        const { data } = await axios.get(`/talento/api/recorridos/pin/${id}/para-orden`);
        if (data.estado !== 'pendiente') {
          Swal.fire({ icon: 'info', text: 'Ese pin ya tiene orden o se descartó.' });
          return;
        }
        this.openCreate();
        Object.assign(this.createModal, {
          pin: data,
          prioridad: data.prioridad,
          notes: [data.categoria, data.descripcion].filter(Boolean).join(': '),
        });
      } catch (e) {
        Swal.fire({ icon: 'error', text: e.response?.data?.message || 'No se pudo abrir el pin.' });
      }
    },
    // #3095: «Crear tarea» en la ficha de un elemento del mapa llega aquí con ?mapa_elementos=1,2.
    async abrirDesdeMapa() {
      const ids = new URLSearchParams(currentSearch()).get('mapa_elementos');
      if (!ids || !this.puedeCrear) return;
      try {
        const { data } = await axios.get('/mapa-red/api/orden-elementos', { params: { ids } });
        this.openCreate();
        this.createModal.mapa = data.elementos;
      } catch (e) {
        Swal.fire({ icon: 'error', text: e.response?.data?.error || e.response?.data?.message || 'No se pudieron leer los elementos del mapa.' });
      }
    },
    // El aviso va al final de un formulario largo (debajo del calendario de carga): llevarlo a la vista.
    verError() {
      this.$nextTick(() => this.$refs.errorOrden?.scrollIntoView?.({ block: 'nearest', behavior: 'smooth' }));
    },
    limpiarChoque() {
      if (this.createModal.choque) { this.createModal.choque = null; this.createModal.error = ''; }
    },
    debounceLoad() {
      clearTimeout(this.searchTimeout);
      this.searchTimeout = setTimeout(() => this.load(), 350);
    },
    async load(page = 1) {
      this.loading = true;
      // Con clics seguidos en los encabezados solo cuenta la última respuesta.
      const turno = (this.turnoCarga = (this.turnoCarga || 0) + 1);
      try {
        const { sortBy, descending, rowsPerPage } = this.pagination;
        const params = { ...this.filters, page, per_page: rowsPerPage, order: sortBy, dir: descending ? 1 : 0 };
        params.eliminadas = this.filters.eliminadas && this.puedeEliminarOrden ? 1 : undefined;
        if (this.colaboradorId) params.colaborador_id = this.colaboradorId;
        const { data } = await axios.get('/talento/api/ordenes', { params });
        if (turno !== this.turnoCarga) return;
        this.orders = data?.data ?? [];
        this.conIncidencia = data?.con_incidencia ?? 0;
        this.correccionesPorRevisar = data?.correcciones_por_revisar ?? 0;
        this.porValidar = data?.por_validar ?? 0;
        this.pagination = { ...this.pagination, page: data?.current_page ?? 1, rowsNumber: data?.total ?? 0 };
        this.tablaUrl.restaurarScroll();
      } finally { if (turno === this.turnoCarga) this.loading = false; }
    },
    async loadTypes() {
      const { data } = await axios.get('/talento/api/order-types');
      this.types = data ?? [];
    },
    alPedir({ pagination }) {
      const { page, rowsPerPage, sortBy, descending } = pagination;
      this.pagination = { ...this.pagination, page, rowsPerPage, sortBy, descending };
      // Los valores por defecto se omiten para mantener la URL limpia.
      this.tablaUrl.guardar({
        sortBy: sortBy !== PAGINACION_INICIAL.sortBy ? sortBy : null,
        descending: descending ? null : "0",
      });
      this.load(page);
    },
    // Una orden antigua puede repetir el número de una vigente: la clave lleva el origen.
    claveFila(o) { return `${o._source}-${o.id}`; },
    etiquetaPagina(desde, hasta, total) { return `${desde}-${hasta} de ${total}`; },
    openCreate() {
      this.createModal = {
        show: true,
        // Pre-llenado y fijo si viene de la ficha de un colaborador — ver la nota junto
        // al buscador en el template.
        colaborador_id: this.colaboradorId || null,
        colaborador_name: this.colaboradorId ? this.colaboradorNombre : '',
        type_id: null, scheduled_at: '', notes: '', saving: false, error: '', choque: null, crm_lead_id: null, crm_lead_name: '',
        editId: null, client_id: null, client_name: '', client_dir: null, vinculos: [], original: null, tipoOriginal: null, puntosActuales: null, desdeDetalle: false,
        template_id: null, datos: {}, cliente_ref: null, caja: null, conPlantilla: false, area: null, auxiliares: [],
        modo: null, equipo_id: null, personas: [], prioridad: 'Media', pin: null, mapa: null,
        estimado: null, estimadoOtro: '',
      };
      this.auxSearch = '';
      this.auxSuggestions = [];
      this.clientSuggestions = [];
      this.plantillas = [];
      this.intentoGuardar = false;
      this.erroresServidor = {};
      this.clienteRefSearch = '';
      this.clienteRefSuggestions = [];
      this.colSearch = '';
      this.colSuggestions = [];
      this.listaColAbierta = false;
      this.prospSearch = '';
      this.prospSuggestions = { propios: [], generales: [] };
      this.prospListOpen = false;
      this.cargarPresentes();
    },
    // #1324: quienes marcaron asistencia hoy. Si falla, el buscador sigue funcionando igual que antes.
    async cargarPresentes() {
      this.presentesCargados = false;
      try {
        const { data } = await axios.get('/talento/api/ordenes/asignacion');
        this.presentes = data?.presentes ?? [];
        if (data?.equipo) this.equipo = data.equipo;
        this.presentesCargados = true;
      } catch (e) {
        this.presentes = [];
      }
      // 30-nov-2026: también los demás colaboradores activos (si no se pueden leer, queda el buscador).
      try {
        const { data } = await axios.get('/talento/api/colaboradores', { params: { status: 'active', per_page: 300 } });
        this.todosCol = (data?.data ?? []).slice().sort((a, b) => this.fullName(a.user).localeCompare(this.fullName(b.user), 'es'));
      } catch (e) {
        this.todosCol = [];
      }
    },
    presente(id) { return this.presentes.find(p => p.id === id) || null; },
    // ── Asignación a equipo (#1200 Fase E3) ─────────────────────────
    async cargarAsignacion(tipoId) {
      this.asignacionEquipo = { tipoId: null, area: null, equipos: [], personas: [], otras: [], max: 6 };
      Object.assign(this.createModal, { modo: null, equipo_id: null, personas: [] });
      const tipo = this.types.find(t => t.id === tipoId);
      if (!tipo || tipo.area !== 'planta_externa' || !tipo.talento_area_id || !(this.equipo.activo || this.equipo.planta_externa) || !this.puedeAsignarEquipo) return;
      try {
        const { data } = await axios.get('/talento/api/equipos-asignables', { params: { type_id: tipoId } });
        if (this.createModal.type_id !== tipoId || !data?.area) return;
        this.asignacionEquipo = { tipoId, area: data.area, equipos: data.equipos || [], personas: data.personas || [], otras: data.otras_personas || [], max: data.max_integrantes || 6 };
        this.cambiarModo(this.asignacionEquipo.equipos.length ? 'equipo' : 'personas');
      } catch (e) {
        // Sin el bloque, la orden se asigna como siempre (una persona y sus auxiliares).
      }
    },
    cambiarModo(modo) {
      Object.assign(this.createModal, { modo, equipo_id: null, personas: [], auxiliares: [], colaborador_id: null, colaborador_name: '' });
    },
    elegirEquipo() {
      const primero = this.equipoSel?.integrantes?.[0] || null;
      this.createModal.colaborador_id = primero?.colaborador_id || null;
      this.createModal.colaborador_name = primero?.nombre || '';
    },
    marcarLider(persona) {
      this.createModal.colaborador_id = persona.colaborador_id;
      this.createModal.colaborador_name = persona.nombre;
    },
    // otra = de otra área: va de auxiliar, nunca de líder (el servidor exige un líder del área).
    alternarPersona(persona, otra = false) {
      const m = this.createModal;
      if (m.personas.includes(persona.colaborador_id)) {
        m.personas = m.personas.filter(id => id !== persona.colaborador_id);
        if (m.colaborador_id === persona.colaborador_id) {
          const sigue = this.asignacionEquipo.personas.find(p => m.personas.includes(p.colaborador_id));
          this.marcarLider(sigue || { colaborador_id: null, nombre: '' });
        }
        return;
      }
      if (m.personas.length >= this.asignacionEquipo.max) { m.error = `Una orden lleva como máximo ${this.asignacionEquipo.max} personas.`; return; }
      m.personas = [...m.personas, persona.colaborador_id];
      if (!m.colaborador_id && !otra) this.marcarLider(persona);
    },
    agregarOtra(e) {
      const p = this.asignacionEquipo.otras.find(x => String(x.colaborador_id) === String(e.target.value));
      e.target.value = '';
      if (p) this.alternarPersona(p, true);
    },
    // ── Auxiliares (#1325) ───────────────────────────────────────────
    nombresAuxiliares(o) { return (o.auxiliares || []).map(a => a.nombre).join(', '); },
    abrirListaAux() {
      clearTimeout(this.auxCloseTimeout);
      this.listaAuxAbierta = true;
    },
    cerrarListaAuxDespues() {
      this.auxCloseTimeout = setTimeout(() => { this.listaAuxAbierta = false; }, 200);
    },
    debounceAuxSearch() {
      this.listaAuxAbierta = true;
      clearTimeout(this.auxSearchTimeout);
      this.auxSearchTimeout = setTimeout(() => this.searchAux(), 300);
    },
    async searchAux() {
      const texto = this.auxSearch.trim();
      if (!texto) { this.auxSuggestions = []; return; }
      const { data } = await axios.get('/talento/api/colaboradores', { params: { search: texto, per_page: 10 } });
      if (texto === this.auxSearch.trim()) this.auxSuggestions = data?.data ?? [];
    },
    agregarAuxiliar(c) {
      if (this.createModal.auxiliares.length >= this.equipo.max_auxiliares) return;
      this.createModal.auxiliares.push({ id: c.id, nombre: this.fullName(c.user) });
      this.auxSearch = '';
      this.auxSuggestions = [];
      this.listaAuxAbierta = false;
    },
    quitarAuxiliar(id) {
      this.createModal.auxiliares = (this.createModal.auxiliares || []).filter(a => a.id !== id);
    },
    abrirListaCol() {
      clearTimeout(this.colCloseTimeout);
      this.listaColAbierta = true;
    },
    cerrarListaColDespues() {
      this.colCloseTimeout = setTimeout(() => { this.listaColAbierta = false; }, 200);
    },
    debounceColSearch() {
      this.listaColAbierta = true;
      clearTimeout(this.colSearchTimeout);
      this.colSearchTimeout = setTimeout(() => this.searchCols(), 300);
    },
    async searchCols() {
      if (!this.colSearch.trim()) { this.colSuggestions = []; return; }
      const { data } = await axios.get('/talento/api/colaboradores', { params: { search: this.colSearch, per_page: 10 } });
      this.colSuggestions = data?.data ?? [];
    },
    // Varios colaboradores comparten el mismo nombre de pila (ej. 3 "GUADALUPE"
    // distintas, cada una con su propio user_id/colaborador_id real) — solo el
    // primer nombre los hacía ver como duplicados en el dropdown/tabla. Nombre
    // completo con apellidos para diferenciarlos (mismo patrón que el resto del
    // sistema). Acepta cualquier objeto user-like (name/father_last_name/
    // mother_last_name), null-safe.
    fullName(user) {
      return [user?.name, user?.father_last_name, user?.mother_last_name]
        .filter(Boolean).join(' ');
    },
    selectCol(c) {
      this.createModal.colaborador_id = c.id;
      this.createModal.colaborador_name = this.fullName(c.user);
      this.colSearch = this.fullName(c.user);
      this.colSuggestions = [];
      this.listaColAbierta = false;
      this.quitarAuxiliar(c.id);
      // El colaborador cambió → los "propios" del prospecto quedaron obsoletos.
      this.prospSuggestions = { propios: [], generales: [] };
    },
    // ── Planta externa (item #1200) ────────────────────────────────────
    textoMaterial,
    async prepararTipo() {
      const token = ++this.plantillasToken;
      this.plantillas = [];
      this.createModal.template_id = null;
      this.createModal.datos = {};
      this.erroresServidor = {};
      this.intentoGuardar = false;
      this.createModal.error = '';
      if (!this.esPlantaExterna) {
        this.clearClienteRef();
        return;
      }
      this.clearProspecto();
      this.plantillasCargando = true;
      try {
        const { data } = await axios.get('/talento/api/order-templates', { params: { type_id: this.createModal.type_id } });
        if (token !== this.plantillasToken) return; // llegó tarde: ya eligieron otro tipo
        this.plantillas = data ?? [];
        // Con una sola plantilla se preselecciona y no se muestra el selector.
        if (this.plantillas.length === 1) this.createModal.template_id = this.plantillas[0].id;
      } catch (e) {
        if (token === this.plantillasToken) this.createModal.error = 'No se pudo cargar la plantilla del tipo de orden.';
      } finally {
        if (token === this.plantillasToken) this.plantillasCargando = false;
      }
    },
    // "[Habilitar caja] Zona 3 · Caja 12" → "Zona 3 · Caja 12" (solo planta externa).
    identificadorOrden(o) {
      if (o.type?.area !== 'planta_externa' || !o.title) return '';
      const resto = o.title.replace(/^\[[^\]]*\]\s*/, '');
      return resto === 'Nueva orden' ? '' : resto;
    },
    camposDetalle(momento) { return camposDe(this.detail.order?.datos?.campos, momento); },
    debounceClienteRef() {
      clearTimeout(this.clienteRefTimeout);
      this.clienteRefTimeout = setTimeout(() => this.searchClienteRef(), 300);
    },
    async searchClienteRef() {
      const q = this.clienteRefSearch.trim();
      if (q.length < 2) { this.clienteRefSuggestions = []; return; }
      const { data } = await axios.get('/talento/api/clientes-referencia', { params: { search: q } });
      this.clienteRefSuggestions = data ?? [];
      this.clienteRefListOpen = true;
    },
    closeClienteRefDelayed() {
      this.clienteRefCloseTimeout = setTimeout(() => { this.clienteRefListOpen = false; }, 200);
    },
    selectClienteRef(c) {
      this.createModal.cliente_ref = { id: c.id, nombre: c.nombre };
      this.clienteRefSearch = c.nombre;
      this.clienteRefListOpen = false;
    },
    clearClienteRef() {
      this.createModal.cliente_ref = null;
      this.clienteRefSearch = '';
      this.clienteRefSuggestions = [];
    },
    // ── Prospecto CRM (#9991201/#9991204) ──────────────────────────────────
    openProspList() {
      clearTimeout(this.prospCloseTimeout);
      this.prospListOpen = true;
      if (!this.prospSuggestions.propios.length && !this.prospSuggestions.generales.length) {
        this.searchProspectos();
      }
    },
    closeProspListDelayed() {
      // Delay para que el click en un <li> registre antes de cerrar por blur.
      this.prospCloseTimeout = setTimeout(() => { this.prospListOpen = false; }, 200);
    },
    debounceProspSearch() {
      clearTimeout(this.prospSearchTimeout);
      this.prospSearchTimeout = setTimeout(() => this.searchProspectos(), 300);
    },
    async searchProspectos() {
      if (this.createModal.editId) this.searchClientes(this.prospSearch.trim());
      const { data } = await axios.get('/talento/api/prospectos-crm', {
        params: {
          colaborador_id: this.createModal.colaborador_id || undefined,
          search: this.prospSearch.trim() || undefined,
        },
      });
      this.prospSuggestions = { propios: data?.propios ?? [], generales: data?.generales ?? [] };
    },
    // #1228: clientes para el formulario de edición (mínimo 3 letras, como el listado de Clientes).
    async searchClientes(texto) {
      if (texto.length < 3) { this.clientSuggestions = []; return; }
      try {
        const { data } = await axios.get('/talento/api/clientes-orden', { params: { search: texto } });
        if (texto === this.prospSearch.trim()) this.clientSuggestions = Array.isArray(data) ? data : [];
      } catch (e) {
        this.clientSuggestions = [];
      }
    },
    selectCliente(c) {
      Object.assign(this.createModal, { client_id: c.id, client_name: c.nombre, client_dir: c.direccion || null, crm_lead_id: null, crm_lead_name: '' });
      this.prospSearch = c.nombre;
      this.prospListOpen = false;
    },
    // Quita lo elegido (cliente o prospecto) y deja el buscador libre.
    quitarVinculo() {
      Object.assign(this.createModal, { client_id: null, client_name: '', client_dir: null });
      this.clientSuggestions = [];
      this.clearProspecto();
    },
    selectProspecto(p) {
      // Cliente o prospecto, nunca los dos: elegir un prospecto quita el cliente.
      Object.assign(this.createModal, { client_id: null, client_name: '', client_dir: null });
      this.createModal.crm_lead_id = p.id;
      this.createModal.crm_lead_name = p.nombre;
      this.prospSearch = p.nombre;
      this.prospListOpen = false;
    },
    clearProspecto() {
      this.createModal.crm_lead_id = null;
      this.createModal.crm_lead_name = '';
      this.prospSearch = '';
      this.prospSuggestions = { propios: [], generales: [] };
    },
    async saveOrder() {
      this.createModal.error = '';
      this.createModal.choque = null;
      if (this.bloqueAsignacion && this.createModal.modo === 'equipo' && !this.createModal.equipo_id) { this.createModal.error = 'Elige el equipo.'; return; }
      if (this.bloqueAsignacion && this.createModal.modo === 'personas' && !this.createModal.personas.length) { this.createModal.error = 'Elige a las personas de la orden.'; return; }
      if (this.bloqueAsignacion && this.createModal.modo === 'personas' && !this.createModal.colaborador_id) { this.createModal.error = `El líder tiene que ser del área ${this.asignacionEquipo.area?.nombre || ''}: elige al menos a una persona del área.`; return; }
      if (!this.createModal.colaborador_id) { this.createModal.error = this.bloqueAsignacion ? 'Marca al líder de la orden.' : 'Selecciona un colaborador.'; return; }
      if (this.eligeArea && !this.createModal.area) { this.createModal.error = 'Elige el área de la orden.'; return; }
      if (!this.createModal.type_id) { this.createModal.error = 'Selecciona un tipo de orden.'; return; }
      if (!this.createModal.scheduled_at) { this.createModal.error = 'Elige el día de la orden.'; return; }
      if (this.createModal.editId) { await this.guardarEdicion(); return; }
      const payload = {
        colaborador_id: this.createModal.colaborador_id,
        type_id:        this.createModal.type_id,
        scheduled_at:   this.createModal.scheduled_at || null,
        notes:          this.createModal.notes || null,
        crm_lead_id:    this.createModal.crm_lead_id || null,
        priority:       this.createModal.prioridad || null,
      };
      const estimado = this.estimadoMinutos();
      if (estimado === false) { this.createModal.error = 'Revisa el tiempo estimado: escribe las horas, p. ej. 1.5.'; return; }
      // 24-dic-2026: en planta externa cada orden se crea con su tiempo estimado (de él salen sus puntos).
      if (!estimado && this.esPlantaExterna) { this.createModal.error = 'Pon el tiempo estimado: en planta externa cada orden lo lleva (de él salen sus puntos).'; return; }
      if (estimado) payload.estimado_minutos = estimado;
      if (this.createModal.pin) payload.hallazgo_ids = [this.createModal.pin.hallazgo_id];
      if (this.createModal.mapa) payload.mapa_elementos = this.createModal.mapa.map(e => e.id);
      if (this.auxiliaresActivos && this.createModal.auxiliares.length) payload.auxiliares = this.createModal.auxiliares.map(a => a.id);
      // #1200 Fase E3: con equipo, los integrantes los pone el servidor; con personas, van como auxiliares.
      if (this.bloqueAsignacion) {
        payload.modo_asignacion = this.createModal.modo;
        if (this.createModal.modo === 'equipo') payload.equipo_id = this.createModal.equipo_id;
        else payload.auxiliares = this.createModal.personas.filter(id => id !== this.createModal.colaborador_id);
      }
      // Item #1200: planta externa manda plantilla, datos y cliente de referencia (sin prospecto).
      if (this.esPlantaExterna) {
        if (this.plantillas.length && !this.createModal.template_id) { this.createModal.error = 'Elige la plantilla de la orden.'; return; }
        this.intentoGuardar = true;
        if (Object.keys(validarCampos(this.camposCreacion, this.createModal.datos)).length) {
          this.createModal.error = 'Revisa los datos de la orden marcados en rojo.';
          return;
        }
        payload.crm_lead_id = null;
        payload.template_id = this.createModal.template_id || null;
        payload.datos = limpiarValores(this.camposCreacion, this.createModal.datos);
        payload.client_id = this.createModal.cliente_ref?.id || null;
        if (!this.createModal.editId) payload.caja_id = this.createModal.caja?.id || null;
      }
      if (this.createModal.drop_id && payload.client_id) {
        payload.drop_id = this.createModal.drop_id;
        payload.drop_decision = this.createModal.drop_decision;
      }
      this.createModal.saving = true;
      try {
        await axios.post('/talento/api/ordenes', payload);
        this.createModal.show = false;
        this.load();
      } catch (e) {
        this.createModal.choque = e.response?.data?.choque ?? null;
        this.createModal.error = this.mensajeError(e, 'Error al crear la orden.');
        this.erroresServidor = erroresDeServidor(e.response?.data?.errors);
        this.verError();
      } finally { this.createModal.saving = false; }
    },
    async viewOrder(o) {
      const { data } = await axios.get(`/talento/api/ordenes/${o.id}`);
      this.detail = { show: true, order: data, ref: o.id };
      this.cajaEdit.error = "";
    },
    openCorregir(o) {
      this.corregirModal = { show: true, order: o, tipo_id: o.type?.id ?? o.type_id ?? null, puntos: '', motivo: '', saving: false, error: '', resultado: '' };
    },
    async confirmCorregir() {
      const m = this.corregirModal;
      m.saving = true; m.error = '';
      try {
        const { data } = await axios.post(`/talento/api/ordenes/${m.order.id}/corregir-validada`, {
          tipo_id: m.tipo_id, puntos: m.puntos === '' ? null : m.puntos, motivo: m.motivo,
        });
        m.resultado = data.ajuste
          ? `Semana cerrada: se registró un ajuste de ${data.points_delta} pts en la siguiente semana abierta.`
          : 'Orden corregida.';
        this.load();
        this.viewOrder(m.order);
      } catch (e) {
        m.error = e.response?.data?.error ?? 'Error al corregir.';
      } finally { m.saving = false; }
    },
    openValidate(o) {
      this.validateModal = { show: true, order: o, saving: false, pideCalificacion: false, calificacion: null };
      // Si la regla del puesto de quien la hizo usa la calificación, se piden las estrellas.
      axios.get(`/talento/api/ordenes/${o.id}/calificacion`)
        .then(({ data }) => {
          if (this.validateModal.order?.id === o.id) {
            this.validateModal.pideCalificacion = !!data?.pide;
            this.validateModal.calificacion = data?.calificacion ?? null;
          }
        })
        .catch(() => {});
    },
    async confirmValidate() {
      this.validateModal.saving = true;
      try {
        const { data } = await axios.post(`/talento/api/ordenes/${this.validateModal.order.id}/validate`,
          this.validateModal.calificacion ? { calificacion: this.validateModal.calificacion } : {});
        this.validateModal.show = false;
        // #1286: si se validó desde el detalle, el detalle muestra ya la orden validada.
        if (this.detail.show && this.detail.order?.id === this.validateModal.order.id && data?.id) {
          this.detail = { ...this.detail, order: data };
          this.versionDocumentacion++;
        }
        this.load();
      } catch (e) {
        alert(e.response?.data?.error ?? 'Error al validar.');
      } finally { this.validateModal.saving = false; }
    },
    canAdvance(status) { return ['pending','in_progress'].includes(status); },
    nextStatusLabel(status) { return { pending: 'Iniciar', in_progress: 'Completar' }[status] ?? ''; },
    async advanceStatus(o) {
      const next = { pending: 'in_progress', in_progress: 'completed' }[o.status];
      if (!next) return;
      await axios.put(`/talento/api/ordenes/${o.id}/status`, { status: next });
      this.load();
    },
    statusBadge(s) {
      // Mapeo Torre (#9991200): completed queda is-warn porque aún requiere validación
      // (is-ok se reserva para el estado final positivo, validated).
      return { pending: 'is-slate', in_progress: 'is-info', completed: 'is-warn',
               validated: 'is-ok', cancelled: 'is-bad' }[s] ?? 'is-slate';
    },
    statusLabel(s) {
      // #1286: «completed» es terminada que espera la revisión del supervisor.
      return { pending: 'Pendiente', in_progress: 'En curso', completed: 'Por validar',
               validated: 'Validada', cancelled: 'Cancelada' }[s] ?? s;
    },
    fechaAgenda,
    ponerVista(agenda) {
      this.vistaTiempos = false;
      this.vistaAgenda = agenda;
      try { localStorage.setItem(VISTA_KEY, agenda ? "agenda" : "lista"); } catch (e) { /* sin almacenamiento */ }
      if (!agenda) this.load();
    },
    // Item #1158: o (fila de la lista, detalle o evento de la agenda) → datos del diálogo de reprogramar.
    abrirReprogramar(o, fechaInicial = null) {
      const fecha = o.fecha || (o.scheduled_at ? String(o.scheduled_at).slice(0, 10) : null);
      this.reprogramar = {
        id: o.id,
        tipo: o.tipo || o.type?.name || '',
        cliente: typeof o.cliente === 'string' ? o.cliente : (o.cliente?.nombre || o.prospecto?.nombre || ''),
        fecha,
        atrasada: !!o.atrasada,
        fechaInicial,
        fuente: o._source || null,
        orden: o,
      };
    },
    // #1860: «Me la cancelaron» con permiso → modal de eliminar con «Cliente canceló» precargado.
    eliminarDesdeReprogramar({ orden }) {
      const o = this.reprogramar?.orden || orden;
      this.reprogramar = null;
      this.abrirEliminar(o);
      this.eliminarModal.motivo = 'cliente_cancelo';
    },
    abrirReprogramarAgenda({ orden, fecha }) {
      this.abrirReprogramar(orden, fecha);
    },
    trasReprogramar() {
      this.reprogramar = null;
      if (this.detail.show && this.detail.order) this.viewOrder(this.detail.order);
      if (this.vistaAgenda) this.$refs.agenda?.recargar();
      else this.load();
    },
    // ── Editar / eliminar una orden pendiente (#1225) ─────────────────────
    esEditable(o) {
      return !!o && o._source === 'task' && o.status === 'pending' && !o.eliminada;
    },
    // #1860: eliminar también En curso y Atrasada (Editar sigue solo Pendiente).
    esEliminable(o) {
      return !!o && o._source === 'task' && ['pending', 'in_progress'].includes(o.status) && !o.eliminada;
    },
    tieneAccionesPendiente(o) {
      return (this.esEditable(o) && this.puedeEditarOrden) || (this.esEliminable(o) && this.puedeEliminarOrden);
    },
    abrirMenu(o, ev) {
      if (this.menuOrden?.id === o.id) { this.cerrarMenu(); return; }
      const r = ev.currentTarget.getBoundingClientRect();
      const ancho = 170;
      const alto = 96;
      const abajo = r.bottom + 4 + alto <= window.innerHeight;
      this.menuPos = {
        top: abajo ? r.bottom + 4 : Math.max(8, r.top - alto - 4),
        left: Math.min(Math.max(8, r.right - ancho), window.innerWidth - ancho - 8),
      };
      this.menuOrden = o;
      this.$nextTick(() => this.$el.querySelector('.ord-menu button')?.focus());
    },
    cerrarMenu() { this.menuOrden = null; },
    // "YYYY-MM-DD HH:mm:ss" → valor de FechaHoraOrden: solo el día si no tenía hora.
    valorFechaHora(s) {
      if (!s) return '';
      const v = String(s).replace('T', ' ').slice(0, 16);
      return v.length < 16 || v.slice(11) === '00:00' ? v.slice(0, 10) : v;
    },
    // Cliente/prospecto/ticket ligados, para el aviso del modal de eliminar.
    ligaduras(o) {
      if (!o) return '';
      const partes = [];
      if (o.prospecto?.id || o.prospecto?.nombre) partes.push(`el prospecto ${o.prospecto?.nombre || '#' + o.prospecto.id}`);
      if (o.ticket_id) partes.push(`el ticket #${o.ticket_id}`);
      return partes.join(' y ');
    },
    mensajeError(e, porDefecto) {
      const d = e.response?.data;
      const validacion = d?.errors ? Object.values(d.errors)[0]?.[0] : null;
      return d?.error ?? validacion ?? d?.message ?? porDefecto;
    },
    // El técnico la inició (o alguien la eliminó) mientras la editabas: avisar y refrescar.
    yaNoPendiente(e) {
      const d = e.response?.data;
      if (e.response?.status !== 422 || !d?.ya_no_pendiente) return false;
      this.createModal.show = false;
      this.eliminarModal.show = false;
      this.detail.show = false;
      this.refrescar();
      Swal.fire({
        icon: 'warning',
        title: /eliminada/i.test(d.error || '') ? d.error : 'Esta orden ya fue iniciada, actualiza la lista',
        text: /eliminada/i.test(d.error || '') ? '' : 'La lista se actualizó con su estado actual.',
      });
      return true;
    },
    refrescar() {
      if (this.vistaAgenda) this.$refs.agenda?.recargar();
      else this.load(this.pagination.page);
    },
    async abrirEditar(o) {
      this.cerrarMenu();
      let d;
      try {
        ({ data: d } = await axios.get(`/talento/api/ordenes/${o.id}`));
      } catch (e) {
        Swal.fire({ icon: 'error', title: this.mensajeError(e, 'No se pudo abrir la orden.') });
        return;
      }
      if (!this.esEditable(d)) {
        this.yaNoPendiente({ response: { status: 422, data: { ya_no_pendiente: true } } });
        return;
      }
      const desdeDetalle = this.detail.show;
      this.detail.show = false;
      // #1200: planta externa lleva el cliente como referencia; con plantilla, sus datos y su esquema.
      const plantaExterna = this.types.find(t => t.id === d.type_id)?.area === 'planta_externa';
      const conPlantilla = !!d.datos;
      this.plantillas = conPlantilla ? [{
        id: d.datos.template_id, name: d.datos.plantilla, fields: d.datos.campos || [], description: '',
        checklist: (d.checklist || []).map(c => ({ label: c.label, cantidad: c.cantidad, unidad: c.unidad })),
      }] : [];
      this.plantillasCargando = false;
      this.intentoGuardar = false;
      this.erroresServidor = {};
      this.createModal = {
        show: true, editId: d.id, desdeDetalle,
        colaborador_id: d.colaborador_id, colaborador_name: this.fullName(d.colaborador?.user),
        type_id: d.type_id, tipoOriginal: d.type_id, puntosActuales: d.points,
        scheduled_at: this.valorFechaHora(d.scheduled_at), notes: (conPlantilla ? d.datos.notas : d.notes) || '',
        crm_lead_id: d.prospecto?.id || null, crm_lead_name: d.prospecto?.nombre || '',
        client_id: plantaExterna ? null : (d.cliente?.id || null), client_name: plantaExterna ? '' : (d.cliente?.nombre || ''),
        client_dir: plantaExterna ? null : (d.cliente?.direccion || null),
        vinculos: d.vinculos || [],
        template_id: d.datos?.template_id ?? null, datos: { ...(d.datos?.valores || {}) },
        cliente_ref: plantaExterna && d.cliente ? { id: d.cliente.id, nombre: d.cliente.nombre } : null,
        conPlantilla,
        auxiliares: (d.auxiliares || []).filter(a => a.colaborador_id).map(a => ({ id: a.colaborador_id, nombre: a.nombre })),
        saving: false, error: '', choque: null,
        ...this.estimadoAlEditar(d.tiempo?.estimado_min),
      };
      this.auxSearch = '';
      this.auxSuggestions = [];
      // Lo que tenía al abrir, para mostrar qué cambiará al guardar (#1228).
      const m = this.createModal;
      m.original = { client_id: m.client_id, client_name: m.client_name, client_dir: m.client_dir, crm_lead_id: m.crm_lead_id, crm_lead_name: m.crm_lead_name };
      this.clientSuggestions = [];
      this.clienteRefSearch = '';
      this.clienteRefSuggestions = [];
      this.colSearch = this.createModal.colaborador_name;
      this.colSuggestions = [];
      this.listaColAbierta = false;
      this.cargarPresentes();
      this.prospSearch = d.prospecto?.nombre || d.cliente?.nombre || '';
      this.prospSuggestions = { propios: [], generales: [] };
      this.prospListOpen = false;
    },
    // 2-dic-2026: minutos del tiempo estimado (null = sin estimar; false = lo escrito no es válido).
    estimadoMinutos() {
      const otro = String(this.createModal.estimadoOtro ?? '').trim().replace(',', '.');
      if (otro) {
        const h = Number(otro);
        return h > 0 && h <= 1440 ? Math.round(h * 60) : false;
      }
      return this.createModal.estimado ?? null;
    },
    estimadoAlEditar(min) {
      if (min == null) return { estimado: null, estimadoOtro: '' };
      return ESTIMADOS.some(e => e.valor === min) ? { estimado: min, estimadoOtro: '' } : { estimado: null, estimadoOtro: String(+(min / 60).toFixed(2)) };
    },
    duracionTexto,
    tiempoExcedido(t) {
      return !!t && t.estimado_min !== null && t.real_min !== null && t.real_min > t.estimado_min;
    },
    async guardarEdicion() {
      const m = this.createModal;
      const payload = {
        colaborador_id: m.colaborador_id,
        type_id:        m.type_id,
        scheduled_at:   m.scheduled_at,
        notes:          m.notes || null,
        crm_lead_id:    m.crm_lead_id || null,
        client_id:      m.client_id || null,
      };
      const estimado = this.estimadoMinutos();
      if (estimado === false) { m.error = 'Revisa el tiempo estimado: escribe las horas, p. ej. 1.5.'; return; }
      payload.estimado_minutos = estimado;
      // #1325: con órdenes en equipo se mandan siempre (vacío = quitar a todos los auxiliares).
      if (this.auxiliaresActivos) payload.auxiliares = (m.auxiliares || []).map(a => a.id);
      // #1200: planta externa manda el cliente de referencia (sin prospecto) y, con plantilla,
      // todos sus campos de creación.
      if (this.esPlantaExterna) {
        payload.crm_lead_id = null;
        payload.client_id = m.cliente_ref?.id || null;
        if (m.conPlantilla) {
          this.intentoGuardar = true;
          if (Object.keys(validarCampos(this.camposCreacion, m.datos)).length) {
            m.error = 'Revisa los datos de la orden marcados en rojo.';
            return;
          }
          payload.datos = limpiarValores(this.camposCreacion, m.datos);
        }
      }
      m.saving = true;
      try {
        const { data } = await axios.put(`/talento/api/ordenes/${m.editId}`, payload);
        m.show = false;
        this.refrescar();
        if (m.desdeDetalle) this.detail = { show: true, order: data };
      } catch (e) {
        if (this.yaNoPendiente(e)) return;
        m.choque = e.response?.data?.choque ?? null;
        this.erroresServidor = erroresDeServidor(e.response?.data?.errors);
        m.error = this.mensajeError(e, 'Error al guardar la orden.');
        this.verError();
      } finally { m.saving = false; }
    },
    abrirEliminar(o) {
      this.cerrarMenu();
      this.detail.show = false;
      // #1326: si el técnico reportó que el cliente canceló, ese es el motivo propuesto.
      const motivo = o.incidencia?.motivo === 'cliente_cancelo' ? 'cliente_cancelo' : '';
      this.eliminarModal = { show: true, order: o, motivo, detalle: '', saving: false, error: '' };
    },
    cerrarEliminar() {
      if (!this.eliminarModal.saving) this.eliminarModal.show = false;
    },
    async confirmarEliminar() {
      const m = this.eliminarModal;
      if (!this.motivoEliminacionListo) { m.error = m.motivo === 'otro' ? 'Escribe el motivo.' : 'Elige el motivo.'; return; }
      m.saving = true;
      m.error = '';
      try {
        await axios.delete(`/talento/api/ordenes/${m.order.id}`, {
          data: { motivo: m.motivo, detalle: m.motivo === 'otro' ? m.detalle.trim() : null },
        });
        m.show = false;
        this.refrescar();
        Swal.fire({ icon: 'success', title: `Orden #${m.order.id} eliminada`, timer: 1800, showConfirmButton: false });
      } catch (e) {
        if (this.yaNoPendiente(e)) return;
        m.error = this.mensajeError(e, 'No se pudo eliminar la orden.');
      } finally { m.saving = false; }
    },
    async restaurarOrden(o) {
      try {
        await axios.post(`/talento/api/ordenes/${o.id}/restaurar`);
        this.detail.show = false;
        this.refrescar();
        Swal.fire({ icon: 'success', title: `Orden #${o.id} restaurada`, timer: 1800, showConfirmButton: false });
      } catch (e) {
        Swal.fire({ icon: 'error', title: this.mensajeError(e, 'No se pudo restaurar la orden.') });
        this.refrescar();
      }
    },
    // ── Bandeja de incidencias (#1326) ───────────────────────────────
    // 21-nov-2026: aprobar lo que pidió el técnico = eliminar con su motivo ya puesto.
    aprobarCancelacion(o) {
      const i = o.incidencia || {};
      this.abrirEliminar(o);
      if (i.motivo !== 'cliente_cancelo') {
        this.eliminarModal.motivo = 'otro';
        this.eliminarModal.detalle = `Cancelación pedida por el técnico: ${i.motivo_texto || ''}${i.nota ? `: ${i.nota}` : ''}`.slice(0, 250);
      }
    },
    verIncidencias() {
      this.filters.status = 'incidencia';
      this.load();
    },
    async regresarAlTecnico(o) {
      this.regresando = true;
      try {
        const { data } = await axios.post(`/talento/api/ordenes/${o.id}/incidencia/regresar`);
        this.detail = { show: true, order: data, ref: o.id };
      this.cajaEdit.error = "";
        this.refrescar();
        Swal.fire({ icon: 'success', title: `Cancelación rechazada: la orden #${o.id} volvió al técnico`, timer: 2200, showConfirmButton: false });
      } catch (e) {
        Swal.fire({ icon: 'error', title: this.mensajeError(e, 'No se pudo regresar la orden.') });
        this.refrescar();
      } finally { this.regresando = false; }
    },
    // ── Correcciones de evidencia (#1286) ────────────────────────────
    verCorrecciones() {
      this.filters.status = 'correccion_revisar';
      this.load();
    },
    verPorValidar() {
      this.filters.status = 'completed';
      this.load();
    },
    // Corrección sobre la orden ya validada (el servidor dice si se puede; aquí además el permiso).
    puedePedirCorreccion(o) {
      return this.puedeValidar && !!o?.puede_pedir_correccion;
    },
    etiquetaCorreccion(c) {
      if (c.modo === 'devolucion') return c.estado === 'enviada' ? 'Corregida, por validar' : 'Devuelta al técnico';
      return c.estado === 'enviada' ? 'Corrección por revisar' : 'Corrección pedida';
    },
    tituloCorreccion(c) {
      if (c.modo === 'devolucion') return c.estado === 'enviada' ? 'El técnico la corrigió y la volvió a terminar' : 'Devuelta al técnico';
      return c.estado === 'enviada' ? 'El técnico envió la corrección' : 'Corrección pedida al técnico';
    },
    ayudaCorreccion(c) {
      if (c.modo === 'devolucion') {
        return c.estado === 'enviada'
          ? 'Revisa sus fotos en «Documentación» y valídala (ahí cuentan sus puntos), o devuélvesela otra vez.'
          : 'Está en curso en la app del técnico con tu nota; cuando la vuelva a terminar regresa a tu revisión.';
      }
      return c.estado === 'enviada'
        ? 'Revisa las fotos de corrección en «Documentación» y dala por buena, o pide otra corrección.'
        : `Espera a que el técnico suba las fotos desde la app y la envíe (${c.fotos} ${c.fotos === 1 ? 'foto' : 'fotos'} hasta ahora).`;
    },
    abrirCorreccion(o, devolver = false) {
      this.correccionModal = { show: true, order: o, motivo: '', saving: false, error: '', otra: !!o.correccion, devolver };
    },
    async guardarCorreccion() {
      const m = this.correccionModal;
      m.saving = true;
      m.error = '';
      try {
        const url = `/talento/api/ordenes/${m.order.id}/${m.devolver ? 'return' : 'correccion'}`;
        const { data } = await axios.post(url, { motivo: m.motivo.trim() });
        m.show = false;
        this.trasCorreccion(data, m.devolver ? `Orden #${m.order.id} devuelta al técnico` : `Corrección pedida en la orden #${m.order.id}`);
      } catch (e) {
        m.error = this.mensajeError(e, m.devolver ? 'No se pudo devolver la orden.' : 'No se pudo pedir la corrección.');
      } finally { m.saving = false; }
    },
    async cerrarCorreccion(o, cierre) {
      if (cierre === 'cancelada') {
        const r = await Swal.fire({
          icon: 'question', title: '¿Cancelar la corrección?', text: 'El técnico deja de verla en su «Mi día». Las fotos que ya subió se quedan en la orden.',
          showCancelButton: true, confirmButtonText: 'Sí, cancelarla', cancelButtonText: 'No',
        });
        if (!r.isConfirmed) return;
      }
      this.cerrandoCorreccion = true;
      try {
        const { data } = await axios.post(`/talento/api/ordenes/${o.id}/correccion/cerrar`, { cierre });
        this.trasCorreccion(data, cierre === 'aceptada' ? `Corrección de la orden #${o.id} aceptada` : 'Corrección cancelada');
      } catch (e) {
        Swal.fire({ icon: 'error', title: this.mensajeError(e, 'No se pudo cerrar la corrección.') });
        this.refrescar();
      } finally { this.cerrandoCorreccion = false; }
    },
    trasCorreccion(orden, titulo) {
      this.detail = { show: true, order: orden, ref: this.detail.ref ?? orden.id };
      this.versionDocumentacion++;
      this.refrescar();
      Swal.fire({ icon: 'success', title: titulo, timer: 1800, showConfirmButton: false });
    },
    formatDatetime(d) {
      if (!d) return '—';
      return new Date(d).toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' });
    },
  },
};
</script>

<style scoped>
/* form-control/form-select, tc-select (chevron+foco), tc-btn-info/
   tc-btn-primary y la paginación (:deep(.page-link) etc.) vivían aquí como
   estilos LOCALES (#9991200); al construir más pantallas con el mismo
   tratamiento (Compensación, Liquidaciones) se promovieron a
   _torre-theme.scss (bajo .tc-wrap, mismo patrón que tc-card/tc-btn-ok/
   tc-status) para no duplicar la misma hoja de estilos en cada pantalla
   nueva. Lo que sigue abajo es específico de ESTA pantalla (grupo de
   prospecto). */

/* Grupo "Prospectos de X" / "Otros prospectos" dentro del dropdown de
   prospecto: NO se usa .bg-light (Bootstrap, sin tratamiento oscuro
   verificado) — se recolorea con los tokens --tc-* como el resto. */
/* #2222: la tabla toma el fondo de la tarjeta (claro, oscuro y alto contraste). */
.ord-tabla {
  background: transparent;
  color: inherit;
}
.ord-tabla :deep(thead th) {
  font-weight: 600;
  white-space: nowrap;
}
.ord-tabla :deep(tbody td) {
  padding-top: 6px;
  padding-bottom: 6px;
}
.ord-vista {
  display: inline-flex;
  border: 1px solid var(--tc-border, #dee2e6);
  border-radius: 18px;
  overflow: hidden;
}
.ord-vista button {
  border: 0;
  background: transparent;
  color: inherit;
  padding: 4px 12px;
  font-size: 13px;
}
.ord-vista button + button {
  border-left: 1px solid var(--tc-border, #dee2e6);
}
.ord-vista button.activo {
  background: rgba(26, 115, 232, 0.12);
  color: #1a73e8;
  font-weight: 600;
}
.ord-atrasada {
  display: inline-block;
  margin-left: 4px;
  padding: 1px 7px;
  border-radius: 8px;
  background: #d50000;
  color: #fff;
  font-size: 11px;
  font-weight: 600;
}
/* #1326: orden con incidencia sin atender. */
.ord-incidencia {
  display: inline-block;
  padding: 1px 7px;
  border-radius: 8px;
  background: #ff8f00;
  color: #fff;
  font-size: 11px;
  font-weight: 600;
}
/* #1286: corrección pedida o por revisar. */
.ord-correccion {
  display: inline-block;
  padding: 1px 7px;
  border-radius: 8px;
  background: #1565c0;
  color: #fff;
  font-size: 11px;
  font-weight: 600;
}
/* #1325: auxiliares elegidos. */
.ord-aux {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 4px 2px 10px;
  border-radius: 12px;
  background: #e3f2fd;
  color: #0d47a1;
  font-size: 12px;
  font-weight: 600;
}
.ord-int { padding-right: 10px; cursor: pointer; }
.ord-int.ord-off { background: transparent; border: 1px solid rgba(13, 71, 161, .35); font-weight: 500; }
.ord-lider { background: #0d47a1; color: #fff; }
.ord-aux-quitar {
  border: 0;
  background: transparent;
  color: inherit;
  font-size: 16px;
  line-height: 1;
  padding: 0 4px;
  cursor: pointer;
}
/* #1324: llegó hoy (verde) o ya salió (gris) en el buscador de colaborador. */
.ord-presente {
  display: inline-block;
  padding: 1px 7px;
  border-radius: 8px;
  background: #e8f5e9;
  color: #1b5e20;
  font-size: 11px;
  font-weight: 600;
}
.ord-presente.salio {
  background: #eceff1;
  color: #455a64;
}
.ord-menu-fondo {
  position: fixed;
  inset: 0;
  z-index: 1060;
}
.ord-menu {
  position: fixed;
  z-index: 1061;
  min-width: 170px;
  margin: 0;
  padding: 4px 0;
  list-style: none;
  background: var(--tc-surface, #fff);
  color: var(--tc-ink, #111827);
  border: 1px solid var(--tc-line, #e5e7eb);
  border-radius: 8px;
  box-shadow: 0 6px 18px rgba(0, 0, 0, 0.18);
}
.ord-menu button {
  display: block;
  width: 100%;
  padding: 7px 14px;
  border: 0;
  background: transparent;
  color: inherit;
  text-align: left;
  font-size: 13px;
}
.ord-menu button:hover,
.ord-menu button:focus-visible {
  background: var(--tc-bg2, #f8fafc);
  outline: none;
}
.ord-menu .ord-menu-peligro {
  color: var(--tc-bad, #dc2626);
}
.ord-mas {
  padding-left: 9px;
  padding-right: 9px;
}
.ord-pts-cambio {
  color: var(--tc-warn, #d97706);
}
.talento-ordenes .prosp-group-header {
  background: var(--tc-bg2, #f8fafc);
  color: var(--tc-muted, #6b7280);
}
.ord-aviso-punto { display: inline-block; width: 10px; height: 10px; border-radius: 50%; flex: 0 0 10px; }
.ord-aviso-punto.rojo { background: #dc3545; }
.ord-aviso-punto.ambar { background: #f0ad4e; }
</style>
