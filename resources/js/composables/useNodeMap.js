import { ref, computed, watch } from "vue";
import { getFromLocalStorage, setToLocalStorage } from "./useLocalStorage";
import { currentSearch } from "../hook/comunValues";
import * as mapsUtils from "../components/module/maps/helper/mapUtils";
import { routes } from "./useMapConnections";
import { getDetalle, getHijos, getProjects, zonaActiva } from "../components/module/mapared/helper/request";
import { registrarClics, clicsDeMarca } from "../components/module/mapared/helper/permitidoMapa";
import { completarSobre, enLotes, tienePosicion } from "../components/module/mapared/helper/arbolLigero";

let firstInit = true;

// #1850 (F2 de #1833): estado del mapa que consume este composable (dialogs, currentObject,
// showRoutesLayer, getLayerByKeyProperty). Por defecto el del módulo viejo maps/*; el Mapa de Red
// registra el suyo (mapared/helper/mapUtils) con usarEstadoMapa() para que, p. ej., reabrir el
// diálogo al recargar abra el diálogo del Mapa de Red y no el del módulo viejo.
let estadoMapa = mapsUtils;
export const usarEstadoMapa = (estado) => {
    estadoMapa = estado ?? mapsUtils;
};

export const currentNode = ref(null);
export const allNodes = ref([]);
export const tickedNodes = ref([]);
export const expandedNodes = ref(["root-node"]);
export const currentLayerNode = ref(null);
// #2057: último nodo elegido en el buscador ({key}); el árbol lo resalta y lo pone a la vista.
export const nodoEncontrado = ref(null);

// #2048 — marcas que puso una ruta encendida (no el usuario) y claves que las rutas tocan; sobreviven al F5
// junto con "tickeds-nodes" para que apagar la ruta desmarque solo lo suyo.
// Verdadero cuando ya se leyeron las marcas guardadas: antes no se sincroniza nada con las rutas.
export const marcasLeidas = ref(false);
export const marcadosPorRuta = ref(getFromLocalStorage("tickeds-por-ruta") ?? []);
export const tocadasPorRuta = ref(getFromLocalStorage("tocadas-por-ruta") ?? []);
watch(marcadosPorRuta, (v) => setToLocalStorage("tickeds-por-ruta", v));
watch(tickedNodes, (ahora, antes) => {
    if (!marcasLeidas.value) return; // la carga de marcas recordadas no es un clic
    const r = registrarClics({ antes: antes ?? [], ahora, clics: clicsPropios.value, porRuta: marcadosPorRuta.value });
    if (r.length !== clicsPropios.value.length || r.some((k, i) => k !== clicsPropios.value[i])) clicsPropios.value = r;
});
watch(tocadasPorRuta, (v) => setToLocalStorage("tocadas-por-ruta", v));
// #2819: marcas propias de la persona (clic, carpeta o rama; #3079: también las recordadas de la sesión anterior, menos las de ruta).
export const clicsPropios = ref([]);
// Lo que agregó cada «Encender toda la rama», por clave de la carpeta: {key: [claves]}.
export const ramasEncendidas = ref(getFromLocalStorage("ramas-encendidas") ?? {});
watch(ramasEncendidas, (v) => setToLocalStorage("ramas-encendidas", v));

// MR-22 Fase 3a (item roadmap #9990515): id (campo `key`) del nodo seleccionado en el mapa
// (click sobre una capa), consumido por deriveThreeLevelTree() y por el panel lateral de la
// siguiente fase. null = sin selección.
export const selectedNodeId = ref(null);

// MR-22 Fase 3c (item roadmap #9990517): visibilidad de la sección "árbol derivado" (Fase 3b) en
// el panel lateral, controlada por el botón toggle de la top bar del mapa. Persistida en
// localStorage con la misma convención sin sufijo de usuario que ya usa el módulo (filter-tree,
// expanded-nodes, tickeds-nodes, map-zoom, map-center: ninguna namespacea por user_id). Cerrado
// por default.
export const arbolDerivadoVisible = ref(
    getFromLocalStorage("arbol-derivado-visible") ?? false
);

