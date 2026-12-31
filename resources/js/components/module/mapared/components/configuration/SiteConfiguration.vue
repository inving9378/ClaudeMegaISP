<template>
    <q-dialog
        v-model="dialog"
        persistent
        full-width
        full-height
        @before-show="onShowDialog"
        @show="panelListo = true"
        @hide="onHide"
    >
        <q-layout
            view="hHh LpR lFr"
            container
            class="bg-white"
            style="height: 500px"
        >
            <q-header class="mr-cabecera">
                <!-- M-S7 Tanda 1: encabezado azul, pestañas y barra de herramientas del diseño aprobado -->
                <q-toolbar class="mr-cabecera__titulo">
                    <q-toolbar-title>Configurar site · {{ nombreSite }}</q-toolbar-title>
                    <q-btn icon="close" flat round dense @click="cerrar" />
                </q-toolbar>
                <!-- #2455: ruta de cajas recorridas con «Ir al otro extremo» (un clic vuelve a una caja). -->
                <ruta-cajas :actual-id="object?.id ?? null" />
                <q-tabs
                    v-model="tabDevice"
                    dense
                    align="left"
                    class="mr-pestanas"
                    active-color="primary"
                    indicator-color="primary"
                    @update:model-value="onTabChange"
                >
                    <q-tab no-caps name="marker-information" label="Información" />
                    <q-tab no-caps name="marker-config" label="Dispositivos y conexiones" />
                    <!-- #1402 (M-S6) -->
                    <q-tab no-caps name="material" label="Material" />
                    <q-tab no-caps name="evidencias" icon="photo_camera" :label="contadorEvidencias ? `Evidencias · ${contadorEvidencias}` : 'Evidencias'" />
                </q-tabs>
                <!-- #2035: v-show y no v-if: `#mr-barra-ducto` debe existir siempre que SiteRejillas (Teleport) esté montado -->
                <q-toolbar v-show="tabDevice === 'marker-config'" class="mr-herramientas">
                    <!-- #1989: barra compacta (botones de 34 px, con title y aria-label); hace wrap, nada se corta -->
                    <q-btn-toggle
                        v-model="cara"
                        dense
                        no-caps
                        unelevated
                        toggle-color="primary"
                        :options="[
                            { label: 'Frente', value: 'frente' },
                            { label: 'Atrás', value: 'atras' },
                        ]"
                    />
                    <span class="mr-grupo">
                        <!-- #2065: interruptor: muestra u oculta TODAS las líneas del site -->
                        <q-btn
                            class="mr-btn-ver"
                            unelevated
                            no-caps
                            dense
                            :color="lineasVisibles ? 'primary' : 'grey-7'"
                            :icon="lineasVisibles ? 'visibility' : 'visibility_off'"
                            :label="textoBotonLineas"
                            :title="textoBotonLineas"
                            :aria-label="textoBotonLineas"
                            :aria-pressed="lineasVisibles ? 'true' : 'false'"
                            :loading="cargandoLineas"
                            @click="alternarLineas"
                        >
                            <template #loading><q-spinner size="18px" class="q-mr-sm" />Cargando conexiones…</template>
                        </q-btn>
                        <q-btn class="mr-btn34 mr-btn-rutas" unelevated :title="tituloRutas" :aria-label="tituloRutas" @click="alternarTodasRutas">
                            <icono-rutas :encendidas="todasLasRutas.length > 0" />
                            <q-badge v-if="todasLasRutas.length" class="mr-contador" floating color="grey-10" :label="todasLasRutas.length" />
                        </q-btn>
                        <q-btn v-if="hasEdit" class="mr-btn34" unelevated color="grey-7" icon="undo" :title="deshacerRestante ? `Deshacer (${deshacerRestante} s)` : 'Deshacer'" aria-label="Deshacer" :disable="!deshacerRestante" @click="deshacerMovimiento" />
                    </span>
                    <!-- Ducto / Cable: los pinta SiteRejillas (dueño de las entradas) aquí mismo -->
                    <span id="mr-barra-ducto" class="mr-grupo"></span>
                    <span class="mr-grupo">
                        <q-btn class="mr-btn34" unelevated color="teal" icon="hub" title="Zonas PON" aria-label="Zonas PON">
                            <q-badge class="mr-contador" floating color="grey-9">{{ zonasResumen.con }}/{{ zonasResumen.total }}</q-badge>
                            <q-menu class="mr-menu-flotante" anchor="bottom left" self="top left">
                                <div class="q-pa-sm text-caption" style="width: 300px">
                                    <div class="text-subtitle2 q-mb-xs">Zonas PON</div>
                                    <div class="row q-col-gutter-xs items-center q-mb-xs">
                                        <q-input v-model="zonasForm.codigo" dense outlined label="Código del site" class="col-6" :readonly="!hasEdit" maxlength="10" />
                                        <q-input v-model="zonasForm.prefijo" dense outlined label="Prefijo" class="col-4" :readonly="!hasEdit" maxlength="5" />
                                        <div class="col-2">
                                            <q-btn v-if="hasEdit" dense flat round icon="save" :disable="!zonasFormCambiado" @click="guardarZonasConfig"><q-tooltip>Guardar código y prefijo</q-tooltip></q-btn>
                                        </div>
                                    </div>
                                    <div>Ejemplo: <b>{{ etiquetaZona(zonasConfig.codigo, `${zonasConfig.prefijo}1`) }}</b> (la caja y el conector los agrega la nomenclatura del cliente)</div>
                                    <div>{{ zonasResumen.total }} puertos PON · {{ zonasResumen.con }} con zona · {{ zonasResumen.sin }} sin zona</div>
                                    <div v-if="zonasResumen.repetidas" class="text-negative">{{ zonasResumen.repetidas }} zona(s) repetida(s) en el site</div>
                                    <div v-if="zonasResumen.difieren" class="text-warning text-weight-medium q-mt-xs">
                                        El orden visual cambió: {{ zonasResumen.difieren }} zona(s) ya no siguen el orden. Las zonas guardadas no se renumeran solas.
                                    </div>
                                    <div v-if="hasEdit" class="q-mt-xs q-gutter-xs">
                                        <q-btn dense no-caps outline color="primary" size="sm" :disable="!zonasResumen.sin" label="Proponer faltantes" @click="abrirPropuestaZonas('faltantes')" />
                                        <q-btn dense no-caps outline color="warning" size="sm" :disable="!zonasResumen.difieren && !zonasResumen.sin" label="Reproponer todas" @click="abrirPropuestaZonas('todas')" />
                                    </div>
                                </div>
                            </q-menu>
                        </q-btn>
                        <q-btn class="mr-btn34" unelevated color="primary" icon="dns" title="Racks y equipos" aria-label="Racks y equipos">
                            <q-badge class="mr-contador" floating color="grey-9">{{ racks.length }}</q-badge>
                            <q-menu class="mr-menu-flotante" anchor="bottom left" self="top left">
                                <div class="q-pa-sm" style="width: 300px; max-height: 60vh; overflow: auto">
                                    <div v-for="rack in racks" :key="`pr-${rack.id}`" class="q-mb-xs">
                                        <div class="mr-arbol__rack">
                                            {{ rack.name }}
                                            <span class="text-grey-7">· {{ usoRack(rack) }}/{{ capacidadDe(rack, cfgDisposicion) }}U</span>
                                        </div>
                                        <div
                                            v-for="device in equiposVisiblesEnArbol(rack)"
                                            :key="`pe-${device.type}-${device.id}`"
                                            class="mr-arbol__equipo"
                                            :class="{ 'mr-arbol__equipo--sel': seleccionado === device.id }"
                                            @click="seleccionarEquipo(device)"
                                        >
                                            <span class="ellipsis">{{ device.name }}</span>
                                            <span class="text-caption text-grey-7">{{ rangoU(device) }}</span>
                                            <q-space />
                                            <button type="button" class="mr-ojo" :class="{ 'mr-ojo--on': ojoEncendido(device) }" @click.stop="alternarOjo(device)">
                                                {{ ojoEncendido(device) ? "Visible" : "Oculto" }}
                                            </button>
                                        </div>
                                    </div>
                                    <div v-if="!racks.length" class="text-caption text-grey-7 q-pa-sm">Este site aún no tiene racks.</div>
                                    <leyenda-conectores class="q-mt-sm" columna />
                                </div>
                            </q-menu>
                        </q-btn>
                    </span>
                    <q-input
                        v-model="busqueda"
                        dense
                        outlined
                        clearable
                        placeholder="Buscar equipo o puerto"
                        class="mr-buscador mr-ico-filtro"
                    >
                        <template #prepend><q-icon name="search" /></template>
                    </q-input>
                    <!-- #2047: al escribir una zona se puede encender desde aquí -->
                    <q-btn v-for="z in zonasBuscadas" :key="z.portId" dense unelevated no-caps color="orange-9" icon="fa fa-thumbtack" class="mr-encender-zona" :label="`${zonaEncendida(z.portId) ? 'Apagar' : 'Encender'} zona ${z.etiqueta}`" :title="z.olt" @click="alternarRutaFija(`zona-${z.portId}`)" />
                    <q-space />
                    <span class="mr-grupo">
                        <q-btn class="mr-btn34" unelevated color="grey-7" icon="mdi-sync" title="Actualizar" aria-label="Actualizar" @click="loadData" />
                        <q-btn v-if="hasEdit" class="mr-btn34" unelevated color="primary" icon="door_back" title="Agregar rack" aria-label="Agregar rack" @click="abrirNuevoRack" />
                        <q-btn v-if="hasEdit && !cuartoGuardado" class="mr-btn34" unelevated color="primary" icon="crop_free" title="Definir el cuarto del site" aria-label="Definir el cuarto del site" @click="pedirCuarto = { metros: null, holgura: 1 }" />
                        <q-btn
                            v-if="hasEdit"
                            class="mr-btn34"
                            unelevated
                            :color="enableMultiConnections ? 'positive' : 'grey-7'"
                            icon="mdi-format-list-checkbox"
                            :title="`${enableMultiConnections ? 'Deshabilitar' : 'Habilitar'} conexión múltiple`"
                            :aria-label="`${enableMultiConnections ? 'Deshabilitar' : 'Habilitar'} conexión múltiple`"
                            @click="
                                {
                                    unselectAllPort();
                                    enableMultiConnections = !enableMultiConnections;
                                }
                            "
                        />
                        <q-btn class="mr-btn34" unelevated color="primary" icon="inventory_2" title="Material del proyecto" aria-label="Material del proyecto" @click="tabDevice = 'material'" />
                        <!-- #1674 (S8 de #1666): reconfigurar la disposición de los equipos del site, en lote y solo redibujando -->
                        <ReconfigurarDisposicion v-if="hasEdit && object && object.id" :site-id="object.id" @cambio="loadData" />
                    </span>
                </q-toolbar>
            </q-header>

            <q-page-container>
                <q-page>
                    <evidencias-tab
                        v-if="tabDevice === 'evidencias'"
                        tipo="site"
                        :objeto-id="object.id"
                        :puede-editar="hasEdit"
                        @contador="(n) => (contadorEvidencias = n)"
                    />
                    <div
                        class="column marker-information"
                        style="margin-right: 0px"
                        v-show="tabDevice === 'marker-information'"
                    >
                        <site-informacion
                            :object="object"
                            :has-edit="hasEdit"
                            :activa="tabDevice === 'marker-information'"
                            @updated="(o) => emits('updated', o)"
                            @dirty="(v) => (infoSinGuardar = v)"
                            @cerrar="cerrar"
                            @siguiente="irADispositivos"
                        />
                    </div>
                    <!-- #1402 (M-S6): punto de montaje de la pestaña Material -->
                    <material-site
                        v-if="tabDevice === 'material'"
                        :site-id="object.id"
                        :has-edit="hasEdit"
                        @completar-conectores="irADispositivos"
                    />
                    <!-- #2050: el lienzo no se monta hasta la primera entrada a «Dispositivos y conexiones»; después, v-show -->
                    <div v-if="cargandoEstructura && tabDevice === 'marker-config'" class="mr-cargando-lienzo" role="status">
                        <q-spinner color="primary" size="42px" />
                        <span>Cargando cuarto, racks y equipos…</span>
                    </div>
                    <div
                        v-if="lienzoMontado"
                        class="mr-zoom-caja"
                        ref="zoomCaja"
                        @pointerdown.capture="iniciarPanMedio"
                        @pointerdown="iniciarPan"
                        @wheel="alRueda"
                        @dblclick.prevent
                        :style="{ height: `${10000 * zoom}px`, '--mr-paso': `${20 * zoom}px`, '--mr-mx': `${margenFuera.x}px`, '--mr-my': `${margenFuera.y}px` }"
                        v-show="tabDevice === 'marker-config'"
                    >
                    <div
                        class="map-workspace-container"
                        ref="workspace"
                        :class="{ 'mr-moviendo': !!arrastrandoLienzo, 'mr-detalle-bajo': zoom < ZOOM_DETALLE }"
                        :style="{
                            '--mr-canal': `${cfgDisposicion.canal_px}px`,
                            '--mr-mx': `${margenFuera.x}px`,
                            '--mr-my': `${margenFuera.y}px`,
                            transform: `translate(calc(var(--mr-mx, 0px) + var(--mr-pan-x, 0px)), calc(var(--mr-my, 0px) + var(--mr-pan-y, 0px))) scale(${zoom})`,
                            transformOrigin: '0 0',
                            width: `${100 / zoom}%`,
                        }"
                    >
                        <div
                            v-if="cuarto"
                            class="mr-cuarto"
                            :class="{ 'mr-rechazado-cuarto': rechazada === 'cuarto' }"
                            :style="{ width: `${cuarto.ancho_px}px`, height: `${cuarto.alto_px}px`, '--mr-inv': 1 / Math.min(zoom || 1, 1) }"
                        >
                            <!-- #3000: el borde envuelve a todos los racks (crece solo); la medida es la guardada en metros.
                                 Borde y rótulo se compensan con el zoom alejado para que se vean igual al encuadrar. -->
                            <span class="mr-cuarto__etiqueta">Cuarto{{ medidaCuarto }}</span>
                        </div>
                        <!-- #2182: dónde caería el equipo que se está arrastrando -->
                        <div
                            v-if="destinoArrastre"
                            class="mr-destino"
                            :class="{ 'mr-destino--no': !!destinoArrastre.motivo }"
                            :style="destinoArrastre.estilo"
                            role="status"
                        >
                            <span>{{ destinoArrastre.texto }}</span>
                        </div>
                        <site-rejillas
                            ref="rejillasRef"
                            v-if="panelListo"
                            integrado
                            :site-id="object.id"
                            :has-edit="hasEdit"
                            :cuarto="cuarto"
                            :cara="cara"
                            :troncales="troncalesCascada"
                            :pista="pistaPunta"
                            @cambio="(d) => { if (d.entradas) entradasM2 = d.entradas; recargarEntradasM2({ puente: false }); }"
                            @cables="(lista) => (puenteEntradas = lista)"
                            @sobre="puntaSobre"
                            @fin="limpiarVistaPunta"
                            @soltar="soltarPuntaEntrada"
                            @conectar-completo="(t) => abrirCableCompleto(t)"
                        >
                        </site-rejillas>
                        <!-- #2164/#2218: columna fija «Bandeja de llegada» junto al equipo, siempre visible en Atrás -->
                        <!-- #2767: con la llave de la bandeja nueva, la columna de solo lectura (F2) ocupa su lugar -->
                        <!-- #3205: una columna por ODF, cada una con su propio cable de llegada -->
                        <template v-if="bandejaVisible && bandejaColumnaOn">
                            <bandeja-llegada-columna
                                v-for="b in bandejasOdf"
                                :key="`blc-${object.id}-${b.id}`"
                                :site-id="object.id"
                                :equipo-id="b.id"
                                :principal="b.principal"
                                :cable-elegido="b.id === anclaBandeja ? llegada?.cableId ?? null : null"
                            />
                        </template>
                        <bandeja-llegada
                            v-else-if="bandejaVisible"
                            :key="`bll-${object.id}`"
                            ref="bandejaRef"
                            :site-id="object.id"
                            :equipo-id="equipoBandeja.id"
                            :llegada="llegada"
                            :puertos-traseros="traserosLlegada"
                            :has-edit="hasEdit"
                            @completo="completoDesdeBandeja"
                            @cambio="trasBandeja"
                        />
                        <panel-conectar-cable
                            v-if="cableCompleto"
                            :site-id="object.id"
                            :cable="cableCompleto"
                            :equipos="equiposTraseros"
                            :ocupado="conectando"
                            @cerrar="cerrarCableCompleto"
                            @previa="pintarPrevia"
                            @conectar="conectarCableCompleto"
                            @ver="verEnOrganizador"
                        />

                        <div
                            v-for="(obj, index) in racks"
                            :key="'device-' + obj.id"
                            class="map-device shadow-3 rounded-borders"
                            :class="{
                                'mr-rechazado': rechazada === `rack-${obj.id}`,
                                'mr-bastidor--origen': rackOrigen === obj.id,
                                'mr-bastidor': true,
                                'mr-bastidor--desplegado': rackDesplegado === obj.id,
                                'mr-bastidor--atras': cara === 'atras',
                            }"
                            :data-mr-caja="`rack-${obj.id}`"
                            :style="{
                                left: xRack(obj) + 'px',
                                top: obj.position_y + 'px',
                                width: anchoRack + 'px',
                            }"
                            @pointerdown="(e) => moverDesde(e, 'rack', obj)"
                        >
                            <q-item class="map-splitter-header">
                                <q-item-section class="draggable">
                                    {{ obj.name }} - {{ index + 1 }}
                                </q-item-section>
                                <q-item-section side>
                                    <span
                                        class="mr-capacidad"
                                        :class="{ 'mr-capacidad--editable': hasEdit }"
                                        data-no-arrastre
                                        >{{ capacidadDe(obj, cfgDisposicion) }}U<q-tooltip>Capacidad del rack{{ hasEdit ? " (clic para cambiarla)" : "" }}</q-tooltip>
                                        <q-popup-edit
                                            v-if="hasEdit"
                                            :model-value="capacidadDe(obj, cfgDisposicion)"
                                            v-slot="scope"
                                            buttons
                                            label-set="Guardar"
                                            label-cancel="Cancelar"
                                            @save="(v) => cambiarCapacidad(obj, v)"
                                        >
                                            <q-input
                                                v-model.number="scope.value"
                                                type="number"
                                                dense
                                                autofocus
                                                label="Capacidad (U)"
                                                :min="1"
                                                :max="99"
                                                @keyup.enter="scope.set"
                                            />
                                        </q-popup-edit>
                                    </span>
                                </q-item-section>
                                <q-item-section avatar v-if="hasEdit">
                                    <q-btn
                                        round
                                        icon="add"
                                        color="primary"
                                        size="sm"
                                    >
                                        <q-menu ref="menuOptionsRack">
                                            <q-list dense>
                                                <form-organizer-component
                                                    :parent_id="obj.id"
                                                    :layer_id="object.id"
                                                    @update="onCreateDevice"
                                                />
                                                <form-router-component
                                                    :parent_id="obj.id"
                                                    :layer_id="object.id"
                                                    @update="onCreateDevice"
                                                />
                                                <form-switch-component
                                                    :parent_id="obj.id"
                                                    :layer_id="object.id"
                                                    @update="onCreateDevice"
                                                />
                                                <form-olt-component
                                                    :parent_id="obj.id"
                                                    :layer_id="object.id"
                                                    @update="onCreateDevice"
                                                />
                                                <form-splitter-component
                                                    :box="object"
                                                    :parent_id="obj.id"
                                                    @created="onCreateDevice"
                                                />
                                            </q-list>
                                        </q-menu>
                                    </q-btn>
                                </q-item-section>
                                <q-item-section avatar v-if="hasEdit">
                                    <q-btn
                                        round
                                        size="sm"
                                        color="danger"
                                        icon="delete"
                                        @click="
                                            {
                                                currentDevice = obj;
                                                showConfirm = true;
                                            }
                                        "
                                        ><q-tooltip class="bg-danger"
                                            >Eliminar</q-tooltip
                                        ></q-btn
                                    >
                                </q-item-section>
                            </q-item>

                            <!-- #1595: el cuerpo del rack es la lista de tramos en orden de U: cada equipo mide
                                 exactamente sus U (cabecera compacta dentro) y las U vacías van en una franja
                                 que se expande con clic. Se arrastra desde la cabecera y se guarda al soltar. -->
                            <div class="mr-bastidor__cuerpo" :style="{ '--mr-alto-u': `${altoUPx}px` }">
                                <template v-for="t in tramosDe(obj)" :key="t.clave">
                                    <!-- #2979: cada U libre se dibuja siempre, una por una (sin franja colapsada) -->
                                    <div v-if="t.tipo === 'libre'" class="mr-libres" data-no-arrastre @pointerdown.stop>
                                        <div v-for="u in t.n" :key="u" class="mr-libres__u">
                                            <span class="mr-libres__num">U{{ t.desde + u - 1 }}</span>
                                            <span class="mr-libres__txt">U libre</span>
                                            <button v-if="hasEdit && u === 1" type="button" class="mr-libres__marcar" title="Marcar como unidades libres (reservada, ventilación, panel ciego…)" @click.stop="marcarLibres(obj, t)">
                                                Marcar
                                            </button>
                                        </div>
                                    </div>
                                    <!-- #2183: unidades libres marcadas (no son un equipo): clic para cambiarlas o quitarlas -->
                                    <component
                                        :is="hasEdit ? 'button' : 'div'"
                                        v-else-if="t.tipo === 'marcada'"
                                        :type="hasEdit ? 'button' : undefined"
                                        class="mr-marcada"
                                        :class="{ 'mr-marcada--editable': hasEdit }"
                                        :style="{ height: `calc(${t.n} * var(--mr-alto-u, 20px))` }"
                                        :data-mr-libres="t.bloque.id"
                                        :title="`${textoRango(t.desde, t.n)} · ${textoMarcadas(t)}${hasEdit ? ' (clic para cambiar o quitar)' : ''}`"
                                        data-no-arrastre
                                        @pointerdown.stop
                                        @click.stop="hasEdit && (libresEnEdicion = { ...t.bloque })"
                                    >
                                        <span>{{ textoMarcadas(t) }}</span>
                                    </component>
                                    <div
                                        v-else
                                        class="mr-equipo"
                                        :class="{
                                            'mr-movible-equipo': hasEdit,
                                            'mr-equipo--moviendo': equipoMovido === t.device.id,
                                            'mr-equipo--sel': seleccionado === t.device.id,
                                        }"
                                        :style="equipoMovido === t.device.id ? { transform: `translate(${desplazamientoEquipo.x}px, ${desplazamientoEquipo.y}px)` } : null"
                                        :data-mr-equipo="t.device.id"
                                        @pointerdown="(e) => moverEquipoDesde(e, obj, t.device)"
                                        @pointerdown.capture="anotarPulsacion"
                                        @click="(e) => clicEnEquipo(e, t.device)"
                                    >
                                        <placa-frontal
                                            :device="t.device"
                                            :has-edit="hasEdit"
                                            :cara="cara"
                                            :alto="altoEfectivo(t.device) * altoUPx"
                                            :detalle-id="puertoDetalle?.rackId === obj.id ? puertoDetalle.id : null"
                                            :tintes="tintesEntradas(t.device)"
                                            :entrada-resaltada="resaltadaEntrada(t.device)"
                                            :zonas="zonasConfig"
                                            :olt-datos="datosOlt[t.device.id] ?? null"
                                            @ligar-olt="abrirLigaOlt(t.device)"
                                            :rango="`${rangoU(t.device)} · ${altoEfectivo(t.device)}U`"
                                            :unidades="altoEfectivo(t.device)"
                                            @acercar="desplegarEquipo(t.device)"
                                            @cambiar-alto="(d) => cambiarAltoEquipo(obj, t.device, d)"
                                            @mover="equipoAMover = t.device"
                                            @change-direction="onChangeOrganizerView(t.device)"
                                            @toggle="togglePort"
                                            @detalle="(d) => verDetallePuerto(obj, d)"
                                            @redraw="onRedraw"
                                            @removed="update"
                                            @update="update"
                                        >
                                        </placa-frontal>
                                        <!-- #2973: subir / bajar una U (sin arrastrar) -->
                                        <div v-if="hasEdit" class="mr-equipo__uu" data-no-arrastre @pointerdown.stop @click.stop>
                                            <button type="button" title="Subir una U" aria-label="Subir una U" @click.stop="moverUnaU(obj, t.device, -1)">▲</button>
                                            <button type="button" title="Bajar una U" aria-label="Bajar una U" @click.stop="moverUnaU(obj, t.device, 1)">▼</button>
                                        </div>
                                        <!-- #1688 (E2b): cable negro trasero del plan data.entradas_odf del ODF (solo lectura, sin plan no dibuja) -->
                                        <cable-entrada-trasero
                                            v-if="t.device.type === 'organizer' && t.device.data?.entradas_odf"
                                            :device="t.device"
                                            :resaltada="resaltadaEntrada(t.device)"
                                            @hover="(id) => (entradasUI[t.device.id] = { ...entradasUI[t.device.id], hover: id })"
                                            @fijar="(id) => (entradasUI[t.device.id] = { ...entradasUI[t.device.id], fija: entradasUI[t.device.id]?.fija === id ? null : id })"
                                        />
                                    </div>
                                    <!-- #2221: el equipo desplegado en su mismo lugar, debajo de su renglón. El ancla mide 0:
                                         no mueve las U ni los cables; el panel flota encima y se lee a cualquier zoom. -->
                                    <div v-if="t.tipo === 'equipo' && equipoDesplegado === t.device.id && !equipoAcercado" class="mr-desplegado" data-no-arrastre>
                                        <equipo-acercamiento
                                            en-rack
                                            :key="`desp-${t.device.id}`"
                                            :style="estiloDesplegado"
                                            :site-id="object.id"
                                            :equipo-id="t.device.id"
                                            :has-edit="hasEdit"
                                            :cara-inicial="cara"
                                            :version="versionDesplegado"
                                            :al-desconectar="desconectarHilos"
                                            @actualizar="update"
                                            @ampliar="acercarEquipo"
                                            @cerrar="cerrarDesplegado"
                                            @pointerdown.stop
                                            @click.stop
                                            @dblclick.stop
                                            @wheel.stop
                                        >
                                            <template #acciones>
                                                <span class="text-grey-7">{{ tipoTexto(t.device.type) }} · {{ rangoU(t.device) }} · {{ altoEfectivo(t.device) }}U · {{ (t.device.ports ?? []).length }} puertos, {{ conectadosDe(t.device) }} con conexión</span>
                                                <q-space />
                                                <span>Conexiones:</span>
                                                <button type="button" class="mr-ojo" :class="{ 'mr-ojo--on': ojoEncendido(t.device) }" @click="alternarOjo(t.device)">
                                                    {{ ojoEncendido(t.device) ? "Visible" : "Oculto" }}
                                                </button>
                                                <q-btn v-if="hasEdit" dense flat no-caps size="sm" color="primary" icon="move_up" label="Mover a otro rack" @click="equipoAMover = t.device" />
                                                <q-btn dense flat no-caps size="sm" color="primary" icon="inventory_2" label="Material del proyecto" @click="tabDevice = 'material'" />
                                            </template>
                                        </equipo-acercamiento>
                                    </div>
                                </template>
                            </div>
                            <div class="mr-bastidor__pie">
                                {{ cara === "atras" ? "Vista trasera" : "Vista frontal" }} · {{ textoULibres(usoRack(obj), capacidadDe(obj, cfgDisposicion)) }}<template v-if="uMarcadas(obj)"> · {{ uMarcadas(obj) }} U marcadas</template>
                            </div>
                            <!-- #1690 (E2c): avisos del plan de entradas y detalle hilo por hilo de la troncal fijada (solo lectura) -->
                            <template v-for="t in tramosDe(obj)" :key="'eop' + t.clave">
                                <entrada-odf-panel
                                    v-if="t.tipo === 'equipo' && t.device.type === 'organizer' && (t.device.data?.entradas_odf || entradasM2.length)"
                                    :device="t.device"
                                    :site-id="Number(props.object.id)"
                                    :entradas="entradasM2"
                                    @guardado="(r) => (t.device.data = { ...(t.device.data ?? {}), entradas_odf: r.plan })"
                                    :fijada="entradasUI[t.device.id]?.fija ?? null"
                                    @cerrar="entradasUI[t.device.id] = { ...entradasUI[t.device.id], fija: null }"
                                />
                            </template>
                            <!-- #1595: detalle del puerto elegido en este rack -->
                            <div v-if="puertoDetalle?.rackId === obj.id" class="mr-bastidor__detalle" data-no-arrastre @pointerdown.stop>
                                <!-- #1615: zona del puerto PON, editable con permiso -->
                                <q-chip v-if="puertoDetalle.zonaEditable" dense square size="sm" :clickable="hasEdit" :icon-right="hasEdit ? 'edit' : undefined" class="q-ma-none"
                                    >{{ zonaDePuerto(puertoDetalle.portId) ? etiquetaZona(zonasConfig.codigo, zonaDePuerto(puertoDetalle.portId)) : "Sin zona" }}
                                    <q-popup-edit
                                        v-if="hasEdit"
                                        :model-value="zonaDePuerto(puertoDetalle.portId) ?? ''"
                                        v-slot="scope"
                                        buttons
                                        label-set="Guardar"
                                        label-cancel="Cancelar"
                                        @save="(v) => guardarZonaPuerto(puertoDetalle.portId, v)"
                                    >
                                        <q-input v-model="scope.value" dense autofocus :label="`Zona (ej. ${zonasConfig.prefijo}12; vacío = sin zona)`" @keyup.enter="scope.set" />
                                    </q-popup-edit>
                                </q-chip>
                                <span>{{ puertoDetalle.texto }}</span>
                                <!-- #2158: desconectar el hilo de este puerto, con Deshacer -->
                                <q-btn v-if="hasEdit && desconectablesDetalle.length" dense flat no-caps size="sm" color="negative" icon="link_off" label="Desconectar" @click.stop="desconectarHilos(desconectablesDetalle)" />
                                <!-- #2047: encender toda la ruta de la zona PON -->
                                <q-btn v-if="puertoDetalle.zonaEditable && zonaDePuerto(puertoDetalle.portId)" dense unelevated no-caps size="sm" color="orange-9" icon="fa fa-thumbtack" class="mr-encender-zona" :label="zonaEncendida(puertoDetalle.portId) ? 'Apagar zona' : 'Encender zona'" @click.stop="alternarRutaFija(`zona-${puertoDetalle.portId}`)" />
                                <!-- #2218: encender o apagar la ruta de punta a punta desde cualquier puerto -->
                                <q-btn v-if="puertoDetalle.portId" dense unelevated no-caps size="sm" color="grey-8" icon="fa fa-bolt" class="mr-encender-ruta" :label="`${puertoEncendido(puertoDetalle.portId) ? 'Apagar' : 'Encender'} ruta${conectorDePuerto(puertoDetalle.portId) ? ` · ${textoConector(conectorDePuerto(puertoDetalle.portId))}` : ''}`" @click.stop="alternarRutaDePuerto(`puerto-${puertoDetalle.portId}`)" />
                                <q-btn flat dense round size="xs" icon="close" @click.stop="puertoDetalle = null" />
                            </div>
                        </div>
                        <equipo-acercamiento
                            v-if="equipoAcercado"
                            :site-id="object.id"
                            :equipo-id="equipoAcercado"
                            :site-nombre="nombreSite"
                            :has-edit="hasEdit"
                            @actualizar="update"
                            :al-desconectar="desconectarHilos"
                            @cerrar="cerrarAcercamiento"
                            @cambiar="(id) => (equipoAcercado = id)"
                        />
                        <svg-connections
                            :has-edit="hasEdit"
                            :site-id="object.id"
                            rejilla
                            pasillos
                            @removed="update"
                        />
                        <!-- #1470: línea elástica del puerto origen al cursor -->
                        <svg v-if="elastica" class="mr-elastica" aria-hidden="true">
                            <line
                                :x1="elastica.x1"
                                :y1="elastica.y1"
                                :x2="elastica.x2"
                                :y2="elastica.y2"
                            />
                        </svg>
                    </div>
                    <!-- #1431 — barra de zoom (abajo-izquierda, con la leyenda) y minimapa (abajo-derecha),
                         pegados al borde inferior de lo que se ve (sticky de alto 0). -->
                    <div class="mr-zoom-fijo" data-no-arrastre v-show="tabDevice === 'marker-config'">
                        <div class="mr-zoom-izq">
                            <div class="mr-zoom-barra">
                                <q-btn flat dense round size="sm" class="mr-ico-nav" icon="remove" title="Alejar" @click="cambiarZoom(-0.1)" />
                                <q-btn flat dense no-caps size="sm" class="mr-zoom-pct" :label="`${Math.round(zoom * 100)}%`" title="Doble clic: volver a 100%" @dblclick="zoom = 1" />
                                <q-btn flat dense round size="sm" class="mr-ico-nav" icon="add" title="Acercar" @click="cambiarZoom(0.1)" />
                                <q-btn flat dense round size="sm" class="mr-ico-nav" icon="fit_screen" title="Ajustar a pantalla" @click="ajustarAPantalla" />
                            </div>
                            <!-- #1414 — leyenda de conectores -->
                            <div class="mr-leyenda-lienzo"><leyenda-conectores /><span class="q-ml-sm text-grey-7">Relleno: ocupado</span></div>
                        </div>
                        <div class="mr-minimapa" :style="{ height: `${Math.min(220, Math.max(60, lienzoAlto() * kMinimapa))}px` }" title="Clic para ir a esa zona" @click="irDesdeMinimapa">
                            <div
                                v-for="c in cajasMinimapa"
                                :key="c.k"
                                class="mr-minimapa__caja"
                                :style="{ left: `${c.x}px`, top: `${c.y}px`, width: `${c.w}px`, height: `${c.h}px` }"
                            ></div>
                            <div class="mr-minimapa__vista" :style="vistaMinimapa"></div>
                        </div>
                    </div>
                    </div>
                </q-page>

                <q-page-scroller position="bottom" class="text-center">
                    <q-btn
                        fab
                        size="xs"
                        icon="keyboard_arrow_up"
                        color="primary"
                    />
                </q-page-scroller>
            </q-page-container>
            <!-- #1332 — aviso propio del lienzo, dentro del diálogo (los de SweetAlert quedaban
                 debajo o se cerraban solos): con «Deshacer» tras mover algo. -->
            <div
                v-if="aviso"
                class="mr-aviso"
                :class="`mr-aviso--${aviso.tipo}`"
                role="status"
                aria-live="polite"
            >
                <span>{{ aviso.texto }}</span>
                <q-btn v-if="aviso.ver" flat dense no-caps color="white" icon="visibility" label="Ver en el organizador" @click="aviso.ver" />
                <q-btn
                    v-if="aviso.deshacer"
                    flat
                    dense
                    no-caps
                    color="white"
                    icon="undo"
                    label="Deshacer"
                    @click="usarDeshacer"
                />
                <!-- #2161 -->
                <q-btn v-if="aviso.irAtras" outline dense no-caps class="q-px-sm" icon="flip_camera_android" label="Ir a Atrás" @click="irAAtras" />
            </div>
        </q-layout>
    </q-dialog>

    <!-- #3388: «Agregar rack» pide nombre y alto en U antes de crear. -->
    <q-dialog v-model="nuevoRack.abierto">
        <q-card style="min-width: 300px">
            <q-card-section class="q-pb-sm"><div class="text-subtitle1">Agregar rack</div></q-card-section>
            <q-card-section class="q-pt-none q-gutter-sm">
                <q-input v-model="nuevoRack.nombre" outlined dense label="Nombre" maxlength="60" autofocus @keyup.enter="confirmarNuevoRack" />
                <q-input v-model.number="nuevoRack.alto" outlined dense type="number" label="Alto en U" :min="1" :max="99" @keyup.enter="confirmarNuevoRack" />
            </q-card-section>
            <q-card-actions align="right">
                <q-btn flat no-caps color="primary" label="Cancelar" v-close-popup />
                <q-btn unelevated no-caps color="primary" label="Guardar" :disable="!nuevoRack.nombre.trim()" @click="confirmarNuevoRack" />
            </q-card-actions>
        </q-card>
    </q-dialog>

    <mover-equipo-rack
        :equipo="equipoAMover"
        :alto="equipoAMover ? altoEfectivo(equipoAMover) : 1"
        :racks="racksDestino"
        @cerrar="equipoAMover = null"
        @mover="moverDesdeDialogo"
    />

    <unidades-libres-rack :bloque="libresEnEdicion" :rack="rackDeLibres" @cerrar="libresEnEdicion = null" @guardar="guardarLibres" @quitar="quitarLibres" />

    <form-junction
        :show="showJunction"
        @hide="onHideJunction"
        @save="(data) => createConnection(data)"
    />

    <form-zone
        :show="showZone"
        @hide="onHideZone"
        @save="(data) => createConnection(data)"
    />

    <!-- #1608: liga del equipo OLT del mapa con el módulo OLTs: se sugiere por nombre, NUNCA se liga sola -->
    <q-dialog :model-value="!!ligaOlt" @update:model-value="(v) => !v && (ligaOlt = null)">
        <q-card v-if="ligaOlt" style="min-width: 420px; max-width: 90vw">
            <q-card-section class="text-subtitle1">Ligar «{{ ligaOlt.nombre }}» con el módulo OLTs</q-card-section>
            <q-card-section v-if="!ligaOlt.datos" class="text-grey-7">Cargando…</q-card-section>
            <template v-else>
                <q-card-section class="q-pt-none text-caption">
                    Actual: <b>{{ ligaOlt.datos.olt ? `${ligaOlt.datos.olt.nombre} (${ligaOlt.datos.olt.modelo ?? "sin modelo"})` : "sin ligar" }}</b>
                    · fuente de datos: {{ ligaOlt.datos.origen }}. La sugerencia es por parecido de nombre: confírmala tú.
                </q-card-section>
                <!-- #3104: estimación desde la copia local; no consulta la OLT -->
                <q-card-section v-if="ligaOlt.datos.carga" class="q-pt-none">
                    <div class="text-subtitle2">Carga estimada: {{ ligaOlt.datos.carga.pct }} %</div>
                    <div class="text-caption text-grey-7">
                        {{ ligaOlt.datos.carga.activas }} ONU activas ({{ ligaOlt.datos.carga.registradas }} registradas) de {{ ligaOlt.datos.carga.capacidad }} posibles en
                        {{ ligaOlt.datos.carga.puertos.length }} puertos PON, a {{ ligaOlt.datos.carga.capacidad_por_puerto }} por puerto. No es tráfico real.
                    </div>
                    <div style="max-height: 25vh; overflow: auto">
                        <div v-for="p in ligaOlt.datos.carga.puertos" :key="`${p.slot}/${p.puerto}`" class="row items-center no-wrap text-caption">
                            <span style="width: 70px">PON {{ p.slot }}/{{ p.puerto }}</span>
                            <q-linear-progress class="col q-mx-sm" :value="Math.min(p.pct / 100, 1)" color="primary" />
                            <span style="width: 110px; text-align: right">{{ p.activas }} act. · {{ p.pct }} %</span>
                        </div>
                    </div>
                </q-card-section>
                <q-card-section class="q-pt-none" style="max-height: 40vh; overflow: auto">
                    <q-option-group
                        v-model="ligaOlt.seleccion"
                        :options="ligaOlt.datos.sugerencias.map((o, i) => ({ value: o.id, label: `${o.nombre} · ${o.modelo ?? 'sin modelo'}${i === 0 && o.puntaje >= 50 ? ' · sugerida' : ''} (${o.puntaje} %)` }))"
                        type="radio"
                        dense
                        :disable="!hasEdit"
                    />
                </q-card-section>
                <q-card-section v-if="ligaOlt.primeraSugerida !== null" class="q-pt-none">
                    <q-checkbox v-model="ligaOlt.aplicarPrimera" dense :disable="!hasEdit" :label="`Usar ${ligaOlt.primeraSugerida} como primer número de tarjeta (la OLT ligada empieza en el slot ${ligaOlt.primeraSugerida})`" />
                </q-card-section>
            </template>
            <q-card-actions align="right">
                <q-btn flat no-caps label="Cancelar" @click="ligaOlt = null" />
                <q-btn v-if="hasEdit && ligaOlt.datos?.olt" flat no-caps color="negative" label="Quitar liga" :loading="ligaOlt.guardando" @click="guardarLigaOlt(null)" />
                <q-btn v-if="hasEdit" unelevated no-caps color="primary" label="Ligar" :disable="!ligaOlt.seleccion || (ligaOlt.seleccion === ligaOlt.datos?.olt_id && !(ligaOlt.aplicarPrimera && ligaOlt.primeraSugerida !== null && ligaOlt.primeraSugerida !== ligaOlt.datos?.primera_tarjeta))" :loading="ligaOlt.guardando" @click="guardarLigaOlt(ligaOlt.seleccion)" />
            </q-card-actions>
        </q-card>
    </q-dialog>

    <!-- #1615: vista previa de la propuesta de zonas (nada se guarda sin confirmar) -->
    <q-dialog :model-value="!!vistaZonas" @update:model-value="(v) => !v && (vistaZonas = null)">
        <q-card v-if="vistaZonas" style="min-width: 460px; max-width: 90vw">
            <q-card-section class="text-subtitle1">
                {{ vistaZonas.modo === "todas" ? "Reproponer todas las zonas" : "Proponer zonas faltantes" }}
            </q-card-section>
            <q-card-section class="q-pt-none text-caption">
                Orden visual: OLT de arriba hacia abajo, tarjeta por tarjeta y, en cada tarjeta, de izquierda a derecha como se ve.
                <span v-if="vistaZonas.modo === 'todas'" class="text-warning text-weight-medium">
                    Cambiar una zona ya guardada puede dejar desfasadas la nomenclatura de clientes y las etiquetas físicas.</span
                >
            </q-card-section>
            <q-card-section class="q-pt-none" style="max-height: 50vh; overflow: auto">
                <div v-if="!vistaZonas.filas.length" class="text-grey-7">No hay nada que cambiar.</div>
                <table v-else class="mr-zonas-tabla">
                    <thead><tr><th>OLT</th><th>Tarjeta/puerto</th><th>Actual</th><th>Propuesta</th></tr></thead>
                    <tbody>
                        <tr v-for="f in vistaZonas.filas" :key="f.portId" :class="{ 'text-negative': f.conflicto }">
                            <td>{{ nombreOlt(f.olt) }}</td>
                            <td>{{ f.etiqueta }}</td>
                            <td>{{ f.actual ? etiquetaZona(zonasConfig.codigo, f.actual) : "—" }}</td>
                            <td>{{ etiquetaZona(zonasConfig.codigo, f.zona) }}<span v-if="f.conflicto"> (ya usada: se omite)</span></td>
                        </tr>
                    </tbody>
                </table>
            </q-card-section>
            <q-card-actions align="right">
                <q-btn flat no-caps label="Cancelar" @click="vistaZonas = null" />
                <q-btn
                    unelevated
                    no-caps
                    color="primary"
                    :label="`Aplicar ${vistaZonas.filas.filter((f) => !f.conflicto).length} zona(s)`"
                    :disable="!vistaZonas.filas.some((f) => !f.conflicto)"
                    :loading="guardandoZonas"
                    @click="aplicarPropuestaZonas"
                />
            </q-card-actions>
        </q-card>
    </q-dialog>

    <q-dialog :model-value="!!pedirCuarto" @update:model-value="(v) => !v && (pedirCuarto = null)">
        <q-card style="min-width: 320px">
            <q-card-section class="text-subtitle1">Definir el cuarto del site</q-card-section>
            <q-card-section class="q-gutter-md" v-if="pedirCuarto">
                <q-input
                    v-model.number="pedirCuarto.metros"
                    type="number"
                    outlined
                    dense
                    autofocus
                    label="Ancho real del cuarto (metros)"
                    hint="Con esto se calcula la escala del lienzo"
                    :min="0.5"
                />
                <q-input
                    v-model.number="pedirCuarto.holgura"
                    type="number"
                    outlined
                    dense
                    label="Holgura de cable (metros)"
                    :min="0"
                />
            </q-card-section>
            <q-card-actions align="right">
                <q-btn flat no-caps label="Cancelar" @click="pedirCuarto = null" />
                <q-btn
                    unelevated
                    no-caps
                    color="primary"
                    label="Crear cuarto"
                    :disable="!(pedirCuarto?.metros > 0)"
                    @click="crearCuarto"
                />
            </q-card-actions>
        </q-card>
    </q-dialog>

    <dialog-confirm
        :show="showConfirm"
        message="Seguro que deseas eliminar este dispositivo"
        @yes="removeDevice"
        @no="showConfirm = false"
    />
