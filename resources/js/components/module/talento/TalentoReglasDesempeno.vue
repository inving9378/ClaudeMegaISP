<template>
  <div class="talento-reglas-desempeno tc-wrap" :class="{ 'tc-dark': darkMode }">

    <ul class="nav nav-tabs mb-3">
      <li class="nav-item">
        <a class="nav-link" :class="{ active: tab === 'rules' }" href="#" @click.prevent="tab='rules'">
          <i class="fa fa-balance-scale me-1"></i>Reglas
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link" :class="{ active: tab === 'pending' }" href="#" @click.prevent="tab='pending'">
          <i class="fa fa-hourglass-half me-1"></i>Pendientes de confirmar
          <span v-if="pendingCount" class="tc-status is-warn ms-1">{{ pendingCount }}</span>
        </a>
      </li>
    </ul>

    <!-- ── TAB REGLAS ── -->
    <div v-if="tab === 'rules'">
      <div class="d-flex justify-content-between align-items-center mb-1">
        <h6 class="mb-0">Reglas por puesto</h6>
        <button class="tc-btn tc-btn-primary" @click="openNewRule">
          <i class="fa fa-plus me-1"></i>Nueva regla
        </button>
      </div>
      <p class="small text-muted mb-3">
        Cada regla se crea una vez para un puesto (su rol en Administración) y la reciben todos los de ese
        puesto: sueldo de la semana, cuota, bono y penalización. Si alguien necesita otra cosa, se le pone
        una regla propia en su ficha → Compensación.
      </p>

      <!-- 29-nov-2026: las llamadas que contesta quien está en un grupo de timbrado suman puntos a su semana
           (mismo conteo del pago) y se pueden poner como métrica «Llamadas» en una regla. -->
      <div class="tc-card mb-3 tc-llamadas">
        <div class="d-flex flex-wrap align-items-end gap-3">
          <div class="flex-grow-1" style="min-width: 260px">
            <div class="fw-semibold"><i class="fa fa-phone me-1" aria-hidden="true"></i>Llamadas de los grupos de timbrado</div>
            <div class="small text-muted">
              Cada llamada de un cliente que entra por un grupo y contesta alguien del grupo suma estos puntos a su
              semana (cuentan para la cuota y la sobreproducción).
              <span v-if="llamadas.cargado">Hoy hay {{ llamadas.contestan }} {{ llamadas.contestan === 1 ? 'persona' : 'personas' }} con extensión en un grupo.</span>
            </div>
          </div>
          <div>
            <label class="form-label small mb-1" for="tc-puntos-llamada">Puntos por llamada contestada</label>
            <div class="d-flex gap-2">
              <input id="tc-puntos-llamada" v-model="llamadas.puntos" type="number" min="0" max="100" step="0.5"
                     class="form-control" style="width: 110px" :disabled="!llamadas.cargado || llamadas.guardando">
              <button class="tc-btn tc-btn-primary" :disabled="!llamadas.cargado || llamadas.guardando || !llamadasCambiaron" @click="guardarLlamadas">
                <i class="fa" :class="llamadas.guardando ? 'fa-spinner fa-spin' : 'fa-save'" aria-hidden="true"></i> Guardar
              </button>
            </div>
          </div>
        </div>
        <div v-if="llamadas.error" class="small text-danger mt-2" role="alert">{{ llamadas.error }}</div>
        <div v-else-if="llamadas.cambios.length" class="small text-muted mt-2">
          Último cambio: {{ llamadas.cambios[0].puntos }} {{ Number(llamadas.cambios[0].puntos) === 1 ? 'punto' : 'puntos' }}
          desde {{ formatDate(llamadas.cambios[0].desde) }}<span v-if="llamadas.cambios[0].por"> ({{ llamadas.cambios[0].por }})</span>.
          Las llamadas de antes conservan lo que valían.
        </div>
      </div>

      <div v-if="loadingRules" class="text-center py-4"><i class="fa fa-spinner fa-spin"></i></div>
      <div v-else-if="rules.length === 0" class="text-center text-muted py-4">Sin reglas definidas todavía.</div>
      <div v-else class="table-responsive">
        <table class="table tc-table align-middle">
          <thead>
            <tr>
              <th>Nombre</th>
              <th>Puesto</th>
              <th>Sueldo semanal</th>
              <th>Cuota / piso</th>
              <th>Techo (bono)</th>
              <th>Penalización</th>
              <th>Activa</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in rules" :key="r.id">
              <td>{{ r.name }}</td>
              <td>
                <span class="badge tc-badge-metric me-1">{{ metricLabel(r.metric_type) }}</span>
                <span v-for="role in r.roles" :key="role" class="badge tc-badge me-1">{{ puestoLabel(role) }}</span>
              </td>
              <td>
                <span v-if="r.base_salary !== null && r.base_salary !== undefined">${{ Number(r.base_salary).toFixed(2) }}</span>
                <span v-else class="text-muted">—</span>
              </td>
              <td>
                <span v-if="r.metric_type === 'ventas'">
                  <span v-if="r.min_prospects !== null">{{ r.min_prospects }} prospectos</span>
                  <span v-if="r.min_prospects !== null && r.min_sales !== null"> / </span>
                  <span v-if="r.min_sales !== null">{{ r.min_sales }} ventas</span>
                  <span v-if="r.min_prospects === null && r.min_sales === null" class="text-muted">—</span>
                </span>
                <span v-else>
                  <span v-if="r.min_sales !== null">{{ r.min_sales }} {{ unitLabel(r.metric_type) }}</span>
                  <span v-else class="text-muted">—</span>
                </span>
              </td>
              <td>
                <span v-if="r.metric_type === 'ventas'">
                  <span v-if="r.bonus_prospects_threshold !== null">{{ r.bonus_prospects_threshold }} prospectos</span>
                  <span v-if="r.bonus_prospects_threshold !== null && r.bonus_sales_threshold !== null"> / </span>
                  <span v-if="r.bonus_sales_threshold !== null">{{ r.bonus_sales_threshold }} ventas</span>
                  <span v-if="!r.bonus_prospects_threshold && !r.bonus_sales_threshold" class="text-muted">—</span>
                </span>
                <span v-else>
                  <span v-if="r.bonus_sales_threshold !== null">{{ r.bonus_sales_threshold }} {{ unitLabel(r.metric_type) }}</span>
                  <span v-else class="text-muted">—</span>
                </span>
                <span v-if="r.bonus_amount" class="text-muted ms-1">(${{ r.bonus_amount }})</span>
              </td>
              <td>{{ r.penalty_type?.name ?? '—' }}</td>
              <td>
                <span class="tc-status" :class="r.active ? 'is-ok' : 'is-off'">{{ r.active ? 'Activa' : 'Inactiva' }}</span>
              </td>
              <td class="text-end">
                <button class="tc-btn tc-btn-seg" @click="openEditRule(r)"><i class="fa fa-pen"></i></button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ── TAB PENDIENTES ── -->
    <div v-if="tab === 'pending'">
      <!-- 18-nov-2026: descuentos por retardos de la semana; como toda penalización, no se aplican solos. -->
      <div v-if="asistenciaPendientes.length" class="mb-4">
        <h6 class="mb-2">Descuentos por retardos</h6>
        <div class="table-responsive">
          <table class="table tc-table align-middle">
            <thead>
              <tr><th>Colaborador</th><th>Semana</th><th>Retardos</th><th>Descuento</th><th></th></tr>
            </thead>
            <tbody>
              <tr v-for="s in asistenciaPendientes" :key="s.id">
                <td>{{ s.colaborador?.user?.name ?? '—' }}</td>
                <td>{{ formatDate(s.week_start) }} – {{ formatDate(s.week_end) }}</td>
                <td>{{ s.retardos }}</td>
                <td>${{ Number(s.descuento_retardos).toFixed(2) }}</td>
                <td class="text-end text-nowrap">
                  <button class="tc-btn tc-btn-bad me-1" :disabled="confirmingId === 'a' + s.id" @click="resolverDescuento(s, 'confirmar')">
                    <i class="fa fa-check me-1"></i>Confirmar
                  </button>
                  <button class="tc-btn tc-btn-seg" :disabled="confirmingId === 'a' + s.id" @click="resolverDescuento(s, 'descartar')">Descartar</button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <h6 class="mb-2 mt-3">Penalizaciones por regla</h6>
      </div>
      <div v-if="loadingPending" class="text-center py-4"><i class="fa fa-spinner fa-spin"></i></div>
      <div v-else-if="pendingEvaluations.length === 0" class="text-center text-muted py-4">
        Sin penalizaciones pendientes de confirmar.
      </div>
      <div v-else class="table-responsive">
        <table class="table tc-table align-middle">
          <thead>
            <tr>
              <th>Colaborador</th>
              <th>Semana</th>
              <th>Métrica</th>
              <th>Prospectos</th>
              <th>Unidades</th>
              <th>Penalización sugerida</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="ev in pendingEvaluations" :key="ev.id">
              <td>{{ ev.colaborador?.user?.name ?? '—' }}</td>
              <td>{{ formatDate(ev.week_start) }} – {{ formatDate(ev.week_end) }}</td>
              <td>
                <span class="badge tc-badge-metric">{{ metricLabel(ev.rule?.metric_type) }}</span>
              </td>
              <td>{{ ev.rule?.metric_type === 'ventas' ? ev.prospects_count : '—' }}</td>
              <td>{{ ev.sales_count }} {{ unitLabel(ev.rule?.metric_type) }}</td>
              <td>{{ ev.penalty_type?.name ?? '—' }} (${{ ev.penalty_amount }})</td>
              <td class="text-end">
                <button class="tc-btn tc-btn-bad" :disabled="confirmingId === ev.id" @click="confirmPenalty(ev)">
                  <i class="fa fa-check me-1"></i>Confirmar
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ── MODAL REGLA (crear / editar) ── -->
    <!-- z-index 2000, NO 9999: este modal contiene un q-select de Quasar, cuyo
         menú desplegable porta a <body> con z-index 6000 fijo. Con 9999 el
         propio modal queda PINTADO ENCIMA de su propio desplegable (visible
         pero no clickeable, confirmado con Playwright) -- 2000 se mantiene
         por encima del contenido normal de la página y por debajo del menú. -->
    <div v-if="ruleModal.show" class="modal d-block" tabindex="-1" style="background:rgba(0,0,0,.5);z-index:2000">
      <div class="modal-dialog modal-lg">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">{{ ruleModal.id ? 'Editar regla' : 'Nueva regla de desempeño' }}</h5>
            <button @click="ruleModal.show=false" type="button" class="btn-close"></button>
          </div>
          <div class="modal-body">
            <div class="row g-3">
              <div class="col-12">
                <label class="form-label">Nombre <span class="text-danger">*</span></label>
                <input v-model="ruleModal.name" type="text" class="form-control" placeholder="Ej. Mostrador — semana estándar">
              </div>

              <div class="col-md-6">
                <label class="form-label">Puesto <span class="text-danger">*</span></label>
                <select v-model="ruleModal.baseRole" class="form-select tc-select">
                  <option value="" disabled>Elige un puesto</option>
                  <option v-for="p in puestos" :key="p.value" :value="p.value">{{ p.label }}</option>
                </select>
                <div class="form-text">Es el rol de la persona en Administración → Usuarios.</div>
              </div>
              <div class="col-md-6 d-flex align-items-end">
                <div class="form-check">
                  <input v-model="ruleModal.tieneMasRoles" type="checkbox" class="form-check-input" id="rd-mas-roles">
                  <label for="rd-mas-roles" class="form-check-label">Solo para quien además tiene otro puesto</label>
                </div>
              </div>

              <div v-if="ruleModal.tieneMasRoles" class="col-12">
                <label class="form-label">Otros puestos de la combinación</label>
                <q-select
                  v-model="ruleModal.otrosRoles"
                  dense options-dense outlined
                  :options="otrosRolesDisponibles"
                  multiple use-chips emit-value map-options clearable
                  hint="Le gana a la regla del puesto solo a quien tenga también estos puestos"
                  @clear="ruleModal.otrosRoles = []"
                >
                  <template v-slot:option="scope">
                    <q-item v-bind="scope.itemProps">
                      <q-item dense>
                        <q-item-section>{{ scope.opt.label }}</q-item-section>
                        <q-item-section avatar>
                          <q-checkbox v-model="ruleModal.otrosRoles" :val="scope.opt.value" />
                        </q-item-section>
                      </q-item>
                    </q-item>
                  </template>
                </q-select>
              </div>

              <div class="col-12"><hr></div>

              <div class="col-12">
                <label class="form-label">Qué mide esta regla <span class="text-danger">*</span></label>
                <select v-model="ruleModal.metric_type" class="form-select tc-select">
                  <option value="ventas">Ventas — prospectos y ventas activadas (vendedor)</option>
                  <option value="tecnico">Técnico — puntos de trabajos validados (lo mismo que cuenta el pago)</option>
                  <option value="mostrador">Mostrador — pagos capturados</option>
                  <option value="calidad_senal">Calidad de señal — instalaciones fuera de rango (dBm)</option>
                  <option value="llamadas">Llamadas — llamadas de grupo contestadas</option>
                </select>
                <div class="form-text">
                  Decide qué cuenta el motor como "unidades" de esta regla. "Ventas" es el único modo
                  que usa prospectos aparte de ventas; en "Técnico"/"Mostrador" el piso y el techo de
                  abajo se leen como unidades de esa métrica. "Calidad de señal" es un eje
                  INDEPENDIENTE de cantidad — un técnico puede tener a la vez una regla de "Técnico" y
                  una de "Calidad de señal" activas, cada una con su propio bono/penalización.
                </div>
              </div>

              <div v-if="ruleModal.metric_type === 'calidad_senal'" class="col-12">
                <label class="form-label">Pérdida de señal máxima aceptable (dB)</label>
                <input v-model.number="ruleModal.max_loss_db" type="number" min="0" step="0.1" class="form-control" placeholder="Ej. 1.0">
                <div class="form-text">
                  Una instalación de la semana cuenta como "fuera de rango" si su pérdida de señal
                  (dBm del cliente vs. el punto de referencia de su caja) supera este número.
                  Reusa la misma medición que ya calcula el bono de salud de red por instalación
                  individual (HealthBonusService) — este umbral es propio de esta regla, no tiene
                  que coincidir con el de Configuración → Cajas ODB.
                </div>
              </div>

              <div class="col-12"><hr></div>

              <!-- 17-nov-2026: el sueldo de la semana del puesto. Lo cobran todos los de este puesto que no
                   tengan una regla propia en su ficha (ReglaDePagoService). -->
              <div v-if="ruleModal.metric_type !== 'calidad_senal'" class="col-md-6">
                <label class="form-label">Sueldo base de la semana</label>
                <div class="input-group">
                  <span class="input-group-text">$</span>
                  <input v-model.number="ruleModal.base_salary" type="number" min="0" step="0.01" class="form-control" placeholder="Vacío = esta regla no paga sueldo">
                </div>
                <div class="form-text">Déjalo vacío si esta regla solo da bono o penalización.</div>
              </div>

              <div v-if="ruleModal.metric_type === 'ventas'" class="col-md-6">
                <label class="form-label">Mínimo de prospectos / semana</label>
                <input v-model.number="ruleModal.min_prospects" type="number" min="0" class="form-control">
              </div>
              <div v-if="ruleModal.metric_type !== 'calidad_senal'" class="col-md-6">
                <label class="form-label">{{ ruleModal.metric_type === 'tecnico' ? 'Cuota de puntos por semana' : `Mínimo de ${unitLabel(ruleModal.metric_type)} / semana` }}</label>
                <input v-model.number="ruleModal.min_sales" type="number" min="0" class="form-control">
                <div v-if="ruleModal.metric_type === 'tecnico'" class="form-text">
                  Es el mínimo de la semana y la cuota del pago.
                  <template v-if="equivalencia(ruleModal.min_sales)">{{ ruleModal.min_sales }} puntos = {{ equivalencia(ruleModal.min_sales) }}.</template>
                  <template v-if="ruleModal.base_salary && ruleModal.min_sales"> Cada punto arriba de la cuota se paga a ${{ (ruleModal.base_salary / ruleModal.min_sales).toFixed(2) }}.</template>
                </div>
              </div>
              <div v-if="ruleModal.metric_type === 'calidad_senal'" class="col-md-12">
                <label class="form-label">Violaciones mínimas en la semana que YA penalizan</label>
                <input v-model.number="ruleModal.min_sales" type="number" min="0" class="form-control" placeholder="Ej. 1 (cualquier instalación fuera de rango penaliza)">
              </div>
              <!-- 18-nov-2026: asistencia y puntualidad, junto con el sueldo (AsistenciaSemanaService). -->
              <template v-if="ruleModal.metric_type !== 'calidad_senal'">
                <div class="col-12"><hr class="my-1"><div class="fw-semibold small">Asistencia y puntualidad</div>
                  <div class="form-text mt-0">
                    Cuentan los días laborales de la ficha (o de lunes a sábado). Un día de vacaciones, permiso o
                    incapacidad registrado no quita bonos; uno sin marcar y sin justificar, sí (pero no descuenta sueldo).
                    Requiere el sueldo de arriba.
                  </div>
                </div>
                <div class="col-md-3">
                  <label class="form-label">Hora de entrada</label>
                  <input v-model="ruleModal.hora_entrada" type="time" class="form-control">
                  <div class="form-text">La de la ficha de la persona, si tiene, manda.</div>
                </div>
                <div class="col-md-3">
                  <label class="form-label">Tolerancia (min)</label>
                  <input v-model.number="ruleModal.tolerancia_min" type="number" min="0" max="180" class="form-control" placeholder="10">
                </div>
                <div class="col-md-6"></div>
                <div class="col-md-4">
                  <label class="form-label">Bono de asistencia</label>
                  <div class="input-group"><span class="input-group-text">$</span>
                    <input v-model.number="ruleModal.bono_asistencia" type="number" min="0" step="10" class="form-control">
                  </div>
                  <div class="form-text">Si en la semana no faltó.</div>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Bono de puntualidad</label>
                  <div class="input-group"><span class="input-group-text">$</span>
                    <input v-model.number="ruleModal.bono_puntualidad" type="number" min="0" step="10" class="form-control">
                  </div>
                  <div class="form-text">Si además no llegó tarde.</div>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Descuento por retardo</label>
                  <div class="input-group"><span class="input-group-text">$</span>
                    <input v-model.number="ruleModal.descuento_retardo" type="number" min="0" step="10" class="form-control">
                  </div>
                  <div class="form-text">Por cada uno; se confirma en «Pendientes».</div>
                </div>

                <!-- 18-nov-2026 (F2b): bono por instalación con buena potencia, propio del puesto. -->
                <template v-if="ruleModal.metric_type === 'tecnico'">
                  <div class="col-12"><hr class="my-1"><div class="fw-semibold small">Calidad de la instalación (potencia)</div>
                    <div class="form-text mt-0">
                      Al validar cada orden se compara la potencia del cliente con la referencia de su caja, que se
                      registra en <a href="/talento/cajas">Potencia de cajas</a> (cuando Mapas Beta la tenga, se llenará
                      sola). Vacío = el bono general; 0 = este puesto no lo cobra.
                    </div>
                  </div>
                  <div class="col-md-4">
                    <label class="form-label">Bono por instalación</label>
                    <div class="input-group"><span class="input-group-text">$</span>
                      <input v-model.number="ruleModal.bono_calidad" type="number" min="0" step="5" class="form-control">
                    </div>
                  </div>
                  <div class="col-md-4">
                    <label class="form-label">Pérdida máxima (dB)</label>
                    <input v-model.number="ruleModal.calidad_max_db" type="number" min="0" max="50" step="0.1" class="form-control" placeholder="1.0">
                    <div class="form-text">Contra la referencia de la caja.</div>
                  </div>
                  <!-- 18-nov-2026: castigo si el cliente queda con potencia baja (en vez del bono). -->
                  <div class="col-12">
                    <div class="form-text mt-0">
                      Castigo: si el cliente queda con la potencia en el rango bajo o fuera de rango, en vez del bono se
                      le descuenta (como penalización, que se puede apelar). Vacío = sin castigo.
                    </div>
                  </div>
                  <div class="col-md-3">
                    <label class="form-label">Rango bajo (dBm)</label>
                    <input v-model.number="ruleModal.calidad_dbm_bajo" type="number" min="-40" max="-10" step="0.5" class="form-control" placeholder="-26">
                    <div class="form-text">Ese valor o menos.</div>
                  </div>
                  <div class="col-md-3">
                    <label class="form-label">Descuento</label>
                    <div class="input-group"><span class="input-group-text">$</span>
                      <input v-model.number="ruleModal.descuento_calidad_bajo" type="number" min="0" step="5" class="form-control" placeholder="20">
                    </div>
                  </div>
                  <div class="col-md-3">
                    <label class="form-label">Fuera de rango (dBm)</label>
                    <input v-model.number="ruleModal.calidad_dbm_fuera" type="number" min="-40" max="-10" step="0.5" class="form-control" placeholder="-27">
                    <div class="form-text">Peor que este valor.</div>
                  </div>
                  <div class="col-md-3">
                    <label class="form-label">Descuento</label>
                    <div class="input-group"><span class="input-group-text">$</span>
                      <input v-model.number="ruleModal.descuento_calidad_fuera" type="number" min="0" step="10" class="form-control" placeholder="200">
                    </div>
                  </div>

                  <!-- 18-nov-2026 (F2c): calidad del trabajo que califica el supervisor al validar. -->
                  <div class="col-12"><hr class="my-1"><div class="fw-semibold small">Calidad del trabajo (la califica el supervisor)</div>
                    <div class="form-text mt-0">
                      Al validar cada orden el supervisor le pone de 1 a 5. Si el promedio de la semana llega al mínimo,
                      cobra el bono. Pensado para planta externa.
                    </div>
                  </div>
                  <div class="col-md-4">
                    <label class="form-label">Bono de la semana</label>
                    <div class="input-group"><span class="input-group-text">$</span>
                      <input v-model.number="ruleModal.bono_calificacion" type="number" min="0" step="10" class="form-control">
                    </div>
                  </div>
                  <div class="col-md-4">
                    <label class="form-label">Promedio mínimo (1 a 5)</label>
                    <input v-model.number="ruleModal.calificacion_minima" type="number" min="1" max="5" step="0.1" class="form-control" placeholder="4">
                  </div>
                </template>

                <!-- 23-nov-2026: atención al cliente que miden las encuestas de Mostrador. -->
                <div class="col-12"><hr class="my-1"><div class="fw-semibold small">Atención al cliente (encuesta)</div>
                  <div class="form-text mt-0">
                    Al día siguiente de cada ticket que levanta, el cliente califica de 1 a 5 cómo lo atendieron
                    (por correo o por llamada). Si el promedio de la semana llega al mínimo, cobra el bono. Pensado para Mostrador.
                  </div>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Bono de la semana</label>
                  <div class="input-group"><span class="input-group-text">$</span>
                    <input v-model.number="ruleModal.bono_atencion" type="number" min="0" step="10" class="form-control">
                  </div>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Promedio mínimo (1 a 5)</label>
                  <input v-model.number="ruleModal.atencion_minima" type="number" min="1" max="5" step="0.1" class="form-control" placeholder="4">
                </div>
                <div class="col-12"><hr class="my-1"></div>
              </template>

              <div class="col-12">
                <label class="form-label">Penalización si se incumple</label>
                <select v-model="ruleModal.penalty_type_id" class="form-select tc-select">
                  <option :value="null">Sin penalización</option>
                  <option v-for="t in penaltyTypes" :key="t.id" :value="t.id">{{ t.name }} (${{ t.amount }})</option>
                </select>
              </div>

              <div class="col-12"><hr></div>

              <div v-if="ruleModal.metric_type === 'ventas'" class="col-md-4">
                <label class="form-label">Techo de prospectos (bono)</label>
                <input v-model.number="ruleModal.bonus_prospects_threshold" type="number" min="0" class="form-control">
              </div>
              <div v-if="ruleModal.metric_type !== 'calidad_senal'" :class="ruleModal.metric_type === 'ventas' ? 'col-md-4' : 'col-md-6'">
                <label class="form-label">Techo de {{ unitLabel(ruleModal.metric_type) }} (bono)</label>
                <input v-model.number="ruleModal.bonus_sales_threshold" type="number" min="0" class="form-control">
              </div>
              <div v-if="ruleModal.metric_type === 'calidad_senal'" class="col-md-6">
                <label class="form-label">Violaciones máximas toleradas para ganar el bono</label>
                <input v-model.number="ruleModal.bonus_sales_threshold" type="number" min="0" class="form-control" placeholder="Ej. 0 (ninguna instalación fuera de rango)">
              </div>
              <div :class="ruleModal.metric_type === 'ventas' ? 'col-md-4' : 'col-md-6'">
                <label class="form-label">Monto del bono ($)</label>
                <input v-model.number="ruleModal.bonus_amount" type="number" min="0" step="50" class="form-control">
              </div>

              <div class="col-12 d-flex align-items-center gap-2">
                <input v-model="ruleModal.active" type="checkbox" class="form-check-input" id="rd-active">
                <label for="rd-active" class="form-check-label">Activa</label>
              </div>

              <div v-if="ruleModal.error" class="col-12">
                <div class="alert alert-danger py-2 small mb-0">{{ ruleModal.error }}</div>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button @click="ruleModal.show=false" class="tc-btn tc-btn-seg">Cancelar</button>
            <button @click="saveRule" class="tc-btn tc-btn-primary" :disabled="ruleModal.saving">
              <i class="fa fa-spinner fa-spin me-1" v-if="ruleModal.saving"></i>Guardar
            </button>
          </div>
        </div>
      </div>
    </div>

  </div>
