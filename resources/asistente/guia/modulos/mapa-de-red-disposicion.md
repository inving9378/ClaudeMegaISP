<!-- Generada por `php artisan asistente:aprender mapa-de-red-disposicion` desde docs/modulos/mapa-de-red-disposicion.md, el menú y las pantallas de alta · huella 199aba6fc700e5f6885f3a64cce9a8d8439bf1be · 2026-11-18. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# Mapa de red: cómo se dibujan los equipos del rack
**En pocas palabras:** Aquí eliges cómo se dibujan los puertos de cada equipo del rack (ODF, router, switch y OLT) sin cambiar el número de ningún puerto.

## Para qué sirve
- Dibujar los equipos del rack igual que se ven en la realidad: ODF/organizador, router, switch y OLT.
- Cambiar solo **dónde se dibuja** cada puerto. El número de cada puerto nunca cambia.
- Avisar si un ODF no cabe en las U que tiene.
- Redibujar equipos que ya existen, sin tocar puertos, conexiones, hilos asignados, zonas ni mediciones.

## Cómo se hace
Todo se hace en la pantalla de configuración del site (racks y equipos).

### ODF / organizador
1. Edita el ODF.
2. Ajusta las columnas, las filas y los colores de hilo.
3. Los puertos se numeran por filas: la fila 1 lleva del 1 al número de columnas, la fila 2 sigue, y así sucesivamente.

**Modo «un buffer por fila» (12 columnas):**
- Cada fila es un buffer, con un chip **B1…B8** al costado.
- Un encabezado de 12 colores con dos letras marca la fibra de cada columna: AZ NA VE CA GR BL RO NE AM VI RS AQ. Va arriba y, si no se apaga, también abajo.
- Si pasas el cursor sobre un puerto, se resaltan su fila y su columna. El mensaje dice, por ejemplo: «Puerto 87 · Buffer 8 negro · fibra 3 verde».
- En la vista de acercamiento del equipo, el interruptor **«Franja de color por puerto»** pinta cada puerto con el color de su fibra.

**Cuántas U pide:**
- 12 columnas × 8 filas con los dos encabezados pide **6U**.
- Con la franja de abajo apagada pide **5U**.
- El sistema avisa si el equipo no cabe en sus U, pero no las cambia por su cuenta. Tú decides.

### Reconfigurar un ODF que ya existe
1. Los ODF existentes no cambian solos.
2. Para aplicarles la cuadrícula nueva, activa la opción de reconfigurar en el formulario del ODF.

### Disposición de puertos de un router o switch
1. Abre el formulario del equipo y ve a la sección **«Disposición de puertos»**.
2. Elige las **filas**: 1 o 2.
3. Elige **dónde está el puerto 1**: a la izquierda o a la derecha. En el dibujo se marca con una **«1º»**.
4. Si usas 2 filas, elige el **orden**:
   - *Impares arriba*: 1 arriba, 2 abajo, 3 arriba…
   - *Pares arriba*.
   - *Por filas*: la primera mitad arriba y la segunda abajo.
5. Los puertos SFP / SFP+ siguen la numeración y se dibujan después del cobre (25, 26…).
6. La cabecera del equipo resume lo elegido con una regla, por ejemplo «1 → 24», «24 ← 1» o «2 filas · impares arriba».

### Invertir el sentido de una tarjeta de OLT
1. Cada tarjeta se dibuja con su sentido de numeración: una flecha «0 → 15» o «15 ← 0».
2. Si tienes permiso de edición, haz clic en el sentido de la tarjeta para invertirlo.
3. Solo cambia el orden visual. Los números y las conexiones no cambian.
4. El **primer número de tarjeta** (0 o 1) se elige al ligar el equipo con la OLT real. Define cómo se rotulan las tarjetas, por ejemplo «2/09».

### Redibujar equipos que ya existen
- Los equipos existentes no se redibujan solos.
- El modo es **«solo redibujar»**: no toca números de puerto, conexiones, hilos asignados, zonas ni mediciones.
- Se ofrece una vista previa antes de aplicar.
- Renumerar puertos no forma parte de esto. Es un trabajo aparte.
- En producción lo hace Irving, con respaldo previo. No se hace desde la pantalla.

### Acciones en la cabecera de un equipo
- De izquierda a derecha: **ver**, **editar**, el resto de las acciones y **eliminar** al final.
- Eliminar va separado del resto y pide confirmación.

## Quién lo usa
Personal de red y administración que configura los racks y equipos del site. Solo quienes tienen permiso de edición pueden invertir el sentido de las tarjetas de una OLT.

## Con JARVIS
Por ahora JARVIS te explica cómo hacerlo. No dibuja ni cambia equipos por ti.
