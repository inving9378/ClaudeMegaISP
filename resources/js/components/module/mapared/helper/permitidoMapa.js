// #2048 — «el árbol manda»: lo único que puede pintarse en el mapa es lo marcado en el árbol más lo que
// toca una ruta o zona encendida. Lógica pura (sin Vue ni Leaflet) para poder probarla en Node.

export const claveDeCapa = (id) => `layer-${id}`;

/** Claves del árbol que toca una respuesta de ruta encendida: tramos, cajas y el site/OLT de origen. */
export const clavesDeRuta = (datos) => {
    const ids = [
        ...(datos?.tramos ?? []).map((t) => t.layer_id),
        ...(datos?.cajas ?? []).map((c) => c.id),
        datos?.origen?.site_id,
    ];
    return [...new Set(ids.filter((id) => id != null).map(claveDeCapa))];
};

// #2061 — un cable que se ve solo por ser parte de una ruta encendida no se pinta pesado: queda como base tenue
// bajo las hormigas. Marcado a mano conserva su estilo.
export const ESTILO_CABLE_TENUE = { weight: 1.5, opacity: 0.25 };
export const cableSoloPorRuta = (key, porRuta = [], encendidos = []) => porRuta.includes(key) && encendidos.includes(key);

/** Atenúa o devuelve su estilo a la línea; el estilo pleno queda guardado en la capa. */
export const atenuarCable = (capa, atenuar) => {
    if (capa?.properties?.type !== "polyline" || typeof capa.setStyle !== "function") return;
    if (atenuar && !capa.estiloPleno) {
        capa.estiloPleno = { weight: capa.options.weight, opacity: capa.options.opacity };
        capa.setStyle(ESTILO_CABLE_TENUE);
    } else if (!atenuar && capa.estiloPleno) {
        capa.setStyle(capa.estiloPleno);
        capa.estiloPleno = null;
    }
};

/** permitido = marcados ∪ encendido. */
export const conjuntoPermitido = (marcados = [], porRuta = []) => new Set([...marcados, ...porRuta]);

/** Una capa sin `key` no es un elemento de la red (p. ej. el pin de una dirección buscada): no se filtra. */
export const estaPermitida = (permitidos, key) => key == null || permitidos.has(key);

/**
 * Sincroniza las marcas del árbol con las rutas encendidas.
 * marcados: tickedNodes · porRuta: claves que marcó una ruta (no el usuario) · antes/ahora: claves que tocaban
 * y tocan las rutas · cargando: hay rutas sin respuesta todavía (no se desmarca nada hasta saberlo).
 * Devuelve { marcados, porRuta, tocadas }. Lo marcado a mano nunca se desmarca; lo que el usuario desmarque
 * estando encendida la ruta no se vuelve a marcar solo.
 */
export const sincronizarMarcas = ({ marcados = [], porRuta = [], antes = [], ahora = [], cargando = false }) => {
    const marcas = new Set(marcados);
    const auto = new Set(porRuta.filter((k) => marcas.has(k)));
    const ahoraSet = new Set(ahora);
    if (!cargando) {
        auto.forEach((k) => {
            if (!ahoraSet.has(k)) {
                marcas.delete(k);
                auto.delete(k);
            }
        });
    }
    const yaTocadas = new Set(antes);
    ahoraSet.forEach((k) => {
        if (!yaTocadas.has(k) && !marcas.has(k)) {
            marcas.add(k);
            auto.add(k);
        }
    });
    const tocadas = cargando ? [...new Set([...antes, ...ahora])] : [...ahoraSet];
    return { marcados: [...marcas], porRuta: [...auto], tocadas };
};

/** Posición de cada caja de la ruta, por clave del árbol. */
export const puntosDeRuta = (datos) =>
    Object.fromEntries((datos?.cajas ?? []).filter((c) => c.posicion).map((c) => [claveDeCapa(c.id), [c.posicion.lat, c.posicion.lng]]));

