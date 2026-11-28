## 2026-11-20 00:00 — Hoja de visto bueno · Mapa de red, estilos y listados (item #1921)

Solo lectura: no se mezcló, rebasó ni hizo checkout de ninguna rama. «Mezcla» = `git merge-tree --write-tree main <rama>`
(código 0 limpio, 1 conflicto). «Atrás» = `git rev-list --count <rama>..main`. Medido contra el `main` de esta vuelta.
Capturas en `/home/meganet/circuito/capturas-<id>/`. Todos los items están en `aprobado_irving`, esperando merge (auto-merge B/C en pausa).

| Id | Qué cambia (antes → ahora) | Ruta a revisar | Capturas | Mezcla limpio | Atrás | Pruebas que dice el cierre / faltan |
|---|---|---|---|---|---|---|
| #1809 | Antes las cajas (NAPs) se veían todas igual. Ahora el panel Capas trae «Color de cajas» (por zona PON o por puerto de salida) con leyenda, y al pasar el cursor se ve de qué OLT/tarjeta/PON sale. | `/mapa-red` → panel Capas → Color de cajas | 3 (claro zona, claro puerto, oscuro zona) | Sí (rc 0) | 1 | TrazabilidadCajasTest 2/2, RendimientoApiTest 6/6. Falta captura del tooltip OLT→tarjeta→PON (en dev el encuadre no mostró cajas). |
| #1813 | Solo capturas del Mapa en claro y oscuro (sin código). Hallazgos: el campo «Filtrar» del panel izquierdo casi no se ve en oscuro y la columna de botones de dibujo (abajo a la derecha) aún tiene cuadros blancos. | `/mapa-red` | 2 (claro y oscuro; el resto son scripts auxiliares) | Sí | 66 | Sin código, sin pruebas. El sub-item de los defectos no se pudo crear (profundidad máxima). |
| #1852 | Validación en navegador, sin código: la configuración de un site y de una caja NAP abre y se reabre igual tras recargar; el mapa viejo (`/mapas`) sigue 200. Hallazgo: el panel lateral queda tapado por el mapa a 1900x1000. | `/mapa-red?nodo=network:9688` → panel de la ficha → Editar | sin capturas | Sí | 3 | Playwright con usuario temporal ya borrado; sin errores JS. Solo bitácora. |
| #1882 | Revisión comparativa de entradas al site vs mockup (sin capturas): el cable negro trasero está programado pero nunca aparece porque ninguna pantalla guarda el plan del ODF (0/18 ODF); la troncal propuesta a menos de 200 m no existe. Registró #1892, #1893 y #1894. | `/mapa-red` → clic en el site → Configurar → Dispositivos y conexiones (informe en `docs/bitacora/2026-11-19-item-1882.md`) | sin capturas | Sí | 66 | Revisión por código/BD/API; no aplica phpunit. |
| #1898 | Antes «Encender» de cada puerto no dejaba la ruta fija. Ahora fija la ruta con hormigas constantes; se apaga por puerto, hay contador, «Apagar todas las rutas», tope de 12 y se recuerda por usuario y site. | `/mapa-red?nodo=network:<id de un site con conexiones>` → clic en el site → Configurar → Dispositivos y conexiones | sin capturas (claro/oscuro pendientes de Irving) | Sí | 33 | Pruebas JS 5/5 y build verificados; sin cambios de backend. Faltan capturas. |
| #1900 | Al abrir un site, el sistema lee en segundo plano el plan de entradas de fibra de cada ODF (todavía sin botones de edición, solo lectura). | `/mapa-red` → abrir un site con ODF (Configuración del site) | sin capturas | Sí | 33 | Build npm OK, rutas backend confirmadas. No hay efecto visible aún. |
| #1902 | Corrida de RendimientoApiTest (6/6) con antes/después documentado en `docs/bitacora/2026-11-19-item-1902.md`. Solo documentación. | `/mapa-red?nodo=network:<id>` → Configurar → Dispositivos y conexiones | sin capturas (claro/oscuro pendientes, sin sesión de navegador) | Sí | 58 | RendimientoApiTest 6/6. Faltan las capturas claro/oscuro en 2 sites. |
| #1903 | Nuevo servicio que, dado un site, encuentra troncales a ≤200 m (radio configurable) y dice cuántos hilos tienen y cuántos libres. Sin pantalla. | API GET `/mapa-red/api/layers/{site}/troncales-cercanas` | sin capturas (no hay UI) | Sí | 2 | TroncalesCercanasTest 2/2, RendimientoApiTest 6/6 sin empeorar la línea base. |
| #1905 | En Información del site → Apariencia, cuando el color guardado no coincide con una muestra, el aviso decía «El color guardado no está en las muestras»; ahora dice «Color personalizado». | `/mapa-red` → Configuración → Información del site → Apariencia (color de fondo) | sin capturas | Sí | 58 | Solo diff (1 línea); build omitido por cola del semáforo. Falta compilar y ver. |
| #1836 | Los selectores largos de cliente/prospecto y de opciones largas tienen sus estilos encerrados en su componente (`scoped` + `:deep()`) y se ven igual que antes. | `/finanzas/invoices` (filtros Cliente y Periodo) | 2 (claro y oscuro) | Sí | 1 | `npm-build.sh` compiló OK. |
| #1839 | Revisión del código de listados con Datatable.vue tras F1: Acciones queda siempre al final y fija a la derecha. Solo bitácora (Datatable.vue sin tocar). | `/administracion/sucursal`, `/colonia`, proveedores, `facturas_proveedor` | 16 (4 listados × claro/oscuro × 1366/1920) | Sí | 1 | Sin código, no se corrió phpunit. Falta probar ocultar 3/5/todas las columnas (guarda config). |
| #1844 | Las tablas de puertos PON y de ONUs sin configurar de la OLT usan el estilo de listado: filas compactas y texto completo al pasar el ratón. | `/olts` → detalle de una OLT → pestañas PON y ONUs sin configurar | sin capturas | Sí | 2 | `npm-build.sh` OK. Faltan capturas. |
| #1845 | Las tablas de Puertos uplink y de VLANs de la OLT usan el mismo estilo de listado (filas compactas, texto completo al pasar el ratón). | `/olts` → detalle de una OLT → pestañas Uplinks y VLANs | 1 útil (`olts-lista.png`, solo la lista; el resto son scripts auxiliares) | Sí | 1 | Diff de 3 líneas por archivo; compilación OK en vuelta previa. Faltaron capturas de las pestañas (build >10 min). |
| #1847 | 10 tablas de vendors/billing (cortes de caja ×5, facturas ×3, pagos y transacciones temporales) recortan con «…» el texto largo y muestran el completo al pasar el ratón; datos, totales y paginación no cambian. | `/vendors/billing` | sin capturas | Sí | 1 | Diff verificado, build previo compiló los 10 componentes. Faltan capturas. |
| #1857 | Su rama no se debe mezclar: main ya quitó el `scope` inválido de los 7 formularios de dispositivos (2ff7c6473), sin cambio visual. | `/mapared` (formularios de dispositivos) | sin capturas | **No (rc 1)**: conflicto en `FormJunction`, `FormOltComponent`, `FormOrganizerComponent`, `FormRouterComponent`, `FormSplitterComponent`, `FormSwitchComponent`, `FormZone` (todos en `resources/js/components/module/mapared/components/devices/`) | 100 | Cerrado sin integrar; pasar a `scoped`+`:deep` requeriría visto bueno visual. Recomendación: descartar la rama. |
| #1858 | Solo `EquipoAcercamiento.vue` pasa a `<style scoped>`; los otros 3 archivos de configuration quedan globales a propósito (bitácora `2026-11-19-item-1858.md`). | Mapa de red → Configuración (EquipoAcercamiento) | sin capturas | Sí | 131 | Verificado por grep que `mr-acerca*` solo se usa ahí y en la regla oscura global de `LeafletMapRed.vue`. Falta revisión visual claro/oscuro. |

