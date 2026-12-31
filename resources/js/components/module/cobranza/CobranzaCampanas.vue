<template>
    <div class="cd cp-raiz cp" :class="{ 'cd-dark': darkMode }">
        <!-- Cabecera -->
        <header class="cp-cabecera">
            <div>
                <h1 class="cp-titulo">Campañas</h1>
                <p class="cp-sub">Llamadas automáticas de cobranza, avisos y cortes por la troncal del módulo.</p>
            </div>
            <div class="cp-cabecera-acciones">
                <a class="cp-boton" :href="dashboardUrl">
                    <i class="fa fa-chart-bar" aria-hidden="true"></i> Dashboard
                </a>
                <a v-if="puedeGestionar" class="cp-boton" :href="`${baseUrl}/sandbox`">
                    <i class="fa fa-flask" aria-hidden="true"></i> Sandbox
                </a>
                <button v-if="puedeGestionar" type="button" class="cp-boton cp-boton--primario" @click="abrirNueva()">
                    <i class="fa fa-plus" aria-hidden="true"></i> Nueva campaña
                </button>
            </div>
        </header>

        <!-- Resumen: lo que pasa ahora y lo de hoy -->
        <section class="cp-resumen" aria-label="Resumen">
            <button type="button" class="cp-cifra cp-cifra--accion" :aria-pressed="filtros.estado === 'activa'"
                    @click="filtrarEstado(filtros.estado === 'activa' ? '' : 'activa')">
                <span class="cp-cifra-label">Campañas activas</span>
                <span v-if="kpis" class="cp-cifra-valor">{{ n(kpis.campanas_activas) }}</span>
                <span v-else class="cp-cifra-valor cp-esqueleto"></span>
                <span class="cp-cifra-nota">{{ kpis ? (kpis.campanas_pausadas ? `${n(kpis.campanas_pausadas)} en pausa` : 'ninguna en pausa') : '' }}</span>
            </button>
            <div class="cp-cifra">
                <span class="cp-cifra-label">Marcando ahora</span>
                <span v-if="kpis" class="cp-cifra-valor">{{ n(kpis.en_curso) }}</span>
                <span v-else class="cp-cifra-valor cp-esqueleto"></span>
                <span class="cp-cifra-nota">{{ kpis ? `hasta ${n(kpis.canales)} a la vez por campaña` : '' }}</span>
            </div>
            <div class="cp-cifra">
                <span class="cp-cifra-label">Por marcar</span>
                <span v-if="kpis" class="cp-cifra-valor">{{ n(kpis.por_marcar) }}</span>
                <span v-else class="cp-cifra-valor cp-esqueleto"></span>
                <span class="cp-cifra-nota">{{ kpis ? 'esperando turno en campañas activas' : '' }}</span>
            </div>
            <div class="cp-cifra">
                <span class="cp-cifra-label">Contestadas hoy</span>
                <span v-if="kpis" class="cp-cifra-valor">{{ n(kpis.llamadas_contestadas) }}</span>
                <span v-else class="cp-cifra-valor cp-esqueleto"></span>
                <span class="cp-cifra-nota">{{ notaContestadasHoy }}</span>
            </div>
            <div class="cp-cifra">
                <span class="cp-cifra-label">Ya pagaron</span>
                <span v-if="kpis" class="cp-cifra-valor">{{ n(kpis.pagadas_hoy) }}</span>
                <span v-else class="cp-cifra-valor cp-esqueleto"></span>
                <span class="cp-cifra-nota">{{ kpis ? 'hoy, antes de que se les llamara' : '' }}</span>
            </div>
        </section>

        <!-- Lista -->
        <section class="cp-panel" aria-labelledby="cp-lista-titulo">
            <div class="cp-panel-cabeza">
                <h2 id="cp-lista-titulo" class="cp-panel-titulo">Todas las campañas</h2>
                <span class="cp-tenue" aria-live="polite">{{ textoTotal }}</span>
            </div>

            <div class="cp-filtros">
                <label class="cp-buscar">
                    <span class="visually-hidden">Buscar campaña</span>
                    <i class="fa fa-search" aria-hidden="true"></i>
                    <input v-model="filtros.buscar" type="search" class="cp-campo" placeholder="Buscar por nombre o mensaje"
                           @input="buscarLuego" @keydown.enter.prevent="recargar(1)">
                </label>
                <div class="cp-segmentos" role="group" aria-label="Estado de la campaña">
                    <button v-for="e in SEGMENTOS" :key="e.id || 'todas'" type="button" class="cp-segmento"
                            :aria-pressed="filtros.estado === e.id" @click="filtrarEstado(e.id)">
                        {{ e.label }}<span class="cp-segmento-n">{{ porEstado[e.id || 'todas'] ?? '' }}</span>
                    </button>
                </div>
                <label class="cp-filtro-tipo">
                    <span class="visually-hidden">Tipo de campaña</span>
                    <select v-model="filtros.tipo" class="cp-campo" @change="recargar(1)">
                        <option value="">Todos los tipos</option>
                        <option v-for="(t, id) in TIPOS" :key="id" :value="id">{{ t.label }}</option>
                    </select>
                </label>
                <button type="button" class="cp-boton cp-exportar" :disabled="exportando || !total" @click="exportar">
                    <i class="fa" :class="exportando ? 'fa-spinner fa-spin' : 'fa-file-excel'" aria-hidden="true"></i>
                    {{ exportando ? 'Exportando…' : 'Exportar' }}
                </button>
            </div>

            <div v-if="errorCarga" class="cp-aviso cp-aviso--error cp-aviso--en-panel" role="alert">
                <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
                <span>{{ errorCarga }} <button type="button" class="cp-enlace" @click="recargarTodo">Reintentar</button></span>
            </div>

            <div class="cp-tabla-caja" :class="{ 'cp-cargando': cargando && campanas.length }" :aria-busy="cargando">
                <table class="cp-tabla">
                    <caption class="visually-hidden">Campañas: estado, horario, avance y contestadas</caption>
                    <thead>
                        <tr>
                            <th scope="col" :aria-sort="ariaOrden('nombre')">
                                <button type="button" class="cp-orden" @click="ordenar('nombre')">Campaña <i class="fa" :class="iconoOrden('nombre')" aria-hidden="true"></i></button>
                            </th>
                            <th scope="col" :aria-sort="ariaOrden('estado')">
                                <button type="button" class="cp-orden" @click="ordenar('estado')">Estado <i class="fa" :class="iconoOrden('estado')" aria-hidden="true"></i></button>
                            </th>
                            <th scope="col">Cuándo llama</th>
                            <th scope="col" :aria-sort="ariaOrden('llamadas')">
                                <button type="button" class="cp-orden" @click="ordenar('llamadas')">Avance <i class="fa" :class="iconoOrden('llamadas')" aria-hidden="true"></i></button>
                            </th>
                            <th scope="col" class="cp-num" :aria-sort="ariaOrden('contestadas')">
                                <button type="button" class="cp-orden" @click="ordenar('contestadas')">Contestadas <i class="fa" :class="iconoOrden('contestadas')" aria-hidden="true"></i></button>
                            </th>
                            <th scope="col" class="cp-td-acciones"><span class="visually-hidden">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-if="cargando && !campanas.length">
                            <tr v-for="i in 5" :key="'esq' + i" class="cp-fila-esqueleto" aria-hidden="true">
                                <td class="cp-td-campana"><span class="cp-esqueleto" style="width: 60%"></span><span class="cp-esqueleto cp-esqueleto--chico"></span></td>
                                <td class="cp-td-estado"><span class="cp-esqueleto" style="width: 76px"></span></td>
                                <td class="cp-td-cuando"><span class="cp-esqueleto" style="width: 88px"></span></td>
                                <td class="cp-td-avance"><span class="cp-esqueleto" style="width: 120px"></span></td>
                                <td class="cp-td-contestadas"><span class="cp-esqueleto" style="width: 40px; margin-left: auto"></span></td>
                                <td class="cp-td-acciones"></td>
                            </tr>
                        </template>
                        <tr v-else-if="!campanas.length && !errorCarga" class="cp-fila-vacia">
                            <td colspan="6" class="cp-vacio">
                                <template v-if="hayFiltros">
                                    Ninguna campaña coincide con lo que buscas.
                                    <button type="button" class="cp-enlace" @click="quitarFiltros">Quitar filtros</button>
                                </template>
                                <template v-else>
                                    <strong>Todavía no hay campañas.</strong>
                                    <span class="cp-vacio-texto">Eliges el mensaje, a quién y cuándo; revisas la lista de clientes y la activas.</span>
                                    <button v-if="puedeGestionar" type="button" class="cp-boton cp-boton--primario" @click="abrirNueva()">
                                        <i class="fa fa-plus" aria-hidden="true"></i> Crear la primera campaña
                                    </button>
                                </template>
                            </td>
                        </tr>
                        <tr v-for="c in campanas" :key="c.id">
                            <td class="cp-td-campana">
                                <div class="cp-nombre-fila">
                                    <span class="cp-color" :style="{ background: colorDe(c.color) }" aria-hidden="true"></span>
                                    <button type="button" class="cp-nombre" @click="abrirDetalle(c)">{{ c.nombre }}</button>
                                </div>
                                <div class="cp-meta">
                                    <span class="cp-tipo"><i class="fa" :class="tipoInfo(c.tipo).icono" aria-hidden="true"></i>{{ tipoInfo(c.tipo).label }}</span>
                                    <span class="cp-clase" :title="claseInfo(c.clase).ayuda">{{ claseCorta(c) }}</span>
                                    <span v-if="c.notas" class="cp-nota" :title="c.notas">{{ c.notas }}</span>
                                </div>
                            </td>
                            <td class="cp-td-estado">
                                <span class="cp-estado" :class="`cp-estado--${c.estado}`">
                                    <i class="fa" :class="estadoInfo(c.estado).icono" aria-hidden="true"></i>{{ estadoInfo(c.estado).label }}
                                </span>
                            </td>
                            <td class="cp-td-cuando">
                                <div class="cp-num">{{ horario(c) }}</div>
                                <div class="cp-tenue">{{ periodo(c) }}</div>
                            </td>
                            <td class="cp-td-avance">
                                <div class="cp-avance">
                                    <span class="cp-barra" aria-hidden="true"><span :style="{ width: pctAvance(c) + '%' }"></span></span>
                                    <span class="cp-num">{{ n(hechas(c)) }} de {{ n(c.total_llamadas) }}<template v-if="soloHoy(c)"> hoy</template></span>
                                </div>
                                <div class="cp-tenue" :class="{ 'cp-vivo': +c.marcando > 0 }">{{ notaAvance(c) }}</div>
                            </td>
                            <td class="cp-td-contestadas cp-num">
                                <span class="cp-fuerte">{{ n(c.contestadas) }}</span>
                                <span class="cp-tenue cp-pct">{{ pctContestadas(c) }}</span>
                                <span class="cp-solo-movil cp-tenue cp-pct">contestadas</span>
                                <div v-if="c.solo_deudores && +c.pagadas" class="cp-tenue">{{ n(c.pagadas) }} ya pagaron</div>
                                <div v-if="c.calificaciones && c.calificaciones.n" class="cp-tenue">
                                    <i class="fa fa-star cp-estrella" aria-hidden="true"></i> {{ notaPromedio(c.calificaciones.promedio) }} de 5 · {{ n(c.calificaciones.n) }} {{ c.calificaciones.n === 1 ? 'calificó' : 'calificaron' }}
                                </div>
                            </td>
                            <td class="cp-td-acciones">
                                <div class="cp-acciones">
                                    <button v-if="accion(c)" type="button" class="cp-boton cp-accion" :class="`cp-accion--${accion(c).tipo}`"
                                            :disabled="procesando === c.id" @click="ejecutar(c)">
                                        <i class="fa" :class="procesando === c.id ? 'fa-spinner fa-spin' : accion(c).icono" aria-hidden="true"></i>{{ accion(c).label }}
                                    </button>
                                    <span v-else class="cp-hueco-accion" aria-hidden="true"></span>
                                    <!-- 6-dic: su página con todas las métricas, en otra pestaña -->
                                    <a class="cp-icono" :href="`${baseUrl}/campanas/${c.id}/ver`" target="_blank" rel="noopener"
                                       title="Ver: clientes, tiempo y saldo consumido (otra pestaña)" :aria-label="`Ver ${c.nombre} en otra pestaña`">
                                        <i class="fa fa-eye" aria-hidden="true"></i>
                                    </a>
                                    <button type="button" class="cp-icono" title="Ver llamadas" :aria-label="`Ver las llamadas de ${c.nombre}`" @click="abrirDetalle(c)">
                                        <i class="fa fa-list-ul" aria-hidden="true"></i>
                                    </button>
                                    <button v-if="puedeEditar(c)" type="button" class="cp-icono" title="Editar" :aria-label="`Editar ${c.nombre}`" @click="abrirEditar(c)">
                                        <i class="fa fa-pen" aria-hidden="true"></i>
                                    </button>
                                    <span v-else-if="puedeGestionar" class="cp-hueco-icono" aria-hidden="true"></span>
                                    <button v-if="puedeGestionar" type="button" class="cp-icono" title="Duplicar" :aria-label="`Duplicar ${c.nombre}`" @click="abrirNueva(c)">
                                        <i class="fa fa-copy" aria-hidden="true"></i>
                                    </button>
                                    <button v-if="puedeGestionar && c.estado !== 'activa'" type="button" class="cp-icono cp-icono--peligro"
                                            title="Eliminar" :aria-label="`Eliminar ${c.nombre}`" @click="eliminar(c)">
                                        <i class="fa fa-trash-alt" aria-hidden="true"></i>
                                    </button>
                                    <span v-else-if="puedeGestionar" class="cp-hueco-icono" aria-hidden="true"></span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <footer v-if="total > 0" class="cp-pie">
                <span class="cp-tenue cp-num">{{ textoRango }}</span>
                <div class="cp-paginacion">
                    <label class="cp-por-pagina">
                        <span>Por página</span>
                        <select v-model.number="filtros.por_pagina" class="cp-campo" @change="recargar(1)">
                            <option v-for="p in [10, 25, 50, 100]" :key="p" :value="p">{{ p }}</option>
                        </select>
                    </label>
                    <button type="button" class="cp-icono" :disabled="pagina <= 1" aria-label="Página anterior" @click="recargar(pagina - 1)">
                        <i class="fa fa-chevron-left" aria-hidden="true"></i>
                    </button>
                    <span class="cp-num cp-tenue">{{ pagina }} de {{ ultimaPagina }}</span>
                    <button type="button" class="cp-icono" :disabled="pagina >= ultimaPagina" aria-label="Página siguiente" @click="recargar(pagina + 1)">
                        <i class="fa fa-chevron-right" aria-hidden="true"></i>
                    </button>
                </div>
            </footer>
        </section>

        <!-- ── Nueva / duplicar / editar campaña (toda la pantalla, pedido de Irving) ── -->
        <campanas-dialogo :abierto="dialogo.nueva" variante="ancho" :oscuro="darkMode"
                          :titulo="tituloNueva" :descripcion="descripcionNueva" @cerrar="cerrarNueva">
            <form ref="formNueva" class="cp-form" novalidate @submit.prevent="enviarNueva">
                <div class="cp-form-col cp-form-col--mensaje">
                    <fieldset class="cp-seccion">
                        <legend class="cp-seccion-titulo">Mensaje</legend>
                        <div class="cp-nombre-motivo">
                            <div class="cp-campo-grupo">
                                <label for="cp-n-nombre" class="cp-etiqueta">Nombre</label>
                                <input id="cp-n-nombre" v-model="nueva.nombre" data-autofoco class="cp-campo" maxlength="255"
                                       :aria-invalid="!!erroresNueva.nombre" aria-describedby="cp-n-nombre-error"
                                       :placeholder="deCalificacion ? 'Ej. Calificación de Mostrador' : 'Ej. Cobranza de noviembre, Mantenimiento en la zona 54'">
                                <p v-if="erroresNueva.nombre" id="cp-n-nombre-error" class="cp-error">{{ primerError('nombre') }}</p>
                            </div>
                            <!-- El motivo es solo la etiqueta de la campaña (y «Corte» pide su permiso para llamar);
                                 a quién se llama lo deciden los filtros de la derecha (27-nov). -->
                            <div class="cp-campo-grupo">
                                <label for="cp-n-motivo" class="cp-etiqueta">Motivo</label>
                                <select id="cp-n-motivo" v-model="nueva.tipo" class="cp-campo" aria-describedby="cp-n-motivo-ayuda"
                                        :disabled="edicionActivada" @change="alCambiarMotivo">
                                    <option v-for="(t, id) in TIPOS" :key="id" :value="id">{{ t.label }}</option>
                                </select>
                                <p v-if="edicionActivada" id="cp-n-motivo-ayuda" class="cp-ayuda">Ya se activó: el motivo no cambia.</p>
                                <p v-else-if="!puedeLanzarTipo(nueva.tipo)" id="cp-n-motivo-ayuda" class="cp-ayuda">
                                    Puedes guardarla como borrador; activarla pide el permiso de corte de servicio.
                                </p>
                            </div>
                        </div>

                        <!-- Cada campaña con su color en el Dashboard (4-dic) -->
                        <div class="cp-campo-grupo">
                            <span id="cp-n-color-titulo" class="cp-etiqueta">Color en el Dashboard</span>
                            <div class="cp-colores" role="radiogroup" aria-labelledby="cp-n-color-titulo" aria-describedby="cp-n-color-ayuda">
                                <label v-for="(nombreColor, i) in nombresColor" :key="i" class="cp-color-opcion" :title="nombreColor">
                                    <input v-model.number="nueva.color" type="radio" name="cp-n-color" :value="i + 1" class="visually-hidden">
                                    <span class="cp-color-muestra" :style="{ background: colorDe(i + 1) }" aria-hidden="true"></span>
                                    <span class="visually-hidden">{{ nombreColor }}</span>
                                </label>
                            </div>
                            <p id="cp-n-color-ayuda" class="cp-ayuda">
                                {{ nueva.color ? 'Así se ve en las gráficas y en la lista.' : 'Si no eliges uno, se le da el que menos usan las otras campañas.' }}
                            </p>
                        </div>

                        <div class="cp-campo-grupo">
                            <label for="cp-n-nota" class="cp-etiqueta">
                                Lo que escucha el cliente<span v-if="nueva.solo_deudores" class="cp-opcional"> · vacío = el mensaje de cobranza de siempre</span>
                            </label>
                            <textarea id="cp-n-nota" v-model="nueva.notas" class="cp-campo" rows="4" maxlength="2000"
                                      :aria-invalid="!!erroresNueva.notas" aria-describedby="cp-n-nota-ayuda cp-n-nota-error"
                                      :placeholder="nueva.solo_deudores ? 'Vacío = el mensaje de cobranza de siempre'
                                          : (deCalificacion ? 'Ej. Hola, usted habló {cuando} con {atendio}…'
                                              : 'Ej. Le informamos que el jueves de 10:00 a 12:00 habrá mantenimiento en su zona…')"></textarea>
                            <p v-if="erroresNueva.notas" id="cp-n-nota-error" class="cp-error">{{ primerError('notas') }}</p>
                            <p v-else-if="notaConVariables" id="cp-n-nota-error" class="cp-error" role="alert">
                                Sin «Solo los que deben» el mensaje es el mismo para todos: quita {nombre}, {saldo}, {fecha} y {numero_cliente}.
                            </p>
                            <p v-else-if="problemaCalificacion && nueva.notas.trim()" id="cp-n-nota-error" class="cp-error" role="alert">{{ problemaCalificacion }}</p>
                            <p v-if="deCalificacion" id="cp-n-nota-ayuda" class="cp-ayuda">
                                <code>{atendio}</code> dice el nombre y apellido de quien lo atendió. También puedes usar
                                <code>{cuando}</code> (hoy, ayer, el martes) y <code>{nombre}</code> del cliente.
                            </p>
                            <p v-if="nueva.solo_deudores" id="cp-n-nota-ayuda" class="cp-ayuda">
                                Puedes usar <code>{nombre}</code> <code>{saldo}</code> <code>{fecha}</code> <code>{numero_cliente}</code>:
                                en cada llamada se cambian por los datos del cliente.
                            </p>
                        </div>

                        <div class="cp-voz">
                            <div class="cp-voz-cabeza">
                                <span class="cp-etiqueta cp-etiqueta--sin-margen"><i class="fa fa-microphone" aria-hidden="true"></i> Voz de la llamada</span>
                                <button type="button" class="cp-boton" :class="{ 'cp-boton--peligro': sonandoDe === 'nota' }"
                                        :disabled="sonandoDe !== 'nota' && (generandoMuestra || !vozOpciones.asignada || !textoNota)"
                                        @click="sonandoDe === 'nota' ? $refs.muestra.pause() : escucharNota()">
                                    <i class="fa" :class="sonandoDe === 'nota' ? 'fa-stop' : (generandoDe === 'nota' ? 'fa-spinner fa-spin' : 'fa-play')" aria-hidden="true"></i>
                                    {{ sonandoDe === 'nota' ? 'Detener' : (generandoDe === 'nota' ? 'Generando…' : 'Escuchar') }}
                                </button>
                            </div>
                            <p v-if="vozCargada && !vozOpciones.asignada" class="cp-aviso cp-aviso--chico">
                                {{ vozOpciones.motivo || 'No hay voz asignada en Asistente IA → Base de conocimiento → Hijas.' }}
                            </p>
                            <p v-if="errorMuestra" class="cp-aviso cp-aviso--error cp-aviso--chico" role="alert">{{ errorMuestra }}</p>
                            <!-- La voz generada queda en un reproductor: se vuelve a oír sin generarla otra vez, y si el
                                 navegador no deja que suene sola, aquí se le da ▶. -->
                            <audio ref="muestra" class="cp-voz-audio" controls preload="auto" v-show="urlMuestra"
                                   @play="reproduciendo = !!urlMuestra" @pause="reproduciendo = false" @ended="reproduciendo = false"></audio>
                            <p v-if="avisoAutoplay" class="cp-ayuda">Tu navegador no dejó que sonara sola: dale <i class="fa fa-play" aria-hidden="true"></i> en el reproductor.</p>
                            <div class="cp-voz-campos">
                                <div class="cp-campo-grupo">
                                    <label for="cp-n-voz" class="cp-etiqueta">Voz</label>
                                    <select id="cp-n-voz" v-model="nueva.voz" class="cp-campo">
                                        <option v-for="v in vozOpciones.voces" :key="v.id" :value="v.id">{{ v.etiqueta }}</option>
                                    </select>
                                </div>
                                <div class="cp-campo-grupo">
                                    <label for="cp-n-velocidad" class="cp-etiqueta">Velocidad <strong class="cp-num">{{ velocidadEtiqueta }}</strong></label>
                                    <input id="cp-n-velocidad" v-model.number="nueva.voz_velocidad" type="range" class="cp-rango" step="0.05"
                                           :min="vozOpciones.velocidad.min" :max="vozOpciones.velocidad.max" :aria-valuetext="velocidadEtiqueta">
                                    <div class="cp-rango-extremos" aria-hidden="true"><span>Lenta</span><span>Rápida</span></div>
                                </div>
                                <div class="cp-campo-grupo">
                                    <label for="cp-n-tono" class="cp-etiqueta">Tono</label>
                                    <select id="cp-n-tono" v-model="nueva.voz_tono" class="cp-campo" :disabled="!vozOpciones.soporta_tono"
                                            aria-describedby="cp-n-tono-ayuda">
                                        <option value="">Natural</option>
                                        <option v-for="t in vozOpciones.tonos" :key="t.id" :value="t.id">{{ t.etiqueta }}</option>
                                    </select>
                                    <p v-if="vozCargada && !vozOpciones.soporta_tono" id="cp-n-tono-ayuda" class="cp-ayuda">
                                        Se activa con el modelo gpt-4o-mini-tts en la IA «Voz de Campañas» (Asistente IA → Base de conocimiento → Hijas).
                                    </p>
                                </div>
                            </div>
                            <p v-if="nueva.solo_deudores" class="cp-ayuda">Se escucha con un cliente de ejemplo: Juan Pérez, saldo de $350.00.</p>
                            <p v-if="deCalificacion" class="cp-ayuda">Se escucha con un nombre de ejemplo, Ana López, y con la pregunta del 1 al 5.</p>
                            <p v-for="campo in ['voz', 'voz_velocidad', 'voz_tono']" v-show="erroresNueva[campo]" :key="campo" class="cp-error">{{ primerError(campo) }}</p>
                        </div>
                    </fieldset>

                    <!-- Calificación de atención (25-dic): las teclas son la nota; no lleva conmutador. -->
                    <fieldset v-if="deCalificacion" class="cp-seccion">
                        <legend class="cp-seccion-titulo">Lo que marca el cliente</legend>
                        <p class="cp-ayuda cp-ayuda--periodo">Después del mensaje se le pregunta siempre igual, para que un 5 valga lo mismo con todos:</p>
                        <p v-if="vozOpciones.escala_calificacion" class="cp-escala">«{{ vozOpciones.escala_calificacion }}»</p>
                        <p class="cp-ayuda cp-sin-margen">
                            Si no marca, se le repite hasta tres veces. Su nota se promedia con las encuestas de los tickets en el bono
                            de atención de la persona (Talento, Reglas de desempeño).
                        </p>
                    </fieldset>

                    <!-- Conmutador (6-dic, pedido de Irving): después del mensaje, opciones por tecla. -->
                    <fieldset v-else class="cp-seccion">
                        <legend class="cp-seccion-titulo">Conmutador <span class="cp-opcional">· opcional</span></legend>
                        <campanas-conmutador v-model="nueva.conmutador" id-base="cp-n-conm" :datos="conmutadorDatos.datos"
                                             :cargando="conmutadorDatos.cargando" :error="conmutadorDatos.error" :errores="erroresNueva"
                                             :generando="generandoDe" :sonando="sonandoDe" :mostrar-faltantes="faltanDestinos"
                                             :puede-escuchar="vozOpciones.asignada"
                                             @escuchar="e => escucharNota(e.texto, e.que)" @detener="$refs.muestra && $refs.muestra.pause()"
                                             @reintentar="cargarConmutador(true)"></campanas-conmutador>
                    </fieldset>
                </div>

                <div class="cp-form-col cp-form-col--cuando">
                    <fieldset class="cp-seccion">
                        <legend class="cp-seccion-titulo">Cuándo llamar</legend>
                        <!-- Un día, un rango o diario (4-dic, pedido de Irving) -->
                        <div class="cp-campo-grupo">
                            <span id="cp-n-periodo-titulo" class="cp-etiqueta">Periodo</span>
                            <div class="cp-segmentos cp-segmentos--campo" role="group" aria-labelledby="cp-n-periodo-titulo">
                                <button v-for="(info, id) in PERIODOS" :key="id" type="button" class="cp-segmento"
                                        :aria-pressed="nueva.periodo === id ? 'true' : 'false'" @click="nueva.periodo = id">{{ info.label }}</button>
                            </div>
                        </div>
                        <div v-if="nueva.periodo === 'dia'" class="cp-campo-grupo">
                            <label for="cp-n-dia" class="cp-etiqueta">El día</label>
                            <input id="cp-n-dia" v-model="nueva.fecha_inicio" type="date" class="cp-campo"
                                   :aria-invalid="!!erroresNueva.fecha_inicio" aria-describedby="cp-n-dia-error">
                            <p v-if="erroresNueva.fecha_inicio" id="cp-n-dia-error" class="cp-error">{{ primerError('fecha_inicio') }}</p>
                        </div>
                        <div v-else-if="nueva.periodo === 'rango'" class="cp-par">
                            <div class="cp-campo-grupo">
                                <label for="cp-n-desde" class="cp-etiqueta">Desde el día <span class="cp-opcional">· opcional</span></label>
                                <input id="cp-n-desde" v-model="nueva.fecha_inicio" type="date" class="cp-campo" :aria-invalid="!!erroresNueva.fecha_inicio">
                                <p v-if="erroresNueva.fecha_inicio" class="cp-error">{{ primerError('fecha_inicio') }}</p>
                            </div>
                            <div class="cp-campo-grupo">
                                <label for="cp-n-hasta" class="cp-etiqueta">Hasta el día</label>
                                <input id="cp-n-hasta" v-model="nueva.fecha_fin" type="date" class="cp-campo" :min="nueva.fecha_inicio || undefined"
                                       :aria-invalid="!!erroresNueva.fecha_fin" aria-describedby="cp-n-hasta-error">
                                <p v-if="erroresNueva.fecha_fin" id="cp-n-hasta-error" class="cp-error">{{ primerError('fecha_fin') }}</p>
                            </div>
                        </div>
                        <div v-else class="cp-campo-grupo">
                            <label for="cp-n-desde-diario" class="cp-etiqueta">Desde el día <span class="cp-opcional">· opcional</span></label>
                            <input id="cp-n-desde-diario" v-model="nueva.fecha_inicio" type="date" class="cp-campo">
                        </div>
                        <p class="cp-ayuda cp-ayuda--periodo">{{ ayudaPeriodo }}</p>

                        <!-- Fija de varios días: una vez a cada cliente o toda la lista cada día. -->
                        <fieldset v-if="nueva.clase === 'fija' && nueva.periodo !== 'dia' && !deCalificacion" class="cp-campo-grupo cp-repetir">
                            <legend class="cp-etiqueta">A cada cliente de la lista se le llama</legend>
                            <label v-for="(info, id) in REPETIR" :key="id" class="cp-opcion" :class="{ 'cp-opcion--marcada': nueva.repetir === id }">
                                <input v-model="nueva.repetir" type="radio" name="cp-n-repetir" :value="id" :disabled="edicionActivada">
                                <span><strong>{{ info.label }}</strong> <span class="cp-tenue">{{ info.ayuda }}</span></span>
                            </label>
                            <p v-if="edicionActivada" class="cp-ayuda">Ya se activó: esto no cambia.</p>
                        </fieldset>

                        <div class="cp-par">
                            <div class="cp-campo-grupo">
                                <label for="cp-n-hora-inicio" class="cp-etiqueta">De las</label>
                                <input id="cp-n-hora-inicio" v-model="nueva.hora_inicio" type="time" class="cp-campo">
                            </div>
                            <div class="cp-campo-grupo">
                                <label for="cp-n-hora-fin" class="cp-etiqueta">A las</label>
                                <input id="cp-n-hora-fin" v-model="nueva.hora_fin" type="time" class="cp-campo">
                            </div>
                        </div>
                    </fieldset>

                    <!-- Siempre a la vista (28-nov, pedido de Irving: antes se plegaba). -->
                    <fieldset class="cp-seccion">
                        <legend class="cp-seccion-titulo">Reintentos y límites</legend>
                        <div class="cp-par">
                            <div class="cp-campo-grupo">
                                <label for="cp-n-intentos" class="cp-etiqueta">Intentos por cliente</label>
                                <input id="cp-n-intentos" v-model.number="nueva.max_intentos" type="number" min="1" max="10" class="cp-campo">
                            </div>
                            <div class="cp-campo-grupo">
                                <label for="cp-n-minutos" class="cp-etiqueta">Minutos entre intentos</label>
                                <input id="cp-n-minutos" v-model.number="nueva.minutos_entre_intentos" type="number" min="30" step="30" class="cp-campo">
                            </div>
                        </div>
                        <div class="cp-par">
                            <div class="cp-campo-grupo">
                                <label for="cp-n-canales" class="cp-etiqueta">Llamadas a la vez</label>
                                <input id="cp-n-canales" v-model.number="nueva.max_canales_simultaneos" type="number" min="1" max="100" class="cp-campo"
                                       :placeholder="`${canalesDefecto} (por omisión)`">
                            </div>
                        </div>
                        <p class="cp-ayuda cp-sin-margen">
                            Si no contesta o está ocupado, se le vuelve a llamar hasta completar los intentos.
                        </p>
                    </fieldset>
                </div>

                <div class="cp-form-col cp-form-col--lado">
                    <fieldset class="cp-seccion">
                        <legend class="cp-seccion-titulo">A quién se le llama</legend>
                        <!-- Calificación de atención (25-dic): sin lista; quien habló con Mostrador. Se edita también ya activada. -->
                        <campanas-calificacion v-if="deCalificacion" id-base="cp-n-cal" v-model="nueva.calificacion" :base-url="baseUrl"
                                               :campana-id="edicion ? edicion.id : null" :errores="erroresNueva" />
                        <template v-else>
                        <!-- Temporal (por condiciones, cada día) o fija (clientes elegidos), 4-dic. -->
                        <div class="cp-campo-grupo">
                            <span id="cp-n-clase-titulo" class="cp-etiqueta">Tipo de campaña</span>
                            <div v-if="!edicionActivada" class="cp-segmentos cp-segmentos--campo" role="group" aria-labelledby="cp-n-clase-titulo">
                                <button v-for="(info, id) in CLASES" :key="id" type="button" class="cp-segmento"
                                        :aria-pressed="nueva.clase === id ? 'true' : 'false'" @click="nueva.clase = id">
                                    <i class="fa" :class="info.icono" aria-hidden="true"></i>{{ info.label }}
                                </button>
                            </div>
                            <p class="cp-ayuda">
                                <strong v-if="edicionActivada">{{ claseInfo(nueva.clase).label }}. </strong>{{ claseInfo(nueva.clase).ayuda }}
                            </p>
                        </div>

                        <!-- Ya activada: a quién se le llama no cambia (para otra, se duplica). -->
                        <div v-if="edicionActivada" class="cp-fija">
                            <p class="cp-fija-filtros"><i class="fa fa-lock" aria-hidden="true"></i>{{ audienciaFija }}</p>
                            <p class="cp-cuenta-total">
                                <strong class="cp-num">{{ n(edicion.campana.total_llamadas) }}</strong>
                                {{ +edicion.campana.total_llamadas === 1 ? 'llamada cargada' : 'llamadas cargadas' }}<template v-if="soloHoy(edicion.campana)"> hoy</template><template v-if="+edicion.campana.pendientes"> · {{ n(edicion.campana.pendientes) }} por marcar</template>
                            </p>
                            <p class="cp-cuenta-nota">{{ notaEdicionActivada }}</p>
                        </div>
                        <template v-else-if="nueva.clase === 'fija'">
                            <campanas-fijos id-base="cp-n-fijos" v-model="nueva.fijos" :base-url="baseUrl" :cargando="fijosCarga.cargando" />
                            <p v-if="fijosCarga.error" class="cp-error" role="alert">
                                {{ fijosCarga.error }} <button type="button" class="cp-enlace" @click="cargarFijos(fijosCarga.id)">Reintentar</button>
                            </p>
                            <p v-if="erroresFijos" class="cp-error" role="alert">{{ erroresFijos }}</p>
                            <div class="cp-cuenta">
                                <campanas-audiencia id-base="cp-n" solo-deben :estados="[]"
                                                    v-model:solo-deudores="nueva.solo_deudores" v-model:no-deben="nueva.audiencia.no_deben"
                                                    v-model:dias="nueva.dias_vencimiento" />
                            </div>
                        </template>
                        <template v-else>
                        <campanas-audiencia id-base="cp-n"
                                            v-model:estados="nueva.audiencia.estados" v-model:distrito="nueva.audiencia.distrito"
                                            v-model:zona="nueva.audiencia.zona" v-model:caja="nueva.audiencia.caja"
                                            v-model:solo-deudores="nueva.solo_deudores"
                                            v-model:no-deben="nueva.audiencia.no_deben" v-model:dias="nueva.dias_vencimiento"
                                            :resumen="audNueva.resumen" :cargando="audNueva.cargando" />
                        <div v-if="nueva.audiencia.estados.length" class="cp-cuenta" aria-live="polite">
                            <p v-if="audNueva.error" class="cp-error cp-sin-margen">
                                {{ audNueva.error }} <button type="button" class="cp-enlace" @click="contarNueva(true)">Reintentar</button>
                            </p>
                            <template v-else-if="audNueva.resumen">
                                <p class="cp-cuenta-total">
                                    <strong class="cp-num">{{ n(audNueva.resumen.clientes_n) }}</strong>
                                    {{ audNueva.resumen.clientes_n === 1 ? 'cliente entra' : 'clientes entran' }} hoy con estos filtros
                                </p>
                                <p v-for="(nota, i) in notasAudiencia(audNueva.resumen, nueva.audiencia)" :key="i" class="cp-cuenta-nota">{{ nota }}</p>
                                <p class="cp-cuenta-nota">{{ nueva.periodo === 'dia' ? 'La lista se arma el día que llama, con quien cumpla ese día.' : 'Cada día que llama se vuelve a armar la lista con quien cumpla ese día.' }}</p>
                            </template>
                            <p v-else class="cp-tenue cp-sin-margen">Contando clientes…</p>
                        </div>
                        </template>
                        </template>
                    </fieldset>

                    <div v-if="otrosErrores.length" class="cp-aviso cp-aviso--error" role="alert">
                        <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
                        <div><p v-for="(m, i) in otrosErrores" :key="i" class="cp-sin-margen">{{ m }}</p></div>
                    </div>
                </div>
            </form>
            <template #pie>
                <!-- 9-dic: si no se guardó, que lo diga junto al botón (el aviso de su campo puede quedar fuera de la vista). -->
                <p v-if="avisoGuardar" class="cp-pie-aviso" aria-live="polite">
                    <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
                    <span>No se guardó: {{ avisoGuardar }}</span>
                </p>
                <button type="button" class="cp-boton" @click="cerrarNueva">Cancelar</button>
                <button v-if="edicionActivada" type="button" class="cp-boton cp-boton--primario" :disabled="creando || notaConVariables || !!problemaCalificacion"
                        @click="guardarCampana(false)">
                    <i class="fa" :class="creando ? 'fa-spinner fa-spin' : 'fa-check'" aria-hidden="true"></i>
                    {{ creando ? 'Guardando…' : 'Guardar cambios' }}
                </button>
                <button v-else type="button" class="cp-boton" :disabled="creando || esperandoFijos" @click="guardarCampana(false)">
                    {{ edicion ? 'Guardar cambios' : 'Guardar como borrador' }}
                </button>
                <button v-if="!edicionActivada && puedeLanzarTipo(nueva.tipo)" type="button" class="cp-boton cp-boton--primario"
                        :disabled="!puedeSiguiente"
                        @click="guardarCampana(true)">
                    <i class="fa" :class="creando ? 'fa-spinner fa-spin' : (deCalificacion ? 'fa-play' : 'fa-arrow-right')" aria-hidden="true"></i>
                    {{ textoSiguiente }}
                </button>
            </template>
        </campanas-dialogo>

        <!-- ── Revisar y llamar: la lista de clientes, para quitar a quien no se le debe llamar (27-nov) ── -->
        <campanas-dialogo :abierto="dialogo.activar" variante="ancho" :oscuro="darkMode"
                          :titulo="activar.campana ? `Revisar a quién se le llama · «${activar.campana.nombre}»` : 'Revisar a quién se le llama'"
                          :descripcion="descripcionActivar" @cerrar="dialogo.activar = false">
            <div v-if="activar.campana" class="cp-revisar">
                <section class="cp-revisar-lista" aria-label="Clientes a los que se llama">
                    <div class="cp-revisar-filtros">
                        <div class="cp-revisar-quien">
                            <span class="cp-revisar-quien-etiqueta">A quién</span>
                            <span class="cp-revisar-quien-texto">{{ resumenActivar }}</span>
                            <button type="button" class="cp-boton cp-boton--chico" :aria-expanded="activar.editando ? 'true' : 'false'"
                                    aria-controls="cp-a-filtros" @click="activar.editando = !activar.editando">
                                <i class="fa" :class="activar.editando ? 'fa-check' : 'fa-sliders-h'" aria-hidden="true"></i>
                                {{ activar.editando ? 'Listo' : 'Cambiar' }}
                            </button>
                        </div>
                        <div v-if="activar.editando" id="cp-a-filtros" class="cp-revisar-editor">
                            <campanas-audiencia id-base="cp-a" compacta :solo-deben="activarFija"
                                                v-model:estados="activar.filtros.estados" v-model:distrito="activar.filtros.distrito"
                                                v-model:zona="activar.filtros.zona" v-model:caja="activar.filtros.caja"
                                                v-model:solo-deudores="activar.soloDeudores"
                                                v-model:no-deben="activar.filtros.no_deben" v-model:dias="activar.dias"
                                                :resumen="activar.resumen" :cargando="activar.cargando" />
                        </div>
                    </div>

                    <!-- Con una lista ya a la vista que no se pudo actualizar: se dice arriba (la de abajo es la anterior). -->
                    <p v-if="activar.errorLista && activar.clientes.length" class="cp-aviso cp-aviso--error cp-aviso--chico" role="alert">
                        <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
                        <span>{{ activar.errorLista }} La lista de abajo es la anterior.
                            <button type="button" class="cp-enlace" @click="cargarRevision(true)">Reintentar</button></span>
                    </p>

                    <!-- Lo del listado de clientes (filtro, búsqueda, orden, columnas, exportar) con el diseño de Campañas (28-nov). -->
                    <campanas-revision-tabla :clientes="activar.clientes" :quitados="activar.quitados" :deudores="activar.vistaDeudores"
                                             :cargando="activar.cargando" :nombre="activar.campana.nombre"
                                             :numero="activar.numero" :numeros="activar.numeros"
                                             v-model:buscar="activar.buscar" v-model:vista="activar.vista"
                                             @alternar="alternarCliente" @marcar="marcarClientes"
                                             @numero="elegirNumero" @numero-todos="elegirNumeroTodos">
                        <template #vacio>
                            <template v-if="activarFija && !activar.errorLista && activar.resumen">
                                <div><strong>Nadie de la lista se puede llamar</strong></div>
                                <div class="cp-tenue">{{ activar.vistaDeudores ? 'Nadie de la lista debe, o no tienen ningún teléfono de 10 dígitos.'
                                    : (activar.vistaNoDeben ? 'Todos los de la lista deben, o no tienen ningún teléfono de 10 dígitos.' : 'Nadie de la lista tiene un teléfono de 10 dígitos.') }}</div>
                            </template>
                            <template v-else-if="!activarFija && !activar.filtros.estados.length">
                                <div><strong>Marca al menos un estado del cliente</strong></div>
                                <div class="cp-tenue">Activos, Bloqueados o Inactivos: con eso se arma la lista.</div>
                            </template>
                            <template v-else-if="activar.errorLista">
                                <div role="alert"><strong>No se pudo armar la lista</strong></div>
                                <div class="cp-tenue">{{ activar.errorLista }}</div>
                                <button type="button" class="cp-boton" @click="cargarRevision(true)">
                                    <i class="fa fa-redo" aria-hidden="true"></i> Reintentar
                                </button>
                            </template>
                            <template v-else-if="activar.resumen">
                                <div><strong>{{ permiteListaVacia ? 'Hoy nadie entra con estos filtros' : 'Nadie entra con estos filtros' }}</strong></div>
                                <div class="cp-tenue">{{ permiteListaVacia ? 'Puedes activarla igual: cada día que llama se vuelve a armar la lista.' : 'Marca otro estado o elige otro distrito o zona.' }}</div>
                                <button v-if="!activar.editando" type="button" class="cp-enlace" @click="activar.editando = true">Cambiar los filtros</button>
                            </template>
                            <div v-else>No hay elementos para mostrar</div>
                        </template>
                    </campanas-revision-tabla>
                </section>

                <aside class="cp-revisar-lado" aria-label="Resumen de la campaña">
                    <div class="cp-alcance" aria-live="polite">
                        <template v-if="activar.cargando && !activar.resumen">
                            <span class="cp-esqueleto cp-esqueleto--grande"></span>
                            <span class="cp-tenue">Armando la lista…</span>
                        </template>
                        <template v-else-if="!activarFija && !activar.filtros.estados.length">
                            <span class="cp-alcance-numero cp-num">0</span>
                            <span class="cp-alcance-texto">Marca al menos un estado del cliente</span>
                        </template>
                        <template v-else-if="!activar.resumen">
                            <span class="cp-alcance-numero cp-num" aria-hidden="true">—</span>
                            <span class="cp-alcance-texto">Sin lista todavía</span>
                        </template>
                        <template v-else-if="activar.resumen">
                            <span class="cp-alcance-numero cp-num">{{ n(aLlamar) }}</span>
                            <span class="cp-alcance-texto">{{ textoAlcance }}</span>
                            <span v-if="numerosALlamarN > aLlamar" class="cp-alcance-nota">
                                <i class="fa fa-phone-alt" aria-hidden="true"></i>
                                {{ n(numerosALlamarN) }} números: a {{ n(numerosALlamarN - aLlamar) }} {{ numerosALlamarN - aLlamar === 1 ? 'cliente se le' : 'clientes se les' }} llama a los dos, cada uno con sus reintentos.
                            </span>
                            <span v-if="quitadosEnLista" class="cp-alcance-nota">
                                <i class="fa fa-user-minus" aria-hidden="true"></i>
                                {{ n(quitadosEnLista) }} {{ quitadosEnLista === 1 ? 'quitado' : 'quitados' }} de la lista ·
                                <button type="button" class="cp-enlace" @click="verRevision('quitados')">ver</button>
                            </span>
                            <span v-for="(nota, i) in notasAudiencia(activar.resumen, activar.filtros)" :key="i" class="cp-alcance-nota">
                                <i class="fa fa-info-circle" aria-hidden="true"></i> {{ nota }}
                            </span>
                            <span v-if="cargaCadaDia(activar.campana)" class="cp-alcance-nota">
                                <i class="fa fa-redo" aria-hidden="true"></i>
                                {{ activarFija ? 'Cada día que llama se le vuelve a llamar a la lista' : 'Cada día que llama se vuelve a armar la lista con quien cumpla ese día' }}{{ quitadosEnLista ? '; a los que quitaste no se les llama ningún día.' : '.' }}
                            </span>
                        </template>
                    </div>

                    <p v-if="activar.error" class="cp-aviso cp-aviso--error cp-aviso--chico" role="alert">
                        <i class="fa fa-exclamation-triangle" aria-hidden="true"></i><span>{{ activar.error }}</span>
                    </p>

                    <dl class="cp-ficha">
                        <div><dt>Motivo</dt><dd>{{ tipoInfo(activar.campana.tipo).label }}</dd></div>
                        <div><dt>Tipo</dt><dd>{{ claseTexto(activar.campana) }}</dd></div>
                        <div><dt>Mensaje</dt><dd class="cp-cita">{{ activar.campana.notas || 'El mensaje de cobranza de siempre, con el nombre y saldo de cada cliente.' }}</dd></div>
                        <div><dt>Cuándo</dt><dd>{{ horario(activar.campana) }} · {{ periodo(activar.campana) }}</dd></div>
                        <div><dt>Voz</dt><dd>{{ vozTexto(activar.campana) }}</dd></div>
                        <div v-if="activar.campana.conmutador"><dt>Conmutador</dt><dd>{{ resumenConmutador(activar.campana.conmutador, conmutadorDatos.datos) }}</dd></div>
                        <div><dt>Reintentos</dt><dd>Hasta {{ activar.campana.max_intentos }} por número, cada {{ activar.campana.minutos_entre_intentos }} min · {{ activar.campana.max_canales_simultaneos || canalesDefecto }} a la vez</dd></div>
                    </dl>
                    <p v-if="activar.campana.tipo === 'corte'" class="cp-aviso cp-aviso--chico">
                        <i class="fa fa-exclamation-triangle" aria-hidden="true"></i> Es un aviso de corte de servicio.
                    </p>
                    <p v-if="sinMensajeFijo" class="cp-aviso cp-aviso--error cp-aviso--chico" role="alert">
                        <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
                        <span>El mensaje de esta campaña dice el nombre o el saldo de cada cliente: solo sirve con «Solo los que deben».
                            Vuelve a marcarla, o crea la campaña con un mensaje igual para todos.</span>
                    </p>
                </aside>
            </div>
            <template #pie>
                <button type="button" class="cp-boton" @click="dialogo.activar = false">Cancelar</button>
                <button type="button" class="cp-boton cp-boton--primario" :disabled="!puedeConfirmarActivacion" @click="confirmarActivacion">
                    <i class="fa" :class="activar.enviando ? 'fa-spinner fa-spin' : 'fa-phone-alt'" aria-hidden="true"></i>
                    {{ textoBotonActivar }}
                </button>
            </template>
        </campanas-dialogo>

        <!-- ── Detalle de la campaña y sus llamadas ─────────────────────────────────── -->
        <campanas-dialogo :abierto="dialogo.detalle" variante="cajon" :oscuro="darkMode"
                          :titulo="detalle.campana ? detalle.campana.nombre : ''" @cerrar="dialogo.detalle = false">
            <template v-if="detalle.campana">
                <div class="cp-detalle-cabeza">
                    <span class="cp-estado" :class="`cp-estado--${detalle.campana.estado}`">
                        <i class="fa" :class="estadoInfo(detalle.campana.estado).icono" aria-hidden="true"></i>{{ estadoInfo(detalle.campana.estado).label }}
                    </span>
                    <span class="cp-tipo"><i class="fa" :class="tipoInfo(detalle.campana.tipo).icono" aria-hidden="true"></i>{{ tipoInfo(detalle.campana.tipo).label }}</span>
                </div>
                <dl class="cp-ficha cp-ficha--rejilla">
                    <div><dt>Cuándo</dt><dd>{{ horario(detalle.campana) }} · {{ periodo(detalle.campana) }}</dd></div>
                    <div><dt>Tipo</dt><dd>{{ claseTexto(detalle.campana) }}</dd></div>
                    <div><dt>Voz</dt><dd>{{ vozTexto(detalle.campana) }}</dd></div>
                    <div><dt>Reintentos</dt><dd>Hasta {{ detalle.campana.max_intentos }}, cada {{ detalle.campana.minutos_entre_intentos }} min</dd></div>
                    <div v-if="detalle.campana.audiencia || detalle.campana.clase === 'fija'" class="cp-ficha-ancha"><dt>A quién</dt><dd>{{ aQuienTexto(detalle.campana) }}</dd></div>
                    <div class="cp-ficha-ancha"><dt>Mensaje</dt><dd class="cp-cita">{{ detalle.campana.notas || 'El mensaje de cobranza de siempre, con el nombre y saldo de cada cliente.' }}</dd></div>
                </dl>

                <div class="cp-segmentos cp-segmentos--detalle" role="group" aria-label="Filtrar llamadas por estado">
                    <button v-for="e in segmentosLlamadas" :key="e.id || 'todas'" type="button" class="cp-segmento"
                            :aria-pressed="detalle.estado === e.id" @click="filtrarLlamadas(e.id)">
                        {{ e.label }}<span class="cp-segmento-n">{{ n(e.n) }}</span>
                    </button>
                </div>

                <p v-if="detalle.error" class="cp-aviso cp-aviso--error cp-aviso--chico" role="alert">
                    {{ detalle.error }} <button type="button" class="cp-enlace" @click="cargarLlamadas(detalle.pagina)">Reintentar</button>
                </p>
                <div class="cp-tabla-caja cp-tabla-caja--borde" :class="{ 'cp-cargando': detalle.cargando && detalle.llamadas.length }" :aria-busy="detalle.cargando">
                    <table class="cp-tabla cp-tabla--llamadas">
                        <caption class="visually-hidden">Llamadas de la campaña</caption>
                        <thead>
                            <tr>
                                <th scope="col">Cliente</th>
                                <th scope="col">Teléfono</th>
                                <th scope="col">Estado</th>
                                <th scope="col" class="cp-num">Intentos</th>
                                <th scope="col">Último intento</th>
                                <th v-if="detalle.campana.solo_deudores" scope="col" class="cp-num">Saldo</th>
                                <template v-if="esCalificacion(detalle.campana)">
                                    <th scope="col">Lo atendió</th>
                                    <th scope="col">Calificación</th>
                                </template>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-if="detalle.cargando && !detalle.llamadas.length">
                                <tr v-for="i in 4" :key="'el' + i" class="cp-fila-esqueleto" aria-hidden="true">
                                    <td v-for="j in columnasDetalle" :key="j"><span class="cp-esqueleto" style="width: 70%"></span></td>
                                </tr>
                            </template>
                            <tr v-else-if="!detalle.llamadas.length && !detalle.error">
                                <td :colspan="columnasDetalle" class="cp-vacio">
                                    {{ detalle.estado ? 'No hay llamadas en este estado.' : (detalle.campana.estado === 'borrador' && !esCalificacion(detalle.campana) ? 'Todavía no tiene llamadas: se cargan al activarla.' : (esCalificacion(detalle.campana) ? 'Todavía no hay ninguna: con la campaña activa, llegan conforme Mostrador contesta y se cumplen las horas.' : 'Esta campaña no tiene llamadas.')) }}
                                </td>
                            </tr>
                            <tr v-for="l in detalle.llamadas" :key="l.id">
                                <td class="cp-ll-cliente">
                                    <a :href="`/cliente/editar/${l.client_id}`" class="cp-enlace-cliente">{{ l.cliente_nombre || `Cliente ${l.client_id}` }}</a>
                                </td>
                                <td class="cp-ll-telefono cp-num">{{ telefono(l.telefono) }}</td>
                                <td class="cp-ll-estado">
                                    <span class="cp-estado" :class="`cp-ll--${l.estado}`">
                                        <i class="fa" :class="estadoLlamada(l.estado).icono" aria-hidden="true"></i>{{ estadoDeLlamada(l) }}
                                    </span>
                                </td>
                                <td class="cp-ll-intentos cp-num">{{ l.intentos }} de {{ detalle.campana.max_intentos }}</td>
                                <td class="cp-ll-fecha cp-tenue">{{ fechaHora(l.ultimo_intento_at) }}</td>
                                <td v-if="detalle.campana.solo_deudores" class="cp-ll-saldo cp-num">{{ dinero(l.monto_vencido) }}</td>
                                <template v-if="esCalificacion(detalle.campana)">
                                    <td class="cp-ll-atendio">{{ l.atendio || '—' }}<div v-if="l.atendida_at" class="cp-tenue">{{ fechaHora(l.atendida_at) }}</div></td>
                                    <td class="cp-ll-nota">
                                        <span v-if="l.calificacion" class="cp-fuerte cp-num"><i class="fa fa-star cp-estrella" aria-hidden="true"></i> {{ l.calificacion }} de 5</span>
                                        <span v-else class="cp-tenue">{{ l.estado === 'contestada' ? 'No marcó' : '—' }}</span>
                                    </td>
                                </template>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="detalle.ultima > 1" class="cp-pie cp-pie--detalle">
                    <span class="cp-tenue cp-num">{{ n(detalle.total) }} llamadas</span>
                    <div class="cp-paginacion">
                        <button type="button" class="cp-icono" :disabled="detalle.pagina <= 1" aria-label="Página anterior" @click="cargarLlamadas(detalle.pagina - 1)">
                            <i class="fa fa-chevron-left" aria-hidden="true"></i>
                        </button>
                        <span class="cp-num cp-tenue">{{ detalle.pagina }} de {{ detalle.ultima }}</span>
                        <button type="button" class="cp-icono" :disabled="detalle.pagina >= detalle.ultima" aria-label="Página siguiente" @click="cargarLlamadas(detalle.pagina + 1)">
                            <i class="fa fa-chevron-right" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
            </template>
            <template #pie>
                <button v-if="detalle.campana && puedeEditar(detalle.campana)" type="button" class="cp-boton" @click="editarDesdeDetalle">
                    <i class="fa fa-pen" aria-hidden="true"></i> Editar
                </button>
                <a v-if="detalle.campana && puedeGestionar" class="cp-boton" :href="`${baseUrl}/sandbox?campana=${detalle.campana.id}`">
                    <i class="fa fa-flask" aria-hidden="true"></i> Probar en Sandbox
                </a>
                <a v-if="detalle.campana" class="cp-boton" :href="urlDashboard(detalle.campana)">
                    <i class="fa fa-chart-bar" aria-hidden="true"></i> Ver en el Dashboard
                </a>
                <button v-if="detalle.campana && accion(detalle.campana)" type="button" class="cp-boton cp-boton--primario"
                        :disabled="procesando === detalle.campana.id" @click="ejecutar(detalle.campana)">
                    <i class="fa" :class="accion(detalle.campana).icono" aria-hidden="true"></i>{{ accion(detalle.campana).label }}
                </button>
            </template>
        </campanas-dialogo>
    </div>
