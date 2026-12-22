## 2026-12-22 09:52 — Menú Prospectos, Torre y estilos de librerías viejas

Tres pendientes que quedaron del barrido de pantallas tras dividir `app.js` (ver
`2026-12-22-estilos-globales-tras-division.md`).

### 1. «Manual» y «Vendedores → Prospectos» no terminaban de cargar

- **Manual** (`/empresa/manual`): funciona. Es una página propia, sin el marco Vue del sistema
  (`#init-vue`), y el barrido esperaba ese marco. No hubo nada que corregir.
- **Prospectos**: el menú apuntaba a `/vendedores/prospectos`, que es la ruta de datos (la usan axios y
  JARVIS), y en el navegador se veía la lista cruda en JSON.
  - `ProspectController::index`: quien pide JSON lo sigue recibiendo; el navegador va a la pantalla.
    Un vendedor con ficha, a la pestaña Prospectos de su panel (`/vendedores/seguimiento-me?tab=prospectos`);
    los demás, a la lista del CRM (`/crm/listar`), que todos los roles con ese menú ya pueden abrir.
  - `Panel.vue` abre la pestaña Prospectos con `?tab=prospectos` (lee `currentSearch()`), aunque haya otra
    guardada. `spa-nav` carga la ruta completa para que la barra muestre la dirección final.
  - Pruebas: dos casos nuevos en `tests/Feature/Vendedores/ProspectosDuenoTest.php` (6 pasan) y
    `PermisosRutasVendedoresTest.php` sigue pasando (6).
  - **Queda como estaba, y es del interruptor `UNIFICACION_VENDEDORES_I3`:** con él apagado (dev), la
    compuerta de permisos solo mapea `/vendedores/prospectos` para administración; un rol que no es de
    administración (Vendedor, Mostrador…) rebota a `/` al tocar el menú, antes y ahora. Al prender el
    interruptor, el vendedor llegará a su pestaña.

### 2. Torre: el estado del watchdog se calculaba dos veces

`torre()` y `estadoBase()` mandan el estado del watchdog y el del supervisor; el supervisor lo volvía a
calcular (salud por slot, que relee «trabajando ahora»). Ahora se le pasa el ya calculado
(`SupervisorService::estado($limite, $watchdog)`); sin él, lo calcula como antes.

- Medido con el circuito quieto: 6-12 consultas menos por refresco y la misma respuesta. La ganancia es
  chica (unos 25 ms); el «medio segundo a un segundo» que se estimó el 21-dic era con el servidor saturado.
- Candado en `tests/Unit/Modules/Addons/Roadmap/QueSigueUnicoTest.php`; `TopeQueriesRutasClaveTest` pasa.

### 3. CSS de librerías viejas en cada página

La tabla `packages` daba a ~97 módulos los CSS de select2, bootstrap-multiselect, Choices, toastr,
DataTables (tres hojas) y rangos de fecha (unos 56 KB sin comprimir), y el layout pedía a
`cdn.datatables.net` el CSS de DataTables para Bootstrap 5 en todas las páginas.

- `cargarLibreria()` trae el CSS de select2, multiselect y daterangepicker junto con su JS; Choices (de npm)
  pide el suyo con `cargarEstilos("choices")` desde `Transform.js`. Mismos archivos de siempre, antes del
  primer `<style>` del `<head>`, donde salían.
- toastr: su CSS va con su JS en `bootstrap.js` (la copia de npm es idéntica). El Dashboard no lo tenía.
- DataTables de jQuery: nada lo usa (el tablero viejo del CRM trae el suyo). Fuera, también el CDN.
- `IncludeLibraryTrait` salta esas hojas (`config/librerias.php` → `estilos_bajo_demanda`, `estilos_fuera`).
- Efecto que importa más que los KB: `spa-nav` recargaba la página completa cuando la página destino
  declaraba hojas que la pestaña no tenía. Del Dashboard a `/cliente/crear` por el menú era recarga
  completa; ahora es cambio en sitio.
- Choices no pasa a la copia de npm a propósito: la de `public/` es de otra versión y cambiaría el aspecto.
- `tests/Feature/LibreriasBajoDemandaTest.php` revisa también las hojas (2 pasan). CLAUDE.md, sección
  Frontend, actualizado.

### Verificación en el 80

Merges `73ff892e9`, `ef1e43829`, `1d275021c` y `d45cba312`; compilación final hasta las 09:58.

| Qué | Antes | Ahora |
|---|---|---|
| Menú Prospectos (rol de administración) | JSON crudo | lista del CRM |
| Panel del vendedor con `?tab=prospectos` | pestaña guardada | Prospectos |
| Dashboard → `/cliente/crear` por el menú | recarga completa | cambio en sitio |
| Hojas de la tabla en `/cliente/crear` | 8 + CDN | solo Choices, cuando la pide |
| Peticiones a `cdn.datatables.net` | 2 | 0 |
| toastr en el Dashboard | sin estilo | con estilo |

- `/cliente/crear` se ve igual antes y después (captura comparada).
- El cargador probado dentro de una página real: select2 (JS y CSS) y Choices se bajan una sola vez aunque
  se pidan dos.
- Usuarios temporales creados para revisar en el navegador: borrados, con su ficha de vendedor y su sesión.
