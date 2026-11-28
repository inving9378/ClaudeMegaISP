## 2026-11-18 23:10 — Clasificación G3 (Seguridad, Usuarios / Permisos, Usuarios, Core, DevTools) — item #1785

**Conteo: A = 5 · B = 11 · C = 2** (18 items).

### A (dev-only)
- #1295 — D2 de la terminal: copiar/descargar/buscar vive solo en el navegador; D0 y D1 ya cerraron. **DESTRABADO** (aprobado_revisor, sin motivos, fuera de exclusión, solo_humano quitado; log «opción recomendada tomada por la regla permanente»).
- #1292 — paraguas de la terminal; solo espera a #1295. Sin cambio.
- #1339 — `<style scope>`: solo CSS de dev; ya está aprobado_revisor y en el pool; la espera por la serie M-S ya pasó. Sin cambio.
- #1343 — `tabla-listado`: igual que #1339. Sin cambio.
- #1748 — rutas sin permiso: paraguas ya descompuesto (F1 y F2b aprobados, F2a hecho, F3 en progreso). No se toca.

### B (frontera dura)
- #577 — contraseñas a bcrypt (credenciales, producción).
- #1226 — vista previa :8081 y puertos (seguridad de red, producción).
- #1234 — base64→bcrypt y borrar `password_legacy` (credenciales).
- #1236 — sanear copia prod→dev (datos de clientes).
- #1386 — firma de versiones (producción, llaves).
- #1388 — renovar token de GitHub (credenciales).
- #1392 — datos de clientes reales en bitácoras del repo público.
- #1141 — rotar APP_KEY (claves).
- #1153 — Contraseña WEB del portal a bcrypt (credenciales de clientes).
- #1180 — rotar APP_KEY con --apply (claves) — mensaje abajo.
- #1762 — TODO de UserController (clasificado B por Irving) — mensaje abajo.

### C (propuesta de cierre; la guardia cierra)
- #1720 — revisión de solo lectura ya hecha (`2026-11-18-item-1720.md`, respuesta #1728 completada).
- #1723 — revisión ya hecha (`2026-11-18-item-1723.md`); su hallazgo vive en #1748.

### Mensajes llanos de frontera dura de mi grupo

**#1180 — ¿Rotamos la llave maestra de dev (APP_KEY)?**
Pasos, en dev y con Irving presente, en este orden:
1. `php artisan olt:cifrar-password-onus` (primero en ensayo), tras respaldar la tabla `olt_onus`.
2. `php artisan seguridad:recifrar` (ensayo, sin `--apply`).
3. Ventana con Irving: `php artisan backup_db:process`; `php artisan seguridad:recifrar --apply --clave-nueva-archivo=<ARCHIVO_600>`; cambiar `APP_KEY` en el `.env` del checkout principal (cuidar el grupo www-data); `php artisan config:clear && php artisan queue:restart`; probar login y «Validar key» de una integración.

Efecto: todos los usuarios de dev vuelven a iniciar sesión y caducan los enlaces firmados. Pregunta: ¿en qué fecha y hora abrimos la ventana?

**#1762 — ¿Borramos el comentario TODO de `app/Http/Controllers/UserController.php:100`?**
Solo dice «EJEMPLO DE COMO GUARDAR UNA IMAGEN»: no toca contraseñas ni credenciales. Pregunta: ¿lo borro en un item propio nivel B? Si sí, responder: `Sí: borrar ese comentario en un item B, sin tocar más código.`

Los otros 9 items de la lista de frontera dura (#82, #522, #1059, #1061, #1133, #67, #1279, #1206, #1593) son de otros módulos, no de G3.
