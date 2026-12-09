// Cuando guardar una campaña no pasa (9-dic, Irving: «nada de lo que modifico se guarda»): el aviso
// salía junto a su campo, a veces fuera de la vista (p. ej. «Hasta el día» de un borrador de antes del
// 4-dic), y el botón no decía nada. Esto da el mensaje para el pie del diálogo y a qué parte llevar.

/** El primer mensaje de los errores del formulario ({ campo: [mensajes] } o { campo: 'mensaje' }); '' si no hay. */
export function primerMensaje(errores) {
    if (!errores || typeof errores !== 'object') return '';
    for (const valor of Object.values(errores)) {
        const m = Array.isArray(valor) ? valor.find(x => typeof x === 'string' && x.trim()) : valor;
        if (typeof m === 'string' && m.trim()) return m.trim();
    }
    return '';
}

/**
 * A qué parte del formulario llevar: el primer campo marcado como inválido; si ninguno lo está, el
 * aviso de errores sin campo propio y, al final, cualquier error en rojo. null si no hay nada.
 */
export function primerElementoConError(raiz) {
    if (!raiz || typeof raiz.querySelector !== 'function') return null;
    return raiz.querySelector('[aria-invalid="true"]')
        || raiz.querySelector('.cp-aviso--error')
        || raiz.querySelector('.cp-error')
        || null;
}

/** Lo lleva a la vista y, si se puede escribir en él, le pone el cursor. */
export function llevarAlError(raiz, { suave = true } = {}) {
    const el = primerElementoConError(raiz);
    if (!el) return null;
    if (typeof el.scrollIntoView === 'function') el.scrollIntoView({ block: 'center', behavior: suave ? 'smooth' : 'auto' });
    if (el.matches && el.matches('input, select, textarea, button') && typeof el.focus === 'function') {
        el.focus({ preventScroll: true });
    }
    return el;
}
