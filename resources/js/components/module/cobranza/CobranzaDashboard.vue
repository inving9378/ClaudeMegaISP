<template>
    <div class="cd" ref="raiz" :class="{ 'cd-dark': darkMode }" :style="estiloRaiz">
        <!-- Encabezado: qué se ve y de cuándo -->
        <div class="cd-cabecera">
            <div v-if="campana" class="cd-c-cabeza" :class="'cd-c' + (laCampana.color || 1)">
                <h1 class="cd-titulo cd-titulo--campana"><span class="cd-punto cd-punto--grande" aria-hidden="true"></span>{{ laCampana.nombre }}</h1>
                <p class="cd-sub">
                    <template v-if="laCampana.tipo">{{ nombreTipo(laCampana.tipo) }} · {{ nombreEstado(laCampana.estado).toLowerCase() }} · </template>A quién se llamó, quién contestó y cuánto tiempo y saldo consumió cada llamada.
                </p>
                <!-- 25-dic: «Calificación de atención». De todo lo que lleva la campaña, no solo del rango. -->
                <p v-if="campana.calificaciones" class="cd-nota-atencion">
                    <template v-if="campana.calificaciones.n">
                        <i class="fa fa-star" aria-hidden="true"></i>
                        <strong>{{ Number(campana.calificaciones.promedio).toLocaleString('es-MX', { maximumFractionDigits: 1 }) }} de 5</strong>
                        en {{ n(campana.calificaciones.n) }} {{ campana.calificaciones.n === 1 ? 'calificación' : 'calificaciones' }} desde que empezó
                    </template>
                    <template v-else>Todavía no califica ningún cliente.</template>
                </p>
            </div>
            <div v-else>
                <h1 class="cd-titulo">Dashboard de campañas</h1>
                <p class="cd-sub">Cuántas llamadas hizo cada campaña, cuántas se contestaron, a cuántos clientes se llegó y cuánto costó.</p>
            </div>
            <div class="cd-rango">
                <div class="cd-segmentos" role="group" aria-label="Rango de fechas">
                    <button v-for="rg in rangosRapidos" :key="rg.id" type="button" class="cd-segmento"
                            :aria-pressed="rangoActivo === rg.id" @click="rangoRapido(rg.id)">{{ rg.label }}</button>
                </div>
                <div class="cd-fechas">
                    <label class="cd-fecha">
                        <span class="visually-hidden">Desde</span>
                        <input type="date" class="form-control form-control-sm" v-model="desde" :max="hasta" @change="fechasAMano">
                    </label>
                    <span class="cd-tenue" aria-hidden="true">a</span>
                    <label class="cd-fecha">
                        <span class="visually-hidden">Hasta</span>
                        <input type="date" class="form-control form-control-sm" v-model="hasta" :min="desde" @change="fechasAMano">
                    </label>
                </div>
                <button type="button" class="cd-boton" @click="recargarTodo" :disabled="cargando">
                    <i class="fa fa-sync-alt" :class="{ 'fa-spin': cargando }" aria-hidden="true"></i> Actualizar
                </button>
            </div>
        </div>

        <div v-if="errorCarga && ! datos" class="cd-aviso cd-aviso--error" role="alert">
            <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
            <div>
                <strong>No se pudo cargar el tablero.</strong> Revisa tu conexión e inténtalo otra vez.
                <button type="button" class="cd-boton cd-boton--suave ms-2" @click="recargarTodo">Reintentar</button>
            </div>
        </div>

        <div v-else-if="datos && ! datos.campanas.length" class="cd-panel cd-panel--vacio">
            <i class="fa fa-bullhorn cd-vacio-icono" aria-hidden="true"></i>
            <strong>Todavía no hay campañas.</strong>
            <span class="cd-tenue">Cuando crees y actives una, aquí verás cuántas llamadas hizo, cuántas se contestaron y a quién se llegó.</span>
            <a class="cd-boton cd-boton--suave" :href="campanasUrl"><i class="fa fa-plus" aria-hidden="true"></i> Ir a Campañas</a>
        </div>

        <div v-else class="cd-secciones">
            <div v-if="errorCarga" class="cd-aviso cd-aviso--error cd-aviso--chico cd-primero" role="alert">
                <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
                <div>No se pudo actualizar; lo que ves es de la última carga. <button type="button" class="cd-enlace" @click="recargarTodo">Reintentar</button></div>
            </div>

            <!-- Campañas: cada una con su color; elegir una o varias filtra todo el tablero -->
            <div v-if="! campana" class="cd-campanas cd-primero" role="group" aria-label="Campañas que se ven">
                <button type="button" class="cd-cchip" :aria-pressed="! elegidas.length" @click="elegirTodas">
                    Todas<span v-if="datos" class="cd-cchip-n">{{ n(totalEnRango) }}</span>
                </button>
                <template v-if="datos">
                    <button v-for="c in chips" :key="c.id" type="button" class="cd-cchip" :class="'cd-c' + c.color"
                            :aria-pressed="elegidas.includes(c.id)" @click="alternarCampana(c.id)"
                            :title="`${c.nombre} · ${nombreEstado(c.estado)} · ${n(c.en_rango)} llamada${c.en_rango === 1 ? '' : 's'} en el rango`">
                        <span class="cd-punto" aria-hidden="true"></span>
                        <span class="cd-cchip-nombre">{{ c.nombre }}</span>
                        <span class="cd-cchip-n">{{ n(c.en_rango) }}</span>
                    </button>
                    <label v-if="otrasCampanas.length" class="cd-otra">
                        <span class="visually-hidden">Agregar otra campaña</span>
                        <select class="form-select form-select-sm" :value="''" @change="agregarCampana($event)">
                            <option value="" disabled>+ Otra campaña…</option>
                            <option v-for="c in otrasCampanas" :key="c.id" :value="c.id">{{ c.nombre }} · {{ nombreEstado(c.estado).toLowerCase() }}</option>
                        </select>
                    </label>
                </template>
                <template v-else>
                    <span v-for="m in 3" :key="m" class="cd-esqueleto cd-cchip-esqueleto" aria-hidden="true"></span>
                </template>
            </div>

            <!-- Resumen de lo que se ve -->
            <section class="cd-resumen cd-primero" aria-label="Resumen">
                <div class="cd-cifra">
                    <div class="cd-cifra-label">Llamadas realizadas</div>
                    <div class="cd-cifra-valor" :class="{ 'cd-esqueleto': ! datos }">{{ datos ? n(r.realizadas) : '' }}</div>
                    <div class="cd-cifra-nota">
                        <template v-if="datos">
                            a {{ n(r.clientes_llamados) }} cliente{{ r.clientes_llamados === 1 ? '' : 's' }}<template v-if="r.en_curso"> · {{ n(r.en_curso) }} marcando ahora</template>
                        </template>
                    </div>
                </div>
                <button type="button" class="cd-cifra cd-cifra--accion" :disabled="! datos || ! r.contestadas" @click="verResultado('contestada')">
                    <span class="cd-cifra-label">Contestadas</span>
                    <span class="cd-cifra-valor" :class="{ 'cd-esqueleto': ! datos }">{{ datos ? n(r.contestadas) : '' }}</span>
                    <span class="cd-cifra-nota">{{ datos ? (r.contestadas_pct === null ? 'ninguna terminó todavía' : `${r.contestadas_pct}% de las que terminaron`) : '' }}</span>
                </button>
                <button type="button" class="cd-cifra cd-cifra--accion" :disabled="! datos || ! noContestaron" @click="verResultado('no_contestadas')">
                    <span class="cd-cifra-label">No contestaron</span>
                    <span class="cd-cifra-valor" :class="{ 'cd-esqueleto': ! datos }">{{ datos ? n(noContestaron) : '' }}</span>
                    <span class="cd-cifra-nota" :title="desgloseNoContestaron">{{ datos ? desgloseNoContestaron : '' }}</span>
                </button>
                <div class="cd-cifra">
                    <div class="cd-cifra-label">Clientes que contestaron</div>
                    <div class="cd-cifra-valor" :class="{ 'cd-esqueleto': ! datos }">{{ datos ? n(r.clientes_contestaron) : '' }}</div>
                    <div class="cd-cifra-nota">{{ datos ? (r.clientes_llamados ? `de ${n(r.clientes_llamados)} llamados (${r.clientes_pct}%)` : 'a nadie se le llamó') : '' }}</div>
                </div>
                <div class="cd-cifra">
                    <div class="cd-cifra-label">Escucharon en promedio</div>
                    <div class="cd-cifra-valor" :class="{ 'cd-esqueleto': ! datos }">{{ datos ? (r.duracion_prom === null ? '—' : duracion(r.duracion_prom)) : '' }}</div>
                    <div class="cd-cifra-nota">
                        <template v-if="datos">{{ datos.central === false ? 'sin central: no hay duración' : (r.duracion_prom === null ? 'sin contestadas' : `${duracion(r.segundos_total)} en total`) }}</template>
                    </div>
                </div>
                <div class="cd-cifra">
                    <div class="cd-cifra-label">Saldo consumido</div>
                    <div class="cd-cifra-valor" :class="{ 'cd-esqueleto': ! datos }">{{ datos ? (r.costo_total === null ? '—' : dinero(r.costo_total)) : '' }}</div>
                    <div class="cd-cifra-nota" :title="notaCosto">
                        <template v-if="datos && ! hayTarifa && datos.puede_tarifa">sin tarifa · <a :href="voipUrl" class="cd-enlace">ponla aquí</a></template>
                        <template v-else-if="datos">{{ notaCosto }}</template>
                    </div>
                </div>
            </section>

            <div class="cd-rejilla">
                <!-- Por día, de cada campaña -->
                <section class="cd-panel">
                    <div class="cd-panel-cabeza">
                        <h2 class="cd-panel-titulo" id="cd-titulo-dia">Por día</h2>
                        <div class="cd-segmentos cd-segmentos--chico" role="group" aria-label="Qué se cuenta">
                            <button type="button" class="cd-segmento" :aria-pressed="metrica === 'realizadas'" @click="metrica = 'realizadas'">Realizadas</button>
                            <button type="button" class="cd-segmento" :aria-pressed="metrica === 'contestadas'" @click="metrica = 'contestadas'">Contestadas</button>
                        </div>
                    </div>
                    <!-- Leyenda propia: la de ApexCharts se comía la gráfica en celular -->
                    <ul v-if="datos && seriesDiaInfo.length > 1" class="cd-leyenda" aria-label="Campañas de la gráfica">
                        <li v-for="(s, i) in seriesDiaInfo" :key="s.id">
                            <span class="cd-punto" :style="{ background: coloresDia[i] }" aria-hidden="true"></span>{{ s.name }}
                        </li>
                    </ul>
                    <div class="cd-grafica" :aria-label="resumenGraficaDia" role="img" aria-describedby="cd-titulo-dia">
                        <div v-if="! datos" class="cd-grafica-esqueleto"></div>
                        <div v-else-if="! seriesDia.length" class="cd-vacio cd-vacio--grafica">
                            <div>
                                <div>{{ metrica === 'contestadas' && r.realizadas ? 'Ninguna llamada se contestó' : noMarco }} {{ textoRango }}.</div>
                                <button v-if="! r.realizadas && rangoActivo !== '30'" type="button" class="cd-boton cd-boton--suave mt-2" @click="rangoRapido('30')">Ver los últimos 30 días</button>
                            </div>
                        </div>
                        <apexchart v-else type="bar" height="240" :options="opcionesDia" :series="seriesDia"></apexchart>
                    </div>
                    <p v-if="datos && seriesDia.length" class="cd-pista">Haz clic en un día para ver sus llamadas abajo.</p>
                </section>

                <!-- A qué hora contestan -->
                <section class="cd-panel">
                    <div class="cd-panel-cabeza">
                        <h2 class="cd-panel-titulo" id="cd-titulo-hora">¿A qué hora contestan?</h2>
                    </div>
                    <div class="cd-grafica" :aria-label="resumenGraficaHora" role="img" aria-describedby="cd-titulo-hora">
                        <div v-if="! datos" class="cd-grafica-esqueleto"></div>
                        <div v-else-if="! horas.length" class="cd-vacio cd-vacio--grafica">Sin llamadas terminadas {{ textoRango }}.</div>
                        <apexchart v-else type="bar" height="240" :options="opcionesHora" :series="seriesHora"></apexchart>
                    </div>
                    <p v-if="datos && horas.length" class="cd-pista">De cada 100 llamadas que terminaron a esa hora, cuántas se contestaron.</p>
                </section>
            </div>

            <!-- Cada campaña -->
            <section class="cd-panel">
                <div class="cd-panel-cabeza">
                    <h2 class="cd-panel-titulo">Por campaña</h2>
                    <span class="cd-tenue">{{ textoRango }} · el avance es el de hoy</span>
                </div>
                <div class="table-responsive">
                    <table class="cd-tabla cd-tabla--campanas">
                        <caption class="visually-hidden">Llamadas de cada campaña {{ textoRango }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">Campaña</th>
                                <th scope="col" class="cd-num">Realizadas</th>
                                <th scope="col">Contestadas</th>
                                <th scope="col" class="cd-num">No contestaron</th>
                                <th scope="col" class="cd-num">Clientes que contestaron</th>
                                <th scope="col" class="cd-num" title="Marcaron «1» para hablar con alguien">Marcaron 1</th>
                                <th scope="col" class="cd-num">Escucharon</th>
                                <th scope="col" class="cd-num">Saldo consumido</th>
                                <th scope="col">Avance</th>
                            </tr>
                        </thead>
                        <tbody v-if="! datos">
                            <tr v-for="m in 3" :key="'e' + m" class="cd-fila-esqueleto" aria-hidden="true">
                                <td v-for="k in 9" :key="k"><span class="cd-esqueleto"></span></td>
                            </tr>
                        </tbody>
                        <tbody v-else-if="! datos.por_campana.length">
                            <tr>
                                <td colspan="9" class="cd-vacio">
                                    Ninguna campaña marcó {{ textoRango }} y no hay campañas activas.
                                    <div class="mt-2"><a class="cd-boton cd-boton--suave" :href="campanasUrl">Ir a Campañas</a></div>
                                </td>
                            </tr>
                        </tbody>
                        <tbody v-else>
                            <tr v-for="c in datos.por_campana" :key="c.id" :class="'cd-c' + c.color">
                                <td>
                                    <div class="cd-campana">
                                        <span class="cd-punto cd-punto--grande" aria-hidden="true"></span>
                                        <div class="cd-campana-texto">
                                            <button type="button" class="cd-campana-nombre" :title="`Ver solo «${c.nombre}»`" @click="soloCampana(c.id)">{{ c.nombre }}</button>
                                            <div class="cd-tenue">{{ nombreTipo(c.tipo) }} · {{ nombreEstado(c.estado).toLowerCase() }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="cd-num cd-fuerte">{{ n(c.rango.realizadas) }}</td>
                                <td class="cd-col-tasa">
                                    <div class="cd-tasa">
                                        <span class="cd-num cd-fuerte">{{ n(c.rango.contestadas) }}</span>
                                        <span class="cd-barra" aria-hidden="true"><span :style="{ width: (c.rango.contestadas_pct || 0) + '%' }"></span></span>
                                        <span class="cd-num cd-tenue cd-tasa-pct">{{ c.rango.contestadas_pct === null ? '—' : c.rango.contestadas_pct + '%' }}</span>
                                    </div>
                                </td>
                                <td class="cd-num">
                                    <div>{{ n(c.rango.no_contesto + c.rango.ocupado + c.rango.fallida) }}</div>
                                    <div v-if="c.rango.ocupado || c.rango.fallida" class="cd-tenue">{{ desglose(c.rango) }}</div>
                                </td>
                                <td class="cd-num">
                                    <div>{{ n(c.rango.clientes_contestaron) }}</div>
                                    <div v-if="c.rango.clientes_llamados" class="cd-tenue">de {{ n(c.rango.clientes_llamados) }}</div>
                                </td>
                                <td class="cd-num">{{ n(c.rango.marcaron_1) }}</td>
                                <td class="cd-num">{{ c.rango.duracion_prom === null ? '—' : duracion(c.rango.duracion_prom) }}</td>
                                <td class="cd-num">
                                    <div>{{ c.rango.costo_total === null ? '—' : dinero(c.rango.costo_total) }}</div>
                                    <div v-if="c.rango.costo_prom !== null" class="cd-tenue">{{ dinero(c.rango.costo_prom) }} c/u</div>
                                </td>
                                <td class="cd-col-avance">
                                    <template v-if="c.hoy.clientes">
                                        <div class="cd-tasa">
                                            <span class="cd-barra cd-barra--avance" aria-hidden="true"><span :style="{ width: c.hoy.avance_pct + '%' }"></span></span>
                                            <span class="cd-num cd-tasa-pct">{{ c.hoy.avance_pct }}%</span>
                                        </div>
                                        <div class="cd-tenue">{{ textoAvance(c) }}</div>
                                    </template>
                                    <span v-else class="cd-tenue">Sin clientes cargados</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Clientes: los que contestaron y los que no, con lo que hablaron y lo que costaron (6-dic).
                 En la página de una campaña va arriba, después del resumen. -->
            <section class="cd-panel" :class="{ 'cd-arriba': campana }" ref="clientes">
                <div class="cd-panel-cabeza">
                    <h2 class="cd-panel-titulo">Clientes</h2>
                    <span class="cd-tenue" aria-live="polite">{{ n(cli.total) }} cliente{{ cli.total === 1 ? '' : 's' }}</span>
                </div>
                <div class="cd-filtros">
                    <label class="cd-buscar">
                        <i class="fa fa-search" aria-hidden="true"></i>
                        <span class="visually-hidden">Buscar cliente</span>
                        <input type="search" class="form-control form-control-sm" placeholder="Cliente, número de cliente o teléfono"
                               v-model="cli.buscar" @input="buscarClientesConPausa">
                    </label>
                    <div class="cd-segmentos" role="group" aria-label="Contestaron o no">
                        <button v-for="e in filtrosClientes" :key="e.id" type="button" class="cd-segmento"
                                :aria-pressed="cli.contesto === e.id" @click="elegirContesto(e.id)">
                            {{ e.label }}<span v-if="cli.cuentas" class="cd-segmento-n">{{ n(cli.cuentas[e.cuenta]) }}</span>
                        </button>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="cd-tabla" :aria-busy="cli.cargando ? 'true' : 'false'">
                        <caption class="visually-hidden">Clientes a los que se les llamó {{ textoRango }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">Cliente</th>
                                <th scope="col">Teléfono</th>
                                <th v-if="! campana" scope="col">Campaña</th>
                                <th scope="col">Resultado</th>
                                <th scope="col" class="cd-num">Llamadas</th>
                                <th scope="col">Última llamada</th>
                                <th scope="col" class="cd-num" title="Tiempo hablado, sumando todas sus llamadas">Tiempo</th>
                                <th scope="col" class="cd-num" title="Lo que cobró el proveedor por sus llamadas, con la tarifa de Config. VoIP">Saldo consumido</th>
                                <th v-if="cli.conSaldo" scope="col" class="cd-num" title="Lo que debía el cliente cuando se cargó la llamada">Debe</th>
                            </tr>
                        </thead>
                        <tbody v-if="cli.cargando && ! cli.lista.length">
                            <tr v-for="m in 5" :key="'e' + m" class="cd-fila-esqueleto" aria-hidden="true">
                                <td v-for="k in columnasClientes" :key="k"><span class="cd-esqueleto"></span></td>
                            </tr>
                        </tbody>
                        <tbody v-else-if="cli.error">
                            <tr>
                                <td :colspan="columnasClientes" class="cd-vacio" role="alert">
                                    <div>No se pudieron cargar los clientes.</div>
                                    <button type="button" class="cd-boton cd-boton--suave mt-2" @click="cargarClientes(cli.pagina)">Reintentar</button>
                                </td>
                            </tr>
                        </tbody>
                        <tbody v-else-if="! cli.lista.length">
                            <tr>
                                <td :colspan="columnasClientes" class="cd-vacio">
                                    <template v-if="cli.buscar.trim() || cli.contesto">
                                        <div>Ningún cliente coincide con la búsqueda y el filtro.</div>
                                        <button type="button" class="cd-boton cd-boton--suave mt-2" @click="quitarFiltrosClientes">Quitar filtros</button>
                                    </template>
                                    <div v-else>No se le llamó a ningún cliente {{ textoRango }}.</div>
                                </td>
                            </tr>
                        </tbody>
                        <tbody v-else :class="{ 'cd-cargando': cli.cargando }">
                            <tr v-for="c in cli.lista" :key="c.id">
                                <td class="cd-cliente">
                                    <a v-if="c.client_id" :href="`/cliente/editar/${c.client_id}`" :title="c.cliente || ''">{{ c.cliente || `Cliente ${c.client_id}` }}</a>
                                    <span v-else class="cd-tenue">—</span>
                                </td>
                                <td class="cd-nowrap cd-numero">{{ formatoNumero(c.telefono) }}</td>
                                <td v-if="! campana">
                                    <div class="cd-campana" :class="'cd-c' + colorCampana(c.campana_id)">
                                        <span class="cd-punto" aria-hidden="true"></span>
                                        <span class="cd-campana-corta" :title="nombreCampana(c.campana_id)">{{ nombreCampana(c.campana_id) }}</span>
                                    </div>
                                </td>
                                <td class="cd-nowrap">
                                    <span class="cd-estado" :class="'cd-estado--' + c.resultado">
                                        <i class="fa" :class="infoResultado(c.resultado).icono" aria-hidden="true"></i>{{ infoResultado(c.resultado).label }}
                                    </span>
                                    <span v-if="c.marco_1" class="cd-marco" title="Marcó «1» para hablar con alguien">marcó 1</span>
                                    <span v-if="c.calificacion" class="cd-marco" title="Cómo calificó la atención de Mostrador">calificó {{ c.calificacion }} de 5</span>
                                </td>
                                <td class="cd-num">
                                    <button type="button" class="cd-enlace cd-num" :title="`Ver las llamadas de ${c.cliente || formatoNumero(c.telefono)}`" @click="verLlamadasDe(c)">
                                        {{ n(c.intentos) }}
                                    </button>
                                    <div v-if="c.contesto && c.intentos > 1" class="cd-tenue">{{ n(c.contestadas) }} contestada{{ c.contestadas === 1 ? '' : 's' }}</div>
                                </td>
                                <td class="cd-nowrap">
                                    <div>{{ soloFecha(c.ultimo) }}</div>
                                    <div class="cd-tenue">{{ soloHora(c.ultimo) }}</div>
                                </td>
                                <td class="cd-num">{{ c.segundos ? duracion(c.segundos) : '—' }}</td>
                                <td class="cd-num" :class="{ 'cd-cero': c.costo === 0 }">{{ c.costo === null ? '—' : dinero(c.costo) }}</td>
                                <td v-if="cli.conSaldo" class="cd-num">{{ c.saldo ? dinero(c.saldo) : '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="cd-pie" v-if="cli.total > cli.porPagina">
                    <span class="cd-tenue">Página {{ cli.pagina }} de {{ paginasClientes }}</span>
                    <div class="cd-paginas">
                        <button type="button" class="cd-boton" :disabled="cli.pagina <= 1 || cli.cargando" @click="cargarClientes(cli.pagina - 1)">‹ Anterior</button>
                        <button type="button" class="cd-boton" :disabled="cli.pagina >= paginasClientes || cli.cargando" @click="cargarClientes(cli.pagina + 1)">Siguiente ›</button>
                    </div>
                </div>
            </section>

            <!-- Las llamadas, para revisarlas y escucharlas -->
            <section class="cd-panel" ref="historial">
                <div class="cd-panel-cabeza">
                    <h2 class="cd-panel-titulo">Llamadas</h2>
                    <span class="cd-tenue" aria-live="polite">{{ n(totalLlamadas) }} llamada{{ totalLlamadas === 1 ? '' : 's' }}</span>
                </div>
                <div class="cd-filtros">
                    <label class="cd-buscar">
                        <i class="fa fa-search" aria-hidden="true"></i>
                        <span class="visually-hidden">Buscar</span>
                        <input type="search" class="form-control form-control-sm" placeholder="Cliente, número de cliente o teléfono"
                               v-model="filtros.buscar" @input="buscarConPausa">
                    </label>
                    <div class="cd-segmentos" role="group" aria-label="Resultado">
                        <button v-for="e in resultados" :key="e.id" type="button" class="cd-segmento"
                                :aria-pressed="filtros.resultado === e.id" @click="elegirResultado(e.id)">{{ e.label }}</button>
                    </div>
                    <label class="cd-interruptor">
                        <input type="checkbox" role="switch" v-model="filtros.marco_1" @change="cargarLlamadas(1)">
                        <span>Marcaron 1</span>
                    </label>
                    <label class="cd-interruptor">
                        <input type="checkbox" role="switch" v-model="filtros.con_grabacion" @change="cargarLlamadas(1)">
                        <span>Solo con grabación</span>
                    </label>
                    <button v-if="filtros.dia" type="button" class="cd-chip" @click="quitarDia" :aria-label="`Quitar el filtro del ${fechaLarga(filtros.dia)}`">
                        Solo el {{ fechaLarga(filtros.dia) }} <i class="fa fa-times" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="cd-tabla" :aria-busy="cargandoLlamadas ? 'true' : 'false'">
                        <caption class="visually-hidden">Llamadas de las campañas{{ filtros.dia ? ' del ' + fechaLarga(filtros.dia) : '' }}</caption>
                        <thead>
                            <tr>
                                <th scope="col" class="cd-col-play"><span class="visually-hidden">Grabación</span><i class="fa fa-headphones" aria-hidden="true" title="Grabación"></i></th>
                                <th scope="col">Fecha</th>
                                <th v-if="! campana" scope="col">Campaña</th>
                                <th scope="col">Cliente</th>
                                <th scope="col">Teléfono</th>
                                <th scope="col" class="cd-num">Intento</th>
                                <th scope="col" class="cd-num" title="Tiempo hablado (desde que contestaron)">Tiempo</th>
                                <th scope="col" class="cd-num" title="Lo que cobró el proveedor, con la tarifa de Config. VoIP">Saldo consumido</th>
                                <th scope="col">Resultado</th>
                            </tr>
                        </thead>
                        <tbody v-if="cargandoLlamadas && ! llamadas.length">
                            <tr v-for="m in 6" :key="'e' + m" class="cd-fila-esqueleto" aria-hidden="true">
                                <td v-for="k in columnasLlamadas" :key="k"><span class="cd-esqueleto"></span></td>
                            </tr>
                        </tbody>
                        <tbody v-else-if="errorLlamadas">
                            <tr>
                                <td :colspan="columnasLlamadas" class="cd-vacio" role="alert">
                                    <div>No se pudieron cargar las llamadas.</div>
                                    <button type="button" class="cd-boton cd-boton--suave mt-2" @click="cargarLlamadas(pagina)">Reintentar</button>
                                </td>
                            </tr>
                        </tbody>
                        <tbody v-else-if="! llamadas.length">
                            <tr>
                                <td :colspan="columnasLlamadas" class="cd-vacio">
                                    <template v-if="hayFiltros">
                                        <div>Ninguna llamada coincide con la búsqueda y los filtros.</div>
                                        <button type="button" class="cd-boton cd-boton--suave mt-2" @click="quitarFiltros">Quitar filtros</button>
                                    </template>
                                    <template v-else>
                                        <div>{{ noMarco }} {{ textoRango }}.</div>
                                        <button v-if="rangoActivo !== '30'" type="button" class="cd-boton cd-boton--suave mt-2" @click="rangoRapido('30')">Ver los últimos 30 días</button>
                                    </template>
                                </td>
                            </tr>
                        </tbody>
                        <tbody v-else :class="{ 'cd-cargando': cargandoLlamadas }">
                            <tr v-for="l in llamadas" :key="l.id" :class="{ 'cd-fila-actual': esActual(l) }">
                                <td class="cd-col-play">
                                    <button v-if="l.grabacion && puedeEscuchar" type="button" class="cd-play" :data-llamada="l.id"
                                            :class="{ 'cd-play--actual': esActual(l) }" @click="alternar(l)"
                                            :aria-label="(esActual(l) && sonando ? 'Pausar' : 'Escuchar') + ' la llamada del ' + soloFecha(l.inicio) + ' a las ' + soloHora(l.inicio)">
                                        <i class="fa" :class="esActual(l) && sonando ? 'fa-pause' : 'fa-play'" aria-hidden="true"></i>
                                    </button>
                                    <span v-else-if="l.tiene_grabacion" class="cd-sin-play" title="Grabada; no tienes permiso para escuchar grabaciones">
                                        <i class="fa fa-lock" aria-hidden="true"></i><span class="visually-hidden">Grabada, sin permiso para escucharla</span>
                                    </span>
                                    <span v-else-if="l.resultado === 'contestada' && datos && datos.central" class="cd-sin-play cd-sin-play--aviso" title="Se contestó y no hay grabación">
                                        <i class="fa fa-microphone-slash" aria-hidden="true"></i><span class="visually-hidden">Se contestó y no hay grabación</span>
                                    </span>
                                </td>
                                <td class="cd-nowrap">
                                    <div class="cd-fuerte">{{ soloFecha(l.inicio) }}</div>
                                    <div class="cd-tenue">{{ soloHora(l.inicio) }}</div>
                                </td>
                                <td v-if="! campana">
                                    <div class="cd-campana" :class="'cd-c' + colorCampana(l.campana_id)">
                                        <span class="cd-punto" aria-hidden="true"></span>
                                        <span class="cd-campana-corta" :title="nombreCampana(l.campana_id)">{{ nombreCampana(l.campana_id) }}</span>
                                    </div>
                                </td>
                                <td class="cd-cliente">
                                    <a v-if="l.client_id" :href="`/cliente/editar/${l.client_id}`" :title="l.cliente || ''">{{ l.cliente || `Cliente ${l.client_id}` }}</a>
                                    <span v-else class="cd-tenue">—</span>
                                </td>
                                <td class="cd-nowrap cd-numero">{{ formatoNumero(l.telefono) }}</td>
                                <td class="cd-num">{{ l.numero }} <span class="cd-tenue">de {{ Math.max(l.numero, l.de_intentos) }}</span></td>
                                <td class="cd-num cd-nowrap">{{ l.segundos ? duracion(l.segundos) : '—' }}</td>
                                <td class="cd-num cd-nowrap" :class="{ 'cd-cero': l.costo === 0 }">{{ l.costo === null ? '—' : dinero(l.costo) }}</td>
                                <td class="cd-nowrap">
                                    <span class="cd-estado" :class="'cd-estado--' + l.resultado">
                                        <i class="fa" :class="infoResultado(l.resultado).icono" aria-hidden="true"></i>{{ infoResultado(l.resultado).label }}
                                    </span>
                                    <span v-if="l.marco_1" class="cd-marco" title="Marcó «1» para hablar con alguien">marcó 1</span>
                                    <span v-if="l.calificacion" class="cd-marco" title="Cómo calificó la atención de Mostrador">calificó {{ l.calificacion }} de 5</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="cd-pie" v-if="totalLlamadas > porPagina">
                    <span class="cd-tenue">Página {{ pagina }} de {{ paginas }}</span>
                    <div class="cd-paginas">
                        <button type="button" class="cd-boton" :disabled="pagina <= 1 || cargandoLlamadas" @click="cargarLlamadas(pagina - 1)">‹ Anterior</button>
                        <button type="button" class="cd-boton" :disabled="pagina >= paginas || cargandoLlamadas" @click="cargarLlamadas(pagina + 1)">Siguiente ›</button>
                    </div>
                </div>
            </section>
        </div>

        <!-- Avisos para lector de pantalla -->
        <div class="visually-hidden" aria-live="polite">{{ anuncio }}</div>

        <!-- Reproductor fijo al fondo de la ventana: se sigue escuchando mientras se recorren las llamadas.
             Va fuera del layout (el contenedor del layout recorta lo que es «sticky»). -->
        <Teleport to="body">
            <aside v-if="actual" ref="reproductor" class="cd-reproductor" :class="{ 'cd-dark': darkMode }" :style="{ ...paleta, ...posicionReproductor }"
                   aria-label="Reproductor de la grabación" @keydown.esc="cerrarReproductor">
                <div class="cd-repro-info" :class="'cd-c' + colorCampana(actual.campana_id)">
                    <span class="cd-punto cd-punto--grande" aria-hidden="true"></span>
                    <div class="cd-repro-texto" :title="textoActual">
                        <div class="cd-fuerte cd-recorte">{{ actual.cliente || formatoNumero(actual.telefono) }}</div>
                        <div class="cd-tenue cd-recorte">{{ nombreCampana(actual.campana_id) }} · {{ soloFecha(actual.inicio) }} {{ soloHora(actual.inicio) }}</div>
                    </div>
                </div>
                <div class="cd-repro-audio">
                    <button type="button" class="cd-icono" :disabled="! hayAnterior" @click="saltar(-1)" title="Grabación anterior" aria-label="Grabación anterior">
                        <i class="fa fa-step-backward" aria-hidden="true"></i>
                    </button>
                    <audio ref="audio" controls preload="auto" :src="urlGrabacion(actual, false)" aria-label="Grabación de la llamada"
                           @play="sonando = true" @pause="sonando = false" @ended="sonando = false" @error="errorAudio = true"
                           @loadedmetadata="aplicarVelocidad"></audio>
                    <button type="button" class="cd-icono" :disabled="! haySiguiente" @click="saltar(1)" title="Siguiente grabación" aria-label="Siguiente grabación">
                        <i class="fa fa-step-forward" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="cd-repro-acciones">
                    <div class="cd-segmentos cd-segmentos--chico" role="group" aria-label="Velocidad">
                        <button v-for="v in velocidades" :key="v" type="button" class="cd-segmento" :aria-pressed="velocidad === v"
                                @click="cambiarVelocidad(v)">{{ String(v).replace('.', ',') }}×</button>
                    </div>
                    <a class="cd-icono" :href="urlGrabacion(actual, true)" title="Descargar" aria-label="Descargar la grabación"><i class="fa fa-download" aria-hidden="true"></i></a>
                    <button type="button" class="cd-icono" @click="cerrarReproductor" title="Cerrar (Esc)" aria-label="Cerrar el reproductor"><i class="fa fa-times" aria-hidden="true"></i></button>
                </div>
                <div v-if="errorAudio" class="cd-repro-error" role="alert">
                    No se pudo abrir esta grabación: ya no está en el servidor o el archivo está dañado.
                </div>
                <div v-else class="cd-repro-atajos cd-tenue">Espacio: pausa · ← →: 5 segundos · Esc: cerrar</div>
            </aside>
        </Teleport>
    </div>
</template>
<script>
import { darkMode } from '../../../hook/appConfig.js';
import { currentSearch } from '../../../hook/comunValues.js';
import { useTableUrlState } from '../../../hook/useTableUrlState.js';
import { PARAMETROS_DASHBOARD, urlDashboard } from './urlLista.js';
import { PALETA, OTRAS, variablesPaleta } from './colores.js';

// Cada campaña guarda su lugar (1–8) en la paleta de colores.js. Siempre va con su nombre (leyenda,
// chips, tabla). Más de 8 en una gráfica: las de menos llamadas van juntas en «Otras».
const ACENTO = { claro: '#246bc0', oscuro: '#6ea8f0' };
const MAX_SERIES = 8;

const RESULTADOS = {
    contestada:  { label: 'Contestó',     icono: 'fa-check' },
    no_contesto: { label: 'No contestó',  icono: 'fa-phone-slash' },
    ocupado:     { label: 'Ocupado',      icono: 'fa-ban' },
    fallida:     { label: 'Falló',        icono: 'fa-exclamation-triangle' },
    en_curso:    { label: 'Marcando',     icono: 'fa-phone-volume' },
    sin_dato:    { label: 'Sin dato',     icono: 'fa-question' },
};
const FILTRO_RESULTADO = ['', 'contestada', 'no_contestadas', 'no_contesto', 'ocupado', 'fallida'];
const LLAVE_VELOCIDAD = 'cobranza-dashboard-velocidad';
const FECHA = /^\d{4}-\d{2}-\d{2}$/;
const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

function isoLocal(fecha) {
    const d = new Date(fecha.getTime() - fecha.getTimezoneOffset() * 60000);
    return d.toISOString().slice(0, 10);
}

function haceDias(n) {
    const d = new Date(); d.setDate(d.getDate() - n);
    return isoLocal(d);
}

// Rangos rápidos: [desde, hasta] de hoy hacia atrás, este mes y el mes pasado.
function rangoDe(id) {
    const hoy = new Date();
    switch (id) {
        case 'hoy': return [haceDias(0), haceDias(0)];
        case '7':   return [haceDias(6), haceDias(0)];
        case '30':  return [haceDias(29), haceDias(0)];
        case 'mes': return [isoLocal(new Date(hoy.getFullYear(), hoy.getMonth(), 1)), haceDias(0)];
        case 'mes_pasado': return [
            isoLocal(new Date(hoy.getFullYear(), hoy.getMonth() - 1, 1)),
            isoLocal(new Date(hoy.getFullYear(), hoy.getMonth(), 0)),
        ];
        default: return null;
    }
}

function leerVelocidad() {
    try {
        const v = parseFloat(window.localStorage.getItem(LLAVE_VELOCIDAD));
        return [1, 1.5, 2].includes(v) ? v : 1;
    } catch {
        return 1;
    }
}

function escapar(t) {
    return String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

export default {
    name: 'CobranzaDashboard',

    props: {
        baseUrl:        { type: String, required: true },
        grabacionesUrl: { type: String, required: true },
        campanasUrl:    { type: String, default: '/cobranza/campanas' },
        voipUrl:        { type: String, default: '/cobranza/voip' },
        puedeEscuchar:  { type: Boolean, default: false },
        // 6-dic: la página de una campaña ({ id, nombre, color, desde }): el tablero fijo en ella.
        campana:        { type: Object, default: null },
    },

    setup() {
        // Rango, campañas y filtros en la URL (urlLista.js).
        const tablaUrl = useTableUrlState({ parametros: PARAMETROS_DASHBOARD });
        return { tablaUrl, darkMode };
    },

    data() {
        const q = new URLSearchParams(currentSearch());
        const f = v => (FECHA.test(v || '') ? v : null);
        // En la página de una campaña, por omisión desde que se creó.
        const inicioCampana = this.campana ? (f(this.campana.desde) || haceDias(29)) : null;
        return {
            rangosRapidos: [
                ...(this.campana ? [{ id: 'campana', label: 'Toda la campaña' }] : []),
                { id: 'hoy', label: 'Hoy' }, { id: '7', label: '7 días' }, { id: '30', label: '30 días' },
                { id: 'mes', label: 'Este mes' }, { id: 'mes_pasado', label: 'Mes pasado' },
            ],
            filtrosClientes: [
                { id: '', label: 'Todos', cuenta: 'todos' },
                { id: 'si', label: 'Contestaron', cuenta: 'contestaron' },
                { id: 'no', label: 'No contestaron', cuenta: 'no_contestaron' },
            ],
            resultados: [
                { id: '', label: 'Todas' },
                { id: 'contestada', label: 'Contestaron' },
                { id: 'no_contestadas', label: 'No contestaron' },
                { id: 'ocupado', label: 'Ocupado' },
                { id: 'fallida', label: 'Fallaron' },
            ],
            velocidades: [1, 1.5, 2],
            desde: f(q.get('desde')) || inicioCampana || haceDias(6),
            hasta: f(q.get('hasta')) || haceDias(0),
            elegidas: this.campana
                ? [this.campana.id]
                : String(q.get('campanas') || '').split(',').map(x => parseInt(x, 10)).filter(x => x > 0),
            metrica: 'realizadas',
            filtros: {
                buscar: '',
                resultado: FILTRO_RESULTADO.includes(q.get('resultado')) ? q.get('resultado') : '',
                marco_1: q.get('marco_1') === '1',
                con_grabacion: q.get('grabacion') === '1',
                dia: f(q.get('dia')),
            },
            cargando: false,
            errorCarga: false,
            datos: null,
            // Clientes (6-dic): contestaron / no contestaron; la búsqueda no va en la URL.
            cli: {
                contesto: '', buscar: '', lista: [], total: 0, pagina: 1, porPagina: 25,
                cuentas: null, conSaldo: false, cargando: false, error: false,
            },
            _pausaClientes: null,
            _pedidoClientes: 0,
            cargandoLlamadas: false,
            errorLlamadas: false,
            llamadas: [],
            totalLlamadas: 0,
            pagina: 1,
            porPagina: 25,
            actual: null,
            sonando: false,
            errorAudio: false,
            velocidad: leerVelocidad(),
            posicionReproductor: {},
            espacioReproductor: 0,
            anchoVentana: window.innerWidth,
            anuncio: '',
            _pausa: null,
            _pedido: 0,
            _pedidoDatos: 0,
        };
    },

    computed: {
        r() {
            return this.datos?.resumen || {};
        },
        modo() {
            return this.darkMode ? 'oscuro' : 'claro';
        },
        paleta() {
            return variablesPaleta(this.darkMode);
        },
        estiloRaiz() {
            return this.actual ? { ...this.paleta, paddingBottom: this.espacioReproductor + 'px' } : this.paleta;
        },
        porId() {
            const m = {};
            (this.datos?.campanas || []).forEach(c => { m[c.id] = c; });
            return m;
        },
        // El rango rápido se marca por las fechas, venga de un botón, de la dirección o a mano.
        rangoActivo() {
            const rg = this.rangosRapidos.find(x => {
                const [d, h] = this.rangoRapidoDe(x.id);
                return d === this.desde && h === this.hasta;
            });
            return rg ? rg.id : null;
        },
        // La campaña de la página, con lo que trae el tablero (tipo y estado de hoy).
        laCampana() {
            return this.campana ? { ...this.campana, ...(this.porId[this.campana.id] || {}) } : null;
        },
        noMarco() {
            return this.campana ? 'La campaña no marcó' : 'Ninguna campaña marcó';
        },
        hayTarifa() {
            return this.datos?.tarifa?.minuto !== null && this.datos?.tarifa?.minuto !== undefined;
        },
        notaCosto() {
            if (! this.datos) return '';
            const t = this.datos.tarifa || {};
            if (! this.hayTarifa) return 'sin tarifa del proveedor';
            if (this.datos.central === false) return 'sin central: no hay duración';
            const cobro = { 1: 'por segundo', 6: 'cada 6 s', 30: 'cada 30 s', 60: 'por minuto' }[t.cobro_segundos] || '';
            const tarifa = `${this.dinero(t.minuto)}/min ${cobro}`.trim();
            if (this.r.costo_prom === null) return `ninguna se contestó · ${tarifa}`;
            const faltan = this.r.contestadas_sin_costo ? ` · ${this.n(this.r.contestadas_sin_costo)} sin duración` : '';
            return `${this.dinero(this.r.costo_prom)} por contestada · ${tarifa}${faltan}`;
        },
        columnasLlamadas() {
            return this.campana ? 8 : 9;
        },
        columnasClientes() {
            return 8 - (this.campana ? 1 : 0) + (this.cli.conSaldo ? 1 : 0);
        },
        paginasClientes() {
            return Math.max(1, Math.ceil(this.cli.total / this.cli.porPagina));
        },
        textoRango() {
            const d = this.datos;
            if (! d) return '';
            return d.desde === d.hasta ? `el ${this.fechaLarga(d.desde)}` : `entre el ${this.fechaLarga(d.desde)} y el ${this.fechaLarga(d.hasta)}`;
        },
        totalEnRango() {
            return (this.datos?.campanas || []).reduce((s, c) => s + c.en_rango, 0);
        },
        // Chips: las que marcaron en el rango, las activas y las elegidas; las demás, en «Otra campaña…».
        chips() {
            return (this.datos?.campanas || [])
                .filter(c => c.en_rango > 0 || c.estado === 'activa' || this.elegidas.includes(c.id))
                .sort((a, b) => b.en_rango - a.en_rango || b.id - a.id);
        },
        otrasCampanas() {
            const enChips = new Set(this.chips.map(c => c.id));
            return (this.datos?.campanas || []).filter(c => ! enChips.has(c.id));
        },
        noContestaron() {
            return (this.r.no_contesto || 0) + (this.r.ocupado || 0) + (this.r.fallida || 0);
        },
        desgloseNoContestaron() {
            if (! this.datos) return '';
            if (! this.noContestaron) return this.r.realizadas ? 'todas las terminadas se contestaron' : '—';
            return this.desglose(this.r) || 'timbró y nadie contestó';
        },

        // ── Gráfica por día: una serie por campaña, con su color ──
        seriesDiaCompletas() {
            const dias = this.datos?.por_dia || [];
            const clave = this.metrica;
            return (this.datos?.por_campana || [])
                .map(c => ({ id: c.id, name: c.nombre, lugar: c.color, data: dias.map(d => d[clave][c.id] || 0) }))
                .map(s => ({ ...s, total: s.data.reduce((a, b) => a + b, 0) }))
                .filter(s => s.total > 0)
                .sort((a, b) => b.total - a.total);
        },
        // Con su lugar de la paleta; más de 8: las de menos llamadas juntas en «Otras» (gris).
        seriesDiaInfo() {
            const todas = this.seriesDiaCompletas;
            if (todas.length <= MAX_SERIES) return todas;
            const visibles = todas.slice(0, MAX_SERIES - 1);
            const resto = todas.slice(MAX_SERIES - 1);
            return [...visibles, {
                id: 0, name: `Otras (${resto.length})`, lugar: 0,
                data: resto[0].data.map((_, i) => resto.reduce((s, x) => s + x.data[i], 0)),
            }];
        },
        // A la gráfica solo nombre y datos (ApexCharts lee «color» de cada serie).
        seriesDia() {
            return this.seriesDiaInfo.map(s => ({ name: s.name, data: s.data }));
        },
        coloresDia() {
            return this.seriesDiaInfo.map(s => (s.lugar ? PALETA[this.modo][s.lugar - 1] : OTRAS[this.modo]));
        },
        resumenGraficaDia() {
            const total = this.metrica === 'contestadas' ? this.r.contestadas : this.r.realizadas;
            const partes = this.seriesDia.map(s => `${s.name}: ${s.data.reduce((a, b) => a + b, 0)}`).join('; ');
            return `Llamadas ${this.metrica} por día ${this.textoRango}: ${total ?? 0} en total. ${partes}. El detalle está en la tabla «Por campaña».`;
        },
        opcionesDia() {
            const oscuro = this.darkMode;
            const tinta = oscuro ? '#c3c2b7' : '#52514e';
            const superficie = oscuro ? '#2a3042' : '#ffffff';
            const dias = this.datos?.por_dia || [];
            const series = this.seriesDia;
            const colores = this.coloresDia;
            // Una fecha cada tantos días: con 30 juntas no se lee ninguna (en celular caben 5).
            const paso = Math.max(1, Math.ceil(dias.length / (this.anchoVentana < 768 ? 5 : 10)));
            return {
                chart: {
                    stacked: true, toolbar: { show: false }, fontFamily: 'inherit', background: 'transparent',
                    animations: { enabled: false }, zoom: { enabled: false },
                    events: { dataPointSelection: (e, ctx, cfg) => this.verDia(dias[cfg.dataPointIndex]?.fecha) },
                },
                theme: { mode: oscuro ? 'dark' : 'light' },
                colors: colores,
                plotOptions: { bar: { columnWidth: dias.length > 20 ? '72%' : '48%', borderRadius: 4, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last' } },
                stroke: { show: true, width: 2, colors: [superficie] },
                dataLabels: { enabled: false },
                legend: { show: false },
                grid: { borderColor: oscuro ? '#3a4055' : '#ebebe8', yaxis: { lines: { show: true } }, padding: { left: 4, right: 4 } },
                xaxis: {
                    categories: dias.map((x, i) => (i % paso === 0 || i === dias.length - 1 ? this.fechaCorta(x.fecha) : '')),
                    labels: { style: { colors: tinta }, rotate: 0, hideOverlappingLabels: false, trim: false },
                    axisBorder: { show: false }, axisTicks: { show: false },
                    tooltip: { enabled: false },
                },
                yaxis: { labels: { style: { colors: tinta }, formatter: v => Math.round(v) }, forceNiceScale: true, min: 0 },
                tooltip: {
                    shared: true, intersect: false, theme: oscuro ? 'dark' : 'light',
                    // Solo las campañas que marcaron ese día, con su color y el total.
                    custom: ({ dataPointIndex }) => {
                        const filas = series
                            .map((s, i) => ({ s, i, v: s.data[dataPointIndex] || 0 }))
                            .filter(x => x.v > 0)
                            .sort((a, b) => b.v - a.v);
                        const total = filas.reduce((t, x) => t + x.v, 0);
                        const cuerpo = filas.map(x => `<div class="cd-tip-fila"><span class="cd-tip-punto" style="background:${colores[x.i]}"></span>`
                            + `<span class="cd-tip-nombre">${escapar(x.s.name)}</span><span class="cd-tip-n">${x.v}</span></div>`).join('');
                        return `<div class="cd-tip"><div class="cd-tip-titulo">${escapar(this.fechaLarga(dias[dataPointIndex]?.fecha))}</div>`
                            + (cuerpo || '<div class="cd-tip-vacio">Sin llamadas</div>')
                            + (filas.length > 1 ? `<div class="cd-tip-fila cd-tip-total"><span class="cd-tip-nombre">Total</span><span class="cd-tip-n">${total}</span></div>` : '')
                            + '</div>';
                    },
                },
                states: { hover: { filter: { type: 'darken', value: 0.9 } }, active: { filter: { type: 'none' } } },
            };
        },

        // ── Gráfica por hora: de las que terminaron, qué parte se contestó ──
        horas() {
            const h = (this.datos?.por_hora || []).filter(x => x.realizadas > 0);
            if (! h.length) return [];
            const min = h[0].hora;
            const max = h[h.length - 1].hora;
            return this.datos.por_hora.filter(x => x.hora >= min && x.hora <= max);
        },
        seriesHora() {
            return [{ name: 'Contestadas', data: this.horas.map(x => x.contestadas_pct ?? 0) }];
        },
        // Una sola campaña elegida: su color; si no, el azul del tablero.
        colorHora() {
            const una = this.elegidas.length === 1 ? this.porId[this.elegidas[0]] : null;
            return una ? PALETA[this.modo][una.color - 1] : ACENTO[this.modo];
        },
        resumenGraficaHora() {
            const mejor = [...this.horas].filter(x => x.contestadas_pct !== null).sort((a, b) => b.contestadas_pct - a.contestadas_pct)[0];
            return mejor
                ? `Porcentaje de llamadas contestadas por hora ${this.textoRango}. La mejor hora: ${mejor.hora}:00, con ${mejor.contestadas_pct}% (${mejor.contestadas} de ${mejor.realizadas}).`
                : `Sin llamadas terminadas ${this.textoRango}.`;
        },
        opcionesHora() {
            const oscuro = this.darkMode;
            const tinta = oscuro ? '#c3c2b7' : '#52514e';
            const horas = this.horas;
            return {
                chart: { toolbar: { show: false }, fontFamily: 'inherit', background: 'transparent', animations: { enabled: false }, zoom: { enabled: false } },
                theme: { mode: oscuro ? 'dark' : 'light' },
                colors: [this.colorHora],
                plotOptions: { bar: { columnWidth: horas.length > 10 ? '70%' : '50%', borderRadius: 4, borderRadiusApplication: 'end' } },
                dataLabels: { enabled: false },
                legend: { show: false },
                grid: { borderColor: oscuro ? '#3a4055' : '#ebebe8', yaxis: { lines: { show: true } }, padding: { left: 4, right: 4 } },
                xaxis: {
                    categories: horas.map(x => String(x.hora)),
                    title: { text: 'hora del día', style: { color: tinta, fontWeight: 400, fontSize: '11px' } },
                    labels: { style: { colors: tinta }, rotate: 0 },
                    axisBorder: { show: false }, axisTicks: { show: false }, tooltip: { enabled: false },
                },
                yaxis: { min: 0, max: 100, tickAmount: 4, labels: { style: { colors: tinta }, formatter: v => `${Math.round(v)}%` } },
                tooltip: {
                    theme: oscuro ? 'dark' : 'light',
                    custom: ({ dataPointIndex }) => {
                        const x = horas[dataPointIndex];
                        if (! x) return '';
                        const pct = x.contestadas_pct === null ? 'ninguna terminó' : `${x.contestadas_pct}% contestadas`;
                        return `<div class="cd-tip"><div class="cd-tip-titulo">${x.hora}:00 – ${x.hora}:59</div>`
                            + `<div class="cd-tip-fila"><span class="cd-tip-nombre">${pct}</span></div>`
                            + `<div class="cd-tip-fila cd-tip-total"><span class="cd-tip-nombre">${x.contestadas} de ${x.realizadas} llamada${x.realizadas === 1 ? '' : 's'}</span></div></div>`;
                    },
                },
                states: { hover: { filter: { type: 'darken', value: 0.9 } }, active: { filter: { type: 'none' } } },
            };
        },

        paginas() {
            return Math.max(1, Math.ceil(this.totalLlamadas / this.porPagina));
        },
        hayFiltros() {
            const f = this.filtros;
            return !! (f.buscar.trim() || f.resultado || f.marco_1 || f.con_grabacion || f.dia);
        },
        conGrabacion() {
            return this.puedeEscuchar ? this.llamadas.filter(l => l.grabacion) : [];
        },
        indiceActual() {
            return this.conGrabacion.findIndex(l => l.id === this.actual?.id);
        },
        // Anterior/siguiente siguen en la otra página cuando esta se acaba.
        hayAnterior() {
            return this.indiceActual > 0 || (this.indiceActual === 0 && this.pagina > 1);
        },
        haySiguiente() {
            const i = this.indiceActual;
            return (i >= 0 && i < this.conGrabacion.length - 1) || (i === this.conGrabacion.length - 1 && this.pagina < this.paginas);
        },
        textoActual() {
            const a = this.actual;
            if (! a) return '';
            return `${a.cliente || this.formatoNumero(a.telefono)} · ${this.nombreCampana(a.campana_id)}`;
        },
    },

    watch: {
        errorAudio() {
            this.$nextTick(() => this.colocarReproductor());
        },
    },

    mounted() {
        this.recargarTodo();
        window.addEventListener('resize', this.alCambiarVentana);
        document.addEventListener('keydown', this.atajos);
        // Abrir o cerrar el menú lateral cambia el ancho del tablero sin cambiar la ventana.
        if (window.ResizeObserver) {
            this._observador = new ResizeObserver(() => this.colocarReproductor());
            this._observador.observe(this.$refs.raiz);
        }
    },

    beforeUnmount() {
        clearTimeout(this._pausa);
        clearTimeout(this._pausaClientes);
        this.$refs.audio?.pause();
        window.removeEventListener('resize', this.alCambiarVentana);
        document.removeEventListener('keydown', this.atajos);
        this._observador?.disconnect();
    },

    methods: {
        params(extra = {}) {
            const p = { desde: this.desde, hasta: this.hasta, ...extra };
            if (this.elegidas.length) p.campanas = this.elegidas.join(',');
            return new URLSearchParams(p);
        },

        async pedir(ruta, params) {
            const r = await fetch(`${this.baseUrl}/${ruta}?${params}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (! r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        },

        // La dirección de la página guarda lo que se está viendo: F5 o un enlace compartido abren lo
        // mismo. La búsqueda no se guarda (convención del sistema).
        // En la página de una campaña la campaña ya va en la ruta y el rango por omisión es toda la campaña.
        recordarEnUrl() {
            this.tablaUrl.guardar(urlDashboard({
                rangoActivo: this.rangoActivo, desde: this.desde, hasta: this.hasta,
                elegidas: this.campana ? [] : this.elegidas, filtros: this.filtros,
                rangoPorOmision: this.campana ? 'campana' : '7',
            }));
        },

        rangoRapidoDe(id) {
            if (id === 'campana') return [FECHA.test(this.campana?.desde || '') ? this.campana.desde : haceDias(29), haceDias(0)];
            return rangoDe(id);
        },

        recargarTodo() {
            if (this.filtros.dia && (this.filtros.dia < this.desde || this.filtros.dia > this.hasta)) this.filtros.dia = null;
            this.cargar();
            this.cargarClientes(1);
            this.cargarLlamadas(1);
        },

        // ── Clientes (6-dic) ──
        async cargarClientes(pagina) {
            const pedido = ++this._pedidoClientes;
            const c = this.cli;
            c.cargando = true;
            const extra = { pagina, por_pagina: c.porPagina };
            if (c.buscar.trim()) extra.buscar = c.buscar.trim();
            if (c.contesto) extra.contesto = c.contesto;
            try {
                const r = await this.pedir('clientes', this.params(extra));
                if (pedido !== this._pedidoClientes) return;
                c.lista = r.clientes || [];
                c.total = r.total || 0;
                c.pagina = r.pagina || 1;
                c.cuentas = r.cuentas || null;
                c.conSaldo = !! r.con_saldo;
                c.error = false;
            } catch {
                if (pedido === this._pedidoClientes) c.error = true;
            } finally {
                if (pedido === this._pedidoClientes) c.cargando = false;
            }
        },

        buscarClientesConPausa() {
            clearTimeout(this._pausaClientes);
            this._pausaClientes = setTimeout(() => this.cargarClientes(1), 350);
        },

        elegirContesto(id) {
            this.cli.contesto = id;
            this.cargarClientes(1);
        },

        quitarFiltrosClientes() {
            this.cli.contesto = '';
            this.cli.buscar = '';
            this.cargarClientes(1);
        },

        // Las llamadas de un cliente: se busca por su número de cliente (o su teléfono) abajo.
        verLlamadasDe(c) {
            this.filtros.buscar = String(c.client_id || c.telefono || '');
            this.filtros.resultado = '';
            this.filtros.dia = null;
            this.cargarLlamadas(1);
            this.$refs.historial?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        },

        async cargar() {
            const pedido = ++this._pedidoDatos;
            this.cargando = true;
            try {
                const datos = await this.pedir('data', this.params());
                if (pedido !== this._pedidoDatos) return;
                this.datos = datos;
                // Lo que pidió la dirección y ya no existe se suelta.
                this.elegidas = datos.elegidas || [];
                this.errorCarga = false;
            } catch {
                if (pedido === this._pedidoDatos) this.errorCarga = true;
            } finally {
                if (pedido === this._pedidoDatos) this.cargando = false;
            }
        },

        async cargarLlamadas(pagina) {
            const pedido = ++this._pedido;   // solo cuenta la respuesta del último pedido
            this.cargandoLlamadas = true;
            this.recordarEnUrl();
            const f = this.filtros;
            const extra = { pagina, por_pagina: this.porPagina };
            if (f.buscar.trim()) extra.buscar = f.buscar.trim();
            if (f.resultado) extra.resultado = f.resultado;
            if (f.marco_1) extra.marco_1 = 1;
            if (f.con_grabacion) extra.con_grabacion = 1;
            if (f.dia) extra.dia = f.dia;
            try {
                const r = await this.pedir('llamadas', this.params(extra));
                if (pedido !== this._pedido) return false;
                this.llamadas = r.llamadas || [];
                this.totalLlamadas = r.total || 0;
                this.pagina = r.pagina || 1;
                this.errorLlamadas = false;
                return true;
            } catch {
                if (pedido !== this._pedido) return false;
                this.errorLlamadas = true;
                return false;
            } finally {
                if (pedido === this._pedido) this.cargandoLlamadas = false;
            }
        },

        buscarConPausa() {
            clearTimeout(this._pausa);
            this._pausa = setTimeout(() => this.cargarLlamadas(1), 350);
        },

        rangoRapido(id) {
            [this.desde, this.hasta] = this.rangoRapidoDe(id);
            this.recargarTodo();
        },

        fechasAMano() {
            if (! this.desde || ! this.hasta) return;
            this.recargarTodo();
        },

        // ── Campañas que se ven ──
        elegirTodas() {
            if (! this.elegidas.length) return;
            this.elegidas = [];
            this.recargarTodo();
        },

        alternarCampana(id) {
            this.elegidas = this.elegidas.includes(id) ? this.elegidas.filter(x => x !== id) : [...this.elegidas, id];
            this.recargarTodo();
        },

        soloCampana(id) {
            this.elegidas = [id];
            this.recargarTodo();
            this.anuncio = `Solo se ve «${this.nombreCampana(id)}».`;
        },

        agregarCampana(e) {
            const id = parseInt(e.target.value, 10);
            e.target.value = '';
            if (id > 0 && ! this.elegidas.includes(id)) {
                this.elegidas = [...this.elegidas, id];
                this.recargarTodo();
            }
        },

        // Tocar una barra deja el rango como está y solo filtra las llamadas a ese día.
        verDia(fecha) {
            if (! fecha) return;
            this.filtros.dia = this.filtros.dia === fecha ? null : fecha;
            this.cargarLlamadas(1);
            if (this.filtros.dia) this.$refs.historial?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        },

        quitarDia() {
            this.filtros.dia = null;
            this.cargarLlamadas(1);
        },

        verResultado(id) {
            this.filtros.resultado = id;
            this.cargarLlamadas(1);
            this.$refs.historial?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        },

        elegirResultado(id) {
            this.filtros.resultado = id;
            this.cargarLlamadas(1);
        },

        quitarFiltros() {
            this.filtros = { buscar: '', resultado: '', marco_1: false, con_grabacion: false, dia: null };
            this.cargarLlamadas(1);
        },

        alCambiarVentana() {
            this.anchoVentana = window.innerWidth;
            this.colocarReproductor();
        },

        // ── Reproductor ──
        esActual(l) {
            return !! this.actual && this.actual.id === l.id;
        },

        alternar(l) {
            if (this.esActual(l)) {
                const a = this.$refs.audio;
                if (a) a.paused ? a.play().catch(() => {}) : a.pause();
                return;
            }
            this.reproducir(l);
        },

        reproducir(l) {
            this.errorAudio = false;
            this.actual = l;
            this.anuncio = `Reproduciendo la llamada del ${this.soloFecha(l.inicio)} a las ${this.soloHora(l.inicio)}, ${l.cliente || this.formatoNumero(l.telefono)}.`;
            this.$nextTick(() => {
                this.colocarReproductor();
                const a = this.$refs.audio;
                if (! a) return;
                a.load();
                a.play().catch(() => {});
            });
        },

        async saltar(paso) {
            const i = this.indiceActual;
            const lista = this.conGrabacion;
            if (lista[i + paso]) return this.reproducir(lista[i + paso]);
            const otra = this.pagina + paso;
            if (otra < 1 || otra > this.paginas) return;
            if (await this.cargarLlamadas(otra)) {
                const nueva = this.conGrabacion;
                const l = paso > 0 ? nueva[0] : nueva[nueva.length - 1];
                if (l) this.reproducir(l);
            }
        },

        cerrarReproductor() {
            if (! this.actual) return;
            const id = this.actual.id;
            this.$refs.audio?.pause();
            this.actual = null;
            this.sonando = false;
            this.anuncio = 'Reproductor cerrado.';
            this.$nextTick(() => {
                const boton = [...(this.$refs.raiz?.querySelectorAll('.cd-play[data-llamada]') || [])].find(b => b.dataset.llamada === String(id));
                boton?.focus();
            });
        },

        // Fijo al fondo de la ventana, alineado con el tablero. En escritorio deja libre la esquina
        // de JARVIS y la ayuda; en celular va arriba de la barra de módulos de abajo.
        colocarReproductor() {
            const raiz = this.$refs.raiz;
            if (! raiz || ! this.actual) return;
            const caja = raiz.getBoundingClientRect();
            const barra = document.getElementById('mnav-rail');
            const altoBarra = barra && barra.offsetParent !== null ? barra.getBoundingClientRect().height : 0;
            const abajo = Math.round(altoBarra) + 12;
            const libre = window.innerWidth > 992 ? 150 : 0;
            const ancho = Math.max(280, Math.min(caja.width, window.innerWidth - caja.left - libre - 12));
            this.posicionReproductor = window.innerWidth < 768
                ? { left: '8px', right: '8px', width: 'auto', bottom: `${abajo}px` }
                : { left: `${Math.round(caja.left)}px`, width: `${Math.round(ancho)}px`, bottom: `${abajo}px` };
            this.$nextTick(() => {
                const alto = this.$refs.reproductor?.getBoundingClientRect().height || 0;
                this.espacioReproductor = Math.ceil(alto + abajo + 16);
            });
        },

        atajos(e) {
            if (! this.actual || e.ctrlKey || e.metaKey || e.altKey) return;
            const dentro = e.target.closest?.('input, textarea, select, [contenteditable="true"]');
            if (e.key === 'Escape') { this.cerrarReproductor(); return; }
            if (dentro) return;
            const a = this.$refs.audio;
            if (! a) return;
            if (e.key === ' ' && ! e.target.closest?.('button, a, audio')) {
                e.preventDefault();
                a.paused ? a.play().catch(() => {}) : a.pause();
            } else if ((e.key === 'ArrowLeft' || e.key === 'ArrowRight') && ! e.target.closest?.('audio')) {
                e.preventDefault();
                a.currentTime = Math.max(0, a.currentTime + (e.key === 'ArrowLeft' ? -5 : 5));
            }
        },

        aplicarVelocidad() {
            if (this.$refs.audio) this.$refs.audio.playbackRate = this.velocidad;
        },

        cambiarVelocidad(v) {
            this.velocidad = v;
            this.aplicarVelocidad();
            try { window.localStorage.setItem(LLAVE_VELOCIDAD, String(v)); } catch { /* solo no se recuerda */ }
        },

        urlGrabacion(l, descargar) {
            return `${this.grabacionesUrl}/${encodeURIComponent(l.grabacion)}` + (descargar ? '?descargar=1' : '');
        },

        // ── Formato ──
        n(v) {
            return Number(v || 0).toLocaleString('es-MX');
        },

        dinero(v) {
            return Number(v || 0).toLocaleString('es-MX', { style: 'currency', currency: 'MXN', minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

        desglose(x) {
            const partes = [];
            if (x.ocupado) partes.push(`${this.n(x.ocupado)} ocupado`);
            if (x.fallida) partes.push(`${this.n(x.fallida)} ${x.fallida === 1 ? 'falló' : 'fallaron'}`);
            return partes.join(' · ');
        },

        textoAvance(c) {
            const h = c.hoy;
            const partes = [h.por_marcar ? `${this.n(h.por_marcar)} por marcar` : `${this.n(h.clientes)} cliente${h.clientes === 1 ? '' : 's'}, ninguno por marcar`];
            if (c.solo_deudores && h.pagaron) partes.push(`${this.n(h.pagaron)} ya pagaron`);
            return partes.join(' · ');
        },

        colorCampana(id) {
            return this.porId[id]?.color || 1;
        },

        nombreCampana(id) {
            return this.porId[id]?.nombre || 'Campaña borrada';
        },

        infoResultado(r) {
            return RESULTADOS[r] || RESULTADOS.sin_dato;
        },

        formatoNumero(n) {
            const d = String(n || '').replace(/\D/g, '');
            if (d.length === 10) return `${d.slice(0, 2)} ${d.slice(2, 6)} ${d.slice(6)}`;
            return n || '—';
        },

        duracion(seg) {
            if (seg === null || seg === undefined) return '—';
            const s = Math.round(seg);
            const h = Math.floor(s / 3600);
            const m = Math.floor((s % 3600) / 60);
            const ss = String(s % 60).padStart(2, '0');
            return h ? `${h}:${String(m).padStart(2, '0')}:${ss}` : `${m}:${ss}`;
        },

        fechaCorta(iso) {
            if (! iso) return '';
            const [, m, d] = iso.slice(0, 10).split('-');
            return `${d}/${m}`;
        },

        fechaLarga(iso) {
            if (! iso) return '';
            const [a, m, d] = iso.slice(0, 10).split('-');
            return `${parseInt(d, 10)} ${MESES[parseInt(m, 10) - 1]} ${a}`;
        },

        soloFecha(iso) {
            if (! iso) return '';
            const [a, m, d] = iso.slice(0, 10).split('-');
            return `${d}/${m}/${a}`;
        },

        soloHora(iso) {
            return iso ? iso.slice(11, 16) : '';
        },

        nombreTipo(t) {
            return { cobranza: 'Cobranza', aviso: 'Aviso', anuncio: 'Anuncio', corte: 'Corte', calificacion: 'Calificación de atención' }[t] || 'Campaña';
        },

        nombreEstado(e) {
            return { borrador: 'Borrador', activa: 'Activa', pausada: 'En pausa', completada: 'Terminada' }[e] || e;
        },
    },
};
</script>

<style scoped>
.cd, .cd-reproductor {
    --cd-tinta: #1f2937; --cd-tenue: #5f6774; --cd-borde: #e6e8ec; --cd-cabecera: #f8f9fb;
    --cd-superficie: #ffffff; --cd-hover: #f5f7fa; --cd-acento: #246bc0; --cd-acento-suave: #e8f1fc;
    --cd-alerta: #b42318; --cd-sombra: 0 1px 2px rgba(16, 24, 40, .05);
    /* --cd-c1 … --cd-c8 (paleta de campañas) llegan en el style, de colores.js */
    color: var(--cd-tinta);
}
.cd.cd-dark, .cd-reproductor.cd-dark {
    --cd-tinta: #e5e7eb; --cd-tenue: #aab1bc; --cd-borde: rgba(255,255,255,.1); --cd-cabecera: rgba(255,255,255,.04);
    --cd-superficie: #2a3042; --cd-hover: rgba(255,255,255,.05); --cd-acento: #6ea8f0; --cd-acento-suave: rgba(57,135,229,.18);
    --cd-alerta: #fda29b; --cd-sombra: none;
}
.cd-c1 { --c: var(--cd-c1); } .cd-c2 { --c: var(--cd-c2); } .cd-c3 { --c: var(--cd-c3); } .cd-c4 { --c: var(--cd-c4); }
.cd-c5 { --c: var(--cd-c5); } .cd-c6 { --c: var(--cd-c6); } .cd-c7 { --c: var(--cd-c7); } .cd-c8 { --c: var(--cd-c8); }
.cd ::selection { background: var(--cd-acento-suave); color: var(--cd-tinta); }

/* Encabezado */
.cd-cabecera { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 16px; }
.cd-titulo { margin: 0; font-size: 1.25rem; line-height: 1.3; font-weight: 600; color: var(--cd-tinta); }
.cd-sub { margin: 4px 0 0; font-size: 13px; color: var(--cd-tenue); }
.cd-nota-atencion { margin: 6px 0 0; font-size: 13px; color: var(--cd-tenue); }
.cd-nota-atencion .fa { color: #d97706; margin-right: 4px; }
.cd-dark .cd-nota-atencion .fa { color: #fbbf24; }
.cd-nota-atencion strong { color: var(--cd-tinta); font-size: 14px; }
/* Página de una campaña (6-dic): su nombre con su color */
.cd-titulo--campana { display: flex; align-items: center; gap: 10px; min-width: 0; overflow-wrap: anywhere; }

/* Las secciones en columna: en la página de una campaña los clientes suben después del resumen. */
.cd-secciones { display: flex; flex-direction: column; }
.cd-secciones > .cd-primero { order: -2; }
.cd-secciones > .cd-arriba { order: -1; }
.cd-rango { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.cd-fechas { display: inline-flex; align-items: center; gap: 6px; }
.cd-fecha { margin: 0; }
.cd-fecha input { width: auto; font-variant-numeric: tabular-nums; }

/* Controles segmentados (rango, métrica, resultado, velocidad) */
.cd-segmentos { display: inline-flex; padding: 2px; border-radius: 8px; background: var(--cd-cabecera); border: 1px solid var(--cd-borde); max-width: 100%; overflow-x: auto; scrollbar-width: none; }
.cd-segmentos::-webkit-scrollbar { display: none; }
.cd-segmento {
    border: 0; background: transparent; color: var(--cd-tenue); font-size: 12.5px; font-weight: 500;
    padding: 5px 12px; border-radius: 6px; cursor: pointer; white-space: nowrap; transition: background .15s, color .15s;
}
.cd-segmento:hover { color: var(--cd-tinta); }
.cd-segmento[aria-pressed="true"] { background: var(--cd-superficie); color: var(--cd-tinta); box-shadow: 0 1px 2px rgba(16,24,40,.12); }
.cd-dark .cd-segmento[aria-pressed="true"] { background: rgba(255,255,255,.12); box-shadow: none; }
.cd-segmentos--chico .cd-segmento { padding: 4px 10px; font-size: 12px; font-variant-numeric: tabular-nums; }

/* Campañas: chips con su color */
.cd-campanas { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 16px; }
.cd-cchip {
    display: inline-flex; align-items: center; gap: 8px; max-width: 280px; min-height: 32px;
    border: 1px solid var(--cd-borde); background: var(--cd-superficie); color: var(--cd-tinta);
    border-radius: 999px; padding: 4px 12px; font-size: 13px; font-weight: 500; cursor: pointer;
    transition: background .15s, border-color .15s, color .15s;
}
.cd-cchip:hover { border-color: var(--cd-tenue); }
.cd-cchip[aria-pressed="true"] { background: var(--cd-acento-suave); border-color: var(--cd-acento); }
.cd-campanas:has(.cd-cchip[aria-pressed="true"]:not(:first-child)) .cd-cchip[aria-pressed="false"] { color: var(--cd-tenue); }
.cd-cchip-nombre { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-width: 0; }
.cd-cchip-n { font-size: 12px; font-weight: 600; color: var(--cd-tenue); font-variant-numeric: tabular-nums; }
.cd-cchip-esqueleto { width: 120px; height: 32px; border-radius: 999px; }
.cd-otra { margin: 0; }
.cd-otra select {
    min-height: 32px; border-radius: 999px; font-size: 13px; max-width: 240px; cursor: pointer;
    color: var(--cd-tenue); background-color: var(--cd-superficie); border: 1px dashed var(--cd-borde);
}
.cd-dark .cd-otra select { color-scheme: dark; }
.cd-punto { width: 10px; height: 10px; border-radius: 50%; background: var(--c, var(--cd-tenue)); flex: none; }
.cd-punto--grande { width: 12px; height: 12px; border-radius: 4px; }

/* Resumen: una sola banda, no cinco tarjetas */
.cd-resumen {
    display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); margin-bottom: 16px; overflow: hidden;
    background: var(--cd-superficie); border: 1px solid var(--cd-borde); border-radius: 10px; box-shadow: var(--cd-sombra);
}
.cd-cifra { display: block; padding: 14px 18px; min-width: 0; text-align: left; }
.cd-cifra + .cd-cifra { border-left: 1px solid var(--cd-borde); }
.cd-cifra > span { display: block; }
.cd-cifra-label { font-size: 12.5px; color: var(--cd-tenue); }
.cd-cifra-valor { font-size: 1.5rem; font-weight: 600; line-height: 1.25; margin-top: 2px; font-variant-numeric: tabular-nums; min-height: 1.875rem; }
.cd-cifra-nota { font-size: 12px; color: var(--cd-tenue); min-height: 18px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cd-cifra--accion { border: 0; background: transparent; color: inherit; font: inherit; cursor: default; }
.cd-cifra--accion:not(:disabled) { cursor: pointer; transition: background .15s; }
.cd-cifra--accion:not(:disabled):hover { background: var(--cd-hover); }
.cd-resumen .cd-cifra--accion { border-left: 1px solid var(--cd-borde); }
@media (max-width: 991px) {
    .cd-resumen { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .cd-resumen .cd-cifra { border-left: 0; border-top: 1px solid var(--cd-borde); }
    .cd-resumen .cd-cifra:nth-child(-n+2) { border-top: 0; }
    .cd-resumen .cd-cifra:nth-child(even) { border-left: 1px solid var(--cd-borde); }
    .cd-resumen .cd-cifra:last-child:nth-child(odd) { grid-column: 1 / -1; border-left: 0; }
}

/* Paneles */
.cd-rejilla { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); gap: 16px; }
@media (max-width: 1199px) { .cd-rejilla { grid-template-columns: minmax(0, 1fr); gap: 0; } }
.cd-panel { background: var(--cd-superficie); border: 1px solid var(--cd-borde); border-radius: 10px; box-shadow: var(--cd-sombra); margin-bottom: 16px; overflow: hidden; scroll-margin-top: 90px; }
.cd-panel-cabeza { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 14px 20px 0; }
.cd-panel-titulo { margin: 0; font-size: 15px; line-height: 1.4; font-weight: 600; color: var(--cd-tinta); }
.cd-panel--vacio { display: flex; flex-direction: column; align-items: center; gap: 8px; padding: 48px 20px; text-align: center; font-size: 14px; }
.cd-vacio-icono { font-size: 22px; color: var(--cd-tenue); margin-bottom: 4px; }
.cd-grafica { padding: 4px 12px 0; min-height: 256px; }
.cd-grafica :deep(.apexcharts-bar-area) { cursor: pointer; }
/* El tema pinta ejes y leyenda de las gráficas en gris claro (2:1); aquí se leen. */
.cd-grafica :deep(.apexcharts-xaxis text), .cd-grafica :deep(.apexcharts-yaxis text), .cd-grafica :deep(.apexcharts-xaxis-title text) { fill: var(--cd-tenue) !important; }
.cd-grafica :deep(.apexcharts-gridline) { stroke: var(--cd-borde) !important; }
.cd-grafica-esqueleto { height: 240px; margin: 8px; border-radius: 8px; background: var(--cd-cabecera); }
.cd-leyenda { list-style: none; display: flex; flex-wrap: wrap; gap: 4px 16px; margin: 0; padding: 0 20px 4px; font-size: 12.5px; color: var(--cd-tinta); }
.cd-leyenda li { display: inline-flex; align-items: center; gap: 6px; min-width: 0; }
.cd-pista { margin: 0; padding: 0 20px 12px; font-size: 12px; color: var(--cd-tenue); }

/* Globo de las gráficas: los números con la tinta del texto; el color solo en el punto */
.cd-grafica :deep(.apexcharts-tooltip) { border: 1px solid var(--cd-borde) !important; box-shadow: 0 6px 16px rgba(16,24,40,.12) !important; background: var(--cd-superficie) !important; }
.cd-grafica :deep(.cd-tip) { padding: 8px 10px; font-size: 12.5px; color: var(--cd-tinta); min-width: 170px; max-width: 280px; }
.cd-grafica :deep(.cd-tip-titulo) { font-weight: 600; margin-bottom: 6px; }
.cd-grafica :deep(.cd-tip-fila) { display: flex; align-items: center; gap: 8px; line-height: 1.6; }
.cd-grafica :deep(.cd-tip-punto) { width: 8px; height: 8px; border-radius: 50%; flex: none; }
.cd-grafica :deep(.cd-tip-nombre) { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.cd-grafica :deep(.cd-tip-n) { font-weight: 600; font-variant-numeric: tabular-nums; }
.cd-grafica :deep(.cd-tip-total) { border-top: 1px solid var(--cd-borde); margin-top: 4px; padding-top: 4px; color: var(--cd-tenue); }
.cd-grafica :deep(.cd-tip-vacio) { color: var(--cd-tenue); }

/* Tabla por campaña */
.cd-tabla--campanas { min-width: 1080px; margin-top: 12px; }
.cd-tabla--campanas tbody td { height: 62px; }
.cd-campana { display: flex; align-items: center; gap: 10px; min-width: 0; }
.cd-campana-texto { min-width: 0; }
.cd-campana-nombre {
    display: block; max-width: 260px; border: 0; background: none; padding: 0; text-align: left; color: var(--cd-tinta);
    font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; cursor: pointer;
}
.cd-campana-nombre:hover { color: var(--cd-acento); text-decoration: underline; text-underline-offset: 3px; }
.cd-campana-corta { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 180px; font-weight: 500; }
.cd-col-tasa { min-width: 190px; }
.cd-col-avance { min-width: 200px; }
.cd-tasa { display: flex; align-items: center; gap: 10px; }
.cd-tasa > .cd-num:first-child { min-width: 2.5em; text-align: right; }
.cd-tasa-pct { min-width: 3em; font-size: 12.5px; }
.cd-barra { position: relative; flex: none; width: 96px; height: 6px; border-radius: 4px; background: var(--cd-cabecera); box-shadow: inset 0 0 0 1px var(--cd-borde); overflow: hidden; }
.cd-barra > span { position: absolute; inset: 0 auto 0 0; border-radius: 4px; background: var(--c, var(--cd-acento)); }
.cd-barra--avance > span { background: var(--cd-tenue); }

/* Filtros */
.cd-filtros { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; padding: 12px 20px 14px; border-bottom: 1px solid var(--cd-borde); }
.cd-buscar { position: relative; flex: 1 1 240px; max-width: 360px; margin: 0; }
.cd-buscar i { position: absolute; left: 10px; top: 50%; transform: translateY(-50%); color: var(--cd-tenue); font-size: 12px; }
.cd-buscar input { padding-left: 30px; }
.cd-buscar input::placeholder { color: var(--cd-tenue) !important; opacity: 1; }
.cd-interruptor { display: inline-flex; align-items: center; gap: 8px; margin: 0; font-size: 13px; cursor: pointer; white-space: nowrap; }
.cd-interruptor input { width: 32px; height: 18px; appearance: none; border-radius: 999px; background: #8d94a0; position: relative; cursor: pointer; transition: background .15s; flex: none; margin: 0; }
.cd-dark .cd-interruptor input { background: #7a8296; }
.cd-interruptor input::after { content: ''; position: absolute; top: 2px; left: 2px; width: 14px; height: 14px; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.25); transition: transform .15s; }
.cd-interruptor input:checked { background: var(--cd-acento); }
.cd-interruptor input:checked::after { transform: translateX(14px); }
.cd-chip {
    display: inline-flex; align-items: center; gap: 8px; border: 0; border-radius: 999px; padding: 4px 10px 4px 12px;
    background: var(--cd-acento-suave); color: var(--cd-acento); font-size: 12.5px; font-weight: 600; cursor: pointer;
}
.cd-chip i { font-size: 10px; }

/* Tabla */
.cd-tabla { width: 100%; border-collapse: collapse; font-size: 13.5px; color: var(--cd-tinta); min-width: 900px; }
.cd-tabla thead th {
    background: var(--cd-cabecera); color: var(--cd-tenue); font-size: 12px; font-weight: 600;
    padding: 9px 10px; white-space: nowrap; border-bottom: 1px solid var(--cd-borde); text-align: left;
}
.cd-tabla tbody td { padding: 10px; border-bottom: 1px solid var(--cd-borde); vertical-align: middle; height: 58px; }
.cd-tabla tbody tr:last-child td { border-bottom: none; }
.cd-tabla tbody tr:hover td { background: var(--cd-hover); }
.cd-tabla th:first-child, .cd-tabla td:first-child { padding-left: 16px; }
.cd-tabla th:last-child, .cd-tabla td:last-child { padding-right: 20px; }
.cd-tabla .cd-num { text-align: right; }
.cd-col-play { width: 52px; text-align: center; }
.cd-tabla thead .cd-col-play i { font-size: 12px; }
.cd-cargando { opacity: .55; transition: opacity .15s; }
.cd-fila-actual td { background: var(--cd-acento-suave) !important; }
.cd-num { font-variant-numeric: tabular-nums; white-space: nowrap; }
.cd-fuerte { font-weight: 600; }
.cd-tenue { color: var(--cd-tenue); font-size: 12px; }
.cd-nowrap { white-space: nowrap; }
.cd-recorte { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cd-numero { font-variant-numeric: tabular-nums; }

.cd-play {
    width: 34px; height: 34px; border-radius: 50%; border: 1px solid var(--cd-borde); background: var(--cd-superficie);
    color: var(--cd-acento); display: inline-flex; align-items: center; justify-content: center; font-size: 11px; cursor: pointer;
    transition: background .15s, border-color .15s, color .15s;
}
.cd-play .fa-play { margin-left: 2px; }
.cd-play:hover { background: var(--cd-acento-suave); border-color: transparent; }
.cd-play--actual, .cd-play--actual:hover { background: var(--cd-acento); border-color: var(--cd-acento); color: #fff; }
.cd-dark .cd-play--actual { color: #0f1729; }
.cd-sin-play { display: inline-flex; width: 34px; height: 34px; align-items: center; justify-content: center; color: var(--cd-tenue); font-size: 12px; cursor: help; }
.cd-sin-play--aviso { color: #b45309; }
.cd-dark .cd-sin-play--aviso { color: #f6b05a; }

.cd-cliente { min-width: 160px; }
.cd-cliente a {
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
    max-width: 220px; overflow-wrap: anywhere; line-height: 1.35; font-weight: 500; color: var(--cd-acento);
    text-decoration: none; text-underline-offset: 2px;
}
.cd-cliente a:hover { text-decoration: underline; }

/* Resultado: icono + texto, nunca solo color */
.cd-estado { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
.cd-estado i { font-size: 10px; }
.cd-estado--contestada  { background: #dcfce7; color: #166534; }
.cd-estado--no_contesto { background: #f1f5f9; color: #475569; }
.cd-estado--ocupado     { background: #fef3c7; color: #92400e; }
.cd-estado--fallida     { background: #fee2e2; color: #991b1b; }
.cd-estado--en_curso    { background: #dbeafe; color: #1e40af; }
.cd-estado--sin_dato    { background: #f1f5f9; color: #475569; }
.cd-dark .cd-estado--contestada  { background: rgba(34,197,94,.16);  color: #86efac; }
.cd-dark .cd-estado--no_contesto { background: rgba(148,163,184,.16); color: #cbd5e1; }
.cd-dark .cd-estado--ocupado     { background: rgba(245,158,11,.16); color: #fcd34d; }
.cd-dark .cd-estado--fallida     { background: rgba(239,68,68,.18);  color: #fca5a5; }
.cd-dark .cd-estado--en_curso    { background: rgba(59,130,246,.18); color: #93c5fd; }
.cd-dark .cd-estado--sin_dato    { background: rgba(148,163,184,.16); color: #cbd5e1; }
.cd-marco { margin-left: 6px; font-size: 12px; font-weight: 600; color: var(--cd-acento); white-space: nowrap; }
.cd-cero { color: var(--cd-tenue); }
.cd-segmento-n { margin-left: 6px; font-size: 11.5px; font-weight: 600; color: var(--cd-tenue); font-variant-numeric: tabular-nums; }
.cd-cifra-nota .cd-enlace { color: var(--cd-acento); }

/* Botones */
.cd-icono {
    width: 34px; height: 34px; border-radius: 50%; border: 1px solid var(--cd-borde); background: var(--cd-superficie); flex: none;
    color: var(--cd-tinta); display: inline-flex; align-items: center; justify-content: center; font-size: 12px; cursor: pointer;
    text-decoration: none; transition: background .15s, border-color .15s, color .15s;
}
.cd-icono:hover:not(:disabled) { background: var(--cd-acento-suave); border-color: transparent; color: var(--cd-acento); }
.cd-icono:disabled { opacity: .4; cursor: default; }
.cd-boton {
    display: inline-flex; align-items: center; gap: 6px;
    border: 1px solid var(--cd-borde); background: var(--cd-superficie); color: var(--cd-tinta);
    border-radius: 6px; padding: 5px 12px; font-size: 12.5px; font-weight: 500; cursor: pointer; text-decoration: none;
}
.cd-boton i { font-size: 11px; }
.cd-boton:hover:not(:disabled) { border-color: var(--cd-acento); color: var(--cd-acento); }
.cd-boton:disabled { opacity: .45; cursor: default; }
.cd-boton--suave { background: var(--cd-acento-suave); border-color: transparent; color: var(--cd-acento); }
.cd-enlace { border: 0; background: none; padding: 0; color: inherit; font-weight: 600; text-decoration: underline; text-underline-offset: 2px; cursor: pointer; }
/* El tema quita el outline de botones y enlaces con !important: el anillo va con box-shadow. */
.cd :is(button, a, input, select):focus-visible,
.cd-reproductor :is(button, a, audio):focus-visible {
    outline: none; box-shadow: 0 0 0 2px var(--cd-superficie), 0 0 0 4px var(--cd-acento) !important;
}

/* Vacíos, avisos, esqueletos */
.cd-vacio { text-align: center; color: var(--cd-tenue); padding: 40px 16px !important; height: auto !important; font-size: 13.5px; }
.cd-vacio--grafica { display: flex; align-items: center; justify-content: center; min-height: 240px; padding: 16px !important; }
.cd-aviso {
    display: flex; gap: 12px; align-items: flex-start; padding: 14px 18px; border-radius: 10px; margin-bottom: 16px;
    background: #fff7ed; color: #7c2d12; border: 1px solid #fed7aa; font-size: 13.5px;
}
.cd-aviso i { margin-top: 3px; }
.cd-aviso--error { background: #fef2f2; color: #7f1d1d; border-color: #fecaca; }
.cd-aviso--chico { padding: 8px 14px; font-size: 13px; }
.cd-dark .cd-aviso { background: rgba(234,88,12,.12); color: #fdba74; border-color: rgba(234,88,12,.3); }
.cd-dark .cd-aviso--error { background: rgba(239,68,68,.12); color: #fca5a5; border-color: rgba(239,68,68,.3); }
.cd-esqueleto { display: block; border-radius: 6px; background: var(--cd-cabecera); }
.cd-cifra-valor.cd-esqueleto { width: 64px; }
.cd-fila-esqueleto .cd-esqueleto { height: 12px; width: 70%; }
.cd-fila-esqueleto td:first-child .cd-esqueleto { width: 34px; height: 34px; border-radius: 50%; }
.cd-tabla--campanas .cd-fila-esqueleto td:first-child .cd-esqueleto { width: 70%; height: 12px; border-radius: 6px; }
@media (prefers-reduced-motion: no-preference) {
    .cd-esqueleto, .cd-grafica-esqueleto { animation: cd-pulso 1.4s ease-in-out infinite; }
}
@keyframes cd-pulso { 50% { opacity: .5; } }

/* Celular: controles a tamaño de dedo */
@media (max-width: 767px) {
    .cd-segmento { padding: 10px 12px; }
    .cd-boton { padding: 10px 14px; }
    .cd-fecha input, .cd-buscar input, .cd-otra select { min-height: 44px; }
    .cd-cchip { min-height: 44px; }
    .cd-play, .cd-icono, .cd-sin-play { width: 44px; height: 44px; }
    .cd-interruptor { min-height: 44px; }
    .cd-cifra-nota { white-space: normal; }
    /* contain: sin él, Chrome cuenta los chips escondidos en el ancho de la página y se mueve de lado */
    .cd-campanas { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; padding: 4px 2px; margin: -4px -2px 12px; contain: paint;
        -webkit-mask-image: linear-gradient(90deg, #000 85%, transparent); mask-image: linear-gradient(90deg, #000 85%, transparent); }
    .cd-campanas::-webkit-scrollbar { display: none; }
    .cd-cchip, .cd-otra { flex: none; }
}

/* Pie */
.cd-pie { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; padding: 12px 20px; border-top: 1px solid var(--cd-borde); }
.cd-paginas { display: flex; gap: 6px; }

/* Reproductor fijo (va en <body>; left/width los pone colocarReproductor) */
.cd-reproductor {
    position: fixed; z-index: 1040;
    display: grid; grid-template-columns: minmax(170px, 1fr) minmax(260px, 1.5fr) auto; align-items: center; column-gap: 16px; row-gap: 2px;
    padding: 10px 14px 8px; border-radius: 12px; background: var(--cd-superficie); border: 1px solid var(--cd-borde);
    box-shadow: 0 10px 28px rgba(16, 24, 40, .16), 0 2px 6px rgba(16, 24, 40, .08); font-size: 13.5px;
}
.cd-reproductor.cd-dark { background: #323a50; box-shadow: 0 10px 28px rgba(0,0,0,.45); }
@media (prefers-reduced-motion: no-preference) {
    .cd-reproductor { animation: cd-sube .2s cubic-bezier(.16, 1, .3, 1); }
}
@keyframes cd-sube { from { transform: translateY(12px); opacity: 0; } }
.cd-repro-info { display: flex; align-items: center; gap: 10px; min-width: 0; }
.cd-repro-texto { min-width: 0; }
.cd-repro-audio { display: flex; align-items: center; gap: 8px; min-width: 0; }
.cd-repro-audio audio { flex: 1; min-width: 0; height: 36px; }
.cd-reproductor.cd-dark audio { color-scheme: dark; }
.cd-repro-acciones { display: flex; align-items: center; gap: 6px; }
.cd-repro-error { grid-column: 1 / -1; font-size: 12.5px; color: #b91c1c; }
.cd-reproductor.cd-dark .cd-repro-error { color: #fca5a5; }
.cd-repro-atajos { grid-column: 2 / 3; font-size: 11.5px; text-align: center; }
@media (max-width: 991px) {
    .cd-reproductor { grid-template-columns: 1fr auto; }
    .cd-repro-audio { grid-column: 1 / -1; grid-row: 2; }
    .cd-repro-atajos { display: none; }
}
</style>
