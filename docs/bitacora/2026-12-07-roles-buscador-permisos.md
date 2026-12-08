## 2026-12-07 07:29 — Roles: buscador de permisos y revisión de la pantalla

**Pedido** (David, para Irving): «comprueba todo lo que tenga que ver con roles y modifica la vista para que sea lo
más fácil y accesible llegar a ver un permiso para poder asignarlo a un rol»; un buscador que vaya sugiriendo
mientras se escribe: con «modificar» deben salir «modificar colaborador», «modificar tarea» y todos los demás.

**Revisión** (dev, catálogo de 970 permisos y 15 roles):
- **Ventana de permisos:** no tenía buscador. Para dar un permiso había que saber en cuál de los 40 módulos estaba.
- **6 permisos no salían en ninguna parte.** Tenían etiqueta pero ningún grupo: `seller_view_statics`,
  `package_view_package` y los 4 de información de la empresa (`company_information_*`).
- **Las etiquetas no usan la misma palabra:** 103 dicen «Editar», 18 «Modificar» y 2 «Actualizar». Buscar solo
  la palabra escrita dejaba fuera casi todo.
- **«Super Administrador» no se podía editar.** La lista bloqueaba con una expresión regular todo lo que se pareciera
  a «super administrador». Así quedaba bloqueado también ese rol, que es otro: tiene 452 de 970 permisos y 3
  usuarios, y no hay forma de darle uno nuevo. Solo `super-administrator` tiene todo siempre (`User::isAdmin`).
- **Renombrar o borrar roles:**
  - Los 15 roles los busca el código por su nombre: listas de técnicos, Mostrador, Solo lectura, portal cliente y
    otros, entre 2 y 115 archivos cada uno.
  - Renombrarlos desde la pantalla rompía esas funciones sin aviso, y `updateRole` no revisaba si el nombre ya
    existía.
  - Borrar solo protegía 4 roles. `TECNICO_PLANTA`, `TECNICO_INSTALADOR` y «Supervisor de área» se podían borrar
    porque no tienen usuarios.
- **Mensajes de error:** al crear, renombrar o borrar salía un error genérico, sin el motivo del servidor.
- **Guardado de permisos:** `GuardadoPermisosRolTest` fallaba 3 de 6, igual en main. A `megaisp_test` le faltaba
  la tabla `role_permission_overrides`, que dev y producción tienen desde agosto. Se aplicó solo esa migración con
  `--path` y pasa 6/6. El guardado real no tenía falla.
- **Sin cambio, para que lo decida Irving:** el botón «Sincronizar permisos» de la lista corre el mismo reparto
  que `permissions:sync-roles`. El 10-nov se acordó no correrlo a ciegas, porque daría permisos que se dejaron sin
  asignar a propósito. Solo lo puede correr `super-administrator`.

**Qué se hizo** (rama `feat/permisos-buscador`, mezclada a main de dev):
- **Buscador en la ventana de permisos** (`rol/helper/buscarPermisos.js`):
  - Busca mientras se escribe en todo el catálogo: web, portal y app.
  - Busca en la etiqueta, la descripción, el grupo, el módulo y el nombre técnico.
  - No distingue acentos ni mayúsculas, y busca por inicio de palabra.
  - Si se escriben varias palabras, deben estar todas.
  - Acciones con sinónimos: «modificar» también trae «Editar…» y «Actualizar…»; «crear», «Agregar…».
  - Un sinónimo de 3 letras o menos solo cuenta como palabra completa. Así «crear» no trae `additional_*` por
    «add».
  - Los resultados salen agrupados por módulo, con la palabra resaltada. El permiso se marca o se quita ahí mismo.
  - «ver en su módulo» lleva al permiso y lo resalta.
  - En el catálogo de dev, «modificar» da 145 resultados, «modificar colaborador» da «Crear y editar
    colaboradores», y «modificar tarea» da las tareas de Actividades Programadas y las órdenes de Talento.
