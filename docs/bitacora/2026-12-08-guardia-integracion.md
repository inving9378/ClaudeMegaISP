## 2026-12-08 16:38 — Guardia de integración: orden de Irving 10:51 (lotes 46 y 47)

Sesión de integración (CC) en dev. Orden escrita de Irving vía Cowork, 8-dic 10:51: mezclar y compilar lo terminado de Inventario y Mapa de red. Resumen para Irving en el item #2715.

### Lo que se mezcló a main de dev y ya está compilado en el 80

**Lote 46** (compilado de 14:14 a 14:47)
- **#2612 Compras, con su arreglo #2639:** material pedido y recibido, recepciones, abonos y saldo con el proveedor.
  - Migración aplicada en dev: 3 tablas nuevas y 3 columnas.
  - Permiso nuevo `inventory_supplier_invoice_cancelar_movimiento`, solo para super-administrator y DESARROLLADOR.
  - 31 pruebas OK.
  - **La clave está APAGADA:** se ve cuando Irving encienda `INVENTARIO_COMPRAS_SALDOS_HABILITADO`.
- **#2495 Plantillas de consumo por tipo de orden** (Inventario › Plantillas de consumo). Se ratificó la desviación #2613: pantalla Blade con script, y el guardado con el permiso de edición de artículos. **Ya se ve:** la clave `INVENTARIO_CONSUMO_AUTOMATICO` ya estaba prendida.
- **#2458:** la caja de empalme ya no tiene la vista Fusiones ni el botón Sincronizar. Solo se quitó el código; las tablas y los datos se conservan, como eligió Irving.
- **#2511:** el letrero de corte de Ruta encendida, con motivo corto.
- **#2515:** a 1366, Capas ya no esconde la Leyenda de colores.
- **#2522:** con el mapa angosto, el chip de proyecto queda como icono.
- **#2626 y #2627:** el arrastre y el zoom de Site «Atrás» hacen menos trabajo por cuadro. La medición está pendiente: #2650 se suelta cuando baje la carga del servidor.
- **Verificación #2649:** 4 de 4 OK.

**Lote 47** (compilado de 16:12 a 16:37), todo de Mapa de red:
- **#2642:** la barra nueva abre un solo menú a la vez y va en un renglón.
- **#2653 y #2654:** Ruta de un cliente siempre responde y ya no traba el buscador general.
- **#2661:** Ducto y túnel se apaga al guardar y con Esc.
- **#2640:** en Banderas el texto se ve nítido.
- **#2647 y #2648:** diagnósticos de la ruta encendida (solo bitácora).
- **Verificación:** #2714.
- **Clave:** la barra nueva ya está prendida en el 80 (`MAPARED_BARRA_NUEVA`). Cada usuario la activa con «Probar nueva barra»; necesita el permiso mapa_red_trazar.

### Lo que quedó fuera y por qué
- **#2618:** el rescate de la rama de #2089. Fuera por orden; Irving lo aprobó a las 14:28 y una terminal lo trabaja.
- **#2499:** en pausa hasta que Irving confirme dónde termina el cable.
- **#2596:** solo traía su bitácora, y la de la otra corrida ya está en main.
- **#2682:** la cobertura Wi-Fi por cliente espera la respuesta de Irving en #2689.
- **Mapa de red en curso** (#2657, #2662, #2665, #2680, #2685 y los nuevos de la tarde): entran en el siguiente lote cuando terminen.
- **Otros módulos esperan mezcla y no se tocaron:**
  - Talento: #2114, #2192, #2249, #2250, #2251, #2255, #2261, #2450 y #1913 (C).
  - CRM: #1801.
  - Seguridad: #1085, #1156 y #1157 (C).
  - OLTs: #2074.
  - Circuito: #2148, #2209 y #2216.
  - Facturación, GPS, CobranzaBlaster y Flotas: sin ramas pendientes.
- **Cambios de permisos que esperan el OK de Irving:**
  - #876 (matriz de permisos por rol)
  - #2016 y #2122 (rutas sin permiso del Core)
  - #2373 (acceso a Inventario por almacén en tres niveles)
  - #1157 (restablecer contraseña con permiso)
  - #1913 (ocultar acciones de Talento)
  - #2524 (OwnScopeFilter)

### Incidente
La mezcla de #2612 falló sus pruebas: dos nombres de índice pasaban del límite de MySQL. Se deshizo, pero otra sesión mezcló a las 14:12 una rama creada en esa ventana y #2612 entró a main sin compuerta.
- Se corrigió hacia adelante con #2639.
- La migración se aplicó en dev solo después del arreglo, con respaldo previo.
- Nunca se aplicó a medias en dev. En la base de pruebas sí quedó a medias, y se saneó.

### Respaldos y reversa
- **Paquete del 80:**
  - lote 46: `/home/meganet/respaldos/80-lote46-20261208-1414/revertir-lote46.sh`
  - lote 47: `/home/meganet/respaldos/80-lote47-20261208-1612/revertir-lote47.sh`

  Cada script regresa el paquete y limpia cachés. Además lista los `git revert -m 1` de cada mezcla, para quitar el código si hace falta.
- **Base, antes de la migración de #2612:** `/home/meganet/respaldos/bd-antes-2612-20261208-1522.sql.gz`, más el diario de las 02:00. Revertir la migración (`migrate:rollback --path=…190000…`) solo con OK de Irving.

### Lecciones
- Una rama con migración nueva se prueba antes fuera de main. Una migración rota hace que cada prueba rehaga `migrate:fresh`: la corrida tardó 3 h (11:05 a 14:12) y main quedó con la mezcla transitoria todo ese tiempo.
- Con la carga del servidor arriba de 12, las vueltas de nivel B se cortan a los 1200 s aunque el commit ya esté hecho, como #2639. La sesión de integración lo mezcla y corre las pruebas por nombre.
