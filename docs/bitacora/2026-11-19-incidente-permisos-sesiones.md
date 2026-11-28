## 2026-11-19 14:25 — Incidente: dev con 500 por los permisos de storage/framework/sessions

**Síntoma:** desde las 14:09 todo dev (puerto 80 y 8081) daba 500: «file_put_contents(/var/www/megaisp/storage/framework/sessions/…): Failed to open stream: Permission denied», en el middleware DebugbarSoloDesarrolladores. Irving lo vio al abrir /mapa-red.

**Diagnóstico** (con `stat`, `ls` y `ps`):
- php-fpm 8.2 y nginx corren como `www-data`.
- La carpeta `storage/framework/sessions` estaba en `2660` (`drw-rwS---`, dueño `meganet:www-data`). Sin el bit de ejecución nadie puede entrar a la carpeta.
- Los archivos de sesión estaban bien: todos del grupo `www-data` con escritura de grupo (664 y 660), tanto los de `meganet` como los de `www-data`. Los scripts de sesión de la guardia no dejaron archivos mal; el problema era solo la carpeta.
- `cache`, `views` y `logs` estaban bien (2777, grupo `www-data`).

**Causa:** la terminal wt-4 (item #1813, capturas del modo oscuro) corrió por error `chmod 660 "$f"` con `$f` vacía. El comando cayó sobre la carpeta de sesiones del checkout principal. Quedó registrado en su vuelta (`/home/meganet/circuito/logs/vuelta-20261119-140909-wt-4.log`) y en el comentario del item.

**Corrección (cambio mínimo, sin root):** `chmod 2775 /var/www/megaisp/storage/framework/sessions`, como el dueño `meganet`. No se cambió nada más.

**Validación:** con sesión real en el navegador (Playwright), /mapa-red, /talento/ordenes, /roadmap/item/1874 y /releases responden 200 sin error. /login responde 200 en el 80 y en el 8081.

**Para que no se repita:**
- Vigilante de cron cada minuto: `/home/meganet/circuito/vigila-permisos-storage.sh`, fuera del repo. Repone `u+rwx,g+rwxs` en `storage`, `storage/framework/{sessions,cache,cache/data,views}` y `storage/logs`, sin recursión, y deja rastro en `storage/logs/permisos-guardia.log`. Antes de agregarlo se respaldó el crontab en `/home/meganet/circuito/crontab.bak.PERMISOS_*`.
- Item #1880, urgente, para una terminal: hook que bloquea chmod, chown y rm -r fuera del worktree propio o con variables vacías; helper versionado de sesión de navegador sin chmod; chequeo en el watchdog; y la regla en la skill y en docs/contexto/08.
- Las pruebas ya usan `SESSION_DRIVER=array` y `CACHE_DRIVER=array` (phpunit.xml).

Nada en producción.
