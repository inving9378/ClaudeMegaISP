<template>
  <div class="talento-mostrador tc-wrap" :class="{ 'tc-dark': darkMode }">

    <!-- ── PERIODO ── -->
    <div class="tm-barra">
      <div class="tm-opciones tm-opciones--periodo" role="group" aria-label="Periodo">
        <button v-for="p in periodos" :key="p.clave" type="button" class="tm-opcion"
                :aria-pressed="periodo === p.clave" @click="elegirPeriodo(p.clave)">{{ p.label }}</button>
      </div>
      <form v-if="periodo === 'fechas'" class="tm-fechas" @submit.prevent="cargar">
        <input v-model="desde" type="date" class="form-control form-control-sm" aria-label="Desde" :max="hasta || hoy" required>
        <span class="tm-tenue">a</span>
        <input v-model="hasta" type="date" class="form-control form-control-sm" aria-label="Hasta" :min="desde" :max="hoy" required>
        <button class="tc-btn tc-btn-primary" :disabled="cargando">Ver</button>
      </form>
      <button type="button" class="tc-btn tm-actualizar" :disabled="cargando" title="Actualizar" aria-label="Actualizar" @click="cargar">
        <i class="fa fa-sync-alt" :class="{ 'fa-spin': cargando }" aria-hidden="true"></i>
      </button>
      <div v-if="datos" class="tm-cuando">
        <div>{{ textoPeriodo }}</div>
        <div class="tm-tenue tm-cuando-antes">{{ textoAnterior }}</div>
      </div>
    </div>

    <div v-if="error" class="tm-aviso tm-aviso--error" role="alert">
      <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
      <span>{{ error }} <button type="button" class="tm-enlace" @click="cargar">Reintentar</button></span>
    </div>

    <!-- Mientras llega la primera carga: la forma de la pantalla -->
    <div v-if="cargando && !datos" role="status">
      <span class="visually-hidden">Cargando el rendimiento de Mostrador…</span>
      <div class="tm-esqueleto" style="height: 360px"></div>
      <div class="tm-esqueleto" style="height: 116px"></div>
      <div class="tm-esqueleto" style="height: 280px"></div>
    </div>

    <div v-if="datos" class="tm-contenido" :class="{ 'tm-recargando': cargando }" :aria-busy="cargando">
      <div v-if="!datos.central" class="tm-aviso" role="alert">
        <i class="fa fa-phone-slash" aria-hidden="true"></i>
        <span>No se pudo leer la central telefónica, así que faltan las llamadas. Los pagos, tickets y calificaciones sí están completos.</span>
      </div>

      <!-- ── LLAMADAS ── -->
      <section v-else class="tm-llamadas" aria-labelledby="tm-llamadas-titulo">
        <div class="tm-lado tm-lado--numero">
          <h2 id="tm-llamadas-titulo" class="tm-titulo">Llamadas que contestó Mostrador</h2>
          <div class="tm-grande">
            <span class="tm-grande-valor">{{ num(datos.equipo.contestadas) }}</span>
            <span class="tm-grande-de">de {{ num(datos.llamadas.entrantes) }} {{ datos.llamadas.entrantes === 1 ? 'que entró' : 'que entraron' }}</span>
          </div>
          <div class="tm-cambio-linea">
            <span v-if="cambioContestadas" class="tm-cambio" :class="cambioContestadas.clase"><i class="fa" :class="cambioContestadas.icono" aria-hidden="true"></i>{{ cambioContestadas.texto }}{{ cambioContestadas.clase ? ' que antes' : '' }}</span>
          </div>
          <p class="tm-tenue tm-grande-nota">{{ notaContestadas }}</p>
        </div>

        <!-- Los dos pasteles: quién contestó cada llamada que entró, y en qué acabaron. -->
        <div v-for="pastel in pasteles" :key="pastel.clave" class="tm-lado tm-pastel" :class="`tm-pastel--${pastel.clave}`">
          <h3 class="tm-subtitulo">{{ pastel.titulo }}</h3>
          <div v-if="!datos.llamadas.entrantes" class="tm-pastel-vacio tm-tenue">Cuando entren llamadas, aquí se reparten.</div>
          <div v-else class="tm-pastel-cuerpo">
            <div class="tm-pastel-grafica" role="img" :aria-label="pastel.resumen">
              <apexchart :key="pastel.clave + darkMode + pastel.partes.length" type="pie" width="100%" :height="tamPastel"
                         :options="opcionesPastel(pastel)" :series="pastel.partes.map((r) => r.n)"></apexchart>
            </div>
            <ul class="tm-leyenda tm-leyenda--pastel">
              <li v-for="r in pastel.partes" :key="r.clave" :class="{ 'tm-cero': !r.n }">
                <span class="tm-punto" :style="{ background: r.color }" aria-hidden="true"></span>
                <span class="tm-leyenda-nombre" :title="r.titulo">{{ r.label }}</span>
                <span class="tm-leyenda-n">{{ num(r.n) }}</span>
                <span class="tm-leyenda-pct">{{ r.pct }}%</span>
              </li>
            </ul>
            <p v-if="pastel.nota" class="tm-tenue tm-pastel-nota">{{ pastel.nota }}</p>
          </div>
        </div>

        <div class="tm-lado tm-lado--grafica">
          <div class="tm-lado-cabeza">
            <h3 class="tm-subtitulo">Cuándo entraron</h3>
            <div class="tm-opciones" role="group" aria-label="Agrupar">
              <button type="button" class="tm-opcion" :aria-pressed="grafica === 'dia'" @click="grafica = 'dia'">Por día</button>
              <button type="button" class="tm-opcion" :aria-pressed="grafica === 'hora'" @click="grafica = 'hora'">Por hora</button>
            </div>
          </div>
          <div v-if="!datos.llamadas.entrantes" class="tm-vacio">
            <i class="fa fa-phone-alt" aria-hidden="true"></i>
            <strong>No entraron llamadas de clientes</strong>
            <span class="tm-tenue">Prueba con un periodo más largo para ver a qué hora llaman más.</span>
            <button v-if="periodo !== 'mes'" type="button" class="tc-btn" @click="elegirPeriodo('mes')">Ver 30 días</button>
          </div>
          <div v-else class="tm-grafica">
            <apexchart :key="grafica + darkMode" type="bar" :height="angosta ? 230 : 292" :options="opcionesGrafica" :series="seriesGrafica"></apexchart>
          </div>
        </div>
      </section>

      <!-- ── CIFRAS ── -->
      <section class="tm-cifras" aria-label="Resumen de Mostrador">
        <div v-for="t in cifras" :key="t.label" class="tm-cifra">
          <div class="tm-cifra-label">{{ t.label }}</div>
          <div class="tm-cifra-valor">{{ t.valor }}</div>
          <div class="tm-cifra-nota">{{ t.nota }}</div>
          <div class="tm-cambio-linea">
            <span v-if="t.cambio" class="tm-cambio" :class="t.cambio.clase"><i class="fa" :class="t.cambio.icono" aria-hidden="true"></i>{{ t.cambio.texto }}</span>
          </div>
        </div>
      </section>

      <!-- ── CONTRA SU REGLA (Reglas de desempeño) ── -->
      <section class="tm-panel tm-reglas" aria-labelledby="tm-reglas-titulo">
        <div class="tm-cabeza">
          <div>
            <h2 id="tm-reglas-titulo" class="tm-titulo">Contra su regla de desempeño</h2>
            <p class="tm-tenue">{{ textoReglas }}</p>
          </div>
          <a v-if="datos.puede_reglas" class="tc-btn" href="/talento/reglas-desempeno"><i class="fa fa-balance-scale" aria-hidden="true"></i> Reglas de desempeño</a>
        </div>

        <div v-if="!equipoMostrador.length" class="tm-vacio">
          <i class="fa fa-users" aria-hidden="true"></i>
          <strong>No hay nadie de Mostrador</strong>
        </div>
        <div v-else-if="!conRegla.length" class="tm-vacio">
          <i class="fa fa-balance-scale" aria-hidden="true"></i>
          <strong>Nadie de Mostrador tiene regla de desempeño</strong>
          <span class="tm-tenue tm-vacio-texto">Crea en Reglas de desempeño una regla para el puesto Mostrador que mida Llamadas o Pagos. Aquí verás cuánto lleva cada quien contra su mínimo, si va hacia el bono o la penalización, y sus estrellas.</span>
          <a v-if="datos.puede_reglas" class="tc-btn tc-btn-primary" href="/talento/reglas-desempeno">Ir a Reglas de desempeño</a>
        </div>
        <div v-else class="table-responsive">
          <table class="tm-tabla tm-fichas tm-metas">
            <thead>
              <tr>
                <th scope="col">Persona</th>
                <th v-for="c in columnasRegla" :key="c.clave" scope="col">{{ c.label }}</th>
                <th scope="col" class="tm-col-abrir"><span class="visually-hidden">Ver detalle</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="p in porPuntaje" :key="p.user_id" class="tm-fila" :class="{ 'tm-elegida': estaAbierta(p) }" @click="abrirPersona(p)">
                <th scope="row">
                  <button type="button" class="tm-persona" :aria-expanded="estaAbierta(p)" @click.stop="abrirPersona(p)">
                    <span class="tm-avatar" aria-hidden="true">
                      <img v-if="p.foto && !sinFoto[p.user_id]" :src="p.foto" alt="" @error="sinFoto[p.user_id] = true">
                      <template v-else>{{ iniciales(p.nombre) }}</template>
                    </span>
                    <span>
                      <span class="tm-nombre">{{ nombrePropio(p.nombre) }}</span>
                      <span v-if="p.regla.puntaje !== null" class="tm-puntaje">
                        <span class="tm-estrellas" role="img" :aria-label="`${estrellasTexto(p.regla.estrellas)} de 5 estrellas`">
                          <span class="tm-estrellas-fondo" aria-hidden="true"><i v-for="n in 5" :key="n" class="fa fa-star"></i></span>
                          <span class="tm-estrellas-lleno" aria-hidden="true" :style="{ width: `${p.regla.estrellas * 20}%` }"><i v-for="n in 5" :key="n" class="fa fa-star"></i></span>
                        </span>
                        <span class="tm-puntaje-n" title="Puntaje: qué tanto llega a los mínimos de su regla (100 son 5 estrellas)">{{ p.regla.puntaje }}</span>
                      </span>
                      <span v-else class="tm-tenue d-block">{{ p.regla.tiene ? 'Su regla aún no tiene qué medir' : 'Sin regla' }}</span>
                    </span>
                  </button>
                </th>
                <td v-for="c in columnasRegla" :key="c.clave" :data-label="c.label" class="tm-col-meta">
                  <template v-for="m in [metaDe(p, c.clave)]" :key="c.clave">
                    <div v-if="m" class="tm-meta">
                      <div class="tm-meta-linea">
                        <strong>{{ m.valor }}</strong>
                        <span class="tm-tenue">{{ m.contra }}</span>
                      </div>
                      <div class="tm-medidor" aria-hidden="true">
                        <span class="tm-medidor-lleno" :class="`is-${m.tono}`" :style="{ width: m.ancho }"></span>
                        <span v-for="t in m.marcas" :key="t.clave" class="tm-medidor-marca" :class="`tm-marca-${t.clave}`" :style="{ left: t.donde }" :title="t.titulo"></span>
                      </div>
                      <div class="tm-meta-estado" :class="`is-${m.tono}`">
                        <i class="fa" :class="m.icono" aria-hidden="true"></i><span>{{ m.texto }}</span>
                      </div>
                      <div v-if="m.nota" class="tm-tenue tm-meta-nota">{{ m.nota }}</div>
                    </div>
                    <span v-else class="tm-tenue">{{ p.regla.tiene ? 'Su regla no lo mide' : '—' }}</span>
                  </template>
                </td>
                <td class="tm-col-abrir" aria-hidden="true"><i class="fa fa-chevron-down"></i></td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-if="conRegla.length && sinRegla.length" class="tm-notas">
          <div><i class="fa fa-info-circle" aria-hidden="true"></i>Sin regla de desempeño: {{ sinRegla.map((p) => nombrePropio(p.nombre)).join(', ') }}. A ellos no se les mide ni se les dan estrellas.</div>
        </div>
      </section>

      <!-- ── EL EQUIPO ── -->
      <section class="tm-panel" aria-labelledby="tm-equipo-titulo">
        <div class="tm-cabeza">
          <div>
            <h2 id="tm-equipo-titulo" class="tm-titulo">Cada persona</h2>
            <p class="tm-tenue">Toca a alguien para ver su trabajo día por día y sus llamadas.</p>
          </div>
          <div v-if="otros.length" class="tm-opciones" role="group" aria-label="Quiénes">
            <button type="button" class="tm-opcion" :aria-pressed="!verTodos" @click="verTodos = false">Mostrador</button>
            <button type="button" class="tm-opcion" :aria-pressed="verTodos" @click="verTodos = true">Todos los que usan el teléfono</button>
          </div>
        </div>

        <div v-if="!filas.length" class="tm-vacio">
          <i class="fa fa-users" aria-hidden="true"></i>
          <strong>No hay nadie de Mostrador</strong>
          <span class="tm-tenue">Aquí sale quien tiene el puesto de Mostrador y su ficha activa en Talento.</span>
        </div>
        <div v-else class="table-responsive">
          <table class="tm-tabla tm-fichas tm-personas">
            <thead>
              <tr>
                <th scope="col">Persona</th>
                <th v-for="c in columnas" :key="c.campo" scope="col" :class="c.campo === 'contestadas' ? 'tm-col-barra' : 'tm-num'"
                    :aria-sort="orden.campo === c.campo ? (orden.baja ? 'descending' : 'ascending') : 'none'">
                  <button type="button" class="tm-orden" :title="c.ayuda" @click="ordenar(c.campo)">
                    {{ c.label }}<i class="fa" :class="iconoOrden(c.campo)" aria-hidden="true"></i>
                  </button>
                </th>
                <th scope="col" class="tm-col-abrir"><span class="visually-hidden">Ver detalle</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="p in filas" :key="p.user_id" class="tm-fila" :class="{ 'tm-elegida': estaAbierta(p) }" @click="abrirPersona(p)">
                <th scope="row">
                  <button type="button" class="tm-persona" :aria-expanded="estaAbierta(p)" @click.stop="abrirPersona(p)">
                    <span class="tm-avatar-caja" aria-hidden="true">
                      <span class="tm-avatar">
                        <img v-if="p.foto && !sinFoto[p.user_id]" :src="p.foto" alt="" @error="sinFoto[p.user_id] = true">
                        <template v-else>{{ iniciales(p.nombre) }}</template>
                      </span>
                      <span v-if="p.user_id === quienMas" class="tm-trofeo" title="Quien más llamadas contestó"><i class="fa fa-trophy"></i></span>
                    </span>
                    <span>
                      <span class="tm-nombre">{{ nombrePropio(p.nombre) }}<span v-if="p.user_id === quienMas" class="visually-hidden">, quien más llamadas contestó</span></span>
                      <span v-if="!p.es_mostrador" class="tm-tenue d-block">No es de Mostrador</span>
                      <span v-else-if="p.regla && p.regla.puntaje !== null" class="tm-puntaje tm-puntaje--chico">
                        <span class="tm-estrellas" role="img" :aria-label="`${estrellasTexto(p.regla.estrellas)} de 5 estrellas`">
                          <span class="tm-estrellas-fondo" aria-hidden="true"><i v-for="n in 5" :key="n" class="fa fa-star"></i></span>
                          <span class="tm-estrellas-lleno" aria-hidden="true" :style="{ width: `${p.regla.estrellas * 20}%` }"><i v-for="n in 5" :key="n" class="fa fa-star"></i></span>
                        </span>
                      </span>
                    </span>
                  </button>
                </th>
                <td v-for="c in columnas" :key="c.campo" :class="c.campo === 'contestadas' ? 'tm-col-barra' : 'tm-num'" :data-label="c.label">
                  <span v-if="c.campo === 'contestadas'" class="tm-barra-dato">
                    <strong>{{ num(p.contestadas) }}</strong>
                    <span class="tm-pista" aria-hidden="true">
                      <span class="tm-c-mostrador" :style="{ width: ancho(p.contestadas) }"></span>
                      <span class="tm-c-nadie" :style="{ width: ancho(p.perdidas) }"></span>
                    </span>
                  </span>
                  <template v-else>
                    <span :class="{ 'tm-cero': !p[c.campo] }">{{ c.valor(p) }}<i v-if="c.campo === 'calificacion' && p.calificacion !== null" class="fa fa-star tm-estrella" aria-hidden="true"></i></span>
                    <span v-if="c.nota && c.nota(p)" class="tm-tenue d-block">{{ c.nota(p) }}</span>
                  </template>
                </td>
                <td class="tm-col-abrir" aria-hidden="true"><i class="fa fa-chevron-down"></i></td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="notas.length" class="tm-notas">
          <div v-for="n in notas" :key="n"><i class="fa fa-info-circle" aria-hidden="true"></i>{{ n }}</div>
        </div>
      </section>

      <!-- ── UNA PERSONA ── -->
      <section v-if="persona" ref="detalle" class="tm-panel tm-detalle" aria-labelledby="tm-persona-titulo">
        <div class="tm-cabeza">
          <div class="tm-persona tm-persona--grande">
            <span class="tm-avatar" aria-hidden="true">
              <img v-if="persona.foto && !sinFoto[persona.user_id]" :src="persona.foto" alt="" @error="sinFoto[persona.user_id] = true">
              <template v-else>{{ iniciales(persona.nombre) }}</template>
            </span>
            <div>
              <h2 id="tm-persona-titulo" class="tm-titulo">{{ nombrePropio(persona.nombre) }}</h2>
              <div v-if="persona.regla && persona.regla.puntaje !== null" class="tm-puntaje">
                <span class="tm-estrellas" role="img" :aria-label="`${estrellasTexto(persona.regla.estrellas)} de 5 estrellas`">
                  <span class="tm-estrellas-fondo" aria-hidden="true"><i v-for="n in 5" :key="n" class="fa fa-star"></i></span>
                  <span class="tm-estrellas-lleno" aria-hidden="true" :style="{ width: `${persona.regla.estrellas * 20}%` }"><i v-for="n in 5" :key="n" class="fa fa-star"></i></span>
                </span>
                <span class="tm-puntaje-n">{{ persona.regla.puntaje }} de 100</span>
                <span class="tm-tenue">· {{ persona.regla.nombres.length === 1 ? 'Regla' : 'Reglas' }} {{ persona.regla.nombres.map((n) => `«${n}»`).join(' y ') }}</span>
              </div>
              <a v-if="persona.colaborador_id" class="tm-enlace" :href="`/talento/colaborador/${persona.colaborador_id}`">Ver su ficha</a>
            </div>
          </div>
          <button type="button" class="tc-btn" @click="cerrarPersona"><i class="fa fa-times" aria-hidden="true"></i> Cerrar</button>
        </div>

        <div v-if="detalle.error" class="tm-aviso tm-aviso--error m-3" role="alert">
          <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
          <span>{{ detalle.error }} <button type="button" class="tm-enlace" @click="cargarPersona(1)">Reintentar</button></span>
        </div>
        <div v-else-if="!detalle.datos" class="tm-detalle-cuerpo" role="status">
          <span class="visually-hidden">Cargando su detalle…</span>
          <div class="tm-esqueleto" style="height: 260px"></div>
          <div class="tm-esqueleto" style="height: 260px"></div>
        </div>
        <div v-else class="tm-detalle-cuerpo" :class="{ 'tm-detalle-cuerpo--solo': !detalle.datos.central }">
          <!-- Día por día -->
          <div class="tm-dias">
            <div class="tm-lado-cabeza">
              <h3 class="tm-subtitulo">{{ detalle.datos.central ? 'Día por día' : 'Cobrado por día' }}</h3>
              <div v-if="conGraficaDeDias && detalle.datos.central" class="tm-opciones" role="group" aria-label="Qué se ve por día">
                <button type="button" class="tm-opcion" :aria-pressed="medida === 'llamadas'" @click="medidaElegida = 'llamadas'">Llamadas</button>
                <button type="button" class="tm-opcion" :aria-pressed="medida === 'cobrado'" @click="medidaElegida = 'cobrado'">Cobrado</button>
              </div>
            </div>
            <div v-if="!diasConAlgo.length" class="tm-vacio">
              <i class="fa fa-calendar" aria-hidden="true"></i>
              <strong>Sin actividad en este periodo</strong>
              <span class="tm-tenue">No tiene llamadas, pagos ni tickets en estos días.</span>
            </div>
            <template v-else>
              <template v-if="conGraficaDeDias">
                <ul v-if="medida === 'llamadas'" class="tm-leyenda tm-leyenda--fila">
                  <li><span class="tm-punto tm-c-mostrador" aria-hidden="true"></span>Contestadas</li>
                  <li><span class="tm-punto tm-c-nadie" aria-hidden="true"></span>Perdidas</li>
                  <li><span class="tm-punto tm-c-hechas" aria-hidden="true"></span>Hechas</li>
                </ul>
                <div class="tm-grafica">
                  <apexchart :key="medida + darkMode + persona.user_id" type="bar" height="220" :options="opcionesDias" :series="seriesDias"></apexchart>
                </div>
              </template>
              <details class="tm-numeros" :open="!angosta || !conGraficaDeDias">
                <summary>Los números de cada día</summary>
                <div class="table-responsive">
                  <table class="tm-tabla tm-tabla--chica">
                    <thead>
                      <tr>
                        <th scope="col">Día</th><th scope="col" class="tm-num" title="Contestadas">Cont.</th><th scope="col" class="tm-num" title="Perdidas">Perd.</th>
                        <th scope="col" class="tm-num">Hechas</th><th scope="col" class="tm-num">Cobrado</th><th scope="col" class="tm-num">Tickets</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="d in diasConAlgo" :key="d.fecha">
                        <th scope="row">{{ diaMedio(d.fecha) }}</th>
                        <td class="tm-num" :class="{ 'tm-cero': !d.contestadas }">{{ num(d.contestadas) }}</td>
                        <td class="tm-num" :class="{ 'tm-cero': !d.perdidas }">{{ num(d.perdidas) }}</td>
                        <td class="tm-num" :class="{ 'tm-cero': !d.salientes }">{{ num(d.salientes) }}</td>
                        <td class="tm-num" :class="{ 'tm-cero': !d.monto }">{{ dinero(d.monto) }}</td>
                        <td class="tm-num" :class="{ 'tm-cero': !d.tickets }">{{ num(d.tickets) }}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </details>
            </template>
          </div>

          <!-- Sus llamadas -->
          <div v-if="detalle.datos.central" class="tm-sus-llamadas">
            <div class="tm-lado-cabeza">
              <h3 class="tm-subtitulo">Sus llamadas <span class="tm-tenue">{{ num(detalle.datos.total) }}</span></h3>
              <div class="tm-opciones" role="group" aria-label="Cuáles llamadas">
                <button v-for="c in cuales" :key="c.clave" type="button" class="tm-opcion"
                        :aria-pressed="detalle.cuales === c.clave" @click="cargarPersona(1, c.clave)">{{ c.label }}</button>
              </div>
            </div>
            <div v-if="!detalle.datos.llamadas.length" class="tm-vacio">
              <i class="fa fa-phone-alt" aria-hidden="true"></i>
              <strong>{{ detalle.cuales === 'calificadas' ? 'Ningún cliente ha calificado sus llamadas de este periodo' : 'No hay llamadas de estas en el periodo' }}</strong>
            </div>
            <div v-else class="table-responsive" :class="{ 'tm-recargando': detalle.cargando }">
              <table class="tm-tabla tm-fichas tm-tabla--llamadas">
                <thead>
                  <tr>
                    <th scope="col">Fecha</th><th scope="col">Llamada</th><th scope="col">Cliente</th>
                    <th scope="col" class="tm-num">Duración</th><th scope="col" title="Lo que marcó el cliente, del 1 al 5, en la llamada automática de la campaña «Calificación de atención»">Calificación</th><th scope="col">Grabación</th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="l in detalle.datos.llamadas" :key="l.id">
                    <tr>
                      <td class="text-nowrap" data-label="Fecha">{{ fechaHora(l.inicio) }}</td>
                      <td data-label="Llamada">
                        <span class="tm-tipo"><span class="tm-punto" :class="tipo(l).color" aria-hidden="true"></span>{{ tipo(l).label }}</span>
                        <span v-if="tipo(l).nota" class="tm-tenue d-block">{{ tipo(l).nota }}</span>
                      </td>
                      <td class="tm-completa" data-label="Cliente">
                        <a v-if="l.cliente_id" class="tm-enlace" :href="`/cliente/editar/${l.cliente_id}`">{{ nombrePropio(l.cliente) }}</a>
                        <span v-else>No es cliente</span>
                        <span class="d-block tm-tenue text-nowrap">{{ telefono(l.numero) }}</span>
                      </td>
                      <td class="tm-num" data-label="Duración">
                        <span :class="{ 'tm-cero': !l.segundos }">{{ l.segundos ? duracion(l.segundos) : '—' }}</span>
                        <span v-if="l.espera" class="tm-tenue d-block">esperó {{ duracion(l.espera) }}</span>
                      </td>
                      <td class="tm-nota" data-label="Calificación" :title="nota(l).ayuda">
                        <template v-if="nota(l).valor">
                          <span class="tm-estrellas" aria-hidden="true">
                            <span class="tm-estrellas-fondo"><i v-for="n in 5" :key="n" class="fa fa-star"></i></span>
                            <span class="tm-estrellas-lleno" :style="{ width: `${nota(l).valor * 20}%` }"><i v-for="n in 5" :key="n" class="fa fa-star"></i></span>
                          </span>
                          <strong class="tm-nota-n">{{ nota(l).texto }}</strong>
                        </template>
                        <span v-else class="tm-tenue">{{ nota(l).texto }}</span>
                        <span v-if="nota(l).nota" class="tm-tenue d-block">{{ nota(l).nota }}</span>
                      </td>
                      <td data-label="Grabación">
                        <button v-if="l.grabacion" type="button" class="tc-btn tm-escuchar" :aria-expanded="audio === l.id" @click="audio = audio === l.id ? null : l.id">
                          <i class="fa" :class="audio === l.id ? 'fa-times' : 'fa-play'" aria-hidden="true"></i> {{ audio === l.id ? 'Cerrar' : 'Escuchar' }}
                        </button>
                        <span v-else class="tm-tenue">{{ l.grabada ? 'Grabada' : '—' }}</span>
                      </td>
                    </tr>
                    <tr v-if="audio === l.id" class="tm-fila-audio">
                      <td colspan="6" class="tm-completa">
                        <audio class="w-100" controls autoplay :src="`/voip/grabaciones/${encodeURIComponent(l.grabacion)}`" @error="audioError = l.id"></audio>
                        <div v-if="audioError === l.id" class="small text-danger" role="alert">La grabación ya no está en el servidor.</div>
                      </td>
                    </tr>
                  </template>
                </tbody>
              </table>
            </div>
            <div v-if="detalle.datos.paginas > 1" class="tm-pie">
              <button type="button" class="tc-btn" :disabled="detalle.cargando || detalle.datos.pagina <= 1" @click="cargarPersona(detalle.datos.pagina - 1)">Anterior</button>
              <span class="tm-tenue">Página {{ detalle.datos.pagina }} de {{ detalle.datos.paginas }}</span>
              <button type="button" class="tc-btn" :disabled="detalle.cargando || detalle.datos.pagina >= detalle.datos.paginas" @click="cargarPersona(detalle.datos.pagina + 1)">Siguiente</button>
            </div>
          </div>

          <!-- Lo que decidió el cierre de cada semana con su regla -->
          <div v-if="persona.regla && persona.regla.tiene" class="tm-semanas">
            <h3 class="tm-subtitulo">Sus semanas con la regla</h3>
            <p v-if="!(detalle.datos.semanas || []).length" class="tm-tenue mb-0">Todavía no se cierra ninguna semana con su regla. El cierre la evalúa cada sábado a las 6 de la tarde.</p>
            <ol v-else class="tm-semanas-lista">
              <li v-for="w in detalle.datos.semanas" :key="w.desde">
                <span class="tm-semana-fechas">{{ semanaTexto(w) }}</span>
                <span class="tm-semana-resultados">
                  <span v-for="r in w.resultados" :key="`${r.metrica}-${r.regla}`" class="tm-chip" :class="`is-${resultado(r).tono}`">
                    <i class="fa" :class="resultado(r).icono" aria-hidden="true"></i>{{ nombreMetrica(r.metrica) }}: {{ resultado(r).texto }}
                  </span>
                </span>
              </li>
            </ol>
          </div>
        </div>
      </section>
    </div>
  </div>