- **Filtro:** todos, los que tiene, los que no tiene y cambios sin guardar.
- **Lista de módulos:** dice cuántos permisos tiene el rol en cada módulo, por ejemplo «12/114». Ahora la pestaña
  la elige Vue, no Bootstrap, y solo se dibuja el módulo abierto.
- **El pie** dice cuántos permisos se agregan y cuántos se quitan antes de guardar.
- **Lista de roles:**
  - Columnas de permisos y usuarios.
  - El nombre del rol y el botón «Permisos» abren la ventana.
  - Marca «del sistema» en los roles que el código usa.
- **`RolController`:**
  - `ROLES_DEL_SISTEMA`: esos roles no se renombran ni se borran. Sus permisos sí se editan.
  - Renombrar con un nombre que ya existe da un aviso.
  - `get-all` trae los conteos.
- **Lista de roles:** solo `super-administrator` queda sin ventana de permisos.

**Pruebas** (por archivo, `megaisp_test`):
- `tests/js/buscarPermisos.test.mjs` 5/5 y `permisosPorModulo.test.mjs` 3/3.
- `RolesPantallaTest` 3/3, nueva: conteos y marca del sistema; un rol del sistema no se renombra ni se borra y uno
  propio sí; nombre repetido; rol con usuarios.
- `GuardadoPermisosRolTest` 6/6, `PermisosRutasUsuariosTest` 6/6 y `PermisosMostradorInventarioTest` 2/2.

**Producción:** no se tocó. Sube con la siguiente versión.

## 2026-12-07 08:37 — Roles: diseño más limpio de la ventana de permisos y la lista

**Pedido** (David): «modifica los estilos para que se vea bien, eso está demasiado feo». Se cambia solo el
aspecto; lo que hace la pantalla queda igual.

**Qué se veía mal** (capturas en claro y oscuro antes del cambio):
- Acordeones con encabezado azul en cada grupo; interruptores grandes y sangrías disparejas entre permiso y
  sub-permiso.
- La ventana completa se desplazaba: al bajar en una lista larga se perdían el buscador y el botón Guardar.
- En modo oscuro la barra del filtro salía en blanco y los textos tenues en blanco brillante. Hay una regla
  global en `dark_mode.scss` que pone en blanco todos los `span`.
- Lista de roles: una etiqueta «del sistema» en cada renglón y el buscador de Quasar descuadrado. El `.row > *`
  de Bootstrap dejaba el texto de ayuda pegado a la derecha.

**Qué se hizo** (commit `8881b24a5`, mezcla `4d48d2672` a main de dev):
- **Ventana de permisos** (`PermissionAssignmentModal.vue`):
  - Una barra arriba: buscador, las tres secciones como control segmentado y el filtro como botones redondos.
  - Módulos y permisos con su propio desplazamiento: el buscador y el pie con Guardar quedan siempre a la vista.
  - Grupos como listas sencillas, sin los acordeones azules, con cuántos tiene el rol en cada grupo.
  - Sub-permisos metidos bajo su permiso principal con una guía fina; la descripción va en gris.
  - «Ver en su módulo» también desplaza la lista de módulos hasta el que abre.
  - Pantalla angosta: los módulos pasan a un selector y las tres secciones caben en una fila.
  - Colores del sistema (`--mn-*`) con su versión para modo oscuro (`darkMode` de `appConfig.js`).
- **`dark_mode.scss`:** la regla de los `span` deja fuera `.pa *`, igual que ya dejaba fuera `.cd *`.
  La clase `.pa` no se usa en ninguna otra pantalla.
- **Lista de roles** (`ListarRol.vue`):
  - Botón «Permisos» en tono suave; editar y borrar como íconos quietos que explican por qué están apagados.
  - Candado en vez de la etiqueta «del sistema».
  - Números alineados a la derecha; buscador propio en lugar del `q-input`.