</template>

<script setup>
import EvidenciasTab from "../others/EvidenciasTab.vue";
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch, watchEffect } from "vue";
import { message } from "../../../../../helpers/toastMsg";
import { showLoading, hideLoading } from "../../../../../helpers/loading";
import FormRouterComponent from "../devices/FormRouterComponent.vue";
import FormOrganizerComponent from "../devices/FormOrganizerComponent.vue";
import FormSwitchComponent from "../devices/FormSwitchComponent.vue";
import FormOltComponent from "../devices/FormOltComponent.vue";
import RouteComponent from "../devices/RouteComponent.vue";
import SvgConnections from "../others/SvgConnections.vue";
import IconoRutas from "../others/IconoRutas.vue";
import { almacenNavegador, crearCacheConexiones, esEscritura, mostrarConCache } from "../../helper/cacheConexiones";
import { rutasFijas, todasLasRutas, tituloRutas, alternarTodasRutas, iniciarRutasFijas, alternarRutaFija, alternarRutaDePuerto, puertoEncendido, conectorDePuerto, publicarTrazoSite } from "../../../../../composables/useRutasFijas";
import { conexionesOcultasDeRuta } from "../../helper/rutasFijas";
import { textoConector } from "../../helper/trazoSite";
import EquipoAcercamiento from "./EquipoAcercamiento.vue";
import PlacaFrontal from "../others/PlacaFrontal.vue";
import LeyendaConectores from "../others/LeyendaConectores.vue";
import CableEntradaTrasero from "../others/CableEntradaTrasero.vue";
import EntradaOdfPanel from "../others/EntradaOdfPanel.vue";
import { troncalesConColor, troncalesDePlan } from "../../helper/entradasOdf.js";
import FormJunction from "../devices/FormJunction.vue";
import FormZone from "../devices/FormZone.vue";
import SiteInformacion from "./SiteInformacion.vue";
import RutaCajas from "../others/RutaCajas.vue";
import { registrarCambios } from "../../helper/cambiosPendientes";
import MaterialSite from "./MaterialSite.vue";
import ReconfigurarDisposicion from "../ReconfigurarDisposicion.vue";
import MoverEquipoRack from "./MoverEquipoRack.vue";
import UnidadesLibresRack from "./UnidadesLibresRack.vue";
import { apiladoSinHuecos, cascadaRack, franjaDeU, rackBajo, textoEmpuje, textoRango, uDeArrastre } from "../../helper/moverEquipo";
import SiteRejillas from "../others/SiteRejillas.vue";
import PanelConectarCable from "../others/PanelConectarCable.vue";
import BandejaLlegada from "../others/BandejaLlegada.vue";
import BandejaLlegadaColumna from "../others/BandejaLlegadaColumna.vue";
import { bandejasDeSite } from "../../helper/bandejaLlegada";
import { AVISO_SOLO_ATRAS, entradaBloqueada, esOrganizador, esTrasero } from "../../helper/caraPuerto";
import { xEspejo } from "../../helper/troncalesSite";
import { marcaDeEntrada } from "../../helper/rejillasSite";
import { conectarTrasero, deshacerAccion as revertirAsignacion, desasignarHilos, deshacerConexionTrasera, getEntradasCables, getEntradasSite, getHilosCable, previsualizarConexionTrasera, saveEntradaSite } from "../../helper/layers-request";
import { alcanceDeLleva, cableDeLleva, cacheHilos, hiloDeRespuesta, idPuertoDeDom, pistaDeDestino, marcarHilos } from "../../helper/cascadaEntradas";
import DialogConfirm from "../others/DialogConfirm.vue";
import { cableDelPuerto, hilosDePuerto, resaltarPuertos } from "../../../../../composables/useHilosPuerto";
import { hilosDesconectables } from "../../helper/hilosPuerto";
import FormSplitterComponent from "../devices/FormSplitterComponent.vue";
import {
    CONFIG_POR_DEFECTO,
    altoDe,
    capacidadDe,
    layoutEfectivo,
    ordenarPorU,
    validar,
} from "../../helper/disposicionRack";
import { getConexiones, getConexionesConVersion, getVersionConexiones, getEntradasOdfSite, getLayerConfig, saveDisposicion, moverEquipoRack, getUnidadesLibres, saveUnidadesLibres, deleteUnidadesLibres } from "../../helper/layers-request";
import { contenedorConScroll, useArrastre } from "../../helper/useArrastre";
import * as panLienzo from "../../helper/panLienzo";
import { bordeHacia } from "../../helper/numeroPuerto";
import { ajustar, anchoRackSite, cuartoDeFila, filaDeRacks, ordenDeFila, primerHueco, resolverPosicion } from "../../helper/lienzoSite";
import { textoULibres } from "../../helper/dibujoRejilla";
import { altoU, anchoRackObjetivo, anchoRackPorFila, MARCO_RACK, tramosRack, textoLibres, textoMarcadas } from "../../helper/placaRack";
import { pulidoDePuerto } from "../../helper/tipoConector";
import { diferenciasZonas, etiquetaZona, proponerZonas, zonaValida, zonasFaltantes, zonasRepetidas } from "../../helper/placaRack";
import axios from "axios";
import { destroyDevice, saveDevice } from "../../helper/devices-request";
import {
    getAttributesConnection,
    getConnectionType,
    redrawConnections,
    fijarCaraLienzo,
    escalaLienzo,
    conexionNueva,
    anclaDePuerto,
    redibujarCaja,
    validateConnection,
    hideAllMenu,
    fromSelected,
    fromSelected1,
    toSelected,
    getAvaiablesConnections,
    isOlt,
    isOutPort,
    getAvaiablesConnectionsPerRange,
    getDeviceFromPort,
    getPortsFromDevice,
    unselectAllPort,
    isDevicePort,
    isAvaiableConnection,
    addDevice,
    devices,
    routes,
    setDefaultConnections,
    agregarConexionOptimista,
    revertirConexionOptimista,
    changePortState,
    confirmarConexionOptimista,
    usarCargadorConexiones,
    racks,
    connections,
    enableMultiConnections,
    isLayerModel,
    asegurarConexiones,
    disableConnections,
    getConnectionByPort,
    mostrarTodasLasConexiones,
    asignarVisibleEnLote,
    aplicarConexiones,
    loteDelSite,
    indiceConexiones,
} from "../../../../../composables/useMapConnections";
import {
    saveConnection,
    saveConnectionDual,
    saveConnectionMultiple,
} from "../../helper/connections-request";
import { armarPayloadDual, pasoDualSite } from "../../helper/conexionDual";
import {
    setToLocalStorage,
} from "../../../../../composables/useLocalStorage";
import { currentNode } from "../../../../../composables/useNodeMap";
import { usePreferenciasVista } from "../../../../../composables/usePreferenciasVista";
import { recuerdoDePestana } from "../../helper/pestanaSite";

