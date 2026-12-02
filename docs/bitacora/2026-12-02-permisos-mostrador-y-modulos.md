## 2026-12-02 07:54 — Supervisora de mostrador sin lo de Mostrador, y Mostrador sin ver el inventario

**Pedido de Irving** (por David):
- La supervisora de mostrador «no puede accesar a muchas de las cosas» de mostrador.
- Mostrador «tiene acceso a inventarios pero tampoco pueden verlos».

**Cómo se revisó** (en dev, que es copia de producción del 10-nov): se compararon los roles y se abrieron las
pantallas en el navegador con usuarios temporales de cada rol, ya borrados. Se revisó cada enlace del menú y las
peticiones que fallaban.

**Lo que se encontró:**
- **`SUPERVISOR_MOSTRADOR` no tenía 102 permisos que `Mostrador` sí.** Su menú mostraba 42 enlaces contra 49 de
  Mostrador. Le faltaban:
  - Transacciones y Registrar pago reportado;
  - de Talento: Órdenes, Liquidaciones, Mapa en vivo y Sitios;
  - Marketing, IA y la papelera de tickets;
  - en la ficha del cliente, los servicios de voz, combo y personalizado, la información del CRM y los filtros de
    tareas, entre otros.
- **Inventario, «Almacenes» salía vacío:** `/inventory/inventory_store/scope-status` no estaba en
  `config/route_permission.php` y respondía 403 a todo el que no es súper administrador.
- **Inventario, «Existencias» salía vacía:** `InventoryItemStockDatatableHelper` filtraba por usuario solo el
  conteo, no las filas. A quien no es administrador le contaba solo lo suyo y el almacén del que es responsable. Con
  el conteo en 0, la tabla salía vacía. Viene del primer commit, no de Talento.

**Arreglo** (rama `fix/permisos-mostrador-inventario`):
- Migración `2026_12_02_090000_supervisor_mostrador_con_los_permisos_de_mostrador`: `givePermissionTo` de todo
  lo que tenga Mostrador al correrla. Solo agrega, y el `down()` no quita nada. En producción copia lo que
  Mostrador tenga ese día.
- `scope-status` queda bajo `inventory_store_view_inventory_store`.
- **Existencias:** el mismo filtro (`conAlcance`) para el conteo y las filas.
  - Quien puede ver almacenes ve todo: Mostrador, su supervisor, administración y «Solo lectura».
  - Los demás ven lo suyo y el almacén del que son responsables. Antes a ellos las filas no se les filtraban.
- **Ojo para Irving:** al copiar todo lo de Mostrador, la supervisora también recibe lo que Mostrador ya tenía de IA,
  como administrar proveedores de IA (`ia_manage_proveedores`), proyectos y tareas. Si eso no debe tenerlo
  Mostrador, se le quita a los dos en Roles.

**Pruebas:**
- `PermisosMostradorInventarioTest` 2/2 (nueva): quien ve almacenes ve todas las existencias y el técnico solo las
  suyas, con el conteo cuadrado; la supervisora recibe todo lo de Mostrador sin perder lo suyo.
- `DescuentoCustodiaTest` 6/6 y `SeccionesAppTest` 4/4.

## 2026-12-02 07:58 — Inventario: la restricción estaba repetida en otros dos lugares

Con un usuario solo Mostrador (sin otro rol), Existencias y Almacenes seguían vacías en el navegador. El usuario de
Mostrador de la base que se había usado para comparar también tiene DESARROLLADOR, y por eso sí veía todo. La misma
restricción «solo lo suyo si no es administrador» estaba en dos lugares más:
- `ScopeInventoryItemStock::scopeFilters`: el filtro de la tabla, que siempre llega aunque vaya vacío;
- `InventoryStoreDatatableHelper`: los almacenes, solo los de `user_id` igual a quien consulta.