// #2226: ya se bajaron todas las geometrías del árbol cargado (se olvida al reemplazarlo).
let geometriasListas = false;

export const setNodes = (nodes) => {
    geometriasListas = false;
    allNodes.value = nodes;
};

// M2 F1c paso 2 (#1546): carga del árbol por ramas, SOLO con localStorage["mapared-zona"]==="1".
// allNodes sigue siendo la lista plana de siempre; con el interruptor prendido se va llenando por
// ramas (getHijos) y por zona (nodos que pinta el mapa). Con el interruptor apagado nada de esto corre.
export const NODO_RAIZ = {
    id: null,
    key: "root-node",
    parent_key: null,
    name: "Meganet",
    text_node: "Meganet",
    classification: null,
    parent_id: null,
    is_layer: false,
    icon: "mdi-folder-outline",
};
const ramasCargadas = new Set();
const ramasEnCurso = new Map();
let arbolCompleto = false;

// Una carpeta (sin coordenadas, no capa) puede tener hijos aún no cargados.
const esCarpeta = (n) => !n.is_layer && !tienePosicion(n);

// Mezcla nodos por key (no borra ni duplica). Las carpetas cuya rama no se ha pedido quedan
// con lazy:true, para que el q-tree muestre su flecha y pida la rama al abrirla.
export const mergeNodes = (nodes) => {
    const porKey = new Map(allNodes.value.map((n) => [n.key, n]));
    const nuevos = [];
    nodes.forEach((n) => {
        const actual = porKey.get(n.key);
        if (actual) {
            Object.assign(actual, n);
            if (esCarpeta(actual)) {
                actual.lazy = !ramasCargadas.has(actual.key);
            }
        } else {
            const nuevo = { ...n };
            if (esCarpeta(nuevo)) {
                nuevo.lazy = !ramasCargadas.has(nuevo.key);
            }
            porKey.set(nuevo.key, nuevo);
            nuevos.push(nuevo);
        }
    });
    if (nuevos.length) {
        allNodes.value.push(...nuevos);
    }
};

export const ramaCargada = (key) => arbolCompleto || ramasCargadas.has(key);

// Pide los hijos directos de una carpeta (una sola vez; llamadas simultáneas comparten la petición).
export const cargarRama = (key, forzar = false) => {
    if (!zonaActiva() || (!forzar && ramaCargada(key))) {
        return Promise.resolve([]);
    }
    if (ramasEnCurso.has(key)) {
        return ramasEnCurso.get(key);
    }
    const p = getHijos(key)
        .then((hijos) => {
            ramasCargadas.add(key);
            mergeNodes(hijos);
            const carpeta = allNodes.value.find((n) => n.key === key);
            if (carpeta) {
                carpeta.lazy = false;
            }
            return hijos;
        })
        .finally(() => ramasEnCurso.delete(key));
    ramasEnCurso.set(key, p);
    return p;
};

// Raíz del árbol: sustituye a GET /projects completo.
export const cargarRaiz = async () => {
    ramasCargadas.clear();
    arbolCompleto = false;
    mergeNodes([NODO_RAIZ]);
    await cargarRama("root-node", true);
};

// Para los flujos que sí necesitan todos los nodos (buscar cercanos al arrastrar, nodos dentro
// de un polígono, recalcular distancias, lista de proyectos): se pide el árbol completo UNA vez.
let pideCompleto = null;
export const asegurarArbolCompleto = () => {
    if (!zonaActiva() || arbolCompleto) {
        return Promise.resolve();
    }
    pideCompleto ??= getProjects()
        .then((nodos) => {
            nodos.forEach((n) => {
                if (esCarpeta(n)) {
                    ramasCargadas.add(n.key);
                }
            });
            mergeNodes(nodos);
            allNodes.value.forEach((n) => {
                if (n.lazy) {
                    n.lazy = false;
                }
            });
            arbolCompleto = true;
        })
        .finally(() => {
            pideCompleto = null;
        });
    return pideCompleto;
};

