<template>
    <div id="fullscreen-map" class="bg-white">
        <q-splitter
            v-model="splitterModel"
            unit="px"
            style="height: 100%"
            separator-style="width: 10px"
            disable
            @pointerdown="iniciarArrastreSeparador"
            :class="[darkMode ? 'bg-grey-10 text-white' : null, { 'mapared-splitter--sin-panel': arbolMin }]"
        >
            <template v-slot:before>
                <div v-if="barraNuevaActiva" class="mapared-arbol-cab" :class="{ 'mapared-arbol-cab--oscuro': darkMode }">
                    <span>Árbol de la red</span>
                    <button type="button" aria-label="Minimizar el árbol de la red" title="Minimizar el árbol" @click="alternarArbol">
                        <q-icon name="chevron_left" size="18px" />
                    </button>
                </div>
                <projects-component
                    :reload="reloadProjects"
                    :removedObject="removedObject"
                    :permissons="permissons"
                    :width="splitterModel"
                    @selected="(project) => (currentProject = project)"
                    @loaded="onRealoadedProject"
                    @draw-layers="drawLayers"
                    @marca-de-rama="encuadrarMarca"
                    @new-component="onNewComponent"
                    @edit-component="onEditComponent"
                    @destroy-component="onDestroyComponent"
                    @show-on-map="showElementOnMap"
                    @trazar-ruta="trazarRutaEnlace"
                    @buscar-elegir="onBuscadorElegir"
                />
            </template>
            <template v-slot:separator>
                <q-btn flat color="primary" round icon="drag_indicator" />
            </template>
            <template v-slot:after>
                <div class="mapared-map-container" :class="{ 'mapared-barra-nueva-on': barraNuevaActiva, 'mapared-red-oculta': barraNuevaActiva && !capas.red }" :style="{ marginRight: fichaOcupa + 'px' }">
                    <div v-if="buscadorOcupado" class="buscador-ocupado" role="status" aria-live="polite">
                        <q-spinner size="16px" /> {{ buscadorOcupado }}
                    </div>
                    <filtros-zona
                        v-if="zonaVista.ids.length"
                        :filtros="filtrosVista"
                        :proyectos="proyectosDeZona"
                        :tamanos="tamanosDeZona"
                        :zonas="zonaVista.ids.length"
                        :total="elementosFiltrados.length"
                        :dark="darkMode"
                        @filtros="cambiarFiltrosVista"
                    />
                    <!-- #2434: barra nueva en paralelo (apagada por defecto) + «Guía de herramientas» -->
                    <barra-herramientas-mapa
                        :activa="barraNuevaActiva"
                        :cinta="cintaHabilitada"
                        :usuario-id="usuarioId"
                        @redimensionar="redimensionarMapa"
                        :puede-administrar="permissons.data.canView('mapa_red_trazar')"
                        :rutas="totalRutasEncendidas"
                        :rutas-apagadas="totalRutasApagadas"
                        :dark="darkMode"
                        :arbol-abierto="!arbolMin"
                        :capas="capas"
                        :geocodificar="buscarDireccion"
                        @elegir-red="onBuscadorElegir"
                        @elegir-direccion="elegirDireccion"
                        @limpiar-marca="quitarMarcaBusqueda"
                        @arbol="alternarArbol"
                        @capas="cambiarCapas"
                        @exportar="showDialog = true"
                    >
                        <template #proyecto>
                            <selector-proyecto-activo
                                ref="selectorProyecto"
                                :proyecto="proyectoActivo"
                                :puede-crear="permissons.data.canView('maps_folder_add')"
                                :fijar="fijarActivo"
                                @nuevo="nuevoProyecto"
                            />
                        </template>
                        <template #zonas>
                            <selector-vista :aplicar="aplicarVista" :usuario-id="usuarioId" />
                            <arbol-grupos-panel
                                en-barra
                                :dark="darkMode"
                                :estado="arbol1948Estado"
                                :aviso="arbol1948Aviso"
                                @encender="arbol1948Encender"
                                @apagar="arbol1948Apagar"
                            />
                        </template>
                    </barra-herramientas-mapa>
                    <panel-raqueta
                        :raqueta="raquetas.sel.value?.raqueta ?? null"
                        :posicion="raquetas.posArrastre.value"
                        :guardando="raquetas.guardando.value"
                        :error="raquetas.error.value"
                        @guardar="raquetas.guardar"
                        @cerrar="raquetas.cerrar"
                        @eliminar="raquetas.eliminar"
                        @mover="raquetas.mover"
                    />
                    <button
                        v-if="barraNuevaActiva && arbolMin"
                        type="button"
                        class="mapared-arbol-pestana"
                        :class="{ 'mapared-arbol-pestana--oscuro': darkMode }"
                        aria-label="Abrir el árbol de la red"
                        @click="alternarArbol"
                    >
                        <q-icon name="chevron_right" size="16px" /><span>Árbol de la red</span>
                    </button>
                    <!-- #2057: con el árbol oculto o plegado, la lupa abre el mismo buscador del panel. -->
                    <template v-if="sidebarPlegado(splitterModel) || lupaAbierta">
                        <q-btn
                            v-if="!lupaAbierta"
                            class="mapared-lupa-btn"
                            round
                            dense
                            color="primary"
                            icon="search"
                            aria-label="Buscar en la red"
                            title="Buscar en la red"
                            @click="lupaAbierta = true"
                        />
                        <q-card v-else class="mapared-lupa-panel">
                            <buscador-mapa-red
                                :dark="darkMode"
                                enfocar
                                @elegir="onBuscadorElegir"
                                @cerrar="lupaAbierta = false"
                            />
                            <q-btn
                                flat
                                round
                                dense
                                icon="close"
                                aria-label="Cerrar búsqueda"
                                @click="lupaAbierta = false"
                            />
                        </q-card>
                    </template>
                    <q-btn
                        v-if="sidePanelRecientes.length"
                        class="mapared-recientes-btn"
                        round
                        dense
                        color="primary"
                        icon="history"
                        aria-label="Vistos recientemente"
                        title="Vistos recientemente"
                    >
                        <q-menu anchor="bottom left" self="top left">
                            <q-list dense style="min-width: 220px; max-width: 320px">
                                <q-item-label header>Vistos recientemente</q-item-label>
                                <q-item
                                    v-for="r in sidePanelRecientes"
                                    :key="r.tipo + ':' + r.id"
                                    clickable
                                    v-close-popup
                                    @click="abrirReciente(r)"
                                >
                                    <q-item-section>
                                        <q-item-label lines="1">{{ r.etiqueta }}</q-item-label>
                                        <q-item-label caption>{{ r.tipo }} · ID {{ r.id }}</q-item-label>
                                    </q-item-section>
                                </q-item>
                            </q-list>
                        </q-menu>
                    </q-btn>
                    <q-btn
                        class="mapared-ayuda-btn"
                        round
                        dense
                        color="primary"
                        icon="help_outline"
                        aria-label="Atajos de teclado"
                        title="Atajos de teclado (?)"
                        @click="showAtajosAyuda = true"
                    />
                    <q-btn
                        class="mapared-pendientes-btn"
                        round
                        dense
                        color="primary"
                        icon="drive_file_rename_outline"
                        aria-label="Pendientes de nombre de caja"
                        title="Pendientes de nombre de caja"
                        @click="showPendientesNombre = true"
                    />
                    <q-btn
                        class="mapared-cadena-luz-btn"
                        round
                        dense
                        color="primary"
                        icon="timeline"
                        aria-label="Auditoría de la cadena de luz"
                        title="Auditoría de la cadena de luz por PON"
                        @click="showCadenaLuz = true"
                    />
                    <q-btn
                        v-if="puedeRevisarMediciones"
                        class="mapared-revision-mediciones-btn"
                        round
                        dense
                        color="primary"
                        icon="fact_check"
                        aria-label="Revisión de mediciones de potencia"
                        title="Revisión de mediciones de potencia (supervisor)"
                        @click="showRevisionMediciones = true"
                    />
                    <q-btn
                        v-if="puedeAdministrarZonas"
                        class="mapared-zonas-cobertura-btn"
                        round
                        dense
                        color="primary"
                        icon="mdi-map-marker-radius-outline"
                        aria-label="Zonas de cobertura"
                        title="Administrar zonas de cobertura"
                        @click="showZonasCobertura = true"
                    />
                    <div id="map" style="width: 100%"></div>
                    <barra-estado-mapa
                        ref="barraEstado"
                        :version="versionSistema"
                        :zonas="zonaVista.ids"
                        :filtros="filtrosVista"
                        :proyectos="proyectosDeZona"
                        :dark="darkMode"
                    />
                    <div v-if="fichaPuertoId" class="mapared-ficha-pon">
                        <div class="row items-center q-mb-xs">
                            <div class="text-subtitle2 col">Puerto PON</div>
                            <q-btn flat dense round size="sm" icon="close" @click="fichaPuertoId = null" />
                        </div>
                        <ficha-puerto-pon
                            :puerto-id="fichaPuertoId"
                            @centrar-caja="centrarCajaPon"
                            @encender-lampara="encenderLamparaCajaPon"
                            @ver-ruta-luz="verRutaLuz('puerto', $event)"
                        />
                    </div>
                    <div v-if="rutaLuzCargando" class="buscador-ocupado" role="status" aria-live="polite">
                        <q-spinner size="16px" /> Calculando ruta…
                    </div>
                    <div v-if="rutaLuzActiva" class="mapared-ruta-luz-leyenda" role="status">
                        <div class="row items-center no-wrap">
                            <div class="text-subtitle2 col">Ruta de luz</div>
                            <q-btn flat dense round size="sm" icon="close" title="Quitar ruta de luz" @click="limpiarRutaLuz" />
                        </div>
                        <div class="text-caption">
                            Color:
                            <select :value="modoColorRuta" @change="cambiarModoColorRuta($event.target.value)">
                                <option value="nivel">nivel de splitter</option>
                                <option value="margen">margen de potencia</option>
                            </select>
                        </div>
                        <div v-if="modoColorRuta === 'margen'" class="text-caption">
                            <span class="mapared-ruta-luz-nivel"><span class="mapared-ruta-luz-punto" :style="{ background: COLOR_MARGEN.verde }"></span>≥ 6 dB</span>
                            <span class="mapared-ruta-luz-nivel"><span class="mapared-ruta-luz-punto" :style="{ background: COLOR_MARGEN.ambar }"></span>3–6 dB</span>
                            <span class="mapared-ruta-luz-nivel"><span class="mapared-ruta-luz-punto" :style="{ background: COLOR_MARGEN.rojo }"></span>&lt; 3 dB</span>
                            <span class="mapared-ruta-luz-nivel"><span class="mapared-ruta-luz-punto" :style="{ background: COLOR_MARGEN.gris }"></span>sin dato exacto</span>
                            <div class="text-grey-8">{{ ROTULO_MARGEN }}</div>
                        </div>
                        <div v-else class="text-caption">
                            <span v-for="n in rutaLuzNiveles" :key="n" class="mapared-ruta-luz-nivel">
                                <span class="mapared-ruta-luz-punto" :style="{ background: colorNivel(n) }"></span>{{ n === 0 ? "Sin splitter" : "N" + n }}
                            </span>
                        </div>
                        <div class="text-caption text-grey-8">{{ AVISO_RUTA_LUZ }}</div>
                    </div>
                    <div id="tooltip"></div>

                    <q-inner-loading :showing="showLoading" />
                </div>
            </template>
        </q-splitter>
    </div>

    <region-component
        :object="currentObject"
        :layer="currentLayerOptions"
        :project="currentProject ?? null"
        :show="dialogs.region"
        :puede-municipio="permissons.data.canView('maps_region_edit')"
        @hide="onDialogHide"
    />

    <KMZComponent
        :object="currentObject"
        :layer="currentLayerOptions"
        :project="currentProject ?? null"
        :show="dialogs.kmz"
        @hide="onDialogHide"
    />

    <route-component
        :object="currentObject"
        :layer="currentLayerOptions"
        :project="currentProject ?? null"
        :show="dialogs.route"
        :puede-agregar-raqueta="permissons.data.canView('maps_junction_box_edit')"
        @hide="onDialogHide"
    />

    <building-component
        :object="currentObject"
        :layer="currentLayerOptions"
        :project="currentProject ?? null"
        :show="dialogs.building"
        @hide="onDialogHide"
    />

    <client-component
        :object="currentObject"
        :layer="currentLayerOptions"
        :project="currentProject ?? null"
        :show="dialogs.client"
        @hide="onDialogHide"
    />

    <box-junction-component
        :object="currentObject"
        :layer="currentLayerOptions"
        :project="currentProject ?? null"
        :show="dialogs.junction_box"
        @updated="(obj) => (currentNode = obj)"
        @created="onCreatedObject"
        @hide="onDialogHide"
    />

    <box-service-component
        :object="currentObject"
        :layer="currentLayerOptions"
        :project="currentProject ?? null"
        :show="dialogs.service_box"
        @updated="(obj) => (currentNode = obj)"
        @created="onCreatedObject"
        @hide="onDialogHide"
    />

    <site-component
        :object="currentObject"
        :layer="currentLayerOptions"
        :project="currentProject ?? null"
        :show="dialogs.site"
        @updated="(obj) => (currentNode = obj)"
        @created="onCreatedObject"
        @hide="onDialogHide"
    />

    <cupboard-component
        :object="currentObject"
        :layer="currentLayerOptions"
        :project="currentProject ?? null"
        :show="dialogs.cupboard"
        @updated="(obj) => (currentNode = obj)"
        @created="onCreatedObject"
        @hide="onDialogHide"
    />

    <note-component
        :object="currentObject"
        :layer="currentLayerOptions"
        :project="currentProject ?? null"
        :show="dialogs.note"
        @hide="onDialogHide"
    />

    <pack-component
        :object="currentObject"
        :layer="currentLayerOptions"
        :project="currentProject ?? null"
        :show="dialogs.pack"
        @hide="onDialogHide"
    />

    <pole-component
        :object="currentObject"
        :layer="currentLayerOptions"
        :project="currentProject ?? null"
        :show="dialogs.pole"
        :plantilla="plantillaPoste"
        @updated="(obj) => (currentNode = obj)"
        @created="onPoleCreated"
        @hide="onDialogHide"
    />

    <source-component
        :object="currentObject"
        :layer="currentLayerOptions"
        :project="currentProject ?? null"
        :show="dialogs.source"
        @hide="onDialogHide"
    />

    <client-to-project-component
        :projects="projects"
        :object="currentObject"
        :show="dialogs.client_to_project"
        @updated="reloadProjects = true"
        @hide="onDialogHide"
    />

    <folder-component
        :project="currentProject"
        :object="currentObject"
        :show="dialogs.folder"
        @created="onCarpetaCreada"
        @updated="reloadProjects = true"
        @hide="onCarpetaOculta"
    />

    <objects-in-serie-component
        :project="currentProject"
        :show="dialogs.elements_in_serie"
        :currentName="currentName"
        :permissons="permissons"
        @start="
            (object) => {
                currentObject = object;
                addInSerie = true;
            }
        "
        @end="
            () => {
                currentObject = null;
                addInSerie = false;
            }
        "
        @hide="
            () => {
                currentObject = null;
                dialogs.elements_in_serie = false;
                addInSerie = false;
                objectCurrentType = false;
                originalName = null;
                currentName = null;
            }
        "
    />

    <guardar-ruta-dialog :datos="guardarRuta" @continuar="continuarGuardado" @cancelar="setDefaultData" />

    <dialog-component
        :show="showDialogConfirm"
        @cancel="showDialogConfirm = false"
    />

    <service-box-configuration
        :object="currentObject"
        :show="dialogs.service_box_config"
        :has-edit="permissons.data.canView('maps_service_box_edit')"
        @hide="
            () => {
                dialogs.service_box_config = false;
                currentObject = null;
                rutaCajas.alCerrar();
            }
        "
    />

    <junction-box-configuration
        :object="currentObject"
        :show="dialogs.junction_box_config"
        :has-edit="permissons.data.canView('maps_junction_box_edit')"
        @hide="
            () => {
                dialogs.junction_box_config = false;
                currentObject = null;
                rutaCajas.alCerrar();
            }
        "
    />

    <caja-servicio
        :show="dialogs.caja_servicio"
        :object="cajaServicio.objeto"
        :modelo="cajaServicio.modelo"
        :cliente-id="cajaServicio.clienteId"
        :volver-url="cajaServicio.volverUrl"
        :has-edit="permissons.data.canView('maps_service_box_edit') || permissons.data.canView('maps_junction_box_edit')"
        @hide="dialogs.caja_servicio = false"
        @tipo-cambiado="cambiarTipoCaja"
    />

    <site-configuration
        :object="currentObject"
        :show="dialogs.site_config"
        :pestana-inicial="pestanaInicialSite"
        :has-edit="permissons.data.canView('maps_site_edit')"
        @updated="reloadProjects = true"
        @hide="
            () => {
                dialogs.site_config = false;
                pestanaInicialSite = null;
                currentObject = null;
                rutaCajas.alCerrar();
            }
        "
    />

    <rack-configuration
        :object="currentObject"
        :show="dialogs.cupboard_config"
        :has-edit="permissons.data.canView('maps_cupboard_edit')"
        @hide="
            () => {
                dialogs.cupboard_config = false;
                currentObject = null;
            }
        "
    />

    <q-dialog
        v-model="showDialog"
        persistent
        transition-show="scale"
        transition-hide="scale"
    >
        <q-card class="q-pa-lg" style="width: 450px; max-width: 80vw">
            <q-card-section class="text-center">
                <q-icon name="fa fa-download" color="primary" size="5rem" />
                <div class="text-h5 q-mt-md">
                    Seleccione una de las siguientes opciones
                </div>
                <div class="text-subtitle1 text-grey-7 q-mt-sm"></div>
            </q-card-section>
            <q-card-actions align="around" class="q-mt-lg">
                <q-btn
                    no-caps
                    label="KML"
                    color="primary"
                    :loading="loadingExport.kml"
                    :disable="loadingExport.loading"
                    @click="exportToKml(true)"
                />
                <q-btn
                    no-caps
                    label="KMZ"
                    color="primary"
                    :loading="loadingExport.kmz"
                    :disable="loadingExport.loading"
                    @click="exportToKmz()"
                />
                <q-btn
                    no-caps
                    label="PDF"
                    color="primary"
                    :loading="loadingExport.pdf"
                    :disable="loadingExport.loading"
                    @click="exportToPdf()"
                />
                <q-btn
                    no-caps
                    label="Imagen"
                    color="primary"
                    :loading="loadingExport.img"
                    :disable="loadingExport.loading"
                    @click="exportToImage()"
                />
                <q-btn
                    no-caps
                    label="Cancelar"
                    color="grey"
                    @click="showDialog = false"
                />
            </q-card-actions>
        </q-card>
    </q-dialog>

    <!-- MR-24e Fase 1b (item roadmap #9990558): formulario mínimo de alta de NAP. -->
    <q-dialog v-model="showNapDialog" persistent>
        <q-card style="width: 380px; max-width: 90vw">
            <q-card-section>
                <div class="text-h6">Caja de servicio</div>
            </q-card-section>
            <q-card-section class="q-pt-none">
                <q-select
                    v-model="napTipoSplitterId"
                    :options="opcionesSplitterNap"
                    option-value="value"
                    option-label="label"
                    emit-value
                    map-options
                    label="Splitter"
                    dense
                    outlined
                />
            </q-card-section>
            <q-card-actions align="right">
                <q-btn
                    flat
                    no-caps
                    label="Cancelar"
                    color="grey"
                    :disable="guardandoNap"
                    @click="showNapDialog = false"
                />
                <q-btn
                    no-caps
                    label="Guardar"
                    color="primary"
                    :loading="guardandoNap"
                    @click="guardarNap"
                />
            </q-card-actions>
        </q-card>
    </q-dialog>

    <!-- MR-24e Fase 3b/4 (items roadmap #9990582/#9990583): formulario mínimo del modo dibujo
         cable/troncal — persiste contra CableAltaRapidaController::store. Drop (MR-22,
         2026-10-08) reusa el mismo dialog con un formulario más simple (sin hilos/tipo de
         cable — persiste contra DropAltaRapidaController::store). -->
    <q-dialog v-model="showCableDialog" persistent>
        <q-card style="width: 380px; max-width: 90vw">
            <q-card-section>
                <div class="text-h6">
                    {{ tipoCableDibujo === "drop" ? "Drop / Acometida" : tipoCableDibujo === "ducto" ? "Ducto y túnel" : "Cable / Troncal" }}
                </div>
            </q-card-section>
            <q-card-section v-if="tipoCableDibujo === 'drop'" class="q-pt-none">
                <div class="text-caption text-grey">
                    Se guardará como la acometida de la caja de servicio hacia el cliente, con nombre
                    generado automáticamente.
                </div>
            </q-card-section>
            <q-card-section v-else-if="tipoCableDibujo === 'ducto'" class="q-pt-none">
                <q-option-group
                    v-model="subtipoDucto"
                    :options="[{ label: 'Ducto', value: 'ducto' }, { label: 'Túnel', value: 'tunel' }]"
                    inline
                    dense
                />
                <div class="text-caption text-grey q-mt-sm">
                    Se guardará como una línea en el mapa, con nombre generado automáticamente.
                </div>
            </q-card-section>
            <q-card-section v-else class="q-pt-none">
                <q-input
                    v-model.number="numeroHilosCable"
                    type="number"
                    label="Número de hilos"
                    dense
                    outlined
                    :rules="[(val) => (val > 0) || 'Requerido, mayor a 0']"
                />
                <q-select
                    v-model="tipoCableId"
                    :options="opcionesTipoCable"
                    option-value="value"
                    option-label="label"
                    emit-value
                    map-options
                    label="Tipo de cable"
                    dense
                    outlined
                    class="q-mt-sm"
                />
            </q-card-section>
            <q-card-actions align="right">
                <q-btn
                    flat
                    no-caps
                    label="Cancelar"
                    color="grey"
                    :disable="guardandoCable"
                    @click="cancelarCableDialog"
                />
                <q-btn
                    no-caps
                    label="Guardar"
                    color="primary"
                    :loading="guardandoCable"
                    @click="confirmarCableDialog"
                />
            </q-card-actions>
        </q-card>
    </q-dialog>
    <pendientes-nombre-caja
        v-model="showPendientesNombre"
        :puede-editar="permissons.data.canView('maps_service_box_edit') || permissons.data.canView('maps_junction_box_edit')"
        @ver="(id) => abrirNodoPorClave({ tipo: 'caja', id })"
    />
    <cadena-luz-auditoria
        v-model="showCadenaLuz"
        @ver-ruta="(id) => { showCadenaLuz = false; verRutaLuz('puerto', id); }"
        @ver-corte="(id) => { showCadenaLuz = false; abrirNodoPorClave({ tipo: 'caja', id }); }"
    />
    <revision-mediciones
        v-if="puedeRevisarMediciones"
        v-model="showRevisionMediciones"
        @ver-caja="(id) => { showRevisionMediciones = false; abrirNodoPorClave({ tipo: 'caja', id }); }"
    />
    <zonas-cobertura-admin
        v-if="puedeAdministrarZonas"
        v-model="showZonasCobertura"
        :obtener-mapa="() => map"
        @cambio="cargarCapaZonasCobertura"
    />
    <q-dialog v-model="showAtajosAyuda">
        <q-card style="min-width: 320px; max-width: 420px" :class="darkMode ? 'bg-grey-10 text-white' : null" role="dialog" aria-label="Atajos de teclado">
            <q-card-section class="row items-center q-pb-none">
                <div class="text-h6 col">Atajos de teclado</div>
                <q-btn flat dense round icon="close" aria-label="Cerrar" v-close-popup />
            </q-card-section>
            <q-card-section>
                <q-list dense>
                    <q-item v-for="a in atajosLista" :key="a.teclas">
                        <q-item-section side class="text-weight-bold" style="min-width: 110px">{{ a.teclas }}</q-item-section>
                        <q-item-section>{{ a.accion }}</q-item-section>
                    </q-item>
                </q-list>
            </q-card-section>
            <q-card-actions align="right">
                <q-btn flat color="primary" label="Cerrar" v-close-popup autofocus />
            </q-card-actions>
        </q-card>
    </q-dialog>
</template>

<script setup>
import { cargarGoogleMaps } from "../../../helpers/cargarGoogleMaps";
import {
    ref,
    computed,
    onMounted,
    onBeforeUnmount,
    watch,
    reactive,
    nextTick,
    onBeforeMount,
    provide,
} from "vue";
import "leaflet/dist/leaflet.css";
import L from "leaflet";
import "leaflet-minimap/dist/Control.MiniMap.min.css";
import MiniMap from "leaflet-minimap";
import "leaflet-draw";
import "leaflet-draw/dist/leaflet.draw.css";
import "leaflet-fullscreen/dist/leaflet.fullscreen.css";
import "leaflet-fullscreen/dist/Leaflet.fullscreen";

import "leaflet.awesome-markers/dist/leaflet.awesome-markers.css";
import "leaflet.awesome-markers/dist/leaflet.awesome-markers";

import "leaflet-sidebar-v2/css/leaflet-sidebar.min.css";
import "leaflet-sidebar-v2/js/leaflet-sidebar.min.js";


import "leaflet-control-geocoder/dist/Control.Geocoder.css";
import "leaflet-control-geocoder";

import "leaflet-easybutton/src/easy-button.css";
import "leaflet-easybutton/src/easy-button.js";

import MarkerClusterGroup from "leaflet.markercluster";
import "leaflet.markercluster/dist/MarkerCluster.css";
import "leaflet.markercluster/dist/MarkerCluster.Default.css";

import "leaflet-contextmenu";
import "leaflet-contextmenu/dist/leaflet.contextmenu.min.css";

import "leaflet-editable";
import "leaflet.export";

import "leaflet-cascade-buttons/src/L.cascadeButtons.css";
import "leaflet-cascade-buttons/src/L.cascadeButtons.js";

import "leaflet.gridlayer.googlemutant";

import "leaflet-groupedlayercontrol";

import tokml from "@maphubs/tokml";
// jsPDF y JSZip bajan solo al exportar (#3436).
import { cargarPdf, cargarZip } from "../../../helpers/exportarMapa";

import { distance, length, sector as turfSector } from "@turf/turf";

import ProjectsComponent from "./components/ProjectsComponent.vue";
// #1948 — encendido por grupos del árbol lateral
import ArbolGruposPanel from "./components/ArbolGruposPanel.vue";
import { crearPintor, TOPE_ENCENDIDOS } from "./helper/arbolPintado";
import { CAPAS_PRINCIPALES, elementosPorCapa, estadoTodaLaRed, encenderTodaLaRed, apagarTodaLaRed, textoTodaLaRed } from "./helper/todaLaRed"; // #3091
import KMZComponent from "./components/KMZComponent.vue";
import RegionComponent from "./components/RegionComponent.vue";
import RouteComponent from "./components/RouteComponent.vue";
import ClientComponent from "./components/ClientComponent.vue";
import BuildingComponent from "./components/BuildingComponent.vue";
import BoxJunctionComponent from "./components/BoxJunctionComponent.vue";
import BoxServiceComponent from "./components/BoxServiceComponent.vue";
import CajaServicio from "./components/caja-servicio/CajaServicio.vue";
import { dataParaTipo } from "./helper/cajaServicio";
import CupboardComponent from "./components/CupboardComponent.vue";
import NoteComponent from "./components/NoteComponent.vue";
import PackComponent from "./components/PackComponent.vue";
import PoleComponent from "./components/PoleComponent.vue";
import SourceComponent from "./components/SourceComponent.vue";
import ClientToProjectComponent from "./components/ClientToProjectComponent.vue";
import FolderComponent from "./components/FolderComponent.vue";
import ObjectsInSerieComponent from "./components/ObjectsInSerieComponent.vue";
import DialogComponent from "./components/DialogComponent.vue";
import GuardarRutaDialog from "./components/GuardarRutaDialog.vue";
import { TIPOS_POR_TRAZO, pideGuardar, puntoDelTrazo, sugerirZona, sugerirTramo } from "./helper/guardarRuta";
import ServiceBoxConfiguration from "./components/configuration/ServiceBoxConfiguration.vue";
import SiteComponent from "./components/SiteComponent.vue";
import SiteConfiguration from "./components/configuration/SiteConfiguration.vue";
import RackConfiguration from "./components/configuration/RackConfiguration.vue";
import JunctionBoxConfiguration from "./components/configuration/JunctionBoxConfiguration.vue";
import BuscadorMapaRed from "./components/BuscadorMapaRed.vue";
import { crearMarcaBusqueda } from "./helper/estadoBusqueda";
import { sidebarPlegado, irAResultado } from "./helper/buscadorArbol";
import { leerCapas, guardarCapas, tipoSatelite, leerArbolMin, guardarArbolMin, arbolArrancaCerrado } from "./helper/capasMapaBase";
import { separadorArrastrable } from "./helper/arrastreSeparador";

import { darkMode } from "../../../hook/appConfig";

import { destroyObject, getClientsWithoutProject, getMapRenderConfig, getZona, saveObject, zonaActiva } from "./helper/request";
import { copiaParaDeshacer, avisarBorradoConDeshacer } from "./helper/deshacerBorrado";
import { getOcupacionLote, getSaludLote } from "./helper/naps-request";
import {
    COLOR_SIN_DATO,
    asignarColores,
    claveCaja,
    getTrazabilidadLote,
    textoRuta,
} from "./helper/colorCajas";
import { getTrazoEnlace } from "./helper/enlaces-request";
import { getCoberturaCapa, consultarCobertura, getCoberturaWifi } from "./helper/cobertura-request";
import { CAPA_COBERTURA_WIFI, COBERTURA_WIFI_ENCENDIDA_POR_DEFECTO, RADIO_SENAL_INICIAL_M, RADIO_SENAL_MIN_M, RADIO_SENAL_MAX_M, ZOOM_MIN_COBERTURA_WIFI, normalizarRadioSenal, crearCapaCoberturaWifi } from "./helper/capaCoberturaWifi"; // #2523, #2525, #2682
import { CAPA_COBERTURA_VENDIBLE, COBERTURA_VENDIBLE_ENCENDIDA_POR_DEFECTO, RADIO_VENDIBLE_INICIAL_M, RADIO_VENDIBLE_MIN_M, RADIO_VENDIBLE_MAX_M, COLOR_COBERTURA_VENDIBLE, PANE_RELLENO_VENDIBLE, PANE_CONTORNO_VENDIBLE, PANE_RELLENO_OPACIDAD, CONTORNO_VENDIBLE, normalizarRadioVendible, centrosVendibles } from "./helper/capaCoberturaVendible"; // #2691
import { CAPA_LIMITES_MUNICIPIO, crearCapaLimitesMunicipio } from "./helper/capaLimitesMunicipio"; // #3196
import { CAPA_ZONA_COBERTURA, ZONA_COBERTURA_ENCENDIDA_POR_DEFECTO, estiloZona, zonasVisibles, zonasDeRutas, popupZona, PANE_ZONAS_COBERTURA } from "./helper/capaZonaCobertura"; // #2529, #2684
import { crearOrdenCapasMapa } from "./helper/ordenCapasMapa"; // #3115
import { crearControlOrdenCapas } from "./helper/controlOrdenCapas"; // #3115
import { leerOrden, guardarOrden } from "./helper/ordenCapas"; // #3115
import { getZonasCobertura } from "./helper/zonas-cobertura-request"; // #2529
import { getSectoresCapa } from "./helper/sectores-request";
import { getTiposSplitter, crearNapRapida } from "./helper/nap-alta-request";
import { getTiposCable, crearCableRapido } from "./helper/cable-alta-request";
import { crearDropRapido, crearDuctoTunelRapido } from "./helper/drop-alta-request";
import { crearEnlaceRapido } from "./helper/enlace-alta-request";

import Swal from "sweetalert2";
import { cargarHalos } from "./helper/haloPotencia";
import {
    createLayerFromObject,
    getLayersInPolygon,
    openTooltips,
    openTooltipsFromGoup,
    updateLayerFromObject,
    menuOptions,
    dialogs,
    currentObject,
    reloadProjects,
    removedObject,
    drawnItems,
    reserva,
    capasDibujadas,
    hasLayerEdit,
    addAllPermissions,
    showDialogConfirm,
    drawClientsServiceBox,
    getLayerByKeyProperty,
    objectProperties,
    excludesProperties,
    titleLayers,
    currentMarker,
    getNearestRoutePoint,
    getNearestCableEndpoint,
    setFlujoAnimadoConfig,
    permisoDialog,
} from "./helper/mapUtils";
import * as mapaRedUtils from "./helper/mapUtils";

import Permission from "../../../helpers/Permission";
import { allViewHasPermission } from "../../../helpers/Request";
import { useQuasar } from "../../../../../public/plugins/quasar/js/quasar.umd.prod";

import { useFullScreen, isFullScreen } from "../../../composables/useFullScreen";
import { message } from "../../../helpers/toastMsg";
import { iconoDeModelo } from "./helper/modeloCaja";
import { cargarModelos, modelos as modelosDeCaja } from "./helper/modelosCajaStore";
import {
    getFromLocalStorage,
    setToLocalStorage,
} from "../../../composables/useLocalStorage";
import {
    currentNode,
    getNodeByKey,
    allNodes,
    mergeNodes,
    asegurarArbolCompleto,
    completarNodos,
    esLigero,
    cargarRama,
    nodoEncontrado,
    expandedNodes,
    tickedNodes,
    marcadosPorRuta,
    clicsPropios,
    tocadasPorRuta,
    marcasLeidas,
    selectedNodeId,
    arbolDerivadoVisible,
    usarEstadoMapa,
    deleteNode,
} from "../../../composables/useNodeMap";

// #1850: useNodeMap usa el estado propio del Mapa de Red mientras este mapa esté montado.
usarEstadoMapa(mapaRedUtils);
import FichaPuertoPon from "./components/FichaPuertoPon.vue";
import PendientesNombreCaja from "./components/PendientesNombreCaja.vue";
import CadenaLuzAuditoria from "./components/CadenaLuzAuditoria.vue";
import RevisionMediciones from "./components/RevisionMediciones.vue";
import ZonasCoberturaAdmin from "./components/ZonasCoberturaAdmin.vue"; // #2529
import { currentSearch } from "../../../hook/comunValues";
import { fijarArbolPorDefecto, tienePosicion } from "./helper/arbolLigero";
import { openElementSidePanel, registrarAlVolver, iniciarRecientes, sidePanelRecientes, volverElementSidePanel, closeElementSidePanel, sidePanelOpen, sidePanelHistorial, sidePanelAncho, sidePanelColapsado, sidePanelFijada, fichaTapada } from "../../../composables/useElementSidePanel";
import { anchoOcupado } from "../../../composables/fichaPanelEstado";
import { crearGestorLamparas } from "./helper/lamparas";
import BarraHerramientasMapa from "./components/BarraHerramientasMapa.vue"; // #2434
import { cargarColoresTamano, leyendaTamanos } from "./helper/colorTamano"; // #3069
import PanelRaqueta from "./components/others/PanelRaqueta.vue"; // #2781
import { useRaquetasMapa } from "./helper/useRaquetasMapa"; // #2781
import { contarCajas, avisoFiltroLibres, avisoVistaCajas, avisoArbolDerivado } from "./helper/avisosDatos"; // #2667
import SelectorProyectoActivo from "./components/SelectorProyectoActivo.vue"; // #2535
import { destinoDibujo, mensajeGuardado, MENSAJE_SIN_PROYECTO, BOTON_ELEGIR, BOTON_VER_EN_ARBOL, ofrecerVerEnArbol, ramasDelNodo, nodoDeProyecto } from "./helper/proyectoActivo";
import { getProyectoActivo, fijarProyectoActivo } from "./helper/proyecto-activo-request";
import { montarRutasEncendidasMapa, elementosEncendidos, rutasListas, rutasCargando, puntosEncendidos, clientesEncendidos, hayRutasEncendidas, totalRutasEncendidas, totalRutasApagadas } from "../../../composables/useRutasEncendidasMapa"; // #1947
import { conjuntoPermitido, estaPermitida, sincronizarMarcas, nodosPorMarcar, filtrarCobertura, filtrarCortes, filtrarSectores, atenuarCable, cableSoloPorRuta, clicsDeMarca, filtroDeClientes, filtroDeCajas, filtroDeTroncales, visiblePorRutas, recordarElegido, troncalesAQuitarAlApagar, leerSoloDeRutas, guardarSoloDeRutas } from "./helper/permitidoMapa"; // #2048
import { puntoDe, geometriaValida, dibujable } from "./helper/geometriaNodo"; // #2236
import { crearCapaPorArea } from "./helper/capaPorArea"; // #3348
import { limitesDeTroncales, convieneEncuadrar } from "./helper/encuadreMarca"; // #3163
import SelectorVista from "./components/SelectorVista.vue"; // #3184
import { limitesDeRegiones, marcasDeVista } from "./helper/seleccionVista"; // #3184
import FiltrosZona from "./components/FiltrosZona.vue"; // #3100
import BarraEstadoMapa from "./components/BarraEstadoMapa.vue"; // #3101
import { CAPAS_CONTEO, FILTROS_VACIOS, filtrarElementos, contarPorCapa, tamanosDeFibra, claveDeElemento } from "./helper/filtrosZona"; // #3100
import { getElementosDeZonas } from "./helper/regiones-zona-request"; // #3100
import { lamparasPuerto, TOPE_LAMPARAS } from "./helper/lamparasEstado";
import { crearRutaCajas } from "./helper/rutaCajas";
import { marcadoresPorLotes, separarPorEncuadre, TAM_LOTE } from "./helper/marcadoresPorLotes"; // #2913
import { confirmarCambios } from "./helper/cambiosPendientes";
import { posicionValida, puntosDeEncuadre, avisoSinRuta, tramosFinales, avisoTramoFinal, rotuloTramoFinal } from "./helper/rutaCliente"; // #3346 · #3352
import { AVISO_RUTA_LUZ, tramosDeRespuesta, colorNivel, COLOR_MARGEN, ROTULO_MARGEN, estiloMargen, potenciaPorId, leerModoColor, guardarModoColor } from "./helper/rutaLuz";

defineOptions({
    name: "LeafletMap",
});

// MR flujo animado Fase 1a (item roadmap #9990752): feature flag del piloto de flujo
// animado en los enlaces, leído en el Blade desde config('mapared.*') (OFF por default).
const props = defineProps({
    // #2226: config('mapared.arbol.esqueleto'); cada navegador puede cambiarlo con ?arbol=ligero|completo.
    arbolEsqueleto: {
        type: Boolean,
        default: false,
    },
    // #3101: versión publicada, para la barra de estado.
    versionSistema: {
        type: String,
        default: "",
    },
    usuarioId: {
        type: [String, Number],
        default: null,
    },
    // #3115 — herramienta «Orden de capas» (config mapared.orden_capas).
    ordenCapasEnabled: {
        type: Boolean,
        default: false,
    },
    flujoAnimadoEnabled: {
        type: Boolean,
        default: false,
    },
    // #2423 — franja de drops de la caja de empalme (config mapared.franja_drops_enabled).
    franjaDropsEnabled: {
        type: Boolean,
        default: false,
    },
    flujoAnimadoPilotRouteId: {
        type: [String, Number],
        default: null,
    },
    // MR flujo animado Fase 2a (item roadmap #9990754): lista de {route_id,estado,tipo}
    // que generaliza el piloto único de arriba. Vacío = cae al fallback de Fase 1.
    flujoAnimadoPilots: {
        type: Array,
        default: () => [],
    },
});
// #2423 — lo lee la caja de empalme (CharolaBanderas, JunctionBoxConfiguration).
provide("franjaDropsEnabled", props.franjaDropsEnabled);
// #2455 — «Ir al otro extremo»: una sola caja abierta a la vez. Cerrar la actual; al terminar de ocultarse (su @hide llama
// alCerrar) se abre la caja pendiente. Si el usuario solo cerró la ventana, la ruta se limpia.
const rutaCajas = crearRutaCajas({
    cerrar: () => {
        dialogs.value.service_box_config = false;
        dialogs.value.junction_box_config = false;
        dialogs.value.site_config = false;
    },
    abrir: (c) => abrirNodoPorClave({ tipo: c.tipo ?? "caja", id: c.id, abrir: true, pestana: null }),
    confirmar: confirmarCambios,
});
provide("rutaCajas", rutaCajas);
fijarArbolPorDefecto(props.arbolEsqueleto); // antes de montar el árbol, que lee el interruptor

const { setFullScreen } = useFullScreen();

const permissons = reactive({
    data: new Permission({}),
});

const showDialog = ref(false);

const $q = useQuasar();

// #2696: el ancho del árbol elegido se recuerda por usuario (localStorage; el árbol minimizado, 0, no se guarda).
const claveAnchoArbol = () => `mapared:arbol-ancho:${props.usuarioId ?? ""}`;
const anchoArbolGuardado = () => {
    try {
        const n = Number(localStorage.getItem(claveAnchoArbol()));
        return Number.isFinite(n) && n >= 250 && n <= 640 ? Math.round(n) : 350;
    } catch (e) { return 350; }
};
const splitterModel = ref(anchoArbolGuardado());
// #2136: `disable` apaga el arrastre del q-splitter (aplicaba el ancho en cada movimiento).
const iniciarArrastreSeparador = separadorArrastrable(
    () => splitterModel.value,
    (ancho) => (splitterModel.value = ancho)
);
watch(splitterModel, (ancho) => {
    if (ancho >= 250) {
        try { localStorage.setItem(claveAnchoArbol(), String(Math.round(ancho))); } catch (e) { /* sin persistencia */ }
    }
    // #2702: el tamaño del mapa lo recalcula un ResizeObserver al TERMINAR el cambio (ver vigilarTamanoMapa).
});

let map = null;
const barraEstado = ref(null); // #3101

// #1995 (absorbe #1967): la ficha lateral ya no tapa el mapa; el contenedor (mapa, botones, buscador y
// zoom) se encoge lo que ocupa la ficha y Leaflet recalcula su tamaño.
const anchoVentana = ref(window.innerWidth);
window.addEventListener("resize", () => (anchoVentana.value = window.innerWidth));
// #2696: por defecto la ficha FLOTA sobre el mapa y no lo encoge; solo con «Fijar ficha» lo empuja.
const fichaOcupa = computed(() =>
    !sidePanelFijada.value ? 0 : anchoOcupado({ abierta: sidePanelOpen.value, colapsada: sidePanelColapsado.value, ancho: sidePanelAncho.value }, anchoVentana.value)
);
// #2702: invalidateSize una sola vez, cuando el contenedor deja de cambiar de tamaño (ficha, árbol,
// barra, ventana o pantalla completa). Llamarlo a media transición dejaba mosaicos a medias (líneas blancas).
let observadorTamanoMapa = null;
let esperaTamanoMapa = null;
const vigilarTamanoMapa = (el) => {
    if (!el || typeof ResizeObserver === "undefined") return;
    observadorTamanoMapa = new ResizeObserver(() => {
        clearTimeout(esperaTamanoMapa);
        esperaTamanoMapa = setTimeout(() => map?.invalidateSize(), 150);
    });
    observadorTamanoMapa.observe(el);
};
if (typeof ResizeObserver === "undefined") {
    watch([splitterModel, fichaOcupa], () => nextTick(() => map?.invalidateSize()));
}

// === #1948 — encendido por grupos: solo montaje y eventos; la lógica vive en helper/arbolPintado.js ===
let arbol1948Pintor = null;
const arbol1948Estado = ref({ total: 0, grupos: 0 });
const arbol1948Aviso = ref("");
const arbol1948Encender = ({ clave, agrupar, id }) => {
    arbol1948Aviso.value = "";
    arbol1948Pintor?.encender(clave, agrupar, id);
};
const arbol1948Apagar = ({ clave }) => {
    arbol1948Aviso.value = "";
    arbol1948Pintor?.apagar(clave);
};
// === fin #1948 ===
// MR-16 Fase 2a (item roadmap #9990495): capa dedicada para el trazo de ruta a OLT
// (dibujada bajo demanda al hacer clic en "Trazar ruta a OLT" de un enlace de servicio).
let trazoLayer = null;
let lamparasGestor = null; // #1240: gestor de N lámparas
let rutasEncendidas = null; // #1947
// La barra nueva es la única barra del mapa (siempre activa).
const barraNuevaActiva = computed(() => true);
// #3088: cinta de herramientas (config mapared.cinta_habilitada).
const cintaHabilitada = document.getElementById("mapared-banderas")?.dataset.cinta !== "0";
const redimensionarMapa = () => nextTick(() => map?.invalidateSize());
// #2436: árbol lateral minimizable + menú «Capas» (solo con la barra nueva activa; apagada = mapa de siempre).
const arbolMin = computed(() => sidebarPlegado(splitterModel.value));
let arbolAnchoPrevio = 350;
let arbolMinimizadoPorBarra = false;
const alternarArbol = () => {
    if (arbolMin.value) {
        splitterModel.value = Math.max(arbolAnchoPrevio, 250);
        arbolMinimizadoPorBarra = false;
        if (barraNuevaActiva.value) guardarArbolMin(props.usuarioId, false);
    } else {
        arbolAnchoPrevio = splitterModel.value;
        splitterModel.value = 0;
        arbolMinimizadoPorBarra = true;
        guardarArbolMin(props.usuarioId, true);
    }
};
// #3112: en celular arranca cerrado aunque no se haya minimizado (no se guarda como preferencia).
if (barraNuevaActiva.value && arbolArrancaCerrado(window.innerWidth, leerArbolMin(props.usuarioId))) {
    arbolAnchoPrevio = splitterModel.value;
    splitterModel.value = 0;
    arbolMinimizadoPorBarra = true;
}
// Al apagar la barra nueva, el árbol minimizado por ella vuelve a su sitio.
watch(barraNuevaActiva, (on) => {
    if (!on && arbolMinimizadoPorBarra && arbolMin.value) {
        splitterModel.value = Math.max(arbolAnchoPrevio, 250);
        arbolMinimizadoPorBarra = false;
    }
    if (map) aplicarCapas();
});
const capas = reactive(leerCapas(props.usuarioId));
let osmBase = null;
let satBase = null;
let controlBases = null;
let tipoSatActual = null;
const crearSatelite = (tipo) =>
    L.gridLayer.googleMutant({ type: tipo, maxZoom: 21, attribution: 'Map data &copy; <a href="https://www.google.com/maps">Google</a>' });
// Aplica la elección de Capas al mapa. Con la barra apagada no se toca nada.
const aplicarCapas = () => {
    if (!map || !osmBase || !barraNuevaActiva.value) return;
    const tipo = tipoSatelite(capas);
    const satVisible = satBase && map.hasLayer(satBase);
    if (tipo !== tipoSatActual) {
        if (satBase) {
            if (satVisible) map.removeLayer(satBase);
            controlBases?.removeLayer(satBase);
        }
        satBase = crearSatelite(tipo);
        tipoSatActual = tipo;
        controlBases?.addBaseLayer(satBase, "Google Satélite");
        if (satVisible) satBase.addTo(map);
    }
    if (capas.base === "satelite" && !map.hasLayer(satBase)) { map.removeLayer(osmBase); satBase.addTo(map); map.setMaxZoom(21); }
    if (capas.base === "calles" && !map.hasLayer(osmBase)) { if (map.hasLayer(satBase)) map.removeLayer(satBase); osmBase.addTo(map); map.setMaxZoom(19); }
};
const cambiarCapas = (nuevas) => {
    Object.assign(capas, nuevas);
    guardarCapas(props.usuarioId, { ...capas });
    aplicarCapas();
};
// MR-24e Fase 1a (item roadmap #9990557): línea punteada de vista previa del snap
// contra la ruta más cercana mientras el modo "agregar NAP" está activo.
let snapLinePreview = null;
// MR-24e Fase 3a (item roadmap #9990581): capas del modo "agregar cable/troncal" — trazo en
// curso, vértices clickeados y línea punteada de vista previa del snap a extremos.
let cableDibujoLayer = null;
let cableVerticesLayer = null;
let snapCablePreview = null;
let cableClickTimer = null;
// MR-23 fase 4a (item roadmap #9990519): resaltado visual del nodo origen elegido en modo Trazar.
let trazarHighlightLayer = null;
// MR-26 Fase 4 (item roadmap #9990525): capa de cobertura comercial en vivo (Fase 1, #9990522),
// independiente de `drawnItems` (no es un objeto de BD con `dialog`, se recalcula en cada fetch).
let coberturaLayer = null;
// #2691: «Cobertura vendible» (relleno y contorno en panes propios, ver capaCoberturaVendible.js).
let coberturaVendibleLayer = null;
// MR-26 Fase 4b (item roadmap #9990527): capa "Sectores" (torres/AP sectorizados, #9990524),
// mismo criterio que coberturaLayer — geometría calculada en el cliente, no un dialog de BD.
let sectoresLayer = null;
const projects = ref([]);
let searchLayers = null;
let clientsLayers = null;
let currentClientLayer = null;
let drawControl = null;
const drawLayer = ref(null);
let layerType = null;
let tooltip = null;

const currentProject = ref(null);
const showLoading = ref(false);

// #2535 (A2): proyecto activo del usuario (A1 lo guarda en el servidor). Solo cuenta con la barra nueva.
const proyectoActivo = ref(null);
const selectorProyecto = ref(null);
let creandoProyecto = false;
watch(
    () => barraNuevaActiva.value,
    async (on) => {
        if (!on) return;
        const p = await getProyectoActivo();
        if (p !== undefined) proyectoActivo.value = p;
    },
    { immediate: true }
);
const avisoSinProyecto = () => {
    // #3083: con la barra a la vista, el aviso sale junto a ella y el selector de proyecto ya abierto (en pantalla
    // completa la barra no se ve: ahí sigue el toast). Se abre en el siguiente tic para que el mismo clic no lo cierre.
    if (barraNuevaActiva.value && selectorProyecto.value && !isFullScreen.value) {
        setTimeout(() => selectorProyecto.value?.abrir({ aviso: MENSAJE_SIN_PROYECTO }), 0);
        return;
    }
    const Toast = Swal.mixin({ toast: true, position: "top-end", timer: 6000, timerProgressBar: true, target: isFullScreen.value ? "#map" : "body" });
    Toast.fire({ icon: "info", text: MENSAJE_SIN_PROYECTO, showConfirmButton: true, confirmButtonText: BOTON_ELEGIR, confirmButtonColor: "#1E88E5" })
        .then((r) => { if (r.isConfirmed) setTimeout(() => selectorProyecto.value?.abrir(), 0); });
};
// Deja en currentProject la carpeta destino del alta (la del árbol o, con la barra nueva, el proyecto activo).
const prepararDestino = ({ avisar = true } = {}) => {
    const d = destinoDibujo({ seleccion: currentProject.value, activo: proyectoActivo.value, barraNueva: barraNuevaActiva.value });
    if (d.proyecto) {
        if (d.proyecto !== currentProject.value) currentProject.value = d.proyecto;
        if (avisar && d.aviso) message(d.aviso, "info"); // #3083: carpeta de Red → se dibuja en su gemela de Proyectos
        return true;
    }
    if (avisar && d.mensaje) avisoSinProyecto();
    return false;
};
const fijarActivo = async (id) => {
    const r = await fijarProyectoActivo(id);
    if (!r.ok) {
        message(r.mensaje, "error");
        return false;
    }
    proyectoActivo.value = r.proyecto;
    if (currentProject.value?.desdeActivo) currentProject.value = null; // el próximo alta toma el nuevo
    message(r.proyecto ? `Ahora dibujas en ${r.proyecto.name}` : "Sin proyecto activo", "info");
    return true;
};
// «Nuevo proyecto»: el mismo diálogo de carpeta de siempre, en la raíz de Proyectos; al crearla queda activa.
const nuevoProyecto = () => {
    creandoProyecto = true;
    currentObject.value = null;
    onNewComponent({ id: null, key: "project-root", classification: "project", name: "Proyectos" }, menuOptions.find((m) => m.dialog === "folder"));
};
const onCarpetaCreada = (obj) => {
    if (creandoProyecto && obj?.id) fijarActivo(obj.id);
    creandoProyecto = false;
};
const onCarpetaOculta = () => {
    dialogs.value.folder = false;
    creandoProyecto = false;
    if (currentProject.value?.key === "project-root") currentProject.value = null;
};

const objectCurrentType = ref(null);
const currentLayerOptions = ref(null);

let showTooltips = false;

const addInSerie = ref(false);
const currentName = ref(null);
const originalName = ref(null);

// MR-24e Fase 1a (item roadmap #9990557): modo "agregar NAP" — independiente de
// addInSerie (ese es otro flujo, del menú contextual). ultimoClickNap guarda el
// último punto clickeado en este modo; la Fase 1b (sub-item aparte) lo conecta al
// formulario/POST real.
const modoAgregarNap = ref(false);
const ultimoClickNap = ref(null);

// MR-24e Fase 3a (item roadmap #9990581): modo "agregar cable/troncal" — independiente de
// modoAgregarNap. tipoCableDibujo define ANTES de dibujar si el trazo es un cable estándar o
// una troncal (cambia grosor/color); verticesCable acumula los puntos clickeados del trazo en
// curso. Finalizar el trazo (Enter/doble-clic) y persistirlo es la Fase 3b (sub-item aparte).
const modoAgregarCable = ref(false);
const tipoCableDibujo = ref("cable");
const verticesCable = ref([]);

// MR-23 fase 4a (item roadmap #9990519): modo "Trazar" — clic secuencial sobre 2 nodos YA
// EXISTENTES del mapa (origen, luego destino) para crear un enlace directo entre ellos,
// consumiendo EnlacesController::store (#9990518). nodoOrigenTrazar guarda el id + posición del
// primer nodo elegido mientras se espera el segundo clic; Esc/clic derecho cancela esa espera
// sin apagar la herramienta (mismo criterio que modoAgregarCable).
const modoTrazar = ref(false);
const nodoOrigenTrazar = ref(null);

// MR-24e Fase 3b/4 (items roadmap #9990582/#9990583): dialog de alta rápida que abre
// finalizarDibujoCable() al terminar el trazo (Enter/doble-clic) y persiste contra
// CableAltaRapidaController::store (guardarCable).
const showCableDialog = ref(false);
const guardandoCable = ref(false);
const numeroHilosCable = ref(null);
// #2439: subtipo elegido en el diálogo cuando tipoCableDibujo es "ducto" (ducto | tunel).
const subtipoDucto = ref("ducto");
// #2661: botón de ducto y tipo previo a nivel de módulo para poder apagar la herramienta desde
// guardar (confirmarCableDialog) y Esc (handleKeydownDibujoCable), no solo con su segundo clic.
let ductoBtn = null;
let tipoPrevioDucto = "cable";
const esTrazoSinHilos = computed(() => ["drop", "ducto"].includes(tipoCableDibujo.value));
const tipoCableId = ref(null);
const tiposCableCatalogo = ref([]);
const opcionesTipoCable = computed(() => [
    { label: "Ninguno", value: null },
    ...tiposCableCatalogo.value.map((t) => ({ label: t.nombre, value: t.id })),
]);

// MR-24e Fase 1b (item roadmap #9990558): dialog mínimo (splitter o "Ninguno") que conecta
// el click de Fase 1a con NapAltaRapidaController::store.
const showNapDialog = ref(false);
const showAtajosAyuda = ref(false);
const showPendientesNombre = ref(false); // #1650
const showCadenaLuz = ref(false); // #1655
const showRevisionMediciones = ref(false); // #1661
const puedeRevisarMediciones = ref(false); // #1661: lo dice el servidor (403 = no es supervisor de mediciones)
const showZonasCobertura = ref(false); // #2529
const puedeAdministrarZonas = ref(false); // #2529: lo dice el servidor (puede_administrar)
window.axios.get("/mapa-red/api/mediciones/revision", { params: { solo_permiso: 1 } }).then((r) => { puedeRevisarMediciones.value = !!r.data?.puede; }).catch(() => {});
const atajosLista = [
    { teclas: "/", accion: "Buscar en el mapa" },
    { teclas: "Esc", accion: "Cerrar la ficha" },
    { teclas: "Retroceso / Alt + ←", accion: "Volver a la ficha anterior" },
    { teclas: "?", accion: "Mostrar esta ayuda" },
];
const guardandoNap = ref(false);
const tiposSplitterNap = ref([]);
const napTipoSplitterId = ref(null);
const opcionesSplitterNap = computed(() => [
    { label: "Ninguno", value: null },
    ...tiposSplitterNap.value.map((t) => ({ label: t.nombre, value: t.id })),
]);

let fullscreenBtns = null;

let serverData = null;

const loadingExport = ref({
    kml: false,
    kmz: false,
    pdf: false,
    img: false,
    loading: false,
});

// MR-22 Fase 2 (item roadmap #9990458) — panel de capas encendibles + render dependiente de zoom.
// Decisiones ya tomadas por Irving: estado inicial por capa (q3), umbrales de zoom drops>=16 /
// clientes>=17 (q2), reusar el clustering ya existente (q1, sin reconstruirlo).
// Mapeo capa lógica → `dialog` real del layer (único dato disponible hoy para distinguir tipos).
// "drops" (acometida NAP→cliente): entidad real desde el alta rápida de Drop (sesión
// 2026-10-08, DropAltaRapidaController, dialog='drop') — ya no es capa reservada vacía.
const CAPAS_MAPA_RED = [
    { key: "olt", label: "OLT", icon: "mdi-warehouse", dialogs: ["site"] },
    { key: "troncales", label: "Troncales", icon: "mdi-chart-timeline-variant", dialogs: ["route"] },
    { key: "raquetas", label: "Raquetas", icon: "mdi-lasso", dialogs: [] }, // #2781: icono sobre la troncal; no es una capa de mapared_layers
    { key: "mufas", label: "Cajas de empalme", icon: "mdi-package-variant-closed", dialogs: ["junction_box"] },
    { key: "naps", label: "Cajas de servicio", icon: "mdi-package", dialogs: ["service_box"] },
    { key: "drops", label: "Drops", icon: "mdi-vector-line", dialogs: ["drop"] },
    // #2439: ductos y túneles dibujados con la barra nueva (polilíneas, dialog ducto_tunel).
    { key: "ductos", label: "Ductos y túneles", icon: "mdi-tunnel", dialogs: ["ducto_tunel"] },
    { key: "clientes", label: "Clientes", icon: "mdi-account", dialogs: ["client"] },
    { key: "postes", label: "Postes", icon: "mdi-currency-mnt", dialogs: ["pole"] },
    // MR-26 Fase 4 (#9990525): ya NO reusa dialog='region' (ese dialog es de zonas/polígonos
    // genéricos importados de KMZ, sin relación con cobertura — 0 filas reales lo usaban así).
    // Cobertura ahora es una capa calculada en vivo (GeoJSON propio, ver cargarCapaCobertura()).
    { ...CAPA_COBERTURA_WIFI, dialogs: [] }, // #2523: «Cobertura Wi-Fi»
    { ...CAPA_COBERTURA_VENDIBLE, dialogs: [] }, // #2691: NAP con puertos libres, radio visual propio
    { ...CAPA_ZONA_COBERTURA, dialogs: [] }, // #2529: zonas comerciales, aparte de la Wi-Fi
    { ...CAPA_LIMITES_MUNICIPIO }, // #3196: límites oficiales del INEGI, apagada de fábrica
    // MR-26 Fase 4b (#9990527): sectores inalámbricos (#9990524) — capa calculada en vivo,
    // igual que cobertura (sin dialog propio en mapared_layers).
    { key: "sectores", label: "Sectores", icon: "mdi-cone", dialogs: [] },
    // #1759: cortes marcados desde una caja de servicio; apagada por defecto, se pide al encenderla.
    { key: "cortes", label: "Cortes de hilo", icon: "mdi-content-cut", dialogs: [] },
];

const CAPA_ZOOM_MIN = { drops: 16, clientes: 17, cobertura: ZOOM_MIN_COBERTURA_WIFI };

const DIALOG_A_CAPA = CAPAS_MAPA_RED.reduce((acc, capa) => {
    capa.dialogs.forEach((d) => (acc[d] = capa.key));
    return acc;
}, {});

const capasEncendidas = reactive({
    olt: true,
    troncales: true,
    raquetas: true,
    mufas: true,
    naps: true,
    drops: false,
    ductos: true,
    clientes: false,
    postes: false,
    cobertura: COBERTURA_WIFI_ENCENDIDA_POR_DEFECTO, // #2523
    coberturaVendible: COBERTURA_VENDIBLE_ENCENDIDA_POR_DEFECTO, // #2691
    zonasCobertura: ZONA_COBERTURA_ENCENDIDA_POR_DEFECTO, // #2529
    limitesMunicipio: false, // #3196
    sectores: false,
    cortes: false,
});

const capaVisiblePorEstado = (capaKey) => {
    if (!capasEncendidas[capaKey]) {
        return false;
    }
    const zoomMin = CAPA_ZOOM_MIN[capaKey];
    if (zoomMin != null && map && map.getZoom() < zoomMin) {
        return false;
    }
    return true;
};

// #2048 — «el árbol manda»: solo se pinta lo marcado en el árbol más lo que toca una ruta encendida.
// «Capas» filtra por tipo dentro de ese conjunto; nunca agrega algo que no esté en él.
// #2152: con rutas encendidas, la capa Clientes muestra (por defecto) solo los clientes de esas rutas, estén
// marcados en el árbol o no. El interruptor se recuerda por usuario.
// #2312: el mismo interruptor limita NAPs y Mufas a las cajas de esas rutas.
const idUsuario = document.querySelector('meta[name="user-id"]')?.content || null;
const almacenLocal = (() => { try { return window.localStorage; } catch (e) { return null; } })();
const soloDeRutas = ref(leerSoloDeRutas(almacenLocal, idUsuario));
const clientesFiltrados = computed(() =>
    filtroDeClientes({ activo: soloDeRutas.value, hayRutas: hayRutasEncendidas.value, clientes: clientesEncendidos.value })
);
const cajasFiltradas = computed(() =>
    filtroDeCajas({ activo: soloDeRutas.value, hayRutas: hayRutasEncendidas.value, elementos: elementosEncendidos.value })
);
const mostrarTodasTroncales = ref(false); // #2500: «Mostrar todas las troncales» (Capas); no se recuerda
const troncalesFiltradas = computed(() =>
    filtroDeTroncales({
        // #2683: también con la barra vieja (la que se ve por defecto); ahí la salida es apagar «Solo de rutas encendidas».
        activo: soloDeRutas.value,
        hayRutas: hayRutasEncendidas.value,
        mostrarTodas: mostrarTodasTroncales.value && barraNuevaActiva.value,
        // Las troncales con clic propio en el árbol entran al filtro en ambas barras (la barra vieja no pasa marcados a visiblePorRutas).
        elementos: [...elementosEncendidos.value, ...clicsPropios.value], // #2819/#3079: marcas propias (clic, carpeta, rama o recordadas), no las de otra ruta
    })
);
const marcadosAMano = computed(() => (barraNuevaActiva.value ? new Set(tickedNodes.value) : new Set())); // #2500: con la barra vieja, como hoy
const elegidos = ref(new Set()); // lo recién buscado, abierto o creado
const pasaFiltroDeRutas = (layer) =>
    visiblePorRutas(layer.properties, { clientes: clientesFiltrados.value, cajas: cajasFiltradas.value, troncales: troncalesFiltradas.value }, elegidos.value, marcadosAMano.value);
const permitidos = computed(() => {
    const deRuta = capasEncendidas.clientes ? [...(clientesFiltrados.value ?? [])] : [];
    return conjuntoPermitido(tickedNodes.value, [...elementosEncendidos.value, ...deRuta]);
});
const permitida = (key) => estaPermitida(permitidos.value, key);
const quitarCapaDibujada = (layer) => reserva.quitar(layer, map);
const quitarNoPermitidas = () => {
    if (!drawnItems) return;
    const sobran = [];
    capasDibujadas.eachLayer((l) => { if (!permitida(l.properties?.key)) sobran.push(l); });
    sobran.forEach(quitarCapaDibujada);
    // Líneas cliente–caja trazadas en la sesión: se van con su caja.
    const lineas = [];
    drawClientsServiceBox.eachLayer((l) => { if (!permitida(`layer-${l.properties?.box_id}`)) lineas.push(l); });
    lineas.forEach((l) => drawClientsServiceBox.removeLayer(l));
};
// Lo que entra por enlace, buscador, recientes o edición se MARCA en el árbol (queda visible y se puede
// desmarcar) en vez de dibujarse por fuera.
const marcarEnArbol = (nodo) => {
    const recordados = recordarElegido(elegidos.value, nodo, hayRutasEncendidas.value);
    if (recordados !== elegidos.value) {
        elegidos.value = recordados; // #2152 · #2312: lo buscado se ve aunque no sea de una ruta
        aplicarVisibilidadCapas();
    }
    if (!nodo?.key || !tienePosicion(nodo) || permitida(nodo.key)) return;
    if (!getNodeByKey(nodo.key)) mergeNodes([nodo]);
    tickedNodes.value = [...tickedNodes.value, nodo.key];
};
// #2082: la capa marcada se dibuja mientras el mapa todavía vuela hacia ella y el agrupador puede no
// pintarla; al llegar se asegura. Llamar ANTES de mover el mapa.
const pintarAlLlegar = (key) => {
    map?.once("moveend", () =>
        // el agrupador anima el cambio de zoom unos 300 ms
        setTimeout(() => {
            const capa = getLayerByKeyProperty(key);
            if (capa) reserva.repintar(capa);
        }, 500)
    );
};
// #3348 / #3350 — Postes y Clientes se pintan por área visible, sin pasar por el árbol.
let capaPorArea = null;
const avisarPorArea = (capa, aviso) => {
    const casilla = casillasCapas[capa];
    if (!casilla) return;
    let nota = casilla.parentElement.querySelector("small.capas-panel__aviso");
    if (!nota) nota = L.DomUtil.create("small", "capas-panel__aviso", casilla.parentElement);
    nota.textContent = aviso;
};
watch(
    () => [capasEncendidas.postes, capasEncendidas.clientes, clientesFiltrados.value === null],
    () => capaPorArea?.actualizar()
);
watch(permitidos, () => {
    capaPorArea?.repintar();
    quitarNoPermitidas();
    aplicarVisibilidadCapas();
    repintarCapasPropias();
});

// Con el árbol por ramas (interruptor de zona) los elementos de una ruta pueden no estar cargados: se piden
// solo los de su cuadro y se agregan solo esos, sin traer el árbol completo.
const pedidosDeRuta = new Set();
const traerNodosDeRuta = async (claves, posiciones = puntosEncendidos.value) => {
    if (!map || !zonaActiva()) return;
    const faltan = claves.filter((k) => !pedidosDeRuta.has(k) && !getNodeByKey(k));
    const puntos = faltan.map((k) => posiciones[k]).filter(Boolean);
    if (!puntos.length) return;
    faltan.forEach((k) => pedidosDeRuta.add(k));
    const data = await getZona(L.latLngBounds(puntos).pad(0.05), 20);
    const nodos = nodosPorMarcar(data?.nodes, faltan);
    if (!nodos.length) return;
    mergeNodes(nodos);
    drawLayers(nodos);
};

// El árbol se sincroniza con lo encendido: marca los elementos de la ruta y al apagarla desmarca solo esos.
const mismas = (a, b) => a.length === b.length && a.every((k, i) => k === b[i]);
watch(
    [elementosEncendidos, rutasListas, rutasCargando, tickedNodes, marcasLeidas],
    () => {
        if (!rutasListas.value || !marcasLeidas.value) return;
        const r = sincronizarMarcas({
            marcados: tickedNodes.value,
            porRuta: marcadosPorRuta.value,
            antes: tocadasPorRuta.value,
            ahora: elementosEncendidos.value,
            cargando: rutasCargando.value,
        });
        if (!mismas(r.porRuta, marcadosPorRuta.value)) marcadosPorRuta.value = r.porRuta;
        if (!mismas(r.tocadas, tocadasPorRuta.value)) tocadasPorRuta.value = r.tocadas;
        if (!mismas(r.marcados, tickedNodes.value)) tickedNodes.value = r.marcados;
        traerNodosDeRuta(elementosEncendidos.value);
    },
    { deep: true }
);

// #2061: la troncal que solo se ve por la ruta queda tenue; las hormigas mandan.
const aplicarAtenuado = (layer) =>
    atenuarCable(layer, cableSoloPorRuta(layer.properties?.key, marcadosPorRuta.value, elementosEncendidos.value));
watch(
    [marcadosPorRuta, elementosEncendidos],
    () => { if (drawnItems) capasDibujadas.eachLayer(aplicarAtenuado); },
    { deep: true }
);

const aplicarVisibilidadPorCapa = (layer) => {
    if (!permitida(layer.properties?.key)) {
        reserva.quitar(layer, map);
        return;
    }
    aplicarAtenuado(layer);
    const dialogLayer = layer.properties?.dialog;
    if (dialogLayer === "service_box") {
        // MR-20 (aplicarFiltroACapa) ya compone el toggle "naps" del panel con el filtro de
        // puertos libres; no duplicar la decisión aquí.
        aplicarFiltroACapa(layer);
        return;
    }
    const capaKey = DIALOG_A_CAPA[dialogLayer];
    if (!capaKey) {
        return; // fuera del alcance del panel (kmz/note/cupboard/building/pack/source/folder)
    }
    // #1808: apagada = fuera del mapa (sin marcador, zona de hover ni tooltip), no opacidad 0.
    reserva.aplicar(layer, capaVisiblePorEstado(capaKey) && pasaFiltroDeRutas(layer), map);
};

const aplicarVisibilidadCapas = () => {
    if (!drawnItems) {
        return;
    }
    capasDibujadas.eachLayer((layer) => aplicarVisibilidadPorCapa(layer));
};

const casillasCapas = {}; // #3115: para que la casilla siga al ojo de «Orden de capas»
watch(capasEncendidas, () => {
    aplicarVisibilidadCapas();
    Object.entries(casillasCapas).forEach(([k, chk]) => (chk.checked = !!capasEncendidas[k]));
    controlOrdenCapas?.pintar();
});
// #3031: al encender la primera ruta se encienden Drops y Clientes (el zoom mínimo se respeta); al apagar la última
// vuelven a como estaban. Snapshot solo en memoria: no escribe ninguna preferencia guardada, y si el admin tocó la
// capa a mano mientras tanto, no se le pisa.
let capasAntesDeRuta = null;
const reflejarCapaEnPanel = (key) => {
    document.querySelectorAll(`.capas-panel input[data-capa="${key}"]`).forEach((c) => (c.checked = capasEncendidas[key]));
};
watch(hayRutasEncendidas, (hay) => {
    const claves = ["drops", "clientes"];
    if (hay && !capasAntesDeRuta) {
        capasAntesDeRuta = {};
        claves.forEach((k) => { capasAntesDeRuta[k] = capasEncendidas[k]; capasEncendidas[k] = true; reflejarCapaEnPanel(k); });
    } else if (!hay && capasAntesDeRuta) {
        claves.forEach((k) => { if (capasEncendidas[k] === true) capasEncendidas[k] = capasAntesDeRuta[k]; reflejarCapaEnPanel(k); });
        capasAntesDeRuta = null;
    }
});
watch(cajasFiltradas, () => aplicarVisibilidadCapas()); // #2312: cambian las rutas o el interruptor
watch(troncalesFiltradas, () => aplicarVisibilidadCapas()); // #2500: marcar/desmarcar una troncal la enciende/apaga sola

// #3091 — «Toda la red»: marca en el árbol todo lo de las capas principales (tope por capa); el pintado por
// lotes y el diferido fuera del encuadre son los de siempre. La casilla y el texto viven en el panel Capas.
const porCapaDeLaRed = computed(() => elementosPorCapa(allNodes.value, TOPE_ENCENDIDOS));
let casillaTodaLaRed = null;
let estadoRedEl = null;
let cargandoTodaLaRed = false;
let refrescoRedPendiente = null;
const pintarControlTodaLaRed = () => {
    refrescoRedPendiente = null;
    if (!casillaTodaLaRed) return;
    if (cargandoTodaLaRed) return;
    const porCapa = porCapaDeLaRed.value;
    const marcados = new Set(tickedNodes.value);
    const estado = estadoTodaLaRed({ porCapa, marcados, encendidas: capasEncendidas });
    casillaTodaLaRed.checked = estado === "on";
    casillaTodaLaRed.indeterminate = estado === "mixto";
    const dibujadas = new Set();
    if (drawnItems) capasDibujadas.eachLayer((l) => dibujadas.add(l.properties?.key));
    estadoRedEl.textContent = textoTodaLaRed({ porCapa, marcados, dibujadas, pendientes: marcadoresPendientes, encendidas: capasEncendidas });
    estadoRedEl.style.display = estadoRedEl.textContent ? "block" : "none";
};
// Los lotes llegan de a muchos: se cuenta a lo más cada 250 ms.
const refrescarTodaLaRed = () => { refrescoRedPendiente ??= setTimeout(pintarControlTodaLaRed, 250); };
watch([tickedNodes, capasEncendidas, porCapaDeLaRed], refrescarTodaLaRed);

const alternarTodaLaRed = async (encender) => {
    cargandoTodaLaRed = true;
    casillaTodaLaRed.disabled = true;
    estadoRedEl.textContent = "Cargando la red…";
    estadoRedEl.style.display = "block";
    try {
        await asegurarArbolCompleto(); // con el árbol por ramas hace falta completo para saber qué hay
        const datos = { porCapa: porCapaDeLaRed.value, marcados: tickedNodes.value, porRuta: marcadosPorRuta.value };
        if (encender) {
            cambiarCapas({ red: true });
            CAPAS_PRINCIPALES.forEach((c) => { capasEncendidas[c.capa] = true; });
            const r = encenderTodaLaRed(datos);
            marcadosPorRuta.value = r.porRuta;
            // #3079: lo encendido por la persona pasa «Solo de rutas encendidas».
            clicsPropios.value = clicsDeMarca({ clics: clicsPropios.value, antes: tickedNodes.value, ahora: r.marcados, porRuta: r.porRuta });
            tickedNodes.value = r.marcados;
        } else {
            tickedNodes.value = apagarTodaLaRed(datos);
        }
    } catch (e) {
        console.warn("Mapa de red: no se pudo cargar toda la red", e);
        message("No se pudo cargar toda la red; intenta de nuevo", "warning");
    } finally {
        cargandoTodaLaRed = false;
        casillaTodaLaRed.disabled = false;
        refrescarTodaLaRed();
    }
};

const crearFilaTodaLaRed = (body) => {
    const fila = L.DomUtil.create("label", "capas-panel__row capas-panel__row--rutas capas-panel__row--toda-red", body);
    casillaTodaLaRed = document.createElement("input");
    casillaTodaLaRed.type = "checkbox";
    casillaTodaLaRed.addEventListener("change", () => alternarTodaLaRed(casillaTodaLaRed.checked));
    fila.appendChild(casillaTodaLaRed);
    const texto = document.createElement("span");
    texto.textContent = "Toda la red";
    fila.appendChild(texto);
    estadoRedEl = L.DomUtil.create("small", "capas-panel__estado-red", body);
    estadoRedEl.setAttribute("role", "status");
    estadoRedEl.style.display = "none";
    refrescarTodaLaRed();
};

// #2152: dibuja los clientes de las rutas que aún no están en el mapa (no recarga nada de lo ya dibujado).
const dibujarClientesDeRuta = () => {
    const filtro = clientesFiltrados.value;
    if (!drawnItems || !filtro || !capasEncendidas.clientes) return;
    const faltan = new Set(filtro);
    capasDibujadas.eachLayer((l) => faltan.delete(l.properties?.key));
    if (!faltan.size) return;
    drawLayers(allNodes.value.filter((n) => faltan.has(n.key)));
    traerNodosDeRuta([...faltan], clientesEncendidos.value); // con carga por ramas pueden no estar cargados
};
watch([clientesFiltrados, () => capasEncendidas.clientes, () => allNodes.value.length], dibujarClientesDeRuta);

// Interruptor «Solo de rutas encendidas» (troncales, cajas, clientes y zona de cobertura; #2683), tras las capas: solo aparece con rutas encendidas.
let filaSoloRutas = null;
const pintarFilaSoloRutas = () => {
    if (!filaSoloRutas) return;
    filaSoloRutas.fila.style.display = hayRutasEncendidas.value ? "" : "none";
    const n = Object.keys(clientesEncendidos.value).length;
    filaSoloRutas.conteo.textContent = `Troncales, cajas, clientes y zona de cobertura (${n} ${n === 1 ? "cliente" : "clientes"} en el mapa)`; // #2683
};
// #3035: al apagar la última ruta el mapa regresa a lo que había antes de encenderla (sin troncales nuevas).
let troncalesAntesDeRuta = null;
watch(hayRutasEncendidas, (hay) => {
    if (hay) {
        if (troncalesAntesDeRuta === null) troncalesAntesDeRuta = [...tickedNodes.value];
        return;
    }
    if (troncalesAntesDeRuta === null) return;
    const quitar = new Set(troncalesAQuitarAlApagar({
        marcados: tickedNodes.value, antes: troncalesAntesDeRuta, clics: clicsPropios.value, porRuta: marcadosPorRuta.value,
        esTroncal: (k) => getNodeByKey(k)?.dialog === "route",
    }));
    troncalesAntesDeRuta = null;
    if (quitar.size) tickedNodes.value = tickedNodes.value.filter((k) => !quitar.has(k));
});
watch([hayRutasEncendidas, clientesEncendidos], () => {
    if (!hayRutasEncendidas.value) elegidos.value = new Set();
    pintarFilaSoloRutas();
});
const crearFilaSoloRutas = (body) => {
    const fila = L.DomUtil.create("label", "capas-panel__row capas-panel__row--rutas", body);
    const chk = document.createElement("input");
    chk.type = "checkbox";
    chk.checked = soloDeRutas.value;
    chk.addEventListener("change", () => {
        elegidos.value = new Set();
        soloDeRutas.value = chk.checked;
        guardarSoloDeRutas(almacenLocal, idUsuario, chk.checked);
        aplicarVisibilidadCapas();
    });
    fila.appendChild(chk);
    const texto = document.createElement("span");
    texto.innerHTML = "Solo de rutas encendidas<small></small>";
    fila.appendChild(texto);
    filaSoloRutas = { fila, conteo: texto.querySelector("small") };
    pintarFilaSoloRutas();
};

// MR flujo animado Fase 3a (item roadmap #9990759): viewport culling. Las polylines con
// clase enlace-fibra que quedan FUERA del viewport actual reciben "sin-animar" (CSS,
// mapared-enlace-fibra.css, animation:none) para no gastar CPU animando algo que no se ve.
// Guard de performance: con el flujo animado apagado (props.flujoAnimadoEnabled=false) no
// existe ninguna capa con esa clase — salir antes de recorrer las capas del mapa.
// M2 F1c (#1545), paso 1 con flag "mapared-zona" apagado: al mover el mapa mide lo que
// costaría pintar solo la zona visible (KB, ms, puntos) en window.__maparedZona. No pinta
// ni cambia nada de lo que se ve; sirve para el antes/después de la compuerta #1320.
// #1549: un AbortController por petición (se aborta la anterior) y debounce de 300 ms en moveend.
// M2 F1c paso 2 (#1546): con el interruptor mapared-zona prendido el árbol carga por ramas y la zona visible
// trae los nodos que aún faltan. #2048: la zona no pinta nada fuera del conjunto permitido (los círculos con
// conteo resumían todo lo del cuadro, así que ya no se dibujan).
const pintarZona = (data) => {
    if (!map || !data || data.mode === "grid") {
        return;
    }
    const nodos = data.nodes ?? [];
    // Los nodos se mezclan en allNodes (sin duplicar): buscador, ficha y arrastre los encuentran.
    mergeNodes(nodos);
    // Solo se dibuja lo que aún no está en el mapa (no repetir manejadores de clic).
    drawLayers(nodos.filter((n) => permitida(n.key) && !getLayerByKeyProperty(n.key) && dibujable(n)));
};

// La lista de proyectos del diálogo «Cliente a proyecto» necesita todos los nodos.
watch(
    () => dialogs.value.client_to_project,
    async (abierto) => {
        if (abierto && zonaActiva()) {
            await asegurarArbolCompleto();
            projects.value = allNodes.value.slice();
        }
    }
);

let zonaAbort = null;
let zonaTimer = null;
const medirZona = async () => {
    if (!map || !zonaActiva()) {
        return;
    }
    if (zonaAbort) {
        zonaAbort.abort();
    }
    const ctl = (zonaAbort = new AbortController());
    const t0 = performance.now();
    const data = await getZona(map.getBounds(), map.getZoom(), ctl.signal);
    if (zonaAbort === ctl) {
        zonaAbort = null;
    }
    // undefined = cancelada, null = error: en ambos casos se conserva lo ya medido.
    if (!data) {
        return;
    }
    pintarZona(data);
    window.__maparedZona = {
        mode: data.mode,
        truncated: !!data.truncated,
        items: (data.nodes ?? data.cells ?? []).length,
        kb: Math.round(JSON.stringify(data).length / 1024),
        ms: Math.round(performance.now() - t0),
        zoom: map.getZoom(),
    };
};

const aplicarViewportCulling = () => {
    if (!map || !props.flujoAnimadoEnabled) {
        return;
    }
    const viewBounds = map.getBounds();
    map.eachLayer((layer) => {
        const path =
            layer._path ||
            (typeof layer.getElement === "function" ? layer.getElement() : null);
        if (
            !path ||
            !path.classList.contains("enlace-fibra") ||
            typeof layer.getBounds !== "function"
        ) {
            return;
        }
        if (viewBounds.intersects(layer.getBounds())) {
            L.DomUtil.removeClass(path, "sin-animar");
        } else {
            L.DomUtil.addClass(path, "sin-animar");
        }
    });
};

// MR flujo animado Fase 3b (item roadmap #9990760): estado "congelado" unificado — 3
// disparadores independientes (zoom bajo, pestaña oculta, botón manual) que solo pueden
// PRENDER su propia bandera, nunca apagar la de otro. Solo "manual" se persiste (zoom/oculto
// son transitorios y se recalculan solos en el próximo zoomend/visibilitychange real).
const congeladoRazones = reactive({
    zoom: false,
    oculto: false,
    manual: false,
    fps: false,
    nodos: false,
});

// Aplica/quita la clase "congelado" sobre el contenedor del mapa (mismo div de L.map("map", ...))
// según si ALGUNA razón está activa (OR). La regla CSS ya existe en
// mapared-enlace-fibra.css:59 (.congelado .enlace-fibra { animation-play-state: paused }).
const aplicarCongelado = () => {
    if (!map) {
        return;
    }
    const activo =
        congeladoRazones.zoom ||
        congeladoRazones.oculto ||
        congeladoRazones.manual ||
        congeladoRazones.fps ||
        congeladoRazones.nodos;
    if (activo) {
        L.DomUtil.addClass(map.getContainer(), "congelado");
    } else {
        L.DomUtil.removeClass(map.getContainer(), "congelado");
    }
};

const handleVisibilityChangeFlujoAnimado = () => {
    congeladoRazones.oculto = document.hidden;
    aplicarCongelado();
};

// MR flujo animado Fase 3c (item roadmap #9990761): auto-congelado por rendimiento, sobre el
// mismo mecanismo de razones de la Fase 3b (#9990760). Dos disparadores nuevos, AMBOS con
// auto-descongelado (a diferencia de "manual", que solo el usuario apaga): FPS<30 sostenido 2s
// seguidos, o >200 nodos con la animación activa (cuenta ".enlace-fibra:not(.sin-animar)" dentro
// del contenedor del mapa — el mismo criterio que usa el viewport culling de la Fase 3a para
// decidir qué queda animado). Umbrales y regla "auto-congelar" ya aprobados por Irving (q1 del
// item padre #9990741).
const FPS_UMBRAL_CONGELADO = 30;
const FPS_SOSTENIDO_MS = 2000;
const NODOS_ANIMADOS_UMBRAL = 200;
let monitorRendimientoRafId = null;
let monitorFrames = 0;
let monitorVentanaInicio = 0;
let monitorFpsBajoDesde = null;

const contarNodosAnimados = () => {
    if (!map) {
        return 0;
    }
    return map.getContainer().querySelectorAll(".enlace-fibra:not(.sin-animar)").length;
};

const medirRendimientoFlujoAnimado = (timestamp) => {
    if (!props.flujoAnimadoEnabled) {
        // El flag se apagó (o el componente se desmontó) — no reprograma el siguiente frame.
        monitorRendimientoRafId = null;
        return;
    }
    monitorFrames += 1;
    if (!monitorVentanaInicio) {
        monitorVentanaInicio = timestamp;
    }
    const transcurridoMs = timestamp - monitorVentanaInicio;
    if (transcurridoMs >= 1000) {
        const fpsActual = (monitorFrames * 1000) / transcurridoMs;
        monitorFrames = 0;
        monitorVentanaInicio = timestamp;

        if (fpsActual < FPS_UMBRAL_CONGELADO) {
            if (monitorFpsBajoDesde === null) {
                monitorFpsBajoDesde = timestamp;
            } else if (
                timestamp - monitorFpsBajoDesde >= FPS_SOSTENIDO_MS &&
                !congeladoRazones.fps
            ) {
                congeladoRazones.fps = true;
                aplicarCongelado();
            }
        } else {
            monitorFpsBajoDesde = null;
            if (congeladoRazones.fps) {
                congeladoRazones.fps = false;
                aplicarCongelado();
            }
        }

        const excesoNodos = contarNodosAnimados() > NODOS_ANIMADOS_UMBRAL;
        if (excesoNodos !== congeladoRazones.nodos) {
            congeladoRazones.nodos = excesoNodos;
            aplicarCongelado();
        }
    }
    monitorRendimientoRafId = requestAnimationFrame(medirRendimientoFlujoAnimado);
};

const iniciarMonitorRendimientoFlujoAnimado = () => {
    if (!props.flujoAnimadoEnabled || monitorRendimientoRafId !== null) {
        return;
    }
    monitorFrames = 0;
    monitorVentanaInicio = 0;
    monitorFpsBajoDesde = null;
    monitorRendimientoRafId = requestAnimationFrame(medirRendimientoFlujoAnimado);
};

const detenerMonitorRendimientoFlujoAnimado = () => {
    if (monitorRendimientoRafId !== null) {
        cancelAnimationFrame(monitorRendimientoRafId);
        monitorRendimientoRafId = null;
    }
};

// MR-26 Fase 4 (item roadmap #9990525) — capa "Cobertura Wi-Fi" (#2523) en vivo (Fase 1, #9990522). Se
// refetch cada vez que se enciende el toggle (no se cachea) para que ocupar el último puerto
// libre de una NAP la haga desaparecer al re-encender la capa (DoD del item padre #962).
// #2682: «Cobertura Wi-Fi» = señal de la ONU de cada cliente (la caja no emite Wi-Fi): un círculo con
// degradado por cliente con ONU, en UN solo canvas. Se pide al encenderla; respeta «Solo de rutas
// encendidas» (clientesFiltrados) y el «Radio de señal (m)» (#2525). La de por caja es «Cobertura vendible».
let coberturaWifiPuntos = [];
// #2525: radio de dibujo propio («Radio de señal (m)»), no el de la consulta vendible.
const radioSenalM = ref(RADIO_SENAL_INICIAL_M);
const pintarCobertura = () => {
    coberturaLayer?.setDatos({ puntos: coberturaWifiPuntos, filtro: clientesFiltrados.value ?? null, radio: radioSenalM.value });
};
const cargarCapaCobertura = async () => {
    if (!map) return;
    if (!coberturaLayer) coberturaLayer = crearCapaCoberturaWifi(L);
    if (!map.hasLayer(coberturaLayer)) coberturaLayer.addTo(map);
    const data = await getCoberturaWifi();
    coberturaWifiPuntos = data?.puntos ?? [];
    if (capasEncendidas.cobertura) pintarCobertura();
};
watch([clientesFiltrados, radioSenalM], pintarCobertura);

watch(
    () => capasEncendidas.cobertura,
    (encendida) => {
        if (encendida) {
            cargarCapaCobertura();
        } else if (coberturaLayer && map?.hasLayer(coberturaLayer)) {
            map.removeLayer(coberturaLayer);
        }
    }
);

// #2691 — capa «Cobertura vendible»: mismo endpoint que la Wi-Fi (NAP con >=1 puerto nap_salida libre),
// pedido aparte al encenderla para no depender de que la Wi-Fi esté prendida. Cada NAP lleva un círculo
// con «Radio vendible (m)». El relleno va opaco en un pane con opacidad propia (los traslapes no se
// oscurecen) y el contorno en otro pane; ninguno es interactivo para no tapar cajas ni clientes.
let coberturaVendibleDatos = null;
const radioVendibleM = ref(RADIO_VENDIBLE_INICIAL_M);
const cargarCapaCoberturaVendible = async () => {
    coberturaVendibleDatos = null;
    coberturaVendibleLayer?.clearLayers();
    coberturaVendibleDatos = await getCoberturaCapa();
    pintarCoberturaVendible();
};
const pintarCoberturaVendible = () => {
    if (!coberturaVendibleLayer || !capasEncendidas.coberturaVendible) {
        return;
    }
    coberturaVendibleLayer.clearLayers();
    const centros = centrosVendibles(filtrarCobertura(coberturaVendibleDatos?.features, permitidos.value));
    centros.forEach(({ lat, lng }) => {
        L.circle([lat, lng], {
            pane: PANE_RELLENO_VENDIBLE,
            radius: radioVendibleM.value,
            stroke: false,
            fillColor: COLOR_COBERTURA_VENDIBLE,
            fillOpacity: 1,
            interactive: false,
        }).addTo(coberturaVendibleLayer);
        L.circle([lat, lng], {
            pane: PANE_CONTORNO_VENDIBLE,
            radius: radioVendibleM.value,
            color: COLOR_COBERTURA_VENDIBLE,
            weight: CONTORNO_VENDIBLE.weight,
            opacity: CONTORNO_VENDIBLE.opacity,
            fill: false,
            interactive: false,
        }).addTo(coberturaVendibleLayer);
    });
};
watch(
    () => capasEncendidas.coberturaVendible,
    (encendida) => (encendida ? cargarCapaCoberturaVendible() : coberturaVendibleLayer?.clearLayers())
);

// #2529 (Z1) — capa de zonas de cobertura comerciales: solo contorno y relleno suave con el color por
// estado, a cualquier zoom. #2684: con «Solo de rutas encendidas» y una ruta encendida, solo las zonas
// que contienen sus cajas o clientes; los borradores ya no se pintan aquí (solo en la administración).
// Se pide al encenderla y al cambiar algo en la administración.
let zonasCoberturaLayer = null;
let ordenCapasMapa = null; // #3115
let ordenCapasElegido = null; // #3115: se guarda por usuario
let controlOrdenCapas = null; // #3115
const cambiarOrdenCapas = (orden) => {
    ordenCapasElegido = orden;
    guardarOrden(props.usuarioId, orden);
    ordenCapasMapa?.poner(orden);
    controlOrdenCapas?.pintar();
};
let zonasCoberturaDatos = null;
const cargarCapaZonasCobertura = async () => {
    zonasCoberturaDatos = await getZonasCobertura();
    puedeAdministrarZonas.value = !!zonasCoberturaDatos?.puede_administrar;
    pintarZonasCobertura();
};
const pintarZonasCobertura = () => {
    if (!zonasCoberturaLayer) {
        return;
    }
    zonasCoberturaLayer.clearLayers();
    if (!capasEncendidas.zonasCobertura) {
        return;
    }
    const features = zonasDeRutas(zonasVisibles(zonasCoberturaDatos?.features), {
        activo: soloDeRutas.value && hayRutasEncendidas.value,
        // #2677: la zona de una ruta es la de sus clientes; las cajas del trayecto (troncal) cruzan zonas ajenas y solo cuentan si no hay clientes.
        puntos: Object.keys(clientesEncendidos.value ?? {}).length ? Object.values(clientesEncendidos.value) : Object.values(puntosEncendidos.value ?? {}),
    });
    L.geoJSON({ type: "FeatureCollection", features }, {
        pane: PANE_ZONAS_COBERTURA.nombre, // #3113: debajo de los trazos y sin eventos
        interactive: false,
        style: (feature) => estiloZona(feature.properties),
        onEachFeature: (feature, layer) => layer.bindPopup(popupZona(feature.properties)),
    }).addTo(zonasCoberturaLayer);
};
watch(
    () => capasEncendidas.zonasCobertura,
    (encendida) => (encendida ? cargarCapaZonasCobertura() : zonasCoberturaLayer?.clearLayers())
);
watch([soloDeRutas, hayRutasEncendidas, puntosEncendidos, clientesEncendidos], () => pintarZonasCobertura()); // #2684

// #3196 — capa «Municipios»: el aviso («sin datos», «acerca el mapa») va junto a su casilla.
let limitesMunicipio = null;
const avisarLimitesMunicipio = (texto) => {
    const casilla = casillasCapas[CAPA_LIMITES_MUNICIPIO.key];
    if (!casilla) return;
    let nota = casilla.parentElement.querySelector("small.capas-panel__conteo");
    if (!nota) nota = L.DomUtil.create("small", "capas-panel__conteo", casilla.parentElement);
    nota.textContent = texto;
};
watch(
    () => capasEncendidas.limitesMunicipio,
    (encendida) => limitesMunicipio?.poner(encendida)
);

// MR-26 Fase 4b (item roadmap #9990527) — capa "Sectores" en vivo (backend #9990524). El
// endpoint devuelve un Feature Point por sector (lat/lng + azimut/apertura/alcance/altura);
// aquí se aproxima cada uno a un cono/triángulo con turf.sector (sin física de RF, solo
// geometría — mismo criterio "aproximación visual" que usó MapaRedCoberturaService en Fase 1).
// Igual que cobertura: se refetch cada vez que se enciende el toggle, no se cachea.
let sectoresDatos = null;
const cargarCapaSectores = async () => {
    sectoresDatos = null;
    sectoresLayer?.clearLayers();
    sectoresDatos = await getSectoresCapa();
    pintarSectores();
};
const pintarSectores = () => {
    if (!sectoresLayer || !capasEncendidas.sectores) {
        return;
    }
    sectoresLayer.clearLayers();
    if (!sectoresDatos?.features?.length) {
        return;
    }
    const puntos = allNodes.value
        .filter((n) => permitidos.value.has(n.key) && n.coords?.lat != null)
        .map((n) => [Number(n.coords.lat), Number(n.coords.lng)]);
    filtrarSectores(sectoresDatos.features, puntos).forEach((feature) => {
        const [lng, lat] = feature.geometry?.coordinates ?? [];
        const {
            nombre,
            azimut_grados,
            apertura_grados,
            alcance_metros,
            altura_metros,
        } = feature.properties ?? {};
        if (lat == null || lng == null || !alcance_metros) {
            return;
        }
        const azimut = azimut_grados ?? 0;
        const apertura = apertura_grados ?? 360;
        const cono = turfSector(
            [lng, lat],
            alcance_metros,
            azimut - apertura / 2,
            azimut + apertura / 2,
            { units: "meters" }
        );
        L.geoJSON(cono, {
            style: {
                color: "#aa00ff",
                weight: 1,
                fillColor: "#aa00ff",
                fillOpacity: 0.2,
            },
        })
            .bindPopup(
                `<b>${nombre ?? "Sector"}</b><br>Azimut: ${azimut}°<br>Apertura: ${apertura}°<br>Alcance: ${alcance_metros} m${
                    altura_metros ? `<br>Altura: ${altura_metros} m` : ""
                }`
            )
            .addTo(sectoresLayer);
    });
};

watch(
    () => capasEncendidas.sectores,
    (encendida) => {
        if (encendida) {
            cargarCapaSectores();
        } else if (sectoresLayer) {
            sectoresLayer.clearLayers();
        }
    }
);

const crearControlCapas = () => {
    const CapasControl = L.Control.extend({
        options: { position: "topright" },
        onAdd: function () {
            const container = L.DomUtil.create(
                "div",
                "leaflet-bar capas-panel"
            );
            L.DomEvent.disableClickPropagation(container);
            L.DomEvent.disableScrollPropagation(container);

            const header = L.DomUtil.create(
                "div",
                "capas-panel__header",
                container
            );
            header.innerHTML =
                '<i class="mdi mdi-layers-outline"></i><span>Capas</span><i class="mdi mdi-chevron-up capas-panel__chevron"></i>';
            const body = L.DomUtil.create("div", "capas-panel__body", container);

            crearFilaTodaLaRed(body);

            CAPAS_MAPA_RED.forEach((capa) => {
                const row = L.DomUtil.create("label", "capas-panel__row", body);
                const checkbox = document.createElement("input");
                checkbox.type = "checkbox";
                checkbox.checked = capasEncendidas[capa.key];
                checkbox.dataset.capa = capa.key; // #3031: para reflejar el encendido automático
                checkbox.addEventListener("change", () => {
                    capasEncendidas[capa.key] = checkbox.checked;
                });
                row.appendChild(checkbox);
                casillasCapas[capa.key] = checkbox;
                const text = document.createElement("span");
                const zoomMin = CAPA_ZOOM_MIN[capa.key];
                text.innerHTML = `<i class="mdi ${capa.icon}"></i> ${capa.label}${
                    zoomMin ? ` <small>(zoom&nbsp;≥&nbsp;${zoomMin})</small>` : ""
                }`;
                row.appendChild(text);
                if (CAPAS_CONTEO.some((c) => c.capa === capa.key)) {
                    conteosCapas[capa.key] = L.DomUtil.create("small", "capas-panel__conteo", row); // #3100
                }
                if (capa.key === "cobertura") {
                    // #2525: junto a «Cobertura Wi-Fi»; solo cambia el dibujo, no la consulta vendible.
                    const filaRadio = L.DomUtil.create("label", "capas-panel__row capas-panel__row--rutas capas-panel__row--radio-senal", body);
                    const txtRadio = document.createElement("span");
                    txtRadio.textContent = "Radio de señal (m)";
                    filaRadio.appendChild(txtRadio);
                    const inpRadio = document.createElement("input");
                    inpRadio.type = "number";
                    inpRadio.min = String(RADIO_SENAL_MIN_M);
                    inpRadio.max = String(RADIO_SENAL_MAX_M);
                    inpRadio.step = "5";
                    inpRadio.value = String(radioSenalM.value);
                    inpRadio.className = "capas-panel__radio-senal";
                    inpRadio.addEventListener("change", () => {
                        radioSenalM.value = normalizarRadioSenal(inpRadio.value);
                        inpRadio.value = String(radioSenalM.value);
                        pintarCobertura();
                    });
                    filaRadio.appendChild(inpRadio);
                }
                if (capa.key === CAPA_COBERTURA_VENDIBLE.key) {
                    // #2691: radio propio de «Cobertura vendible», independiente de «Radio de señal (m)».
                    const filaRadioV = L.DomUtil.create("label", "capas-panel__row capas-panel__row--rutas capas-panel__row--radio-senal", body);
                    const txtRadioV = document.createElement("span");
                    txtRadioV.textContent = "Radio vendible (m)";
                    filaRadioV.appendChild(txtRadioV);
                    const inpRadioV = document.createElement("input");
                    inpRadioV.type = "number";
                    inpRadioV.min = String(RADIO_VENDIBLE_MIN_M);
                    inpRadioV.max = String(RADIO_VENDIBLE_MAX_M);
                    inpRadioV.step = "50";
                    inpRadioV.value = String(radioVendibleM.value);
                    inpRadioV.className = "capas-panel__radio-senal";
                    inpRadioV.addEventListener("change", () => {
                        radioVendibleM.value = normalizarRadioVendible(inpRadioV.value);
                        inpRadioV.value = String(radioVendibleM.value);
                        pintarCoberturaVendible();
                    });
                    filaRadioV.appendChild(inpRadioV);
                }
                if (capa.key === "troncales") {
                    // #2500: junto a Troncales; solo tiene efecto con rutas encendidas.
                    const filaTodas = L.DomUtil.create("label", "capas-panel__row capas-panel__row--rutas capas-panel__row--todas-troncales", body);
                    const chkTodas = document.createElement("input");
                    chkTodas.type = "checkbox";
                    chkTodas.checked = mostrarTodasTroncales.value;
                    chkTodas.addEventListener("change", () => { mostrarTodasTroncales.value = chkTodas.checked; });
                    filaTodas.appendChild(chkTodas);
                    const txtTodas = document.createElement("span");
                    txtTodas.textContent = "Mostrar todas las troncales";
                    filaTodas.appendChild(txtTodas);
                }
            });
            // #3100: capas sin identificador en los datos; solo informan.
            CAPAS_CONTEO.filter((c) => c.sinDato).forEach((c) => {
                const row = L.DomUtil.create("label", "capas-panel__row capas-panel__row--sin-dato", body);
                row.title = "Los elementos todavía no distinguen esta capa";
                L.DomUtil.create("span", "", row).textContent = c.nombre;
                conteosCapas[c.capa] = L.DomUtil.create("small", "capas-panel__conteo", row);
            });
            pintarConteos();
            crearFilaSoloRutas(body);

            // #3115: «Orden de capas»; el ojo y las casillas de arriba son el mismo estado.
            if (props.ordenCapasEnabled) {
                ordenCapasElegido = leerOrden(props.usuarioId);
                controlOrdenCapas = crearControlOrdenCapas(body, {
                    capas: capasEncendidas,
                    leer: () => ordenCapasElegido,
                    cambiar: cambiarOrdenCapas,
                });
            }

            // #1809: color de las cajas (NAP) y leyenda.
            const filaColor = L.DomUtil.create("label", "capas-panel__row", body);
            filaColor.innerHTML = "<span>Color de cajas</span>";
            const sel = document.createElement("select");
            sel.innerHTML =
                '<option value="semaforo">Ocupación / salud</option><option value="zona">Por zona PON</option><option value="puerto">Por puerto de salida</option>';
            sel.value = modoColorCajas.value;
            sel.addEventListener("change", () => cambiarModoColorCajas(sel.value));
            filaColor.appendChild(sel);
            const filaLey = L.DomUtil.create("label", "capas-panel__row", body);
            const chkLey = document.createElement("input");
            chkLey.type = "checkbox";
            chkLey.checked = leyendaCajasVisible.value;
            chkLey.addEventListener("change", () => {
                leyendaCajasVisible.value = chkLey.checked;
                pintarLeyendaCajas();
            });
            filaLey.appendChild(chkLey);
            filaLey.insertAdjacentHTML("beforeend", "<span>Leyenda de colores</span>");

            // #3069: color de la línea fija de la ruta encendida según el tamaño del cable (tabla editable).
            const filaTamanos = L.DomUtil.create("div", "capas-panel__tamanos", body);
            cargarColoresTamano(axios).then((tabla) => {
                filaTamanos.innerHTML = `<b>Tamaño de cable (ruta encendida)</b><div>${leyendaTamanos(tabla)}</div>`;
            });

            header.addEventListener("click", () => {
                const abierto = body.style.display !== "none";
                body.style.display = abierto ? "none" : "flex";
                header
                    .querySelector(".capas-panel__chevron")
                    ?.classList.toggle("mdi-chevron-up", !abierto);
                header
                    .querySelector(".capas-panel__chevron")
                    ?.classList.toggle("mdi-chevron-down", abierto);
            });

            return container;
        },
    });
    new CapasControl().addTo(map);

    const LeyendaControl = L.Control.extend({
        options: { position: "bottomright" },
        onAdd: function () {
            leyendaCajasEl = L.DomUtil.create("div", "leaflet-bar leyenda-cajas");
            leyendaCajasEl.style.display = "none";
            L.DomEvent.disableClickPropagation(leyendaCajasEl);
            return leyendaCajasEl;
        },
    });
    new LeyendaControl().addTo(map);
};

onBeforeMount(async () => {
    serverData = await getMapRenderConfig();
    cargarGoogleMaps(serverData.api_key);
});

onMounted(async () => {
    permissons.data = new Permission(await allViewHasPermission());
    addAllPermissions(permissons.data);
    setFlujoAnimadoConfig({
        enabled: props.flujoAnimadoEnabled,
        pilotRouteId: props.flujoAnimadoPilotRouteId || null,
        pilots: props.flujoAnimadoPilots,
    });
    initMap();
});

// #3090: aparte del watch porque «Guardar ruta» cambia tipo y carpeta con el trazo ya hecho.
const armarOpcionesDeCapa = (n) => {
    currentLayerOptions.value =
        n && currentProject.value
            ? {
                  project_id: currentProject.value.id,
                  leflet_id: n._leaflet_id,
                  color: layerType === "marker" ? "#5bc0de" : n.options.color,
                  icon_color: layerType === "marker" ? "#FFFFFF" : null,
                  coords: layerType === "marker" ? n._latlng : n._latlngs,
                  type: layerType,
                  weight: n.options.weight,
                  distance:
                      Math.round(
                          length(n.toGeoJSON(), { units: "meters" }) * 100
                      ) / 100,
                  ...objectCurrentType.value,
              }
            : null;
};
watch(drawLayer, armarOpcionesDeCapa);


// #3090 — al terminar de trazar: diálogo «Guardar ruta» antes del formulario del tipo.
const guardarRuta = ref(null);

const abrirGuardarRuta = async (layer) => {
    const coords = layerType === "marker" ? layer.getLatLng() : layer.getLatLngs();
    const punto = puntoDelTrazo(coords);
    const vecinos = [];
    capasDibujadas.eachLayer((c) => c.properties && vecinos.push(c.properties));
    const tipos = TIPOS_POR_TRAZO[layerType].filter((t) => permissons.data.canView(`maps_${t}_add`));
    const datos = {
        tipo: objectCurrentType.value.dialog,
        tipos,
        zona: "",
        tramo: sugerirTramo(punto, vecinos),
        carpeta: currentProject.value ? { id: currentProject.value.id, name: currentProject.value.name } : null,
    };
    guardarRuta.value = datos;
    const zonas = await getZonasCobertura();
    // Si mientras llegaban las zonas se canceló o se trazó otra cosa, no se toca.
    if (drawLayer.value !== layer || !guardarRuta.value) return;
    guardarRuta.value = { ...guardarRuta.value, zona: sugerirZona(punto, zonas?.features, vecinos) };
};

const continuarGuardado = ({ tipo, zona, tramo, carpeta }) => {
    guardarRuta.value = null;
    objectCurrentType.value = menuOptions.find((m) => m.dialog === tipo);
    if (carpeta && carpeta.id !== currentProject.value?.id) currentProject.value = nodoDeProyecto(carpeta);
    saveObject.extrasAlta = { dialog: tipo, zona, tramo };
    armarOpcionesDeCapa(drawLayer.value);
    dialogs.value[tipo] = true;
};

// MR-22 Fase 3a (item roadmap #9990515): `currentMarker` (mapUtils.js) ya se actualiza en
// cada click sobre una capa del mapa (createLayerFromObject) — aquí solo se deriva el id
// (campo `key`) del nodo seleccionado, para que deriveThreeLevelTree() y el panel lateral de
// la siguiente fase lo consuman sin depender del objeto completo de la capa.
watch(currentMarker, (marker) => {
    selectedNodeId.value = marker?.key ?? null;
});

watch(addInSerie, (n) => {
    if (n) {
        document.getElementsByClassName("leaflet-draw-draw-marker")[0].click();
    } else {
        const btn = document.querySelector(
            ".leaflet-draw-actions a:first-child"
        );
        if (btn) {
            btn.click();
        }
    }
});

const initMap = async () => {
    let latitude = null,
        longitude = null,
        zoom = null;
    if (serverData) {
        latitude = parseFloat(serverData.latitude);
        longitude = parseFloat(serverData.longitude);
        zoom = serverData.zoom;
    }

    map = L.map("map", {
        center: [latitude ?? 23.6345, longitude ?? -102.5528],
        zoom: zoom ?? 5,
        minZoom: 5,
        maxZoom: 19,
        zoomControl: false,
    });
    vigilarTamanoMapa(map.getContainer()); // #2702

    const lastZoom = getFromLocalStorage("map-zoom");
    const mapCenter = getFromLocalStorage("map-center");
    if (lastZoom && mapCenter) {
        map.setView(JSON.parse(mapCenter), lastZoom);
    }

    const osmLayer = L.tileLayer(
        "https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png",
        {
            maxZoom: 19,
            attribution:
                '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            crossOrigin: true,
        }
    );

    const googleSatLayer = L.gridLayer.googleMutant({
        type: barraNuevaActiva.value ? tipoSatelite(capas) : "hybrid",
        maxZoom: 21,
        attribution:
            'Map data &copy; <a href="https://www.google.com/maps">Google</a>',
    });

    const baseLayers = {
        "Open Street Map": osmLayer,
        "Google Satélite": googleSatLayer,
    };

    osmBase = osmLayer;
    satBase = googleSatLayer;
    tipoSatActual = barraNuevaActiva.value ? tipoSatelite(capas) : "hybrid";
    if (barraNuevaActiva.value && capas.base === "satelite") googleSatLayer.addTo(map);
    else osmLayer.addTo(map);

    // #1947 BEGIN — rutas encendidas (completas, persistentes) en el mapa; toda la lógica vive en useRutasEncendidasMapa.js
    rutasEncendidas = montarRutasEncendidasMapa(L, map, { axios, aviso: (t) => message(t, "warning"), oscuro: () => darkMode.value });
    // #1947 END

    // MR-16 Fase 2a (#9990495): capa togglable con el trazo de ruta a OLT del enlace
    // seleccionado (vacía hasta que se pida un trazo).
    trazoLayer = L.layerGroup().addTo(map);

    // #1948: pintor de grupos del árbol lateral (lotes, tope y detalle por zoom)
    arbol1948Pintor = crearPintor(L, map, {
        onCambio: (e) => (arbol1948Estado.value = e),
        onTope: (n) =>
            (arbol1948Aviso.value = `Hay demasiados elementos encendidos: se muestran los primeros ${n}. Apaga algún grupo o acércate para ver más.`),
    });

    // MR-24e Fase 3a (#9990581): capa de vértices del trazo en curso del modo "agregar
    // cable/troncal" (el propio trazo se pinta con cableDibujoLayer, creada al primer vértice).
    cableVerticesLayer = L.layerGroup().addTo(map);

    // MR-26 Fase 4 (#9990525): capa de cobertura comercial, controlada por el checkbox
    // "Cobertura Wi-Fi" del panel propio (capas-panel), no por este control nativo de Leaflet.
    coberturaLayer = null;
    if (capasEncendidas.cobertura) {
        cargarCapaCobertura();
    }

    // #2691: «Cobertura vendible» debajo de los trazos (overlayPane = 400) y sin eventos.
    [[PANE_RELLENO_VENDIBLE, 380, PANE_RELLENO_OPACIDAD], [PANE_CONTORNO_VENDIBLE, 381, 1]].forEach(([nombre, z, opacidad]) => {
        const pane = map.getPane(nombre) || map.createPane(nombre);
        pane.style.zIndex = String(z);
        pane.style.opacity = String(opacidad);
        pane.style.pointerEvents = "none";
    });
    coberturaVendibleLayer = L.layerGroup().addTo(map);
    if (capasEncendidas.coberturaVendible) {
        cargarCapaCoberturaVendible();
    }

    // #2529: zonas de cobertura comerciales (casilla propia en Capas). Se piden al cargar el mapa
    // para saber si se muestra el botón de administración.
    // #3113: pane propio debajo de rutas, cajas y puntos, sin eventos (las zonas ya no se quedan con el clic).
    const paneZonas = map.getPane(PANE_ZONAS_COBERTURA.nombre) || map.createPane(PANE_ZONAS_COBERTURA.nombre);
    paneZonas.style.zIndex = String(PANE_ZONAS_COBERTURA.zIndex);
    paneZonas.style.pointerEvents = "none";
    zonasCoberturaLayer = L.layerGroup().addTo(map);
    cargarCapaZonasCobertura();

    limitesMunicipio = crearCapaLimitesMunicipio(L, map, avisarLimitesMunicipio); // #3196
    if (capasEncendidas.limitesMunicipio) limitesMunicipio.poner(true);

    // MR-26 Fase 4b (#9990527): capa de sectores inalámbricos, mismo criterio que cobertura
    // (controlada por el checkbox propio del panel "Capas", no por el control nativo de Leaflet).
    sectoresLayer = L.layerGroup().addTo(map);
    if (capasEncendidas.sectores) {
        cargarCapaSectores();
    }

    controlBases = L.control
        .layers(baseLayers, { "Trazo a OLT": trazoLayer })
        .addTo(map);

    crearControlCapas();

    // #1759: los cortes ya no se piden al abrir; solo al encender la casilla "Cortes de hilo".
    if (capasEncendidas.cortes) {
        cargarCortesMapa();
    }

    map.on("baselayerchange", function (e) {
        const newLayer = e.layer;
        // #2436: el selector de siempre y el menú «Capas» muestran lo mismo.
        capas.base = newLayer === osmBase ? "calles" : "satelite";
        if (barraNuevaActiva.value) guardarCapas(props.usuarioId, { ...capas });
        const newMaxZoom = newLayer.options.maxZoom ?? 19;
        map.setMaxZoom(newMaxZoom);
    });

    // MR-22 Fase 2 (#9990458): render dependiente de zoom (drops>=16 / clientes>=17), independiente
    // del toggle manual del panel de capas — ambas condiciones deben cumplirse a la vez.
    map.on("zoomend", function () {
        raquetas.pintar(); // #2781
        aplicarVisibilidadCapas();
        aplicarViewportCulling();
        // MR flujo animado Fase 3b (#9990760): guard de zoom — bajo zoom 15 la escala hace
        // irrelevante ver el flujo puntito por puntito, se congela para ahorrar CPU.
        if (props.flujoAnimadoEnabled) {
            congeladoRazones.zoom = map.getZoom() < 15;
            aplicarCongelado();
        }
    });

    map.contextmenu.enable();

    map.on("contextmenu", function (e) {
        L.DomEvent.stopPropagation(e);
        if (modoTrazar.value && nodoOrigenTrazar.value) {
            // MR-23 fase 4a (item roadmap #9990519): clic derecho cancela la selección de
            // origen en curso sin apagar la herramienta.
            cancelarSeleccionTrazar();
            map.contextmenu.hide();
            return;
        }
        if (
            !prepararDestino({ avisar: false }) ||
            addInSerie.value ||
            hasLayerEdit.value
        ) {
            map.contextmenu.hide();
        }
    });

    setActionsToMap();

    L.control
        .zoom({
            position: "topleft",
            zoomInText: "+",
            zoomInTitle: "Acercar",
            zoomOutText: "-",
            zoomOutTitle: "Alejar",
        })
        .addTo(map);

    fullscreenBtns = L.easyButton({
        states: [
            {
                stateName: "show-fullscreen",
                icon: "fa-expand",
                title: "Pantalla completa",
                onClick: function (btn, map) {
                    $q.fullscreen
                        .toggle(document.getElementById("fullscreen-map"))
                        .then(() => {
                            document.getElementById("map").style.height = `${
                                $q.screen.height + 125
                            }px`;
                            btn.state("hide-fullscreen");
                            setFullScreen(true);
                        })
                        .catch((err) => {
                            alert(err);
                        });
                },
            },
            {
                stateName: "hide-fullscreen",
                icon: "fa-compress",
                title: "Salir de pantalla completa",
                onClick: function (btn, map) {
                    if (document.exitFullscreen) {
                        document.exitFullscreen();
                    } else if (document.mozCancelFullScreen) {
                        document.mozCancelFullScreen();
                    } else if (document.webkitCancelFullScreen) {
                        document.webkitCancelFullScreen();
                    } else if (document.msExitFullscreen) {
                        document.msExitFullscreen();
                    }
                    document.getElementById("map").style.height = "";
                    btn.state("show-fullscreen");
                    setFullScreen(false);
                },
            },
        ],
    }).addTo(map);

    barraEstado.value?.conectar(map);

    geocoderCtl = L.Control.geocoder({
        geocoder: L.Control.Geocoder.nominatim({
            geocodingQueryParams: {
                countrycodes: "mx",
                "accept-language": "es",
                bounded: 1,
                viewbox: "-118.453,14.388,-86.493,32.718",
            },
        }),
        placeholder: "Buscar dirección en México...",
        errorMessage: "Dirección no encontrada",
        defaultMarkGeocode: false,
    }).addTo(map);

    const geocoder = geocoderCtl;
    geocoder.on("markgeocode", async function (e) {
        const { center, name, bbox } = e.geocode;
        const pin = L.marker(center, {
            icon: L.AwesomeMarkers.icon({
                icon: "map-marker",
                markerColor: "blue",
                prefix: "fa",
            }),
        })
            .addTo(drawnItems)
            .bindPopup(name)
            .openPopup();
        pinesDireccion.push(pin); // #3210: se quitan al limpiar el buscador
        map.fitBounds(bbox, {
            padding: [50, 50],
            maxZoom: 16,
        });

        // MR-26 Fase 4c (#9990528) — banner de consulta de cobertura vendible en el punto buscado.
        const resultado = await consultarCobertura(center.lat, center.lng);
        if (!resultado) {
            return;
        }
        if (resultado.cobertura && resultado.nap_mas_cercana) {
            const nap = resultado.nap_mas_cercana;
            $q.notify({
                type: "positive",
                icon: "wifi",
                message: `Hay cobertura vendible cerca de "${name}"`,
                caption: `Caja de servicio más cercana: ${nap.nombre} · ${nap.puertos_libres} puerto(s) libre(s) · ${Math.round(nap.distancia_metros)} m`,
                position: "top",
                timeout: 6000,
            });
        } else if (resultado.nap_mas_cercana) {
            const nap = resultado.nap_mas_cercana;
            $q.notify({
                type: "warning",
                icon: "wifi_off",
                message: `Sin cobertura vendible cerca de "${name}"`,
                caption: `Caja de servicio más cercana: ${nap.nombre} · ${nap.puertos_libres} puerto(s) libre(s) · ${Math.round(nap.distancia_metros)} m (fuera de rango)`,
                position: "top",
                timeout: 6000,
            });
        } else {
            $q.notify({
                type: "warning",
                icon: "wifi_off",
                message: `Sin cobertura vendible cerca de "${name}"`,
                caption: "No hay cajas de servicio con puertos libres registradas.",
                position: "top",
                timeout: 6000,
            });
        }
    });

    const miniMapLayer = L.tileLayer(
        "https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png",
        {
            attribution: "&copy; OpenStreetMap contributors",
        }
    );

    let miniMap = new MiniMap(miniMapLayer, {
        toggleDisplay: true,
        position: "bottomright",
        width: 150,
        height: 150,
    }).addTo(map);

    map.addLayer(drawnItems);
    // #3115: orden de capas; cada tanda de capas que entra se vuelve a ordenar.
    ordenCapasMapa = crearOrdenCapasMapa(L, map, { capas: () => drawnItems.getLayers() });
    drawnItems.on("layeradd", () => ordenCapasMapa.reaplicar());
    ordenCapasMapa.poner(props.ordenCapasEnabled ? leerOrden(props.usuarioId) : null); // apagado = orden de fábrica
    // #1808: toda capa que entra al grupo nace ya con su visibilidad aplicada (sin parpadeo).
    // En microtarea: el agrupador avisa mientras recorre sus capas y sacar una ahí mismo lo descuadra.
    drawnItems.on("layeradd", (e) => queueMicrotask(() => {
        if (drawnItems.hasLayer(e.layer)) aplicarVisibilidadPorCapa(e.layer);
    }));
    // Ganchos de solo lectura para tests/e2e/mapared/capas-apagadas.e2e.mjs.
    window.__maparedMap = map;
    window.__maparedCapasApagadas = () => Object.keys(capasEncendidas).filter((k) => !capaVisiblePorEstado(k));
    window.__maparedCapasApagadasEnMapa = () => {
        const malas = [];
        capasDibujadas.eachLayer((l) => {
            const k = DIALOG_A_CAPA[l.properties?.dialog];
            if (k && !capaVisiblePorEstado(k) && (drawnItems.hasLayer(l) || map.hasLayer(l))) malas.push(k);
        });
        return malas;
    };

    clientsLayers = new L.markerClusterGroup();
    map.addLayer(clientsLayers);

    map.addLayer(drawClientsServiceBox);

    searchLayers = new L.FeatureGroup();
    map.addLayer(searchLayers);

    var OriginalDrawMarker = L.Draw.Marker;
    L.Draw.Marker = OriginalDrawMarker.extend({
        addHooks: function () {
            OriginalDrawMarker.prototype.addHooks.call(this);
            this.options.icon = L.AwesomeMarkers.icon({
                icon: objectCurrentType.value?.icon ?? "circle",
                markerColor: "blue",
                prefix: objectCurrentType.value ? "mdi" : "fa",
            });
        },
    });

    map.editTools = new L.Editable(map);

    capaPorArea = crearCapaPorArea(L, map, {
        pedir: (bounds, zoom) => getZona(bounds, zoom),
        encendidas: () => capasEncendidas,
        permitida,
        soloDeRutas: () => clientesFiltrados.value != null,
        nombreDeRuta: (id) => getNodeByKey(`layer-${id}`)?.name,
        avisar: avisarPorArea,
    });
    capaPorArea.actualizar();

    tooltip = L.DomUtil.get("tooltip");

    map.on(
        "editable:vertex:ctrlclick editable:vertex:metakeyclick",
        function (e) {
            e.vertex.continue();
        }
    );

    map.on("moveend", function () {
        setToLocalStorage("map-zoom", map.getZoom());
        setToLocalStorage("map-center", JSON.stringify(map.getCenter()));
        aplicarViewportCulling();
        pintarPendientesDelEncuadre(); // #2917
        clearTimeout(zonaTimer);
        zonaTimer = setTimeout(medirZona, 300);
    });
    if (zonaActiva()) {
        zonaTimer = setTimeout(medirZona, 300);
    }

    drawControl = new L.Control.Draw({
        position: "topright",
        draw: {
            polyline: {
                shapeOptions: {
                    clickable: false,
                    color: "#6666ff",
                    opacity: 1,
                },
            },
            circle: {
                shapeOptions: {
                    clickable: false,
                    color: "#6666ff",
                    opacity: 1,
                },
            },
            circlemarker: false,
            polygon: {
                allowIntersection: false,
                drawError: {
                    color: "#b00b00",
                    message:
                        "<strong>Error:</strong> ¡Las formas no pueden intersecarse!",
                },
                shapeOptions: {
                    clickable: false,
                    color: "#6666ff",
                    opacity: 1,
                },
            },
            rectangle: {
                shapeOptions: {
                    clickable: false,
                    color: "#6666ff",
                    opacity: 1,
                },
            },
            marker: {
                icon: new L.Icon.Default(),
            },
        },
        edit: false,
    });

    map.addControl(drawControl);

    localLang();

    map.on(L.Draw.Event.CREATED, async function (e) {
        if (addInSerie.value) {
            let { color, data, icon_color, project_id, type, start } =
                currentObject.value;
            objectCurrentType.value = type;
            if (!originalName.value) {
                originalName.value = data.name;
            }
            let name = `${data.name} ${start}`;
            const object = await saveObject({
                color,
                icon_color,
                project_id,
                ...type,
                type: "marker",
                coords: e.layer.getLatLng(),
                data: {
                    name,
                },
            });
            if (object) {
                currentNode.value = object;
                marcarEnArbol(object);
                const layer = createLayerFromObject(object);
                if (layer) drawnItems.addLayer(layer);
                message(`${type.text} adicionado(a) correctamente`);
                currentObject.value.start++;
                currentName.value = `${originalName.value} ${currentObject.value.start}`;
                document
                    .getElementsByClassName("leaflet-draw-draw-marker")[0]
                    .click();
            } else {
                message(
                    `Ha ocurrido un error al tratar de agregar este(a) ${type.text}`,
                    "error"
                );
            }
        } else {
            layerType = e.layerType;
            drawLayer.value = e.layer;
            if (objectCurrentType.value?.dialog) {
                map.addLayer(drawLayer.value);
                // #3090: «Guardar y colocar otro» del poste conserva lo ya elegido.
                if (pideGuardar(objectCurrentType.value.dialog, layerType) && !plantillaPoste.value) {
                    abrirGuardarRuta(drawLayer.value);
                } else {
                    dialogs.value[objectCurrentType.value.dialog] = true;
                }
            } else {
                if (
                    layerType === "circle" ||
                    layerType === "rectangle" ||
                    layerType === "polygon"
                ) {
                    searchLayers.clearLayers();
                    searchLayers.addLayer(drawLayer.value);
                    drawLayersInPolygon(e.layer);
                }
            }
        }
    });

    L.easyButton({
        states: [
            {
                stateName: "show-description",
                icon: "fa-eye",
                title: "Mostrar descripción de las capas",
                onClick: function (btn, map) {
                    showTooltips = true;
                    openTooltipsFromGoup(capasDibujadas, showTooltips);
                    openTooltipsFromGoup(clientsLayers, showTooltips);
                    btn.state("hide-description");
                },
            },
            {
                stateName: "hide-description",
                icon: "fa-eye-slash",
                title: "Ocultar descripción de las capas",
                onClick: function (btn, map) {
                    showTooltips = false;
                    openTooltipsFromGoup(capasDibujadas, showTooltips);
                    openTooltipsFromGoup(clientsLayers, showTooltips);
                    btn.state("show-description");
                },
            },
        ],
    }).addTo(map);

    L.easyButton({
        position: "topleft",
        states: [
            {
                stateName: "center",
                icon: "fa-crosshairs",
                title: "Centrar mapa con las capas actuales",
                onClick: function () {
                    if (Object.keys(map._layers).length > 6) {
                        const bounds = new L.LatLngBounds();
                        map.eachLayer((layer) => {
                            if (layer.getBounds) {
                                bounds.extend(layer.getBounds());
                            } else if (layer.getLatLng) {
                                bounds.extend(layer.getLatLng());
                            }
                        });
                        map.fitBounds(bounds);
                    } else {
                        message("No existen capas en el mapa", "info");
                    }
                },
            },
        ],
    }).addTo(map);

    // L.easyButton({
    //     states: [
    //         {
    //             stateName: "show-clients",
    //             icon: "fa-user",
    //             title: "Mostrar clientes sin proyecto asignado",
    //             onClick: async function (btn) {
    //                 showLoading.value = true;
    //                 const clients = await getClientsWithoutProject();
    //                 clientsLayers.clearLayers();
    //                 clients.forEach((c) => {
    //                     let layer = L.marker([c.lat, c.lng], {
    //                         icon: L.AwesomeMarkers.icon({
    //                             icon: "fa-user-times",
    //                             markerColor: "red",
    //                             iconColor: "#FFFFFF",
    //                             prefix: "fa",
    //                         }),
    //                     });
    //                     c["type"] = "marker";
    //                     layer.properties = c;
    //                     layer.addTo(clientsLayers);
    //                     layer.bindTooltip(c.text_node, {
    //                         direction: "top",
    //                         offset: [0, -30],
    //                     });
    //                     layer.on("dblclick", function (e) {
    //                         Swal.fire({
    //                             title: "¡Info!",
    //                             text: "Desea agregar el cliente a un proyecto?",
    //                             icon: "question",
    //                             showCancelButton: true,
    //                             confirmButtonColor: "#3085d6",
    //                             cancelButtonColor: "#d33",
    //                             confirmButtonText: "Si",
    //                             cancelButtonText: "No",
    //                         }).then((result) => {
    //                             if (result.isConfirmed) {
    //                                 currentObject.value = c;
    //                                 dialogs.value.client_to_project = true;
    //                                 currentClientLayer = layer;
    //                             }
    //                         });
    //                     });
    //                     btn.state("hide-clients");
    //                     showLoading.value = false;
    //                 });
    //             },
    //         },
    //         {
    //             stateName: "hide-clients",
    //             icon: "fa-user-slash",
    //             title: "Ocultar clientes sin proyecto asignado",
    //             onClick: async function (btn) {
    //                 clientsLayers.clearLayers();
    //                 btn.state("show-clients");
    //             },
    //         },
    //     ],
    // }).addTo(map);

    L.easyButton({
        states: [
            {
                stateName: "clear",
                icon: "fa-eraser",
                title: "Limpiar búsquedas",
                onClick: function () {
                    searchLayers.clearLayers();
                },
            },
        ],
    }).addTo(map);

    L.easyButton({
        states: [
            {
                stateName: "kml-export",
                icon: "fa-download",
                title: "Exportar mapa",
                onClick: function () {
                    showDialog.value = true;
                },
            },
        ],
    }).addTo(map);

    // MR-20 (item #956) — filtro "solo NAPs con puertos libres" (decisión q2: cliente-side,
    // sobre los marcadores ya cargados, sin round-trip).
    L.easyButton({
        states: [
            {
                stateName: "solo-naps-libres-off",
                icon: "fa-filter",
                title: "Mostrar solo cajas de servicio con puertos libres",
                onClick: function (btn) {
                    toggleFiltroPuertosLibres(true);
                    btn.state("solo-naps-libres-on");
                },
            },
            {
                stateName: "solo-naps-libres-on",
                icon: "fa-filter",
                title: "Mostrar todas las cajas de servicio",
                onClick: function (btn) {
                    toggleFiltroPuertosLibres(false);
                    btn.state("solo-naps-libres-off");
                },
            },
        ],
    }).addTo(map);

    // MR-21 (item #957/#9990489) — toggle de vista: ocupación (D16, default) vs. salud (D17).
    // Decide qué semáforo colorea el ícono; ambos datos conviven en el tooltip.
    L.easyButton({
        states: [
            {
                stateName: "vista-ocupacion",
                icon: "fa-signal",
                title: "Ver salud de cajas de servicio",
                onClick: function (btn) {
                    toggleVistaSemaforoNap("salud");
                    btn.state("vista-salud");
                },
            },
            {
                stateName: "vista-salud",
                icon: "fa-heartbeat",
                title: "Ver ocupación de cajas de servicio",
                onClick: function (btn) {
                    toggleVistaSemaforoNap("ocupacion");
                    btn.state("vista-ocupacion");
                },
            },
        ],
    }).addTo(map);

    // MR-22 Fase 3c (item roadmap #9990517) — toggle en la top bar del mapa para mostrar/ocultar
    // la sección "árbol derivado" (Fase 3b, #9990516) del panel lateral. Estado compartido
    // (arbolDerivadoVisible, useNodeMap) con ProjectsComponent.vue, persistido en localStorage.
    const arbolDerivadoBtn = L.easyButton({
        states: [
            {
                stateName: "arbol-derivado-oculto",
                icon: "fa-sitemap",
                title: "Mostrar árbol derivado del nodo seleccionado",
                onClick: function (btn) {
                    arbolDerivadoVisible.value = true;
                    setToLocalStorage("arbol-derivado-visible", true);
                    btn.state("arbol-derivado-visible");
                    // #2667: la sección vive en el panel del árbol; si está plegado se abre para que se vea.
                    if (arbolMin.value) alternarArbol();
                    avisarDatos(avisoArbolDerivado(true, !!selectedNodeId.value));
                },
            },
            {
                stateName: "arbol-derivado-visible",
                icon: "fa-sitemap",
                title: "Ocultar árbol derivado del nodo seleccionado",
                onClick: function (btn) {
                    arbolDerivadoVisible.value = false;
                    setToLocalStorage("arbol-derivado-visible", false);
                    btn.state("arbol-derivado-oculto");
                    avisarDatos(avisoArbolDerivado(false)); // #2667
                },
            },
        ],
    }).addTo(map);

    if (arbolDerivadoVisible.value) {
        arbolDerivadoBtn.state("arbol-derivado-visible");
    }

    // MR flujo animado Fase 3b (item roadmap #9990760) — botón manual para pausar/reanudar el
    // flujo animado, además de los disparadores automáticos (zoom bajo, pestaña oculta). Solo
    // esta razón se persiste en localStorage; se restaura al recargar la página. Pilot-only:
    // sin sentido mostrarlo si el flag de flujo animado está apagado (nada que pausar).
    if (props.flujoAnimadoEnabled) {
        const congeladoManualBtn = L.easyButton({
            states: [
                {
                    stateName: "flujo-animado-activo",
                    icon: "fa-pause",
                    title: "Pausar flujo animado",
                    onClick: function (btn) {
                        congeladoRazones.manual = true;
                        setToLocalStorage("mr-flujo-animado-congelado", true);
                        aplicarCongelado();
                        btn.state("flujo-animado-congelado");
                    },
                },
                {
                    stateName: "flujo-animado-congelado",
                    icon: "fa-play",
                    title: "Reanudar flujo animado",
                    onClick: function (btn) {
                        congeladoRazones.manual = false;
                        setToLocalStorage("mr-flujo-animado-congelado", false);
                        aplicarCongelado();
                        btn.state("flujo-animado-activo");
                    },
                },
            ],
        }).addTo(map);

        congeladoRazones.manual = !!getFromLocalStorage("mr-flujo-animado-congelado");
        congeladoManualBtn.state(
            congeladoRazones.manual ? "flujo-animado-congelado" : "flujo-animado-activo"
        );
        aplicarCongelado();
    }

    // MR-24e Fase 1a (item roadmap #9990557) — toggle "Modo: agregar NAP": activa el click
    // genérico de abajo en modo NAP + el snap visual contra rutas cercanas (radio 15m, igual
    // que SnapService::cableMasCercano en backend). Sin formulario/POST todavía (Fase 1b).
    L.easyButton({
        states: [
            {
                stateName: "agregar-nap-apagado",
                icon: "fa-map-marker-alt",
                title: "Modo: agregar caja de servicio",
                onClick: function (btn) {
                    modoAgregarNap.value = true;
                    map.on("mousemove", handleMousemoveSnapNap);
                    btn.state("agregar-nap-encendido");
                },
            },
            {
                stateName: "agregar-nap-encendido",
                icon: "fa-map-marker-alt",
                title: "Desactivar modo: agregar caja de servicio",
                onClick: function (btn) {
                    modoAgregarNap.value = false;
                    map.off("mousemove", handleMousemoveSnapNap);
                    limpiarSnapLinePreview();
                    btn.state("agregar-nap-apagado");
                },
            },
        ],
    }).addTo(map);

    // MR-24e Fase 3a (item roadmap #9990581): selector del tipo a dibujar ANTES de trazar
    // (cable estándar, troncal o drop) — solo cambia tipoCableDibujo, no dibuja nada por sí
    // mismo. Drop sumado 2026-10-08 (MR-22): ciclo de 3 estados cable -> troncal -> drop -> cable.
    L.easyButton({
        states: [
            {
                stateName: "tipo-cable",
                icon: "fa-ethernet",
                title: "Tipo a dibujar: Cable (clic para cambiar a Troncal)",
                onClick: function (btn) {
                    tipoCableDibujo.value = "troncal";
                    btn.state("tipo-troncal");
                },
            },
            {
                stateName: "tipo-troncal",
                icon: "fa-network-wired",
                title: "Tipo a dibujar: Troncal (clic para cambiar a Drop)",
                onClick: function (btn) {
                    tipoCableDibujo.value = "drop";
                    btn.state("tipo-drop");
                },
            },
            {
                stateName: "tipo-drop",
                icon: "fa-home",
                title: "Tipo a dibujar: Drop / acometida (clic para cambiar a Cable)",
                onClick: function (btn) {
                    tipoCableDibujo.value = "cable";
                    btn.state("tipo-cable");
                },
            },
        ],
    }).addTo(map);

    // #2439: «Ducto y túnel». Reusa el modo de
    // dibujo del cable (clics, snap, doble clic) con tipoCableDibujo="ducto"; sin hilos.
    {
        ductoBtn = L.easyButton({
            states: [
                {
                    stateName: "ducto-apagado",
                    icon: "fa-dungeon",
                    title: "Modo: dibujar ducto o túnel",
                    onClick: function (btn) {
                        if (modoAgregarCable.value) {
                            message("Apaga primero el modo de dibujo de cable", "info");
                            return;
                        }
                        tipoPrevioDucto = tipoCableDibujo.value;
                        tipoCableDibujo.value = "ducto";
                        subtipoDucto.value = "ducto";
                        modoAgregarCable.value = true;
                        map.doubleClickZoom.disable();
                        map.on("click", handleClickDibujoCable);
                        map.on("dblclick", handleDblclickFinalizarCable);
                        map.on("mousemove", handleMousemoveSnapCable);
                        document.addEventListener("keydown", handleKeydownDibujoCable);
                        btn.state("ducto-encendido");
                    },
                },
                {
                    stateName: "ducto-encendido",
                    icon: "fa-dungeon",
                    title: "Desactivar modo: dibujar ducto o túnel",
                    onClick: function () {
                        apagarHerramientaDucto();
                    },
                },
            ],
        }).addTo(map);

        // #2440: «Borrar dibujo» — se elige un elemento dibujado, pide confirmación y borra con el
        // MISMO endpoint y permiso `maps_<dialog>_remove` del menú «Eliminar». El borrado es duro
        // (sin soft-delete); #2657: para dibujos sin conexiones se guarda una copia y se ofrece «Deshacer».
        const alClicBorrar = async (e) => {
            const layer = e.target;
            const obj = layer?.properties;
            if (!obj || obj.dialog === "client") return;
            L.DomEvent.stopPropagation(e);
            if (!permissons.data.canView(mapaRedUtils.permisoDialog(obj.dialog, "remove"))) {
                message("No tienes permiso para eliminar este elemento", "warning");
                return;
            }
            const r = await Swal.fire({
                title: "Confirmación!",
                text: `Seguro que deseas eliminar ${obj.text_node ?? obj.text ?? "este elemento"}?`,
                icon: "question",
                showCancelButton: true,
                confirmButtonColor: "#3085d6",
                cancelButtonColor: "#d33",
                confirmButtonText: "Si",
                cancelButtonText: "No",
                target: isFullScreen.value ? "#map" : "body",
            });
            if (!r.isConfirmed) return;
            const copia = copiaParaDeshacer(obj);
            const data = await destroyObject(obj);
            if (!data) {
                message("No se ha podido eliminar este objeto", "error");
                return;
            }
            removeLayerByKey(obj.key);
            deleteNode(obj.key);
            avisarBorradoConDeshacer(copia);
        };
        const engancharBorrar = (on) => {
            capasDibujadas.eachLayer((l) => {
                l.off("click", alClicBorrar);
                if (on) l.on("click", alClicBorrar);
            });
        };
        // #2657: id fijo para que la barra nueva lo encuentre (antes no estaba en su catálogo y no se veía).
        const avisarBorrado = (on) => window.dispatchEvent(new CustomEvent("mapared:borrar-dibujo", { detail: on }));
        L.easyButton({
            id: "mapared-borrar-dibujo",
            states: [
                {
                    stateName: "borrar-apagado",
                    icon: "fa-trash-alt",
                    title: "Borrar dibujo: elige un elemento del mapa para eliminarlo",
                    onClick: function (btn) {
                        engancharBorrar(true);
                        message("Haz clic en el elemento que quieres borrar", "info");
                        btn.state("borrar-encendido");
                        avisarBorrado(true);
                    },
                },
                {
                    stateName: "borrar-encendido",
                    icon: "fa-trash-alt",
                    title: "Desactivar «Borrar dibujo»",
                    onClick: function (btn) {
                        engancharBorrar(false);
                        btn.state("borrar-apagado");
                        avisarBorrado(false);
                    },
                },
            ],
        }).addTo(map);

        // #2441: «Mi ubicación» — centra el mapa en la posición del navegador y la marca.
        // No se guarda en el servidor; solo vive en el mapa de esta pestaña.
        let marcaMiUbicacion = null;
        L.easyButton({
            states: [
                {
                    stateName: "mi-ubicacion",
                    icon: "fa-crosshairs",
                    title: "Mi ubicación",
                    onClick: function () {
                        if (!navigator.geolocation || !window.isSecureContext) {
                            message("Tu ubicación solo está disponible en páginas seguras (https). Abre el mapa por https para usarla.", "info");
                            return;
                        }
                        navigator.geolocation.getCurrentPosition(
                            (pos) => {
                                const ll = [pos.coords.latitude, pos.coords.longitude];
                                if (marcaMiUbicacion) map.removeLayer(marcaMiUbicacion);
                                marcaMiUbicacion = L.circleMarker(ll, {
                                    radius: 8, color: "#fff", weight: 2, fillColor: "#1e88e5", fillOpacity: 1,
                                }).addTo(map).bindTooltip("Estás aquí");
                                map.setView(ll, Math.max(map.getZoom(), 17));
                            },
                            (err) => {
                                message(err && err.code === 1
                                    ? "El navegador negó el permiso de ubicación. Habilítalo para este sitio e inténtalo de nuevo."
                                    : "No se pudo obtener tu ubicación. Inténtalo de nuevo.", "info");
                            },
                            { enableHighAccuracy: true, timeout: 10000 }
                        );
                    },
                },
            ],
        }).addTo(map);
    }

    // MR-24e Fase 3a (item roadmap #9990581): toggle "Modo: agregar cable/troncal" — trazo por
    // clics con snap a extremos (radio 15m). Finalizar el trazo (Enter/doble-clic) es Fase 3b.
    L.easyButton({
        states: [
            {
                stateName: "agregar-cable-apagado",
                icon: "fa-route",
                title: "Modo: agregar cable/troncal",
                onClick: function (btn) {
                    modoAgregarCable.value = true;
                    map.doubleClickZoom.disable();
                    map.on("click", handleClickDibujoCable);
                    map.on("dblclick", handleDblclickFinalizarCable);
                    map.on("mousemove", handleMousemoveSnapCable);
                    document.addEventListener("keydown", handleKeydownDibujoCable);
                    btn.state("agregar-cable-encendido");
                },
            },
            {
                stateName: "agregar-cable-encendido",
                icon: "fa-route",
                title: "Desactivar modo: agregar cable/troncal",
                onClick: function (btn) {
                    cancelarDibujoCable();
                    btn.state("agregar-cable-apagado");
                },
            },
        ],
    }).addTo(map);

    // MR-23 fase 4a (item roadmap #9990519): toggle "Modo: Trazar" — clic secuencial sobre 2
    // nodos YA EXISTENTES (origen, luego destino) para crear un enlace directo entre ellos.
    // Gate por permiso `mapa_red_trazar` (#9990518), igual que el resto de acciones del módulo.
    if (permissons.data.canView("mapa_red_trazar")) {
        L.easyButton({
            states: [
                {
                    stateName: "trazar-apagado",
                    icon: "fa-link",
                    title: "Modo: Trazar enlace entre 2 nodos",
                    onClick: function (btn) {
                        modoTrazar.value = true;
                        document.addEventListener("keydown", handleKeydownTrazar);
                        btn.state("trazar-encendido");
                    },
                },
                {
                    stateName: "trazar-encendido",
                    icon: "fa-link",
                    title: "Desactivar modo: Trazar",
                    onClick: function (btn) {
                        cancelarModoTrazar();
                        btn.state("trazar-apagado");
                    },
                },
            ],
        }).addTo(map);
    }

    map.on("click", async function (e) {
        if (addInSerie.value) {
            let { color, data, icon_color, project_id, type, start } =
                currentObject.value;
            objectCurrentType.value = type;
            if (!originalName.value) {
                originalName.value = data.name;
            }
            let name = `${data.name} ${start}`;
            const object = await saveObject({
                color,
                icon_color,
                project_id,
                ...type,
                type: "marker",
                coords: e.latlng,
                data: {
                    name,
                },
            });
            if (object) {
                currentNode.value = object;
                marcarEnArbol(object);
                const layer = createLayerFromObject(object);
                if (layer) drawnItems.addLayer(layer);
                message(`${type.text} adicionado(a) correctamente`);
                currentObject.value.start++;
                currentName.value = `${originalName.value} ${currentObject.value.start}`;
            } else {
                message(
                    `Ha ocurrido un error al tratar de agregar este(a) ${type.text}`
                );
            }
        } else if (modoAgregarNap.value) {
            // MR-24e Fase 1b: abre el formulario mínimo (splitter o "Ninguno") sobre el punto
            // clickeado; guardarNap() hace el POST real a NapAltaRapidaController::store.
            ultimoClickNap.value = e.latlng;
            if (tiposSplitterNap.value.length === 0) {
                tiposSplitterNap.value = await getTiposSplitter();
            }
            napTipoSplitterId.value = null;
            showNapDialog.value = true;
        }
    });

    document.addEventListener("fullscreenchange", handleFullscreenChange);
    document.addEventListener("webkitfullscreenchange", handleFullscreenChange);
    document.addEventListener("mozfullscreenchange", handleFullscreenChange);
    document.addEventListener("MSFullscreenChange", handleFullscreenChange);

    // MR flujo animado Fase 3b (#9990760): pausa el flujo animado mientras la pestaña está
    // oculta (ahorro de CPU) y lo reevalúa al volver, sin pisar las otras razones activas.
    if (props.flujoAnimadoEnabled) {
        document.addEventListener("visibilitychange", handleVisibilityChangeFlujoAnimado);
    }

    // Fase 3a (#9990759): estado inicial del viewport culling, tras dibujar las capas.
    aplicarViewportCulling();

    // Fase 3c (#9990761): arranca el monitor de FPS/nodos animados (no-op si el flag está OFF).
    iniciarMonitorRendimientoFlujoAnimado();

    reloadProjects.value = true;
};

// Fase 3c (#9990761): cancela el loop de requestAnimationFrame al salir del mapa (SPA nav) para
// no dejarlo corriendo de fondo sin el contenedor del mapa vivo.
onBeforeUnmount(() => {
    ordenCapasMapa?.destruir(); // #3115
    arbol1948Pintor?.destruir(); // #1948
    observadorTamanoMapa?.disconnect(); // #2702
    clearTimeout(esperaTamanoMapa);
    usarEstadoMapa(null); // #1850: vuelve al estado por defecto (maps/*)
    window.removeEventListener("keydown", atajosTeclado);
    window.removeEventListener("mapared:lampara", encenderLampara);
    window.removeEventListener("mapared:vista-previa-troncal", vistaPreviaTroncal);
    vistaTroncalLayer?.remove();
    window.removeEventListener("mapared:caja-servicio", abrirCajaServicio);
    window.removeEventListener("mapared:agregar-raqueta", alAgregarRaqueta);
    window.removeEventListener("mapared:centrar-raqueta", alCentrarRaqueta);
    window.removeEventListener("mapared:dibujo-restaurado", alRestaurarDibujo);
    window.removeEventListener("mapared:lampara-puerto", alternarLamparaPuerto);
    window.removeEventListener("mapared:ficha-puerto-pon", abrirFichaPuertoPon);
    window.removeEventListener("mapared:ver-en-mapa", verEnMapa);
    window.removeEventListener("mapared:ruta-luz", pedirRutaLuz);
    window.removeEventListener("mapared:cortes-cambiaron", cargarCortesMapa);
    quitarCortesMapa();
    limpiarRutaLuz();
    Object.keys(lamparasPuerto).forEach((k) => delete lamparasPuerto[k]);
    lamparasGestor?.destruir();
    rutasEncendidas?.destruir(); // #1947
    detenerMonitorRendimientoFlujoAnimado();
});

// MR-24e Fase 1a (item roadmap #9990557): quita la línea de vista previa del snap, si hay una.
const limpiarSnapLinePreview = () => {
    if (snapLinePreview) {
        map.removeLayer(snapLinePreview);
        snapLinePreview = null;
    }
};

// MR-24e Fase 1a (item roadmap #9990557): mientras el modo "agregar NAP" está activo, busca
// el punto más cercano entre las rutas dibujadas (radio 15m, igual que
// SnapService::cableMasCercano en backend) y pinta/quita la línea punteada de vista previa.
const handleMousemoveSnapNap = async (e) => {
    const nearest = await getNearestRoutePoint(e.latlng);
    if (!modoAgregarNap.value) {
        // El modo se desactivó mientras esperábamos el resultado async — no dibujar nada.
        return;
    }
    limpiarSnapLinePreview();
    if (nearest && nearest.properties.dist <= 15) {
        const [lng, lat] = nearest.geometry.coordinates;
        snapLinePreview = L.polyline([e.latlng, [lat, lng]], {
            dashArray: "5,5",
        }).addTo(map);
    }
};

// MR-24e Fase 3a (item roadmap #9990581): quita la línea de vista previa del snap a extremos
// del modo "agregar cable/troncal", si hay una.
const limpiarSnapCablePreview = () => {
    if (snapCablePreview) {
        map.removeLayer(snapCablePreview);
        snapCablePreview = null;
    }
};

// MR-24e Fase 3a (item roadmap #9990581): borra el trazo en curso (vértices + capas) SIN
// apagar el modo — Esc cancela el TRAZO actual, no la herramienta (así se puede empezar otro
// de inmediato). Apagar la herramienta por completo es cancelarDibujoCable().
const cancelarTrazoCableActual = () => {
    verticesCable.value = [];
    if (cableVerticesLayer) {
        cableVerticesLayer.clearLayers();
    }
    if (cableDibujoLayer) {
        map.removeLayer(cableDibujoLayer);
        cableDibujoLayer = null;
    }
    limpiarSnapCablePreview();
};

// MR-24e Fase 3a (item roadmap #9990581): apaga el modo "agregar cable/troncal" por completo —
// quita los 3 listeners, reactiva el doble-clic de zoom y limpia el trazo en curso.
const cancelarDibujoCable = () => {
    modoAgregarCable.value = false;
    map.off("click", handleClickDibujoCable);
    map.off("dblclick", handleDblclickFinalizarCable);
    map.off("mousemove", handleMousemoveSnapCable);
    document.removeEventListener("keydown", handleKeydownDibujoCable);
    map.doubleClickZoom.enable();
    cancelarTrazoCableActual();
};

// #2661: apaga por completo la herramienta de ducto/túnel (listeners, trazo, tipo previo y
// estado del botón). La usan el segundo clic al botón, guardar y Esc.
const apagarHerramientaDucto = () => {
    cancelarDibujoCable();
    tipoCableDibujo.value = tipoPrevioDucto;
    ductoBtn?.state("ducto-apagado");
};

// MR-23 fase 4a (item roadmap #9990519): quita el resaltado visual del nodo origen elegido.
const limpiarResaltadoTrazar = () => {
    if (trazarHighlightLayer) {
        map.removeLayer(trazarHighlightLayer);
        trazarHighlightLayer = null;
    }
};

// MR-23 fase 4a (item roadmap #9990519): cancela la selección de origen EN CURSO (Esc/clic
// derecho) sin apagar la herramienta — mismo criterio que cancelarTrazoCableActual.
const cancelarSeleccionTrazar = () => {
    nodoOrigenTrazar.value = null;
    limpiarResaltadoTrazar();
};

// MR-23 fase 4a (item roadmap #9990519): apaga el modo "Trazar" por completo.
const cancelarModoTrazar = () => {
    modoTrazar.value = false;
    document.removeEventListener("keydown", handleKeydownTrazar);
    cancelarSeleccionTrazar();
};

// MR-23 fase 4a (item roadmap #9990519): Esc cancela la selección de origen en curso, sin
// apagar la herramienta (así se puede elegir otro origen de inmediato).
const handleKeydownTrazar = (e) => {
    if (e.key === "Escape") {
        cancelarSeleccionTrazar();
    }
};

// MR-23 fase 4a (item roadmap #9990519): clic sobre un nodo existente en modo "Trazar" — primer
// clic = origen (resalta el nodo con un círculo), segundo clic = destino (confirma y dispara el
// POST contra EnlacesController::store, #9990518). En éxito dibuja el enlace de inmediato con
// L.polyline, sin recargar el mapa (mismo criterio que confirmarCableDialog/guardarNap); la
// herramienta queda encendida para trazar el siguiente enlace.
const clickNodoTrazar = async (props, layer) => {
    if (props?.id == null) {
        return;
    }
    const posNodo = layer.getLatLng
        ? layer.getLatLng()
        : layer.getBounds().getCenter();
    if (!nodoOrigenTrazar.value) {
        nodoOrigenTrazar.value = { id: props.id, latlng: posNodo };
        limpiarResaltadoTrazar();
        trazarHighlightLayer = L.circleMarker(posNodo, {
            radius: 14,
            color: "#f59e0b",
            weight: 3,
            fillOpacity: 0,
        }).addTo(map);
        return;
    }
    if (props.id === nodoOrigenTrazar.value.id) {
        message("Elige un nodo distinto como destino", "warning");
        return;
    }
    const origen = nodoOrigenTrazar.value;
    const confirmacion = await Swal.fire({
        title: "¿Trazar enlace?",
        text: "Se creará un enlace directo entre estos dos nodos.",
        icon: "question",
        showCancelButton: true,
        confirmButtonColor: "#3085d6",
        cancelButtonColor: "#d33",
        confirmButtonText: "Sí, trazar",
        cancelButtonText: "Cancelar",
    });
    if (!confirmacion.isConfirmed) {
        cancelarSeleccionTrazar();
        return;
    }
    const resultado = await crearEnlaceRapido({
        nodo_origen_id: origen.id,
        nodo_destino_id: props.id,
    });
    if (resultado.ok) {
        L.polyline([origen.latlng, posNodo], {
            color: "#0ea5e9",
            weight: 3,
        }).addTo(map);
        message("Enlace trazado correctamente");
    } else {
        message(resultado.message, "error");
    }
    cancelarSeleccionTrazar();
};

// MR-24e Fase 3a (item roadmap #9990581): agrega un vértice al trazo en curso, snapeando a
// extremos existentes (<=15m, igual criterio que el snap visual de handleMousemoveSnapCable).
const agregarVerticeCable = (latlng) => {
    const nearest = getNearestCableEndpoint(latlng);
    const punto =
        nearest && nearest.dist <= 15
            ? L.latLng(nearest.lat, nearest.lng)
            : latlng;
    verticesCable.value = [...verticesCable.value, punto];
    L.circleMarker(punto, { radius: 5, color: "#333", fillOpacity: 1 }).addTo(
        cableVerticesLayer
    );
    // Mismo color que Cable/DropAltaRapidaController::store usan para el layer final
    // (#6666ff / #2e7d32); el dashArray solo aplica mientras se dibuja, para diferenciarlo
    // de un elemento ya guardado.
    const estiloPorTipo = {
        troncal: { color: "#cc3300", weight: 6, dashArray: "6,4" },
        drop: { color: "#2e7d32", weight: 2, dashArray: "6,4" },
        ducto: { color: "#8d6e63", weight: 4, dashArray: "6,4" },
        cable: { color: "#6666ff", weight: 3, dashArray: "6,4" },
    };
    const estilo = estiloPorTipo[tipoCableDibujo.value] ?? estiloPorTipo.cable;
    if (cableDibujoLayer) {
        cableDibujoLayer.setLatLngs(verticesCable.value);
        cableDibujoLayer.setStyle(estilo);
    } else {
        cableDibujoLayer = L.polyline(verticesCable.value, estilo).addTo(map);
    }
};

// MR-24e Fase 3a (item roadmap #9990581): clic del modo "agregar cable/troncal" — debounce de
// 220ms (mismo patrón que FleetGeofenceForm.vue) para que el clic final de un doble-clic (que
// en Fase 3b finalizará el trazo) no agregue también un vértice de más.
const handleClickDibujoCable = (e) => {
    if (cableClickTimer) {
        clearTimeout(cableClickTimer);
    }
    cableClickTimer = setTimeout(() => {
        agregarVerticeCable(e.latlng);
        cableClickTimer = null;
    }, 220);
};

// MR-24e Fase 3a (item roadmap #9990581): mientras el modo "agregar cable/troncal" está
// activo, pinta/quita la línea punteada de vista previa del snap a extremos (radio 15m).
// Síncrono (getNearestCableEndpoint no usa turf/await), a diferencia de handleMousemoveSnapNap.
const handleMousemoveSnapCable = (e) => {
    const nearest = getNearestCableEndpoint(e.latlng);
    limpiarSnapCablePreview();
    if (nearest && nearest.dist <= 15) {
        snapCablePreview = L.polyline(
            [e.latlng, [nearest.lat, nearest.lng]],
            { dashArray: "5,5" }
        ).addTo(map);
    }
};

// MR-24e Fase 3a/3b (items roadmap #9990581/#9990582): Esc cancela el TRAZO en curso sin apagar
// la herramienta; Enter finaliza el trazo (mismo criterio que el doble-clic).
const handleKeydownDibujoCable = (e) => {
    if (e.key === "Escape") {
        // #2661: en ducto/túnel Esc apaga la herramienta (y descarta el diálogo si estaba abierto);
        // cable/drop conservan MR-24e: solo cancela el trazo y la herramienta sigue encendida.
        if (tipoCableDibujo.value === "ducto") {
            showCableDialog.value = false;
            apagarHerramientaDucto();
        } else {
            cancelarTrazoCableActual();
        }
    } else if (e.key === "Enter") {
        e.preventDefault();
        finalizarDibujoCable();
    }
};

// MR-24e Fase 3b (item roadmap #9990582): el doble-clic que finaliza el trazo dispara primero
// el "click" simple (debounce 220ms de handleClickDibujoCable) — mismo patrón anti-clic-fantasma
// que FleetGeofenceForm.vue línea 335-339: se cancela ese timer para no agregar un vértice de más.
const handleDblclickFinalizarCable = () => {
    if (cableClickTimer) {
        clearTimeout(cableClickTimer);
        cableClickTimer = null;
    }
    finalizarDibujoCable();
};

// MR-24e Fase 3b (item roadmap #9990582): abre el formulario de vista previa (SIN persistencia,
// ver Fase 4 #9990583) con el trazo ya terminado. Exige al menos 2 vértices.
const finalizarDibujoCable = async () => {
    if (verticesCable.value.length < 2) {
        message("Traza al menos 2 puntos para el trazo", "warning");
        return;
    }
    limpiarSnapCablePreview();
    numeroHilosCable.value = null;
    tipoCableId.value = null;
    if (!esTrazoSinHilos.value && tiposCableCatalogo.value.length === 0) {
        tiposCableCatalogo.value = await getTiposCable();
    }
    showCableDialog.value = true;
};

// MR-24e Fase 3b (item roadmap #9990582): cierra el dialog sin agregar nada al mapa; el trazo
// se descarta (mismo criterio que Esc), pero la herramienta queda encendida para trazar otro.
const cancelarCableDialog = () => {
    showCableDialog.value = false;
    cancelarTrazoCableActual();
};

// MR-24e Fase 4 (item roadmap #9990583): persiste el trazo contra
// CableAltaRapidaController::store. tipoCableDibujo/tipoCableId NO viajan en el payload — el
// backend no los acepta ni distingue cable/troncal (decisión registrada vía circuito:reportar:
// todo se guarda vía el mismo endpoint, nombrado siempre como troncal; la distinción queda solo
// como estilo visual del frontend, ver agregarVerticeCable). En éxito se pinta el layer real
// devuelto por el backend con createLayerFromObject (mismo patrón que guardarNap) — a diferencia
// de la vista previa local anterior, ahora el objeto trae id real. En 422 el dialog se queda
// abierto (mismo criterio que guardarNap) para reintentar con el mensaje real del backend.
const confirmarCableDialog = async () => {
    const esDrop = tipoCableDibujo.value === "drop";
    const esDucto = tipoCableDibujo.value === "ducto";

    if (!esDrop && !esDucto && (!numeroHilosCable.value || numeroHilosCable.value <= 0)) {
        message("Número de hilos requerido, mayor a 0", "warning");
        return;
    }

    guardandoCable.value = true;
    const puntos = verticesCable.value.map((v) => ({ lat: v.lat, lng: v.lng }));
    const resultado = esDucto
        ? await crearDuctoTunelRapido({ puntos, subtipo: subtipoDucto.value })
        : esDrop
        ? await crearDropRapido({ puntos })
        : await crearCableRapido({ puntos, numero_hilos: numeroHilosCable.value });
    guardandoCable.value = false;

    if (resultado.ok) {
        marcarEnArbol(resultado.data.layer);
        const capaNueva = createLayerFromObject(resultado.data.layer);
        if (capaNueva) drawnItems.addLayer(capaNueva);
        message(
            `${esDucto ? (subtipoDucto.value === "tunel" ? "Túnel" : "Ducto") : esDrop ? "Drop" : "Cable"} "${resultado.data.nombre_generado}" creado correctamente`
        );
        showCableDialog.value = false;
        // #2661: un ducto/túnel guardado apaga su herramienta; cable/drop la dejan encendida (MR-24e).
        if (esDucto) {
            apagarHerramientaDucto();
        } else {
            cancelarTrazoCableActual();
        }
    } else {
        message(resultado.message, "error");
    }
};

// MR-24e Fase 1b (item roadmap #9990558): guarda la NAP con el punto clickeado + splitter
// elegido (o "Ninguno"). Reusa createLayerFromObject para pintarla igual que cualquier otro
// service_box del mapa; en 422 (sin zona resoluble) deja el dialog abierto para reintentar.
const guardarNap = async () => {
    if (!ultimoClickNap.value) {
        return;
    }
    guardandoNap.value = true;
    const resultado = await crearNapRapida({
        lat: ultimoClickNap.value.lat,
        lng: ultimoClickNap.value.lng,
        tipo_splitter_id: napTipoSplitterId.value,
    });
    guardandoNap.value = false;
    if (resultado.ok) {
        marcarEnArbol(resultado.data.layer);
        const capaNueva = createLayerFromObject(resultado.data.layer);
        if (capaNueva) drawnItems.addLayer(capaNueva);
        message(`Caja de servicio "${resultado.data.nombre_generado}" creada correctamente`);
        showNapDialog.value = false;
    } else {
        message(resultado.message, "error");
    }
};

const handleFullscreenChange = () => {
    if (
        document.fullscreenElement ||
        document.webkitFullscreenElement ||
        document.mozFullScreenElement ||
        document.msFullscreenElement
    ) {
        fullscreenBtns.state("hide-fullscreen");
        setFullScreen(true);
    } else {
        fullscreenBtns.state("show-fullscreen");
        setFullScreen(false);
    }
};

const setActionsToMap = () => {
    let options = menuOptions.filter((m) =>
        permissons.data.canView(`maps_${m.dialog}_add`)
    );
    if (options.length > 0) {
        let inSerie = menuOptions.find((m) => m.dialog === "elements_in_serie");
        let existInSerie = options.find(
            (o) => o.dialog === "elements_in_serie"
        );
        if (!existInSerie) {
            options.push(inSerie);
        }
    }
    let actionsBar = [];

    options.forEach((m) => {
        actionsBar.push({
            icon: `mdi ${m.icon}`,
            ignoreActiveState: true,
            title: m.text,
            command: async () => {
                if (!prepararDestino()) {
                    if (!barraNuevaActiva.value) {
                        message(
                            "Debe seleccionar un proyecto a partir de la ruta Meganet/Proyectos",
                            "info"
                        );
                    }
                } else if (addInSerie.value) {
                    message(
                        "Operación no permitida mientras se se esté adicionando en serie",
                        "info"
                    );
                } else if (hasLayerEdit.value) {
                    message("Operación no permitida en edición", "info");
                } else {
                    onNewComponent(currentProject.value, m);
                }
            },
        });
        if (m.dialog !== "route") {
            map.contextmenu.addItem({
                text: m.text,
                iconCls: `mdi ${m.icon}`,
                enabled: currentProject.value !== null,
                callback: function (e) {
                    objectCurrentType.value = m;
                    if (
                        m.dialog !== "elements_in_serie" &&
                        m.dialog !== "folder"
                    ) {
                        layerType =
                            m.dialog === "route" ? "polylinea" : "marker";
                        let marker = L.marker(e.latlng, {
                            draggable: true,
                            icon: L.AwesomeMarkers.icon({
                                icon: objectCurrentType.value?.icon ?? "circle",
                                markerColor: "blue",
                                prefix: objectCurrentType.value ? "mdi" : "fa",
                            }),
                        });
                        drawLayer.value = marker;
                        map.addLayer(drawLayer.value);
                    }
                    if (m.dialog) {
                        dialogs.value[m.dialog] = true;
                    }
                },
            });
        }
    });

    new L.cascadeButtons(actionsBar, {
        position: "topleft",
        direction: "horizontal",
    }).addTo(map);
};

const drawLayersInPolygon = async (polygon) => {
    const layers = await getLayersInPolygon(polygon);
    layers.forEach((l) => {
        try {
            createLayerFromObject(l, true)?.addTo(searchLayers);
        } catch (error) {
            console.warn(`Mapa de red: no se pudo dibujar el nodo ${l.id}`, error);
        }
    });
};

const localLang = () => {
    L.drawLocal = {
        draw: {
            toolbar: {
                actions: {
                    title: "Cancelar dibujo",
                    text: "Cancelar",
                },
                finish: {
                    title: "Terminar dibujo",
                    text: "Terminar",
                },
                undo: {
                    title: "Eliminar último punto",
                    text: "Eliminar último punto",
                },
                buttons: {
                    polyline: "Dibujar polilínea",
                    polygon: "Dibujar polígono",
                    rectangle: "Dibujar rectángulo",
                    circle: "Dibujar círculo",
                    marker: "Dibujar marcador",
                    circlemarker: "Dibujar marcador circular",
                },
            },
            handlers: {
                circle: {
                    tooltip: {
                        start: "Haz clic y arrastra para dibujar círculo.",
                    },
                    radius: "Radio",
                },
                circlemarker: {
                    tooltip: {
                        start: "Haz clic para colocar marcador circular.",
                    },
                },
                marker: {
                    tooltip: {
                        start: "Haz clic para colocar marcador.",
                    },
                },
                polygon: {
                    tooltip: {
                        start: "Haz clic para empezar a dibujar.",
                        cont: "Haz clic para continuar dibujando.",
                        end: "Haz clic en el primer punto para cerrar.",
                    },
                },
                polyline: {
                    error: "<strong>Error:</strong> los bordes no pueden cruzarse.",
                    tooltip: {
                        start: "Haz clic para empezar a dibujar.",
                        cont: "Haz clic para continuar dibujando.",
                        end: "Haz clic en el último punto para terminar.",
                    },
                },
                rectangle: {
                    tooltip: {
                        start: "Haz clic y arrastra para dibujar rectángulo.",
                    },
                },
                simpleshape: {
                    tooltip: {
                        end: "Suelta el ratón para terminar el dibujo.",
                    },
                },
            },
        },
        edit: {
            toolbar: {
                actions: {
                    save: {
                        title: "Guardar cambios",
                        text: "Guardar",
                    },
                    cancel: {
                        title: "Cancelar edición",
                        text: "Cancelar",
                    },
                    clearAll: {
                        title: "Limpiar todo",
                        text: "Limpiar",
                    },
                },
                buttons: {
                    edit: "Editar capas",
                    editDisabled: "No hay capas para editar",
                    remove: "Eliminar capas",
                    removeDisabled: "No hay capas para eliminar",
                },
            },
            handlers: {
                edit: {
                    tooltip: {
                        text: "Arrastra los vértices para editar.",
                        subtext: "Haz clic en Cancelar para deshacer.",
                    },
                },
                remove: {
                    tooltip: {
                        text: "Haz clic en una figura para eliminarla.",
                    },
                },
            },
        },
    };
};

// #2226: con el árbol ligero no se centra, edita ni abre nada hasta tener los datos del nodo.
const conDatos = async (nodo) => {
    if (!esLigero(nodo)) return true;
    await completarNodos([nodo]);
    if (!esLigero(nodo)) return true;
    message("No se pudieron cargar los datos del elemento; intenta de nuevo", "error");
    return false;
};
const showElementOnMap = async (object) => {
    if (!(await conDatos(object))) return;
    marcarEnArbol(object);
    pintarAlLlegar(object.key);
    if (!geometriaValida(object)) {
        message("El elemento no tiene una ubicación válida", "warning");
    } else if (object.type === "marker") {
        map.setView(puntoDe(object.coords), 18);
    } else {
        map.fitBounds(object.coords);
    }
};

// #2057: resultado del buscador único. El árbol se abre hasta el nodo y lo marca (#2048); lo dibujado
// conserva su leyenda solo al pasar el ratón.
const lupaAbierta = ref(false);
const esperarNodo = async (key) => {
    await asegurarArbolCompleto().catch(() => {});
    // Sin carga por ramas el árbol completo puede venir todavía en camino.
    for (let i = 0; i < 100 && !getNodeByKey(key) && !allNodes.value.length; i++) {
        await new Promise((r) => setTimeout(r, 100));
    }
    return getNodeByKey(key);
};
// #2478: el geocodificador de siempre (Nominatim, México) se reutiliza desde el buscador único.
let geocoderCtl = null;
const buscarDireccion = (texto) =>
    new Promise((resolve) => {
        const g = geocoderCtl?.options?.geocoder;
        if (!g) return resolve([]);
        g.geocode(texto, (r) => resolve(r || []));
    });
const elegirDireccion = (d) => geocoderCtl?.fire("markgeocode", { geocode: d });
// #3210: lo que el buscador dejó en el mapa (marca del elemento, globo, pin de dirección) se puede quitar.
const marcaBusqueda = crearMarcaBusqueda();
const pinesDireccion = [];
const desmarcar = (claves) => {
    if (claves.length) tickedNodes.value = tickedNodes.value.filter((k) => !claves.includes(k));
    nodoEncontrado.value = null;
    map?.closePopup();
};
const quitarMarcaBusqueda = () => {
    pinesDireccion.splice(0).forEach((p) => drawnItems.removeLayer(p));
    desmarcar(marcaBusqueda.vaciar());
};
const buscadorOcupado = ref(null); // #2862: indicador mientras un resultado abre ramas y datos
// #2862: el globo de siempre (el mismo que abre el clic en el mapa), una vez dibujada la capa.
const abrirGloboDe = async (nodo) => {
    for (let i = 0; i < 20; i++) {
        const capa = getLayerByKeyProperty(nodo.key);
        if (capa?.getPopup?.()) {
            await new Promise((r) => setTimeout(r, i ? 0 : 700)); // el mapa termina de volar y el agrupador de pintar
            reserva.repintar(capa);
            capa.openPopup();
            return;
        }
        await new Promise((r) => setTimeout(r, 150));
    }
};
const onBuscadorElegir = async (resultado) => {
    lupaAbierta.value = false;
    // #1564: un puerto PON además abre su ficha (#1551).
    if (resultado.tipo === "puerto_pon") fichaPuertoId.value = resultado.id;
    const turno = marcaBusqueda.turno();
    const nuevas = resultado.clave && !tickedNodes.value.includes(resultado.clave) ? [resultado.clave] : [];
    await irAResultado(resultado, {
        cargarRama,
        mezclar: mergeNodes,
        buscarNodo: async (key) => getNodeByKey(key) ?? (zonaActiva() ? null : esperarNodo(key)),
        abrir: (ramas) => {
            expandedNodes.value = [...new Set([...expandedNodes.value, ...ramas])];
        },
        marcar: (nodo) => {
            if (!tickedNodes.value.includes(nodo.key)) tickedNodes.value = [...tickedNodes.value, nodo.key];
        },
        resaltar: (key) => {
            nodoEncontrado.value = { key };
        },
        centrar: (nodo) => {
            // Un tipo apagado en «Capas» se enciende: lo elegido tiene que verse.
            // #2082: `showElementOnMap` además repinta al llegar (cajas, mufas y el resto).
            const capa = DIALOG_A_CAPA[nodo.dialog];
            if (capa) capasEncendidas[capa] = true;
            return showElementOnMap(nodo);
        },
        abrirGlobo: abrirGloboDe,
        ocupado: (texto) => (buscadorOcupado.value = texto),
        tiempo: (paso, ms) => console.debug(`[buscador] ${paso}: ${ms} ms`),
        avisar: (textoAviso) => message(textoAviso, "warning"),
    });
    // Si se limpió mientras cargaba, se deshace lo recién puesto.
    if (!marcaBusqueda.anotar(turno, nuevas)) desmarcar(nuevas);
};

// MR-16 Fase 2a (item roadmap #9990495): dibuja la ruta física del enlace hasta la OLT
// (backend Fase 1, #9990468). Trazo parcial = dibuja lo que haya + aviso visible del
// motivo_corte, nunca falla en silencio (decisión ya tomada por Irving).
const trazarRutaEnlace = async (enlaceId) => {
    const trazo = await getTrazoEnlace(enlaceId);
    if (!trazo) {
        message("No se pudo obtener el trazo de este enlace", "error");
        return;
    }

    trazoLayer.clearLayers();

    const puntos = (trazo.elementos ?? [])
        .filter((el) => el.posicion)
        .map((el) => [el.posicion.lat, el.posicion.lng]);

    if (puntos.length >= 2) {
        L.polyline(puntos, {
            color: "#7dd3fc",
            weight: 4,
            opacity: 0.85,
        }).addTo(trazoLayer);
        map.fitBounds(puntos);
    }

    if (!trazo.completa) {
        message(
            trazo.motivo_corte ?? "El trazo no pudo completarse hasta la OLT",
            "warning"
        );
    }
};

// Item #1241 (lámpara): ilumina el recorrido cliente→OLT sobre el mapa (endpoint #1237).
// Cierra los diálogos de configuración para dejar ver el mapa; si el recorrido está
// incompleto avisa dónde se corta.
const encenderLampara = async (ev) => {
    const clientId = ev?.detail?.clientId;
    if (!clientId) {
        message("Este cliente no tiene identificador para trazar el recorrido", "warning");
        return;
    }
    let r;
    try {
        r = (await axios.get(`/mapa-red/api/lampara/cliente/${clientId}`)).data;
    } catch (e) {
        message("No se pudo obtener el recorrido del cliente", "error");
        return;
    }
    dialogs.value.service_box_config = false;
    dialogs.value.junction_box_config = false;
    currentObject.value = null;

    lamparasGestor ??= nuevoGestorLamparas();
    lamparasGestor.encender(clientId, ev?.detail?.etiqueta ?? `Cliente ${clientId}`, r);
    if (!r.completa) {
        message(r.motivo_corte ?? "El recorrido no llega hasta la OLT", "warning");
    }
};
window.addEventListener("mapared:lampara", encenderLampara);

// #1904: vista previa (sin guardar) de la troncal propuesta para una entrada del site; detail null = quitar.
let vistaTroncalLayer = null;
const vistaPreviaTroncal = (ev) => {
    vistaTroncalLayer?.remove();
    vistaTroncalLayer = null;
    const trazo = ev?.detail?.trazo;
    if (!trazo || trazo.length < 2) return;
    vistaTroncalLayer = L.polyline(trazo, { color: "#1976d2", weight: 5, opacity: 0.9, dashArray: "8 6" }).addTo(map);
};
window.addEventListener("mapared:vista-previa-troncal", vistaPreviaTroncal);

// #2657: «Deshacer» de un borrado volvió a crear el elemento: se pone en el árbol y se pinta,
// igual que un alta (onDialogHide).
const alRestaurarDibujo = (ev) => {
    const nuevo = ev?.detail;
    if (!nuevo?.key) return;
    marcarEnArbol(nuevo);
    drawLayers([nuevo]);
};
window.addEventListener("mapared:dibujo-restaurado", alRestaurarDibujo);

// #1697 (Caja de servicio · S2): abre la ventana nueva por evento, como la ficha del puerto PON.
// detail: { layerId, clienteId?, volverUrl?, modelo? } — `modelo` permite validar con datos en memoria.
const cajaServicio = reactive({ objeto: null, modelo: null, clienteId: null, volverUrl: null });
const abrirCajaServicio = (ev) => {
    const d = ev?.detail ?? {};
    const layer = d.layerId != null ? getLayerByKeyProperty(`layer-${d.layerId}`) : null;
    // #1966: si la caja no está pintada en el mapa cargado, se abre igual con solo el id (el diálogo pide su modelo).
    const objeto = d.objeto ?? layer?.properties ?? (d.layerId != null ? { id: Number(d.layerId), data: {} } : null);
    if (!objeto) {
        message("No se encontró la caja en el mapa cargado", "warning");
        return;
    }
    Object.assign(cajaServicio, {
        objeto,
        modelo: d.modelo ?? null,
        clienteId: d.clienteId ?? null,
        volverUrl: d.volverUrl ?? null,
    });
    dialogs.value.caja_servicio = true;
};
window.addEventListener("mapared:caja-servicio", abrirCajaServicio);

// #2781 — raquetas sobre las troncales (el menú de la troncal avisa con este evento).
const raquetas = useRaquetasMapa({
    L,
    getMap: () => map,
    rutasDibujadas: () => { const l = []; capasDibujadas.eachLayer((x) => l.push(x)); return l; },
    encendida: () => capasEncendidas.raquetas,
    notify: (a) => $q.notify({ position: "top", timeout: 3000, ...a }),
    puedeEditar: () => permissons.data.canView("maps_junction_box_edit"),
});
const alAgregarRaqueta = (e) => raquetas.agregar(e.detail.layerId, e.detail.latlng);
window.addEventListener("mapared:agregar-raqueta", alAgregarRaqueta);
const alCentrarRaqueta = (e) => raquetas.centrar(e.detail.rutaId, e.detail.raqueta); // #2836
window.addEventListener("mapared:centrar-raqueta", alCentrarRaqueta);
watch(() => capasEncendidas.raquetas, () => raquetas.cargar());

// El tipo/nivel se guarda en el JSON `data` del marcador existente (sin migración).
const cambiarTipoCaja = async (clave) => {
    const o = cajaServicio.objeto;
    if (!o?.id) return;
    const guardado = await saveObject({ ...o, data: { ...(o.data ?? {}), ...dataParaTipo(clave) } });
    if (!guardado) {
        message("No se pudo guardar el tipo de caja", "error");
        return;
    }
    cajaServicio.objeto = guardado;
    const layer = getLayerByKeyProperty(`layer-${guardado.id}`);
    if (layer) updateLayerFromObject(layer, guardado);
};

// Item #1368 (lámpara por puerto OLT): gestor compartido; sincroniza el color de cada puerto
// encendido con los botones de OltComponent (estado solo en sesión).
const nuevoGestorLamparas = () =>
    crearGestorLamparas(L, map, {
        onCambio: (id, color) => {
            if (!String(id).startsWith("puerto-")) return;
            const pid = String(id).slice(7);
            if (color) lamparasPuerto[pid] = color;
            else delete lamparasPuerto[pid];
        },
    });

const cerrarDialogosConfig = () => {
    ["site_config", "cupboard_config", "service_box_config", "junction_box_config"].forEach((k) => {
        dialogs.value[k] = false;
    });
    currentObject.value = null;
};

// detail: { puertoId, etiqueta, cerrar }. Alterna: si ya está encendida la apaga.
const alternarLamparaPuerto = async (ev) => {
    const puertoId = ev?.detail?.puertoId;
    if (!puertoId) return;
    const id = `puerto-${puertoId}`;
    if (lamparasGestor?.tiene(id)) {
        lamparasGestor.apagar(id);
        return;
    }
    if (Object.keys(lamparasPuerto).length >= TOPE_LAMPARAS) {
        message(`Máximo ${TOPE_LAMPARAS} puertos encendidos a la vez; apaga alguno`, "warning");
        return;
    }
    let r;
    try {
        r = (await axios.get(`/mapa-red/api/puertos/${puertoId}/lampara`)).data;
    } catch (e) {
        message("No se pudo obtener el abanico del puerto", "error");
        return;
    }
    if (r.motivo && !(r.tramos ?? []).length && !(r.clientes ?? []).length) {
        message(r.motivo, "warning");
        return;
    }
    lamparasGestor ??= nuevoGestorLamparas();
    const o = r.origen ?? {};
    const etiqueta = `OLT ${o.olt ?? "?"} · puerto ${o.puerto ?? puertoId} · ${r.total_clientes ?? 0} clientes`;
    lamparasGestor.encender(id, etiqueta, r);
    if (ev?.detail?.cerrar) cerrarDialogosConfig();
    if (r.truncado) message(r.motivo ?? "El abanico es muy extenso; se muestra parcial", "warning");
};
const verEnMapa = () => cerrarDialogosConfig();

// #1551 (M4 F2b): ficha del puerto PON en el mapa. Se abre con el evento "mapared:ficha-puerto-pon".
const fichaPuertoId = ref(null);
const abrirFichaPuertoPon = (ev) => {
    fichaPuertoId.value = ev?.detail?.puertoId ?? null;
};
const centrarCajaPon = (caja) => {
    // La posición viene en el resumen del puerto (#1551); así no depende de que la caja esté en el árbol
    // cargado (con el interruptor mapared-zona solo hay ramas y zonas).
    if (caja?.posicion?.lat != null && caja?.posicion?.lng != null) {
        map.flyTo([caja.posicion.lat, caja.posicion.lng], 18);
        return;
    }
    // Respaldo: solo capas (en allNodes las carpetas y las capas comparten numeración de id).
    const cajaId = caja?.id ?? caja;
    const nodo = allNodes.value.find((n) => n.is_layer && n.id === cajaId);
    if (esLigero(nodo)) {
        return conDatos(nodo).then((ok) => ok && centrarCajaPon(caja));
    }
    const punto = puntoDe(nodo?.coords);
    if (punto) map.flyTo(punto, 18);
    else message("No se encontró la caja en el mapa cargado", "warning");
};
// La lámpara es del puerto (gestor de #1240), no de la caja: se reutiliza el mismo evento.
const encenderLamparaCajaPon = () => {
    if (fichaPuertoId.value)
        alternarLamparaPuerto({ detail: { puertoId: fichaPuertoId.value, cerrar: false } });
};
window.addEventListener("mapared:ficha-puerto-pon", abrirFichaPuertoPon);
window.addEventListener("mapared:lampara-puerto", alternarLamparaPuerto);
window.addEventListener("mapared:ver-en-mapa", verEnMapa);

// #1627 (luz F2): ruta iluminada de F1 pintada con la animación megaisp-flow (clase enlace-fibra).
// Solo los tramos recortados; se limpia al cerrar, al pedir otra y al salir del mapa. Con
// prefers-reduced-motion el CSS ya detiene la animación y queda la línea fija.
const rutaLuzActiva = ref(false);
const rutaLuzNiveles = ref([]);
const modoColorRuta = ref(leerModoColor()); // #1654: "nivel" (default) | "margen"
let rutaLuzUltima = null; // {tipo, id} para repintar al cambiar el modo
let rutaLuzGrupo = null;
// En esta app Leaflet trae preferCanvas = true global: sin un renderer SVG propio la ruta se pinta en canvas,
// la clase enlace-fibra no llega a ningún <path> y la animación megaisp-flow (CSS) no corre.
let rutaLuzRenderer = null;
let rutaLuzSolicitud = 0;
const rutaLuzCargando = ref(false); // #3346
// #3346: la ruta y el cliente van en panes propios para que se vean con «Mi red» apagada (ese interruptor oculta
// los panes de Leaflet); así no se toca ninguna preferencia guardada.
const PANE_RUTA_LUZ = "mapared-ruta-luz";
const PANE_RUTA_LUZ_CLIENTE = "mapared-ruta-luz-cliente";
const paneRutaLuz = (nombre, z) => {
    if (!map.getPane(nombre)) map.createPane(nombre).style.zIndex = String(z);
    return nombre;
};
// #3352: el fondo es el color de las banderas del cliente (el mismo de su marcador en el mapa).
const marcarClienteDeRuta = ({ punto, color }, grupo) => {
    const marcador = L.marker(punto, {
        pane: paneRutaLuz(PANE_RUTA_LUZ_CLIENTE, 650),
        icon: L.divIcon({ className: "ruta-luz-cliente", html: '<i class="mdi mdi-account"></i>', iconSize: [30, 30], iconAnchor: [15, 15] }),
        interactive: false,
        keyboard: false,
    });
    if (color) marcador.on("add", () => (marcador.getElement().style.background = color));
    return marcador.addTo(grupo);
};
// El id es client_main_information.id. Sin árbol cargado (o nodo ligero) se pide solo ese nodo.
const clienteEnMapa = async (id) => {
    const clave = `client-${id}`;
    const conPunto = (nodo) => {
        const punto = posicionValida(nodo?.coords);
        return punto ? { punto, color: nodo.color } : null;
    };
    const cargado = conPunto(getNodeByKey(clave));
    if (cargado) return cargado;
    try {
        const { data } = await axios.get("/mapa-red/api/projects/detalle", { params: { keys: clave } });
        return conPunto(data?.nodes?.[0]);
    } catch (e) {
        return null;
    }
};
// Caja de servicio del cliente: la que ya trae la ruta o la ligada a su puerto (sin permiso de cajas, no hay).
const posicionDeCaja = async (id, cajaDeLiga) => {
    try {
        const caja = cajaDeLiga ?? (await axios.get(`/mapa-red/api/clientes/${id}/cajas`)).data?.cajas?.[0]?.layer_id;
        if (!caja) return null;
        const { data } = await axios.get("/mapa-red/api/projects/detalle", { params: { keys: `layer-${caja}` } });
        return posicionValida(data?.nodes?.[0]?.coords);
    } catch (e) {
        return null;
    }
};
// Sin tramos: cliente, si no su caja de servicio, si no el mapa se queda como está.
const enfocarSinRuta = async (id, r, cliente, mia, silencioso) => {
    const punto = cliente?.punto;
    const caja = punto ? null : await posicionDeCaja(id, r?.liga?.caja_layer_id);
    if (mia !== rutaLuzSolicitud) return;
    if (punto) {
        rutaLuzGrupo = L.layerGroup().addTo(map);
        marcarClienteDeRuta(cliente, rutaLuzGrupo);
    }
    if (punto || caja) map.setView(punto || caja, 18);
    if (!silencioso) message(avisoSinRuta(r?.motivo || avisoTramoFinal(r?.puertos), { cliente: !!punto, caja: !!caja }), "warning");
};
// #3465: al pintar una ruta de luz se encienden Clientes y Postes (se pueden apagar a mano); al cerrarla vuelven a
// como estaban, salvo lo que el usuario haya tocado. Snapshot solo en memoria.
let capasAntesDeRutaLuz = null;
const encenderCapasDeRutaLuz = () => {
    if (capasAntesDeRutaLuz) return;
    capasAntesDeRutaLuz = {};
    ["clientes", "postes"].forEach((k) => {
        capasAntesDeRutaLuz[k] = capasEncendidas[k];
        capasEncendidas[k] = true;
        reflejarCapaEnPanel(k);
    });
};
const restaurarCapasDeRutaLuz = () => {
    if (!capasAntesDeRutaLuz) return;
    ["clientes", "postes"].forEach((k) => {
        if (capasEncendidas[k] === true) capasEncendidas[k] = capasAntesDeRutaLuz[k];
        reflejarCapaEnPanel(k);
    });
    capasAntesDeRutaLuz = null;
};
const limpiarRutaLuz = () => {
    restaurarCapasDeRutaLuz();
    rutaLuzSolicitud++;
    rutaLuzGrupo?.remove();
    rutaLuzGrupo = null;
    if (rutaLuzRenderer && map) map.removeLayer(rutaLuzRenderer);
    rutaLuzRenderer = null;
    rutaLuzActiva.value = false;
    rutaLuzCargando.value = false;
    rutaLuzNiveles.value = [];
    rutaLuzUltima = null;
};
const cambiarModoColorRuta = (modo) => {
    modoColorRuta.value = modo === "margen" ? "margen" : "nivel";
    guardarModoColor(modoColorRuta.value);
    if (rutaLuzUltima) verRutaLuz(rutaLuzUltima.tipo, rutaLuzUltima.id);
};
const verRutaLuz = async (tipo, id, silencioso = false) => {
    if (!map || id == null) return;
    rutaLuzUltima = { tipo, id };
    const conMargen = modoColorRuta.value === "margen";
    const mia = ++rutaLuzSolicitud;
    rutaLuzCargando.value = true;
    let r;
    let cliente = null;
    try {
        const [respuesta, enMapa] = await Promise.all([
            axios.get(`/mapa-red/api/ruta-luz/${tipo}/${id}`, conMargen ? { params: { potencia: 1 } } : undefined),
            tipo === "cliente" ? clienteEnMapa(id) : null,
        ]);
        r = respuesta.data;
        cliente = enMapa;
    } catch (e) {
        if (mia === rutaLuzSolicitud) {
            rutaLuzCargando.value = false;
            message("No se pudo calcular la ruta de luz", "warning");
        }
        return;
    }
    if (mia !== rutaLuzSolicitud) return; // llegó otra petición o se cerró
    rutaLuzCargando.value = false;
    if (tipo === "cliente") r = { ...r, puertos_pon: r.puertos ?? [] }; // #1653: misma forma que la ruta por caja
    const tramos = tramosDeRespuesta(r);
    const finales = tipo === "cliente" ? tramosFinales(r.puertos) : []; // #3352: caja → cliente
    rutaLuzGrupo?.remove();
    rutaLuzGrupo = null;
    if (!tramos.length && !finales.length) {
        rutaLuzActiva.value = false;
        if (tipo === "cliente") return enfocarSinRuta(id, r, cliente, mia, silencioso);
        if (!silencioso) message(r?.motivo || "Esta ruta no tiene tramos con coordenadas para pintar", "info");
        return;
    }
    rutaLuzGrupo = L.layerGroup();
    if (rutaLuzRenderer) map.removeLayer(rutaLuzRenderer);
    rutaLuzRenderer = L.svg({ padding: 0.3, pane: paneRutaLuz(PANE_RUTA_LUZ, 450) });
    const potencias = conMargen ? potenciaPorId(r) : null;
    tramos.forEach((t) => {
        const est = conMargen ? estiloMargen(potencias.get(t.id)) : null;
        const linea = L.polyline(t.coords, {
            renderer: rutaLuzRenderer,
            color: est ? est.color : colorNivel(t.nivel),
            weight: 4,
            opacity: 0.95,
            interactive: !!est,
            className: "enlace-fibra ruta-luz",
            ...(est?.dashArray ? { dashArray: est.dashArray } : {}),
        }).addTo(rutaLuzGrupo);
        if (est) linea.bindTooltip(est.tooltip, { sticky: true });
    });
    finales.forEach((t) =>
        L.polyline(t.coords, {
            renderer: rutaLuzRenderer,
            color: cliente?.color || "#1E88E5",
            weight: 4,
            opacity: 0.95,
            ...(t.aproximado ? { dashArray: "3 9" } : {}),
        })
            .bindTooltip(rotuloTramoFinal(t), { sticky: true })
            .addTo(rutaLuzGrupo)
    );
    if (cliente) marcarClienteDeRuta(cliente, rutaLuzGrupo);
    rutaLuzGrupo.addTo(map);
    rutaLuzNiveles.value = [...new Set(tramos.map((t) => Math.min(t.nivel, 3)))].sort();
    rutaLuzActiva.value = true;
    encenderCapasDeRutaLuz();
    const avisoFinal = tipo === "cliente" ? avisoTramoFinal(r.puertos) : "";
    if (avisoFinal && !silencioso) message(avisoFinal, "warning");
    map.fitBounds(L.latLngBounds(puntosDeEncuadre([...tramos, ...finales], cliente?.punto)), { padding: [40, 40], maxZoom: 18 });
};

// #1703 (S8 de #1695): corte marcado en una caja = tramo roto de la troncal (rojo discontinuo + X en la caja).
// Los cortes llegan juntos en GET /mapa-red/api/cortes (sin una petición por ruta). El mapa pinta en canvas,
// así que el tramo usa un renderer SVG propio (mismo criterio que la ruta de luz). Los hilos viejos no se tocan.
let cortesGrupo = null;
let cortesRenderer = null;
const escCorte = (t) => String(t ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
const quitarCortesMapa = () => {
    cortesGrupo?.remove();
    cortesGrupo = null;
    if (cortesRenderer && map) map.removeLayer(cortesRenderer);
    cortesRenderer = null;
};
let cortesDatos = [];
const cargarCortesMapa = async () => {
    if (!map || !capasEncendidas.cortes) return;
    try {
        cortesDatos = (await axios.get("/mapa-red/api/cortes")).data?.cortes ?? [];
    } catch (e) {
        return; // sin cortes que dibujar no se rompe el mapa
    }
    pintarCortes();
};
const pintarCortes = () => {
    if (!map || !capasEncendidas.cortes) return; // se apagó mientras llegaba la respuesta
    quitarCortesMapa();
    const cortes = filtrarCortes(cortesDatos, permitidos.value);
    cortesGrupo = L.layerGroup();
    cortesRenderer = L.svg({ padding: 0.3 });
    cortes.forEach((c) => {
        const hilos = (c.hilos ?? []).map((h) => `${h.buffer ? escCorte(h.buffer) + " " : ""}h${escCorte(h.numero)}${h.color ? " (" + escCorte(h.color) + ")" : ""}`).join(", ");
        const tip = `<b>Corte en ${escCorte(c.caja)}</b><br>Troncal: ${escCorte(c.cable || "sin nombre")}<br>Hilos cortados: ${hilos || "—"}`;
        if (c.tramo) {
            L.polyline(c.tramo, { renderer: cortesRenderer, color: "#dc2626", weight: 2, opacity: 0.5, dashArray: "4 8", className: "corte-tramo" })
                .bindTooltip(tip, { sticky: true })
                .addTo(cortesGrupo);
        }
        L.marker(c.punto, {
            icon: L.divIcon({ className: "corte-x", html: "<span>✕</span>", iconSize: [14, 14], iconAnchor: [7, 7] }),
            interactive: true,
            keyboard: false,
        })
            .bindTooltip(tip)
            .addTo(cortesGrupo);
    });
    cortesGrupo.addTo(map);
};
window.addEventListener("mapared:cortes-cambiaron", cargarCortesMapa);
watch(
    () => capasEncendidas.cortes,
    (encendida) => (encendida ? cargarCortesMapa() : quitarCortesMapa())
);

// #2048: al cambiar el conjunto permitido se repinta lo ya pedido, sin volver al servidor.
const repintarCapasPropias = () => {
    pintarCobertura();
    pintarCoberturaVendible(); // #2691
    pintarSectores();
    pintarCortes();
};

// #1648: el panel lateral pide pintar la ruta de luz de una caja con el evento "mapared:ruta-luz".
const pedirRutaLuz = (ev) => {
    const { tipo, id } = ev?.detail ?? {};
    if (tipo === "caja" || tipo === "puerto" || tipo === "cliente") verRutaLuz(tipo, id);
};
window.addEventListener("mapared:ruta-luz", pedirRutaLuz);

// M5 Fase 1a (#1557): ?nodo=<tipo>:<id> al abrir centra el mapa en ese elemento y abre su ficha.
// Solo lectura del parámetro; tipo = classification del nodo. Inválido o inexistente: se ignora.
const leerNodoDeUrl = () => {
    const m = /^([a-z_]+):(\d+)$/.exec(new URLSearchParams(currentSearch()).get("nodo") ?? "");
    if (!m) return null;
    // #1938: &abrir=configuracion (+ &pestana=conexiones) abre además la configuración del site.
    const q = new URLSearchParams(currentSearch());
    return {
        tipo: m[1],
        id: Number(m[2]),
        abrir: q.get("abrir") === "configuracion",
        pestana: q.get("pestana") === "conexiones" ? "marker-config" : null,
    };
};
const pestanaInicialSite = ref(null);
// #2050: `sync` para que la ficha que se abre en el mismo paso ya se sepa tapada.
watch(() => !!dialogs.value.site_config, (v) => (fichaTapada.value = v), { flush: "sync" });
const abrirNodoDeUrl = () => abrirNodoPorClave(leerNodoDeUrl());
// Reutilizado por «Vistos recientemente» (#1575): pedido = {tipo, id}.
const abrirNodoPorClave = async (pedido) => {
    if (!pedido) return;
    // #1653: ?nodo=cliente:<clientId> → ruta de luz del cliente.
    if (pedido.tipo === "cliente") {
        for (let i = 0; i < 50 && !map; i++) await new Promise((r) => setTimeout(r, 100));
        return verRutaLuz("cliente", pedido.id);
    }
    // #1627: puerto PON → ficha + ruta de luz (los ids son de mapared_devices_ports).
    if (pedido.tipo === "puerto_pon") {
        fichaPuertoId.value = pedido.id;
        for (let i = 0; i < 50 && !map; i++) await new Promise((r) => setTimeout(r, 100));
        return verRutaLuz("puerto", pedido.id);
    }
    for (let i = 0; i < 50 && !map; i++) await new Promise((r) => setTimeout(r, 100));
    if (!map) return;
    // #1627: tipo «caja» = cualquier marcador de la capa; además de centrar pinta su ruta de luz.
    const buscar = () =>
        allNodes.value.find(
            (n) => n.is_layer && (pedido.tipo === "caja" || n.classification === pedido.tipo) && n.id === pedido.id
        );
    let nodo = buscar();
    if (!nodo) {
        await asegurarArbolCompleto();
        nodo = buscar();
    }
    if (!nodo || !(await conDatos(nodo))) return;
    const punto = puntoDe(nodo.coords);
    // #2082: lo pedido por enlace siempre se ve, aunque su tipo esté apagado en «Capas».
    const capa = DIALOG_A_CAPA[nodo.dialog];
    if (capa) capasEncendidas[capa] = true;
    pintarAlLlegar(nodo.key);
    if (punto) {
        map.flyTo(punto, 18);
    } else if (nodo.type !== "marker" && geometriaValida(nodo)) {
        map.fitBounds(nodo.coords, { maxZoom: 18 }); // cables y zonas
    }
    marcarEnArbol(nodo); // #2048: el nodo abierto queda marcado en el árbol (la ficha se abre más abajo, tras el diálogo: #2050)
    currentMarker.value = nodo; // #2082: el árbol se despliega hasta él
    // #1938 · #2082: solo lo que tiene «Configurar» en su menú; cualquier otro nodo ignora «abrir».
    if (pedido.abrir && ["site", "cupboard", "service_box", "junction_box"].includes(nodo.dialog)) {
        pestanaInicialSite.value = pedido.pestana;
        currentObject.value = nodo;
        dialogs.value[`${nodo.dialog}_config`] = true;
    }
    // #2696: con la ficha flotante, el mapa se centra PRIMERO y la ficha aparece después.
    if (punto && !sidePanelFijada.value) await new Promise((r) => setTimeout(r, 350));
    openElementSidePanel(nodo);
    if (pedido.tipo === "caja") verRutaLuz("caja", pedido.id, true); // #1966: sin toast al abrir una caja sin ruta
};
const abrirReciente = (r) => abrirNodoPorClave({ tipo: r.tipo, id: Number(r.id) });
iniciarRecientes(props.usuarioId);
// Atajos de teclado (#1578): «/» enfoca el buscador, Esc cierra la ficha, Backspace o Alt+← = Volver.
// Se ignoran con el foco en un campo editable, con un diálogo abierto o con otros modificadores.
const atajosTeclado = (e) => {
    const t = e.target;
    if (t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName))) return;
    if (document.querySelector(".q-dialog")) return;
    if (e.key === "?" && !e.ctrlKey && !e.metaKey && !e.altKey) {
        e.preventDefault();
        showAtajosAyuda.value = true;
    } else if (e.key === "/" && !e.ctrlKey && !e.metaKey && !e.altKey) {
        e.preventDefault();
        if (sidebarPlegado(splitterModel.value)) lupaAbierta.value = true;
        else document.querySelector(".mapared-buscador-arbol input")?.focus();
    } else if (e.key === "Escape" && sidePanelOpen.value) {
        closeElementSidePanel();
    } else if (
        sidePanelOpen.value && sidePanelHistorial.value.length &&
        ((e.key === "Backspace" && !e.ctrlKey && !e.metaKey && !e.altKey) || (e.key === "ArrowLeft" && e.altKey))
    ) {
        e.preventDefault();
        volverElementSidePanel();
    }
};
window.addEventListener("keydown", atajosTeclado);
// «Volver» de la ficha (#1574): centra el mapa en el elemento anterior.
registrarAlVolver((nodo) => {
    const punto = puntoDe(nodo?.coords);
    if (map && punto) map.flyTo(punto, Math.max(map.getZoom(), 18));
});
// Los nodos llegan de forma asíncrona tras montar: se reintenta al cargar el árbol, una sola vez.
const hechoNodoUrl = ref(false);
watch(
    () => allNodes.value.length,
    (n) => {
        // #3346: la ruta de un cliente no necesita el árbol; se pide de inmediato.
        if (!hechoNodoUrl.value && (n || leerNodoDeUrl()?.tipo === "cliente")) {
            hechoNodoUrl.value = true;
            abrirNodoDeUrl();
        }
    },
    { immediate: true }
);

const onRealoadedProject = (list) => {
    reloadProjects.value = false;
    projects.value = list;
};

// #2725: abre las ramas hasta el elemento, lo selecciona y lo deja a la vista (el scroll lo hace ProjectsComponent).
const verEnArbol = (key) => {
    if (!getNodeByKey(key)) {
        message("El elemento no se encontró en el árbol; actualízalo", "warning");
        return;
    }
    expandedNodes.value = [...new Set([...expandedNodes.value, ...ramasDelNodo(key, getNodeByKey)])];
    if (arbolMin.value) alternarArbol();
    nodoEncontrado.value = { key };
};

const onCreatedObject = (obj, assiggned_routes = [], textoGenerico = null) => {
    currentNode.value = obj;
    // #2703: tras el alta el árbol abre solo la rama del elemento nuevo (la del proyecto activo), lo lleva
    // a la vista y lo resalta; reutiliza el mismo despliegue que «abrir por enlace» (watch de currentMarker).
    nextTick(() => {
        currentMarker.value = obj;
    });
    // #2535/#2724: un solo aviso de alta — dónde quedó guardado si hay proyecto; si no, el texto del formulario.
    const aviso = mensajeGuardado(currentProject.value) ?? textoGenerico;
    // #2725: con proyecto, el aviso ofrece «Ver en el árbol».
    const accion = ofrecerVerEnArbol(currentProject.value, obj) ? { texto: BOTON_VER_EN_ARBOL, alHacer: () => verEnArbol(obj.key) } : null;
    if (aviso) message(aviso, "success", accion);
    assiggned_routes.forEach((r) => {
        let key = `layer-${r.route}`;
        const node = getNodeByKey(key);
        if (node) {
            Object.assign(node, {
                coords: r.coords,
                distance: r.total_distance,
            });
            node.coords = r.coords;
            const l = getLayerByKeyProperty(key);
            if (l) {
                l.setLatLngs(r.coords);
                Object.assign(l.properties, {
                    coords: r.coords,
                    distance: r.total_distance,
                });
            } else {
                tickedNodes.value.push(key);
            }
        }
    });
};

// #2758: poste recién guardado → enciende la capa Postes si estaba apagada, lo centra y abre su ficha.
// #2695: «Guardar y colocar otro» → tras cerrar la ventana se reactiva el modo de colocar con la serie N+1.
const plantillaPoste = ref(null);
let seguirColocandoPoste = null;
const nombreSiguiente = (n) => {
    const m = String(n ?? "").match(/^(.*?)(\d+)\s*$/);
    return m ? `${m[1]}${parseInt(m[2], 10) + 1}` : n ? `${n} 2` : n;
};
const onPoleCreated = async (obj, otro = false) => {
    currentNode.value = obj;
    capasEncendidas[DIALOG_A_CAPA.pole ?? "postes"] = true;
    await nextTick();
    if (otro) {
        seguirColocandoPoste = { type: objectCurrentType.value, project: currentProject.value };
        const { name, ...resto } = obj?.data ?? {};
        plantillaPoste.value = { ...resto, name: nombreSiguiente(name) };
        $q.notify({
            type: "positive",
            message: "Poste guardado",
            position: "top",
            timeout: 4000,
            actions: [{ label: "Ver en el mapa", color: "white", handler: () => verPosteEnMapa(obj) }],
        });
        return;
    }
    plantillaPoste.value = null;
    seguirColocandoPoste = null;
    const nodo = allNodes.value.find((n) => n.is_layer && n.id === obj?.id && n.dialog === "pole") ?? obj;
    if (!nodo?.coords) return;
    const punto = puntoDe(nodo.coords);
    if (nodo.key) pintarAlLlegar(nodo.key);
    if (map && punto) map.flyTo(punto, Math.max(map.getZoom(), 18));
    marcarEnArbol(nodo);
    currentMarker.value = nodo;
    openElementSidePanel(nodo);
};

const verPosteEnMapa = (obj) => {
    const nodo = allNodes.value.find((n) => n.is_layer && n.id === obj?.id && n.dialog === "pole") ?? obj;
    const punto = nodo?.coords ? puntoDe(nodo.coords) : null;
    if (map && punto) map.flyTo(punto, Math.max(map.getZoom(), 18));
};

const onNewComponent = (project, type) => {
    plantillaPoste.value = null;
    seguirColocandoPoste = null;
    saveObject.extrasAlta = null;
    objectCurrentType.value = type;
    currentProject.value = project;
    if (type.dialog === "folder" || type.dialog === "elements_in_serie") {
        dialogs.value[type.dialog] = true;
    } else {
        document.getElementsByClassName(type.element)[0].click();
    }
};

const onEditComponent = async (object) => {
    if (!(await conDatos(object))) return;
    currentObject.value = object;
    // #2704: los tipos con pantalla nueva abren SIEMPRE «Configurar» (igual que el doble clic), no el diálogo viejo.
    dialogs.value[`${object.dialog}${["site", "cupboard", "service_box", "junction_box"].includes(object.dialog) ? "_config" : ""}`] = true;
};

const onDestroyComponent = (object) => {
    if (tienePosicion(object)) {
        removeLayerByKey(object.key);
    } else {
        removeLayerOnCascade(object);
    }
};

const removeLayerOnCascade = (object) => {
    object.children.forEach((o) => {
        if (tienePosicion(o)) {
            removeLayerByKey(o.key);
        } else {
            removeLayerOnCascade(o);
        }
    });
};

// MR-20 (item roadmap #956) — semáforo de ocupación de puertos por NAP (D16).
// Fuente de datos: MapaRedNapOcupacionService (mismo servicio del dashboard D16, decisión q1).
const MAPA_RED_LAYER_MODEL = "App\\Modules\\Addons\\MapaRed\\Models\\MapaRedLayer";
const soloNapsConPuertosLibres = ref(false);
const ocupacionSemaforoColor = {
    gris: "gray",
    amarillo: "beige",
    naranja: "orange",
    rojo: "red",
};

// MR-21 (item #957/#9990489) — semáforo de salud por NAP (D17). Paleta distinta a la de
// ocupación para no chocar visualmente entre ambos modos del toggle.
const vistaSemaforoNap = ref("ocupacion");
// #1809 — color de las cajas: "semaforo" (ocupación/salud, el de siempre) | "zona" | "puerto" (de salida).
const modoColorCajas = ref("semaforo");
const leyendaCajasVisible = ref(true);
const trazaResumen = ref(null);
let coloresCajas = {};
const saludSemaforoColor = {
    verde: "green",
    amarillo: "beige",
    rojo: "red",
    gris: "gray",
};

const aplicarFiltroACapa = (layer) => {
    if (layer.properties?.dialog !== "service_box") {
        return;
    }
    // MR-22 Fase 2 (#9990458): el toggle "naps" del panel de capas manda primero.
    const ocupacion = layer.properties.ocupacion;
    const sinPuertos = soloNapsConPuertosLibres.value && ocupacion && ocupacion.puertos_usados >= ocupacion.puertos_totales;
    reserva.aplicar(layer, capaVisiblePorEstado("naps") && !sinPuertos && pasaFiltroDeRutas(layer), map);
};

// #2667: las herramientas de Datos que solo cambian el mapa avisan qué hicieron (antes callaban).
const avisarDatos = (a) => $q.notify({ ...a, position: "top", timeout: 5000, group: false });

const toggleFiltroPuertosLibres = (activo) => {
    soloNapsConPuertosLibres.value = activo;
    capasDibujadas.eachLayer((layer) => aplicarFiltroACapa(layer));
    avisarDatos(avisoFiltroLibres(activo, contarCajas(capasDibujadas)));
};

// MR-21 (item #957/#9990489) — el ÍCONO sigue el toggle vistaSemaforoNap (ocupación D16 vs.
// salud D17); si falta el dato del modo activo, no se toca el ícono (fallback sin cambio).
const aplicarColorMarcador = (layer) => {
    if (!layer || layer.properties?.dialog !== "service_box" || typeof layer.setIcon !== "function") {
        return;
    }
    if (layer.properties.type !== "marker") {
        return;
    }
    if (modoColorCajas.value !== "semaforo") {
        // #1809: zona / puerto de salida; sin dato → neutro (nunca se inventa un color).
        const clave = claveCaja(layer.properties.traza, modoColorCajas.value);
        const color = clave ? (coloresCajas[clave] ?? COLOR_SIN_DATO) : COLOR_SIN_DATO;
        layer.setIcon(
            L.AwesomeMarkers.icon({
                icon: iconoDeModelo(layer.properties.modelo_caja_id) ?? layer.properties.icon,
                markerColor: color.marker,
                iconColor: layer.properties.icon_color ?? "#FFFFFF",
                prefix: "mdi",
            })
        );
        return;
    }
    const dato =
        vistaSemaforoNap.value === "salud" ? layer.properties.salud : layer.properties.ocupacion;
    if (!dato) {
        return;
    }
    const paleta = vistaSemaforoNap.value === "salud" ? saludSemaforoColor : ocupacionSemaforoColor;
    // MR-21 (sesión 2026-10-09): caída de potencia vs. instalación es una bandera APARTE del
    // semáforo de color (puede caer sin llegar a rojo) — se marca cambiando el glifo del
    // marcador a una alerta, sin pelear con el color que ya indica online/offline.
    const esCaida = vistaSemaforoNap.value === "salud" && dato.caida_detectada;
    layer.setIcon(
        L.AwesomeMarkers.icon({
            icon: esCaida ? "mdi-alert" : iconoDeModelo(layer.properties.modelo_caja_id) ?? layer.properties.icon,
            markerColor: paleta[dato.semaforo] ?? "gray",
            iconColor: layer.properties.icon_color ?? "#FFFFFF",
            prefix: "mdi",
        })
    );
};

// Concatena ambos datos (ocupación + salud) en el tooltip informativamente; solo el ÍCONO
// sigue el toggle.
const actualizarTooltip = (layer) => {
    if (!layer || layer.properties?.dialog !== "service_box") {
        return;
    }
    if (!layer.properties.text_node_base) {
        layer.properties.text_node_base = layer.properties.text_node;
    }
    let texto = layer.properties.text_node_base;
    const ocupacion = layer.properties.ocupacion;
    if (ocupacion) {
        texto += ` · ${ocupacion.puertos_usados}/${ocupacion.puertos_totales} puertos (${ocupacion.porcentaje}%)`;
    }
    const salud = layer.properties.salud;
    if (salud) {
        texto += ` · salud: ${salud.semaforo} (${salud.total_onus} ONUs)`;
        if (salud.caida_detectada) {
            texto += " · ⚠ caída de potencia detectada";
        }
    }
    const traza = layer.properties.traza;
    if (traza) {
        texto += traza.zona ? ` · zona ${traza.zona}` : " · sin zona";
        texto += traza.pon ? ` · ${textoRuta(traza)}` : " · sin trazabilidad (sin puerto PON)";
    }
    layer.properties.text_node = texto;
    layer.bindTooltip(layer.properties.text_node);
};

// Color del marcador según la escala D16 + tooltip "usados/totales (%)" (decisión q3: hover mínimo).
const aplicarSemaforoOcupacion = (layer, ocupacion) => {
    if (!layer || !ocupacion || layer.properties?.dialog !== "service_box") {
        return;
    }
    layer.properties.ocupacion = ocupacion;
    aplicarColorMarcador(layer);
    actualizarTooltip(layer);
    aplicarFiltroACapa(layer);
};

// Simétrica a aplicarSemaforoOcupacion, para el semáforo de salud D17.
const aplicarSemaforoSalud = (layer, salud) => {
    if (!layer || !salud || layer.properties?.dialog !== "service_box") {
        return;
    }
    layer.properties.salud = salud;
    aplicarColorMarcador(layer);
    actualizarTooltip(layer);
};

// Lote (decisión q1): una sola llamada por tanda de `drawLayers`, no una por marcador.
const aplicarOcupacionNaps = async (nodes) => {
    const napIds = nodes
        .filter((o) => o.dialog === "service_box" && o.id != null)
        .map((o) => o.id);
    if (napIds.length === 0) {
        return;
    }
    const ocupacionPorId = await getOcupacionLote(MAPA_RED_LAYER_MODEL, napIds);
    if (!ocupacionPorId) {
        return;
    }
    napIds.forEach((id) => {
        const layer = getLayerByKeyProperty(`layer-${id}`);
        if (layer && ocupacionPorId[id]) {
            aplicarSemaforoOcupacion(layer, ocupacionPorId[id]);
        }
    });
};

// Simétrica a aplicarOcupacionNaps: una sola llamada por tanda de `drawLayers` (D17).
const aplicarSaludNaps = async (nodes) => {
    const napIds = nodes
        .filter((o) => o.dialog === "service_box" && o.id != null)
        .map((o) => o.id);
    if (napIds.length === 0) {
        return;
    }
    const saludPorId = await getSaludLote(MAPA_RED_LAYER_MODEL, napIds);
    if (!saludPorId) {
        return;
    }
    napIds.forEach((id) => {
        const layer = getLayerByKeyProperty(`layer-${id}`);
        if (layer && saludPorId[id]) {
            aplicarSemaforoSalud(layer, saludPorId[id]);
        }
    });
};

// #1809 — zona y puerto de salida por lotes (≤200 cajas por petición, nunca una por caja).
let leyendaCajasEl = null;
const pintarLeyendaCajas = () => {
    if (!leyendaCajasEl) return;
    const modo = modoColorCajas.value;
    if (modo === "semaforo" || !leyendaCajasVisible.value) {
        leyendaCajasEl.style.display = "none";
        return;
    }
    const filas = Object.entries(coloresCajas)
        .map(([k, c]) => `<div class="leyenda-cajas__fila"><span class="leyenda-cajas__muestra" style="background:${c.hex}"></span>${k}</div>`)
        .join("");
    const r = trazaResumen.value;
    const aviso = r
        ? `<div class="leyenda-cajas__aviso"><span class="leyenda-cajas__muestra" style="background:${COLOR_SIN_DATO.hex}"></span>Sin trazabilidad: ${
              modo === "zona" ? r.sin_zona : r.sin_puerto_pon
          } de ${r.total} (${modo === "zona" ? "sin zona" : "sin puerto PON"})</div>`
        : "";
    leyendaCajasEl.innerHTML = `<b>${modo === "zona" ? "Zona PON" : "Puerto de salida"}</b>${filas}${aviso}`;
    leyendaCajasEl.style.display = "block";
};

const recalcularColoresCajas = () => {
    const claves = [];
    capasDibujadas.eachLayer((l) => {
        if (l.properties?.dialog === "service_box") {
            const k = claveCaja(l.properties.traza, modoColorCajas.value);
            if (k) claves.push(k);
        }
    });
    coloresCajas = asignarColores(claves);
    capasDibujadas.eachLayer((l) => aplicarColorMarcador(l));
    pintarLeyendaCajas();
};

const cargarTrazabilidadCajas = async (nodes) => {
    const ids = nodes.filter((o) => o.dialog === "service_box" && o.id != null).map((o) => o.id);
    const acum = { total: 0, sin_zona: 0, sin_puerto_pon: 0 };
    for (let i = 0; i < ids.length; i += 200) {
        const data = await getTrazabilidadLote(ids.slice(i, i + 200));
        if (!data) return;
        Object.keys(acum).forEach((k) => (acum[k] += data.resumen?.[k] ?? 0));
        Object.entries(data.cajas).forEach(([id, traza]) => {
            const layer = getLayerByKeyProperty(`layer-${id}`);
            if (layer) {
                layer.properties.traza = traza;
                actualizarTooltip(layer);
            }
        });
    }
    trazaResumen.value = acum;
    recalcularColoresCajas();
};

const cambiarModoColorCajas = (modo) => {
    modoColorCajas.value = modo;
    recalcularColoresCajas();
};

// #3229 — al llegar o cambiar el catálogo de modelos se repintan solo las cajas que tienen uno (una
// sola petición para todo el mapa).
cargarModelos();
watch(modelosDeCaja, () =>
    capasDibujadas.eachLayer((l) => {
        if (!l.properties?.modelo_caja_id) return;
        updateLayerFromObject(l, l.properties);
        aplicarColorMarcador(l);
    })
);

// Repinta los íconos ya cargados con el dato ya cacheado (sin nueva request de red).
const toggleVistaSemaforoNap = (vista) => {
    vistaSemaforoNap.value = vista;
    capasDibujadas.eachLayer((layer) => aplicarColorMarcador(layer));
    avisarDatos(avisoVistaCajas(vista, contarCajas(capasDibujadas), modoColorCajas.value)); // #2667
};

// #3163: al marcar una rama de troncales el mapa se acerca si no se distinguirían (abre en zoom 5 sin vista
// guardada). Quien ya está mirando la zona conserva su vista.
const encuadrarMarca = async (claves) => {
    if (!map || !capasEncendidas.troncales) return;
    const nodos = claves.map((k) => getNodeByKey(k)).filter((n) => n?.dialog === "route");
    if (nodos.length < 2) return; // una troncal suelta no mueve el mapa
    const ligeros = nodos.filter(esLigero); // árbol ligero: primero llegan sus trazos
    if (ligeros.length) await completarNodos(ligeros);
    const caja = limitesDeTroncales(nodos.filter((n) => permitida(n.key)));
    if (!caja) return;
    const limites = L.latLngBounds([caja.sur, caja.oeste], [caja.norte, caja.este]);
    const zoomIdeal = map.getBoundsZoom(limites, false, L.point(80, 80));
    if (convieneEncuadrar({ caja, vista: limitesDelMapa(), zoom: map.getZoom(), zoomIdeal })) {
        map.fitBounds(limites, { padding: [40, 40], maxZoom: 18 });
    }
};

// #3184: selector «Vista». Las zonas elegidas se marcan en el árbol (así pasan por `permitida`) y el mapa se
// encuadra en ellas; al cambiar de vista solo se apaga lo que el selector encendió.
const claveMarcasVista = () => `mapared:vista-marcas:${props.usuarioId ?? ""}`;
let turnoVista = 0;
// #3100: además de las zonas se enciende lo que cae dentro; los chips recortan y el panel Capas lo cuenta.
const zonaVista = ref({ ids: [], elementos: [] });
const filtrosVista = ref({ ...FILTROS_VACIOS });
const elementosFiltrados = computed(() => filtrarElementos(zonaVista.value.elementos, filtrosVista.value));
const proyectosDeZona = computed(() =>
    [...new Set(zonaVista.value.elementos.map((e) => e.project_id).filter((id) => id != null))].map((id) => ({
        id,
        nombre: (getNodeByKey(`project-${id}`) ?? getNodeByKey(`network-${id}`))?.name || `Proyecto ${id}`,
    }))
);
const tamanosDeZona = computed(() => tamanosDeFibra(zonaVista.value.elementos));
const conteosCapas = {}; // capa -> <small> de su fila en el panel Capas
const pintarConteos = () => {
    const conteos = zonaVista.value.ids.length ? contarPorCapa(elementosFiltrados.value) : null;
    Object.entries(conteosCapas).forEach(([capa, el]) => {
        const n = conteos?.[capa];
        el.textContent = conteos ? (n == null ? "sin dato" : n.toLocaleString("es-MX")) : "";
    });
};
watch([zonaVista, elementosFiltrados], pintarConteos);

const marcarVista = (claves) => {
    let delSelector = [];
    try {
        delSelector = JSON.parse(localStorage.getItem(claveMarcasVista())) ?? [];
    } catch (e) {
        delSelector = [];
    }
    const r = marcasDeVista({ marcados: tickedNodes.value, delSelector, claves });
    localStorage.setItem(claveMarcasVista(), JSON.stringify(r.delSelector));
    tickedNodes.value = r.marcados;
};
const clavesDeVista = () => [
    ...zonaVista.value.ids.map((id) => `layer-${id}`),
    ...elementosFiltrados.value.map(claveDeElemento),
];
const cambiarFiltrosVista = (filtros) => {
    filtrosVista.value = filtros;
    marcarVista(clavesDeVista());
};

const aplicarVista = async (ids) => {
    const turno = ++turnoVista;
    let respuesta = null;
    if (ids?.length) {
        [respuesta] = await Promise.all([getElementosDeZonas(ids), asegurarArbolCompleto().catch(() => {})]);
    }
    const nodos = (ids ?? []).map((id) => getNodeByKey(`layer-${id}`)).filter(Boolean);
    const ligeros = nodos.filter(esLigero);
    if (ligeros.length) await completarNodos(ligeros);
    if (turno !== turnoVista) return; // ya se eligió otra cosa
    if (ids?.length && !respuesta) message("No se pudo contar lo que hay en la zona; intenta de nuevo", "warning");
    if (!ids?.length) filtrosVista.value = { ...FILTROS_VACIOS };
    zonaVista.value = {
        ids: nodos.map((n) => Number(n.key.replace("layer-", ""))),
        // Solo lo que está en el árbol de esta persona.
        elementos: (respuesta?.elementos ?? []).filter((e) => getNodeByKey(claveDeElemento(e))),
    };
    marcarVista(clavesDeVista());
    await nextTick();
    const caja = limitesDeRegiones(nodos.filter((n) => permitida(n.key)).map((n) => getNodeByKey(n.key)), ids);
    if (map && caja) {
        map.fitBounds([[caja.sur, caja.oeste], [caja.norte, caja.este]], { padding: [40, 40], maxZoom: 18 });
    } else if (ids?.length) {
        message("Las zonas elegidas no tienen un trazo para encuadrar el mapa", "info");
    }
};

const drawLayers = (selectedLayers, noSelectedLayers = []) => {
    // #2226: lo marcado que aún viene sin coordenadas se pide y se dibuja al llegar (sigue valiendo el permiso).
    const porPedir = new Set(selectedLayers.filter((o) => esLigero(o) && o.has_coords && permitida(o.key)));
    if (porPedir.size) {
        completarNodos([...porPedir]).then(() => {
            drawLayers([...porPedir].filter((o) => !esLigero(o)));
            pintarSectores();
        });
        selectedLayers = selectedLayers.filter((o) => !porPedir.has(o));
    }
    // #2917: primero los marcadores del encuadre (+ margen); el resto espera en `marcadoresPendientes`
    // y se agrega al mover el mapa (moveend). Lo ya agregado nunca se quita por esto.
    selectedLayers = diferirFueraDeEncuadre(selectedLayers);
    pintarNodos(selectedLayers);
    noSelectedLayers.forEach((key) => {
        marcadoresPendientes.delete(key);
        removeLayerByKey(key);
    });
    refrescarTodaLaRed(); // #3091
};

const marcadoresPendientes = new Map(); // #2917: key -> nodo aún sin agregar al mapa

const limitesDelMapa = () => {
    if (!map) return null;
    const b = map.getBounds();
    return { sur: b.getSouth(), oeste: b.getWest(), norte: b.getNorth(), este: b.getEast() };
};

const diferirFueraDeEncuadre = (nodos) => {
    const { visibles, resto } = separarPorEncuadre(nodos, limitesDelMapa(), 0.5, puntoDe);
    // Un nodo ya dibujado se actualiza siempre (no se difiere); los nuevos fuera de encuadre esperan.
    const aDiferir = resto.filter((o) => !getLayerByKeyProperty(o.key));
    const actualizar = resto.filter((o) => getLayerByKeyProperty(o.key));
    aDiferir.forEach((o) => marcadoresPendientes.set(o.key, o));
    return [...visibles, ...actualizar];
};

const pintarPendientesDelEncuadre = () => {
    if (!marcadoresPendientes.size) return;
    const { visibles } = separarPorEncuadre([...marcadoresPendientes.values()], limitesDelMapa(), 0.5, puntoDe);
    if (!visibles.length) return;
    visibles.forEach((o) => marcadoresPendientes.delete(o.key));
    pintarNodos(visibles);
};

// #3061: halo de potencia de las cajas de servicio visibles, en lote; al llegar se repinta su icono.
const pintarHalosCajas = async (nodos) => {
    const cajas = nodos.filter((o) => o.dialog === "service_box" && o.id != null);
    if (!cajas.length) return;
    const recibidos = new Set(await cargarHalos(axios, cajas.map((o) => o.id)));
    cajas.forEach((o) => {
        if (!recibidos.has(Number(o.id))) return;
        const layer = getLayerByKeyProperty(o.key);
        if (layer) updateLayerFromObject(layer, o);
    });
};

const pintarNodos = (selectedLayers) => {
    pintarHalosCajas(selectedLayers).catch(() => {});
    processInBatches(selectedLayers, TAM_LOTE, (batch) => {
        refrescarTodaLaRed(); // #3091: el conteo avanza con los lotes
        batch.forEach((o) => {
            // #2048: el permiso se pregunta aquí porque las tandas siguen corriendo después de desmarcar.
            if (!permitida(o.key) || !dibujable(o)) return;
            // #2236: el fallo de un nodo no corta la tanda.
            try {
                let layer = getLayerByKeyProperty(o.key);
                if (!layer) {
                    layer = createLayerFromObject(o);
                    layer.addTo(drawnItems);
                } else {
                    updateLayerFromObject(layer, o);
                }
                if (showTooltips) {
                    openTooltips(layer, showTooltips);
                }
                layer.on("dblclick", function (e) {
                    if (o.dialog === "client") {
                        window.open(
                            `/cliente/editar/${o.properties.client_id}`,
                            "_blank"
                        );
                    } else if (!hasLayerEdit.value) {
                        currentObject.value = o;
                        dialogs.value[`${o.dialog}_config`] = true;
                    }
                });
                layer.on("contextmenu", function (e) {
                    L.DomEvent.stopPropagation(e);
                    if (modoTrazar.value && nodoOrigenTrazar.value) {
                        // MR-23 fase 4a (item roadmap #9990519): clic derecho sobre un nodo
                        // cancela la selección de origen en curso, sin apagar la herramienta.
                        cancelarSeleccionTrazar();
                        return;
                    }
                    layer.options.contextmenu = addInSerie.value;
                });
                // MR-23 fase 4a (item roadmap #9990519): en modo "Trazar", el clic sobre un nodo
                // YA existente lo elige como origen/destino en vez de su comportamiento normal
                // (abrir panel/asignar cliente, que sigue viviendo en createLayerFromObject).
                layer.on("click", function (e) {
                    if (modoTrazar.value) {
                        L.DomEvent.stopPropagation(e);
                        clickNodoTrazar(e.target.properties, e.target);
                    }
                });
            } catch (error) {
                console.warn(`Mapa de red: no se pudo dibujar el nodo ${o.id}`, error);
            }
        });
    }).then(() => {
        aplicarOcupacionNaps(selectedLayers);
        aplicarSaludNaps(selectedLayers);
        cargarTrazabilidadCajas(selectedLayers);
        aplicarVisibilidadCapas();
        raquetas.cargar(); // #2781
        refrescarTodaLaRed(); // #3091
    });
};

// #2913: pinta por lotes de TAM_LOTE (~300) con un cuadro de animación entre lote y lote,
// para que el mapa no se congele. Ícono, color, clics y globos no cambian.
const processInBatches = (data, batchSize, processBatch) => {
    return new Promise((resolve) => {
        const lotes = marcadoresPorLotes(data, TAM_LOTE);
        let i = 0;
        const siguiente = () => {
            if (i >= lotes.length) return resolve();
            processBatch(lotes[i++]);
            if (i < lotes.length) requestAnimationFrame(siguiente);
            else resolve();
        };
        siguiente();
    });
};

const removeLayerByKey = (key) => {
    let layer = getLayerByKeyProperty(key);
    if (layer) {
        quitarCapaDibujada(layer);
    }
};

const setDefaultData = () => {
    for (const key in dialogs.value) {
        dialogs.value[key] = false;
    }
    currentObject.value = null;
    objectCurrentType.value = null;
    if (drawLayer.value) {
        map.removeLayer(drawLayer.value);
    }
    drawLayer.value = null;
    currentClientLayer = null;
    guardarRuta.value = null; // #3090: cancelar descarta el trazo sin guardar nada
    if (!seguirColocandoPoste) saveObject.extrasAlta = null;
};

const onDialogHide = (object) => {
    if (object.id) {
        marcarEnArbol(object);
        drawLayers([object]);
        if (currentClientLayer) {
            clientsLayers.removeLayer(currentClientLayer);
        }
    }
    setDefaultData();
    if (seguirColocandoPoste) {
        objectCurrentType.value = seguirColocandoPoste.type;
        currentProject.value = seguirColocandoPoste.project;
        seguirColocandoPoste = null;
        nextTick(() => document.getElementsByClassName("leaflet-draw-draw-marker")[0]?.click());
    }
};

const getGeoJsonFeatureCollection = () => {
    const geojsonFeatureCollection = {
        type: "FeatureCollection",
        features: [],
    };
    capasDibujadas.eachLayer(function (layer) {
        let props = layer.properties,
            properties = {
                name: props.name,
            },
            type = props.type,
            descripcionHtml =
                '<div style="font-family: Arial, sans-serif;"><table border="1" cellpadding="5" cellspacing="0" style="border-collapse: collapse;">';

        for (const key in props) {
            if (key !== "name" && !excludesProperties.includes(key)) {
                descripcionHtml += `<tr><td><strong>${
                    key === "text" ? "Tipo" : objectProperties[key]
                }:</strong></td><td>${props[key]}</td></tr>`;
            }
        }
        if (type === "polyline") {
            descripcionHtml += `<tr><td><strong>Fibras:</strong></td><td>${props.data.fibers_amount}</td></tr>`;
        }
        descripcionHtml += "</table></div>";
        properties["description"] = descripcionHtml;

        if (layer.options) {
            // --- Estilo de Línea/Contorno (Stroke) ---

            // Leaflet usa 'color' para el trazo y 'opacity' para la opacidad del trazo.
            const strokeColor = layer.options.color || "#3388ff";
            // #2061: se exporta el estilo propio del cable, no el atenuado por una ruta encendida.
            const trazo = { ...layer.options, ...layer.estiloPleno };
            const strokeOpacity =
                trazo.opacity !== undefined ? trazo.opacity : 1.0;
            const strokeWeight =
                trazo.weight !== undefined ? trazo.weight : 3;

            // Propiedades GeoJSON que tokml mapea a KML <LineStyle>
            properties.stroke = toKmlColor(strokeColor, strokeOpacity);
            properties["stroke-width"] = strokeWeight;

            // --- Estilo de Relleno (Fill) ---
            if (type === "polygon" || type === "circle") {
                // Leaflet usa 'fillColor' y 'fillOpacity'
                const fillColor = layer.options.fillColor || strokeColor;
                const fillOpacity =
                    layer.options.fillOpacity !== undefined
                        ? layer.options.fillOpacity
                        : 0.2;

                // Propiedades GeoJSON que tokml mapea a KML <PolyStyle>
                properties.fill = toKmlColor(fillColor, fillOpacity);

                // KML requiere la etiqueta <fill> para habilitar el relleno.
                // Esto se habilita si hay color de relleno, pero tokml lo infiere de 'fill' y 'fill-opacity'.
            }

            // --- Estilo de Marcador (Marker) ---
            if (type === "marker") {
                // Puedes asignar un color fijo o basado en datos a 'marker-color'
                properties["marker-color"] =
                    properties["marker-color"] || "#ff0000";
            }
        }
        if (type === "marker") {
            const latlng = layer.getLatLng();
            const feature = {
                type: "Feature",
                properties: properties,
                geometry: {
                    type: "Point",
                    coordinates: [latlng.lng, latlng.lat],
                },
            };
            geojsonFeatureCollection.features.push(feature);
        }
        if (type === "polyline") {
            const latlngs = layer.getLatLngs();
            const coordinates = latlngs.map((ll) => [ll.lng, ll.lat]);
            const feature = {
                type: "Feature",
                properties: properties,
                geometry: {
                    type: "LineString",
                    coordinates: coordinates,
                },
            };
            geojsonFeatureCollection.features.push(feature);
        } else if (type === "polygon") {
            const latlngs = layer.getLatLngs();
            const coordinates = latlngs.map((ring) =>
                Array.isArray(ring)
                    ? ring.map((ll) => [ll.lng, ll.lat])
                    : [ring].map((ll) => [ll.lng, ll.lat])
            );
            const feature = {
                type: "Feature",
                properties: properties,
                geometry: {
                    type: "Polygon",
                    coordinates: coordinates,
                },
            };
            geojsonFeatureCollection.features.push(feature);
        } else if (type === "circle") {
            const center = layer.getLatLng();
            const radius = layer.getRadius();
            properties.radius = radius;
            const feature = {
                type: "Feature",
                properties: properties,
                geometry: {
                    type: "Polygon",
                    coordinates: generarPoligonoParaCirculo(center, radius),
                },
            };
            geojsonFeatureCollection.features.push(feature);
        }
    });
    return geojsonFeatureCollection;
};

// GeoJSON no tiene círculos: se exportan como un polígono de 64 lados (radio en metros).
const generarPoligonoParaCirculo = (centro, radio, lados = 64) => {
    const dLat = radio / 111320;
    const dLng = dLat / Math.cos((centro.lat * Math.PI) / 180);
    const anillo = Array.from({ length: lados }, (_, i) => {
        const a = (2 * Math.PI * i) / lados;
        return [centro.lng + dLng * Math.cos(a), centro.lat + dLat * Math.sin(a)];
    });
    return [[...anillo, anillo[0]]];
};

const updateLoadingExport = (e, load) => {
    loadingExport.value[e] = load;
    loadingExport.value.loading = load;
};

const exportToKml = async () => {
    updateLoadingExport("kml", true);
    const kmlString = tokml(getGeoJsonFeatureCollection());
    const blob = new Blob([kmlString], {
        type: "application/vnd.google-earth.kml+xml",
    });
    const data = URL.createObjectURL(blob);
    exportMap(data, "mapa.kml");
    updateLoadingExport("kml", false);
};

const exportToKmz = async () => {
    updateLoadingExport("kmz", true);
    loadingExport.value.loading = true;
    try {
        const kmlString = tokml(getGeoJsonFeatureCollection());
        const JSZip = await cargarZip();
        const zip = new JSZip();
        zip.file("doc.kml", kmlString);
        const blob = await zip.generateAsync({ type: "blob" });
        const data = URL.createObjectURL(blob);
        exportMap(data, "mapa.kmz");
    } catch (error) {
        console.error(error);
        alert("No se pudo exportar el mapa. Recarga la página e inténtalo de nuevo.");
    } finally {
        updateLoadingExport("kmz", false);
    }
};

const exportToImage = () => {
    updateLoadingExport("img", true);
    const mapPane = map.getPanes().mapPane;
    const originalParent = mapPane.parentNode;
    const clipper = document.createElement("div");
    const mapSize = map.getSize();
    clipper.style.position = "absolute";
    clipper.style.top = "0px";
    clipper.style.left = "0px";
    clipper.style.width = mapSize.x + "px";
    clipper.style.height = mapSize.y + "px";
    clipper.style.overflow = "hidden";
    originalParent.appendChild(clipper);
    clipper.appendChild(mapPane);
    domtoimage
        .toPng(clipper)
        .then(function (dataUrl) {
            exportMap(dataUrl, "mapa.png");
        })
        .catch(function (error) {
            console.error("Oops, algo salió mal!", error);
            alert(
                "No se pudo exportar el mapa. Revisa la consola para más detalles."
            );
        })
        .finally(() => {
            updateLoadingExport("img", false);
            originalParent.appendChild(mapPane);
            originalParent.removeChild(clipper);
        });
};

const exportToPdf = () => {
    updateLoadingExport("pdf", true);
    // La librería baja mientras se toma la imagen del mapa.
    const libreria = cargarPdf();
    libreria.catch(() => {});
    const mapPane = map.getPanes().mapPane;
    const originalParent = mapPane.parentNode;
    const clipper = document.createElement("div");
    const mapSize = map.getSize();

    clipper.style.position = "absolute";
    clipper.style.top = "0px";
    clipper.style.left = "0px";
    clipper.style.width = mapSize.x + "px";
    clipper.style.height = mapSize.y + "px";
    clipper.style.overflow = "hidden";

    originalParent.appendChild(clipper);
    clipper.appendChild(mapPane);

    domtoimage
        .toPng(clipper)
        .then(async function (dataUrl) {
            const jsPDF = await libreria;
            const pdf = new jsPDF({
                orientation: "landscape",
                unit: "mm",
                format: "a4",
            });
            const pageWidth = pdf.internal.pageSize.getWidth();
            const pageHeight = pdf.internal.pageSize.getHeight();
            const margin = 10;
            const pdfWidth = pageWidth - margin * 2;
            const pdfHeight = pageHeight - margin * 2;
            const mapWidth = mapSize.x;
            const mapHeight = mapSize.y;
            const mapRatio = mapWidth / mapHeight;
            const pdfRatio = pdfWidth / pdfHeight;
            let imgWidth, imgHeight;
            if (mapRatio > pdfRatio) {
                imgWidth = pdfWidth;
                imgHeight = pdfWidth / mapRatio;
            } else {
                imgHeight = pdfHeight;
                imgWidth = pdfHeight * mapRatio;
            }
            const x = (pageWidth - imgWidth) / 2;
            const y = (pageHeight - imgHeight) / 2;
            pdf.addImage(dataUrl, "PNG", x, y, imgWidth, imgHeight);
            pdf.save("mapa.pdf");
        })
        .catch(function (error) {
            console.error(error);
            alert("No se pudo exportar el mapa. Recarga la página e inténtalo de nuevo.");
        })
        .finally(() => {
            updateLoadingExport("pdf", false);
            originalParent.appendChild(mapPane);
            originalParent.removeChild(clipper);
        });
};

const exportMap = (data, name) => {
    const link = document.createElement("a");
    link.href = data;
    link.download = name;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(data);
};

const toKmlColor = (hexColor, opacity = 1) => {
    if (!hexColor || hexColor.length !== 7 || hexColor.charAt(0) !== "#") {
        return "ff000000";
    }
    const red = hexColor.slice(1, 3);
    const green = hexColor.slice(3, 5);
    const blue = hexColor.slice(5, 7);
    const alphaDecimal = Math.round(opacity * 255);
    const alpha = alphaDecimal.toString(16).padStart(2, "0");
    return alpha + blue + green + red;
};
</script>
<style>
.buscador-ocupado { position: absolute; top: 56px; left: 50%; transform: translateX(-50%); z-index: 1200; background: #fff; color: #333; padding: 6px 14px; border-radius: 16px; box-shadow: 0 2px 8px rgba(0,0,0,.3); font-size: 13px; pointer-events: none; }
/* #2436: cabecera del árbol, pestaña vertical al minimizarlo y «Mi red» oculta (solo con la barra nueva). */
.mapared-arbol-cab { display: flex; align-items: center; justify-content: space-between; height: 32px; padding: 0 8px; font-weight: 700; background: #fff; color: #1f2937; border-bottom: 1px solid #cbd5e1; }
.mapared-arbol-cab--oscuro { background: #1f2937; color: #f1f5f9; border-bottom-color: #475569; }
.mapared-arbol-cab button { border: 0; background: transparent; color: inherit; cursor: pointer; min-width: 28px; min-height: 28px; border-radius: 6px; }
.mapared-arbol-cab button:hover, .mapared-arbol-pestana:hover { background: rgba(30,136,229,.15); }
.mapared-arbol-cab button:focus-visible, .mapared-arbol-pestana:focus-visible { outline: 2px solid #1e88e5; outline-offset: 1px; }
.mapared-arbol-pestana { position: absolute; left: 0; bottom: 56px; z-index: 1002; display: flex; align-items: center; gap: 4px; padding: 10px 4px; border: 1px solid #cbd5e1; border-left: 0; border-radius: 0 8px 8px 0; background: #fff; color: #1f2937; cursor: pointer; writing-mode: vertical-rl; box-shadow: 0 1px 5px rgba(0,0,0,.35); }
.mapared-arbol-pestana--oscuro { background: #1f2937; color: #f1f5f9; border-color: #475569; }
.ruta-luz-cliente { display: flex; align-items: center; justify-content: center; background: #1E88E5; color: #fff; border: 3px solid #fff; border-radius: 50%; box-shadow: 0 1px 6px rgba(0,0,0,.45); font-size: 17px; }
.mapared-red-oculta .leaflet-overlay-pane, .mapared-red-oculta .leaflet-marker-pane, .mapared-red-oculta .leaflet-shadow-pane, .mapared-red-oculta .leaflet-tooltip-pane { visibility: hidden; }
</style>
<style>
/* #1703: la X del corte de hilo en el punto de la caja. */
.corte-x { background: none; border: 0; }
.corte-x span { display: block; width: 14px; height: 14px; line-height: 12px; text-align: center; font-weight: 700; font-size: 9px; color: #fff; background: #dc2626; border: 1px solid #fff; border-radius: 50%; opacity: .6; }
.no-gutter-x > * {
    margin-left: 0px !important;
}
.q-checkbox.row {
    width: auto;
    padding-left: 5px !important;
}
.q-tree__node-header.row,
.q-tree__node-header-content.row {
    --bs-gutter-x: auto !important;
    margin-right: 0px !important;
}

.awesome-marker i {
    margin-top: 7px !important;
    font-size: 20px !important;
}
.z-index-marker {
    z-index: 9999 !important;
}
.q-inner-loading {
    z-index: 9999;
}
.leaflet-vertex-icon.leaflet-marker-draggable,
.leaflet-middle-icon.leaflet-marker-draggable {
    background: blue;
    border-radius: 50%;
    border: 2px solid white !important;
    box-shadow: 0 0 5px rgba(0, 0, 0, 0.5);
    width: 12px !important;
    height: 12px !important;
    margin-top: -6px !important;
    margin-left: -6px !important;
}

.leaflet-middle-icon {
    opacity: 0.6;
}
.leaflet-marker-draggable {
    background-color: rgba(254, 87, 161, 0.1);
    border: 4px dashed blue;
    -webkit-border-radius: 4px;
    border-radius: 4px;
    box-sizing: content-box;
    margin-left: -21px !important;
    margin-top: -46px !important;
}
#tooltip {
    display: none;
    position: absolute;
    background: #666;
    color: white;
    opacity: 0.5;
    border: 1px dashed #999;
    font-family: sans-serif;
    font-size: 14px;
    line-height: 20px;
    z-index: 1000;
}
.leaflet-control-cascadeButtons .vertical button {
    font-size: 16px !important;
}
/* #1926: la ficha lateral (.element-side-panel, fixed z-index 2000) vive dentro del panel
   «before» del splitter. Ese panel es relative sin z-index propio y crea un contexto de apilado
   igual al del panel «after» (el mapa, cuyos controles llevan z-index 1000), que va después en el
   DOM: el z-index 2000 quedaba atrapado y el mapa tapaba la ficha. Subir el contexto del «before»
   la pone por encima del mapa sin sacarla del árbol (el pantalla completa sigue funcionando). */
#fullscreen-map .q-splitter__before {
    z-index: 1;
}
/* #2702: el árbol conserva el ancho que eligió el usuario (splitterModel) pase lo que pase en el mapa:
   abrir la ficha, la barra o un alta solo le quitan espacio al MAPA. El q-splitter es `.row` y el
   Bootstrap global (.row > *, .col) mete width/flex propios: se fijan aquí para los dos paneles. */
#fullscreen-map > .q-splitter > .q-splitter__before {
    flex: 0 0 auto !important;
}
#fullscreen-map > .q-splitter > .q-splitter__after {
    flex: 1 1 0% !important;
    width: auto !important;
    min-width: 0 !important;
}
/* #2136: línea arrastrable (el q-splitter va con `disable`, que quita el cursor). */
#fullscreen-map > .q-splitter > .q-splitter__separator {
    cursor: col-resize;
    touch-action: none;
    /* #2729: por encima de los panes/controles de Leaflet (400-1000), debajo de q-dialog (6000). */
    z-index: 1001;
}
/* #2729: con el árbol plegado no hay panel que redimensionar: la línea de la orilla no se ve ni atrapa clics. */
#fullscreen-map > .q-splitter.mapared-splitter--sin-panel > .q-splitter__separator {
    display: none;
    pointer-events: none;
}
/* #2728: área de agarre invisible de 18 px (8 visibles + 5 a cada lado) sin cambiar el ancho que se
   ve. El separador ya va encima de los dos paneles (z-index 1 de Quasar), y el puntero sobre el
   ::before cae en el propio separador, así que `separadorArrastrable` lo reconoce igual. */
#fullscreen-map > .q-splitter > .q-splitter__separator::before {
    content: "";
    position: absolute;
    top: 0;
    bottom: 0;
    left: -5px;
    right: -5px;
    cursor: col-resize;
}
#fullscreen-map > .q-splitter > .mapared-separador--arrastrando {
    background-color: var(--q-primary);
    will-change: transform;
    z-index: 2;
}
#fullscreen-map .leaflet-draw-actions,
#fullscreen-map .leaflet-draw-draw-polyline,
#fullscreen-map .leaflet-draw-draw-marker {
    display: none !important;
}

