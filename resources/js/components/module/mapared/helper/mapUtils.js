import { borrarSiConfirma, opcionesConfirmarBorrado } from "./confirmarBorradoRuta.js";
import { dashDeElemento } from "./guardarRuta";
import { nombreFijo } from "./etiquetasMapa";
import { htmlIconoCaja } from "./iconoCaja";
import { iconoDeModelo } from "./modeloCaja";
import { estadoHaloCaja, getHaloSoloAlertas } from "./haloPotencia";
import { resolverColor } from "../../../../helpers/coloresFibra";
import { crearReserva } from "./reservaCapas";
import { ref, reactive, nextTick } from "vue";
import L from "leaflet";
import "leaflet.awesome-markers/dist/leaflet.awesome-markers.css";
import "leaflet.awesome-markers/dist/leaflet.awesome-markers";

import "leaflet-notifications/css/leaflet-notifications.css";
import "leaflet-notifications/js/leaflet-notifications.js";

import * as turf from "@turf/turf";
import {
    addClientToServiceBox,
    destroyObject,
    updateCoordinates,
} from "./request";
import Swal from "sweetalert2";
import { message } from "../../../../helpers/toastMsg";

import Permission from "../../../../helpers/Permission";

import { isFullScreen } from "../../../../composables/useFullScreen";
import {
    allNodes,
    currentNode,
    getNodeByKey,
    nodeMap,
    asegurarGeometrias,
    tickedNodes,
} from "../../../../composables/useNodeMap";
import { eq, isEqual } from "lodash";
import { hideLoading, showLoading } from "../../../../helpers/loading";
import { estiloMarcadorCaja } from "./cajaServicio";
import { updateMarkersDistanceFromRoute } from "./layers-request";
import { openElementSidePanel } from "../../../../composables/useElementSidePanel";
import { enlaceNodo } from "./enlaceNodo";
import { copiarEnlaceNodo } from "./copiarEnlaceNodo";

const permissions = reactive({
    data: new Permission({}),
});

import { dialogs, currentObject } from "./estadoMapaRed";
import { puntoDe, dibujable } from "./geometriaNodo";
import { copiaParaDeshacer, avisarBorradoConDeshacer } from "./deshacerBorrado";
export { dialogs, currentObject };
export const currentMarker = ref(null);

// MR flujo animado (item roadmap #9990733): config del piloto, fijada por LeafletMapRed.vue
// en onMounted() a partir de sus props (config('mapared.*') vía Blade). La declaración real
// de `flujoAnimadoConfig`/`setFlujoAnimadoConfig` vive más abajo (Fase 1b, #9990753; Fase 2a,
// #9990754), junto a `resolveFlujoAnimadoClasses`/`createLayerFromObject`/`updateLayerFromObject`,
// que son quienes la consumen — un bloque duplicado aquí (Fase 1a, #9990752) rompía el build
// (identificador redeclarado) sin que el merge lo marcara como conflicto (inserciones en líneas
// distintas).

let layerEditing = null;
export const hasLayerEdit = ref(false);
export const showDialogConfirm = ref(false);

export const drawnItems = L.markerClusterGroup({
    spiderfyOnMaxZoom: true,
    showCoverageOnHover: false,
    zoomToBoundsOnClick: true,
    maxClusterRadius: 80,
    disableClusteringAtZoom: 17,
});

// #2048: lo oculto sale de `drawnItems`; para recorrer lo dibujado se usa `capasDibujadas`, no el grupo.
export const reserva = crearReserva(drawnItems);
export const capasDibujadas = { eachLayer: (fn) => reserva.todas().forEach(fn) };

export const drawClientsServiceBox = new L.FeatureGroup();
export const layerClientServiceBox = ref(null);

export const errorValidation = () => {
    message("rectifique los errores", "error");
};

export const reloadProjects = ref(false);
export const removedObject = ref(null);

export const awesomeColors = [
    { name: "red", hex: "#d93b3b", rgb: "rgb(217, 59, 59)" },
    { name: "darkred", hex: "#b52b2b", rgb: "rgb(181, 43, 43)" },
    { name: "orange", hex: "#f0ad4e", rgb: "rgb(240, 173, 78)" },
    { name: "green", hex: "#5cb85c", rgb: "rgb(92, 184, 92)" },
    { name: "darkgreen", hex: "#3d8b3d", rgb: "rgb(61, 139, 61)" },
    { name: "blue", hex: "#5bc0de", rgb: "rgb(91, 192, 222)" },
    { name: "purple", hex: "#9467bd", rgb: "rgb(148, 103, 189)" },
    { name: "darkpurple", hex: "#7a4e9e", rgb: "rgb(122, 78, 158)" },
    { name: "pink", hex: "#d633c0", rgb: "rgb(214, 51, 192)" },
    { name: "cadetblue", hex: "#5f9ea0", rgb: "rgb(95, 158, 160)" },
    { name: "white", hex: "#ffffff", rgb: "rgb(255, 255, 255)" },
    { name: "gray", hex: "#808080", rgb: "rgb(128, 128, 128)" },
    { name: "lightgray", hex: "#c0c0c0", rgb: "rgb(192, 192, 192)" },
    { name: "black", hex: "#000000", rgb: "rgb(0, 0, 0)" },
];

export { colors } from "../../../../helpers/coloresFibra";