defineOptions({
    name: "SiteConfiguration",
});

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    object: Object,
    hasEdit: Boolean,
    // #1938: pestaña con la que abre el enlace directo (solo "marker-config"); null = la última del usuario.
    pestanaInicial: { type: String, default: null },
});

const emits = defineEmits(["created", "updated", "cancel", "hide"]);
const showConfirm = ref(false);
const currentDevice = ref(null);
const dialog = ref(false);
const workspace = ref(null);
const menuOptionsRack = ref(null);

const tabDevice = ref("marker-information");
const contadorEvidencias = ref(0); // #2360
// #2301: «Configurar site» abre en la última pestaña que dejó el usuario (sin preferencia, Información).
const recuerdoPestana = recuerdoDePestana({
    preferencias: usePreferenciasVista("mapared_site"),
    tab: tabDevice,
    siteAbierto: () => (dialog.value ? props.object?.id : null),
    alRestaurar: () => onTabChange(), // igual que al elegirla a mano
});


const showJunction = ref(false);
const showZone = ref(false);
let totalSelected = 0;

// #1332: el arrastre viejo (escuchas en document registradas antes de existir sus manejadores)
// se reemplazó por helper/useArrastre.js; ver «Lienzo del site» al final.

watch(
    () => props.show,
    (n) => {
        if (n) {
            dialog.value = true;
            iniciarRutasFijas(props.object?.id); // #1898: recuerda las rutas fijas por usuario y site
        }
    }
);

// El nombre del site vive en data.name / text (no en object.name).
const nombreSite = computed(() => props.object?.data?.name ?? props.object?.text ?? props.object?.name ?? "");
// Las entradas se pintan en la barra (#mr-barra-ducto): solo se monta con el diálogo ya en el DOM
// (Vue 3.2 no tiene `Teleport defer`).
const panelListo = ref(false);

const onShowDialog = () => {
    encuadreHecho = false; // #2035: el encuadre automático es una vez por apertura
    lienzoCargado = false;
    setToLocalStorage("dialog-config", "site_config");
    setToLocalStorage("layer-config", JSON.stringify(props.object));
    currentNode.value = props.object;
    // #2301 (reemplaza a #1338): arranca en Información y pasa a la guardada cuando llega.
    recuerdoPestana.abrir(props.pestanaInicial === "marker-config" ? "marker-config" : null);
    // #2050: abrir en «Información» no pide nada del lienzo.
    if (tabDevice.value === "marker-config") entrarAlLienzo();
};

// #2050 — carga perezosa: el lienzo se monta y pide su estructura solo en la primera entrada a la pestaña.
const lienzoMontado = ref(false);
const cargandoEstructura = ref(false);
const entrarAlLienzo = () => {
    if (lienzoMontado.value) return;
    lienzoMontado.value = true;
    loadData();
};

// #2035: cubre la pestaña, el botón «Siguiente» de Información y cualquier otro cambio a «Dispositivos».
watch(tabDevice, (t) => {
    if (!dialog.value) return;
    recuerdoPestana.cambio(t); // #2301
    if (t !== "marker-config") return;
    entrarAlLienzo();
    encuadreInicial();
});

const onHide = () => {
    cancelarSeleccion();
    panelListo.value = false;
    lienzoCargado = false;
    lienzoMontado.value = false;
    equipoAMover.value = null;
    cargandoEstructura.value = false;
    cargandoLineas.value = false;
    lineasPedidas.value = false;
    odfPedidas = null;
    entradasM2.value = [];
    puenteEntradas.value = [];
    troncalesOrg.value = [];
    clearTimeout(avisoTimer);
    clearInterval(deshacerTimer);
    deshacerAccion = null;
    deshacerRestante.value = 0;
    aviso.value = null;
    emits("hide");
    usarCargadorConexiones(null);
    setDefaultConnections();
    setToLocalStorage("dialog-config", null);
    setToLocalStorage("layer-config", null);
    currentNode.value = null;
};

const nuevoRack = ref({ abierto: false, nombre: "Rack", alto: 42 });
const abrirNuevoRack = () => {
    nuevoRack.value = { abierto: true, nombre: "Rack", alto: capacidadDe(null, cfgDisposicion.value) };
};
const confirmarNuevoRack = () => {
    const nombre = nuevoRack.value.nombre.trim();
    if (!nombre) return;
    const alto = Math.min(99, Math.max(1, parseInt(nuevoRack.value.alto, 10) || 1));
    nuevoRack.value.abierto = false;
    createDevice(nombre, alto);
};

const createDevice = async (nombre = "Rack", alto = null) => {
    showLoading();
    // #1332: el rack nuevo nace en el primer hueco libre, no encima de otro en la esquina.
    const cfg = cfgDisposicion.value;
    const lugar = primerHueco(cajasDelLienzo(), 280, 80, {
        pasillo: cfg.pasillo_px,
        margen: cfg.margen_px,
        min: cfg.min_px,
        paso: cfg.cuadricula_px,
        anchoMax: workspace.value?.clientWidth || Infinity,
    });
    const object = await saveDevice({
        name: nombre,
        layer_id: props.object.id,
        position_x: lugar.x,
        position_y: lugar.y,
        type: "rack",
    });
    hideLoading();
    if (object) {
        if (alto && alto !== capacidadDe(object, cfgDisposicion.value)) {
            const r = await saveDisposicion(props.object.id, { racks: [{ id: object.id, capacidad_u: alto }] });
            if (r.ok) object.capacidad_u = alto;
        }
        addDevice(object);
        message("Rack agregado correctamente", "success");
    } else {
        message(
            "No se ha podido agregar un nuevo rack. Consulte al administrador",
            "error"
        );
    }
};

const onCreateDevice = (device) => {
    addDevice(device);
    nextTick(() => {
        redrawConnections(workspace);
    });
    cargarUnidadesLibres(); // #2183: un equipo nuevo puede haber recortado un bloque
};

// Toda carga apaga el «cargando» en el finally, pase lo que pase (antes, un error al dibujar dejaba la
// pantalla oscurecida con el spinner global para siempre).
// #1900: el plan de entradas de cada ODF queda en device.data.entradas_odf.
// #2050: ya no se pide al abrir; solo al pedir líneas (Ver conexiones, ojo de un ODF, vista trasera), una
// llamada por site y una vez por carga del lienzo.
const lineasPedidas = ref(false);
const cargandoLineas = ref(false);
let odfPedidas = null;
const cargarEntradasOdf = () => {
    const siteId = props.object?.id;
    if (!siteId) return Promise.resolve();
    odfPedidas ??= getEntradasOdfSite(siteId).then((equipos) => {
        if (!equipos) return void (odfPedidas = null); // falló: se reintenta la próxima vez
        if (props.object?.id !== siteId) return;
        const planes = new Map(equipos.map((e) => [e.id, e.plan]));
        (devices.value ?? []).forEach((d) => {
            const plan = planes.get(d.id);
            if (d.type === "organizer" && plan?.length) d.data = { ...(d.data ?? {}), entradas_odf: plan };
        });
    });
    return odfPedidas;
};

const loadData = async () => {
    // #1420: marcas de entrada (consola → Performance) para medir apertura del site contra #1317 (<1.5 s).
    const marcar = (n) => window.performance?.mark?.(`mapared:site:${n}`);
    marcar("inicio");
    // #2050: indicador propio del lienzo; nunca tapa el diálogo ni «Información».
    cargandoEstructura.value = true;
    try {
        // #1338 — carga ligera: sin las conexiones completas; cada ojo pide las de su equipo.
        const id = props.object.id;
        usarCargadorConexiones((lote) => getConexiones(id, lote));
        const result = await getLayerConfig(id, { ligero: true, estructura: true });
        if (!result) {
            avisoLienzo("No se pudo cargar la configuración del site. Cierra y vuelve a abrirlo.", "error", 8000);
            return;
        }
        // La respuesta de un site que ya se cerró no pinta nada.
        if (!lienzoMontado.value || props.object?.id !== id) return;
        marcar("datos");
        cargandoEstructura.value = false;
        await update(result);
        unidadesLibres.value = [];
        cargarUnidadesLibres();
        odfPedidas = null;
        if (lineasPedidas.value || cara.value === "atras") cargarEntradasOdf();
        await nextTick();
        ajustarCuartoADibujo();
        marcar("lienzo");
        lienzoCargado = true;
        encuadreInicial();
        try {
            window.performance?.measure?.("mapared:site:apertura", "mapared:site:inicio", "mapared:site:lienzo");
        } catch (_) {}
    } catch (e) {
        avisoLienzo("Algo falló al dibujar el site; lo demás de la pantalla se puede usar.", "error", 8000);
    } finally {
        cargandoEstructura.value = false;
    }
};

// #1993/#2027 — Al abrir, si ningún equipo ni ducto queda en vista, o algún tubo queda fuera, se encuadra solo (una vez por apertura).
// #2035: con la pestaña oculta no se encuadra ni se marca; se hace al verse el lienzo por primera vez.
let encuadreHecho = false;
let lienzoCargado = false;
/** El margen superior de la página lo ajusta Quasar un instante después de que aparece la barra de herramientas. */
const cabeceraAsentada = () => {
    const l = workspace.value?.closest?.(".q-layout");
    const cab = l?.querySelector?.(".q-header");
    const cont = l?.querySelector?.(".q-page-container");
    return !cab || !cont || Math.abs(cab.offsetHeight - (parseFloat(cont.style.paddingTop) || 0)) <= 1;
};
const encuadreInicial = (intentos = 20) => {
    if (encuadreHecho || !lienzoCargado) return;
    nextTick(() => {
        if (encuadreHecho || tabDevice.value !== "marker-config" || !workspace.value || !cuarto.value) return;
        const oculto = panLienzo.debeEsperarLienzo(workspace.value.getBoundingClientRect(), vistaPantalla());
        if (oculto || (intentos > 0 && !cabeceraAsentada())) {
            if (intentos > 0) setTimeout(() => encuadreInicial(intentos - 1), 50);
            return;
        }
        const rectsDe = (sel) => [...workspace.value.querySelectorAll(sel)].map((e) => e.getBoundingClientRect());
        encuadreHecho = true;
        // #2027: también encuadra si algún tubo del ducto queda fuera de la vista aunque haya equipos dentro.
        // #3000: con racks, siempre se encuadran todos (se ven completos al abrir).
        if (racks.value.length || panLienzo.debeEncuadrarAlAbrir(rectsDe(".mr-equipo"), rectsDe(".mr-ducto__tubo"), vistaPantalla())) ajustarAPantalla();
        else pedirVista();
    });
};

const removeDevice = async () => {
    showLoading();
    let result = await destroyDevice(currentDevice.value.id);
    hideLoading();
    if (result) {
        update(result);
        message("Rack eliminado correctamente", "success");
    } else {
        message("No se ha podido eliminar este rack", "error");
    }
    showConfirm.value = false;
};

/** #2337 — tras un conflicto: pinta la conexión que ocupa el lugar y marca sus puertos como ocupados. */
const ponerAlDia = async (cambio) => {
    await update(cambio);
    (cambio.connections ?? []).forEach((c) => {
        changePortState(c.from, true);
        changePortState(c.to, true);
    });
};

const update = async (data) => {
    if (data?.disposicion) {
        cfgDisposicion.value = { ...CONFIG_POR_DEFECTO, ...data.disposicion };
    }
    if (data && "cuarto" in data) {
        ponerCuarto(data.cuarto);
    }
    // Pedido de Irving (12-nov): al entrar al site los ojos arrancan APAGADOS (no se dibuja ninguna
    // línea) y se prenden equipo por equipo. En las recargas siguientes cada conexión conserva lo que
    // tenía; una conexión recién creada sí se ve. El ojo (ChangeConnectionsState) lee `visible`.
    const visibleAntes = new Map(connections.value.map((c) => [c.id, c.visible]));
    const primeraCarga = visibleAntes.size === 0;
    setDefaultConnections(data);
    acomodarEnFila(); // #3000
    if (data?.connections || data?.conexiones_ligeras) {
        connections.value.forEach((c) => {
            c.visible = primeraCarga ? false : visibleAntes.has(c.id) ? visibleAntes.get(c.id) !== false : true;
        });
    }
    await nextTick(() => {
        ajustarCuartoADibujo(); // #3000
        redrawConnections(workspace);
    });
    // #1596: también los puertos intermedios del rango (la respuesta delta no recarga los equipos).
    cancelarSeleccion();
};

const fusionAll = async (fiber) => {
    if (!props.hasEdit) {
        return;
    }
    enableMultiConnections.value = false;
    if (
        !fromSelected.value ||
        !isLayerModel(fromSelected.value)
    ) {
        if (fromSelected.value) {
            fromSelected.value.selected = false;
        }
        fiber["selected"] = true;
        fromSelected.value = fiber;
    } else {
        if (fromSelected.value.route_id === fiber.route_id) {
            fiber.selected = !fiber.selected;
        } else {
            if (!fromSelected.value.selected) {
                fiber["selected"] = true;
                fromSelected.value = fiber;
            } else {
                fiber.selected = true;
                toSelected.value = fiber;
                showJunction.value = true;
            }
        }
    }
};

// #3150 — SFP dual → puertos A y B del mismo ODF (igual que en el rack, #2852). La regla: pasoDualSite.
const dualOdfA = ref(null);
const limpiarDual = () => {
    if (dualOdfA.value) dualOdfA.value.selected = false;
    dualOdfA.value = null;
};

const conectarDual = async (odfB) => {
    // Ids sueltos: element_id del puerto es su id en el DOM, no el del ODF (el mismo ODF ya se validó).
    const armado = armarPayloadDual(props.object.id, fromSelected.value.id, dualOdfA.value.id, odfB.id);
    if (!armado.ok) {
        message(armado.error, "error");
        cancelarSeleccion();
        limpiarDual();
        return;
    }
    showLoading();
    let aviso = null;
    const result = await saveConnectionDual(armado.payload, (m) => (aviso = m));
    hideLoading();
    limpiarDual();
    cancelarSeleccion();
    if (!result) {
        message(aviso ?? "Error al tratar de crear la conexión dual", "error");
        return;
    }
    update(result);
    message("Conexión dual guardada: A y B quedaron ocupados en el ODF");
    (result.avisos ?? []).forEach((a) => message(a, "warning"));
};

const togglePort = async (port) => {
    if (!props.hasEdit || colocandoDesdeBandeja) {
        return;
    }
    const origen = fromSelected.value;
    if (origen?.selected && !isLayerModel(origen) && isDevicePort(origen)) {
        const { paso, error } = pasoDualSite(dualOdfA.value, origen, port);
        if (paso !== "normal") {
            if (paso === "rechazar") {
                message(error, "error");
            } else if (paso === "cancelarA") {
                limpiarDual();
            } else if (!isAvaiableConnection(port)) {
                message("Ese puerto del ODF ya está ocupado", "error");
            } else if (paso === "elegirA") {
                port.selected = true;
                dualOdfA.value = port;
                message("Puerto A del ODF elegido; elige ahora el puerto B");
            } else {
                port.selected = true;
                await conectarDual(port);
            }
            return;
        }
    }
    limpiarDual();
    if (enableMultiConnections.value) {
        if (!fromSelected.value) {
            port.selected = true;
            fromSelected.value = port;
        } else if (!fromSelected1.value) {
            const startDevice = getDeviceFromPort(fromSelected.value);
            const endDevice = getDeviceFromPort(port);
            if (
                startDevice.type !== endDevice.type ||
                startDevice.id !== endDevice.id ||
                (startDevice.type === "polyline" &&
                    endDevice.type === "polyline" &&
                    startDevice.route_id !== endDevice.route_id)
            ) {
                message(
                    "El puerto a seleccionar debe pertenecer al dispositivo del puerto seleccionado anteriormente",
                    "error"
                );
                return;
            } else if (
                startDevice.type === endDevice.type &&
                startDevice.id === endDevice.id &&
                fromSelected.value.id === port.id
            ) {
                fromSelected.value = null;
                port.selected = false;
                return;
            }
            const ports = getPortsFromDevice(startDevice);
            let f = ports.findIndex((p) => p.id === fromSelected.value.id);
            let t = ports.findIndex((p) => p.id === port.id);
            if (f > t) {
                let temp = t;
                t = f;
                f = temp;
            }
            for (let i = f; i <= t; i++) {
                if (!isAvaiableConnection(ports[i])) {
                    message(
                        "Operación no permitida; puertos intermedios no disponibles en el origen",
                        "error"
                    );
                    unselectAllPort();
                    return;
                }
                ports[i].selected = true;
            }
            fromSelected1.value = port;
            totalSelected = t - f + 1;
        } else if (!toSelected.value) {
            const startDevice = getDeviceFromPort(fromSelected.value);
            const endDevice = getDeviceFromPort(port);
            if (
                (startDevice.type === endDevice.type &&
                    startDevice.id === endDevice.id &&
                    startDevice.type !== "polyline") ||
                (startDevice.type === endDevice.type &&
                    startDevice.id === endDevice.id &&
                    startDevice.type === "polyline" &&
                    startDevice.route_id === endDevice.route_id)
            ) {
                message(
                    "El puerto a seleccionar no debe pertenecer al dispositivo del puerto seleccionado anteriormente",
                    "error"
                );
                return;
            }
            const ports = getPortsFromDevice(endDevice);
            let f = ports.findIndex((p) => p.id === port.id);
            for (let i = f; i < f + totalSelected; i++) {
                if (!ports[i]) {
                    message(
                        "Operación no permitida; los puertos destinos no coinciden con la cantidad de puertos origen",
                        "error"
                    );
                    return;
                } else if (!isAvaiableConnection(ports[i])) {
                    message(
                        "Operación no permitida; puertos intermedios no disponibles en el destino",
                        "error"
                    );
                    return;
                }
            }
            toSelected.value = port;
        }
        if (fromSelected.value && fromSelected1.value && toSelected.value) {
            createConnection();
        }
    } else {
        if (
            !fromSelected.value ||
            isLayerModel(fromSelected.value)
        ) {
            if (fromSelected.value) {
                fromSelected.value.selected = false;
            }
            port["selected"] = true;
            fromSelected.value = port;
        } else {
            if (fromSelected.value.element_id === port.element_id) {
                port.selected = !port.selected;
            } else {
                if (!fromSelected.value.selected) {
                    port["selected"] = true;
                    fromSelected.value = port;
                } else {
                    const { valid, msg } = validateConnection(
                        fromSelected.value,
                        port
                    );
                    if (valid) {
                        const connectionType = getConnectionType(
                            fromSelected.value,
                            port
                        );
                        port.selected = true;
                        toSelected.value = port;
                        if (connectionType === "fiber-to-fiber") {
                            showJunction.value = true;
                        } else if (
                            (isOlt(fromSelected.value) &&
                                isOutPort(fromSelected.value)) ||
                            (isOlt(toSelected.value) &&
                                isOutPort(toSelected.value))
                        ) {
                            showZone.value = true;
                        } else {
                            createConnection();
                        }
                    } else {
                        // #1596: un puerto que no vale como destino se vuelve el nuevo origen, sin
                        // tener que cancelar (Esc) primero. El atenuado ya avisaba que no era destino.
                        cancelarSeleccion();
                        if (isAvaiableConnection(port)) {
                            port.selected = true;
                            fromSelected.value = port;
                        } else if (msg !== null) {
                            message(msg, "error");
                        }
                    }
                }
            }
        }
    }
};

const onHideJunction = () => {
    showJunction.value = false;
    // #1596: cancelar el empalme cancela la conexión entera (origen, destino y rango).
    cancelarSeleccion();
};

const onHideZone = () => {
    showZone.value = false;
    cancelarSeleccion();
};

// #1470 — latiguillo rápido: línea elástica del puerto origen al cursor y Escape para cancelar.
const elastica = ref(null);
let cursorX = null;
let cursorY = null;

const pintarElastica = () => {
    const origen = fromSelected.value;
    if (!origen || isLayerModel(origen) || toSelected.value || !workspace.value || cursorX === null) {
        elastica.value = null;
        return;
    }
    const el = document.getElementById(origen.element_id);
    if (!el) {
        elastica.value = null;
        return;
    }
    // #1596: mismo anclaje que las líneas y en coordenadas del lienzo: se divide entre el zoom porque la capa
    // vive dentro del lienzo escalado. #2054: sale y llega por el BORDE del puerto, nunca sobre el número.
    const c = workspace.value.getBoundingClientRect();
    const z = zoom.value || 1;
    const a = anclaDePuerto(el, c, z);
    if (!a) {
        elastica.value = null;
        return;
    }
    const cursor = { x: (cursorX - c.left) / z, y: (cursorY - c.top) / z };
    const sobre = document.elementFromPoint(cursorX, cursorY)?.closest?.(".mr-puerto");
    const destino = sobre && sobre !== el ? anclaDePuerto(sobre, c, z) : null;
    const fin = destino ? bordeHacia(destino, a) : cursor;
    const inicio = bordeHacia(a, fin);
    elastica.value = { x1: inicio.x, y1: inicio.y, x2: fin.x, y2: fin.y };
};

