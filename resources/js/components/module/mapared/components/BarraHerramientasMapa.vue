<template>
    <div ref="raiz" class="mrb-raiz" :class="{ 'mrb-cinta': cinta, 'mrb-oscuro': dark, 'mrb-solo-iconos': activa && nivel >= 1, 'mrb-capas-icono': activa && nivel >= 2 }" @keydown.esc="cerrarMenus">
        <!-- #2510: arriba, UNA sola barra con todo (nada flotante abajo ni en la esquina de arriba a la derecha). -->
        <div v-if="activa && !cinta" ref="arriba" class="mrb-arriba" :class="{ 'mrb-arriba--rutas': rutasAbiertas }">
        <!-- #2434: barra nueva (en paralelo a la actual). Cada botón le hace clic al botón real de siempre. -->
        <div ref="barra" class="mrb-barra" role="toolbar" aria-label="Herramientas del mapa" @pointerdown="presionLarga">
            <!-- #3020: tres secciones con nombre (Moverme · Pintar en el mapa · Ver y analizar) y «Más» aparte, al final. -->
            <div class="mrb-seccion" role="group" aria-label="Moverme">
                <span class="mrb-seccion__nombre" aria-hidden="true">Moverme</span>
                <div class="mrb-seccion__fila">
            <button type="button" class="mrb-btn" :class="{ 'mrb-on': arbolAbierto }" aria-label="Árbol de la red"
                :aria-pressed="arbolAbierto ? 'true' : 'false'" title="Mostrar u ocultar el árbol de la red" @click="$emit('arbol')">
                <q-icon name="view_sidebar" size="18px" /><span>Árbol</span>
            </button>
            <!-- #2535: chip «Dibujando en: <proyecto>» -->
            <slot name="proyecto" />
            <buscador-unico-mapa en-barra :compacto="activa && nivel >= 3" :dark="dark" :geocodificar="geocodificar" @elegir-red="(r) => $emit('elegir-red', r)" @elegir-direccion="(d) => $emit('elegir-direccion', d)" @limpiar-marca="$emit('limpiar-marca')" />
            <ruta-cliente-barra />
            <!-- #3020: «Zonas de cobertura» con ícono propio (antes solo en «Más»); le hace clic al mismo botón real. -->
            <button v-if="hayCobertura" type="button" class="mrb-btn" aria-label="Zonas de cobertura" title="Administrar zonas de cobertura" @click.stop="usar(HERR_COBERTURA)">
                <q-icon name="mdi-map-marker-radius-outline" size="18px" /><span>Zonas de cobertura</span>
            </button>
                </div>
            </div>
            <span class="mrb-sep" aria-hidden="true"></span>
            <div class="mrb-seccion" role="group" aria-label="Pintar en el mapa">
                <span class="mrb-seccion__nombre" aria-hidden="true">Pintar en el mapa</span>
                <div class="mrb-seccion__fila">
            <template v-for="g in MENUS_PINTAR" :key="g">
            <div class="mrb-menu">
                <button type="button" class="mrb-btn" :class="{ 'mrb-on': g === 'dibujar' && borrando }" :aria-label="nombreGrupo(g)" :title="nombreGrupo(g)" :aria-expanded="abierto === g ? 'true' : 'false'"
                    aria-haspopup="menu" @click.stop="alternar(g)" @keydown.down.prevent="abrirYEnfocar(g)">
                    <q-icon :name="ICONOS_MENU[g]" size="18px" class="mrb-gicono" /><span>{{ nombreGrupo(g) }}</span><span v-if="grupoActivo(g) || (g === 'dibujar' && borrando)" class="mrb-punto" title="Hay una herramienta activa en este menú"></span><q-icon name="expand_more" size="16px" class="mrb-chev" />
                </button>
                <div v-if="abierto === g" class="mrb-lista" role="menu" @keydown="teclasMenu">
                    <button v-for="h in itemsDe(g)" :key="h.id" type="button" role="menuitem" class="mrb-item"
                        :class="{ 'mrb-item--on': activas.includes(h.id) || (h.id === 'borrar' && borrando) }" :aria-pressed="h.activo ? (activas.includes(h.id) ? 'true' : 'false') : null"
                        :title="h.texto" :aria-label="h.nombre" @click="usar(h)">
                        <q-icon :name="h.icono" size="18px" /><span>{{ h.nombre }}</span>
                        <span v-if="activas.includes(h.id)" class="mrb-activo">Activo · apagar</span>
                    </button>
                    <div v-if="g === 'alta' && !itemsDe(g).length" class="mrb-nota">No tienes permiso para agregar elementos.</div>
                    <!-- #3020: «Trazar red» integrado en «Agregar» como bloque aparte. -->
                    <template v-if="g === 'alta'">
                        <div class="mrb-capas mrb-capas-tit">Trazar red</div>
                        <button v-for="h in itemsDe('trazar')" :key="h.id" type="button" role="menuitem" class="mrb-item"
                            :class="{ 'mrb-item--on': activas.includes(h.id) }" :title="h.texto" :aria-label="h.nombre" @click="usar(h)">
                            <q-icon :name="h.icono" size="18px" /><span>{{ h.nombre }}</span>
                        </button>
                    </template>
                </div>
            </div>
            </template>
                </div>
            </div>
            <span class="mrb-sep" aria-hidden="true"></span>
            <div class="mrb-seccion" role="group" aria-label="Ver y analizar">
                <span class="mrb-seccion__nombre" aria-hidden="true">Ver y analizar</span>
                <div class="mrb-seccion__fila">
            <div class="mrb-menu">
                <button type="button" class="mrb-btn" :aria-label="nombreGrupo('ver')" :title="nombreGrupo('ver')" :aria-expanded="abierto === 'ver' ? 'true' : 'false'"
                    aria-haspopup="menu" @click.stop="alternar('ver')" @keydown.down.prevent="abrirYEnfocar('ver')">
                    <q-icon :name="ICONOS_MENU.ver" size="18px" class="mrb-gicono" /><span>{{ nombreGrupo('ver') }}</span><span v-if="grupoActivo('ver') || capasPanelAbierto" class="mrb-punto" title="Hay una herramienta activa en este menú"></span><q-icon name="expand_more" size="16px" class="mrb-chev" />
                </button>
                <div v-if="abierto === 'ver'" class="mrb-lista" role="menu" @keydown="teclasMenu">
                    <!-- #3020: «Capas» ya no tiene botón azul aparte: su única entrada es esta (abre el mismo panel). -->
                    <button v-for="h in itemsDe('ver')" :key="h.id" type="button" role="menuitem" class="mrb-item"
                        :class="{ 'mrb-item--on': activas.includes(h.id) || (h.id === 'capas' && capasPanelAbierto) }" :aria-pressed="h.activo ? (activas.includes(h.id) ? 'true' : 'false') : null"
                        :title="h.texto" :aria-label="h.nombre" @click="h.id === 'capas' ? abrirCapas() : usar(h)">
                        <q-icon :name="h.icono" size="18px" /><span>{{ h.nombre }}</span>
                        <span v-if="activas.includes(h.id)" class="mrb-activo">Activo · apagar</span>
                    </button>
                    <!-- #3440: abre el diálogo de exportar (KML, KMZ, PDF, imagen); el botón suelto de Leaflet queda oculto. -->
                    <button type="button" role="menuitem" class="mrb-item" title="Exportar el mapa a KML, KMZ, PDF o imagen" aria-label="Exportar mapa" @click="cerrar(); $emit('exportar')">
                        <q-icon name="download" size="18px" /><span>Exportar mapa</span>
                    </button>
                    <div class="mrb-capas" role="group" aria-label="Capas">
                        <div class="mrb-capas-tit">Mapa base</div>
                        <label class="mrb-op"><input type="radio" name="mrb-base" value="calles" :checked="capas.base === 'calles'" @change="$emit('capas', { base: 'calles' })" /><span>Calles</span></label>
                        <label class="mrb-op"><input type="radio" name="mrb-base" value="satelite" :checked="capas.base === 'satelite'" @change="$emit('capas', { base: 'satelite' })" /><span>Satélite</span></label>
                        <div class="mrb-capas-tit">Sobre el mapa</div>
                        <label v-if="capas.base === 'satelite'" class="mrb-op">
                            <input type="checkbox" role="switch" :checked="capas.lugares || capas.nombres" aria-label="Lugares y nombres de calles" @change="$emit('capas', { lugares: $event.target.checked, nombres: $event.target.checked })" />
                            <span>Lugares y nombres de calles</span>
                        </label>
                        <label class="mrb-op">
                            <input type="checkbox" role="switch" :checked="capas.red" aria-label="Mi red (cajas, cables, rutas)" @change="$emit('capas', { red: $event.target.checked })" />
                            <span>Mi red (cajas, cables, rutas)</span>
                        </label>
                    </div>
                </div>
            </div>
            <!-- #2497: «Encender en el mapa» (Proyecto/Colonia) -->
            <slot name="zonas" />
            <!-- #2510/#3020: rutas encendidas = ÚNICO botón de rutas (el de la «Y» hacía lo mismo: abría esta lista o, sin rutas, su ayuda). -->
            <div class="mrb-menu mrb-rutasenc mrb-rutasayuda">
                <button type="button" class="mrb-btn mrb-solo" :class="{ 'mrb-on': rutasAbiertas || rutasAyuda, 'mrb-lampara-gris': !rutas }" :aria-label="'Rutas encendidas: ' + rutas"
                    title="Rutas encendidas" :aria-expanded="rutasAbiertas || rutasAyuda ? 'true' : 'false'" @click="clicRutas">
                    <q-icon :name="rutas ? 'lightbulb' : 'lightbulb_outline'" size="18px" /><span v-if="globito" class="mrb-globito" aria-hidden="true">{{ globito }}</span>
                </button>
                <div v-if="rutasAyuda" class="mrb-lista mrb-ptexto">{{ AYUDA_RUTAS }}</div>
                <div v-show="rutasAbiertas" ref="listaRutas" class="mrb-lista mrb-rutasenc__lista" :class="{ 'mrb-rutasenc__lista--izq': ladoRutas === 'izq' }" :style="anchoRutas ? { width: anchoRutas + 'px' } : null" role="dialog" aria-label="Rutas encendidas">
                    <div class="mrb-rutasenc__tit"><span>Rutas encendidas</span><span class="mrb-rutasenc__resumen">{{ resumenBarra }}</span></div>
                    <div ref="ranuraRutas" class="mrb-ranura mrb-ranura--rutas"></div>
                    <div v-if="dosColores" class="mrb-nota mrb-rutasenc__ley">{{ LEYENDA_LINEA }}</div>
                </div>
            </div>
            <div class="mrb-menu">
                <button type="button" class="mrb-btn" :aria-label="nombreGrupo('analizar')" :title="nombreGrupo('analizar')" :aria-expanded="abierto === 'analizar' ? 'true' : 'false'"
                    aria-haspopup="menu" @click.stop="alternar('analizar')" @keydown.down.prevent="abrirYEnfocar('analizar')">
                    <q-icon :name="ICONOS_MENU.analizar" size="18px" class="mrb-gicono" /><span>{{ nombreGrupo('analizar') }}</span><span v-if="grupoActivo('analizar')" class="mrb-punto" title="Hay una herramienta activa en este menú"></span><q-icon name="expand_more" size="16px" class="mrb-chev" />
                </button>
                <div v-if="abierto === 'analizar'" class="mrb-lista" role="menu" @keydown="teclasMenu">
                    <button v-for="h in itemsDe('analizar')" :key="h.id" type="button" role="menuitem" class="mrb-item"
                        :class="{ 'mrb-item--on': activas.includes(h.id) }" :aria-pressed="h.activo ? (activas.includes(h.id) ? 'true' : 'false') : null"
                        :title="h.texto" :aria-label="h.nombre" @click="usar(h)">
                        <q-icon :name="h.icono" size="18px" /><span>{{ h.nombre }}</span>
                        <span v-if="activas.includes(h.id)" class="mrb-activo">Activo · apagar</span>
                    </button>
                </div>
            </div>
            <!-- Ancla del panel de capas (el de siempre); se abre desde «Ver > Capas del mapa». -->
            <div class="mrb-capasmenu"><div ref="ranuraCapas" class="mrb-ranura mrb-ranura--capas"></div></div>
                </div>
            </div>
            <span class="mrb-sep" aria-hidden="true"></span>
            <div class="mrb-seccion mrb-seccion--mas">
                <span class="mrb-seccion__nombre" aria-hidden="true">&nbsp;</span>
                <div class="mrb-seccion__fila">
            <div class="mrb-menu">
                <button type="button" class="mrb-btn" :aria-label="nombreGrupo('ayuda')" :title="nombreGrupo('ayuda')" :aria-expanded="abierto === 'ayuda' ? 'true' : 'false'"
                    aria-haspopup="menu" @click.stop="alternar('ayuda')" @keydown.down.prevent="abrirYEnfocar('ayuda')">
                    <q-icon :name="ICONOS_MENU.ayuda" size="18px" class="mrb-gicono" /><span>{{ nombreGrupo('ayuda') }}</span><q-icon name="expand_more" size="16px" class="mrb-chev" />
                </button>
                <div v-if="abierto === 'ayuda'" class="mrb-lista mrb-lista--der" role="menu" @keydown="teclasMenu">
                    <button v-for="h in itemsDe('ayuda')" :key="h.id" type="button" role="menuitem" class="mrb-item" :title="h.texto" :aria-label="h.nombre" @click="usar(h)">
                        <q-icon :name="h.icono" size="18px" /><span>{{ h.nombre }}</span>
                    </button>
                    <button type="button" role="menuitem" class="mrb-item mrb-guia" aria-label="Guía de herramientas" @click="abrirGuia">
                        <q-icon name="menu_book" size="18px" /><span>Guía de herramientas</span>
                    </button>
                </div>
            </div>
                </div>
            </div>
        </div>
        </div>

        <!-- #3088: cinta con pestañas; cada grupo se puede llevar a cualquiera de los cuatro bordes. -->
        <div v-if="activa && cinta" class="mc" :class="{ 'mc--iconos': vista.modo === 'iconos' || compacta, 'mc--compacta': compacta }">
            <div ref="mcArriba" class="mc-top">
                <div ref="cabRef" class="mc-cab mc-barra-viva">
                    <div class="mc-tabs" role="tablist" aria-label="Pestañas de herramientas">
                        <template v-for="p in PESTANAS" :key="p.id">
                            <button type="button" role="tab" class="mc-tab" :class="{ 'mc-tab--on': vista.pestana === p.id, 'mc-tab--fijada': estaFija(p.id) }"
                                :aria-selected="vista.pestana === p.id ? 'true' : 'false'" @click="cambiarPestana(p.id)">{{ p.nombre }}</button>
                            <!-- #3021: asa para jalar la sección y soltarla bajo la barra (un clic o Enter hacen lo mismo). -->
                            <button v-if="SECCIONES_FIJABLES[p.id] && !angosto" type="button" class="mc-asa" :class="{ 'mc-asa--on': estaFija(p.id) }"
                                :aria-pressed="estaFija(p.id) ? 'true' : 'false'" :aria-label="'Fijar las herramientas de ' + p.nombre + ' bajo la barra'"
                                :title="estaFija(p.id) ? 'Herramientas fijas bajo la barra' : 'Jala y suelta bajo la barra para dejar las herramientas abiertas'"
                                @pointerdown="jalar($event, p.id)" @click="clicAsa(p.id)">
                                <q-icon name="drag_indicator" size="18px" />
                            </button>
                        </template>
                    </div>
                    <buscador-unico-mapa en-barra :compacto="angosto || cabeceraApretada" :dark="dark" :geocodificar="geocodificar" @elegir-red="(r) => $emit('elegir-red', r)" @elegir-direccion="(d) => $emit('elegir-direccion', d)" @limpiar-marca="$emit('limpiar-marca')" />
                    <div class="mrb-menu mrb-rutasayuda">
                        <button type="button" class="mrb-btn" :class="{ 'mrb-on': rutasAyuda || rutasAbiertas, 'mrb-solo': rutasSoloIcono }" aria-label="Rutas" title="Rutas"
                            :aria-expanded="rutasAyuda || rutasAbiertas ? 'true' : 'false'" @click="clicRutas">
                            <q-icon name="alt_route" size="18px" /><span v-if="!rutasSoloIcono">Rutas</span>
                        </button>
                        <div v-if="rutasAyuda" class="mrb-lista mrb-ptexto">{{ AYUDA_RUTAS }}</div>
                    </div>
                    <div v-show="hayLista || rutasAbiertas" class="mrb-menu mrb-rutasenc">
                        <button type="button" class="mrb-btn mrb-solo" :class="{ 'mrb-on': rutasAbiertas, 'mrb-lampara-gris': !rutas }" :aria-label="'Rutas encendidas: ' + rutas"
                            title="Rutas encendidas" :aria-expanded="rutasAbiertas ? 'true' : 'false'" @click="alternarRutas">
                            <q-icon :name="rutas ? 'lightbulb' : 'lightbulb_outline'" size="18px" /><span v-if="globito" class="mrb-globito" aria-hidden="true">{{ globito }}</span>
                        </button>
                        <div v-show="rutasAbiertas" ref="listaRutas" class="mrb-lista mrb-rutasenc__lista" :class="{ 'mrb-rutasenc__lista--izq': ladoRutas === 'izq' }" :style="anchoRutas ? { width: anchoRutas + 'px' } : null" role="dialog" aria-label="Rutas encendidas">
                            <div class="mrb-rutasenc__tit"><span>Rutas encendidas</span><span class="mrb-rutasenc__resumen">{{ resumenBarra }}</span></div>
                            <div ref="ranuraRutas" class="mrb-ranura mrb-ranura--rutas"></div>
                            <div v-if="dosColores" class="mrb-nota mrb-rutasenc__ley">{{ LEYENDA_LINEA }}</div>
                        </div>
                    </div>
                    <span class="mc-hueco"></span>
                    <span v-if="sello" class="mc-sello">{{ sello }}</span>
                    <template v-if="!angosto">
                        <button type="button" class="mrb-btn mc-modo" :aria-label="estado.modo === 'iconos' ? 'Ver icono y nombre' : 'Ver solo iconos'"
                            :title="estado.modo === 'iconos' ? 'Ver icono y nombre' : 'Ver solo iconos'" @click="cambiarModo">
                            <q-icon :name="estado.modo === 'iconos' ? 'view_list' : 'apps'" size="18px" />
                        </button>
                        <button type="button" class="mrb-btn mc-restablecer" aria-label="Restablecer el acomodo" title="Restablecer el acomodo de fábrica" @click="restablecer">
                            <q-icon name="restart_alt" size="18px" />
                        </button>
                    </template>
                </div>
                <div ref="zonaArriba" class="mc-zona mc-zona--arriba mc-barra-viva"></div>
                <div v-if="vacia" class="mc-aviso mc-barra-viva">{{ vacia }}</div>
                <!-- #3021: la sección fija, estilo cinta: todos sus grupos abiertos y con salida. -->
                <div v-for="sec in SECCIONES_IDS" :key="sec" v-show="estaFija(sec)" class="mc-fijada mc-barra-viva">
                    <div :ref="(el) => ponerZonaFija(sec, el)" class="mc-zona mc-zona--arriba mc-zona--fijada"></div>
                    <div class="mc-fijada-acciones">
                        <button type="button" class="mrb-btn mrb-solo mc-regresar" aria-label="Regresar a la barra" title="Regresar a la barra" @click="regresarSeccion(sec)">
                            <q-icon name="vertical_align_top" size="18px" />
                        </button>
                        <button type="button" class="mrb-btn mrb-solo mc-cerrar" aria-label="Cerrar la sección" title="Cerrar" @click="cerrarSeccion(sec)">
                            <q-icon name="close" size="18px" />
                        </button>
                    </div>
                </div>
                <div v-if="arrastre" class="mc-soltar" :class="{ 'mc-soltar--sobre': arrastre.abajo }" aria-hidden="true">Suelta aquí para dejar las herramientas abiertas</div>
            </div>
            <div ref="zonaIzquierda" class="mc-zona mc-zona--lado mc-zona--izquierda mc-barra-viva"></div>
            <div ref="zonaDerecha" class="mc-zona mc-zona--lado mc-zona--derecha mc-barra-viva"></div>
            <div ref="zonaAbajo" class="mc-zona mc-zona--abajo mc-barra-viva"></div>

            <template v-if="zonasListas">
                <Teleport v-for="(g, i) in GRUPOS_CINTA" :key="g.id" :to="zonaDe(zonaDeGrupo(g, vista))">
                    <section v-show="grupoVisible(g, vista)" class="mc-grupo" :class="{ 'mc-grupo--filas': vista.grupos[g.id].filas && !['izquierda', 'derecha'].includes(zonaDeGrupo(g, vista)) }"
                        :style="{ order: i }" :data-grupo="g.id" :aria-label="g.nombre">
                        <div class="mc-items">
                            <template v-for="id in g.items" :key="id">
                                <button v-if="id === 'arbol'" type="button" class="mrb-btn" :class="{ 'mrb-on': arbolAbierto }" aria-label="Árbol de la red"
                                    :aria-pressed="arbolAbierto ? 'true' : 'false'" title="Árbol de la red" @click="$emit('arbol')">
                                    <q-icon name="view_sidebar" size="18px" /><span>Árbol</span>
                                </button>
                                <button v-else-if="id === 'guia'" type="button" class="mrb-btn mrb-guia-cinta" aria-label="Guía de herramientas" title="Guía de herramientas" @click="abrirGuia">
                                    <q-icon name="menu_book" size="18px" /><span>Guía de herramientas</span>
                                </button>
                                <template v-else-if="id === 'base'">
                                    <button v-for="b in BASES" :key="b.id" type="button" class="mrb-btn" :class="{ 'mrb-on': capas.base === b.id }" :aria-label="b.nombre" :title="'Mapa base: ' + b.nombre"
                                        :aria-pressed="capas.base === b.id ? 'true' : 'false'" @click="$emit('capas', { base: b.id })">
                                        <q-icon :name="b.icono" size="18px" /><span>{{ b.nombre }}</span>
                                    </button>
                                    <button v-if="capas.base === 'satelite'" type="button" class="mrb-btn" :class="{ 'mrb-on': capas.lugares || capas.nombres }" aria-label="Lugares y nombres de calles" title="Lugares y nombres de calles"
                                        :aria-pressed="capas.lugares || capas.nombres ? 'true' : 'false'" @click="$emit('capas', { lugares: !(capas.lugares || capas.nombres), nombres: !(capas.lugares || capas.nombres) })">
                                        <q-icon name="label" size="18px" /><span>Lugares y calles</span>
                                    </button>
                                    <button type="button" class="mrb-btn" :class="{ 'mrb-on': capas.red }" aria-label="Mi red (cajas, cables, rutas)" title="Mi red (cajas, cables, rutas)"
                                        :aria-pressed="capas.red ? 'true' : 'false'" @click="$emit('capas', { red: !capas.red })">
                                        <q-icon name="hub" size="18px" /><span>Mi red</span>
                                    </button>
                                    <div class="mrb-menu mrb-capasmenu">
                                        <button type="button" class="mrb-capas-btn" :aria-pressed="capasPanelAbierto ? 'true' : 'false'" aria-label="Capas" title="Capas del mapa" @click.stop="alternarCapasPanel">
                                            <q-icon name="layers" size="18px" /><span>Capas</span>
                                        </button>
                                        <div :ref="ponerRanuraCapas" class="mrb-ranura mrb-ranura--capas"></div>
                                    </div>
                                </template>
                                <ruta-cliente-barra v-else-if="id === '@ruta-cliente'" />
                                <slot v-else-if="id === '@proyecto'" name="proyecto" />
                                <slot v-else-if="id === '@zonas'" name="zonas" />
                                <button v-else-if="disponibles.includes(id)" type="button" class="mrb-btn" :class="{ 'mrb-on': activas.includes(id) || (id === 'borrar' && borrando) }"
                                    :aria-label="porId(id).nombre" :title="porId(id).nombre + ': ' + porId(id).texto" :data-herramienta="id" @click="usar(porId(id))">
                                    <q-icon :name="porId(id).icono" size="18px" /><span>{{ porId(id).nombre }}</span>
                                </button>
                            </template>
                        </div>
                        <div class="mc-pie">
                            <span class="mc-nombre">{{ g.nombre }}</span>
                            <button v-if="!angosto && !zonaDeGrupo(g, vista).startsWith('fijada')" type="button" class="mc-mover" :aria-label="'Acomodar el grupo ' + g.nombre" :title="'Acomodar el grupo ' + g.nombre">
                                <q-icon name="open_with" size="14px" />
                                <q-menu>
                                    <div class="mc-menu" :class="{ 'mc-menu--oscuro': dark }">
                                        <div class="mc-menu-tit">{{ g.nombre }}</div>
                                        <button v-for="b in BORDES" :key="b.id" type="button" v-close-popup class="mc-op" :class="{ 'mc-op--on': estado.grupos[g.id].borde === b.id }" :data-borde="b.id" @click="mover(g.id, b.id)">
                                            <q-icon :name="b.icono" size="18px" />{{ b.nombre }}
                                        </button>
                                        <button type="button" v-close-popup class="mc-op mc-op--sep" :class="{ 'mc-op--on': !estado.grupos[g.id].filas }" data-forma="columnas" @click="enFilas(g.id, false)">En columnas</button>
                                        <button type="button" v-close-popup class="mc-op" :class="{ 'mc-op--on': estado.grupos[g.id].filas }" data-forma="filas" @click="enFilas(g.id, true)">En filas</button>
                                    </div>
                                </q-menu>
                            </button>
                        </div>
                    </section>
                </Teleport>
            </template>
        </div>

        <!-- #2751: en modo solo icono, mantener pulsado un botón (táctil) muestra su nombre. -->
        <div v-if="letrero" class="mrb-letrero" role="tooltip" :style="{ left: letrero.x + 'px', top: letrero.y + 'px' }">{{ letrero.texto }}</div>

        <div v-if="activa" class="mrb-zoom" role="toolbar" aria-label="Zoom">
            <button v-for="h in porGrupo('zoom')" :key="h.id" type="button" class="mrb-zbtn" :aria-label="h.nombre" :title="h.nombre" @click="usar(h)">
                <q-icon :name="h.icono" size="20px" />
            </button>
        </div>

        <q-dialog v-model="guiaAbierta">
            <q-card class="mrb-guia-card" :class="{ 'mrb-oscuro': dark }">
                <q-card-section class="row items-center no-wrap">
                    <div class="text-h6 col">Guía de herramientas</div>
                    <q-btn flat round dense icon="close" aria-label="Cerrar guía" v-close-popup />
                </q-card-section>
                <q-card-section class="q-pt-none">
                    <q-input v-model="filtro" dense outlined clearable placeholder="Buscar en la guía…" aria-label="Buscar en la guía" />
                </q-card-section>
                <q-card-section class="mrb-guia-cuerpo">
                    <template v-for="g in GRUPOS" :key="g.clave">
                        <div v-if="filtradas(g.clave).length" class="mrb-guia-grupo">{{ g.nombre }}</div>
                        <div v-for="h in filtradas(g.clave)" :key="h.id" class="mrb-guia-fila">
                            <q-icon :name="h.icono" size="22px" class="mrb-guia-icono" />
                            <div>
                                <div class="mrb-guia-nombre">{{ h.nombre }} <small>· {{ g.nombre }}</small></div>
                                <div class="mrb-guia-texto">{{ h.texto }}</div>
                            </div>
                        </div>
                    </template>
                    <div v-if="!hay" class="text-grey">Sin resultados.</div>
                </q-card-section>
            </q-card>
        </q-dialog>
    </div>