export const menuOptions = [
    {
        text: "Carpeta",
        icon: "mdi-folder",
        element: null,
        dialog: "folder",
        route: "projects",
        label: "name",
    },
    {
        text: "Región",
        icon: "mdi-vector-polygon",
        element: "leaflet-draw-draw-polygon",
        dialog: "region",
        route: "regions",
        label: "name",
    },
    {
        text: "Ruta",
        icon: "mdi-chart-timeline-variant",
        element: "leaflet-draw-draw-polyline",
        dialog: "route",
        route: "routes",
        label: "name",
    },
    {
        text: "Site",
        icon: "mdi-warehouse",
        element: "leaflet-draw-draw-marker",
        dialog: "site",
        route: "sites",
        label: "name",
    },
    {
        text: "Caja de empalme",
        icon: "mdi-package-variant-closed",
        element: "leaflet-draw-draw-marker",
        dialog: "junction_box",
        route: "junctionboxs",
        label: "name",
    },
    {
        text: "Caja de servicio",
        icon: "mdi-package",
        element: "leaflet-draw-draw-marker",
        dialog: "service_box",
        route: "serviceboxs",
        label: "name",
    },
    {
        text: "Pack",
        icon: "mdi-nas",
        element: "leaflet-draw-draw-marker",
        dialog: "pack",
        route: "packs",
        label: "name",
    },
    {
        text: "Armario",
        icon: "mdi-cupboard-outline",
        element: "leaflet-draw-draw-marker",
        dialog: "cupboard",
        route: "cupboards",
        label: "name",
    },
    {
        text: "Fuente",
        icon: "mdi-flash-outline",
        element: "leaflet-draw-draw-marker",
        dialog: "source",
        route: "sources",
        label: "name",
    },
    {
        text: "Poste",
        icon: "mdi-currency-mnt",
        element: "leaflet-draw-draw-marker",
        dialog: "pole",
        route: "poles",
        label: "name",
    },
    {
        text: "Cliente",
        icon: "mdi-account",
        element: "leaflet-draw-draw-marker",
        dialog: "client",
        route: "clients",
        label: "name",
    },
    {
        text: "Edificio",
        icon: "mdi-office-building",
        element: "leaflet-draw-draw-marker",
        dialog: "building",
        route: "buildings",
        label: "name",
    },
    {
        text: "Nota",
        icon: "mdi-message-bulleted",
        element: "leaflet-draw-draw-marker",
        dialog: "note",
        route: "notes",
        label: "name",
    },
    {
        text: "Elementos en serie",
        icon: "mdi-plus-box-multiple",
        element: "leaflet-draw-draw-marker",
        dialog: "elements_in_serie",
        route: "notes",
        label: "name",
    },
];

export const titleLayers = {
    service_box: "Caja de servicio",
    route: "Ruta",
    junction_box: "Caja de empalme",
    pack: "Pack",
    cupboard: "Armario",
    source: "Fuente",
    pole: "Poste",
    client: "Cliente",
    building: "Edificio",
    note: "Nota",
    region: "Región",
    site: "Site",
    kmz: "KMZ",
};

export const objectProperties = {
    name: "Nombre",
    height: "Altura (m)",
    has_transformer: "Transformador",
    transformer_kva: "Capacidad (kVA)",
    owner: "Propietario",
    description: "Descripción",
    group: "Grupo",
    ownid: "ID propio",
    grantid: "ID de concesión",
    monthly_rent: "Alquiler mensual",
    ipv4: "IPv4",
    ipv6: "IPv6",
    mac: "Dirección física",
    fibers_amount: "Cantidad de fibras",
    distance: "Distancia (m)",
};

export const excludesProperties = [
    "id",
    "key",
    "coords",
    "description",
    "weight",
    "client_id",
    "level",
    "text_node",
    "classification",
    "parent_id",
    "is_layer",
    "icon",
    "icon_color",
    "dialog",
    "data",
    "properties",
    "type",
    "color",
    "layers",
    "children",
    "parent_key",
];

let clientToBoxService = null;

const getDefaulColor = () => {
    return { name: "blue", hex: "#5bc0de", rgb: "rgb(91, 192, 222)" };
};

// #2381: un hex fuera de la paleta de marcadores ya no cae al azul: se usa el color más cercano.
const getColorByHex = (hex) => {
    const h = String(hex ?? "").toLowerCase();
    const exacto = awesomeColors.find((c) => c.hex === h);
    if (exacto) return exacto;
    const m = /^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/.exec(h);
    if (!m) return getDefaulColor();
    const [r, g, b] = [1, 2, 3].map((i) => parseInt(m[i], 16));
    let mejor = null;
    let dist = Infinity;
    for (const c of awesomeColors) {
        const [cr, cg, cb] = [1, 3, 5].map((i) => parseInt(c.hex.slice(i, i + 2), 16));
        const d = (r - cr) ** 2 + (g - cg) ** 2 + (b - cb) ** 2;
        if (d < dist) { dist = d; mejor = c; }
    }
    return mejor ?? getDefaulColor();
};

export const addAllPermissions = (perms) => {
    permissions.data = perms;
};

export const getLayerByKeyProperty = (key) => {
    let layer = null;
    capasDibujadas.eachLayer((l) => {
        if (l.properties?.key === key) {
            layer = l;
        }
    });
    return layer;
};

// Fase 1b del flujo animado (item #9990753). Fase 1a (#9990752) llama a
// setFlujoAnimadoConfig() desde LeafletMapRed.vue con el feature flag + el id del
// route piloto (o null = "el primero que aparezca"). Fase 2a (#9990754) generaliza el
// piloto único a una LISTA de rutas (Map keyed por route id), cada una con su propio
// estado/tipo — si esa lista viene vacía, se cae al comportamiento de Fase 1 (un solo
// pilotRouteId con las clases fijas de abajo) para no romper ambientes sin actualizar.
const FLUJO_ANIMADO_DEFAULT_CLASSES = ["enlace-fibra", "troncal", "est-ok"];
const FLUJO_ANIMADO_ESTADOS_VALIDOS = ["est-ok", "est-degradado", "est-critico", "est-caido"];
const FLUJO_ANIMADO_TIPOS_VALIDOS = ["troncal", "derivacion"];
// Universo completo de clases que la animación puede llegar a poner, para poder
// limpiarlas todas antes de reaplicar (una ruta puede cambiar de estado/tipo entre updates).
const FLUJO_ANIMADO_ALL_CLASSES = [
    "enlace-fibra",
    ...FLUJO_ANIMADO_TIPOS_VALIDOS,
    ...FLUJO_ANIMADO_ESTADOS_VALIDOS,
];