</template>

<script>
import './campanas.css';
import Swal from 'sweetalert2';
import { cargarExcel } from '../../../helpers/excel';
import { darkMode } from '../../../hook/appConfig.js';
import { colorCampana, NOMBRES as NOMBRES_COLOR } from './colores.js';
import { message } from '../../../helpers/toastMsg.js';
import CampanasDialogo from './CampanasDialogo.vue';
import CampanasAudiencia from './CampanasAudiencia.vue';
import CampanasRevisionTabla from './CampanasRevisionTabla.vue';
import CampanasFijos from './CampanasFijos.vue';
import CampanasCalificacion from './CampanasCalificacion.vue';
import CampanasConmutador, { resumenConmutador } from './CampanasConmutador.vue';
import { useTableUrlState } from '../../../hook/useTableUrlState.js';
import { PARAMETROS_CAMPANAS, filtrosCampanasDeUrl, urlDeFiltrosCampanas } from './urlLista.js';
import { ESTADOS_NUEVA, filtrosDe, resumenAudiencia, textoDeuda, tieneVariables, NUMEROS, numerosALlamar } from './audiencia.js';
import { primerMensaje, llevarAlError } from './erroresFormulario.js';
import { CALIFICACION, copiaCalificacion, esCalificacion, horasTexto, problemaDelMensaje, textoCalificacion } from './calificacion.js';

