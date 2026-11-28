## 2026-11-14 02:42 — M-S9 F4a/F4b (#1498, #1499): datos propios del latiguillo integrados a main de dev

**Autorización:** delegación de Irving en sesión (14-nov 01:15) para Mapa de Red. Guardia M-S0, sesión 3ea8f963.

- **#1498, F4a:** migración aditiva en la tabla de conexiones. Agrega columnas opcionales, cada una protegida con `hasColumn` y con su `down()`: largo calculado, holgura, largo manual, conector de cada extremo, etiqueta, nota y estado planeado/instalado con quién y cuándo.
- **#1499, F4b** (ya trae #1498): `Support/Latiguillos.php` calcula el largo desde la ruta por rejillas más la holgura, toma los conectores de cada puerto y avisa cuando no coinciden (APC con UPC). Tiene su API: `GET`, `PUT` y `POST …/estado` sobre `/layers/{site}/latiguillos/{conexion}`, con el candado de edición que ya existe.
- **`PermisosEscrituraTest`:** la cuenta pasa de 75 a **77** rutas que escriben (las 2 nuevas). La rama no la había actualizado; se ajustó en la integración y las 77 devuelven 403 a quien solo ve.
- **Pruebas por nombre** (LatiguilloDatos, LatiguilloServicio, PermisosEscritura, AsignacionesHilo y RendimientoApi): **18 pruebas, 299 verificaciones, 1 falla**: `test_trazo`, la de siempre (#1371).
- **Compuerta #1320:** `configuracion_site` sigue en 13 consultas. **A vigilar:** `buscar` marcó 9 consultas en esta corrida (8 en la de M3); la prueba no falla.
- **Libera** a #1500 (F4c, la pantalla de estos datos).
- **Para revertir:** `git revert -m 1` del merge; el `down()` de la migración quita las columnas.
