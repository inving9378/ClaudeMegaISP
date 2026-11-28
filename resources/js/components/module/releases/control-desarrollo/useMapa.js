// #2204 — datos del mapa: un nivel por petición y una sola caché que comparten árbol, tarjetas y tabla.
import { reactive, ref, computed } from "vue";
import axios from "axios";
import { BASE, mensajeError } from "./controlTextos.js";

const POR_PAGINA = 25;
const MAX_EXPANDIR = 20; // «Expandir un nivel» no dispara más peticiones que estas de una vez.

export default function useMapa() {
    const niveles = reactive({}); // id de nodo → lo cargado debajo de él
    const abiertos = reactive(new Set());
    const filtros = reactive({ q: "", clasificacion: "", tipo: "", criticidad: "", marca: "" });
    const sinFuente = ref([]);

    const activos = () => Object.fromEntries(Object.entries(filtros)
        .map(([k, v]) => [k, String(v).trim()]).filter(([, v]) => v));
    const aplicados = ref({});
    const raiz = computed(() => (Object.keys(aplicados.value).length ? "busqueda" : "raiz"));

    const pedir = (id, pagina) => axios.get(`${BASE}/mapa`, {
        params: { page: pagina, por_pagina: POR_PAGINA, ...(id === "busqueda" ? aplicados.value : { nodo: id }) },
    });

    // Pide las páginas [desde, hasta] de un nodo; una respuesta atrasada se descarta.
    async function cargar(id, desde = 1, hasta = desde) {
        if (!niveles[id]) {
            niveles[id] = {
                padre: null, fijos: [], nodos: [], pagina: 0, paginas: 1, total: 0, cargando: false, error: "", turno: 0,
            };
        }
        const n = niveles[id]; // se lee de vuelta: solo el proxy avisa los cambios
        const mio = ++n.turno;
        n.cargando = true;
        n.error = "";
        try {
            let nodos = desde === 1 ? [] : n.nodos;
            let fijos = desde === 1 ? [] : n.fijos;
            let ultima = null;
            for (let p = desde; p <= hasta; p++) {
                const { data } = await pedir(id, p);
                if (mio !== n.turno) return;
                nodos = nodos.concat(data.nodos);
                fijos = fijos.concat(data.fijos);
                ultima = data;
                if (p >= data.paginacion.paginas) break;
            }
            Object.assign(n, {
                padre: ultima.padre, nodos, fijos, pagina: ultima.paginacion.pagina,
                paginas: ultima.paginacion.paginas, total: ultima.paginacion.total,
            });
            sinFuente.value = ultima.sin_fuente;
        } catch (e) {
            if (mio !== n.turno) return;
            // El nodo dejó de existir (se reclasificó o se movió): se quita lo que había debajo.
            if (e?.response?.status === 404 && desde === 1) Object.assign(n, { nodos: [], fijos: [], pagina: 0 });
            n.error = mensajeError(e, "No se pudo cargar este nivel.");
        } finally {
            if (mio === n.turno) n.cargando = false;
        }
    }

    const asegurar = (id) => { if (!niveles[id] || (!niveles[id].pagina && !niveles[id].cargando)) cargar(id); };
    const cargarMas = (id) => cargar(id, niveles[id].pagina + 1);
    const reintentar = (id) => cargar(id, 1, Math.max(niveles[id]?.pagina || 1, 1));

    function abrir(id) {
        abiertos.add(id);
        asegurar(id);
    }
    const alternar = (id) => (abiertos.has(id) ? abiertos.delete(id) : abrir(id));
    const contraerTodo = () => abiertos.clear();

    function filtrar() {
        aplicados.value = activos();
        if (raiz.value === "busqueda") delete niveles.busqueda;
        asegurar(raiz.value);
    }
    function limpiar() {
        Object.keys(filtros).forEach((k) => { filtros[k] = ""; });
        filtrar();
    }

    // Vuelve a pedir lo que se está viendo (p. ej. tras revisar un expediente).
    function recargar(visibles) {
        Object.keys(niveles).forEach((id) => {
            if (visibles.includes(id) || abiertos.has(id)) reintentar(id);
            else delete niveles[id];
        });
    }

    // El árbol abierto aplanado: lo dibujan igual la vista de árbol y la de tabla.
    const filas = computed(() => {
        const salida = [];
        const bajar = (id, profundidad) => {
            const n = niveles[id];
            if (!n) return;
            [...n.fijos, ...n.nodos].forEach((nodo) => {
                const abierto = nodo.tiene_hijos && abiertos.has(nodo.id);
                salida.push({ clave: `${id}>${nodo.id}`, nodo, profundidad, abierto });
                if (abierto) bajar(nodo.id, profundidad + 1);
            });
            const aviso = (clase) => salida.push({ clave: `${id}>${clase}`, aviso: clase, de: id, profundidad });
            if (n.cargando) aviso("cargando");
            else if (n.error) aviso("error");
            else if (!n.fijos.length && !n.nodos.length) aviso("vacio");
            else if (n.pagina < n.paginas) aviso("mas");
        };
        bajar(raiz.value, 0);
        return salida;
    });

    function expandirNivel() {
        filas.value.filter((f) => f.nodo?.tiene_hijos && !f.abierto)
            .slice(0, MAX_EXPANDIR).forEach((f) => abrir(f.nodo.id));
    }

    return {
        niveles, filtros, raiz, filas, sinFuente, asegurar, cargarMas, reintentar, alternar, contraerTodo,
        expandirNivel, filtrar, limpiar, recargar,
    };
}
