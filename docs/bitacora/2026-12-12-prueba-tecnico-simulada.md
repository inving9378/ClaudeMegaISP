## 2026-12-12 15:52 — Prueba de la app como técnico, simulada contra dev (servidor de la 1.60)

Pedido de David. Por HTTP contra dev (API móvil con Sanctum) con las cuentas de prueba `demo_tecnico_bajo` y
`demo_tecnico_medio`, y `prueba_admin` para crear la orden. Sin cambios de código. Dev no tiene FCM configurado
y las cuentas demo no tienen teléfono, así que no salió ningún aviso a personas reales.

**Jornada (1.59): todo pasó.** El aviso de fin sale a las 9 h de la entrada, en `/asistencia/hoy` y en `/avisos`,
y se repite cada 10 min. Una sola comida por día; no deja regresar de comer sin haber salido ni comer sin iniciar el
día. Terminar el día estando en comida cierra la comida a la hora de salida.

**Orden (tipo 3, a ~110 m de una caja): todo pasó.**
- Con la orden abierta, `/mapa/red` da cobertura con las 3 cajas más cercanas (58–111 m) y su zona, sin líneas.
- Lectura de −30 dBm: no deja cerrar (`DBM_BLOQUEADO`). «Corregir» (borra la evidencia y sube −20) y cierra.
- Foto de galería: 403 `GALERIA_SIN_PERMISO`.
- Al cerrar, las cajas ya no salen en el mapa.
- La potencia de la ONU queda «sin verificar» porque la orden no tiene cliente; no bloquea.

**Jefe de planta externa:** `redPara` da la red completa (774 rutas, 1,982 puntos, 112 zonas).
**Mapa 1.60 en Chromium (mapaHtml de la etiqueta 145c9b2):** sin errores; halo, zona, 3 cajas y el pin, sin líneas.
**Versión:** `/talento/api/app/latest` responde 1.60 y el APK se descarga.

**Limpieza verificada con consultas (todo en 0):** tokens, asistencias, la orden de prueba y sus evidencias, fotos
(borradas con un trabajo de la cola, que corre como www-data) y la notificación de la cuenta demo.

**Observaciones, no se tocaron:**
- La respuesta al subir la lectura (`salud_red`, `OrdenTrabajoUnifiedService::calcularSaludRed`) mide la pérdida
  contra 0 dBm y marca «deficiente» una lectura de −20. Es solo informativa: la app muestra la categoría y el
  mensaje, y el bono real (`HealthBonusService`) usa la línea base de la caja y se salta sin ella.
- `demo_tecnico_bajo` sale con `puede_validar_ordenes` y `app.prospectos` en `/me`: permisos de la cuenta de prueba.