const flujoAnimadoConfig = reactive({
    enabled: false,
    pilotRouteId: null,
    // Map<String(route_id), {estado, tipo}> | null. null = sin lista → fallback Fase 1.
    pilots: null,
});

let flujoAnimadoResolvedPilotId = null;

export const setFlujoAnimadoConfig = ({ enabled = false, pilotRouteId = null, pilots = [] } = {}) => {
    flujoAnimadoConfig.enabled = !!enabled;
    flujoAnimadoConfig.pilotRouteId = pilotRouteId ?? null;
    flujoAnimadoResolvedPilotId = null;
    const lista = Array.isArray(pilots)
        ? pilots.filter((p) => p && p.route_id != null)
        : [];
    flujoAnimadoConfig.pilots = lista.length
        ? new Map(
              lista.map((p) => [
                  String(p.route_id),
                  {
                      estado: FLUJO_ANIMADO_ESTADOS_VALIDOS.includes(p.estado) ? p.estado : "est-ok",
                      tipo: FLUJO_ANIMADO_TIPOS_VALIDOS.includes(p.tipo) ? p.tipo : "troncal",
                  },
              ])
          )
        : null;
};

// Devuelve el arreglo de clases CSS del "enlace vivo" para esta route, o null si no aplica.
const resolveFlujoAnimadoClasses = (obj) => {
    if (!flujoAnimadoConfig.enabled || obj?.dialog !== "route") {
        return null;
    }
    if (flujoAnimadoConfig.pilots) {
        const pilot = flujoAnimadoConfig.pilots.get(String(obj.id));
        return pilot ? ["enlace-fibra", pilot.tipo, pilot.estado] : null;
    }
    // Fallback Fase 1: un solo piloto con las clases fijas de siempre.
    if (flujoAnimadoConfig.pilotRouteId != null) {
        return obj.id === flujoAnimadoConfig.pilotRouteId ? FLUJO_ANIMADO_DEFAULT_CLASSES : null;
    }
    if (flujoAnimadoResolvedPilotId == null) {
        if (!Array.isArray(obj.coords) || obj.coords.length < 2) {
            return null;
        }
        flujoAnimadoResolvedPilotId = obj.id;
    }
    return obj.id === flujoAnimadoResolvedPilotId ? FLUJO_ANIMADO_DEFAULT_CLASSES : null;
};

// El renderer SVG de Leaflet solo lee `options.className` al crear el <path> (_initPath).
// Un setStyle() posterior NO lo reaplica, así que en la actualización de un layer que ya
// vive en el mapa hay que tocar el classList del <path> directo.
const applyFlujoAnimadoPilotClass = (layer, obj) => {
    const classes = resolveFlujoAnimadoClasses(obj);
    layer.options.className = classes ? classes.join(" ") : undefined;
    if (layer._path) {
        layer._path.classList.remove(...FLUJO_ANIMADO_ALL_CLASSES);
        if (classes) {
            layer._path.classList.add(...classes);
        }
    }
    return !!classes;
};

export const createLayerFromObject = (obj, searched = false) => {
    let layer = null;
    let { type, coords } = obj;
    if (!dibujable(obj)) return null;
    if (type === "marker") {
        layer = L.marker(coords);
    } else if (type === "polyline") {
        const flujoClasses = resolveFlujoAnimadoClasses(obj);
        layer = L.polyline(coords, flujoClasses ? { className: flujoClasses.join(" ") } : {});
    } else if (type === "polygon") {
        layer = L.polygon(coords);
    }

    updateLayerFromObject(layer, obj, searched);

    layer.on("click", async function (e) {
        const layer = e.target;
        currentMarker.value = layer.properties;
        if (
            layer.properties.type === "marker" &&
            layer.properties.id != null &&
            layer.properties.classification != null &&
            layer.properties.classification !== "kmz"
        ) {
            openElementSidePanel(layer.properties);
        }
        if (obj.dialog === "service_box" && clientToBoxService) {
            const data = await addClientToServiceBox(
                clientToBoxService.properties.id,
                layer.properties.id
            );
            if (data) {
                clientToBoxService.properties.line = data;
                layer.properties.line = data;
                resetLayer(clientToBoxService);
                const line = L.polyline(
                    [[data.client_coords, data.box_coords]],
                    {
                        weight: 2,
                        color: "black",
                    }
                );
                line.properties = data;
                line.addTo(drawClientsServiceBox);
            }
        }
    });

    layer.on("dragend", function (event) {
        saveCoordinates(layer);
    });

    return layer;
};

// #2657: «Eliminar» del clic derecho y del globo del trazo — mismo endpoint (destroyObject) y permiso
// maps_<tipo>_remove que antes; si el tipo lo admite, ofrece «Deshacer» durante unos segundos.
export const puedeBorrarCapa = (obj) =>
    !!obj && obj.dialog !== "client" && obj.classification !== "kmz" &&
    permissions.data.canView(permisoDialog(obj.dialog, "remove"));

export const confirmarYBorrarCapa = (layer) => {
    const obj = layer?.properties;
    if (!puedeBorrarCapa(obj)) {
        message("No tienes permiso para eliminar este elemento", "warning");
        return;
    }
    const titulo = titleLayers[obj.dialog] ?? "elemento";
    borrarSiConfirma(Swal, opcionesConfirmarBorrado(obj, titulo, isFullScreen.value ? "#map" : "body"), async () => {
        const copia = copiaParaDeshacer(obj);
        const data = await destroyObject(obj);
        if (data) {
            removedObject.value = data;
            layer.closePopup?.();
            if (drawnItems.hasLayer(layer)) {
                drawnItems.removeLayer(layer);
            }
            avisarBorradoConDeshacer(copia, `${titulo} eliminado(a) correctamente`);
        } else {
            message(`Error al tratar de eliminar este(a) ${titulo}`, "error");
        }
    });
};