#sidebar-laeflet-map {
    position: absolute;
    left: 0;
    top: 0;
    bottom: 0;
    background: white;
    box-shadow: 2px 0 5px rgba(0, 0, 0, 0.2);
    z-index: 1000;
    resize: horizontal;
    overflow: auto;
    transition: none;
}

.leaflet-sidebar-resizer {
    position: absolute;
    right: 0;
    top: 0;
    bottom: 0;
    width: 5px;
    cursor: col-resize;
    background: rgba(0, 0, 0, 0.1);
    z-index: 99 !important;
}
.leaflet-sidebar-pane.active {
    min-width: 50px !important;
}
.leaflet-touch .leaflet-control-layers-toggle {
    width: 30px !important;
    height: 30px !important;
}
.leaflet-control-layers-list {
    height: 57px !important;
}
.marker-cluster span {
    line-height: 30px;
    color: #000 !important;
}
.easy-button-button span {
    color: #000 !important;
}

.mapared-map-container {
    position: relative;
    height: 100%;
    /* #2160: sin width:100%, para que el margen derecho (ancho de la ficha) sí encoja el mapa. */
}
.mapared-ruta-luz-leyenda {
    position: absolute;
    left: 60px;
    bottom: 24px;
    z-index: 1000;
    max-width: 320px;
    padding: 6px 8px;
    background: rgba(255, 255, 255, 0.95);
    border-radius: 4px;
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.3);
}
.mapared-ruta-luz-nivel {
    margin-right: 10px;
    white-space: nowrap;
}
.mapared-ruta-luz-punto {
    display: inline-block;
    width: 10px;
    height: 10px;
    margin-right: 4px;
    border-radius: 50%;
}
/* #2090: el mapa llega hasta el pie (cabecera 70 + margen superior 20 + pie 60). En pantalla completa manda el
   alto en línea que pone el botón. */
