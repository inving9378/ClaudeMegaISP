<template>
    <q-item class="q-py-md">
        <q-item-section />
        <q-item-section avatar class="q-ml-sm">
            <q-btn
                icon="mdi-sync"
                round
                color="primary"
                size="sm"
                padding="5px"
                :loading="loading"
                @click="loadData"
                ><q-tooltip class="bg-primary" :offset="[10, 10]">
                    Actualizar
                </q-tooltip></q-btn
            >
        </q-item-section>
        <q-item-section
            avatar
            class="q-ml-sm"
            v-if="permissons.data.canView(`maps_folder_edit`)"
        >
            <q-btn
                icon="mdi-map-marker-multiple-outline"
                size="sm"
                round
                color="primary"
                :disable="loading || hasLayerEdit || tickedNodes.length === 0"
                ><q-tooltip
                    class="bg-primary"
                    :offset="[10, 10]"
                    v-if="!loading && !hasLayerEdit"
                >
                    Convertir a
                </q-tooltip>
                <q-menu
                    transition-show="scale"
                    transition-hide="scale"
                    :style="{
                        'min-height': `${
                            convertOptions.filter((m) =>
                                permissons.data.canView(`maps_${m.dialog}_edit`)
                            ).length * 30
                        }px !important`,
                    }"
                >
                    <q-list dense style="min-width: 100px">
                        <q-item
                            v-for="(item, indexItem) in convertOptions.filter(
                                (m) =>
                                    permissons.data.canView(
                                        `maps_${m.dialog}_edit`
                                    )
                            )"
                            :key="`convert-opt-${indexItem}`"
                            clickable
                            @click="convertTickeds(item)"
                        >
                            <q-item-section avatar
                                ><q-icon size="xs" :name="item.icon"
                            /></q-item-section>
                            <q-item-section class="q-ml-xs">{{
                                item.text
                            }}</q-item-section>
                        </q-item>
                    </q-list>
                </q-menu>
            </q-btn>
        </q-item-section>
        <q-item-section avatar class="q-ml-sm">
            <q-btn
                :icon="expanded ? 'mdi-collapse-all' : 'mdi-expand-all'"
                round
                color="primary"
                size="sm"
                padding="5px"
                :disable="loading"
                @click="toggleTree"
                ><q-tooltip
                    class="bg-primary"
                    :offset="[10, 10]"
                    v-if="!loading"
                >
                    {{ expanded ? "Contraer todo" : "Expandir todo" }}
                </q-tooltip></q-btn
            >
        </q-item-section>
        <q-item-section
            avatar
            class="q-ml-sm"
            v-if="permissons.data.canView(`maps_kmz_load`)"
        >
            <q-btn
                icon="mdi-file-upload-outline"
                round
                color="primary"
                size="sm"
                padding="5px"
                :disable="loading || hasLayerEdit || !nodeUploadKmz"
                @click="
                    () => {
                        kmzFile.pickFiles();
                    }
                "
                ><q-tooltip
                    class="bg-primary"
                    :offset="[10, 10]"
                    v-if="!loading && !hasLayerEdit && !nodeUploadKmz"
                >
                    Cargar kmz
                </q-tooltip></q-btn
            >
        </q-item-section>
        <q-item-section
            avatar
            class="q-ml-sm"
            v-if="permissons.data.canView(`maps_kmz_load`)"
        >
            <q-btn
                icon="mdi-file-find-outline"
                round
                color="primary"
                size="sm"
                padding="5px"
                :disable="loading || hasLayerEdit"
                @click="showImportWizard = true"
                ><q-tooltip class="bg-primary" :offset="[10, 10]">
                    Importar KML/KMZ con previsualización
                </q-tooltip></q-btn
            >
        </q-item-section>
        <q-item-section
            avatar
            class="q-ml-sm"
            v-if="permissons.data.canView(`maps_kmz_load`)"
        >
            <q-btn
                icon="mdi-file-delimited-outline"
                round
                color="primary"
                size="sm"
                padding="5px"
                :disable="loading || hasLayerEdit"
                @click="showImportCsvWizard = true"
                ><q-tooltip class="bg-primary" :offset="[10, 10]">
                    Importar CSV con previsualización
                </q-tooltip></q-btn
            >
        </q-item-section>
    </q-item>
    <!-- #2057: único buscador (consulta al servidor); reemplaza al filtro local del árbol. -->
    <div class="mapared-buscador-arbol">
        <buscador-mapa-red
            :dark="darkMode"
            @texto="onBuscadorTexto"
            @elegir="onElegirResultado"
        />
        <ResumenFiltro />
    </div>
    <!-- #2338: cuántas marcas hay (también en carpetas cerradas) y cómo quitarlas todas. -->
    <div class="mapared-marcas" :class="{ 'mapared-marcas--oscuro': darkMode }">
        <span class="mapared-marcas__contador" role="status">
            {{ textoMarcados(tickedNodes.length) }}
        </span>
        <q-btn
            class="mapared-marcas__boton"
            flat
            dense
            no-caps
            size="sm"
            icon="mdi-checkbox-multiple-blank-outline"
            label="Desmarcar todo"
            :disable="loading || hasLayerEdit || tickedNodes.length === 0"
            @click="onDesmarcarTodo"
        >
            <q-tooltip>Quita las marcas del árbol. No apaga las rutas encendidas.</q-tooltip>
        </q-btn>
        <q-btn
            flat
            dense
            no-caps
            size="sm"
            :icon="arbolCompacto ? 'unfold_more' : 'unfold_less'"
            :label="arbolCompacto ? 'Árbol normal' : 'Compactar árbol'"
            :aria-pressed="arbolCompacto ? 'true' : 'false'"
            @click="alternarCompacto"
        />
    </div>

    <div v-if="caminoDestino" class="mapared-migaja" :class="{ 'mapared-migaja--oscuro': darkMode }">
        <template v-for="(m, i) in caminoMigas" :key="m.key">
            <span v-if="i > 0" class="mapared-migaja__sep">›</span>
            <a
                v-if="i < caminoMigas.length - 1"
                href="#"
                class="mapared-migaja__tramo"
                @click.prevent="irATramo(m.key)"
                >{{ m.name }}</a
            >
            <span v-else class="mapared-migaja__actual">{{ m.name }}</span>
        </template>
    </div>

    <!-- #3271: lista plana virtualizada: solo se montan las filas en pantalla. -->
    <div v-if="!filas.length" class="q-pa-sm text-grey">No existen proyectos</div>
    <q-virtual-scroll
        v-else
        ref="listaRef"
        class="mapared-arbol"
        :class="{ 'mapared-arbol--compacto': arbolCompacto }"
        style="max-height: 76vh"
        :items="filas"
        :virtual-scroll-item-size="arbolCompacto ? 24 : 36"
    >
        <template v-slot="{ item: fila }">
        <div
            :key="fila.key"
            class="q-tree q-tree--standard mapared-fila"
            :class="{ 'q-tree--dark': darkMode, 'mapared-fila--hija': fila.ancestros.length }"
            :style="{ paddingLeft: fila.ancestros.length * pasoNivel + 'px' }"
        >
            <span
                v-for="(ancestro, i) in fila.ancestros"
                :key="ancestro"
                class="mapared-guia"
                :class="{ 'mapared-guia--camino': caminoSet.has(ancestro) && ancestro !== caminoDestino }"
                :style="{ left: i * pasoNivel + 9 + 'px' }"
            ></span>
            <div class="q-tree__node relative-position" :class="fila.conFlecha ? 'q-tree__node--parent' : 'q-tree__node--child'">
            <div
                class="q-tree__node-header relative-position row no-wrap items-center q-tree__node--link q-hoverable q-focusable"
                :class="{ 'q-tree__node--selected': selected === fila.key, 'highlighted-node': destacada === fila.key }"
                tabindex="0"
                @click="onClickFila(fila.key)"
                @keydown.enter.self="onClickFila(fila.key)"
                @keydown.space.self.prevent="abrirCerrar(fila)"
            >
                <div class="q-focus-helper" tabindex="-1"></div>
                <q-spinner v-if="cargando.has(fila.key)" class="q-tree__spinner" />
                <q-icon
                    v-else-if="fila.conFlecha"
                    class="q-tree__arrow"
                    :class="{ 'q-tree__arrow--rotate': fila.abierta }"
                    :name="$q.iconSet.tree.icon"
                    @click.stop.prevent="abrirCerrar(fila)"
                />
                <q-checkbox
                    v-if="conCasilla(fila.key)"
                    class="q-tree__tickbox"
                    :model-value="casillasArbol.get(fila.key).parcial ? null : casillasArbol.get(fila.key).marcado"
                    :disable="!casillasArbol.get(fila.key).marcable"
                    :dark="darkMode"
                    dense
                    keep-color
                    @update:model-value="(v) => alternarCasilla(fila.key, v)"
                    @keydown.stop
                />
                <div
                    class="q-tree__node-header-content col row no-wrap items-center"
                    :class="{ 'text-primary': selected === fila.key }"
                >
                <q-item
                    dense
                    style="padding: 0"
                    :id="`node-${fila.node.key}`"
                    draggable="true"
                    @dragstart="onDragStart($event, fila.node)"
                    @dragover.prevent="onDragOver($event, fila.node)"
                    @dragenter.prevent
                    @drop="onDrop($event, fila.node)"
                    @dragend="onDragEnd"
                    class="node-wrapper"
                    :class="{
                        'is-dragging':
                            isDragging && draggedNode?.id === fila.node.id,
                        'mapared-camino-ancestro': caminoSet.has(fila.node.key) && fila.node.key !== caminoDestino,
                        'mapared-camino-destino': fila.node.key === caminoDestino,
                        'mapared-camino-animado': caminoAnimado && caminoSet.has(fila.node.key),
                    }"
                >
                    <div
                        v-if="isDropTarget(fila.node, 'before')"
                        class="drop-indicator drop-indicator-before"
                    ></div>
                    <q-item-section
                        avatar
                        style="margin-left: -20px"
                        v-if="isDraggable(fila.node)"
                    >
                        <q-icon
                            name="drag_indicator"
                            class="cursor-grab q-px-sm"
                            style="opacity: 0.5"
                        />
                    </q-item-section>
                    <q-item-section avatar>
                        <q-icon
                            :name="fila.node.icon"
                            :style="{ color: fila.node.color }"
                        />
                    </q-item-section>
                    <q-item-section class="mapared-nombre-fila">
                        <q-item-label lines="1" class="q-ml-sm" :title="fila.node.name ?? fila.node.text_node ?? fila.node.text">
                            <span :class="{ 'mapared-coincidencia': coincidencias.has(fila.node.key) }">
                                {{ fila.node.name ?? fila.node.text_node ?? fila.node.text }}
                            </span>
                        </q-item-label>
                    </q-item-section>
                    <q-item-section
                        side
                        style="padding-left: 2px !important"
                        v-if="porRama[fila.node.key]"
                    >
                        <q-badge color="blue-8" class="mapared-coincidencias-rama" title="Coincidencias dentro">
                            {{ porRama[fila.node.key] }}
                        </q-badge>
                    </q-item-section>
                    <q-item-section
                        side
                        style="padding-left: 2px !important"
                        v-if="clavesPorRuta.has(fila.node.key)"
                    >
                        <q-badge outline color="amber-9" class="marca-por-ruta">
                            por ruta encendida
                        </q-badge>
                    </q-item-section>
                    <q-item-section
                        side
                        style="padding-left: 2px !important"
                        v-if="rotuloOrigenTroncal(fila.node)"
                    >
                        <q-badge outline color="grey-8" class="marca-a-mano marca-sin-dibujar" :title="`${rotuloOrigenTroncal(fila.node)}: esta troncal está marcada pero no se dibuja mientras «Solo de rutas encendidas» esté activa (solo se dibuja la que marcas con su casilla o la de una ruta encendida). Vuelve a marcar su casilla o apaga «Solo de rutas encendidas» para verla.`">
                            {{ rotuloOrigenTroncal(fila.node) }}
                        </q-badge>
                    </q-item-section>
                    <q-item-section
                        side
                        style="padding-left: 2px !important"
                        v-if="esMarcadaAMano(fila.node)"
                    >
                        <q-badge outline color="grey-8" class="marca-a-mano" title="Se dibuja aunque no sea de la ruta encendida porque está marcada en el árbol (puede venir de una sesión anterior). Desmárcala para ocultarla.">
                            marcada a mano
                        </q-badge>
                    </q-item-section>
                    <q-item-section
                        avatar
                        side
                        style="padding-left: 2px !important"
                        v-if="tieneRama(fila.node)"
                    >
                        <q-btn
                            icon="mdi-dots-vertical"
                            size="sm"
                            flat
                            dense
                            color="primary"
                            class="menu-rama"
                            :loading="ramaOcupada === fila.node.key"
                            :disable="loading || hasLayerEdit"
                            @click.stop
                        >
                            <q-menu>
                                <q-list dense style="min-width: 220px">
                                    <q-item
                                        clickable
                                        v-close-popup
                                        @click="onEncenderRama(fila.node)"
                                    >
                                        <q-item-section avatar>
                                            <q-icon size="xs" name="mdi-file-tree" />
                                        </q-item-section>
                                        <q-item-section>
                                            <q-item-label>Encender toda la rama</q-item-label>
                                            <q-item-label caption v-if="fila.node.dialog === 'site'">
                                                Todo lo de su carpeta «{{ ramaDe(fila.node)?.name }}»
                                            </q-item-label>
                                        </q-item-section>
                                    </q-item>
                                    <q-item
                                        clickable
                                        v-close-popup
                                        :disable="!ramaEncendida(fila.node)"
                                        @click="onApagarRama(fila.node)"
                                    >
                                        <q-item-section avatar>
                                            <q-icon size="xs" name="mdi-file-tree-outline" />
                                        </q-item-section>
                                        <q-item-section>Apagar toda la rama</q-item-section>
                                    </q-item>
                                </q-list>
                            </q-menu>
                        </q-btn>
                    </q-item-section>
                    <q-item-section
                        avatar
                        style="padding-left: 2px !important"
                        v-if="
                            permissons.data.canView(`maps_folder_edit`) &&
                            fila.node.classification === 'project' &&
                            fila.node.id !== null
                        "
                    >
                        <q-btn
                            icon="mdi-map-marker-multiple-outline"
                            size="sm"
                            flat
                            dense
                            color="primary"
                            :disable="
                                loading ||
                                hasLayerEdit ||
                                (fila.node.is_layer &&
                                    fila.node.type !== 'marker')
                            "
                            ><q-tooltip
                                class="bg-primary"
                                :offset="[10, 10]"
                                v-if="
                                    !loading &&
                                    !hasLayerEdit &&
                                    fila.node.is_layer &&
                                    fila.node.type === 'marker'
                                "
                            >
                                Convertir a
                            </q-tooltip>
                            <q-menu
                                transition-show="scale"
                                transition-hide="scale"
                                :style="{
                                    'min-height': `${
                                        convertOptions.filter((m) =>
                                            permissons.data.canView(
                                                `maps_${m.dialog}_edit`
                                            )
                                        ).length * 30
                                    }px !important`,
                                }"
                            >
                                <q-list dense style="min-width: 100px">
                                    <q-item
                                        v-for="(
                                            item, indexItem
                                        ) in convertOptions.filter((m) =>
                                            permissons.data.canView(
                                                `maps_${m.dialog}_edit`
                                            )
                                        )"
                                        :key="`convert-opt-${indexItem}`"
                                        clickable
                                        @click="convertObject(fila.node, item)"
                                    >
                                        <q-item-section avatar
                                            ><q-icon
                                                size="xs"
                                                :name="item.icon"
                                        /></q-item-section>
                                        <q-item-section class="q-ml-xs">{{
                                            item.text
                                        }}</q-item-section>
                                    </q-item>
                                </q-list>
                            </q-menu>
                        </q-btn>
                    </q-item-section>
                    <q-item-section
                        avatar
                        side
                        style="padding-left: 2px !important"
                        v-if="
                            fila.node.dialog === 'folder' &&
                            fila.node.id !== null &&
                            fila.node.key !== 'project-root' &&
                            permissons.data.canView(`mapa_red_view`)
                        "
                    >
                        <q-btn
                            icon="mdi-file-excel-outline"
                            size="sm"
                            flat
                            dense
                            color="primary"
                            @click.stop="descargarMateriales(fila.node)"
                            ><q-tooltip class="bg-primary" :offset="[10, 10]">
                                Descargar materiales (Excel)
                            </q-tooltip></q-btn
                        >
                    </q-item-section>
                    <q-item-section
                        avatar
                        side
                        style="padding-left: 2px !important"
                        v-if="
                            (fila.node.classification === 'project' ||
                                fila.node.classification === 'network') &&
                            permissons.data.canView(
                                `maps_change_classification`
                            ) &&
                            fila.node.id !== null
                        "
                    >
                        <q-btn
                            :icon="
                                fila.node.classification === 'project'
                                    ? 'mdi-map-marker-up'
                                    : 'mdi-map-marker-down'
                            "
                            size="sm"
                            flat
                            dense
                            color="primary"
                            :disable="loading || hasLayerEdit"
                            @click.stop="changeClassification(fila.node)"
                            ><q-tooltip
                                class="bg-primary"
                                :offset="[10, 10]"
                                v-if="!loading && !hasLayerEdit"
                            >
                                Pasar a
                                {{
                                    fila.node.classification === "project"
                                        ? "red"
                                        : "proyectos"
                                }}
                            </q-tooltip></q-btn
                        >
                    </q-item-section>
                    <q-item-section
                        avatar
                        side
                        style="padding-left: 2px !important"
                        v-if="
                            fila.node.key !== 'root-node' &&
                            !tienePosicion(fila.node) &&
                            fila.node.classification === 'project'
                        "
                    >
                        <q-btn
                            icon="add"
                            size="sm"
                            flat
                            dense
                            color="positive"
                            :disable="loading || hasLayerEdit"
                            @click.stop="(ev) => ev.preventDefault()"
                        >
                            <q-tooltip
                                class="bg-positive"
                                :offset="[10, 10]"
                                v-if="!loading && !hasLayerEdit"
                            >
                                Adicionar componente
                            </q-tooltip>
                            <q-menu
                                transition-show="scale"
                                transition-hide="scale"
                                :style="{
                                    'min-height': `${
                                        menuOptions.filter((m) =>
                                            permissons.data.canView(
                                                `maps_${m.dialog}_add`
                                            )
                                        ).length * 30
                                    }px !important`,
                                }"
                            >
                                <q-list dense style="min-width: 100px">
                                    <q-item
                                        v-for="(
                                            item, indexItem
                                        ) in menuOptions.filter((m) =>
                                            permissons.data.canView(
                                                `maps_${m.dialog}_add`
                                            )
                                        )"
                                        :key="`menu-opt-${indexItem}`"
                                        clickable
                                        @click="onNewComponent(fila.node, item)"
                                    >
                                        <q-item-section avatar
                                            ><q-icon
                                                size="xs"
                                                :name="item.icon"
                                        /></q-item-section>
                                        <q-item-section class="q-ml-xs">{{
                                            item.text
                                        }}</q-item-section>
                                    </q-item>
                                </q-list>
                            </q-menu>
                        </q-btn>
                    </q-item-section>
                    <!-- #2704: menú propio del elemento (clic derecho) -->
                    <q-menu
                        v-if="fila.node.id !== null && fila.node.key !== 'root-node'"
                        context-menu
                        touch-position
                        auto-close
                        class="menu-elemento-arbol"
                    >
                        <q-list dense style="min-width: 220px">
                            <q-item
                                v-if="tienePosicion(fila.node)"
                                clickable
                                @click="showOnMap(fila.node)"
                            >
                                <q-item-section avatar><q-icon size="xs" name="mdi-crosshairs-gps" /></q-item-section>
                                <q-item-section>Ir al mapa</q-item-section>
                            </q-item>
                            <q-item
                                v-if="fila.node.dialog"
                                clickable
                                :disable="!puedeEditarNodo(fila.node) || hasLayerEdit"
                                @click="editNode(fila.node)"
                            >
                                <q-item-section avatar><q-icon size="xs" name="mdi-pencil-outline" /></q-item-section>
                                <q-item-section>
                                    <q-item-label>{{ tienePosicion(fila.node) ? "Editar" : "Renombrar" }}</q-item-label>
                                    <q-item-label caption v-if="!puedeEditarNodo(fila.node)">Sin permiso para editar</q-item-label>
                                </q-item-section>
                            </q-item>
                            <q-item
                                v-if="fila.node.dialog === 'route' && fila.node.id !== null && permissons.data.canView('maps_junction_box_edit')"
                                clickable
                                :disable="hasLayerEdit"
                                @click="agregarRaqueta(fila.node)"
                            >
                                <q-item-section avatar><q-icon size="xs" name="mdi-lasso" /></q-item-section>
                                <q-item-section>Agregar raqueta</q-item-section>
                            </q-item>
                            <q-item
                                v-if="!tienePosicion(fila.node) && !fila.node.is_layer && permissons.data.canView('maps_folder_add')"
                                clickable
                                :disable="hasLayerEdit"
                                @click="onNewComponent(fila.node, { dialog: 'folder' })"
                            >
                                <q-item-section avatar><q-icon size="xs" name="mdi-folder-plus-outline" /></q-item-section>
                                <q-item-section>Nueva subcarpeta</q-item-section>
                            </q-item>
                            <q-item
                                v-if="puedeMoverNodo(fila.node)"
                                clickable
                                :disable="hasLayerEdit"
                                @click="abrirMoverNodo(fila.node)"
                            >
                                <q-item-section avatar><q-icon size="xs" name="mdi-folder-move-outline" /></q-item-section>
                                <q-item-section>Mover a otra carpeta</q-item-section>
                            </q-item>
                            <q-item v-if="tieneRama(fila.node)" clickable @click="onEncenderRama(fila.node)">
                                <q-item-section avatar><q-icon size="xs" name="mdi-file-tree" /></q-item-section>
                                <q-item-section>Encender rama</q-item-section>
                            </q-item>
                            <q-item
                                v-if="tieneRama(fila.node)"
                                clickable
                                :disable="!ramaEncendida(fila.node)"
                                @click="onApagarRama(fila.node)"
                            >
                                <q-item-section avatar><q-icon size="xs" name="mdi-file-tree-outline" /></q-item-section>
                                <q-item-section>Apagar rama</q-item-section>
                            </q-item>
                            <q-item
                                v-if="fila.node.dialog && fila.node.dialog !== 'client' && enlaceNodo(origenUrl, fila.node)"
                                clickable
                                @click="copiarEnlaceNodo(fila.node)"
                            >
                                <q-item-section avatar><q-icon size="xs" name="mdi-link-variant" /></q-item-section>
                                <q-item-section>Copiar enlace</q-item-section>
                            </q-item>
                            <q-item
                                v-if="fila.node.dialog"
                                clickable
                                :disable="!puedeEliminarNodo(fila.node) || carpetaConContenido(fila.node) || hasLayerEdit"
                                @click="deleteObject(fila.node)"
                            >
                                <q-item-section avatar><q-icon size="xs" color="negative" name="mdi-delete-outline" /></q-item-section>
                                <q-item-section>
                                    <q-item-label class="text-negative">Eliminar</q-item-label>
                                    <q-item-label caption v-if="!puedeEliminarNodo(fila.node)">Sin permiso para eliminar</q-item-label>
                                    <q-item-label caption v-else-if="carpetaConContenido(fila.node)">Vacía la carpeta primero</q-item-label>
                                </q-item-section>
                            </q-item>
                        </q-list>
                    </q-menu>
                    <div
                        v-if="isDropTarget(fila.node, 'child')"
                        class="drop-indicator drop-indicator-child"
                    ></div>
                    <div
                        v-if="isDropTarget(fila.node, 'after')"
                        class="drop-indicator drop-indicator-after"
                    ></div>
                </q-item>
                </div>
            </div>
            </div>
        </div>
        </template>
    </q-virtual-scroll>

    <!-- MR-22 Fase 3b (item roadmap #9990516): vista DERIVADA (máx. 3 niveles) del nodo
         seleccionado en el mapa. Aditiva, coexiste con el árbol original de 7 niveles de
         arriba (no lo reemplaza ni lo modifica).
         MR-22 Fase 3c (item roadmap #9990517): la sección completa solo se renderiza si
         arbolDerivadoVisible está activo (toggle de la top bar del mapa, cerrado por default). -->
    <template v-if="arbolDerivadoVisible">
    <q-separator />
    <q-expansion-item
        v-model="derivedTreeExpanded"
        icon="mdi-file-tree-outline"
        :label="
            selectedNodeLabel
                ? `Árbol de ${selectedNodeLabel}`
                : 'Árbol del nodo seleccionado'
        "
        header-class="text-primary"
        dense
    >
        <q-card flat :class="darkMode ? 'bg-grey-9' : null">
            <q-card-section
                v-if="!selectedNodeId"
                class="text-grey text-caption"
            >
                Selecciona un nodo en el mapa para ver su árbol.
            </q-card-section>
            <q-tree
                v-else
                :nodes="derivedTree"
                :dark="darkMode"
                node-key="key"
                label-key="text_node"
                dense
                no-nodes-label="Este nodo no tiene descendientes"
            >
                <template v-slot:default-header="prop">
                    <q-item dense style="padding: 0">
                        <q-item-section avatar>
                            <q-icon
                                :name="prop.node.icon"
                                :style="{ color: prop.node.color }"
                            />
                        </q-item-section>
                        <q-item-section>
                            <q-item-label lines="1" :title="prop.node.name ?? prop.node.text_node ?? prop.node.text">
                                {{ prop.node.name ?? prop.node.text_node ?? prop.node.text }}
                            </q-item-label>
                        </q-item-section>
                        <q-item-section
                            avatar
                            v-if="prop.node.hasMoreChildren"
                        >
                            <q-icon
                                name="mdi-dots-horizontal"
                                size="xs"
                                class="text-grey"
                            />
                        </q-item-section>
                    </q-item>
                </template>
            </q-tree>
        </q-card>
    </q-expansion-item>
    </template>

    <q-dialog
        v-model="dialog"
        @hide="project = null"
        @before-show="onShowDialog"
    >
        <q-card>
            <q-card-section class="q-pa-none">
                <q-item>
                    <q-item-section
                        ><h6>
                            {{ project ? "Editar" : "Nuevo" }}
                            {{ !isProject(project) ? "carpeta" : "proyecto" }}
                        </h6></q-item-section
                    >
                    <q-item-section avatar>
                        <q-btn
                            icon="close"
                            flat
                            round
                            dense
                            @click="dialog = false"
                        />
                    </q-item-section>
                </q-item>
            </q-card-section>

            <q-separator />

            <q-card-section>
                <label for="object-name">Nombre</label>
                <q-input v-model="formData.name" outlined dense />
            </q-card-section>

            <q-separator />

            <q-card-actions align="right" style="margin: 0px !important">
                <q-btn
                    no-caps
                    color="primary"
                    label="Guardar"
                    :loading="loading"
                    @click="save"
                />
                <q-btn
                    no-caps
                    flat
                    color="primary"
                    label="Cancelar"
                    @click="dialog = false"
                />
            </q-card-actions>
        </q-card>
    </q-dialog>

    <q-file
        ref="kmzFile"
        accept=".kmz, .kml"
        class="hidden"
        @rejected="onRejectedKMZ"
        @update:model-value="onSelectKMZ"
    />

    <element-side-panel
        :permissons="permissons"
        @edit="editNode"
        @delete="deleteObject"
        @show-on-map="showOnMap"
        @trazar-ruta="(enlaceId) => emits('trazar-ruta', enlaceId)"
    />

    <import-kml-wizard
        v-model="showImportWizard"
        :project-id="nodeUploadKmz ? nodeUploadKmz.id : null"
        @imported="onImportedKml"
    />

    <!-- #2793: selector de carpeta destino para «Mover a otra carpeta» -->
    <q-dialog v-model="moverDialog">
        <q-card style="min-width: 340px; max-width: 90vw">
            <q-card-section class="text-subtitle1">
                Mover «{{ moverNodo?.text_node }}» a…
            </q-card-section>
            <q-card-section class="q-pt-none" style="max-height: 50vh; overflow: auto">
                <q-list dense separator>
                    <q-item
                        v-for="d in moverDestinos"
                        :key="d.key"
                        clickable
                        :active="moverDestino === d.key"
                        @click="moverDestino = d.key"
                    >
                        <q-item-section :style="{ paddingLeft: d.nivel * 16 + 'px' }">
                            <q-item-label>
                                <q-icon size="xs" name="mdi-folder-outline" class="q-mr-xs" />{{ d.nombre }}
                            </q-item-label>
                        </q-item-section>
                    </q-item>
                    <q-item v-if="!moverDestinos.length">
                        <q-item-section class="text-grey">No hay otra carpeta disponible.</q-item-section>
                    </q-item>
                </q-list>
            </q-card-section>
            <q-card-actions align="right">
                <q-btn flat label="Cancelar" v-close-popup />
                <q-btn color="primary" label="Mover" :disable="moverDestino === null" @click="confirmarMoverNodo" />
            </q-card-actions>
        </q-card>
    </q-dialog>

    <import-csv-wizard
        v-model="showImportCsvWizard"
        :project-id="nodeUploadKmz ? nodeUploadKmz.id : null"
        @imported="onImportedKml"
    />
</template>

<script setup>
import { ref, shallowRef, shallowReactive, toRaw, watch, computed, nextTick, onMounted, onBeforeUnmount, h } from "vue";
import {
    getProjects,
    saveProject,
    destroyObject,
    convertToNetwork,
    loadKMZ,
    moveNode as moveNodeDB,
    convertFromProject,
    convertFromLayer,
    convertFromTickeds,
    zonaActiva,
    getEsqueleto,
} from "../helper/request";
import { copiaParaDeshacer, avisarBorradoConDeshacer } from "../helper/deshacerBorrado";
import { arbolLigeroActivo, tienePosicion } from "../helper/arbolLigero";
import { esCarpetaDeRed } from "../helper/proyectoActivo"; // #3083
import { message } from "../../../../helpers/toastMsg";
import { menuOptions, hasLayerEdit, currentMarker } from "../helper/mapUtils";
import { enlaceNodo } from "../helper/enlaceNodo";
import { copiarEnlaceNodo } from "../helper/copiarEnlaceNodo";
import ElementSidePanel from "./others/ElementSidePanel.vue";
import BuscadorMapaRed from "./BuscadorMapaRed.vue";
import ImportKmlWizard from "./ImportKmlWizard.vue";
import { avisarOmitidos } from "../helper/avisarOmitidos";
import ImportCsvWizard from "./ImportCsvWizard.vue";
import { openElementSidePanel } from "../../../../composables/useElementSidePanel";
import Swal from "sweetalert2";
import { darkMode } from "../../../../hook/appConfig";
import { isFullScreen } from "../../../../composables/useFullScreen";
import {
    nodeMap,
    allNodes,
    cargarRama,
    cargarRaiz,
    asegurarArbolCompleto,
    completarNodos,
    esLigero,
    ramaCargada,
    deleteNode,
    getNodeByKey,
    addNode,
    treeData,
    setNodes,
    tickedNodes,
    expandedNodes,
    currentNode,
    selectedNodeId,
    deriveThreeLevelTree,
    arbolDerivadoVisible,
    marcadosPorRuta,
    clicsPropios,
    ramasEncendidas,
    nodoEncontrado,
} from "../../../../composables/useNodeMap";
import { hojasDeRama, encenderRama, apagarRama, marcadaAMano, rotuloDeTroncal, clicsDeMarca } from "../helper/permitidoMapa"; // #2048, #3079
import { hayRutasEncendidas, elementosEncendidos } from "../../../../composables/useRutasEncendidasMapa"; // #2508
import { consultaValida } from "../helper/buscadorArbol";
import {
    filtrarArbol,
    resumenCoincidencias,
    memoriaDeRamas,
    marcarCoincidencias,
    mismasRamas,
    esperasDeFiltro,
} from "../helper/filtroArbol"; // #2096
import {
    filasVisibles,
    casillas,
    siguienteDeParcial,
    marcarNodo,
    aplicarMarcas,
    todasAbiertas,
} from "../helper/arbolPlano"; // #3271
import { textoMarcados, pideConfirmacion, sinMarcas } from "../helper/marcasArbol"; // #2338

import {
    getFromLocalStorage,
    setToLocalStorage,
} from "../../../../composables/useLocalStorage";

defineOptions({
    name: "ProjectsComponent",
    // #3007: raíz múltiple (fragmento): Vue no puede heredar atributos y avisaba en consola.
    // Nunca se aplicaban, así que no se hereda ninguno y el aspecto no cambia.
    inheritAttrs: false,
});

const props = defineProps({
    reload: Boolean,
    removedObject: Object,
    permissons: Object,
    width: Number,
});

const emits = defineEmits([
    "marca-de-rama",
    "selected",
    "new-component",
    "edit-component",
    "destroy-component",
    "loaded",
    "draw-layers",
    "show-on-map",
    "trazar-ruta",
    "buscar-elegir",
]);

const excludes = [
    "folder",
    "region",
    "route",
    "note",
    "elements_in_serie",
    "client",
];

const kmzFile = ref(null);
// #2696: árbol compacto (valor inicial) o normal; se recuerda por navegador.
const CLAVE_COMPACTO = "mapared.arbol.compacto";
const arbolCompacto = ref(localStorage.getItem(CLAVE_COMPACTO) !== "0");
const alternarCompacto = () => {
    arbolCompacto.value = !arbolCompacto.value;
    localStorage.setItem(CLAVE_COMPACTO, arbolCompacto.value ? "1" : "0");
};
const dialog = ref(false);
const loading = ref(false);
const project = ref(null);
const keyId = ref(null);
const formData = ref({
    name: null,
});
const selected = ref(null);

const expanded = ref(true);
const projectNode = ref(null);
const draggedNode = ref(null);
const nodeUploadKmz = ref(null);
const convertOptions = ref([]);
const showImportWizard = ref(false);
const showImportCsvWizard = ref(false);

const dropTargetNode = ref(null);
const dropPosition = ref(null);
const isDragging = ref(false);

// MR-22 Fase 3b (item roadmap #9990516): árbol derivado (máx. 3 niveles) del nodo seleccionado
// en el mapa (Fase 3a, #9990515), en una sección aparte del árbol original de 7 niveles.
const derivedTreeExpanded = ref(true);
const derivedTree = computed(() =>
    selectedNodeId.value
        ? deriveThreeLevelTree(selectedNodeId.value, nodeMap.value)
        : []
);
const selectedNodeLabel = computed(
    () => getNodeByKey(selectedNodeId.value)?.name ?? null
);
watch(selectedNodeId, (n) => {
    if (n) {
        derivedTreeExpanded.value = true;
    }
});

onMounted(() => {
    convertOptions.value = menuOptions.filter(
        (m) => !excludes.includes(m.dialog)
    );

    expandedNodes.value = getFromLocalStorage("expanded-nodes") ?? [
        "root-node",
    ];
});

// #2096: al escribir en el buscador se abren las ramas con coincidencias y se cuentan; al limpiar la caja
// el árbol vuelve a como estaba.
const textoBusqueda = ref("");
const filtro = shallowRef(null);
const memoria = memoriaDeRamas();

// #3248: cada fila depende solo de su clave. Si las filas leyeran `filtro`, cada tecla encolaba miles de
// subcomponentes en Vue (costo cuadrático: la pantalla se congelaba). El resumen se pinta aparte por lo mismo:
// leído en la plantilla de este componente repintaba el árbol completo.
const coincidencias = shallowReactive(new Set());
const porRama = shallowReactive({});
const textoResumen = shallowRef("");
const completandoArbol = shallowRef(false);
const ResumenFiltro = () => {
    const texto = completandoArbol.value ? "Completando el árbol…" : textoResumen.value;
    return texto ? h("div", { class: "mapared-filtro-resumen", role: "status" }, texto) : null;
};

const aplicarFiltro = () => {
    // #3271: sin los proxies de Vue; el filtro recorre todo el árbol y no necesita reactividad.
    filtro.value = filtrarArbol(toRaw(allNodes.value), textoBusqueda.value);
    marcarCoincidencias(coincidencias, porRama, filtro.value);
    textoResumen.value = resumenCoincidencias(filtro.value);
    const abiertas = filtro.value
        ? memoria.abrir(expandedNodes.value, filtro.value.ramas)
        : memoria.limpiar(expandedNodes.value);
    if (!mismasRamas(abiertas, expandedNodes.value)) expandedNodes.value = abiertas;
};

// #2814: el árbol completo (miles de nodos, varios MB) NO se baja mientras se escribe: competía con la
// petición de búsqueda y congelaba el navegador (ruedita girando). Primero se filtra lo ya cargado (barato)
// y, solo cuando se deja de escribir un rato, se completa el árbol y se reaplica el filtro.
// #3249: sin `loading` (nada tapa el árbol) y solo cuando el árbol carga por ramas; sin eso ya está completo.
const esperas = esperasDeFiltro({
    aplicar: () => aplicarFiltro(),
    completar: () => (zonaActiva() ? asegurarArbolCompleto() : null),
    ocupado: (si) => (completandoArbol.value = si),
});

const onBuscadorTexto = (texto) => {
    textoBusqueda.value = texto;
    if (consultaValida(texto)) return esperas.programar();
    esperas.cancelar();
    aplicarFiltro();
};

// El árbol puede terminar de cargar (o recibir nodos) con la búsqueda ya escrita.
watch(
    () => allNodes.value.length,
    () => {
        if (filtro.value || consultaValida(textoBusqueda.value)) aplicarFiltro();
    }
);

const guardarRamas = (abiertas) => setToLocalStorage("expanded-nodes", memoria.guardar(abiertas));

const onElegirResultado = (resultado) => {
    memoria.elegir(resultado.ramas ?? []);
    emits("buscar-elegir", resultado);
};

onBeforeUnmount(() => esperas.cancelar());

// #3271 — árbol como lista plana virtualizada: solo se montan las filas en pantalla.
const listaRef = ref(null);
const cargando = shallowReactive(new Set());
const cargadas = shallowReactive(new Set());
const destacada = ref(null);
let destacadaTimer = null;
onBeforeUnmount(() => clearTimeout(destacadaTimer));
// Sangría por nivel: la misma que daba el q-tree en cada modo.
// #4294: 16 px por nivel en compacto (antes 34: a ~8 niveles el nombre quedaba fuera del panel de 350 px).
const pasoNivel = computed(() => (arbolCompacto.value ? 16 : 47));
// #3460: se recorre el árbol crudo (sin proxies, mucho más barato con miles de nodos). Como así Vue ya no ve
// cuando una rama perezosa agrega hijos, `arbolVersion` invalida los computed cada vez que llega una rama.
const arbolVersion = ref(0);
const filas = computed(() => {
    arbolVersion.value;
    return filasVisibles(toRaw(treeData.value), new Set(expandedNodes.value), cargadas);
});
const casillasArbol = computed(() => {
    arbolVersion.value;
    return casillas(toRaw(treeData.value), new Set(tickedNodes.value), cargadas);
});
const conCasilla = (key) => !cargando.has(key) && casillasArbol.value.get(key)?.sinCasilla === false;

const fijarAbiertas = (abiertas) => {
    expandedNodes.value = abiertas;
    guardarRamas(abiertas);
};
const abrirCerrar = async ({ key, node, abierta, conFlecha }) => {
    if (!conFlecha || cargando.has(key)) return;
    if (node.lazy === true && !cargadas.has(key)) {
        cargando.add(key);
        try {
            await cargarRamaYTildes(key);
            cargadas.add(key);
            fijarAbiertas([...new Set([...expandedNodes.value, key])]);
        } finally {
            cargando.delete(key);
        }
        return;
    }
    fijarAbiertas(
        abierta ? expandedNodes.value.filter((k) => k !== key) : [...new Set([...expandedNodes.value, key])]
    );
};
const onClickFila = (key) => {
    selected.value = selected.value === key ? null : key;
    onSelectedNode(selected.value);
};
const alternarCasilla = (key, valor) => {
    const c = casillasArbol.value.get(key);
    alMarcarEnArbol(marcarNodo(tickedNodes.value, c, c.parcial ? siguienteDeParcial(c) : valor));
};
const marcarClave = (key) => alMarcarEnArbol(aplicarMarcas(tickedNodes.value, [key], true));

// La fila puede no estar montada: se lleva la lista a su posición.
const irAFila = async (key) => {
    await nextTick();
    const i = filas.value.findIndex((f) => f.key === key);
    if (i < 0) return;
    listaRef.value?.scrollTo(i, "center");
    setTimeout(() => document.getElementById(`node-${key}`)?.scrollIntoView({ block: "nearest" }), 100);
};

// #2764: camino resaltado hasta el elemento localizado (mapa, buscador, «Ver en el árbol»).
const caminoDestino = ref(null);
const caminoAnimado = ref(false);
let caminoTimer = null;
const caminoClaves = computed(() => {
    if (!caminoDestino.value) return [];
    const nodo = nodeMap.value[caminoDestino.value];
    if (!nodo) return [];
    return [...getParentNodes(nodo).reverse(), caminoDestino.value];
});
const caminoSet = computed(() => new Set(caminoClaves.value));
const caminoMigas = computed(() => [
    { key: "__raiz", name: "Proyectos" },
    ...caminoClaves.value
        .map((k) => nodeMap.value[k])
        .filter(Boolean)
        .map((n) => ({ key: n.key, name: n.name ?? n.text_node ?? String(n.key) })),
]);
const resaltarCamino = async (key) => {
    const nodo = nodeMap.value[key];
    if (!nodo) return;
    getParentNodes(nodo).forEach((k) => {
        if (!expandedNodes.value.includes(k)) expandedNodes.value.push(k);
    });
    caminoDestino.value = key;
    // Hormigas ~3 s, y nada si la persona pide menos movimiento.
    clearTimeout(caminoTimer);
    const reducido = window.matchMedia?.("(prefers-reduced-motion: reduce)").matches;
    caminoAnimado.value = !reducido;
    caminoTimer = setTimeout(() => (caminoAnimado.value = false), 3000);
    await irAFila(key);
};
const irATramo = (key) => {
    if (key === "__raiz") return;
    selected.value = key;
    resaltarCamino(key);
};
onBeforeUnmount(() => clearTimeout(caminoTimer));
// Al elegir otro nodo a mano, el camino deja de marcar el anterior.
watch(selected, (n) => {
    if (n !== caminoDestino.value) caminoDestino.value = null;
});

// #2057: el resultado elegido en el buscador queda resaltado y a la vista.
watch(nodoEncontrado, async (n) => {
    if (!n) return;
    selected.value = n.key;
    guardarRamas(expandedNodes.value);
    resaltarCamino(n.key);
});

watch(
    () => props.reload,
    (n) => {
        if (n) {
            loadData();
        }
    }
);

watch(selected, (n) => {
    if (n) {
        const node = nodeMap.value[n];
        if (node.classification === "project") {
            nodeUploadKmz.value = node;
        } else {
            nodeUploadKmz.value = null;
        }
    } else {
        nodeUploadKmz.value = null;
    }
});

watch(
    currentNode,
    (n) => {
        if (n) {
            const node = getNodeByKey(n.key);
            if (node) {
                Object.assign(node, n);
            } else {
                addNode(n);
            }
            if (tienePosicion(n)) {
                marcarClave(n.key);
            }
        }
    },
    { deep: true }
);

watch(currentMarker, async (n) => {
    if (n) {
        let keys = await getParentNodes(n);
        keys.forEach((k) => {
            if (!expandedNodes.value.includes(k)) {
                expandedNodes.value.push(k);
            }
        });
        currentMarker.value = null;
        selected.value = n.key;
        resaltarCamino(n.key);
        destacada.value = n.key;
        clearTimeout(destacadaTimer);
        destacadaTimer = setTimeout(() => (destacada.value = null), 3500);
    }
});

watch(
    () => props.removedObject,
    (n) => {
        if (n) {
            deleteNode(n.key);
        }
    }
);

watch(
    tickedNodes,
    (selected, noSelected) => {
        let selectedLayers = [];
        noSelected = noSelected.filter((s) => !selected.includes(s));
        selected.forEach((n) => {
            let node = nodeMap.value[n];
            if (node) {
                selectedLayers.push(node);
            }
        });
        setToLocalStorage("tickeds-nodes", selected);
        emits("draw-layers", selectedLayers, noSelected);
    },
    {
        deep: true,
    }
);

// #2048 — rótulo «por ruta encendida» y «Encender toda la rama» (en el site, la rama es su carpeta).
const clavesPorRuta = computed(() => new Set(marcadosPorRuta.value));
// #2508 — «marcada a mano»: con rutas encendidas, lo marcado por la persona (no por la ruta) que se dibuja fuera de ella.
const clavesMarcadas = computed(() => new Set(tickedNodes.value));
const clavesClics = computed(() => new Set(clicsPropios.value));
const esMarcadaAMano = (node) =>
    marcadaAMano(node, { marcados: clavesMarcadas.value, porRuta: clavesPorRuta.value, hayRutas: hayRutasEncendidas.value, clics: clavesClics.value });
// #2819 — troncal marcada fuera de las rutas encendidas: «por rama», «de otra ruta encendida», «de otra sesión» (no se dibuja con la casilla activa).
const clavesEnRama = computed(() => new Set(Object.values(ramasEncendidas.value).flat()));
const rotuloOrigenTroncal = (node) => {
    if (esMarcadaAMano(node)) return null; // ya lleva «marcada a mano»
    return rotuloDeTroncal(node, {
        marcados: clavesMarcadas.value, enRuta: new Set(elementosEncendidos.value), clics: clavesClics.value,
        enRama: clavesEnRama.value, porRuta: clavesPorRuta.value, hayRutas: hayRutasEncendidas.value,
    });
};
const ramaOcupada = ref(null);
const ramaDe = (node) =>
    node.dialog === "site" ? nodeMap.value[node.parent_key] : nodeMap.value[node.key];
// #2812: el Excel de materiales (cables y cajas) del proyecto; la ruta ya existe y exige mapa_red_view.
const descargarMateriales = (node) => {
    window.location.href = `/mapa-red/api/projects/${node.id}/export/bom`;
};
// #2878 — «Agregar raqueta» desde el árbol: sin clic en el mapa, la posición es el punto medio de la troncal.
const agregarRaqueta = (node) => {
    window.dispatchEvent(new CustomEvent("mapared:agregar-raqueta", { detail: { layerId: node.id, latlng: null } }));
};
const tieneRama = (node) => node.dialog === "site" || (!tienePosicion(node) && !node.is_layer);
const ramaEncendida = (node) => !!ramasEncendidas.value[ramaDe(node)?.key];

const onEncenderRama = async (node) => {
    ramaOcupada.value = node.key;
    // Con el árbol por ramas hace falta tenerlo completo para saber qué cuelga (acción pedida por la persona).
    await asegurarArbolCompleto();
    await nextTick();
    ramaOcupada.value = null;
    const rama = ramaDe(node);
    if (!rama) {
        return;
    }
    const r = encenderRama({
        marcados: tickedNodes.value,
        porRuta: marcadosPorRuta.value,
        hojas: hojasDeRama(rama),
    });
    const previas = ramasEncendidas.value[rama.key] ?? [];
    ramasEncendidas.value = {
        ...ramasEncendidas.value,
        [rama.key]: [...new Set([...previas, ...r.agregadas])],
    };
    marcadosPorRuta.value = r.porRuta;
    // #3079: lo que la persona enciende con la rama en esta sesión cuenta como marca a mano (pasa «Solo de rutas encendidas»).
    clicsPropios.value = clicsDeMarca({ clics: clicsPropios.value, antes: tickedNodes.value, ahora: r.marcados, porRuta: r.porRuta });
    tickedNodes.value = r.marcados;
    emits("marca-de-rama", r.agregadas); // #3163
    message(`${r.agregadas.length} elemento(s) encendidos de «${rama.name}»`, "info");
};

const onApagarRama = (node) => {
    const key = ramaDe(node)?.key;
    const { [key]: agregadas, ...resto } = ramasEncendidas.value;
    if (!agregadas) {
        return;
    }
    tickedNodes.value = apagarRama({ marcados: tickedNodes.value, agregadas });
    ramasEncendidas.value = resto;
};

// #2338 — las marcas se siguen recordando: el watch de tickedNodes guarda la lista vacía y limpia el mapa.
const desmarcarTodo = () => {
    const limpio = sinMarcas();
    ramasEncendidas.value = limpio.ramas;
    marcadosPorRuta.value = limpio.porRuta;
    tickedNodes.value = limpio.marcados;
    // #2820 — se escribe ya, sin esperar a los watch: un F5 justo después no revive marcas recordadas de otras listas.
    setToLocalStorage("tickeds-nodes", limpio.marcados);
    setToLocalStorage("tickeds-por-ruta", limpio.porRuta);
    setToLocalStorage("ramas-encendidas", limpio.ramas);
};

const onDesmarcarTodo = async () => {
    const total = tickedNodes.value.length;
    if (pideConfirmacion(total)) {
        const { isConfirmed } = await Swal.fire({
            title: "Desmarcar todo",
            text: `¿Quitar las ${total} marcas del árbol? Las rutas encendidas no se apagan.`,
            icon: "question",
            showCancelButton: true,
            confirmButtonColor: "#0284c7",
            confirmButtonText: "Desmarcar",
            cancelButtonText: "Cancelar",
            target: isFullScreen.value ? "#map" : "body",
        });
        if (!isConfirmed) {
            return;
        }
    }
    desmarcarTodo();
};

const getParentNodes = (n, keys = []) => {
    let k = n?.parent_key;
    if (k) {
        keys.push(k);
        const node = nodeMap.value[k];
        getParentNodes(node, keys);
    }
    return keys;
};

// M2 F1c paso 2 (#1546): con el interruptor mapared-zona prendido el árbol carga por ramas.
const cargarRamaYTildes = async (key) => {
    const hijos = await cargarRama(key);
    arbolVersion.value++;
    // Una carpeta tildada que aún no estaba cargada se reemplaza por sus hijos: así lo que
    // contiene se pinta en el mapa igual que con el árbol completo (tick-strategy "leaf").
    const i = tickedNodes.value.indexOf(key);
    if (i >= 0 && hijos.length) {
        // #3079: si la carpeta la marcó la persona, sus hijos heredan la marca a mano.
        if (clicsPropios.value.includes(key)) {
            clicsPropios.value = clicsDeMarca({ clics: clicsPropios.value, ahora: hijos.map((h) => h.key), porRuta: marcadosPorRuta.value });
        }
        tickedNodes.value = [
            ...tickedNodes.value.filter((k) => k !== key),
            ...hijos.map((h) => h.key),
        ];
    }
};

// #3079 — aquí solo se llega por un clic de la persona (o por una acción suya, con marcarClave): todo lo
// que agrega esa marca cuenta como clic propio, también una carpeta con cientos de elementos. Antes solo contaba
// una casilla suelta (#2819) y, con una ruta encendida, las troncales de la carpeta no se dibujaban.
const alMarcarEnArbol = (nuevos) => {
    clicsPropios.value = clicsDeMarca({ clics: clicsPropios.value, antes: tickedNodes.value, ahora: nuevos, porRuta: marcadosPorRuta.value });
    const antes = new Set(tickedNodes.value);
    tickedNodes.value = nuevos;
    emits("marca-de-rama", nuevos.filter((k) => !antes.has(k))); // #3163: que lo marcado se vea
};

// Carpetas ya abiertas (guardadas del día anterior o con hijos que llegaron por la zona) y
// carpetas tildadas: se pide su rama aunque no esté marcada como perezosa.
const pedirRamasPendientes = () => {
    if (!zonaActiva()) {
        return;
    }
    const claves = new Set([...expandedNodes.value, ...tickedNodes.value]);
    claves.forEach((k) => {
        const n = getNodeByKey(k);
        if (n && !n.is_layer && !tienePosicion(n) && !ramaCargada(k)) {
            cargarRamaYTildes(k);
        }
    });
};

watch([expandedNodes, tickedNodes, () => allNodes.value.length], pedirRamasPendientes, {
    deep: true,
});

const loadData = async () => {
    loading.value = true;
    if (zonaActiva()) {
        cargadas.clear();
        await cargarRaiz();
        arbolVersion.value++;
        loading.value = false;
        pedirRamasPendientes();
        emits("loaded", allNodes.value);
        return;
    }
    // #2226: con el árbol ligero llega el esqueleto; si falla, el árbol completo de siempre.
    const nodes = (arbolLigeroActivo() && (await getEsqueleto())) || (await getProjects());
    setNodes(nodes);
    loading.value = false;
    emits("loaded", nodes);
};

const onSelectedNode = async (key) => {
    let node = nodeMap.value[key];
    if (node && node.id != null && node.classification != null) {
        // #2226: la ficha se abre cuando el nodo ya tiene sus datos.
        if (esLigero(node)) {
            completarNodos([node]).then(() => !esLigero(node) && openElementSidePanel(node));
        } else {
            openElementSidePanel(node);
        }
    }
    if (node && node.classification === "project" && !tienePosicion(node)) {
        projectNode.value = node;
        emits("selected", node);
    } else if (esCarpetaDeRed(node)) {
        // #3083: una carpeta de «Red» también es destino de «Agregar elemento»: el mapa dibuja en su gemela de
        // Proyectos (destinoDibujo). Se queda resaltada para que se vea dónde se va a dibujar.
        projectNode.value = null;
        emits("selected", node);
    } else {
        projectNode.value = null;
        selected.value = null;
        emits("selected", null);
    }
};

const isProject = (node) => {
    const parent = nodeMap.value[node.parent_key];
    return parent && parent.parent_id === null ? true : false;
};

const isDraggable = (node) => {
    return node.classification === "project" && node.key !== "project-root";
};

const onDragStart = (event, node) => {
    if (!isDraggable(node)) {
        dropTargetNode.value = null;
        dropPosition.value = null;
        event.dataTransfer.dropEffect = "none";
        return;
    }
    isDragging.value = true;
    draggedNode.value = node;
    event.dataTransfer.setData("text/plain", node.key);
    event.dataTransfer.effectAllowed = "move";
};

const onDragOver = (event, node) => {
    event.preventDefault();

    const rect = event.currentTarget.getBoundingClientRect();
    const quarterY = rect.top + rect.height / 4;
    const threeQuarterY = rect.top + (3 * rect.height) / 4;

    if (event.clientY < quarterY) {
        dropPosition.value = "before";
    } else if (event.clientY > threeQuarterY) {
        dropPosition.value = "after";
    } else {
        dropPosition.value = "child";
    }

    if (
        !draggedNode.value ||
        !isValidDrop(node) ||
        (draggedNode.value && node.key === draggedNode.value.key) ||
        isDescendant(draggedNode.value, node) ||
        (node?.is_layer && dropPosition.value === "child")
    ) {
        dropTargetNode.value = null;
        dropPosition.value = null;
        event.dataTransfer.dropEffect = "none";
        return;
    }

    dropTargetNode.value = node;
    event.dataTransfer.dropEffect = "move";
};

const onDrop = (event, targetNode) => {
    event.preventDefault();
    const nodeToMove = draggedNode.value;
    if (
        !nodeToMove ||
        !isValidDrop(targetNode) ||
        targetNode.key === nodeToMove.key ||
        isDescendant(nodeToMove, targetNode) ||
        (targetNode?.is_layer && dropPosition.value === "child")
    ) {
        message("Destino no válido.", "error");
        return;
    }

    removeNodeFromTree(nodeToMove.key, treeData.value);

    let nodes = [];
    let parent = null;
    if (dropPosition.value === "child") {
        if (!targetNode.children) {
            targetNode.children = [];
        }
        targetNode.children.push(nodeToMove);
        nodes = targetNode.children;
        parent = targetNode;
    } else {
        const targetParent = targetNode?.parent_key
            ? nodeMap.value[targetNode.parent_key]
            : treeData.value[0].children[1];
        const siblings = targetParent.children;
        const targetIndex = siblings.findIndex((n) => n.key === targetNode.key);
        const insertIndex =
            dropPosition.value === "before" ? targetIndex : targetIndex + 1;
        siblings.splice(insertIndex, 0, nodeToMove);
        nodes = siblings;
        parent = targetParent;
    }

    let positionsFolders = [];
    let positionsLayers = [];
    for (let i = 0; i < nodes.length; i++) {
        const n = nodes[i];
        if (tienePosicion(n)) {
            positionsLayers.push({
                id: n.id,
                level: i,
            });
        } else {
            positionsFolders.push({
                id: n.id,
                level: i,
            });
        }
    }
    moveNode(nodeToMove, parent, {
        layers: positionsLayers,
        folders: positionsFolders,
    });

    treeData.value = [...treeData.value];
    onDragEnd(); // la fila arrastrada puede haberse desmontado y no emitir dragend
};

const onDragEnd = () => {
    isDragging.value = false;
    draggedNode.value = null;
    dropTargetNode.value = null;
    dropPosition.value = null;
};

const removeNodeById = (nodes, key) => {
    for (let i = 0; i < nodes.length; i++) {
        if (nodes[i].key === key) {
            nodes.splice(i, 1);
            return true;
        }
        if (nodes[i].children && removeNodeById(nodes[i].children, key)) {
            return true;
        }
    }
    return false;
};

const findParentNode = (nodes, key, parent = null) => {
    for (const node of nodes) {
        if (node.key === key) return parent;
        if (node.children) {
            const found = findParentNode(node.children, key, node);
            if (found) return found;
        }
    }
    return null;
};

const isDescendant = (potentialParent, potentialChild) => {
    if (!potentialParent.children) return false;
    for (const child of potentialParent.children) {
        if (child.key === potentialChild.key) return true;
        if (isDescendant(child, potentialChild)) return true;
    }
    return false;
};

const isValidDrop = (node) => {
    // Cualquier carpeta/proyecto sirve de destino (antes una coma descartaba la
    // condición «classification === project»; el comportamiento real era este).
    return (
        !!draggedNode.value &&
        draggedNode.value.key !== node.key &&
        draggedNode.value.parent_key !== node.key
    );
};

const moveNode = async (sourceNode, targetNode, positions) => {
    const data = await moveNodeDB(
        sourceNode.id,
        targetNode?.id ?? null,
        tienePosicion(sourceNode) ? "marker" : "folder",
        positions
    );
    if (data) {
        message("Objeto sincronizado correctamente");
        setNodes(data);
    } else {
        message("Error al mover el objeto", "error");
    }
};

const removeNodeFromTree = (key, nodes) => {
    for (let i = 0; i < nodes.length; i++) {
        if (nodes[i].key === key) {
            nodes.splice(i, 1);
            return true;
        }
        if (nodes[i].children && nodes[i].children.length > 0) {
            const found = removeNodeFromTree(key, nodes[i].children);
            if (found) return true;
        }
    }
    return false;
};

// #2704: permiso de edición del elemento (carpetas: maps_folder_edit); sin él la opción sale desactivada con motivo.
const origenUrl = location.origin;
const puedeEditarNodo = (node) =>
    props.permissons.data.canView(`maps_${node.dialog}_edit`) || (!tienePosicion(node) && props.permissons.data.canView("maps_folder_edit"));

// #2793: «Mover a otra carpeta» (menú de clic derecho). Mismo endpoint y permiso (carpeta-edit) que el arrastre.
const moverDialog = ref(false);
const moverNodo = ref(null);
const moverDestino = ref(null);
const puedeMoverNodo = (node) =>
    node.dialog && node.id !== null && props.permissons.data.canView("maps_folder_edit") && puedeEditarNodo(node);
const moverDestinos = computed(() => {
    const nodo = moverNodo.value;
    if (!nodo) return [];
    const out = [];
    const recorrer = (nodes, nivel) => {
        for (const n of nodes || []) {
            // sin el propio nodo ni sus descendientes (evita ciclos); solo carpetas reales
            if (n.key === nodo.key) continue;
            if (n.id !== null && n.id !== undefined && !tienePosicion(n) && !n.is_layer && n.key !== "root-node") {
                if (n.key !== nodo.parent_key) out.push({ key: n.key, nombre: n.text_node ?? n.name ?? String(n.key), nivel });
            }
            recorrer(n.children, nivel + 1);
        }
    };
    recorrer(treeData.value, 0);
    return out;
});
const abrirMoverNodo = (node) => {
    moverNodo.value = node;
    moverDestino.value = null;
    moverDialog.value = true;
};
const confirmarMoverNodo = () => {
    const nodeToMove = moverNodo.value;
    const target = moverDestino.value !== null ? nodeMap.value[moverDestino.value] : null;
    if (!nodeToMove || !target || target.key === nodeToMove.key || isDescendant(nodeToMove, target)) {
        message("Destino no válido.", "error");
        return;
    }
    moverDialog.value = false;
    removeNodeFromTree(nodeToMove.key, treeData.value);
    if (!target.children) target.children = [];
    target.children.push(nodeToMove);
    const posL = [];
    const posF = [];
    target.children.forEach((n, i) => (tienePosicion(n) ? posL : posF).push({ id: n.id, level: i }));
    moveNode(nodeToMove, target, { layers: posL, folders: posF });
    treeData.value = [...treeData.value];
};

// #2794: «Eliminar» del clic derecho. Mismo permiso del panel lateral; una carpeta con contenido no se borra.
const puedeEliminarNodo = (node) => props.permissons.data.canView(`maps_${node.dialog}_remove`);
const carpetaConContenido = (node) => !tienePosicion(node) && !node.is_layer && (node.children?.length ?? 0) > 0;

const editNode = (node) => {
    if (tienePosicion(node)) {
        marcarClave(node.key);
        emits("edit-component", node);
    } else {
        project.value = node;
        dialog.value = true;
    }
};

const showOnMap = (node) => {
    marcarClave(node.key);
    emits("show-on-map", node);
};

const toggleTree = async () => {
    expanded.value = !expanded.value;
    if (expanded.value) {
        // «Expandir todo» necesita todas las ramas (con el interruptor mapared-zona prendido).
        try {
            await asegurarArbolCompleto();
        } catch (e) {
            expanded.value = false; // no dejar el botón invertido si falló la carga
            message("No se pudo cargar todo el árbol", "error");
            return;
        }
        fijarAbiertas(todasAbiertas(treeData.value, expandedNodes.value));
    } else {
        fijarAbiertas([]);
    }
};

const onShowDialog = () => {
    formData.value.name = project.value?.name ?? null;
};

const changeClassification = async (node) => {
    const data = await convertToNetwork({
        id: node.id,
        type: tienePosicion(node) ? "MapLayer" : "MapProyect",
        classification:
            node.classification === "project" ? "network" : "project",
    });
    if (!data || data.error) {
        message(data?.error || "No se pudo cambiar la clasificación.", "error");
        return;
    }
    setNodes(data);
};

const onRejectedKMZ = () => {
    message("Fichero no permitido", "error");
};

const onImportedKml = () => {
    loadData();
};

const onSelectKMZ = async (val) => {
    loading.value = true;
    let data = await loadKMZ(nodeUploadKmz.value.id, val);
    loading.value = false;
    if (data && data.success) {
        const { tickeds, nodes, omitidos } = data;
        setNodes(nodes);
        avisarOmitidos(omitidos);
        nextTick(() => {
            const marcadas = tickeds.reduce((lista, key) => {
                const c = casillasArbol.value.get(key);
                return c ? marcarNodo(lista, c, true) : lista;
            }, tickedNodes.value);
            alMarcarEnArbol(marcadas);
        });
    } else {
        message("Error al cargar el KMZ", "error");
    }
};

const save = async () => {
    loading.value = true;
    const object = await saveProject(project.value?.id ?? null, formData.value);
    loading.value = false;
    if (object !== null) {
        currentNode.value = object;
        dialog.value = false;
        if (project.value.parent_id) {
            message(
                `Carpeta ${
                    project.value?.id ? "modificada" : "adicionada"
                } correctamente`,
                "success"
            );
        } else {
            message(
                `Proyecto ${
                    project.value?.id ? "modificado" : "adicionado"
                } correctamente`,
                "success"
            );
        }
    } else {
        message(
            "Ha ocurrido un error interno. Consulte al administrador",
            "error"
        );
    }
};

const deleteObject = (node) => {
    Swal.fire({
        title: "Confirmación!",
        text: `Seguro que deseas el/la ${
            node.text?.toLowerCase() ?? "proyecto"
        } ${node.text_node}?`,
        icon: "question",
        showCancelButton: true,
        confirmButtonColor: "#3085d6",
        cancelButtonColor: "#d33",
        confirmButtonText: "Si",
        cancelButtonText: "No",
        target: isFullScreen.value ? "#map" : "body",
    }).then(async (result) => {
        if (result.isConfirmed) {
            keyId.value = node.key;
            loading.value = true;
            // #2657: copia para «Deshacer» (solo dibujos sin conexiones; el resto, solo confirmación).
            const copia = node.is_layer ? copiaParaDeshacer(node) : null;
            let object = await destroyObject(node);
            loading.value = false;
            if (object) {
                if (object.nodes) {
                    setNodes(object.nodes);
                } else {
                    deleteNode(node.key);
                }
                emits("destroy-component", node);
                avisarBorradoConDeshacer(copia);
            } else {
                message("No se ha podido eliminar este objeto", "error");
            }
        }
    });
};

const onNewComponent = (project, type) => {
    selected.value = project.key;
    emits("new-component", project, type);
};

const convertObject = async (node, to) => {
    loading.value = true;
    let result = null;
    if (node.is_layer) {
        result = await convertFromLayer(node.id, to);
    } else {
        result = await convertFromProject(node.id, to);
    }
    loading.value = false;
    if (result) {
        result.forEach((node) => {
            const found = getNodeByKey(node.key);
            if (found) {
                Object.assign(found, node);
            }
        });
        nextTick(() => {
            updateMarkers();
        });
        message("Objeto(s) convertido(s) correctamente", "success");
    } else {
        message(
            "Ha ocurrido un error interno. Consulte al administrador",
            "error"
        );
    }
};

const getIdsFromNode = (node, ids = []) => {
    for (let i = 0; i < node.children.length; i++) {
        const n = node.children[i];
        if (n.is_layer) {
            if (n.dialog === "kmz") {
                ids.push(n.id);
            }
        } else if (n.children?.length > 0) {
            getIdsFromNode(n, ids);
        }
    }
    return ids;
};

const convertTickeds = async (to) => {
    let ids = [];
    for (let i = 0; i < tickedNodes.value.length; i++) {
        let node = nodeMap.value[tickedNodes.value[i]];
        if (node?.classification === "project" && node.type === "marker") {
            if (node.is_layer) {
                if (node.dialog === "kmz") {
                    ids.push(node.id);
                }
            } else if (node.children?.length > 0) {
                ids = getIdsFromNode(node, ids);
            }
        }
    }
    if (ids.length > 0) {
        loading.value = true;
        let result = await convertFromTickeds(ids, to);
        loading.value = false;
        if (result) {
            result.forEach((node) => {
                const found = getNodeByKey(node.key);
                if (found) {
                    Object.assign(found, node);
                }
            });
            nextTick(() => {
                updateMarkers();
            });
            message("Objeto(s) convertido(s) correctamente", "success");
        } else {
            message(
                "Ha ocurrido un error interno. Consulte al administrador",
                "error"
            );
        }
    } else {
        message("No se encontraron marcas en la selección actual", "info");
    }
};

const updateMarkers = () => {
    let selectedLayers = [];
    tickedNodes.value.forEach((n) => {
        let node = nodeMap.value[n];
        if (node) {
            selectedLayers.push(node);
        }
    });
    emits("draw-layers", selectedLayers, []);
};

const isDropTarget = (node, position) => {
    return (
        dropTargetNode.value?.id === node.id && dropPosition.value === position
    );
};
</script>

<style lang="scss">
// #2881: las insignias laterales no deben aplastar el nombre de la fila; la de «sin dibujar» se recorta.
.mapared-nombre-fila { flex: 1 1 auto; min-width: 0; }
.marca-sin-dibujar { max-width: 9em; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; display: inline-block; }
/* #2096: filtro del árbol. La lista de resultados se acorta para dejar a la vista las ramas abiertas. */
.mapared-buscador-arbol .buscador-mapa-red .buscador-mapa-red__lista {
    max-height: 30vh;
}
.mapared-filtro-resumen {
    padding: 4px 12px;
    font-size: 12px;
    font-weight: 700;
    overflow-wrap: anywhere;
}
/* #2338: barra de marcas, en azul cielo. */
.mapared-marcas {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 4px 8px;
    padding: 4px 12px;
}
.mapared-marcas__contador {
    padding: 2px 10px;
    border-radius: 999px;
    background: #e0f2fe;
    color: #075985;
    font-size: 12px;
    font-weight: 700;
}
.mapared-marcas__boton {
    color: #0369a1;
}
/* Bootstrap (.row > *) estira el icono y el texto del botón a todo el ancho y los apila. */
.mapared-marcas__boton .q-btn__content > * {
    width: auto;
    margin-top: 0;
    padding-left: 0;
    padding-right: 0;
}
.mapared-marcas--oscuro .mapared-marcas__contador {
    background: rgba(14, 165, 233, 0.22);
    color: #e0f2fe;
}
.mapared-marcas--oscuro .mapared-marcas__boton {
    color: #7dd3fc;
}
.mapared-coincidencia {
    background: rgba(255, 193, 7, 0.35);
    border-radius: 3px;
    padding: 0 2px;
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
i.q-tree__arrow {
    margin-right: 15px;
}
/* #2696: árbol compacto — sangría de 16 px por nivel (47 en modo normal), filas bajas, 13 px, nombres con puntos suspensivos. */
.mapared-arbol--compacto {
    font-size: 13px;
    .q-tree__node-header { padding: 0 2px; min-height: 24px; margin-top: 0; }
    i.q-tree__arrow { margin-right: 4px; font-size: 16px; }
    .q-tree__node-header-content { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
}
.q-tree__node--selected {
    background: #eeeeee !important;
    font-weight: bold;
}
.drag-container {
    position: relative;
    padding: 2px 0;
}

.cursor-grab {
    cursor: grab;
}

.cursor-grab:active {
    cursor: grabbing;
}

.node-wrapper {
    position: relative;
    padding: 4px 8px;
    border-radius: 4px;
    cursor: grab;
    user-select: none;

    &:hover {
        background-color: rgba(0, 0, 0, 0.04);
    }

    &.is-dragging {
        opacity: 0.5;
        cursor: grabbing;
    }
}

.drop-indicator {
    position: absolute;
    left: 0;
    right: 0;
    height: 2px;
    background-color: blue;
    z-index: 10;
    pointer-events: none;

    &.drop-indicator-before {
        top: -2px;
    }

    &.drop-indicator-after {
        bottom: -2px;
    }

    &.drop-indicator-child {
        height: auto;
        top: 0;
        bottom: 0;
        background-color: rgba(blue, 0.2);
        border: 1px dashed blue;
        border-radius: 4px;
    }
}

.drag-container.drag-over {
    background-color: rgba(25, 118, 210, 0.1);
}

/* #3271: fila de la lista plana: líneas guía por nivel (azul en el camino, #2764) y sin margen que
   altere el alto que mide la lista virtual. */
.mapared-fila.q-tree {
    display: flow-root;
}
/* Bootstrap (.row) pone flex-wrap y ancho 100 % a los hijos: sin esto la flecha ocupa un renglón propio.
   La fila conserva su ancho y lo que no cabe se desplaza en horizontal. */
.mapared-fila .q-tree__node-header {
    flex-wrap: nowrap;
}
.mapared-fila .q-tree__node-header > * {
    width: auto;
    max-width: none;
    margin-top: 0;
    padding-left: 0;
    padding-right: 0;
}
.mapared-fila .q-tree__node-header > .q-tree__node-header-content {
    flex: 1 1 auto;
    min-width: 0;
    flex-wrap: nowrap;
    overflow: hidden;
}
.mapared-fila .node-wrapper {
    flex: 1 1 auto;
    min-width: 0;
    flex-wrap: nowrap;
    width: auto;
}
/* #4273: casilla, ícono, menú ⋮ y botones no se encogen; solo el nombre cede y termina en «…». */
.mapared-fila .q-item__section--side,
.mapared-fila .q-item__section--avatar {
    flex: 0 0 auto;
}
.mapared-guia {
    position: absolute;
    top: 0;
    bottom: 0;
    border-left: 1px solid currentColor;
}
.mapared-guia--camino {
    border-left: 2px solid #1e88e5;
}
.mapared-fila--hija.q-tree > .q-tree__node--child > .q-tree__node-header {
    padding-left: 2px;
}
/* #2764: camino resaltado hasta el elemento. */
.mapared-camino-ancestro {
    font-weight: 600;
}
.mapared-camino-destino {
    background: #e3f2fd;
}
.mapared-camino-animado.mapared-camino-ancestro {
    background-image: repeating-linear-gradient(90deg, #1e88e5 0 6px, transparent 6px 12px);
    background-size: 100% 2px;
    background-repeat: no-repeat;
    background-position: 0 100%;
    animation: mapared-hormigas 0.6s linear infinite;
}
@keyframes mapared-hormigas {
    to { background-position: 12px 100%; }
}
@media (prefers-reduced-motion: reduce) {
    .mapared-camino-animado.mapared-camino-ancestro { animation: none; background-image: none; }
}
.mapared-migaja {
    position: sticky;
    top: 0;
    z-index: 2;
    padding: 4px 12px;
    font-size: 12px;
    background: #e3f2fd;
    border-bottom: 1px solid #90caf9;
    overflow-wrap: anywhere;
}
.mapared-migaja--oscuro { background: #0d2740; border-color: #1e88e5; color: #e3f2fd; }
.mapared-migaja__sep { margin: 0 4px; opacity: 0.6; }
.mapared-migaja__tramo { color: #1e88e5; text-decoration: underline; }
.mapared-migaja__actual { font-weight: 700; }
.highlighted-node {
    background-color: rgba(0, 150, 255, 0.2);
    box-shadow: 0 0 0 2px rgba(0, 150, 255, 0.5);
    transition: all 0.5s ease;
}
</style>