</template>

<script setup>
import { ref, computed, watch, nextTick, onMounted, onBeforeUnmount } from "vue";
import RutaClienteBarra from "./RutaClienteBarra.vue";
import BuscadorUnicoMapa from "./BuscadorUnicoMapa.vue";
import { GRUPOS, HERRAMIENTAS, porGrupo } from "../helper/guiaHerramientas";
import { siguienteNivel, ICONOS_MENU, globitoRutas, LEYENDA_LINEA, ladoListaRutas, anchoListaRutas } from "../helper/barraUnica";
import { rutasDosColores } from "../helper/rutasEncendidasMapa";
import { resumenRutas } from "../helper/listaRutasPanel";
import { avisarMenu, cerrarMenus, alAbrirOtroMenu } from "../helper/menuBarra";
import { PESTANAS, BORDES, GRUPOS_CINTA, acomodoFabrica, efectivo, esAngosto, esCompacta, compactoCabecera, leerCinta, guardarCinta, fijar, regresar, cerrarFijada, SECCIONES_FIJABLES, zonaDeGrupo, grupoVisible } from "../helper/cintaMapa";

// #3020: orden de los menús de «Pintar en el mapa»; «Trazar red» va dentro de «Agregar».
const MENUS_PINTAR = ["dibujar", "alta"];
const HERR_COBERTURA = HERRAMIENTAS.find((x) => x.id === "cobertura");
const AYUDA_RUTAS = "No hay rutas encendidas. Enciéndelas con sus casillas en el árbol de la izquierda.";

