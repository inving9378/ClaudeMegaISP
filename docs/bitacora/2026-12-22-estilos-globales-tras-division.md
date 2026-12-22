# 2026-12-22 — Botones estirados y fechas sin estilo tras dividir app.js

## 2026-12-22 07:39 — Causa y arreglo

**Qué se veía:** en Pagos, los tres botones («Ir a conciliación», «Cuentas de cobro», «Ligas de pago») ocupaban todo
el ancho; en Documentación corporativa y en Catálogos de Mapa de red, lo mismo, con el ícono encima del texto. En
Tareas, bajo «Fecha terminado», salía un calendario gigante. No llegó a producción.

**Causa:** la división de `app.js` por módulo (21-dic, merge `fa591bfd2`). Cada página baja solo el archivo de su
módulo, y con él solo sus estilos. Dos cosas llegaban antes a todo el sistema desde otras pantallas:
- **Quasar dentro de filas de Bootstrap.** Quasar usa la clase `.row` en sus piezas y Bootstrap 5 le pone
  `width: 100%` a todo hijo de una `.row`. Lo evitaban cinco reglas sin `scoped` de la facturación de vendedores
  (`.q-btn { width: auto !important }` y compañía), desde abril; ahora solo llegaban a Vendedores y Configuración.
  En las plantillas hay 546 botones dentro de filas o barras de Quasar en 199 componentes (muchos en ventanas que
  solo se abren con un clic). El «+» de la ventana de caja de Mapa de red (#3253) era el mismo caso.
- **CSS del selector de fechas.** El código de `@vuepic/vue-datepicker` va en el archivo común (lo usa
  `ComponentFormDefault` por los campos de fecha compartidos), pero su CSS solo lo importaban 17 componentes de
  Finanzas, Tickets y Vendedores. Los otros 21 que lo usan (los tres campos de fecha compartidos, filtros y
  promociones de Clientes, pagos, vendedores) quedaban sin estilo fuera de esos módulos.

**Lo que NO se devolvió:** de las 113 reglas globales que dejaron de llegar a todo el sistema, el resto eran fugas que
empeoraban otras pantallas: por ejemplo, el relleno de los campos (`.q-field--outlined .q-field__control`) pegaba
el texto del buscador al borde, y una regla de Mapas recorría la columna de casillas de las tablas. Con la división
se ven mejor; se dejan así.

**Arreglo:**
- `resources/sass/base/_quasar_bootstrap.scss` (en `app.scss`, que bajan todas las páginas): las cinco reglas de
  vendedores, tal cual.
- Los 21 componentes que usan el selector de fechas importan `@vuepic/vue-datepicker/dist/main.css`, como ya hacían
  los otros 17.
- `tests/Unit/EstilosGlobalesTest.php`: quien importa el selector de fechas importa su CSS, y las reglas de Quasar
  siguen en el CSS común.

**Verificación antes de mezclar** (build del worktree servido por intercepción contra el 80 de hoy; 59 pantallas del
menú, Chromium headless, 1366×800):
- Íconos de fecha gigantes: 5 → 0 (Facturas, Tareas, Mensajes); el selector de fechas queda con estilo.
- Controles estirados a todo el ancho: 29 → 10. Pagos y Catálogos quedan bien; Documentación corporativa pone sus
  cuatro acciones en una fila y «Tarjetas/Lista» a su tamaño. Siguen a todo lo ancho los chips de filtro de
  Documentación corporativa («Todos», «Sin iniciar»…): ya estaban así antes de dividir app.js.
- El buscador de las tablas conserva su relleno; mismos errores que hoy (2 pantallas que no terminan de cargar en
  90 s, iguales en los dos modos).
- `EstilosGlobalesTest` 2/2.

## 2026-12-22 08:02 — Mezclado y compilado en el 80

- Merge `b9b0d3542`; compilación del 80 de 07:57 a 08:00, sin errores. `EstilosGlobalesTest` 2/2 y
  `EstilosPorModuloTest` 2/2 en main.
- En el 80: Pagos y Catálogos sin botones estirados; Tareas, Facturas y Mensajes con el selector de fechas con
  estilo (0 íconos gigantes); el buscador de Internet conserva su relleno. Documentación corporativa: quedan los
  chips de filtro a todo lo ancho, que ya estaban así antes de la división.
- A producción: con la siguiente versión, con el visto bueno de Irving.

## 2026-12-22 08:21 — Chips de filtro de Documentación corporativa

- **Qué se veía:** los chips «Todos», «Sin iniciar», «En proceso» y «Al día» salían cada uno a todo el ancho, uno
  debajo de otro, y el selector «Tarjetas / Lista» debajo de ellos. Ya pasaba antes de dividir app.js.
- **Causa:** la fila era un `.row` y Bootstrap 5 (`.row > *`) le pone width:100% a cada hijo. Además la q-chip trae
  ella misma la clase `.row`, y con el gutter de Bootstrap (-10 px a cada lado) se encimaba con la de al lado.
- **Arreglo** (`DcExpediente.vue`, solo esa fila): flex propio `.dc-filtros` en lugar de `.row`, como ya hacía la
  pantalla con sus tarjetas (`.dc-grid`), y gutter 0 en sus chips. Sin cambios globales.
- En el 80 (merge `d2903f730`, compilación hasta las 08:28): ningún chip a todo lo ancho; Pagos y Tareas siguen bien.
