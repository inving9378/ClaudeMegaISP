// node --test tests/js/colorPrincipal.test.mjs
// #2066: el color principal sale de una sola fuente y no queda morado escrito a mano fuera de la
// lista de excepciones (colores con significado, categorías y marcas).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';

const raiz = new URL('../../', import.meta.url).pathname;
const leer = (ruta) => readFileSync(raiz + ruta, 'utf8');

const bloques = (css) => {
    const [claro, oscuro] = css.replace(/\/\*[\s\S]*?\*\//g, '').split('[data-layout-mode="dark"]');
    const vars = (t) => Object.fromEntries([...t.matchAll(/(--mn-[\w-]+):\s*([^;]+);/g)].map((m) => [m[1], m[2].trim()]));
    return { claro: vars(claro), oscuro: vars(oscuro) };
};

const contraste = (a, b) => {
    const luz = (hex) => [1, 3, 5]
        .map((i) => parseInt(hex.slice(i, i + 2), 16) / 255)
        .map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4))
        .reduce((s, c, i) => s + c * [0.2126, 0.7152, 0.0722][i], 0);
    const [x, y] = [luz(a), luz(b)].sort((m, n) => n - m);
    return (x + 0.05) / (y + 0.05);
};

test('el token principal vale #1E88E5 y la paleta aprobada está completa', () => {
    assert.match(leer('public/assets/css/tema-color.css'), /@import url\("paleta-azul\.css"\);/);
    const { claro } = bloques(leer('public/assets/css/paleta-azul.css'));
    assert.equal(claro['--mn-principal'], '#1E88E5');
    assert.equal(claro['--mn-principal-claro'], '#64B5F6');
    assert.equal(claro['--mn-principal-suave'], '#DCEEFC');
    assert.equal(claro['--mn-sobre-suave'], '#0C447C');
});

test('las dos paletas definen las mismas variables (regresar al morado es una línea)', () => {
    const azul = bloques(leer('public/assets/css/paleta-azul.css'));
    const morado = bloques(leer('public/assets/css/paleta-morado.css'));
    for (const modo of ['claro', 'oscuro']) {
        assert.deepEqual(Object.keys(morado[modo]).sort(), Object.keys(azul[modo]).sort(), modo);
    }
});

test('contraste AA de texto, y del modo oscuro', () => {
    const { claro, oscuro } = bloques(leer('public/assets/css/paleta-azul.css'));
    assert.ok(contraste(claro['--mn-principal-texto'], '#FFFFFF') >= 4.5);
    assert.ok(contraste(claro['--mn-sobre-suave'], claro['--mn-principal-suave']) >= 4.5);
    // Claro: blanco sobre el principal aprobado da 3.68 → cumple componente (3:1), no texto normal.
    assert.ok(contraste('#FFFFFF', claro['--mn-principal']) >= 3);
    assert.ok(contraste('#FFFFFF', oscuro['--mn-principal']) >= 4.5);
    assert.ok(contraste(oscuro['--mn-sobre-suave'], oscuro['--mn-principal-suave']) >= 4.5);
    for (const fondo of ['#0A0A0A', '#1A1A1A', '#313533']) {
        assert.ok(contraste(oscuro['--mn-principal-texto'], fondo) >= 4.5, fondo);
    }
    assert.ok(contraste(oscuro['--mn-principal'], '#1A1A1A') >= 3);
});

