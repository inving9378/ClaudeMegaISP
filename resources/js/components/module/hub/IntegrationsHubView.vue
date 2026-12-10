<template>
  <div class="integrations-hub">

    <!-- Header -->
    <div class="hub-header">
      <div class="hub-header-left">
        <div class="hub-title-row">
          <div class="hub-icon-wrap">
            <i class="bi bi-plugin"></i>
          </div>
          <div>
            <h4 class="hub-title">Integration Hub</h4>
            <p class="hub-subtitle">Gestión centralizada de claves API y conexiones externas</p>
          </div>
        </div>
      </div>
      <div class="hub-header-right">
        <div v-if="!loading" class="hub-stats">
          <div class="hub-stat">
            <span class="hub-stat-num">{{ integrations.filter(i => i.active).length }}</span>
            <span class="hub-stat-label">activas</span>
          </div>
          <div class="hub-stat-divider"></div>
          <div class="hub-stat">
            <span class="hub-stat-num text-success">{{ integrations.filter(i => i.last_validation_status === 'valid').length }}</span>
            <span class="hub-stat-label">válidas</span>
          </div>
          <div class="hub-stat-divider"></div>
          <div class="hub-stat">
            <span class="hub-stat-num text-warning">{{ integrations.filter(i => i.has_key && i.last_validation_status !== 'valid').length }}</span>
            <span class="hub-stat-label">sin verificar</span>
          </div>
        </div>
        <button v-if="can('manage-integrations')" class="btn btn-primary btn-sm" @click="openCreate()">
          <i class="bi bi-plus-lg me-1"></i>Nueva integración
        </button>
      </div>
    </div>

    <!-- Tabs -->
    <ul class="nav nav-tabs hub-tabs mb-3">
      <li class="nav-item">
        <a class="nav-link" :class="{ active: tab === 'integraciones' }" href="#" @click.prevent="tab = 'integraciones'">
          <i class="bi bi-key me-1"></i>Integraciones
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link" :class="{ active: tab === 'proveedores' }" href="#" @click.prevent="openProvidersTab()">
          <i class="bi bi-diagram-3 me-1"></i>Proveedores
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link" :class="{ active: tab === 'ia' }" href="#" @click.prevent="openIaTab()">
          <i class="bi bi-cpu me-1"></i>Módulos IA
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link" :class="{ active: tab === 'servicios' }" href="#" @click.prevent="openServiciosTab()">
          <i class="bi bi-plug me-1"></i>Módulos de servicios
        </a>
      </li>
    </ul>

    <!-- Loading -->
    <div v-if="tab === 'integraciones' && loading" class="hub-loading">
      <div class="spinner-border text-primary" role="status"></div>
      <p class="mt-3 text-muted">Cargando integraciones…</p>
    </div>

    <!-- Provider grid -->
    <div v-else-if="tab === 'integraciones'" class="provider-grid">
      <div
        v-for="provider in providers"
        :key="provider.id"
        class="provider-card"
        :class="providerCardClass(provider)"
      >
        <!-- Card header -->
        <div class="provider-card-header">
          <div class="provider-logo" :style="{ background: providerColor(provider.id) }">
            <i :class="providerIcon(provider.id)"></i>
          </div>
          <div class="provider-info">
            <div class="provider-name">{{ provider.name }}
              <span v-if="provider.active === false" class="badge bg-light text-muted ms-1">Proveedor inactivo</span>
            </div>
            <div class="provider-desc">{{ provider.description }}</div>
          </div>
          <div class="provider-header-actions">
            <a v-if="provider.docs_url" :href="provider.docs_url" target="_blank"
               class="btn btn-link btn-sm p-0 text-muted" title="Documentación">
              <i class="bi bi-box-arrow-up-right"></i>
            </a>
          </div>
        </div>

        <!-- No integrations empty state -->
        <div v-if="integrationsFor(provider.id).length === 0" class="provider-empty">
          <i class="bi bi-key-fill text-muted"></i>
          <span class="ms-2 text-muted small">Sin configurar</span>
          <button v-if="can('manage-integrations') && provider.active !== false" class="btn btn-link btn-sm p-0 ms-2" @click="openCreate(provider.id)">
            Configurar ahora
          </button>
        </div>

        <!-- Integration rows -->
        <div
          v-for="item in integrationsFor(provider.id)"
          :key="item.id"
          class="integration-row"
          :class="{ 'integration-row--inactive': !item.active }"
        >
          <!-- Status indicator -->
          <div class="int-status-dot" :class="statusDotClass(item)" :title="statusLabel(item)"></div>

          <!-- Main info -->
          <div class="int-info">
            <div class="int-name">
              {{ item.name }}
              <span v-if="item.is_default_for_provider" class="badge bg-primary-subtle text-primary ms-1">
                <i class="bi bi-star-fill me-1" style="font-size:0.6rem"></i>Principal
              </span>
              <span v-if="!item.active" class="badge bg-secondary-subtle text-secondary ms-1">Inactiva</span>
            </div>
            <div class="int-meta">
              <code class="int-key-preview">{{ item.has_key ? item.key_preview : '— sin key —' }}</code>
              <span v-if="item.last_validated_at" class="int-validated text-muted">
                <i class="bi bi-clock me-1"></i>{{ timeAgo(item.last_validated_at) }}
              </span>
            </div>
            <div v-if="item.last_validation_status === 'invalid' && item.last_validation_message" class="small text-danger mt-1">
              <i class="bi bi-exclamation-circle me-1"></i>{{ item.last_validation_message }}
            </div>
            <div v-if="item.en_uso && item.en_uso.length" class="small text-muted mt-1" :title="item.en_uso.join('\n')">
              <i class="bi bi-diagram-3 me-1"></i>La usan {{ item.en_uso.length }} módulo{{ item.en_uso.length === 1 ? '' : 's' }}
            </div>
          </div>

          <!-- Validation badge -->
          <div class="int-badge">
            <span class="badge" :class="statusBadgeClass(item)">
              <i :class="statusBadgeIcon(item)" class="me-1"></i>{{ statusLabel(item) }}
            </span>
          </div>

          <!-- Actions -->
          <div class="int-actions">
            <button
              v-if="can('validate-integrations') && item.has_key"
              class="btn btn-icon" :class="validating[item.id] ? 'disabled' : 'btn-icon-success'"
              @click="validateItem(item)" :title="validating[item.id] ? 'Validando…' : 'Validar key'"
            >
              <span v-if="validating[item.id]" class="spinner-border spinner-border-sm"></span>
              <i v-else class="bi bi-check2-circle"></i>
            </button>
            <button
              v-if="can('manage-integrations') && !item.is_default_for_provider"
              class="btn btn-icon btn-icon-warning"
              @click="setDefault(item)" title="Marcar como principal"
            ><i class="bi bi-star"></i></button>
            <button
              v-if="can('rotate-integration-keys') && item.has_key"
              class="btn btn-icon btn-icon-secondary"
              @click="openRotate(item)" title="Rotar key"
            ><i class="bi bi-arrow-repeat"></i></button>
            <button
              v-if="can('manage-integrations')"
              class="btn btn-icon btn-icon-secondary"
              @click="openEdit(item)" title="Editar"
            ><i class="bi bi-pencil"></i></button>
            <button
              v-if="can('view-integration-logs')"
              class="btn btn-icon btn-icon-secondary"
              @click="openLogs(item)" title="Ver historial"
            ><i class="bi bi-journal-text"></i></button>
            <button
              v-if="can('manage-integrations') && !item.is_default_for_provider"
              class="btn btn-icon btn-icon-danger"
              @click="confirmDelete(item)" title="Eliminar"
            ><i class="bi bi-trash3"></i></button>
          </div>
        </div>

        <!-- Add another -->
        <div v-if="integrationsFor(provider.id).length > 0 && can('manage-integrations') && provider.active !== false" class="provider-add-more">
          <button class="btn btn-link btn-sm text-muted p-0" @click="openCreate(provider.id)">
            <i class="bi bi-plus-circle me-1"></i>Agregar otra
          </button>
        </div>
      </div>
    </div>

    <!-- Proveedores tab -->
    <div v-if="tab === 'proveedores'" class="hub-providers">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <p class="text-muted mb-0 small">Catálogo de proveedores. El tipo (IA / Servicios) se hereda a cada integración al elegir el proveedor.</p>
        <button v-if="can('manage-integrations')" class="btn btn-primary btn-sm" @click="openProviderForm()">
          <i class="bi bi-plus-lg me-1"></i>Nuevo proveedor
        </button>
      </div>
      <div v-if="providersLoading" class="hub-loading"><div class="spinner-border text-primary"></div></div>
      <div v-else class="table-responsive">
        <table class="table table-sm align-middle">
          <thead>
            <tr><th>Proveedor</th><th>Identificador</th><th>Tipo</th><th>Integraciones</th><th>Estado</th><th></th></tr>
          </thead>
          <tbody>
            <tr v-if="!providerCatalog.length"><td colspan="6" class="text-center text-muted py-4">Sin proveedores</td></tr>
            <tr v-for="p in providerCatalog" :key="p.id">
              <td>
                <div class="fw-semibold">{{ p.name }}
                  <span v-if="p.is_system" class="badge bg-secondary-subtle text-secondary ms-1">sistema</span>
                </div>
                <div class="small text-muted">{{ p.description }}</div>
              </td>
              <td><code>{{ p.slug }}</code></td>
              <td>
                <span class="badge" :class="p.type === 'ia' ? 'bg-primary-subtle text-primary' : 'bg-info-subtle text-info'">
                  {{ p.type === 'ia' ? 'IA' : 'Servicios' }}
                </span>
                <div v-if="p.type === 'ia'" class="small mt-1">
                  <span v-if="p.driver" class="text-muted">{{ drivers[p.driver] ?? p.driver }}
                    <span v-if="p.soporta_imagenes"> · imágenes</span><span v-if="p.soporta_pdf"> · PDF</span>
                  </span>
                  <span v-else class="text-danger"><i class="bi bi-exclamation-triangle me-1"></i>Falta el protocolo</span>
                </div>
                <div v-else-if="p.servicio" class="small mt-1 text-muted">{{ servicios[p.servicio] ?? p.servicio }}</div>
              </td>
              <td>{{ p.integrations_count }}</td>
              <td>
                <span class="badge" :class="p.active ? 'bg-success-subtle text-success' : 'bg-light text-muted'">
                  {{ p.active ? 'Activo' : 'Inactivo' }}
                </span>
              </td>
              <td class="text-end text-nowrap">
                <button v-if="can('manage-integrations')" class="btn btn-sm btn-outline-secondary" title="Editar" @click="openProviderForm(p)">
                  <i class="bi bi-pencil"></i>
                </button>
                <button v-if="can('manage-integrations') && !p.is_system" class="btn btn-sm btn-outline-danger ms-1" title="Eliminar" @click="deleteProvider(p)">
                  <i class="bi bi-trash"></i>
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Módulos IA tab -->
    <div v-if="tab === 'ia'" class="hub-ia">
      <div v-if="iaHayHijas" class="alert alert-info small d-flex align-items-start gap-2 mb-3">
        <i class="bi bi-diagram-3 mt-1"></i>
        <div>
          Cada función del sistema la atiende una <strong>IA hija</strong>, con su proveedor y modelo, y todas comparten lo que sabe la IA padre.
          Se cambian en <a href="/ia/conocimiento#hijas" class="fw-semibold">Asistente IA → Base de conocimiento</a>; aquí solo se ven.
          El <strong>Circuito</strong> sigue configurándose en esta pestaña.
        </div>
      </div>
      <p class="text-muted small mb-3">
        Cada módulo puede tener una <strong>IA general</strong> (integración y modelo) que usan todas sus funciones.
        Si una función necesita otra, ponle la suya —o solo otro modelo— y las demás siguen con la general.
        Una función <strong>sin IA propia ni general no usa IA</strong>: queda apagada hasta que la configures.
      </p>
      <div v-if="iaLoading" class="hub-loading"><div class="spinner-border text-primary"></div></div>
      <div v-else>
        <div v-if="!iaIntegraciones.length" class="alert alert-warning small">
          No hay integraciones de IA registradas. Crea una en la pestaña Integraciones (por ejemplo OpenAI o Claude).
        </div>
        <div v-for="(mods, grupo) in iaModulosPorGrupo" :key="grupo" class="mb-4">
          <h6 class="fw-semibold mb-2">{{ grupo }}</h6>
          <div class="table-responsive">
            <table class="table table-sm align-middle ia-table">
              <thead>
                <tr><th style="width:28%">Función</th><th style="width:26%">Integración de IA</th><th style="width:18%">Modelo</th><th>Estado</th><th></th></tr>
              </thead>
              <tbody>
                <tr v-for="g in iaGeneralDe(grupo)" :key="'general-' + g.slug" class="ia-general">
                  <td>
                    <div class="fw-semibold"><i class="bi bi-diagram-3 me-1"></i>General del módulo</div>
                    <div class="small text-muted">La usan las funciones de {{ grupo }} que no tengan una propia</div>
                  </td>
                  <td>
                    <select class="form-select form-select-sm" v-model="g.api_integration_id"
                            :disabled="!can('manage-integrations')" @change="onIaIntegracionChange(g)">
                      <option :value="null">— Sin IA general —</option>
                      <option v-for="i in iaIntegraciones" :key="i.id" :value="i.id" :disabled="!i.activa || (i.requiere_llave && !i.tiene_llave)">
                        {{ i.nombre }} ({{ i.proveedor }}){{ !i.activa ? ' — inactiva' : ((i.requiere_llave && !i.tiene_llave) ? ' — sin llave' : '') }}
                      </option>
                    </select>
                  </td>
                  <td>
                    <input class="form-control form-control-sm" v-model.trim="g.modelo" :list="'ia-modelos-general-' + g.slug"
                           :disabled="!g.api_integration_id || !can('manage-integrations')" placeholder="modelo">
                    <datalist :id="'ia-modelos-general-' + g.slug">
                      <option v-for="mod in iaModelosSugeridos(g)" :key="mod" :value="mod"></option>
                    </datalist>
                  </td>
                  <td>
                    <span class="badge" :class="iaEstadoGeneral(g).cls" :title="iaEstadoGeneral(g).tip">{{ iaEstadoGeneral(g).txt }}</span>
                    <div v-if="iaPrueba['general:' + g.slug]" class="small mt-1" :class="iaPrueba['general:' + g.slug].ok ? 'text-success' : 'text-danger'"
                         :title="iaPrueba['general:' + g.slug].detalle || ''">
                      <i class="bi me-1" :class="iaPrueba['general:' + g.slug].ok ? 'bi-check-circle' : 'bi-x-circle'"></i>{{ iaPrueba['general:' + g.slug].mensaje }}
                    </div>
                  </td>
                  <td class="text-end text-nowrap">
                    <button v-if="can('validate-integrations') && g._origInt" class="btn btn-sm btn-outline-secondary me-1"
                            :disabled="iaCambiado(g) || iaProbando['general:' + g.slug]" @click="probarIaGeneral(g)"
                            title="Hace una consulta mínima con la integración y el modelo generales guardados">
                      <span v-if="iaProbando['general:' + g.slug]" class="spinner-border spinner-border-sm"></span>
                      <span v-else>Probar</span>
                    </button>
                    <button v-if="can('manage-integrations')" class="btn btn-sm btn-primary"
                            :disabled="!iaCambiado(g) || iaGuardando['general:' + g.slug]" @click="saveIaGeneral(g)">
                      <span v-if="iaGuardando['general:' + g.slug]" class="spinner-border spinner-border-sm"></span>
                      <span v-else>Guardar</span>
                    </button>
                  </td>
                </tr>
                <tr v-for="m in mods.filter(x => x.por_hija)" :key="'hija-' + m.clave">
                  <td>
                    <div class="fw-semibold">{{ m.nombre }}</div>
                    <div v-if="m.requiere.length" class="small text-muted">Necesita: {{ m.requiere.join(', ') }}</div>
                  </td>
                  <td>
                    <div v-if="m.hija"><i class="bi bi-person-badge me-1 text-muted"></i>{{ m.hija.nombre }}<span v-if="!m.hija.activa" class="text-muted"> · apagada</span></div>
                    <div v-else class="text-muted">Sin IA hija</div>
                    <div v-if="m.efectivo?.integracion" class="small text-muted">{{ m.efectivo.integracion }}</div>
                  </td>
                  <td class="small">{{ m.efectivo?.modelo || '—' }}</td>
                  <td>
                    <span class="badge" :class="iaEstado(m).cls" :title="iaEstado(m).tip">{{ iaEstado(m).txt }}</span>
                    <div v-if="iaEstado(m).detalle" class="small mt-1" :class="iaEstado(m).detalleCls || 'text-muted'">{{ iaEstado(m).detalle }}</div>
                  </td>
                  <td class="text-end text-nowrap">
                    <a class="btn btn-sm btn-outline-secondary" href="/ia/conocimiento#hijas" title="Se cambia en Asistente IA → Base de conocimiento">Cambiar</a>
                  </td>
                </tr>
                <tr v-for="m in mods.filter(x => !x.por_hija)" :key="m.clave">
                  <td>
                    <div class="fw-semibold">{{ m.nombre }}</div>
                    <div v-if="m.requiere.length" class="small text-muted">Necesita: {{ m.requiere.join(', ') }}</div>
                  </td>
                  <td>
                    <select class="form-select form-select-sm" v-model="m.api_integration_id"
                            :disabled="!can('manage-integrations')" @change="onIaIntegracionChange(m)">
                      <option :value="null">{{ iaOpcionGeneral(m) }}</option>
                      <option v-for="i in iaIntegraciones" :key="i.id" :value="i.id" :disabled="!i.activa || (i.requiere_llave && !i.tiene_llave)">
                        {{ i.nombre }} ({{ i.proveedor }}){{ !i.activa ? ' — inactiva' : ((i.requiere_llave && !i.tiene_llave) ? ' — sin llave' : '') }}
                      </option>
                    </select>
                  </td>
                  <td>
                    <input class="form-control form-control-sm" v-model.trim="m.modelo" :list="'ia-modelos-' + m.clave"
                           :disabled="!can('manage-integrations') || (!m.api_integration_id && !iaGeneralGuardada(m.grupo))"
                           :placeholder="iaPlaceholderModelo(m)">
                    <datalist :id="'ia-modelos-' + m.clave">
                      <option v-for="mod in iaModelosSugeridos(m)" :key="mod" :value="mod"></option>
                    </datalist>
                  </td>
                  <td>
                    <span class="badge" :class="iaEstado(m).cls" :title="iaEstado(m).tip">{{ iaEstado(m).txt }}</span>
                    <div v-if="iaEstado(m).detalle" class="small mt-1" :class="iaEstado(m).detalleCls || 'text-muted'">{{ iaEstado(m).detalle }}</div>
                    <div v-if="iaPrueba[m.clave]" class="small mt-1" :class="iaPrueba[m.clave].ok ? 'text-success' : 'text-danger'"
                         :title="iaPrueba[m.clave].detalle || ''">
                      <i class="bi me-1" :class="iaPrueba[m.clave].ok ? 'bi-check-circle' : 'bi-x-circle'"></i>{{ iaPrueba[m.clave].mensaje }}
                    </div>
                  </td>
                  <td class="text-end text-nowrap">
                    <button v-if="can('validate-integrations') && iaTieneAlgo(m)" class="btn btn-sm btn-outline-secondary me-1"
                            :disabled="iaCambiado(m) || iaProbando[m.clave]" @click="probarIaModulo(m)"
                            title="Hace una consulta mínima con la integración y el modelo que usa la función">
                      <span v-if="iaProbando[m.clave]" class="spinner-border spinner-border-sm"></span>
                      <span v-else>Probar</span>
                    </button>
                    <button v-if="can('manage-integrations')" class="btn btn-sm btn-primary"
                            :disabled="!iaCambiado(m) || iaGuardando[m.clave]" @click="saveIaModulo(m)">
                      <span v-if="iaGuardando[m.clave]" class="spinner-border spinner-border-sm"></span>
                      <span v-else>Guardar</span>
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- Módulos de servicios tab -->
    <div v-if="tab === 'servicios'" class="hub-ia">
      <p class="text-muted small mb-3">
        Elige qué usa cada módulo para WhatsApp, correo, mapas y demás servicios. Un módulo <strong>sin asignar sigue como siempre</strong>
        (lo que dice «Como siempre»). <strong>Probar</strong> revisa lo que el módulo usaría ahora, sin mandar mensajes ni correos.
      </p>
      <div v-if="servLoading" class="hub-loading"><div class="spinner-border text-primary"></div></div>
      <div v-else>
        <div v-for="(mods, grupo) in servModulosPorGrupo" :key="grupo" class="mb-4">
          <h6 class="fw-semibold mb-2">{{ grupo }}</h6>
          <div class="table-responsive">
            <table class="table table-sm align-middle ia-table">
              <thead>
                <tr><th style="width:30%">Módulo</th><th style="width:32%">Usa</th><th>Estado</th><th></th></tr>
              </thead>
              <tbody>
                <tr v-for="m in mods" :key="m.clave">
                  <td>
                    <div class="fw-semibold">{{ m.nombre }}</div>
                    <div class="small text-muted">
                      <i class="bi me-1" :class="servIcono(m.servicio)"></i>{{ m.servicio_nombre }}
                    </div>
                  </td>
                  <td>
                    <select class="form-select form-select-sm" v-model="m.destino_id" :disabled="!can('manage-integrations')">
                      <option :value="null">Como siempre — {{ m.como_siempre }}</option>
                      <template v-if="m.servicio === 'whatsapp'">
                        <option v-for="l in servLineas" :key="l.id" :value="l.id" :disabled="!l.activa">
                          Línea {{ l.nombre }} ({{ l.proveedor === 'meta' ? 'oficial Meta' : 'Evolution' }}){{ !l.activa ? ' — inactiva' : '' }}
                        </option>
                      </template>
                      <template v-else>
                        <option v-for="i in servIntegracionesDe(m.servicio)" :key="i.id" :value="i.id" :disabled="!i.activa">
                          {{ i.nombre }}{{ !i.activa ? ' — inactiva' : '' }}
                        </option>
                      </template>
                    </select>
                    <div v-if="m.servicio !== 'whatsapp' && !servIntegracionesDe(m.servicio).length" class="small text-muted mt-1">
                      Para elegir otra, crea una integración de {{ m.servicio_nombre.toLowerCase() }} en la pestaña Integraciones.
                    </div>
                  </td>
                  <td>
                    <span class="badge" :class="servEstado(m).cls" :title="servEstado(m).tip">{{ servEstado(m).txt }}</span>
                    <div v-if="servEstado(m).aviso" class="small text-warning mt-1"><i class="bi bi-exclamation-triangle me-1"></i>{{ servEstado(m).aviso }}</div>
                    <div v-if="servPrueba[m.clave]" class="small mt-1" :class="servPrueba[m.clave].ok ? 'text-success' : 'text-danger'">
                      <i class="bi me-1" :class="servPrueba[m.clave].ok ? 'bi-check-circle' : 'bi-x-circle'"></i>{{ servPrueba[m.clave].mensaje }}
                    </div>
                  </td>
                  <td class="text-end text-nowrap">
                    <button v-if="can('validate-integrations')" class="btn btn-sm btn-outline-secondary me-1"
                            :disabled="servCambiado(m) || servProbando[m.clave]" @click="probarServicio(m)"
                            title="Revisa lo que el módulo usaría ahora, sin mandar nada">
                      <span v-if="servProbando[m.clave]" class="spinner-border spinner-border-sm"></span>
                      <span v-else>Probar</span>
                    </button>
                    <button v-if="can('manage-integrations')" class="btn btn-sm btn-primary"
                            :disabled="!servCambiado(m) || servGuardando[m.clave]" @click="saveServicio(m)">
                      <span v-if="servGuardando[m.clave]" class="spinner-border spinner-border-sm"></span>
                      <span v-else>Guardar</span>
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

  </div>
