// #2456 — acercar/alejar y mover un lienzo (cajas de empalme y de servicio) con la MISMA matemática del site
// (helper/panLienzo.js, M-S7 / #1984): rueda centrada en el cursor, pinza táctil, botones, «Ajustar a pantalla» y
// arrastre desde el fondo. Una sola pieza para las dos cajas (las dos pintan su charola con CharolaBanderas).
// El zoom no se guarda: cada caja abre ajustada a pantalla.
import { computed, ref } from "vue";
import { baseDe, centrarEn, debeEsperarLienzo, encuadrar, mover, zoomEn as zoomEnPunto } from "./panLienzo.js";

// Bajo 50 % los textos de las tarjetas dejan de leerse; arriba de 300 % no aporta en una caja.
export const ZOOM_MIN = 0.5;
export const ZOOM_MAX = 3;
export const limitarZoom = (z) => Math.min(ZOOM_MAX, Math.max(ZOOM_MIN, Math.round(z * 1000) / 1000));
export const distancia = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
export const puntoMedio = (a, b) => ({ x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 });
/** Factor de la rueda: un «clic» de rueda (~100 px) es ~14 %. */
export const factorRueda = (delta) => Math.exp(-delta * 0.0015);
/** Escala real de un elemento (pantalla / lienzo); 1 sin transform. La usan quienes miden en pantalla. */
export const escalaDe = (el) => (el?.offsetWidth ? el.getBoundingClientRect().width / el.offsetWidth || 1 : 1);
/** Estilo del lienzo: el origen en la esquina para que `panLienzo` cuadre (rect.left = base + pan). */
// #2640 — el desplazamiento se pinta en pixel entero: un translate con decimales deja el texto entre pixeles (borroso).
export const estiloLienzo = (pan, zoom) => ({ transformOrigin: "0 0", transform: `translate(${Math.round(pan.x)}px, ${Math.round(pan.y)}px) scale(${zoom})` });

/**
 * vista: ref al marco (recorta, recibe rueda y arrastre). lienzo: ref a lo que se escala.
 * esFondo(target): true si ahí se puede arrastrar para mover (espacio vacío, no hilos, fusiones, latiguillos ni drops).
 * noRueda(target): true si la rueda debe hacer su scroll normal (p. ej. una lista con scroll propio).
 */
/** ¿El rectángulo `r` (de pantalla) cabe completo dentro de `v`? */
export const seVeCompleto = (r, v, margen = 4) =>
    r.left >= v.left + margen && r.top >= v.top + margen && r.right <= v.right - margen && r.bottom <= v.bottom - margen;

