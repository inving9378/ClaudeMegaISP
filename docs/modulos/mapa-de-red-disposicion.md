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

**Clic:** editar el ODF → columnas, filas y colores de hilo. Los ODF existentes **no cambian solos**; para aplicarles la cuadrícula nueva activa la opción de reconfigurar en su formulario.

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
- **En producción** lo corre Irving con el comando y con respaldo previo; no se hace desde la pantalla.

> Pendiente de confirmar al integrar: nombre exacto del comando y de la pantalla de vista previa (viene en el item de conversión de equipos existentes).

## 5. Acciones en la cabecera de cada equipo

Orden de izquierda a derecha: **ver**, **editar**, el resto de acciones, y **eliminar al final**, separado del resto y **con confirmación**.

[captura: cabecera de un equipo con sus acciones]
