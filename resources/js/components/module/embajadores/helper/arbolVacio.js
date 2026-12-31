// El árbol siempre trae al embajador como raíz: sin referidos solo llega 1 nodo.
export function arbolVacio(flatNodes) {
    return !flatNodes || flatNodes.length <= 1;
}
