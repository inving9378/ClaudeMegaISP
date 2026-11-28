import { ref } from "vue";

// #1849 (F1 de #1833): estado propio de Mapa de Red para los diálogos y el objeto en edición.
// Antes vivían en este mismo mapUtils.js y, en PARALELO, en maps/helper/mapUtils.js (módulo
// Mapas viejo); composables/useNodeMap.js importa los del módulo viejo, así que la restauración
// de "dialog-config"/"layer-config" al arrancar escribe en el estado de Mapas, no en el de
// mapared (que es el que lee LeafletMapRed.vue). F2 debe apuntar useNodeMap a este módulo.
//
// Mapa de consumidores (grep 2026-11-19):
//  - composables/useNodeMap.js:4-7  -> dialogs, currentObject (escritura en watch(treeData) :246-247),
//                                      showRoutesLayer, getLayerByKeyProperty (lectura) — del módulo viejo.
//  - mapared/LeafletMapRed.vue:667-676 -> dialogs, currentObject (13 usos de dialogs.value) desde mapared/helper/mapUtils.
//  - mapared/helper/mapUtils.js      -> los define; re-exporta desde aquí.
//  - Los *Component.vue de mapared tienen su propio `currentObject` local (ref del componente), no este.
//  - useNodeMap también lo consume maps/* (módulo viejo): por eso no se puede cambiar su import sin F2.
export const dialogs = ref({
    folder: null,
    region: false,
    route: false,
    junction_box: false,
    service_box: false,
    pack: false,
    cupboard: false,
    source: false,
    pole: false,
    client: false,
    building: false,
    site: false,
    note: false,
    client_to_project: false,
    elements_in_serie: false,
    kmz: false,
    junction_box_config: false,
    service_box_config: false,
    cupboard_config: false,
    site_config: false,
    caja_servicio: false, // #1697
});
export const currentObject = ref(null);
