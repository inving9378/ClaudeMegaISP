// spa-nav.js — Interceptor de navegación SPA (Paso 3B-3)
//
// ROLLBACK: cambia SPA_ENABLED a false para volver a recarga completa al instante.

import { refreshIsEdit, setSpaTargetUrl } from "./hook/comunValues";

const SPA_ENABLED = true;

// Vistas con @push('scripts') propios: entrar O salir → recarga completa.
// Usar prefijos; startsWith() cubre sub-rutas dinámicas (/{id}, etc.).
// Item #137: /embajadores/video y /embajadores/metrics migradas a
// @push('scripts-spa') (re-ejecución controlada) → ya no necesitan blacklist.
// Las 2 restantes (mapas, administracion/documentation/documentation_content)
// quedan pendientes de migrar por separado (scripts con librerías/estado global).
const SPA_BLACKLIST = [
    '/logout',
    '/talento/portal',
    '/olts/mapa-red',
    // Interruptores de conciliación: usa @push('scripts') propio (fuera de #init-vue)
    // que spa-nav no re-ejecuta al intercambiar → full-load para que los toggles monten.
    '/finanzas/conciliacion-config',
    // Vendedores → Prospectos: el servidor redirige a la pantalla de cada quien (?tab=prospectos o el CRM);
    // con carga completa la barra muestra la dirección final y el panel lee su pestaña.
    '/vendedores/prospectos',
];

// ─── helpers ─────────────────────────────────────────────────────────────────

function normPath(url) {
    try {
        return new URL(url, window.location.origin).pathname;
    } catch (_) {
        return null;
    }
}

function isBlacklisted(url) {
    const path = normPath(url);
    if (!path) return false;
    return SPA_BLACKLIST.some(prefix =>
        path === prefix ||
        path.startsWith(prefix + '/') ||
        path.startsWith(prefix + '?')
    );
}

function isGated(url) {
    // Todas las rutas del mismo origen son SPA, salvo la blacklist
    return !isBlacklisted(url);
}

// ─── prefetch on hover (sidebar) ───────────────────────────────────────────
// Item #138: al hacer hover sobre un link del sidebar, se dispara el fetch
// en segundo plano (debounce 100ms) y se cachea la respuesta un rato corto.
// spaNavigate() reutiliza esa respuesta si el click llega antes/después de
// que termine, en vez de repetir la petición.

const PREFETCH_TTL_MS = 15000;
const prefetchCache = new Map(); // path -> { promise, expires }
let hoverTimer = null;
let hoverHref = null;

function prefetchUrl(url) {
    const path = normPath(url);
    if (!path) return;
    if (path === normPath(window.location.href)) return; // ya estamos aquí
    if (isBlacklisted(url) || !isGated(url)) return;

    const cached = prefetchCache.get(path);
    if (cached && cached.expires > Date.now()) return; // ya en cache o en vuelo

    const promise = fetch(url, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
    }).then((resp) => {
        if (!resp.ok) throw new Error('HTTP ' + resp.status);
        return resp.text();
    }).catch((err) => {
        prefetchCache.delete(path); // no cachear fallos
        throw err;
    });

    prefetchCache.set(path, { promise, expires: Date.now() + PREFETCH_TTL_MS });
}

function isPrefetchableLink(link) {
    if (!link) return false;
    const rawHref = link.getAttribute('href');
    if (!rawHref || rawHref.charAt(0) === '#') return false;
    if (/^(javascript:|mailto:|tel:)/i.test(rawHref)) return false;
    if (link.target || link.hasAttribute('download')) return false;
    try {
        if (new URL(link.href, window.location.origin).origin !== window.location.origin) return false;
    } catch (_) {
        return false;
    }
    return true;
}

function handleSidebarHover(e) {
    if (!SPA_ENABLED) return;
    const link = e.target.closest('#sidebar-menu a[href]');
    if (!link || !isPrefetchableLink(link)) return;

    if (hoverHref === link.href) return; // debounce ya corriendo/cumplido para este link
    hoverHref = link.href;
    clearTimeout(hoverTimer);
    hoverTimer = setTimeout(() => prefetchUrl(link.href), 100);
}

document.addEventListener('mouseover', handleSidebarHover, { passive: true });