</template>

<script>
import Swal from 'sweetalert2';

// Toast nativo del sistema (toastr, global en bootstrap.js), arriba a la derecha
const TOAST_OPTS = {
  positionClass: 'toast-top-right',
  closeButton: true,
  progressBar: true,
  timeOut: 3000,
};

export default {
  name: 'IntegrationsHubView',

  data() {
    return {
      loading: true,
      tab: 'integraciones',
      providerCatalog: [],
      providersLoading: false,
      drivers: {},
      iaModulos: [],
      iaGenerales: {},
      iaIntegraciones: [],
      iaLoading: false,
      iaGuardando: {},
      iaProbando: {},
      iaPrueba: {},
      servicios: {},
      servModulos: [],
      servLineas: [],
      servIntegraciones: [],
      servLoading: false,
      servGuardando: {},
      servProbando: {},
      servPrueba: {},
      providers: [],
      integrations: [],
      validating: {},
    };
  },

  computed: {
    servModulosPorGrupo() {
      return this.servModulos.reduce((acc, m) => {
        (acc[m.grupo] = acc[m.grupo] || []).push(m);
        return acc;
      }, {});
    },

    iaHayHijas() {
      return this.iaModulos.some(m => m.por_hija);
    },
    iaModulosPorGrupo() {
      return this.iaModulos.reduce((acc, m) => {
        (acc[m.grupo] = acc[m.grupo] || []).push(m);
        return acc;
      }, {});
    },
  },

  mounted() {
    this.load();
  },

  methods: {
    async load() {
      this.loading = true;
      try {
        const [pRes, iRes] = await Promise.all([
          axios.get('/api/hub/providers'),
          axios.get('/api/hub/integrations'),
        ]);
        this.providers    = pRes.data.data ?? [];
        this.integrations = iRes.data.data ?? [];
      } finally {
        this.loading = false;
      }
    },

    integrationsFor(providerId) {
      return this.integrations.filter(i => i.provider === providerId);
    },

    // ── Create / Edit ─────────────────────────────────────────────────────────

    openCreate(providerId = null) {
      const typeLabel = { ia: 'IA', servicios: 'Servicios' };
      const providerOptions = ['ia', 'servicios'].map(t => {
        const opts = this.providers.filter(p => p.type === t && p.active !== false)
          .map(p => `<option value="${p.id}" ${p.id === providerId ? 'selected' : ''}>${this.escHtml(p.name)}</option>`)
          .join('');
        return opts ? `<optgroup label="${typeLabel[t]}">${opts}</optgroup>` : '';
      }).join('');

      Swal.fire({
        title: 'Nueva integración',
        width: 480,
        showCancelButton: true,
        confirmButtonText: 'Crear integración',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#0d6efd',
        html: `
          <div class="text-start">
            <div class="mb-3">
              <label class="form-label fw-semibold">Proveedor <span class="text-danger">*</span></label>
              <select id="sw-provider" class="form-select">
                <option value="">— Seleccionar —</option>
                ${providerOptions}
              </select>
              <div class="form-text">Tipo: <span id="sw-type-label" class="fw-semibold">—</span></div>
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">Nombre <span class="text-danger">*</span></label>
              <input id="sw-name" type="text" class="form-control" placeholder="Ej: Anthropic producción">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">API Key</label>
              <input id="sw-key" type="password" class="form-control font-monospace" placeholder="sk-…">
            </div>
            <div id="sw-evolution-wrap" style="display:none">
              <div class="mb-3">
                <label class="form-label fw-semibold">Endpoint URL</label>
                <input id="sw-endpoint" type="text" class="form-control" placeholder="http://localhost:8080">
              </div>
              <div class="mb-3">
                <label class="form-label fw-semibold">Instancia</label>
                <input id="sw-instance" type="text" class="form-control" placeholder="meganet-ventas">
              </div>
            </div>
            <div id="sw-ia-wrap" style="display:none">
              ${this.camposIaHtml()}
            </div>
            <div id="sw-meta-wrap" style="display:none">
              <div class="mb-3">
                <label class="form-label fw-semibold">App ID</label>
                <input id="sw-app-id" type="text" class="form-control font-monospace" placeholder="1234567890123456">
              </div>
              <div class="mb-3">
                <label class="form-label fw-semibold">App Secret</label>
                <input id="sw-app-secret" type="password" class="form-control font-monospace" placeholder="App Secret de developers.facebook.com">
              </div>
            </div>
            <div id="sw-correo-wrap" style="display:none">
              ${this.camposCorreoHtml()}
            </div>
            <div id="sw-wo-wrap" style="display:none">
              <div class="form-text mb-2">La "API Key" de arriba es el <b>access token permanente</b> de tu WhatsApp Business Account.</div>
              <div class="mb-3">
                <label class="form-label fw-semibold">Phone Number ID</label>
                <input id="sw-wo-phone" type="text" class="form-control font-monospace" placeholder="123456789012345">
              </div>
              <div class="mb-3">
                <label class="form-label fw-semibold">WABA ID</label>
                <input id="sw-wo-waba" type="text" class="form-control font-monospace" placeholder="123456789012345">
              </div>
              <div class="mb-3">
                <label class="form-label fw-semibold">App Secret <span class="fw-normal text-muted small">(firma del webhook)</span></label>
                <input id="sw-wo-app-secret" type="password" class="form-control font-monospace">
              </div>
              <div class="mb-3">
                <label class="form-label fw-semibold">Verify Token <span class="fw-normal text-muted small">(el mismo que pongas en Meta)</span></label>
                <input id="sw-wo-verify-token" type="text" class="form-control font-monospace">
              </div>
              <div class="mb-3">
                <label class="form-label fw-semibold">Versión de la API</label>
                <input id="sw-wo-api-version" type="text" class="form-control font-monospace" value="v21.0">
              </div>
            </div>
            <div class="form-check form-switch mt-2">
              <input class="form-check-input" type="checkbox" id="sw-active" checked>
              <label class="form-check-label" for="sw-active">Integración activa</label>
            </div>
          </div>
        `,
        didOpen: () => {
          const sel = document.getElementById('sw-provider');
          const evo = document.getElementById('sw-evolution-wrap');
          const meta = document.getElementById('sw-meta-wrap');
          const wo = document.getElementById('sw-wo-wrap');
          const ia = document.getElementById('sw-ia-wrap');
          const correo = document.getElementById('sw-correo-wrap');
          const typeLabelEl = document.getElementById('sw-type-label');
          const toggle = () => {
            const prov = this.providers.find(p => p.id === sel.value);
            typeLabelEl.textContent = prov ? typeLabel[prov.type] : '—';
            evo.style.display  = sel.value === 'evolution' ? 'block' : 'none';
            meta.style.display = sel.value === 'meta' ? 'block' : 'none';
            wo.style.display   = sel.value === 'whatsapp-oficial' ? 'block' : 'none';
            ia.style.display   = prov?.type === 'ia' ? 'block' : 'none';
            correo.style.display = prov?.servicio === 'correo' ? 'block' : 'none';
            this.marcarCamposIa(prov?.driver);
          };
          sel.addEventListener('change', toggle);
          toggle();
        },
        preConfirm: () => {
          const provider = document.getElementById('sw-provider').value;
          const name     = document.getElementById('sw-name').value.trim();
          if (!provider) { Swal.showValidationMessage('Selecciona un proveedor'); return false; }
          if (!name)     { Swal.showValidationMessage('El nombre es requerido'); return false; }
          const prov = this.providers.find(p => p.id === provider);
          const iaConfig = prov?.type === 'ia' ? this.leerCamposIa() : null;
          if (prov?.driver === 'openai_compatible' && !iaConfig.endpoint) {
            Swal.showValidationMessage('Este proveedor necesita la URL del servicio'); return false;
          }
          const correoConfig = prov?.servicio === 'correo' ? this.leerCamposCorreo() : null;
          if (correoConfig && !correoConfig.host) {
            Swal.showValidationMessage('Indica el servidor de correo (host)'); return false;
          }
          return {
            iaConfig,
            correoConfig,
            provider,
            name,
            key:         document.getElementById('sw-key').value,
            active:      document.getElementById('sw-active').checked,
            endpoint:    document.getElementById('sw-endpoint')?.value ?? '',
            instance:    document.getElementById('sw-instance')?.value ?? '',
            appId:       document.getElementById('sw-app-id')?.value ?? '',
            appSecret:   document.getElementById('sw-app-secret')?.value ?? '',
            woPhone:      document.getElementById('sw-wo-phone')?.value ?? '',
            woWaba:       document.getElementById('sw-wo-waba')?.value ?? '',
            woAppSecret:  document.getElementById('sw-wo-app-secret')?.value ?? '',
            woVerifyToken: document.getElementById('sw-wo-verify-token')?.value ?? '',
            woApiVersion:  document.getElementById('sw-wo-api-version')?.value ?? 'v21.0',
          };
        },
      }).then(async result => {
        if (!result.isConfirmed) return;
        const { provider, name, key, active, endpoint, instance, appId, appSecret, iaConfig, correoConfig,
                woPhone, woWaba, woAppSecret, woVerifyToken, woApiVersion } = result.value;
        try {
          const payload = {
            provider,
            name,
            active,
            slug: provider + '-' + Date.now(),
            ...(key ? { key } : {}),
            ...(provider === 'evolution' ? { config: { endpoint, instance } } : {}),
            ...(provider === 'meta' ? { config: { app_id: appId, app_secret: appSecret } } : {}),
            ...(provider === 'whatsapp-oficial' ? { config: {
              phone_number_id: woPhone, waba_id: woWaba, app_secret: woAppSecret,
              verify_token: woVerifyToken, api_version: woApiVersion || 'v21.0',
            } } : {}),
            ...(iaConfig ? { config: iaConfig } : {}),
            ...(correoConfig ? { config: correoConfig } : {}),
          };
          const res = await axios.post('/api/hub/integrations', payload);
          this.toast('success', 'Integración creada');
          this.mostrarValidacion(name, res.data.validacion);
          await this.load();
        } catch (e) {
          this.toast('danger', e.response?.data?.error ?? 'Error al crear');
        }
      });
    },

    openEdit(item) {
      const isEvo  = item.provider === 'evolution';
      const isMeta = item.provider === 'meta';
      const isWo   = item.provider === 'whatsapp-oficial';
      const isCorreo = this.providers.find(p => p.id === item.provider)?.servicio === 'correo';
      const isIa   = item.type === 'ia';
      const driver = this.providers.find(p => p.id === item.provider)?.driver;

      Swal.fire({
        title: `Editar: ${item.name}`,
        width: 480,
        showCancelButton: true,
        confirmButtonText: 'Guardar cambios',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#0d6efd',
        html: `
          <div class="text-start">
            <div class="mb-3">
              <label class="form-label fw-semibold">Nombre <span class="text-danger">*</span></label>
              <input id="sw-name" type="text" class="form-control" value="${this.escHtml(item.name)}">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">
                API Key
                <span class="fw-normal text-muted small">(dejar vacío para no cambiar)</span>
              </label>
              <input id="sw-key" type="password" class="form-control font-monospace" placeholder="sk-…">
            </div>
            ${isEvo ? `
            <div class="mb-3">
              <label class="form-label fw-semibold">Endpoint URL</label>
              <input id="sw-endpoint" type="text" class="form-control" value="${this.escHtml(item.config?.endpoint ?? '')}" placeholder="http://localhost:8080">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">Instancia</label>
              <input id="sw-instance" type="text" class="form-control" value="${this.escHtml(item.config?.instance ?? '')}" placeholder="meganet-ventas">
            </div>
            ` : ''}
            ${isMeta ? `
            <div class="mb-3">
              <label class="form-label fw-semibold">App ID</label>
              <input id="sw-app-id" type="text" class="form-control font-monospace" value="${this.escHtml(item.config?.app_id ?? '')}" placeholder="1234567890123456">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">
                App Secret
                <span class="fw-normal text-muted small">(dejar vacío para no cambiar)</span>
              </label>
              <input id="sw-app-secret" type="password" class="form-control font-monospace" placeholder="App Secret de developers.facebook.com">
            </div>
            ` : ''}
            ${isWo ? `
            <div class="form-text mb-2">La "API Key" de arriba es el <b>access token permanente</b> de tu WhatsApp Business Account.</div>
            <div class="mb-3">
              <label class="form-label fw-semibold">Phone Number ID</label>
              <input id="sw-wo-phone" type="text" class="form-control font-monospace" value="${this.escHtml(item.config?.phone_number_id ?? '')}">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">WABA ID</label>
              <input id="sw-wo-waba" type="text" class="form-control font-monospace" value="${this.escHtml(item.config?.waba_id ?? '')}">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">
                App Secret <span class="fw-normal text-muted small">(firma del webhook — dejar vacío para no cambiar)</span>
              </label>
              <input id="sw-wo-app-secret" type="password" class="form-control font-monospace">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">Verify Token</label>
              <input id="sw-wo-verify-token" type="text" class="form-control font-monospace" value="${this.escHtml(item.config?.verify_token ?? '')}">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">Versión de la API</label>
              <input id="sw-wo-api-version" type="text" class="form-control font-monospace" value="${this.escHtml(item.config?.api_version ?? 'v21.0')}">
            </div>
            ` : ''}
            ${isIa ? this.camposIaHtml(item.config) : ''}
            ${isCorreo ? this.camposCorreoHtml(item.config) : ''}
            <div class="form-check form-switch mt-2">
              <input class="form-check-input" type="checkbox" id="sw-active" ${item.active ? 'checked' : ''}>
              <label class="form-check-label" for="sw-active">Integración activa</label>
            </div>
          </div>
        `,
        didOpen: () => { if (isIa) this.marcarCamposIa(driver); },
        preConfirm: () => {
          const name = document.getElementById('sw-name').value.trim();
          if (!name) { Swal.showValidationMessage('El nombre es requerido'); return false; }
          const iaConfig = isIa ? this.leerCamposIa() : null;
          if (driver === 'openai_compatible' && !iaConfig.endpoint) {
            Swal.showValidationMessage('Este proveedor necesita la URL del servicio'); return false;
          }
          const correoConfig = isCorreo ? this.leerCamposCorreo() : null;
          if (correoConfig && !correoConfig.host) {
            Swal.showValidationMessage('Indica el servidor de correo (host)'); return false;
          }
          return {
            iaConfig,
            correoConfig,
            name,
            key:          document.getElementById('sw-key').value,
            active:       document.getElementById('sw-active').checked,
            endpoint:     document.getElementById('sw-endpoint')?.value ?? '',
            instance:     document.getElementById('sw-instance')?.value ?? '',
            appId:        document.getElementById('sw-app-id')?.value ?? '',
            appSecret:    document.getElementById('sw-app-secret')?.value ?? '',
            woPhone:       document.getElementById('sw-wo-phone')?.value ?? '',
            woWaba:        document.getElementById('sw-wo-waba')?.value ?? '',
            woAppSecret:   document.getElementById('sw-wo-app-secret')?.value ?? '',
            woVerifyToken: document.getElementById('sw-wo-verify-token')?.value ?? '',
            woApiVersion:  document.getElementById('sw-wo-api-version')?.value ?? '',
          };
        },
      }).then(async result => {
        if (!result.isConfirmed) return;
        const { name, key, active, endpoint, instance, appId, appSecret, iaConfig, correoConfig,
                woPhone, woWaba, woAppSecret, woVerifyToken, woApiVersion } = result.value;
        try {
          const payload = {
            name,
            active,
            ...(key ? { key } : {}),
            ...(isEvo ? { config: { endpoint, instance } } : {}),
            ...(isMeta ? { config: { ...item.config, app_id: appId, ...(appSecret ? { app_secret: appSecret } : {}) } } : {}),
            ...(isWo ? { config: {
              ...item.config,
              phone_number_id: woPhone,
              waba_id: woWaba,
              verify_token: woVerifyToken,
              api_version: woApiVersion || 'v21.0',
              ...(woAppSecret ? { app_secret: woAppSecret } : {}),
            } } : {}),
            ...(iaConfig ? { config: { ...(item.config ?? {}), ...iaConfig } } : {}),
            ...(correoConfig ? { config: { ...(item.config ?? {}), ...correoConfig } } : {}),
          };
          const res = await axios.put(`/api/hub/integrations/${item.id}`, payload);
          this.toast('success', 'Integración actualizada');
          this.mostrarValidacion(name, res.data.validacion);
          if (res.data.aviso) this.toast('warning', res.data.aviso, 10000);
          await this.load();
        } catch (e) {
          this.toast('danger', e.response?.data?.error ?? 'Error al guardar');
        }
      });
    },

    // ── Rotate key ────────────────────────────────────────────────────────────

    openRotate(item) {
      Swal.fire({
        title: 'Rotar API Key',
        width: 440,
        showCancelButton: true,
        confirmButtonText: 'Rotar key',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#fd7e14',
        html: `
          <div class="text-start">
            <div class="alert alert-warning d-flex align-items-center gap-2 py-2 mb-3">
              <i class="bi bi-exclamation-triangle-fill"></i>
              <small>La key anterior quedará invalidada inmediatamente.</small>
            </div>
            <p class="mb-3 text-muted small">Integración: <strong class="text-dark">${this.escHtml(item.name)}</strong></p>
            <label class="form-label fw-semibold">Nueva API Key <span class="text-danger">*</span></label>
            <input id="sw-newkey" type="password" class="form-control font-monospace" placeholder="sk-…">
          </div>
        `,
        preConfirm: () => {
          const key = document.getElementById('sw-newkey').value.trim();
          if (!key) { Swal.showValidationMessage('Ingresa la nueva key'); return false; }
          return key;
        },
      }).then(async result => {
        if (!result.isConfirmed) return;
        try {
          const res = await axios.post(`/api/hub/integrations/${item.id}/rotate`, { new_key: result.value });
          this.toast('success', res.data.message ?? 'Key rotada correctamente');
          this.mostrarValidacion(item.name, res.data.validacion);
          await this.load();
        } catch (e) {
          this.toast('danger', e.response?.data?.error ?? 'Error al rotar');
        }
      });
    },

    // ── Validate ──────────────────────────────────────────────────────────────

    async validateItem(item) {
      this.validating = { ...this.validating, [item.id]: true };
      try {
        const res = await axios.post(`/api/hub/integrations/${item.id}/validate`);
        this.mostrarValidacion(item.name, res.data);
        const idx = this.integrations.findIndex(i => i.id === item.id);
        if (idx !== -1) {
          this.integrations.splice(idx, 1, {
            ...this.integrations[idx],
            last_validation_status: res.data.status,
            last_validation_message: res.data.message,
            last_validated_at: new Date().toISOString(),
          });
        }
      } catch {
        this.toast('danger', 'Error al validar');
      } finally {
        this.validating = { ...this.validating, [item.id]: false };
      }
    },

    // ── Set default ───────────────────────────────────────────────────────────

    async setDefault(item) {
      try {
        await axios.post(`/api/hub/integrations/${item.id}/set-default`);
        this.toast('success', 'Marcada como principal');
        await this.load();
      } catch { this.toast('danger', 'Error'); }
    },

    // ── Delete ────────────────────────────────────────────────────────────────

    confirmDelete(item) {
      if (item.en_uso && item.en_uso.length) {
        Swal.fire({
          title: 'Esta integración está en uso',
          icon: 'info',
          html: `<div class="text-start">La usan:<ul class="mt-2">${item.en_uso.map(u => `<li>${this.escHtml(u)}</li>`).join('')}</ul>
                 Asígnales otra integración en <strong>Módulos IA</strong> (y en /ia/configuracion para el chat) antes de eliminarla.</div>`,
          confirmButtonText: 'Entendido',
        });
        return;
      }
      Swal.fire({
        title: '¿Eliminar integración?',
        html: `¿Eliminar <strong>${this.escHtml(item.name)}</strong>?<br><small class="text-muted">Esta acción no se puede deshacer.</small>`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#dc3545',
        focusCancel: true,
      }).then(async result => {
        if (!result.isConfirmed) return;
        try {
          await axios.delete(`/api/hub/integrations/${item.id}`);
          this.toast('success', 'Integración eliminada');
          await this.load();
        } catch (e) {
          this.toast('danger', e.response?.data?.error ?? 'Error');
        }
      });
    },

    // ── Logs ──────────────────────────────────────────────────────────────────

    async openLogs(item) {
      Swal.fire({
        title: `Historial — ${item.name}`,
        width: 540,
        showConfirmButton: false,
        showCloseButton: true,
        html: `<div class="text-center py-3"><div class="spinner-border text-primary"></div></div>`,
      });

      try {
        const res  = await axios.get(`/api/hub/integrations/${item.id}/logs`);
        const logs = res.data.data ?? [];

        if (!logs.length) {
          Swal.update({
            html: `<div class="text-center py-4 text-muted">
              <i class="bi bi-journal-x d-block mb-2" style="font-size:2rem"></i>
              Sin registros en el historial
            </div>`,
          });
          return;
        }

        const rows = logs.map(log => `
          <div class="log-item">
            <div class="log-dot ${this.logDotClass(log.event_type)}">
              <i class="${this.logIcon(log.event_type)}"></i>
            </div>
            <div class="log-content">
              <div class="log-label">${this.escHtml(this.logLabel(log.event_type))}</div>
              <div class="log-meta text-muted">
                <i class="bi bi-person-circle me-1"></i>${this.escHtml(log.actor ?? '—')}
                <span class="mx-2">·</span>
                <i class="bi bi-clock me-1"></i>${this.escHtml(this.formatDate(log.created_at))}
              </div>
            </div>
          </div>
        `).join('');

        Swal.update({ html: `<div class="log-timeline text-start">${rows}</div>` });
      } catch {
        Swal.update({ html: `<div class="text-danger text-center py-3">Error al cargar el historial</div>` });
      }
    },

    // ── Proveedores (catálogo) ────────────────────────────────────────────────

    async openProvidersTab() {
      this.tab = 'proveedores';
      await this.loadProviderCatalog();
    },

    async loadProviderCatalog() {
      this.providersLoading = true;
      try {
        const res = await axios.get('/api/hub/provider-catalog');
        this.providerCatalog = res.data.data ?? [];
        this.drivers = res.data.drivers ?? {};
        this.servicios = res.data.servicios ?? this.servicios;
      } catch (e) {
        this.toast('danger', e.response?.data?.error ?? 'Error al cargar proveedores');
      } finally {
        this.providersLoading = false;
      }
    },

    async openProviderForm(p = null) {
      const editing = !!p;
      const v = (x) => this.escHtml(x ?? '');
      if (!Object.keys(this.drivers).length) await this.loadProviderCatalog();
      const servicioOptions = Object.entries(this.servicios)
        .map(([k, label]) => `<option value="${k}" ${p?.servicio === k ? 'selected' : ''}>${this.escHtml(label)}</option>`)
        .join('');
      const driverOptions = Object.entries(this.drivers)
        .map(([k, label]) => `<option value="${k}" ${p?.driver === k ? 'selected' : ''}>${this.escHtml(label)}</option>`)
        .join('');
      Swal.fire({
        title: editing ? 'Editar proveedor' : 'Nuevo proveedor',
        width: 480,
        showCancelButton: true,
        confirmButtonText: editing ? 'Guardar' : 'Crear proveedor',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#0d6efd',
        html: `
          <div class="text-start">
            <div class="mb-3">
              <label class="form-label fw-semibold">Nombre <span class="text-danger">*</span></label>
              <input id="pv-name" type="text" class="form-control" value="${v(p?.name)}" placeholder="Ej: ElevenLabs">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">Identificador <span class="text-danger">*</span></label>
              <input id="pv-slug" type="text" class="form-control font-monospace" value="${v(p?.slug)}" ${editing ? 'disabled' : ''} placeholder="elevenlabs">
              <div class="form-text">Minúsculas, números y guion bajo. No se puede cambiar después.</div>
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">Tipo <span class="text-danger">*</span></label>
              <select id="pv-type" class="form-select">
                <option value="ia" ${p?.type === 'ia' ? 'selected' : ''}>IA</option>
                <option value="servicios" ${(p?.type ?? 'servicios') === 'servicios' ? 'selected' : ''}>Servicios</option>
              </select>
            </div>
            <div id="pv-ia-wrap" class="mb-3 p-2 border rounded" style="display:none">
              <label class="form-label fw-semibold">Protocolo de IA <span class="text-danger">*</span></label>
              <select id="pv-driver" class="form-select">
                <option value="">— Seleccionar —</option>
                ${driverOptions}
              </select>
              <div class="form-text mb-2">Cómo se habla con este proveedor. Ollama, DeepSeek o Groq usan «Compatible con OpenAI».</div>
              <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="pv-img" ${p?.soporta_imagenes ? 'checked' : ''}>
                <label class="form-check-label" for="pv-img">Puede leer imágenes</label>
              </div>
              <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="pv-pdf" ${p?.soporta_pdf ? 'checked' : ''}>
                <label class="form-check-label" for="pv-pdf">Puede leer PDF</label>
              </div>
            </div>
            <div id="pv-serv-wrap" class="mb-3 p-2 border rounded" style="display:none">
              <label class="form-label fw-semibold">Servicio que da</label>
              <select id="pv-servicio" class="form-select">
                <option value="">— Otro —</option>
                ${servicioOptions}
              </select>
              <div class="form-text">Sus integraciones aparecerán para elegir en «Módulos de servicios».</div>
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">Descripción</label>
              <input id="pv-desc" type="text" class="form-control" value="${v(p?.description)}">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">URL de documentación / llaves</label>
              <input id="pv-docs" type="text" class="form-control" value="${v(p?.docs_url)}" placeholder="https://…">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">Formato de la llave</label>
              <input id="pv-fmt" type="text" class="form-control" value="${v(p?.key_format)}" placeholder="sk-…">
            </div>
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" id="pv-active" ${(p?.active ?? true) ? 'checked' : ''}>
              <label class="form-check-label" for="pv-active">Proveedor activo</label>
            </div>
          </div>
        `,
        didOpen: () => {
          const type = document.getElementById('pv-type');
          const wrap = document.getElementById('pv-ia-wrap');
          const serv = document.getElementById('pv-serv-wrap');
          const toggle = () => {
            wrap.style.display = type.value === 'ia' ? 'block' : 'none';
            serv.style.display = type.value === 'servicios' ? 'block' : 'none';
          };
          type.addEventListener('change', toggle);
          toggle();
        },
        preConfirm: () => {
          const name = document.getElementById('pv-name').value.trim();
          const slug = document.getElementById('pv-slug').value.trim();
          const type = document.getElementById('pv-type').value;
          const driver = document.getElementById('pv-driver').value;
          if (!name) { Swal.showValidationMessage('El nombre es requerido'); return false; }
          if (type === 'ia' && !driver) { Swal.showValidationMessage('Elige el protocolo de IA'); return false; }
          if (!editing && !/^[a-z0-9_]+$/.test(slug)) {
            Swal.showValidationMessage('Identificador inválido (minúsculas, números y guion bajo)');
            return false;
          }
          return {
            name,
            ...(editing ? {} : { slug }),
            type,
            driver: type === 'ia' ? driver : null,
            servicio: type === 'servicios' ? (document.getElementById('pv-servicio').value || null) : null,
            soporta_imagenes: type === 'ia' && document.getElementById('pv-img').checked,
            soporta_pdf: type === 'ia' && document.getElementById('pv-pdf').checked,
            description: document.getElementById('pv-desc').value.trim(),
            docs_url: document.getElementById('pv-docs').value.trim(),
            key_format: document.getElementById('pv-fmt').value.trim(),
            active: document.getElementById('pv-active').checked,
          };
        },
      }).then(async result => {
        if (!result.isConfirmed) return;
        try {
          if (editing) await axios.put(`/api/hub/provider-catalog/${p.id}`, result.value);
          else await axios.post('/api/hub/provider-catalog', result.value);
          this.toast('success', editing ? 'Proveedor actualizado' : 'Proveedor creado');
          await Promise.all([this.loadProviderCatalog(), this.load()]);
        } catch (e) {
          this.toast('danger', e.response?.data?.error ?? 'Error al guardar');
        }
      });
    },

    async deleteProvider(p) {
      const r = await Swal.fire({
        title: `¿Eliminar "${p.name}"?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Eliminar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#dc3545',
      });
      if (!r.isConfirmed) return;
      try {
        await axios.delete(`/api/hub/provider-catalog/${p.id}`);
        this.toast('success', 'Proveedor eliminado');
        await Promise.all([this.loadProviderCatalog(), this.load()]);
      } catch (e) {
        this.toast('danger', e.response?.data?.error ?? 'Error al eliminar');
      }
    },

    // ── Módulos IA ────────────────────────────────────────────────────────────

    async openIaTab() {
      this.tab = 'ia';
      await this.loadIaModulos();
    },

    async loadIaModulos() {
      this.iaLoading = true;
      try {
        const res = await axios.get('/api/hub/ia-modulos');
        const d = res.data.data ?? {};
        this.iaIntegraciones = d.integraciones ?? [];
        this.iaModulos = (d.modulos ?? []).map(m => ({
          ...m, _origInt: m.api_integration_id, _origModelo: m.modelo,
        }));
        this.iaGenerales = Object.fromEntries((d.generales ?? []).map(g => [g.grupo, {
          ...g, _origInt: g.api_integration_id, _origModelo: g.modelo,
        }]));
      } catch (e) {
        this.toast('danger', e.response?.data?.error ?? 'Error al cargar los módulos de IA');
      } finally {
        this.iaLoading = false;
      }
    },

    // Tras guardar una IA general: refresca lo que usa cada función sin pisar lo que se esté editando en otras filas
    async refrescarIaEfectivos() {
      try {
        const res = await axios.get('/api/hub/ia-modulos');
        const porClave = Object.fromEntries((res.data.data?.modulos ?? []).map(m => [m.clave, m]));
        this.iaModulos.forEach(m => {
          const s = porClave[m.clave];
          if (!s) return;
          // El servidor pudo quitar un modelo propio (cambió el proveedor de la general)
          if (!this.iaCambiado(m)) { m.api_integration_id = s.api_integration_id; m.modelo = s.modelo; }
          m._origInt = s.api_integration_id;
          m._origModelo = s.modelo;
          m.efectivo = s.efectivo;
        });
      } catch (e) {
        // La pantalla sigue usable; el estado se corrige al recargar la pestaña
      }
    },

    iaIntegracion(id) {
      return this.iaIntegraciones.find(i => i.id === id) ?? null;
    },

    // Lista de 0 o 1 elemento para pintar la fila general con v-for
    iaGeneralDe(grupo) {
      return this.iaGenerales[grupo] ? [this.iaGenerales[grupo]] : [];
    },

    iaGeneralGuardada(grupo) {
      return !!this.iaGenerales[grupo]?._origInt;
    },

    iaOpcionGeneral(m) {
      const g = this.iaGenerales[m.grupo];
      const integ = g?._origInt ? this.iaIntegracion(g._origInt) : null;
      if (!integ && m.respaldo) return `— Ahorro por defecto (${m.modelos?.[0] ?? 'Claude'}) —`;
      return integ ? `Usar la general (${integ.nombre})` : '— Usar la general (no hay: sin IA) —';
    },

    iaPlaceholderModelo(m) {
      if (m.api_integration_id) return 'modelo';
      if (!this.iaGeneralGuardada(m.grupo)) return '';
      return m.modelos ? `Por defecto: ${m.modelos[0]}` : `De la general: ${this.iaGenerales[m.grupo]._origModelo}`;
    },

    iaTieneAlgo(m) {
      return !!(m._origInt || m._origModelo || this.iaGeneralGuardada(m.grupo));
    },

    onIaIntegracionChange(m) {
      const integ = this.iaIntegracion(m.api_integration_id);
      if (!integ) { m.modelo = null; return; }
      // Al cambiar de proveedor el modelo anterior ya no aplica: proponer el primero sugerido
      const sugeridos = this.iaModelosSugeridos(m);
      if (!m.modelo || !sugeridos.includes(m.modelo)) {
        m.modelo = sugeridos[0] ?? '';
      }
    },

    iaCambiado(m) {
      return m.api_integration_id !== m._origInt || (m.modelo ?? null) !== (m._origModelo ?? null);
    },

    iaModelosSugeridos(m) {
      // Una función que usa la general sugiere los modelos de la integración general
      return m.modelos ?? this.iaIntegracion(m.api_integration_id ?? this.iaGenerales[m.grupo]?._origInt)?.modelos ?? [];
    },

    // Estado de lo GUARDADO: lo que el servidor resolvió que usa la función (propia o general)
    iaEstado(m) {
      const e = m.efectivo ?? {};
      if (m.por_hija) {
        if (!m.hija) return { txt: 'Sin IA hija · apagada', cls: 'bg-light text-muted' };
        if (e.problema) return { txt: 'No puede usar la IA', cls: 'bg-danger-subtle text-danger', detalle: e.problema, detalleCls: 'text-danger' };
        if (!m.listo) return { txt: 'Asignada · el módulo aún no la usa', cls: 'bg-warning-subtle text-warning' };
        return { txt: 'Activa', cls: 'bg-success-subtle text-success' };
      }
      if (e.problema) {
        if (!m._origInt && !m._origModelo && !this.iaGeneralGuardada(m.grupo)) {
          return { txt: 'Sin asignar · IA apagada', cls: 'bg-light text-muted' };
        }
        return { txt: 'No puede usar la IA', cls: 'bg-danger-subtle text-danger', detalle: e.problema, detalleCls: 'text-danger' };
      }
      // Supervisor del Circuito (#1076): sin asignación no se apaga, sigue con su modelo de ahorro
      if (e.origen === 'por_defecto') {
        return e.aviso
          ? { txt: 'Lo asignado no sirve · usa el de ahorro', cls: 'bg-warning-subtle text-warning', detalle: `${e.aviso} Mientras: ${e.modelo}`, detalleCls: 'text-warning' }
          : { txt: 'Activa · ahorro por defecto', cls: 'bg-info-subtle text-info', detalle: `Llave de Anthropic del Hub · ${e.modelo}` };
      }
      const integ = this.iaIntegracion(e.api_integration_id);
      const detalle = `${integ?.nombre ?? 'Integración'} · ${e.modelo}`;
      if (integ?.estado_validacion === 'invalid') {
        return { txt: 'La llave tiene un problema', cls: 'bg-danger-subtle text-danger', tip: integ.mensaje_validacion ?? '', detalle };
      }
      if (!m.listo) return { txt: 'Asignada · el módulo aún no la usa', cls: 'bg-warning-subtle text-warning', detalle };
      if (e.origen === 'general') {
        return { txt: m._origModelo ? 'Activa · general con modelo propio' : 'Activa · usa la general', cls: 'bg-success-subtle text-success', detalle };
      }
      return { txt: 'Activa · propia', cls: 'bg-success-subtle text-success', detalle };
    },

    iaEstadoGeneral(g) {
      if (!g._origInt) return { txt: 'Sin IA general', cls: 'bg-light text-muted' };
      const integ = this.iaIntegracion(g._origInt);
      if (!integ) return { txt: 'La integración se borró', cls: 'bg-danger-subtle text-danger' };
      if (!integ.activa || (integ.requiere_llave && !integ.tiene_llave)) return { txt: 'Integración inactiva o sin llave', cls: 'bg-danger-subtle text-danger' };
      if (integ.estado_validacion === 'invalid') {
        return { txt: 'La llave tiene un problema', cls: 'bg-danger-subtle text-danger', tip: integ.mensaje_validacion ?? '' };
      }
      const usan = (this.iaModulosPorGrupo[g.grupo] ?? []).filter(m => m.efectivo?.origen === 'general').length;
      return { txt: usan === 1 ? 'Activa · la usa 1 función' : `Activa · la usan ${usan} funciones`, cls: 'bg-success-subtle text-success' };
    },

    async probarIaGeneral(g) {
      const k = 'general:' + g.slug;
      this.iaProbando = { ...this.iaProbando, [k]: true };
      try {
        const res = await axios.post(`/api/hub/ia-modulos/general/${g.slug}/probar`);
        this.iaPrueba = { ...this.iaPrueba, [k]: res.data.data };
      } catch (e) {
        this.iaPrueba = { ...this.iaPrueba, [k]: { ok: false, mensaje: e.response?.data?.error ?? 'No se pudo probar' } };
      } finally {
        this.iaProbando = { ...this.iaProbando, [k]: false };
      }
    },

    async saveIaGeneral(g) {
      if (g.api_integration_id && !g.modelo) {
        this.toast('warning', 'Indica el modelo a usar');
        return;
      }
      const k = 'general:' + g.slug;
      this.iaGuardando = { ...this.iaGuardando, [k]: true };
      try {
        const res = await axios.put(`/api/hub/ia-modulos/general/${g.slug}`, {
          api_integration_id: g.api_integration_id,
          modelo: g.api_integration_id ? g.modelo : null,
        });
        g._origInt = g.api_integration_id;
        g._origModelo = g.api_integration_id ? g.modelo : null;
        if (!g.api_integration_id) g.modelo = null;
        this.iaPrueba = { ...this.iaPrueba, [k]: null };
        this.toast('success', res.data.message ?? 'Guardado');
        (res.data.avisos ?? []).forEach(a => this.toast('warning', a, 12000));
        await this.refrescarIaEfectivos();
      } catch (e) {
        this.toast('danger', e.response?.data?.error ?? 'Error al guardar');
      } finally {
        this.iaGuardando = { ...this.iaGuardando, [k]: false };
      }
    },

    async probarIaModulo(m) {
      this.iaProbando = { ...this.iaProbando, [m.clave]: true };
      try {
        const res = await axios.post(`/api/hub/ia-modulos/${m.clave}/probar`);
        this.iaPrueba = { ...this.iaPrueba, [m.clave]: res.data.data };
      } catch (e) {
        this.iaPrueba = { ...this.iaPrueba, [m.clave]: { ok: false, mensaje: e.response?.data?.error ?? 'No se pudo probar' } };
      } finally {
        this.iaProbando = { ...this.iaProbando, [m.clave]: false };
      }
    },

    async saveIaModulo(m) {
      if (m.api_integration_id && !m.modelo) {
        this.toast('warning', 'Indica el modelo a usar');
        return;
      }
      if (!m.api_integration_id && m.modelo && !this.iaGeneralGuardada(m.grupo)) {
        this.toast('warning', `Para dejar solo el modelo propio, primero elige la IA general de «${m.grupo}»`);
        return;
      }
      this.iaGuardando = { ...this.iaGuardando, [m.clave]: true };
      try {
        const res = await axios.put(`/api/hub/ia-modulos/${m.clave}`, {
          api_integration_id: m.api_integration_id,
          modelo: m.modelo || null,
        });
        m._origInt = m.api_integration_id;
        m._origModelo = m.modelo || null;
        if (!m.modelo) m.modelo = null;
        m.efectivo = res.data.data?.efectivo ?? m.efectivo;
        this.iaPrueba = { ...this.iaPrueba, [m.clave]: null };
        this.toast('success', `${m.nombre}: ${res.data.message ?? 'Guardado'}`);
      } catch (e) {
        this.toast('danger', e.response?.data?.error ?? 'Error al guardar');
      } finally {
        this.iaGuardando = { ...this.iaGuardando, [m.clave]: false };
      }
    },

    // ── Módulos de servicios ──────────────────────────────────────────────────

    async openServiciosTab() {
      this.tab = 'servicios';
      await this.loadServicios();
    },

    async loadServicios() {
      this.servLoading = true;
      try {
        const res = await axios.get('/api/hub/servicios-modulos');
        const d = res.data.data ?? {};
        this.servicios = d.servicios ?? {};
        this.servLineas = d.lineas ?? [];
        this.servIntegraciones = d.integraciones ?? [];
        this.servModulos = (d.modulos ?? []).map(m => ({ ...m, _orig: m.destino_id }));
      } catch (e) {
        this.toast('danger', e.response?.data?.error ?? 'Error al cargar los módulos de servicios');
      } finally {
        this.servLoading = false;
      }
    },

    servIntegracionesDe(servicio) {
      return this.servIntegraciones.filter(i => i.servicio === servicio);
    },

    servIcono(servicio) {
      return { whatsapp: 'bi-whatsapp', correo: 'bi-envelope', mapas: 'bi-geo-alt', imagenes_stock: 'bi-film', redes_sociales: 'bi-share' }[servicio] ?? 'bi-plug';
    },

    servCambiado(m) {
      return (m.destino_id ?? null) !== (m._orig ?? null);
    },

    servEstado(m) {
      if (!m._orig) return { txt: 'Como siempre', cls: 'bg-light text-muted', tip: m.como_siempre };
      if (m.servicio === 'whatsapp') {
        const l = this.servLineas.find(x => x.id === m._orig);
        if (!l) return { txt: 'La línea asignada se borró: usa lo de siempre', cls: 'bg-danger-subtle text-danger' };
        if (!l.activa) return { txt: 'Línea inactiva: usa lo de siempre', cls: 'bg-danger-subtle text-danger' };
        const aviso = l.proveedor === 'meta'
          ? 'Línea oficial: Meta no deja escribir primero; este aviso solo sale si el cliente escribió en las últimas 24 horas.'
          : (l.estado && l.estado !== 'connected' ? `La línea no está conectada (${l.estado}).` : null);
        return { txt: `Línea ${l.nombre}`, cls: 'bg-success-subtle text-success', aviso };
      }
      const i = this.servIntegraciones.find(x => x.id === m._orig);
      if (!i) return { txt: 'La integración asignada se borró: usa lo de siempre', cls: 'bg-danger-subtle text-danger' };
      if (!i.activa) return { txt: 'Integración inactiva: usa lo de siempre', cls: 'bg-danger-subtle text-danger' };
      if (i.estado_validacion === 'invalid') {
        return { txt: i.nombre, cls: 'bg-danger-subtle text-danger', aviso: i.mensaje_validacion || 'La última prueba de esta integración falló.' };
      }
      return { txt: i.nombre, cls: 'bg-success-subtle text-success' };
    },

    async saveServicio(m) {
      this.servGuardando = { ...this.servGuardando, [m.clave]: true };
      try {
        await axios.put(`/api/hub/servicios-modulos/${m.clave}`, { destino_id: m.destino_id ?? null });
        m._orig = m.destino_id ?? null;
        this.servPrueba = { ...this.servPrueba, [m.clave]: null };
        this.toast('success', m.destino_id ? `${m.nombre}: guardado` : `${m.nombre}: vuelve a lo de siempre`);
      } catch (e) {
        this.toast('danger', e.response?.data?.error ?? e.response?.data?.message ?? 'Error al guardar');
      } finally {
        this.servGuardando = { ...this.servGuardando, [m.clave]: false };
      }
    },

    async probarServicio(m) {
      this.servProbando = { ...this.servProbando, [m.clave]: true };
      try {
        const res = await axios.post(`/api/hub/servicios-modulos/${m.clave}/probar`);
        this.servPrueba = { ...this.servPrueba, [m.clave]: res.data.data };
      } catch (e) {
        this.servPrueba = { ...this.servPrueba, [m.clave]: { ok: false, mensaje: e.response?.data?.error ?? 'No se pudo probar' } };
      } finally {
        this.servProbando = { ...this.servProbando, [m.clave]: false };
      }
    },

    // Campos de una cuenta de correo (SMTP)
    camposCorreoHtml(config = {}) {
      const c = config ?? {};
      const cifrado = c.encryption ?? 'tls';
      return `
        <div class="form-text mb-2">La «API Key» de arriba es la <b>contraseña</b> de la cuenta de correo.</div>
        <div class="row g-2 mb-2">
          <div class="col-8">
            <label class="form-label fw-semibold">Servidor (host) <span class="text-danger">*</span></label>
            <input id="sw-mail-host" type="text" class="form-control" value="${this.escHtml(c.host ?? '')}" placeholder="smtp.gmail.com">
          </div>
          <div class="col-4">
            <label class="form-label fw-semibold">Puerto</label>
            <input id="sw-mail-port" type="number" class="form-control" value="${this.escHtml(c.port ?? 587)}">
          </div>
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold">Cifrado</label>
          <select id="sw-mail-enc" class="form-select">
            <option value="tls" ${cifrado === 'tls' ? 'selected' : ''}>TLS (puerto 587)</option>
            <option value="ssl" ${cifrado === 'ssl' ? 'selected' : ''}>SSL (puerto 465)</option>
            <option value="ninguno" ${cifrado === 'ninguno' ? 'selected' : ''}>Ninguno</option>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold">Usuario</label>
          <input id="sw-mail-user" type="text" class="form-control" value="${this.escHtml(c.username ?? '')}" placeholder="avisos@meganet.mx">
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label fw-semibold">Remitente (correo)</label>
            <input id="sw-mail-from" type="email" class="form-control" value="${this.escHtml(c.from_address ?? '')}" placeholder="avisos@meganet.mx">
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold">Remitente (nombre)</label>
            <input id="sw-mail-from-name" type="text" class="form-control" value="${this.escHtml(c.from_name ?? '')}" placeholder="Meganet">
          </div>
        </div>`;
    },

    leerCamposCorreo() {
      const val = id => document.getElementById(id)?.value.trim() ?? '';
      return {
        host: val('sw-mail-host'),
        port: parseInt(val('sw-mail-port') || '587', 10),
        encryption: val('sw-mail-enc') || 'tls',
        username: val('sw-mail-user') || null,
        from_address: val('sw-mail-from') || null,
        from_name: val('sw-mail-from-name') || null,
      };
    },

    // ── Helpers ───────────────────────────────────────────────────────────────

    can(permission) {
      return window.__permissions?.includes(permission) ?? true;
    },

    toast(type, message, timeOut = null) {
      const fnMap = { success: 'success', danger: 'error', warning: 'warning', info: 'info' };
      window.toastr[fnMap[type] ?? 'info'](message, '', timeOut ? { ...TOAST_OPTS, timeOut } : TOAST_OPTS);
    },

    // Resultado de probar la llave al guardarla / rotarla / validarla
    mostrarValidacion(nombre, v) {
      if (!v) return;
      if (v.success) this.toast('success', `${nombre}: ${v.message === 'OK' ? 'llave válida' : v.message}`, 6000);
      else this.toast('warning', `${nombre}: ${v.message}`, 12000);
    },

    // Campos de una integración de IA: URL del servicio y modelo de prueba
    camposIaHtml(config = {}) {
      return `
        <div class="mb-3">
          <label class="form-label fw-semibold">URL del servicio <span id="sw-ia-req" class="text-danger" style="display:none">*</span></label>
          <input id="sw-ia-endpoint" type="text" class="form-control" value="${this.escHtml(config?.endpoint ?? '')}" placeholder="http://servidor:11434/v1/chat/completions">
          <div id="sw-ia-help" class="form-text">Déjala vacía para usar la URL oficial del proveedor.</div>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Modelo para probar la llave <span class="fw-normal text-muted small">(opcional)</span></label>
          <input id="sw-ia-modelo" type="text" class="form-control font-monospace" value="${this.escHtml(config?.modelo_prueba ?? '')}" placeholder="se elige uno automáticamente">
        </div>`;
    },

    marcarCamposIa(driver) {
      const compatible = driver === 'openai_compatible';
      const req = document.getElementById('sw-ia-req');
      const help = document.getElementById('sw-ia-help');
      if (req) req.style.display = compatible ? 'inline' : 'none';
      if (help) help.textContent = compatible
        ? 'Obligatoria: la dirección del servidor compatible con OpenAI (Ollama, DeepSeek, Groq…). Si no pide llave, deja la llave vacía.'
        : 'Déjala vacía para usar la URL oficial del proveedor.';
    },

    leerCamposIa() {
      const endpoint = document.getElementById('sw-ia-endpoint')?.value.trim() ?? '';
      const modelo = document.getElementById('sw-ia-modelo')?.value.trim() ?? '';
      return { endpoint: endpoint || null, modelo_prueba: modelo || null };
    },

    escHtml(str) {
      return String(str ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    },

    providerColor(id) {
      const map = {
        anthropic: '#7c3aed', 'anthropic-legacy': '#9e6fd0',
        openai: '#10a37f', evolution: '#25d366',
        pexels: '#05a081', 'google-maps': '#4285f4', google_maps: '#4285f4',
        meta: '#0866ff', 'whatsapp-oficial': '#128c7e', smtp: '#6f42c1',
      };
      return map[id] ?? '#6c757d';
    },

    providerIcon(id) {
      const map = {
        anthropic: 'bi bi-robot', 'anthropic-legacy': 'bi bi-robot',
        openai: 'bi bi-stars', evolution: 'bi bi-whatsapp',
        pexels: 'bi bi-images', 'google-maps': 'bi bi-geo-alt-fill', google_maps: 'bi bi-geo-alt-fill',
        meta: 'bi bi-facebook', 'whatsapp-oficial': 'bi bi-patch-check-fill', smtp: 'bi bi-envelope-at',
      };
      return map[id] ?? 'bi bi-plugin';
    },

    providerName(id) {
      return this.providers.find(p => p.id === id)?.name ?? id;
    },

    providerCardClass(provider) {
      const items = this.integrationsFor(provider.id);
      if (!items.length) return 'provider-card--empty';
      const hasValid   = items.some(i => i.last_validation_status === 'valid' && i.active);
      const hasInvalid = items.some(i => i.last_validation_status === 'invalid');
      if (hasInvalid) return 'provider-card--warn';
      if (hasValid)   return 'provider-card--ok';
      return 'provider-card--unchecked';
    },

    statusDotClass(item) {
      if (!item.active) return 'dot-inactive';
      if (!item.has_key) return 'dot-nokey';
      if (item.last_validation_status === 'valid') return 'dot-valid';
      if (item.last_validation_status === 'invalid') return 'dot-invalid';
      return 'dot-pending';
    },

    statusBadgeClass(item) {
      if (!item.has_key) return 'bg-secondary-subtle text-secondary';
      if (item.last_validation_status === 'valid') return 'bg-success-subtle text-success';
      if (item.last_validation_status === 'invalid') return 'bg-danger-subtle text-danger';
      return 'bg-warning-subtle text-warning';
    },

    statusBadgeIcon(item) {
      if (!item.has_key) return 'bi bi-key-fill';
      if (item.last_validation_status === 'valid') return 'bi bi-check-circle-fill';
      if (item.last_validation_status === 'invalid') return 'bi bi-x-circle-fill';
      return 'bi bi-question-circle';
    },

    statusLabel(item) {
      if (!item.has_key) return 'Sin key';
      if (item.last_validation_status === 'valid') return 'Válida';
      if (item.last_validation_status === 'invalid') return 'Inválida';
      return 'Sin verificar';
    },

    logDotClass(type) {
      if (type.includes('fail') || type.includes('invalid')) return 'log-dot--danger';
      if (type.includes('delet')) return 'log-dot--warning';
      if (type.includes('rotat')) return 'log-dot--info';
      return 'log-dot--success';
    },

    logIcon(type) {
      if (type.includes('fail') || type.includes('invalid')) return 'bi bi-x-circle';
      if (type.includes('rotat')) return 'bi bi-arrow-repeat';
      if (type.includes('delet')) return 'bi bi-trash3';
      if (type.includes('valid')) return 'bi bi-check-circle';
      return 'bi bi-info-circle';
    },

    logLabel(eventType) {
      const map = {
        key_created: 'Key creada',
        key_updated: 'Key actualizada',
        key_rotated: 'Key rotada',
        key_deleted: 'Key eliminada',
        validated: 'Validación exitosa',
        validation_failed: 'Validación fallida',
        set_as_default: 'Marcada como principal',
        key_migrated_from_legacy: 'Migrada desde configuración anterior',
      };
      return map[eventType] ?? eventType;
    },

    timeAgo(iso) {
      const mins = Math.floor((Date.now() - new Date(iso).getTime()) / 60000);
      if (mins < 1)  return 'hace un momento';
      if (mins < 60) return `hace ${mins}m`;
      const hrs = Math.floor(mins / 60);
      if (hrs < 24)  return `hace ${hrs}h`;
      return `hace ${Math.floor(hrs / 24)}d`;
    },

    formatDate(iso) {
      return new Date(iso).toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' });
    },
  },
};
</script>

<style scoped>
/* Fila de la IA general de cada módulo en "Módulos IA" */
.ia-general > td { background: rgba(13, 110, 253, .06); }
/* ── Layout ──────────────────────────────────────────────────────────────── */
.integrations-hub {
  max-width: 1100px;
  margin: 0 auto;
  padding: 1.5rem;
}

/* ── Header ──────────────────────────────────────────────────────────────── */
.hub-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 2rem;
  gap: 1rem;
  flex-wrap: wrap;
}
.hub-header-left { flex: 1; min-width: 0; }
.hub-header-right { display: flex; align-items: center; gap: 1rem; flex-shrink: 0; }

.hub-title-row { display: flex; align-items: center; gap: 1rem; }
.hub-icon-wrap {
  width: 48px; height: 48px;
  background: linear-gradient(135deg, var(--mn-principal) 0%, var(--mn-principal-activo) 100%);
  border-radius: 12px;
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}
.hub-icon-wrap .bi { font-size: 1.5rem; color: #fff; }
.hub-title { font-size: 1.25rem; font-weight: 700; margin: 0; color: #111827; }
.hub-subtitle { font-size: 0.8125rem; color: #6b7280; margin: 0; }

.hub-stats { display: flex; align-items: center; gap: 0.75rem; }
.hub-stat { text-align: center; }
.hub-stat-num { display: block; font-size: 1.25rem; font-weight: 700; line-height: 1; color: #111827; }
.hub-stat-label { font-size: 0.7rem; color: #9ca3af; text-transform: uppercase; letter-spacing: .04em; }
.hub-stat-divider { width: 1px; height: 32px; background: #e5e7eb; }

/* ── Provider grid ───────────────────────────────────────────────────────── */
.provider-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(440px, 1fr));
  gap: 1.25rem;
}
@media (max-width: 600px) {
  .provider-grid { grid-template-columns: 1fr; }
}

.provider-card {
  background: #fff;
  border: 1.5px solid #e5e7eb;
  border-radius: 14px;
  overflow: hidden;
  transition: box-shadow .2s;
  position: relative;
}
.provider-card::before {
  content: '';
  position: absolute; top: 0; left: 0; right: 0;
  height: 3px;
  background: #e5e7eb;
  transition: background .2s;
}
.provider-card--ok::before    { background: #10b981; }
.provider-card--warn::before  { background: #ef4444; }
.provider-card--unchecked::before { background: #f59e0b; }
.provider-card--empty::before { background: #d1d5db; }
.provider-card:hover { box-shadow: 0 4px 20px rgba(0,0,0,.08); }

/* ── Provider card header ────────────────────────────────────────────────── */
.provider-card-header {
  display: flex;
  align-items: center;
  gap: 0.875rem;
  padding: 1rem 1rem 0.75rem;
  border-bottom: 1px solid #f3f4f6;
}
.provider-logo {
  width: 40px; height: 40px;
  border-radius: 10px;
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}
.provider-logo .bi { font-size: 1.25rem; color: #fff; }
.provider-info { flex: 1; min-width: 0; }
.provider-name { font-weight: 600; font-size: 0.9375rem; color: #111827; }
.provider-desc { font-size: 0.75rem; color: #9ca3af; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.provider-header-actions { flex-shrink: 0; }

/* ── Empty state ─────────────────────────────────────────────────────────── */
.provider-empty {
  padding: 0.75rem 1rem;
  display: flex;
  align-items: center;
  font-size: 0.8125rem;
  color: #9ca3af;
}

/* ── Integration row ─────────────────────────────────────────────────────── */
.integration-row {
  display: flex;
  align-items: center;
  gap: 0.625rem;
  padding: 0.625rem 1rem;
  border-bottom: 1px solid #f9fafb;
  transition: background .15s;
}
.integration-row:last-of-type { border-bottom: none; }
.integration-row:hover { background: #f9fafb; }
.integration-row--inactive { opacity: .6; }

.int-status-dot {
  width: 8px; height: 8px;
  border-radius: 50%;
  flex-shrink: 0;
}
.dot-valid    { background: #10b981; box-shadow: 0 0 0 2px #d1fae5; }
.dot-invalid  { background: #ef4444; box-shadow: 0 0 0 2px #fee2e2; }
.dot-pending  { background: #f59e0b; box-shadow: 0 0 0 2px #fef3c7; }
.dot-nokey    { background: #9ca3af; }
.dot-inactive { background: #d1d5db; }

.int-info { flex: 1; min-width: 0; }
.int-name {
  font-size: 0.875rem; font-weight: 500; color: #111827;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.int-meta { display: flex; align-items: center; gap: 0.75rem; margin-top: 1px; }
.int-key-preview { font-size: 0.7rem; color: #6b7280; background: #f3f4f6; padding: 1px 6px; border-radius: 4px; }
.int-validated { font-size: 0.7rem; white-space: nowrap; }

.int-badge { flex-shrink: 0; }
.int-badge .badge { font-size: 0.7rem; font-weight: 500; padding: 0.25em 0.6em; }

.int-actions { display: flex; align-items: center; gap: 2px; flex-shrink: 0; }

/* ── Icon buttons ────────────────────────────────────────────────────────── */
.btn-icon {
  width: 28px; height: 28px;
  display: flex; align-items: center; justify-content: center;
  border: none; border-radius: 6px;
  background: transparent;
  font-size: 0.8125rem;
  cursor: pointer; padding: 0;
  transition: background .15s, color .15s;
  color: #9ca3af;
}
.btn-icon:hover            { background: #f3f4f6; color: #374151; }
.btn-icon-success:hover    { background: #d1fae5; color: #059669; }
.btn-icon-warning:hover    { background: #fef3c7; color: #d97706; }
.btn-icon-secondary:hover  { background: #e5e7eb; color: #374151; }
.btn-icon-danger:hover     { background: #fee2e2; color: #dc2626; }

/* ── Add more ────────────────────────────────────────────────────────────── */
.provider-add-more {
  padding: 0.5rem 1rem;
  border-top: 1px dashed #e5e7eb;
  background: #fafafa;
}

/* ── Loading ─────────────────────────────────────────────────────────────── */
.hub-loading { text-align: center; padding: 4rem 0; }

/* ── Log timeline (rendered inside Swal) ────────────────────────────────── */
:deep(.log-timeline) { display: flex; flex-direction: column; gap: 0; }
:deep(.log-item) {
  display: flex; align-items: flex-start; gap: 0.75rem;
  padding: 0.625rem 0; border-bottom: 1px solid #f3f4f6;
}
:deep(.log-item:last-child) { border-bottom: none; }
:deep(.log-dot) {
  width: 28px; height: 28px; border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0; font-size: 0.75rem; margin-top: 1px;
}
:deep(.log-dot--success) { background: #d1fae5; color: #059669; }
:deep(.log-dot--danger)  { background: #fee2e2; color: #dc2626; }
:deep(.log-dot--warning) { background: #fef3c7; color: #d97706; }
:deep(.log-dot--info)    { background: #dbeafe; color: #2563eb; }
:deep(.log-label)  { font-size: 0.875rem; font-weight: 500; color: #111827; }
:deep(.log-meta)   { font-size: 0.75rem; margin-top: 1px; }
</style>