// Fecha de hoy en la hora local (toISOString da la de UTC: después de las 6 p.m. ya era «mañana»).
const hoyLocal = () => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

// 10 ms de silencio: el play que se da dentro del clic, antes de que llegue la voz (ver escucharNota).
const SILENCIO = 'data:audio/wav;base64,UklGRnQAAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YVAAAACAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgA==';

const VOZ_INICIAL = { asignada: false, motivo: '', soporta_tono: false, voces: [], tonos: [], voz: 'nova',
                      velocidad: { defecto: 0.95, min: 0.5, max: 1.5 }, plantilla: '', plantilla_calificacion: '', escala_calificacion: '' };

// Motivo de la campaña (27-nov: ya no decide a quién se llama; eso son los filtros de «A quién»).
const TIPOS = {
    cobranza: { label: 'Cobranza',          icono: 'fa-hand-holding-usd' },
    aviso:    { label: 'Aviso',             icono: 'fa-bullhorn' },
    anuncio:  { label: 'Anuncio',           icono: 'fa-comment-dots' },
    corte:    { label: 'Corte de servicio', icono: 'fa-cut' },
    // Le llama a quien habló con Mostrador para que califique del 1 al 5 (25-dic, pedido de Romelio).
    calificacion: { label: 'Calificación de atención', icono: 'fa-star' },
};