// #2226 — árbol ligero: los nodos llegan con ligero:true y sin coordenadas ni datos.
export const esLigero = (n) => !!n?.ligero;
const detallesEnCurso = new Map(); // clave → promesa de la petición que la trae
let pideGeometrias = null;
// Con muchos pendientes sale mejor una sola bajada del árbol completo que decenas de lotes.
const MAXIMO_POR_LOTES = 2000;

const aplicarCompletos = (completos) => {
    if (!completos.length) return;
    const porKey = new Map(allNodes.value.map((n) => [n.key, n]));
    completos.forEach((c) => {
        const actual = porKey.get(c.key);
        if (esLigero(actual)) completarSobre(actual, c);
    });
};

const completarTodo = () => {
    pideGeometrias ??= getProjects()
        .then((nodos) => {
            aplicarCompletos(nodos);
            geometriasListas = nodos.length > 0;
        })
        .finally(() => {
            pideGeometrias = null;
        });
    return pideGeometrias;
};

/**
 * Pide coordenadas y datos de los nodos ligeros recibidos y los deja puestos en el árbol y en los objetos
 * recibidos (que pueden ser copias de nodeMap). Sin nodos ligeros no pide nada.
 */
export const completarNodos = async (nodos) => {
    const ligeros = nodos.filter(esLigero);
    if (!ligeros.length) return;
    const porKey = new Map(allNodes.value.map((n) => [n.key, n]));
    const faltan = [...new Set(ligeros.map((n) => n.key))].filter((k) => !porKey.has(k) || esLigero(porKey.get(k)));
    const nuevas = faltan.filter((k) => !detallesEnCurso.has(k));
    if (nuevas.length > MAXIMO_POR_LOTES) {
        const p = completarTodo().finally(() => nuevas.forEach((k) => detallesEnCurso.delete(k)));
        nuevas.forEach((k) => detallesEnCurso.set(k, p));
    } else {
        enLotes(nuevas).forEach((lote) => {
            const p = getDetalle(lote)
                .then(aplicarCompletos)
                .finally(() => lote.forEach((k) => detallesEnCurso.delete(k)));
            lote.forEach((k) => detallesEnCurso.set(k, p));
        });
    }
    await Promise.all([...new Set(faltan.map((k) => detallesEnCurso.get(k)))]);
    const completos = new Map(allNodes.value.map((n) => [n.key, n]));
    ligeros.forEach((n) => {
        const c = completos.get(n.key);
        if (c && c !== n && !esLigero(c)) {
            const { children, ...datos } = c;
            completarSobre(n, datos);
        }
    });
};

// Para lo que recorre las geometrías de TODO el árbol (rutas cercanas, ajuste al cable, polígono…).
export const asegurarGeometrias = async () => {
    await asegurarArbolCompleto();
    if (!geometriasListas && allNodes.value.some(esLigero)) {
        await completarTodo();
    }
};

export const addNode = (node) => {
    allNodes.value.push(node);
};

export const deleteNode = (nodeKey) => {
    const index = allNodes.value.findIndex((n) => n.key === nodeKey);
    if (index >= 0) {
        allNodes.value.splice(index, 1);
    }
};

export const getNodeByKey = (key) => {
    return allNodes.value.find((cn) => cn.key === key) ?? null;
};

export const nodeMap = computed(() => {
    const map = {};
    allNodes.value.forEach((item) => {
        map[item.key] = { ...item, children: [] };
    });
    return map;
});

export const treeData = computed(() => {
    const map = nodeMap.value;
    const tree = [];
    allNodes.value.forEach((item) => {
        const node = map[item.key];
        if (item.parent_key === null) {
            tree.push(node);
        } else {
            const parentNode = map[item.parent_key];
            if (parentNode) {
                parentNode.children.push(node);
            }
        }
    });
    return tree;
});

