## 2026-11-27 07:15 — Limpieza de items abiertos de Clientes, Portal Cliente y Talento

**Pedido (David):** «limpia los que sean de clientes, portal clientes, talento», con la opción «cerrar los ya hechos»:
se revisó cada item contra main y contra la app de campo, y se cerraron solo los que ya estaban hechos. Los demás quedan
como estaban.

**Revisados:** 55 abiertos (7 de Clientes, 2 de Portal Cliente y 46 de Talento).

**Cerrados (8)**, con `merge_commit`, reporte en llano y enlace de revisión (o `sin_ui` con motivo), pasando
`JarvisService::verificarCierre`:
- Fase E de #1200, en main de dev desde el 12-nov con autorización de Irving:
  - #1379 E2, equipos fijos (2db5f864e);
  - #1380 E3, asignar a un equipo (8da46ff27);
  - #1381 E4, equipo en el listado y el detalle (8da46ff27);
  - #1383 E6, familias de tipos (8da46ff27).
- Hechos con la app de campo 1.36–1.45 y su servidor:
  - #1310, la app funciona sin señal (9168e31fa + app 1.40). Se hizo con AsyncStorage y la llave X-Idempotencia, no
    con SQLite y client_uuid;
  - #1312, pines y evaluación del encargado (b4b9e40f7);
  - #1313, ruta grabada con la pantalla apagada (9168e31fa);
  - #1314, aviso de privacidad y aviso de ubicación (9168e31fa).

Antes de cerrar se simuló, en una transacción deshecha, que ningún dependiente (#1382, #1384, #1385, #1288) pasara a
despachable, y se volvió a comprobar después de cerrar.

**No se cerraron, aunque lo parecían:**
- #991: le falta el tráfico pico contra la velocidad contratada. Ya se puede hacer, porque `cliente_metricas` existe
  (#988 cerró).
- #1382 (E5): no se documentaron los puntos de extensión para D, F y G.
- #1742 y su paraguas #1289: el push de la app sigue con la API vieja `fcm/send` y no hay `google-services.json`.
- #1754: la inspección de calidad de la app no reduce la foto a 1600 px; solo lo hace EvidenciaScreen.
- #1288: la app crea órdenes solo desde un pin; no hay alta general de órdenes.
- #1323: falta saber el cuarto tipo de planta externa.
- #1328 y #1422: no empezados.
- Los paraguas cierran solos con sus hijos: #862, #911, #930, #1165, #1173, #1206, #1731, #1736, #1867, #2146 y #1200.
- Los que esperan a Irving siguen igual: #1224, #2034, #2188, #2193, #2197, #1203–#1205, #1279, #1740, #1913, #1918,
  #1997 y #2114, entre otros.

**Anotado en #1200** (lo que queda de la Fase E):
1. Captura de `/talento/equipos` y regresión con una orden normal de Instalación.
2. La familia de los tipos #16 y #17.
3. La app de campo no muestra el equipo de la orden. El campo `equipo` de E4 solo sale en la web, y en la app
   `ot.equipo` es el equipo de red (router), así que en la app debe ir con otro nombre.
4. Salir a producción con `ordenes_equipo` y `participantes_d8` apagados.

**Regla nueva (David, 27-nov):** lo que cambie en Talento, Clientes o el Portal Cliente se lleva también a las apps.
«Mi Meganet» abre el portal en una vista web, así que le llega solo al publicarse. La app de campo es nativa, así que
se agrega a mano.