### Orden sugerido de revisión

**1. Mezcla limpio y con capturas** (revisar primero, bajo riesgo):
1. #1836 — `/finanzas/invoices` (2 capturas, 1 commit atrás).
2. #1839 — 4 listados (16 capturas; solo bitácora).
3. #1809 — `/mapa-red` → Capas → Color de cajas (3 capturas; falta tooltip).
4. #1813 — capturas del modo oscuro (solo documentación, 2 capturas útiles).
5. #1845 — OLT Uplinks y VLANs (1 captura útil de la lista).

**2. Mezclan limpio, sin capturas** (ver en el 80 o el 8081 tras mezclar o desde la rama):
- Con cambio visible: #1898, #1905, #1844, #1847, #1858.
- Sin efecto visible o solo documentación: #1900, #1903 (API sin pantalla), #1852, #1882, #1902.
- Las ramas que van muy atrás (#1813, #1882: 66; #1898, #1900: 33; #1902, #1905: 58; #1858: 131) mezclan limpio hoy, pero conviene mezclarlas pronto porque el riesgo de conflicto crece con cada commit nuevo de main.

**3. Chocan o no se deben mezclar:**
- #1857 — conflicto en los 7 formularios; main ya resolvió el objetivo. Se sugiere descartar la rama, no mezclar.

### Notas
- Todas las ramas se midieron en solo lectura; nada se rebasó ni se mezcló.
- Los directorios de capturas de #1813 y #1845 incluyen scripts auxiliares (`cap.cjs`, `sesion.php`, `cookie.txt`): no son capturas.
- Para #1857 y #1858 el item no registra `enlace_revision`; la ruta anotada sale del texto del cierre.