test('las hojas que se sirven ya no traen el morado del tema', () => {
    for (const hoja of ['app.min.css', 'bootstrap.min.css', 'preloader.min.css']) {
        assert.doesNotMatch(leer('public/assets/css/' + hoja), /#5156be|81, ?86, ?190/i, hoja);
    }
    assert.match(leer('app/Modules/Core/Layout/views/head.blade.php'), /assets\/css\/tema-color\.css/);
});

// Archivos donde un morado se queda a propósito, con su motivo.
const EXCEPCIONES = {
    // Paleta de regreso.
    'public/assets/css/paleta-morado.css': 'paleta anterior',
    // Colores con nombre de la plantilla (--bs-purple / --bs-indigo) y hojas sin cargar.
    'public/assets/css/app.css': 'sin cargar', 'public/assets/css/app-rtl.min.css': 'sin cargar',
    'public/assets/css/bootstrap.css': 'sin cargar', 'public/assets/css/bootstrap-rtl.min.css': 'sin cargar',
    'public/assets/css/preloader.css': 'sin cargar', 'public/assets/css/preloader-rtl.min.css': 'sin cargar',
    'resources/sass/_variables.scss': 'color con nombre $purple',
    // #2445 — colores puestos a propósito:
    // JARVIS: solo respaldo dentro de var(--mn-principal, …) para instalaciones sin la paleta (f27009030).
    'resources/js/components/ia/IaChatFloat.vue': 'respaldo de var() sin paleta',
    // Campañas/Blaster: paleta categórica validada (8 colores, uno por campaña); el morado es uno de ellos (d60f015a5).
    'resources/js/components/module/cobranza/colores.js': 'paleta categórica de campañas',
    // Código de fibra, mapa y diagramas: el color significa algo.
    'resources/data/colores-fibra.json': 'código de fibra',
    'resources/js/components/module/mapared/LeafletMapRed.vue': 'mapa',
    'resources/js/components/module/mapared/helper/colorCajas.js': 'mapa',
    'resources/js/components/module/mapared/helper/cajaServicio.js': 'mapa',
    'resources/js/components/module/mapared/helper/mapUtils.js': 'mapa',
    'resources/js/components/module/maps/helper/mapUtils.js': 'mapa',
    'resources/js/components/module/mapared/helper/entradasOdf.js': 'colores por troncal',
    'resources/js/components/module/mapared/helper/rejillasSite.js': 'colores por cable',
    'resources/js/components/module/mapared/helper/lamparas.js': 'colores por lámpara',
    'resources/js/components/module/mapared/helper/planoCaja.js': 'plano de caja',
    'resources/js/components/module/mapared/helper/rutaLuz.js': 'colores por nivel',
    'resources/js/components/module/mapared/helper/rutasEncendidasMapa.js': 'colores por ruta',
    'resources/js/components/module/mapared/components/formulario/muestras.js': 'selector de color del usuario',
    'app/Modules/Addons/Talento/migrations/2026_11_03_120000_add_color_to_talento_work_order_types.php': 'color por tipo de orden (dato)',
    // #3240 — FO288 es un color de la leyenda de tamaños de cable: dato con significado, editable desde la app (migración ya aplicada).
    'app/Modules/Addons/MapaRed/migrations/2026_12_16_180000_create_mapared_colores_tamano_table.php': 'color por tamaño de cable (dato editable)',
    // Series y categorías que necesitan distinguirse entre sí, o marcas de terceros.
    'app/Modules/Addons/PortalCliente/Support/AparienciaCatalogo.php': 'tema «Violeta» que elige el usuario',
    'app/Modules/Core/Layout/views/mobile-nav.blade.php': 'color por módulo',
    'app/Modules/Addons/Seguridad/Services/Servicios.php': 'categoría de servicio (VoIP) que debe distinguirse del azul de Web',
    'app/Modules/Addons/Payments/views/whatsapp-comprobantes.blade.php': 'tipo de archivo',
    'resources/sass/app.scss': 'estado «futura» de tareas',
    'resources/js/components/admin/ModuleVisibilityConfig.vue': 'vista previa por ubicación',
    'resources/js/components/module/client/statistics/dedicado/formato.js': 'serie de gráfica',
    'resources/js/components/module/hub/IntegrationsHubView.vue': 'color por proveedor',
    'resources/js/components/module/ia/IAConfiguracion.vue': 'color por categoría',
    'resources/js/components/module/megafamilia/MegaFamiliaUbicaciones.vue': 'color por perfil',
    'resources/js/components/module/marketing/MarketingCampaigns.vue': 'canal Instagram',
    'resources/js/components/module/marketing/MarketingCampaignShow.vue': 'canal Instagram',
    'resources/js/components/module/vendors/graphics/RankingSale.vue': 'serie de gráfica',
    'resources/js/components/module/vendors/statistics/RankingSale.vue': 'serie de gráfica',
    'resources/js/components/module/vendors/statistics/MediumSale.vue': 'serie de gráfica',
    'resources/js/components/module/warroom/meeting/MeetingSetup.vue': 'color por plantilla',
    'resources/js/components/module/warroom/views/ViewResumen.vue': 'serie de gráfica',
    'resources/js/components/module/warroom/views/WarroomLineSeries.vue': 'serie de gráfica',
};

const esMorado = (r, g, b) => {
    const [max, min] = [Math.max(r, g, b) / 255, Math.min(r, g, b) / 255];
    const l = (max + min) / 2;
    if (max === min || l <= 0.08 || l >= 0.97) return false;
    const d = max - min;
    const s = d / (l > 0.5 ? 2 - max - min : max + min);
    const [R, G, B] = [r / 255, g / 255, b / 255];
    const h = 60 * (max === R ? ((G - B) / d + 6) % 6 : max === G ? (B - R) / d + 2 : (R - G) / d + 4);
    return s >= 0.25 && h >= 242 && h <= 295;
};

// El morado del tema anterior y sus matices índigo caen por debajo de ese rango de tono.
const TEMA_ANTERIOR = /#(5156be|4549a2|414598|5b5fc7|6366f1|4f46e5|4338ca|667eea|eef2ff|e0e7ff|c7d2fe|a5b4fc|818cf8)\b/i;

const moradosDe = (texto, conClases) => {
    const hallados = [];
    for (const [t, h] of texto.matchAll(/#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})(?:[0-9a-fA-F]{2})?\b/g)) {
        if (h.length === 3 && /^\d+$/.test(h)) continue; // «#442» es un número de item, no un color
        const c = h.length === 3 ? [...h].map((x) => x + x).join('') : h;
        if (esMorado(...[0, 2, 4].map((i) => parseInt(c.slice(i, i + 2), 16))) || TEMA_ANTERIOR.test(t)) hallados.push(t);
    }
    for (const m of texto.matchAll(/rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})/g)) {
        if (esMorado(+m[1], +m[2], +m[3])) hallados.push(m[0] + ')');
    }
    if (conClases) hallados.push(...(texto.match(/(?:color|text-color)="(?:deep-purple|purple)(?:-\d+)?"|\b(?:bg|text)-(?:deep-purple|purple)(?:-\d+)?\b/g) || []));
    return hallados;
};

test('no queda morado escrito a mano fuera de las excepciones', () => {
    const archivos = execFileSync('git', ['ls-files', 'resources', 'app', 'public/assets/css', 'config'], { cwd: raiz, maxBuffer: 1 << 26 })
        .toString().split('\n')
        .filter((f) => /\.(vue|js|css|scss|php|svg|json)$/.test(f))
        // Demos de la plantilla que ninguna vista carga.
        .filter((f) => !f.startsWith('resources/js/pages/'));
    const fuera = archivos
        .filter((f) => !EXCEPCIONES[f])
        .map((f) => [f, moradosDe(leer(f), /\.(vue|php)$/.test(f))])
        .filter(([, m]) => m.length)
        .map(([f, m]) => `${f}: ${[...new Set(m)].join(' ')}`);
    assert.deepEqual(fuera, []);
});