// Temporal o fija, un día / rango / diario, y en las fijas una vez o cada día (4-dic, pedido de Irving).
const CLASES = {
    temporal: { label: 'Temporal', icono: 'fa-filter',
                ayuda: 'Por condiciones: cada día que llama arma la lista con los clientes que las cumplen ese día.' },
    fija:     { label: 'Fija', icono: 'fa-list-ul',
                ayuda: 'Clientes elegidos uno por uno, con el estado que tengan (también cancelados).' },
};
const PERIODOS = {
    dia:    { label: 'Un día' },
    rango:  { label: 'Rango' },
    diario: { label: 'Diario' },
};
const REPETIR = {
    una_vez:  { label: 'Una vez', ayuda: 'en todo el periodo; los reintentos siguen otro día si hace falta' },
    cada_dia: { label: 'Cada día', ayuda: 'toda la lista, todos los días del periodo' },
};
// Las que cargan su lista cada día: las temporales y las fijas «cada día».
const cargaCadaDia = c => !!c && !esCalificacion(c) && (c.clase !== 'fija' || c.repetir === 'cada_dia');

const ORDEN_NOMBRES = new Intl.Collator('es', { numeric: true, sensitivity: 'base' });

// Para buscar sin importar acentos ni mayúsculas.
const plano = t => String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

function activarVacio(c = null) {
    return {
        campana: c, filtros: filtrosDe(c), soloDeudores: !!(c && c.solo_deudores), dias: Number((c && c.dias_vencimiento) ?? 1),
        // La lista que se cargó y con qué deuda: el saldo se muestra según la lista, no según lo elegido.
        resumen: null, clientes: [], vistaDeudores: false, vistaNoDeben: false, quitados: {},
        // A qué número (6-dic): el de toda la lista (el que tenía la campaña) y los que van distinto.
        numero: (c && c.audiencia && NUMEROS[c.audiencia.numero]) ? c.audiencia.numero : 'telefono', numeros: {},
        buscar: '', vista: 'todos', editando: false, cargando: false, enviando: false, errorLista: '', error: '',
    };
}

const ESTADOS = {
    activa:     { label: 'Activa',    icono: 'fa-play-circle' },
    pausada:    { label: 'En pausa',  icono: 'fa-pause-circle' },
    borrador:   { label: 'Borrador',  icono: 'fa-pencil-alt' },
    completada: { label: 'Terminada', icono: 'fa-check-circle' },
};

const SEGMENTOS = [
    { id: '', label: 'Todas' },
    { id: 'activa', label: 'Activas' },
    { id: 'pausada', label: 'En pausa' },
    { id: 'borrador', label: 'Borradores' },
    { id: 'completada', label: 'Terminadas' },
];

const ESTADOS_LLAMADA = {
    pendiente:   { label: 'Por marcar',   icono: 'fa-clock' },
    marcando:    { label: 'Marcando',     icono: 'fa-phone-alt' },
    contestada:  { label: 'Contestó',     icono: 'fa-check' },
    no_contesto: { label: 'No contestó',  icono: 'fa-phone-slash' },
    ocupado:     { label: 'Ocupado',      icono: 'fa-ban' },
    fallida:     { label: 'Falló',        icono: 'fa-exclamation-triangle' },
    pagada:      { label: 'Ya pagó',      icono: 'fa-user-check' },
    excluida:    { label: 'Sin teléfono', icono: 'fa-phone-slash' },
    // Las que cargan cada día: la de un día anterior que no se alcanzó a marcar (4-dic).
    sin_marcar:  { label: 'No se alcanzó', icono: 'fa-hourglass-end' },
};

const ORDENES = ['nombre', 'estado', 'llamadas', 'contestadas', 'creada'];

// La nota es el mensaje que escucha el cliente; con «solo los que deben» arranca con el de cobranza.
// Con base: duplicar (fechas nuevas) o, con editar, la misma campaña con su nombre y sus fechas.
// El conmutador guardado, para editarlo o duplicarlo (una copia: editar no toca la fila de la lista).
function copiaConmutador(c) {
    if (!c || !Array.isArray(c.opciones) || !c.opciones.length) return null;
    return {
        opciones: c.opciones.map(o => ({ tecla: String(o.tecla), accion: o.accion, destino: o.destino ?? null, frase: o.frase || '' })),
        promociones: c.promociones || '',
    };
}

function nuevaCampana(opcionesVoz, base = null, editar = false) {
    const c = {
        // Abre sin filtros (18-dic, pedido de Irving: «no todas las campañas son para morosos»): todos
        // los estados, deban o no, y de motivo «Aviso». Elegir «Cobranza» propone «los que deben».
        nombre: '', color: null, tipo: 'aviso', solo_deudores: false, max_canales_simultaneos: null,
        clase: 'temporal', periodo: 'dia', repetir: 'una_vez', fijos: [],
        audiencia: { estados: [...ESTADOS_NUEVA], distrito: null, zona: null, caja: null, no_deben: false },
        fecha_inicio: hoyLocal(), fecha_fin: '', hora_inicio: '09:00', hora_fin: '20:00',
        max_intentos: 3, minutos_entre_intentos: 180, dias_vencimiento: 1,
        // El mensaje de cobranza de siempre dice el saldo: llega al elegir «los que deben».
        notas: '',
        voz: opcionesVoz.voz || 'nova', voz_velocidad: opcionesVoz.velocidad.defecto, voz_tono: '',
        // Conmutador (6-dic): null = sin opciones; si no, { opciones: [{ tecla, accion, destino, frase }], promociones }.
        conmutador: null,
        calificacion: { ...CALIFICACION },
    };
    if (!base) return c;
    // Duplicar: mismo mensaje, voz, horario y límites; las fechas se eligen de nuevo.
    const copia = {
        ...c,
        nombre: `Copia de ${base.nombre}`.slice(0, 255),
        tipo: base.tipo || 'cobranza',
        clase: CLASES[base.clase] ? base.clase : 'temporal',
        periodo: PERIODOS[base.periodo] ? base.periodo : 'dia',
        repetir: REPETIR[base.repetir] ? base.repetir : 'una_vez',
        // Un día: hoy; rango o diario: las fechas se eligen de nuevo.
        fecha_inicio: base.periodo === 'dia' || !PERIODOS[base.periodo] ? hoyLocal() : '',
        solo_deudores: base.solo_deudores != null ? !!base.solo_deudores : base.tipo === 'cobranza',
        audiencia: filtrosDe(base),
        max_canales_simultaneos: base.max_canales_simultaneos || null,
        hora_inicio: (base.hora_inicio || '09:00').slice(0, 5),
        hora_fin: (base.hora_fin || '20:00').slice(0, 5),
        max_intentos: base.max_intentos ?? 3,
        minutos_entre_intentos: base.minutos_entre_intentos ?? 180,
        dias_vencimiento: base.dias_vencimiento ?? 1,
        notas: base.notas ?? '',
        voz: base.voz || c.voz,
        voz_velocidad: base.voz_velocidad != null ? Number(base.voz_velocidad) : c.voz_velocidad,
        voz_tono: base.voz_tono || '',
        conmutador: copiaConmutador(base.conmutador),
        calificacion: copiaCalificacion(base.calificacion),
    };
    if (!editar) return copia;
    const dia = f => String(f || '').slice(0, 10);
    // Duplicar deja el color en blanco (le toca uno libre); editar conserva el suyo.
    return { ...copia, nombre: base.nombre, color: base.color || null, fecha_inicio: dia(base.fecha_inicio), fecha_fin: dia(base.fecha_fin) };
}

