## 2026-11-19 12:32 — Todo el personal activo entra a la app de campo

**Pedido (Irving, 19-nov):** un usuario creado en Administración no podía entrar a la app: «ese usuario no tiene
permitido usar la app». Decisión de David: todo el personal activo entra y lo que ve depende de su rol.

**Causa:** el login de la app (`TalentoMobileApiController::login`) exige una ficha de colaborador activa. Con
`talento.autosync_usuarios` apagado (default), crear un usuario en Administración no crea la ficha; y
`talento:sync-colaboradores` solo la crea para roles de puesto (técnicos, Mostrador) y en su Fase 2 inactivaba a
todo el que no tuviera puesto (por eso los vendedores tenían la ficha inactiva: en dev 15 de 17). La app tapaba el
motivo con «Tu cuenta no tiene acceso a la app».

**Qué cambia:**
- Al entrar a la app, si la cuenta es del personal (cualquier rol que no sea `client` ni `Solo lectura`) y no
  tiene ficha, se le crea activa (`TalentoColaboradorSyncService::perfilParaApp`). Departamento: el de su puesto;
  sin puesto, Vendedor → Ventas y SUPERVISOR_MOSTRADOR → Mostrador; si no, vacío.
- La ficha se crea sin el alta de RH del observer (documentos, extensión, permisos del portal): eso sigue manual
  mientras `autosync_usuarios` esté apagado.
- Una ficha inactiva o dada de baja NO se reactiva sola. El 403 ahora dice el motivo: «Tu ficha de colaborador
  está inactiva. Pide que la activen en Talento → Colaboradores.» o «Esta app es solo para el personal de la
  empresa.» (la app lo muestra desde la 1.36; las anteriores siguen con el mensaje genérico).
- Fase 2 de `talento:sync-colaboradores`: solo inactiva a quien ya no es personal (quedó como cliente o sin roles).
- Migración `2026_11_19_120000`: `talento_role_departments` tenía TECNICO_INSTALADOR → Planta externa y
  TECNICO_PLANTA → Planta interna, al revés de la migración del 17-nov (instalador = planta interna). Se corrige
  la tabla y la ficha de quien tenga solo uno de los dos roles. En dev: 0 usuarios con esos roles.

**Para producción:** mientras no salga la versión, una cuenta con la ficha inactiva se destraba en Talento →
Colaboradores → Estado «Activo».

**Pruebas (megaisp_test, por nombre):** AccesoAppPersonalTest 7/7 (nuevo), AuthAppTalentoTest 8/8,
CuentaActivaTalentoTest 3/3, ContratoApiTalentoMobileTest 5/5. Migración aplicada, regresada y vuelta a aplicar
en megaisp_test.
