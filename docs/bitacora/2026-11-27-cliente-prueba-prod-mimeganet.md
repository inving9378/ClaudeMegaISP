## 2026-11-27 08:42 — PREVIA: cliente de prueba en producción para «Mi Meganet» (pendiente, lo corre Irving)

Bitácora previa, como pide la regla de escrituras manuales en producción. Todavía no se ejecuta nada.

- **Para qué:** probar la app de clientes «Mi Meganet» compilada contra producción
  (`downloads/mimeganet-v1.0.apk`) y tener la cuenta que pide Google para el revisor (#2197). El cliente de prueba 7779
  solo existe en dev.
- **Dónde:** producción, servidor 192.168.105.108, checkout `/var/www/ClaudeMegaISP`, base `meganet_prod_claude`.
- **Quién:** Irving, o una sesión abierta directamente en .108 con su visto bueno. Desde dev no se escribe en producción.
- **Qué:**
  1. Paso 0 de solo lectura: qué dispara dar de alta un cliente (cobro, avisos, cobranza, MikroTik, órdenes).
  2. Respaldo con `backup_db:process`.
  3. Alta del cliente ficticio desde la pantalla de Clientes: «CLIENTE PRUEBA APP», correo
     `prueba.mimeganet@example.com`, teléfono `1100000025` (no existe en México). Sin router ni IP, y con el cobro, la
     factura mensual y los avisos apagados.
  4. Marca `clients.is_test_data = 1`, la única escritura directa si la pantalla no la ofrece.
- **Contraseña del portal:** no la pone nadie en la base. La crea quien prueba, con «Crear cuenta» de la app.
- **Cómo revertir:** desactivar o borrar ese cliente (se busca por correo, nunca por un id copiado de dev).
- Prompt para la sesión de producción: el que se dio en el chat del 27-nov (sesión de David).

**Resultado:** _pendiente; se agrega aquí al ejecutarlo (id de cliente en producción, qué se apagó, respaldo usado)._