/** De los nodos que devolvió la zona, solo los pedidos. */
export const nodosPorMarcar = (nodos, claves) => {
    const pedidas = new Set(claves);
    return (nodos ?? []).filter((n) => pedidas.has(n.key));
};

// #2152 — con rutas encendidas, la capa Clientes puede quedarse solo con los clientes de esas rutas.
export const claveDeCliente = (id) => `client-${id}`;

/** Clientes pintables de una ruta (`clientes_mapa`): clave del árbol → posición. */
export const clientesDeRuta = (datos, estadosOcultos = null) =>
    Object.fromEntries((datos?.clientes_mapa ?? []).filter((c) => !estadosOcultos?.has(c.estado)).map((c) => [claveDeCliente(c.id), [c.lat, c.lng]]));

/** Una ruta cuenta como encendida mientras se calcula o si hay algo que pintar; una sin camino no filtra nada. */
export const rutaFiltraClientes = (r) => !!r && (!!r.cargando || !!(r.datos?.tramos?.length || r.datos?.cajas?.length));

/** Filtro de la capa Clientes: null = sin filtro (como siempre); si no, las claves que se pueden ver. */
export const filtroDeClientes = ({ activo, hayRutas, clientes = {} }) => (activo && hayRutas ? new Set(Object.keys(clientes)) : null);

/** `elegido`: el cliente que se acaba de buscar o abrir se ve aunque no sea de una ruta. */
export const clienteVisible = (key, filtro, elegido = null) => filtro === null || filtro.has(key) || key === elegido;

// #2312 — el mismo interruptor limita NAPs y Mufas a las cajas que tocan las rutas encendidas.
export const DIALOGS_DE_CAJA = ["service_box", "junction_box"];

/** Filtro de cajas: null = sin filtro; si no, las claves de los elementos de las rutas encendidas. */
export const filtroDeCajas = ({ activo, hayRutas, elementos = [] }) => (activo && hayRutas ? new Set(elementos) : null);

// #2500 — con rutas encendidas, la capa Troncales dibuja solo las troncales de esas rutas más las marcadas a mano en el árbol.
export const DIALOG_TRONCAL = "route";

/** Filtro de troncales: null = sin filtro («Mostrar todas las troncales», sin rutas o interruptor apagado). */
export const filtroDeTroncales = ({ activo, hayRutas, mostrarTodas = false, elementos = [] }) =>
    activo && hayRutas && !mostrarTodas ? new Set(elementos) : null;

/**
 * Filtro común de «Solo de rutas encendidas» para una capa dibujada ({ dialog, key }). Lo demás nunca se filtra.
 * filtros: { clientes, cajas, troncales } · elegidos: lo recién buscado, abierto o creado, que se ve aunque no sea de una ruta.
 * marcados (#2500): lo marcado a mano en el árbol se dibuja siempre; la casilla solo filtra lo no marcado.
 */
export const visiblePorRutas = (props, { clientes = null, cajas = null, troncales = null } = {}, elegidos = new Set(), marcados = new Set()) => {
    const filtro = props?.dialog === "client" ? clientes : DIALOGS_DE_CAJA.includes(props?.dialog) ? cajas : props?.dialog === DIALOG_TRONCAL ? troncales : null;
    // #2819: una troncal no se libra del filtro por estar marcada (rama, carpeta, sesión anterior): solo cuenta el clic propio, que ya va dentro de `troncales`.
    const marcada = props?.dialog === DIALOG_TRONCAL ? false : marcados.has(props?.key);
    return elegidos.has(props?.key) || marcada || clienteVisible(props?.key, filtro);
};

/**
 * #3035: al apagar la última ruta, quita del árbol las troncales que se marcaron MIENTRAS había ruta (rama/carpeta)
 * y que el filtro mantenía ocultas; el mapa vuelve a lo que había antes de encender. Respeta lo marcado antes de
 * encender (`antes`), el clic propio y lo que marcó una ruta (ya lo desmarca sincronizarMarcas).
 */