#fullscreen-map #map {
    height: calc(100vh - 150px);
    min-height: 420px;
}
/* #2433: la pantalla del mapa no scrollea la página. La zona de trabajo mide exactamente lo que queda
   entre cabecera (70 + 20 de margen) y pie (60); el árbol lateral se desplaza dentro de su panel.
   Aditivo y acotado a esta pantalla (body:has). En pantalla completa manda el alto nativo. */
body:has(#fullscreen-map) {
    overflow: hidden;
}
#fullscreen-map:not(:fullscreen) {
    height: calc(100vh - 150px);
    min-height: 420px;
    overflow: hidden;
}
#fullscreen-map .q-splitter__before,
#fullscreen-map .q-splitter__after {
    overflow: auto;
    max-height: 100%;
}
/* #2090: en esta pantalla el crédito del pie deja libre la esquina de los botones flotantes. */
body:has(#fullscreen-map) .footer .text-sm-end {
    padding-right: 230px;
}
.mapared-ficha-pon {
    position: absolute;
    top: 102px;
    /* A la izquierda: la esquina derecha tiene el control de capas y la barra de dibujo
       (validado en navegador, #1551); a la izquierda solo está la columna de botones (~45 px). */
    left: 60px;
    z-index: 1000;
    width: 300px;
    max-height: 60%;
    overflow: auto;
    padding: 8px;
    border-radius: 6px;
    background: rgba(255, 255, 255, 0.97);
    color: #222;
    box-shadow: 0 1px 5px rgba(0, 0, 0, 0.4);
}
.mapared-recientes-btn {
    position: absolute;
    top: 58px;
    left: 100px;
    z-index: 1000;
}
.mapared-pendientes-btn {
    position: absolute;
    top: 10px;
    right: 100px;
    z-index: 1000;
}
.mapared-cadena-luz-btn {
    position: absolute;
    top: 10px;
    right: 144px;
    z-index: 1000;
}
.mapared-revision-mediciones-btn {
    position: absolute;
    top: 10px;
    right: 188px;
    z-index: 1000;
}
.mapared-zonas-cobertura-btn { /* #2529 */
    position: absolute;
    top: 10px;
    right: 232px;
    z-index: 1000;
}
.mapared-ayuda-btn {
    position: absolute;
    top: 10px;
    right: 56px;
    z-index: 1000;
}
.mapared-lupa-btn {
    position: absolute;
    top: 58px;
    left: 144px;
    z-index: 1000;
}
.mapared-lupa-panel {
    position: absolute;
    top: 102px;
    left: 56px;
    z-index: 1001;
    display: flex;
    align-items: flex-start;
    gap: 4px;
    width: 360px;
    max-width: calc(100% - 66px);
    padding: 6px;
}

