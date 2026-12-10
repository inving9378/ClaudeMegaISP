## 2026-12-10 09:47 — Frenos del mapa de la app: cobertura en vez de toda la red (app 1.60)

**Pedido (plática de la dirección, pegada por David):** los mapas van por capas y jerarquías; los técnicos no deben
ver toda la red. Vendedores y técnicos ven la cobertura (un halo de ~300 m alrededor de cada caja, sin líneas). El
técnico ve las 2–3 cajas cercanas a su orden solo mientras la tenga abierta; planta externa, lo de su zona. La
plática llegó cortada; David pidió seguir con esto tras la jornada (app 1.59).

**Servidor (`MapaCampoService::redPara`, `GET /talento/api/mapa/red`):**
- Red completa (como antes) solo para el jefe del área Planta externa, quien tiene `talento.recorridos.manage` y los
  roles super-administrator/DESARROLLADOR.
- Los demás reciben `alcance: cobertura`: sin rutas; `cobertura` = solo el centro de cada caja (sin nombre ni tipo,
  redondeado a ~10 m) y `cobertura_m`; `puntos` = de cada orden abierta suya con ubicación, las
  `cajas_por_orden` (3) cajas más cercanas a menos de `cajas_radio_m` (1500 m); `zonas` = la zona donde cae la orden.
  Al cerrar la orden dejan de llegar. La versión de la red incluye lo que ve la persona, así la app vuelve a bajarla.
- Configurable en `config/talento.php` → `mapa_campo.frenos|cobertura_m|cajas_por_orden|cajas_radio_m`
  (`TALENTO_MAPA_FRENOS=false` regresa a la red completa para todos).

**App 1.60 (TalentoEquipo):** el halo se dibuja en una capa propia con la transparencia en la capa entera (una sola
mancha pareja, no círculos que se oscurecen al encimarse); la capa se llama «Cobertura» y la leyenda lo explica; las
pocas cajas de sus órdenes se ven a cualquier zoom. Las apps anteriores con los frenos ven solo las cajas y zonas de
sus órdenes abiertas, sin halo.

**Fuera de este cambio:** el mapa de la app sigue siendo solo de planta externa y de los encargados (veMapa); la
cobertura para vendedores y el retiro del módulo viejo «Mapas» quedan para cuando llegue el resto de la plática y se
coordine con Mapa de red.

**Pruebas:** MapaCarpetasAppTest (11, una nueva para los frenos), RutaComoOrdenTest, OrdenesDelAreaPlantaExternaTest:
verdes. Página del mapa revisada en Chromium sin interfaz con la red de dev (cobertura y completa).

## 2026-12-10 10:07 — App 1.60 compilada y dada de alta en dev

- Compilada por David en master de TalentoEquipo (145c9b2), versionCode 160. APK en `public/downloads/meganetV160.apk`
  (56,926,958 bytes), responde 200 por la LAN y por dev.meganett.com.mx.
- Registrada con `2026_12_10_160000_registra_app_talento_160_para_descarga` (activa, no obligatoria; la 1.59 queda
  inactiva). Sus novedades repiten lo de la 1.59 para quien salte de la 1.58 a la 1.60.
- Producción: falta una versión con el servidor de la jornada (app 1.59), los frenos del mapa y esta alta.
