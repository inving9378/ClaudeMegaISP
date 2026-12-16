// #1947 — une el estado de rutas fijas (#1898, localStorage por usuario y site) con la capa del mapa principal.
import { ref, watch } from "vue";
import { darkMode } from "../hook/appConfig";
import { rutasFijas, quitarRutaFija, releerOtras } from "./useRutasFijas";
import store from "../store";
import { colorPorNumero, resolverColor } from "../helpers/coloresFibra";
import { crearCapaRutasEncendidas, leerListasDelUsuario, quitarDeListas, PREFIJO_CLAVE, PERMISO_SIN_UBICACION } from "../components/module/mapared/helper/rutasEncendidasMapa";

const almacen = () => { try { return window.localStorage; } catch (e) { return null; } };
const usuario = () => document.querySelector('meta[name="user-id"]')?.content || null;

const guardarEnListaMapa = (id) => {
    const k = `${PREFIJO_CLAVE}${usuario() ?? "anon"}:mapa`;
    try {
        const l = JSON.parse(almacen()?.getItem(k) ?? "[]");
        if (!l.includes(id)) almacen()?.setItem(k, JSON.stringify([...l, id]));
    } catch (e) { /* sin persistencia */ }
};

// #2048 — lo que las rutas encendidas permiten pintar además de lo marcado en el árbol.
export const elementosEncendidos = ref([]);
export const rutasCargando = ref(false);
// Falso hasta que la capa encendió lo guardado: antes de eso «no hay rutas» no significa que se apagaron.
export const rutasListas = ref(false);
// Posición de las cajas encendidas, por clave del árbol (para pedir su nodo si aún no está cargado).
export const puntosEncendidos = ref({});
// #2152 — clientes pintables de las rutas encendidas (clave del árbol → posición) y si alguna filtra la capa.
export const clientesEncendidos = ref({});
export const hayRutasEncendidas = ref(false);
export const totalRutasEncendidas = ref(0); // #2499: las ENCENDIDAS del panel «Rutas encendidas» (#2882: sin contar las apagadas)
export const totalRutasApagadas = ref(0); // #2882: apagadas que siguen en la lista del panel
// #2412 — puertos por los que pasa alguna ruta encendida: el foco del cliente lo lee para saber si está encendido.
export const puertosRutasMapa = ref(new Set());

/** Monta la capa y devuelve { capa, destruir }. Al montar, enciende todo lo que el usuario dejó encendido. */
export function montarRutasEncendidasMapa(L, map, { axios, aviso, oscuro }) {
    const puedeSinUbicacion = () => store.getters.hasPermission(PERMISO_SIN_UBICACION);
    const capa = crearCapaRutasEncendidas(L, map, {
        axios, aviso, oscuro, puedeSinUbicacion, coloresFibra: { colorPorNumero, resolverColor }, // #2366
        alCambiarElementos: ({ claves, puntos, cargando, clientes, hayRutas, puertos, total, apagadas }) => {
            totalRutasEncendidas.value = total ?? 0;
            totalRutasApagadas.value = apagadas ?? 0;
            puertosRutasMapa.value = puertos; // #2412
            puntosEncendidos.value = puntos; rutasCargando.value = cargando; elementosEncendidos.value = claves;
            clientesEncendidos.value = clientes; hayRutasEncendidas.value = hayRutas;
        },
        alApagar: (id) => { quitarDeListas(almacen(), usuario(), id); quitarRutaFija(id); },
        // #2882: «Encender» desde la lista del panel vuelve a guardar la ruta como encendida (persiste al recargar).
        alEncenderDesdePanel: (id) => { guardarEnListaMapa(id); releerOtras(); },
    });
    const alCambiar = (ev) => {
        const { id, encendida } = ev.detail ?? {};
        if (!id) return;
        if (encendida) capa.encender(id, { centrarAlTerminar: false });
        else capa.apagar(id);
    };
    window.addEventListener("mapared:ruta-fija", alCambiar);
    // Encender desde una caja o un cliente (de abajo hacia arriba): se guarda en la lista propia del mapa para que persista.
    const alEncender = (ev) => {
        const id = ev.detail?.id;
        if (!id) return;
        const resultado = capa.encender(String(id), { centrarAlTerminar: true });
        if (capa.tiene(String(id))) { guardarEnListaMapa(String(id)); releerOtras(); } // #2311: la insignia del site la cuenta
        // #2653 — evento de vuelta: quien pidió la ruta (la barra «Ruta de un cliente») sabe si quedó dibujada o por qué no.
        if (typeof ev.detail?.responder === "function") resultado.then(ev.detail.responder, () => ev.detail.responder({ estado: "error", motivo: "No se pudo consultar la ruta." }));
    };
    window.addEventListener("mapared:ruta-encender", alEncender);
    // #2412 — interruptor del foco del cliente: si el puerto ya está en rutas encendidas (de donde sea) las apaga; si no, enciende la suya.
    const alAlternar = (ev) => {
        const id = ev.detail?.id;
        const puerto = ev.detail?.puertoId;
        if (!id) return;
        const duenas = puerto ? capa.duenasDelPuerto(puerto) : [];
        if (capa.tiene(String(id)) && !duenas.includes(String(id))) duenas.push(String(id));
        if (duenas.length) duenas.forEach((d) => capa.apagar(d));
        else alEncender({ detail: { id } });
    };
    window.addEventListener("mapared:ruta-alternar", alAlternar);
    const detenerOscuro = watch(darkMode, () => capa.repintarPanel());
    const detenerPermiso = watch(puedeSinUbicacion, () => capa.revisarSinUbicacion()); // #2186
    const iniciales = new Set([...leerListasDelUsuario(almacen(), usuario()).flatMap((l) => l.ids), ...rutasFijas.value]);
    iniciales.forEach((id) => capa.encender(id));
    capa.restaurarApagadas(capa.apagadasGuardadas().filter((id) => !iniciales.has(id))); // #2882
    rutasListas.value = true;
    return { capa, destruir: () => { rutasListas.value = false; detenerOscuro(); detenerPermiso(); window.removeEventListener("mapared:ruta-fija", alCambiar); window.removeEventListener("mapared:ruta-encender", alEncender); window.removeEventListener("mapared:ruta-alternar", alAlternar); capa.destruir(); puertosRutasMapa.value = new Set(); elementosEncendidos.value = []; totalRutasEncendidas.value = 0; totalRutasApagadas.value = 0; rutasCargando.value = false; clientesEncendidos.value = {}; hayRutasEncendidas.value = false; } };
}