</template>

<script>
import { darkMode } from '../../../hook/appConfig.js';
import { vistaCalificacion } from './mostradorCalificacion.js';

// Colores validados (daltonismo y contraste) sobre #ffffff, #1a1a1a y el azul oscuro del panel de llamadas, #151d2e.
// Los mismos en barras, gráficas y puntos: contestadas, perdidas/nadie contestó, asistente, hechas. «Otros» va en gris.
const CLARO = { contestadas: '#2a78d6', perdidas: '#eb6834', asistente: '#18a470', hechas: '#0c9a80', cobrado: '#18a470' };
const OSCURO = { contestadas: '#3987e5', perdidas: '#d95926', asistente: '#199e70', hechas: '#1a9f86', cobrado: '#199e70', otros: '#8796b3' };
// Pastel «Quién contestó» (siempre sobre el panel oscuro): una persona por color, validados entre sí y contra «nadie
// contestó» (va pegado a la primera). De la cuarta persona en adelante se juntan en «el resto», en gris claro.
const PASTEL_PERSONAS = ['#338ced', '#d28e05', '#e24d8b'];
const PASTEL_RESTO = '#c9cfd9';
const METRICAS = { llamadas: 'Llamadas', mostrador: 'Pagos', tecnico: 'Puntos', ventas: 'Ventas', calidad_senal: 'Calidad de señal' };