const alMoverCursor = (e) => {
    cursorX = e.clientX;
    cursorY = e.clientY;
    if (fromSelected.value) pintarElastica();
};

const alTeclear = (e) => {
    if (e.key !== "Escape" || !fromSelected.value) return;
    if (showJunction.value || showZone.value) return; // esos diálogos manejan su propio Escape
    cancelarSeleccion();
};

// #1471 — con un puerto origen elegido, los puertos que no valen como destino (el propio equipo,
// dos puertos del mismo organizador) se ven atenuados. Solo clase CSS sobre el DOM: no cambia
// la lógica de selección ni deshabilita nada (validateConnection sigue mandando al hacer clic).
// #1596: estados explícitos del latiguillo: ninguno · origen (parpadea, map-port-active) · destino
// válido (contorno punteado) · destino inválido (atenuado). Solo el origen parpadea.
const marcarDestinosInvalidos = () => {
    document
        .querySelectorAll(".mr-destino-invalido, .mr-destino-valido")
        .forEach((el) => el.classList.remove("mr-destino-invalido", "mr-destino-valido"));
    const origen = fromSelected.value;
    if (!origen || isLayerModel(origen) || !origen.selected || toSelected.value) return;
    for (const d of devices.value ?? []) {
        for (const p of d.ports ?? []) {
            if (!p.element_id || p.element_id === origen.element_id) continue;
            const ok = validateConnection(origen, p).valid && isAvaiableConnection(p);
            document.getElementById(p.element_id)?.classList.add(ok ? "mr-destino-valido" : "mr-destino-invalido");
        }
    }
};

/** #1607: resalta unos segundos la conexión recién creada (SvgConnections la dibuja encima, en ámbar). */
let timerNueva = null;
const resaltarNueva = (id) => {
    clearTimeout(timerNueva);
    conexionNueva.value = id;
    if (id) timerNueva = setTimeout(() => (conexionNueva.value = null), 5000);
};
onBeforeUnmount(() => {
    clearTimeout(timerNueva);
    conexionNueva.value = null;
});

/** #1596: vuelve al estado «ninguno»: sin origen, sin destino, sin rango, sin línea elástica ni marcas. */
const cancelarSeleccion = () => {
    dualOdfA.value = null; // #3150: Escape o clic fuera sueltan también el puerto A del ODF
    unselectAllPort();
    elastica.value = null;
    document
        .querySelectorAll(".mr-destino-invalido, .mr-destino-valido")
        .forEach((el) => el.classList.remove("mr-destino-invalido", "mr-destino-valido"));
};

/** ¿El clic cayó en un puerto o hilo del site (o en un formulario/menú abierto)? */
const clicEnPuertoOFormulario = (t) => {
    // El diálogo del site también es un q-dialog: solo cuentan los que NO contienen el lienzo (empalme, zona…).
    const dlg = t?.closest?.(".q-dialog");
    if (dlg && !(workspace.value && dlg.contains(workspace.value))) return true;
    if (t?.closest?.(".q-menu, .swal2-container, .conn-barra")) return true;
    const ids = new Set();
    for (const d of devices.value ?? []) for (const p of d.ports ?? []) if (p.element_id) ids.add(p.element_id);
    for (const r of routes.value ?? []) for (const f of r.fibers ?? []) if (f.element_id) ids.add(f.element_id);
    for (let el = t; el && el !== document.body; el = el.parentElement) {
        if (el.id && ids.has(el.id)) return true;
    }
    return false;
};
/** #1596: clic fuera (fondo del lienzo, paneles, otra parte del diálogo) cancela un latiguillo a medias. */
const alClicFuera = (e) => {
    if (!fromSelected.value || showJunction.value || showZone.value) return;
    if (clicEnPuertoOFormulario(e.target)) return;
    cancelarSeleccion();
};

watch(
    () => [fromSelected.value, toSelected.value],
    () => {
        if (fromSelected.value && !toSelected.value) pintarElastica();
        else elastica.value = null;
        marcarDestinosInvalidos();
    }
);

onMounted(() => {
    window.addEventListener("mousemove", alMoverCursor);
    window.addEventListener("keydown", alTeclear);
    document.addEventListener("click", alClicFuera, true);
});
onBeforeUnmount(() => {
    window.removeEventListener("mousemove", alMoverCursor);
    window.removeEventListener("keydown", alTeclear);
    document.removeEventListener("click", alClicFuera, true);
    // #1596: la selección vive en el composable (compartido con el mapa): se limpia al desmontar.
    cancelarSeleccion();
});

const createConnection = async (data = null) => {
    showLoading();
    let result;
    // #2337 — conflicto «un puerto, un cliente» que responda el servidor.
    let conflicto = null;
    const alFallar = (aviso, cambio) => (conflicto = { aviso, cambio });
    const multiple = isLayerModel(fromSelected.value);
    if (enableMultiConnections.value) {
        const avaiables = getAvaiablesConnectionsPerRange(
            props.object.id,
            data
        );
        if (avaiables.length === 0) {
            hideLoading();
            return;
        }
        result = await saveConnectionMultiple(props.object.id, avaiables, alFallar);
    } else if (multiple) {
        const avaiables = getAvaiablesConnections(props.object.id, data);
        if (avaiables.length === 0) {
            message("No existen conexiones disponibles entre estas troncales");
            hideLoading();
            return;
        }
        result = await saveConnectionMultiple(props.object.id, avaiables, alFallar);
    } else {
        // #1469 — latiguillo rápido: la línea aparece al instante y se revierte con aviso si falla.
        hideLoading();
        const desde = fromSelected.value;
        const hacia = toSelected.value;
        const attrs = getAttributesConnection(desde, hacia, props.object.id, data);
        const optimista = agregarConexionOptimista(attrs, desde, hacia);
        showJunction.value = false;
        showZone.value = false;
        cancelarSeleccion();
        await nextTick();
        redrawConnections(workspace);
        const guardada = await saveConnection(attrs, alFallar);
        if (!guardada) {
            revertirConexionOptimista(optimista);
            await nextTick();
            redrawConnections(workspace);
            if (conflicto?.cambio) await ponerAlDia(conflicto.cambio);
            message(conflicto?.aviso ?? "Error al tratar de crear esta conexión; se deshizo la línea", "error");
            return;
        }
        if (guardada.connections || guardada.conexiones_ligeras) {
            update(guardada);
        } else if (guardada.id) {
            confirmarConexionOptimista(optimista, guardada);
        }
        // #1607: entre muchas líneas del mismo color no se veía a dónde llegaba la nueva: se resalta 5 s.
        resaltarNueva(guardada.connections?.[0]?.id ?? guardada.id ?? null);
        message("Conexión guardada correctamente");
        return;
    }
    hideLoading();
    if (result) {
        update(result);
        message(
            multiple || enableMultiConnections
                ? "Conexiones guardadas correctamente"
                : "Conexión guardada correctamente"
        );
        showJunction.value = false;
        showZone.value = false;
    } else if (conflicto) {
        if (conflicto.cambio) await ponerAlDia(conflicto.cambio);
        message(conflicto.aviso, "error");
    } else {
        message(
            multiple
                ? "Error al tratar de crear estas conexiones"
                : "Error al tratar de crear esta conexión",
            "error"
        );
    }
};

const onChangeDirectionRoute = async (route, direction) => {
    route.direction = direction;
    await nextTick(() => {
        redrawConnections(workspace);
    });
};

const onChangeOrganizerView = async (device) => {
    device.active = device.active === "in" ? "out" : "in";
    await nextTick(() => {
        redrawConnections(workspace);
    });
};

const onRedraw = async () => {
    await nextTick(() => {
        redrawConnections(workspace);
    });
};

const onChangeStateMenu = async () => {
    redrawConnections(workspace);
};

// #1397 — la pestaña Información avisa si hay cambios sin guardar.
const infoSinGuardar = ref(false);
// #2455 — «volver» desde el site a una caja pregunta antes si Información tiene cambios (aquí solo se puede descartar).
onBeforeUnmount(registrarCambios("site-informacion", { hayCambios: () => infoSinGuardar.value, descartar: () => (infoSinGuardar.value = false) }));
const cerrar = () => {
    if (infoSinGuardar.value && !window.confirm("Hay cambios sin guardar en Información. ¿Salir sin guardarlos?")) return;
    infoSinGuardar.value = false;
    dialog.value = false;
};
const irADispositivos = () => {
    tabDevice.value = "marker-config";
    onTabChange();
};

const onTabChange = async () => {
    cancelarSeleccion();
    setConfigToStorage();
    hideAllMenu.value = true;
    await nextTick(() => {
        redrawConnections(workspace);
    });
};

const setConfigToStorage = () => {
    setToLocalStorage(
        "tab-config",
        JSON.stringify({
            tab: tabDevice.value,
            charole: null,
            type: "site",
            key: props.object.key,
        })
    );
};

// ── #1331 (Fase A de #1330): equipos dentro del rack — arrastre directo ───────────────────────────
// Decisión de Irving (12-nov): sin modo «Editar disposición». Cada equipo se arrastra arriba/abajo desde
// su franja de U o su encabezado y se guarda al soltar; las U se reacomodan en ese orden, sin huecos.
// La franja muestra su rango con − / + para su altura; la barra del rack, su capacidad.
const cfgDisposicion = ref({ ...CONFIG_POR_DEFECTO });

// #1400 (M-S4) — cara que se ve. En «atrás» los racks se reflejan dentro del cuarto (solo la vista; no se guarda).
const cara = ref("frente");
// #2161: las líneas se trazan por vista; el filtro solo vive mientras el lienzo del site está montado.
watch([cara, lienzoMontado], ([c, montado]) => fijarCaraLienzo(montado ? c : null), { immediate: true });
onBeforeUnmount(() => fijarCaraLienzo(null));
// #1418: al cambiar de cara los racks se reubican; los cables (ortogonales por rejilla) se vuelven a trazar.
watch(cara, () => {
    cancelarSeleccion();
    if (cara.value !== "atras") {
        cerrarCableCompleto(); // #2161: de frente no se conecta un cable de entrada
        llegada.value = null; // #2164
    }
    if (cara.value === "atras" && lienzoCargado) cargarEntradasOdf();
    nextTick(() => redrawConnections(workspace));
});
const xRack = (r) => {
    const x = Number(r.position_x) || 0;
    if (cara.value !== "atras" || !cuarto.value) return x;
    // #2501: todos los racks miden anchoRack (computed); no se lee offsetWidth del DOM por rack en cada redibujo.
    return xEspejo(x, anchoRack.value, cuarto.value.ancho_px);
};

const equiposDe = (rack) =>
    devices.value.filter((d) => d.parent_id === rack.id && d.type !== "rack");

/** Cada rack con sus equipos en el orden de su U (guardada o calculada). */
const equiposPorRack = computed(() => {
    const mapa = {};
    for (const rack of racks.value) {
        mapa[rack.id] = ordenarPorU(equiposDe(rack), rack, cfgDisposicion.value);
    }
    return mapa;
});
/**
 * #1595: todos los racks del site miden lo mismo: 640 px, nunca menos de lo que pide su equipo más ancho (#1430).
 * #3000: ya no lo achica el cuarto ni el rack de al lado: los racks van en fila (acomodarEnFila) y el borde crece.
 */
const anchoRack = computed(() =>
    anchoRackObjetivo([], {
        minimo: Math.max(anchoRackSite(equiposPorRack.value, MARCO_RACK), anchoRackPorFila(equiposPorRack.value)),
    })
);
/** #1595: alto de 1U en px (19" : 1.75" del ancho del equipo). */
const altoUPx = computed(() => altoU(anchoRack.value - MARCO_RACK));

/** #1595: tramos del rack en orden de U (equipos y U libres), con su equipo ya resuelto. */
const tramosDe = (rack) => {
    const equipos = equiposPorRack.value[rack.id] ?? [];
    const porId = new Map(equipos.map((d) => [d.id, d]));
    const posiciones = equipos.map((d) => ({ id: d.id, rack_u: uPorEquipo.value[d.id]?.rack_u ?? 1, alto_u: altoEfectivo(d) }));
    return tramosRack(posiciones, capacidadDe(rack, cfgDisposicion.value), bloquesDe(rack)).map((t) => {
        if (t.tipo === "libre") return { ...t, clave: `${rack.id}:${t.desde}` };
        if (t.tipo === "marcada") return { ...t, clave: `libres-${t.bloque.id}-${t.desde}` };
        return { tipo: "equipo", device: porId.get(t.id), clave: `${porId.get(t.id).type}-${t.id}` };
    });
};

// ── #2183: bloques de unidades libres (reservada, ventilación, panel ciego…). No son equipos. ──
const unidadesLibres = ref([]);
const libresEnEdicion = ref(null); // bloque abierto en el diálogo (sin id = nuevo)
const bloquesDe = (rack) => unidadesLibres.value.filter((b) => b.rack_id === rack.id);
const uMarcadas = (rack) => tramosDe(rack).reduce((n, t) => n + (t.tipo === "marcada" ? t.n : 0), 0);
const ponerLibres = async (lista) => {
    if (!lista) return;
    unidadesLibres.value = lista;
    await nextTick();
    redrawConnections(workspace);
};
const cargarUnidadesLibres = async () => {
    const id = props.object?.id;
    if (!id) return;
    const r = await getUnidadesLibres(id);
    if (props.object?.id !== id) return;
    if (r.ok) await ponerLibres(r.unidades);
    else avisoLienzo("No se pudieron cargar las unidades libres de los racks.", "warning");
};
const marcarLibres = (rack, t) => (libresEnEdicion.value = { rack_id: rack.id, unidad_inicial: t.desde, cantidad: t.n, etiqueta: null });
const rackDeLibres = computed(() => {
    const b = libresEnEdicion.value;
    const i = b ? racks.value.findIndex((r) => r.id === b.rack_id) : -1;
    if (i === -1) return null;
    const rack = racks.value[i];
    const otros = bloquesDe(rack)
        .filter((o) => o.id !== b.id)
        .map((o) => ({ nombre: "otras unidades libres", rack_u: o.unidad_inicial, alto_u: o.cantidad }));
    return { nombre: `${rack.name} - ${i + 1}`, capacidad: capacidadDe(rack, cfgDisposicion.value), otros: [...otrosDe(rack, null), ...otros] };
});
const guardarLibres = async (datos) => {
    const r = await saveUnidadesLibres(props.object.id, datos);
    if (!r.ok) return avisoLienzo(r.message, "error", 7000);
    libresEnEdicion.value = null;
    await ponerLibres(r.unidades);
};
const quitarLibres = async ({ id, rack_id, unidad_inicial, cantidad, etiqueta }) => {
    const r = await deleteUnidadesLibres(props.object.id, id);
    if (!r.ok) return avisoLienzo(r.message, "error", 7000);
    libresEnEdicion.value = null;
    await ponerLibres(r.unidades);
    let usado = false;
    mostrarAviso("Se quitaron las unidades libres.", "exito", async () => {
        if (usado) return;
        usado = true;
        const v = await saveUnidadesLibres(props.object.id, { rack_id, unidad_inicial, cantidad, etiqueta });
        if (!v.ok) return avisoLienzo(v.message, "error", 7000);
        await ponerLibres(v.unidades);
        avisoLienzo("Unidades libres restauradas.", "info", 3000);
    }, 6000);
};
/** #1595: franjas de U libres expandidas (por defecto todas colapsadas; solo la vista, no se guarda). */
const libresAbiertos = reactive(new Set());
const alternarLibres = (clave) => {
    if (libresAbiertos.has(clave)) libresAbiertos.delete(clave);
    else libresAbiertos.add(clave);
    nextTick(() => redrawConnections(workspace));
};
/**
 * #1596: cualquier cambio de tamaño de un rack (franja de U libres, alto de un equipo, plegar, agregar o
 * quitar equipos) mueve puertos: un ResizeObserver por rack pide redibujar (una vez por cuadro).
 */
let observadorRacks = null;
const observarRacks = () => {
    observadorRacks?.disconnect();
    if (!workspace.value || typeof ResizeObserver === "undefined") return;
    observadorRacks = new ResizeObserver(() => redrawConnections(workspace));
    workspace.value.querySelectorAll('[data-mr-caja^="rack-"]').forEach((el) => observadorRacks.observe(el));
};
watch(
    () => racks.value.map((r) => r.id).join(","),
    () => nextTick(observarRacks)
);
onMounted(() => nextTick(observarRacks));
onBeforeUnmount(() => observadorRacks?.disconnect());
/** #1595: línea de detalle del puerto elegido, debajo de su rack. */
const puertoDetalle = ref(null);
// #1690 (E2c): estado de resaltado de las troncales de entrada por ODF ({hover, fija}); solo vista, nada se guarda.
const entradasUI = reactive({});
const resaltadaEntrada = (d) => entradasUI[d.id]?.hover ?? entradasUI[d.id]?.fija ?? null;
// Calculado UNA vez por equipo (y un arreglo vacío compartido): una prop nueva en cada render haría que todas las placas
// del site se volvieran a pintar en cada cuadro al arrastrar un rack.
const SIN_TINTES = Object.freeze([]);
const tintesPorEquipo = computed(() => {
    const m = {};
    for (const d of devices.value ?? []) {
        if (d.type === "organizer" && d.data?.entradas_odf) m[d.id] = troncalesConColor(troncalesDePlan(d.data));
    }
    return m;
});
const tintesEntradas = (d) => tintesPorEquipo.value[d.id] ?? SIN_TINTES;

// ── #1615: zonas por puerto PON ────────────────────────────────────────────────────────────────────
// La zona se GUARDA en cada puerto (zone); la propuesta en orden visual solo se aplica al pedirla, con
// vista previa. Mover una OLT o invertir una tarjeta NO renumera: solo avisa que el orden cambió.
const datosSite = () => {
    let d = props.object?.data;
    if (typeof d === "string") {
        try {
            d = JSON.parse(d);
        } catch (e) {
            d = {};
        }
    }
    return d && typeof d === "object" ? d : {};
};
const zonasConfig = computed(() => {
    void versionZonas.value;
    const z = datosSite().zonas ?? {};
    return { codigo: z.codigo ?? null, prefijo: z.prefijo || "Z" };
});
const versionZonas = ref(0);
const zonasForm = ref({ codigo: "", prefijo: "Z" });
watch(zonasConfig, (z) => (zonasForm.value = { codigo: z.codigo ?? "", prefijo: z.prefijo }), { immediate: true });
const zonasFormCambiado = computed(
    () => (zonasForm.value.codigo || "").toUpperCase() !== (zonasConfig.value.codigo || "") || (zonasForm.value.prefijo || "").toUpperCase() !== zonasConfig.value.prefijo
);
const guardarZonasConfig = async () => {
    try {
        const r = await axios.put(`/mapa-red/api/layers/${props.object.id}/zonas-config`, {
            codigo: zonasForm.value.codigo || null,
            prefijo: zonasForm.value.prefijo || "Z",
        });
        const d = datosSite();
        d.zonas = r.data.zonas;
        if (props.object) props.object.data = d;
        versionZonas.value++;
        message("Código y prefijo de zonas guardados", "success");
    } catch (e) {
        message(e?.response?.data?.message ?? "No se pudo guardar el código del site", "error");
    }
};
/** OLTs del site con lo necesario para la propuesta (rack, U, tarjetas, sentido y primer número de tarjeta). */
const oltsDelSite = computed(() =>
    (devices.value ?? [])
        .filter((d) => d.type === "olt")
        .map((d) => {
            const rack = (devices.value ?? []).find((r) => r.id === d.parent_id && r.type === "rack");
            return {
                id: d.id,
                nombre: d.name,
                rackX: rack ? Number(rack.position_x) || 0 : 1e9,
                rackY: rack ? Number(rack.position_y) || 0 : 0,
                rackU: uPorEquipo.value[d.id]?.rack_u ?? 0,
                puertos: (d.ports ?? []).filter((p) => !p.vista || p.vista === "frente"),
                tarjetas: d.data?.service_cards ?? [],
                primera: d.data?.primera_tarjeta ?? 1,
            };
        })
);
const nombreOlt = (id) => oltsDelSite.value.find((o) => o.id === id)?.nombre ?? `OLT ${id}`;
const zonasActuales = computed(() =>
    Object.fromEntries(oltsDelSite.value.flatMap((o) => o.puertos.filter((p) => p.type === "out").map((p) => [p.id, p.zone || null])))
);
const propuestaZonas = computed(() => proponerZonas(oltsDelSite.value, { prefijo: zonasConfig.value.prefijo }));
const zonasResumen = computed(() => {
    const act = zonasActuales.value;
    const total = Object.keys(act).length;
    const con = Object.values(act).filter(Boolean).length;
    return {
        total,
        con,
        sin: total - con,
        repetidas: Object.keys(zonasRepetidas(act)).length,
        difieren: diferenciasZonas(propuestaZonas.value, act).filter((x) => x.actual).length,
    };
});
const puertoPorId = (id) => {
    for (const d of devices.value ?? []) {
        const p = (d.ports ?? []).find((x) => x.id === id);
        if (p) return p;
    }
    return null;
};
const zonaDePuerto = (id) => puertoPorId(id)?.zone || null;
const guardarZonaPuerto = async (portId, valor) => {
    const zona = String(valor ?? "").trim().toUpperCase() || null;
    if (zona && !zonaValida(zona)) {
        message(`Zona inválida: usa el prefijo y un número, como ${zonasConfig.value.prefijo}12`, "error");
        return;
    }
    try {
        const r = await axios.put(`/mapa-red/api/device-ports/${portId}/zona`, { zona });
        const p = puertoPorId(portId);
        if (p) p.zone = r.data.zone;
        message(zona ? `Zona ${etiquetaZona(zonasConfig.value.codigo, zona)} guardada` : "Zona quitada", "success");
    } catch (e) {
        message(e?.response?.data?.message ?? "No se pudo guardar la zona", "error");
    }
};
// ── #1608: liga con el módulo OLTs (datos por el contrato FuenteDatosOlt) ─────────────────────────────
const datosOlt = reactive({});
const cargarDatosOlt = async (device) => {
    try {
        const r = await axios.get(`/mapa-red/api/devices/${device.id}/olt`);
        datosOlt[device.id] = r.data;
        return r.data;
    } catch (e) {
        return null;
    }
};
// Las OLT ya ligadas traen sus tarjetas reales al abrir el site (una petición por OLT ligada).
watch(
    () => (devices.value ?? []).filter((d) => d.type === "olt" && d.olt_id).map((d) => `${d.id}:${d.olt_id}`).join(","),
    () => (devices.value ?? []).filter((d) => d.type === "olt" && d.olt_id && !datosOlt[d.id]).forEach(cargarDatosOlt),
    { immediate: true }
);
const ligaOlt = ref(null);
const abrirLigaOlt = async (device) => {
    ligaOlt.value = { deviceId: device.id, nombre: device.name, datos: null, seleccion: device.olt_id ?? null, aplicarPrimera: false, primeraSugerida: null, guardando: false };
    const d = await cargarDatosOlt(device);
    if (!ligaOlt.value || ligaOlt.value.deviceId !== device.id) return;
    if (!d) {
        ligaOlt.value = null;
        message("No se pudo leer la liga con el módulo OLTs", "error");
        return;
    }
    ligaOlt.value.datos = d;
    ligaOlt.value.seleccion = d.olt_id ?? null; // NUNCA se preselecciona la sugerencia: la persona la elige
    ligaOlt.value.primeraSugerida = null;
};
watch(
    () => ligaOlt.value?.seleccion,
    async (id) => {
        // Al elegir una OLT, se mira en qué slot empieza para sugerir (no aplicar) el primer número de tarjeta.
        if (!ligaOlt.value || !id) return;
        ligaOlt.value.primeraSugerida = null;
        if (ligaOlt.value.datos?.olt_id === id) {
            ligaOlt.value.primeraSugerida = ligaOlt.value.datos.primera_sugerida;
        }
    }
);
const guardarLigaOlt = async (oltId) => {
    const l = ligaOlt.value;
    if (!l) return;
    l.guardando = true;
    try {
        const r = await axios.put(`/mapa-red/api/devices/${l.deviceId}/olt`, {
            olt_id: oltId,
            primera_tarjeta: l.aplicarPrimera && l.primeraSugerida !== null ? l.primeraSugerida : null,
        });
        const dev = (devices.value ?? []).find((x) => x.id === l.deviceId);
        if (dev) {
            dev.olt_id = r.data.olt_id;
            if (dev.data) dev.data.primera_tarjeta = r.data.primera_tarjeta;
        }
        datosOlt[l.deviceId] = r.data;
        message(oltId ? `Ligada a ${r.data.olt?.nombre ?? "la OLT"}` : "Liga quitada", "success");
        if (oltId && r.data.primera_sugerida !== null && r.data.primera_sugerida !== r.data.primera_tarjeta) {
            // Recién ligada: ofrecer el primer número que sugiere su slot real (sin aplicarlo solo).
            l.datos = r.data;
            l.primeraSugerida = r.data.primera_sugerida;
            l.guardando = false;
            return;
        }
        ligaOlt.value = null;
    } catch (e) {
        message(e?.response?.data?.message ?? "No se pudo guardar la liga", "error");
    } finally {
        if (ligaOlt.value) ligaOlt.value.guardando = false;
    }
};

