# Mapa de Red — guion de pruebas de navegador (M1.2, item #1319, fase 2 de #1247)

Guion para medir, con un navegador real, lo que la línea base de #1317 no pudo medir (ese ejecutor no tenía Chrome).
Se ejecuta por terminal con Chrome/Playwright, **solo lectura**, contra **dev** (`http://192.168.105.11`). Nunca contra prod.

## Reglas
- Solo dev. Cuenta de prueba (`prueba_admin`, rol con `mapa_red_view`); la contraseña se pide en sesión, **no se escribe aquí**.
- Solo lectura: no guardar, mover, borrar ni editar nada. No pulsar «Guardar», «Eliminar», ni arrastrar capas.
- Medir 5 corridas por paso y anotar la **mediana**. Anotar también el `st` (CPU robada) de `vmstat 1 2` en cada corrida (dev tiene steal alto, ver #1317).
- Dos modos: **frío** (caché del navegador vacía, `Cache-Control` ignorado: contexto nuevo) y **caliente** (segunda carga).
- Chrome headless con DevTools Protocol (o `node_modules/playwright`): usar `page.on('response')` para sumar KB por petición (`content-length` o `encodedDataLength`) y `performance.now()` para tiempos.

## Pasos y qué medir

| # | Paso | Acción | Se considera terminado cuando | Peticiones esperadas | Meta (de #1247) |
|---|------|--------|-------------------------------|----------------------|-----------------|
| 1 | Abrir el mapa | `goto /mapa-red` | Mapa Leaflet visible y sin spinner de carga; capas pintadas | `GET /mapa-red`, `/mapa-red/api/projects`, `/layers`, `/cobertura/capa` | <500 KB y <15 SQL totales; tiempo hasta mapa usable |
| 2 | Buscar cliente | Escribir un nombre/ID de cliente de prueba en el buscador (≥3 letras) y esperar resultados | Lista de resultados visible | `GET /mapa-red/api/buscar?q=…` (1 sola petición por búsqueda) | 1 petición, <6 SQL |
| 3 | Abrir una caja | Clic en un marcador de caja de servicio (NAP) | Diálogo/ficha de caja abierto con puertos | `GET /service-box/{id}/potencia`, `GET /layers/{id}/resumen` | <10 SQL, <50 KB, <500 ms |
| 4 | Encender lámpara | En la ficha, sobre un puerto con cliente, pulsar el botón de lámpara | Línea ámbar (recorrido cliente→OLT) dibujada y mapa encuadrado; si queda incompleto, aviso con el punto de corte | `GET /mapa-red/api/lampara/cliente/{id}` | <10 SQL |
| 5 | Volver | Cerrar la ficha / limpiar el trazo y regresar a la vista inicial | Sin diálogo abierto, sin línea ámbar, mapa responde a zoom | ninguna petición nueva de peso | sin fugas: la memoria JS no crece entre corridas |
| 6 | Mover / zoom | Un zoom in y un arrastre del mapa | Capas se redibujan | 1 petición por movimiento, cancela la anterior | 1 petición |

Elegir los datos de prueba antes de empezar (cliente con servicio y caja asignada; si no hay, anotar «sin dato» en el paso 3–4, no inventar). En dev hay datos falsos (apellidos PRUEBA/DEMO); `mapared_enlaces_servicio` estaba vacía en #1317, así que el paso 4 puede dar «recorrido incompleto»: eso también se registra.

## Qué registrar (en `docs/bitacora/<fecha>-item-1319.md` o el item que ejecute)
Una tabla por corrida: paso, mediana de ms (frío/caliente), nº de peticiones, KB transferidos, steal %, y observaciones (errores de consola, avisos `DEPRECATED`, parpadeos). Comparar contra la tabla «hoy vs meta» de `docs/bitacora/2026-11-11-item-1247.md`.

## Esqueleto ejecutable (Playwright, solo lectura)
```js
// node guion.js  — la sesión (cookie) se inyecta desde fuera; no hay credenciales aquí.
const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const ctx = await b.newContext({ storageState: process.env.MAPA_STATE });
  const p = await ctx.newPage(); let kb = 0, n = 0;
  p.on('response', async r => { n++; kb += Number(r.headers()['content-length'] || 0) / 1024; });
  const t0 = Date.now(); await p.goto('http://192.168.105.11/mapa-red', { waitUntil: 'networkidle' });
  console.log('paso1', Date.now() - t0, 'ms', n, 'peticiones', kb.toFixed(0), 'KB');
  // pasos 2–6: localizar con p.getByPlaceholder / clics sobre marcadores y repetir el patrón anterior
  await b.close();
})();
```
