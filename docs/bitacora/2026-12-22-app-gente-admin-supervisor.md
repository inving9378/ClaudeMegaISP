## 2026-12-22 11:28 — App de campo: «Trabajadores activos» para administración, «Mi gente» solo para el supervisor

**Qué se veía (David):** sin nadie a su cargo, al entrar le salía «Mi gente» con varias personas.

**Causa:** `TalentoMobileUbicacionController::alcance()` daba la vista de todos los que iniciaron su día a quien tuviera
`talento.employees.view`, `talento.attendance.manage` o fuera super-admin de Talento, y la app lo llamaba «Mi gente»
igual que al supervisor. Eran los que estaban trabajando ese momento, no gente a su cargo.

**Regla nueva (pedido de David):**
- super-administrator, Super Administrador, Administrador, ADMINISTRADOR_COMPLETO y DESARROLLADOR
  (`ROLES_VEN_A_TODOS`) ven a todos los que iniciaron su día, con otro nombre: «Trabajadores activos» (pestaña
  «Activos»).
- Cualquier otro ve solo a quien tiene a su cargo (`supervisor_id`), como «Mi gente». Sin nadie a cargo no ve a nadie
  y la pestaña no le sale por eso. Los permisos de Talento ya no dan la vista de todos: quien los tenga sin ser
  administración pasa a ver solo a su gente.
- La pestaña puede seguir saliendo por otra razón que ya existía (planta externa, quien revisa pines o el permiso
  «App de campo → Mapa»); entonces se llama «P. externa» o «Mapa», sin la capa de gente.

**Servidor (dev, main `f7f4cf783`, commit `c419323d2`):** `alcance()` + `veATodos()`; el perfil de la app trae
`gente_titulo` y `gente_etiqueta`. Pruebas: `tests/Feature/Talento/JornadaUbicacionAppTest.php` (4 pasan, una nueva para
permisos de Talento sin ser administración). `MapaCarpetasAppTest.php`: 11 pasan; falla «las actividades del
pin…» igual sin este cambio, porque en `megaisp_test` `talento_hallazgo_categorias` está vacía (en dev tiene 39).

**App (master `29cff10`, commit `98fbc6d`):** el título de la pestaña y de la capa del mapa salen de `gente_titulo` /
`gente_etiqueta`; con un servidor anterior sigue «Mi gente». 1.63 recompilada, misma versión y firma;
`meganetV163.apk` reemplazado (MD5 `3f9fd8da…`, igual por el dominio).

**Producción:** la regla vive en el servidor; en prod sigue la anterior hasta la siguiente versión (OK de Irving). Con
la app nueva y el servidor de prod actual, la pestaña sigue diciendo «Mi gente».

**Dev, datos de prueba:** `demo_supervisor` (ficha 47) ya no tenía a nadie a cargo; se le volvió a poner a
`demo_tecnico_bajo` (ficha 49, `supervisor_id` vacío → 47), como estaba antes de la carga de prod del 10-dic.