const iso = (f) => `${f.getFullYear()}-${String(f.getMonth() + 1).padStart(2, '0')}-${String(f.getDate()).padStart(2, '0')}`;
const fecha = (texto) => new Date(String(texto).replace(' ', 'T'));

export default {
  name: 'TalentoMostrador',
  setup() {
    return { darkMode };
  },
  data() {
    const hoy = iso(new Date());
    return {
      hoy,
      angosta: window.innerWidth < 768,
      periodo: 'semana',
      periodos: [
        { clave: 'hoy', label: 'Hoy' },
        { clave: 'semana', label: 'Semana de pago' },
        { clave: 'semana_anterior', label: 'Semana anterior' },
        { clave: 'mes', label: '30 días' },
        { clave: 'fechas', label: 'Elegir fechas' },
      ],
      desde: '',
      hasta: '',
      datos: null,
      anterior: null,
      cargando: false,
      error: null,
      pedido: 0,
      verTodos: false,
      orden: { campo: 'contestadas', baja: true },
      grafica: 'dia',
      persona: null,
      medidaElegida: 'llamadas',
      sinFoto: {},
      detalle: { datos: null, cargando: false, error: null, cuales: '', pedido: 0 },
      cuales: [
        { clave: '', label: 'Todas' },
        { clave: 'contestadas', label: 'Contestadas' },
        { clave: 'perdidas', label: 'Perdidas' },
        { clave: 'salientes', label: 'Hechas' },
        { clave: 'calificadas', label: 'Calificadas' },
      ],
      audio: null,
      audioError: null,
    };
  },
  computed: {
    columnas() {
      return [
        { campo: 'contestadas', label: 'Contestadas', ayuda: 'Llamadas de clientes que contestó (azul) y las que le timbraron y nadie contestó (naranja)', valor: (p) => this.num(p.contestadas) },
        { campo: 'perdidas', label: 'Perdidas', ayuda: 'Le timbraron y nadie las contestó', valor: (p) => this.num(p.perdidas) },
        { campo: 'salientes', label: 'Hechas', ayuda: 'Llamadas que hizo a clientes', valor: (p) => this.num(p.salientes) },
        {
          campo: 'segundos_total', label: 'Al teléfono', ayuda: 'Tiempo hablado en total, y cuánto dura en promedio cada llamada que contestó',
          valor: (p) => (p.segundos_total ? this.duracion(p.segundos_total) : this.num(p.segundos_total)), nota: (p) => p.segundos_prom !== null && `${this.duracion(p.segundos_prom)} c/u`,
        },
        { campo: 'puntos', label: 'Puntos', ayuda: 'Puntos que suman sus llamadas a su semana de pago', valor: (p) => this.num(p.puntos) },
        {
          campo: 'monto', label: 'Cobrado', ayuda: 'Suma de los pagos que capturó',
          valor: (p) => this.dinero(p.monto), nota: (p) => p.pagos > 0 && `${this.num(p.pagos)} ${p.pagos === 1 ? 'pago' : 'pagos'}`,
        },
        {
          campo: 'tickets', label: 'Tickets', ayuda: `Tickets de clientes que levantó, y en cuántas de sus llamadas contestadas levantó uno en los ${this.datos?.minutos_ticket ?? 15} minutos siguientes`,
          valor: (p) => this.num(p.tickets), nota: (p) => p.con_ticket > 0 && `${p.ticket_pct}% con ticket`,
        },
        { campo: 'calificacion', label: 'Calificación', ayuda: 'Promedio de lo que calificaron los clientes, de 1 a 5: encuestas de tickets y llamadas automáticas', valor: (p) => (p.calificacion === null ? '—' : p.calificacion.toFixed(1)), nota: (p) => p.encuestas > 0 && `${p.encuestas} ${p.encuestas === 1 ? 'encuesta' : 'encuestas'}` },
      ];
    },
    otros() {
      return (this.datos?.personas || []).filter((p) => !p.es_mostrador);
    },
    filas() {
      const { campo, baja } = this.orden;
      // Sin dato va siempre al final, se ordene como se ordene.
      return (this.datos?.personas || []).filter((p) => this.verTodos || p.es_mostrador).sort((a, b) => {
        if (a[campo] === null || b[campo] === null) return (a[campo] === null) - (b[campo] === null);
        return (baja ? b[campo] - a[campo] : a[campo] - b[campo]) || a.nombre.localeCompare(b.nombre);
      });
    },
    maximo() {
      return Math.max(1, ...this.filas.map((p) => (p.contestadas || 0) + (p.perdidas || 0)));
    },
    /** Quien más contestó de los que se ven; con empate no se señala a nadie. */
    quienMas() {
      const [a, b] = [...this.filas].sort((x, y) => (y.contestadas || 0) - (x.contestadas || 0));
      return a?.contestadas && a.contestadas > (b?.contestadas || 0) ? a.user_id : null;
    },
    equipoMostrador() {
      return (this.datos?.personas || []).filter((p) => p.es_mostrador);
    },
    /**
     * Los dos pasteles de las llamadas que entraron: quién las contestó (cada persona de Mostrador) y en qué acabaron.
     * Lo que no contestó Mostrador lleva el mismo color en los dos y en la gráfica de barras.
     */
    pasteles() {
      const { llamadas: ll, equipo: e } = this.datos;
      if (!ll) return [];
      const total = ll.entrantes;
      const conPct = (r) => ({ ...r, pct: total ? Math.round((r.n * 100) / total) : 0 });
      const comunes = [
        { clave: 'otros', label: 'Contestó alguien más', n: Math.max(0, ll.contestadas - e.contestadas), color: OSCURO.otros },
        { clave: 'asistente', label: 'Atendió la asistente', n: ll.asistente, color: OSCURO.asistente },
        { clave: 'nadie', label: 'Nadie contestó', n: ll.no_atendidas, color: OSCURO.perdidas },
      ];

      // Hasta tres personas con su color, por orden de nombre (no cambia de color al cambiar quién va arriba).
      const contestaron = this.equipoMostrador.filter((p) => p.contestadas > 0);
      const caben = contestaron.length <= PASTEL_PERSONAS.length;
      const nombradas = caben ? contestaron : [...contestaron].sort((a, b) => b.contestadas - a.contestadas).slice(0, PASTEL_PERSONAS.length);
      const personas = [...nombradas].sort((a, b) => a.nombre.localeCompare(b.nombre))
        .map((p, i) => ({ clave: `p${p.user_id}`, label: this.nombrePropio(p.nombre), n: p.contestadas, color: PASTEL_PERSONAS[i] }));
      const resto = contestaron.filter((p) => !nombradas.includes(p));
      if (resto.length) {
        personas.push({
          clave: 'resto', label: resto.length === 1 ? 'Otra persona de Mostrador' : `Otras ${resto.length} personas de Mostrador`,
          titulo: resto.map((p) => this.nombrePropio(p.nombre)).join(', '), n: resto.reduce((t, p) => t + p.contestadas, 0), color: PASTEL_RESTO,
        });
      }
      const ninguna = this.equipoMostrador.filter((p) => !p.contestadas).map((p) => this.nombrePropio(p.nombre));

      return [
        {
          clave: 'quien', titulo: 'Quién contestó', partes: [...personas, ...comunes].map(conPct),
          nota: ninguna.length ? `No contestó ninguna: ${ninguna.join(', ')}.` : null,
        },
        {
          clave: 'acabaron', titulo: 'En qué acabaron',
          partes: [{ clave: 'mostrador', label: 'Contestó Mostrador', n: e.contestadas, color: OSCURO.contestadas }, ...comunes].map(conPct),
        },
      ].map((p) => ({ ...p, resumen: `${p.titulo}: ${p.partes.filter((r) => r.n).map((r) => `${r.label}, ${this.num(r.n)} (${r.pct}%)`).join('; ')}` }));
    },
    tamPastel() {
      return this.angosta ? 150 : 172;
    },
    notaContestadas() {
      const { llamadas: ll, equipo: e } = this.datos;
      return ll?.entrantes ? `${Math.round((e.contestadas * 100) / ll.entrantes)}% de las llamadas de clientes que entraron.` : '';
    },
    conRegla() {
      return this.equipoMostrador.filter((p) => p.regla?.tiene);
    },
    sinRegla() {
      return this.equipoMostrador.filter((p) => !p.regla?.tiene);
    },
    /** Primero quien tiene más puntaje; sin puntaje, al final. */
    porPuntaje() {
      const valor = (p) => (p.regla?.puntaje ?? -1) + (p.regla?.tiene ? 1 : 0) / 1000;
      return [...this.equipoMostrador].sort((a, b) => valor(b) - valor(a) || a.nombre.localeCompare(b.nombre));
    },
    /** Solo las columnas que mide la regla de alguien. */
    columnasRegla() {
      const tiene = (clave) => this.conRegla.some((p) => (clave === 'atencion' ? p.regla.atencion : p.regla.metas.some((m) => m.metrica === clave)));
      return [
        { clave: 'llamadas', label: 'Llamadas de grupo' },
        { clave: 'mostrador', label: 'Pagos capturados' },
        { clave: 'atencion', label: 'Atención al cliente' },
      ].filter((c) => tiene(c.clave));
    },
    diasPeriodo() {
      const p = this.datos.periodo;
      const fin = Math.min(fecha(p.hasta).getTime(), Date.now());
      return Math.max(1, Math.ceil((fin - fecha(p.desde).getTime()) / 86400000));
    },
    textoReglas() {
      const t = this.datos.periodo.clave;
      if (t === 'semana') return 'Semana de pago en curso: lo que lleva cada quien contra los mínimos de la regla de su puesto. El puntaje es qué tanto llega a esos mínimos; 100 son 5 estrellas.';
      if (t === 'semana_anterior') return 'Semana pasada: lo que hizo cada quien contra su regla y lo que decidió el cierre del sábado. 100 de puntaje son 5 estrellas.';
      return `En estos ${this.diasPeriodo} días: lo que lleva cada quien contra lo que le toca al ritmo del mínimo semanal de su regla. 100 de puntaje son 5 estrellas.`;
    },
    cambioContestadas() {
      return this.cambio(this.datos.equipo.contestadas, this.anterior?.equipo.contestadas, this.num, 'sube');
    },
    cifras() {
      const { llamadas: ll, equipo: e } = this.datos;
      const a = this.anterior;
      const plural = (n, uno, varios) => `${this.num(n)} ${n === 1 ? uno : varios}`;
      return [
        {
          label: 'Espera del cliente', valor: this.duracion(ll?.espera_prom), nota: 'en promedio',
          cambio: ll?.contestadas && a?.llamadas?.contestadas ? this.cambio(ll.espera_prom, a.llamadas.espera_prom, this.duracion, 'baja') : null,
        },
        { label: 'Tiempo al teléfono', valor: this.duracion(e.segundos), nota: 'entre todo el equipo', cambio: this.cambio(e.segundos, a?.equipo.segundos, this.duracion) },
        { label: 'Cobrado', valor: this.dinero(e.monto), nota: plural(e.pagos, 'pago', 'pagos'), cambio: this.cambio(e.monto, a?.equipo.monto, this.dinero, 'sube') },
        { label: 'Tickets levantados', valor: this.num(e.tickets), nota: 'de clientes', cambio: this.cambio(e.tickets, a?.equipo.tickets, this.num) },
        {
          label: 'Calificación', valor: e.calificacion === null ? '—' : `${e.calificacion.toFixed(1)} de 5`, nota: e.encuestas ? plural(e.encuestas, 'encuesta', 'encuestas') : 'sin encuestas contestadas',
          cambio: this.cambio(e.calificacion, a?.equipo.calificacion, (n) => n.toFixed(1), 'sube'),
        },
      ];
    },
    notas() {
      const n = [];
      const otras = this.otros.reduce((s, p) => s + (p.contestadas || 0), 0);
      if (otras && !this.verTodos) n.push(`${otras === 1 ? 'Otra llamada la contestó' : `Otras ${otras} llamadas las contestó`} alguien que no es de Mostrador.`);
      const s = this.datos.sin_dueno;
      if (s.llamadas) {
        const ext = s.extensiones.length === 1 ? `la extensión ${s.extensiones[0]}` : `las extensiones ${s.extensiones.join(', ')}`;
        n.push(`${s.llamadas === 1 ? 'Una llamada contestada no le cuenta' : `${s.llamadas} llamadas contestadas no le cuentan`} a nadie: ${ext} no tiene${s.extensiones.length === 1 ? '' : 'n'} usuario en VoIP › Extensiones.`);
      }
      return n;
    },
    diasConAlgo() {
      return (this.detalle.datos?.dias || []).filter((d) => d.contestadas || d.perdidas || d.salientes || d.pagos || d.tickets).reverse();
    },
    conGraficaDeDias() {
      return (this.detalle.datos?.dias.length || 0) > 1 && this.diasConAlgo.length > 0;
    },
    medida() {
      return this.detalle.datos?.central ? this.medidaElegida : 'cobrado';
    },
    textoPeriodo() {
      return this.textoRango(this.datos.periodo.desde, this.datos.periodo.hasta);
    },
    textoAnterior() {
      return this.anterior ? `Las flechas comparan con ${this.textoRango(this.anterior.desde, this.anterior.hasta)}` : '';
    },
    puntosGrafica() {
      if (this.grafica === 'dia') return this.datos.por_dia.map((d) => ({ ...d, etiqueta: this.diaCorto(d.fecha) }));
      // Solo de la primera a la última hora con llamadas.
      const con = this.datos.por_hora.filter((h) => h.contestadas + h.no_atendidas + h.asistente > 0).map((h) => h.hora);
      return this.datos.por_hora.slice(Math.min(...con), Math.max(...con) + 1).map((h) => ({ ...h, etiqueta: `${h.hora}:00` }));
    },
    seriesGrafica() {
      const p = this.puntosGrafica;
      return [
        { name: 'Contestó Mostrador', data: p.map((d) => d.mostrador) },
        { name: 'Contestó alguien más', data: p.map((d) => d.contestadas - d.mostrador) },
        { name: 'Atendió la asistente', data: p.map((d) => d.asistente) },
        { name: 'Nadie contestó', data: p.map((d) => d.no_atendidas) },
      ];
    },
    opcionesGrafica() {
      // El panel de llamadas es oscuro en los dos temas.
      const c = OSCURO;
      return this.opcionesBarras({
        oscuro: true, fondo: this.darkMode ? '#1a1a1a' : '#151d2e', colores: [c.contestadas, c.otros, c.asistente, c.perdidas],
        etiquetas: this.puntosGrafica.map((d) => d.etiqueta), marcas: this.angosta ? 4 : 10,
      });
    },
    seriesDias() {
      const d = this.detalle.datos.dias;
      if (this.medida === 'cobrado') return [{ name: 'Cobrado', data: d.map((x) => x.monto) }];
      return [
        { name: 'Contestadas', data: d.map((x) => x.contestadas) },
        { name: 'Perdidas', data: d.map((x) => x.perdidas) },
        { name: 'Hechas', data: d.map((x) => x.salientes) },
      ];
    },
    opcionesDias() {
      const c = this.darkMode ? OSCURO : CLARO;
      return this.opcionesBarras({
        oscuro: this.darkMode, fondo: this.darkMode ? '#1a1a1a' : '#ffffff', colores: this.medida === 'cobrado' ? [c.cobrado] : [c.contestadas, c.perdidas, c.hechas],
        etiquetas: this.detalle.datos.dias.map((d) => this.diaCorto(d.fecha)), marcas: this.angosta ? 4 : 6, dinero: this.medida === 'cobrado',
      });
    },
  },
  mounted() {
    this.cargar();
  },
  methods: {
    parametros() {
      if (this.periodo === 'semana' || this.periodo === 'semana_anterior') return { periodo: this.periodo };
      if (this.periodo === 'fechas') return { periodo: 'rango', desde: this.desde, hasta: this.hasta };
      const inicio = new Date();
      if (this.periodo === 'mes') inicio.setDate(inicio.getDate() - 29);
      return { periodo: 'rango', desde: iso(inicio), hasta: iso(new Date()) };
    },
    elegirPeriodo(clave) {
      this.periodo = clave;
      if (clave === 'fechas') {
        // Se parte de lo que se está viendo; se consulta al darle «Ver».
        this.desde = this.desde || this.datos?.periodo.desde.slice(0, 10) || this.hoy;
        this.hasta = this.hasta || [this.datos?.periodo.hasta.slice(0, 10) || this.hoy, this.hoy].sort()[0];
        return;
      }
      this.cargar();
    },
    async cargar() {
      const pedido = ++this.pedido;
      this.cargando = true;
      this.error = null;
      try {
        const { data } = await axios.get('/talento/api/mostrador', { params: this.parametros() });
        if (pedido !== this.pedido) return; // ya se pidió otro periodo
        this.datos = data;
        this.anterior = null;
        this.compararCon(pedido);
        this.grafica = data.por_dia.length <= 1 ? 'hora' : 'dia';
        if (!data.personas.some((p) => !p.es_mostrador)) this.verTodos = false;
        const sigue = this.persona && data.personas.find((p) => p.user_id === this.persona.user_id);
        this.persona = sigue || null;
        if (sigue) this.cargarPersona(1);
      } catch (e) {
        if (pedido === this.pedido) this.error = this.mensaje(e, this.datos ? 'No se pudo cargar ese periodo; abajo sigue lo de la última carga.' : 'No se pudo cargar el rendimiento.');
      } finally {
        if (pedido === this.pedido) this.cargando = false;
      }
    },
    /** El tramo anterior llega después; si falla, la pantalla se queda completa, solo sin flechas. */
    async compararCon(pedido) {
      try {
        const { data } = await axios.get('/talento/api/mostrador', { params: { ...this.periodoEnPantalla(), comparar: 1 } });
        if (pedido === this.pedido) this.anterior = data;
      } catch (e) {
        console.warn('Rendimiento de Mostrador: no se pudo comparar con el tramo anterior', e);
      }
    },
    /** El periodo de lo que está en pantalla, no el que se esté eligiendo arriba. */
    periodoEnPantalla() {
      const p = this.datos.periodo;
      return p.clave === 'rango' ? { periodo: 'rango', desde: p.desde.slice(0, 10), hasta: p.hasta.slice(0, 10) } : { periodo: p.clave };
    },
    /** Cuánto subió o bajó. `mejor` dice qué es bueno ('sube' o 'baja'); sin él no se califica. */
    cambio(ahora, antes, formato, mejor = null) {
      if (ahora === null || ahora === undefined || antes === null || antes === undefined) return null;
      if (!ahora && !antes) return null;
      const texto = formato(Math.abs(ahora - antes));
      if (ahora === antes || texto === formato(0)) return { texto: 'igual que antes', icono: 'fa-equals', clase: '' };
      const sube = ahora > antes;
      return { texto: `${texto} ${sube ? 'más' : 'menos'}`, icono: sube ? 'fa-arrow-up' : 'fa-arrow-down', clase: mejor && (sube === (mejor === 'sube') ? 'is-bien' : 'is-mal') };
    },
    opcionesBarras({ oscuro, fondo, colores, etiquetas, marcas, dinero = false }) {
      const puntos = etiquetas.length;
      const juntas = puntos > (this.angosta ? 14 : 31); // barras muy juntas: más anchas y con menos separación
      const eje = (v) => (dinero ? Number(v).toLocaleString('es-MX', { notation: 'compact', style: 'currency', currency: 'MXN', maximumFractionDigits: 1 }) : Math.round(v));
      return {
        chart: { stacked: true, toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', background: 'transparent', animations: { enabled: false } },
        theme: { mode: oscuro ? 'dark' : 'light' },
        colors: colores,
        plotOptions: { bar: { columnWidth: juntas ? '90%' : puntos < 5 ? '28%' : '58%', borderRadius: juntas ? 2 : 4, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last' } },
        stroke: { show: true, width: juntas ? (this.angosta ? 0 : 1) : 2, colors: [fondo] },
        states: { hover: { filter: { type: 'lighten', value: 0.08 } }, active: { filter: { type: 'none' } } },
        dataLabels: { enabled: false },
        legend: { show: false },
        grid: { borderColor: 'var(--tc-line)', padding: { left: 6, right: 6, top: -12, bottom: 0 } },
        xaxis: { categories: etiquetas, tickAmount: Math.min(marcas, puntos), labels: { rotate: 0, hideOverlappingLabels: true }, axisBorder: { show: false }, axisTicks: { show: false }, tooltip: { enabled: false } },
        yaxis: { min: 0, forceNiceScale: true, tickAmount: 4, labels: { formatter: eje } },
        tooltip: { shared: true, intersect: false, theme: oscuro ? 'dark' : 'light', y: { formatter: (v) => (dinero ? this.dinero(v) : this.num(v)) } },
      };
    },
    opcionesPastel(pastel) {
      const total = this.datos.llamadas.entrantes;
      return {
        chart: { type: 'pie', fontFamily: 'inherit', background: 'transparent', animations: { enabled: false }, toolbar: { show: false }, sparkline: { enabled: true } },
        theme: { mode: 'dark' },
        labels: pastel.partes.map((r) => r.label),
        colors: pastel.partes.map((r) => r.color),
        // Una raya del color del panel entre rebanada y rebanada.
        stroke: { show: true, width: 2, colors: [this.darkMode ? '#1a1a1a' : '#151d2e'] },
        dataLabels: { enabled: false },
        legend: { show: false },
        plotOptions: { pie: { expandOnClick: false } },
        states: { hover: { filter: { type: 'lighten', value: 0.1 } }, active: { filter: { type: 'none' } } },
        tooltip: { theme: 'dark', fillSeriesColor: false, y: { formatter: (v) => `${this.num(v)} (${total ? Math.round((v * 100) / total) : 0}%)` } },
      };
    },
    /** Cómo se ve una meta de su regla en la lista «Contra su regla»; null si su regla no la mide. */
    metaDe(p, clave) {
      const r = p.regla;
      if (!r) return null;
      if (clave === 'atencion') return r.atencion ? this.vistaAtencion(r.atencion) : null;
      const m = r.metas.find((x) => x.metrica === clave);
      return m ? this.vistaMeta(m) : null;
    },
    vistaMeta(m) {
      const tipo = this.datos.periodo.clave;
      const rango = tipo === 'rango';
      const pen = m.penalizacion ? `${m.penalizacion.nombre}${m.penalizacion.monto ? ` (${this.dinero(m.penalizacion.monto)})` : ''}` : null;
      if (m.actual === null) {
        return { valor: '—', contra: '', ancho: '0%', marcas: [], tono: 'nada', icono: 'fa-phone-slash', texto: 'No se pudo leer la central', nota: null };
      }

      const tope = Math.max(m.esperado || 0, rango ? 0 : m.bono_desde || 0, m.actual, 1);
      const en = (n) => `${Math.min(100, (n * 100) / tope)}%`;
      const marcas = [];
      if (m.esperado) marcas.push({ clave: 'minimo', donde: en(m.esperado), titulo: `${rango ? 'Lo que le toca' : 'Mínimo'}: ${this.num(m.esperado)}` });
      if (!rango && m.bono_desde && m.bono_desde !== m.esperado) marcas.push({ clave: 'bono', donde: en(m.bono_desde), titulo: `Bono desde ${this.num(m.bono_desde)}` });
      let contra = '';
      if (rango) contra = m.esperado !== null ? `de ${this.num(m.esperado)} en ${this.diasPeriodo} ${this.diasPeriodo === 1 ? 'día' : 'días'}` : 'su regla solo da bono por semana';
      else contra = m.esperado !== null ? `de ${this.num(m.esperado)} mínimo` : `de ${this.num(m.bono_desde)} para el bono`;
      const vista = { valor: this.num(m.actual), contra, ancho: en(m.actual), marcas, nota: null };

      if (tipo === 'semana_anterior' && m.resultado) {
        // El dinero que dejó el cierre, no el de la regla hoy.
        const r = this.resultado({ resultado: m.resultado, bono: m.cierre?.bono, contadas: null });
        const descuento = m.cierre?.descuento ? `${m.penalizacion?.nombre || 'Descuento'} (${this.dinero(m.cierre.descuento)})` : pen;
        const nota = m.contadas !== null && m.contadas !== m.actual ? `El cierre contó ${this.num(m.contadas)}.` : m.resultado.startsWith('penalty') ? descuento : null;
        return { ...vista, ...r, nota };
      }
      if (rango) {
        const s = m.semanas;
        const nota = s?.evaluadas
          ? `${s.evaluadas} ${s.evaluadas === 1 ? 'semana cerrada' : 'semanas cerradas'}: ${s.cumplio} ${s.cumplio === 1 ? 'cumplió' : 'cumplieron'}${s.penalizacion ? `, ${s.penalizacion} con penalización` : ''}.`
          : 'Ninguna semana cerró en estas fechas.';
        if (m.esperado === null) return { ...vista, tono: 'nada', icono: 'fa-minus-circle', texto: 'Sin mínimo que medir', nota };
        return m.estado === 'debajo'
          ? { ...vista, tono: 'falta', icono: 'fa-hourglass-half', texto: `Abajo del ritmo: le faltan ${this.num(m.esperado - m.actual)}`, nota }
          : { ...vista, tono: 'bien', icono: 'fa-check-circle', texto: 'Va al ritmo del mínimo', nota };
      }

      const cerrada = tipo === 'semana_anterior';   // sin evaluar todavía
      if (m.estado === 'debajo') {
        return {
          ...vista, tono: 'falta', icono: 'fa-hourglass-half',
          texto: cerrada ? 'No llegó al mínimo' : `Le faltan ${this.num(m.esperado - m.actual)} para el mínimo`,
          nota: cerrada ? 'El cierre aún no la evalúa.' : pen && `Si no llega: ${pen}`,
        };
      }
      if (m.estado === 'bono') {
        return { ...vista, tono: 'bien', icono: 'fa-trophy', texto: m.bono ? `${cerrada ? 'Llegó al' : 'Ya gana el'} bono de ${this.dinero(m.bono)}` : `${cerrada ? 'Llegó' : 'Ya llegó'} al bono`, nota: cerrada ? 'El cierre aún no la evalúa.' : null };
      }
      const falta = m.bono_desde ? m.bono_desde - m.actual : 0;
      if (m.esperado === null) {
        // Su regla no pone mínimo: solo da bono.
        return {
          ...vista, tono: 'falta', icono: 'fa-hourglass-half',
          texto: cerrada ? 'No llegó al bono' : `Le faltan ${this.num(falta)} para el bono`,
          nota: cerrada ? 'El cierre aún no la evalúa.' : m.bono ? `Bono de ${this.dinero(m.bono)}` : null,
        };
      }
      return {
        ...vista, tono: 'bien', icono: 'fa-check-circle',
        texto: cerrada ? 'Cumplió el mínimo' : falta > 0 ? `Ya cumple · ${this.num(falta)} más para el bono` : 'Ya cumple el mínimo',
        nota: cerrada ? 'El cierre aún no la evalúa.' : falta > 0 && m.bono ? `Bono de ${this.dinero(m.bono)}` : null,
      };
    },
    vistaAtencion(a) {
      const tipo = this.datos.periodo.clave;
      const vista = {
        valor: a.promedio === null ? '—' : this.calificacion(a.promedio), contra: `de 5 · mínimo ${this.calificacion(a.minimo)}`,
        ancho: `${((a.promedio || 0) * 100) / 5}%`, marcas: [{ clave: 'minimo', donde: `${(a.minimo * 100) / 5}%`, titulo: `Mínimo: ${this.calificacion(a.minimo)}` }],
        nota: a.encuestas ? `${this.num(a.encuestas)} ${a.encuestas === 1 ? 'encuesta' : 'encuestas'}` : null,
      };
      if (a.estado === 'sin_encuestas') return { ...vista, tono: 'nada', icono: 'fa-comment-slash', texto: 'Sin encuestas contestadas' };
      if (a.estado === 'debajo') return { ...vista, tono: 'falta', icono: 'fa-hourglass-half', texto: 'Debajo del mínimo' };
      const texto = tipo === 'rango' ? 'Arriba del mínimo' : `${tipo === 'semana' ? 'Va por el' : 'Llegó al'} bono de ${this.dinero(a.bono)}`;
      return { ...vista, tono: 'bien', icono: 'fa-check-circle', texto };
    },
    /** Lo que decidió el cierre de una semana. */
    resultado(r) {
      const cuantas = r.contadas !== null && r.contadas !== undefined ? ` (${this.num(r.contadas)})` : '';
      switch (r.resultado) {
        case 'bonus': return { tono: 'bien', icono: 'fa-trophy', texto: `Ganó el bono${r.bono ? ` de ${this.dinero(r.bono)}` : ''}${cuantas}` };
        case 'meets_quota': return { tono: 'bien', icono: 'fa-check-circle', texto: `Cumplió${cuantas}` };
        case 'penalty_pending': return { tono: 'mal', icono: 'fa-exclamation-triangle', texto: `Penalización por confirmar${cuantas}` };
        case 'penalty_applied': return { tono: 'mal', icono: 'fa-gavel', texto: `Se aplicó la penalización${cuantas}` };
        default: return { tono: 'nada', icono: 'fa-minus-circle', texto: `Sin resultado${cuantas}` };
      }
    },
    nombreMetrica(m) {
      return METRICAS[m] || 'Regla';
    },
    semanaTexto(w) {
      return `${this.diaCorto(w.desde)} – ${this.diaCorto(w.hasta)}`;
    },
    /** 4 → «4.0», 3.96 → «3.96»: con dos decimales cuando los tiene, que es como la compara el bono de atención. */
    calificacion(n) {
      return Number(n).toLocaleString('es-MX', { minimumFractionDigits: 1, maximumFractionDigits: 2 });
    },
    estrellasTexto(e) {
      return Number(e).toLocaleString('es-MX', { maximumFractionDigits: 1 });
    },
    estaAbierta(p) {
      return this.persona?.user_id === p.user_id;
    },
    abrirPersona(p) {
      if (this.estaAbierta(p)) return this.cerrarPersona();
      this.persona = p;
      this.detalle = { ...this.detalle, datos: null, cuales: '' };
      this.cargarPersona(1);
      this.$nextTick(() => this.$refs.detalle?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
    },
    cerrarPersona() {
      this.persona = null;
      this.audio = null;
      this.detalle.pedido++;
    },
    async cargarPersona(pagina, cuales = this.detalle.cuales) {
      const pedido = ++this.detalle.pedido;
      this.audio = null;
      this.audioError = null;
      Object.assign(this.detalle, { cargando: true, error: null, cuales });
      try {
        const { data } = await axios.get(`/talento/api/mostrador/${this.persona.user_id}`, { params: { ...this.periodoEnPantalla(), pagina, cuales: cuales || undefined } });
        if (pedido === this.detalle.pedido) this.detalle.datos = data;
      } catch (e) {
        if (pedido === this.detalle.pedido) this.detalle.error = this.mensaje(e, 'No se pudo cargar el detalle. Inténtalo de nuevo.');
      } finally {
        if (pedido === this.detalle.pedido) this.detalle.cargando = false;
      }
    },
    mensaje(e, porOmision) {
      const d = e.response?.data;
      return (d?.errors && Object.values(d.errors)[0]?.[0]) || (e.response?.status === 422 && d?.message) || porOmision;
    },
    ordenar(campo) {
      this.orden = { campo, baja: this.orden.campo === campo ? !this.orden.baja : true };
    },
    iconoOrden(campo) {
      if (this.orden.campo !== campo) return 'fa-sort tm-orden-libre';
      return this.orden.baja ? 'fa-sort-down' : 'fa-sort-up';
    },
    ancho(n) {
      return `${((n || 0) * 100) / this.maximo}%`;
    },
    tipo(l) {
      const mensaje = l.mensaje ? 'Dejó mensaje' : null;
      if (l.direccion === 'saliente') return { label: 'Hecha', color: 'tm-c-hechas', nota: l.estado === 'contestada' ? mensaje : 'No contestaron' };
      return l.estado === 'contestada' ? { label: 'Contestada', color: 'tm-c-mostrador', nota: mensaje } : { label: 'Perdida', color: 'tm-c-nadie', nota: mensaje };
    },
    /** La calificación del cliente en esa llamada, o en qué va. */
    nota(l) {
      return vistaCalificacion(l.calificacion, l);
    },
    /** Hay nombres capturados TODO EN MAYÚSCULAS; se muestran como se escriben. */
    nombrePropio(nombre) {
      if (!nombre || nombre !== nombre.toUpperCase()) return nombre;
      return nombre.toLowerCase().replace(/(^|[\s.'-])(\p{L})/gu, (_, a, l) => a + l.toUpperCase()).replace(/ (De|Del|La|Las|Los|Y)(?= \S)/g, (x) => x.toLowerCase());
    },
    iniciales(nombre) {
      return nombre.split(/\s+/).slice(0, 2).map((x) => x[0] || '').join('').toUpperCase();
    },
    num(n) {
      return n === null || n === undefined ? '—' : Number(n).toLocaleString('es-MX');
    },
    dinero(n) {
      return Number(n || 0).toLocaleString('es-MX', { style: 'currency', currency: 'MXN', maximumFractionDigits: 0 });
    },
    duracion(s) {
      if (s === null || s === undefined) return '—';
      const h = Math.floor(s / 3600);
      const m = Math.floor((s % 3600) / 60);
      if (h) return `${h} h ${m} min`;
      return m ? `${m} min ${s % 60} s` : `${s} s`;
    },
    telefono(n) {
      const d = String(n || '').replace(/\D/g, '');
      return d.length === 10 ? `${d.slice(0, 2)} ${d.slice(2, 6)} ${d.slice(6)}` : n || 'Número oculto';
    },
    fechaHora(t) {
      return fecha(t).toLocaleString('es-MX', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
    },
    textoRango(desde, hasta) {
      // La hora solo si no son días completos (la semana de pago corta el sábado a las 6; «hoy» se compara hasta esta hora).
      const f = (t, completo) => fecha(t).toLocaleString('es-MX', { weekday: 'short', day: 'numeric', month: 'short', ...(completo ? {} : { hour: 'numeric', minute: '2-digit' }) });
      const a = f(desde, desde.endsWith('00:00:00'));
      const completo = hasta.endsWith('23:59:59');
      if (desde.slice(0, 10) !== hasta.slice(0, 10)) return `${a} a ${f(hasta, completo)}`;
      return completo ? a : `${a} hasta las ${fecha(hasta).toLocaleTimeString('es-MX', { hour: 'numeric', minute: '2-digit' })}`;
    },
    diaMedio(f) {
      return fecha(`${f} 12:00:00`).toLocaleDateString('es-MX', { weekday: 'short', day: 'numeric', month: 'short' });
    },
    diaCorto(f) {
      return fecha(`${f} 12:00:00`).toLocaleDateString('es-MX', { day: 'numeric', month: 'short' });
    },
  },
};
</script>
<style scoped>
/* La letra es la del sistema, como el resto de la página; los colores, los del tema (.tc-wrap). */
.talento-mostrador {
  --tm-contestadas: #2a78d6; --tm-perdidas: #eb6834; --tm-asistente: #18a470; --tm-hechas: #0c9a80; --tm-otros: #8796b3;
  --tm-bien: #15803d; --tm-bien-fondo: #e7f6ec; --tm-mal: #b42318; --tm-mal-fondo: #fdecea; --tm-ambar: #b45309;
  --tm-enlace: #1d5fb8; --tm-hover: #f3f6fa; --tm-foco: var(--tc-info);
  --tm-ok: #1f9d55; --tm-falta: #d97706; --tm-mal-barra: #d92d20; --tm-ambar-fondo: #fdf3e2;
  --tm-estrella: #f0a51b; --tm-estrella-vacia: #d5dbe5;
  font-family: inherit; font-variant-numeric: tabular-nums;
}
.talento-mostrador.tc-dark, .tm-llamadas {
  --tm-contestadas: #3987e5; --tm-perdidas: #d95926; --tm-asistente: #199e70; --tm-hechas: #1a9f86;
  --tm-bien: #6ee7a0; --tm-bien-fondo: rgba(34, 197, 94, .16); --tm-mal: #fda29b; --tm-mal-fondo: rgba(248, 113, 113, .16); --tm-ambar: #fbbf24;
  --tm-enlace: #8ab8f5; --tm-hover: rgba(255, 255, 255, .04);
  --tm-ok: #34c27a; --tm-falta: #f5a524; --tm-mal-barra: #f97066; --tm-ambar-fondo: rgba(251, 191, 36, .14);
  --tm-estrella: #f5b941; --tm-estrella-vacia: #3a4252;
}
.talento-mostrador ::selection { background: rgba(57, 135, 229, .28); }
.talento-mostrador button { font-family: inherit; }
.talento-mostrador :is(button, a, summary, input):focus-visible { outline: 2px solid var(--tm-foco); outline-offset: 2px; }

.tm-titulo { margin: 0; font-size: 16px; line-height: 1.35; font-weight: 600; color: var(--tc-ink); }
.tm-subtitulo { margin: 0; font-size: 14px; line-height: 1.4; font-weight: 600; color: var(--tc-ink); }
.tm-tenue { color: var(--tc-muted); font-size: 12.5px; font-weight: 400; }
.tm-cero { color: var(--tc-muted); }
.tm-enlace { border: 0; background: none; padding: 0; color: var(--tm-enlace); font-size: inherit; text-decoration: none; }
.tm-enlace:hover { color: var(--tm-enlace); text-decoration: underline; text-underline-offset: 3px; }
.tm-punto { display: inline-block; width: 10px; height: 10px; border-radius: 3px; flex: none; }
.tm-c-mostrador { background: var(--tm-contestadas); }
.tm-c-otros { background: var(--tm-otros); }
.tm-c-asistente { background: var(--tm-asistente); }
.tm-c-nadie { background: var(--tm-perdidas); }
.tm-c-hechas { background: var(--tm-hechas); }

/* ── Periodo ── */
.tm-barra { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 16px; }
.tm-cuando { margin-left: auto; text-align: right; font-size: 13px; line-height: 1.4; }
.tm-cuando-antes { min-height: 18px; }
.tm-actualizar { min-height: 34px; }
.tm-fechas { display: flex; align-items: center; gap: 6px; }
.tm-fechas .form-control { width: auto; }
.tc-dark .tm-fechas .form-control { color-scheme: dark; }
.tm-opciones {
  display: inline-flex; max-width: 100%; padding: 3px; border-radius: 10px; background: var(--tc-bg2); border: 1px solid var(--tc-line);
  overflow-x: auto; scrollbar-width: none;
}
.tm-opciones::-webkit-scrollbar { display: none; }
.tm-opcion {
  border: 0; border-radius: 7px; padding: 5px 12px; background: transparent; color: var(--tc-muted);
  font-size: 13px; font-weight: 500; white-space: nowrap; transition: background .15s, color .15s;
}
.tm-opcion:hover { color: var(--tc-ink); }
.tm-opcion[aria-pressed="true"] { background: var(--tc-surface); color: var(--tc-ink); font-weight: 600; box-shadow: 0 1px 2px rgba(16, 24, 40, .16); }
.tc-dark .tm-opcion[aria-pressed="true"], .tm-llamadas .tm-opcion[aria-pressed="true"] { background: rgba(255, 255, 255, .14); box-shadow: none; }
/* El periodo manda sobre toda la pantalla: es el único que lleva el color principal. */
.tm-opciones--periodo { background: var(--tc-surface); }
.talento-mostrador .tm-opciones--periodo .tm-opcion[aria-pressed="true"] { background: color-mix(in srgb, var(--mn-principal) 82%, #0b1b33); color: #fff; box-shadow: none; }

/* ── Avisos, esqueleto y vacíos ── */
.tm-aviso {
  display: flex; gap: 10px; align-items: baseline; padding: 12px 16px; margin-bottom: 16px; border-radius: 12px; font-size: 14px;
  color: var(--tc-ink); background: var(--tc-surface); border: 1px solid var(--tc-warn);
}
.tm-aviso > i { color: var(--tm-ambar); }
.tm-aviso--error { border-color: var(--tc-bad); }
.tm-aviso--error > i { color: var(--tm-mal); }
.tm-esqueleto { border-radius: 14px; margin-bottom: 16px; background: var(--tc-line); opacity: .6; animation: tm-pulso 1.4s ease-in-out infinite alternate; }
@keyframes tm-pulso { to { opacity: .3; } }
.tm-recargando { opacity: .55; transition: opacity .15s; }
.tm-vacio { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; padding: 36px 20px; text-align: center; font-size: 14px; }
.tm-vacio > i { font-size: 20px; color: var(--tc-muted); margin-bottom: 4px; }
.tm-vacio .tc-btn { margin-top: 8px; }

/* ── Llamadas: el panel que manda. Azul oscuro en claro; en oscuro, igual que las demás tarjetas. ── */
.tm-llamadas {
  --tc-surface: #151d2e; --tc-ink: #e8edf6; --tc-muted: #a3afc4; --tc-line: #2a3550; --tc-bg2: rgba(255, 255, 255, .05); --tm-foco: #8ab8f5;
  display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); margin-bottom: 16px; overflow: hidden;
  background: var(--tc-surface); color: var(--tc-ink); border-radius: 16px;
}
.tc-dark .tm-llamadas { --tc-surface: #1a1a1a; border: 1px solid var(--tc-line); }
.tm-lado { padding: 22px 24px 20px; min-width: 0; }
.tm-lado--grafica { grid-column: 1 / -1; display: flex; flex-direction: column; border-top: 1px solid var(--tc-line); padding-bottom: 8px; }
.tm-lado-cabeza { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px 12px; }
.tm-lado--grafica .tm-vacio { flex: 1; }
.tm-llamadas .tc-btn { background: rgba(255, 255, 255, .08); }
.tm-grande { display: flex; align-items: baseline; flex-wrap: wrap; gap: 0 12px; margin-top: 10px; }
.tm-grande-valor { font-size: 68px; line-height: 1; font-weight: 600; letter-spacing: -.03em; }
.tm-grande-de { font-size: 15px; color: var(--tc-muted); }
.tm-grande-nota { margin: 0; }
/* Arriba, a todo lo ancho: el número grande y, a su lado, cuánto cambió y qué parte es. */
.tm-lado--numero {
  grid-column: 1 / -1; display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 2px 24px; align-items: center;
  padding-bottom: 18px; border-bottom: 1px solid var(--tc-line);
}
.tm-lado--numero .tm-titulo { grid-column: 1 / -1; }
.tm-lado--numero .tm-grande { grid-row: 2 / 4; margin-top: 6px; }
.tm-lado--numero .tm-cambio-linea { grid-column: 2; align-self: end; min-height: 0; margin: 0; }
.tm-lado--numero .tm-grande-nota { grid-column: 2; align-self: start; }

/* Los pasteles: el círculo y su leyenda al lado. */
.tm-pastel + .tm-pastel { border-left: 1px solid var(--tc-line); }
.tm-pastel-cuerpo { display: grid; grid-template-columns: 172px minmax(0, 1fr); align-items: center; gap: 4px 20px; margin-top: 12px; }
.tm-pastel-grafica { width: 172px; min-height: 172px; }
.tm-pastel-grafica :deep(.apexcharts-tooltip) { background: #0f1522 !important; border: 1px solid var(--tc-line) !important; color: var(--tc-ink) !important; box-shadow: 0 6px 16px rgba(0, 0, 0, .3) !important; }
.tm-pastel-vacio { margin: 12px 0 0; }
.tm-pastel-nota { grid-column: 1 / -1; margin: 8px 0 0; }
.tm-leyenda--pastel { font-size: 13px; }
.tm-leyenda--pastel li { gap: 8px; padding: 5px 0; }
.tm-leyenda--pastel .tm-leyenda-nombre { min-width: 0; line-height: 1.3; }
.tm-leyenda--pastel .tm-leyenda-pct { min-width: 36px; }
.tm-cambio-linea { min-height: 24px; margin-top: 8px; }
.tm-cambio {
  display: inline-flex; align-items: center; gap: 6px; padding: 2px 9px; border-radius: 999px; font-size: 12px; line-height: 20px; font-weight: 600; white-space: nowrap;
  color: var(--tc-muted); background: var(--tc-bg2);
}
.tm-cambio i { font-size: 10px; }
.tm-cambio.is-bien { color: var(--tm-bien); background: var(--tm-bien-fondo); }
.tm-cambio.is-mal { color: var(--tm-mal); background: var(--tm-mal-fondo); }

.tm-leyenda { list-style: none; margin: 0; padding: 0; font-size: 13.5px; }
.tm-leyenda li { display: flex; align-items: center; gap: 10px; padding: 6px 0; }
.tm-llamadas .tm-leyenda li + li { border-top: 1px solid var(--tc-line); }
.tm-leyenda-nombre { flex: 1; }
.tm-leyenda-n { font-weight: 600; }
.tm-leyenda-pct { min-width: 42px; text-align: right; color: var(--tc-muted); }
.tm-leyenda--fila { display: flex; flex-wrap: wrap; gap: 0 16px; margin-top: 8px; font-size: 12.5px; color: var(--tc-muted); }
.tm-leyenda--fila li { gap: 6px; padding: 2px 0; }

/* El tema pinta ejes y rejilla de las gráficas en gris muy claro; aquí se leen. */
.tm-grafica { margin: 8px -8px 0; }
.tm-grafica :deep(.apexcharts-xaxis text), .tm-grafica :deep(.apexcharts-yaxis text) { fill: var(--tc-muted) !important; font-size: 12px; }
.tm-grafica :deep(.apexcharts-gridline) { stroke: var(--tc-line) !important; }
.tm-grafica :deep(.apexcharts-tooltip) { background: var(--tc-surface) !important; border: 1px solid var(--tc-line) !important; box-shadow: 0 6px 16px rgba(0, 0, 0, .18) !important; color: var(--tc-ink) !important; }
.tm-grafica :deep(.apexcharts-tooltip-title) { background: transparent !important; border-color: var(--tc-line) !important; font-weight: 600; }

/* ── Cifras: una sola banda ── */
.tm-cifras { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); margin-bottom: 16px; overflow: hidden; background: var(--tc-surface); border: 1px solid var(--tc-line); border-radius: 16px; }
.tm-cifra { padding: 16px 20px 14px; min-width: 0; }
.tm-cifra + .tm-cifra { border-left: 1px solid var(--tc-line); }
.tm-cifra-label { font-size: 13px; color: var(--tc-muted); }
.tm-cifra-valor { margin-top: 2px; font-size: 25px; line-height: 1.3; font-weight: 600; letter-spacing: -.015em; white-space: nowrap; }
.tm-cifra-nota { font-size: 12.5px; color: var(--tc-muted); }

/* ── Paneles y tablas ── */
.tm-panel { margin-bottom: 16px; overflow: hidden; background: var(--tc-surface); border: 1px solid var(--tc-line); border-radius: 16px; scroll-margin-top: 86px; }
.tm-cabeza p { margin: 2px 0 0; max-width: 92ch; }
.tm-cabeza > div:first-child { flex: 1 1 380px; }
.tm-cabeza { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px 16px; padding: 18px 24px 14px; }
.tm-tabla { width: 100%; border-collapse: collapse; font-size: 14px; color: var(--tc-ink); }
.tm-tabla thead th { padding: 9px 10px; font-size: 12.5px; font-weight: 500; white-space: nowrap; color: var(--tc-muted); background: var(--tc-bg2); border-top: 1px solid var(--tc-line); }
.tm-tabla tbody th { font-weight: 500; }
.tm-tabla tbody th, .tm-tabla tbody td { padding: 10px; border-top: 1px solid var(--tc-line); vertical-align: middle; }
.tm-tabla th:first-child, .tm-tabla td:first-child { padding-left: 24px; }
.tm-tabla th:last-child, .tm-tabla td:last-child { padding-right: 24px; }
.tm-num { text-align: right; white-space: nowrap; }
.tm-num .tm-tenue { font-size: 12px; line-height: 1.35; }

.tm-orden { border: 0; background: transparent; color: inherit; font: inherit; padding: 0; white-space: nowrap; }
.tm-orden:hover, th[aria-sort="ascending"] .tm-orden, th[aria-sort="descending"] .tm-orden { color: var(--tc-ink); }
.tm-orden i { margin-left: 5px; }
.tm-orden-libre { opacity: .4; }

.tm-fila { cursor: pointer; transition: background .15s; }
.tm-fila:hover { background: var(--tm-hover); }
.tm-fila:hover .tm-nombre { color: var(--tm-enlace); }
.tm-elegida, .tm-elegida:hover { background: color-mix(in srgb, var(--tm-contestadas) 9%, var(--tc-surface)); }
.tm-personas tbody th, .tm-personas tbody td { height: 64px; }
.tm-persona { display: flex; align-items: center; gap: 12px; border: 0; background: transparent; color: inherit; font: inherit; padding: 0; text-align: left; border-radius: 8px; }
.tm-nombre { display: block; line-height: 1.35; font-weight: 600; transition: color .15s; }
.tm-avatar-caja { position: relative; flex: none; display: inline-flex; }
.tm-trofeo {
  position: absolute; right: -5px; bottom: -4px; width: 19px; height: 19px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
  font-size: 9px; color: #fff; background: #b45309; border: 2px solid var(--tc-surface);
}
.tm-estrella { margin-left: 5px; font-size: 11px; color: var(--tm-ambar); }
.tm-avatar {
  width: 38px; height: 38px; flex: none; overflow: hidden; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
  font-size: 13px; font-weight: 600; color: var(--tm-enlace); background: color-mix(in srgb, var(--tm-contestadas) 14%, var(--tc-surface));
}
.tm-avatar img { width: 100%; height: 100%; object-fit: cover; }
.tm-persona--grande .tm-avatar { width: 48px; height: 48px; font-size: 16px; }
.tm-personas tbody th { min-width: 200px; }
.tm-col-barra { width: 22%; min-width: 170px; }
.tm-barra-dato { display: flex; align-items: center; gap: 12px; }
.tm-barra-dato strong { min-width: 30px; text-align: right; font-size: 17px; font-weight: 600; }
.tm-pista { flex: 1; display: flex; gap: 2px; height: 10px; border-radius: 3px; overflow: hidden; background: var(--tc-line); }
.tm-pista span { flex: none; transition: width .25s cubic-bezier(.16, 1, .3, 1); }
.tm-col-abrir { width: 1%; color: var(--tc-muted); font-size: 12px; }
.tm-col-abrir i { transition: transform .2s cubic-bezier(.16, 1, .3, 1); }
.tm-elegida .tm-col-abrir i { transform: rotate(180deg); }
.tm-notas { padding: 12px 24px; border-top: 1px solid var(--tc-line); color: var(--tc-muted); font-size: 13px; line-height: 1.6; }
.tm-notas i { margin-right: 7px; }

/* ── Estrellas: se llenan según el puntaje (100 = 5) ── */
.tm-puntaje { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; margin-top: 3px; font-size: 12.5px; }
.tm-estrellas { position: relative; display: inline-flex; line-height: 1; font-size: 13px; }
.tm-estrellas-fondo, .tm-estrellas-lleno { display: inline-flex; gap: 2px; white-space: nowrap; }
.tm-estrellas i { width: 1.1em; text-align: center; }
.tm-estrellas-fondo { color: var(--tm-estrella-vacia); }
.tm-estrellas-lleno { position: absolute; inset: 0 auto 0 0; overflow: hidden; color: var(--tm-estrella); }
.tm-puntaje-n { font-weight: 600; color: var(--tc-ink); }
.tm-puntaje--chico .tm-estrellas { font-size: 11px; }

/* ── Contra su regla: una barra por meta, con su mínimo marcado ── */
.tm-metas tbody th { min-width: 220px; }
.tm-metas tbody th, .tm-metas tbody td { vertical-align: top; padding-top: 14px; padding-bottom: 14px; }
.tm-col-meta { width: 26%; min-width: 180px; }
.tm-meta-linea { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 6px; }
.tm-meta-linea strong { font-size: 17px; font-weight: 600; }
.tm-medidor { position: relative; height: 8px; margin: 8px 0 7px; border-radius: 4px; background: var(--tc-line); }
.tm-medidor-lleno { position: absolute; inset: 0 auto 0 0; border-radius: 4px; transition: width .3s cubic-bezier(.16, 1, .3, 1); }
.tm-medidor-lleno.is-bien { background: var(--tm-ok); }
.tm-medidor-lleno.is-falta { background: var(--tm-falta); }
.tm-medidor-lleno.is-mal { background: var(--tm-mal-barra); }
.tm-medidor-lleno.is-nada { background: var(--tc-muted); }
.tm-medidor-marca { position: absolute; top: -3px; bottom: -3px; width: 2px; margin-left: -1px; border-radius: 1px; background: var(--tc-ink); opacity: .5; }
.tm-marca-bono { opacity: .3; }
.tm-meta-estado { display: flex; align-items: baseline; gap: 6px; font-size: 12.5px; font-weight: 600; line-height: 1.4; }
.tm-meta-estado i { font-size: 11px; }
.tm-meta-estado.is-bien { color: var(--tm-bien); }
.tm-meta-estado.is-falta { color: var(--tm-ambar); }
.tm-meta-estado.is-mal { color: var(--tm-mal); }
.tm-meta-estado.is-nada { color: var(--tc-muted); font-weight: 500; }
.tm-meta-nota { margin-top: 2px; font-size: 12px; line-height: 1.4; }
.tm-vacio-texto { max-width: 62ch; line-height: 1.5; }

/* ── Una persona ── */
/* clip y no hidden: con hidden, «Día por día» no podría quedarse a la vista al bajar por las llamadas. */
.tm-detalle { overflow: clip; animation: tm-abrir .22s cubic-bezier(.16, 1, .3, 1); }
@keyframes tm-abrir { from { opacity: .4; transform: translateY(-6px); } }
.tm-detalle-cuerpo { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); border-top: 1px solid var(--tc-line); }
.tm-detalle-cuerpo--solo { grid-template-columns: minmax(0, 1fr); }
.tm-detalle-cuerpo > .tm-esqueleto { margin: 20px 24px; }
.tm-dias { padding: 18px 24px; min-width: 0; align-self: start; position: sticky; top: 72px; }
.tm-sus-llamadas { border-left: 1px solid var(--tc-line); min-width: 0; }
.tm-sus-llamadas .tm-lado-cabeza { padding: 18px 24px 14px; }
.tm-numeros { margin-top: 6px; }
.tm-numeros summary { width: fit-content; padding: 4px 0; font-size: 13px; font-weight: 500; color: var(--tm-enlace); cursor: pointer; }
.tm-numeros .table-responsive { max-height: 300px; overflow-y: auto; margin-top: 6px; border: 1px solid var(--tc-line); border-radius: 10px; }
.tm-tabla--chica { font-size: 13px; }
.tm-tabla--chica thead th { position: sticky; top: 0; z-index: 1; border-top: 0; background: color-mix(in srgb, var(--tc-line) 45%, var(--tc-surface)); }
.tm-tabla--chica tbody th, .tm-tabla--chica tbody td { padding-top: 6px; padding-bottom: 6px; }
.tm-tabla.tm-tabla--chica th:first-child { padding-left: 12px; white-space: nowrap; }
.tm-tabla.tm-tabla--chica :is(th, td):last-child { padding-right: 12px; }
.tm-tabla--llamadas { font-size: 13.5px; }
.tm-nota { white-space: nowrap; }
.tm-nota .tm-estrellas { font-size: 11px; vertical-align: middle; }
.tm-nota-n { margin-left: 6px; font-weight: 600; font-variant-numeric: tabular-nums; }
.tm-tipo { display: inline-flex; align-items: center; gap: 7px; font-weight: 500; white-space: nowrap; }
.tm-escuchar { white-space: nowrap; }
.tm-escuchar i { font-size: 11px; }
.tm-pie { display: flex; justify-content: center; align-items: center; gap: 12px; padding: 14px; border-top: 1px solid var(--tc-line); }
.tm-semanas { grid-column: 1 / -1; padding: 18px 24px 20px; border-top: 1px solid var(--tc-line); }
.tm-semanas-lista { list-style: none; display: grid; gap: 8px; margin: 12px 0 0; padding: 0; }
.tm-semanas-lista li { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 16px; }
.tm-semana-fechas { min-width: 128px; font-size: 13px; color: var(--tc-muted); white-space: nowrap; }
.tm-semana-resultados { display: flex; flex-wrap: wrap; gap: 6px; }
.tm-chip {
  display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-size: 12.5px; font-weight: 500; line-height: 20px;
  color: var(--tc-muted); background: var(--tc-bg2);
}
.tm-chip i { font-size: 11px; }
.tm-chip.is-bien { color: var(--tm-bien); background: var(--tm-bien-fondo); }
.tm-chip.is-falta { color: var(--tm-ambar); background: var(--tm-ambar-fondo); }
.tm-chip.is-mal { color: var(--tm-mal); background: var(--tm-mal-fondo); }

/* ── Pantallas medianas ── */
/* Con la columna «Calificación» (28-dic) el historial de una persona ya no cabe a media pantalla: va debajo, a todo lo ancho. */
@media (max-width: 1599px) {
  .tm-detalle-cuerpo { grid-template-columns: minmax(0, 1fr); }
  .tm-dias { position: static; }
  .tm-sus-llamadas { border-left: 0; border-top: 1px solid var(--tc-line); }
}
@media (max-width: 1399px) {
  .tm-col-meta { min-width: 160px; }
  .tm-orden-libre { display: none; }
  .tm-personas tbody th { min-width: 180px; }
  .tm-col-barra { width: 16%; min-width: 120px; }
  .tm-personas .tm-num { padding-left: 7px; padding-right: 7px; }
}
@media (max-width: 1099px) {
  /* Un pastel por renglón: lado a lado no les cabe la leyenda. */
  .tm-llamadas { grid-template-columns: minmax(0, 1fr); }
  .tm-pastel + .tm-pastel { border-left: 0; border-top: 1px solid var(--tc-line); }
  .tm-pastel-cuerpo { grid-template-columns: 150px minmax(0, 1fr); gap: 4px 24px; }
  .tm-pastel-grafica { width: 150px; min-height: 150px; }
  .tm-cifras { grid-template-columns: repeat(6, minmax(0, 1fr)); }
  .tm-cifra { grid-column: span 2; }
  .tm-cifra:nth-child(n+4) { grid-column: span 3; border-top: 1px solid var(--tc-line); }
  .tm-cifra:nth-child(4) { border-left: 0; }
}
@media (min-width: 768px) and (max-width: 991px) {
  .tm-pista { display: none; }
  .tm-col-barra { width: auto; min-width: 0; }
  .tm-personas tbody th { min-width: 140px; }
  .tm-personas .tm-num { padding-left: 5px; padding-right: 5px; }
  .tm-personas .tm-col-abrir { display: none; }
}

/* ── Celular: cada persona y cada llamada es una ficha; la tabla completa no cabe. ── */
@media (max-width: 767px) {
  .tm-cuando { margin-left: 0; text-align: left; width: 100%; }
  .tm-opcion { padding: 8px 12px; }
  .tm-lado, .tm-dias { padding: 18px 18px 14px; }
  .tm-cabeza, .tm-sus-llamadas .tm-lado-cabeza { padding: 16px 18px 12px; }
  .tm-cifra, .tm-cifra:nth-child(n+4) { grid-column: span 3; padding: 14px 18px 10px; }
  .tm-cifra:nth-child(n+3) { border-top: 1px solid var(--tc-line); }
  .tm-cifra:nth-child(odd) { border-left: 0; }
  .tm-cifra:nth-child(4) { border-left: 1px solid var(--tc-line); }
  .tm-cifra:last-child { grid-column: 1 / -1; }
  .tm-fichas thead { display: none; }
  .tm-fichas, .tm-fichas tbody { display: block; }
  .tm-fichas tr { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0 12px; padding: 14px 18px; border-top: 1px solid var(--tc-line); }
  .tm-fichas tbody th, .tm-fichas tbody td { height: auto; min-width: 0; border: 0; padding: 5px 0 !important; }
  .tm-fichas tbody th, .tm-fichas tbody .tm-completa, .tm-fichas tbody .tm-col-barra { grid-column: 1 / -1; width: auto; }
  .tm-fichas tbody td { display: block; text-align: left; white-space: normal; }
  .tm-fichas tbody td[data-label]::before { content: attr(data-label); display: block; color: var(--tc-muted); font-size: 12px; }
  .tm-fichas tbody .tm-col-barra { padding-bottom: 8px !important; }
  .tm-barra-dato strong { min-width: 0; }
  .tm-fichas .tm-col-abrir { display: none; }
  .tm-tabla--llamadas tr { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .tm-sus-llamadas .tm-opciones { flex-wrap: wrap; }
  .tm-lado--numero { display: block; }
  .tm-lado--numero .tm-grande-valor { font-size: 56px; }
  .tm-lado--numero .tm-cambio-linea { margin-top: 8px; }
  .tm-lado--numero .tm-grande-nota { margin-top: 4px; }
  .tm-pastel-cuerpo { grid-template-columns: minmax(0, 1fr); justify-items: center; }
  .tm-pastel-cuerpo .tm-leyenda--pastel { justify-self: stretch; margin-top: 8px; }
  .tm-fichas tbody .tm-col-meta { grid-column: 1 / -1; width: auto; }
  .tm-metas tbody th, .tm-metas tbody td { padding-top: 5px; padding-bottom: 5px; }
  .tm-semanas { padding: 16px 18px; }
  .tm-notas { padding: 12px 18px; }
}
@media (prefers-reduced-motion: reduce) {
  .talento-mostrador *, .talento-mostrador *::before { animation: none !important; transition: none !important; }
}
</style>