const props = defineProps({
    activa: { type: Boolean, default: false },
    puedeAdministrar: { type: Boolean, default: false },
    rutas: { type: Number, default: 0 },
    rutasApagadas: { type: Number, default: 0 }, // #2882: apagadas que siguen en la lista del panel
    dark: { type: Boolean, default: false },
    arbolAbierto: { type: Boolean, default: true },
    capas: { type: Object, default: () => ({ base: "calles", lugares: false, nombres: false, red: true }) },
    geocodificar: { type: Function, default: null },
    cinta: { type: Boolean, default: false }, // #3088
    usuarioId: { type: [String, Number], default: null },
});
const emit = defineEmits(["buscar", "arbol", "capas", "elegir-red", "elegir-direccion", "limpiar-marca", "redimensionar", "exportar"]);

// #2478: «Capas» muestra u oculta el panel de capas de la red (el de siempre, que con la barra nueva queda recogido).
const capasPanelAbierto = ref(false);
const ponerCapasPanel = (on) => {
    if (capasPanelAbierto.value === on) return;
    capasPanelAbierto.value = on;
    document.querySelector(".mapared-map-container")?.classList.toggle("mapared-capas-abiertas", on);
    publicarAlto();
};
const alternarCapasPanel = () => {
    ponerCapasPanel(!capasPanelAbierto.value);
    if (capasPanelAbierto.value) avisarMenu("capas");
};
// #3020: «Ver > Capas del mapa» abre/cierra el mismo panel (antes lo hacía el botón azul aparte).
const abrirCapas = () => { abierto.value = null; alternarCapasPanel(); };