// MR-22 Fase 3a (item roadmap #9990515): función PURA (sin dependencias reactivas) que deriva
// un árbol de máx. 3 niveles a partir de `rootNodeId`, usando el árbol ya cargado por
// useNodeMap() (pásale `nodeMap.value`, cuyos nodos ya traen `.children` resueltos por
// `treeData`). NO toca ni reemplaza el árbol original de 7 niveles (D22) — es una vista
// derivada aditiva para el panel lateral de la fase siguiente.
// nivel1 = hijos directos de rootNodeId · nivel2 = nietos · nivel3 = bisnietos, colapsados
// (su `.children` se vacía a propósito; `hasMoreChildren` indica si en el árbol real tienen
// más descendientes no mostrados).
export const deriveThreeLevelTree = (rootNodeId, fullTree) => {
    const rootNode = fullTree ? fullTree[rootNodeId] : null;
    if (!rootNode || !Array.isArray(rootNode.children)) {
        return [];
    }

    const cloneAtLevel = (node, level) => {
        const children = Array.isArray(node.children) ? node.children : [];
        const clone = { ...node };
        if (level >= 3) {
            clone.children = [];
            clone.hasMoreChildren = children.length > 0;
        } else {
            clone.children = children.map((child) =>
                cloneAtLevel(child, level + 1)
            );
            clone.hasMoreChildren = false;
        }
        return clone;
    };

    return rootNode.children.map((child) => cloneAtLevel(child, 1));
};

export const sincronizeRoutes = () => {
    if (currentNode) {
        let layers = currentNode.value.layers ?? [];
        routes.value.forEach((r) => {
            if (!layers.includes(r.id)) {
                layers.push(r.id);
                const node = getNodeByKey(r.key);
                if (node) {
                    node.coords = r.coords;
                    const l = estadoMapa.getLayerByKeyProperty(r.key);
                    if (l) {
                        l.setLatLngs(r.coords);
                    }
                }
            }
        });
        currentNode.value.layers = layers;
        estadoMapa.showRoutesLayer(currentNode.value);
    }
};

watch(treeData, () => {
    if (firstInit) {
        tickedNodes.value = getFromLocalStorage("tickeds-nodes") ?? [];
        // #3079: lo que la persona dejó marcado (no lo que puso una ruta) sigue siendo SU marca tras el F5: pasa el
        // filtro «Solo de rutas encendidas» y #3035 no lo desmarca al apagar la ruta. Antes se perdía: con una ruta
        // recordada, al recargar solo salían las troncales de la ruta y al apagarla se desmarcaban todas.
        clicsPropios.value = clicsDeMarca({ clics: clicsPropios.value, ahora: tickedNodes.value, porRuta: marcadosPorRuta.value });
        const dialog = getFromLocalStorage("dialog-config") ?? null;
        let layer = getFromLocalStorage("layer-config");
        // #2446: si la URL pide un nodo (?nodo=), manda la URL: no se reabre el diálogo guardado
        // de otra caja (se cruzaban nombre y potencia). Se limpia lo guardado para que no reaparezca.
        const urlPideNodo = /^[a-z_]+:\d+$/.test(new URLSearchParams(currentSearch()).get("nodo") ?? "");
        if (urlPideNodo && (dialog || layer)) {
            setToLocalStorage("dialog-config", null);
            setToLocalStorage("layer-config", null);
        } else if (dialog && layer) {
            layer = JSON.parse(layer);
            const objeto = getNodeByKey(layer.key) ?? layer;
            // #2226: con el árbol ligero el diálogo se reabre cuando ya llegaron sus datos.
            const abrir = () => {
                estadoMapa.currentObject.value = objeto;
                estadoMapa.dialogs.value[dialog] = true;
            };
            if (esLigero(objeto)) completarNodos([objeto]).then(abrir);
            else abrir();
        }
        firstInit = false;
        marcasLeidas.value = true;
    }
});

export function useNodeMap() {
    return {
        allNodes,
        nodeMap,
        treeData,
        getNodeByKey,
        addNode,
        deleteNode,
        setNodes,
        selectedNodeId,
        deriveThreeLevelTree,
        arbolDerivadoVisible,
    };
}