**Arreglo:** la misma excepción en los dos. Quien puede ver almacenes (`inventory_store_view_inventory_store`) ve
todo. Para limitar un rol a sus almacenes ya existe el alcance «propios» por rol (#865).

**Pruebas:** `PermisosMostradorInventarioTest` 2/2. Ahora también prueba los filtros vacíos de la pantalla y que se
ven los almacenes sin ser responsable.

## 2026-12-02 08:05 — La ventana de permisos: por módulo y en tres secciones

**Pedido de Irving:**
- Los permisos, organizados por módulo como el menú lateral. Talento salía en «Otros», sin organizar.
- En tres secciones: el sistema web, el portal del colaborador (aunque sea en la misma pantalla) y la app de campo
  (APK).

**Cómo estaba:**
- `constants.js` tiene curados 474 permisos en pestañas.
- Los demás, 485, caían en una sola pestaña «Otros», agrupados por prefijo: Talento 114, Mapa de Red 36,
  Documentación corporativa 31, VoIP 24 y otros 76 prefijos.
- La ventana tenía dos columnas, «Panel administrador» y «Portal colaborador» (por `permissions.context`). La app de
  campo era una pestaña más del panel.

**Ahora** (solo frontend; la base y el guardado no cambian):
- **`buildModuleTabs`** reparte los no curados por prefijo (`MODULO_DE_PREFIJO`):
  - a la pestaña que ya existe (Finanzas, Clientes, Roadmap, Marketing, Inventario…);
  - o a una nueva (`MODULOS_NUEVOS`): Talento, Mapa de Red, VoIP, CRM empresarial, Documentación corporativa,
    Documentos y firmas, Supervisión de equipos, Portal cliente, Monitoreo, Empresa e Inversiones.
  - Talento va agrupado por área (Órdenes de trabajo, Pago y compensación, Asistencia y ubicación, Evidencias y
    calidad, Planta externa…).
  - Con el catálogo de dev, «Otros» queda vacío: los 10 que quedaban, `location_*` y `additional_fields_*`, van a
    Socios y Configuración.
- **Arriba, tres botones con su conteo:**
  - **Sistema web:** la lista de módulos a la izquierda, como el menú, y sus permisos a la derecha;
  - **Portal del colaborador:** los de contexto portal, agrupados por módulo;
  - **App de campo (APK):** la pestaña curada `app` (órdenes, mapa y prospectos en la app, revisar órdenes,
    revisar pines).
- El pie dice «N web · N portal · N app».

**Pruebas:** `tests/js/permisosPorModulo.test.mjs` 2/2. La plantilla y el script compilan con `@vue/compiler-sfc`.

## 2026-12-02 08:16 — Revisión en el navegador y cierre

- **Revisado con el rol Mostrador** (usuario temporal de súper administrador, ya borrado), sin errores en la consola:
  - **Sistema web:** 40 módulos en la lista. Los nuevos van al final en orden alfabético: CRM empresarial,
    Documentación corporativa, Documentos y firmas, Empresa, Inversiones, Mapa de Red, Monitoreo, Portal cliente,
    Supervisión de equipos, Talento y VoIP.
  - **Talento:** 15 grupos.
  - **Portal del colaborador:** 8 permisos.
  - **App de campo:** 5 permisos.
  - Conteos de Mostrador: 302 web, 1 portal, 0 app.
- **Ajuste aparte** (55987e74e): la sección del portal muestra debajo de cada permiso su descripción, igual que la
  web.
- **Limpieza:** se borraron los usuarios temporales de la revisión y sus sesiones, y el worktree de la rama.

## 2026-12-02 09:24 — Etiquetas en español

Pedido: «ponles etiquetas en español a los permisos que salen en inglés».

- **Archivo nuevo** `rol/helper/etiquetasPermisos.js`:
  - `ETIQUETAS_PERMISOS`: etiqueta en español para los 485 permisos que no están curados en `fieldsJson`. Antes se
    veían con su nombre técnico, como «Talento attendance checkin»; ahora dice «Registrar su entrada y salida».
  - `TITULOS_GRUPO`: títulos en español de los grupos. Por ejemplo, «Billing» pasa a «Cobranza» e «Invoice» a
    «Facturas». Los prefijos con el mismo título se juntan en un solo grupo.
- **Dentro de cada grupo**, el permiso de «ver» va primero como principal.
- **Descripciones:** si la descripción de la base dice lo mismo que la etiqueta, ya no se repite debajo.
- **Permisos nuevos:** uno sin línea en el archivo sigue saliendo con su nombre técnico hasta que se le agregue.
- **«Acceso al portal»:** así se llama ahora el grupo de Talento donde está `portal.impersonar`, para no confundirlo
  con el botón de la sección «Portal del colaborador».
- **Pruebas:** `tests/js/permisosPorModulo.test.mjs` 3/3.
- **Revisado en el navegador** con el rol Mostrador, sin errores. El usuario temporal se borró.
