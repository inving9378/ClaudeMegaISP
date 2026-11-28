// #1331 (Fase A de #1330) — el ÚNICO mecanismo de arrastre de los lienzos del Mapa de Red.
// Decisión de Irving (2026-11-12, #1373): el arrastre se hace una sola vez y lo reusan todas las
// pantallas (site, rack, caja de servicio y mufa); las Fases B, D y la mufa (#1377) lo usan en vez
// de copiar el viejo (startDrag/handleMouseMove/handleMouseUp).
//
// - Eventos de puntero con setPointerCapture: mouse y táctil; soltar fuera de la ventana no deja
//   el arrastre pegado.
// - Los botones y campos dentro de la zona de agarre no inician arrastre.
// - alMover se llama a lo más una vez por cuadro (requestAnimationFrame).
// - Con `scrollDe`, cerca de la orilla del contenedor el lienzo se desplaza solo (y lo desplazado
//   cuenta en dx/dy), para llevar algo más allá de lo que se ve en pantalla.
// - Las escuchas viven en el elemento agarrado solo mientras dura el arrastre y se quitan al
//   soltar, al cancelar o al desmontar el componente: nada queda colgado en `document`.
//
// Uso: const { iniciar, arrastrando } = useArrastre({ alMover, alSoltar, alCancelar });
//      <div @pointerdown="(e) => iniciar(e, contexto)" style="touch-action: none">…</div>
import { onBeforeUnmount, ref } from "vue";

const NO_ARRASTRA =
    "button, a, input, select, textarea, .q-btn, .q-field, [data-no-arrastre]";

/** Primer ancestro con scroll (el lienzo vive dentro del q-layout del diálogo). */
export const contenedorConScroll = (el) => {
    for (let n = el?.parentElement; n; n = n.parentElement) {
        const o = getComputedStyle(n).overflowY;
        if ((o === "auto" || o === "scroll") && n.scrollHeight > n.clientHeight) return n;
    }
    return document.scrollingElement;
};

const ORILLA = 48; // px desde la orilla del contenedor en que empieza el desplazamiento
const PASO = 18; // px por cuadro

export function useArrastre({ alMover, alSoltar, alCancelar, umbral = 3, scrollDe = null, escala = null } = {}) {
    const arrastrando = ref(null);
    let estado = null;
    let cuadro = null;

    // #1431: con zoom en el lienzo, los px de pantalla se dividen entre la escala.
    const esc = () => Number(escala?.()) || 1;
    const desplazado = () => {
        const c = estado?.scroll;
        const k = esc();
        return c ? { x: (c.el.scrollLeft - c.left0) / k, y: (c.el.scrollTop - c.top0) / k } : { x: 0, y: 0 };
    };

    /** Cada cuadro mientras se arrastra: desplaza si el puntero está en la orilla y avisa el movimiento. */
    const bucle = () => {
        cuadro = null;
        if (!estado?.movido) return;
        const c = estado.scroll;
        if (c) {
            const r = c.el === document.scrollingElement
                ? { left: 0, top: 0, right: window.innerWidth, bottom: window.innerHeight }
                : c.el.getBoundingClientRect();
            const { cx, cy } = estado;
            if (cy > r.bottom - ORILLA) c.el.scrollTop += PASO;
            else if (cy < r.top + ORILLA) c.el.scrollTop -= PASO;
            if (cx > r.right - ORILLA) c.el.scrollLeft += PASO;
            else if (cx < r.left + ORILLA) c.el.scrollLeft -= PASO;
        }
        const d = desplazado();
        const [nx, ny] = [estado.dx + d.x, estado.dy + d.y];
        // Solo avisa si algo cambió: quieto en medio del lienzo no redibuja nada.
        if (nx !== estado.ux || ny !== estado.uy) {
            estado.ux = nx;
            estado.uy = ny;
            alMover?.({ dx: nx, dy: ny, contexto: estado.contexto });
        }
        cuadro = requestAnimationFrame(bucle);
    };

    const limpiar = () => {
        if (!estado) return;
        const { el, pointerId } = estado;
        el.removeEventListener("pointermove", mover);
        el.removeEventListener("pointerup", soltar);
        el.removeEventListener("pointercancel", cancelar);
        el.removeEventListener("lostpointercapture", cancelar);
        try {
            if (el.hasPointerCapture?.(pointerId)) el.releasePointerCapture(pointerId);
        } catch (e) {
            // el elemento pudo desaparecer del DOM; no hay nada que soltar
        }
        if (cuadro) cancelAnimationFrame(cuadro);
        cuadro = null;
        document.body.classList.remove("mr-arrastrando");
        estado = null;
        arrastrando.value = null;
    };

    const mover = (e) => {
        if (!estado || e.pointerId !== estado.pointerId) return;
        estado.cx = e.clientX;
        estado.cy = e.clientY;
        estado.dx = (e.clientX - estado.x0) / esc();
        estado.dy = (e.clientY - estado.y0) / esc();
        if (!estado.movido) {
            if (Math.hypot(estado.dx * esc(), estado.dy * esc()) < umbral) return;
            estado.movido = true;
            document.body.classList.add("mr-arrastrando");
        }
        if (!cuadro) cuadro = requestAnimationFrame(bucle);
    };

    const soltar = (e) => {
        if (!estado || e.pointerId !== estado.pointerId) return;
        const d = desplazado();
        const fin = {
            dx: (e.clientX - estado.x0) / esc() + d.x,
            dy: (e.clientY - estado.y0) / esc() + d.y,
            contexto: estado.contexto,
            movido: estado.movido,
        };
        limpiar();
        if (fin.movido) {
            // El navegador dispara un clic al soltar: tras un arrastre no debe abrir/cerrar nada.
            const tragar = (ev) => {
                ev.stopPropagation();
                ev.preventDefault();
            };
            window.addEventListener("click", tragar, { capture: true, once: true });
            setTimeout(() => window.removeEventListener("click", tragar, { capture: true }), 0);
            alSoltar?.(fin);
        }
    };

    const cancelar = () => {
        if (!estado) return;
        const { contexto, movido } = estado;
        limpiar();
        if (movido) alCancelar?.({ contexto });
    };

    /** Llamar en @pointerdown de la zona de agarre. */
    const iniciar = (e, contexto) => {
        if (estado || e.button > 0 || e.target?.closest?.(NO_ARRASTRA)) return;
        const el = e.currentTarget;
        e.preventDefault();
        const sc = scrollDe ? scrollDe() : null;
        estado = {
            el,
            pointerId: e.pointerId,
            x0: e.clientX,
            y0: e.clientY,
            cx: e.clientX,
            cy: e.clientY,
            dx: 0,
            dy: 0,
            contexto,
            movido: false,
            scroll: sc ? { el: sc, left0: sc.scrollLeft, top0: sc.scrollTop } : null,
        };
        arrastrando.value = contexto;
        try {
            el.setPointerCapture(e.pointerId);
        } catch (err) {
            // sin captura igual funciona mientras el puntero siga sobre el elemento
        }
        el.addEventListener("pointermove", mover);
        el.addEventListener("pointerup", soltar);
        el.addEventListener("pointercancel", cancelar);
        el.addEventListener("lostpointercapture", cancelar);
    };

    onBeforeUnmount(limpiar);

    return { iniciar, arrastrando, cancelar };
}