export const troncalesAQuitarAlApagar = ({ marcados = [], antes = [], clics = [], porRuta = [], esTroncal = () => false }) => {
    const previas = new Set(antes), propias = new Set(clics), deRuta = new Set(porRuta);
    return marcados.filter((k) => esTroncal(k) && !previas.has(k) && !propias.has(k) && !deRuta.has(k));
};

// #2508 — con rutas encendidas, lo que se ve fuera de la ruta por estar marcado a mano (quizá de una sesión anterior:
// las marcas se recuerdan) lleva en el árbol el rótulo «marcada a mano», para que se note por qué se dibuja.
export const DIALOGS_FILTRADOS_POR_RUTA = ["client", DIALOG_TRONCAL, ...DIALOGS_DE_CAJA];
export const marcadaAMano = (nodo, { marcados = new Set(), porRuta = new Set(), hayRutas = false, clics = null } = {}) =>
    !!hayRutas && !!nodo?.key && DIALOGS_FILTRADOS_POR_RUTA.includes(nodo.dialog) && marcados.has(nodo.key) && !porRuta.has(nodo.key)
    && (clics === null || nodo.dialog !== DIALOG_TRONCAL || clics.has(nodo.key)); // #2819: en troncales, «a mano» = clic propio

/** #2819: rótulo de origen de una troncal marcada, visible o no, fuera de las rutas encendidas; null si no aplica. */
export const rotuloDeTroncal = (nodo, { marcados = new Set(), enRuta = new Set(), clics = new Set(), enRama = new Set(), porRuta = new Set(), hayRutas = false } = {}) =>
    hayRutas && nodo?.dialog === DIALOG_TRONCAL && nodo.key && marcados.has(nodo.key) && !enRuta.has(nodo.key)
        ? ROTULO_DE_ORIGEN[origenDeMarca(nodo.key, { clics, enRama, porRuta })]
        : null;

// #2819 — origen de las marcas de troncales: solo el clic propio (una sola casilla) pasa el filtro de «Solo de rutas encendidas».
/** Clics propios vigentes: quita lo desmarcado y suma la casilla que la persona tocó (una sola clave nueva que no puso una ruta). */
export const registrarClics = ({ antes = [], ahora = [], clics = [], porRuta = [] }) => {
    const hoy = new Set(ahora);
    const previas = new Set(antes);
    const vigentes = clics.filter((k) => hoy.has(k));
    const nuevas = ahora.filter((k) => !previas.has(k));
    if (nuevas.length === 1 && !porRuta.includes(nuevas[0]) && !vigentes.includes(nuevas[0])) vigentes.push(nuevas[0]);
    return vigentes;
};

/**
 * #3079 — una marca que la persona hizo en el árbol en esta sesión (casilla de una carpeta, «Encender toda la rama»):
 * TODO lo que agregó cuenta como clic propio, no solo cuando entra una casilla. Lo que puso una ruta no cuenta.
 * Devuelve los clics con las claves nuevas al final (sin repetir); sin claves nuevas, los mismos clics.
 */
export const clicsDeMarca = ({ clics = [], antes = [], ahora = [], porRuta = [] }) => {
    const previas = new Set(antes), deRuta = new Set(porRuta), ya = new Set(clics);
    const nuevas = ahora.filter((k) => !previas.has(k) && !deRuta.has(k) && !ya.has(k));
    return nuevas.length ? [...clics, ...new Set(nuevas)] : clics;
};

/** Por qué una troncal marcada se dibuja o no fuera de ruta: 'mano' | 'rama' | 'otra-ruta' | 'sesion' (marca recordada). */
export const origenDeMarca = (key, { clics = new Set(), enRama = new Set(), porRuta = new Set() } = {}) =>
    clics.has(key) ? "mano" : enRama.has(key) ? "rama" : porRuta.has(key) ? "otra-ruta" : "sesion";

export const ROTULO_DE_ORIGEN = { mano: "marcada a mano", rama: "por rama", "otra-ruta": "de otra ruta encendida", sesion: "de otra sesión" };

