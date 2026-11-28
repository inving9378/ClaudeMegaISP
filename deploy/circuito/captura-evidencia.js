// #1819 — captura PNGs de una URL local con el Chromium headless de node_modules/playwright.
// Uso: node captura-evidencia.js <baseUrl> <carpetaSalida> <ruta1> [ruta2 ...]
// Opcional: STORAGE_STATE=/ruta/estado.json (sesión de un usuario TEMPORAL de pruebas).
const { chromium } = require('playwright');
const path = require('path');

(async () => {
  const [base, salida, ...rutas] = process.argv.slice(2);
  if (!base || !salida || !rutas.length) { console.error('uso: <base> <salida> <rutas...>'); process.exit(2); }
  const browser = await chromium.launch();
  const ctx = await browser.newContext({
    viewport: { width: 1366, height: 800 },
    ...(process.env.STORAGE_STATE ? { storageState: process.env.STORAGE_STATE } : {}),
  });
  const page = await ctx.newPage();
  let fallos = 0;
  for (const [i, ruta] of rutas.entries()) {
    const archivo = path.join(salida, `captura-${String(i + 1).padStart(2, '0')}.png`);
    try {
      await page.goto(base + ruta, { waitUntil: 'networkidle', timeout: 45000 });
      await page.screenshot({ path: archivo, fullPage: false });
      console.log(`OK\t${ruta}\t${archivo}`);
    } catch (e) { fallos++; console.log(`FALLO\t${ruta}\t${e.message.split('\n')[0]}`); }
  }
  await browser.close();
  process.exit(fallos === rutas.length ? 1 : 0);
})();
