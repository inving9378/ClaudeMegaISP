<template>
  <div class="tc-wrap" :class="{ 'tc-dark': darkMode }">

    <!-- #878 — AVISO DE DATOS INCOMPLETOS. Va ARRIBA DE TODO a propósito: el defecto que ocultó
         durante 20 días fue precisamente que la pantalla se veía normal mientras mentía. -->
    <div v-if="datosIncompletos" class="tc-alert">
      <b>⚠ No pude leer todo.</b>
      <template v-if="errorCarga"> {{ errorCarga }}</template>
      <template v-else>
        El servidor respondió, pero no pudo calcular: <b>{{ bloquesFallidosLista }}</b>.
        Donde veas «—» es un hueco, no un cero: ahí hay datos que no se pudieron leer.
      </template>
      <button class="tc-btn" style="margin-left:8px" @click="load">Reintentar</button>
    </div>

    <!-- Estado EN VIVO del circuito (#335) + kill switch.
         #1030 (Panorama simplificado) — es la LÍNEA DE ESTADO: una frase que dice si el circuito
         trabaja o por qué está ocioso. N sale de `sesiones`, la misma fuente que «Trabajando ahora»;
         el motivo de ocioso sale de «Por qué no avanza» (ver `motivoOcioso`). El «N en cola» que
         vivía aquí se movió a «Detalle técnico»: ese número no es el del despachador (#1030). -->
    <div class="tc-statusbar">
      <div class="tc-left">
        <span class="tc-pill" :class="estadoClass">
          <span v-if="running" class="tc-livedot"></span>
          <span v-else class="tc-statdot" :class="estadoClass"></span>
          {{ estadoLabel }}
        </span>
        <div class="tc-estado-txt">
          <h1 class="tc-h1">
            <template v-if="terminalesActivas > 0">Circuito: {{ terminalesActivas }} {{ terminalesActivas === 1 ? 'terminal trabajando' : 'terminales trabajando' }}<span v-if="live.current_item" class="tc-hnorm"> · tocando <span class="tc-idnum">#{{ live.current_item }}</span></span></template>
            <template v-else>Circuito: {{ pausado ? 'en pausa' : 'ocioso' }} <span class="tc-hnorm">— {{ motivoOcioso.texto }}</span></template>
            <!-- El (v2) salió de aquí el 2026-08-19: la versión ya está en el título de la Torre
                 («Torre de control V2») y repetirla en la misma pantalla no informa de nada. -->
          </h1>
          <div class="tc-meta">
            <a href="?tab=terminales" class="tc-vercircuito" @click.prevent="$emit('ir-a', 'terminales')">Ver circuito →</a>
            <template v-if="running">
              · {{ terminalesLibres }} {{ terminalesLibres === 1 ? 'terminal libre' : 'terminales libres' }}<span class="tc-beat"> · ♥ vivo hace {{ sinceBeat }}s</span>
            </template>
            <template v-else-if="pausado">
              · no ejecuta hasta reanudar · {{ kpi(total, 'resumen') }} items
            </template>
            <template v-else>
              · las terminales libres jalan trabajo solas · {{ kpi(total, 'resumen') }} items<span v-if="ultimaHace"> · último cierre <b class="tc-strong">{{ ultimaHace }}</b></span>
            </template>
          </div>
        </div>
      </div>
      <div class="tc-barbtns">
        <!-- #507: en modo continuo el botón ADELANTA la corrida del scheduler; ya no espera a que
             termine "la vuelta", así que deja de deshabilitarse porque haya terminales trabajando. -->
        <button v-if="canDisparar" class="tc-runbtn" :disabled="disparando || pausado"
          :title="pausado ? 'Reanuda el circuito para ejecutar' : 'Adelanta el reparto: las terminales libres jalan trabajo ya'"
          @click="disparar">{{ disparando ? '⏳ Jalando…' : '▶ Jalar trabajo ahora' }}</button>
        <!-- #1030 — acceso visible a Adjuntos: abre «Detalle técnico», despliega el panel y baja hasta él. -->
        <button v-if="hasPermission.data.canView('roadmap.adjuntos.view')" type="button" class="tc-logbtn" @click="abrirAdjuntar">📎 Adjuntar</button>
        <button class="tc-logbtn" :class="{ 'tc-logbtn-on': logOpen }" @click="toggleLog">{{ logOpen ? '✕ Ocultar log' : '👁 Ver log en vivo' }}</button>
        <button v-if="canPausar" class="tc-logbtn" :class="{ 'tc-logbtn-on': modoRevisionActivo }" :disabled="togglingRevision"
          :title="modoRevisionActivo ? 'Pruebas y compilaciones van de una en una. Clic para apagar.' : 'Mientras revisas en pantalla, pruebas y compilaciones van de una en una (30 min)'"
          @click="toggleModoRevision">
          {{ togglingRevision ? '…' : (modoRevisionActivo ? '🔍 Modo revisión: ON hasta ' + modoRevisionHora : '🔍 Modo revisión') }}
        </button>
        <button class="tc-killbtn" :class="{ 'tc-resume': pausado }" :disabled="toggling" @click="toggle">
          {{ toggling ? '…' : (pausado ? '▶ Reanudar circuito' : '⏸ Pausar circuito') }}
        </button>
      </div>
    </div>

    <!-- El banner «Circuito CC v2 aplicada» (#560) se retiró el 2026-08-19: la v2 ya está aplicada y
         verificada, y un anuncio permanente deja de leerse. El detalle de qué trajo NO se perdió —
         vive en `docs/circuito/torre-v2-que-trajo.md`; la versión se muestra en el título. -->

    <!-- Feedback del disparo manual (#337) -->
    <div v-if="disparoMsg" class="tc-disparo-msg">{{ disparoMsg }}</div>

    <!-- #343: salvaguarda de pausa olvidada — puramente informativo, nunca reanuda solo -->
    <div v-if="pausaOlvidada" class="tc-alert">
      ⚠ <b>Circuito pausado hace {{ pausaHorasTxt }}</b><span v-if="pausadoInfo?.por"> por {{ pausadoInfo.por }}</span> — ¿reanudar?
      <button class="tc-killbtn tc-resume" style="margin-left:10px" :disabled="toggling" @click="toggle">{{ toggling ? '…' : '▶ Reanudar circuito' }}</button>
    </div>

    <!-- #9990420: freno automático por límite de cuenta (#9990412) — visualmente distinto (azul
         informativo) para no confundirlo con el kill switch manual de arriba. Se levanta SOLO al
         expirar, por eso no lleva botón de reanudar. v-else-if: si además ya lleva olvidado más
         del umbral (algo anómalo), prevalece el aviso de arriba. -->
    <div v-else-if="pausaLimiteCuenta" class="tc-alert tc-alert-info">
      ⏳ <b>Cuenta de Claude sin límite hasta {{ pausaLimiteHoraTxt || 'pronto' }}</b> — freno automático, se levanta solo al expirar.
    </div>

    <!-- Aviso: posible circuito caído -->
    <div v-if="running && live.stale" class="tc-alert">
      ⚠ <b>Posible circuito caído</b> — la vuelta figura como corriendo, pero el latido no se actualiza hace {{ sinceBeat }}s. Revisa el ejecutor on-box (o pausa y reanuda).
    </div>
    <div v-else-if="cronCaido" class="tc-alert tc-alert-soft">
      ⚠ <b>Posible cron detenido</b> — el scheduler on-box no late hace {{ schedulerBeatSecs != null ? Math.round(schedulerBeatSecs/60) + ' min' : 'un rato' }}. Verifica el cron del ejecutor (meganet).
    </div>

    <!-- Log en vivo (#335): tail espejeado por BD -->
    <div v-if="logOpen" class="tc-livelog">
      <div class="tc-livelog-head">
        <span class="tc-livelog-tag"><span class="tc-livedot"></span>LOG EN VIVO</span>
        <span>{{ running ? 'streaming…' : 'última vuelta' }}<span v-if="live.current_item"> · #{{ live.current_item }}</span></span>
      </div>
      <pre ref="logPre" class="tc-livelog-pre">{{ logTail || 'Sin salida todavía…' }}</pre>
    </div>

    <div v-if="loading && !generatedAt" class="tc-meta tc-loading">Cargando datos del circuito…</div>

    <template v-else>
     <div class="tc-layout">

      <!-- #507 sub-paso 4 — SIDEBAR INTERNO de la Torre. NO toca el sidebar global del sistema:
           vive dentro de esta pantalla. Trae las "bombitas" (decisiones por módulo) y el índice de
           preguntas del item en revisión, sincronizado con la paginación de la tarjeta. -->
      <aside class="tc-side">
        <div class="tc-side-h">Decisiones por módulo</div>
        <div v-if="!contadores.por_modulo.length" class="tc-side-vacio">Nada pendiente ✓</div>
        <button v-for="g in contadores.por_modulo" :key="g.clave" type="button"
                class="tc-side-mod" :class="{ 'tc-side-mod-on': moduloFiltro === g.clave }"
                :title="g.url ? ('Pantalla del módulo: ' + g.url) : 'Este módulo no mapea a ninguna pantalla del sidebar'"
                @click="filtrarModulo(g.clave)">
          <span class="tc-side-name">{{ g.modulo }}</span>
          <span class="tc-bombita" :class="{ 'tc-bombita-urg': g.urgentes > 0 }">{{ g.n }}</span>
        </button>
        <button v-if="contadores.sin_clasificar" type="button" class="tc-side-mod tc-side-mod-mut"
                :class="{ 'tc-side-mod-on': moduloFiltro === SIN_MODULO }"
                title="Items sin módulo declarado: no se pueden agrupar" @click="filtrarModulo(SIN_MODULO)">
          <span class="tc-side-name">Sin clasificar</span>
          <span class="tc-bombita tc-bombita-mut">{{ contadores.sin_clasificar }}</span>
        </button>
        <button v-if="moduloFiltro" type="button" class="tc-side-clear" @click="filtrarModulo(null)">✕ quitar filtro</button>

        <!-- Índice de preguntas del item en revisión (sincronizado con la paginación) -->
        <template v-if="itemEnRevision && (itemEnRevision.preguntas || []).length">
          <div class="tc-side-h tc-side-h2">Preguntas de <span class="tc-idnum">#{{ itemEnRevision.id }}</span></div>
          <button v-for="(pg, i) in itemEnRevision.preguntas" :key="pg.id" type="button"
                  class="tc-side-preg" :class="{ 'tc-side-preg-on': pregIdx(itemEnRevision) === i }"
                  @click="irAPregunta(itemEnRevision, i)">
            <span class="tc-side-preg-n">{{ i + 1 }}</span>
            <span class="tc-side-preg-t">{{ pg.pregunta || 'Decisión' }}</span>
            <span v-if="preguntaRespondida(itemEnRevision, pg)" class="tc-side-preg-ok">✓</span>
          </button>
        </template>
      </aside>

      <div class="tc-main">
      <div class="tc-stack">
        <!-- #4325 — buscador subido al inicio de Panorama (antes dentro de «Tu bandeja», fuera de la primera pantalla) -->
        <div class="tc-card tc-busca-card">
          <h2 class="tc-h2">🔎 Buscar item</h2>
          <!-- #3116 — buscador por número o título; «Todos los items» cubre cualquier estado -->
          <div class="tc-busca">
            <input v-model="busca.q" type="search" class="tc-busca-in" placeholder="Buscar por número o título" @input="buscarItems(1)" @keydown.enter.prevent="buscarEnter" />
            <label class="tc-busca-todos"><input type="checkbox" v-model="busca.todos" @change="buscarItems(1)" /> Todos los items</label>
          </div>
          <div v-if="busca.q.trim() || busca.todos" class="tc-busca-res">
            <div v-if="busca.cargando" class="tc-meta">Buscando…</div>
            <div v-else-if="!busca.items.length" class="tc-meta">No se encontró ningún item con ese número o título.</div>
            <div v-for="r in busca.items" :key="'b' + r.id" class="tc-busca-fila">
              <a :href="'/roadmap/item/' + r.id"><b>#{{ r.id }}</b></a>
              <span class="tc-tag" :class="lvClass(r.nivel_riesgo)">{{ r.nivel_riesgo || '—' }}</span>
              <span class="tc-busca-t">{{ r.title }}</span>
              <span class="tc-meta">{{ r.estado_aprobacion }}<template v-if="r.worker_sid"> · {{ r.worker_sid }}</template></span>
              <a :href="'/roadmap/item/' + r.id">Abrir detalle</a>
            </div>
            <div v-if="busca.ultima > 1" class="tc-meta">
              <button type="button" class="tc-filtro-x" :disabled="busca.pagina <= 1" @click="buscarItems(busca.pagina - 1, true)">‹</button>
              página {{ busca.pagina }} de {{ busca.ultima }}
              <button type="button" class="tc-filtro-x" :disabled="busca.pagina >= busca.ultima" @click="buscarItems(busca.pagina + 1, true)">›</button>
            </div>
          </div>
        </div>

        <!-- #1052 — «Esperan tu merge»: terminados que esperan tu merge, ordenados por cuántos frenados libera.
             Solo lectura. En vivo con cada recarga de la Torre (antes, foto diaria del digest). -->
        <div v-if="mergesTotal" class="tc-card tc-merge-card">
          <h2 class="tc-h2">🔀 Esperan tu merge ({{ mergesTotal }})</h2>
          <div class="tc-meta">Liberarían {{ mergesLiberan }} {{ mergesLiberan === 1 ? 'item frenado' : 'items frenados' }} por dependencias. Ordenados por cuántos libera cada uno.</div>
          <div v-if="mergesTotal > mergesPendientes.length" class="tc-meta tc-trunc">Mostrando los primeros {{ mergesPendientes.length }}; hay {{ mergesTotal }} en total.</div>
          <ul class="tc-merge-lista">
            <li v-for="m in mergesPendientes" :key="m.id">
              <span class="tc-idnum">#{{ m.id }}</span> {{ m.title }}
              <b class="tc-merge-n" :title="'Libera ' + m.desbloquea + ' item(s) frenado(s) por dependencias'">libera {{ m.desbloquea }}</b>
            </li>
          </ul>
        </div>

        <!-- Bandeja: requiere_irving -->
        <div class="tc-card">
          <!-- #1030 — una sola lista: decisiones, respuestas e insumos, cada fila con su etiqueta. -->
          <h2 class="tc-h2">⚑ Tu bandeja (<template v-if="bandejaTruncada">{{ cola.length }} de {{ contadores.total }}</template><template v-else>{{ cola.length }}</template> + {{ insumosPlanos.length }})</h2>
          <div class="tc-meta tc-bandeja-cuenta">{{ cola.length }} {{ cola.length === 1 ? 'decisión' : 'decisiones' }} · {{ insumosPlanos.length }} {{ insumosPlanos.length === 1 ? 'insumo' : 'insumos' }}</div>
          <!-- Si el servidor recortó la lista, se dice; jamás se enseña un número que no cuadre
               con las bombitas del sidebar. -->
          <div v-if="bandejaTruncada" class="tc-meta tc-trunc">Mostrando los primeros {{ cola.length }}; hay {{ contadores.total }} en total.</div>
          <!-- #507 — con el autopilot decidiendo lo respaldado, aquí solo debe quedar lo que de
               verdad necesita a Irving. -->
          <div class="tc-meta tc-bandeja-sub">Solo lo indispensable: el autopilot ya resolvió lo que traía respaldo suficiente.</div>
          <div v-if="moduloFiltro" class="tc-filtro-aviso">
            Filtrando por <b>{{ moduloFiltroLabel }}</b> ({{ colaFiltrada.length }} de {{ cola.length }})
            <button type="button" class="tc-filtro-x" @click="filtrarModulo(null)">✕</button>
          </div>
          <div v-if="!cola.length && !insumosPlanos.length" class="tc-meta">Nada requiere tu decisión ni un insumo tuyo ahora. ✓</div>
          <div v-else-if="!colaFiltrada.length && !insumosFiltrados.length" class="tc-meta">Ningún item de ese módulo en tu bandeja.</div>
          <div v-for="it in colaFiltrada" :key="it.id" :id="'tc-item-' + it.id" class="tc-inbox-item tc-inbox-compact" :class="{ 'tc-highlight': highlightId === it.id, 'tc-inbox-rev': itemEnRevision && itemEnRevision.id === it.id }">
            <span class="tc-tag" :class="lvClass(it.nivel_riesgo)">{{ it.nivel_riesgo || '—' }}</span>
            <div class="tc-inbox-body">
              <!-- #477: tarjeta COMPACTA para TODA "Tu bandeja" (no solo nivel_riesgo=C: la bandeja
                   también trae B/sin-clasificar vía [BLOCKED-/PARKED-] o requiere_irving directo —
                   ver RoadmapItem::scopeBandeja) — encabezado corto + título, sin párrafos largos -->
              <div class="tc-t-compact">
                <span class="tc-idnum">#{{ it.id }}</span>
                <span class="tc-tipo" :class="'tc-tipo-' + tipoBandeja(it).clave">{{ tipoBandeja(it).label }}</span>
                <span class="tc-badge tc-badge-dec">{{ estadoLabelItem(it) }}</span>
                <span class="tc-prio" :class="'tc-prio-' + (it.priority || 'none')">{{ prioLabel(it.priority) }}</span>
                <span v-if="it.modulo" class="tc-modulo-chip">{{ it.modulo }}</span>
                <!-- Reanudaciones por timeout: a la 2ª el item dejó de reanudarse solo. Verlo es
                     la señal de "esto es más grande que una vuelta, hay que dividirlo". -->
                <!-- El item se declara un nivel y el clasificador calculó otro. No lo obedece: lo
                     muestra, porque es la señal de que el clasificador pudo equivocarse. -->
                <!-- Camino que tomó en la puerta de nacimiento. Se nota a propósito: aflojar ahí
                     acerca el item al camino normal, y hay que poder auditar si algo se coló. -->
                <span v-if="it.frontera_valvula === 'mencion'" class="tc-modulo-chip" style="border-color:var(--tc-ok);color:var(--tc-ok)"
                      title="La válvula de nacimiento leyó el término de frontera como MENCIÓN, no como acción: el item entró al camino normal (triaje → revisor → autopilot). NO nació auto-ejecutable.">
                  ⇢ mención
                </span>
                <span v-else-if="it.frontera_valvula === 'accion'" class="tc-modulo-chip" style="border-color:var(--tc-bad);color:var(--tc-bad)"
                      title="La válvula de nacimiento confirmó que el item TOCA la frontera dura: se retuvo, como siempre.">
                  ⛔ toca frontera
                </span>
                <span v-if="it.discrepancia_nivel" class="tc-modulo-chip" style="border-color:var(--tc-info);color:var(--tc-info)"
                      :title="'El item se declara nivel ' + it.nivel_declarado + ' y el clasificador calculó ' + it.nivel_riesgo + '. Se respeta el calculado; revisa si el clasificador se equivocó.'">
                  ⚠ dice {{ it.nivel_declarado }}
                </span>
                <span v-if="it.reanudaciones > 0" class="tc-modulo-chip" style="border-color:var(--tc-warn);color:var(--tc-warn)"
                      :title="'Se reanudó ' + it.reanudaciones + ' vez(ces) tras cortarse por timeout. A las 2 deja de reanudarse solo: el item es más grande que una vuelta.'">
                  ↻ {{ it.reanudaciones }}
                </span>
                <!-- 2A.3 — el freno ya no vive en el título: se pinta. El humano FRENA (rojo); el
                     del clasificador sólo INFORMA (ámbar) y el circuito lo despacha igual. -->
                <span v-if="it.origen_bloqueo === 'humano'" class="tc-frn tc-frn-hum"
                      :title="it.motivo_bloqueo || 'Freno puesto por ti: el circuito no lo toma.'">⛔ frenado por ti</span>
                <span v-else-if="it.origen_bloqueo === 'clasificador'" class="tc-frn tc-frn-cls"
                      :title="it.motivo_bloqueo || 'Aviso del clasificador de riesgo. No frena el despacho.'">⚠ aviso del clasificador</span>
                <!-- §5 — toca producción: no bloquea, pero no se puede descubrir tarde. -->
                <span v-if="it.toca_produccion" class="tc-frn tc-frn-prod"
                      :title="'Este item referencia producción (' + it.toca_produccion + '). No se bloquea; queda avisado.'">🏭 toca prod</span>
                <!-- CIRC-02c Fase 2 (#9991140) — badge rojo gemelo del banner watchdog de arriba,
                     directo en la tarjeta del item afectado. -->
                <span v-if="watchdogPendienteIds.has(it.id)" class="tc-frn tc-frn-hum"
                      title="Tiene una respuesta con ejecutar=true sin consumir hace más de 60 min.">⏱ respuesta sin consumir</span>
              </div>
              <!-- #652 — LO PRIMERO QUE SE LEE ES EL TICKET EN LLANO, no su título técnico.
                   Esta bandeja se revisa a diario y se decide sobre ella; escrita para la máquina,
                   el costo de traducirla lo pagaba Irving en cada pasada. El texto técnico NO
                   desaparece: baja al desplegable de aquí abajo, a un clic.
                   Sin `resumen_natural` (item viejo o traducción fallida) se pinta el título de
                   siempre — la tarjeta nunca se queda muda. -->
              <div v-if="it.resumen_natural" class="tc-titulo-nat">{{ it.resumen_natural }}</div>
              <div v-else class="tc-titulo-c">{{ it.title }}</div>

              <!-- El título técnico, disponible sin estorbar: es el que se busca, el que se cita
                   entre nosotros y el que hay que ver para saber de qué habla el resumen. -->
              <div v-if="it.resumen_natural" class="tc-tec-wrap">
                <button type="button" class="tc-tec-toggle" @click="tecOpen[it.id] = !tecOpen[it.id]">
                  {{ tecOpen[it.id] ? 'Ocultar título técnico ▲' : 'Ver título técnico ▼' }}
                </button>
                <div v-if="tecOpen[it.id]" class="tc-tec-panel">{{ it.title }}</div>
              </div>

              <!-- #432 Fase 3 — brief COMPLETO: TODAS las preguntas del item juntas, cada una con sus
                   opciones. #431: objetos {clave,texto,recomendada}; se marca por CLAVE estable.
                   Verde = RECOMENDADA; anillo = SELECCIONADA. Una sola Aprobar responde todo. -->
              <!-- #507 sub-paso 4 — UNA PREGUNTA A LA VEZ. Antes se apilaban todas y una sola
                   "Aprobar" respondía todo, que es justo donde se decide sin leer. Ahora se navega
                   con "Pregunta X de Y" (o desde el índice del sidebar) y Aprobar no se habilita
                   hasta responderlas todas. -->
              <div v-if="it.preguntas && it.preguntas.length" class="tc-preguntas">
                <div class="tc-dec-head">
                  <span class="tc-dec-label">Decisión requerida</span>
                  <span v-if="it.preguntas.length > 1" class="tc-preg-nav">
                    <button type="button" class="tc-preg-arrow" :disabled="pregIdx(it) === 0"
                            title="Pregunta anterior" @click="pregPrev(it)">‹</button>
                    <span class="tc-preg-cnt">Pregunta {{ pregIdx(it) + 1 }} de {{ it.preguntas.length }}</span>
                    <button type="button" class="tc-preg-arrow" :disabled="pregIdx(it) >= it.preguntas.length - 1"
                            title="Siguiente pregunta" @click="pregNext(it)">›</button>
                  </span>
                  <span v-if="faltanPreguntas(it)" class="tc-preg-falta">faltan {{ faltanPreguntas(it) }} por responder</span>
                  <span v-else class="tc-preg-ok">todas respondidas ✓</span>
                </div>
                <div v-if="pregActual(it)" class="tc-pregunta">
                  <div v-if="pregActual(it).pregunta || pregActual(it).fase" class="tc-pregunta-t">
                    <span v-if="it.preguntas.length > 1" class="tc-pregunta-num">{{ pregIdx(it) + 1 }}.</span>{{ preguntaNat(it, pregActual(it)) }}
                    <span v-if="pregActual(it).fase" class="tc-fase-badge">se decide en {{ pregActual(it).fase }}</span>
                  </div>
                  <div v-if="pregActual(it).opciones && pregActual(it).opciones.length" class="tc-opts">
                    <button
                      v-for="op in pregActual(it).opciones" :key="op.clave" type="button"
                      class="tc-opt"
                      :class="{ 'tc-opt-sel': selPreg(it.id, pregActual(it).id) === op.clave, 'tc-opt-rec': op.recomendada }"
                      @click="elegirOpcion(it, pregActual(it), op)">
                      <span v-if="op.recomendada" class="tc-opt-badge">RECOMENDADA</span>{{ opcionNat(it, pregActual(it), op) }}<span
                        v-if="op.confianza" class="tc-opt-meta">confianza {{ op.confianza }}<template v-if="op.reversible === true"> · reversible</template><template v-else-if="op.reversible === false"> · no reversible</template></span></button>
                  </div>

                  <!-- #652 p2 — el brief ORIGINAL, palabra por palabra. La traducción ayuda a leer;
                       esto es lo que de verdad se autoriza, y tiene que poder verificarse. -->
                  <div v-if="hayPregNat(it, pregActual(it))" class="tc-tec-wrap">
                    <button type="button" class="tc-tec-toggle" @click="pregTecOpen[it.id] = !pregTecOpen[it.id]">
                      {{ pregTecOpen[it.id] ? 'Ocultar texto original ▲' : 'Ver texto original del brief ▼' }}
                    </button>
                    <div v-if="pregTecOpen[it.id]" class="tc-tec-panel">
                      <div><b>{{ pregActual(it).pregunta }}</b></div>
                      <div v-for="op in pregActual(it).opciones" :key="'t-' + op.clave" style="margin-top:6px">· {{ op.texto }}</div>
                    </div>
                  </div>
                  <!-- #1069 — «otra respuesta»: si ninguna opción sirve, texto libre; cuenta como respondida. -->
                  <div v-if="pregActual(it).opciones && pregActual(it).opciones.length" class="tc-otra"
                       :class="{ 'tc-otra-sel': selPreg(it.id, pregActual(it).id) === 'otra' }">
                    <input v-model="libre[it.id + ':' + pregActual(it).id]" class="tc-seg-in" type="text"
                           :placeholder="pregActual(it).respuesta_libre ? pregActual(it).respuesta_libre : 'Otra respuesta…'"
                           @keyup.enter="elegirLibre(it, pregActual(it))" />
                    <button type="button" class="tc-btn tc-btn-mut"
                            :disabled="!(libre[it.id + ':' + pregActual(it).id] || '').trim()"
                            @click="elegirLibre(it, pregActual(it))">Responder con esto</button>
                  </div>
                </div>
              </div>
              <!-- #437 — semáforo "brief pendiente": el gate async encoló proponer-opciones en
                   background al escalar; hasta que ese job escriba `preguntas` no hay nada que
                   responder aquí. Ya no se limita a nivel C (el gate corre para toda la bandeja). -->
              <div v-else class="tc-noopts">Brief pendiente — el circuito está preparando las preguntas y opciones (puede tardar unos segundos)…</div>

              <!-- CIRC-02c Fase 2 (#9991140) — hilo de SOLO LECTURA de las respuestas ya dadas a
                   este item (roadmap_item_respuestas, CIRC-02b), en orden cronológico. NO es el
                   panel de responder (ese es #9991017, TODO(CIRC-02b) en TorreArbolNodo.vue). -->
              <div v-if="it.respuestas && it.respuestas.length" class="tc-resp-wrap">
                <div class="tc-resp-head">Respuestas ({{ it.respuestas.length }})</div>
                <div v-for="r in it.respuestas" :key="r.id" class="tc-resp-row">
                  <span class="tc-resp-badge" :class="respEstadoClase(r)">{{ respEstadoLabel(r) }}</span>
                  <span class="tc-resp-autor">{{ r.autor }}</span>
                  <span class="tc-resp-fecha">{{ rel(r.created_at) }}</span>
                  <div class="tc-resp-cuerpo">{{ r.cuerpo }}</div>
                </div>
              </div>
              <!-- Auditor (b): item sin NINGUNA respuesta y ya marcado por el watchdog de 7 días. -->
              <div v-else-if="sinRespuestaDias(it.id) !== null" class="tc-resp-empty-auditor">
                ⏳ Auditor: sin respuesta hace {{ sinRespuestaDias(it.id) }} día{{ sinRespuestaDias(it.id) === 1 ? '' : 's' }}
              </div>

              <textarea v-model="coment[it.id]" class="tc-coment" rows="2" placeholder="Comentario (opcional)…"></textarea>
              <label class="tc-solo-coment"><input type="checkbox" v-model="soloComentario[it.id]"> Solo comentario — no ejecutar todavía</label>

              <div class="tc-actions">
                <button class="tc-btn tc-btn-voz" :title="hablando === it.id ? 'Detener' : 'Escuchar el resumen'" @click="leer(it)">{{ hablando === it.id ? '⏹ Detener' : '🔊 Escuchar' }}</button>
                <button class="tc-btn tc-btn-ver" :title="it.modulo_url ? ('Abrir ' + (it.modulo || 'la pantalla del módulo') + ' en pestaña nueva') : 'Abrir la Torre en pestaña nueva'" @click="verMas(it)">🔎 Ver más</button>
                <button class="tc-btn tc-btn-ok" :disabled="deciding === it.id || faltanPreguntas(it) > 0"
                  :title="faltanPreguntas(it) ? ('Responde las ' + faltanPreguntas(it) + ' pregunta(s) pendientes antes de aprobar') : 'Aprobar con las respuestas dadas'"
                  @click="decidir(it, 'aprobar')">✓ Aprobar</button>
                <button class="tc-btn tc-btn-no"  :disabled="deciding === it.id" @click="decidir(it, 'rechazar')">✕ Rechazar</button>
                <button class="tc-btn tc-btn-mut" :disabled="deciding === it.id" @click="decidir(it, 'comentar')">💬 Comentar</button>
                <button class="tc-btn tc-btn-mut" :disabled="deciding === it.id" @click="decidir(it, 'cerrar')">✔ Cerrar</button>
                <button class="tc-btn tc-btn-mut" :disabled="deciding === it.id" @click="decidir(it, 'cancelar')">⊘ Cancelar</button>
                <button class="tc-btn tc-btn-seg" :disabled="deciding === it.id" @click="toggleSeg(it)">＋ Seguimiento</button>
                <button v-if="canDisparar" class="tc-btn tc-btn-urg" :class="{ 'tc-btn-urg-on': it.urgente }"
                  :disabled="urgiendo === it.id" @click="marcarUrgente(it)"
                  :title="it.urgente ? 'Quitar urgente' : 'Decisión urgente: subir al tope de tu bandeja (no ejecuta)'">
                  {{ urgiendo === it.id ? '⏳' : (it.urgente ? '🔥 Decisión ✓' : '🔥 Decisión urgente') }}</button>
                <span v-if="deciding === it.id" class="tc-meta">Guardando…</span>
                <span v-if="aviso[it.id]" class="tc-aviso" :class="'tc-aviso-' + aviso[it.id].tipo">{{ aviso[it.id].texto }}</span>
              </div>

              <!-- #477: descripción completa colapsada por defecto (toda "Tu bandeja" es compacta) -->
              <div v-if="tieneDescExtendida(it)" class="tc-desc-wrap">
                <button type="button" class="tc-desc-toggle" @click="descOpen[it.id] = !descOpen[it.id]">
                  {{ descOpen[it.id] ? 'Ocultar descripción ▲' : 'Ver descripción ▼' }}
                </button>
                <div v-if="descOpen[it.id]" class="tc-desc-panel">
                  <div v-if="it.description" class="tc-desc-block"><b>Descripción completa</b><p>{{ it.description }}</p></div>
                  <div v-if="it.alcance_autorizado" class="tc-desc-block"><b>Alcance</b><p>{{ it.alcance_autorizado }}</p></div>
                  <div v-if="it.fuera_de_alcance" class="tc-desc-block"><b>Fuera de alcance</b><p>{{ it.fuera_de_alcance }}</p></div>
                  <div v-if="it.recomendacion" class="tc-desc-block"><b>Contexto técnico / observaciones</b><p class="tc-desc-pre">{{ it.recomendacion }}</p></div>
                </div>
              </div>

              <!-- Crear seguimiento vinculado (#320) -->
              <div v-if="segOpen[it.id]" class="tc-seg">
                <input v-model="seg[it.id].titulo" class="tc-seg-in" placeholder="Título del ítem de seguimiento…" />
                <textarea v-model="seg[it.id].descripcion" class="tc-seg-in" rows="2" placeholder="Descripción (prellenada con el contexto)…"></textarea>
                <div class="tc-seg-row">
                  <select v-model="seg[it.id].nivel" class="tc-seg-sel">
                    <option value="">nivel…</option><option>A</option><option>B</option><option>C</option>
                  </select>
                  <label class="tc-seg-chk"><input type="checkbox" v-model="seg[it.id].cerrar"> cerrar #{{ it.id }} al crear</label>
                  <button class="tc-btn tc-btn-ok" :disabled="deciding === it.id || !seg[it.id].titulo" @click="crearSeguimiento(it)">Crear seguimiento</button>
                </div>
              </div>
            </div>
          </div>

          <!-- #9990906 (CIRC-03 Fase C) — insumos: items detenidos hasta que les traigas algo MATERIAL
               (credencial, hardware, sesión presencial, autorización, frontera de producción; clasificado
               vía motivo_espera), no una decisión que elegir. #1030 — antes era una tarjeta aparte con
               acordeón por tipo; ahora van en esta misma lista, después de las decisiones, y el tipo
               queda en la etiqueta «Insumo · …». -->
          <div v-for="it in insumosFiltrados" :key="'ins-' + it.id" class="tc-inbox-item tc-inbox-compact tc-inbox-insumo">
            <span class="tc-tag" :class="lvClass(it.nivel_riesgo)">{{ it.nivel_riesgo || '—' }}</span>
            <div class="tc-inbox-body">
              <div class="tc-t-compact">
                <span class="tc-idnum">#{{ it.id }}</span>
                <span class="tc-tipo tc-tipo-insumo">Insumo · {{ it.grupo_label }}</span>
                <span v-if="it.modulo" class="tc-modulo-chip">{{ it.modulo }}</span>
              </div>
              <div class="tc-titulo-c">{{ it.title }}</div>
              <div v-if="it.que_falta" class="tc-meta" style="margin-top:3px">{{ it.que_falta }}</div>
              <div class="tc-actions" style="margin-top:6px">
                <button class="tc-btn tc-btn-ver" @click="verMas(it)">🔎 Ver</button>
              </div>
            </div>
          </div>
        </div>

        <!-- FASE 1 — Cambios para que Irving pruebe (validación funcional, no código) -->
        <div class="tc-card" v-if="cambiosValidacion.length">
          <h2 class="tc-h2">✅ Cambios para que Irving pruebe ({{ cambiosValidacion.length }})</h2>
          <div class="tc-meta" style="margin-bottom:8px">Revisa el <b>resultado</b>, no el código. Pruébalo y dinos si funciona.</div>
          <div v-for="c in cambiosValidacion" :key="c.id" :id="'tc-val-' + c.id" class="tc-val">
            <div class="tc-val-head">
              <span class="tc-idnum">#{{ c.id }}</span>
              <span class="tc-tag" :class="lvClass(c.nivel_riesgo)">{{ c.nivel_riesgo || '—' }}</span>
              <b>{{ c.title }}</b>
              <span v-if="c.modulo" class="tc-modulo-chip">{{ c.modulo }}</span>
            </div>
            <div class="tc-val-grid">
              <div v-if="c.que_se_pidio"><span class="tc-val-k">Qué se pidió</span>{{ c.que_se_pidio }}</div>
              <div v-if="c.que_se_hizo"><span class="tc-val-k">Qué se hizo</span>{{ c.que_se_hizo }}</div>
              <div v-if="c.como_probar"><span class="tc-val-k">Cómo probarlo</span>{{ c.como_probar }}</div>
              <div v-if="c.resultado_esperado"><span class="tc-val-k">Resultado esperado</span>{{ c.resultado_esperado }}</div>
              <div v-if="c.que_no_se_toco"><span class="tc-val-k">Qué no se tocó</span>{{ c.que_no_se_toco }}</div>
              <div><span class="tc-val-k">Riesgo</span>{{ c.riesgo }}</div>
              <!-- #1003 §6 — "Integrado" solo si de verdad pasó por un merge de rama (hay commit); si
                   se cerró por commit directo (sin rama), decirlo como "Cerrado" evita que se lea como
                   contradicción con el badge "sin mergear" de Integración de ramas. -->
              <div><span class="tc-val-k">{{ c.merge_commit ? 'Integrado' : 'Cerrado' }}</span>{{ rel(c.integrado_at) }}<span v-if="c.merge_commit"> · {{ c.merge_commit.slice(0,10) }}</span></div>
            </div>
            <div class="tc-val-actions">
              <button v-if="c.enlace_probar" class="tc-btn tc-btn-ver" @click="abrirYProbar(c)">🔎 Abrir y probar</button>
              <span v-else class="tc-meta" title="No se identificó una pantalla real para este cambio (sin enlace_revision ni módulo con URL registrada)">🚫 Sin pantalla identificada</span>
              <button class="tc-btn tc-btn-ok" :disabled="valBusy === c.id" @click="validarFunciona(c)">✓ Funciona correctamente</button>
              <button class="tc-btn tc-btn-warn" :disabled="valBusy === c.id" @click="reportarProblema(c)">⚠ Reportar problema</button>
            </div>
          </div>
        </div>

        <!-- #1136 — Aprobados para la siguiente versión (marcado_version): escondidos hasta abrirlos. -->
        <div class="tc-card" v-if="aprobadosVersion.length">
          <button type="button" class="tc-colapsa" :aria-expanded="aprobadosAbierto ? 'true' : 'false'" @click="aprobadosAbierto = !aprobadosAbierto">
            <span class="tc-colapsa-caret" aria-hidden="true">{{ aprobadosAbierto ? '▾' : '▸' }}</span>
            <span class="tc-h2 tc-colapsa-t">📦 Aprobados para la siguiente versión ({{ aprobadosVersion.length }})</span>
          </button>
          <div v-show="aprobadosAbierto">
            <div v-for="a in aprobadosVersion" :key="a.id" class="tc-ev">
              <span class="tc-idnum">#{{ a.id }}</span> <b>{{ a.title }}</b>
              <span v-if="a.modulo" class="tc-modulo-chip">{{ a.modulo }}</span>
            </div>
          </div>
        </div>

        <!-- #878 — DECIDIDO SIN TI. La contraparte de la auto-decisión: no una espera previa,
             sino la reversibilidad posterior. Lista corta, legible en diez segundos. -->
        <!-- #1030 — colapsado por defecto, con el contador visible en el título. -->
        <div class="tc-card">
          <button type="button" class="tc-colapsa" :aria-expanded="decididoAbierto ? 'true' : 'false'" @click="decididoAbierto = !decididoAbierto">
            <span class="tc-colapsa-caret" aria-hidden="true">{{ decididoAbierto ? '▾' : '▸' }}</span>
            <span class="tc-h2 tc-colapsa-t">🤖 Decidido sin ti ({{ decisionesAuto.length }})</span>
          </button>
          <div v-show="decididoAbierto">
          <div class="tc-meta" style="margin:4px 0 10px">
            Lo que la máquina resolvió sola. Si alguna estuvo mal, deshazla aquí.
          </div>
          <div v-if="!decisionesAuto.length" class="tc-meta">Nada se decidió solo todavía. ✓</div>
          <div v-for="d in decisionesAuto" :key="d.item_id" class="tc-ev">
            <div>
              <b>{{ d.decidio }}</b> decidió <b>{{ d.que_decidio }}</b> sobre el
              <b>#{{ d.item_id }}</b> — {{ d.porque }}
            </div>
            <div class="tc-meta" style="margin-top:3px">
              {{ d.title }}
              <span v-if="d.nivel_riesgo"> · nivel {{ d.nivel_riesgo }}</span>
              <span v-if="d.cuando"> · {{ hace(d.cuando) }}</span>
              <span v-if="d.trabajo_en_curso"> · ⚙ {{ d.terminal || 'una terminal' }} ya lo trabaja</span>
              <span v-if="d.ya_deshecha"> · ↩ ya la deshiciste</span>
            </div>
            <div class="tc-actions" style="margin-top:6px">
              <button class="tc-btn tc-btn-ver" @click="verItemAuto(d)">🔎 Ver</button>
              <button v-if="d.puede_deshacer" class="tc-btn tc-btn-warn"
                      :disabled="deshaciendo === d.item_id"
                      @click="deshacerAuto(d)">
                {{ deshaciendo === d.item_id ? 'Deshaciendo…' : '↩ Deshacer' }}
              </button>
            </div>
            <div v-if="deshacerMsg[d.item_id]" class="tc-meta" style="margin-top:4px">{{ deshacerMsg[d.item_id] }}</div>
          </div>
          </div>
        </div>

      </div>

      <!-- #1030 — DETALLE TÉCNICO. Todo lo que no es «lo que te toca» vive aquí, cerrado por defecto.
           Cada bloque conserva su título y su contenido; solo cambió de lugar. -->
      <div id="tc-detalle" class="tc-card tc-detalle">
        <button type="button" class="tc-colapsa" :aria-expanded="detalleAbierto ? 'true' : 'false'" @click="toggleDetalle">
          <span class="tc-colapsa-caret" aria-hidden="true">{{ detalleAbierto ? '▾' : '▸' }}</span>
          <span class="tc-h2 tc-colapsa-t">🔧 Detalle técnico</span>
          <span class="tc-meta tc-detalle-hint">por qué no avanza · trabajando ahora · autopilot · conteos · actividad · ejecuciones · cola · riesgo · acoplamiento · válvula · adjuntos</span>
        </button>
        <div v-show="detalleAbierto" class="tc-detalle-body">
        <!-- #880 — Épica #874 Fase 2: POR QUÉ NO AVANZA. Convierte "no se mueve y no sé por qué"
             en una frase (columnas reales: bloqueado_por_bucle, consulta_supervisor, colision_pausada_por,
             esperando_merge_irving, reap_count). Solo LECTURA por ahora: ninguna de estas señales
             tiene todavía una acción reversible propia expuesta por API — cuando exista, aquí va su botón. -->
        <div id="tc-noavanza" class="tc-card">
          <h2 class="tc-h2">🚧 Por qué no avanza ({{ noAvanza.length }})</h2>
          <div class="tc-meta" style="margin:-6px 0 10px">
            Items con una señal real de estancamiento, no solo "lleva rato ahí".
          </div>
          <div v-if="!noAvanza.length" class="tc-meta">Nada estancado detectado ahora. ✓</div>
          <div v-for="it in noAvanza" :key="it.id" class="tc-ev">
            <div>
              <span class="tc-idnum">#{{ it.id }}</span> <b>{{ it.title }}</b>
            </div>
            <div class="tc-meta" style="margin-top:3px">{{ it.porque_no_avanza }}</div>
            <div class="tc-meta" style="margin-top:2px">
              <span v-if="it.modulo">{{ it.modulo }} · </span>{{ it.estado_aprobacion }}<span v-if="it.updated_at"> · {{ hace(it.updated_at) }}</span>
            </div>
            <div class="tc-actions" style="margin-top:6px">
              <button class="tc-btn tc-btn-ver" @click="verMas(it)">🔎 Ver</button>
            </div>
          </div>
        </div>

    <!-- Visor "Trabajando ahora" (#349): stepper de fases por sesión + resumen de la vuelta -->
    <torre-trabajando-ahora :sesiones="sesiones" :resumen="resumenUltima" :now-ms="nowMs" :pausado="pausado" :dark="darkMode" />

    <!-- #1880 — el watchdog solo avisa si a storage le faltan permisos (php-fpm daría 500). -->
    <div v-for="(a, i) in alertasStorage" :key="'storage-' + i" class="tc-alert">⚠️ <b>{{ a.detalle }}</b></div>

    <!-- CIRC-02c Fase 2 (#9991140) — watchdog del hilo de respuestas (RespuestasWatchdogService,
         Fase 1 #9991139): respuestas con ejecutar=true sin consumir hace >60 min con el circuito
         corriendo — señal de que una terminal debió tomarlas y no lo hizo. -->
    <div v-if="watchdogRespuestas.pendientes_60min.length" class="tc-alert">
      ⏱ <b>{{ watchdogRespuestas.pendientes_60min.length }} respuesta(s) sin consumir hace más de 60 min</b> — el circuito está corriendo y nadie las tomó.
      <div class="tc-watchdog-list">
        <button v-for="(r, i) in watchdogRespuestas.pendientes_60min" :key="r.item_id + '-' + i"
          type="button" class="tc-watchdog-row" @click="irWatchdogItem(r.item_id)">
          #{{ r.item_id }} · {{ r.title || 'item' }} — {{ r.autor }} hace {{ r.minutos }} min
        </button>
      </div>
    </div>

    <!-- #507 sub-paso 4 — AUTOPILOT: qué decide solo, qué te consulta y qué lleva hecho hoy.
         El kill switch NO se duplica aquí a propósito: vive en la barra de arriba, siempre visible. -->
    <div class="tc-ap" :class="{ 'tc-ap-off': !autopilot.enabled, 'tc-ap-pausa': pausado }">
      <div class="tc-ap-l">
        <span class="tc-ap-dot" :class="autopilot.enabled && !pausado ? 'tc-ap-on' : 'tc-ap-dim'"></span>
        <b class="tc-ap-t">Autopilot {{ !autopilot.enabled ? 'apagado' : (pausado ? 'en pausa' : 'activo') }}</b>
        <span class="tc-ap-pol">
          decide solo hasta <b>nivel {{ autopilot.max_nivel }}</b> con confianza <b>{{ autopilot.umbral_confianza }}</b><template v-if="autopilot.requiere_reversible"> y marcado reversible</template>. Lo demás te lo pregunta.
        </span>
      </div>
      <div class="tc-ap-r">
        <span class="tc-ap-kpi"><b>{{ autopilot.auto_hoy }}</b> auto-ejecutados hoy</span>
        <span class="tc-ap-kpi" title="Items que el circuito puede ejecutar solo, sin pedirte nada. Si el número es alto y no baja, revisa que haya terminales libres trabajando."><b>{{ kpi(autoEjecutables, 'auto_ejecutables') }}</b> en cola</span>
        <span class="tc-ap-kpi tc-ap-kpi-dec" title="Items que esperan una decisión tuya. Si crece, ábrelos en «Lo que te toca»: mientras no los resuelvas, no avanzan."><b>{{ cola.length }}</b> te esperan</span>
        <!-- #791 — decisiones MUDAS de los últimos 7 días (foto de `circuito:digest`), con la
             referencia del "antes" para leer la tendencia sin repetir el barrido a mano. -->
        <span v-if="digest" class="tc-ap-kpi tc-ap-kpi-digest" :class="{ 'tc-ap-kpi-ok': digest.mudas === 0 }" :title="AYUDA_MUDAS + digestTitle">
          <b>{{ digest.mudas }}</b> mudas 7d <span class="tc-ap-kpi-sub">(antes {{ digest.mudas_baseline_vivos }})</span>
        </span>
        <span v-else class="tc-ap-kpi tc-ap-kpi-sub" title="El digest diario aún no corrió">— mudas 7d</span>
        <!-- #627 — seguimiento general (foto del digest): abiertos / cerrados hoy / atorados. -->
        <span v-if="digest && digest.seguimiento" class="tc-ap-kpi tc-ap-kpi-sub"
              :title="AYUDA_SEGUIMIENTO + (digest.seguimiento.merges_pendientes || []).slice(0, 8).map(m => '#' + m.id + ' desbloquea ' + m.desbloquea).join('\n')">
          <b>{{ digest.seguimiento.abiertos }}</b> abiertos · {{ digest.seguimiento.avanzaron }} cerrados hoy · {{ digest.seguimiento.atorados }} atorados
        </span>
        <!-- 2A.4 — FRENOS QUE PUSO IRVING. No caducan solos (son decisiones suyas, no consejos del
             clasificador): esto es el recordatorio. El tooltip trae los que acumulan más
             aprobaciones mudas, que es donde decidió una cosa y quiere otra. -->
        <span v-if="digest && digest.frenos_humanos" class="tc-ap-kpi tc-ap-kpi-freno" :title="AYUDA_FRENOS + frenosTitle">
          <b>{{ digest.frenos_humanos }}</b> frenos tuyos
        </span>
        <!-- #807 — la unica senal que NO se puede confundir con prudencia. Solo aparece cuando hay
             algo que decir: con la IA sana no ocupa espacio; con la IA caida es lo primero que se ve.
             Un proceso programado que dejo de latir se pinta igual (#808). -->
        <span v-if="digest && digest.sin_modelo" class="tc-ap-kpi tc-ap-kpi-roto" :title="AYUDA_SIN_MODELO + sinModeloTitle">
          <b>{{ digest.sin_modelo }}</b> escalaron SIN MODELO
        </span>
        <span v-if="digest && digest.procesos_mudos && digest.procesos_mudos.length"
              class="tc-ap-kpi tc-ap-kpi-roto" :title="AYUDA_PROCESOS + procesosMudosTitle">
          <b>{{ digest.procesos_mudos.length }}</b> proceso(s) sin latir
        </span>
      </div>
      <!-- #1048 — ayuda en llano: qué significa cada indicador y qué hacer si el número es alto. -->
      <div class="tc-ap-ayuda">
        <div v-if="digest && digest.mudas"><b>mudas 7d:</b> aprobaciones que se quedaron sin ejecutar y nadie avisó. Si sube, revisa esos items.</div>
        <div v-if="digest && digest.seguimiento"><b>atorados:</b> items abiertos que llevan tiempo sin moverse. Mira «Por qué no avanza».</div>
        <div v-if="digest && digest.frenos_humanos"><b>frenos tuyos:</b> items que tú detuviste a propósito y no se sueltan solos. Quita el freno si ya no aplica.</div>
        <div v-if="digest && digest.sin_modelo"><b>escalaron SIN MODELO:</b> el revisor no pudo consultar la IA y mandó todo a tu bandeja sin juzgarlo. Revisa la llave de Anthropic.</div>
        <div v-if="digest && digest.procesos_mudos && digest.procesos_mudos.length"><b>procesos sin latir:</b> tareas programadas que dejaron de correr. Revisa el cron o ejecuta <code>circuito:digest</code>.</div>
      </div>
    </div>

      <!-- KPIs por estado -->
      <div class="tc-kpis">
        <div class="tc-kpi" title="Todos los items de la Hoja de Ruta, sin filtrar (COUNT de roadmap_items)."><div class="tc-n">{{ kpi(total, 'resumen') }}</div><div class="tc-l">Items totales</div><div class="tc-bar" style="background:var(--tc-accent)"></div></div>
        <div class="tc-kpi" title="Cuenta estado_aprobacion = pendiente_revision: items nuevos que el revisor aún no tría."><div class="tc-n" style="color:var(--tc-slate)">{{ kpi(est('pendiente_revision'), 'resumen') }}</div><div class="tc-l">Pendiente revisión</div><div class="tc-bar" style="background:var(--tc-slate)"></div></div>
        <!-- #9990617: antes usaba est('requiere_irving') (conteo crudo GROUP BY estado, incluía
             items status=done ya cerrados) y no cuadraba con la lista de abajo. Ahora usa
             resumenCola.espera_decision, que viene del MISMO scope bandeja() que arma `cola`
             (RoadmapController::torre(), misma respuesta) — nunca puede desincronizarse de la lista. -->
        <div class="tc-kpi" title="Cuenta la bandeja accionable: items en requiere_irving que esperan una DECISIÓN tuya (no incluye los que esperan un insumo ni los ya cerrados)."><div class="tc-n" style="color:var(--tc-warn)">{{ kpi(resumenCola.espera_decision ?? cola.length, 'resumen_cola') }}</div><div class="tc-l">Requiere Irving</div><div class="tc-bar" style="background:var(--tc-warn)"></div></div>
        <!-- #9990912 — KPI hermano del anterior: cuánto de la bandeja espera un INSUMO material
             (credencial/hardware/sesión/autorización/frontera), no una decisión. Mismo bloque
             'resumen_cola' (ya viene en la respuesta de torre() desde #9990906), tinte ámbar
             propio (tc-kpi-insumo) para no confundirse con "Requiere Irving". -->
        <div class="tc-kpi" title="Cuenta items de la bandeja que esperan un INSUMO material (credencial, hardware, sesión, autorización), no una decisión."><div class="tc-n tc-kpi-insumo">{{ kpi(resumenCola.espera_insumo, 'resumen_cola') }}</div><div class="tc-l">Esperan un insumo</div><div class="tc-bar tc-kpi-insumo-bar"></div></div>
        <div class="tc-kpi" title="Items ya aprobados que esperan a que cierre otro item (depende_de abierto). No son de tu bandeja."><div class="tc-n tc-kpi-insumo">{{ kpi(resumenCola.espera_dependencia, 'resumen_cola') }}</div><div class="tc-l">Esperan dependencia</div><div class="tc-bar tc-kpi-insumo-bar"></div></div>
        <div class="tc-kpi" title="Cuenta estado_aprobacion = en_progreso (conteo crudo por estado). Incluye también los items con candado de desarrollo humano que tienen ese estado; hoy no hay un estado «en pausa» que los distinga."><div class="tc-n" style="color:var(--tc-info)">{{ kpi(est('en_progreso'), 'resumen') }}</div><div class="tc-l">En progreso<span v-if="pausado"> · en pausa</span></div><div class="tc-bar" style="background:var(--tc-info)"></div></div>
        <div class="tc-kpi" title="Cuenta estado_aprobacion = completado."><div class="tc-n" style="color:var(--tc-ok)">{{ kpi(est('completado'), 'resumen') }}</div><div class="tc-l">Completado</div><div class="tc-bar" style="background:var(--tc-ok)"></div></div>
        <!-- #9990622: estados que antes no tenían tarjeta (182 items invisibles) -->
        <div class="tc-kpi" title="Cuenta estado_aprobacion = aprobado_irving: aprobados por ti, listos para que una terminal los tome."><div class="tc-n" style="color:var(--tc-accent)">{{ kpi(est('aprobado_irving'), 'resumen') }}</div><div class="tc-l">Aprobado por Irving</div><div class="tc-bar" style="background:var(--tc-accent)"></div></div>
        <div class="tc-kpi" title="Cuenta estado_aprobacion = aprobado_revisor: aprobados por el revisor automático."><div class="tc-n" style="color:var(--tc-accent)">{{ kpi(est('aprobado_revisor'), 'resumen') }}</div><div class="tc-l">Aprobado por revisor</div><div class="tc-bar" style="background:var(--tc-accent)"></div></div>
        <div class="tc-kpi" title="Cuenta estado_aprobacion = cancelado más rechazado."><div class="tc-n" style="color:var(--tc-muted)">{{ kpi(est('cancelado') + est('rechazado'), 'resumen') }}</div><div class="tc-l">Cancelados/Rechazados</div><div class="tc-bar" style="background:var(--tc-muted)"></div></div>
        <!-- CIRC-02c Fase 2 (#9991140) — contador del watchdog de respuestas (RespuestasWatchdogService).
             Rojo si hay algo sin consumir/sin contestar; azul (tono "normal") si está en cero. -->
        <div class="tc-kpi">
          <div class="tc-n" :style="{ color: watchdogRespuestas.contador_pendientes > 0 ? 'var(--tc-bad)' : 'var(--tc-info)' }">{{ watchdogRespuestas.contador_pendientes }}</div>
          <div class="tc-l">Respuestas sin consumir</div>
          <div class="tc-bar" :style="{ background: watchdogRespuestas.contador_pendientes > 0 ? 'var(--tc-bad)' : 'var(--tc-info)' }"></div>
        </div>
      </div>
      <div class="tc-meta" style="margin-top:6px">Las tarjetas de estado (todas menos "Items totales") suman el Total. "Requiere Irving" muestra solo lo accionable.</div>

        <!-- Actividad reciente -->
        <div class="tc-card">
          <h2 class="tc-h2">Actividad reciente del circuito</h2>
          <div v-if="!actividad.length" class="tc-meta">Sin actividad reciente.</div>
          <div class="tc-feed">
            <div v-for="ev in actividad" :key="ev.id" class="tc-ev tc-ev-click" role="button" tabindex="0"
                 :title="'Abrir #' + ev.id + ' — ' + (ev.ubicacion || '')"
                 @click="openItem(ev)" @keyup.enter="openItem(ev)">
              <span class="tc-icn" :style="{ background: evColor(ev) }">{{ evIcon(ev) }}</span>
              <div class="tc-ev-main">
                <b>#{{ ev.id }} {{ ev.title }}</b><span v-if="ev.comentario"> — {{ ev.comentario }}</span>
                <div class="tc-ev-meta">
                  <span v-if="ev.nivel_riesgo" class="tc-ev-badge" :class="lvClass(ev.nivel_riesgo)">nivel {{ ev.nivel_riesgo }}</span>
                  <span class="tc-ev-badge tc-ev-estado">{{ estadoAprobLabel(ev.estado_aprobacion) }}</span>
                  <span v-if="ev.ubicacion" class="tc-ev-badge tc-ev-ubic">{{ ev.ubicacion }}</span>
                  <span v-if="ev.siguiente_accion" class="tc-ev-next">→ {{ ev.siguiente_accion }}</span>
                </div>
                <div class="tc-when">{{ rel(ev.cuando) }}<span v-if="ev.aprobado_por"> · {{ ev.aprobado_por }}</span></div>
              </div>
              <div class="tc-ev-actions">
                <button class="tc-btn tc-btn-ok" @click.stop="openItem(ev)">Abrir item</button>
                <button class="tc-btn tc-btn-ver" @click.stop="verRecorrido(ev)" title="Ver el detalle/recorrido del item en pestaña nueva">Ver recorrido</button>
              </div>
            </div>
          </div>
        </div>

      <!-- Ejecuciones del cron (#319) -->
      <div class="tc-card" style="margin-top:14px">
        <h2 class="tc-h2">Ejecuciones del circuito (cron)</h2>
        <div v-if="!ejecuciones.length" class="tc-meta">Sin ejecuciones registradas todavía.</div>
        <div v-for="e in ejecuciones" :key="e.id" class="tc-ejec">
          <span class="tc-tag" :class="e.pausado ? 'tc-lvC' : (e.ejecuto ? 'tc-lvA' : 'tc-lvNone')">
            {{ e.pausado ? 'pausa' : (e.ejecuto ? 'ejecutó' : 'propuso') }}
          </span>
          <div class="tc-ejec-body">
            <div class="tc-ejec-head">
              <span>{{ rel(e.started_at) }}</span> · <span>{{ e.modo }}</span>
              <span v-if="e.modelo"> · <span class="tc-tag-modelo">{{ e.modelo }}</span></span>
              · <span>{{ e.duracion_seg }}s</span>
              <span v-if="e.n_propuestas"> · {{ e.n_propuestas }} prop.</span>
              <span v-if="e.n_decisiones"> · {{ e.n_decisiones }} dec.</span>
              <span v-if="e.items_tocados && e.items_tocados.length"> · items {{ e.items_tocados.join(', ') }}</span>
              <span v-if="e.rc" class="tc-ejec-rc"> · rc={{ e.rc }}</span>
            </div>
            <div v-if="e.resumen" class="tc-s">{{ e.resumen }}</div>
          </div>
        </div>
      </div>

      <!-- #482: Cola ejecutable — pendientes/aprobados que el circuito corre por prioridad; 🔥 salta la fila
           Debajo de "Tu bandeja" (antes iba arriba del grid, encima de la bandeja) -->
      <div class="tc-card" style="margin-bottom:14px">
        <h2 class="tc-h2">▶ Cola ejecutable — lo que el circuito auto-corre</h2>
        <!-- #1030 paso B — la cola ya sale del MISMO cálculo que el despachador (queSigue): lo que toma en
             su próxima ronda y lo listo que espera turno de su módulo. Debajo, por qué no sale el resto. -->
        <div class="tc-aviso-1030 tc-aviso-1030-ok">
          Mismo cálculo que el despachador · <b>{{ resumenCola.sale_ahora ?? '—' }}</b> salen en la próxima ronda
          <template v-if="resumenCola.frenados && Object.keys(resumenCola.frenados).length">
            · frenados: <span v-for="(n, cod) in resumenCola.frenados" :key="cod" class="tc-frenado"><b>{{ n }}</b> {{ frenadoLabel(cod) }}</span>
          </template>
        </div>
        <!-- #1030 — aviso de «ocioso con cola» que vivía arriba; usa el mismo conteo de esta tarjeta. -->
        <div v-if="!pausado && !running && autoEjecutables > 0" class="tc-alert tc-alert-soft">
          ⏸ <b>Ocioso</b> — {{ kpi(autoEjecutables, 'auto_ejecutables') }} auto-ejecutable(s) en cola; el pool los tomará en segundos (o esperan que el revisor apruebe los B).
        </div>
        <div class="tc-execsum">
          <span class="tc-execsum-auto">{{ resumenCola.auto_ejecutables }} auto-ejecutables</span>
          <span class="tc-execsum-sep">·</span>
          <span class="tc-execsum-dec">{{ resumenCola.espera_decision }} esperan tu decisión</span>
          <template v-if="resumenCola.sin_clasificar"><span class="tc-execsum-sep">·</span><span class="tc-execsum-sin">{{ resumenCola.sin_clasificar }} sin clasificar</span></template>
          <!-- #958 (Fase 3 de #921) — contador clickeable: expande la lista título+fecha en vez de
               ser una gaveta ciega (los agendados están excluidos de "auto-ejecutables" arriba). -->
          <template v-if="agendados.count">
            <span class="tc-execsum-sep">·</span>
            <button type="button" class="tc-execsum-btn" :class="{ 'tc-execsum-btn-on': agendadosOpen }"
                    @click="agendadosOpen = !agendadosOpen"
                    :title="agendadosOpen ? 'Ocultar la lista de agendados' : 'Ver la lista de agendados'">
              📅 {{ agendados.count }} agendado{{ agendados.count === 1 ? '' : 's' }}{{ agendadosOpen ? ' ▲' : ' ▼' }}
            </button>
          </template>
        </div>
        <div class="tc-meta" style="margin:2px 0 10px">Solo A/B o ya aprobados por ti (los C/negocio están en tu bandeja). Ordenados por 🔥 urgente → prioridad (alta→media→baja) → antigüedad; el 🔥 salta la fila y dispara una vuelta ya.</div>
        <div v-if="agendadosOpen && agendados.items.length" class="tc-agendados-list">
          <div class="tc-meta" style="margin-bottom:6px">Fuera del pool hasta su fecha — <code>circuito:reactivar-agendados</code> los devuelve solo.</div>
          <div v-for="it in agendados.items" :key="it.id" class="tc-ev">
            <div><span class="tc-idnum">#{{ it.id }}</span> <b>{{ it.title }}</b></div>
            <div class="tc-meta" style="margin-top:2px">Agendado para {{ fechaCorta(it.agendado_para) }}</div>
            <div class="tc-actions" style="margin-top:4px">
              <button class="tc-btn tc-btn-ver" @click="verMas(it)">🔎 Ver</button>
            </div>
          </div>
        </div>
        <div v-if="!colaEjecutable.length" class="tc-meta">Nada en cola de ejecución ahora. ✓</div>
        <div v-for="it in colaEjecutable" :key="it.id" class="tc-exec-item">
          <span class="tc-tag" :class="lvClass(it.nivel_riesgo)">{{ it.nivel_riesgo || '—' }}</span>
          <span class="tc-prio" :class="'tc-prio-' + (it.priority || 'none')">{{ prioLabel(it.priority) }}</span>
          <div class="tc-exec-body">
            <span class="tc-idnum">#{{ it.id }}</span> {{ it.title }}
            <span class="tc-exec-est">{{ it.estado_aprobacion }}</span>
            <span v-if="it.sale_ahora" class="tc-exec-sale">sale en la próxima ronda</span>
            <span v-else class="tc-exec-turno">espera turno de su módulo</span>
          </div>
          <button v-if="canDisparar" class="tc-btn tc-btn-urg" :class="{ 'tc-btn-urg-on': it.urgente }"
            :disabled="urgiendo === it.id" @click="marcarUrgente(it)"
            :title="it.urgente ? 'Quitar urgente' : 'Marcar urgente: salta toda la fila y dispara una vuelta ya'">
            {{ urgiendo === it.id ? '⏳' : (it.urgente ? '🔥 Urgente ✓' : '🔥 Urgente') }}</button>
        </div>
      </div>

      <div class="tc-grid">
        <!-- Items por nivel -->
        <div class="tc-card">
          <h2 class="tc-h2">Items por nivel de riesgo</h2>
          <div class="tc-chartrow">
            <div v-for="col in niveles" :key="col.key" class="tc-col">
              <div class="tc-coln">{{ col.n }}</div>
              <div class="tc-colbar" :style="{ height: barH(col.n) + 'px', background: col.color }"></div>
              <div class="tc-coll">{{ col.label }}</div>
            </div>
          </div>
          <div class="tc-meta" style="margin-top:10px">{{ kpi(nivel('sin_clasificar'), 'resumen') }} sin clasificar → el circuito los triará (dudosos → requiere_irving).</div>
        </div>

        <!-- Riesgos de la auditoría -->
        <div class="tc-card">
          <h2 class="tc-h2">Riesgos de acoplamiento — auditoría <span v-if="auditItem">#{{ auditItem }}</span></h2>
          <div v-if="!riesgos.length" class="tc-meta">Sin auditoría registrada aún.</div>
          <div v-for="(r, i) in riesgos" :key="i" class="tc-risk">
            <span class="tc-sev" :class="sevClass(r)">{{ sevLabel(r) }}</span>
            <div>{{ riskText(r) }}</div>
          </div>
        </div>
      </div>

      <!-- Frontera dura — aperturas de la válvula (#766, Pieza 1c hija de #672) -->
      <div class="tc-card" style="margin-top:14px">
        <h2 class="tc-h2">Frontera dura — aperturas de la válvula</h2>
        <div class="tc-chartrow" style="justify-content:flex-start; gap:32px">
          <div class="tc-col" style="min-width:100px">
            <div class="tc-coln">{{ fronteraDura.total }}</div>
            <div class="tc-coll">Total histórico</div>
          </div>
          <div class="tc-col" style="min-width:100px">
            <div class="tc-coln">{{ fronteraDura.ultimos_7_dias }}</div>
            <div class="tc-coll">Últimos 7 días</div>
          </div>
        </div>
        <div class="tc-meta" style="margin-top:10px" v-if="Object.keys(fronteraDura.por_categoria).length">
          <span v-for="(n, cat) in fronteraDura.por_categoria" :key="cat" style="margin-right:16px">
            <b>{{ n }}</b> {{ cat }}
          </span>
        </div>
        <div class="tc-meta" v-else>Sin aperturas registradas todavía.</div>
        <button class="tc-btn" style="margin-top:10px"
          @click="fronteraDuraDetalleAbierto = !fronteraDuraDetalleAbierto">
          {{ fronteraDuraDetalleAbierto ? '✕ Ocultar listado' : '🔎 Ver listado detallado' }}
        </button>
        <div v-if="fronteraDuraDetalleAbierto" style="margin-top:10px; max-height:360px; overflow:auto;">
          <div v-if="!fronteraDura.listado.length" class="tc-meta">Sin aperturas registradas todavía.</div>
          <table v-else class="table table-sm">
            <thead>
              <tr>
                <th>Item</th><th>Término</th><th>Categoría</th><th>Veredicto</th><th>Razón</th><th>Cuándo</th><th>¿Se ejecutó?</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(e, i) in fronteraDura.listado" :key="i">
                <td><a href="#" @click.prevent="verItemAuto(e)">#{{ e.item_id }}</a> {{ e.item_title }}</td>
                <td>{{ e.termino }}</td>
                <td>{{ e.categoria }}</td>
                <td>{{ e.veredicto }}</td>
                <td>{{ e.razon }}</td>
                <td>{{ rel(e.cuando) }}</td>
                <td>{{ e.ejecutado === true ? '✓ sí' : (e.ejecutado === false ? '— no' : '?') }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- #9991164 — Adjuntos (maquetas, capturas, PDFs, evidencia) amarrables a items. Panel
           colapsado por defecto para no quitarle espacio al Panorama; vive aquí, no en una pestaña
           aparte, porque es donde Irving decide y de donde la terminal lee (Fase 3 inyecta las
           rutas absolutas en el prompt al despachar). Origen: #9990934 construyó a ciegas por una
           maqueta que nunca existió en el repo. -->
      <torre-adjuntos id="tc-adjuntos" ref="adjuntosRef" v-if="hasPermission.data.canView('roadmap.adjuntos.view')" />

        </div>
      </div>

      </div><!-- /tc-main -->
     </div><!-- /tc-layout -->

      <p class="tc-foot">Torre de control del Circuito · datos en vivo de la Hoja de Ruta (dev).</p>
    </template>
  </div>
</template>

<script>
import { ref, reactive, computed, watch, onMounted, onUnmounted, nextTick } from 'vue';
import axios from 'axios';
import { pedirEstadoCircuito } from '../../../../hook/estadoCircuito.js';
import { quitarTarjeta } from './helper/bandejaOptimista.js';
import { darkMode } from '../../../../hook/appConfig.js';
import { useEscuchar, verMas } from './torreEscuchar.js';
import TorreTrabajandoAhora from './TorreTrabajandoAhora.vue';
import TorreAdjuntos from './TorreAdjuntos.vue';
import Permission from '../../../../helpers/Permission';
import { allViewHasPermission } from '../../../../helpers/Request';

export default {
    name: 'TorreControl',
    components: { TorreTrabajandoAhora, TorreAdjuntos },
    emits: ['ir-a'], // #1030 — «Ver circuito» pide a ReleasesIndex cambiar de pestaña
    props: {
        // #1030 — id del usuario en sesión (lo pasa la vista Blade): separa por usuario las
        // preferencias que la Torre guarda en el navegador.
        userId: { type: String, default: '' },
    },
    setup(props) {
        // #9991164 — mismo helper de permisos que ReleasesIndex: el panel de adjuntos solo se monta con roadmap.adjuntos.view.
        const hasPermission = reactive({ data: new Permission({}) });
        // 🔊 Escuchar + 🔎 Ver más de la bandeja: MISMA lógica que la tarjeta de Integración.
        const { hablando, vozTts, rateTts, leer, initVoces } = useEscuchar();
        const loading = ref(true);
        const toggling = ref(false);
        const pausado = ref(false);
        const pausadoInfo = ref(null);   // #343: {desde, por, horas, aviso_horas, olvidada} | null
        const generatedAt = ref(null);
        const resumen = ref({ total: 0, por_estado: {}, por_nivel: {} });
        // #3116 — buscador de la bandeja (servidor, paginado, con retardo corto al teclear)
        const busca = reactive({ q: '', todos: false, items: [], pagina: 1, ultima: 1, cargando: false });
        let buscaTimer = null;
        const buscarItems = (pagina = 1, ya = false) => {
            clearTimeout(buscaTimer);
            const run = async () => {
                if (!busca.q.trim() && !busca.todos) { busca.items = []; busca.ultima = 1; return; }
                busca.cargando = true;
                try {
                    const { data } = await axios.get('/api/roadmap/items/buscar', { params: { q: busca.q.trim(), todos: busca.todos ? 1 : 0, page: pagina } });
                    busca.items = data.data || [];
                    busca.pagina = data.current_page || 1;
                    busca.ultima = data.last_page || 1;
                } catch (e) { busca.items = []; } finally { busca.cargando = false; }
            };
            if (ya) run(); else buscaTimer = setTimeout(run, 250);
        };
        const buscarEnter = () => {
            const n = busca.q.trim().replace(/^#/, '');
            if (/^\d+$/.test(n)) window.location.href = '/roadmap/item/' + n;
        };

        const cola = ref([]);
        const colaEjecutable = ref([]);   // #348: SOLO auto-ejecutables (A/B o aprobados por Irving)
        const resumenCola = ref({ auto_ejecutables: 0, espera_decision: 0, espera_insumo: 0, espera_dependencia: 0, sin_clasificar: 0 });
        // #9990906 (CIRC-03 Fase C) — la otra mitad de la bandeja: bloqueada por un insumo
        // material (credencial/hardware/sesión/autorización/frontera), no por una decisión.
        // Agrupada por motivo_espera, cada grupo con su acordeón propio (colapsado por default).
        const colaEsperaInsumo = ref([]);
        const agendados = ref({ count: 0, items: [] });   // #958: N items agendados + lista (título/fecha)
        const agendadosOpen = ref(false);
        const actividad = ref([]);
        // FASE 1 — Cambios para que Irving pruebe (validación funcional)
        const cambiosValidacion = ref([]);
        const aprobadosVersion = ref([]);   // #1136
        const aprobadosAbierto = ref(false);
        const valBusy = ref(null);
        const riesgos = ref([]);
        const auditItem = ref(null);
        const ejecuciones = ref([]);
        const modo = ref('aviso_previo');

        // #766 (Pieza 1c hija de #672) — KPI "Frontera dura": aperturas de la válvula.
        const fronteraDura = ref({ total: 0, ultimos_7_dias: 0, por_categoria: {}, listado: [] });
        const fronteraDuraDetalleAbierto = ref(false);
        // CIRC-02c Fase 2 (#9991140) — watchdog del hilo de respuestas (RespuestasWatchdogService,
        // Fase 1 #9991139): dos señales de "no se está consumiendo" (ver banner + KPI + badge).
        const alertasStorage = ref([]);   // #1880 — alertas `permisos_storage` del watchdog
        const watchdogRespuestas = ref({ pendientes_60min: [], sin_respuesta_7dias: [], contador_pendientes: 0 });
        const watchdogPendienteIds = computed(() => new Set(watchdogRespuestas.value.pendientes_60min.map((r) => r.item_id)));
        function sinRespuestaDias(itemId) {
            const found = watchdogRespuestas.value.sin_respuesta_7dias.find((x) => x.item_id === itemId);
            return found ? found.dias : null;
        }
        function respEstadoClase(r) {
            if (r.consumida_at) return 'tc-resp-badge-ok';
            if (r.ejecutar) return 'tc-resp-badge-warn';
            return 'tc-resp-badge-info';
        }
        function respEstadoLabel(r) {
            if (r.consumida_at) return 'ejecutada';
            if (r.ejecutar) return 'pendiente';
            return 'informativa';
        }

        // Estado EN VIVO de la vuelta (#335)
        const live = ref({ running: false, stale: false, started_at: null, heartbeat_at: null, current_item: null });
        // Visor "Trabajando ahora" (#349): sesiones (array listo-para-N) + resumen última vuelta
        const sesiones = ref([]);
        const resumenUltima = ref(null);
        const logTail = ref('');
        const logOpen = ref(false);
        const proximaAt = ref(null);
        const ultimaAt = ref(null);
        const intervaloMin = ref(30);
        // Pool continuo (#334): estas 3 se USABAN sin declararse → `cronVivo is not defined` tumbaba
        // el render de la Torre (pantalla negra). Declaradas aquí. cronVivo default true = "no alarmar".
        const cronVivo = ref(true);
        const schedulerBeatSecs = ref(null);
        const autoEjecutables = ref(null);

        // #878 — CEROS MUDOS, NUNCA MÁS.
        // `torre()` devolvió 500 durante 20 días y esta pantalla mostró la bandeja vacía y los
        // contadores en cero, sin decir una palabra: "0 items" y "no pude preguntar" se veían
        // idénticos, y por eso el defecto sobrevivió 162 excepciones. Ahora se distinguen:
        //   · errorCarga      → la petición ENTERA falló.
        //   · bloquesFallidos → el servidor respondió, pero ESTOS bloques no se pudieron calcular
        //                       (contrato `bloques_fallidos` del endpoint).
        // En ambos casos el número se pinta como «—», que no es un dato: es la ausencia de uno.
        const errorCarga = ref(null);
        const bloquesFallidos = ref({});

        // #878 — "Decidido sin ti": constancia visible + deshacer de la auto-decisión.
        /** "hace 2 h" — Irving pidió que la lista se lea en diez segundos, no que traiga timestamps. */
        function hace(iso) {
            if (!iso) return '';
            const s = Math.floor((Date.now() - new Date(iso).getTime()) / 1000);
            if (s < 60) return 'hace un momento';
            const m = Math.floor(s / 60);
            if (m < 60) return `hace ${m} min`;
            const h = Math.floor(m / 60);
            if (h < 24) return `hace ${h} h`;
            const d = Math.floor(h / 24);
            return `hace ${d} día${d > 1 ? 's' : ''}`;
        }

        // #958 — fecha absoluta corta para `agendado_para` (es fecha FUTURA; "hace X" no aplica).
        function fechaCorta(iso) {
            if (!iso) return '';
            try {
                return new Date(iso).toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' });
            } catch (e) {
                return '';
            }
        }

        const decisionesAuto = ref([]);
        const decididoAbierto = ref(false); // #1030 — «Decidido sin ti» colapsado por defecto
        // #1030 — «Detalle técnico»: cerrado por defecto; se recuerda abierto/cerrado por usuario en
        // este navegador. Sin almacenamiento (modo privado, bloqueado) simplemente arranca cerrado.
        const DETALLE_KEY = 'torre.panorama.detalle.' + (props.userId || 'anon');
        const detalleAbierto = ref((() => {
            try { return localStorage.getItem(DETALLE_KEY) === '1'; } catch (e) { return false; }
        })());
        watch(detalleAbierto, (v) => {
            try { localStorage.setItem(DETALLE_KEY, v ? '1' : '0'); } catch (e) { /* sin almacenamiento: no se recuerda */ }
        });
        function toggleDetalle() { detalleAbierto.value = !detalleAbierto.value; }
        const adjuntosRef = ref(null);
        async function abrirAdjuntar() {
            detalleAbierto.value = true;
            await nextTick();
            const a = adjuntosRef.value;
            if (a && !a.abierto) a.toggle();
            await nextTick();
            // Con margen: la barra superior del sistema es fija y taparía el título del panel.
            const el = document.getElementById('tc-adjuntos');
            if (el) window.scrollTo({ top: el.getBoundingClientRect().top + window.scrollY - 90, behavior: 'smooth' });
        }
        const deshaciendo    = ref(null);
        const deshacerMsg    = reactive({});

        // #880 — Épica #874 Fase 2: "por qué no avanza este item" (lectura). Viene ya resuelto
        // por el servidor (`RoadmapItem::porQueNoAvanza()`), una frase por item.
        const noAvanza = ref([]);

        async function cargarDecisionesAuto() {
            try {
                const { data } = await axios.get('/api/roadmap/torre/decisiones-automaticas?limit=20');
                decisionesAuto.value = data.decisiones || [];
            } catch (e) {
                // Lista accesoria: si falla, no tumba la Torre. El banner de bloques ya avisa.
                decisionesAuto.value = [];
            }
        }

        function verItemAuto(d) {
            window.open('/releases?item=' + d.item_id, '_blank');
        }

        async function deshacerAuto(d) {
            if (deshaciendo.value) return;
            deshaciendo.value = d.item_id;
            deshacerMsg[d.item_id] = '';
            const enviar = (confirmado) =>
                axios.post(`/api/roadmap/items/${d.item_id}/deshacer-decision`, { confirmado });
            try {
                const { data } = await enviar(false);
                deshacerMsg[d.item_id] = data.mensaje;
                await Promise.all([load(), cargarDecisionesAuto()]);
            } catch (e) {
                // 409 = una terminal ya lo trabaja. La UI NO decide: pregunta y reenvía.
                if (e?.response?.status === 409 && e.response.data?.requiere_confirmacion) {
                    if (window.confirm(e.response.data.mensaje + '\n\n¿Deshacer la decisión de todas formas?')) {
                        try {
                            const { data } = await enviar(true);
                            deshacerMsg[d.item_id] = data.mensaje;
                            await Promise.all([load(), cargarDecisionesAuto()]);
                        } catch (e2) {
                            deshacerMsg[d.item_id] = e2?.response?.data?.message || 'No se pudo deshacer.';
                        }
                    }
                } else {
                    deshacerMsg[d.item_id] = e?.response?.data?.message || 'No se pudo deshacer.';
                }
            } finally {
                deshaciendo.value = null;
            }
        }

        const falloBloque = (n) => !!bloquesFallidos.value[n];
        const datosIncompletos = computed(() => !!errorCarga.value || Object.keys(bloquesFallidos.value).length > 0);
        const bloquesFallidosLista = computed(() => Object.keys(bloquesFallidos.value).join(', '));

        /** Pinta un KPI, o «—» si su bloque no se pudo calcular. */
        function kpi(valor, bloque) {
            if (errorCarga.value) return '—';
            if (bloque && falloBloque(bloque)) return '—';
            return valor === null || valor === undefined ? '—' : valor;
        }
        const logPre = ref(null);
        const nowMs = ref(Date.now());   // ticker local para animar cronómetro/heartbeat entre polls
        let estadoTimer = null;          // polling de /circuito/estado
        let tickTimer = null;            // ticker de 1s
        let watchdogTimer = null;        // #9991140 — polling propio del watchdog de respuestas (15s)

        // Disparo manual + urgente (#337)
        const canDisparar = ref(false);
        const disparando = ref(false);
        const urgiendo = ref(null);      // id del item marcándose urgente
        const disparoMsg = ref('');
        let disparoMsgTimer = null;

        // Bandeja de decisiones interactiva (#313)
        const sel = reactive({});      // id -> { preguntaId: CLAVE estable } (#432 multi-pregunta)
        const coment = reactive({});   // id -> comentario
        const soloComentario = reactive({}); // id -> boolean (CIRC-02b: no ejecutar, solo dejar comentario)
        const deciding = ref(null);    // id en proceso
        const aviso = reactive({});    // id -> {tipo:'err'|'ok'|'warn', texto} (#431, no falla en silencio)

        // #431 — aviso visible por item (autoborra los de éxito). Reemplaza el fallo-en-silencio.
        function setAviso(id, tipo, texto) {
            aviso[id] = { tipo, texto };
            if (tipo === 'ok') setTimeout(() => { if (aviso[id] && aviso[id].tipo === 'ok') delete aviso[id]; }, 3500);
        }

        // #432 — clave marcada para (item, pregunta).
        function selPreg(itemId, pregId) {
            return (sel[itemId] || {})[pregId];
        }
        const segOpen = reactive({});  // id -> form de seguimiento abierto
        const seg = reactive({});      // id -> {titulo, descripcion, nivel, cerrar}

        // ── #507 sub-paso 4 — autopilot, bombitas por módulo y paginación de preguntas ──────────
        const autopilot = ref({
            enabled: true, pausado: false, continuo: true, max_nivel: 'B',
            umbral_confianza: 'alta', requiere_reversible: true, ventana_gracia: 0, auto_hoy: 0,
        });
        // #791 — foto del último `circuito:digest` (mudas 7d + referencia del "antes"). Null hasta
        // que el digest corra una vez (el cron lo llama; no bloquea el resto de la Torre).
        const digest = ref(null);
        const mergesVivos = ref(null);   // «Esperan tu merge» en vivo: {total, liberan, items}
        // 2A.4 — los frenos humanos NO caducan; el sistema no revoca una decisión de Irving por
        // antigüedad. Este tooltip es el recordatorio: cuáles, desde hace cuánto y cuántas veces
        // los aprobó en el vacío. Quitarlos sigue siendo suyo («Quitar el freno y aprobar»).
        const frenosTitle = computed(() => {
            const d = digest.value;
            if (!d || !d.frenos_humanos) return '';
            const top = (d.frenos_top || [])
                .map(f => `#${f.id} · ${f.dias}d · ${f.mudas} aprob. mudas · ${f.rotulo}`)
                .join('\n');
            return `${d.frenos_humanos} frenos que pusiste tú y siguen en pie.\n`
                + 'NINGUNO caduca solo: son decisiones tuyas, no consejos del clasificador.\n\n'
                + (top ? `Los que más aprobaciones mudas acumulan:\n${top}` : '');
        });

        // #1048 — ayuda en llano (qué significa + qué hacer si el número es alto), antepuesta a los tooltips.
        const AYUDA_MUDAS = 'Aprobaciones de los últimos 7 días que no se ejecutaron y nadie lo notó. Si sube, revisa esos items.\n\n';
        const AYUDA_SEGUIMIENTO = 'Atorados = items abiertos que llevan tiempo sin moverse. Si son muchos, mira «Por qué no avanza».\n\n';
        const AYUDA_FRENOS = 'Items que tú detuviste a propósito; no se sueltan solos. Si ya no aplican, quita el freno.\n\n';
        const AYUDA_SIN_MODELO = 'El revisor no pudo consultar la IA y mandó items a tu bandeja sin juzgarlos. Si no es 0, revisa la llave de Anthropic.\n\n';
        const AYUDA_PROCESOS = 'Tareas programadas del circuito que dejaron de correr. Si hay alguna, revisa el cron.\n\n';

        // #807 — escalaciones por AUSENCIA DE MODELO (no por juicio). Si esto no es 0, la bandeja
        // llena no es cautela del circuito: es que el revisor no pudo emitir veredicto.
        const sinModeloTitle = computed(() => {
            const d = digest.value;
            if (!d || !d.sin_modelo) return '';
            return `${d.sin_modelo} escalacion(es) de los ultimos ${d.sin_modelo_dias} dias NO fueron un juicio del `
                + 'revisor: no se pudo llamar al modelo.\n\nRevisa la key de Anthropic (Hub api_integrations -> env '
                + '-> marketing_settings) y la red ANTES de leer la bandeja llena como prudencia.\n\n'
                + 'Esto es independiente de que el circuito este pausado o no, y NO es un freno del '
                + 'despachador (no es dependencia_sin_cerrar/bloqueado_por_dependencia/desarrollo_humano del '
                + 'canal circuito_despacho): es la llamada API propia del revisor para triar items, un canal '
                + 'de IA distinto al que ejecuta el trabajo.';
        });

        // #808 — una regla implementada y no agendada es un no-op invisible.
        const procesosMudosTitle = computed(() => {
            const d = digest.value;
            if (!d || !d.procesos_mudos || !d.procesos_mudos.length) return '';
            return 'Procesos programados que no estan corriendo:\n' + d.procesos_mudos.join('\n')
                + '\n\nDetalle y causa (no agendado vs agendado-pero-sin-latir): php artisan circuito:digest';
        });

        const digestTitle = computed(() => {
            if (!digest.value) return 'El digest diario aún no corrió — sin foto que mostrar.';
            const d = digest.value;
            return `Decisiones mudas de los últimos ${d.mudas_dias} días: ${d.mudas} (en ${d.mudas_items} item(s)).`
                + ` Antes del arreglo: ${d.mudas_baseline_historico} históricas · ${d.mudas_baseline_vivos} en items aún vivos.`
                + ` Foto tomada: ${d.at}.`;
        });
        // Contadores por módulo del sidebar interno (endpoint propio, caché de 45 s en el server).
        const contadores = ref({ total: 0, urgentes: 0, por_modulo: [], mapa: {}, sin_clasificar: 0 });
        const SIN_MODULO = '__sin_clasificar__';
        const moduloFiltro = ref(null);

        // Espejo en JS de RoadmapController::normalizeModulo (base antes de "/", sin acentos, solo
        // alfanumérico). Solo se usa para FILTRAR la lista visible; el conteo autoritativo lo da el
        // endpoint. Si algún día divergen, manda el servidor.
        function claveModulo(m) {
            const base = String(m || '').split('/')[0].trim();
            return base.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]/g, '');
        }

        const colaFiltrada = computed(() => {
            if (!moduloFiltro.value) return cola.value;
            if (moduloFiltro.value === SIN_MODULO) {
                return cola.value.filter((it) => !claveModulo(it.modulo) || String(it.modulo || '').trim() === 'Sin clasificar');
            }
            return cola.value.filter((it) => claveModulo(it.modulo) === moduloFiltro.value);
        });
        // #1030 — los insumos entran a la misma lista de la bandeja: se aplanan los grupos por tipo
        // (el tipo pasa a la etiqueta de la fila) y respetan el mismo filtro por módulo.
        const insumosPlanos = computed(() => colaEsperaInsumo.value.flatMap(
            (g) => (g.items || []).map((it) => ({ ...it, grupo_label: g.label }))));
        const insumosFiltrados = computed(() => {
            if (!moduloFiltro.value) return insumosPlanos.value;
            if (moduloFiltro.value === SIN_MODULO) {
                return insumosPlanos.value.filter((it) => !claveModulo(it.modulo) || String(it.modulo || '').trim() === 'Sin clasificar');
            }
            return insumosPlanos.value.filter((it) => claveModulo(it.modulo) === moduloFiltro.value);
        });
        // #1035 — el backend manda `tipo_bandeja` (decision|insumo|respuesta); el prefijo [RESPUESTA]
        // del título queda solo como respaldo si el payload viene sin el campo.
        // #1030 paso B — motivos del despachador (diagnosticoCeroDespacho) en palabras.
        const FRENADO_LABELS = {
            dependencia_sin_cerrar: 'esperan otro item',
            bloqueado_por_dependencia: 'esperan su fase',
            no_despachable: 'no tomables (estado, nivel o revisor apagado)',
            fuera_del_pool: 'fuera de la cola',
            esperando_merge: 'esperan merge',
            bloqueado_por_bucle: 'frenados por bucle',
            freno_humano: 'frenados por ti',
            agendado: 'agendados',
            desarrollo_humano: 'en desarrollo humano',
            sesion_supervisada: 'piden sesión supervisada',
        };
        function frenadoLabel(cod) { return FRENADO_LABELS[cod] || cod; }
        function tipoBandeja(it) {
            const t = it.tipo_bandeja
                || (/^\s*\[RESPUESTA\]/i.test(String(it.title || '')) ? 'respuesta' : 'decision');
            return t === 'respuesta' ? { clave: 'respuesta', label: 'Respuesta' }
                : t === 'insumo' ? { clave: 'insumo', label: 'Insumo' }
                : { clave: 'decision', label: 'Decisión' };
        }
        const moduloFiltroLabel = computed(() => {
            if (moduloFiltro.value === SIN_MODULO) return 'Sin clasificar';
            const g = contadores.value.por_modulo.find((x) => x.clave === moduloFiltro.value);
            return g ? g.modulo : moduloFiltro.value;
        });
        function filtrarModulo(clave) {
            moduloFiltro.value = moduloFiltro.value === clave ? null : clave;
            revisandoId.value = null;   // el item en revisión se recalcula sobre la lista filtrada
        }

        // Paginación de preguntas: itemId -> índice de la pregunta visible.
        const pregPos = reactive({});
        const revisandoId = ref(null);   // item cuyo índice de preguntas muestra el sidebar

        // El item "en revisión" es aquel con el que Irving está interactuando; por defecto, el
        // primero de la bandeja visible, para que el índice del sidebar nunca aparezca vacío.
        const itemEnRevision = computed(() => {
            const lista = colaFiltrada.value;
            if (!lista.length) return null;
            return lista.find((it) => it.id === revisandoId.value) || lista[0];
        });

        const pregIdx = (it) => {
            const n = (it.preguntas || []).length;
            const i = pregPos[it.id] ?? 0;
            return Math.min(Math.max(0, i), Math.max(0, n - 1));
        };
        const pregActual = (it) => (it.preguntas || [])[pregIdx(it)] || null;
        function irAPregunta(it, i) {
            pregPos[it.id] = i;
            revisandoId.value = it.id;
        }
        function pregPrev(it) { irAPregunta(it, Math.max(0, pregIdx(it) - 1)); }
        function pregNext(it) { irAPregunta(it, Math.min((it.preguntas || []).length - 1, pregIdx(it) + 1)); }

        // Una pregunta cuenta como respondida si ya tiene selección local o respuesta persistida.
        // Las preguntas SIN opciones no exigen respuesta (mismo criterio que el guard del backend).
        const preguntaRespondida = (it, pg) => !(pg.opciones || []).length || !!(selPreg(it.id, pg.id) || pg.opcion_elegida);
        const faltanPreguntas = (it) => (it.preguntas || []).filter((pg) => !preguntaRespondida(it, pg)).length;

        // Salta a la siguiente pregunta sin responder (tras contestar una): evita que haya que
        // navegar a mano en los items de varias preguntas.
        function avanzarAPendiente(it) {
            const pregs = it.preguntas || [];
            const desde = pregIdx(it);
            for (let k = 1; k <= pregs.length; k++) {
                const i = (desde + k) % pregs.length;
                if (!preguntaRespondida(it, pregs[i])) { irAPregunta(it, i); return; }
            }
        }

        // ¿El servidor recortó la bandeja? (compara contra el total autoritativo del endpoint)
        // #1052 — merges que esperan a Irving, ya ordenados por desbloqueo. En vivo desde el payload de
        // la Torre (MergesPendientesService); la foto del digest queda solo como respaldo si ese bloque falla.
        const mergesPendientes = computed(() => (mergesVivos.value ? mergesVivos.value.items
            : (digest.value && digest.value.seguimiento && digest.value.seguimiento.merges_pendientes)) || []);
        const mergesTotal = computed(() => (mergesVivos.value ? mergesVivos.value.total : mergesPendientes.value.length));
        const mergesLiberan = computed(() => (mergesVivos.value ? mergesVivos.value.liberan
            : mergesPendientes.value.reduce((n, m) => n + (m.desbloquea || 0), 0)));
        const bandejaTruncada = computed(() => (contadores.value.total || 0) > cola.value.length);

        const terminalesActivas = computed(() => sesiones.value.filter((s) => s.running).length);
        // #982 — NO usar "idle" (solo true cuando el slot nunca tuvo sesión viva): una terminal que
        // acaba de terminar su vuelta trae sesión viva con running=false E idle=false (ver
        // buildSesion() en RoadmapCircuitoService), y quedaba sin contar en ningún lado — el header
        // mostraba menos "libres" que JarvisService::diagnostico()['terminales'] y que
        // AuditorService::slotsLibres(), que sí la cuentan libre. "Libre" = todo lo que no está
        // corriendo ahora mismo, así activas+libres siempre suma el total (misma invariante que esas
        // dos fuentes) y las tres dejan de poder divergir.
        const terminalesLibres = computed(() => sesiones.value.length - terminalesActivas.value);

        async function cargarContadores() {
            try {
                const { data } = await axios.get('/api/roadmap/torre/decisiones/contadores');
                contadores.value = data || contadores.value;
            } catch (e) {
                // Las bombitas son accesorias: si fallan, la bandeja sigue funcionando igual.
            }
        }

        // CIRC-02c Fase 2 (#9991140) — endpoint propio, no bloquea el resto del panorama si falla
        // (mismo patrón que cargarFronteraDura). Refrescado también por su propio polling de 15s.
        async function cargarWatchdogRespuestas() {
            try {
                const { data } = await axios.get('/api/roadmap/torre/watchdog-respuestas');
                watchdogRespuestas.value = {
                    pendientes_60min: data.pendientes_60min || [],
                    sin_respuesta_7dias: data.sin_respuesta_7dias || [],
                    contador_pendientes: data.contador_pendientes || 0,
                };
            } catch (e) {
                // Banner/KPI/badge accesorios: si falla, el resto de la Torre sigue funcionando igual.
            }
        }

        // #766 — endpoint propio, no bloquea el resto del panorama si falla.
        async function cargarFronteraDura() {
            try {
                const { data } = await axios.get('/api/roadmap/torre/frontera-dura');
                fronteraDura.value = {
                    total: data.total || 0,
                    ultimos_7_dias: data.ultimos_7_dias || 0,
                    por_categoria: data.por_categoria || {},
                    listado: data.listado || [],
                };
            } catch (e) {
                // KPI accesoria: si falla, el resto de la Torre sigue funcionando igual.
            }
        }

        // #477 — tarjeta compacta para TODA "Tu bandeja": colapsa descripción/observaciones tras "Ver descripción".
        const descOpen = reactive({}); // id -> bool (desplegable abierto)
        const tecOpen  = reactive({}); // #652: id -> bool (título técnico desplegado)
        const pregTecOpen = reactive({}); // #652 p2: id -> bool (texto original del brief desplegado)

        // #652 p2 — LA TRADUCCIÓN ES UNA LENTE, NUNCA UN REEMPLAZO.
        // `preguntas` (y con ello `op.clave`, que es sha1 del texto ORIGINAL) no se toca: el
        // @click sigue mandando la opción intacta. Esto sólo decide QUÉ TEXTO SE PINTA.
        // Sin traducción para esa pregunta/opción, cae al original — nunca queda en blanco.
        const natDe = (it, pg) => (it && pg && it.preguntas_natural) ? it.preguntas_natural[String(pg.id)] : null;
        const hayPregNat = (it, pg) => !!natDe(it, pg);
        const preguntaNat = (it, pg) => { const n = natDe(it, pg); return (n && n.pregunta) || (pg && pg.pregunta) || ''; };
        const opcionNat = (it, pg, op) => {
            const n = natDe(it, pg);
            return (n && n.opciones && n.opciones[op.clave]) || op.texto;
        };
        const tieneDescExtendida = (it) => !!(it.description || it.alcance_autorizado || it.fuera_de_alcance || it.recomendacion);
        const estadoLabelItem = (it) => (it.estado_aprobacion === 'requiere_irving' ? 'requiere tu decisión' : (it.estado_aprobacion || 'requiere tu decisión'));

        const total = computed(() => resumen.value.total || 0);
        const est = (k) => (resumen.value.por_estado && resumen.value.por_estado[k]) || 0;
        const nivel = (k) => (resumen.value.por_nivel && resumen.value.por_nivel[k]) || 0;

        const niveles = computed(() => [
            { key: 'sin_clasificar', label: 'Sin clasificar', n: kpi(nivel('sin_clasificar'), 'resumen'), color: 'var(--tc-slate)' },
            { key: 'A', label: 'A · seguro',    n: kpi(nivel('A'), 'resumen'), color: 'var(--tc-ok)' },
            { key: 'B', label: 'B · confirmar', n: kpi(nivel('B'), 'resumen'), color: 'var(--tc-warn)' },
            { key: 'C', label: 'C · diseño',    n: kpi(nivel('C'), 'resumen'), color: 'var(--tc-bad)' },
        ]);
        const barMax = computed(() => Math.max(1, ...niveles.value.map((c) => c.n)));
        const barH = (n) => Math.max(6, Math.round((n / barMax.value) * 120));

        const lvClass = (n) => (n === 'A' ? 'tc-lvA' : n === 'B' ? 'tc-lvB' : n === 'C' ? 'tc-lvC' : 'tc-lvNone');

        const sevLabel = (r) => {
            const s = String(r).toUpperCase();
            if (s.includes('ALTO')) return 'ALTO';
            if (s.includes('MEDIO')) return 'MEDIO';
            if (s.includes('LIMITACION') || s.includes('NOTA')) return 'NOTA';
            return 'BAJO';
        };
        const sevClass = (r) => {
            const l = sevLabel(r);
            return l === 'ALTO' ? 'tc-sevA' : l === 'MEDIO' ? 'tc-sevM' : 'tc-sevB';
        };
        const riskText = (r) => String(r).replace(/^R\d+\s*[A-Za-zÁ-ú\-]*\s*-\s*/, '');

        const evIcon = (ev) => {
            if (ev.estado_aprobacion === 'completado') return '✓';
            if (ev.estado_aprobacion === 'en_progreso') return '▶';
            if (ev.estado_aprobacion === 'requiere_irving') return '⚑';
            return '•';
        };
        const evColor = (ev) => {
            if (ev.estado_aprobacion === 'completado') return 'var(--tc-ok)';
            if (ev.estado_aprobacion === 'en_progreso') return 'var(--tc-info)';
            if (ev.estado_aprobacion === 'requiere_irving') return 'var(--tc-warn)';
            return 'var(--tc-accent)';
        };

        const rel = (iso) => {
            if (!iso) return '';
            const diff = Date.now() - new Date(iso).getTime();
            const m = Math.round(diff / 60000);
            if (m < 1) return 'hace segundos';
            if (m < 60) return `hace ${m} min`;
            const h = Math.round(m / 60);
            if (h < 24) return `hace ${h} h`;
            return `hace ${Math.round(h / 24)} d`;
        };

        // ── Estado en vivo derivado (#335) ──────────────────────────────────
        // Prioridad: pausado > corriendo > inactivo (el kill switch manda sobre todo).
        const running = computed(() => !pausado.value && !!live.value.running);
        const estadoClass = computed(() => (pausado.value ? 'tc-pause' : running.value ? 'tc-run' : 'tc-idle'));
        const estadoLabel = computed(() => (pausado.value ? 'Pausado' : running.value ? 'Ejecutando' : 'Inactivo'));

        const secsSince = (iso) => (iso ? Math.max(0, Math.floor((nowMs.value - new Date(iso).getTime()) / 1000)) : null);
        const elapsedRunning = computed(() => (running.value ? secsSince(live.value.started_at) : null));
        const sinceBeat = computed(() => secsSince(live.value.heartbeat_at));

        const fmtClock = (s) => {
            if (s == null) return '—';
            const m = Math.floor(s / 60), sec = s % 60;
            if (m < 60) return `${m}:${String(sec).padStart(2, '0')}`;
            const h = Math.floor(m / 60);
            return `${h}:${String(m % 60).padStart(2, '0')}:${String(sec).padStart(2, '0')}`;
        };

        const ultimaHaceMin = computed(() => {
            const s = secsSince(ultimaAt.value);
            return s == null ? null : Math.floor(s / 60);
        });
        const ultimaHace = computed(() => (ultimaAt.value ? rel(ultimaAt.value) : null));
        const proximaEn = computed(() => {
            if (!proximaAt.value) return null;
            const diff = new Date(proximaAt.value).getTime() - nowMs.value;
            const m = Math.round(diff / 60000);
            if (m <= 0) return 'en instantes';
            return m < 60 ? `en ${m} min` : `en ${Math.round(m / 60)} h`;
        });
        // Cron detenido REAL (#334 pool continuo): solo si el SCHEDULER dejó de latir (cronVivo=false).
        // Estar inactivo con el scheduler VIVO = ocioso por falta de trabajo seguro (no es cron caído).
        const cronCaido = computed(() => !pausado.value && cronVivo.value === false);
        // #343: salvaguarda de "pausa olvidada" — puramente informativo, nunca reanuda solo.
        const pausaOlvidada = computed(() => pausado.value && !!pausadoInfo.value?.olvidada);
        const pausaHorasTxt = computed(() => {
            const h = pausadoInfo.value?.horas;
            return h == null ? 'un buen rato' : (h < 1 ? 'menos de 1 h' : `${h} h`);
        });
        // #9990420 — freno automático por límite de cuenta (#9990412/#9990419): distinto de la
        // "pausa olvidada" de arriba (esa es el kill switch MANUAL). Este se levanta solo al
        // expirar, así que NO lleva botón de reanudar — mostrarlo invitaría a un clic innecesario.
        const pausaLimiteCuenta = computed(() => pausado.value && pausadoInfo.value?.causa === 'limite_cuenta');
        // #1030 — motivo de la línea de estado cuando no hay terminales trabajando. Primero los frenos
        // del propio circuito (freno, límite de cuenta, cron que no late); si no, el primer item de
        // «Por qué no avanza», que es lo que ya calcula el backend. `fuente` dice de dónde salió.
        const motivoOcioso = computed(() => {
            if (pausaLimiteCuenta.value) return { fuente: 'limite', texto: 'freno automático por límite de la cuenta de Claude' };
            if (pausado.value) return { fuente: 'freno', texto: 'el freno está puesto; no ejecuta hasta reanudar' };
            if (cronCaido.value) return { fuente: 'cron', texto: 'el despachador (cron) no late' };
            const n = noAvanza.value;
            if (n.length) {
                const it = n[0];
                return { fuente: 'no_avanza', id: it.id, texto: '#' + it.id + ': ' + it.porque_no_avanza + (n.length > 1 ? ' (+' + (n.length - 1) + ' más)' : '') };
            }
            return { fuente: 'sin_trabajo', texto: 'nada estancado; no hay trabajo listo para las terminales' };
        });
        function horaCorta(iso) {
            if (!iso) return '';
            try {
                return new Date(iso).toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
            } catch (e) {
                return '';
            }
        }
        const pausaLimiteHoraTxt = computed(() => horaCorta(pausadoInfo.value?.expira_en));

        function applyEstado(data) {
            pausado.value = !!data.circuito_pausado;
            pausadoInfo.value = data.circuito_pausado_info || null;   // #343
            modo.value = data.circuito_modo || modo.value;
            live.value = data.live || { running: false, stale: false };
            if (data.trabajando) {
                sesiones.value = data.trabajando.sesiones || [];
                resumenUltima.value = data.trabajando.resumen_ultima_vuelta || null;
            }
            if (typeof data.log_tail === 'string') logTail.value = data.log_tail;
            proximaAt.value = data.proxima_vuelta_at || null;
            ultimaAt.value = data.ultima_vuelta_at || null;
            if (data.circuito_intervalo_min) intervaloMin.value = data.circuito_intervalo_min;
            if (typeof data.can_disparar === 'boolean') canDisparar.value = data.can_disparar;
            if (typeof data.can_pausar === 'boolean') canPausar.value = data.can_pausar;
            if ('modo_revision_vence' in data) modoRevisionVence.value = data.modo_revision_vence;
            // Pool continuo (#334): latido del scheduler + auto-ejecutables en cola.
            cronVivo.value = data.cron_vivo !== false;
            schedulerBeatSecs.value = data.scheduler_beat_secs ?? null;
            autoEjecutables.value = data.auto_ejecutables ?? null;   // #878: null = no se pudo calcular, NO cero
        }

        function flashDisparo(msg) {
            disparoMsg.value = msg;
            if (disparoMsgTimer) clearTimeout(disparoMsgTimer);
            disparoMsgTimer = setTimeout(() => { disparoMsg.value = ''; }, 8000);
        }

        // Dispara una vuelta inmediata (#337). El estado en vivo se enciende solo por el polling.
        async function disparar() {
            if (disparando.value || pausado.value || running.value) return;
            disparando.value = true;
            try {
                const { data } = await axios.post('/api/roadmap/circuito/disparar');
                flashDisparo('▶ ' + (data.mensaje || 'Disparo encolado.'));
                pollEstado();
            } catch (e) {
                flashDisparo('⚠ ' + (e.response?.data?.mensaje || 'No se pudo disparar (¿circuito en pausa?).'));
            } finally {
                disparando.value = false;
            }
        }

        // Etiqueta legible de prioridad (#348).
        function prioLabel(p) {
            return { alta: 'Alta', media: 'Media', baja: 'Baja' }[p] || 'Sin prioridad';
        }

        // Marca/desmarca un item como urgente (#337/#348). En items ejecutables dispara vuelta;
        // en items de la bandeja (requiere_irving) solo los sube al tope (decisión urgente).
        async function marcarUrgente(it) {
            if (urgiendo.value) return;
            urgiendo.value = it.id;
            const nuevo = !it.urgente;
            try {
                const { data } = await axios.post(`/api/roadmap/items/${it.id}/urgente`, { urgente: nuevo });
                it.urgente = data.urgente;
                if (!data.urgente) {
                    flashDisparo('#' + it.id + ' ya no es urgente.');
                } else if (data.modo === 'bandeja') {
                    flashDisparo('🔥 #' + it.id + ' subido al tope de tu bandeja (decisión urgente).');
                } else if (data.disparo?.mensaje) {
                    flashDisparo('🔥 #' + it.id + ' urgente · ' + data.disparo.mensaje);
                } else {
                    flashDisparo('🔥 #' + it.id + ' marcado urgente.');
                }
                load();        // re-ordena bandeja + cola ejecutable con el urgente al frente
                pollEstado();
            } catch (e) {
                flashDisparo('⚠ ' + (e.response?.data?.error || 'No se pudo marcar urgente.'));
            } finally {
                urgiendo.value = null;
            }
        }

        // #1449 — sin encimar sondeos: si el anterior no ha vuelto, no se lanza otro; y con la
        // pestaña del navegador oculta no se sondea (el tick periódico lo pide `desdeTimer`).
        let pollEstadoEnCurso = false;
        async function pollEstado(desdeTimer = false) {
            if (pollEstadoEnCurso) return;
            if (desdeTimer === true && typeof document !== 'undefined' && document.hidden) return;
            pollEstadoEnCurso = true;
            try {
                const { data } = await pedirEstadoCircuito();
                const wasRunning = running.value;
                applyEstado(data);
                if (logOpen.value) nextTick(scrollLog);
                // Al TERMINAR una vuelta, refresca el panorama (nuevas ejecuciones/decisiones).
                if (wasRunning && !running.value) load();
            } catch (e) { /* silencioso: no romper la Torre por un poll */ }
            finally { pollEstadoEnCurso = false; }
        }

        function toggleLog() {
            logOpen.value = !logOpen.value;
            if (logOpen.value) nextTick(scrollLog);
        }
        function scrollLog() {
            if (logPre.value) logPre.value.scrollTop = logPre.value.scrollHeight;
        }

        async function load() {
            loading.value = true;
            try {
                const { data } = await axios.get('/api/roadmap/torre');
                // #878 — la foto llegó: limpia el error anterior y adopta el parte de daños.
                errorCarga.value = null;
                bloquesFallidos.value = data.bloques_fallidos || {};
                generatedAt.value = data.generated_at;
                resumen.value = data.resumen || { total: 0, por_estado: {}, por_nivel: {} };
                cola.value = data.cola_requiere_irving || [];
                // #432 — pre-selecciona las respuestas ya persistidas por pregunta (sobrevive al recargar).
                cola.value.forEach((it) => {
                    (it.preguntas || []).forEach((pg) => {
                        if (pg.opcion_elegida) {
                            if (!sel[it.id]) sel[it.id] = {};
                            sel[it.id][pg.id] = pg.opcion_elegida;
                        }
                    });
                });
                vozTts.value = data.voz_tts || null;   // #424: misma voz guardada que Integración
                if (data.rate_tts) rateTts.value = Number(data.rate_tts);   // #424: misma velocidad
                colaEjecutable.value = data.cola_ejecutable || [];
                resumenCola.value = data.resumen_cola || { auto_ejecutables: 0, espera_decision: 0, espera_insumo: 0, espera_dependencia: 0, sin_clasificar: 0 };
                colaEsperaInsumo.value = data.cola_espera_insumo || [];   // #9990906
                agendados.value = data.agendados || { count: 0, items: [] };   // #958
                actividad.value = data.actividad_reciente || [];
                cambiosValidacion.value = data.cambios_validacion || [];   // FASE 1
                aprobadosVersion.value = data.aprobados_version || [];   // #1136
                riesgos.value = data.riesgos_auditoria || [];
                auditItem.value = data.auditoria_item_id || null;
                ejecuciones.value = data.ejecuciones || [];
                noAvanza.value = data.no_avanza || [];   // #880 — "por qué no avanza este item"
                if (data.autopilot) autopilot.value = data.autopilot;   // #507 banner del autopilot
                if (data.watchdog) alertasStorage.value = (data.watchdog.alertas || []).filter((a) => a.tipo === 'permisos_storage');
                digest.value = data.digest || null;   // #791 foto del último `circuito:digest`
                mergesVivos.value = data.merges_pendientes || null;
                applyEstado(data);
                cargarContadores();   // #507 bombitas por módulo (endpoint propio, no bloquea)
                cargarDecisionesAuto();   // #878 "Decidido sin ti" (endpoint propio, no bloquea)
                cargarFronteraDura();   // #766 KPI "Frontera dura" (endpoint propio, no bloquea)
                cargarWatchdogRespuestas();   // #9991140 — banner/KPI/badge del watchdog de respuestas
                maybeDeepLink();   // #torre: deep-link /releases?item=NNN tras poblar la bandeja
            } catch (e) {
                // #878 — ANTES no había catch: la excepción se tragaba y los refs se quedaban en su
                // valor inicial (ceros). La pantalla mentía en silencio. Ahora lo dice.
                //
                // CONTINUACIÓN 2026-08-27 — DECIR CUÁL DE LOS TRES FALLOS FUE.
                // Este `catch` envuelve la petición Y todo el procesado de la respuesta. Con un solo
                // ternario sobre `e.response`, un TypeError del código de abajo salía como «no se
                // pudo contactar a la Torre»: mandaba a revisar red, sesión y servidor cuando el
                // servidor había contestado 200 y el payload estaba impecable. Pasó de verdad y
                // costó una búsqueda entera. Es el mismo pecado que #878 vino a cerrar —reportar
                // una causa plausible en vez de la real—, sólo que un nivel más arriba.
                const st = e?.response?.status;

                if (st) {
                    // El servidor contestó, y contestó mal.
                    errorCarga.value = `La Torre respondió ${st}. Los números de abajo NO son datos: no se pudieron leer.`;
                } else if (e?.isAxiosError) {
                    // La petición salió y no volvió: red, nginx caído, timeout.
                    errorCarga.value = e?.code === 'ECONNABORTED'
                        ? 'La Torre no respondió a tiempo. Los números de abajo NO son datos: no se pudieron leer.'
                        : 'No se pudo contactar a la Torre. Los números de abajo NO son datos: no se pudieron leer.';
                } else {
                    // El servidor SÍ contestó; lo que falló fue procesar la respuesta aquí. Decirlo
                    // con nombre y mensaje evita que se busque el problema en el lugar equivocado.
                    errorCarga.value = `La Torre respondió, pero no pude procesar los datos (${e?.name || 'error'}: ${e?.message || 'sin mensaje'}). Los números de abajo NO son datos.`;
                }

                // El error íntegro a la consola: el texto de arriba es para leerlo de un vistazo;
                // esto es lo que hace falta para arreglarlo.
                console.error('[Torre] fallo al cargar el panorama:', e);
            } finally {
                loading.value = false;
            }
        }

        // #3170: modo revisión (30 min). El servidor manda el vencimiento en el estado.
        const modoRevisionVence = ref(null);
        const canPausar = ref(false);
        const togglingRevision = ref(false);
        const modoRevisionActivo = computed(() => !!modoRevisionVence.value && modoRevisionVence.value * 1000 > nowMs.value);
        const modoRevisionHora = computed(() => modoRevisionVence.value
            ? new Date(modoRevisionVence.value * 1000).toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' }) : '');
        async function toggleModoRevision() {
            if (togglingRevision.value) return;
            togglingRevision.value = true;
            try {
                const { data } = await axios.post('/api/roadmap/circuito/modo-revision');
                modoRevisionVence.value = data.modo_revision_vence || null;
            } finally {
                togglingRevision.value = false;
            }
        }

        async function toggle() {
            if (toggling.value) return;
            toggling.value = true;
            try {
                const { data } = await axios.post('/api/roadmap/circuito/toggle');
                pausado.value = !!data.circuito_pausado;
                pollEstado();   // #343: refresca circuito_pausado_info (desde/por) al toque
            } finally {
                toggling.value = false;
            }
        }

        function toggleSeg(it) {
            if (!seg[it.id]) {
                seg[it.id] = {
                    titulo: '',
                    descripcion: `Origen #${it.id}: ${it.title}\n\n${it.recomendacion || ''}`.trim(),
                    nivel: it.nivel_riesgo || '',
                    cerrar: true,
                };
            }
            segOpen[it.id] = !segOpen[it.id];
        }

        async function crearSeguimiento(it) {
            if (deciding.value || !seg[it.id] || !seg[it.id].titulo) return;
            deciding.value = it.id;
            try {
                const s = seg[it.id];
                await axios.post('/api/roadmap/circuito/seguimiento', {
                    origen_item_id: it.id,
                    titulo: s.titulo,
                    descripcion: s.descripcion || null,
                    nivel_riesgo: s.nivel || null,
                    cerrar_origen: !!s.cerrar,
                    comentario: coment[it.id] || null,
                });
                delete seg[it.id];
                segOpen[it.id] = false;
                await load();
            } finally {
                deciding.value = null;
            }
        }

        // Marca y PERSISTE la opción elegida de UNA pregunta al instante (sin cambiar el estado).
        // #431/#432: se guarda por CLAVE estable (op.clave) contra su pregunta; sobrevive al recargar.
        async function elegirOpcion(it, pg, op) {
            if (!sel[it.id]) sel[it.id] = {};
            sel[it.id][pg.id] = op.clave;
            delete aviso[it.id];
            revisandoId.value = it.id;   // #507: el sidebar sigue al item con el que se interactúa
            try {
                await axios.post('/api/roadmap/circuito/elegir-opcion', { id: it.id, pregunta_id: pg.id, opcion: op.clave });
            } catch (e) {
                // No bloquea: la selección local queda aplicada, se reintenta al recargar.
            }
            // #507: al contestar, avanza sola a la siguiente pregunta pendiente del item.
            avanzarAPendiente(it);
        }

        // #1069 — «otra respuesta»: persiste el texto libre de UNA pregunta y la da por respondida.
        const libre = reactive({});
        async function elegirLibre(it, pg) {
            const k = it.id + ':' + pg.id;
            const texto = (libre[k] || '').trim();
            if (!texto) return;
            if (!sel[it.id]) sel[it.id] = {};
            delete aviso[it.id];
            revisandoId.value = it.id;
            try {
                await axios.post('/api/roadmap/circuito/elegir-opcion', { id: it.id, pregunta_id: pg.id, texto_libre: texto });
                sel[it.id][pg.id] = 'otra';
                pg.respuesta_libre = texto;
                pg.opcion_elegida = 'otra';
                libre[k] = '';
            } catch (e) {
                setAviso(it.id, 'warn', 'No se pudo guardar la respuesta. Intenta de nuevo.');
                return;
            }
            avanzarAPendiente(it);
        }

        async function decidir(it, accion) {
            if (deciding.value) return;
            // Guard #431/#432: aprobar sin responder TODAS las preguntas con opciones → aviso, sin POST.
            if (accion === 'aprobar' && it.preguntas && it.preguntas.length) {
                const faltan = it.preguntas.filter(pg => pg.opciones && pg.opciones.length
                    && !selPreg(it.id, pg.id) && !pg.opcion_elegida);
                if (faltan.length) {
                    setAviso(it.id, 'warn', faltan.length === 1
                        ? 'Elige una opción antes de aprobar.'
                        : ('Responde las ' + faltan.length + ' preguntas antes de aprobar.'));
                    return;
                }
            }
            deciding.value = it.id;
            delete aviso[it.id];
            // #3952 — actualización optimista: la tarjeta sale ya; si el servidor falla vuelve a su lugar.
            const optimista = accion === 'comentar' ? null : quitarTarjeta(cola.value, it.id);
            if (optimista) cola.value = optimista.lista;
            try {
                await axios.post('/api/roadmap/circuito/decidir', {
                    id: it.id,
                    accion,
                    respuestas: sel[it.id] || {},
                    comentario: coment[it.id] || null,
                    solo_comentario: !!soloComentario[it.id],
                });
                delete sel[it.id];
                delete coment[it.id];
                delete soloComentario[it.id];
                if (accion === 'comentar') setAviso(it.id, 'ok', 'Comentario guardado.');
                load(); // refresca en segundo plano, sin vaciar los paneles
            } catch (e) {
                if (optimista) cola.value = optimista.restaurar(cola.value);
                // #431: NUNCA fallar en silencio. Muestra el motivo (422 del guard, 403, etc.) y
                //        CONSERVA la selección/comentario para reintentar.
                const d = (e && e.response && e.response.data) || {};
                const msg = d.error
                    || 'No se pudo guardar la decisión. Revisa tu conexión e intenta de nuevo.';

                // 2A.3 §3 — FRENO HUMANO: aprobar y desbloquear son dos intenciones distintas y el
                // sistema hace bien en distinguirlas. Pero cuando el freno lo puso una persona y
                // quien aprueba puede levantarlo, mandarlo a editar el título a mano es un callejón
                // (son 33 items). Se ofrece la salida aquí mismo; el backend registra en el log qué
                // freno se quitó y cómo decía el título antes.
                if (d.desbloqueable && accion === 'aprobar') {
                    if (window.confirm(msg + '\n\n¿Quitar el freno y aprobar de todos modos?')) {
                        try {
                            await axios.post('/api/roadmap/circuito/decidir', {
                                id: it.id,
                                accion: 'aprobar',
                                respuestas: sel[it.id] || {},
                                comentario: coment[it.id] || null,
                                forzar: true,
                            });
                            delete sel[it.id];
                            delete coment[it.id];
                            delete soloComentario[it.id];
                            setAviso(it.id, 'ok', 'Freno quitado. El item vuelve a la cola.');
                            await load();
                        } catch (e2) {
                            const m2 = (e2 && e2.response && e2.response.data && e2.response.data.error)
                                || 'No se pudo quitar el freno.';
                            setAviso(it.id, 'err', m2);
                        }
                    } else {
                        setAviso(it.id, 'warn', 'Se deja frenado. La decisión quedó registrada.');
                    }
                    return;
                }

                setAviso(it.id, 'err', msg);
            } finally {
                deciding.value = null;
            }
        }

        // [BUG][UI/UX][TORRE] Navegación desde Actividad reciente a la ubicación ACTUAL del item.
        const highlightId = ref(null);
        let deepLinkDone = false;

        function estadoAprobLabel(e) {
            return {
                pendiente_revision: 'pendiente revisión',
                requiere_irving: 'requiere Irving',
                en_progreso: 'en progreso',
                aprobado_irving: 'aprobado',
                aprobado_claude: 'aprobado (auto)',
                completado: 'completado',
                cancelado: 'cancelado',
                rechazado: 'rechazado',
            }[e] || e || '—';
        }

        // Detalle read-only real del item (funciona en CUALQUIER estación) — fallback y "Ver recorrido".
        function verRecorrido(ev) {
            window.open('/roadmap/item/' + ev.id, '_blank', 'noopener');
        }

        // Resalta + hace scroll a la tarjeta del item si está en ESTA vista (bandeja/panorama).
        function highlightInPage(id) {
            const el = document.getElementById('tc-item-' + id);
            if (!el) return false;
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            highlightId.value = id;
            setTimeout(() => { if (highlightId.value === id) highlightId.value = null; }, 3500);
            return true;
        }

        // Abre el item en su ubicación ACTUAL: bandeja (panorama) → resalta in-page; resto → detalle real.
        function openItem(ev) {
            if (ev && ev.ubicacion_tab === 'panorama' && cola.value.some((c) => c.id === ev.id)) {
                if (highlightInPage(ev.id)) return;
            }
            verRecorrido(ev);   // rule #5: nunca dejar al usuario en pantalla vacía
        }

        // CIRC-02c Fase 2 (#9991140) — click de una fila del banner watchdog: los items de
        // pendientes_60min no siempre siguen en "Tu bandeja" (ya pudieron responderse), así que
        // intenta resaltar in-page y si no está aquí abre su detalle real (mismo patrón que openItem).
        function irWatchdogItem(itemId) {
            if (highlightInPage(itemId)) return;
            verRecorrido({ id: itemId });
        }

        // Deep-link /releases?item=NNN — corre una vez tras cargar la bandeja: si el item está aquí lo
        // resalta; si no, abre su detalle real (misma pestaña) para no dejar pantalla vacía.
        function maybeDeepLink() {
            if (deepLinkDone) return;
            const params = new URLSearchParams(window.location.search);
            const raw = params.get('item');
            if (!raw) { deepLinkDone = true; return; }
            const id = parseInt(raw, 10);
            if (!id) { deepLinkDone = true; return; }
            deepLinkDone = true;
            nextTick(() => {
                if (cola.value.some((c) => c.id === id)) {
                    highlightInPage(id);
                } else {
                    window.location.assign('/roadmap/item/' + id);
                }
            });
        }

        // FASE 1 — Validación funcional por Irving.
        function abrirYProbar(c) {
            // #1003 — ya NO cae al ticket (/roadmap/item/N): si no hay pantalla identificada
            // (c.enlace_probar vacío) el botón ni se muestra (ver template), así que aquí siempre
            // debe venir poblado; el guard queda solo por si acaso.
            if (!c.enlace_probar) return;
            window.open(c.enlace_probar, '_blank', 'noopener');
        }
        async function validarFunciona(c) {
            if (valBusy.value) return;
            valBusy.value = c.id;
            try {
                await axios.post('/api/roadmap/validacion/aprobar', { id: c.id });
                cambiosValidacion.value = cambiosValidacion.value.filter((x) => x.id !== c.id);
            } catch (e) {
                aviso.value = 'No se pudo marcar como validado. Reintenta.';
            } finally {
                valBusy.value = null;
            }
        }
        async function reportarProblema(c) {
            const comentario = window.prompt('¿Qué NO hace lo solicitado? Se guarda y pasa a revisión técnica. (NO se revierte — eso es una fase aparte.)');
            if (!comentario || !comentario.trim()) return;
            if (valBusy.value) return;
            valBusy.value = c.id;
            try {
                await axios.post('/api/roadmap/validacion/reportar', { id: c.id, comentario: comentario.trim() });
                cambiosValidacion.value = cambiosValidacion.value.filter((x) => x.id !== c.id);
            } catch (e) {
                aviso.value = 'No se pudo reportar el problema. Reintenta.';
            } finally {
                valBusy.value = null;
            }
        }

        onMounted(() => {
            allViewHasPermission().then(p => { hasPermission.data = new Permission(p); }).catch(() => {}); // #9991164
            load();
            initVoces();
            // Polling en vivo del estado ligero + ticker local para el cronómetro/heartbeat.
            estadoTimer = setInterval(() => pollEstado(true), 15000);
            tickTimer = setInterval(() => { nowMs.value = Date.now(); }, 1000);
            // #9991140 — polling propio del watchdog de respuestas, cada 15s.
            watchdogTimer = setInterval(() => { if (!document.hidden) cargarWatchdogRespuestas(); }, 15000);
        });
        onUnmounted(() => {
            if (estadoTimer) clearInterval(estadoTimer);
            if (tickTimer) clearInterval(tickTimer);
            if (watchdogTimer) clearInterval(watchdogTimer);
            if (disparoMsgTimer) clearTimeout(disparoMsgTimer);
            if (window.speechSynthesis) window.speechSynthesis.cancel(); // no dejar voz sonando al salir de la Torre (spa-nav)
        });

        return {
            hasPermission, // #9991164
            busca, buscarItems, buscarEnter,
            loading, toggling, pausado, pausadoInfo, pausaOlvidada, pausaHorasTxt, pausaLimiteCuenta, pausaLimiteHoraTxt, generatedAt, total, est, nivel, niveles, barH,
            cola, colaEjecutable, resumenCola, agendados, agendadosOpen, fechaCorta, actividad, riesgos, auditItem, lvClass, sevLabel, sevClass, riskText,
            // #9990906 (CIRC-03 Fase C) — "Esperan un insumo tuyo"
            mergesPendientes, mergesTotal, mergesLiberan, colaEsperaInsumo, insumosPlanos, insumosFiltrados, tipoBandeja, frenadoLabel,
            evIcon, evColor, rel, toggle,
            // #torre: Actividad reciente navegable (abrir item / deep-link / recorrido)
            openItem, verRecorrido, estadoAprobLabel, highlightId,
            // FASE 1: Cambios para que Irving pruebe (validación funcional)
            cambiosValidacion, aprobadosVersion, aprobadosAbierto, valBusy, abrirYProbar, validarFunciona, reportarProblema,
            sel, coment, soloComentario, deciding, decidir, elegirOpcion, libre, elegirLibre, selPreg, aviso,
            // #477: tarjeta compacta nivel C
            descOpen, tecOpen, pregTecOpen, hayPregNat, preguntaNat, opcionNat, tieneDescExtendida, estadoLabelItem,
            // 🔊 Escuchar + 🔎 Ver más (compartido con Integración)
            hablando, leer, verMas,
            segOpen, seg, toggleSeg, crearSeguimiento,
            darkMode, ejecuciones, modo,
            // Estado en vivo (#335)
            live, running, estadoClass, estadoLabel, elapsedRunning, sinceBeat, fmtClock,
            ultimaHace, proximaEn, cronCaido, intervaloMin, schedulerBeatSecs, autoEjecutables,
            // #878 — ceros mudos: el front DEBE poder distinguir 0 de «no pude preguntar».
            errorCarga, bloquesFallidos, datosIncompletos, bloquesFallidosLista, falloBloque, kpi,
            // #878 — constancia visible + deshacer de lo que la máquina decidió sola.
            decisionesAuto, decididoAbierto, detalleAbierto, toggleDetalle, adjuntosRef, abrirAdjuntar, deshaciendo, deshacerMsg, deshacerAuto, verItemAuto, cargarDecisionesAuto, hace,
            // #880 — Épica #874 Fase 2: "por qué no avanza este item" (lectura)
            noAvanza, motivoOcioso,
            // Visor "Trabajando ahora" (#349)
            sesiones, resumenUltima, nowMs,
            logOpen, logTail, logPre, toggleLog,
            // Disparo manual + urgente (#337) · cola ejecutable + prioridad (#348)
            modoRevisionActivo, modoRevisionHora, canPausar, togglingRevision, toggleModoRevision,
            canDisparar, disparando, urgiendo, disparoMsg, disparar, marcarUrgente, prioLabel,
            // #507 sub-paso 4 — autopilot, terminales en vivo, bombitas por módulo y paginación
            autopilot, terminalesActivas, terminalesLibres,
            // #791 — KPI de decisiones mudas (foto del digest diario) junto al banner del autopilot
            digest, digestTitle, AYUDA_MUDAS, AYUDA_SEGUIMIENTO, AYUDA_FRENOS, AYUDA_SIN_MODELO, AYUDA_PROCESOS, frenosTitle, sinModeloTitle, procesosMudosTitle,
            contadores, moduloFiltro, moduloFiltroLabel, filtrarModulo, colaFiltrada, SIN_MODULO, bandejaTruncada,
            itemEnRevision, pregIdx, pregActual, pregPrev, pregNext, irAPregunta,
            preguntaRespondida, faltanPreguntas,
            // #766 — KPI "Frontera dura": aperturas de la válvula.
            fronteraDura, fronteraDuraDetalleAbierto,
            // CIRC-02c Fase 2 (#9991140) — watchdog del hilo de respuestas.
            alertasStorage, watchdogRespuestas, watchdogPendienteIds, sinRespuestaDias, irWatchdogItem,
            respEstadoClase, respEstadoLabel,
        };
    },
};
</script>

<style scoped>
.tc-wrap{
  --tc-surface:#fff; --tc-ink:#111827; --tc-muted:#6b7280; --tc-line:#e5e7eb;
  /* Segundo nivel de fondo: bloques embebidos DENTRO de una .tc-card (p. ej. la lista
     de agendados), que necesitan separarse de la superficie sin parecer otra tarjeta.
     Se usaba como var(--tc-bg2, rgba(0,0,0,.02)) sin estar definido en ninguna de las
     dos paletas: el fallback tiraba SIEMPRE, así que en oscuro pintaba negro traslúcido
     sobre un fondo ya oscuro en vez de aclarar. Falla callada: no rompe, sólo se ve mal. */
  --tc-bg2:#f8fafc;
  --tc-ok:#16a34a; --tc-info:#2563eb; --tc-warn:#d97706; --tc-bad:#dc2626; --tc-slate:#64748b; --tc-accent:#0d9488;
  max-width:1160px;margin:0 auto;color:var(--tc-ink);
  font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;
}
.tc-statusbar{display:flex;align-items:center;justify-content:space-between;gap:16px;background:var(--tc-surface);border:1px solid var(--tc-line);border-radius:14px;padding:14px 18px;box-shadow:0 1px 2px rgba(0,0,0,.04);}
.tc-left{display:flex;align-items:center;gap:12px;}
.tc-pill{display:inline-flex;align-items:center;gap:7px;font-size:12.5px;font-weight:600;padding:5px 11px;border-radius:999px;}
.tc-run{background:#ecfdf5;color:#047857;}
.tc-pause{background:#fef2f2;color:#b91c1c;}
.tc-dotlive{width:8px;height:8px;border-radius:50%;background:#10b981;box-shadow:0 0 0 3px #10b98133;}
.tc-h1{font-size:16px;margin:0;font-weight:700;}
.tc-meta{font-size:12.5px;color:var(--tc-muted);}
.tc-loading{padding:24px 4px;}
.tc-killbtn{font-size:12.5px;font-weight:600;color:#b91c1c;background:#fff;border:1px solid #fecaca;padding:7px 13px;border-radius:9px;cursor:pointer;}
.tc-killbtn.tc-resume{color:#047857;border-color:#bbf7d0;background:#f0fdf4;}
.tc-killbtn:disabled{opacity:.6;cursor:default;}
/* ── Estado en vivo (#335) ── */
.tc-idle{background:#f1f5f9;color:#475569;}
.tc-livedot{width:9px;height:9px;border-radius:50%;background:#10b981;flex:0 0 auto;animation:tc-pulse 1.3s infinite;}
@keyframes tc-pulse{0%{box-shadow:0 0 0 0 rgba(16,185,129,.5)}70%{box-shadow:0 0 0 7px rgba(16,185,129,0)}100%{box-shadow:0 0 0 0 rgba(16,185,129,0)}}
.tc-statdot{width:8px;height:8px;border-radius:50%;background:currentColor;opacity:.7;flex:0 0 auto;}
.tc-hnorm{color:var(--tc-muted);font-weight:400;}
.tc-strong{color:var(--tc-ink);}
.tc-beat{color:var(--tc-ok);font-weight:600;}
.tc-barbtns{display:flex;gap:8px;align-items:center;flex:0 0 auto;}
/* #1030 — etiqueta de tipo en la bandeja: decisión, respuesta o insumo */
.tc-tipo{font-size:10.5px;font-weight:700;padding:2px 7px;border-radius:999px;text-transform:uppercase;letter-spacing:.03em;white-space:nowrap;}
.tc-tipo-decision{background:var(--mn-50);color:var(--mn-principal-texto);}
.tc-tipo-respuesta{background:#ecfeff;color:#0e7490;}
.tc-tipo-insumo{background:#fff7ed;color:#c2410c;}
.tc-bandeja-cuenta{margin:-6px 0 6px;}
/* #1030 — encabezado plegable (Decidido sin ti, Detalle técnico) */
.tc-colapsa{display:flex;align-items:center;gap:8px;width:100%;background:none;border:0;padding:0;cursor:pointer;color:var(--tc-ink);text-align:left;}
.tc-colapsa-caret{font-size:13px;color:var(--tc-muted);width:12px;}
.tc-colapsa-t{margin:0;white-space:nowrap;}
/* #1030 — bloques visibles en columna y el «Detalle técnico» plegable */
.tc-stack{display:flex;flex-direction:column;gap:14px;}
.tc-detalle{margin-top:14px;}
.tc-detalle-hint{font-size:11.5px;font-weight:400;text-transform:none;letter-spacing:0;margin-left:4px;}
.tc-detalle-body{display:flex;flex-direction:column;gap:14px;margin-top:14px;}
.tc-detalle-body > .tc-card{margin-top:0!important;margin-bottom:0!important;box-shadow:none;}
.tc-aviso-1030{margin:-4px 0 10px;padding:6px 10px;border-radius:8px;font-size:12px;font-weight:600;background:#fffbeb;color:#b45309;border:1px solid #fde68a;}
.tc-aviso-1030-ok{background:#f0fdfa;color:#0f766e;border-color:#99f6e4;font-weight:500;}
.tc-merge-lista{margin:6px 0 0;padding-left:18px;font-size:13px;}
.tc-merge-n{margin-left:8px;color:var(--tc-warn);white-space:nowrap;}
.tc-frenado{margin-right:10px;white-space:nowrap;}
.tc-exec-sale{margin-left:6px;font-size:11px;font-weight:600;color:var(--tc-ok);}
.tc-exec-turno{margin-left:6px;font-size:11px;font-weight:600;color:var(--tc-muted);}
@media (max-width:640px){ .tc-detalle-hint{display:none;} }
/* #1030 — línea de estado: enlace a Terminales y acomodo en pantalla chica (se revisa desde el teléfono) */
.tc-estado-txt{min-width:0;}
.tc-vercircuito{color:var(--tc-accent);font-weight:600;text-decoration:none;}
.tc-vercircuito:hover{text-decoration:underline!important;}
@media (max-width:640px){
  .tc-statusbar{flex-wrap:wrap;padding:12px;}
  .tc-left{align-items:flex-start;}
  .tc-barbtns{flex-wrap:wrap;width:100%;}
  .tc-barbtns > button{flex:1 1 auto;}
}
.tc-logbtn{font-size:12.5px;font-weight:600;color:var(--tc-ink);background:var(--tc-surface);border:1px solid var(--tc-line);padding:7px 13px;border-radius:9px;cursor:pointer;}
.tc-logbtn-on{border-color:var(--tc-accent);color:var(--tc-accent);}
/* ── Disparo manual + urgente (#337) ── */
.tc-runbtn{font-size:12.5px;font-weight:700;color:#fff;background:var(--tc-accent);border:1px solid var(--tc-accent);padding:7px 13px;border-radius:9px;cursor:pointer;}
.tc-runbtn:disabled{opacity:.5;cursor:default;}
.tc-btn-urg{background:#fff7ed;color:#c2410c;border-color:#fed7aa;}
.tc-btn-urg-on{background:#fb923c;color:#fff;border-color:#f97316;}
.tc-btn-tts-on{background:var(--tc-accent);color:#fff;border-color:var(--tc-accent);}
.tc-disparo-msg{margin-top:12px;padding:9px 14px;border-radius:10px;font-size:12.8px;background:rgba(45,212,191,.12);color:#0f766e;border:1px solid #99f6e4;}
.tc-alert{margin-top:12px;padding:10px 14px;border-radius:10px;font-size:12.8px;line-height:1.4;background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;}
.tc-alert-soft{background:#fffbeb;color:#b45309;border-color:#fde68a;}
.tc-alert-info{background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe;}
.tc-livelog{margin-top:12px;background:#0a1120;border:1px solid #1e293b;border-radius:12px;overflow:hidden;}
.tc-livelog-head{display:flex;align-items:center;justify-content:space-between;padding:9px 14px;border-bottom:1px solid #1e293b;font-size:12px;color:#8b97ab;}
.tc-livelog-tag{display:inline-flex;align-items:center;gap:7px;color:#4ade80;font-weight:700;}
.tc-livelog-pre{margin:0;padding:12px 14px;font-family:ui-monospace,"SF Mono",Menlo,Consolas,monospace;font-size:12px;line-height:1.55;color:#b8c4d8;height:240px;overflow:auto;white-space:pre-wrap;word-break:break-word;}
.tc-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-top:0;}
.tc-kpi{background:var(--tc-surface);border:1px solid var(--tc-line);border-radius:12px;padding:13px 15px;}
.tc-n{font-size:26px;font-weight:700;line-height:1.1;}
.tc-l{font-size:12px;color:var(--tc-muted);margin-top:3px;}
.tc-bar{height:3px;border-radius:2px;margin-top:9px;}
.tc-grid{display:grid;grid-template-columns:1.15fr 1fr;gap:14px;margin-top:14px;}
.tc-card{background:var(--tc-surface);border:1px solid var(--tc-line);border-radius:14px;padding:16px 18px;box-shadow:0 1px 2px rgba(0,0,0,.04);}
.tc-h2{font-size:12.5px;letter-spacing:.04em;text-transform:uppercase;color:var(--tc-muted);margin:0 0 12px;font-weight:700;}
.tc-inbox-item{display:flex;gap:11px;align-items:flex-start;padding:10px 0;border-top:1px solid var(--tc-line);}
.tc-inbox-item:first-of-type{border-top:none;}
.tc-tag{flex:0 0 auto;font-size:11px;font-weight:700;padding:2px 7px;border-radius:6px;margin-top:1px;}
.tc-lvC{background:#fef2f2;color:#b91c1c;} .tc-lvB{background:#fffbeb;color:#b45309;} .tc-lvA{background:#ecfdf5;color:#047857;} .tc-lvNone{background:#f1f5f9;color:#475569;}
.tc-s{font-size:12px;color:var(--tc-muted);margin-top:2px;}
.tc-badge{display:inline-block;font-size:10px;font-weight:700;padding:1px 7px;border-radius:999px;vertical-align:middle;white-space:nowrap;}
.tc-badge-dec{background:#fffbeb;color:#b45309;}
.tc-btn-voz{background:#fff;color:var(--tc-accent);border-color:var(--tc-line);}
.tc-btn-ver{background:#f0fdfa;color:#0f766e;border-color:#99f6e4;}
.tc-idnum{color:var(--tc-accent);font-weight:700;}
.tc-inbox-body{flex:1;min-width:0;}
.tc-opts{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;}
.tc-otra{display:flex;gap:6px;align-items:flex-start;margin-top:8px;}
.tc-otra .tc-seg-in{margin-bottom:0;flex:1;}
.tc-otra-sel .tc-seg-in{border-color:var(--tc-ok,#16a34a);}
.tc-noopts{margin-top:8px;font-size:12px;font-style:italic;color:var(--tc-muted);}
/* CIRC-02c Fase 2 (#9991140) — hilo de respuestas de SOLO LECTURA dentro de la tarjeta. */
.tc-resp-wrap{margin-top:10px;padding-top:8px;border-top:1px dashed var(--tc-line);}
.tc-resp-head{font-size:11px;font-weight:700;letter-spacing:.03em;text-transform:uppercase;color:var(--tc-muted);margin-bottom:6px;}
.tc-resp-row{padding:5px 0;font-size:12px;}
.tc-resp-row + .tc-resp-row{border-top:1px solid var(--tc-line);}
.tc-resp-badge{display:inline-block;font-size:10.5px;font-weight:700;border-radius:6px;padding:1px 7px;margin-right:6px;}
.tc-resp-badge-ok{background:#ecfdf5;color:#047857;}
.tc-resp-badge-warn{background:#fffbeb;color:#b45309;}
.tc-resp-badge-info{background:#f1f5f9;color:#475569;}
.tc-resp-autor{font-weight:600;margin-right:6px;}
.tc-resp-fecha{color:var(--tc-muted);font-size:11px;}
.tc-resp-cuerpo{margin-top:3px;color:var(--tc-ink);white-space:pre-wrap;}
.tc-resp-empty-auditor{margin-top:10px;font-size:12px;color:var(--tc-warn);font-style:italic;}
/* Banner watchdog (#9991140) — filas clickeables dentro del banner rojo de arriba. */
.tc-watchdog-list{margin-top:6px;display:flex;flex-direction:column;gap:4px;}
.tc-watchdog-row{text-align:left;background:none;border:none;padding:2px 0;font-size:12px;color:inherit;text-decoration:underline;cursor:pointer;}
/* #477 — tarjeta compacta nivel C */
.tc-t-compact{display:flex;align-items:center;flex-wrap:wrap;gap:8px;font-size:12px;}
.tc-titulo-c{font-size:14px;font-weight:700;line-height:1.35;margin-top:4px;}
/* #652 — el ticket en llano: es la línea que se lee, no un subtítulo. */
.tc-titulo-nat{font-size:14.5px;font-weight:600;line-height:1.5;margin-top:6px;color:var(--tc-ink);}
.tc-tec-wrap{margin-top:6px;}
.tc-tec-toggle{font-size:11.5px;font-weight:600;color:var(--tc-muted);background:none;border:none;padding:0;cursor:pointer;}
.tc-tec-toggle:hover{text-decoration:underline;color:var(--tc-accent);}
.tc-tec-panel{margin-top:5px;padding:7px 10px;border:1px solid var(--tc-line);border-radius:6px;background:#f8fafc;
  font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11.5px;line-height:1.45;color:var(--tc-ink);}
.tc-modulo-chip{font-size:11px;font-weight:600;color:var(--tc-muted);background:var(--tc-line);border-radius:6px;padding:1px 8px;}
/* 2A.3 — badges de freno/aviso. El rojo FRENA, el ámbar sólo informa: la diferencia tiene que
   leerse de un vistazo, porque es exactamente la distinción que el sistema no tenía. */
.tc-frn{font-size:11px;font-weight:700;border-radius:6px;padding:1px 8px;white-space:nowrap;}
.tc-frn-hum{background:#fef2f2;color:#b91c1c;}
.tc-frn-cls{background:#fffbeb;color:#b45309;}
.tc-frn-prod{background:var(--mn-50);color:var(--mn-principal-texto);}
.tc-dark .tc-frn-hum{background:rgba(248,113,113,.15);color:#f87171;}
.tc-dark .tc-frn-cls{background:rgba(251,191,36,.15);color:#fbbf24;}
.tc-dark .tc-frn-prod{background:rgba(var(--mn-principal-rgb), .18);color:var(--mn-200);}
.tc-dec-label{font-size:11px;font-weight:700;letter-spacing:.03em;text-transform:uppercase;color:var(--tc-muted);margin-bottom:2px;}
.tc-desc-wrap{margin-top:10px;}
.tc-desc-toggle{font-size:12px;font-weight:600;color:var(--tc-accent);background:none;border:none;padding:0;cursor:pointer;}
.tc-desc-toggle:hover{text-decoration:underline;}
.tc-desc-panel{margin-top:8px;padding:10px 12px;border:1px solid var(--tc-line);border-radius:8px;background:#f8fafc;}
.tc-desc-block{margin-bottom:10px;}
.tc-desc-block:last-child{margin-bottom:0;}
.tc-desc-block b{font-size:11px;text-transform:uppercase;letter-spacing:.03em;color:var(--tc-muted);}
.tc-desc-block p{margin:3px 0 0;font-size:12.5px;line-height:1.5;color:var(--tc-ink);}
.tc-desc-pre{white-space:pre-wrap;}
/* #9990906 (CIRC-03 Fase C) — "Esperan un insumo tuyo": acordeón por tipo, tinte ámbar para
   distinguirlo visualmente de "Tu bandeja" (que usa el azul/teal de acento). */
.tc-insumo-grupo{margin-top:8px;}
.tc-insumo-grupo:first-child{margin-top:0;}
.tc-insumo-grupo-head{display:flex;align-items:center;justify-content:space-between;width:100%;
  font-size:13px;font-weight:600;color:#b45309;background:#fffbeb;border:1px solid #fde68a;
  border-radius:9px;padding:8px 12px;cursor:pointer;text-align:left;}
.tc-insumo-grupo-head:hover{background:#fef3c7;}
.tc-insumo-grupo-body{padding:2px 4px 4px;}
.tc-dark .tc-insumo-grupo-head{background:rgba(251,191,36,.1);color:#fbbf24;border-color:rgba(251,191,36,.3);}
.tc-dark .tc-insumo-grupo-head:hover{background:rgba(251,191,36,.16);}
/* #9990912 — KPI "Esperan un insumo": mismo tinte ámbar que .tc-insumo-grupo-head, para que el
   número de arriba y la sección de abajo se lean como el mismo dato. */
.tc-kpi-insumo{color:#b45309;}
.tc-kpi-insumo-bar{background:#b45309;}
.tc-dark .tc-kpi-insumo{color:#fbbf24;}
.tc-dark .tc-kpi-insumo-bar{background:#fbbf24;}
/* #432 — brief multi-pregunta: cada pregunta un bloque con su texto + fase + opciones. */
.tc-preguntas{margin-top:8px;display:flex;flex-direction:column;gap:12px;}
.tc-pregunta{border-left:3px solid var(--tc-line);padding-left:10px;}
.tc-pregunta-t{font-size:13px;font-weight:600;color:var(--tc-ink);}
.tc-pregunta-num{color:var(--tc-accent);margin-right:4px;}
.tc-fase-badge{display:inline-block;font-size:10px;font-weight:700;color:var(--mn-700);background:var(--mn-100);border-radius:6px;padding:1px 6px;margin-left:6px;vertical-align:middle;}
.tc-opt{font-size:12px;padding:5px 10px;border-radius:8px;border:1px solid var(--tc-line);background:#fff;color:var(--tc-ink);cursor:pointer;text-align:left;}
.tc-opt:hover{border-color:var(--tc-accent);}
.tc-opt-sel{border-color:var(--tc-accent);background:#f0fdfa;color:#0f766e;font-weight:600;box-shadow:0 0 0 2px #0d948822;}
/* #431 — RECOMENDADA (verde de marca) distinta de SELECCIONADA (borde/anillo). Pueden coexistir. */
.tc-opt-rec{border-color:#16a34a;background:#f0fdf4;}
.tc-opt-badge{display:inline-block;font-size:9px;font-weight:800;letter-spacing:.03em;color:#166534;background:#bbf7d0;border-radius:6px;padding:1px 5px;margin-right:6px;vertical-align:middle;}
.tc-opt-sel.tc-opt-rec{box-shadow:0 0 0 2px #0d948844;}
.tc-aviso{font-size:12px;font-weight:600;padding:2px 8px;border-radius:6px;}
.tc-aviso-err{color:#b91c1c;background:#fee2e2;}
.tc-aviso-ok{color:#166534;background:#dcfce7;}
.tc-aviso-warn{color:#92400e;background:#fef3c7;}
.tc-coment{width:100%;margin-top:8px;font-size:12.5px;padding:7px 9px;border:1px solid var(--tc-line);border-radius:8px;resize:vertical;font-family:inherit;}
.tc-solo-coment{display:flex;align-items:center;gap:6px;margin-top:6px;font-size:12px;color:var(--tc-muted);cursor:pointer;}
.tc-actions{display:flex;align-items:center;flex-wrap:wrap;gap:8px;margin-top:8px;}
.tc-btn{font-size:12px;font-weight:600;padding:6px 12px;border-radius:8px;border:1px solid transparent;cursor:pointer;}
.tc-btn:disabled{opacity:.6;cursor:default;}
.tc-btn-ok{background:#ecfdf5;color:#047857;border-color:#bbf7d0;}
.tc-btn-no{background:#fef2f2;color:#b91c1c;border-color:#fecaca;}
.tc-btn-mut{background:#f8fafc;color:#475569;border-color:var(--tc-line);}
.tc-btn-seg{background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe;}
.tc-seg{margin-top:8px;padding:10px;border:1px dashed var(--tc-line);border-radius:8px;}
.tc-seg-in{width:100%;margin-bottom:6px;font-size:12.5px;padding:6px 9px;border:1px solid var(--tc-line);border-radius:7px;font-family:inherit;}
.tc-seg-row{display:flex;align-items:center;flex-wrap:wrap;gap:8px;}
.tc-seg-sel{font-size:12px;padding:5px 8px;border:1px solid var(--tc-line);border-radius:7px;background:#fff;}
.tc-seg-chk{font-size:12px;color:var(--tc-muted);display:flex;align-items:center;gap:4px;}
.tc-feed{display:flex;flex-direction:column;}
.tc-ev{display:flex;gap:11px;padding:9px 0;border-top:1px solid var(--tc-line);font-size:13px;line-height:1.35;}
.tc-ev:first-child{border-top:none;}
.tc-icn{flex:0 0 auto;width:22px;height:22px;border-radius:6px;display:grid;place-items:center;font-size:12px;color:#fff;font-weight:700;margin-top:1px;}
.tc-when{font-size:11.5px;color:var(--tc-muted);}
/* [BUG][UI/UX][TORRE] Actividad reciente navegable */
.tc-ev-click{cursor:pointer;border-radius:8px;transition:background .12s;}
.tc-ev-click:hover{background:#f8fafc;}
.tc-ev-main{flex:1 1 auto;min-width:0;}
.tc-ev-meta{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin:4px 0 2px;}
.tc-ev-badge{font-size:10.5px;font-weight:700;padding:2px 7px;border-radius:999px;white-space:nowrap;}
.tc-ev-estado{background:#eff6ff;color:#1d4ed8;}
.tc-ev-ubic{background:#fefce8;color:#a16207;}
.tc-ev-next{font-size:11px;color:var(--tc-muted);}
.tc-ev-actions{flex:0 0 auto;display:flex;flex-direction:column;gap:6px;align-items:flex-end;}
@media (max-width:640px){.tc-ev{flex-wrap:wrap;}.tc-ev-actions{flex-direction:row;width:100%;justify-content:flex-end;}}
@keyframes tc-pulse{0%{box-shadow:0 0 0 0 rgba(59,130,246,.45);}100%{box-shadow:0 0 0 10px rgba(59,130,246,0);}}
.tc-highlight{background:#eff6ff!important;border-radius:8px;animation:tc-pulse 1s ease-out 2;outline:2px solid #3b82f6;outline-offset:2px;}
/* FASE 1 — Cambios para que Irving pruebe */
.tc-val{border:1px solid var(--tc-line);border-radius:10px;padding:11px 13px;margin-bottom:10px;background:#fbfefc;}
.tc-val-head{display:flex;flex-wrap:wrap;gap:8px;align-items:center;font-size:14px;}
.tc-val-grid{display:grid;grid-template-columns:1fr 1fr;gap:6px 16px;margin:8px 0;font-size:12.5px;line-height:1.4;}
.tc-val-grid > div{min-width:0;}
.tc-val-k{display:block;font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.02em;color:var(--tc-muted);}
.tc-val-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:6px;}
.tc-btn-warn{background:#fffbeb;color:#b45309;border-color:#fde68a;}
@media (max-width:640px){.tc-val-grid{grid-template-columns:1fr;}}
.tc-dark .tc-val{background:rgba(74,222,128,.05);border-color:#243449;}
.tc-dark .tc-btn-warn{background:rgba(251,191,36,.12);color:#fbbf24;border-color:#5b4b1f;}
.tc-chartrow{display:flex;align-items:flex-end;gap:14px;height:150px;padding:6px 4px 0;}
.tc-col{flex:1;display:flex;flex-direction:column;align-items:center;gap:6px;justify-content:flex-end;}
.tc-colbar{width:100%;max-width:54px;border-radius:5px 5px 3px 3px;}
.tc-coln{font-size:13px;font-weight:700;} .tc-coll{font-size:11.5px;color:var(--tc-muted);text-align:center;}
.tc-risk{display:flex;gap:10px;align-items:flex-start;padding:8px 0;border-top:1px solid var(--tc-line);font-size:12.8px;line-height:1.35;}
.tc-risk:first-of-type{border-top:none;}
.tc-sev{flex:0 0 auto;font-size:10.5px;font-weight:700;padding:2px 6px;border-radius:5px;margin-top:1px;}
.tc-sevA{background:#fef2f2;color:#b91c1c;} .tc-sevM{background:#fffbeb;color:#b45309;} .tc-sevB{background:#f1f5f9;color:#475569;}
.tc-foot{font-size:11.5px;color:var(--tc-muted);margin-top:16px;text-align:center;}
.tc-ejec{display:flex;gap:10px;align-items:flex-start;padding:8px 0;border-top:1px solid var(--tc-line);}
.tc-ejec:first-of-type{border-top:none;}
.tc-ejec-body{min-width:0;}
.tc-ejec-head{font-size:12px;color:var(--tc-muted);}
.tc-ejec-rc{color:var(--tc-bad);font-weight:600;}
.tc-tag-modelo{font-weight:600;color:var(--tc-accent);}

/* ── Modo oscuro (responde al toggle de tema del proyecto: body[data-layout-mode] → darkMode) ── */
/* ── #507 sub-paso 4 — autopilot, layout con sidebar interno, bombitas y paginación ─────────────
   Todo se pinta con las variables del componente (--tc-*), que ya cambian solas en .tc-dark. */

/* Banner del autopilot */
.tc-ap{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;
  background:var(--tc-surface);border:1px solid var(--tc-line);border-left:3px solid var(--tc-accent);
  border-radius:12px;padding:10px 14px;margin-top:12px;}
.tc-ap-off{border-left-color:var(--tc-slate);opacity:.75;}
.tc-ap-pausa{border-left-color:var(--tc-bad);}
.tc-ap-l{display:flex;align-items:center;gap:9px;flex-wrap:wrap;min-width:0;}
.tc-ap-dot{width:8px;height:8px;border-radius:50%;flex:none;}
.tc-ap-on{background:var(--tc-accent);box-shadow:0 0 0 3px rgba(13,148,136,.22);}
.tc-ap-dim{background:var(--tc-slate);}
.tc-ap-t{font-size:13px;}
.tc-ap-pol{font-size:12px;color:var(--tc-muted);}
.tc-ap-r{display:flex;align-items:center;gap:14px;flex-wrap:wrap;}
.tc-ap-kpi{font-size:12px;color:var(--tc-muted);}
.tc-ap-kpi b{color:var(--tc-ink);font-size:13.5px;}
.tc-ap-kpi-dec b{color:var(--tc-warn);}
/* #791 — KPI de decisiones mudas (7d) junto al banner del autopilot */
.tc-ap-kpi-digest b{color:var(--tc-bad);}
.tc-ap-kpi-digest.tc-ap-kpi-ok b{color:var(--tc-ok);}
/* 2A.4 — frenos humanos en pie. Ámbar, no rojo: no es un error ni una alerta, es un recordatorio
   de decisiones propias. Usa el token de aviso para respetar claro/oscuro. */
.tc-ap-kpi-freno{cursor:help;}
.tc-ap-kpi-freno b{color:var(--tc-warn, #d98324);}
/* #807/#808 — rojo y con peso: son las dos senales que significan "esto esta roto", no "esto
   requiere tu atencion". Solo se renderizan cuando el numero es > 0. */
.tc-ap-kpi-roto{cursor:help;font-weight:600;}
.tc-ap-kpi-roto b{color:var(--tc-bad);}
.tc-ap-kpi-sub{font-size:10.5px;color:var(--tc-muted);}
/* #1048 — líneas de ayuda en llano bajo el banner del autopilot */
.tc-ap-ayuda{font-size:11px;color:var(--tc-muted);margin-top:6px;line-height:1.5;}

/* Layout de dos columnas: sidebar interno + contenido */
.tc-layout{display:flex;align-items:flex-start;gap:16px;margin-top:14px;}
.tc-side{flex:0 0 216px;position:sticky;top:12px;background:var(--tc-surface);border:1px solid var(--tc-line);
  border-radius:14px;padding:10px;max-height:calc(100vh - 40px);overflow:auto;}
.tc-main{flex:1 1 auto;min-width:0;}
.tc-side-h{font-size:11px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:var(--tc-muted);padding:4px 6px 8px;}
.tc-side-h2{border-top:1px solid var(--tc-line);margin-top:10px;padding-top:10px;}
.tc-side-vacio{font-size:12px;color:var(--tc-muted);padding:2px 6px 8px;}
.tc-side-mod{display:flex;align-items:center;justify-content:space-between;gap:8px;width:100%;
  background:transparent;border:0;border-radius:8px;padding:6px 7px;cursor:pointer;text-align:left;color:var(--tc-ink);}
.tc-side-mod:hover{background:rgba(13,148,136,.07);}
.tc-side-mod-on{background:rgba(13,148,136,.13);font-weight:600;}
.tc-side-mod-mut .tc-side-name{color:var(--tc-muted);font-style:italic;}
.tc-side-name{font-size:12.5px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.tc-bombita{flex:none;min-width:20px;height:20px;padding:0 6px;border-radius:999px;font-size:11px;font-weight:700;
  display:inline-flex;align-items:center;justify-content:center;background:var(--tc-warn);color:#fff;}
.tc-bombita-urg{background:var(--tc-bad);box-shadow:0 0 0 3px rgba(220,38,38,.20);}
.tc-bombita-mut{background:var(--tc-slate);}
.tc-side-clear{width:100%;margin-top:6px;background:transparent;border:1px dashed var(--tc-line);border-radius:8px;
  padding:5px;font-size:11.5px;color:var(--tc-muted);cursor:pointer;}
.tc-side-preg{display:flex;align-items:flex-start;gap:7px;width:100%;background:transparent;border:0;border-radius:8px;
  padding:6px 7px;cursor:pointer;text-align:left;color:var(--tc-ink);}
.tc-side-preg:hover{background:rgba(13,148,136,.07);}
.tc-side-preg-on{background:rgba(13,148,136,.13);}
.tc-side-preg-n{flex:none;width:16px;height:16px;border-radius:50%;background:var(--tc-line);color:var(--tc-muted);
  font-size:10px;font-weight:700;display:inline-flex;align-items:center;justify-content:center;margin-top:1px;}
.tc-side-preg-t{font-size:11.5px;line-height:1.35;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;}
.tc-side-preg-ok{flex:none;color:var(--tc-ok);font-size:12px;font-weight:700;}

/* Bandeja: subtítulo, filtro activo e item en revisión */
.tc-bandeja-sub{margin:-4px 0 10px;}
.tc-trunc{margin:-6px 0 10px;font-style:italic;}
.tc-filtro-aviso{display:flex;align-items:center;gap:8px;font-size:12px;color:var(--tc-muted);
  background:rgba(13,148,136,.07);border-radius:8px;padding:5px 9px;margin-bottom:10px;}
.tc-filtro-x{background:transparent;border:0;color:var(--tc-muted);cursor:pointer;font-size:12px;}
.tc-inbox-rev{box-shadow:inset 3px 0 0 var(--tc-accent);}

/* Paginación de preguntas */
.tc-dec-head{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:6px;}
.tc-preg-nav{display:inline-flex;align-items:center;gap:6px;}
.tc-preg-arrow{width:22px;height:22px;border-radius:6px;border:1px solid var(--tc-line);background:var(--tc-surface);
  color:var(--tc-ink);cursor:pointer;font-size:14px;line-height:1;}
.tc-preg-arrow:disabled{opacity:.4;cursor:default;}
.tc-preg-cnt{font-size:11.5px;font-weight:600;color:var(--tc-muted);}
.tc-preg-falta{font-size:11.5px;font-weight:600;color:var(--tc-warn);}
.tc-preg-ok{font-size:11.5px;font-weight:600;color:var(--tc-ok);}
.tc-opt-meta{display:block;margin-top:3px;font-size:10.5px;color:var(--tc-muted);text-transform:uppercase;letter-spacing:.03em;}

@media (max-width:900px){
  .tc-layout{flex-direction:column;}
  .tc-side{position:static;flex:1 1 auto;width:100%;max-height:none;}
}

.tc-dark{
  --tc-surface:#151d2e; --tc-ink:#e8edf6; --tc-muted:#8b97ab; --tc-line:#2a3550;
  /* En oscuro el segundo nivel ACLARA (no oscurece): sobre #151d2e, bajar más lo
     volvería indistinguible del fondo de página. */
  --tc-bg2:#1b2437;
  --tc-ok:#4ade80; --tc-info:#60a5fa; --tc-warn:#fbbf24; --tc-bad:#f87171; --tc-slate:#94a3b8; --tc-accent:#2dd4bf;
}
.tc-dark .tc-statusbar,.tc-dark .tc-kpi,.tc-dark .tc-card{box-shadow:0 1px 2px rgba(0,0,0,.35);}
/* #507 — tintes del sidebar interno/autopilot en oscuro (el teal claro no contrasta ahí) */
.tc-dark .tc-side,.tc-dark .tc-ap{box-shadow:0 1px 2px rgba(0,0,0,.35);}
.tc-dark .tc-side-mod:hover,.tc-dark .tc-side-preg:hover{background:rgba(45,212,191,.10);}
.tc-dark .tc-side-mod-on,.tc-dark .tc-side-preg-on{background:rgba(45,212,191,.16);}
.tc-dark .tc-filtro-aviso{background:rgba(45,212,191,.10);}
.tc-dark .tc-ap-on{box-shadow:0 0 0 3px rgba(45,212,191,.22);}
.tc-dark .tc-bombita-urg{box-shadow:0 0 0 3px rgba(248,113,113,.22);}
.tc-dark .tc-bombita{color:#0b1220;}
.tc-dark .tc-run{background:rgba(74,222,128,.14);color:#4ade80;}
.tc-dark .tc-pause{background:rgba(248,113,113,.14);color:#f87171;}
.tc-dark .tc-killbtn{background:#1c2740;color:#f87171;border-color:#5b2b2b;}
.tc-dark .tc-killbtn.tc-resume{background:#132a1f;color:#4ade80;border-color:#2b5b3b;}
.tc-dark .tc-badge-dec{background:rgba(251,191,36,.15);color:#fbbf24;}
/* CIRC-02c Fase 2 (#9991140) — hilo de respuestas */
.tc-dark .tc-resp-badge-ok{background:rgba(74,222,128,.15);color:#4ade80;}
.tc-dark .tc-resp-badge-warn{background:rgba(251,191,36,.15);color:#fbbf24;}
.tc-dark .tc-resp-badge-info{background:rgba(148,163,184,.15);color:#94a3b8;}
.tc-dark .tc-aviso-1030{background:rgba(251,191,36,.12);color:#fbbf24;border-color:#5b4a20;}
.tc-dark .tc-aviso-1030-ok{background:rgba(45,212,191,.10);color:#5eead4;border-color:#155e52;}
.tc-dark .tc-tipo-decision{background:rgba(var(--mn-principal-rgb), .18);color:var(--mn-200);}
.tc-dark .tc-tipo-respuesta{background:rgba(34,211,238,.15);color:#67e8f9;}
.tc-dark .tc-tipo-insumo{background:rgba(251,146,60,.15);color:#fdba74;}
.tc-dark .tc-btn-voz{background:#0f172a;color:#2dd4bf;border-color:#2a3550;}
.tc-dark .tc-btn-ver{background:rgba(45,212,191,.12);color:#2dd4bf;border-color:#265b57;}
.tc-dark .tc-ev-click:hover{background:rgba(148,163,184,.10);}
.tc-dark .tc-ev-estado{background:rgba(96,165,250,.15);color:#60a5fa;}
.tc-dark .tc-ev-ubic{background:rgba(251,191,36,.15);color:#fbbf24;}
.tc-dark .tc-highlight{background:rgba(59,130,246,.15)!important;outline-color:#3b82f6;}
.tc-dark .tc-idle{background:rgba(148,163,184,.15);color:#94a3b8;}
.tc-dark .tc-logbtn{background:#1c2740;color:#cbd5e1;border-color:#2a3550;}
.tc-dark .tc-logbtn-on{border-color:#2dd4bf;color:#2dd4bf;}
.tc-dark .tc-runbtn{background:#0f766e;border-color:#0f766e;color:#e8fffb;}
.tc-dark .tc-btn-urg{background:rgba(251,146,60,.14);color:#fdba74;border-color:#7c3a1d;}
.tc-dark .tc-btn-urg-on{background:#c2410c;color:#fff;border-color:#ea580c;}
.tc-dark .tc-disparo-msg{background:rgba(45,212,191,.12);color:#5eead4;border-color:#155e52;}
.tc-dark .tc-alert{background:rgba(248,113,113,.12);color:#f87171;border-color:#5b2b2b;}
.tc-dark .tc-alert-soft{background:rgba(251,191,36,.12);color:#fbbf24;border-color:#5b4a20;}
.tc-dark .tc-alert-info{background:rgba(96,165,250,.12);color:#60a5fa;border-color:#1e3a5f;}
.tc-dark .tc-lvA{background:rgba(74,222,128,.15);color:#4ade80;}
.tc-dark .tc-lvB{background:rgba(251,191,36,.15);color:#fbbf24;}
.tc-dark .tc-lvC{background:rgba(248,113,113,.15);color:#f87171;}
.tc-dark .tc-lvNone{background:rgba(148,163,184,.15);color:#94a3b8;}
.tc-dark .tc-sevA{background:rgba(248,113,113,.15);color:#f87171;}
.tc-dark .tc-sevM{background:rgba(251,191,36,.15);color:#fbbf24;}
.tc-dark .tc-sevB{background:rgba(148,163,184,.15);color:#cbd5e1;}
.tc-dark .tc-opt{background:#0f172a;color:#e8edf6;border-color:#2a3550;}
.tc-dark .tc-opt:hover{border-color:#2dd4bf;}
.tc-dark .tc-opt-sel{background:rgba(45,212,191,.15);color:#5eead4;border-color:#2dd4bf;box-shadow:0 0 0 2px rgba(45,212,191,.25);}
.tc-dark .tc-pregunta{border-left-color:#2a3550;}
.tc-dark .tc-modulo-chip{background:#1c2740;color:#8b97ab;}
.tc-dark .tc-desc-panel{background:#0f172a;border-color:#2a3550;}
.tc-dark .tc-fase-badge{color:var(--mn-100);background:rgba(var(--mn-principal-rgb), .22);}
.tc-dark .tc-opt-rec{border-color:#22c55e;background:rgba(34,197,94,.12);}
.tc-dark .tc-opt-badge{color:#bbf7d0;background:rgba(34,197,94,.25);}
.tc-dark .tc-aviso-err{color:#fecaca;background:rgba(239,68,68,.18);}
.tc-dark .tc-aviso-ok{color:#bbf7d0;background:rgba(34,197,94,.18);}
.tc-dark .tc-aviso-warn{color:#fde68a;background:rgba(245,158,11,.18);}
.tc-dark .tc-coment{background:#0f172a;color:#e8edf6;border-color:#2a3550;}
.tc-dark .tc-coment::placeholder{color:#64748b;}
.tc-dark .tc-btn-ok{background:rgba(74,222,128,.14);color:#4ade80;border-color:#2b5b3b;}
.tc-dark .tc-btn-no{background:rgba(248,113,113,.14);color:#f87171;border-color:#5b2b2b;}
.tc-dark .tc-btn-mut{background:#1c2740;color:#cbd5e1;border-color:#2a3550;}
.tc-dark .tc-btn-seg{background:rgba(96,165,250,.14);color:#60a5fa;border-color:#2b3f5b;}
.tc-dark .tc-seg{border-color:#2a3550;}
.tc-dark .tc-seg-in,.tc-dark .tc-seg-sel{background:#0f172a;color:#e8edf6;border-color:#2a3550;}
/* ── Cola ejecutable + prioridad (#348) ── */
.tc-execsum{display:flex;flex-wrap:wrap;align-items:center;gap:8px;font-size:13px;font-weight:700;margin:-4px 0 4px;}
.tc-execsum-auto{color:#047857;} .tc-execsum-dec{color:#b45309;} .tc-execsum-sin{color:var(--tc-muted);font-weight:600;}
.tc-execsum-sep{color:var(--tc-muted);font-weight:400;}
.tc-dark .tc-execsum-auto{color:#4ade80;} .tc-dark .tc-execsum-dec{color:#fbbf24;}
/* #958 — contador clickeable "N agendados" (expande la lista título+fecha, no gaveta ciega) */
.tc-execsum-btn{background:none;border:none;padding:0;font:inherit;font-weight:700;color:var(--mn-principal-texto);cursor:pointer;}
.tc-execsum-btn:hover,.tc-execsum-btn-on{text-decoration:underline;}
.tc-dark .tc-execsum-btn{color:var(--mn-200);}
.tc-agendados-list{margin:2px 0 12px;padding:8px 10px;border:1px solid var(--tc-line);border-radius:8px;background:var(--tc-bg2,rgba(0,0,0,.02));}
.tc-dark .tc-agendados-list{background:rgba(255,255,255,.03);}
.tc-exec-item{display:flex;gap:10px;align-items:center;padding:9px 0;border-top:1px solid var(--tc-line);}
.tc-exec-item:first-of-type{border-top:none;}
.tc-exec-body{flex:1;min-width:0;font-size:13.5px;font-weight:600;line-height:1.3;}
.tc-exec-est{font-size:11px;font-weight:500;color:var(--tc-muted);margin-left:8px;}
.tc-prio{flex:0 0 auto;font-size:11px;font-weight:700;padding:2px 7px;border-radius:6px;}
.tc-prio-alta{background:#fef2f2;color:#b91c1c;} .tc-prio-media{background:#fffbeb;color:#b45309;}
.tc-prio-baja{background:#eff6ff;color:#1d4ed8;} .tc-prio-none{background:#f1f5f9;color:#475569;}
.tc-dark .tc-prio-alta{background:rgba(248,113,113,.15);color:#f87171;} .tc-dark .tc-prio-media{background:rgba(251,191,36,.15);color:#fbbf24;}
.tc-dark .tc-prio-baja{background:rgba(96,165,250,.15);color:#60a5fa;} .tc-dark .tc-prio-none{background:rgba(148,163,184,.15);color:#94a3b8;}

@media(max-width:820px){.tc-kpis{grid-template-columns:repeat(2,1fr)}.tc-grid{grid-template-columns:1fr}}

.tc-busca { display:flex; gap:10px; align-items:center; margin:8px 0; flex-wrap:wrap; }
.tc-busca-in { flex:1; min-width:200px; padding:6px 10px; border:1px solid #1E88E5; border-radius:6px; }
.tc-busca-todos { font-size:13px; color:#1E88E5; display:flex; gap:4px; align-items:center; }
.tc-busca-res { margin-bottom:8px; }
.tc-busca-fila { display:flex; gap:8px; align-items:center; padding:4px 0; border-bottom:1px solid #e3f2fd; flex-wrap:wrap; }
.tc-busca-fila a { color:#1E88E5; }
.tc-busca-t { flex:1; min-width:160px; }
</style>