// #2657: botón «Eliminar» del globo (el contenido es HTML, así que se escucha una sola vez en el documento).
if (typeof document !== "undefined" && !window.__mapaRedPopupBorrar) {
    window.__mapaRedPopupBorrar = true;
    document.addEventListener("click", (e) => {
        const btn = e.target?.closest?.(".mapared-popup-borrar");
        if (!btn) return;
        e.preventDefault();
        const layer = getLayerByKeyProperty(btn.dataset.key);
        if (layer) confirmarYBorrarCapa(layer);
    });
}

// #2710: el ducto/túnel no tiene permisos propios en BD; se gobierna con los de ruta (igual que en el backend).
export const permisoDialog = (dialog, accion) =>
    `maps_${dialog === "ducto_tunel" ? "route" : dialog}_${accion}`;

// #2712: «Mover trazo» — arrastra toda la polilínea como bloque (delta de lat/lng) y se guarda
// con el mismo Guardar/Cancelar de «Cambiar ubicación».
const iniciarMoverTrazo = (layer) => {
    if (layerEditing) {
        resetCoordinates(layerEditing);
    }
    const map = layer._map;
    if (!map) return;
    layerEditing = layer;
    hasLayerEdit.value = true;
    const original = JSON.parse(JSON.stringify(layer.getLatLngs()));
    layer.properties.coords = layer.properties.coords ?? original;
    const mover = (delta) => {
        const desplazar = (ll) =>
            Array.isArray(ll)
                ? ll.map(desplazar)
                : L.latLng(ll.lat + delta.lat, ll.lng + delta.lng);
        layer.setLatLngs(desplazar(original.map((p) => (Array.isArray(p) ? p : L.latLng(p.lat, p.lng)))));
    };
    let inicio = null;
    const down = (e) => {
        inicio = e.latlng;
        map.dragging.disable();
        map.on("mousemove", move);
        map.once("mouseup", up);
    };
    const move = (e) => {
        if (inicio) mover({ lat: e.latlng.lat - inicio.lat, lng: e.latlng.lng - inicio.lng });
    };
    const up = () => {
        map.off("mousemove", move);
        map.dragging.enable();
        inicio = null;
    };
    layer.on("mousedown", down);
    const terminar = () => {
        layer.off("mousedown", down);
        map.off("mousemove", move);
        map.dragging.enable();
    };
    layer.bindContextMenu({
        contextmenu: true,
        contextmenuInheritItems: false,
        contextmenuItems: [
            {
                text: "Guardar",
                iconCls: `mdi mdi-content-save-outline`,
                callback: async function () {
                    terminar();
                    await saveCoordinates(layer);
                },
            },
            {
                text: "Cancelar",
                iconCls: `mdi mdi-cancel`,
                callback: function () {
                    terminar();
                    resetCoordinates(layer);
                },
            },
        ],
    });
    message("Arrastra el trazo para moverlo; clic derecho para Guardar o Cancelar", "info");
};

export const setContextMenu = (layer, obj) => {
    let content = [];

    if (obj.classification === "kmz") {
        return;
    }

    if (
        permissions.data.canView(permisoDialog(obj.dialog, "edit")) &&
        obj.dialog !== "client"
    ) {
        content.push(
            {
                text: "Cambiar ubicación",
                iconCls: `mdi mdi-map`,
                callback: function () {
                    if (layerEditing) {
                        if (layerEditing instanceof L.Polyline) {
                            layerEditing.setLatLngs(
                                layerEditing.properties.coords
                            );
                        } else {
                            layerEditing.setLatLng(
                                layerEditing.properties.coords
                            );
                        }
                        setContextMenu(layerEditing, layerEditing.properties);
                        layerEditing.disableEdit();
                    }
                    showRoutesLayer(layer.properties);
                    layer.enableEdit();
                    layerEditing = layer;
                    hasLayerEdit.value = true;
                    layer.bindContextMenu({
                        contextmenu: true,
                        contextmenuInheritItems: false,
                        contextmenuItems: [
                            {
                                text: "Guardar",
                                iconCls: `mdi mdi-content-save-outline`,
                                callback: function () {
                                    saveCoordinates(layer);
                                },
                            },
                            {
                                text: "Cancelar",
                                iconCls: `mdi mdi-cancel`,
                                callback: function () {
                                    resetCoordinates(layer);
                                },
                            },
                        ],
                    });
                },
            },
            ...(obj.dialog === "ducto_tunel"
                ? [
                      {
                          text: "Mover trazo",
                          iconCls: `mdi mdi-cursor-move`,
                          callback: function () {
                              iniciarMoverTrazo(layer);
                          },
                      },
                  ]
                : []),
            {
                text: "Editar datos",
                iconCls: `mdi mdi-pencil-outline`,
                callback: function () {
                    currentObject.value = obj;
                    // #2704: los tipos con pantalla nueva abren «Configurar» (igual que el doble clic), no el diálogo viejo.
                    const nueva = ["site", "cupboard", "service_box", "junction_box"].includes(obj.dialog);
                    dialogs.value[nueva ? `${obj.dialog}_config` : obj.dialog] = true;
                },
            }
        );
        if (obj.dialog === "route") {
            content.push({
                text: "Recalcular distancia de marcadores",
                iconCls: `mdi mdi-pencil-ruler`,
                callback: async function () {
                    await asegurarGeometrias();
                    const nodes = allNodes.value.filter(
                        (n) => n.is_layer && n.layers?.includes(obj.id)
                    );
                    let distances = [];
                    for (let i = 0; i < nodes.length; i++) {
                        let dist = await getMarkerDistanceInRoute(
                            nodes[i],
                            obj
                        );
                        if (dist) {
                            distances.push(dist);
                        }
                    }
                    if (distances.length > 0) {
                        showLoading();
                        const result = await updateMarkersDistanceFromRoute(
                            obj.id,
                            distances
                        );
                        hideLoading();
                        if (result) {
                            distances.forEach(async (d) => {
                                let key = `layer-${d.marker}`;
                                if (!tickedNodes.value.includes(key)) {
                                    tickedNodes.value.push(key);
                                }
                            });
                            message("Distancias recalculadas correctamente");
                        } else {
                            message(
                                "Error al recalcular las distancias; consulte al administrador",
                                "error"
                            );
                        }
                    } else {
                        message(
                            "No se encontraron marcadores asociados a esta ruta",
                            "info"
                        );
                    }
                },
            });
        }
    }
    if (obj.dialog === "route" && permissions.data.canView("maps_junction_box_edit")) {
        // #2781: la raqueta nace en el punto del clic derecho.
        content.push({
            text: "Agregar raqueta",
            iconCls: `mdi mdi-lasso`,
            callback: function (e) {
                window.dispatchEvent(new CustomEvent("mapared:agregar-raqueta", { detail: { layerId: obj.id, latlng: e?.latlng } }));
            },
        });
    }
    if (
        ["service_box", "site", "cupboard", "junction_box"].includes(obj.dialog)
    ) {
        content.push({
            text: "Configurar",
            iconCls: `mdi mdi-cogs`,
            callback: function () {
                currentObject.value = obj;
                dialogs.value[`${obj.dialog}_config`] = true;
            },
        });
        if (["service_box", "junction_box"].includes(obj.dialog)) {
            // #1697: ventana «Configurar caja de <tipo>» (convive con la configuración actual).
            content.push({
                text: "Caja de servicio (nueva vista)",
                iconCls: `mdi mdi-package-variant`,
                callback: function () {
                    window.dispatchEvent(
                        new CustomEvent("mapared:caja-servicio", { detail: { layerId: obj.id } })
                    );
                },
            });
        }
    } else if (obj.dialog === "client") {
        content.push({
            text: "Ir al cliente",
            iconCls: `mdi mdi-reply-outline`,
            callback: function () {
                window.open(
                    `/cliente/editar/${obj.properties.client_id}`,
                    "_blank"
                );
            },
        });
    }
    // #2147: sin permiso propio, quien ve el elemento puede copiar su enlace.
    if (obj.dialog !== "client" && enlaceNodo(location.origin, obj)) {
        content.push({
            text: "Copiar enlace",
            iconCls: `mdi mdi-link-variant`,
            callback: function () {
                copiarEnlaceNodo(obj);
            },
        });
    }
    if (
        permissions.data.canView(permisoDialog(obj.dialog, "remove")) &&
        obj.dialog !== "client"
    ) {
        content.push({
            text: "Eliminar",
            iconCls: `mdi mdi-delete-outline`,
            callback: function () {
                confirmarYBorrarCapa(layer);
            },
        });
    }
    layer.bindContextMenu({
        contextmenu: true,
        contextmenuInheritItems: false,
        contextmenuItems: content,
    });
};