export const useZoomLienzo = ({ vista, lienzo, esFondo = () => false, noRueda = () => false }) => {
    const zoom = ref(1);
    const pan = ref({ x: 0, y: 0 });
    const moviendo = ref(false);
    const estilo = computed(() => estiloLienzo(pan.value, zoom.value));
    const rectVista = () => {
        const r = vista.value.getBoundingClientRect();
        return { left: r.left, top: r.top, w: r.width, h: r.height };
    };
    const zoomEn = (nuevo, cx = null, cy = null) => {
        nuevo = limitarZoom(nuevo);
        if (!vista.value || !lienzo.value || nuevo === zoom.value) return;
        const v = rectVista();
        if (cx === null) {
            cx = v.left + v.w / 2;
            cy = v.top + v.h / 2;
        }
        pan.value = zoomEnPunto(pan.value, lienzo.value.getBoundingClientRect(), zoom.value, nuevo, cx, cy);
        zoom.value = nuevo;
    };
    const cambiar = (d) => zoomEn(zoom.value * (1 + d));
    /** Toda la caja a la vista, sin pasar de 100 %. false si aún no mide (pestaña oculta). */
    const ajustar = () => {
        if (!vista.value || !lienzo.value) return false;
        const v = rectVista();
        const rect = lienzo.value.getBoundingClientRect();
        if (debeEsperarLienzo(rect, v)) return false;
        const base = baseDe(rect, pan.value);
        const r = encuadrar({
            vista: v,
            base,
            contenido: { ancho: lienzo.value.scrollWidth, alto: lienzo.value.scrollHeight },
            margen: 24,
            zMin: ZOOM_MIN,
            zMax: 1,
        });
        zoom.value = r.zoom;
        // #3148 — centrado a lo ancho y a lo alto; si no cabe, pegado arriba.
        pan.value = { x: r.pan.x, y: Math.max(v.top + 8 - base.y, r.pan.y) };
        return true;
    };
    /** Lleva el elemento al centro de la vista (p. ej. el cable resaltado al llegar con «Ir al otro extremo»). */
    // Solo si no se ve completo: centrar lo que ya está a la vista recorre el dibujo y deja fuera las salidas.
    const centrarElemento = (el) => {
        if (!el || !vista.value || !lienzo.value) return;
        const rect = lienzo.value.getBoundingClientRect();
        const r = el.getBoundingClientRect();
        if (seVeCompleto(r, vista.value.getBoundingClientRect())) return;
        const lx = (r.left + r.width / 2 - rect.left) / zoom.value;
        const ly = (r.top + r.height / 2 - rect.top) / zoom.value;
        pan.value = centrarEn(pan.value, rect, zoom.value, lx, ly, rectVista());
    };

    // Rueda: agrupada por fotograma, como el site.
    let rueda = null;
    const alRueda = (e) => {
        if (e.ctrlKey || noRueda(e.target)) return;
        e.preventDefault();
        if (!rueda) {
            rueda = { delta: 0, x: e.clientX, y: e.clientY };
            requestAnimationFrame(() => {
                const { delta, x, y } = rueda;
                rueda = null;
                zoomEn(zoom.value * factorRueda(delta), x, y);
            });
        }
        rueda.delta += e.deltaMode === 1 ? e.deltaY * 16 : e.deltaY;
        rueda.x = e.clientX;
        rueda.y = e.clientY;
    };

    // Arrastre desde el fondo (o botón medio donde sea) y pinza con dos dedos.
    const dedos = new Map();
    let pinza = null;
    const alPulsar = (e) => {
        if (e.pointerType === "touch") {
            dedos.set(e.pointerId, { x: e.clientX, y: e.clientY });
            if (dedos.size === 2) {
                const [a, b] = [...dedos.values()];
                pinza = { d0: distancia(a, b) || 1, z0: zoom.value };
                e.preventDefault();
                return;
            }
        }
        const medio = e.button === 1;
        if (!(medio || (e.button === 0 && esFondo(e.target)))) return;
        e.preventDefault();
        let x = e.clientX;
        let y = e.clientY;
        moviendo.value = true;
        const alMover = (m) => {
            if (pinza) return;
            pan.value = mover(pan.value, m.clientX - x, m.clientY - y);
            x = m.clientX;
            y = m.clientY;
        };
        const alSoltar = () => {
            window.removeEventListener("pointermove", alMover);
            window.removeEventListener("pointerup", alSoltar);
            window.removeEventListener("pointercancel", alSoltar);
            moviendo.value = false;
        };
        window.addEventListener("pointermove", alMover);
        window.addEventListener("pointerup", alSoltar);
        window.addEventListener("pointercancel", alSoltar);
    };
    const alMoverDedo = (e) => {
        if (e.pointerType !== "touch" || !dedos.has(e.pointerId)) return;
        dedos.set(e.pointerId, { x: e.clientX, y: e.clientY });
        if (pinza && dedos.size === 2) {
            const [a, b] = [...dedos.values()];
            const m = puntoMedio(a, b);
            zoomEn(pinza.z0 * (distancia(a, b) / pinza.d0), m.x, m.y);
        }
    };
    const alSoltarDedo = (e) => {
        dedos.delete(e.pointerId);
        if (dedos.size < 2) pinza = null;
    };
    const reiniciar = () => {
        zoom.value = 1;
        pan.value = { x: 0, y: 0 };
    };
    return { zoom, pan, estilo, moviendo, zoomEn, cambiar, ajustar, centrarElemento, alRueda, alPulsar, alMoverDedo, alSoltarDedo, reiniciar };
};
