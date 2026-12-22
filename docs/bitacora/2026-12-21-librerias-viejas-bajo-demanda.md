# 2026-12-21 — Librerías viejas solo en las pantallas que las usan

## 2026-12-21 16:16 — Cambio y verificación en dev

**Qué se veía:** la Torre (y casi todas las pantallas) tardaba en quedar lista. Además del servidor saturado (carga
14–22 en 4 núcleos, 20–33 % de CPU para el hipervisor, swap llena, compilaciones simultáneas), cerca de 97 módulos
bajaban en cada visita unos 3.5 MB de JavaScript viejo desde la tabla `packages` (`IncludeLibraryTrait`), los
usaran o no: pdfmake y sus fuentes (2 MB), CKEditor 5 (0.7 MB), ApexCharts global (0.47 MB), DataTables de jQuery y
sus botones, jszip, select2, Choices y bootstrap-multiselect.

**Quién las usa de verdad (inventario):**
- DataTables de jQuery, sus botones, pdfmake, sus fuentes y jszip global: nadie. La vista que los iniciaba
  (`meganet/shared/table/init_datatable.blade.php`) no la incluye ninguna; el tablero viejo del CRM trae su propia copia.
- Choices: solo `helpers/Transform.js`, que ya la importa de npm.
- bootstrap-multiselect, CKEditor y daterangepicker: solo `helpers/Transform.js` (campos de formulario).
- select2: los diálogos «cambiar zona» de tres listas de Inventario.
- ApexCharts global: las gráficas de Pagos y Transacciones de la ficha del cliente.

**Arreglo:**
- `resources/js/helpers/librerias.js`: `cargarLibreria(nombre)` baja la librería una sola vez por pestaña, cuando
  un componente la pide. Lo usan Transform.js (multiselect, editor, rango de fechas), los tres diálogos de Inventario
  (select2) y las dos gráficas de facturación (ApexCharts).
- `config/librerias.php`: lista de los JS que el layout ya no imprime; `IncludeLibraryTrait` los salta. Los CSS de
  `packages` siguen igual. Sin migraciones ni cambios en la base: para volver atrás basta con quitar una ruta del config.
- `tests/Feature/LibreriasBajoDemandaTest.php`: el layout ya no las imprime pero sí lo demás; las rutas del config y
  del cargador coinciden y los archivos existen.

**Verificación antes de mezclar** (build del worktree servido por intercepción, HTML sin las librerías, igual que
con el cambio; Chromium headless, base de dev, carga 13–21):
- Seis pruebas de uso, cada una en el sitio actual y en la versión nueva; las seis pasan en las dos: multiselect de
  «Socios» en el alta de proyecto, multiselect de equipos en Tareas, editor en «+ Agregar mejora» de una versión,
  gráficas de Pagos y Transacciones en la ficha del cliente, rango de fechas del alta de transacción y select2 del
  diálogo «cambiar zona» de Inventario. Con el cambio cada pantalla baja solo la librería que usa
  (antes, tres a cinco en cada una).
- Recorrido del menú, 59 pantallas en los dos modos: 0 errores de JavaScript y 0 avisos en ambos; Vue monta en
  5.2 s de promedio contra 6.7 s. 17 pantallas mostraron distinto texto a los 4 s; las 5 que mostraban menos se
  repitieron esperando a que el texto se estabilizara y quedan idénticas en los dos modos.
- `LibreriasBajoDemandaTest` 2/2 en `megaisp_test`.

**Mezcla en dos pasos:** primero el cargador y sus usos (con las librerías todavía en el HTML, `cargarLibreria` no
hace nada), compilación del 80, y después el filtro del servidor. Así no hay ventana en la que el 80 sirva el JS
viejo sin las librerías.

**Pendiente:** se mantienen en cada pantalla los CSS de `packages` (select2, multiselect, Choices, DataTables) y el
CSS de DataTables del CDN en `head.blade.php`; son livianos y Choices (npm) usa el suyo.

## 2026-12-21 16:47 — Mezclado y compilado en el 80

- Paso 1 (cargador y usos): merge `90838b064`, compilación del 80 de 16:29 a 16:39, sin errores.
- Paso 2 (el layout ya no las imprime): merge `22f0e0454`. 17 rutas fuera; `/releases`, `/scheduling/project` y
  `/cliente/editar/30` ya no traen ninguna etiqueta de las librerías viejas.
- En el 80: las seis pruebas de uso pasan, y cada pantalla baja solo la librería que usa. Recorrido de 59 pantallas:
  0 errores y 0 avisos; Vue monta en 2.0 s de promedio. Las 8 pantallas con distinto texto que el recorrido simulado
  muestran más (sus datos llegaron dentro de la ventana), ninguna menos.
- A producción: con la siguiente versión, con el visto bueno de Irving.