export const updateLayerFromObject = (layer, obj, searched = false) => {
    layer.properties = obj;
    const { color, icon_color, icon, type } = obj;
    if (type === "marker") {
        // #1697: estilo por tipo de caja (solo si ya tiene `data.tipo_caja`).
        const estiloCaja = ["service_box", "junction_box"].includes(obj.dialog)
            ? estiloMarcadorCaja(obj.data?.tipo_caja)
            : null;
        const markerColor = estiloCaja ? { name: estiloCaja.color } : getColorByHex(color);
        layer.setIcon(
            searched
                ? L.icon({
                      iconUrl: "/images/pin.png",
                      iconSize: [38, 38],
                      iconAnchor: [10, 45],
                      className: "z-index-marker",
                  })
                : ["service_box", "junction_box"].includes(obj.dialog)
                ? L.divIcon({
                      className: "icono-caja-mapa",
                      html: htmlIconoCaja(obj, { iconoModelo: iconoDeModelo(obj.modelo_caja_id), ruta: obj.data?.ruta_fibra ?? null, potencia: obj.data?.potencia_caja ?? (estadoHaloCaja(obj.id) ? { estado: estadoHaloCaja(obj.id) } : null), soloAlertas: getHaloSoloAlertas(), resolverColor }),
                      iconSize: [30, 46],
                      iconAnchor: [15, 39],
                      popupAnchor: [0, -36],
                  })
                : L.AwesomeMarkers.icon({
                      icon: estiloCaja ? estiloCaja.icono : icon,
                      markerColor: markerColor.name,
                      iconColor: icon_color ?? "#FFFFFF",
                      prefix: "mdi",
                  })
        );
    } else if (type === "polyline" || type === "polygon") {
        if (searched) {
            layer.setStyle({
                color: "red",
                weight: 5,
                opacity: 0.7,
                dashArray: "5, 5",
                lineJoin: "round",
            });
        } else {
            layer.setStyle({
                color: color,
                // #3090: planeado punteado, construido sólido (el color por fibra no cambia).
                dashArray: type === "polyline" ? dashDeElemento(obj) : null,
            });
            if (type === "polyline") {
                applyFlujoAnimadoPilotClass(layer, obj);
            }
        }
    }
    if (isTooltipOpen(layer)) {
        openTooltips(layer);
    }
    let popup = layer.getPopup();
    if (popup) {
        popup.setContent(getContentPopupFromObject(obj));
    } else {
        layer.bindPopup(getContentPopupFromObject(obj));
    }
    if (!layerEditing || layerEditing.id !== layer.id) {
        setContextMenu(layer, obj);
    }
    layer.bindTooltip(obj.text_node);
};

export const getLayerType = (layer) => {
    if (layer instanceof L.Polygon) return "polygon";
    if (layer instanceof L.Polyline) return "polyline";
    if (layer instanceof L.Marker) return "marker";
    if (layer instanceof L.Circle) return "circle";
    if (layer instanceof L.Rectangle) return "rectangle";
    if (layer instanceof L.CircleMarker) return "circlemarker";
    return "unknown";
};

export const openTooltipsFromGoup = (group, open = true) => {
    group.eachLayer((layer) => {
        openTooltips(layer, open);
    });
};

export const openTooltips = (layer, open = true) => {
    if (open) {
        const { text_node, type, dialog } = layer.properties;
        const fijo = nombreFijo(dialog);
        layer.bindTooltip(text_node, {
            permanent: fijo,
            direction: fijo ? "top" : "auto",
            offset: [0, type === "marker" ? -30 : 0],
        });
    } else {
        layer.closeTooltip();
    }
};

