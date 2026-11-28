## 2026-11-28 09:25 — PREVIA: que el personal entre a la app de campo en producción (pendiente, lo corre Irving o una sesión en .108)

Bitácora previa, como pide la regla de escrituras manuales en producción. Todavía no se ejecuta nada.

- **Para qué:** un colaborador no puede entrar a la app de campo en producción. El servidor de producción (V1.103 y
  anteriores) solo deja entrar a quien tiene ficha de colaborador **activa** y responde «Tu cuenta no tiene un perfil
  de colaborador activo». En dev eso ya cambió: desde el 19-nov la ficha se crea al entrar a la app y desde hoy al
  guardar el usuario, más la migración `2026_11_28_090000` para quienes ya existían. Nada de eso ha subido a
  producción.
- **Lo que se vio en dev** (base cargada de producción el 10-nov): la cuenta de personal que coincide con el nombre
  reportado es Vendedor y **sí tiene ficha, pero inactiva**. Lo más probable es que la haya apagado
  `talento:sync-colaboradores`, cuya fase 2 inactiva a quien no tiene rol de puesto (Vendedor no lo es). Ese comando
  no está programado; **no se corre** en esta tarea.
- **Dónde:** producción, servidor 192.168.105.108, checkout `/var/www/ClaudeMegaISP`, base `meganet_prod_claude`.
- **Quién:** Irving, o una sesión abierta directamente en .108 con su visto bueno. Desde dev no se escribe en producción.
- **Qué:**
  1. Paso 0 de solo lectura con un script temporal en `/tmp` (fuera del checkout). Revisa la versión de producción y
     que el login siga pidiendo la ficha. Diagnostica a la persona por nombre, con lo mismo que revisa el login.
     Lista al personal activo sin ficha y a quienes tienen la ficha inactiva o dada de baja.
  2. Respaldo con `php artisan backup_db:process`.
  3. **Persona reportada con la ficha inactiva:** se reactiva desde Talento → Colaboradores o con el mismo script
     (`--reactivar`). El script cambia solo el estado, con los eventos del modelo, igual que la pantalla: le devuelve
     los permisos del portal y, si su rol es de atención, su extensión. Cada ficha va en su transacción. Es lo que
     pidió David.
  4. **Personal activo sin ficha:** se le crea con la misma regla de la migración de dev. Es interna y activa, con el
     departamento de su rol de puesto (o Ventas/Mostrador para Vendedor/SUPERVISOR_MOSTRADOR) y sin eventos: sin
     documentos de RH, extensión ni permisos del portal, igual que en dev. Solo los ids que la persona confirme.
  5. **Otras fichas inactivas o de baja:** no se tocan. Se listan para que Irving decida, porque pueden ser bajas
     reales.
- **No se toca:** contraseñas, roles, `users.estado`, ni el comando `talento:sync-colaboradores`.
- **Cómo revertir:** las fichas creadas se borran por sus ids si nadie las usó todavía (se anotan abajo). Una
  reactivación se revierte poniendo la ficha en inactiva desde la misma pantalla. Cuando producción suba la versión
  con la migración `2026_11_28_090000`, esta no duplica: solo crea a quien no tiene fila.
- Prompt para la sesión de producción: el que se dio en el chat del 28-nov (sesión de David).

**Resultado:** _pendiente; se agrega aquí al ejecutarlo (versión de producción, respaldo usado, cuántas fichas se
reactivaron y cuántas se crearon con sus ids, sin nombres)._

## 2026-11-28 09:50 — Ya no hace falta

Se publicó la V1.104 (`2026-11-28-release-v1104.md`): al actualizar producción, la migración crea las fichas que
falten. Solo queda activar desde Talento → Colaboradores a quien tenga la ficha inactiva, que es el flujo normal de
la pantalla y no una escritura manual. No se corrió nada de esta previa.
