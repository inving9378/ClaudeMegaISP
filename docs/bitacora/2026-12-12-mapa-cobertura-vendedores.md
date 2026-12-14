## 2026-12-12 15:47 — Cobertura para vendedores y mapa de trabajo de planta externa aparte (app 1.61)

**Pedido:** plática de la dirección (10-dic, retomada hoy): la cobertura de la red «es para vendedores y para
técnicos», y planta externa debe trabajar en un mapa aparte dentro de la app para no tocar el Mapa de red ni
llenarlo de marcadores. Opción elegida hoy: dos pestañas. El módulo viejo «Mapas» **no** se retira todavía.

**Lo que había:** lo que planta externa hace en la app (pines, carpetas, rutas, órdenes) ya vivía en tablas de
Talento; la app solo LEE `mapared_layers` (MapaCampoService::red) y nunca escribe en el Mapa de red. Todo salía en
una sola pestaña «Mapa», con la red debajo y los marcadores encima, y solo la veían planta externa y encargados.

**Servidor (rama feat/mapa-cobertura-vendedores):**
- `MapaCampoService::veCobertura` = veMapa o vendedor (`PermisosApp::prospecta`).
- `GET /talento/api/mapa/red` lo abre veCobertura; carpetas, pines y `/mapa/ordenes` siguen solo con veMapa.
- `redPara`: el vendedor recibe solo el halo (sin rutas, sin cajas, sin zonas), aunque tenga órdenes.
- `/me`: `app.cobertura` y `es_planta_externa` (nombre de la pestaña de trabajo). Las apps viejas los ignoran.
- Pruebas: `MapaCarpetasAppTest` 12/12 (una nueva) y `PermisosAppProspectosTest` 3/3, en megaisp_test.

**App 1.61 (TalentoEquipo, rama feat/1.61-cobertura-y-planta-externa):**
- Pestaña nueva «Cobertura» (CoberturaScreen): el Mapa de red solo para ver; dejar presionado no pone nada.
- La pestaña de siempre queda como mapa de trabajo: «P. externa» (o «Mi gente» para el encargado de otra área), con
  la red apagada como fondo y un interruptor en «Capas y colores» que se recuerda.
- Falta compilar el APK (lo corre David con `npm run build:apk`) y dar de alta la 1.61 en dev.

## 2026-12-14 06:56 — App 1.61 compilada y dada de alta en dev

- APK compilado (versionCode 161 / versionName 1.61, 56,932,582 bytes; el paquete trae la pantalla «Cobertura»).
- Copiado a `public/downloads/meganetV161.apk` (se sirve desde dev.meganett.com.mx/downloads).
- Migración `2026_12_14_070000_registra_app_talento_161_para_descarga.php`: registra la 1.61 con sus novedades
  delante de las anteriores y desactiva la 1.60. Si ya hay una versión igual o más nueva, no hace nada.
- Producción: la versión llega con la siguiente V1.x que incluya el servidor de la 1.61 y esta migración.