// #2657: el modo «Borrar dibujo» avisa si está encendido para pintar su botón fijo.
const borrando = ref(false);
const alCambiarBorrado = (e) => { borrando.value = !!e.detail; };

const abierto = ref(null);
const guiaAbierta = ref(false);
const filtro = ref("");
const barra = ref(null);
const raiz = ref(null);
const arriba = ref(null);

// #2510: rutas encendidas como icono con globito (oculto con 0) y su lista desplegable; «Rutas» abre su ayuda.
const rutasAbiertas = ref(false);
const rutasAyuda = ref(false);
const globito = computed(() => globitoRutas(props.rutas));
const dosColores = computed(() => props.rutas > 0 && rutasDosColores());
const hayLista = computed(() => props.rutas > 0 || props.rutasApagadas > 0);
const resumenBarra = computed(() => resumenRutas([...Array(props.rutas).fill({ apagada: false }), ...Array(props.rutasApagadas).fill({ apagada: true })]));
// Con la lista vacía el panel se queda unos segundos (para leer el aviso) y se cierra solo.
watch(hayLista, (v) => { if (!v) setTimeout(() => { if (!hayLista.value) rutasAbiertas.value = false; }, 4000); });
// #2587: la lista se abre hacia donde haya espacio dentro del mapa (por omisión a la derecha), no hacia fuera.
const listaRutas = ref(null);
const ladoRutas = ref("der");
// #2698: además del lado, el ancho se topa al espacio que queda dentro del mapa (con el árbol abierto o pantalla angosta
// la lista se salía del mapa y quedaba recortada/bajo el árbol). Se recalcula al abrir y cuando el mapa cambia de tamaño.
const anchoRutas = ref(null);
const ubicarRutas = () => {
    const cont = contenedorMapa();
    const boton = listaRutas.value?.parentElement?.querySelector(".mrb-btn");
    if (!cont || !boton) return;
    const ancho = Math.min(340, window.innerWidth * 0.9);
    const b = boton.getBoundingClientRect(), m = cont.getBoundingClientRect();
    ladoRutas.value = ladoListaRutas(b, m, ancho);
    anchoRutas.value = anchoListaRutas(b, m, ancho);
};
const alternarRutas = () => {
    rutasAbiertas.value = !rutasAbiertas.value;
    if (!rutasAbiertas.value) return;
    avisarMenu("rutas-encendidas");
    ubicarRutas();
};

// #2642: nivel de compactado (ver siguienteNivel): 0 con texto … 3 con el buscador como lupa.
const nivel = ref(0);
let anchosNivel = {};

// #2751: letrero al mantener pulsado (táctil) en modo solo icono: el nombre del botón (aria-label; si no, su title).
const letrero = ref(null);
let relojLetrero = null;
const quitarLetrero = () => { clearTimeout(relojLetrero); relojLetrero = null; letrero.value = null; };
const presionLarga = (e) => {
    quitarLetrero();
    if (e.pointerType !== "touch" || nivel.value < 1) return;
    const btn = e.target.closest?.("button");
    const texto = btn && (btn.getAttribute("aria-label") || btn.getAttribute("title"));
    if (!texto) return;
    relojLetrero = setTimeout(() => {
        const r = btn.getBoundingClientRect();
        letrero.value = { texto, x: Math.round(r.left), y: Math.round(r.bottom + 6) };
        setTimeout(() => { if (letrero.value?.texto === texto) letrero.value = null; }, 1800);
    }, 500);
    const soltar = () => { clearTimeout(relojLetrero); document.removeEventListener("pointerup", soltar, true); document.removeEventListener("pointercancel", soltar, true); };
    document.addEventListener("pointerup", soltar, true);
    document.addEventListener("pointercancel", soltar, true);
};

const nombreGrupo = (g) => GRUPOS.find((x) => x.clave === g)?.nombre ?? g;
// #2642: un solo menú abierto a la vez en toda la barra (también Ruta de un cliente, Zonas, proyecto y Capas).
const alternar = (g) => { abierto.value = abierto.value === g ? null : g; if (abierto.value) avisarMenu("grupo:" + g); };
const alternarRutasAyuda = () => { rutasAyuda.value = !rutasAyuda.value; if (rutasAyuda.value) avisarMenu("rutas-ayuda"); };
// #2697: «Rutas» cierra los demás menús y abre la lista de rutas encendidas (la misma del globito) o, sin rutas, su ayuda.
const clicRutas = (e) => {
    abierto.value = null;
    if (hayLista.value) { rutasAyuda.value = false; alternarRutas(e); }
    else { rutasAbiertas.value = false; alternarRutasAyuda(); }
};
const cerrar = () => { abierto.value = null; rutasAbiertas.value = false; rutasAyuda.value = false; };
const cerrarPorOtro = (id) => {
    if (id !== "grupo:" + abierto.value) abierto.value = null;
    if (id !== "rutas-encendidas") rutasAbiertas.value = false;
    if (id !== "rutas-ayuda") rutasAyuda.value = false;
    if (id !== "capas") ponerCapasPanel(false);
};
// «Agregar elemento» (y las herramientas con soloSiExiste): solo los botones que la barra actual dibujó (según permisos).
const itemsDe = (g) => {
    const raizMapa = document.getElementById("fullscreen-map");
    return porGrupo(g).filter((h) => (g !== "alta" && !h.soloSiExiste) || raizMapa?.querySelector(h.sel));
};
const abrirGuia = () => { cerrar(); guiaAbierta.value = true; };

const norm = (t) => (t ?? "").toString().toLowerCase().normalize("NFD").replace(/[̀-ͯ]/g, "");
const filtradas = (g) => {
    const q = norm(filtro.value);
    return porGrupo(g).filter((h) => !q || norm(h.nombre + " " + h.texto).includes(q));
};
const hay = computed(() => GRUPOS.some((g) => filtradas(g.clave).length));

// #2667: herramientas encendidas (filtro, vista de salud, árbol derivado), leídas del botón real del mapa.
const activas = ref([]);
const refrescarActivas = () => {
    const raizMapa = document.getElementById("fullscreen-map");
    const ids = HERRAMIENTAS.filter((h) => h.activo && raizMapa?.querySelector(h.activo)).map((h) => h.id);
    if (ids.join() !== activas.value.join()) activas.value = ids;
    hayCobertura.value = !!raizMapa?.querySelector(HERR_COBERTURA.sel);
};
const grupoActivo = (g) => activas.value.some((id) => porGrupo(g).some((h) => h.id === id) || (g === "alta" && porGrupo("trazar").some((h) => h.id === id)));
// #3020: «Zonas de cobertura» solo sale si el botón real existe (permiso de administrar zonas).
const hayCobertura = ref(false);

