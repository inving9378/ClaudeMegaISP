# Habilitación en producción (runbook para Irving)

Esta guía **no se ejecuta desde dev**. La corre Irving, o una sesión abierta directamente en el
servidor de producción. No hay scripts de despliegue: solo pasos manuales. Rollout conservador:
interruptores apagados y piloto antes de ampliar.

## 0. Antes
1. Confirmar que el addon con sus migraciones va en la versión publicada (checklist pre-deploy de `CLAUDE.md`).
2. Respaldo de la base de producción (el deploy ya lo hace en `backup_db`; si es manual, tomarlo y anotarlo en `docs/bitacora/`).
3. Revisar que todas las migraciones del addon sean aditivas (`create table` / columnas con guard).

## 1. Esquema
Lo aplica `remote:deploy` (`migrate --force`, tras el dry-run). Verificar después:
`php artisan migrate:status | grep -i crm` — sin pendientes.

## 2. Permisos
Las migraciones del addon crean los permisos y los dan a `super-administrator` y `DESARROLLADOR`.
1. Verificar: `php artisan permission:show` o consulta a `permissions` por prefijo `crm-empresarial.`.
2. Asignar a mano, por `login_user` (nunca por id copiado de dev), los permisos a un **grupo piloto** de administradores.
3. No correr `permissions:sync-roles` a ciegas.
4. `php artisan permission:cache-reset`.

## 3. Interruptores
Todos quedan en falso. Orden sugerido, uno por vez y esperando validación:
1. Sin tocar nada: usar expedientes, propuestas y contratos con el piloto.
2. `CRM_AVISOS_HABILITADO=true` y probar `php artisan crm-empresarial:avisos --dry-run` varios días.
3. Activar avisos individuales (`CRM_AVISO_*`) de uno en uno.
4. Configurar `firmantes_meganet` (por contrato o en `config/crm_empresarial.php`) antes de enviar a firma.
5. `CRM_FIRMA_COPIA_CORREO` solo si el Hub Correo está configurado.

Tras editar `.env` (con cuidado de conservar el grupo del archivo):
`php artisan config:clear && php artisan route:clear && php artisan queue:restart`.
`config:cache` solo detrás de `php artisan config:auditar-env &&`.

## 4. Verificación
- El piloto ve la pestaña «Expediente» en la ficha del CRM; un usuario sin permiso no la ve y recibe 403 por URL.
- Crear un expediente de prueba, una propuesta y llevarla a `en_revision`.
- El cron `schedule:run` está activo (el comando de avisos se programa a las 08:30).
- Revisar `storage/logs` sin errores nuevos.

## 5. Rollback
- Apagar interruptores (`CRM_*` a false) + `config:clear`.
- Quitar permisos al piloto con `revokePermissionTo` (aditivo, reversible).
- No se borran tablas ni datos: el addon tiene `keep_data: true`. Desactivar el módulo basta para ocultarlo.