const vistaZonas = ref(null);
const guardandoZonas = ref(false);
const abrirPropuestaZonas = (modo) => {
    const act = zonasActuales.value;
    const filas = modo === "todas" ? diferenciasZonas(propuestaZonas.value, act).map((f) => ({ ...f, conflicto: false })) : zonasFaltantes(propuestaZonas.value, act).map((f) => ({ ...f, actual: null }));
    vistaZonas.value = { modo, filas };
};
const aplicarPropuestaZonas = async () => {
    const asignaciones = vistaZonas.value.filas.filter((f) => !f.conflicto).map((f) => ({ port_id: f.portId, zona: f.zona }));
    if (!asignaciones.length) return;
    guardandoZonas.value = true;
    try {
        const r = await axios.post(`/mapa-red/api/layers/${props.object.id}/zonas`, { asignaciones });
        for (const [id, z] of Object.entries(r.data.zonas ?? {})) {
            const p = puertoPorId(Number(id));
            if (p) p.zone = z;
        }
        message(`${r.data.cambiados} zona(s) guardada(s)`, "success");
        vistaZonas.value = null;
    } catch (e) {
        message(e?.response?.data?.message ?? "No se pudieron guardar las zonas", "error");
    } finally {
        guardandoZonas.value = false;
    }
};
const verDetallePuerto = (rack, d) => {
    if (tocarPuertoBandeja(d.portId)) return (puertoDetalle.value = null); // #2164: con un hilo elegido, el toque lo coloca
    puertoDetalle.value =
        puertoDetalle.value?.id === d.id && !d.forzar
            ? null
            : { rackId: rack.id, id: d.id, texto: d.texto, portId: d.portId ?? null, zonaEditable: !!d.zonaEditable };
};

// ── M-S7 Tanda 1: panel izquierdo, inspector, ojos y «Deshacer» de la barra ─────────────────────
const busqueda = ref("");
const seleccionado = ref(null);
const zonaEncendida = (portId) => rutasFijas.value.includes(`zona-${portId}`);
/** #2047 — puertos PON cuya zona es exactamente lo escrito en el buscador («Z12» o la etiqueta con el código del site). */
const zonasBuscadas = computed(() => {
    const q = (busqueda.value ?? "").trim().toUpperCase();
    if (!q) return [];
    return oltsDelSite.value.flatMap((o) =>
        o.puertos
            .filter((p) => p.type === "out" && p.zone)
            .map((p) => ({ portId: p.id, olt: o.nombre, etiqueta: etiquetaZona(zonasConfig.value.codigo, p.zone), zona: String(p.zone).toUpperCase() }))
            .filter((z) => z.zona === q || String(z.etiqueta).toUpperCase() === q)
    ).slice(0, 3);
});
const totalEquipos = computed(() => devices.value.filter((d) => d.type !== "rack").length);
const TIPOS = { organizer: "Organizador", router: "Router", switch: "Switch", olt: "OLT", splitter: "Splitter" };
const tipoTexto = (t) => TIPOS[t] ?? t;
// #2183: las unidades libres marcadas cuentan para la ocupación del rack.
const usoRack = (rack) => (equiposPorRack.value[rack.id] ?? []).reduce((n, d) => n + altoEfectivo(d), 0) + uMarcadas(rack);
const equiposVisiblesEnArbol = (rack) => {
    const q = (busqueda.value ?? "").trim().toLowerCase();
    const lista = equiposPorRack.value[rack.id] ?? [];
    if (!q) return lista;
    return lista.filter(
        (d) =>
            (d.name ?? "").toLowerCase().includes(q) ||
            (d.ports ?? []).some((p) => String(p.name ?? p.number ?? p.current_input ?? "").toLowerCase().includes(q))
    );
};
const conectadosDe = (device) => (device.ports ?? []).filter((p) => getConnectionByPort(p)).length;
const ojoEncendido = (device) => (device.ports ?? []).some((p) => getConnectionByPort(p)?.visible);
const alternarOjo = async (device) => {
    const ports = device.ports ?? [];
    const mostrar = !ojoEncendido(device);
    if (mostrar) {
        if (device.type === "organizer") cargarEntradasOdf();
        await asegurarConexiones(ports);
    }
    disableConnections(ports, mostrar);
};
// #2065 — las conexiones del site se guardan en el navegador; editar algo del site las invalida.
const cacheConexiones = crearCacheConexiones({ almacen: almacenNavegador(), pedir: getConexionesConVersion, pedirVersion: getVersionConexiones });
const invalidarAlEscribir = (config) => {
    if (props.object?.id && lienzoMontado.value && esEscritura(config)) cacheConexiones.invalidar(props.object.id);
};
// Antes de enviar y al responder: una lectura que se cruce con la edición tampoco se queda guardada.
const vigiaEnvio = axios.interceptors.request.use((config) => (invalidarAlEscribir(config), config));
const vigiaRespuesta = axios.interceptors.response.use(
    (r) => (invalidarAlEscribir(r.config), r),
    (e) => (invalidarAlEscribir(e?.config), Promise.reject(e))
);
onBeforeUnmount(() => {
    axios.interceptors.request.eject(vigiaEnvio);
    axios.interceptors.response.eject(vigiaRespuesta);
});

const lineasVisibles = computed(() => indiceConexiones.value.hayVisibles);
const textoBotonLineas = computed(() => (cargandoLineas.value ? "Cargando conexiones…" : lineasVisibles.value ? "Ocultar conexiones" : "Ver conexiones"));
const mostrarTodos = async () => {
    const siteId = props.object?.id;
    lineasPedidas.value = true;
    cargandoLineas.value = true;
    const odf = cargarEntradasOdf();
    try {
        const { refresco } = await mostrarConCache({
            cache: cacheConexiones,
            siteId,
            lote: loteDelSite(),
            aplicar: aplicarConexiones,
            mostrar: mostrarTodasLasConexiones,
            sigue: () => props.object?.id === siteId && lienzoMontado.value,
        });
        refresco.then((cambio) => cambio && nextTick(() => redrawConnections(workspace)));
    } finally {
        cargandoLineas.value = false;
    }
    nextTick(() => redrawConnections(workspace));
    await odf;
    nextTick(() => redrawConnections(workspace));
};
const ocultarTodos = () => {
    asignarVisibleEnLote(false);
    nextTick(() => redrawConnections(workspace));
};
const alternarLineas = () => (lineasVisibles.value ? ocultarTodos() : mostrarTodos());
const seleccionarEquipo = (device) => {
    desplegarEquipo(device);
    nextTick(() =>
        workspace.value
            ?.querySelector(`[data-mr-equipo="${device.id}"]`)
            ?.scrollIntoView({ block: "center", inline: "center", behavior: "smooth" })
    );
};

// «Deshacer» como botón de la barra: devuelve el último movimiento guardado durante 6 s.
const deshacerRestante = ref(0);
let deshacerAccion = null;
let deshacerTimer = null;
const armarDeshacer = (accion) => {
    clearInterval(deshacerTimer);
    deshacerAccion = accion;
    deshacerRestante.value = 6;
    deshacerTimer = setInterval(() => {
        deshacerRestante.value -= 1;
        if (deshacerRestante.value <= 0) {
            clearInterval(deshacerTimer);
            deshacerAccion = null;
            deshacerRestante.value = 0;
        }
    }, 1000);
};
const deshacerMovimiento = async () => {
    const accion = deshacerAccion;
    clearInterval(deshacerTimer);
    deshacerAccion = null;
    deshacerRestante.value = 0;
    if (accion) await accion();
};

/** U efectiva de cada equipo (guardada o calculada), para mostrar su rango. */
const uPorEquipo = computed(() => {
    const mapa = {};
    for (const rack of racks.value) {
        Object.assign(
            mapa,
            layoutEfectivo(
                equiposDe(rack).map((e) => ({
                    id: e.id,
                    type: e.type,
                    rack_u: e.rack_u ?? null,
                    alto_u: altoDe(e, cfgDisposicion.value),
                })),
                capacidadDe(rack, cfgDisposicion.value)
            )
        );
    }
    return mapa;
});

const altoEfectivo = (device) => altoDe(device, cfgDisposicion.value);
const rangoU = (device) => {
    const p = uPorEquipo.value[device.id];
    if (!p) return "";
    return p.alto_u > 1 ? `U${p.rack_u}–${p.rack_u + p.alto_u - 1}` : `U${p.rack_u}`;
};

/** Guarda las U de los equipos de un rack; si el servidor las rechaza, la pantalla vuelve a como estaba. */
const guardarEquipos = async (rack, equipos) => {
    const porId = new Map(equiposDe(rack).map((d) => [d.id, d]));
    const antes = equipos.map(({ id }) => ({ d: porId.get(id), rack_u: porId.get(id).rack_u, alto_u: porId.get(id).alto_u }));
    for (const p of equipos) Object.assign(porId.get(p.id), { rack_u: p.rack_u, alto_u: p.alto_u });
    const r = await saveDisposicion(props.object.id, {
        equipos,
        racks: [{ id: rack.id, capacidad_u: capacidadDe(rack, cfgDisposicion.value) }],
    });
    if (!r.ok) {
        for (const a of antes) Object.assign(a.d, { rack_u: a.rack_u, alto_u: a.alto_u });
        avisoLienzo(r.message, "error");
        return false;
    }
    await ponerLibres(r.data?.unidades_libres);
    await nextTick();
    redrawConnections(workspace);
    return true;
};

/**
 * Cambiar la altura de un equipo. Rack apilado sin huecos: los de abajo se recorren, como siempre (#1331).
 * #2182: si ya hay huecos (alguien movió equipos), nadie se mueve de su U; si no cabe, se avisa.
 */
const cambiarAltoEquipo = (rack, device, delta) => {
    const lista = equiposPorRack.value[rack.id] ?? [];
    const capacidad = capacidadDe(rack, cfgDisposicion.value);
    // #2183: con unidades libres marcadas tampoco se recorre a nadie: el equipo crece dentro de ellas.
    const apilado = !bloquesDe(rack).length && apiladoSinHuecos(lista.map((d) => uPorEquipo.value[d.id]));
    let u = 1;
    const equipos = lista.map((d) => {
        const alto = d.id === device.id ? Math.max(1, altoEfectivo(device) + delta) : altoEfectivo(d);
        const pos = { id: d.id, rack_u: apilado ? u : uPorEquipo.value[d.id].rack_u, alto_u: alto };
        u += alto;
        return pos;
    });
    if (apilado && u - 1 > capacidad) return avisoLienzo(`No cabe: los equipos sumarían ${u - 1}U y el rack tiene ${capacidad}U.`, "error");
    const error = validar(
        equipos.map((p) => ({ ...p, nombre: lista.find((d) => d.id === p.id).name })),
        capacidad
    )[0];
    if (error) return avisoLienzo(error.motivo, "error");
    guardarEquipos(rack, equipos);
};

const cambiarCapacidad = async (rack, valor) => {
    const n = Math.min(99, Math.max(1, parseInt(valor, 10) || 1));
    const suma = equiposDe(rack).reduce((t, d) => t + altoEfectivo(d), 0);
    if (suma > n) {
        avisoLienzo(`No cabe: los equipos de este rack suman ${suma}U.`, "error");
        return;
    }
    const antes = rack.capacidad_u;
    rack.capacidad_u = n;
    const r = await saveDisposicion(props.object.id, { racks: [{ id: rack.id, capacidad_u: n }] });
    if (!r.ok) {
        rack.capacidad_u = antes;
        avisoLienzo(r.message, "error");
    }
};

// ── #2182: mover un equipo a otro rack (o a otra U), arrastrando o con «Mover a otro rack» ──────
// Solo cambian su rack y su U: puertos, cables, fusiones y rutas no se tocan. Si se encima con otro, los vecinos se empujan en cascada (#4298, igual que el servidor).
const equipoMovido = ref(null);
const desplazamientoEquipo = ref({ x: 0, y: 0 });
const rackOrigen = ref(null);
const destinoArrastre = ref(null);
const equipoAMover = ref(null);
let arrastreEquipo = null; // { caja inicial del equipo, franjas que estaban abiertas, corrimiento al abrirlas }

/** Los demás equipos de un rack, con el lugar que ocupan. */
const otrosDe = (rack, deviceId) =>
    (equiposPorRack.value[rack.id] ?? [])
        .filter((d) => d.id !== deviceId)
        .map((d) => ({ id: d.id, nombre: d.name, rack_u: uPorEquipo.value[d.id].rack_u, alto_u: altoEfectivo(d) }));

const racksDestino = computed(() => {
    const device = equipoAMover.value;
    if (!device) return [];
    return racks.value.map((r, i) => ({
        id: r.id,
        nombre: `${r.name} - ${i + 1}`,
        capacidad: capacidadDe(r, cfgDisposicion.value),
        otros: otrosDe(r, device.id),
        actual: r.id === device.parent_id ? uPorEquipo.value[device.id]?.rack_u : null,
    }));
});

/** Guarda el movimiento y pone en pantalla lo que respondió el servidor. */
const aplicarMovimiento = async (device, rackId, u, restaurarLibres = []) => {
    const r = await moverEquipoRack(props.object.id, device.id, rackId, u, restaurarLibres);
    if (!r.ok) {
        avisoLienzo(r.message, "error", 7000);
        return null;
    }
    for (const e of r.data.equipos ?? []) {
        const d = devices.value.find((x) => x.id === e.id);
        if (d) Object.assign(d, { parent_id: e.parent_id, rack_u: e.rack_u, alto_u: e.alto_u });
    }
    puertoDetalle.value = null;
    await ponerLibres(r.data.unidades_libres);
    await nextTick();
    observarRacks();
    redrawConnections(workspace);
    return r.data;
};

const moverEquipo = async (device, rackId, u) => {
    const data = await aplicarMovimiento(device, rackId, u);
    if (!data) return;
    const rack = racks.value.find((r) => r.id === rackId);
    let usado = false;
    const deshacer = async () => {
        if (usado) return;
        usado = true;
        clearInterval(deshacerTimer);
        deshacerAccion = null;
        deshacerRestante.value = 0;
        if (await aplicarMovimiento(device, data.antes.rack_id, data.antes.rack_u, data.libres_recortadas ?? [])) avisoLienzo("Movimiento deshecho.", "info", 3000);
    };
    armarDeshacer(deshacer);
    mostrarAviso(`«${device.name}» quedó en ${rack?.name ?? "el rack"}, ${textoRango(u, altoEfectivo(device))}.`, "exito", deshacer, 6000);
};

/** #2973: sube (-1) o baja (+1) un equipo una U dentro de su rack; si no cabe, lo dice y no mueve nada. */
const moverUnaU = async (rack, device, delta) => {
    const actual = uPorEquipo.value[device.id]?.rack_u;
    if (!actual) return;
    const u = actual + delta;
    const cascada = cascadaRack(otrosDe(rack, device.id), u, altoEfectivo(device), capacidadDe(rack, cfgDisposicion.value));
    if (!cascada.ok) return avisoLienzo(cascada.motivo, "warning", 5000);
    await moverEquipo(device, rack.id, u);
};

const moverDesdeDialogo = ({ rackId, u }) => {
    const device = equipoAMover.value;
    equipoAMover.value = null;
    if (device) moverEquipo(device, rackId, u);
};

const moverEquipoDesde = (e, rack, device) => {
    if (!props.hasEdit) return;
    if (!e.target?.closest?.(".mr-placa-equipo__barra, .map-device-header")) return;
    if (e.target?.closest?.(".q-btn, .mr-placa-equipo__botones")) return;
    iniciarArrastre(e, { tipo: "equipo", rack, device });
};

/** Rectángulo de un elemento en coordenadas del lienzo (sin zoom ni desplazamiento). */
const cajaEnLienzo = (el) => {
    const base = workspace.value.getBoundingClientRect();
    const r = el.getBoundingClientRect();
    const k = Number(zoom.value) || 1;
    return { x: (r.left - base.left) / k, y: (r.top - base.top) / k, w: r.width / k, h: r.height / k };
};
const elEquipo = (id) => workspace.value?.querySelector(`[data-mr-equipo="${id}"]`);

/**
 * Primer movimiento: se abren las franjas de U libres (para poder soltar en una U exacta) y se anota
 * cuánto bajó el equipo por eso, para que siga bajo el puntero.
 */
const empezarArrastreEquipo = (rack, device) => {
    equipoDesplegado.value = null; // #2221: al arrastrar un equipo se cierra el panel
    const el = elEquipo(device.id);
    if (!el) return;
    const caja = cajaEnLienzo(el);
    const estado = (arrastreEquipo = { id: device.id, caja, corrido: 0, abiertas: new Set(libresAbiertos), listo: false });
    for (const r of racks.value) for (const t of tramosDe(r)) if (t.tipo === "libre") libresAbiertos.add(t.clave);
    rackOrigen.value = rack.id;
    const antes = el.offsetTop;
    const rackAntes = el.offsetParent;
    nextTick(() => {
        if (arrastreEquipo !== estado) return;
        estado.corrido = el.offsetParent === rackAntes ? el.offsetTop - antes : 0;
        estado.listo = true;
        pintarArrastre(device);
    });
};

const destinoDe = (device, dx, dy) => {
    const { caja } = arrastreEquipo;
    const movida = { x: caja.x + dx, y: caja.y + dy, w: caja.w, h: caja.h };
    const cuerpos = racks.value
        .map((r) => {
            const el = workspace.value?.querySelector(`[data-mr-caja="rack-${r.id}"] .mr-bastidor__cuerpo`);
            return el ? { ...cajaEnLienzo(el), id: r.id, rack: r, el } : null;
        })
        .filter(Boolean);
    const cuerpo = rackBajo(cuerpos, movida);
    if (!cuerpo) return null;
    const alto = altoEfectivo(device);
    const segmentos = tramosDe(cuerpo.rack)
        .map((t, i) => {
            const el = cuerpo.el.children[i];
            if (!el) return null;
            // offsetTop no cuenta el transform: el equipo arrastrado se mide donde estaba (y cuenta como hueco).
            const y = cuerpo.y + el.offsetTop - cuerpo.el.offsetTop;
            const h = el.offsetHeight;
            if (t.tipo === "marcada") return { y, h, u: t.desde, n: t.n };
            if (t.tipo === "libre") {
                // Las U se miden sobre sus renglones: la franja «N U libres» de encima no es una U.
                const us = el.querySelectorAll(".mr-libres__u");
                if (!us.length) return { y, h, u: t.desde, n: t.n };
                const primera = cajaEnLienzo(us[0]);
                const ultima = cajaEnLienzo(us[us.length - 1]);
                return { y: primera.y, h: ultima.y + ultima.h - primera.y, u: t.desde, n: t.n };
            }
            return { y, h, u: uPorEquipo.value[t.device.id].rack_u, n: altoEfectivo(t.device), equipo: t.device.id !== device.id };
        })
        .filter(Boolean);
    const u = uDeArrastre(segmentos, movida, alto);
    const cascada = cascadaRack(otrosDe(cuerpo.rack, device.id), u, alto, capacidadDe(cuerpo.rack, cfgDisposicion.value));
    const motivo = cascada.ok ? null : cascada.motivo;
    const franja = franjaDeU(segmentos, u, alto);
    return {
        rackId: cuerpo.id,
        u,
        motivo,
        texto: motivo ? `${textoRango(Math.max(1, u), alto)} · no cabe` : `${textoRango(u, alto)}${textoEmpuje(cascada.empujados)}`,
        estilo: { left: `${cuerpo.x + 6}px`, top: `${franja.y}px`, width: `${Math.max(0, cuerpo.w - 12)}px`, height: `${franja.h}px` },
    };
};

const arrastrarEquipo = ({ rack, device }, dx, dy) => {
    if (arrastreEquipo?.id !== device.id) empezarArrastreEquipo(rack, device);
    if (!arrastreEquipo) return;
    equipoMovido.value = device.id;
    Object.assign(arrastreEquipo, { dx, dy });
    pintarArrastre(device);
};

const pintarArrastre = (device) => {
    const { dx = 0, dy = 0, corrido, listo } = arrastreEquipo;
    desplazamientoEquipo.value = { x: dx, y: dy - corrido };
    if (listo) destinoArrastre.value = destinoDe(device, dx, dy);
};

const terminarArrastreEquipo = () => {
    if (arrastreEquipo) {
        libresAbiertos.clear();
        arrastreEquipo.abiertas.forEach((c) => libresAbiertos.add(c));
    }
    arrastreEquipo = null;
    equipoMovido.value = null;
    desplazamientoEquipo.value = { x: 0, y: 0 };
    rackOrigen.value = null;
    destinoArrastre.value = null;
    nextTick(() => redrawConnections(workspace));
};

const soltarEquipo = async ({ device }, dx, dy) => {
    const destino = arrastreEquipo?.listo ? destinoDe(device, dx, dy) : null;
    terminarArrastreEquipo();
    if (!destino) return avisoLienzo("No se movió: suelta el equipo dentro de un rack.", "info", 3500);
    if (destino.rackId === device.parent_id && destino.u === uPorEquipo.value[device.id]?.rack_u) return;
    if (destino.motivo) return avisoLienzo(`No se movió el equipo. ${destino.motivo}`, "warning", 6000);
    await moverEquipo(device, destino.rackId, destino.u);
};

// Ojos de los equipos: las conexiones arrancan ocultas y su trazo solo se calcula si están visibles;
// al prender (o apagar) un ojo hay que recalcular los trazos, o la línea no aparece.
watch(
    () => connections.value.map((c) => (c.visible ? 1 : 0)).join(""),
    () => nextTick(() => redrawConnections(workspace))
);

// #3142 — al encender una ruta se dibujan las conexiones ocultas de su trazo; al apagarla vuelven a ocultarse.
// Solo cambia `porRuta` (en memoria): `visible`, el ojo de cada equipo y «Ver conexiones» no se enteran.
watch(
    () => {
        const claves = conexionesOcultasDeRuta(connections.value, rutasFijas.value, puertoEncendido);
        return connections.value.filter((c) => !!c.porRuta !== claves.has(c._k ?? c.id));
    },
    async (pendientes) => {
        if (!pendientes.length) return;
        const cambian = new Set(pendientes);
        connections.value = connections.value.map((c) => (cambian.has(c) ? { ...c, porRuta: !c.porRuta } : c));
        // Las ocultas pueden venir ligeras (sin extremos): se piden completas antes de dibujar.
        await asegurarConexiones((devices.value ?? []).flatMap((d) => d.ports ?? []).filter((p) => getConnectionByPort(p)?.porRuta));
        nextTick(() => redrawConnections(workspace));
    },
    { immediate: true }
);

// ── #1401 (M-S5): acercamiento a un equipo (pantalla completa, zoom de rueda) ────────────────────
const equipoAcercado = ref(null);
const acercarEquipo = (equipoId) => {
    equipoAcercado.value = equipoId;
};
// #2221: al cerrar la pantalla ampliada se vuelve al rack con ese mismo equipo desplegado.
const cerrarAcercamiento = () => {
    equipoDesplegado.value = equipoAcercado.value;
    equipoAcercado.value = null;
};

