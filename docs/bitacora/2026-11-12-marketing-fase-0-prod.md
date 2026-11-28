## 2026-11-12 19:10 — Marketing IA 360 · Fase 0 a producción (V1.87-12.11.2026) — bitácora PREVIA

**Quién lo pide:** Henry, con el mensaje «APROBADO por Claude de parte de Henry», dado con la autorización que Irving le dio para Marketing. Lo prepara la sesión de Claude Code de Henry.

**Qué se sube:** la V1.87-12.11.2026 = V1.86-12.11.2026 + la Fase 0 de Marketing, como **un solo commit**: `9d1c01a3d`, con el mismo contenido que el merge `aee783056` de main.
- 86 archivos, todos de Marketing: módulo, modelos de Marketing, componentes de Marketing, 1 línea de `app.js`, pruebas y documentos.
- No entra nada más de main.

**Migraciones que correrá producción** (solo de Marketing, aditivas):
1. `2026_11_12_100000_create_marketing_empresas_table`: tabla nueva + fila 1 «Meganet».
2. `2026_11_12_100100_create_marketing_empresa_usuario_table`: tabla nueva.
3. `2026_11_12_100200_create_marketing_empresas_gestionar_permission`: permiso nuevo para `super-administrator` y `DESARROLLADOR`, de forma aditiva.
4. `2026_11_12_100300_asigna_equipo_actual_a_empresa_meganet`: **escribe datos**. Inserta en `marketing_empresa_usuario` a los usuarios activos por rol:
   - admin = super-administrator / DESARROLLADOR;
   - marketing = Super Administrador / Administrador;
   - excluye cuentas `client`, el bot y los inactivos.
   - Elige a las personas por rol, nunca por id. En el ensayo con la copia de prod del 10-nov dio 12 admin + 1 marketing.
   - `down()` borra solo las filas de la empresa 1 con `created_by` nulo.

**Base de datos:** la de producción (`meganet_prod_claude`), a través del flujo normal «Buscar actualizaciones» (`remote:deploy`).

**Respaldo:** lo toma el propio deploy en su primer paso (`backup_db`), antes de cualquier migración. El deploy también ensaya las migraciones en `{db}_dryrun` antes de aplicarlas.

**Quién aplica:** Henry aprieta «Buscar actualizaciones» en `v1megaisp.meganett.com.mx`. Si su usuario no tiene `updates.apply`, lo hace Irving. Henry hace la prueba rápida.

**Si algo falla:**
- Antes de `migrate`: el deploy regresa el código solo.
- En `migrate`: no se reintenta; se avisa a Henry e Irving. Revertir requiere la consola de prod.

**Condiciones de Henry:**
1. No dar de alta una segunda marca en producción hasta cerrar la Fase 1.
2. Las pruebas de ataque en el navegador se reportan al cerrar la Fase 1.

**Verificaciones antes de publicar:**
- Las 18 pruebas de la Fase 0 pasan sobre la V1.86 (526 pruebas, worktree `/var/www/megaisp-release-v187` con vendor copiado).
- Los archivos son idénticos a los de main.
- Sin secretos ni datos de clientes en el diff (repo público). Los ejemplos de los documentos usan nombres ficticios.
