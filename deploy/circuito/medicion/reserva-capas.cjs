// #2048 — helper/reservaCapas.js contra el agrupador real (leaflet.markercluster) en una página en blanco, sin sesión
// ni servidor. Uso: node deploy/circuito/medicion/reserva-capas.cjs
const { chromium } = require('/var/www/megaisp/node_modules/playwright');
const fs = require('fs');
const dep = (f) => require.resolve(f, { paths: [process.cwd(), '/var/www/megaisp'] });

(async () => {
    const browser = await chromium.launch();
    const page = await browser.newPage();
    const errores = [];
    page.on('pageerror', (e) => errores.push(e.message));
    await page.setContent('<div id="m" style="width:800px;height:600px"></div>');
    await page.addScriptTag({ path: dep('leaflet/dist/leaflet.js') });
    await page.addScriptTag({ path: dep('leaflet.markercluster/dist/leaflet.markercluster.js') });
    const fuente = fs.readFileSync('resources/js/components/module/mapared/helper/reservaCapas.js', 'utf8').replace('export const', 'window.crearReserva =').replace('window.crearReserva = crearReserva =', 'window.crearReserva =');
    await page.addScriptTag({ content: fuente });
    const r = await page.evaluate(async () => {
        const map = L.map('m', { maxZoom: 19 }).setView([0, 0], 13);
        const grupo = L.markerClusterGroup({ disableClusteringAtZoom: 17, animate: false });
        const reserva = window.crearReserva(grupo);
        map.addLayer(grupo);
        const capas = Array.from({ length: 200 }, (_, i) => L.marker([(i % 20) * 0.0004, Math.floor(i / 20) * 0.0004]));
        capas.push(L.polyline([[0, 0], [0.002, 0.002]]));
        // Igual que en el mapa: al entrar al grupo se aplica la visibilidad en microtarea.
        let visible = false;
        grupo.on('layeradd', (e) => queueMicrotask(() => { if (grupo.hasLayer(e.layer)) reserva.aplicar(e.layer, visible, map); }));
        capas.forEach((c) => c.addTo(grupo));
        const medir = async () => {
            await new Promise((s) => setTimeout(s, 400));
            return { circulos: document.querySelectorAll('.marker-cluster').length, marcadores: document.querySelectorAll('.leaflet-marker-icon').length, grupo: grupo.getLayers().length, dibujadas: reserva.todas().length };
        };
        const apagada = await medir();
        visible = true;
        reserva.todas().forEach((c) => reserva.aplicar(c, true, map));
        const encendida = await medir();
        reserva.todas().forEach((c) => reserva.aplicar(c, false, map));
        map.setZoom(11, { animate: false });
        const otraVez = await medir();
        visible = true;
        reserva.todas().forEach((c) => reserva.aplicar(c, true, map));
        map.setZoom(18, { animate: false });
        const cerca = await medir();
        return { apagada, encendida, otraVez, cerca };
    });
    await browser.close();
    console.log(JSON.stringify(r), errores);
    const limpio = (m) => !m.circulos && !m.marcadores && !m.grupo && m.dibujadas === 201;
    const ok = !errores.length && limpio(r.apagada) && limpio(r.otraVez) && r.encendida.circulos > 0 && r.encendida.grupo === 201 && !r.cerca.circulos && r.cerca.marcadores > 0;
    console.log(ok ? 'PASA' : 'FALLA');
    process.exit(ok ? 0 : 1);
})();