export const isTooltipOpen = (layer) => {
    return !!layer.getTooltip()?.isOpen();
};

// #2662: el ducto/túnel (alta rápida, data={name,description,subtipo}) tiene su propio globo
// con rótulos fijos; antes «subtipo» no tenía rótulo y salía «undefined: tunel».
const SUBTIPOS_DUCTO_TUNEL = { ducto: "Ducto", tunel: "Túnel" };

const escaparHtml = (v) =>
    String(v).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);

const longitudDesdeCoords = (coords) => {
    const puntos = (Array.isArray(coords) ? coords : [])
        .map((p) => (Array.isArray(p) ? [Number(p[1]), Number(p[0])] : [Number(p?.lng), Number(p?.lat)]))
        .filter(([lng, lat]) => Number.isFinite(lng) && Number.isFinite(lat));
    if (puntos.length < 2) return null;
    return getDistance(turf.lineString(puntos));
};

const contenidoPopupDuctoTunel = (object) => {
    const p = object.properties ?? {};
    const filas = [
        ["Nombre", p.name ?? object.text],
        ["Tipo", SUBTIPOS_DUCTO_TUNEL[p.subtipo] ?? p.subtipo],
        ["Descripción", p.description],
    ];
    const metros = p.distance ?? longitudDesdeCoords(p.coords ?? object.coords);
    if (metros !== null && metros !== undefined && metros !== "") {
        filas.push(["Longitud", `${Number(metros).toLocaleString("es-MX", { maximumFractionDigits: 2 })} m`]);
    }
    let html = `<h5>${escaparHtml(object.text ?? p.name ?? "")}</h5><hr style="height: 2px; margin: 5px 0px;">`;
    filas.forEach(([rotulo, valor]) => {
        if (valor === null || valor === undefined || valor === "") return;
        html = `${html} <b class="q-py-xs">${rotulo}: </b>${escaparHtml(valor)} <br/>`;
    });
    return html;
};

const POSTE_SIEMPRE = ["height", "has_transformer", "owner"];

const esVerdadero = (v) => v === true || v === 1 || v === "1" || v === "true";

// #2693: valor legible para el globo (Sí/No, dinero y números con formato mexicano).
const formatearPropiedad = (key, valor) => {
    if (key === "has_transformer") return esVerdadero(valor) ? "Sí" : "No";
    if (valor === null || valor === undefined || valor === "") return "...";
    if (key === "monthly_rent" && !isNaN(Number(valor))) {
        return Number(valor).toLocaleString("es-MX", { style: "currency", currency: "MXN" });
    }
    if (["height", "transformer_kva"].includes(key) && !isNaN(Number(valor))) {
        return Number(valor).toLocaleString("es-MX", { maximumFractionDigits: 2 });
    }
    return escaparHtml(valor);
};

export const getContentPopupFromObject = (object) => {
    if (object?.dialog === "ducto_tunel") {
        return contenidoPopupDuctoTunel(object);
    }
    let html = `<h5>${object.text}</h5><hr style="height: 2px; margin: 5px 0px;">`;
    const properties = object.properties ?? {};
    // #2693: se recorre el catálogo (orden fijo: Nombre, Altura, Transformador, Propietario…);
    // una clave sin rótulo se omite (#2662: antes salía «undefined: valor»).
    // #2744: en el poste, Propietario, Altura y Transformador salen siempre (vacío → «...», sin
    // transformador → «No»), aunque el poste solo tenga `name` capturado.
    const siempre = object?.dialog === "pole" ? POSTE_SIEMPRE : [];
    for (const key in objectProperties) {
        if (excludesProperties.includes(key)) continue;
        if (!(key in properties) && !siempre.includes(key)) continue;
        if (key === "transformer_kva" && !esVerdadero(properties.has_transformer)) continue;
        html = `${html} <b class="q-py-xs">${objectProperties[key]}: </b>${formatearPropiedad(
            key,
            properties[key]
        )} <br/>`;
    }
    // #2657: borrar desde el globo, solo si el usuario tiene el permiso de borrar ese tipo.
    if (object.key && puedeBorrarCapa(object)) {
        // #4144: en la ruta «Eliminar» es acción secundaria: contorno rojo suave, pequeño, plano.
        const estiloBorrar =
            object.dialog === "route"
                ? "background:transparent;color:#e57373;border:1px solid #e57373;border-radius:4px;padding:1px 8px;font-size:12px;cursor:pointer"
                : "background:#1E88E5;color:#fff;border:0;border-radius:4px;padding:3px 10px;cursor:pointer";
        html = `${html}<div style="margin-top:6px;text-align:right"><button type="button" class="mapared-popup-borrar"
            data-key="${object.key}" title="Eliminar este elemento" style="${estiloBorrar}">
            Eliminar</button></div>`;
    }
    return html;
};

export const getLayersInPolygon = async (polygon) => {
    let layersInside = [];
    var polyTurf = polygon.toGeoJSON();
    const type = getLayerType(polygon);
    await asegurarGeometrias();
    for (let key in nodeMap.value) {
        const layer = nodeMap.value[key];
        if (layer.is_layer && dibujable(layer)) {
            const inside = await layerInsideInPolygon(
                layer,
                polyTurf,
                type === "circle" ? polygon : null
            );
            if (inside) {
                layersInside.push(layer);
            }
        }
    }
    return layersInside;
};