// === #3088: cinta de herramientas ===
const BASES = [{ id: "calles", nombre: "Calles", icono: "map" }, { id: "satelite", nombre: "Satélite", icono: "satellite_alt" }];
const porId = (id) => HERRAMIENTAS.find((h) => h.id === id);
const estado = ref(leerCinta(props.usuarioId));
const angosto = ref(esAngosto(window.innerWidth));
const compacta = ref(false); // #4146: según el ancho de la barra (mcArriba)
const vista = computed(() => efectivo(estado.value, angosto.value));
const guardar = () => guardarCinta(props.usuarioId, estado.value);
const cambiarPestana = (id) => {
    cerrarMenus();
    if (estaFija(id)) return; // ya está a la vista, fija bajo la barra
    estado.value.pestana = id;
    guardar();
};
// #3021: jalar el asa. Se suelta debajo de la cabecera para fijar y sobre ella para regresar.
const aplicar = (nuevo) => { cerrarMenus(); estado.value = nuevo; guardar(); };
const SECCIONES_IDS = Object.keys(SECCIONES_FIJABLES);
const estaFija = (id) => (vista.value.fijadas ?? []).includes(id);
const regresarSeccion = (id) => aplicar(regresar(estado.value, id));
const cerrarSeccion = (id) => aplicar(cerrarFijada(estado.value, id));
const arrastre = ref(null);
let huboArrastre = false;
let soltarEscuchas = () => {};
const jalar = (e, id) => {
    if (e.button !== 0) return;
    const inicio = { x: e.clientX, y: e.clientY };
    const limite = e.currentTarget.closest(".mc-cab").getBoundingClientRect().bottom;
    huboArrastre = false;
    const mueve = (ev) => {
        if (!huboArrastre && Math.hypot(ev.clientX - inicio.x, ev.clientY - inicio.y) < 6) return;
        huboArrastre = true;
        arrastre.value = { abajo: ev.clientY > limite };
    };
    const suelta = (ev) => {
        soltarEscuchas();
        if (!huboArrastre || ev.type === "pointercancel") return;
        const abajo = ev.clientY > limite;
        if (abajo !== estado.value.fijadas.includes(id)) aplicar(abajo ? fijar(estado.value, id) : regresar(estado.value, id));
    };
    soltarEscuchas = () => {
        arrastre.value = null;
        document.removeEventListener("pointermove", mueve, true);
        document.removeEventListener("pointerup", suelta, true);
        document.removeEventListener("pointercancel", suelta, true);
    };
    document.addEventListener("pointermove", mueve, true);
    document.addEventListener("pointerup", suelta, true);
    document.addEventListener("pointercancel", suelta, true);
};
const clicAsa = (id) => {
    if (huboArrastre) { huboArrastre = false; return; } // el clic que sigue a un arrastre no cuenta
    aplicar(estado.value.fijadas.includes(id) ? regresar(estado.value, id) : fijar(estado.value, id));
};
const cambiarModo = () => { estado.value.modo = estado.value.modo === "iconos" ? "nombre" : "iconos"; guardar(); };
const mover = (grupo, borde) => { cerrarMenus(); estado.value.grupos[grupo].borde = borde; guardar(); };
const enFilas = (grupo, filas) => { estado.value.grupos[grupo].filas = filas; guardar(); };
const restablecer = () => { cerrarMenus(); estado.value = acomodoFabrica(); guardar(); };
const vacia = computed(() => {
    const suyos = GRUPOS_CINTA.filter((g) => g.pestana === vista.value.pestana);
    if (suyos.some((g) => zonaDeGrupo(g, vista.value) === "arriba")) return "";
    return "A la vista en los bordes del mapa: " + suyos.map((g) => `${g.nombre} (${vista.value.grupos[g.id].borde})`).join(", ");
});
const zonaArriba = ref(null), zonaIzquierda = ref(null), zonaDerecha = ref(null), zonaAbajo = ref(null), mcArriba = ref(null);
const zonasListas = ref(false);
// Una zona por sección fija: "fijada" (dibujar) y "fijada-<sección>"; la lógica de arrastre es la misma.
const zonasFijas = ref({});
const ponerZonaFija = (sec, el) => { if (el && zonasFijas.value[sec] !== el) zonasFijas.value[sec] = el; };
const zonaDe = (borde) => {
    if (borde.startsWith("fijada")) return zonasFijas.value[borde === "fijada" ? "dibujar" : borde.slice(7)] ?? zonasFijas.value.dibujar;
    return ({ arriba: zonaArriba, izquierda: zonaIzquierda, derecha: zonaDerecha, abajo: zonaAbajo })[borde]?.value;
};
// «Agregar elemento» y las de permiso: solo las que el mapa de verdad dibujó (misma regla que la barra).
const disponibles = ref([]);
const refrescarDisponibles = () => {
    if (!props.cinta) return;
    const ids = GRUPOS_CINTA.flatMap((g) => g.items).filter((id) => {
        const h = porId(id);
        return h && ((h.grupo !== "alta" && !h.soloSiExiste) || document.getElementById("fullscreen-map")?.querySelector(h.sel));
    });
    if (ids.join() !== disponibles.value.join()) disponibles.value = ids;
};
// El sello de entorno («Producción · versión») vive en la cabecera global: en el mapa se muestra en la cinta.
const sello = ref("");
// El mapa ocupa lo que las barras dejan libre: sus medidas se publican como variables CSS.
let medidas = "";
// #4266: la cabecera no envuelve; si su contenido no cabe, primero el buscador pasa a lupa y luego «Rutas» queda solo con icono.
// Se recuerda el ancho que necesita en tamaño normal para no parpadear al volver a medir ya compactada.
const cabRef = ref(null);
const cabeceraApretada = ref(false);
const rutasSoloIcono = ref(false);
let necesarioNormal = 0;
let ahorroLupa = 0;
const medirCabecera = () => {
    const cab = cabRef.value;
    if (!cab) return;
    if (!cabeceraApretada.value && cab.scrollWidth > 0) {
        necesarioNormal = cab.scrollWidth;
        ahorroLupa = Math.max(0, (cab.querySelector(".bu-raiz")?.offsetWidth ?? 0) - 36);
    }
    const r = compactoCabecera(cab.clientWidth, necesarioNormal, ahorroLupa);
    cabeceraApretada.value = r.buscador === "lupa";
    rutasSoloIcono.value = r.rutasSoloIcono;
};
const medirCinta = () => {
    const cont = contenedorMapa();
    if (!cont) return;
    cont.classList.toggle("mapared-cinta", props.cinta && props.activa);
    if (!props.cinta || !mcArriba.value) return;
    angosto.value = esAngosto(window.innerWidth);
    compacta.value = esCompacta(mcArriba.value.offsetWidth);
    medirCabecera();
    const v = [mcArriba.value.offsetHeight, zonaDerecha.value.offsetWidth, zonaAbajo.value.offsetHeight, zonaIzquierda.value.offsetWidth];
    ["top", "right", "bottom", "left"].forEach((lado, i) => cont.style.setProperty("--mc-" + lado, v[i] + "px"));
    if (v.join() !== medidas) { medidas = v.join(); emit("redimensionar"); }
};
let observadorCinta = null;
onMounted(() => {
    if (!props.cinta) return;
    sello.value = document.querySelector(".megaisp-prod-pill")?.textContent.replace(/\s+/g, " ").trim() ?? "";
    zonasListas.value = true;
    refrescarDisponibles();
    if (typeof ResizeObserver !== "undefined") {
        observadorCinta = new ResizeObserver(medirCinta);
        [cabRef, mcArriba, zonaDerecha, zonaAbajo, zonaIzquierda].forEach((z) => z.value && observadorCinta.observe(z.value));
    }
    window.addEventListener("resize", medirCinta);
    nextTick(medirCinta);
});
onBeforeUnmount(() => {
    observadorCinta?.disconnect();
    soltarEscuchas();
    window.removeEventListener("resize", medirCinta);
});

// Le hace clic al botón real de la barra actual (sigue existiendo, solo oculto con CSS).
const usar = (h) => {
    cerrar();
    const raizMapa = document.getElementById("fullscreen-map");
    const el = h.sel ? raizMapa?.querySelector(h.sel) : null;
    if (!el) {
        window.dispatchEvent(new CustomEvent("mapared:herramienta-no-disponible", { detail: h.id }));
        return;
    }
    (el.closest("button, a") || el).click();
    refrescarActivas();
};

const abrirYEnfocar = (g) => {
    abierto.value = g;
    avisarMenu("grupo:" + g);
    setTimeout(() => barra.value?.querySelector(".mrb-lista .mrb-item")?.focus(), 0);
};
const teclasMenu = (e) => {
    const items = [...e.currentTarget.querySelectorAll(".mrb-item")];
    const i = items.indexOf(document.activeElement);
    if (e.key === "ArrowDown") { e.preventDefault(); items[(i + 1) % items.length]?.focus(); }
    else if (e.key === "ArrowUp") { e.preventDefault(); items[(i - 1 + items.length) % items.length]?.focus(); }
    else if (e.key === "Escape") { cerrarMenus(); }
};

// composedPath: «Apagar» repinta la lista y el elemento pulsado ya no está en la página cuando llega aquí.
const dentroDe = (e, sel) => (e.composedPath?.() ?? []).some((n) => n?.nodeType === 1 && n.matches(sel));
// #2642: clic fuera de la barra (en el mapa, el árbol…) cierra lo que esté abierto; los desplegables de Quasar
// (selectores, diálogos) viven fuera de la barra en el DOM y no cuentan como «fuera».
// #2722: se escucha `pointerdown` en captura y no `click` en burbuja: Leaflet filtra/detiene parte de los clics del
// mapa (arrastre, doble clic) y el `click` no siempre llegaba a document, así que el menú se cerraba solo a veces.
const fueraClic = (e) => {
    if (props.activa && !dentroDe(e, ".mrb-arriba, .mc-barra-viva, .q-menu, .q-dialog, .q-notification")) { cerrarMenus(); return; }
    if (abierto.value && !dentroDe(e, ".mrb-menu")) abierto.value = null;
    if (rutasAbiertas.value && !dentroDe(e, ".mrb-rutasenc, .mrb-rutasayuda")) rutasAbiertas.value = false;
    if (rutasAyuda.value && !dentroDe(e, ".mrb-rutasayuda")) rutasAyuda.value = false;
};
const esc = (e) => { if (e.key === "Escape" && props.activa) cerrarMenus(); };
let quitarEscucha = () => {};

// #2510: piezas de Leaflet que se traen a la barra tal cual (misma lógica, mismos clics). Se devuelven a su
// esquina al apagar la barra nueva, antes de que Vue quite las ranuras.
const ranuraRutas = ref(null);
const ranuraCapas = ref(null);
const ponerRanuraCapas = (el) => { ranuraCapas.value = el; }; // #3088: dentro de un v-for, un ref por nombre daría un arreglo
const PIEZAS = [
    { sel: ".leaflet-control.mapared-rutas-enc", ranura: ranuraRutas },
    { sel: ".capas-panel", ranura: ranuraCapas },
];
let traidas = [];
const contenedorMapa = () => raiz.value?.closest(".mapared-map-container");
const traer = () => {
    refrescarActivas();
    refrescarDisponibles();
    const cont = contenedorMapa();
    if (!props.activa || !cont) return;
    for (const { sel, ranura } of PIEZAS) {
        const dest = ranura.value;
        const el = dest ? cont.querySelector(".leaflet-control-container " + sel) : null;
        if (!el) continue;
        traidas.push({ el, padre: el.parentNode, sig: el.nextSibling });
        dest.appendChild(el);
    }
};
const devolver = () => {
    traidas.forEach(({ el, padre, sig }) => {
        if (!el.isConnected || !padre?.isConnected) return; // el mapa se rehízo: Leaflet ya la quitó
        padre.insertBefore(el, sig && sig.parentNode === padre ? sig : null);
    });
    traidas = [];
};
// Leaflet monta sus controles después que la barra (y la capa de rutas los rehace con el mapa): se revisa cada poco.
let reloj = null;
const vigilar = (on) => {
    clearInterval(reloj); reloj = null;
    if (on) { nextTick(traer); reloj = setInterval(traer, 700); }
};
watch(() => props.activa, (on) => { if (!on) { devolver(); cerrarMenus(); ponerCapasPanel(false); nivel.value = 0; anchosNivel = {}; } vigilar(on); }); // flush «pre»: antes de quitar las ranuras