// ── #2221: equipo desplegado dentro del rack (uno a la vez) ──────────────────────────────────
const equipoDesplegado = ref(null);
const versionDesplegado = ref(0);
const desplegarEquipo = (device) => {
    seleccionado.value = device.id;
    equipoDesplegado.value = device.id;
};
const cerrarDesplegado = () => {
    equipoDesplegado.value = null;
    seleccionado.value = null;
};
const rackDesplegado = computed(() =>
    equipoDesplegado.value ? racks.value.find((r) => (equiposPorRack.value[r.id] ?? []).some((d) => d.id === equipoDesplegado.value))?.id ?? null : null
);
/** Con el lienzo alejado el panel se compensa (se lee igual); acercado, crece con el lienzo. */
const estiloDesplegado = computed(() => {
    const k = Math.min(Number(zoom.value) || 1, 1);
    return { transform: `scale(${1 / k})`, width: `${Math.round(Math.min(720, Math.max(520, anchoRack.value * k)))}px` };
});
watch(() => props.object?.id, () => (equipoDesplegado.value = null));
// Un arrastre desde la cabecera termina en `click`: solo despliega si el puntero casi no se movió.
let pulsacion = null;
const anotarPulsacion = (e) => (pulsacion = { x: e.clientX, y: e.clientY, destino: e.target });
const clicEnEquipo = (e, device) => {
    const arrastrado = pulsacion && Math.hypot(e.clientX - pulsacion.x, e.clientY - pulsacion.y) > 5;
    // Desde la cabecera el arrastre captura el puntero y el `click` llega al contenedor: vale dónde se pulsó.
    const t = pulsacion?.destino ?? e.target;
    pulsacion = null;
    if (arrastrado) return;
    seleccionado.value = device.id;
    // Puertos, puntitos y botones conservan lo que ya hacían.
    if (!t?.closest?.(".mr-placa-equipo") || t.closest('[data-puerto], [data-punto], button, input, [role="button"], .mr-tarjeta__sentido')) return;
    desplegarEquipo(device);
};

// ── #1332 (Fase B de #1330): lienzo del site — racks y entradas se arrastran directo ────────────
// Decisión de Irving (12-nov): sin modo de edición. Con permiso, se agarra del encabezado (no de sus
// botones), se suelta y se guarda solo con el endpoint validado; aviso con «Deshacer»; si choca o se
// sale, regresa a su lugar en rojo con el motivo. Mismo arrastre que todo el Mapa de Red.
const rechazada = ref(null);
const recargarEntradasM2 = async ({ puente = true } = {}) => {
    const d = await getEntradasSite(props.object.id);
    if (d?.entradas?.length) entradasM2.value = d.entradas;
    if (d) troncalesOrg.value = d.troncales_organizador ?? [];
    // #2050: cuando el aviso viene de SiteRejillas, ella misma entrega los cables (sin pedirlos dos veces).
    if (puente) await recargarPuente();
};
const recargarPuente = async () => {
    const c = props.object?.id ? await getEntradasCables(props.object.id) : null;
    if (c?.ok) puenteEntradas.value = c.data.entradas ?? [];
};
const hilosDeArrastre = cacheHilos(getHilosCable); // #2021: una carga por cable y arrastre
/** #1953 (2/3): a qué conectar según lo que se soltó: cable de la entrada, equipo y puerto trasero bajo el cursor. */
const destinoDePunta = async (lleva, destino) => {
    const puerto = destino?.closest?.(".mr-puerto");
    const equipoEl = destino?.closest?.("[data-mr-equipo]");
    const puertoId = idPuertoDeDom(puerto?.id);
    const troncal = routes.value.find((r) => r.route_id === lleva.route_id);
    const cab = cableDeLleva(lleva, troncal ? entradaM2De(troncal) : null);
    const cableId = cab?.cableId;
    if (!equipoEl || !cableId) return null;
    const { tubo, numero } = alcanceDeLleva(lleva);
    // #1975: sobre un puerto → desde ese puerto; sobre el cuerpo del equipo → desde el primer puerto trasero libre (sin puerto_inicial_id).
    const body = { cable_id: cableId, equipo_id: Number(equipoEl.dataset.mrEquipo), entrada_id: cab.entradaId };
    if (puertoId) body.puerto_inicial_id = puertoId;
    if (tubo) body.tubo = tubo;
    if (numero) {
        const h = hiloDeRespuesta(await hilosDeArrastre.get(cableId), tubo, numero);
        if (!h) return null;
        body.hilo_id = h.id;
    }
    return body;
};
/** Verde = cabe, rojo = ocupado o no alcanza: clases sobre el DOM de los puertos, sin tocar el estado. */
const pistaPunta = ref(null); // #1992: «Suelta aquí · cabe en puerto trasero N» / motivo, junto al cursor
const limpiarVistaPunta = () => {
    pistaPunta.value = null;
    limpiarClasesPunta();
};
const limpiarClasesPunta = () => {
    document.body.classList.remove("mr-punta-prohibida");
    document.querySelectorAll(".mr-puerto--punta-ok, .mr-puerto--punta-no, .mr-equipo--punta-ok, .mr-equipo--punta-no").forEach((n) => n.classList.remove("mr-puerto--punta-ok", "mr-puerto--punta-no", "mr-equipo--punta-ok", "mr-equipo--punta-no"));
};
onBeforeUnmount(() => document.body.classList.remove("mr-punta-prohibida"));
// ── #2161: los cables de entrada se conectan a un organizador solo por Atrás ──────────────────
const equipoBajo = (destino) => {
    const el = destino?.closest?.("[data-mr-equipo]");
    const equipo = el && (devices.value ?? []).find((d) => d.id === Number(el.dataset.mrEquipo));
    return equipo && entradaBloqueada(cara.value, equipo.type) ? el : null;
};
const irAAtras = () => {
    clearTimeout(avisoTimer);
    aviso.value = null;
    cara.value = "atras";
};
const avisarSoloAtras = () => {
    mostrarAviso(AVISO_SOLO_ATRAS, "aviso", null, 12000);
    aviso.value.irAtras = true;
};
let vistaPuntaSeq = 0;
const puntaSobre = async ({ lleva, destino }) => {
    limpiarVistaPunta();
    const seq = ++vistaPuntaSeq;
    const bloqueado = equipoBajo(destino);
    if (bloqueado) {
        document.body.classList.add("mr-punta-prohibida");
        bloqueado.classList.add("mr-equipo--punta-no");
        pistaPunta.value = { ok: false, texto: AVISO_SOLO_ATRAS };
        return;
    }
    // #2164: cable o buffer sobre un organizador no conecta al soltar: abre la bandeja.
    const organizador = lleva.nivel !== "hilo" && organizadorBajo(destino);
    if (organizador) {
        organizador.el.classList.add("mr-equipo--punta-ok");
        pistaPunta.value = { ok: true, texto: "Suelta aquí · pasa a la bandeja de llegada" };
        return;
    }
    const body = await destinoDePunta(lleva, destino);
    if (!body) return;
    const r = await previsualizarConexionTrasera(props.object.id, body);
    if (seq !== vistaPuntaSeq || r.error) return;
    pistaPunta.value = pistaDeDestino(r);
    pintarPuertos(r, destino?.closest?.("[data-mr-equipo]"));
};
const pintarPuertos = (r, equipoEl) => {
    equipoEl?.classList.add(r.cabe ? "mr-equipo--punta-ok" : "mr-equipo--punta-no");
    (r.puertos ?? []).forEach((p) => {
        const el = p.id && document.querySelector(`.mr-puerto[id$="-${p.id}"]`);
        if (el) el.classList.add(p.estado === "libre" && r.cabe ? "mr-puerto--punta-ok" : "mr-puerto--punta-no");
    });
};
const soltarPuntaEntrada = async ({ lleva, destino }) => {
    vistaPuntaSeq++;
    limpiarVistaPunta();
    if (equipoBajo(destino)) return hilosDeArrastre.limpiar(), avisarSoloAtras();
    const body = await destinoDePunta(lleva, destino);
    hilosDeArrastre.limpiar();
    if (!body) return avisoLienzo("Suelta la punta sobre un equipo del cuarto (o sobre uno de sus puertos).", "info", 3500);
    // #2164: en un organizador, el cable (o un buffer) llega a la bandeja y se coloca hilo por hilo.
    if (lleva.nivel !== "hilo" && organizadorBajo(destino)) return abrirBandeja(lleva, body);
    // #2036: el cable entero no se conecta al soltar: primero se ve la previsualización.
    if (lleva.nivel === "troncal") return abrirCableCompleto(lleva, body);
    await conectarYAvisar(body);
};
const rejillasRef = ref(null);
// `recargar` de SiteRejillas emite «cambio», que ya recarga entradas y puente.
const trasConexion = () => (versionDesplegado.value++, rejillasRef.value ? rejillasRef.value.recargar() : recargarEntradasM2());
/** #2164: si el cambio vino de fuera (Deshacer del aviso, «Desconectar» del puerto), la bandeja abierta relee. */
const trasCambioExterno = () => (bandejaRef.value?.releer(), trasConexion());
const conectarYAvisar = async (body, ms = 8000) => {
    const r = await conectarTrasero(props.object.id, body);
    if (r.error) return avisoLienzo(r.error, "warning", 6000), false;
    mostrarAviso(`Conectados ${r.conectados} hilo(s) por la cara trasera.`, "info", async () => {
        const d = await deshacerConexionTrasera(props.object.id);
        avisoLienzo(d.error ?? "Conexión deshecha.", d.error ? "warning" : "info", 3000);
        trasCambioExterno();
    }, ms, () => verEnOrganizador((r.pares ?? []).map((p) => p.puerto_id)));
    trasCambioExterno();
    return true;
};

// ── #2158: ver dónde quedó cada hilo y desconectarlo desde su puerto ──────────────────────────
/** Vista trasera, equipos mostrando el lado de esos puertos, puertos resaltados y el primero centrado. */
const verEnOrganizador = async (ids = []) => {
    if (!ids.length) return avisoLienzo("Esa conexión no tiene puerto registrado.", "info", 4000);
    cara.value = "atras";
    const buscados = new Set(ids.map(Number));
    for (const d of devices.value ?? []) {
        const p = esOrganizador(d.type) && (d.ports ?? []).find((x) => buscados.has(x.id));
        // Si el lado del puerto es el que el equipo muestra de frente, atrás no se vería: se regresa a su vista normal.
        if (p && !p.vista && p.type === d.active) onChangeOrganizerView(d);
    }
    resaltarPuertos(ids);
    await nextTick();
    workspace.value?.querySelector(`.mr-puerto[id$="-${ids[0]}"]`)?.scrollIntoView({ block: "center", inline: "center", behavior: "smooth" });
};
const desconectablesDetalle = computed(() => (puertoDetalle.value?.portId ? hilosDesconectables(hilosDePuerto(puertoDetalle.value.portId)) : []));
// Al tocar un puerto ocupado se atenúan las líneas de los demás cables.
watch(
    () => (puertoDetalle.value?.portId ? hilosDePuerto(puertoDetalle.value.portId)[0]?.cable_id ?? null : null),
    (cable) => (cableDelPuerto.value = cable)
);
const desconectarHilos = async (ids) => {
    const r = await desasignarHilos(props.object.id, ids);
    if (r.error) return avisoLienzo(r.error, "warning", 6000);
    puertoDetalle.value = null;
    await trasCambioExterno();
    mostrarAviso(`${r.desasignados} hilo(s) desconectado(s).`, "info", r.deshacer ? async () => {
        const d = await revertirAsignacion(props.object.id, r.deshacer);
        avisoLienzo(d.error ?? "Hilo conectado de nuevo.", d.error ? "warning" : "info", 3000);
        trasCambioExterno();
    } : null, (r.deshacer_segundos ?? 6) * 1000);
};

// ── #2036: cable completo → un equipo, con previsualización y un solo «Deshacer» ──────────────
const cableCompleto = ref(null); // { cableId, entradaId, nombre, equipoId, puertoId }
const conectando = ref(false);
const equiposTraseros = computed(() =>
    (devices.value ?? []).filter((d) => esOrganizador(d.type))
);
const nombreDeCable = (cableId, troncal) =>
    puenteEntradas.value.flatMap((p) => p.cables ?? []).find((c) => c.cable_id === cableId)?.nombre ?? troncal?.text_node ?? `Cable ${cableId}`;

// ── #2164: bandeja de llegada (vista Atrás) ──────────────────────────────────────────────────
const llegada = ref(null); // último cable soltado sobre un equipo: { cableId, tubo }
const bandejaRef = ref(null);
// #2218: la columna es fija en Atrás; se pega al último equipo con puertos traseros que se tocó (o al primero).
const anclaBandeja = ref(null);
const puertosTraserosDe = (e) => (e?.ports ?? []).filter((p) => esTrasero(e.type, p) || p.vista === "atras");
const equipoBandeja = computed(() => {
    if (cara.value !== "atras") return null;
    const con = (devices.value ?? []).filter((d) => d.type !== "rack" && puertosTraserosDe(d).length);
    return con.find((d) => d.id === anclaBandeja.value) ?? con[0] ?? null;
});
// #2767: llave MAPARED_BANDEJA_LLEGADA_HABILITADA (config mapared.bandeja_llegada_habilitada), OFF por defecto.
const bandejaColumnaOn = document.getElementById("mapared-banderas")?.dataset.bandejaLlegada === "1";
const bandejaVisible = computed(
    () => tabDevice.value === "marker-config" && panelListo.value && !!equipoBandeja.value && !cableCompleto.value && !equipoAcercado.value && !equipoAMover.value
);
// #2218: el trazo encendido y su color salen del punto único del conector (helper/tipoConector.js: OLT y SFP incluidos).
watchEffect(() => {
    const conectores = new Map();
    for (const d of devices.value ?? []) {
        for (const p of d.ports ?? []) {
            const pulido = pulidoDePuerto(d.type, p);
            if (pulido) conectores.set(p.id, pulido);
        }
    }
    publicarTrazoSite(devices.value ?? [], connections.value, conectores, (id) => hilosDePuerto(id).length > 0);
});
const bandejasOdf = computed(() =>
    bandejasDeSite(
        (devices.value ?? []).filter((d) => d.type !== "rack" && puertosTraserosDe(d).length),
        equipoBandeja.value?.id ?? null,
        (d) => esOrganizador(d.type)
    )
);
/** #2175: puertos traseros del equipo de la bandeja (sus filas de doce). */
const traserosLlegada = computed(() => puertosTraserosDe(equipoBandeja.value).map((p) => p.id));
const equipoDePuerto = (portId) => (devices.value ?? []).find((d) => (d.ports ?? []).some((p) => p.id === portId));
const organizadorBajo = (destino) => {
    const el = destino?.closest?.("[data-mr-equipo]");
    const equipo = el && (devices.value ?? []).find((d) => d.id === Number(el.dataset.mrEquipo));
    return cara.value === "atras" && equipo && esOrganizador(equipo.type) ? { el, equipo } : null;
};
const abrirBandeja = (lleva, body) => {
    cerrarCableCompleto();
    puertoDetalle.value = null;
    anclaBandeja.value = body.equipo_id;
    llegada.value = { cableId: body.cable_id, tubo: alcanceDeLleva(lleva).tubo };
};
/** El toque en un puerto dispara «detalle» y luego «toggle»: la bandera dura ese mismo clic para que no inicie un latiguillo. */
let colocandoDesdeBandeja = false;
const tocarPuertoBandeja = (portId) => {
    const equipo = portId && bandejaRef.value && equipoDePuerto(portId);
    if (!equipo) return false;
    if (!bandejaRef.value.tocarPuerto(portId, equipo.id)) {
        if (puertosTraserosDe(equipo).length) anclaBandeja.value = equipo.id; // la columna acompaña al equipo tocado
        return false;
    }
    colocandoDesdeBandeja = true;
    queueMicrotask(() => (colocandoDesdeBandeja = false));
    return true;
};
const trasBandeja = ({ texto }) => {
    mostrarAviso(texto, "info", null, 4000);
    trasConexion();
};
const completoDesdeBandeja = ({ cableId, entradaId, nombre, equipoId }) => {
    cableCompleto.value = { cableId, entradaId, nombre, equipoId, puertoId: null };
};

/** `origen`: troncal de la cascada o lo que lleva la punta; `destino`: equipo y puerto donde se soltó. */
const abrirCableCompleto = (origen, destino = null) => {
    if (cara.value !== "atras") return avisarSoloAtras(); // #2161
    const troncal = routes.value.find((r) => r.route_id === origen?.route_id);
    const cab = cableDeLleva(origen, troncal ? entradaM2De(troncal) : null);
    if (!cab) return avisoLienzo("Ese cable no está en ninguna entrada del site.", "warning", 4000);
    const nombre = nombreDeCable(cab.cableId, troncal);
    cableCompleto.value = { ...cab, nombre, equipoId: destino?.equipo_id ?? null, puertoId: destino?.puerto_inicial_id ?? null };
};
const pintarPrevia = (r) => {
    limpiarClasesPunta();
    if (r) pintarPuertos(r, document.querySelector(`[data-mr-equipo="${r.equipoId}"]`));
};
const cerrarCableCompleto = () => {
    cableCompleto.value = null;
    limpiarClasesPunta();
};
const conectarCableCompleto = async (body) => {
    if (conectando.value) return;
    conectando.value = true;
    const ok = await conectarYAvisar(body, 12000);
    conectando.value = false;
    if (ok) cerrarCableCompleto();
};
/** Entrada sin lugar guardado: marca en el borde izquierdo, en orden (solo en pantalla; se guarda al arrastrar). */
watch(
    () => routes.value.length,
    () =>
        routes.value.forEach((r, i) => {
            if (!Number(r.position_x) && !Number(r.position_y)) {
                r.position_x = 20;
                r.position_y = 20 + i * 40;
            }
        }),
    { immediate: true }
);

const aviso = ref(null);
let avisoTimer = null;
const mostrarAviso = (texto, tipo = "info", deshacer = null, ms = 5000, ver = null) => {
    clearTimeout(avisoTimer);
    aviso.value = { texto, tipo, deshacer, ver };
    avisoTimer = setTimeout(() => (aviso.value = null), ms);
};
const usarDeshacer = async () => {
    const accion = aviso.value?.deshacer;
    clearTimeout(avisoTimer);
    aviso.value = null;
    if (accion) await accion();
};
/** icon: success | error | warning | info (misma forma que el helper de avisos de la app). */
const avisoLienzo = (texto, icon = "info", ms = 5000) =>
    mostrarAviso(texto, { success: "exito", error: "error", warning: "aviso" }[icon] ?? "info", null, ms);

const cuarto = ref(null);
const pedirCuarto = ref(null);
/**
 * #3000 (decisión de Irving, 14-dic: «racks legibles sin límite»). El cuarto guardado conserva sus metros, su escala
 * (metros_por_px) y su holgura para el largo de los cables; el borde que se DIBUJA envuelve a todos los racks y no se
 * guarda. `cuartoGuardadoPx` es el tamaño guardado (el que dan los metros); null = el site aún no tiene cuarto.
 */
const cuartoGuardadoPx = ref(null);
const cuartoGuardado = computed(() => !!cuartoGuardadoPx.value);
const ponerCuarto = (c) => {
    cuarto.value = c;
    cuartoGuardadoPx.value = c ? { ancho_px: Number(c.ancho_px), alto_px: Number(c.alto_px) } : null;
};
/** #3000: margen alrededor de la fila (el mismo pasillo): deja lugar a las marcas de entrada pegadas al borde. */
const margenFila = () => Number(cfgDisposicion.value.pasillo_px) || 80;
/**
 * #3000: racks en una sola fila con la misma separación, en el orden que ya se veía (ordenDeFila; un rack nuevo va al
 * final). Solo en pantalla: no se guarda por sí solo.
 */
let ordenFila = [];
const acomodarEnFila = () => {
    ordenFila = ordenDeFila(racks.value.map((r) => ({ id: r.id, x: r.position_x, y: r.position_y })), ordenFila);
    const m = margenFila();
    const xs = filaDeRacks(ordenFila.length, { ancho: anchoRack.value, pasillo: m, min: m });
    const porId = new Map(racks.value.map((r) => [r.id, r]));
    ordenFila.forEach((id, i) => {
        const r = porId.get(id);
        r.position_x = xs[i];
        r.position_y = m;
    });
};
/** #3000: el borde del cuarto crece (o se ajusta) para contener la fila; sin cuarto guardado se dibuja igual, sin metros. */
const ajustarCuartoADibujo = () => {
    const t = cuartoDeFila(cajasDelLienzo().filter((c) => c.tipo === "rack"), { margen: margenFila() });
    if (!t) return;
    if (!cuarto.value) {
        cuarto.value = { ancho_px: t.ancho, alto_px: t.alto, metros_por_px: null, holgura_m: null, sin_guardar: true };
    } else if (cuarto.value.ancho_px !== t.ancho || cuarto.value.alto_px !== t.alto) {
        cuarto.value.ancho_px = t.ancho;
        cuarto.value.alto_px = t.alto;
    }
};
// #3000: si cambia el ancho de los racks o cuántos hay, se rehace la fila; si cambia su alto, el borde.
watch([anchoRack, () => racks.value.length], () => {
    acomodarEnFila();
    nextTick(() => {
        ajustarCuartoADibujo();
        redrawConnections(workspace);
    });
});
watch(
    () => racks.value.map((r) => capacidadDe(r, cfgDisposicion.value)).join(","),
    () => nextTick(ajustarCuartoADibujo)
);

const limitesCuarto = () =>
    cuarto.value ? { ancho: cuarto.value.ancho_px, alto: cuarto.value.alto_px } : null;

/** #1450: fuente única del lugar de la marca = M-S2 (mapared_site_entradas: lado y posición). */
const entradasM2 = ref([]);
const norm = (t) => String(t ?? "").trim().toLowerCase();
/** Entrada M-S2 de una troncal del lienzo: ligada por su cable (el cable lleva el nombre de la troncal). */
// #1983: una entrada tiene varios cables (tabla puente #1976); el campo viejo cable_id solo sabe de uno, así que se busca también por el puente.
const puenteEntradas = ref([]);
const troncalesOrg = ref([]);
const entradaM2De = (r) => {
    const n = norm(r.text_node ?? r.name);
    if (!n) return null;
    const vieja = entradasM2.value.find((e) => e.cable_id && norm(e.cable) === n);
    if (vieja) return vieja;
    for (const p of puenteEntradas.value) {
        const c = (p.cables ?? []).find((x) => norm(x.nombre) === n);
        const e = c && entradasM2.value.find((x) => x.id === p.id);
        if (e) return { ...e, cable_id: c.cable_id };
    }
    return null;
};
/** #1982: «conectado» de cada hilo sale de las asignaciones (la misma fuente que «asignados N/12»), no del campo viejo del hilo. */
const troncalesCascada = computed(() =>
    routes.value.map((r) => {
        // #2037: y de los organizadores (mapa viejo o mismo nombre), ligados a la troncal por su capa.
        const org = troncalesOrg.value.find((t) => t.capa_id && t.capa_id === r.fibers?.[0]?.fiber_id);
        return { ...r, fibers: marcarHilos(r.fibers, entradaM2De(r)?.tubos ?? [], org) };
    })
);
const lugarM2 = (e, r) => {
    const lim = limitesCuarto();
    if (!lim) return null;
    const c = cajaDe("entrada", r);
    const w = c?.ancho ?? 160;
    const h = c?.alto ?? 40;
    const borde = cfgDisposicion.value.min_px ?? 0;
    const m = marcaDeEntrada(e, lim);
    const x = Math.min(Math.max(m.x, borde), Math.max(borde, lim.ancho - w));
    const y = Math.min(Math.max(m.y, borde), Math.max(borde, lim.alto - h));
    return {
        x: e.lado === "derecha" ? Math.max(borde, lim.ancho - w) : e.lado === "izquierda" || !e.lado ? borde : x,
        y: e.lado === "abajo" ? Math.max(borde, lim.alto - h) : e.lado === "arriba" ? borde : y,
    };
};
/**
 * #1572: lado de la pared del que se dibuja la marca (solo se dibuja: lo guardado no cambia). Con registro M-S2
 * manda su lado; sin él, el de la pared a la que quedó pegada.
 */