/* #1809 — leyenda de colores de cajas; claro por defecto, oscuro por variables de tema. */
.leyenda-cajas {
    background: white;
    color: #222;
    padding: 6px 8px;
    font-size: 12px;
    max-height: 40vh;
    overflow: auto;
}
.leyenda-cajas__fila,
.leyenda-cajas__aviso {
    display: flex;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
}
.leyenda-cajas__aviso {
    margin-top: 4px;
    padding-top: 4px;
    border-top: 1px solid #ccc;
}
.leyenda-cajas__muestra {
    display: inline-block;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    border: 1px solid rgba(0, 0, 0, 0.4);
}
[data-layout-mode="dark"] .leyenda-cajas {
    background: var(--bg-surface, #1d1d1d) !important;
    color: var(--text-primary, #fff);
}
[data-layout-mode="dark"] .leyenda-cajas__aviso {
    border-top-color: var(--border-default, #444);
}
[data-layout-mode="dark"] .capas-panel select {
    background: var(--bg-surface, #1d1d1d);
    color: var(--text-primary, #fff);
}

/* MR-22 Fase 2 (item roadmap #9990458) — panel de capas encendibles. */
.capas-panel {
    background: white;
    min-width: 175px;
    font-size: 12px;
}
.capas-panel__header {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 6px 8px;
    cursor: pointer;
    font-weight: 600;
}
.capas-panel__header .capas-panel__chevron {
    margin-left: auto;
}
.capas-panel__conteo { margin-left: auto; padding-left: 8px; font-variant-numeric: tabular-nums; color: #1e88e5; }
.capas-panel__row--sin-dato { opacity: .55; }

.capas-panel__body {
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 4px 8px 8px;
    border-top: 1px solid #ddd;
}
.capas-panel__row {
    display: flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
    padding: 2px 0;
}
/* #3115: «Orden de capas» (azul #1E88E5). */
.orden-capas { display: flex; flex-direction: column; gap: 2px; border-top: 1px solid #cbd5e1; padding-top: 6px; margin-top: 4px; }
.orden-capas__fila { display: flex; align-items: center; gap: 4px; }
.orden-capas__fila span { flex: 1; white-space: nowrap; }
.orden-capas__btn { border: 0; background: transparent; color: #1e88e5; cursor: pointer; width: 26px; height: 26px; border-radius: 4px; font-size: 15px; padding: 0; }
.orden-capas__btn:hover, .orden-capas__btn:focus-visible { background: rgba(30, 136, 229, 0.15); }
.orden-capas__btn:disabled { opacity: 0.3; cursor: default; background: transparent; }
.orden-capas__restablecer { align-self: flex-start; margin-top: 4px; border: 1px solid #1e88e5; background: transparent; color: #1e88e5; border-radius: 4px; padding: 3px 10px; cursor: pointer; }
.capas-panel__tamanos {
    font-size: 12px;
    max-width: 230px;
}

.capas-panel__tamanos > div {
    display: flex;
    flex-wrap: wrap;
    gap: 2px 10px;
}

.capas-panel__tamano {
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.capas-panel__tamano i {
    width: 16px;
    height: 4px;
    border-radius: 2px;
    box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.8);
}

.capas-panel__row small {
    color: #888;
}
.mapared-map-container:not(.mapared-barra-nueva-on) .capas-panel__row--todas-troncales { display: none; } /* #2500: solo con la barra nueva */
.capas-panel__row--rutas small {
    display: block;
}
.capas-panel__row--rutas input {
    accent-color: #1e88e5;
}
/* #3091: casilla maestra, separada de las capas individuales. */
.capas-panel__row--toda-red {
    font-weight: 600;
}
.capas-panel__estado-red {
    color: #1e88e5;
    max-width: 230px;
    padding-bottom: 4px;
    border-bottom: 1px solid rgba(128, 128, 128, 0.35);
}
/* #2525: «Radio de señal (m)» junto a «Cobertura Wi-Fi». */
.capas-panel__row--radio-senal {
    padding-left: 20px;
}
.capas-panel__radio-senal {
    width: 64px;
    border: 1px solid #1e88e5;
    border-radius: 3px;
    padding: 0 4px;
}

/* #2547: a 1366x768 el minimapa (esquina inferior derecha) tapaba el panel Capas.
   Leaflet pinta la esquina inferior encima de la superior (mismo z-index, va después
   en el DOM): la superior derecha sube un nivel, y en pantallas bajas el cuerpo del
   panel se limita con scroll para no llegar hasta el minimapa. */
.mapared-map-container .leaflet-top.leaflet-right {
    z-index: 1001;
}
@media (max-height: 820px) {
    .capas-panel__body {
        max-height: calc(100vh - 320px);
        min-height: 120px;
        overflow-y: auto;
    }
}

/* #1495: el minimapa reserva su esquina (margen) y se vuelve semitransparente
   al pasar el cursor para no tapar marcas de entrada ni etiquetas. */
.leaflet-control-minimap {
    margin: 0 14px 28px 0 !important;
    transition: opacity 0.15s;
}
.leaflet-control-minimap:hover {
    opacity: 0.35;
}
/* #1760: modo oscuro real del Mapa de red. Solo con el tema oscuro del sistema
   (body[data-layout-mode=dark]); el modo claro no cambia. Las capas vectoriales
   (polígonos, líneas, marcadores) no están en el pane de teselas: no se invierten. */
[data-layout-mode="dark"] #fullscreen-map .leaflet-tile-pane,
[data-layout-mode="dark"] #fullscreen-map .leaflet-control-minimap .leaflet-tile-pane {
    filter: invert(1) hue-rotate(180deg) brightness(0.9) contrast(0.9);
}
[data-layout-mode="dark"] #fullscreen-map.bg-white {
    background: var(--bg-primary) !important;
}
[data-layout-mode="dark"] #fullscreen-map .leaflet-popup-content-wrapper,
[data-layout-mode="dark"] #fullscreen-map .leaflet-popup-tip,
[data-layout-mode="dark"] #fullscreen-map .leaflet-tooltip,
[data-layout-mode="dark"] #fullscreen-map .leaflet-control-layers,
[data-layout-mode="dark"] #fullscreen-map .leaflet-bar a:not(.leaflet-control-geocoder-icon):not([class*="leaflet-draw-"]),
[data-layout-mode="dark"] #fullscreen-map .leaflet-bar button,
[data-layout-mode="dark"] #fullscreen-map .leaflet-control-cascadeButtons button,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button,
[data-layout-mode="dark"] #fullscreen-map .leaflet-control-geocoder {
    background: var(--bg-surface);
    color: var(--text-primary);
    border-color: var(--border-default);
}
[data-layout-mode="dark"] #fullscreen-map .leaflet-tooltip-top:before { border-top-color: var(--bg-surface); }
[data-layout-mode="dark"] #fullscreen-map .leaflet-tooltip-bottom:before { border-bottom-color: var(--bg-surface); }
[data-layout-mode="dark"] #fullscreen-map .leaflet-popup-content a { color: #8ab4ff; }
[data-layout-mode="dark"] #fullscreen-map .leaflet-bar.capas-panel,
[data-layout-mode="dark"] .capas-panel {
    background: var(--bg-surface) !important;
    color: var(--text-primary);
}
[data-layout-mode="dark"] .capas-panel__body {
    border-top-color: var(--border-default);
}
[data-layout-mode="dark"] .capas-panel__row small {
    color: var(--text-secondary);
}
[data-layout-mode="dark"] .capas-panel .capas-panel__header,
[data-layout-mode="dark"] .capas-panel .capas-panel__row,
[data-layout-mode="dark"] .capas-panel .capas-panel__row span {
    color: var(--text-primary) !important;
}
[data-layout-mode="dark"] #fullscreen-map .leaflet-bar button:hover,
[data-layout-mode="dark"] #fullscreen-map .leaflet-control-cascadeButtons button:hover {
    background: var(--bg-hover);
}
[data-layout-mode="dark"] #fullscreen-map .leaflet-bar button i,
[data-layout-mode="dark"] #fullscreen-map .leaflet-bar button span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button span,
[data-layout-mode="dark"] #fullscreen-map .leaflet-control-cascadeButtons button i {
    color: var(--text-primary) !important;
}

/* #1799 — modo oscuro: minimapa con marco oscuro, y botones de dibujo (leaflet-draw) visibles.
   Los botones de dibujo usan un sprite como background-image: el `background:` de arriba lo borraba
   y quedaban negros y vacíos; aquí solo se pone color de fondo y el sprite se invierte a claro. */
[data-layout-mode="dark"] #fullscreen-map .leaflet-control-minimap {
    background: var(--bg-surface);
    border: 1px solid var(--border-default);
    box-shadow: none;
}
[data-layout-mode="dark"] #fullscreen-map .leaflet-control-minimap .leaflet-control-minimap-toggle-display {
    background-color: var(--bg-surface);
}
/* #1871 — la regla `background:` de arriba (shorthand) borraba también el sprite y su posición, y el
   filter invertía el fondo (cuadros blancos). Ahora los botones de dibujo y la lupa quedan fuera de
   ese shorthand (conservan sprite y posición) y el invert(1) se compensa con un fondo claro que
   queda ≈ var(--bg-surface) / var(--bg-hover) tras la inversión. Solo modo oscuro. */
[data-layout-mode="dark"] #fullscreen-map .leaflet-draw-toolbar a,
[data-layout-mode="dark"] #fullscreen-map .leaflet-bar a.leaflet-control-geocoder-icon {
    background-color: #e5e5e5;
    border-color: var(--border-default);
    filter: invert(1) hue-rotate(180deg);
}
[data-layout-mode="dark"] #fullscreen-map .leaflet-draw-toolbar a:hover,
[data-layout-mode="dark"] #fullscreen-map .leaflet-bar a.leaflet-control-geocoder-icon:hover { background-color: #d1d1d1; }

/* #1925 — los botones de dibujo llevan filter: invert(1): su borde también se invierte, así que
   se pone en claro para que quede oscuro tras la inversión (antes quedaban rayas blancas entre
   botones). La lupa del buscador es un <button>, no un <a>: no la alcanzaba la regla de arriba. */
[data-layout-mode="dark"] #fullscreen-map .leaflet-draw-toolbar a {
    border-color: #d4d4d4;
}
[data-layout-mode="dark"] #fullscreen-map .leaflet-bar button.leaflet-control-geocoder-icon {
    background-color: var(--bg-surface);
    border-color: var(--border-default);
    color: var(--text-primary);
}
[data-layout-mode="dark"] #fullscreen-map .leaflet-bar button.leaflet-control-geocoder-icon:hover {
    background-color: var(--bg-hover);
}

