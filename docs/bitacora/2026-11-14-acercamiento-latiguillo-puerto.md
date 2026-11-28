## 2026-11-14 06:12 — Acercamiento a un equipo: datos del latiguillo (#1500) y del puerto trasero (#1534) en main de dev

**Autorización:** delegación de Irving en sesión (14-nov 01:15) para Mapa de Red. Guardia M-S0, sesión 3ea8f963.

- **#1500 (M-S9 F4c):** en `EquipoAcercamiento.vue`, la ficha del latiguillo muestra y edita largo, conectores (con aviso si no coinciden APC y UPC), nota y estado planeado/instalado. Usa la API de #1499, ya en main.
- **#1534 (M-S8 F4b):** al seleccionar un puerto trasero, el acercamiento muestra su tubo, hilo, entrada de origen y estado (`AcercamientoController`).
- **Ambos tocan `EquipoAcercamiento.vue`** y se mezclaron limpios; la plantilla compila.
- **Pruebas por nombre** (AcercamientoEquipo, LatiguilloServicio, PermisosEscritura y RendimientoApi): **17 pruebas, 276 verificaciones, 1 falla**: `test_trazo`, la de siempre (#1371).
- **Para validar a mano (Irving):** abrir el acercamiento de un equipo con un latiguillo y un puerto trasero asignado.
- **Para revertir:** `git revert -m 1` de cada merge, y luego recompilar.

## 2026-11-14 06:14 — M-S8 F4a (#1533): material de M-S6 con empalmes y pigtails, SIN precios

- **Decisión de la guardia** (por delegación de Irving): entrega solo **cantidades y metros, sin precios**. La holgura y la merma son las de M-S6 (`mapared_material_ajustes`). Costear quedaría para una fase aparte y lo decide Irving.
- **Qué hace:** `MaterialSiteService` agrega `terminaciones_odf`: por cada hilo terminado en un ODF, un empalme y un pigtail, más el largo de ruta (largo × escala + holgura, × merma). Cada línea va marcada como «sin precio». No hay migraciones.
- **`MaterialSiteTest`:** 5 pruebas, 30 verificaciones, OK. Una de ellas comprueba que las líneas nuevas no traen importe.
