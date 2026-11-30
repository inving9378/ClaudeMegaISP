// #1947 — une el estado de rutas fijas (#1898, localStorage por usuario y site) con la capa del mapa principal.
import { ref, watch } from "vue";
import { darkMode } from "../hook/appConfig";
import { rutasFijas, quitarRutaFija, releerOtras } from "./useRutasFijas";
import store from "../store";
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

/** Monta la capa y devuelve { capa, destruir }. Al montar, enciende todo lo que el usuario dejó encendido. */
export function montarRutasEncendidasMapa(L, map, { axios, aviso, oscuro }) {
    const puedeSinUbicacion = () => store.getters.hasPermission(PERMISO_SIN_UBICACION);
    const capa = crearCapaRutasEncendidas(L, map, {
        axios, aviso, oscuro, puedeSinUbicacion,
        alCambiarElementos: ({ claves, puntos, cargando, clientes, hayRutas }) => {
            puntosEncendidos.value = puntos; rutasCargando.value = cargando; elementosEncendidos.value = claves;
            clientesEncendidos.value = clientes; hayRutasEncendidas.value = hayRutas;
        },
        alApagar: (id) => { quitarDeListas(almacen(), usuario(), id); quitarRutaFija(id); },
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
        capa.encender(String(id), { centrarAlTerminar: true });
        if (capa.tiene(String(id))) { guardarEnListaMapa(String(id)); releerOtras(); } // #2311: la insignia del site la cuenta
    };
    window.addEventListener("mapared:ruta-encender", alEncender);
    const detenerOscuro = watch(darkMode, () => capa.repintarPanel());
    const detenerPermiso = watch(puedeSinUbicacion, () => capa.revisarSinUbicacion()); // #2186
    const iniciales = new Set([...leerListasDelUsuario(almacen(), usuario()).flatMap((l) => l.ids), ...rutasFijas.value]);
    iniciales.forEach((id) => capa.encender(id));
    rutasListas.value = true;
    return { capa, destruir: () => { rutasListas.value = false; detenerOscuro(); detenerPermiso(); window.removeEventListener("mapared:ruta-fija", alCambiar); window.removeEventListener("mapared:ruta-encender", alEncender); capa.destruir(); elementosEncendidos.value = []; rutasCargando.value = false; clientesEncendidos.value = {}; hayRutasEncendidas.value = false; } };
}