// #2497: la altura real de la franja de arriba se publica como variable CSS en el contenedor del mapa
// (los controles de arriba a la izquierda y el zoom bajan lo mismo si la barra se parte en dos renglones).
const abajo = ref(null);
let observador = null;
const publicarAlto = () => {
    const cont = contenedorMapa();
    if (!cont) return;
    cont.style.setProperty("--mrb-abajo-alto", (abajo.value ? Math.ceil(abajo.value.getBoundingClientRect().height) : 0) + "px");
    const caja = cont.getBoundingClientRect();
    if (arriba.value) cont.style.setProperty("--mrb-barra-alto", Math.max(0, Math.ceil(arriba.value.getBoundingClientRect().bottom - caja.top) - 10) + "px");
    cont.style.setProperty("--mrb-mapa-alto", Math.ceil(caja.height) + "px");
    // #2555: «Capas» crece hacia la izquierda desde su botón; su ancho se topa con el borde izquierdo del mapa (no de la
    // pantalla), y si ahí no caben dos columnas pasa a una sola con desplazamiento (a 1366 con el Árbol abierto se cortaba).
    const menuCapas = ranuraCapas.value?.parentElement;
    if (menuCapas) {
        const ancho = Math.max(200, Math.floor(menuCapas.getBoundingClientRect().right - caja.left) - 10);
        cont.style.setProperty("--mrb-capas-ancho", ancho + "px");
        cont.classList.toggle("mapared-capas-angosto", ancho < 480);
    }
    if (rutasAbiertas.value) ubicarRutas();
    ajustarNivel();
};
// #2642: se mide la barra contra la franja del mapa (ResizeObserver: solo cuando cambia de tamaño, nunca al mover el mapa).
// Cada cambio de nivel cambia el ancho de la barra y el observador vuelve a llamar aquí hasta que se estabiliza.
// Ancho que ocupan los botones en fila (no scrollWidth: un menú desplegado a la derecha lo inflaría).
const anchoNatural = (el) => {
    let fin = 0;
    for (const c of el.children) fin = Math.max(fin, c.offsetLeft + c.offsetWidth);
    const cs = getComputedStyle(el);
    return Math.ceil(fin + parseFloat(cs.paddingRight || 0) + parseFloat(cs.borderRightWidth || 0));
};
const ajustarNivel = () => {
    if (!props.activa || !barra.value || !arriba.value) return;
    const disponible = arriba.value.clientWidth;
    const necesario = anchoNatural(barra.value);
    const sig = siguienteNivel({ nivel: nivel.value, disponible, necesario, anchos: anchosNivel });
    if (sig === nivel.value) return;
    if (sig > nivel.value) anchosNivel[nivel.value] = necesario;
    nivel.value = sig;
    nextTick(ajustarNivel);
};
const observar = (el) => { if (el && observador) observador.observe(el); };
onMounted(() => {
    document.addEventListener("pointerdown", fueraClic, true); document.addEventListener("keydown", esc);
    window.addEventListener("mapared:borrar-dibujo", alCambiarBorrado);
    // #2748: la barra escucha con un id propio ("barra", que nunca se avisa). Con `null` el aviso «cerrar todos»
    // (clic en el mapa, Esc) se descartaba por `null !== null` y no cerraba Ver, Dibujar, Datos (Filtrar cajas) ni Más.
    quitarEscucha = alAbrirOtroMenu("barra", cerrarPorOtro);
    if (typeof ResizeObserver !== "undefined") {
        observador = new ResizeObserver(publicarAlto);
        [contenedorMapa(), abajo.value, arriba.value, barra.value].forEach(observar);
    }
    publicarAlto();
    vigilar(props.activa);
});
// La barra y la columna de abajo aparecen y desaparecen con la casilla: se observan cuando existen.
watch([arriba, abajo], ([a, b]) => { observar(a); observar(b); observar(barra.value); publicarAlto(); });
onBeforeUnmount(() => {
    document.removeEventListener("pointerdown", fueraClic, true); document.removeEventListener("keydown", esc);
    window.removeEventListener("mapared:borrar-dibujo", alCambiarBorrado);
    quitarEscucha();
    if (observador) observador.disconnect();
    clearInterval(reloj);
    quitarLetrero();
    devolver();
});
</script>

