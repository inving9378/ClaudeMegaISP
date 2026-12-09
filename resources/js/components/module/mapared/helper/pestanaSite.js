// #2301 — «Configurar site» abre en la última pestaña que dejó abierta el usuario. Sin Vue ni DOM:
// lo usa SiteConfiguration.vue y lo corre tests/js/mapaRedPestanaSite.test.mjs.
export const PESTANAS_SITE = ["marker-information", "marker-config", "material", "evidencias"]; // #2417: + Evidencias (#2360)
export const PESTANA_INICIAL = "marker-information";

/**
 * preferencias: { cargar, guardar } de la vista mapared_site.
 * tab: ref de la pestaña visible.
 * siteAbierto: id del site con el diálogo abierto (null si está cerrado).
 * alRestaurar: lo mismo que hace la ventana cuando el usuario cambia de pestaña.
 */
export function recuerdoDePestana({ preferencias, tab, siteAbierto, alRestaurar }) {
    let turno = 0; // cambia en cada apertura y en cada cambio del usuario: descarta la lectura pendiente
    let delSistema = null; // pestaña puesta por la ventana: no se guarda
    let guardado = Promise.resolve();
    const poner = (pestana) => {
        delSistema = pestana === tab.value ? null : pestana;
        tab.value = pestana;
    };

    /** Al abrir. El enlace directo manda sobre lo guardado y no lo sobrescribe. */
    const abrir = async (enlace = null) => {
        const mio = ++turno;
        const site = siteAbierto();
        poner(enlace ?? PESTANA_INICIAL);
        if (enlace) return;
        try {
            await guardado; // cerrar y reabrir enseguida no lee el valor anterior
            const pestana = (await preferencias.cargar())?.pestana;
            if (mio !== turno || siteAbierto() !== site) return;
            if (pestana === PESTANA_INICIAL || !PESTANAS_SITE.includes(pestana)) return;
            poner(pestana);
            await alRestaurar();
        } catch (_) {} // sin preferencia legible se queda en Información
    };

    /** Con cada cambio de pestaña: solo se guarda el que hizo el usuario. */
    const cambio = (pestana) => {
        const automatica = pestana === delSistema;
        delSistema = null;
        if (automatica) return;
        turno++;
        guardado = guardado.then(() => preferencias.guardar("pestana", pestana)).catch(() => {});
    };

    return { abrir, cambio };
}