/* #1925 — modo oscuro: campo «Filtrar» del panel izquierdo (q-input filled) con fondo oscuro,
   texto/placeholder legibles (≥ 4.5:1) y borde visible. Acotado al panel del splitter. */
[data-layout-mode="dark"] #fullscreen-map .q-splitter__panel.q-splitter__before .q-field--filled .q-field__control {
    background: var(--bg-surface) !important;
    border: 1px solid var(--border-default);
}
[data-layout-mode="dark"] #fullscreen-map .q-splitter__panel.q-splitter__before .q-field--filled .q-field__control:before {
    background: transparent;
}
[data-layout-mode="dark"] #fullscreen-map .q-splitter__panel.q-splitter__before .q-field--filled .q-field__native,
[data-layout-mode="dark"] #fullscreen-map .q-splitter__panel.q-splitter__before .q-field--filled .q-field__control,
[data-layout-mode="dark"] #fullscreen-map .q-splitter__panel.q-splitter__before .q-field--filled .q-field__marginal {
    color: var(--text-primary) !important;
}
[data-layout-mode="dark"] #fullscreen-map .q-splitter__panel.q-splitter__before .q-field--filled .q-field__native::placeholder {
    color: var(--text-secondary) !important;
    opacity: 1;
}
[data-layout-mode="dark"] #fullscreen-map .q-splitter__panel.q-splitter__before .q-field--filled.q-field--focused .q-field__control {
    border-color: var(--text-secondary);
}