/**
 * Nuevo conjunto de elegidos tras buscar, abrir o crear `nodo`. Sin rutas solo se guarda el último; con rutas las
 * cajas se acumulan (al crear varias seguidas no desaparece la anterior) y de clientes queda solo el último.
 */
export const recordarElegido = (elegidos, nodo, hayRutas) => {
    if (!nodo?.key || !(nodo.dialog === "client" || DIALOGS_DE_CAJA.includes(nodo.dialog))) return elegidos;
    if (elegidos.has(nodo.key) && (hayRutas || elegidos.size === 1)) return elegidos;
    const previos = hayRutas ? [...elegidos].filter((k) => !(nodo.dialog === "client" && k.startsWith("client-"))) : [];
    return new Set([...previos, nodo.key]);
};

/** El interruptor «Solo de rutas encendidas» se recuerda por usuario; sin dato, activo. */
export const claveSoloDeRutas = (usuarioId) => `mapared-solo-clientes-ruta:${usuarioId ?? "anon"}`;
export const leerSoloDeRutas = (almacen, usuarioId) => {
    try { return almacen?.getItem(claveSoloDeRutas(usuarioId)) !== "0"; } catch (e) { return true; }
};
export const guardarSoloDeRutas = (almacen, usuarioId, activo) => {
    try { almacen?.setItem(claveSoloDeRutas(usuarioId), activo ? "1" : "0"); } catch (e) { /* solo sesión */ }
};

// Capas que piden sus datos a su propio endpoint: también se limitan al conjunto permitido.
/** Cobertura: solo la de las NAPs permitidas. */
export const filtrarCobertura = (features, permitidos) =>
    (features ?? []).filter((f) => permitidos.has(claveDeCapa(f?.properties?.nap_id)));

/** Cortes: solo los de una caja o troncal permitida. */
export const filtrarCortes = (cortes, permitidos) =>
    (cortes ?? []).filter((c) => permitidos.has(claveDeCapa(c.caja_id)) || permitidos.has(claveDeCapa(c.cable_id)));

/** Los sectores no son elementos del árbol: solo se ven los montados sobre un marcador permitido (±~30 m). */
export const TOLERANCIA_SECTOR = 0.0003;
export const filtrarSectores = (features, puntos) =>
    (features ?? []).filter((f) => {
        const [lng, lat] = f?.geometry?.coordinates ?? [];
        return puntos.some(([la, ln]) => Math.abs(la - lat) <= TOLERANCIA_SECTOR && Math.abs(ln - lng) <= TOLERANCIA_SECTOR);
    });

// «Encender toda la rama» (decisión de Irving): marcar el site o una carpeta a mano no cambia; esta opción
// marca todo lo que cuelga y recuerda qué agregó, para apagar solo eso.
/** Claves de los elementos (con posición) que cuelgan de un nodo del árbol ya armado. */
export const hojasDeRama = (nodo) => {
    const hojas = [];
    const pila = [nodo];
    while (pila.length) {
        const n = pila.pop();
        if (!n) continue;
        if (n.coords || n.has_coords) hojas.push(n.key); // has_coords: árbol ligero (#2226)
        (n.children ?? []).forEach((h) => pila.push(h));
    }
    return hojas;
};

/** Lo que estaba marcado por una ruta pasa a ser de la rama: apagar la ruta ya no lo desmarca. */
export const encenderRama = ({ marcados = [], porRuta = [], hojas = [] }) => {
    const marcas = new Set(marcados);
    const auto = new Set(porRuta);
    const agregadas = hojas.filter((k) => !marcas.has(k) || auto.has(k));
    agregadas.forEach((k) => { marcas.add(k); auto.delete(k); });
    return { marcados: [...marcas], porRuta: [...auto], agregadas };
};

export const apagarRama = ({ marcados = [], agregadas = [] }) => {
    const fuera = new Set(agregadas);
    return marcados.filter((k) => !fuera.has(k));
};
