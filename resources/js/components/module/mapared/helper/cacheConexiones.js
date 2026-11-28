// #2065 — caché en el navegador de las conexiones completas de un site: se muestran al instante y se revisa en
// segundo plano si cambiaron. Lógica sin Vue, con el almacén y la red inyectados, para probarla en Node.
export const FORMATO_CACHE = 1;
export const claveCache = (siteId) => `mapared-conexiones:${siteId}:v${FORMATO_CACHE}`;

/** IndexedDB (un site grande pesa más de 1 MB: no cabe bien en localStorage). Si falla, es como no tener caché. */
export const almacenNavegador = (base = "mapared-cache", tabla = "conexiones") => {
    let abierta = null;
    const abrir = () => (abierta ??= new Promise((resolve, reject) => {
        const q = window.indexedDB.open(base, 1);
        q.onupgradeneeded = () => q.result.createObjectStore(tabla);
        q.onsuccess = () => resolve(q.result);
        q.onerror = q.onblocked = () => reject(q.error);
    }));
    const operar = async (modo, hacer) => {
        try {
            const bd = await abrir();
            return await new Promise((resolve, reject) => {
                const t = bd.transaction(tabla, modo);
                const q = hacer(t.objectStore(tabla));
                t.oncomplete = () => resolve(q.result ?? null);
                t.onerror = t.onabort = () => reject(t.error);
            });
        } catch (e) {
            return null;
        }
    };
    return {
        leer: (clave) => operar("readonly", (s) => s.get(clave)),
        escribir: (clave, valor) => operar("readwrite", (s) => s.put(valor, clave)),
        borrar: (clave) => operar("readwrite", (s) => s.delete(clave)),
    };
};

/** ¿Esta petición cambia algo que se dibuja? Las consultas por POST (carga, previsualizaciones, preferencias) no. */
export const esEscritura = (config) => {
    const metodo = String(config?.method ?? "get").toLowerCase();
    const url = String(config?.url ?? "");
    return !["get", "head", "options"].includes(metodo) && url.includes("/mapa-red/api/")
        && !/\/layers\/configuration\/|preferencias|previsualiz|preview/i.test(url);
};

/**
 * `pedir(siteId, lote)` → { connections, version } o null; `pedirVersion(siteId)` → texto o null.
 * `generacion` sube con cada invalidación: una respuesta pedida antes de editar no se guarda ni se aplica.
 */
export const crearCacheConexiones = ({ almacen, pedir, pedirVersion }) => {
    let generacion = 0;
    const protegido = async (f) => {
        try {
            return await f();
        } catch (e) {
            return null;
        }
    };
    const leer = async (siteId) => {
        const g = generacion;
        const v = await protegido(() => almacen.leer(claveCache(siteId)));
        return g === generacion && v?.version && Array.isArray(v.conexiones) ? v : null;
    };
    const traer = async (siteId, lote) => {
        const g = generacion;
        const r = await protegido(() => pedir(siteId, lote));
        if (g !== generacion || !Array.isArray(r?.connections)) return null;
        if (r.version) await protegido(() => almacen.escribir(claveCache(siteId), { version: r.version, conexiones: r.connections }));
        return r.connections;
    };
    /** Conexiones nuevas si el servidor tiene otra versión; null si lo guardado sigue vigente (o no se pudo saber). */
    const refrescar = async (siteId, lote, version) => {
        const actual = await protegido(() => pedirVersion(siteId));
        return actual && actual !== version ? traer(siteId, lote) : null;
    };
    const invalidar = (siteId) => {
        generacion++;
        return protegido(() => almacen.borrar(claveCache(siteId)));
    };
    return { leer, traer, refrescar, invalidar };
};

/**
 * «Ver conexiones»: con caché pinta lo guardado sin esperar al servidor y compara después (`refresco`);
 * sin ella pide el lote completo una vez y lo guarda. `mostrar` pide lo que aún falte y hace visibles todas.
 * `sigue()` = el mismo site sigue abierto.
 */
export const mostrarConCache = async ({ cache, siteId, lote, aplicar, mostrar, sigue }) => {
    const guardada = await cache.leer(siteId);
    const conexiones = guardada ? guardada.conexiones : await cache.traer(siteId, lote);
    if (!sigue()) return { desdeCache: !!guardada, refresco: Promise.resolve(false) };
    if (conexiones) aplicar(conexiones, { soloLigeras: !!guardada });
    await mostrar();
    const refresco = !guardada
        ? Promise.resolve(false)
        : cache.refrescar(siteId, lote, guardada.version).then((nuevas) => {
              if (!nuevas || !sigue()) return false;
              aplicar(nuevas, { soloLigeras: false });
              return true;
          });
    return { desdeCache: !!guardada, refresco };
};
