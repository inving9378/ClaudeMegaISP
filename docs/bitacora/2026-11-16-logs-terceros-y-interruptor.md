## 2026-11-16 — Logs de terceros y el interruptor de troncales

### 1. Interruptor de troncales lento y que «a veces agarra y a veces no» — 59b9c7cd2
Irving: «tiene muchísimo retardo y a veces agarra y a veces no».
- Causa 1: `reloadDialplan()` leía la respuesta de AMI con `readAll`, que espera un
  `EventList: Complete` que un `Reload` nunca manda: cada recarga del plan tardaba todo el plazo
  (13.1 s medidos en test). Ahora lee solo la respuesta: 0.05 s. Lo usan el interruptor, guardar o
  borrar troncales, extensiones y grupos, el asistente y la sincronización.
- Causa 2: durante esos segundos el interruptor aceptaba otro clic, que mandaba otra orden y lo
  regresaba. Ahora muestra un indicador y no acepta clics hasta que responde.
- Compilado en test (public/js/app.js del 16-nov 08:02).

### 2. Logs de terceros — 13e91708a, 4b03b8cee
Pedido de Irving, en lugar de la terminal retirada: «un apartado que diga logs de terceros… agregamos
la ruta de un archivo y se puede ver allí completo y copiarlo, nada de editarlo… crear grupos».
- Módulo `addon-logs-terceros` (Administración → Logs de terceros). Detalle: `docs/modulos/logs-terceros.md`.
- Pruebas: lector 8/8 (ventanas, páginas hacia atrás idénticas al archivo, seguir con rotación, colores
  de terminal, `.gz`, enlaces a secretos, patrones con `*`, límite de 16 MB). La prueba de patrones
  encontró que un `x.env` dentro de una carpeta «logs» pasaba: se cerró.
- En test, instalado desde Administración → Módulos con la cuenta de prueba super-admin: permisos solo
  a super-administrator y DESARROLLADOR; Mostrador 403. Altas aceptadas y rechazadas (`.env`,
  `/etc/passwd`, `/proc`) con su motivo; lectura, «Ver todo» idéntico al archivo, «Seguir», `.gz` y
  descarga idéntica; recorrido en navegador sin errores, claro y oscuro.
- Gotcha de test: la instalación no creó las tablas porque el candado de migraciones de dev no deja
  correr migraciones sin commit; tras el commit se corrió `migrate --path` del módulo y se registró en
  `module_migrations`. En prod no hay ese candado: «Instalar» las crea.
- Datos de prueba, bitácora de prueba y sesiones borrados; el módulo queda instalado y vacío en test.