function showLoader() {
    let el = document.getElementById('__spa-loader');
    if (!el) {
        el = document.createElement('div');
        el.id = '__spa-loader';
        el.style.cssText = [
            'position:fixed', 'top:0', 'left:0',
            'width:0', 'height:3px',
            'background:#0d6efd', 'z-index:99999',
            'transition:width 250ms ease,opacity 400ms ease',
            'pointer-events:none',
        ].join(';');
        document.body.appendChild(el);
    }
    el.style.opacity = '1';
    el.style.width = '0';
    requestAnimationFrame(() => { el.style.width = '70%'; });
    return el;
}

function finishLoader(el) {
    if (!el) return;
    el.style.width = '100%';
    setTimeout(() => {
        el.style.opacity = '0';
        setTimeout(() => { el.style.width = '0'; }, 400);
    }, 200);
}

// ─── re-ejecución controlada de @push('scripts-spa') (item #137) ─────────────
//
// #stack('scripts') vive FUERA de #init-vue → spa-nav nunca lo ve (ni la red de
// seguridad de scripts inline lo detecta). Vistas rescatadas de SPA_BLACKLIST
// migran su <script> a @push('scripts-spa'), que master.blade.php renderiza en
// un contenedor propio (#__spa-scripts) también fuera de #init-vue. En cada
// navegación SPA: se borra la instancia anterior (si la hubo) y se re-crean los
// <script> del contenedor nuevo vía createElement (innerHTML NO ejecuta scripts;
// crear+adjuntar sí) — así el script corre limpio contra el DOM recién montado,
// sin listeners duplicados de la vista previa.
function reexecuteSpaScripts(doc) {
    document.getElementById('__spa-scripts')?.remove();

    const source = doc.querySelector('#__spa-scripts');
    if (!source) return;

    // #2575: también los <style> de la vista (en #init-vue Vue los descartaba).
    const scripts = source.querySelectorAll('script, style');
    if (!scripts.length) return;

    const container = document.createElement('div');
    container.id = '__spa-scripts';
    container.style.display = 'none';
    document.body.appendChild(container);

    scripts.forEach((old) => {
        const fresh = document.createElement(old.tagName.toLowerCase());
        Array.from(old.attributes).forEach((attr) => fresh.setAttribute(attr.name, attr.value));
        fresh.textContent = old.textContent;
        container.appendChild(fresh);
    });
}

// ─── librerías declaradas por la página (fuera de #init-vue) ────────────────
//
// El swap solo reemplaza #init-vue: el <head> y los <script> de vendor-scripts
// se quedan como los dejó el primer full-load. Pero cada página de módulo
// declara ahí sus propias librerías (tabla `packages` vía IncludeLibraryTrait:
// choices.min.css, select2, bootstrap-multiselect, DataTables, CKEditor…) y el
// Dashboard no trae ninguna. Sin esta revisión, entrar por el menú desde el
// Dashboard a /cliente/crear montaba los selects de Choices.js sin su CSS (la
// lista de opciones salía impresa en línea) hasta recargar la página.

// URLs absolutas de hojas de estilo y scripts externos que declara `root`.
// Excluye <noscript> (DOMParser parsea sin scripting y sí los convierte en
// elementos) y #__spa-scripts (lo re-ejecuta reexecuteSpaScripts).
function pageAssetUrls(root, baseUrl) {
    const urls = new Set();
    root.querySelectorAll('link[href], script[src]').forEach((el) => {
        if (el.closest('noscript, #__spa-scripts')) return;
        if (el.tagName === 'LINK') {
            const rel = (el.getAttribute('rel') || '').toLowerCase().split(/\s+/);
            const isStyle = rel.includes('stylesheet')
                || (rel.includes('preload') && (el.getAttribute('as') || '').toLowerCase() === 'style');
            if (!isStyle) return;
        }
        const raw = el.getAttribute(el.tagName === 'LINK' ? 'href' : 'src');
        try {
            urls.add(new URL(raw, baseUrl).href);
        } catch (_) {
            // URL inválida: no se puede cargar ni comparar
        }
    });
    return urls;
}

// Librerías que la página destino necesita y esta pestaña todavía no cargó.
function missingPageAssets(doc, url) {
    const loaded = pageAssetUrls(document, document.baseURI);
    return [...pageAssetUrls(doc, url)].filter((asset) => !loaded.has(asset));
}