**Revisión en el navegador** (usuario temporal, borrado al terminar; 1440 y 420 px, claro y oscuro):
- «modificar» da 146 resultados; «modificar colaborador», los 2 esperados.
- El pie cuenta los cambios sin guardar; «Ver en su módulo» abre Talento y resalta el renglón.
- «Los que tiene» muestra 19 en Talento. Sin errores en consola.
- No se guardó nada: Mostrador sigue con 300 permisos.

**Producción:** no se tocó. Sube con la siguiente versión.

## 2026-12-07 10:28 — Roles: guardado seguro y arreglos de la revisión de diseño (impeccable critique)

Revisión con la skill impeccable (critique, 25/40): 0 P0, 5 P1, 21 P2 y 36 P3. Se eligió empezar por la seguridad al
guardar y arreglar los importantes y menores (P1 + P2). Quedan 25 de 26; el pulido (P3) queda para otra vuelta.

Qué cambia (rama `feat/permisos-buscador`, commit `b7b0399d9`, integrado a main en `524dec48b`):

- Cerrar la ventana con cambios sin guardar pregunta antes; por defecto se sigue editando.
- Se quita «Agregar Todos»/«Quitar Todos» (con un clic daba o quitaba los ~670 permisos). Ahora cada grupo tiene
  «Marcar los N»/«Quitar los N», y el pie tiene «Descartar».
- «Cambios sin guardar» lista los de todas las secciones y módulos, y cada módulo con cambios lleva un punto.
- Un permiso que vive en dos módulos se marca en los dos a la vez. Antes, al quitarlo en uno, la copia del otro lo
  conservaba al guardar. Cuenta una sola vez: la ventana daba 303 y la lista 300; ahora coinciden.
- La ventana dice a cuántos usuarios les aplica, muestra que está cargando y, si la carga falla, lo dice con
  «Reintentar» (antes se quedaba en «Cargando…»).
- Al agregar 10 o más permisos de una vez se pide confirmar, igual que al quitar.
- En los grupos nada se repite («Ver Proveedores» salía dos veces en Inventario) y el permiso principal va
  primero.
- Si un permiso marcado va dentro de otro que el rol no tiene, se avisa (solo informa, no cambia nada solo).
- El alcance lleva etiqueta: «De todos» o «Solo los suyos», y solo sale si el permiso está marcado.
- Los módulos van en orden alfabético con «Otros» al final, y también se encuentran por su nombre del menú lateral.
- El permiso de la app que ya no se usa (`talento.app.galeria`) no se ofrece; si un rol lo tiene, sigue
  visible para poder quitarlo.
- Accesibilidad: el foco se ve y no sale de la ventana. Guardar y Cancelar se leen bien (5.7:1). En el teléfono
  la ventana ocupa la pantalla y Guardar queda a la vista.
- Lista de roles:
  - los roles del sistema ya no muestran botones deshabilitados;
  - «Sincronizar permisos» solo lo ve super-administrator, y si falla da el motivo del servidor;
  - «Agregar rol» va en azul legible y la paginación está en español;
  - en el teléfono las cifras pasan bajo el nombre y la tabla cabe.
- En todo el sistema: con una ventana abierta se ocultan las burbujas flotantes (`_modals.scss`).
  `ModalSimple` suma dos opciones que solo usan las ventanas que las piden (`ocultar-cancelar`, `atrapar-foco`).

Pendiente, sin inventar: la descripción de cada rol (F15). La tabla `roles` no tiene columna para eso, y el
texto tiene que escribirlo quien sabe para qué es cada rol.

Verificación:
- `tests/js/buscarPermisos.test.mjs` + `permisosPorModulo.test.mjs`: 8/8.
- `tests/Feature/RolesPantallaTest.php`: 3/3.
- `tests/Feature/Usuarios/PermisosRutasUsuariosTest.php`: 6/6.
- Recorrido en navegador en el worktree (:8099) y en el puerto 80 tras la compilación de producción: claro y
  oscuro, 1440 y 390, sin errores de consola, sin desborde en el teléfono.
- Nunca se pulsó Guardar; Mostrador sigue con 300 permisos. Usuario temporal y sesiones borrados.
