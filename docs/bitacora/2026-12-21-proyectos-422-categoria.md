# 2026-12-21 — Alta de proyectos: 422 al abrir la pantalla y campo «Categoría» vacío

## 2026-12-21 12:52 — Corregido en dev

**Qué se veía:** al abrir Agenda → Proyectos (`/scheduling/project`) la consola mostraba un 422
«Modelo no permitido» de `POST /get-options-select`. Además, el formulario de alta tenía un select
«Categoría» que siempre salía vacío.

**Causa:** el campo «Categoría» (`field_modules`, módulo `Project`, `name = category`) existe desde
2024 sin opciones ni fuente de datos. `getOptions` (`resources/js/helpers/Transform.js`) pedía sus
opciones al servidor igual, con `model: null`, y `QueryGuard::model` lo rechaza con 422. Ningún
proyecto tiene categoría llenada y nada la lee.

**Arreglo:**
- `Transform.js`: `getOptions` solo consulta al servidor cuando el campo trae modelo
  (rama `fix/select-sin-modelo`, merge `324198b8c`). Los 26 lugares que la llaman sí pasan modelo.
- Migración `2026_12_21_120000_ocultar_categoria_alta_proyecto`: pone `include = 0` en esa fila,
  resolviendo el módulo por nombre (los ids difieren entre dev y prod) y solo si sigue sin opciones
  ni fuente. La columna `projects.category` y la fila se conservan; `down()` la vuelve a mostrar
  (rama `fix/ocultar-categoria-proyecto`, commit `5c663dd57`, merge `4bedfe30c`).
  Aplicada en la base de dev.

**Pruebas:** `TicketsPanelResponsablesTest` 3/3 en `megaisp_test`, que se migra completa con la
migración nueva incluida.

**Verificación en el 80 (12:57, tras recompilar):** al abrir `/scheduling/project` ya no sale
ningún 422; los selects de Tipo, Flujo de Trabajo, Project Lead, Socios y Equipo responden 200. El
formulario de alta muestra Título, Descripción, Tipo, Socios, Oficina, Project Lead y Flujo de
Trabajo, sin «Categoría». El usuario temporal de la prueba se borró con su sesión.

**A producción:** sale con la siguiente versión (migración + JS), con el visto bueno de Irving.