// ─── overlay mientras carga ───────────────────────────────────────────────────

function dimContainer(container) {
    container.style.transition = 'opacity 100ms';
    container.style.opacity = '0.55';
    container.style.pointerEvents = 'none';
}

function undimContainer(container) {
    container.style.transition = '';
    container.style.opacity = '';
    container.style.pointerEvents = '';
}

// ─── core navigation ─────────────────────────────────────────────────────────

async function spaNavigate(url, pushState) {
    const container = document.querySelector('#init-vue');
    if (!container) {
        window.location.href = url;
        return;
    }

    const loader = showLoader();
    dimContainer(container);

    try {
        // 1. Fetch PRIMERO (o reutiliza el prefetch de hover si ya está en vuelo/listo)
        //    — el contenido viejo permanece visible mientras carga
        const path = normPath(url);
        const prefetched = path && prefetchCache.get(path);
        if (prefetched) prefetchCache.delete(path); // se consume, nunca stale en un 2do click
        const html = prefetched
            ? await prefetched.promise
            : await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            }).then((resp) => {
                if (!resp.ok) throw new Error('HTTP ' + resp.status);
                return resp.text();
            });

        // 2. Parsear y extraer contenido
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const newContent = doc.querySelector('#init-vue');
        if (!newContent) throw new Error('No #init-vue en respuesta del servidor');

        // Red de seguridad: vistas con <script> inline no inventariadas → recarga completa
        if (newContent.querySelector('script')) {
            console.warn('[spa-nav] <script> en #init-vue de', url, '— recarga completa');
            throw new Error('scripts en contenido, recarga requerida');
        }

        // 2.5 La página destino declara CSS/JS que esta pestaña aún no cargó → recarga
        // completa (el swap no trae <head> ni vendor-scripts; ver missingPageAssets).
        // Una vez cargadas, las navegaciones siguientes vuelven a ser SPA.
        const missingAssets = missingPageAssets(doc, url);
        if (missingAssets.length) {
            console.warn('[spa-nav] librerías faltantes para', url, missingAssets, '— recarga completa');
            throw new Error('librerías de página faltantes, recarga requerida');
        }

        // 3. Actualizar título de pestaña
        const newTitle = doc.querySelector('title');
        if (newTitle) document.title = newTitle.textContent;

        // 3.4 Refrescar el token CSRF desde el <head> de la respuesta (Capa 2a del
        // fix 419 multi-pestaña). El <meta> y axios.defaults se congelan en el primer
        // full-load (viven fuera de #init-vue); cada respuesta trae un <meta> fresco.
        // Copiarlo al meta vivo + axios.defaults mantiene el token al día en la pestaña
        // activa, previniendo el 419 antes de que ocurra. Defensivo: no bloquea nav.
        try {
            const freshMeta = doc.querySelector('meta[name="csrf-token"]');
            const token = freshMeta && freshMeta.getAttribute('content');
            if (token) {
                const liveMeta = document.querySelector('meta[name="csrf-token"]');
                if (liveMeta) liveMeta.setAttribute('content', token);
                if (window.axios) window.axios.defaults.headers.common['X-CSRF-TOKEN'] = token;
            }
        } catch (e) {
            console.warn('[spa-nav] refresco de token CSRF falló (no bloquea navegación):', e);
        }

        // 3.5 Limpieza de modales/backdrops huérfanos (#111 Fase 1 → fix raíz de #126).
        // Bootstrap ancla el .modal-backdrop a <body>; al navegar con un modal abierto,
        // el innerHTML de abajo se lleva el modal pero el backdrop sobrevive y deja la
        // pantalla en gris e inclickeable. Lo cerramos ANTES del unmount/swap.
        // Defensivo: un fallo aquí NUNCA debe impedir la navegación.
        try {
            document.querySelectorAll('.modal.show').forEach((modalEl) => {
                const inst = window.bootstrap?.Modal?.getInstance(modalEl);
                if (inst) {
                    inst.hide();
                } else {
                    modalEl.classList.remove('show');
                    modalEl.style.display = '';
                }
            });
            // Backdrops huérfanos (los que el hide() async no alcanzó a quitar antes del swap)
            document.querySelectorAll('.modal-backdrop').forEach((b) => b.remove());
            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('padding-right');
        } catch (e) {
            console.warn('[spa-nav] limpieza de modales falló (no bloquea navegación):', e);
        }

        // 4. Desmontar (solo si el fetch fue exitoso — limpia portales Teleport Quasar)
        if (window.__megaVueApp) {
            window.__megaVueApp.unmount();
            window.__megaVueApp = null;
        }

        // 5. Flash a opacidad 0 → swap → fade in
        container.style.transition = 'opacity 60ms';
        container.style.opacity = '0';
        container.innerHTML = newContent.innerHTML;

        // 5.5 Refrescar isEdit ANTES de remontar, con la URL destino (no
        // window.location.href — todavía no se actualiza aquí para una
        // navegación hacia adelante, el pushState pasa hasta el paso 9). Así
        // los componentes que se monten en el paso 6 ya ven el valor correcto
        // desde su primer render (ver hook/comunValues.js).
        refreshIsEdit(url);
        setSpaTargetUrl(url);

        // 6. Re-montar app de contenido
        if (typeof window.createMainApp === 'function') {
            window.createMainApp();
        }

        // 6.5 Re-ejecutar scripts opt-in de la vista nueva (item #137). Defensivo:
        // un fallo aquí nunca debe impedir la navegación.
        try {
            reexecuteSpaScripts(doc);
        } catch (e) {
            console.warn('[spa-nav] re-ejecución de scripts-spa falló (no bloquea navegación):', e);
        }

        // 7. Fade in del contenido nuevo
        requestAnimationFrame(() => {
            container.style.transition = 'opacity 120ms';
            container.style.opacity = '1';
            container.style.pointerEvents = '';
        });

        // 8. Actualizar link activo en sidebar
        if (typeof window.__updateSidebarActiveLink === 'function') {
            window.__updateSidebarActiveLink(url);
        }

        // 9. Push history (solo en navegación hacia adelante)
        if (pushState) {
            history.pushState({ spa: true, url }, '', url);
        }
        // La URL ya es la real: los lectores vuelven a window.location.
        setSpaTargetUrl(null);

        // 10. Reset de scroll
        window.scrollTo(0, 0);

    } catch (err) {
        setSpaTargetUrl(null);
        undimContainer(container);
        console.warn('[spa-nav] fallback a recarga completa:', err.message);
        window.location.href = url;
        return;
    } finally {
        finishLoader(loader);
    }
}

