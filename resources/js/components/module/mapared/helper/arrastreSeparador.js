// #2136 — arrastre del separador árbol/mapa. Aplicar el ancho en cada movimiento rehace estilos,
// maquetado y pintado de los dos paneles: mientras se arrastra solo se mueve la línea (una vez por
// cuadro, con transform) y el ancho se aplica una sola vez, al soltar.

export const ANCHO_MINIMO_ARBOL = 50; // el mismo mínimo en px que traía el q-splitter

// #2696: tope del árbol (px) para que el mapa nunca quede aplastado.
export const ANCHO_MAXIMO_ARBOL = 640;

export const anchoArrastrado = (inicial, desplazamiento, total) =>
    Math.round(Math.max(ANCHO_MINIMO_ARBOL, Math.min(total, ANCHO_MAXIMO_ARBOL, inicial + desplazamiento)));

/** `moverLinea(px)` recibe el desplazamiento de la línea; `aplicar(ancho)`, el ancho final. */
export const crearArrastre = ({
    moverLinea,
    aplicar,
    pedirCuadro = (fn) => requestAnimationFrame(fn),
    cancelarCuadro = (id) => cancelAnimationFrame(id),
}) => {
    let activo = null;
    let cuadro = null;

    const terminar = () => {
        if (cuadro !== null) cancelarCuadro(cuadro);
        cuadro = null;
        activo = null;
        moverLinea(0);
    };
    const ancho = (x) => anchoArrastrado(activo.ancho, x - activo.x, activo.total);

    return {
        iniciar({ x, ancho, total }) {
            activo = { x, ancho, total, ultima: x };
        },
        mover(x) {
            if (!activo) return;
            activo.ultima = x;
            if (cuadro !== null) return;
            cuadro = pedirCuadro(() => {
                cuadro = null;
                moverLinea(ancho(activo.ultima) - activo.ancho);
            });
        },
        soltar(x) {
            if (!activo) return;
            const final = ancho(x);
            const cambio = final !== activo.ancho;
            terminar();
            if (cambio) aplicar(final);
        },
        cancelar() {
            if (activo) terminar();
        },
    };
};

/** Conecta el arrastre a los eventos de puntero (ratón, dedo o lápiz) de la línea del q-splitter. */
export const separadorArrastrable = (leerAncho, aplicar) => (evento) => {
    const raiz = evento.currentTarget;
    const linea = evento.target.closest(".q-splitter__separator");
    if (evento.button !== 0 || linea?.parentElement !== raiz) return;
    evento.preventDefault();

    const arrastre = crearArrastre({
        moverLinea: (px) => (linea.style.transform = px ? `translateX(${px}px)` : ""),
        aplicar,
    });
    const eventos = {
        pointermove: (e) => arrastre.mover(e.clientX),
        pointerup: (e) => fin(() => arrastre.soltar(e.clientX)),
        pointercancel: () => fin(arrastre.cancelar),
        lostpointercapture: () => fin(arrastre.cancelar),
    };
    const fin = (accion) => {
        Object.entries(eventos).forEach(([n, f]) => linea.removeEventListener(n, f));
        linea.classList.remove("mapared-separador--arrastrando");
        accion();
    };
    Object.entries(eventos).forEach(([n, f]) => linea.addEventListener(n, f));
    linea.setPointerCapture(evento.pointerId);
    linea.classList.add("mapared-separador--arrastrando");
    arrastre.iniciar({ x: evento.clientX, ancho: leerAncho(), total: raiz.getBoundingClientRect().width });
};
