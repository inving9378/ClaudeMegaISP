// #2084 — ¿un marcador metido al agrupador mientras el mapa vuela se queda sin dibujar (#2082)? Corre con las
// mismas librerías del mapa en una página en blanco: sin servidor, sin sesión y sin escribir.
// Uso: node deploy/circuito/medicion/cluster-vuelo.cjs
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const path = require('path');
const mod = (f) => path.join('/var/www/megaisp/node_modules', f);
const reservaSrc = fs.readFileSync(path.resolve(__dirname, '../../../resources/js/components/module/mapared/helper/reservaCapas.js'), 'utf8')
    .replace('export const crearReserva', 'window.crearReserva');

(async () => {
    const browser = await chromium.launch();
    const page = await browser.newPage({ viewport: { width: 1366, height: 768 } });
    await page.setContent('<style>body{margin:0}#m{width:1366px;height:768px}</style><div id="m"></div>');
    await page.addStyleTag({ path: mod('leaflet/dist/leaflet.css') });
    await page.addScriptTag({ path: mod('leaflet/dist/leaflet.js') });
    await page.addScriptTag({ path: mod('leaflet.markercluster/dist/leaflet.markercluster.js') });
    await page.addScriptTag({ content: reservaSrc });
    const conRepintar = await page.evaluate(() => typeof window.crearReserva(L.markerClusterGroup()).repintar === 'function');
    const casos = [];
    for (const mover of ['flyTo', 'setView']) for (const otros of [0, 200]) for (const demora of [0, 100, 600]) {
        casos.push(await page.evaluate(async ({ mover, otros, demora }) => {
            const espera = (ms) => new Promise((r) => setTimeout(r, ms));
            document.body.innerHTML = '<div id="m"></div>';
            const mapa = L.map('m', { maxZoom: 22 }).setView([19.30, -99.10], 12);
            // mismas opciones que `drawnItems` (helper/mapUtils.js)
            const grupo = L.markerClusterGroup({ spiderfyOnMaxZoom: true, showCoverageOnHover: false, zoomToBoundsOnClick: true, maxClusterRadius: 80, disableClusteringAtZoom: 17 });
            mapa.addLayer(grupo);
            for (let i = 0; i < otros; i++) grupo.addLayer(L.marker([19.30 + (i % 20) * 0.004, -99.10 + Math.floor(i / 20) * 0.004]));
            await espera(500);
            const destino = [19.4012, -99.2034];
            const llego = new Promise((r) => mapa.once('moveend', r));
            mover === 'flyTo' ? mapa.flyTo(destino, 18) : mapa.setView(destino, 18);
            const caja = L.marker(destino, { title: 'caja' });
            if (demora) await espera(demora);
            grupo.addLayer(caja);
            await Promise.race([llego, espera(demora ? 6000 : 8000)]);
            await espera(900);
            const ver = () => !!caja._map && !!caja._icon && document.body.contains(caja._icon);
            const antes = ver();
            const reserva = window.crearReserva(grupo);
            if (reserva.repintar) reserva.repintar(caja);
            await espera(600);
            const r = { mover, otros, demoraMs: demora, dibujadaAlLlegar: antes, trasRepintar: reserva.repintar ? ver() : null, iconos: document.querySelectorAll('img[title="caja"]').length };
            mapa.remove();
            return r;
        }, { mover, otros, demora }));
    }
    console.log(JSON.stringify({ conRepintar }));
    casos.forEach((c) => console.log(JSON.stringify(c)));
    await browser.close();
})();