// ─── event listeners ─────────────────────────────────────────────────────────

function handleClick(e) {
    if (!SPA_ENABLED) return;

    // Modificadores / botón no-izquierdo → comportamiento nativo del navegador
    if (e.defaultPrevented) return;
    if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;

    const link = e.target.closest('a[href]');
    if (!link) return;

    // Saltar: data-spa-skip en el link o en cualquier ancestro (ej. forms)
    if (e.target.closest('[data-spa-skip]')) return;
    // Saltar: togglers de Bootstrap (pill, tab, collapse, modal, dropdown, offcanvas)
    // en el link o cualquier ancestro → dejar que Bootstrap los maneje.
    if (e.target.closest('[data-bs-toggle]')) return;

    // href crudo: anclas de fragmento y esquemas no navegables → no interceptar
    const rawHref = link.getAttribute('href');
    if (!rawHref || rawHref.charAt(0) === '#') return;
    if (/^(javascript:|mailto:|tel:)/i.test(rawHref)) return;

    if (link.target) return;              // cualquier target (_blank, _self explícito, frames)
    if (link.hasAttribute('download')) return;
    try {
        if (new URL(link.href).origin !== window.location.origin) return;
    } catch (_) { return; }

    // Blacklist: URL destino O URL actual → recarga completa (entrar y salir)
    if (isBlacklisted(link.href) || isBlacklisted(window.location.href)) return;

    if (!isGated(link.href)) return;

    e.preventDefault();
    spaNavigate(link.href, true);
}

function handlePopState() {
    if (!SPA_ENABLED) return;
    const url = window.location.href;
    if (isBlacklisted(url)) return;
    if (!isGated(url)) return;
    spaNavigate(url, false);
}

document.addEventListener('click', handleClick);
window.addEventListener('popstate', handlePopState);

// Expuesto para llamadas manuales / debug en consola
window.__spaNavigate = spaNavigate;