</template>

<script>
import axios from 'axios';
import { darkMode } from '../../../hook/appConfig.js';

export default {
  name: 'TalentoReglasDesempeno',
  setup() {
    return { darkMode };
  },
  data() {
    return {
      tab: 'rules',

      rules: [], loadingRules: true,
      puestos: [], penaltyTypes: [], tiposOrden: [],

      pendingEvaluations: [], loadingPending: true, confirmingId: null, asistenciaPendientes: [],

      ruleModal: this.emptyRuleModal(),

      llamadas: { cargado: false, puntos: 1, guardado: 1, contestan: 0, cambios: [], guardando: false, error: '' },
    };
  },
  computed: {
    // Exactamente lo pedido: el multiselect de "otros puestos" nunca muestra
    // el puesto ya elegido arriba.
    otrosRolesDisponibles() {
      return this.puestos.filter(p => p.value !== this.ruleModal.baseRole);
    },
    pendingCount() {
      return this.pendingEvaluations.length + this.asistenciaPendientes.length;
    },
    llamadasCambiaron() {
      return this.llamadas.puntos !== '' && Number(this.llamadas.puntos) !== Number(this.llamadas.guardado);
    },
  },
  async mounted() {
    await Promise.all([this.loadPuestos(), this.loadPenaltyTypes(), this.loadTiposOrden()]);
    this.loadRules();
    this.loadPending();
    this.loadLlamadas();
  },
  methods: {
    emptyRuleModal() {
      return {
        show: false, id: null, name: '',
        baseRole: '', tieneMasRoles: false, otrosRoles: [],
        metric_type: 'tecnico', base_salary: null, max_loss_db: null,
        hora_entrada: '', tolerancia_min: null, bono_asistencia: null, bono_puntualidad: null, descuento_retardo: null,
        bono_calidad: null, calidad_max_db: null, bono_calificacion: null, calificacion_minima: null, bono_atencion: null, atencion_minima: null,
        calidad_dbm_bajo: null, descuento_calidad_bajo: null, calidad_dbm_fuera: null, descuento_calidad_fuera: null,
        min_prospects: null, min_sales: null, penalty_type_id: null,
        bonus_prospects_threshold: null, bonus_sales_threshold: null, bonus_amount: null,
        active: true, saving: false, error: '',
      };
    },
    formatDate(d) {
      if (!d) return '—';
      return new Date(d).toLocaleDateString('es-MX');
    },
    metricLabel(metricType) {
      return { ventas: 'Ventas', tecnico: 'Técnico', mostrador: 'Mostrador', calidad_senal: 'Calidad de señal', llamadas: 'Llamadas' }[metricType] ?? 'Ventas';
    },
    unitLabel(metricType) {
      return { tecnico: 'puntos', mostrador: 'pagos capturados', ventas: 'ventas', calidad_senal: 'instalaciones fuera de rango', llamadas: 'llamadas contestadas' }[metricType] ?? 'unidades';
    },
    aplicarLlamadas(data) {
      this.llamadas = { ...this.llamadas, cargado: true, puntos: data.puntos, guardado: data.puntos, contestan: data.contestan, cambios: data.cambios || [], error: '' };
    },
    async loadLlamadas() {
      try {
        const { data } = await axios.get('/talento/api/reglas-desempeno/llamadas');
        this.aplicarLlamadas(data);
      } catch (e) {
        this.llamadas.error = 'No se pudo leer cuántos puntos vale una llamada.';
      }
    },
    async guardarLlamadas() {
      this.llamadas.guardando = true;
      this.llamadas.error = '';
      try {
        const { data } = await axios.put('/talento/api/reglas-desempeno/llamadas', { puntos: Number(this.llamadas.puntos) });
        this.aplicarLlamadas(data);
      } catch (e) {
        const errores = e.response?.data?.errors;
        this.llamadas.error = (errores && Object.values(errores)[0]?.[0]) || e.response?.data?.message || 'No se pudo guardar.';
      } finally {
        this.llamadas.guardando = false;
      }
    },
    vacioANull(v) { return v === '' || v === undefined ? null : v; },
    // Nombre del puesto como en la ficha (un rol que ya no es puesto se muestra tal cual).
    puestoLabel(rol) {
      return this.puestos.find(p => p.value === rol)?.label ?? rol;
    },
    // A cuántas órdenes de cada tipo con puntos equivale la cuota: "8 Instalación nueva o 24 Soporte…".
    equivalencia(puntos) {
      if (!puntos) return '';
      return this.tiposOrden
        .filter(t => t.active && t.is_billable && Number(t.points) > 0)
        .sort((a, b) => Number(b.points) - Number(a.points))
        .map(t => `${+(puntos / Number(t.points)).toFixed(1)} de «${t.name}» (${Number(t.points)} pts)`)
        .join(' o ');
    },

    async loadPuestos() {
      try {
        const { data } = await axios.get('/talento/api/reglas-desempeno/puestos');
        this.puestos = data || [];
      } catch { this.puestos = []; }
    },
    async loadTiposOrden() {
      try {
        const { data } = await axios.get('/talento/api/order-types');
        this.tiposOrden = data || [];
      } catch { this.tiposOrden = []; }
    },
    async loadPenaltyTypes() {
      try {
        const { data } = await axios.get('/talento/api/penalty-types', { params: { active_only: 1 } });
        this.penaltyTypes = data || [];
      } catch { this.penaltyTypes = []; }
    },

    async loadRules() {
      this.loadingRules = true;
      try {
        const { data } = await axios.get('/talento/api/reglas-desempeno');
        this.rules = data || [];
      } catch { this.rules = []; }
      finally { this.loadingRules = false; }
    },
    async loadPending() {
      this.loadingPending = true;
      axios.get('/talento/api/reglas-desempeno/asistencia-pendientes')
        .then(({ data }) => { this.asistenciaPendientes = data || []; })
        .catch(() => { this.asistenciaPendientes = []; });
      try {
        const { data } = await axios.get('/talento/api/reglas-desempeno/evaluaciones', { params: { outcome: 'penalty_pending' } });
        this.pendingEvaluations = data?.data || [];
      } catch { this.pendingEvaluations = []; }
      finally { this.loadingPending = false; }
    },

    openNewRule() {
      this.ruleModal = this.emptyRuleModal();
      this.ruleModal.show = true;
    },
    openEditRule(r) {
      const roles = [...(r.roles || [])];
      const baseRole = roles[0] ?? '';
      const otros = roles.slice(1);
      this.ruleModal = {
        show: true, id: r.id, name: r.name,
        baseRole, tieneMasRoles: otros.length > 0, otrosRoles: otros,
        metric_type: r.metric_type ?? 'ventas', max_loss_db: r.max_loss_db,
        base_salary: r.base_salary !== null && r.base_salary !== undefined ? Number(r.base_salary) : null,
        hora_entrada: r.hora_entrada ? String(r.hora_entrada).substring(0, 5) : '',
        tolerancia_min: r.tolerancia_min ?? null,
        bono_asistencia: r.bono_asistencia !== null && r.bono_asistencia !== undefined ? Number(r.bono_asistencia) : null,
        bono_puntualidad: r.bono_puntualidad !== null && r.bono_puntualidad !== undefined ? Number(r.bono_puntualidad) : null,
        descuento_retardo: r.descuento_retardo !== null && r.descuento_retardo !== undefined ? Number(r.descuento_retardo) : null,
        bono_calidad: r.bono_calidad !== null && r.bono_calidad !== undefined ? Number(r.bono_calidad) : null,
        calidad_max_db: r.calidad_max_db !== null && r.calidad_max_db !== undefined ? Number(r.calidad_max_db) : null,
        calidad_dbm_bajo: r.calidad_dbm_bajo !== null && r.calidad_dbm_bajo !== undefined ? Number(r.calidad_dbm_bajo) : null,
        descuento_calidad_bajo: r.descuento_calidad_bajo !== null && r.descuento_calidad_bajo !== undefined ? Number(r.descuento_calidad_bajo) : null,
        calidad_dbm_fuera: r.calidad_dbm_fuera !== null && r.calidad_dbm_fuera !== undefined ? Number(r.calidad_dbm_fuera) : null,
        descuento_calidad_fuera: r.descuento_calidad_fuera !== null && r.descuento_calidad_fuera !== undefined ? Number(r.descuento_calidad_fuera) : null,
        bono_calificacion: r.bono_calificacion !== null && r.bono_calificacion !== undefined ? Number(r.bono_calificacion) : null,
        calificacion_minima: r.calificacion_minima !== null && r.calificacion_minima !== undefined ? Number(r.calificacion_minima) : null,
        bono_atencion: r.bono_atencion !== null && r.bono_atencion !== undefined ? Number(r.bono_atencion) : null,
        atencion_minima: r.atencion_minima !== null && r.atencion_minima !== undefined ? Number(r.atencion_minima) : null,
        min_prospects: r.min_prospects, min_sales: r.min_sales,
        penalty_type_id: r.penalty_type_id,
        bonus_prospects_threshold: r.bonus_prospects_threshold,
        bonus_sales_threshold: r.bonus_sales_threshold,
        bonus_amount: r.bonus_amount,
        active: !!r.active, saving: false, error: '',
      };
    },
    async saveRule() {
      this.ruleModal.error = '';
      if (!this.ruleModal.name) { this.ruleModal.error = 'El nombre es requerido.'; return; }
      if (!this.ruleModal.baseRole) { this.ruleModal.error = 'Elige el puesto.'; return; }

      const roles = this.ruleModal.tieneMasRoles
        ? [this.ruleModal.baseRole, ...this.ruleModal.otrosRoles]
        : [this.ruleModal.baseRole];

      this.ruleModal.saving = true;
      try {
        const payload = {
          name: this.ruleModal.name,
          roles,
          metric_type: this.ruleModal.metric_type,
          base_salary: this.ruleModal.metric_type !== 'calidad_senal' && this.ruleModal.base_salary !== '' ? this.ruleModal.base_salary : null,
          hora_entrada: this.ruleModal.hora_entrada || null,
          tolerancia_min: this.vacioANull(this.ruleModal.tolerancia_min),
          bono_asistencia: this.vacioANull(this.ruleModal.bono_asistencia),
          bono_puntualidad: this.vacioANull(this.ruleModal.bono_puntualidad),
          descuento_retardo: this.vacioANull(this.ruleModal.descuento_retardo),
          bono_calidad: this.ruleModal.metric_type === 'tecnico' ? this.vacioANull(this.ruleModal.bono_calidad) : null,
          calidad_max_db: this.ruleModal.metric_type === 'tecnico' ? this.vacioANull(this.ruleModal.calidad_max_db) : null,
          calidad_dbm_bajo: this.ruleModal.metric_type === 'tecnico' ? this.vacioANull(this.ruleModal.calidad_dbm_bajo) : null,
          descuento_calidad_bajo: this.ruleModal.metric_type === 'tecnico' ? this.vacioANull(this.ruleModal.descuento_calidad_bajo) : null,
          calidad_dbm_fuera: this.ruleModal.metric_type === 'tecnico' ? this.vacioANull(this.ruleModal.calidad_dbm_fuera) : null,
          descuento_calidad_fuera: this.ruleModal.metric_type === 'tecnico' ? this.vacioANull(this.ruleModal.descuento_calidad_fuera) : null,
          bono_calificacion: this.ruleModal.metric_type === 'tecnico' ? this.vacioANull(this.ruleModal.bono_calificacion) : null,
          calificacion_minima: this.ruleModal.metric_type === 'tecnico' ? this.vacioANull(this.ruleModal.calificacion_minima) : null,
          bono_atencion: this.vacioANull(this.ruleModal.bono_atencion),
          atencion_minima: this.vacioANull(this.ruleModal.atencion_minima),
          max_loss_db: this.ruleModal.metric_type === 'calidad_senal' ? this.ruleModal.max_loss_db : null,
          min_prospects: this.ruleModal.metric_type === 'ventas' ? this.ruleModal.min_prospects : null,
          min_sales: this.ruleModal.min_sales,
          penalty_type_id: this.ruleModal.penalty_type_id,
          bonus_prospects_threshold: this.ruleModal.metric_type === 'ventas' ? this.ruleModal.bonus_prospects_threshold : null,
          bonus_sales_threshold: this.ruleModal.bonus_sales_threshold,
          bonus_amount: this.ruleModal.bonus_amount,
          active: this.ruleModal.active,
        };
        if (this.ruleModal.id) {
          await axios.put(`/talento/api/reglas-desempeno/${this.ruleModal.id}`, payload);
        } else {
          await axios.post('/talento/api/reglas-desempeno', payload);
        }
        this.ruleModal.show = false;
        this.loadRules();
      } catch (e) {
        this.ruleModal.error = e.response?.data?.message ?? 'Error al guardar.';
      } finally { this.ruleModal.saving = false; }
    },

    async resolverDescuento(s, accion) {
      const nombre = s.colaborador?.user?.name ?? 'este colaborador';
      const pregunta = accion === 'confirmar'
        ? `¿Descontar $${Number(s.descuento_retardos).toFixed(2)} a ${nombre} por ${s.retardos} retardo(s)? Se descuenta en esa semana.`
        : `¿Descartar el descuento por retardos de ${nombre}? Ya no se le cobrará.`;
      if (!confirm(pregunta)) return;
      this.confirmingId = 'a' + s.id;
      try {
        await axios.post(`/talento/api/reglas-desempeno/asistencia/${s.id}/${accion}`);
        this.loadPending();
      } catch (e) {
        alert(e.response?.data?.message ?? 'No se pudo guardar.');
      } finally { this.confirmingId = null; }
    },

    async confirmPenalty(ev) {
      if (!confirm(`¿Confirmar la penalización de ${ev.colaborador?.user?.name ?? 'este colaborador'}? Esto descuenta dinero real de inmediato.`)) return;
      this.confirmingId = ev.id;
      try {
        await axios.post(`/talento/api/reglas-desempeno/evaluaciones/${ev.id}/confirmar-penalizacion`);
        this.loadPending();
      } catch (e) {
        alert(e.response?.data?.message ?? 'Error al confirmar.');
      } finally { this.confirmingId = null; }
    },
  },
};
</script>

<style scoped>
.tc-badge {
  background: var(--tc-bg2, #eef1f4);
  color: inherit;
  font-weight: 500;
}
.tc-badge-metric {
  background: var(--tc-primary, #0d6efd);
  color: #fff;
  font-weight: 600;
}
</style>