export default {
    name: 'CobranzaCampanas',
    components: { CampanasDialogo, CampanasAudiencia, CampanasRevisionTabla, CampanasFijos, CampanasConmutador, CampanasCalificacion },
    props: {
        baseUrl:        { type: String, required: true },
        csrfToken:      { type: String, required: true },
        dashboardUrl:   { type: String, default: '/cobranza/dashboard' },
        puedeGestionar: { type: Boolean, default: false },
        puedeCortar:    { type: Boolean, default: false },
    },
    setup() {
        // Filtros, orden y página en la URL; la búsqueda en history.state (urlLista.js).
        // «nueva» se administra solo para quitarla: con ella se abre el alta desde otra pantalla (Reglas de desempeño).
        const tablaUrl = useTableUrlState({ parametros: [...PARAMETROS_CAMPANAS, 'nueva'] });
        return { esCalificacion, tablaUrl, darkMode, TIPOS, SEGMENTOS, CLASES, PERIODOS, REPETIR, NUMEROS, cargaCadaDia, filtrosDe, resumenAudiencia, resumenConmutador, nombresColor: NOMBRES_COLOR };
    },
    data() {
        const estadoUrl = this.tablaUrl.leer();
        const url = filtrosCampanasDeUrl(estadoUrl, { estados: Object.keys(ESTADOS), tipos: Object.keys(TIPOS), ordenes: ORDENES });
        return {
            abrirConMotivo: TIPOS[estadoUrl.url.nueva] ? estadoUrl.url.nueva : '',
            cargando:     true,
            errorCarga:   '',
            campanas:     [],
            total:        0,
            pagina:       url.pagina,
            ultimaPagina: 1,
            desde:        0,
            hasta:        0,
            porEstado:    {},
            kpis:         null,
            filtros:      { buscar: url.buscar, estado: url.estado, tipo: url.tipo, orden: url.orden, dir: url.dir, por_pagina: url.por_pagina },
            procesando:   null,
            exportando:   false,
            temporizadorBusqueda: null,
            temporizadorVivo:     null,
            dialogo:      { nueva: false, activar: false, detalle: false },

            // Alta / duplicar
            nueva:            nuevaCampana(VOZ_INICIAL),
            duplicandoDe:     '',
            // Editar (28-nov): { id, nombre, activada, campana } de la que se edita; null en alta y duplicar.
            edicion:          null,
            erroresNueva:     {},
            creando:          false,
            vozOpciones:      { ...VOZ_INICIAL },
            vozCargada:       false,
            // Conmutador (6-dic): grupos, extensiones y promociones para sus teclas.
            conmutadorDatos:  { datos: null, cargando: false, error: '' },
            // Qué suena en el reproductor de la voz: la nota, las opciones del conmutador o las promociones.
            muestraDe:        '',
            faltanDestinos:   false,
            generandoMuestra: false,
            reproduciendo:    false,
            errorMuestra:     '',
            avisoAutoplay:    false,
            urlMuestra:       null,

            // A quién se le llama: cuántos entran mientras se llena el alta, y la lista para revisar
            audNueva:  { resumen: null, cargando: false, error: '' },
            // La lista de una fija al editarla o duplicarla (llega aparte).
            fijosCarga: { cargando: false, error: '', id: null },
            activar:   activarVacio(),
            temporizadorAudNueva: null,
            temporizadorRevision: null,
            pedidoAudiencia:      0,
            pedidoFijos:          0,
            // Mientras se cambia el formulario completo (abrir, duplicar), los watchers se callan.
            reemplazando:         false,
            motivoAnterior:       'cobranza',

            // Detalle
            detalle: { campana: null, llamadas: [], estado: '', pagina: 1, ultima: 1, total: 0, porEstado: {}, cargando: false, error: '' },
        };
    },
    computed: {
        canalesDefecto() {
            return this.kpis?.canales || 10;
        },
        hayFiltros() {
            return !!(this.filtros.buscar.trim() || this.filtros.estado || this.filtros.tipo);
        },
        textoTotal() {
            if (this.cargando && !this.campanas.length) return '';
            return this.total === 1 ? '1 campaña' : `${this.n(this.total)} campañas`;
        },
        textoRango() {
            return `${this.n(this.desde)}–${this.n(this.hasta)} de ${this.n(this.total)}`;
        },
        notaContestadasHoy() {
            if (!this.kpis) return '';
            if (!this.kpis.marcadas_hoy) return 'todavía no se marca a nadie hoy';
            return `${this.kpis.contestadas_pct}% de ${this.n(this.kpis.marcadas_hoy)} marcadas`;
        },
        // Lo que se va a leer: con «solo los que deben», nota vacía = el mensaje de cobranza de siempre
        textoNota() {
            const nota = (this.nueva.notas || '').trim();
            return nota || (this.nueva.solo_deudores ? this.vozOpciones.plantilla : '');
        },
        textoSiguiente() {
            if (this.creando) return 'Guardando…';
            if (this.deCalificacion) return 'Guardar y activar';
            if (this.nueva.clase === 'fija') {
                const k = this.nueva.fijos.length;
                if (this.esperandoFijos) return 'Siguiente: revisar la lista';
                if (!k) return 'Agrega clientes a la lista';
                return `Siguiente: revisar ${this.n(k)} ${k === 1 ? 'cliente' : 'clientes'}`;
            }
            const r = this.audNueva.resumen;
            if (!r || this.audNueva.cargando || !this.nueva.audiencia.estados.length) return 'Siguiente: revisar la lista';
            if (!r.clientes_n) return this.nueva.periodo === 'dia' ? 'Nadie entra con estos filtros' : 'Siguiente: revisar (hoy nadie entra)';
            return `Siguiente: revisar ${this.n(r.clientes_n)} ${r.clientes_n === 1 ? 'cliente' : 'clientes'}`;
        },
        // Por qué no se guardó, para el pie del diálogo (9-dic): el primer aviso, tenga o no campo propio.
        avisoGuardar() {
            return primerMensaje(this.erroresNueva);
        },
        // Los campos sin aviso propio: que el 422 no quede mudo.
        otrosErrores() {
            const conAviso = ['nombre', 'notas', 'voz', 'voz_velocidad', 'voz_tono', 'fecha_inicio', 'fecha_fin', 'clientes_fijos',
                'calificacion.horas', 'calificacion.dias_sin_repetir', 'calificacion.segundos_minimos'];
            return Object.entries(this.erroresNueva)
                .filter(([campo]) => !conAviso.includes(campo) && !campo.startsWith('clientes_fijos.') && !campo.startsWith('conmutador.'))
                .map(([, e]) => (Array.isArray(e) ? e[0] : e));
        },
        erroresFijos() {
            const campo = Object.keys(this.erroresNueva).find(k => k === 'clientes_fijos' || k.startsWith('clientes_fijos.'));
            return campo ? this.primerError(campo) : '';
        },
        // Al editar o duplicar una fija, su lista llega aparte: mientras, guardar la borraría.
        esperandoFijos() {
            return this.nueva.clase === 'fija' && !this.deCalificacion && !this.edicionActivada && !!(this.fijosCarga.cargando || this.fijosCarga.error);
        },
        ayudaPeriodo() {
            const c = this.nueva;
            if (this.deCalificacion) {
                if (c.periodo === 'dia') return 'Solo ese día, en su horario. Para calificar siempre, elige «Diario».';
                return c.periodo === 'rango' ? 'En su horario, hasta el último día.' : 'Todos los días en su horario, sin fin. Para detenerla, ponla en pausa.';
            }
            const cadaDia = cargaCadaDia(c);
            if (c.periodo === 'dia') return 'Llama solo ese día, en su horario.';
            if (c.periodo === 'rango') {
                return (c.fecha_inicio ? '' : 'Sin «desde», empieza al activarla. ')
                    + (cadaDia ? (c.clase === 'fija' ? 'Cada día del rango se le llama a toda la lista.' : 'Cada día del rango arma la lista de ese día.')
                        : 'Termina al acabar la lista o al pasar el último día.');
            }
            if (!cadaDia) return 'Todos los días en su horario, hasta que a todos se les haya llamado.';
            return (c.clase === 'fija' ? 'Todos los días se le llama a toda la lista, sin fin.' : 'Todos los días arma la lista de ese día, sin fin.')
                + ' Para detenerla, ponla en pausa.';
        },
        notaEdicionActivada() {
            const c = this.edicion && this.edicion.campana;
            if (!c) return '';
            if (c.clase === 'fija') {
                return 'Ya se activó: la lista no cambia. Los cambios de mensaje, voz, fechas, horario y límites se aplican a las llamadas que faltan. Para llamar a otros clientes, duplícala.';
            }
            return 'Ya se activó: las condiciones no cambian. Cada día que llama se arma la lista con quien las cumpla ese día; los cambios de mensaje, voz, fechas, horario y límites cuentan desde ya. Para otras condiciones, duplícala.';
        },
        // Qué se está generando o sonando en el reproductor de la voz: 'nota', 'menu' o 'promociones'.
        generandoDe() {
            return this.generandoMuestra ? this.muestraDe : '';
        },
        sonandoDe() {
            return this.reproduciendo ? this.muestraDe : '';
        },
        velocidadEtiqueta() {
            return `${Number(this.nueva.voz_velocidad || 1).toFixed(2)}×`;
        },
        tituloNueva() {
            if (this.edicion) return `Editar «${this.edicion.nombre}»`;
            return this.duplicandoDe ? `Duplicar «${this.duplicandoDe}»` : 'Nueva campaña';
        },
        descripcionNueva() {
            if (this.deCalificacion && !(this.edicionActivada && this.edicion.campana.estado === 'activa')) {
                return 'El cliente que habló con Mostrador recibe una llamada y califica del 1 al 5 a quien lo atendió.';
            }
            if (this.edicionActivada) {
                return this.edicion.campana.estado === 'activa'
                    ? 'Está llamando: los cambios se aplican a las llamadas que faltan.'
                    : 'Está en pausa: los cambios se aplican a las llamadas que faltan al reanudarla.';
            }
            return 'El mensaje, a quién y cuándo. En el siguiente paso revisas la lista de clientes antes de llamar.';
        },
        // Activa o en pausa: sus llamadas ya están cargadas y «a quién se le llama» no cambia.
        edicionActivada() {
            return !!(this.edicion && this.edicion.activada);
        },
        audienciaFija() {
            const c = this.edicion && this.edicion.campana;
            return c ? this.aQuienTexto(c) : '';
        },
        activarFija() {
            return !!(this.activar.campana && this.activar.campana.clase === 'fija');
        },
        resumenActivar() {
            const a = this.activar;
            if (this.activarFija) return this.textoFija(this.activar.campana.fijos_n ?? a.clientes.length, a.soloDeudores, a.dias, a.filtros.no_deben);
            return resumenAudiencia(a.filtros, a.soloDeudores, a.dias);
        },
        // Una temporal de varios días, o cuyo día no es hoy, se activa aunque hoy nadie entre: la lista
        // se arma el día que llama.
        permiteListaVacia() {
            const c = this.activar.campana;
            return !!c && c.clase !== 'fija' && !(c.periodo === 'dia' && this.llamaHoy(c));
        },
        descripcionActivar() {
            const c = this.activar.campana;
            if (!c) return '';
            if (c.clase === 'fija') return 'La lista fija de la campaña. Todos empiezan marcados: quita a quien no quieras llamar.';
            return this.llamaHoy(c)
                ? 'Quien cumple hoy. Todos empiezan marcados: quita a quien no quieras llamar.'
                : 'Así se ve hoy la lista; el día que llama se vuelve a armar con quien cumpla ese día. A quien quites no se le llama.';
        },
        textoAlcance() {
            const k = this.aLlamar;
            const c = this.activar.campana;
            if (c && c.clase !== 'fija') return k === 1 ? 'cliente entra hoy' : 'clientes entran hoy';
            return k === 1 ? 'cliente recibirá la llamada' : 'clientes recibirán la llamada';
        },
        quitadosEnLista() {
            const q = this.activar.quitados;
            return this.activar.clientes.reduce((t, c) => t + (q[c.id] ? 1 : 0), 0);
        },
        aLlamar() {
            return this.activar.clientes.length - this.quitadosEnLista;
        },
        // Cuántas llamadas son (6-dic: con «los dos números», dos por cliente).
        numerosALlamarN() {
            const a = this.activar;
            return a.clientes.reduce((t, c) => t + (a.quitados[c.id] ? 0 : numerosALlamar(c.telefono, c.telefono2, a.numeros[c.id] || a.numero).length), 0);
        },
        // Sin «solo los que deben» se lee un texto igual para todos: la campaña tiene que traerlo y sin
        // {nombre}/{saldo}… (se leerían tal cual).
        sinMensajeFijo() {
            const c = this.activar.campana;
            if (!c || this.activar.soloDeudores) return false;
            const texto = String((c.voz ? c.notas : c.audio_mensaje) || '');
            return !texto.trim() || tieneVariables(texto);
        },
        notaConVariables() {
            return !this.deCalificacion && !this.nueva.solo_deudores && tieneVariables(this.nueva.notas);
        },
        deCalificacion() {
            return esCalificacion(this.nueva);
        },
        problemaCalificacion() {
            return this.deCalificacion ? problemaDelMensaje(this.nueva.notas) : '';
        },
        columnasDetalle() {
            const c = this.detalle.campana;
            return 5 + (c && c.solo_deudores ? 1 : 0) + (esCalificacion(c) ? 2 : 0);
        },
        puedeSiguiente() {
            if (this.creando || this.notaConVariables) return false;
            if (this.deCalificacion) return !this.problemaCalificacion;
            if (this.nueva.clase === 'fija') return this.nueva.fijos.length > 0 && !this.esperandoFijos;
            const r = this.audNueva.resumen;
            return this.nueva.audiencia.estados.length > 0
                && !(r && !this.audNueva.cargando && !r.clientes_n && this.nueva.periodo === 'dia');
        },
        puedeConfirmarActivacion() {
            const a = this.activar;
            // Lo elegido y la lista tienen que ir de acuerdo: se manda la deuda de la lista.
            return !!(a.campana && a.resumen && (this.activarFija || a.filtros.estados.length)
                && (this.aLlamar > 0 || this.permiteListaVacia) && a.soloDeudores === a.vistaDeudores
                && (!a.soloDeudores && !!a.filtros.no_deben) === a.vistaNoDeben
                && !a.cargando && !a.enviando && !a.errorLista && !this.sinMensajeFijo);
        },
        textoBotonActivar() {
            const a = this.activar;
            if (a.enviando) return 'Activando…';
            if (a.cargando || !a.resumen) return 'Llamar';
            if (!this.aLlamar) return this.permiteListaVacia ? 'Activar' : 'Nadie a quién llamar';
            const k = this.aLlamar === 1 ? '1 cliente' : `${this.n(this.aLlamar)} clientes`;
            if (a.campana.clase === 'fija') return `Llamar a ${k}`;
            return this.llamaHoy(a.campana) ? `Activar · hoy ${k}` : 'Activar';
        },
        segmentosLlamadas() {
            const pe = this.detalle.porEstado || {};
            const lista = [{ id: '', label: 'Todas', n: pe.todas || 0 }];
            for (const [id, info] of Object.entries(ESTADOS_LLAMADA)) {
                if (pe[id] || this.detalle.estado === id) lista.push({ id, label: this.nombreEstado(id, info.label), n: pe[id] || 0 });
            }
            return lista;
        },
    },
    watch: {
        'nueva.solo_deudores'(deben) {
            if (this.reemplazando) return;
            const plantilla = this.vozOpciones.plantilla;
            if (deben && !(this.nueva.notas || '').trim()) this.nueva.notas = plantilla;
            if (!deben && plantilla && this.nueva.notas === plantilla) this.nueva.notas = '';
            this.contarNueva();
        },
        'nueva.audiencia': { deep: true, handler() { if (!this.reemplazando) this.contarNueva(); } },
        'nueva.clase'() { if (!this.reemplazando) this.contarNueva(); },
        'nueva.dias_vencimiento'() { if (!this.reemplazando && (this.nueva.solo_deudores || this.nueva.audiencia.no_deben)) this.contarNueva(); },
        'activar.filtros': { deep: true, handler() { if (!this.reemplazando && this.dialogo.activar) this.cargarRevision(); } },
        'activar.soloDeudores'() { if (!this.reemplazando && this.dialogo.activar) this.cargarRevision(); },
        'activar.dias'() { if (!this.reemplazando && this.dialogo.activar && (this.activar.soloDeudores || this.activar.filtros.no_deben)) this.cargarRevision(); },
        'dialogo.nueva'(abierto) {
            if (!abierto) this.detenerMuestra();
        },
    },
    mounted() {
        this.recargarTodo();
        if (this.abrirConMotivo && this.puedeGestionar) {
            this.abrirNueva().then(() => {
                this.nueva.tipo = this.abrirConMotivo;
                this.alCambiarMotivo();
            });
        }
        // Con campañas activas, el avance se actualiza solo (sin parpadeos ni perder la página).
        this.temporizadorVivo = setInterval(() => {
            if (document.visibilityState !== 'visible' || this.cargando) return;
            if (this.kpis && (this.kpis.campanas_activas > 0 || this.kpis.en_curso > 0)) {
                this.cargarKpis();
                this.recargar(this.pagina, true);
                if (this.dialogo.detalle && this.detalle.campana) this.cargarLlamadas(this.detalle.pagina, true);
            }
        }, 20000);
    },
    beforeUnmount() {
        this.detenerMuestra();
        clearInterval(this.temporizadorVivo);
        clearTimeout(this.temporizadorBusqueda);
        clearTimeout(this.temporizadorAudNueva);
        clearTimeout(this.temporizadorRevision);
    },
    methods: {
        // ── Formato ─────────────────────────────────────────────────────────────
        n(x) {
            return Number(x || 0).toLocaleString('es-MX');
        },
        dinero(x) {
            return Number(x || 0).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' });
        },
        telefono(t) {
            const d = String(t || '').replace(/\D/g, '');
            return d.length === 10 ? `${d.slice(0, 2)} ${d.slice(2, 6)} ${d.slice(6)}` : (t || '—');
        },
        fechaCorta(d) {
            if (!d) return '';
            const [y, m, dia] = String(d).slice(0, 10).split('-').map(Number);
            return new Date(y, m - 1, dia).toLocaleDateString('es-MX', { day: 'numeric', month: 'short' });
        },
        fechaHora(d) {
            if (!d) return '—';
            return new Date(String(d).replace(' ', 'T')).toLocaleString('es-MX', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
        },
        horario(c) {
            return `${String(c.hora_inicio || '09:00').slice(0, 5)}–${String(c.hora_fin || '20:00').slice(0, 5)}`;
        },
        periodo(c) {
            const i = this.fechaCorta(c.fecha_inicio);
            const f = this.fechaCorta(c.fecha_fin);
            if (c.periodo === 'dia') return i ? `solo el ${i}` : 'un día, sin elegir';
            if (c.periodo === 'diario') return i ? `diario desde el ${i}` : 'diario';
            if (i && f) return `${i} – ${f}`;
            if (f) return `hasta el ${f}`;
            return i ? `desde el ${i} · falta el «hasta»` : 'falta el «hasta»';
        },
        // ¿Hoy es día de llamar? (lo mismo que CobranzaCampana::diaDeLlamada, sin la hora)
        llamaHoy(c) {
            const hoy = hoyLocal();
            const ini = String(c.fecha_inicio || '').slice(0, 10);
            let fin = String(c.fecha_fin || '').slice(0, 10);
            if (c.periodo === 'diario') fin = '';
            if (c.periodo === 'dia') fin = ini || fin;
            return !(ini && hoy < ini) && !(fin && hoy > fin);
        },
        claseInfo(clase) { return CLASES[clase] || CLASES.temporal; },
        notaPromedio(x) { return Number(x || 0).toLocaleString('es-MX', { maximumFractionDigits: 1 }); },
        claseCorta(c) {
            if (esCalificacion(c)) return `a las ${horasTexto(c, true)}`;
            return c.clase === 'fija' ? `Fija · ${this.n(c.fijos_n)}` : 'Temporal';
        },
        // «Fija · 12 clientes · una vez a cada uno»
        claseTexto(c) {
            if (esCalificacion(c)) return textoCalificacion(c);
            if (c.clase !== 'fija') return 'Temporal: cada día que llama arma la lista con quien cumpla ese día';
            const partes = ['Fija'];
            if (c.fijos_n != null) partes.push(`${this.n(c.fijos_n)} ${+c.fijos_n === 1 ? 'cliente' : 'clientes'}`);
            if (c.periodo !== 'dia') partes.push(c.repetir === 'cada_dia' ? 'toda la lista cada día' : 'una vez a cada uno');
            return partes.join(' · ');
        },
        textoFija(k, soloDeudores, dias, noDeben = false) {
            const partes = [k != null ? `Lista fija de ${this.n(k)} ${+k === 1 ? 'cliente' : 'clientes'}` : 'Lista fija'];
            const deuda = textoDeuda(soloDeudores, noDeben, dias);
            if (deuda) partes.push(deuda);
            return partes.join(' · ');
        },
        aQuienTexto(c) {
            if (esCalificacion(c)) return 'Los clientes que hablaron con Mostrador';
            let t = c.clase === 'fija' ? this.textoFija(c.fijos_n, !!c.solo_deudores, c.dias_vencimiento, filtrosDe(c).no_deben)
                : resumenAudiencia(filtrosDe(c), !!c.solo_deudores, c.dias_vencimiento);
            const q = c.audiencia && c.audiencia.quitados_n;
            if (q) t += ` · ${this.n(q)} ${q === 1 ? 'quitado' : 'quitados'} de la lista`;
            return t;
        },
        vozTexto(c) {
            const voz = this.vozOpciones.voces.find(v => v.id === c.voz)?.etiqueta?.split(' (')[0] || (c.voz ? c.voz[0].toUpperCase() + c.voz.slice(1) : 'La de siempre');
            const tono = this.vozOpciones.tonos.find(t => t.id === c.voz_tono)?.etiqueta;
            const vel = c.voz_velocidad != null ? `${Number(c.voz_velocidad).toFixed(2)}×` : '';
            return [voz, vel, tono].filter(Boolean).join(' · ');
        },
        tipoInfo(t) { return TIPOS[t] || TIPOS.cobranza; },
        estadoInfo(e) { return ESTADOS[e] || { label: e, icono: 'fa-circle' }; },
        estadoLlamada(e) { return ESTADOS_LLAMADA[e] || { label: e, icono: 'fa-circle' }; },
        // En las de calificación, «excluida» es una encuesta que ya no se hizo, no un cliente sin teléfono.
        nombreEstado(estado, nombre) {
            return estado === 'excluida' && esCalificacion(this.detalle.campana) ? 'Ya no se hizo' : nombre;
        },
        estadoDeLlamada(l) { return this.nombreEstado(l.estado, this.estadoLlamada(l.estado).label); },
        hechas(c) {
            return Math.max(0, (+c.total_llamadas || 0) - (+c.pendientes || 0) - (+c.marcando || 0));
        },
        pctAvance(c) {
            const t = +c.total_llamadas || 0;
            return t ? Math.round(this.hechas(c) * 100 / t) : 0;
        },
        pctContestadas(c) {
            const h = this.hechas(c);
            return h ? `${Math.round((+c.contestadas || 0) * 100 / h)}%` : '';
        },
        notaAvance(c) {
            if (+c.marcando > 0) return `${this.n(c.marcando)} marcando ahora`;
            if (+c.pendientes > 0) return `${this.n(c.pendientes)} por marcar`;
            if (esCalificacion(c) && c.estado !== 'borrador') return c.estado === 'activa' ? 'Espera la siguiente llamada a Mostrador' : 'Sin llamadas por hacer';
            const diaria = this.soloHoy(c);
            if (+c.total_llamadas > 0) return diaria ? 'Lo de hoy, terminado' : 'Lista terminada';
            if (diaria) {
                // La lista del día se arma cuando abre su horario.
                if (!this.llamaHoy(c)) return 'Hoy no le toca llamar';
                const inicio = String(c.hora_inicio || '09:00').slice(0, 5);
                const ahora = new Date().toTimeString().slice(0, 5);
                return ahora < inicio ? `La lista de hoy se arma a las ${inicio}` : 'Hoy nadie entra';
            }
            return c.estado === 'borrador' ? 'Sin activar' : 'Sin llamadas';
        },
        // La lista y el avance de una activa que carga cada día son los de hoy (CampanaController::data).
        soloHoy(c) {
            return cargaCadaDia(c) && c.estado === 'activa';
        },

        // ── Permisos y acciones ─────────────────────────────────────────────────
        puedeLanzarTipo(tipo) {
            return tipo === 'corte' ? this.puedeCortar : this.puedeGestionar;
        },
        accion(c) {
            if (c.estado === 'borrador' && this.puedeLanzarTipo(c.tipo)) return { tipo: 'activar', label: 'Activar…', icono: 'fa-play' };
            if (c.estado === 'activa' && this.puedeGestionar) return { tipo: 'pausar', label: 'Pausar', icono: 'fa-pause' };
            if (c.estado === 'pausada' && this.puedeLanzarTipo(c.tipo)) return { tipo: 'reanudar', label: 'Reanudar', icono: 'fa-play' };
            return null;
        },
        ejecutar(c) {
            const a = this.accion(c);
            if (!a) return;
            if (a.tipo === 'activar') esCalificacion(c) ? this.activarCalificacion(c) : this.abrirActivar(c);
            if (a.tipo === 'pausar') this.cambiarEstado(c, 'pausar');
            if (a.tipo === 'reanudar') this.cambiarEstado(c, 'reanudar');
        },
        // El texto del servidor solo si es nuestro; un 500 de Laravel diría «Server Error».
        errorDe(e, porOmision) {
            const r = e?.response;
            return r?.data?.error || (r && r.status < 500 ? r.data?.message : '') || porOmision;
        },

        // ── Lista ───────────────────────────────────────────────────────────────
        recargarTodo() {
            this.cargarKpis();
            this.recargar(this.pagina);
            if (!this.vozCargada) this.cargarVoz();
        },
        async recargar(pagina = 1, silencioso = false) {
            this.pagina = pagina;
            if (!silencioso) this.cargando = true;
            this.recordarEnUrl();
            try {
                const { data } = await axios.get(`${this.baseUrl}/campanas/data`, { params: { ...this.paramsLista(), page: pagina } });
                this.campanas     = data.data;
                this.total        = data.total;
                this.ultimaPagina = data.last_page || 1;
                this.desde        = data.from || 0;
                this.hasta        = data.to || 0;
                this.porEstado    = data.por_estado || {};
                this.errorCarga   = '';
                if (pagina > this.ultimaPagina) this.recargar(this.ultimaPagina, silencioso);
            } catch (e) {
                if (!silencioso) this.errorCarga = this.errorDe(e, 'No se pudo cargar la lista de campañas.');
            } finally {
                this.cargando = false;
            }
        },
        paramsLista() {
            const f = this.filtros;
            const p = { orden: f.orden, dir: f.dir, por_pagina: f.por_pagina };
            if (f.buscar.trim()) p.buscar = f.buscar.trim();
            if (f.estado) p.estado = f.estado;
            if (f.tipo) p.tipo = f.tipo;
            return p;
        },
        async cargarKpis() {
            try {
                const { data } = await axios.get(`${this.baseUrl}/campanas/kpis`);
                this.kpis = data;
            } catch (e) {
                this.kpis = this.kpis || null;
            }
        },
        // F5 o un enlace compartido abren la misma vista.
        recordarEnUrl() {
            const { url, privado } = urlDeFiltrosCampanas(this.filtros, this.pagina);
            this.tablaUrl.guardar(url, privado);
        },
        buscarLuego() {
            clearTimeout(this.temporizadorBusqueda);
            this.temporizadorBusqueda = setTimeout(() => this.recargar(1), 350);
        },
        filtrarEstado(estado) {
            this.filtros.estado = estado;
            this.recargar(1);
        },
        quitarFiltros() {
            this.filtros.buscar = '';
            this.filtros.estado = '';
            this.filtros.tipo = '';
            this.recargar(1);
        },
        ordenar(campo) {
            if (this.filtros.orden === campo) {
                this.filtros.dir = this.filtros.dir === 'asc' ? 'desc' : 'asc';
            } else {
                this.filtros.orden = campo;
                this.filtros.dir = campo === 'nombre' || campo === 'estado' ? 'asc' : 'desc';
            }
            this.recargar(1);
        },
        ariaOrden(campo) {
            if (this.filtros.orden !== campo) return 'none';
            return this.filtros.dir === 'asc' ? 'ascending' : 'descending';
        },
        iconoOrden(campo) {
            if (this.filtros.orden !== campo) return 'fa-sort cp-orden-icono';
            return this.filtros.dir === 'asc' ? 'fa-sort-up' : 'fa-sort-down';
        },
        async exportar() {
            this.exportando = true;
            try {
                const { data } = await axios.get(`${this.baseUrl}/campanas/data`, { params: { ...this.paramsLista(), todo: 1 } });
                const filas = data.data.map(c => ({
                    'Campaña': c.nombre,
                    'Motivo': this.tipoInfo(c.tipo).label,
                    'Tipo de campaña': this.claseTexto(c),
                    'Periodo': (PERIODOS[c.periodo] || {}).label || '',
                    'A quién': esCalificacion(c) ? this.aQuienTexto(c) : c.clase === 'fija' ? this.textoFija(c.fijos_n, c.solo_deudores, c.dias_vencimiento, filtrosDe(c).no_deben)
                        : (c.audiencia ? resumenAudiencia(filtrosDe(c), c.solo_deudores, c.dias_vencimiento) : ''),
                    'Quitados de la lista': c.audiencia ? (c.audiencia.quitados_n || 0) : '',
                    'Estado': this.estadoInfo(c.estado).label,
                    'Horario': this.horario(c),
                    'Desde': c.fecha_inicio ? String(c.fecha_inicio).slice(0, 10) : '',
                    'Hasta': c.fecha_fin ? String(c.fecha_fin).slice(0, 10) : '',
                    'Llamadas': +c.total_llamadas || 0,
                    'Llamadas de': this.soloHoy(c) ? 'hoy' : 'toda la campaña',
                    'Hechas': this.hechas(c),
                    'Contestadas': +c.contestadas || 0,
                    '% contestadas': this.hechas(c) ? Math.round((+c.contestadas || 0) * 100 / this.hechas(c)) : null,
                    'No contestó': +c.no_contesto || 0,
                    'Ocupado': +c.ocupado || 0,
                    'Fallidas': +c.fallidas || 0,
                    'Ya pagaron': +c.pagadas || 0,
                    'Calificaron': c.calificaciones ? c.calificaciones.n : '',
                    'Promedio (1 a 5)': c.calificaciones && c.calificaciones.promedio != null ? c.calificaciones.promedio : '',
                    'Sin teléfono': +c.excluidas || 0,
                    'Por marcar': +c.pendientes || 0,
                    'Creada': String(c.created_at || '').slice(0, 10),
                    'Mensaje': c.notas || '',
                }));
                const XLSX = await cargarExcel();
                const hoja = XLSX.utils.json_to_sheet(filas);
                const libro = XLSX.utils.book_new();
                XLSX.utils.book_append_sheet(libro, hoja, 'Campañas');
                XLSX.writeFile(libro, `Campañas ${hoyLocal()}.xlsx`);
            } catch (e) {
                message(this.errorDe(e, 'No se pudo exportar la lista.'), 'error');
            } finally {
                this.exportando = false;
            }
        },
        async cambiarEstado(c, que) {
            this.procesando = c.id;
            try {
                await axios.post(`${this.baseUrl}/campanas/${c.id}/${que}`, {}, { headers: { 'X-CSRF-TOKEN': this.csrfToken } });
                message({
                    pausar:   `«${c.nombre}» quedó en pausa: no se marca a nadie más hasta que la reanudes.`,
                    reanudar: `«${c.nombre}» sigue marcando.`,
                    activar:  `«${c.nombre}» está activa: la primera llamada sale ${horasTexto(c)} después de la siguiente que conteste Mostrador.`,
                }[que]);
                await Promise.all([this.recargar(this.pagina, true), this.cargarKpis()]);
                this.refrescarDetalle(c.id);
            } catch (e) {
                message(this.errorDe(e, { pausar: 'No se pudo pausar la campaña.', activar: 'No se pudo activar la campaña.' }[que] || 'No se pudo reanudar la campaña.'), 'error');
            } finally {
                this.procesando = null;
            }
        },
        async eliminar(c) {
            const r = await Swal.fire({
                icon: 'warning',
                titleText: `¿Eliminar «${c.nombre}»?`, // texto, no HTML: el nombre lo escribe un usuario (11-dic, auditoría)
                // Toda campaña que no está llamando se puede eliminar (4-dic, pedido de Irving).
                text: c.estado === 'borrador'
                    ? 'Es un borrador: todavía no tiene llamadas. No se puede deshacer.'
                    : 'Sale de la lista de campañas y del Dashboard. Sus llamadas se quedan guardadas y las grabaciones siguen en VoIP. No se puede deshacer.',
                showCancelButton: true,
                confirmButtonText: 'Eliminar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#b42318',
                reverseButtons: true,
                focusCancel: true,
            });
            if (!r.isConfirmed) return;
            try {
                await axios.delete(`${this.baseUrl}/campanas/${c.id}`, { headers: { 'X-CSRF-TOKEN': this.csrfToken } });
                message(`«${c.nombre}» se eliminó.`);
                await Promise.all([this.recargar(this.pagina, true), this.cargarKpis()]);
            } catch (e) {
                message(this.errorDe(e, 'No se pudo eliminar la campaña.'), 'error');
            }
        },

        // ── Alta / duplicar ─────────────────────────────────────────────────────
        async abrirNueva(base = null, editar = false) {
            if (!this.vozCargada) await this.cargarVoz();
            this.cargarConmutador();
            this.faltanDestinos  = false;
            this.nueva           = nuevaCampana(this.vozOpciones, base, editar);
            this.motivoAnterior  = this.nueva.tipo;
            this.callarWatchers();
            this.edicion         = editar ? { id: base.id, nombre: base.nombre, activada: base.estado !== 'borrador', campana: base } : null;
            this.duplicandoDe    = base && !editar ? base.nombre : '';
            this.erroresNueva    = {};
            this.errorMuestra    = '';
            if (!this.vozOpciones.voces.some(v => v.id === this.nueva.voz)) this.nueva.voz = this.vozOpciones.voz;
            if (!this.vozOpciones.soporta_tono) this.nueva.voz_tono = '';
            this.audNueva = { resumen: null, cargando: false, error: '' };
            // La lista de una fija llega aparte (ya activada no hace falta: no cambia).
            ++this.pedidoFijos;
            this.fijosCarga = { cargando: false, error: '', id: null };
            if (base && base.clase === 'fija' && !esCalificacion(base) && !(editar && base.estado !== 'borrador')) this.cargarFijos(base.id);
            this.dialogo.nueva = true;
            this.contarNueva(true);
        },
        async cargarFijos(id) {
            const pedido = ++this.pedidoFijos;
            this.fijosCarga = { cargando: true, error: '', id };
            try {
                const { data } = await axios.get(`${this.baseUrl}/campanas/${id}/fijos`);
                if (pedido !== this.pedidoFijos) return;
                this.nueva.fijos = data.clientes || [];
                this.fijosCarga.cargando = false;
            } catch (e) {
                if (pedido === this.pedidoFijos) {
                    this.fijosCarga.error = this.errorDe(e, 'No se pudo cargar la lista de clientes.');
                    this.fijosCarga.cargando = false;
                }
            }
        },
        // Editar (28-nov): en borrador todo; activa o en pausa, sin cambiar a quién se le llama.
        // Una terminada no se edita (se duplica); una de corte ya activada pide su permiso.
        puedeEditar(c) {
            if (!this.puedeGestionar || c.estado === 'completada') return false;
            return c.estado === 'borrador' || this.puedeLanzarTipo(c.tipo);
        },
        abrirEditar(c) {
            if (this.puedeEditar(c)) this.abrirNueva(c, true);
        },
        // El panel de llamadas va encima del alta: se cierra antes de abrir la edición.
        editarDesdeDetalle() {
            const c = this.detalle.campana;
            this.dialogo.detalle = false;
            this.abrirEditar(c);
        },
        enviarNueva() {
            if (this.edicionActivada) {
                if (!this.creando && !this.notaConVariables && !this.problemaCalificacion) this.guardarCampana(false);
            } else if (this.puedeSiguiente) {
                this.guardarCampana(true);
            }
        },
        cerrarNueva() {
            this.dialogo.nueva = false;
        },
        async cargarVoz() {
            try {
                const { data } = await axios.get(`${this.baseUrl}/campanas/voz`);
                this.vozOpciones = { ...VOZ_INICIAL, ...data };
            } catch (e) {
                this.vozOpciones = { ...VOZ_INICIAL, motivo: this.puedeGestionar ? 'No se pudieron cargar las voces.' : '' };
            }
            this.vozCargada = true;
        },
        // Grupos, extensiones y promociones para el conmutador (una vez; «Reintentar» si falló).
        async cargarConmutador(otraVez = false) {
            const d = this.conmutadorDatos;
            if (d.cargando || (d.datos && !otraVez)) return;
            d.cargando = true;
            d.error = '';
            try {
                const { data } = await axios.get(`${this.baseUrl}/campanas/conmutador`);
                d.datos = data;
            } catch (e) {
                d.error = this.errorDe(e, 'No se pudieron cargar los grupos y extensiones de VoIP.');
            } finally {
                d.cargando = false;
            }
        },
        primerError(campo) {
            const e = this.erroresNueva[campo];
            return Array.isArray(e) ? e[0] : (e || '');
        },
        // Cobranza propone «solo los que deben»; otro motivo que venía de cobranza, a todos. Va en el
        // @change del select (lo que hace la persona), no en un watcher: al duplicar, un watcher
        // reaccionaba al cambio de formulario y le quitaba la casilla a la copia.
        alCambiarMotivo() {
            const t = this.nueva.tipo;
            // Calificación (25-dic): propone su mensaje y todos los días; al salir de ella se quitan si nadie los cambió.
            const plantilla = this.vozOpciones.plantilla_calificacion;
            if (t === 'calificacion') {
                if (!(this.nueva.notas || '').trim() || this.nueva.notas === this.vozOpciones.plantilla) this.nueva.notas = plantilla;
                if (this.nueva.periodo === 'dia') this.nueva.periodo = 'diario';
                this.nueva.solo_deudores = false;
            } else if (this.motivoAnterior === 'calificacion') {
                if (this.nueva.notas === plantilla) this.nueva.notas = '';
                if (this.nueva.periodo === 'diario') this.nueva.periodo = 'dia';
            }
            if (t === 'cobranza') {
                this.nueva.solo_deudores = true;
                this.nueva.audiencia.no_deben = false;
            } else if (this.motivoAnterior === 'cobranza') this.nueva.solo_deudores = false;
            const cambioLista = (this.motivoAnterior === 'calificacion') !== (t === 'calificacion');
            this.motivoAnterior = t;
            if (cambioLista) this.contarNueva(true);
        },
        // Alta y editar: con continuar (borrador que se puede lanzar) sigue a revisar la lista.
        async guardarCampana(continuar) {
            if (this.creando || this.esperandoFijos) return;
            // Una tecla que pasa la llamada necesita a dónde: se marca en la opción y no se manda.
            // La de calificación no lleva conmutador (sus teclas son la nota): lo que hubiera quedado del motivo anterior no cuenta.
            const opcionesConm = (!this.deCalificacion && this.nueva.conmutador && this.nueva.conmutador.opciones) || [];
            if (opcionesConm.some(o => (o.accion === 'grupo' || o.accion === 'extension') && !o.destino)) {
                this.faltanDestinos = true;
                this.erroresNueva = { general: ['Elige a qué grupo o extensión pasa cada tecla del conmutador.'] };
                this.irAlError();
                return;
            }
            this.creando      = true;
            this.erroresNueva = {};
            const edicion = this.edicion;
            const datos   = { ...this.nueva, voz_tono: this.nueva.voz_tono || null };
            datos.calificacion = this.deCalificacion ? copiaCalificacion(this.nueva.calificacion) : null;
            // Las fechas según el periodo; la lista fija viaja como números de cliente.
            delete datos.fijos;
            // El conmutador sin las llaves de la lista; sin opciones, null (se quita).
            datos.conmutador = opcionesConm.length ? {
                opciones: opcionesConm.map(o => ({ tecla: o.tecla, accion: o.accion, destino: o.destino || null, frase: (o.frase || '').trim() })),
                promociones: (this.nueva.conmutador.promociones || '').trim(),
            } : null;
            if (datos.periodo === 'dia') datos.fecha_fin = datos.fecha_inicio;
            if (datos.periodo === 'diario') datos.fecha_fin = null;
            datos.fecha_inicio = datos.fecha_inicio || null;
            datos.fecha_fin = datos.fecha_fin || null;
            const fijosN = this.nueva.fijos.length;
            if (!this.edicionActivada) datos.clientes_fijos = this.nueva.clase === 'fija' && !this.deCalificacion ? this.nueva.fijos.map(c => c.id) : [];
            const config  = { headers: { 'X-CSRF-TOKEN': this.csrfToken } };
            try {
                const { data } = edicion
                    ? await axios.put(`${this.baseUrl}/campanas/${edicion.id}`, datos, config)
                    : await axios.post(`${this.baseUrl}/campanas`, datos, config);
                this.dialogo.nueva = false;
                this.recargar(edicion ? this.pagina : 1, true);
                this.cargarKpis();
                if (continuar && data.estado === 'borrador' && esCalificacion(data)) {
                    this.activarCalificacion(data);
                } else if (continuar && data.estado === 'borrador' && this.puedeLanzarTipo(data.tipo)) {
                    if (data.clase === 'fija') data.fijos_n = fijosN;
                    this.abrirActivar(data);
                } else if (edicion && edicion.activada) {
                    message(`Cambios guardados en «${data.nombre}»: se aplican a las llamadas que faltan.`);
                } else if (edicion) {
                    message(`Cambios guardados en «${data.nombre}».`);
                } else {
                    message(`«${data.nombre}» quedó como borrador. Actívala cuando esté lista.`);
                }
            } catch (e) {
                if (e.response?.status === 422 && e.response.data?.errors) {
                    this.erroresNueva = e.response.data.errors;
                } else {
                    // Que no se quede callado: sin esto, un error del servidor no decía nada.
                    this.erroresNueva = { general: [this.errorDe(e, edicion ? 'No se pudieron guardar los cambios. Intenta de nuevo.' : 'No se pudo crear la campaña. Intenta de nuevo.')] };
                }
                this.irAlError();
            } finally {
                this.creando = false;
            }
        },
        // 9-dic (Irving: «nada de lo que modifico se guarda»): un borrador de antes del 4-dic pedía «Hasta el
        // día» y el aviso quedaba fuera de la vista. Ahora la pantalla lleva al primer campo en rojo.
        irAlError() {
            this.$nextTick(() => {
                const reducido = typeof window !== 'undefined' && window.matchMedia
                    && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                llevarAlError(this.$refs.formNueva, { suave: !reducido });
            });
        },
        // La nota o (6-dic) lo que dice el conmutador: sus opciones o las promociones. Un solo reproductor.
        async escucharNota(texto = null, que = 'nota') {
            this.detenerMuestra();
            this.errorMuestra     = '';
            this.avisoAutoplay    = false;
            this.generandoMuestra = true;
            this.muestraDe        = que;
            const esNota = que === 'nota';
            // Generar la voz tarda unos segundos y, para entonces, Safari, Firefox o Chrome con el
            // sonido bloqueado ya no lo cuentan como parte del clic y no dejan reproducir. Se le da
            // play al reproductor aquí, todavía dentro del clic (con un silencio), y luego se le cambia
            // el audio: el navegador ya lo dio por permitido.
            const audio = this.$refs.muestra;
            if (audio) {
                audio.src = SILENCIO;
                audio.play().catch(() => {});
            }
            try {
                const { data } = await axios.post(`${this.baseUrl}/campanas/escuchar`, {
                    notas:         esNota ? this.textoNota : texto,
                    solo_deudores: esNota ? this.nueva.solo_deudores : false,
                    tipo:          esNota && this.deCalificacion ? 'calificacion' : null,
                    fecha_fin:     esNota ? (this.nueva.fecha_fin || null) : null,
                    voz:           this.nueva.voz,
                    voz_velocidad: this.nueva.voz_velocidad,
                    voz_tono:      this.nueva.voz_tono || null,
                }, { headers: { 'X-CSRF-TOKEN': this.csrfToken }, responseType: 'blob' });
                if (!(data instanceof Blob) || !data.size) throw new Error('sin audio');
                this.urlMuestra = URL.createObjectURL(data);
                if (!audio) return;
                audio.src = this.urlMuestra;
                try {
                    await audio.play();
                } catch (e) {
                    // Bloqueado aun así: queda el reproductor a la vista para darle play a mano.
                    if (e && e.name === 'NotAllowedError') this.avisoAutoplay = true;
                    else throw e;
                }
            } catch (e) {
                this.detenerMuestra();
                this.errorMuestra = await this.errorDeMuestra(e);
            } finally {
                this.generandoMuestra = false;
            }
        },
        detenerMuestra() {
            const audio = this.$refs.muestra;
            if (audio) {
                audio.pause();
                audio.removeAttribute('src');
                audio.load();
            }
            if (this.urlMuestra) {
                URL.revokeObjectURL(this.urlMuestra);
                this.urlMuestra = null;
            }
            this.reproduciendo = false;
            this.avisoAutoplay = false;
        },
        // La respuesta de error llega como Blob (se pidió audio); se lee el JSON de adentro
        async errorDeMuestra(e) {
            if (e.response?.status === 429) return 'Muchas pruebas seguidas: espera un minuto y vuelve a escuchar.';
            if (!e.response) return 'El navegador no pudo reproducir la voz. Revisa que el sonido de esta página no esté bloqueado e inténtalo otra vez.';
            try {
                const json = JSON.parse(await e.response.data.text());
                const primero = json.errors ? Object.values(json.errors)[0] : null;
                return json.error || (Array.isArray(primero) ? primero[0] : '') || json.message || 'No se pudo generar la voz.';
            } catch (_) {
                return 'No se pudo reproducir la voz.';
            }
        },

        // Se llama justo DESPUÉS de cambiar el objeto: así el nextTick queda detrás de la pasada que
        // corre los watchers (antes de cambiarlo, el nextTick se adelantaría a esa pasada).
        callarWatchers() {
            this.reemplazando = true;
            this.$nextTick(() => { this.reemplazando = false; });
        },

        // ── A quién se le llama ─────────────────────────────────────────────────
        // Filtros sueltos en la URL: axios 0.x no anida objetos en los parámetros de un GET.
        paramsAudiencia(filtros, soloDeudores, dias, extra = {}) {
            const p = { 'estados[]': filtros.estados, solo_deudores: soloDeudores ? 1 : 0, ...extra };
            const noDeben = !soloDeudores && !!filtros.no_deben;
            if (noDeben) p.no_deben = 1;
            if (filtros.distrito) p.distrito = filtros.distrito;
            if (filtros.zona) p.zona = filtros.zona;
            if (filtros.caja) p.caja = filtros.caja;
            if (soloDeudores || noDeben) p.dias_vencimiento = Number(dias) || 0;
            return p;
        },
        // Lo que conviene saber de la lista, además del número.
        notasAudiencia(r, filtros) {
            const notas = [];
            if (r.sin_telefono) {
                notas.push(`${this.n(r.sin_telefono)} ${r.sin_telefono === 1 ? 'no tiene' : 'no tienen'} ningún teléfono de 10 dígitos en su ficha: no se les llama.`);
            }
            if ((filtros.distrito || filtros.zona) && r.sin_caja) {
                notas.push(`${this.n(r.sin_caja)} ${r.sin_caja === 1 ? 'cliente' : 'clientes'} de estos estados no ${r.sin_caja === 1 ? 'tiene' : 'tienen'} caja en la nomenclatura nueva: al filtrar por distrito no aparecen.`);
            }
            return notas;
        },
        // Cuántos entran mientras se llena el alta (sin la lista: solo números).
        contarNueva(ya = false) {
            clearTimeout(this.temporizadorAudNueva);
            if (!this.dialogo.nueva || this.edicionActivada) return;
            const c = this.nueva;
            if (c.clase === 'fija' || esCalificacion(c)) {   // sin lista por condiciones: nada que contar
                ++this.pedidoAudiencia;
                this.audNueva.cargando = false;
                return;
            }
            if (!c.audiencia.estados.length) {
                this.audNueva.cargando = false;
                return;
            }
            this.audNueva.cargando = true;
            const pedido = ++this.pedidoAudiencia;
            this.temporizadorAudNueva = setTimeout(async () => {
                try {
                    const { data } = await axios.get(`${this.baseUrl}/campanas/audiencia`, {
                        params: this.paramsAudiencia(c.audiencia, c.solo_deudores, c.dias_vencimiento),
                    });
                    if (pedido !== this.pedidoAudiencia) return;   // ya se pidió otra cosa
                    this.audNueva.resumen = data;
                    this.audNueva.error = '';
                } catch (e) {
                    if (pedido === this.pedidoAudiencia) this.audNueva.error = this.errorDe(e, 'No se pudo contar a cuántos clientes se les llamaría.');
                } finally {
                    if (pedido === this.pedidoAudiencia) this.audNueva.cargando = false;
                }
            }, ya ? 0 : 250);
        },

        // ── Revisar y llamar ────────────────────────────────────────────────────
        // Calificación de atención (25-dic): no hay lista que revisar. Se confirma porque desde ese momento les llama
        // sola a los clientes, sin que nadie más lo apruebe.
        async activarCalificacion(c) {
            const r = await Swal.fire({
                title: '¿Activar la campaña?',
                text: `Desde ahora, a cada cliente que hable con Mostrador se le llamará ${horasTexto(c)} después, de ${this.horario(c).replace('–', ' a ')}. Por las llamadas de antes no se le llama a nadie.`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Activar',
                cancelButtonText: 'Dejar en borrador',
                confirmButtonColor: '#246bc0',
                reverseButtons: true,
            });
            if (r.isConfirmed) this.cambiarEstado(c, 'activar');
        },
        abrirActivar(c) {
            this.activar = activarVacio(c);
            if (c && c.conmutador) this.cargarConmutador();   // los nombres de grupos y extensiones de la ficha
            this.callarWatchers();
            this.dialogo.activar = true;
            this.cargarRevision(true);
        },
        cargarRevision(ya = false) {
            clearTimeout(this.temporizadorRevision);
            const a = this.activar;
            if (!a.campana) return;
            a.errorLista = '';
            a.error = '';
            if (a.campana.clase !== 'fija' && !a.filtros.estados.length) {
                ++this.pedidoAudiencia;   // lo que venía en camino ya no cuenta
                a.clientes = [];
                a.cargando = false;
                return;
            }
            a.cargando = true;
            const pedido = ++this.pedidoAudiencia;
            const deudores = a.soloDeudores;
            const noDeben = !deudores && !!a.filtros.no_deben;
            this.temporizadorRevision = setTimeout(async () => {
                try {
                    const { data } = await axios.get(`${this.baseUrl}/campanas/audiencia`, {
                        params: this.paramsAudiencia(a.filtros, deudores, a.dias, { campana: a.campana.id, lista: 1 }),
                    });
                    if (pedido !== this.pedidoAudiencia || this.activar !== a) return;
                    // Con distrito o zona, ordenados por zona, caja y salida; sin lugar, por nombre.
                    const porCaja = !!(a.filtros.distrito || a.filtros.zona);
                    data.clientes.sort((x, y) => (porCaja ? ORDEN_NOMBRES.compare(x.nomenclatura || '~', y.nomenclatura || '~') : 0)
                        || ORDEN_NOMBRES.compare(x.nombre, y.nombre));
                    a.clientes = Object.freeze(data.clientes);
                    delete data.clientes;
                    a.resumen = data;
                    a.vistaDeudores = deudores;
                    a.vistaNoDeben = noDeben;
                    a.pagina = 1;
                } catch (e) {
                    if (pedido === this.pedidoAudiencia) a.errorLista = this.errorDe(e, 'El servidor no respondió. Inténtalo otra vez en un momento.');
                } finally {
                    if (pedido === this.pedidoAudiencia) a.cargando = false;
                }
            }, ya ? 0 : 250);
        },
        quitado(id) {
            return !!this.activar.quitados[id];
        },
        alternarCliente(id) {
            const q = this.activar.quitados;
            if (q[id]) delete q[id];
            else q[id] = true;
        },
        // Marca o quita a todos los que se ven en la tabla con su filtro y búsqueda (no solo la página).
        marcarClientes({ ids, marcado }) {
            const q = this.activar.quitados;
            for (const id of ids) {
                if (marcado) delete q[id];
                else q[id] = true;
            }
        },
        verRevision(vista) {
            this.activar.vista = vista;
        },
        // A qué número (6-dic): uno por uno, o el de toda la lista (borra lo elegido uno por uno).
        elegirNumero({ id, eleccion }) {
            const a = this.activar;
            if (eleccion === a.numero) delete a.numeros[id];
            else a.numeros[id] = eleccion;
        },
        elegirNumeroTodos(eleccion) {
            this.activar.numero = NUMEROS[eleccion] ? eleccion : 'telefono';
            this.activar.numeros = {};
        },
        async confirmarActivacion() {
            const a = this.activar;
            if (!this.puedeConfirmarActivacion) return;
            a.enviando = true;
            a.error = '';
            try {
                const { data } = await axios.post(`${this.baseUrl}/campanas/${a.campana.id}/activar`, {
                    solo_deudores:    a.vistaDeudores,
                    dias_vencimiento: Number(a.dias) || 0,
                    audiencia:        { ...a.filtros, no_deben: a.vistaNoDeben },
                    clientes:         a.clientes.filter(c => !a.quitados[c.id]).map(c => c.id),
                    quitados:         a.clientes.filter(c => a.quitados[c.id]).map(c => c.id),
                    numero:           a.numero,
                    numeros:          a.numeros,
                }, { headers: { 'X-CSRF-TOKEN': this.csrfToken } });
                this.dialogo.activar = false;
                const c = a.campana;
                const ya = data.ya_no_entran
                    ? ` ${this.n(data.ya_no_entran)} de los marcados ya no ${data.ya_no_entran === 1 ? 'entraba' : 'entraban'} (pagaron o cambiaron de estado) y no se les llama.`
                    : '';
                const k = `${this.n(data.insertados)} ${data.insertados === 1 ? 'cliente' : 'clientes'}`
                    + (data.llamadas > data.insertados ? ` (${this.n(data.llamadas)} números)` : '');
                const cadaDia = c.clase === 'fija' ? 'cada día que llama se le vuelve a llamar a la lista' : 'cada día que llama arma la lista de ese día';
                if (data.carga === 'despues') {
                    const cuando = this.llamaHoy(c) ? 'hoy ya pasó su horario: empieza el siguiente día' : `empieza el ${this.fechaCorta(c.fecha_inicio)}`;
                    message(`«${c.nombre}» está activa: ${cuando}, y ${cadaDia}.`);
                } else if (cargaCadaDia(c)) {
                    message(`«${c.nombre}» está activa: hoy se le llamará a ${k} en su horario, y ${cadaDia}.${ya}`);
                } else {
                    message(`«${c.nombre}» está activa: se le llamará a ${k} en su horario.${ya}`);
                }
                await Promise.all([this.recargar(this.pagina, true), this.cargarKpis()]);
                this.refrescarDetalle(a.campana.id);
            } catch (e) {
                const errores = e.response?.status === 422 && e.response.data.errors;
                a.error = errores ? Object.values(errores)[0][0] : this.errorDe(e, 'No se pudo activar la campaña.');
            } finally {
                a.enviando = false;
            }
        },

        // ── Detalle ─────────────────────────────────────────────────────────────
        abrirDetalle(c) {
            this.detalle = { campana: c, llamadas: [], estado: '', pagina: 1, ultima: 1, total: 0, porEstado: {}, cargando: false, error: '' };
            this.dialogo.detalle = true;
            this.cargarLlamadas(1);
        },
        refrescarDetalle(id) {
            if (!this.dialogo.detalle || this.detalle.campana?.id !== id) return;
            const fresca = this.campanas.find(x => x.id === id);
            if (fresca) this.detalle.campana = fresca;
            this.cargarLlamadas(this.detalle.pagina, true);
        },
        filtrarLlamadas(estado) {
            this.detalle.estado = estado;
            this.cargarLlamadas(1);
        },
        async cargarLlamadas(pagina = 1, silencioso = false) {
            const d = this.detalle;
            if (!d.campana) return;
            if (!silencioso) d.cargando = true;
            try {
                const { data } = await axios.get(`${this.baseUrl}/campanas/${d.campana.id}/llamadas`, {
                    params: { page: pagina, estado: d.estado || undefined },
                });
                d.llamadas = data.data;
                d.pagina = data.current_page;
                d.ultima = data.last_page || 1;
                d.total = data.total;
                d.porEstado = data.por_estado || {};
                d.error = '';
            } catch (e) {
                if (!silencioso) d.error = this.errorDe(e, 'No se pudieron cargar las llamadas.');
            } finally {
                d.cargando = false;
            }
        },
        colorDe(lugar) {
            return colorCampana(lugar, this.darkMode);
        },
        // El Dashboard solo con esta campaña, desde que se creó (4-dic: antes buscaba su nombre en todas las llamadas).
        urlDashboard(c) {
            const p = new URLSearchParams({ campanas: String(c.id) });
            const desde = String(c.created_at || '').slice(0, 10);
            if (/^\d{4}-\d{2}-\d{2}$/.test(desde)) {
                p.set('desde', desde);
                p.set('hasta', hoyLocal());
            }
            return `${this.dashboardUrl}?${p}`;
        },
    },
};
</script>

<style scoped>
/* ── Base ─────────────────────────────────────────────────────────────────── */
/* Los cortes de la lista miden el espacio de la página (sin el menú lateral), no la pantalla. */
.cp { font-size: 13.5px; container: cp / inline-size; }
.cp-fuerte { font-weight: 600; }
.cp-pct { margin-left: 5px; }
.cp-sin-margen { margin: 0; }
.cp-estrella { color: #d97706; font-size: .92em; }
.cd-dark .cp-estrella { color: #fbbf24; }
.cp-escala { margin: 0 0 12px; padding: 12px 14px; border-radius: 10px; background: var(--cp-acento-suave); color: var(--cp-tinta); font-size: 14px; line-height: 1.5; }
.cp-solo-movil { display: none; }

/* ── Cabecera ─────────────────────────────────────────────────────────────── */
.cp-cabecera { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
.cp-titulo { margin: 0; font-size: 1.375rem; font-weight: 600; letter-spacing: -.01em; color: var(--cp-tinta); }
.cp-sub { margin: 4px 0 0; font-size: 13.5px; color: var(--cp-tenue); }
.cp-cabecera-acciones { display: flex; gap: 8px; flex-wrap: wrap; }

/* ── Botones ──────────────────────────────────────────────────────────────── */
.cp-boton {
    display: inline-flex; align-items: center; justify-content: center; gap: 7px; min-height: 34px;
    border: 1px solid var(--cp-borde-campo); background: var(--cp-superficie); color: var(--cp-tinta);
    border-radius: 8px; padding: 6px 13px; font-size: 13px; font-weight: 500; line-height: 1.2;
    cursor: pointer; text-decoration: none; white-space: nowrap; transition: background .15s, border-color .15s, color .15s;
}
.cp-boton i { font-size: 12px; }
.cp-boton:hover:not(:disabled) { border-color: var(--cp-acento); color: var(--cp-acento); }
.cp-boton:disabled { opacity: .5; cursor: default; }
.cp-boton--primario { background: var(--cp-acento); border-color: var(--cp-acento); color: var(--cp-acento-texto); font-weight: 600; }
.cp-boton--primario:hover:not(:disabled) { filter: brightness(1.08); color: var(--cp-acento-texto); }
.cp-boton--peligro { border-color: var(--cp-alerta); color: var(--cp-alerta); }
.cp-boton--chico { min-height: 30px; padding: 4px 11px; font-size: 12.5px; }
.cp-icono {
    width: 34px; height: 34px; flex: none; border-radius: 8px; border: 1px solid var(--cp-borde-campo);
    background: var(--cp-superficie); color: var(--cp-tinta); display: inline-flex; align-items: center; justify-content: center;
    font-size: 12.5px; cursor: pointer; transition: background .15s, border-color .15s, color .15s;
}
.cp-icono:hover:not(:disabled) { background: var(--cp-acento-suave); border-color: transparent; color: var(--cp-acento); }
a.cp-icono, a.cp-icono:hover { text-decoration: none; }
.cp-icono:disabled { opacity: .4; cursor: default; }
.cp-icono--peligro:hover:not(:disabled) { background: rgba(180, 35, 24, .1); color: var(--cp-alerta); }
.cp-enlace { border: 0; background: none; padding: 0; color: var(--cp-acento); font-weight: 600; text-decoration: underline; text-underline-offset: 3px; cursor: pointer; }

/* ── Resumen ──────────────────────────────────────────────────────────────── */
/* Las líneas entre cifras son el fondo asomando por el gap de 1 px: salen bien en 5, 3+2 o 2+2+1. */
.cp-resumen {
    display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 1px; margin-bottom: 20px;
    background: var(--cp-borde); border: 1px solid var(--cp-borde); border-radius: 12px; box-shadow: var(--cp-sombra); overflow: hidden;
}
.cp-cifra { display: block; padding: 14px 18px; min-width: 0; text-align: left; background-color: var(--cp-superficie); }
.cp-cifra > span { display: block; }
.cp-cifra-label { font-size: 12.5px; color: var(--cp-tenue); }
.cp-cifra-valor { font-size: 1.5rem; font-weight: 600; line-height: 1.25; margin-top: 2px; font-variant-numeric: tabular-nums; min-height: 1.875rem; color: var(--cp-tinta); }
.cp-cifra-nota { font-size: 12.5px; color: var(--cp-tenue); min-height: 18px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cp-cifra--accion { border: 0; color: inherit; font: inherit; cursor: pointer; transition: background-image .15s; }
.cp-cifra--accion:hover { background-image: linear-gradient(var(--cp-hover), var(--cp-hover)); }
.cp-cifra--accion[aria-pressed="true"] { background-image: linear-gradient(var(--cp-acento-suave), var(--cp-acento-suave)); }
.cp-cifra--accion[aria-pressed="true"] .cp-cifra-label { color: var(--cp-acento); font-weight: 600; }

/* ── Panel de la lista ────────────────────────────────────────────────────── */
.cp-panel { background: var(--cp-superficie); border: 1px solid var(--cp-borde); border-radius: 12px; box-shadow: var(--cp-sombra); overflow: hidden; }
.cp-panel-cabeza { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; padding: 16px 20px 0; }
.cp-panel-titulo { margin: 0; font-size: 15px; font-weight: 600; color: var(--cp-tinta); }
.cp-filtros { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 12px 20px 14px; border-bottom: 1px solid var(--cp-borde); }
.cp-buscar { position: relative; flex: 1 1 240px; max-width: 360px; margin: 0; }
.cp-buscar i { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); color: var(--cp-tenue); font-size: 12.5px; pointer-events: none; }
.cp-buscar .cp-campo { padding-left: 32px; }
.cp-filtro-tipo { margin: 0; flex: 0 1 190px; }
.cp-exportar { margin-left: auto; }

.cp-segmentos { display: inline-flex; padding: 3px; border-radius: 9px; background: var(--cp-cabecera); border: 1px solid var(--cp-borde); max-width: 100%; overflow-x: auto; scrollbar-width: none; }
.cp-segmentos::-webkit-scrollbar { display: none; }
.cp-segmento {
    display: inline-flex; align-items: center; gap: 6px; border: 0; background: transparent; color: var(--cp-tenue);
    font-size: 13px; font-weight: 500; padding: 5px 11px; border-radius: 7px; white-space: nowrap; cursor: pointer;
}
.cp-segmento:hover { color: var(--cp-tinta); }
.cp-segmento[aria-pressed="true"] { background: var(--cp-superficie); color: var(--cp-tinta); box-shadow: 0 1px 2px rgba(16, 24, 40, .12); }
.cd-dark .cp-segmento[aria-pressed="true"] { background: rgba(255, 255, 255, .12); box-shadow: none; }
.cp-segmento-n { font-size: 12px; font-variant-numeric: tabular-nums; color: var(--cp-tenue); }
.cp-segmento[aria-pressed="true"] .cp-segmento-n { color: var(--cp-acento); font-weight: 600; }

/* ── Tabla ────────────────────────────────────────────────────────────────── */
.cp-tabla-caja { overflow-x: auto; transition: opacity .15s; }
.cp-cargando { opacity: .55; }
.cp-tabla { width: 100%; border-collapse: collapse; color: var(--cp-tinta); }
.cp-tabla thead th {
    background: var(--cp-cabecera); color: var(--cp-tenue); font-size: 12.5px; font-weight: 600; text-align: left;
    padding: 9px 12px; white-space: nowrap; border-bottom: 1px solid var(--cp-borde);
}
.cp-tabla tbody td { padding: 12px; border-bottom: 1px solid var(--cp-borde); vertical-align: middle; }
.cp-tabla tbody tr:last-child td { border-bottom: 0; }
.cp-tabla tbody tr:not(.cp-fila-vacia):not(.cp-fila-esqueleto):hover td { background: var(--cp-hover); }
.cp-tabla th:first-child, .cp-tabla td:first-child { padding-left: 20px; }
.cp-tabla th:last-child, .cp-tabla td:last-child { padding-right: 20px; }
.cp-tabla .cp-num { text-align: right; }
.cp-orden {
    display: inline-flex; align-items: center; gap: 6px; border: 0; background: none; padding: 0;
    color: inherit; font: inherit; cursor: pointer; white-space: nowrap;
}
.cp-orden i { font-size: 11px; }
.cp-orden:hover { color: var(--cp-tinta); }
th[aria-sort="ascending"] .cp-orden, th[aria-sort="descending"] .cp-orden { color: var(--cp-tinta); }
.cp-orden-icono { opacity: .45; }

.cp-td-campana { min-width: 220px; }
.cp-nombre-fila { display: flex; align-items: center; gap: 8px; min-width: 0; }
.cp-color { width: 10px; height: 10px; border-radius: 50%; flex: none; }
.cp-colores { display: flex; flex-wrap: wrap; gap: 4px; }
.cp-color-opcion { position: relative; display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; margin: 0; border-radius: 50%; cursor: pointer; }
.cp-color-muestra { width: 22px; height: 22px; border-radius: 50%; transition: box-shadow .15s; }
.cp-color-opcion:hover .cp-color-muestra { box-shadow: 0 0 0 2px var(--cp-superficie), 0 0 0 3px var(--cp-borde-campo); }
.cp-color-opcion input:checked + .cp-color-muestra { box-shadow: 0 0 0 2px var(--cp-superficie), 0 0 0 4px var(--cp-tinta); }
.cp-color-opcion input:focus-visible + .cp-color-muestra { box-shadow: 0 0 0 2px var(--cp-superficie), 0 0 0 4px var(--cp-acento); }
/* El mensaje recortado no debe ensanchar la columna (si no, la tabla se sale del panel). */
.cp-td-campana .cp-meta { max-width: 0; min-width: 100%; }
.cp-nombre {
    display: block; max-width: 100%; border: 0; background: none; padding: 0; text-align: left; cursor: pointer;
    font-size: 14px; font-weight: 600; color: var(--cp-tinta); line-height: 1.35; overflow-wrap: anywhere;
}
.cp-nombre:hover { color: var(--cp-acento); text-decoration: underline; text-underline-offset: 3px; }
.cp-meta { display: flex; align-items: baseline; gap: 6px; margin-top: 3px; min-width: 0; font-size: 12.5px; color: var(--cp-tenue); }
.cp-tipo { display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; font-size: 12.5px; color: var(--cp-tenue); }
.cp-tipo i { font-size: 11px; }
.cp-clase { white-space: nowrap; }
.cp-clase::before { content: '·'; margin-right: 6px; }
.cp-nota { min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cp-nota::before { content: '·'; margin-right: 6px; }
.cp-td-cuando { white-space: nowrap; }
.cp-avance { display: flex; align-items: center; gap: 10px; }
.cp-barra { position: relative; width: 96px; height: 6px; border-radius: 999px; background: var(--cp-barra); overflow: hidden; flex: none; }
.cp-barra > span { position: absolute; inset: 0 auto 0 0; border-radius: inherit; background: var(--cp-acento); min-width: 0; transition: width .4s ease-out; }
.cp-vivo { color: var(--cp-acento); font-weight: 500; }
.cp-td-acciones { width: 1%; white-space: nowrap; }
.cp-acciones { display: flex; align-items: center; justify-content: flex-end; gap: 6px; }
.cp-accion { min-width: 112px; }
.cp-hueco-accion { display: inline-block; width: 112px; }
.cp-hueco-icono { display: inline-block; width: 34px; }

/* Estado: ícono + texto, nunca solo color */
.cp-estado { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-size: 12.5px; font-weight: 600; white-space: nowrap; }
.cp-estado i { font-size: 11px; }
.cp-estado--activa, .cp-ll--contestada { background: #dcfce7; color: #166534; }
.cp-estado--pausada, .cp-ll--ocupado, .cp-ll--no_contesto { background: #fef3c7; color: #92400e; }
.cp-estado--borrador, .cp-ll--pendiente, .cp-ll--excluida { background: #eef1f5; color: #475569; }
.cp-estado--completada, .cp-ll--marcando { background: #dbeafe; color: #1e40af; }
.cp-ll--fallida { background: #fee2e2; color: #991b1b; }
.cp-ll--pagada { background: #ccfbf1; color: #115e59; }
.cp-ll--sin_marcar { background: #eef1f5; color: #475569; }
.cd-dark .cp-estado--activa, .cd-dark .cp-ll--contestada { background: rgba(34, 197, 94, .16); color: #86efac; }
.cd-dark .cp-estado--pausada, .cd-dark .cp-ll--ocupado, .cd-dark .cp-ll--no_contesto { background: rgba(245, 158, 11, .16); color: #fcd34d; }
.cd-dark .cp-estado--borrador, .cd-dark .cp-ll--pendiente, .cd-dark .cp-ll--excluida { background: rgba(148, 163, 184, .16); color: #cbd5e1; }
.cd-dark .cp-estado--completada, .cd-dark .cp-ll--marcando { background: rgba(59, 130, 246, .18); color: #93c5fd; }
.cd-dark .cp-ll--fallida { background: rgba(239, 68, 68, .18); color: #fca5a5; }
.cd-dark .cp-ll--pagada { background: rgba(45, 212, 191, .16); color: #5eead4; }
.cd-dark .cp-ll--sin_marcar { background: rgba(148, 163, 184, .16); color: #cbd5e1; }

/* Vacíos, avisos, esqueletos */
.cp-vacio { text-align: center; color: var(--cp-tenue); padding: 44px 20px !important; }
.cp-vacio strong { display: block; color: var(--cp-tinta); font-size: 14.5px; margin-bottom: 4px; }
.cp-vacio-texto { display: block; margin-bottom: 14px; }
.cp-aviso {
    display: flex; gap: 10px; align-items: flex-start; padding: 12px 16px; border-radius: 10px; margin: 0 0 14px;
    background: #fff7ed; color: #7c2d12; border: 1px solid #fed7aa; font-size: 13px; line-height: 1.45;
}
.cp-aviso i { margin-top: 3px; }
.cp-aviso--error { background: #fef2f2; color: #7f1d1d; border-color: #fecaca; }
.cp-aviso--chico { padding: 8px 12px; }
.cp-aviso--en-panel { margin: 14px 20px 0; }
.cd-dark .cp-aviso { background: rgba(234, 88, 12, .12); color: #fdba74; border-color: rgba(234, 88, 12, .3); }
.cd-dark .cp-aviso--error { background: rgba(239, 68, 68, .12); color: #fca5a5; border-color: rgba(239, 68, 68, .3); }
.cp-esqueleto { display: block; height: 12px; border-radius: 6px; background: var(--cp-barra); }
.cp-esqueleto--chico { width: 40%; margin-top: 8px; height: 10px; }
.cp-esqueleto--grande { width: 120px; height: 36px; margin-bottom: 6px; }
.cp-cifra-valor.cp-esqueleto { width: 56px; height: 1.6rem; margin-top: 4px; }
@media (prefers-reduced-motion: no-preference) {
    .cp-esqueleto { animation: cp-pulso 1.4s ease-in-out infinite; }
}
@keyframes cp-pulso { 50% { opacity: .45; } }

/* Pie y paginación */
/* «No se guardó: …» en el pie del diálogo de la campaña (9-dic), a la izquierda de los botones. */
.cp-pie-aviso { margin: 0 auto 0 0; display: inline-flex; align-items: center; gap: 8px; max-width: 60ch; font-size: 13px; font-weight: 500; line-height: 1.35; color: var(--cp-alerta); }
.cp-pie-aviso .fa { flex: none; }
.cp-pie { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 12px 20px; border-top: 1px solid var(--cp-borde); }
.cp-paginacion { display: flex; align-items: center; gap: 8px; }
.cp-por-pagina { display: inline-flex; align-items: center; gap: 8px; margin: 0 6px 0 0; font-size: 12.5px; color: var(--cp-tenue); }
.cp-por-pagina .cp-campo { width: auto; min-height: 34px; padding: 4px 8px; }

/* ── Alta ─────────────────────────────────────────────────────────────────── */
/* El diálogo ocupa la pantalla (28-nov): mensaje · cuándo y límites · a quién, todo a la vista;
   con menos ancho, a quién va a la derecha de las dos primeras; en celular, una debajo de otra. */
.cp-form {
    display: grid; gap: 28px; align-items: start;
    grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr) minmax(320px, 1fr);
    grid-template-areas: "mensaje cuando lado";
}
.cp-form-col { min-width: 0; }
.cp-form-col--mensaje { grid-area: mensaje; }
.cp-form-col--cuando { grid-area: cuando; }
.cp-form-col--lado { grid-area: lado; }
@media (max-width: 1399px) {
    .cp-form {
        grid-template-columns: minmax(0, 1.45fr) minmax(320px, 1fr); grid-template-rows: auto 1fr;
        grid-template-areas: "mensaje lado" "cuando lado";
    }
}
@media (max-width: 899px) {
    .cp-form { grid-template-columns: minmax(0, 1fr); grid-template-rows: none; grid-template-areas: "mensaje" "cuando" "lado"; gap: 20px; }
}
.cp-seccion { border: 0; margin: 0 0 20px; padding: 0; min-width: 0; }
.cp-seccion:last-child { margin-bottom: 0; }
.cp-seccion-titulo {
    display: block; width: 100%; float: none; margin: 0 0 12px; padding: 0 0 8px; border-bottom: 1px solid var(--cp-borde);
    font-size: 14px; font-weight: 600; color: var(--cp-tinta);
}
/* Un <legend> se dibuja ENCIMA del borde de su fieldset; flotado queda dentro de la caja. */
legend.cp-seccion-titulo { float: left; }
legend.cp-seccion-titulo + * { clear: both; }
.cp-ayuda + .cp-par { margin-top: 14px; }
.cp-form-col--lado .cp-seccion { background: var(--cp-cabecera); border: 1px solid var(--cp-borde); border-radius: 10px; padding: 14px 16px; }
/* Nombre ancho y el motivo a su lado */
.cp-nombre-motivo { display: grid; grid-template-columns: minmax(0, 1fr) minmax(150px, 210px); gap: 0 14px; }
.cp-nombre-motivo .cp-campo-grupo:last-child { margin-bottom: 14px; }

/* Cuántos entran con los filtros del alta */
.cp-cuenta { margin-top: 14px; padding-top: 12px; border-top: 1px solid var(--cp-borde); }
.cp-cuenta-total { margin: 0; font-size: 13.5px; color: var(--cp-tinta); }
.cp-cuenta-total strong { font-size: 1.25rem; font-weight: 700; letter-spacing: -.01em; margin-right: 2px; }
.cp-cuenta-nota { margin: 4px 0 0; font-size: 12.5px; line-height: 1.45; color: var(--cp-tenue); }

.cp-voz { border: 1px solid var(--cp-borde); border-radius: 10px; padding: 14px 16px; background: var(--cp-cabecera); }
.cp-voz-cabeza { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 12px; }
.cp-voz-audio { width: 100%; height: 36px; display: block; margin-bottom: 10px; }
.cd-dark .cp-voz-audio { color-scheme: dark; }
.cp-voz-campos { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0 14px; }
.cp-voz-campos .cp-campo-grupo { margin-bottom: 0; }
.cp-rango { width: 100%; height: 36px; accent-color: var(--cp-acento); cursor: pointer; }
.cp-rango-extremos { display: flex; justify-content: space-between; font-size: 12px; color: var(--cp-tenue); margin-top: -6px; }

/* Tipo de campaña y periodo: el segmento ocupa el ancho del campo (4-dic). */
.cp-segmentos--campo { display: flex; width: 100%; }
.cp-segmentos--campo .cp-segmento { flex: 1 1 0; justify-content: center; min-height: 30px; }
.cp-segmentos--campo .cp-segmento i { font-size: 11.5px; }
.cp-ayuda--periodo { margin: -6px 0 14px; }
.cp-repetir { border: 0; padding: 0; min-width: 0; display: grid; gap: 6px; }
.cp-repetir > legend { float: left; width: 100%; padding: 0; }
.cp-repetir > legend + * { clear: both; }
.cp-opcion {
    display: flex; align-items: flex-start; gap: 9px; margin: 0; padding: 8px 12px; cursor: pointer;
    border: 1px solid var(--cp-borde-campo); border-radius: 8px; background: var(--cp-superficie);
    font-size: 13.5px; line-height: 1.4; color: var(--cp-tinta); transition: border-color .15s, background .15s;
}
.cp-opcion:hover { border-color: var(--cp-acento); }
.cp-opcion input { flex: none; width: 15px; height: 15px; margin: 2px 0 0; accent-color: var(--cp-acento); cursor: pointer; }
.cp-opcion strong { font-weight: 600; }
.cp-opcion .cp-tenue { font-size: 12.5px; }
.cp-opcion--marcada { border-color: var(--cp-acento); background: var(--cp-acento-suave); box-shadow: inset 0 0 0 1px var(--cp-acento); }
.cp-opcion:has(input:disabled) { cursor: default; opacity: .7; }
.cp-opcion:has(input:focus-visible) { box-shadow: 0 0 0 2px var(--cp-superficie), 0 0 0 4px var(--cp-acento); }
.cp-opcion input:focus-visible { box-shadow: none !important; }

/* A quién se le llama de una campaña ya activada: fijo, con candado. */
.cp-fija { display: grid; gap: 10px; }
.cp-fija-filtros {
    display: flex; align-items: baseline; gap: 9px; margin: 0; padding: 10px 12px;
    border: 1px dashed var(--cp-borde-campo); border-radius: 8px; background: var(--cp-superficie);
    font-size: 13.5px; font-weight: 500; line-height: 1.45; color: var(--cp-tinta);
}
.cp-fija-filtros .fa { flex: none; font-size: 12px; color: var(--cp-tenue); }
.cp-fija .cp-cuenta-total, .cp-fija .cp-cuenta-nota { margin: 0; }

/* ── Activar ──────────────────────────────────────────────────────────────── */
.cp-zona { margin-bottom: 4px; }
.cp-alcance {
    display: flex; flex-direction: column; gap: 2px; padding: 16px 18px; margin: 4px 0 16px; min-height: 96px; justify-content: center;
    border-radius: 10px; background: var(--cp-acento-suave); border: 1px solid transparent;
}
.cp-alcance-numero { font-size: 2.25rem; font-weight: 700; line-height: 1.1; letter-spacing: -.02em; color: var(--cp-tinta); }
.cp-alcance-texto { font-size: 14px; font-weight: 600; color: var(--cp-tinta); }
.cp-alcance-nota { margin-top: 8px; font-size: 12.5px; color: var(--cp-tinta); }
.cp-alcance-nota i { color: var(--cp-tenue); margin-right: 4px; }

.cp-ficha { margin: 0 0 14px; display: grid; gap: 10px; }
.cp-ficha > div { display: grid; grid-template-columns: 110px minmax(0, 1fr); gap: 12px; align-items: baseline; }
.cp-ficha dt { font-size: 12.5px; font-weight: 600; color: var(--cp-tenue); }
.cp-ficha dd { margin: 0; font-size: 13.5px; color: var(--cp-tinta); overflow-wrap: anywhere; }
.cp-cita { padding-left: 10px; border-left: 2px solid var(--cp-borde-campo); color: var(--cp-tinta); line-height: 1.5; white-space: pre-line; }
.cp-ficha--rejilla { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 24px; }
.cp-ficha--rejilla > div { grid-template-columns: 1fr; gap: 2px; }
.cp-ficha-ancha { grid-column: 1 / -1; }

/* ── Revisar y llamar ─────────────────────────────────────────────────────── */
/* La lista manda; a la derecha, a cuántos se llama y la ficha de la campaña. */
.cp-revisar { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 24px; align-items: start; }
.cp-revisar-lista { min-width: 0; }
.cp-revisar-lado { position: sticky; top: 0; min-width: 0; }
.cp-revisar-lado .cp-alcance { margin-top: 0; }
.cp-revisar-lado .cp-ficha > div { grid-template-columns: 1fr; gap: 2px; }

.cp-revisar-filtros { margin-bottom: 12px; padding: 10px 14px; border: 1px solid var(--cp-borde); border-radius: 10px; background: var(--cp-cabecera); }
.cp-revisar-quien { display: flex; align-items: center; gap: 4px 12px; flex-wrap: wrap; min-height: 30px; }
.cp-revisar-quien-etiqueta { font-size: 12.5px; font-weight: 600; color: var(--cp-tenue); }
.cp-revisar-quien-texto { flex: 1 1 260px; min-width: 0; font-size: 13.5px; font-weight: 500; color: var(--cp-tinta); }
.cp-revisar-editor { margin-top: 12px; padding-top: 14px; border-top: 1px solid var(--cp-borde); }


/* Quitado: se queda en su lugar, en gris y dicho con palabras, para poder volver a marcarlo. */

/* ── Detalle ──────────────────────────────────────────────────────────────── */
.cp-detalle-cabeza { display: flex; align-items: center; gap: 12px; margin-bottom: 16px; }
.cp-segmentos--detalle { margin: 4px 0 12px; }
.cp-tabla--llamadas thead th, .cp-tabla--llamadas tbody td { padding: 10px; }
.cp-tabla--llamadas th:first-child, .cp-tabla--llamadas td:first-child { padding-left: 12px; }
.cp-tabla--llamadas th:last-child, .cp-tabla--llamadas td:last-child { padding-right: 12px; }
.cp-enlace-cliente { color: var(--cp-acento); font-weight: 500; text-decoration: none; }
.cp-enlace-cliente:hover { text-decoration: underline; text-underline-offset: 3px; }
.cp-pie--detalle { padding: 12px 0 0; border-top: 0; }
.cp-tabla-caja--borde { border: 1px solid var(--cp-borde); border-radius: 10px; }

/* ── Espacio mediano (laptop con menú, tablet): resumen 3 + 2, filtros en dos filas ── */
@container cp (max-width: 1019px) {
    .cp-resumen { grid-template-columns: repeat(6, minmax(0, 1fr)); }
    .cp-cifra { grid-column: span 2; }
    .cp-cifra:nth-child(n+4) { grid-column: span 3; }

    .cp-filtros {
        display: grid; grid-template-columns: minmax(0, 1fr) 190px auto; align-items: center;
        grid-template-areas: "buscar tipo exportar" "segmentos segmentos segmentos";
    }
    .cp-buscar { grid-area: buscar; max-width: none; }
    .cp-filtro-tipo { grid-area: tipo; }
    .cp-exportar { grid-area: exportar; margin-left: 0; }
    .cp-segmentos { grid-area: segmentos; justify-self: start; }
}

/* ── Cada campaña es una tarjeta cuando la tabla ya no cabe ───────────────── */
@container cp (max-width: 1019px) {
    .cp-tabla, .cp-tabla tbody { display: block; }
    .cp-tabla thead { display: none; }
    .cp-tabla tbody tr {
        display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 8px 12px; padding: 14px 20px;
        grid-template-areas: "campana estado" "cuando cuando" "avance contestadas" "acciones acciones";
        border-bottom: 1px solid var(--cp-borde);
    }
    .cp-tabla tbody tr:last-child { border-bottom: 0; }
    .cp-tabla tbody td { display: block; padding: 0 !important; border: 0; }
    .cp-tabla tbody tr:hover td { background: transparent !important; }
    .cp-td-campana { grid-area: campana; min-width: 0; }
    .cp-td-estado { grid-area: estado; }
    .cp-td-cuando { grid-area: cuando; display: flex !important; gap: 8px; align-items: baseline; }
    .cp-td-cuando .cp-num { color: var(--cp-tenue); font-size: 12.5px; }
    .cp-td-avance { grid-area: avance; }
    .cp-td-contestadas { grid-area: contestadas; text-align: right; }
    .cp-td-acciones { grid-area: acciones; width: auto; }
    .cp-acciones { justify-content: flex-start; }
    .cp-hueco-accion, .cp-hueco-icono { display: none; }
    .cp-solo-movil { display: inline; }
    .cp-fila-vacia { display: block !important; }
    .cp-fila-esqueleto { grid-template-areas: "campana estado" "avance contestadas" !important; }
    .cp-fila-esqueleto .cp-td-cuando, .cp-fila-esqueleto .cp-td-acciones { display: none !important; }
}

/* ── Espacio de celular ───────────────────────────────────────────────────── */
@container cp (max-width: 599px) {
    .cp-resumen { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .cp-cifra, .cp-cifra:nth-child(n+4) { grid-column: span 1; padding: 12px 14px; }
    .cp-cifra:first-child { grid-column: 1 / -1; }
    .cp-cifra-nota { white-space: normal; }

    .cp-panel-cabeza { padding-left: 14px; padding-right: 14px; }
    .cp-filtros {
        grid-template-columns: minmax(0, 1fr) auto; padding-left: 14px; padding-right: 14px;
        grid-template-areas: "buscar buscar" "segmentos segmentos" "tipo exportar";
    }
    /* Los cinco estados a la vista (antes se cortaban en «Borradore…») */
    .cp-segmentos { display: flex; flex-wrap: wrap; justify-self: stretch; }
    .cp-segmento { flex: 1 1 auto; justify-content: center; }

    .cp-tabla tbody tr { padding: 14px; }
    .cp-accion { flex: 1 1 auto; }
    .cp-barra { width: 72px; }
    .cp-pie { padding: 12px 14px; }
    .cp-pie > .cp-tenue { flex: 1 1 100%; }
    .cp-pie-aviso { flex: 1 1 100%; max-width: none; }
    .cp-paginacion { width: 100%; justify-content: space-between; }
}

/* ── Diálogos (van en <body>, fuera de la página: miden la pantalla) ──────── */
@media (max-width: 1199px) {
    /* Primero a cuántos se llama; la ficha en dos columnas */
    .cp-revisar { grid-template-columns: 1fr; gap: 16px; }
    .cp-revisar-lado { position: static; order: -1; display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr); gap: 0 20px; }
    .cp-revisar-lado .cp-alcance { margin-bottom: 0; }
}

/* Llamadas del detalle: tarjetas cuando el panel ya no cabe la tabla */
@media (max-width: 767px) {
    .cp-tabla--llamadas, .cp-tabla--llamadas tbody { display: block; }
    .cp-tabla--llamadas thead { display: none; }
    .cp-tabla--llamadas tbody tr {
        display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 6px 12px; padding: 12px;
        grid-template-areas: "cliente estado" "telefono intentos" "fecha saldo"; border-bottom: 1px solid var(--cp-borde);
    }
    .cp-tabla--llamadas tbody tr:last-child { border-bottom: 0; }
    .cp-tabla--llamadas tbody td { display: block; padding: 0 !important; border: 0; }
    .cp-tabla--llamadas tbody tr:hover td { background: transparent !important; }
    .cp-tabla--llamadas .cp-fila-vacia { display: block !important; }
    .cp-ll-cliente { grid-area: cliente; min-width: 0; }
    .cp-ll-estado { grid-area: estado; }
    .cp-ll-telefono { grid-area: telefono; color: var(--cp-tenue); text-align: left !important; }
    .cp-ll-intentos { grid-area: intentos; text-align: right; color: var(--cp-tenue); }
    .cp-ll-intentos::before { content: 'intento '; }
    .cp-ll-fecha { grid-area: fecha; }
    .cp-ll-saldo { grid-area: saldo; text-align: right; }
    .cp-ll-atendio { grid-column: 1 / -1; font-size: 13px; }
    .cp-ll-atendio::before { content: 'Lo atendió '; color: var(--cp-tenue); }
    .cp-ll-atendio .cp-tenue { display: inline; margin-left: 6px; }
    .cp-ll-nota { grid-column: 1 / -1; }

    .cp-revisar-lado { grid-template-columns: 1fr; }
    .cp-revisar-lado .cp-ficha { display: none; }
}

/* ── Celular: todo a tamaño de dedo ───────────────────────────────────────── */
@media (max-width: 767px) {
    .cp-titulo { font-size: 1.25rem; }
    .cp-cabecera-acciones, .cp-cabecera-acciones .cp-boton { width: 100%; }
    .cp-cabecera-acciones .cp-boton { flex: 1 1 auto; }

    .cp-boton, .cp-icono, .cp-campo, .cp-segmento { min-height: 44px; }
    .cp-segmentos--campo .cp-segmento, .cp-opcion { min-height: 44px; }
    .cp-opcion { align-items: center; }
    .cp-icono { width: 44px; height: 44px; }
    .cp-nombre { padding: 3px 0; }

    .cp-nombre-motivo { grid-template-columns: 1fr; }
    .cp-voz-campos { grid-template-columns: 1fr; gap: 12px; }
    .cp-par { grid-template-columns: 1fr; }
    .cp-ficha > div { grid-template-columns: 1fr; gap: 2px; }
    .cp-ficha--rejilla { grid-template-columns: 1fr; }
}
</style>