const ladoMarca = (r) => {
    const lim = limitesCuarto();
    const e = entradaM2De(r);
    if (e?.lado) return e.lado;
    if (!lim) return "izquierda";
    const c = cajaDe("entrada", r);
    const borde = cfgDisposicion.value.min_px ?? 0;
    const x = Number(r.position_x) || 0;
    const y = Number(r.position_y) || 0;
    if (x >= lim.ancho - (c?.ancho ?? 160)) return "derecha";
    if (y >= lim.alto - (c?.alto ?? 40)) return "abajo";
    if (y <= borde && x > borde) return "arriba";
    return "izquierda";
};
/** #1572: las marcas de la izquierda/arriba salen del lienzo (coordenadas negativas): se deja un margen visible. */
const MARGEN_MARCA = 190;
const margenFuera = computed(() => {
    if (!cuarto.value) return { x: 0, y: 0 };
    const lados = routes.value.map(ladoMarca);
    return {
        x: lados.includes("izquierda") ? MARGEN_MARCA : 0,
        y: lados.includes("arriba") ? 60 : 0,
    };
});
/**
 * #1494: marcas SIN registro M-S2 → se dibujan pegadas al borde más cercano (mismo cálculo que #1452 al soltar),
 * solo en pantalla (no escribe en BD) y las del mismo lado se reparten a lo largo sin encimarse.
 */
const pegarSinRegistro = (lista) => {
    const lim = limitesCuarto();
    if (!lim || !lista.length) return false;
    const borde = cfgDisposicion.value.min_px ?? 0;
    const porLado = { izquierda: [], derecha: [], arriba: [], abajo: [] };
    lista.forEach((r) => {
        const c = cajaDe("entrada", r);
        const w = c?.ancho ?? 160;
        const h = c?.alto ?? 40;
        const x = Math.min(Math.max(Number(r.position_x) || 0, borde), Math.max(borde, lim.ancho - w));
        const y = Math.min(Math.max(Number(r.position_y) || 0, borde), Math.max(borde, lim.alto - h));
        const d = { izquierda: x - borde, derecha: lim.ancho - w - x, arriba: y - borde, abajo: lim.alto - h - y };
        const lado = Object.keys(d).sort((a, b) => d[a] - d[b])[0];
        porLado[lado].push({ r, w, h, x, y });
    });
    let cambio = false;
    const set = (r, x, y) => {
        if (r.position_x !== x || r.position_y !== y) {
            r.position_x = x;
            r.position_y = y;
            cambio = true;
        }
    };
    Object.entries(porLado).forEach(([lado, marcas]) => {
        const vertical = lado === "izquierda" || lado === "derecha";
        const eje = vertical ? "y" : "x";
        const tam = vertical ? "h" : "w";
        const max = vertical ? lim.alto : lim.ancho;
        marcas.sort((a, b) => a[eje] - b[eje]);
        let siguiente = borde;
        marcas.forEach((m) => {
            const pos = Math.min(Math.max(m[eje], siguiente), Math.max(borde, max - m[tam]));
            siguiente = pos + m[tam] + 4;
            const fijoX = lado === "izquierda" ? borde : lado === "derecha" ? Math.max(borde, lim.ancho - m.w) : pos;
            const fijoY = lado === "arriba" ? borde : lado === "abajo" ? Math.max(borde, lim.alto - m.h) : pos;
            set(m.r, fijoX, fijoY);
        });
    });
    return cambio;
};
const colocarMarcasM2 = async () => {
    await nextTick();
    let cambio = false;
    const sinRegistro = [];
    routes.value.forEach((r) => {
        const e = entradaM2De(r);
        const p = e ? lugarM2(e, r) : null;
        if (!e) sinRegistro.push(r);
        if (p && (r.position_x !== p.x || r.position_y !== p.y)) {
            r.position_x = p.x;
            r.position_y = p.y;
            cambio = true;
        }
    });
    if (pegarSinRegistro(sinRegistro)) cambio = true;
    if (cambio) {
        await nextTick();
        redrawConnections(workspace);
    }
};
watch([entradasM2, () => cuarto.value?.ancho_px, () => cuarto.value?.alto_px, () => routes.value.length], colocarMarcasM2);
/** Al soltar la marca: guarda lado y posición en M-S2 para que el panel «Entradas» y el lienzo coincidan. */
const guardarLugarM2 = async (item, lado) => {
    if (!lado) return null;
    const e = entradaM2De(item);
    const posicion = Math.round(lado === "izquierda" || lado === "derecha" ? item.position_y : item.position_x);
    if (!e) {
        // #1561: sin registro M-S2 → se crea su fila (el servidor resuelve el cable por el nombre de la troncal).
        const troncal = String(item.text_node ?? item.name ?? "").trim();
        const rc = await saveEntradaSite(props.object.id, { lado, posicion, troncal });
        if (!rc.ok) return { r: rc, previo: null, id: null };
        entradasM2.value = rc.data.entradas ?? entradasM2.value;
        if (!entradaM2De(item)) avisoLienzo("Se creó la entrada en el cuarto, pero no se encontró su cable; quedó sin cable.", "warning");
        return { r: rc, previo: null, id: null };
    }
    const r = await saveEntradaSite(props.object.id, { lado, posicion }, e.id);
    if (r.ok) entradasM2.value = r.data.entradas ?? entradasM2.value;
    return { r, previo: { lado: e.lado, posicion: e.posicion }, id: e.id };
};

const medidaCuarto = computed(() => {
    const c = cuarto.value;
    const g = cuartoGuardadoPx.value; // #3000: medida real (la guardada), no la del borde que envuelve la fila
    if (!c?.metros_por_px || !g) return "";
    const m = (px) => (px * c.metros_por_px).toFixed(1);
    return ` · ${m(g.ancho_px)} × ${m(g.alto_px)} m · holgura ${Number(c.holgura_m)} m`;
});

const claveDe = (tipo, item) => (tipo === "rack" ? `rack-${item.id}` : `entrada-${item.route_id}`);
const nombreDe = (tipo, item) =>
    tipo === "rack"
        ? `${item.name} - ${racks.value.indexOf(item) + 1}`
        : `Entrada ${item.current_input ?? ""}`.trim();
const elementoDe = (tipo, item) =>
    tipo === "rack"
        ? workspace.value?.querySelector(`[data-mr-caja="rack-${item.id}"]`)
        : document.getElementById(`polyline-${item.route_id}`);

const cajaDe = (tipo, item) => {
    const el = elementoDe(tipo, item);
    if (!el) return null;
    return {
        clave: claveDe(tipo, item),
        tipo,
        nombre: nombreDe(tipo, item),
        x: Number(item.position_x) || 0,
        y: Number(item.position_y) || 0,
        ancho: el.offsetWidth,
        alto: el.offsetHeight,
    };
};

const cajasDelLienzo = () =>
    [
        ...racks.value.map((r) => cajaDe("rack", r)),
        ...routes.value.map((e) => cajaDe("entrada", e)),
    ].filter(Boolean);

const regresar = ({ item, x0, y0 }) => {
    item.position_x = x0;
    item.position_y = y0;
    nextTick(() => redrawConnections(workspace));
};

const marcarRechazo = (clave) => {
    rechazada.value = clave;
    setTimeout(() => {
        if (rechazada.value === clave) rechazada.value = null;
    }, 2500);
};

const guardarLienzo = (movida, extra = {}) => {
    const cajas = cajasDelLienzo();
    const lado = (c) => ({ position_x: c.x, position_y: c.y, ancho_px: c.ancho, alto_px: c.alto });
    return saveDisposicion(props.object.id, {
        racks: cajas.filter((c) => c.tipo === "rack").map((c) => ({ id: Number(c.clave.slice(5)), ...lado(c) })),
        entradas: cajas.filter((c) => c.tipo === "entrada").map((c) => ({ id: Number(c.clave.slice(8)), ...lado(c) })),
        movidas: [movida],
        ...extra,
    });
};

const crearCuarto = async () => {
    const pedido = pedirCuarto.value;
    const racksEnLienzo = cajasDelLienzo().filter((c) => c.tipo === "rack");
    const ancho = Math.max(400, ...racksEnLienzo.map((c) => c.x + c.ancho + 100));
    const alto = Math.max(300, ...racksEnLienzo.map((c) => c.y + c.alto + 100));
    const r = await guardarLienzo("cuarto", {
        cuarto: { ancho_px: ancho, alto_px: alto, metros: pedido.metros, holgura_m: pedido.holgura ?? 1 },
    });
    if (!r.ok) {
        avisoLienzo(r.message, "error");
        return;
    }
    ponerCuarto(r.data.cuarto);
    pedirCuarto.value = null;
    nextTick(ajustarCuartoADibujo); // #3000
    avisoLienzo("Cuarto creado. Sus metros dan la escala del largo de los cables; el borde crece solo con los racks.", "success");
};

const soltarCuarto = async (ctx) => {
    const { item, x0, y0 } = ctx;
    const cfg = cfgDisposicion.value;
    item.ancho_px = ajustar(item.ancho_px, cfg.cuadricula_px, 100);
    item.alto_px = ajustar(item.alto_px, cfg.cuadricula_px, 100);
    if (item.ancho_px === x0 && item.alto_px === y0) return;
    // Si dejaría fuera a un rack, el cuarto se queda en el tamaño mínimo que los contiene a todos.
    const racksEnLienzo = cajasDelLienzo().filter((c) => c.tipo === "rack");
    item.ancho_px = Math.max(item.ancho_px, ...racksEnLienzo.map((c) => Math.ceil((c.x + c.ancho) / cfg.cuadricula_px) * cfg.cuadricula_px));
    item.alto_px = Math.max(item.alto_px, ...racksEnLienzo.map((c) => Math.ceil((c.y + c.alto) / cfg.cuadricula_px) * cfg.cuadricula_px));
    if (item.ancho_px === x0 && item.alto_px === y0) return;
    const r = await guardarLienzo("cuarto", { cuarto: { ancho_px: item.ancho_px, alto_px: item.alto_px } });
    if (!r.ok) {
        item.ancho_px = x0;
        item.alto_px = y0;
        marcarRechazo("cuarto");
        avisoLienzo(r.message, "error");
    }
};

const soltar = async (ctx) => {
    const { tipo, item, x0, y0 } = ctx;
    const cfg = cfgDisposicion.value;
    item.position_x = ajustar(item.position_x, cfg.cuadricula_px, cfg.min_px);
    item.position_y = ajustar(item.position_y, cfg.cuadricula_px, cfg.min_px);
    await nextTick();
    if (item.position_x === x0 && item.position_y === y0) {
        redrawConnections(workspace);
        return;
    }
    const clave = claveDe(tipo, item);
    // #1452: la marca de una entrada vive SOBRE el borde del cuarto: al soltarla se pega al lado más
    // cercano (izquierda/derecha/arriba/abajo) y se guarda esa posición (misma ruta de M-S2). Sin cuarto: borde izquierdo.
    if (tipo === "entrada") {
        const c = cajaDe("entrada", item);
        const lim = limitesCuarto();
        const w = c?.ancho ?? 0;
        const h = c?.alto ?? 0;
        const borde = cfg.min_px ?? 0;
        let ladoM2 = null;
        if (lim) {
            const x = Math.min(Math.max(item.position_x, borde), Math.max(borde, lim.ancho - w));
            const y = Math.min(Math.max(item.position_y, borde), Math.max(borde, lim.alto - h));
            const d = { izquierda: x - borde, derecha: lim.ancho - w - x, arriba: y - borde, abajo: lim.alto - h - y };
            const lado = Object.keys(d).sort((a, b) => d[a] - d[b])[0];
            ladoM2 = lado;
            item.position_x = lado === "izquierda" ? borde : lado === "derecha" ? Math.max(borde, lim.ancho - w) : x;
            item.position_y = lado === "arriba" ? borde : lado === "abajo" ? Math.max(borde, lim.alto - h) : y;
        } else {
            item.position_x = borde;
        }
        await nextTick();
        if (item.position_x === x0 && item.position_y === y0) {
            redrawConnections(workspace);
            return;
        }
        const re = await guardarLienzo(clave);
        if (!re.ok) {
            regresar(ctx);
            marcarRechazo(clave);
            avisoLienzo(re.message, "error");
            return;
        }
        // #1450: misma posición en M-S2 (lado y posición) para que el panel «Entradas» no difiera.
        const m2 = await guardarLugarM2(item, ladoM2);
        if (m2 && !m2.r.ok) avisoLienzo(m2.r.message, "error");
        redrawConnections(workspace);
        armarDeshacer(async () => {
            item.position_x = x0;
            item.position_y = y0;
            await nextTick();
            const r2 = await guardarLienzo(clave);
            if (!r2.ok) avisoLienzo(r2.message, "error");
            if (m2?.r.ok && m2.id) await saveEntradaSite(props.object.id, m2.previo, m2.id).then((r3) => r3.ok && (entradasM2.value = r3.data.entradas ?? entradasM2.value));
            redrawConnections(workspace);
        });
        return;
    }
    // Decisión de Irving (12-nov, tras probar): si choca no regresa a su lugar; se acomoda en el lugar
    // válido más cercano, pegado al límite (80 px entre racks). Sin aviso de «Deshacer».
    const lugar = resolverPosicion(cajasDelLienzo(), clave, {
        pasillo: cfg.pasillo_px,
        margen: cfg.margen_px,
        min: cfg.min_px,
        paso: cfg.cuadricula_px,
        cuarto: limitesCuarto(),
    });
    if (!lugar) {
        regresar(ctx);
        marcarRechazo(clave);
        avisoLienzo("Ahí no cabe y no hay un lugar libre cerca: acércalo a un espacio vacío.", "error");
        return;
    }
    item.position_x = lugar.x;
    item.position_y = lugar.y;
    await nextTick();
    const r = await guardarLienzo(clave);
    if (!r.ok) {
        regresar(ctx);
        marcarRechazo(clave);
        avisoLienzo(r.message, "error");
        return;
    }
    redrawConnections(workspace);
    armarDeshacer(async () => {
        item.position_x = x0;
        item.position_y = y0;
        await nextTick();
        const r2 = await guardarLienzo(clave);
        if (!r2.ok) avisoLienzo(r2.message, "error");
        redrawConnections(workspace);
    });
};


// Mientras se arrastra, las líneas se ocultan y se redibujan UNA vez al soltar: redibujar las ~500
// del site en cada movimiento del puntero (cada una mide sus puertos en pantalla) volvía el
// arrastre lentísimo.
const { iniciar: iniciarArrastre, arrastrando: arrastrandoLienzo } = useArrastre({
    umbral: 5,
    escala: () => zoom.value,
    scrollDe: () => contenedorConScroll(workspace.value),
    alMover: ({ dx, dy, contexto }) => {
        if (contexto.tipo === "equipo") {
            arrastrarEquipo(contexto, dx, dy);
            redibujarCaja(workspace, `rack-${contexto.rack.id}`);
            return;
        }
        if (contexto.tipo === "cuarto") {
            contexto.item.ancho_px = Math.max(100, contexto.x0 + dx);
            contexto.item.alto_px = Math.max(100, contexto.y0 + dy);
            return;
        }
        const min = cfgDisposicion.value.min_px;
        contexto.item.position_x = Math.max(min, contexto.x0 + dx);
        contexto.item.position_y = Math.max(min, contexto.y0 + dy);
        // #1596: las líneas de esa caja (y las que llegan a ella) la siguen, una vez por cuadro.
        redibujarCaja(workspace, claveDe(contexto.tipo, contexto.item));
    },
    alSoltar: ({ dx, dy, contexto }) =>
        contexto.tipo === "equipo"
            ? soltarEquipo(contexto, dx, dy)
            : contexto.tipo === "cuarto"
            ? soltarCuarto(contexto)
            : soltar(contexto),
    alCancelar: ({ contexto }) => {
        if (contexto.tipo === "equipo") {
            terminarArrastreEquipo();
            return;
        }
        if (contexto.tipo === "cuarto") {
            contexto.item.ancho_px = contexto.x0;
            contexto.item.alto_px = contexto.y0;
            return;
        }
        regresar(contexto);
    },
});

// ── #1431: barra de zoom y minimapa ─────────────────────────────────────────────────────────────
// M-S7 F1 (#1570): zoom 25–800 %, rueda centrada en el cursor, pan con fondo/botón medio y memoria por site (sesión).
// #3000: desde 10 %, para que al abrir quepan completos varios racks altos (42U miden ~2400 px de alto).
const ZOOM_MIN = 0.1;
const ZOOM_MAX = 8;
// M-S7 F2 (#1571): bajo este zoom se ocultan números de puerto y lámparas (solo CSS, el DOM no cambia).
const ZOOM_DETALLE = 0.6;
const vistasPorSite = (globalThis.__mrVistasSite ??= {});
const zoom = ref(vistasPorSite[props.object?.id]?.zoom ?? 1);
const zoomCaja = ref(null);
watch(zoom, (z) => {
    escalaLienzo.value = z;
    // #1596: las líneas viven dentro del lienzo escalado y sus extremos ya están en coordenadas del lienzo
    // (divididas entre el zoom): al hacer zoom se escalan con él y no hace falta recalcularlas.
});
const limitarZoom = (z) => Math.min(ZOOM_MAX, Math.max(ZOOM_MIN, Math.round(z * 1000) / 1000));
// #1984: pan propio (variables CSS --mr-pan-x/y sobre la caja del lienzo): sin topes y sin re-render de Vue al arrastrar.
let pan = { x: 0, y: 0 };
// #2501: las hormigas (stroke-dashoffset) repintan el SVG en cada cuadro; se pausan mientras se mueve o se acerca la
// vista (clase puesta por DOM, sin reactividad) y siguen al soltar. Reversa: quitar la regla .mr-paneando del <style>.
let finPaneo = null;
const marcarPaneo = (ms = 0) => {
    workspace.value?.classList.add("mr-paneando");
    clearTimeout(finPaneo);
    if (ms) finPaneo = setTimeout(() => workspace.value?.classList.remove("mr-paneando"), ms);
};
const quitarPaneo = () => { clearTimeout(finPaneo); workspace.value?.classList.remove("mr-paneando"); };
onBeforeUnmount(() => clearTimeout(finPaneo));
const aplicarPan = (p) => {
    pan = p;
    // #2166: las variables no se heredan (@property, abajo): se ponen en los dos elementos que las usan y así
    // mover la vista no recalcula el estilo de todo el lienzo.
    for (const el of [zoomCaja.value, workspace.value]) {
        el?.style.setProperty("--mr-pan-x", `${p.x}px`);
        el?.style.setProperty("--mr-pan-y", `${p.y}px`);
    }
    pedirVista();
};
const vistaPantalla = () => {
    const sc = contenedorConScroll(workspace.value);
    const sr = !sc || sc === document.scrollingElement ? { left: 0, top: 0, width: window.innerWidth, height: window.innerHeight } : sc.getBoundingClientRect();
    // #2020: el encabezado, las pestañas y la barra del diálogo tapan la parte de arriba del lienzo: la vista empieza debajo de ellos.
    const cab = workspace.value?.closest?.(".q-layout")?.querySelector?.(".q-header");
    return panLienzo.recortarBajo({ left: sr.left, top: sr.top, w: sr.width, h: sr.height }, cab ? cab.getBoundingClientRect().bottom : 0);
};
/** Aplica un zoom nuevo dejando fijo bajo (cx, cy) —coordenadas de pantalla— el mismo punto del lienzo. */
const zoomEn = (nuevo, cx = null, cy = null) => {
    nuevo = limitarZoom(nuevo);
    if (!workspace.value || nuevo === zoom.value) return;
    const v = vistaPantalla();
    if (cx === null) { cx = v.left + v.w / 2; cy = v.top + v.h / 2; }
    aplicarPan(panLienzo.zoomEn(pan, workspace.value.getBoundingClientRect(), zoom.value, nuevo, cx, cy));
    zoom.value = nuevo;
};
const cambiarZoom = (d) => zoomEn(zoom.value * (1 + d));
const ajustarAPantalla = () => {
    if (!workspace.value || !cuarto.value) return;
    const r = panLienzo.encuadrar({
        vista: vistaPantalla(),
        base: panLienzo.baseDe(workspace.value.getBoundingClientRect(), pan),
        contenido: { ancho: lienzoAncho(), alto: lienzoAlto() },
        zMin: ZOOM_MIN,
        zMax: ZOOM_MAX,
    });
    zoom.value = r.zoom;
    aplicarPan(r.pan);
};
// Rueda sin Ctrl sobre el lienzo: eventos agrupados por fotograma (rAF).
let rueda = null;
const alRueda = (e) => {
    if (e.ctrlKey || tabDevice.value !== "marker-config") return;
    e.preventDefault();
    // #2600: la marca va en cada evento y no dentro del cuadro: la bandeja de llegada escucha la rueda antes (captura)
    // y medía todos los puertos sin ella; con cuadros de >200 ms la marca además caducaba a mitad del gesto.
    marcarPaneo(250);
    if (!rueda) {
        rueda = { delta: 0, x: e.clientX, y: e.clientY };
        requestAnimationFrame(() => {
            const { delta, x, y } = rueda;
            rueda = null;
            zoomEn(zoom.value * Math.exp(-delta * 0.0015), x, y);
        });
    }
    rueda.delta += e.deltaMode === 1 ? e.deltaY * 16 : e.deltaY;
    rueda.x = e.clientX;
    rueda.y = e.clientY;
};
// Pan: fondo vacío con botón izquierdo, o botón medio donde sea.
const esFondo = (t) => t === zoomCaja.value || t === workspace.value || t?.classList?.contains("mr-cuarto") || t?.tagName === "svg";
// #2597: el botón medio se toma en captura; varios hijos (placas, cabeceras, paneles) cortan pointerdown con .stop
// y en Atrás el pan nunca arrancaba: sin mr-paneando, BandejaLlegada volvía a medir con elementsFromPoint cada cuadro.
const iniciarPanMedio = (e) => { if (e.button === 1) arrancarPan(e); };
const iniciarPan = (e) => { if (e.button === 0 && esFondo(e.target)) arrancarPan(e); };
const arrancarPan = (e) => {
    e.preventDefault();
    let x = e.clientX, y = e.clientY;
    marcarPaneo();
    const mover = (m) => {
        aplicarPan(panLienzo.mover(pan, m.clientX - x, m.clientY - y));
        x = m.clientX;
        y = m.clientY;
    };
    const soltar = () => {
        window.removeEventListener("pointermove", mover);
        window.removeEventListener("pointerup", soltar);
        window.removeEventListener("pointercancel", soltar);
        quitarPaneo();
        document.body.style.cursor = "";
    };
    document.body.style.cursor = "grabbing";
    window.addEventListener("pointermove", mover);
    window.addEventListener("pointerup", soltar);
    window.addEventListener("pointercancel", soltar);
};
const guardarVista = () => {
    const id = props.object?.id;
    if (id == null || !cuarto.value) return;
    vistasPorSite[id] = { zoom: zoom.value, pan: { ...pan } };
};
let vistaRestaurada = false;
watch(cuarto, (c) => {
    if (!c || vistaRestaurada) return;
    vistaRestaurada = true;
    const v = vistasPorSite[props.object?.id];
    if (!v) return;
    zoom.value = v.zoom;
    if (v.pan) nextTick(() => aplicarPan({ ...v.pan }));
});
watch(() => props.show, (v) => { if (!v) guardarVista(); else vistaRestaurada = false; });
onBeforeUnmount(() => {
    guardarVista();
});
onBeforeUnmount(() => (escalaLienzo.value = 1));