<style>
.mrb-raiz { --mrb-bg: #fff; --mrb-fg: #1f2937; --mrb-borde: #cbd5e1; --mrb-on: #1e88e5; }
.mrb-raiz.mrb-oscuro, .mrb-guia-card.mrb-oscuro { --mrb-bg: #1f2937; --mrb-fg: #f1f5f9; --mrb-borde: #475569; }
/* #2510: franja de arriba = la barra única (ya no hay nada en la esquina de arriba a la derecha). */
.mrb-arriba { position: absolute; top: 6px; left: 56px; right: 10px; z-index: 1002; display: flex; flex-direction: column; align-items: flex-start; gap: 3px; pointer-events: none; }
.mrb-arriba > * { pointer-events: auto; }
.mrb-barra { position: relative; max-width: 100%; flex-wrap: nowrap; display: flex; gap: 4px; align-items: center;
    background: var(--mrb-bg); color: var(--mrb-fg); border: 1px solid var(--mrb-borde); border-radius: 10px; padding: 3px; box-shadow: 0 1px 5px rgba(0,0,0,.35); }
/* #2642: un solo renglón: nada se encoge ni se parte; si no cabe, sube el nivel de compactado. */
.mrb-barra > * { flex-shrink: 0; }
.mrb-item:hover { background: rgba(30,136,229,.12); }
/* #2751: con nombre = icono a la izquierda + texto (6 px), padding 6/10, borde 0.5 px, 13 px; alto fijo de 36 px en ambos modos (la barra no crece). */
.mrb-barra .mrb-btn { box-sizing: border-box; display: inline-flex; align-items: center; gap: 6px; height: 36px; min-width: 36px; padding: 6px 10px; border: 0.5px solid var(--mrb-borde); border-radius: 8px;
    background: transparent; color: inherit; cursor: pointer; font: inherit; font-size: 13px; line-height: 1; white-space: nowrap; }
.mrb-barra .mrb-btn:hover { background: rgba(30,136,229,.12); }
/* #2751: botón activo = azul cielo #1E88E5: fondo al 16 % y texto/icono del mismo color, en ambos modos (sin morado). */
.mrb-barra .mrb-btn.mrb-on { background: rgba(30,136,229,.16); color: var(--mrb-on); border-color: var(--mrb-on); }
.mrb-btn:focus-visible, .mrb-item:focus-visible, .mrb-zbtn:focus-visible, .mrb-enlace:focus-visible { outline: 2px solid var(--mrb-on); outline-offset: 1px; }
.mrb-menu { position: relative; }
.mrb-lista { position: absolute; top: 40px; left: 0; min-width: 260px; background: var(--mrb-bg); color: var(--mrb-fg); border: 1px solid var(--mrb-borde);
    border-radius: 8px; padding: 4px; box-shadow: 0 4px 12px rgba(0,0,0,.35); display: flex; flex-direction: column; }
.mrb-item { display: flex; align-items: center; gap: 8px; min-height: 34px; padding: 0 10px; border: 0; border-radius: 6px; background: transparent; color: inherit; cursor: pointer; text-align: left; font: inherit; }
.mrb-capas { border-top: 1px solid var(--mrb-borde); margin-top: 4px; padding: 6px 10px 4px; }
.mrb-capas-tit { font-size: 11px; font-weight: 700; text-transform: uppercase; opacity: .7; margin: 4px 0; }
.mrb-op { display: flex; align-items: center; gap: 8px; min-height: 30px; cursor: pointer; }
.mrb-op input { accent-color: var(--mrb-on); width: 16px; height: 16px; }
.mrb-op input:focus-visible { outline: 2px solid var(--mrb-on); outline-offset: 2px; }
/* #2667: herramienta encendida (filtro / salud / árbol derivado) y punto en su menú. */
.mrb-item--on { background: rgba(30,136,229,.16); font-weight: 600; }
.mrb-activo { margin-left: auto; font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 8px; background: var(--mrb-on); color: #fff; white-space: nowrap; }
.mrb-punto { width: 8px; height: 8px; border-radius: 50%; background: var(--mrb-on); display: inline-block; }
.mrb-nota { font-size: 11px; opacity: .7; margin-top: 4px; max-width: 250px; }
.mrb-guia { border-top: 1px solid var(--mrb-borde); margin-top: 4px; }
.mrb-zoom { position: absolute; top: calc(var(--mrb-barra-alto, 40px) + 20px); left: 10px; z-index: 1002; display: flex; flex-direction: column; gap: 2px; background: var(--mrb-bg); color: var(--mrb-fg);
    border: 1px solid var(--mrb-borde); border-radius: 10px; padding: 3px; box-shadow: 0 1px 5px rgba(0,0,0,.35); }
.mrb-zbtn { width: 34px; height: 34px; border: 0; border-radius: 8px; background: transparent; color: inherit; cursor: pointer; }
.mrb-zbtn:hover { background: rgba(30,136,229,.12); }
.mrb-abajo { position: absolute; left: 56px; bottom: 8px; z-index: 1002; display: flex; flex-direction: column; align-items: flex-start; gap: 8px; max-width: calc(100% - 72px); }
.mrb-lista.mrb-ptexto { min-width: 0; width: 260px; padding: 6px 10px; font-size: 12px; }
.mrb-esquina { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; font-size: 12px; max-width: 100%; }
.mrb-enlace { min-height: 24px; background: var(--mrb-bg); color: var(--mrb-on); border: 1px solid var(--mrb-borde); border-radius: 8px; padding: 0 8px; cursor: pointer; }
.mrb-guia-card { width: 640px; max-width: 95vw; background: var(--mrb-bg, #fff); color: var(--mrb-fg, #1f2937); }
.mrb-guia-cuerpo { max-height: 60vh; overflow: auto; }
.mrb-guia-grupo { margin: 10px 0 4px; font-weight: 700; color: #1e88e5; }
.mrb-guia-fila { display: flex; gap: 10px; padding: 6px 0; border-bottom: 1px solid var(--mrb-borde, #e2e8f0); }
.mrb-guia-icono { color: #1e88e5; }
.mrb-guia-nombre { font-weight: 600; }
.mrb-guia-texto { font-size: 13px; opacity: .9; }
/* #2510: «Capas» al final de la barra (azul #1E88E5) y su panel debajo de él. */
.mrb-capasmenu { position: relative; }
/* #2555: el tope de ancho sale del mapa (--mrb-capas-ancho), y con el panel abierto la franja de arriba sube sobre el zoom (.mrb-zoom, 1002). */
.mapared-barra-nueva-on.mapared-capas-abiertas .mrb-arriba { z-index: 1003; }
.mapared-barra-nueva-on.mapared-capas-abiertas .mrb-ranura--capas .capas-panel { top: 40px; right: 0; margin: 0; float: none; width: max-content; max-width: min(480px, var(--mrb-capas-ancho, 90vw));
    max-height: calc(var(--mrb-mapa-alto, 80vh) - var(--mrb-barra-alto, 40px) - 30px); box-shadow: 0 4px 12px rgba(0,0,0,.35); }
/* #3020: secciones con nombre pequeño arriba, separadas por una línea fina. */
.mrb-seccion { display: flex; flex-direction: column; gap: 1px; }
.mrb-seccion__nombre { font-size: 10px; line-height: 12px; opacity: .65; padding-left: 4px; white-space: nowrap; }
.mrb-seccion__fila { display: flex; gap: 4px; align-items: center; }
.mrb-seccion--mas { margin-left: auto; }
.mrb-lista.mrb-lista--der { left: auto; right: 0; }
.mrb-sep { width: 1px; align-self: stretch; margin: 4px 2px; background: var(--mrb-borde); }
/* #2510: rutas encendidas = icono con globito; la lista es el panel de siempre traído a la barra (sin su título ni su leyenda: van aquí). */
.mrb-letrero { position: fixed; z-index: 1010; max-width: 220px; padding: 4px 8px; border-radius: 6px; font-size: 12px; background: var(--mrb-fg); color: var(--mrb-bg); box-shadow: 0 2px 6px rgba(0,0,0,.3); pointer-events: none; }
.mrb-barra .mrb-btn.mrb-solo { position: relative; width: 36px; padding: 0; justify-content: center; }
.mrb-globito { position: absolute; top: 0; right: -2px; min-width: 16px; height: 16px; padding: 0 3px; border-radius: 8px; background: var(--mrb-on); color: #fff;
    font-size: 10px; font-weight: 700; line-height: 16px; text-align: center; box-shadow: 0 0 0 2px var(--mrb-bg); }
.mrb-rutasenc { position: relative; }
.mrb-barra .mrb-btn.mrb-lampara-gris { color: var(--mrb-fg-suave, #8a8f98); }
.mrb-rutasenc__tit { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; font-weight: 600; margin-bottom: 4px; }
.mrb-rutasenc__resumen { font-weight: 400; font-size: 11px; color: var(--mrb-fg-suave, #8a8f98); white-space: nowrap; }
.mrb-lista.mrb-rutasenc__lista { left: 0; right: auto; min-width: 0; width: min(340px, 90vw); padding: 8px 10px; font-size: 12px; overflow: auto;
    max-height: calc(var(--mrb-mapa-alto, 80vh) - var(--mrb-barra-alto, 40px) - 30px); }
.mrb-lista.mrb-rutasenc__lista--izq { left: auto; right: 0; }
/* #2587: con la lista abierta, la franja de arriba sube sobre el zoom (.mrb-zoom, 1002), igual que con Capas. */
.mrb-arriba.mrb-arriba--rutas { z-index: 1003; }
.mrb-rutasenc__tit { font-weight: 600; margin-bottom: 4px; }
.mrb-rutasenc__ley { max-width: none; border-top: 1px solid var(--mrb-borde); padding-top: 4px; }
.mrb-ranura .mapared-rutas-enc.leaflet-control { float: none; margin: 0; padding: 0; background: transparent; color: inherit; box-shadow: none; min-width: 0; max-width: none; max-height: none; overflow: visible; }
.mrb-ranura .mapared-rutas-enc__titulo, .mrb-ranura .mapared-rutas-enc__leyenda { display: none; }
/* #2642: con la barra nueva el selector de mapa base de Leaflet se oculta: «Ver > Mapa base» ya ofrece Calles y Satélite. */
.mapared-barra-nueva-on .leaflet-control-layers { display: none; }
/* #2510: con poco ancho los botones quedan solo con su icono (letrero = title, nombre = aria-label). */
/* #2751: el icono de cada menú se ve también con nombre (antes solo en modo icono). */
.mrb-gicono { display: inline-flex; }
.mrb-solo-iconos .mrb-barra .mrb-btn > span:not(.mrb-globito), .mrb-solo-iconos .mrb-barra .mrb-btn .mrb-chev { display: none; }
/* #2751: solo icono = botones cuadrados de 36 px; «Capas» también (sin modo mixto). */
.mrb-solo-iconos .mrb-barra .mrb-btn { width: 36px; padding: 0; justify-content: center; }
/* El buscador de direcciones nativo y el panel de capas de la red quedan recogidos (el panel, hasta pulsar «Capas»). */
.mapared-barra-nueva-on .leaflet-control-geocoder { display: none; }
.mapared-barra-nueva-on:not(.mapared-capas-abiertas) .capas-panel { display: none; }
/* #2508: con overflow visible lo que no cabía se salía del fondo blanco sobre el mapa; ahora el panel tiene tope de ancho y,
   si aun así no cabe en alto, desplaza por dentro (no se encima con la barra, el árbol ni el buscador). */
.mapared-barra-nueva-on.mapared-capas-abiertas .capas-panel { position: absolute; top: 46px; right: 46px; z-index: 1004; max-height: calc(100% - 60px); max-width: min(480px, calc(100% - 92px)); overflow-y: auto; overflow-x: hidden; }
/* #2504: «Capas» se despliega completo, sin barra: filas compactas y, si la pantalla es baja, dos columnas en el mismo panel.
   El desplazamiento queda solo como último recurso (pantalla muy baja). */
.mapared-barra-nueva-on .capas-panel__body { padding: 2px 8px 4px; gap: 0; }
.mapared-barra-nueva-on .capas-panel__row { padding: 1px 0; line-height: 1.25; white-space: nowrap; }
.mapared-barra-nueva-on .capas-panel__row input[type="checkbox"] { margin: 0; }
/* #2508: el texto largo de «Solo de rutas encendidas» se parte en renglones (antes ensanchaba todo el panel) y
   «Mostrar todas las troncales» queda sangrada bajo «Troncales». */
.mapared-barra-nueva-on .capas-panel__row--rutas small { white-space: normal; max-width: 210px; }
.mapared-barra-nueva-on .capas-panel__row--todas-troncales { padding-left: 18px; }
@media (max-height: 899px) {
    /* #2508: dos columnas que se llenan de arriba abajo (la rejilla por filas las emparejaba de lado y se veía revuelto). */
    .mapared-barra-nueva-on.mapared-capas-abiertas .capas-panel__body:not([style*="display: none"]) { display: block !important; column-count: 2; column-gap: 14px; }
    .mapared-barra-nueva-on.mapared-capas-abiertas .capas-panel__row { break-inside: avoid; }
    /* #2555: si el mapa no deja 480 px a la izquierda de «Capas», una sola columna (el panel ya desplaza por dentro). */
    /* #2515: «columns: auto» (sin multicolumna) y no «column-count: 1»: con el alto topado, una sola columna desbordaba
       en columnas implícitas hacia la derecha y «Leyenda de colores» quedaba oculta por el overflow-x del panel. */
    .mapared-barra-nueva-on.mapared-capas-abiertas.mapared-capas-angosto .capas-panel__body:not([style*="display: none"]) { columns: auto; }
}
/* Con la barra nueva activa se ocultan (no se borran) los botones sueltos de la barra actual.
   Se dejan visibles los paneles que se despliegan solos: mapa base (capas de Leaflet) y buscador de direcciones. */
.mapared-barra-nueva-on .leaflet-control-zoom,
.mapared-barra-nueva-on .easy-button-container,
.mapared-barra-nueva-on .leaflet-control-cascadeButtons,
.mapared-barra-nueva-on .mapared-recientes-btn,
.mapared-barra-nueva-on .mapared-ayuda-btn,
.mapared-barra-nueva-on .mapared-pendientes-btn,
.mapared-barra-nueva-on .mapared-cadena-luz-btn,
.mapared-barra-nueva-on .mapared-revision-mediciones-btn,
.mapared-barra-nueva-on .mapared-lupa-btn,
.mapared-barra-nueva-on .mapared-zonas-cobertura-btn { visibility: hidden; position: absolute; width: 0; height: 0; overflow: hidden; pointer-events: none; }
/* #2480: los controles de Leaflet de arriba a la izquierda (acciones de proyecto, capas, leyenda) ya no quedan debajo de la barra ni del zoom:
   bajan de la franja de la barra y se corren a la derecha del zoom. La leyenda de la ruta de luz sube sobre la columna de abajo. */
.mapared-barra-nueva-on .leaflet-top.leaflet-left { top: calc(var(--mrb-barra-alto, 40px) + 10px); left: 46px; }
.mapared-barra-nueva-on .mapared-ruta-luz-leyenda { bottom: 110px; }
/* #2497/#2510: con la barra nueva ya no queda nada propio abajo a la izquierda (la casilla subió y «Rutas encendidas» está en la barra);
   --mrb-abajo-alto vale 0 y ahí solo quedan zoom y escala. Mientras la barra trae sus piezas, en la esquina no se ven. */
.mapared-barra-nueva-on .leaflet-control-container .leaflet-control-layers,
.mapared-barra-nueva-on .leaflet-control-container .mapared-rutas-enc { visibility: hidden; }
.mapared-barra-nueva-on .leaflet-bottom.leaflet-left { left: 46px; bottom: calc(var(--mrb-abajo-alto, 40px) + 8px); }
.mapared-barra-nueva-on .leaflet-bottom.leaflet-left .leaflet-control { margin-bottom: 8px; }
/* Botones de dibujo: invisibles pero en su sitio, para que «Terminar / Cancelar» de Leaflet.draw sigan donde siempre. */
.mapared-barra-nueva-on .leaflet-draw-toolbar:not(.leaflet-draw-actions) { opacity: 0; pointer-events: none; }
/* === #3088: cinta de herramientas (plana, sin sombras, azul #1E88E5) === */
.mc { position: absolute; inset: 0; z-index: 1003; pointer-events: none; color: var(--mrb-fg); }
.mc-barra-viva { pointer-events: auto; background: var(--mrb-bg); color: var(--mrb-fg); }
.mc-top { position: absolute; top: 0; left: 0; right: 0; z-index: 2; border-bottom: 1px solid var(--mrb-borde); pointer-events: auto; background: var(--mrb-bg); }
.mc-cab { display: flex; flex-wrap: nowrap; align-items: center; gap: 6px; padding: 4px 6px; border-bottom: 1px solid var(--mrb-borde); }
.mc-tabs { display: flex; flex-wrap: wrap; gap: 2px; }
.mc-tab { border: 0; border-bottom: 2px solid transparent; background: transparent; color: inherit; cursor: pointer; font: inherit; font-size: 13px; padding: 7px 10px; }
.mc-tab--on { border-bottom-color: var(--mrb-on); color: var(--mrb-on); font-weight: 600; }
.mc-tab--fijada { color: var(--mrb-on); }
.mc-asa { align-self: center; display: inline-flex; border: 0; border-radius: 6px; background: transparent; color: inherit; cursor: grab; padding: 4px 2px; margin-left: -6px; touch-action: none; opacity: .65; }
.mc-asa:hover { background: rgba(30,136,229,.12); opacity: 1; }
.mc-asa--on { color: var(--mrb-on); background: rgba(30,136,229,.16); opacity: 1; }
.mc-asa:focus-visible { outline: 2px solid var(--mrb-on); outline-offset: 1px; }
.mc-fijada { display: flex; align-items: stretch; border-top: 1px solid var(--mrb-borde); }
.mc-zona--fijada { flex: 1; min-width: 0; }
.mc-fijada-acciones { display: flex; flex-direction: column; justify-content: center; gap: 4px; padding: 4px 6px; }
.mc-soltar { position: absolute; top: 100%; left: 0; right: 0; z-index: 3; padding: 22px 10px; text-align: center; font-size: 12px; border: 2px dashed #1e88e5; background: var(--mrb-bg); color: #1e88e5; pointer-events: none; }
.mc-soltar--sobre { background: #e3f2fd; font-weight: 600; }
.mc-hueco { flex: 1; }
.mc-sello { font-size: 11px; font-weight: 600; opacity: .75; white-space: nowrap; }
body:has(.mapared-cinta) .megaisp-prod-pill { display: none; }
.mc-aviso { font-size: 12px; opacity: .75; padding: 6px 10px; }
.mc .mrb-btn { box-sizing: border-box; display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 34px; min-width: 34px; padding: 0 8px; border: 0.5px solid var(--mrb-borde); border-radius: 6px; background: transparent; color: inherit; cursor: pointer; font: inherit; font-size: 12px; line-height: 1; white-space: nowrap; }
.mc .mrb-btn:hover { background: rgba(30,136,229,.12); }
.mc .mrb-btn.mrb-on { background: rgba(30,136,229,.16); color: var(--mrb-on); border-color: var(--mrb-on); }
.mc .mrb-btn.mrb-solo { position: relative; width: 34px; padding: 0; }
.mc .mrb-capas-btn { height: 34px; }
.mc-zona--arriba { display: flex; flex-wrap: wrap; align-items: stretch; }
.mc-zona--abajo { position: absolute; left: 0; right: 0; bottom: 0; display: flex; flex-wrap: wrap; align-items: stretch; }
.mc-zona--abajo:not(:empty) { border-top: 1px solid var(--mrb-borde); }
.mc-grupo { display: flex; flex-direction: column; justify-content: space-between; gap: 2px; padding: 4px 6px; border-right: 1px solid var(--mrb-borde); max-width: 100%; }
.mc-items { display: flex; flex-wrap: wrap; align-items: center; gap: 4px; }
.mc-pie { display: flex; align-items: center; justify-content: center; gap: 4px; font-size: 11px; opacity: .8; }
.mc-mover { border: 0; background: transparent; color: inherit; cursor: pointer; padding: 1px 3px; border-radius: 4px; }
.mc-mover:hover { background: rgba(30,136,229,.16); }
.mc-grupo--filas { flex-direction: row-reverse; align-items: center; }
.mc-grupo--filas .mc-pie { flex-direction: column; max-width: 90px; text-align: center; }
.mc-grupo--filas .mc-items { display: grid; grid-auto-flow: column; grid-template-rows: repeat(2, auto); justify-content: start; overflow: visible; }
/* Lados: una columna de iconos; si no caben en el alto, siguen en otra columna. */
.mc-zona--lado { position: absolute; top: var(--mc-top, 90px); bottom: var(--mc-bottom, 0px); display: grid; grid-auto-flow: column; grid-template-rows: repeat(auto-fill, 36px); gap: 2px; align-content: start; padding: 3px; }
.mc-zona--lado:empty { display: none; }
.mc-zona--izquierda { left: 0; border-right: 1px solid var(--mrb-borde); }
.mc-zona--derecha { right: 0; border-left: 1px solid var(--mrb-borde); }
.mc-zona--lado .mc-grupo, .mc-zona--lado .mc-items, .mc-zona--lado .mc-pie { display: contents; }
.mc-zona--lado .mc-nombre, .mc--compacta .mc-nombre { display: none; }
.mc-zona--lado .mc-mover { height: 22px; align-self: center; border-bottom: 1px solid var(--mrb-borde); border-radius: 0; }
/* Solo iconos (elegido, en los lados y en celular): el nombre queda en el globo y en aria-label. */
.mc--iconos .mc-zona .mrb-btn, .mc-zona--lado .mrb-btn, .mc-zona--lado .mrb-capas-btn { width: 34px; padding: 0; }
.mc--iconos .mc-zona .mrb-btn > span:not(.mrb-globito), .mc--iconos .mc-zona .mrb-btn .q-icon ~ span, .mc-zona--lado .mrb-btn > span:not(.mrb-globito), .mc-zona--lado .mrb-capas-btn > span { display: none; }
.mc--iconos .mc-zona .mrb-btn .mrb-chev, .mc-zona--lado .mrb-btn .mrb-chev { display: none; }
.mc--iconos .mrb-capas-btn { width: 34px; padding: 0; }
.mc--iconos .mrb-capas-btn > span { display: none; }
/* El selector de proyecto (componente aparte) también queda en solo icono; el nombre sigue en su globo. */
.mc--iconos .mc-zona .mrp-chip, .mc-zona--lado .mrp-chip { width: 34px; min-width: 34px; padding: 0; justify-content: center; }
.mc--iconos .mc-zona .mrp-chip > :not(:first-child), .mc-zona--lado .mrp-chip > :not(:first-child) { display: none; }
/* Los desplegables se abren hacia el mapa. */
.mc-zona--izquierda .mrb-lista { top: 0; left: 40px; }
.mc-zona--derecha .mrb-lista { top: 0; left: auto; right: 40px; }
.mc-zona--abajo .mrb-lista { top: auto; bottom: 40px; }
.mc-menu { display: flex; flex-direction: column; min-width: 150px; padding: 4px; background: #fff; color: #1f2937; }
.mc-menu--oscuro { background: #1f2937; color: #f1f5f9; }
.mc-menu-tit { font-size: 11px; font-weight: 700; padding: 4px 8px; }
.mc-op { display: flex; align-items: center; gap: 8px; min-height: 32px; padding: 0 8px; border: 0; border-radius: 6px; background: transparent; color: inherit; cursor: pointer; font: inherit; text-align: left; }
.mc-op:hover { background: rgba(30,136,229,.12); }
.mc-op--on { color: #1e88e5; font-weight: 600; }
.mc-op--sep { border-top: 1px solid #cbd5e1; border-radius: 0; }
/* El mapa queda al centro, con el espacio que dejan las barras. */
.mapared-cinta #map { position: relative; top: var(--mc-top, 0px); left: var(--mc-left, 0px); width: calc(100% - var(--mc-left, 0px) - var(--mc-right, 0px)) !important; height: calc(100% - var(--mc-top, 0px) - var(--mc-bottom, 0px)) !important; min-height: 0 !important; }
.mapared-cinta .mrb-zoom { top: calc(var(--mc-top, 0px) + 10px); left: calc(var(--mc-left, 0px) + 10px); box-shadow: none; }
.mapared-cinta.mapared-barra-nueva-on .leaflet-top.leaflet-left { top: 0; left: 46px; }
.mapared-cinta .mapared-ruta-luz-leyenda { left: calc(60px + var(--mc-left, 0px)); bottom: calc(110px + var(--mc-bottom, 0px)); }
.mapared-cinta .mapared-arbol-pestana { left: var(--mc-left, 0px); }
.mapared-cinta .mapared-ficha-pon { margin-top: var(--mc-top, 0px); margin-right: var(--mc-right, 0px); }
.mapared-cinta.mapared-capas-abiertas .mrb-ranura--capas .capas-panel { display: block; position: absolute; top: 40px; left: 0; right: auto; margin: 0; float: none; width: max-content; max-width: min(480px, 80vw); max-height: 60vh; overflow-y: auto; z-index: 1006; }
.mapared-cinta.mapared-capas-abiertas .mc-zona--derecha .capas-panel { left: auto; right: 40px; top: 0; }
.mapared-cinta.mapared-capas-abiertas .mc-zona--abajo .capas-panel { top: auto; bottom: 40px; }
</style>
