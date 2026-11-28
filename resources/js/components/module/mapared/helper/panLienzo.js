// #1984 — lienzo del site infinito: el desplazamiento (pan) es propio, no depende del scroll del contenedor,
// así que no tiene topes. Sin Vue ni DOM: lo usa SiteConfiguration.vue y lo corre MapaRedPanLienzoJsTest.
// `pan` = {x, y} en px de pantalla, se suma al translate del lienzo; `base` = esquina del lienzo en pantalla con pan 0.

/** Esquina del lienzo en pantalla con pan 0, a partir de su rect actual y el pan aplicado. */
export const baseDe = (rect, pan) => ({ x: rect.left - pan.x, y: rect.top - pan.y });

/** Arrastre de fondo / botón medio: el contenido sigue al puntero, sin topes. */
export const mover = (pan, dx, dy) => ({ x: pan.x + dx, y: pan.y + dy });

/** Pantalla → lienzo (px del lienzo sin escalar), dado el rect actual del lienzo y el zoom. */
export const pantallaALienzo = (rect, zoom, cx, cy) => ({ x: (cx - rect.left) / zoom, y: (cy - rect.top) / zoom });

/** Zoom nuevo dejando fijo bajo (cx, cy) el mismo punto del lienzo. `rect` = rect del lienzo ANTES del zoom. */
export const zoomEn = (pan, rect, zoom, nuevo, cx, cy) => {
    const l = pantallaALienzo(rect, zoom, cx, cy);
    return { x: pan.x + (cx - l.x * nuevo - rect.left), y: pan.y + (cy - l.y * nuevo - rect.top) };
};

/** Encuadra todo el contenido {ancho, alto} centrado en la vista {left, top, w, h}. Devuelve {zoom, pan}. */
export const encuadrar = ({ vista, base, contenido, margen = 40, zMin = 0.25, zMax = 8 }) => {
    const z = Math.min(zMax, Math.max(zMin, Math.round(Math.min(vista.w / (contenido.ancho + margen), vista.h / (contenido.alto + margen)) * 1000) / 1000));
    return {
        zoom: z,
        pan: {
            x: vista.left + (vista.w - contenido.ancho * z) / 2 - base.x,
            y: vista.top + (vista.h - contenido.alto * z) / 2 - base.y,
        },
    };
};

/** Pan que centra el punto del lienzo (lx, ly) en el centro de la vista. */
export const centrarEn = (pan, rect, zoom, lx, ly, vista) => ({
    x: pan.x - (rect.left + lx * zoom - (vista.left + vista.w / 2)),
    y: pan.y - (rect.top + ly * zoom - (vista.top + vista.h / 2)),
});

/** #1993 — ¿hay que encuadrar solo? Sí cuando NINGUNO de los rects (en pantalla) cae dentro de la vista {left, top, w, h}. */
export const ningunoEnVista = (rects, vista) =>
    !rects.some((r) => r.width > 0 && r.right > vista.left && r.left < vista.left + vista.w && r.bottom > vista.top && r.top < vista.top + vista.h);

/** #2027 — ¿encuadrar al abrir? Regla de #1993 (ningún equipo ni tubo en vista) o, si hay ducto, que algún tubo quede fuera de la vista. */
export const debeEncuadrarAlAbrir = (rectsEquipos, rectsTubos, vista) =>
    ningunoEnVista([...rectsEquipos, ...rectsTubos], vista) || rectsTubos.some((r) => ningunoEnVista([r], vista));

/**
 * #2035 — ¿esperar para encuadrar? Sí mientras el lienzo o la vista midan 0 (pestaña oculta): con rects en 0
 * «ninguno en vista» daría verdadero y el pan saldría desplazado.
 */
export const debeEsperarLienzo = (rectLienzo, vista) =>
    !(rectLienzo?.width > 0 && rectLienzo?.height > 0 && vista?.w > 0 && vista?.h > 0);

/** #2020 — recorta la vista {left, top, w, h} para que empiece bajo `topeY` (borde inferior del encabezado/barra del diálogo). */
export const recortarBajo = (vista, topeY) => {
    const top = Math.max(vista.top, Number(topeY) || 0);
    return { left: vista.left, top, w: vista.w, h: Math.max(0, vista.top + vista.h - top) };
};