export const layerInsideInPolygon = (layer, polyTurf, circle = null) => {
    if (layer.type === "marker") {
        const p = puntoDe(layer.coords);
        if (!p) return false;
        const point = turf.point([p[1], p[0]]);
        if (circle) {
            const circlePolygon = turf.circle(
                [circle.getLatLng().lng, circle.getLatLng().lat],
                circle.getRadius(),
                { units: "meters", steps: 64 }
            );
            return turf.booleanContains(circlePolygon, point);
        }
        return turf.booleanPointInPolygon(point, polyTurf);
    } else if (layer.type === "polyline") {
        try {
            if (circle) {
                const circlePolygon = turf.circle(
                    [circle.getLatLng().lng, circle.getLatLng().lat],
                    circle.getRadius(),
                    { units: "meters", steps: 64 }
                );
                const allPointsInside = layer.coords.every((c) => {
                    const point = turf.point([c.lng, c.lat]);
                    return turf.booleanContains(circlePolygon, point);
                });
                return allPointsInside;
            }
            const allPointsInside = layer.coords.every((c) => {
                const point = turf.point([c.lng, c.lat]);
                return turf.booleanPointInPolygon(point, polyTurf);
            });
            return allPointsInside;
        } catch (error) {
            return false;
        }
    }
    return false;
};

export const showRoutesLayer = (obj) => {
    if (obj.layers) {
        const routes = [...new Set(obj.layers)];
        routes.forEach((r) => {
            const key = `layer-${r}`;
            if (!tickedNodes.value.includes(key)) {
                tickedNodes.value.push(key);
            }
        });
    }
};

const getInsidePoint = (pointCoords, polylineCoords) => {
    return polylineCoords.findIndex((c) => isEqual(c, pointCoords));
};

export const getRoutesByLayer = async (layer) => {
    let updatedRoutes = [];
    await asegurarGeometrias();
    if (layer.properties.layers) {
        const markerPosition = layer.getLatLng();
        const markerGeoJSON = turf.point([
            markerPosition.lng,
            markerPosition.lat,
        ]);
        const routes = [...new Set(layer.properties.layers)];
        for (let i = 0; i < routes.length; i++) {
            const key = `layer-${routes[i]}`;
            const line = getNodeByKey(key);
            if (line) {
                const l = getLayerByKeyProperty(key);
                const polylineCoords = l.getLatLngs();
                let newCoordinates = [...polylineCoords];
                let inside = getInsidePoint(
                    layer.properties.coords,
                    line.coords
                );
                if (inside !== -1) {
                    newCoordinates[inside] = markerPosition;
                } else {
                    const polylineGeoJSON = turf.lineString(
                        polylineCoords.map((p) => [p.lng, p.lat])
                    );
                    const nearest = await getNearest(
                        polylineGeoJSON,
                        markerGeoJSON
                    );
                    const { index } = nearest.properties;
                    newCoordinates = [
                        ...polylineCoords.slice(0, index + 1),
                        markerPosition,
                        ...polylineCoords.slice(index + 1),
                    ];
                }

                l.setLatLngs(newCoordinates);

                const coordinates = getGeometryCoords(l);
                const distance = getDistance(l.toGeoJSON());

                Object.assign(line, {
                    coords: coordinates,
                    distance: distance,
                });
                updatedRoutes.push({
                    id: line.id,
                    coords: coordinates,
                    distance,
                });
            }
        }
    }
    return updatedRoutes;
};

const saveCoordinates = async (layer) => {
    let coords = await getGeometryCoords(layer);
    let updatesRoutes = await getRoutesByLayer(layer);
    const data = await updateCoordinates(layer.properties.id, {
        coords: coords,
        distance: getDistance(layer.toGeoJSON()),
        updatesRoutes,
    });
    if (data) {
        currentNode.value = data;
        message(
            `${
                titleLayers[layer.properties.dialog]
            } cambiado(a) de ubicación correctamente`,
            "success"
        );
        layer.disableEdit();
        layerEditing = null;
        hasLayerEdit.value = false;
    } else {
        message(
            `No se ha podido cambiar la ubicación de este(a) ${
                titleLayers[layer.properties.dialog]
            }`,
            "error"
        );
        resetCoordinates(layer);
    }
};

const getGeometryCoords = (geometry) => {
    if (geometry instanceof L.Marker || geometry instanceof L.Circle) {
        const latlng = geometry.getLatLng();
        return { lat: latlng.lat, lng: latlng.lng };
    } else if (
        geometry instanceof L.Polyline ||
        geometry instanceof L.Polygon
    ) {
        let latlngs = geometry.getLatLngs();
        if (Array.isArray(latlngs[0])) {
            latlngs = latlngs[0];
        }
        return latlngs.map((ll) => ({ lat: ll.lat, lng: ll.lng }));
    } else if (
        geometry instanceof L.Rectangle ||
        geometry instanceof L.Polygon
    ) {
        const bounds = geometry.getBounds();
        return [
            { lat: bounds.getNorthEast().lat, lng: bounds.getNorthEast().lng },
            { lat: bounds.getNorthEast().lat, lng: bounds.getSouthWest().lng },
            { lat: bounds.getSouthWest().lat, lng: bounds.getSouthWest().lng },
            { lat: bounds.getSouthWest().lat, lng: bounds.getNorthEast().lng },
        ];
    }
    return null;
};

const resetCoordinates = (layer) => {
    if (layer instanceof L.Polyline) {
        layer.setLatLngs(layer.properties.coords);
    } else {
        layer.setLatLng(layer.properties.coords);
    }
    message(
        `${
            titleLayers[layer.properties.dialog]
        } restaurado(a) a su estado anterior`,
        "success"
    );
    resetLayer(layer);
};

const resetLayer = (layer) => {
    setContextMenu(layer, layer.properties);
    layer.disableEdit();
    layerEditing = null;
    hasLayerEdit.value = false;
    clientToBoxService = null;
};

const getClientBox = (data) => {
    let layer = null;
    drawClientsServiceBox.eachLayer((l) => {
        if (
            l.properties?.client_id === data.client_id &&
            l.properties?.box_id === data.box_id
        ) {
            layer = l;
        }
    });
    return layer;
};

const getDistance = (geoJSON, units = "meters") => {
    return (
        Math.round(
            turf.length(geoJSON, {
                units,
            }) * 100
        ) / 100
    );
};

export const getNearest = async (polylineGeoJSON, markerGeoJSON, units = "meters") => {
    let nearest = await turf.nearestPointOnLine(
        polylineGeoJSON,
        markerGeoJSON,
        {
            units,
        }
    );
    return nearest;
};