const MM_ANCHO = 180; // px del minimapa; el alto sale de la proporción del cuarto
const lienzoAncho = () => cuarto.value?.ancho_px ?? 2000;
const lienzoAlto = () => cuarto.value?.alto_px ?? 1200;
const kMinimapa = computed(() => MM_ANCHO / Math.max(lienzoAncho(), 1));
const cajasMinimapa = computed(() => {
    const k = kMinimapa.value;
    const cajas = racks.value.map((r) => ({
        k: `r${r.id}`,
        x: (xRack(r) || 0) * k,
        y: (Number(r.position_y) || 0) * k,
        w: Math.max(4, 120 * k),
        h: Math.max(4, 200 * k),
    }));
    routes.value.forEach((r) =>
        cajas.push({
            k: `e${r.route_id ?? r.id}`,
            x: (Number(r.position_x) || 0) * k,
            y: (Number(r.position_y) || 0) * k,
            w: Math.max(4, 80 * k),
            h: Math.max(4, 80 * k),
        })
    );
    return cajas;
});
const vista = ref({ x: 0, y: 0, w: 0, h: 0 });
const medirVista = () => {
    const sc = contenedorConScroll(workspace.value);
    if (!sc || !workspace.value) return;
    const k = kMinimapa.value / zoom.value;
    const r = workspace.value.getBoundingClientRect();
    const v = sc === document.scrollingElement ? { left: 0, top: 0, w: window.innerWidth, h: window.innerHeight } : { ...sc.getBoundingClientRect().toJSON(), w: sc.clientWidth, h: sc.clientHeight };
    vista.value = {
        x: Math.max(0, v.left - r.left) * k,
        y: Math.max(0, v.top - r.top) * k,
        w: v.w * k,
        h: v.h * k,
    };
};
// #2166: medir obliga al navegador a recalcular estilos; se mide una sola vez por cuadro.
let cuadroVista = null;
const pedirVista = () => {
    cuadroVista ??= requestAnimationFrame(() => {
        cuadroVista = null;
        medirVista();
    });
};
onBeforeUnmount(() => cuadroVista !== null && cancelAnimationFrame(cuadroVista));
const vistaMinimapa = computed(() => ({
    left: `${vista.value.x}px`, top: `${vista.value.y}px`,
    width: `${Math.min(vista.value.w, MM_ANCHO)}px`, height: `${vista.value.h}px`,
}));
const irDesdeMinimapa = (e) => {
    if (!workspace.value) return;
    const b = e.currentTarget.getBoundingClientRect();
    const lx = (e.clientX - b.left) / kMinimapa.value; // coordenadas del lienzo
    const ly = (e.clientY - b.top) / kMinimapa.value;
    aplicarPan(panLienzo.centrarEn(pan, workspace.value.getBoundingClientRect(), zoom.value, lx, ly, vistaPantalla()));
};
let escuchaVista = null;
onMounted(() => {
    escuchaVista = () => pedirVista();
    window.addEventListener("scroll", escuchaVista, true);
    window.addEventListener("resize", escuchaVista);
    nextTick(pedirVista);
});
onBeforeUnmount(() => {
    window.removeEventListener("scroll", escuchaVista, true);
    window.removeEventListener("resize", escuchaVista);
});
watch([zoom, cuarto], () => nextTick(pedirVista));

/** Solo con permiso y solo desde el encabezado (useArrastre ya ignora sus botones). */
const moverDesde = (e, tipo, item) => {
    // #3000: los racks van en fila, en el orden de la lista: ya no se arrastran.
    if (!props.hasEdit || tipo === "rack") return;
    const encabezado = tipo === "rack" ? ".map-splitter-header" : ".map-device-header";
    if (!e.target?.closest?.(encabezado)) return;
    iniciarArrastre(e, {
        tipo,
        item,
        x0: Number(item.position_x) || 0,
        y0: Number(item.position_y) || 0,
    });
};
</script>

<style>
/* #1471 — puerto que no vale como destino del latiguillo en curso. */
.mr-destino-invalido {
    opacity: 0.35;
}
/* #1596 — destino válido mientras hay un origen elegido (solo el origen parpadea). */
.mr-destino-valido {
    outline: 2px dashed var(--mn-principal);
    outline-offset: 1px;
}
/* #1331 — franja del canal bajo cada fila de puertos (Fase C la usa para las líneas). El ancho
   sale de config('mapared.disposicion.canal_px'); la variable solo existe en el lienzo del site,
   en las demás pantallas mide 0. Suma a la altura dibujada del equipo, nunca a sus U. */
.mr-fila-puertos {
    margin-bottom: var(--mr-canal, 0px);
}
/* Mientras se edita la disposición los equipos están plegados: las líneas no tienen a dónde
   llegar, así que se ocultan y se redibujan al salir (SvgConnections tiene varias raíces y un
   v-show sobre el componente no aplica). */
.mr-elastica {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    pointer-events: none;
    z-index: 20;
    overflow: visible;
}
/* #1613: la capa de líneas mide el ancho VISIBLE del área (100/zoom %), pero los racks pueden quedar más allá;
   con overflow hidden (lo normal de un <svg>) las líneas que pasaban de ese ancho no se pintaban al 100 %. */
.map-workspace-container > .map-connections-overlay {
    overflow: visible;
}
.mr-elastica line {
    stroke: var(--q-primary, #1976d2);
    stroke-width: 3;
    stroke-dasharray: 8 5;
    stroke-linecap: round;
}
/* #2161: soltar un cable de entrada sobre un organizador de frente no está permitido. */
body.mr-punta-prohibida,
body.mr-punta-prohibida * { cursor: not-allowed !important; }
/* #1596: las líneas ya no se ocultan al arrastrar: siguen a su rack (solo se recalculan las de esa caja). */
body.mr-arrastrando,
body.mr-arrastrando * {
    cursor: move !important;
    user-select: none !important;
}
/* #1433 — entrada como marca con etiqueta sobre el borde del site: solo el encabezado; tubos e hilos
   siguen en el DOM (mismos element_id) sin altura, así las líneas de conexión anclan en la marca. */
/* #1560: las marcas de entrada van siempre por encima de los racks (que van después en el DOM). */
.mr-entrada > .map-device {
    z-index: 30 !important;
}
/* #1572: la marca se dibuja del lado de afuera de su pared (solo visual; la posición guardada no cambia). */
.mr-fuera-izquierda > .map-device { transform: translateX(-100%); }
.mr-fuera-derecha > .map-device { transform: translateX(100%); }
.mr-fuera-arriba > .map-device { transform: translateY(-100%); }
.mr-fuera-abajo > .map-device { transform: translateY(100%); }
.mr-marca > .map-device {
    width: auto !important;
    min-width: 0 !important;
    padding: 0 !important;
}
.mr-marca > .map-device > .q-item:not(.map-device-header) {
    height: 0 !important;
    min-height: 0 !important;
    padding: 0 !important;
    overflow: hidden;
    visibility: hidden;
}
.mr-marca > .map-device > .map-device-header .q-item__section--avatar {
    display: none;
}
.mr-marca > .map-device > .map-device-header {
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
}
/* #1332 — lo que se puede mover se agarra del encabezado con el cursor de 4 flechas. */
.mr-movible > .map-splitter-header,
.mr-movible .map-device-header {
    cursor: move;
    touch-action: none;
}
.mr-movible > .map-splitter-header .q-btn,
.mr-movible .map-device-header .q-btn {
    cursor: pointer;
}
.map-device.mr-rechazado,
.mr-rechazado > .map-device {
    outline: 3px solid #c10015 !important;
    outline-offset: 2px;
}
/* #1331/#1595 — equipos del rack: se arrastran desde su cabecera compacta (dentro de su altura en U). */
.mr-equipo {
    position: relative;
}
.mr-equipo__uu { position: absolute; right: 2px; bottom: 2px; z-index: 3; display: flex; gap: 2px; opacity: 0; transition: opacity 0.12s; }
.mr-equipo:hover .mr-equipo__uu, .mr-equipo--sel .mr-equipo__uu, .mr-equipo__uu:focus-within { opacity: 1; }
.mr-equipo__uu button { width: 18px; height: 16px; padding: 0; border: 0; border-radius: 2px; background: #1e88e5; color: #fff; font-size: 9px; line-height: 16px; cursor: pointer; }
.mr-equipo__uu button:hover { background: #1565c0; }
.mr-movible-equipo .mr-placa-equipo__barra,
.mr-movible-equipo .map-device-header {
    cursor: move;
    touch-action: none;
}
.mr-movible-equipo .mr-placa-equipo__barra .q-btn,
.mr-movible-equipo .map-device-header .q-btn {
    cursor: pointer;
}
/* #2182: mientras se arrastra, el rack de origen queda encima para que el equipo no se esconda al cruzar. */
.map-device.mr-bastidor--origen {
    z-index: 20;
    overflow: visible;
}
.mr-destino {
    position: absolute;
    z-index: 30;
    pointer-events: none;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 2px dashed #1e88e5;
    border-radius: 3px;
    background: rgba(30, 136, 229, 0.22);
}
.mr-destino span {
    background: #1e88e5;
    color: #fff;
    font-size: 11px;
    line-height: 16px;
    padding: 0 8px;
    border-radius: 8px;
    white-space: nowrap;
}
.mr-destino--no {
    border-color: #e53935;
    background: rgba(229, 57, 53, 0.18);
}
.mr-destino--no span {
    background: #c62828;
}
.mr-equipo--moviendo {
    z-index: 5;
    pointer-events: none;
    opacity: 0.6;
    box-shadow: 0 6px 18px rgba(0, 0, 0, 0.25);
}
.mr-capacidad {
    font-size: 11px;
    padding: 1px 8px;
    border-radius: 10px;
    background: rgba(255, 255, 255, 0.18);
    color: #ffffff;
}
.mr-capacidad--editable {
    cursor: pointer;
}
/* #1332 — aviso del lienzo con «Deshacer», encima del diálogo. */
.mr-aviso {
    position: fixed;
    left: 50%;
    bottom: 28px;
    transform: translateX(-50%);
    z-index: 7000;
    display: flex;
    align-items: center;
    gap: 12px;
    max-width: 90vw;
    padding: 8px 16px;
    border-radius: 8px;
    color: #ffffff;
    font-size: 14px;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.25);
}
.mr-aviso--exito { background: #2e7d32; }
.mr-aviso--error { background: #c10015; }
.mr-aviso--aviso { background: #f2a100; color: #1b1b1b; }
.mr-aviso--info { background: #455a64; }
/* #1332 — cuarto del site: marco desde la esquina del lienzo; no estorba los clics salvo su asa. */
.mr-cuarto {
    position: absolute;
    left: 0;
    top: 0;
    border: calc(2px * var(--mr-inv, 1)) dashed #90a4ae;
    border-radius: 4px;
    pointer-events: none;
    z-index: 0;
}
.mr-cuarto.mr-rechazado-cuarto {
    border-color: #c10015;
}
.mr-cuarto__etiqueta {
    position: absolute;
    right: calc(8px * var(--mr-inv, 1));
    bottom: calc(4px * var(--mr-inv, 1));
    font-size: calc(11px * var(--mr-inv, 1));
    color: #607d8b;
}
.q-field.row,
.q-field__control.row {
    margin-left: 0px !important;
    margin-right: 0px !important;
    --bs-gutter-x: 0px !important;
}
.q-item__section.column {
    width: auto !important;
}
.q-item__section.column {
    min-width: 10px !important;
}

/* M-S7 Tanda 1 — cabecera, barra, paneles */
.mr-cabecera { background: #fff; color: #1b1b1b; }
.mr-cabecera__titulo { background: #3a76d0; color: #fff; }
.mr-pestanas { background: #fff; border-bottom: 1px solid #e3e3ea; }
.mr-pestanas .q-tab { width: auto !important; flex: 0 0 auto; }
.mr-pestanas .q-tab--active .q-tab__indicator { background: var(--mn-principal); }
.mr-herramientas { background: #fff; color: #1b1b1b; min-height: 48px; border-bottom: 1px solid #e3e3ea; }
.mr-btn34 { width: 34px; height: 34px; min-height: 34px; padding: 0 !important; flex: 0 0 34px !important; }
/* #1993: contadores como insignia en la esquina (no franja encimada); barra y conmutador siguen el tema oscuro */
.mr-btn34 { position: relative; overflow: visible !important; }
.mr-btn34 .q-btn__content { overflow: visible !important; }
.mr-btn34 .q-badge--floating { position: absolute !important; top: -7px !important; right: -9px !important; left: auto !important; bottom: auto !important; transform: none !important; width: auto !important; height: auto !important; min-height: 0 !important; padding: 1px 4px !important; font-size: 9px; line-height: 12px; white-space: nowrap; z-index: 3; border-radius: 8px; max-width: none !important; overflow: visible !important; box-sizing: content-box; }
[data-layout-mode="dark"] .mr-cabecera,
[data-layout-mode="dark"] .mr-herramientas,
[data-layout-mode="dark"] .mr-pestanas { background: var(--bg-surface); color: var(--text-primary); border-color: var(--border-default); }
[data-layout-mode="dark"] .mr-herramientas .q-btn-toggle .q-btn:not(.bg-primary) { background: var(--bg-hover); color: var(--text-primary); }
/* #2635: la pestaña Evidencias se monta sobre el q-layout bg-white; en oscuro su q-page toma el fondo del tema */
[data-layout-mode="dark"] .q-page:has(> .mr-evid) { background: var(--bg-surface); }
.mr-grupo { display: inline-flex; align-items: center; gap: 4px; flex-wrap: nowrap; }
/* #2221: ancla sin alto bajo el renglón del equipo; su rack queda encima de lo demás. */
.mr-desplegado { position: relative; height: 0; z-index: 2; }
.map-device.mr-bastidor--desplegado { z-index: 40; overflow: visible; }
.mr-buscador { width: 220px; }
.mr-arbol__rack { font-weight: 600; padding: 4px 6px; font-size: 13px; }
.mr-arbol__equipo { display: flex; align-items: center; gap: 6px; padding: 3px 6px 3px 14px; font-size: 12px; cursor: pointer; border-radius: 4px; }
.mr-arbol__equipo > .ellipsis { min-width: 0; flex: 0 1 auto; }
.mr-arbol__equipo:hover { background: var(--mn-50); }
.mr-arbol__equipo--sel { background: var(--mn-100); }
[data-layout-mode="dark"] .mr-arbol__equipo:hover { background: var(--bg-hover); }
[data-layout-mode="dark"] .mr-arbol__equipo--sel { background: var(--bg-hover); outline: 1px solid var(--border-default); }
.mr-ojo { border: 1px solid #c9c9d6; background: #fff; color: #444; border-radius: 10px; padding: 0 8px; font-size: 11px; cursor: pointer; flex-shrink: 0; }
.mr-ojo--on { background: var(--mn-principal); border-color: var(--mn-principal); color: #fff; }
/* M-S7 Tanda 2 (#1415): bastidor oscuro con regla de U y estados hover/selección */
.mr-bastidor { background: #20242f; border: 2px solid #11141b; }
.mr-bastidor .map-splitter-header { background: #2b3040; color: #e6e9f2; }
/* #1595: 6 px de poste + 6 px de relleno por lado = MARCO_RACK (24) de helper/placaRack.js. */
.mr-bastidor__cuerpo { background: #20242f; padding: 0 6px; border-left: 6px solid #3a4054; border-right: 6px solid #3a4054; box-sizing: border-box; }
.mr-bastidor--atras .mr-bastidor__cuerpo { border-left-color: #4a3f3a; border-right-color: #4a3f3a; }
.mr-bastidor .mr-equipo { border-radius: 2px; transition: box-shadow 0.12s; }
.mr-bastidor .mr-equipo:hover { box-shadow: 0 0 0 2px var(--mn-principal); }
.mr-bastidor__pie { background: #11141b; color: #8791ad; font-size: 11px; text-align: center; padding: 2px 6px; }
/* #1595: franja de U libres (colapsada) y su rejilla compacta (≈20 px por U) al expandirla. */
.mr-libres { cursor: pointer; color: #8791ad; font-size: 11px; user-select: none; }
.mr-libres__franja { display: flex; align-items: center; gap: 4px; height: 16px; padding: 0 6px; border: 1px dashed #3f465c; border-radius: 2px; margin: 1px 0; }
.mr-libres:hover .mr-libres__franja { border-color: var(--mn-principal); color: #c5cbe0; }
.mr-libres__u { display: flex; align-items: center; gap: 8px; box-sizing: border-box; height: var(--mr-alto-u, 20px); padding: 0 6px; margin: 1px 0; font-family: monospace; font-size: 10px; color: #5f6782; border: 1px dashed #3f465c; border-radius: 2px; }
.mr-libres__num { min-width: 26px; color: #8791ad; }
.mr-libres__txt { flex: 1 1 auto; }
/* #2183: unidades libres marcadas: rayado gris sutil con borde punteado (el bastidor es oscuro en ambos temas). */
.mr-marcada { display: flex; align-items: center; justify-content: center; width: 100%; box-sizing: border-box; padding: 0 6px; border: 1px dashed #7b849c; border-radius: 2px; background: repeating-linear-gradient(45deg, rgba(148, 157, 180, 0.2) 0 6px, transparent 6px 12px); color: #c5cbe0; font-size: 11px; line-height: 14px; overflow: hidden; user-select: none; }
.mr-marcada span { background: #20242f; padding: 0 8px; border-radius: 8px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
.mr-marcada--editable { cursor: pointer; }
.mr-marcada--editable:hover, .mr-marcada--editable:focus-visible { border-color: #1e88e5; color: #fff; outline: none; }
.mr-libres__marcar { background: transparent; border: 0; padding: 0 4px; font-size: 11px; line-height: 14px; color: #64b5f6; cursor: pointer; }
.mr-libres__marcar:hover { text-decoration: underline; }
.mr-bastidor__detalle { display: flex; align-items: center; gap: 4px; background: #fff8e1; color: #3e2a00; font-size: 12px; padding: 2px 6px; border-top: 2px solid #ffb300; }
.mr-bastidor__detalle span { flex: 1 1 auto; min-width: 0; }
.mr-zonas-tabla { border-collapse: collapse; width: 100%; font-size: 12px; }
.mr-zonas-tabla th, .mr-zonas-tabla td { padding: 2px 6px; border-bottom: 1px solid #e3e3ea; text-align: left; white-space: nowrap; }
.mr-equipo--sel { outline: 2px solid var(--mn-principal); outline-offset: 1px; }
/* #2166: sin herencia, cambiarlas solo recalcula el elemento que las lleva, no sus miles de descendientes. */
@property --mr-pan-x { syntax: "<length>"; inherits: false; initial-value: 0px; }
@property --mr-pan-y { syntax: "<length>"; inherits: false; initial-value: 0px; }
@property --mr-mx { syntax: "<length>"; inherits: false; initial-value: 0px; }
@property --mr-my { syntax: "<length>"; inherits: false; initial-value: 0px; }
@property --mr-paso { syntax: "<length>"; inherits: false; initial-value: 20px; }
.mr-zoom-caja { position: relative; width: 100%; background-color: #f1f2f6; background-image: radial-gradient(#c9ccd8 1px, transparent 1px); background-size: var(--mr-paso, 20px) var(--mr-paso, 20px); background-position: calc(var(--mr-mx, 0px) + var(--mr-pan-x, 0px)) calc(var(--mr-my, 0px) + var(--mr-pan-y, 0px)); }
[data-layout-mode="dark"] .mr-zoom-caja { background-color: var(--bg-base, #14161c); background-image: radial-gradient(#3a3f4f 1px, transparent 1px); }
/* #1571 — nivel de detalle: alejado, sin números de puerto ni lámparas (más fluido). */
.mr-paneando .mr-cable__hormigas,
.mr-paneando .mr-bll-lineas__hormigas { animation-play-state: paused; }
.mr-detalle-bajo .mr-placa text,
.mr-detalle-bajo .mr-placa circle:not(.mr-puerto__lampara-svg--on),
.mr-detalle-bajo .mr-puerto__num,
.mr-detalle-bajo .mr-puerto__zona,
.mr-detalle-bajo .mr-puerto__lampara:not(.mr-puerto__lampara--on),
.mr-detalle-bajo .mr-puertos-svg text { display: none; }
.mr-zoom-fijo { position: sticky; bottom: 0; height: 0; z-index: 6; pointer-events: none; }
.mr-zoom-fijo > * { pointer-events: auto; }
/* #1502: la esquina inferior izquierda se reserva con margen amplio (como el minimapa en #1495) para que zoom y
   leyenda no tapen las marcas de entrada del borde izquierdo (#1494) ni sus etiquetas. */
.mr-zoom-izq { position: absolute; left: 110px; bottom: 28px; display: flex; flex-direction: column; gap: 6px; align-items: flex-start; }
.mr-zoom-barra { display: flex; align-items: center; background: rgba(255,255,255,.95); border: 1px solid #d0d3e0; border-radius: 16px; padding: 0 4px; }
.mr-zoom-pct { min-width: 48px; }
.mr-minimapa { position: absolute; right: 12px; bottom: 12px; width: 180px; height: 110px; overflow: hidden; background: rgba(255,255,255,.95); border: 1px solid #b8bccf; border-radius: 6px; cursor: pointer; }
.mr-minimapa__caja { position: absolute; background: var(--mn-principal); opacity: .55; border-radius: 1px; }
.mr-minimapa__vista { position: absolute; border: 2px solid #e53935; background: rgba(229,57,53,.08); box-sizing: border-box; }
.mr-leyenda-lienzo { position: relative; padding: 4px 10px; background: rgba(255,255,255,.92); border: 1px solid #d0d3e0; border-radius: 14px; font-size: 12px; pointer-events: none; }
.mr-leyenda__c { display: inline-block; width: 12px; height: 12px; border: 3px solid; border-radius: 2px; vertical-align: middle; }
/* #1799 — modo oscuro: minimapa y leyenda/zoom del lienzo del site. */
[data-layout-mode="dark"] .mr-minimapa { background: var(--bg-surface); border-color: var(--border-default); }
[data-layout-mode="dark"] .mr-minimapa__caja { background: var(--mn-300); opacity: .7; }
[data-layout-mode="dark"] .mr-minimapa__vista { border-color: #ff6b66; background: rgba(255,107,102,.15); }
[data-layout-mode="dark"] .mr-leyenda-lienzo,
[data-layout-mode="dark"] .mr-zoom-barra { background: var(--bg-surface); border-color: var(--border-default); color: var(--text-primary); }
[data-layout-mode="dark"] .mr-zoom-barra .q-btn,
[data-layout-mode="dark"] .mr-zoom-pct { color: var(--text-primary); }
/* #1419 — Bootstrap 5 `.row > *` (width:100%, flex-shrink:0, padding/margin-top) estira los hijos de los
   q-toolbar (que traen la clase .row) y empuja botones y buscador fuera de vista; se neutraliza aquí. */
.mr-cabecera .q-toolbar.row > *,
.mr-cabecera .q-tabs.row > * {
    width: auto;
    max-width: none;
    padding-left: 0;
    padding-right: 0;
    margin-top: 0;
    flex-shrink: 1;
}
.mr-cabecera .q-toolbar > .q-btn,
.mr-cabecera .q-toolbar > .q-btn-group,
.mr-cabecera .q-toolbar > .q-field { flex-shrink: 0; }
.mr-cabecera .q-toolbar > .q-btn { padding: 0 8px; }
.mr-cabecera .q-toolbar > .q-toolbar__title { flex: 1 1 auto; min-width: 0; padding: 0 12px; }
.mr-cabecera .q-toolbar > .q-btn.q-btn--round { padding: 0; }
.mr-herramientas { flex-wrap: wrap; gap: 6px 8px; padding-top: 6px; padding-bottom: 6px; height: auto; }
.map-workspace-container { background: transparent; }
.mr-cuarto { background: transparent; }
/* #2050 — carga de la estructura del lienzo */
.mr-cargando-lienzo {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    padding: 48px 16px;
    color: var(--mn-principal-texto);
}
/* #2050/#2065 — «Ver conexiones»: misma altura e icono que la barra compacta, con la etiqueta completa */
.mr-btn-ver {
    min-width: 210px; /* cabe «Cargando conexiones…» y el botón no cambia de ancho */
    height: 34px;
    min-height: 34px;
    padding: 0 10px !important;
    flex: 0 0 auto !important;
    white-space: nowrap;
}
.mr-btn-ver .q-icon { font-size: 18px; }
/* Bootstrap 5 `.row > *` estira (width:100% y relleno) el icono y el texto dentro de `.q-btn__content.row` */
.mr-cabecera .mr-btn-ver .row > *,
.mr-cabecera .mr-btn-rutas .q-btn__content.row > * { width: auto; max-width: none; padding-left: 0; padding-right: 0; margin-top: 0; }
.mr-btn-ver .q-btn__content { flex-wrap: nowrap; }
/* #2065 — rutas encendidas: fondo claro en ambos temas para que el contorno oscuro del icono se vea */
.mr-btn-rutas { background: #eef0f3 !important; border: 1px solid #c8ccd2; }
</style>
