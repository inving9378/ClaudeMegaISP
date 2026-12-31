# Mapa de red — guía corta: cómo se dibujan los equipos del rack

> Guía para el usuario (qué se ve y qué clic dar). Módulo `MapaRed`, pantalla de configuración del site (racks y equipos). Una pantalla por tema. El **número de cada puerto nunca cambia**: todo lo de esta guía solo cambia **dónde se dibuja** el puerto.

## 1. ODF / organizador

**Qué se ve:** una cuadrícula exacta de *columnas × filas*, con los puertos numerados **por filas** (la fila 1 lleva del 1 al N de columnas, la fila 2 sigue, etc.).

**Modo «un buffer por fila» (12 columnas):**
- Con 12 columnas, cada fila es un buffer (chip **B1…B8** al costado).
- Un **encabezado de 12 colores** con dos letras marca la fibra de cada columna: AZ NA VE CA GR BL RO NE AM VI RS AQ. Va **arriba** y, si no se apaga, también **abajo**.
- Pasa el cursor sobre un puerto: se resaltan su fila y su columna, y el tooltip dice «Puerto 87 · Buffer 8 negro · fibra 3 verde».
- En la vista de acercamiento del equipo, el interruptor **«Franja de color por puerto»** pinta además cada puerto con su color de fibra.

**Cuántas U pide:** 12 columnas × 8 filas con los dos encabezados pide **6U**; con la franja de abajo apagada, **5U**. El sistema **avisa** si el equipo no cabe en las U que tiene, pero **no cambia las U por su cuenta**: tú decides.

**Fuera del modo buffer** (columnas distintas de 12) el formulario ofrece **«origen del panel»**: el puerto 1 queda a la izquierda (por defecto) o a la derecha de cada fila. Solo cambia el dibujo.

**Clic:** editar el ODF → columnas, filas y colores de hilo. La franja de abajo se apaga en el formulario (guarda `fibras_abajo`). Los ODF existentes **no cambian solos**; para aplicarles la cuadrícula nueva activa la opción de reconfigurar en su formulario.

[captura: ODF 12 × 8 con encabezado de colores arriba y abajo]

## 2. Router y switch

**Disposición de puertos** (sección «Disposición de puertos» del formulario del equipo):
- **Filas:** 1 o 2.
- **Dónde está el puerto 1:** a la izquierda o a la derecha. Se marca con una **«1º»** en el dibujo.
- **Orden con 2 filas:** *impares arriba* (1 arriba, 2 abajo, 3 arriba…), *pares arriba*, o *por filas* (la primera mitad arriba, la segunda abajo).
- **SFP / SFP+:** siguen la numeración, se dibujan después del cobre (25, 26…).

**La regla en la cabecera** resume lo elegido: «1 → 24», «24 ← 1», «2 filas · impares arriba».


[captura: switch de 24 puertos en 2 filas con la regla en la cabecera]

## 3. OLT

Cada **tarjeta** se dibuja con su **sentido de numeración** (flecha «0 → 15» o «15 ← 0»).
- Con permiso de edición, **clic en el sentido** de la tarjeta lo invierte (solo el orden visual; números y conexiones no cambian).
- El **primer número de tarjeta** (0 o 1) se elige al ligar el equipo con la OLT real y define cómo se rotulan las tarjetas («2/09»).

[captura: OLT con dos tarjetas en sentidos distintos]

## 4. Reconfigurar equipos que ya existen

- Los equipos existentes **no se redibujan solos**.
- El modo es **«solo redibujar»**: los números de puerto, las conexiones, los hilos asignados, las zonas y las mediciones **no se tocan**.
- Se ofrece una **vista previa** antes de aplicar.
- Renumerar puertos **no** forma parte de esto (es un trabajo aparte).
- **Desde la pantalla** (botón «Reconfigurar disposición», ícono de varita): en el formulario de cada ODF, router, switch y OLT (ese equipo) y en la configuración del site (en lote, solo con permiso de edición). Muestra por equipo *Cambiaría / Sin cambio / Omitido / Informativo*, avisa si las U no alcanzan y nunca aplica solo: pide confirmación, guarda un respaldo y ofrece **«Deshacer»**. Rutas: `GET /devices/{id}/reconfigurar-disposicion`, `GET /layers/{site}/reconfigurar-disposicion`, `POST …/aplicar` y `POST …/deshacer` (las dos que escriben exigen permiso de escritura del contenido del site).
- **Por consola:** `php artisan mapared:disposicion-reconfigurar` (vista previa por defecto; opciones `--ids`, `--site`, `--tipo`, `--ajustar-u`, `--aplicar`, `--dry-run`, `--confirmar-cada`, `--deshacer=<respaldo>`). Inventario previo de solo lectura: `mapared:disposicion-inventario`.
- **En producción** lo corre Irving con el comando, con respaldo previo y entrada en `docs/bitacora/` antes de escribir (el comando lleva candado de producción y pide `--confirmar-produccion="APLICAR EN PRODUCCION"`).

## 5. Mover un equipo de rack

`PUT /layers/{site}/disposicion` y `POST …/equipos/{device}/mover-rack` (con su vista previa, que no escribe) reacomodan los equipos en U. Es aparte de esta guía: no cambia puertos ni conexiones.

## 6. Acciones en la cabecera de cada equipo

Orden de izquierda a derecha: **ver**, **editar**, el resto de acciones, y **eliminar al final**, separado del resto y **con confirmación**.

[captura: cabecera de un equipo con sus acciones]

## 7. Banderas y lo que ya no aplica

- Esta guía **no depende de ninguna bandera de `config/mapared.php`**: la disposición se guarda en la `data` de cada equipo (`disposicion`, `origen_panel`, `buffer12`, `fibras_abajo`, `primera_tarjeta`) y no hay interruptor para apagarla.
- Las banderas de `config/mapared.php` (cinta, bandeja de llegada, rejillas, etc.) controlan otras partes del mapa, no el dibujo del rack.
- **Ya no aplica:** la nota que decía que faltaba confirmar el nombre del comando y de la vista previa; ambos existen (sección 4).