export const getNearbyRoutes = async (m) => {
    let routes = [];
    const marker = L.marker(m.coords);
    const markerGeoJSON = marker.toGeoJSON();
    let routesErrors = [];
    await asegurarGeometrias();
    for (const key in nodeMap.value) {
        const object = nodeMap.value[key];
        let { dialog, coords } = object;
        if (dialog === "route" && Array.isArray(coords)) {
            try {
                const polyline = await L.polyline(coords);
                let nearest = await getNearest(
                    polyline.toGeoJSON(),
                    markerGeoJSON
                );
                if (nearest.properties.dist <= 200) {
                    let newCoordinates = [...coords];
                    let inside = getInsidePoint(m.coords, coords);
                    if (inside === -1) {
                        const { index } = nearest.properties;
                        newCoordinates = [
                            ...coords.slice(0, index + 1),
                            m.coords,
                            ...coords.slice(index + 1),
                        ];
                    }
                    polyline.setLatLngs(newCoordinates);
                    let polylineGeoJSON = polyline.toGeoJSON();
                    const distance = await getMarkerDistanceInRoute(m, {
                        coords: newCoordinates,
                    });
                    routes.push({
                        route: nodeMap.value[key],
                        distancePoint: distance?.distance ?? 0,
                        newCoordinates: getGeometryCoords(polyline),
                        newDistance: getDistance(polylineGeoJSON),
                    });
                }
            } catch (error) {
                console.log(`La ruta ${object.text_node} hay que corregirla`);
                continue;
            }
        }
    }
    return routes;
};

// MR-24e Fase 1a (item roadmap #9990557): snap visual del modo "agregar NAP". Versión
// liviana de getNearbyRoutes pensada para llamarse en cada mousemove — mismo filtro
// (nodeMap.value con dialog === "route") pero sin recalcular newCoordinates/distancePoint,
// que ahí es necesario para persistir y aquí sería trabajo desperdiciado en cada movimiento.
export const getNearestRoutePoint = async (latlng) => {
    const markerGeoJSON = L.marker(latlng).toGeoJSON();
    let closest = null;
    await asegurarGeometrias();
    for (const key in nodeMap.value) {
        const object = nodeMap.value[key];
        const { dialog, coords } = object;
        if (dialog === "route" && Array.isArray(coords) && coords.length > 1) {
            try {
                const polyline = L.polyline(coords);
                const nearest = await getNearest(polyline.toGeoJSON(), markerGeoJSON);
                if (!closest || nearest.properties.dist < closest.properties.dist) {
                    closest = nearest;
                }
            } catch (error) {
                continue;
            }
        }
    }
    return closest;
};

// MR-24e Fase 3a (item roadmap #9990581): snap síncrono para el modo "agregar cable/troncal".
// A diferencia de getNearestRoutePoint (que snapea a cualquier punto a lo largo de una ruta),
// aquí SOLO se snapea a extremos: inicio/fin de cables o troncales existentes (dialog === "route",
// usando coords[0] y coords[coords.length-1]) y a nodos/equipo puntuales ya ubicados (cualquier
// otro dialog !== "region" cuyo coords sea {lat,lng}). Nada de vértices intermedios ni mitad de
// segmento. Sin turf/await (L.latLng().distanceTo()) porque se llama en cada mousemove.
export const getNearestCableEndpoint = (latlng) => {
    const origin = L.latLng(latlng);
    let closest = null;
    // Función síncrona (cada mousemove): con el interruptor mapared-zona prendido pide el árbol
    // completo sin esperar; las siguientes llamadas ya lo encuentran.
    asegurarGeometrias();
    for (const key in nodeMap.value) {
        const object = nodeMap.value[key];
        const { dialog, coords } = object;
        if (!coords || dialog === "region") {
            continue;
        }
        if (dialog === "route" && Array.isArray(coords) && coords.length > 1) {
            const endpoints = [coords[0], coords[coords.length - 1]];
            for (const point of endpoints) {
                if (!point) continue;
                const dist = origin.distanceTo(L.latLng(point.lat, point.lng));
                if (!closest || dist < closest.dist) {
                    closest = { lat: point.lat, lng: point.lng, dist, tipo: dialog };
                }
            }
        } else if (
            !Array.isArray(coords) &&
            typeof coords.lat === "number" &&
            typeof coords.lng === "number"
        ) {
            const dist = origin.distanceTo(L.latLng(coords.lat, coords.lng));
            if (!closest || dist < closest.dist) {
                closest = { lat: coords.lat, lng: coords.lng, dist, tipo: dialog };
            }
        }
    }
    return closest;
};

const getMarkerDistanceInRoute = async (marker, route) => {
    const inside = getInsidePoint(marker.coords, route.coords);
    if (inside !== -1) {
        let start = turf.point([route.coords[0].lng, route.coords[0].lat]),
            end = turf.point([marker.coords.lng, marker.coords.lat]),
            polyline = turf.lineString(route.coords.map((p) => [p.lng, p.lat])),
            lineToMarker = turf.lineSlice(start, end, polyline);
        return {
            marker: marker.id,
            distance: getDistance(lineToMarker),
        };
    }
    return null;
};

// #2694: color automático del poste por altura × transformador. Editable aquí.
// Clave: "<altura>-<t|s>" (t = con transformador, s = sin). Sin coincidencia → por defecto.
export const coloresPoste = [
    "#1E88E5", "#43A047", "#FB8C00", "#E53935",
    "#00ACC1", "#FDD835", "#6D4C41", "#546E7A",
];
export const mapaColorPoste = {
    "7-s": "#43A047", "7-t": "#00ACC1",
    "9-s": "#1E88E5", "9-t": "#FDD835",
    "12-s": "#FB8C00", "12-t": "#E53935",
};
export const colorPosteDefecto = "#546E7A";
export const colorAutomaticoPoste = (altura, conTransformador) =>
    mapaColorPoste[`${Number(altura)}-${conTransformador ? "t" : "s"}`] ??
    colorPosteDefecto;