/* #1812: barrido C — paneles flotantes, diálogos y popups del Mapa de red que seguían
   blancos en modo oscuro (fondos #fff fijos). Solo bajo el tema oscuro; el claro no cambia. */
[data-layout-mode="dark"] #sidebar-laeflet-map,
[data-layout-mode="dark"] .eop,
[data-layout-mode="dark"] .mr-acerca__lado,
[data-layout-mode="dark"] .element-side-panel,
[data-layout-mode="dark"] .mr-ins__modos button,
[data-layout-mode="dark"] .mr-ojo {
    background: var(--bg-surface) !important;
    color: var(--text-primary) !important;
    border-color: var(--border-default) !important;
}
[data-layout-mode="dark"] .eop__aviso--ambar,
[data-layout-mode="dark"] .ceo-aviso--ambar { background: #4a3a14; color: #ffd98a; }
[data-layout-mode="dark"] .q-dialog .q-card.bg-white,
[data-layout-mode="dark"] .q-menu.bg-white,
[data-layout-mode="dark"] .q-tab-panels.bg-white {
    background: var(--bg-surface) !important;
    color: var(--text-primary) !important;
}

/* #1995 — valores de modo CLARO de las variables por función (--mr-icono-*), con contraste AA sobre blanco.
   El bloque oscuro de #1800 (abajo) los sobrescribe; aquí también se mapean las variables de la ficha lateral
   (--mr-fn-*) a esas mismas variables, sin paleta paralela. */
:root {
    --mr-icono-navegacion: #1565c0;
    --mr-icono-edicion:    var(--mn-800);
    --mr-icono-exportar:   #2e7d32;
    --mr-icono-filtro:     #8d6e00;
    --mr-icono-borrar:     #c62828;
    --mr-icono-red-olt:        #bf360c;
    --mr-icono-red-troncales:  #00695c;
    --mr-icono-red-clientes:   #ad1457;
    --mr-icono-gris-azulado:   #455a64;
}
[data-layout-mode="dark"] { --mr-icono-gris-azulado: #90a4ae; }
:root {
    --mr-fn-editar:   var(--mr-icono-navegacion);
    --mr-fn-enlace:   #1e88e5; /* #2147: azul del sistema, igual en claro y oscuro */
    --mr-fn-mostrar:  var(--mr-icono-exportar);
    --mr-fn-eliminar: var(--mr-icono-borrar);
    --mr-fn-puertos:  var(--mr-icono-edicion);
    --mr-fn-empalmes: var(--mr-icono-red-olt);
    --mr-fn-clientes: var(--mr-icono-exportar);
    --mr-fn-fotos:    var(--mr-icono-red-clientes);
    --mr-fn-qr:       var(--mr-icono-gris-azulado);
    --mr-fn-impacto:  var(--mr-icono-gris-azulado);
}

/* #1800 — íconos con color por función, SOLO modo oscuro (paleta tipo sidebar, AA sobre --bg-surface #1a1a1a).
   Los colores viven aquí, en UN solo lugar: cambiar un tono = cambiar su variable. El color no es el único
   indicador: se conservan la forma del ícono y el tooltip. Estado activo = halo/relleno del mismo tono. */
[data-layout-mode="dark"] {
    --mr-icono-navegacion: #64b5f6;  /* azul: zoom, ajustar, ojo, vista */
    --mr-icono-edicion:    var(--mn-300);  /* violeta: edición y dibujo */
    --mr-icono-exportar:   #81c784;  /* verde: exportar / importar */
    --mr-icono-filtro:     #ffca28;  /* ámbar: filtros y búsqueda */
    --mr-icono-borrar:     #ef9a9a;  /* rojo suave: borrar y alertas */
    --mr-icono-red-olt:        #ff8a65;  /* capa OLT */
    --mr-icono-red-troncales:  #4dd0e1;  /* capa Troncales */
    --mr-icono-red-mufas:      var(--mn-principal);  /* capa Mufas */
    --mr-icono-red-naps:       #aed581;  /* capa NAPs */
    --mr-icono-red-drops:      #4db6ac;  /* capa Drops */
    --mr-icono-red-clientes:   #f48fb1;  /* capa Clientes */
    --mr-icono-red-postes:     #bcaaa4;  /* capa Postes */
    /* #2160: se vuelven a declarar aquí porque las de :root se resuelven con los tonos del modo claro. */
    --mr-fn-editar:   var(--mr-icono-navegacion);
    --mr-fn-mostrar:  var(--mr-icono-exportar);
    --mr-fn-eliminar: var(--mr-icono-borrar);
}
/* botonera (easyButton): cada estado lleva la clase state-<nombre> */
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-show-fullscreen span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-hide-fullscreen span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-show-description span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-hide-description span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-center span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-vista-ocupacion span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-vista-salud span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-arbol-derivado-oculto span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-arbol-derivado-visible span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-flujo-animado-activo span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-flujo-animado-congelado span { color: var(--mr-icono-navegacion) !important; }
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-agregar-nap-apagado span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-agregar-nap-encendido span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-tipo-cable span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-tipo-troncal span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-tipo-drop span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-agregar-cable-apagado span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-agregar-cable-encendido span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-trazar-apagado span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-trazar-encendido span { color: var(--mr-icono-edicion) !important; }
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-kml-export span { color: var(--mr-icono-exportar) !important; }
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-solo-naps-libres-off span,
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-solo-naps-libres-on span { color: var(--mr-icono-filtro) !important; }
[data-layout-mode="dark"] #fullscreen-map .easy-button-button .state-clear span { color: var(--mr-icono-borrar) !important; }
/* estado activo: halo del mismo tono (modos encendidos) */
[data-layout-mode="dark"] #fullscreen-map .state-agregar-nap-encendido,
[data-layout-mode="dark"] #fullscreen-map .state-agregar-cable-encendido,
[data-layout-mode="dark"] #fullscreen-map .state-trazar-encendido,
[data-layout-mode="dark"] #fullscreen-map .state-arbol-derivado-visible { box-shadow: inset 0 0 0 2px var(--mr-icono-edicion); border-radius: 4px; }
[data-layout-mode="dark"] #fullscreen-map .state-solo-naps-libres-on { box-shadow: inset 0 0 0 2px var(--mr-icono-filtro); border-radius: 4px; }
/* barra de elementos de red (cascade): el color de su capa */
[data-layout-mode="dark"] #fullscreen-map .leaflet-control-cascadeButtons button i.mdi-warehouse { color: var(--mr-icono-red-olt) !important; }
[data-layout-mode="dark"] #fullscreen-map .leaflet-control-cascadeButtons button i.mdi-chart-timeline-variant { color: var(--mr-icono-red-troncales) !important; }
[data-layout-mode="dark"] #fullscreen-map .leaflet-control-cascadeButtons button i.mdi-package-variant-closed { color: var(--mr-icono-red-mufas) !important; }
[data-layout-mode="dark"] #fullscreen-map .leaflet-control-cascadeButtons button i.mdi-package { color: var(--mr-icono-red-naps) !important; }
[data-layout-mode="dark"] #fullscreen-map .leaflet-control-cascadeButtons button i.mdi-vector-line { color: var(--mr-icono-red-drops) !important; }
[data-layout-mode="dark"] #fullscreen-map .leaflet-control-cascadeButtons button i.mdi-account { color: var(--mr-icono-red-clientes) !important; }
[data-layout-mode="dark"] #fullscreen-map .leaflet-control-cascadeButtons button i.mdi-currency-mnt { color: var(--mr-icono-red-postes) !important; }
/* configuración del site (SiteConfiguration): clases mr-ico-* */
[data-layout-mode="dark"] .mr-ico-nav .q-icon { color: var(--mr-icono-navegacion); }
[data-layout-mode="dark"] .mr-ico-edicion .q-icon { color: var(--mr-icono-edicion); }
[data-layout-mode="dark"] .mr-ico-red .q-icon { color: var(--mr-icono-red-olt); }
[data-layout-mode="dark"] .mr-ico-filtro .q-icon { color: var(--mr-icono-filtro); }
[data-layout-mode="dark"] .mr-ico-edicion.bg-positive .q-icon,
[data-layout-mode="dark"] .mr-ico-edicion.text-positive .q-icon { color: var(--mr-icono-edicion); background: rgba(var(--mn-principal-rgb), .18); border-radius: 50%; }
</style>
