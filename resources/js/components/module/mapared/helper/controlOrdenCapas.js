// #3115 — Grupo «Orden de capas» dentro del panel «Capas»: ojo, nombre, subir, bajar y «Restablecer orden».
// El ojo usa las mismas casillas del panel (no hay un segundo estado).
import { ORDEN_FABRICA, grupoPorClave, moverCapa } from "./ordenCapas.js";

export const grupoVisible = (capas, key) => grupoPorClave(key).capas.some((c) => !!capas[c]);

/** Apaga el grupo recordando lo que estaba encendido; al volver a encender lo repone (o todo, si no había nada). */
export const alternarGrupo = (capas, key, recordadas) => {
    const propias = grupoPorClave(key).capas;
    if (grupoVisible(capas, key)) {
        recordadas[key] = propias.filter((c) => capas[c]);
        propias.forEach((c) => (capas[c] = false));
    } else {
        (recordadas[key]?.length ? recordadas[key] : propias).forEach((c) => (capas[c] = true));
    }
};

const boton = (padre, icono, nombre, accion) => {
    const b = document.createElement("button");
    b.type = "button";
    b.className = "orden-capas__btn";
    b.title = nombre;
    b.setAttribute("aria-label", nombre);
    b.innerHTML = `<i class="mdi ${icono}" aria-hidden="true"></i>`;
    b.addEventListener("click", (e) => {
        e.preventDefault();
        accion();
    });
    padre.appendChild(b);
    return b;
};

export const crearControlOrdenCapas = (contenedor, { capas, leer, cambiar }) => {
    const recordadas = {};
    const raiz = document.createElement("div");
    raiz.className = "orden-capas";
    contenedor.appendChild(raiz);

    const pintar = () => {
        const orden = leer();
        // Al repintar se conserva el foco (teclado) en el mismo botón.
        const foco = raiz.contains(document.activeElement) ? document.activeElement.getAttribute("aria-label") : null;
        raiz.innerHTML = '<b class="orden-capas__titulo">Orden de capas (arriba = encima)</b>';
        orden.forEach((key, i) => {
            const { nombre } = grupoPorClave(key);
            const visible = grupoVisible(capas, key);
            const fila = document.createElement("div");
            fila.className = "orden-capas__fila";
            raiz.appendChild(fila);
            boton(fila, visible ? "mdi-eye" : "mdi-eye-off", `${visible ? "Ocultar" : "Mostrar"} ${nombre}`, () => {
                alternarGrupo(capas, key, recordadas);
                pintar();
            });
            const texto = document.createElement("span");
            texto.textContent = nombre;
            fila.appendChild(texto);
            boton(fila, "mdi-arrow-up", `Subir ${nombre}`, () => cambiar(moverCapa(orden, key, -1))).disabled = i === 0;
            boton(fila, "mdi-arrow-down", `Bajar ${nombre}`, () => cambiar(moverCapa(orden, key, 1))).disabled = i === orden.length - 1;
        });
        const restablecer = document.createElement("button");
        restablecer.type = "button";
        restablecer.className = "orden-capas__restablecer";
        restablecer.textContent = "Restablecer orden";
        restablecer.addEventListener("click", () => cambiar([...ORDEN_FABRICA]));
        raiz.appendChild(restablecer);
        if (foco) raiz.querySelector(`[aria-label="${foco}"]`)?.focus();
    };
    pintar();
    return { pintar };
};
