<!-- Generada por `php artisan asistente:aprender mapa-de-red-caja-servicio` desde docs/modulos/mapa-de-red-caja-servicio.md, el menú y las pantallas de alta · huella 199bf6cc9aabd653b202be62493b46ef10146a09 · 2026-11-19. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# Caja de servicio (Mapa de red)
**En pocas palabras:** La ventana de una caja de servicio o de empalme en el mapa de red, donde se ve su diagrama, sus clientes, sus charolas, sus hilos y sus splitters.

## Para qué sirve
- Ver cómo está armada una caja: charolas, fusiones, buffers y splitters.
- Saber quién cuelga de cada salida, con su servicio, el estado de la ONU y su potencia (Rx).
- Revisar el estado de cada hilo y detectar cortes.
- Ver alertas de potencia y caídas completas de la caja.
- Registrar la orden de activación de un servicio con **«Encender»**.

## Cómo se hace
### Abrir una caja
1. En el mapa, da clic a la caja de servicio o de empalme.
2. Se abre la ventana **«Configurar caja de <tipo> · D1Z25C2»** (el código cambia según la caja).

Cómo leer el código:
- `D1` es el distrito (site).
- `Z25` es la zona (puerto PON).
- `C2` es la caja.
- Una salida de splitter se ve como `D1Z25C2:3`. Con splitter en cascada se ve como `D1Z25C2:6.1`, es decir, salida 6 del primero y salida 1 del segundo.

La insignia de la cabecera indica el tipo de caja:
- Cuadro gris: **empalme**.
- Círculo morado «1»: **primer nivel**.
- Hexágono verde «2»: **segundo nivel**.

El selector de tipo la cambia.

El chip **«Caja: -3.0 dBm entrada»** muestra la potencia que llega a la caja. Si no hay dato, dice «—».

### Abrir la caja de un cliente
1. En la ficha del cliente, da clic a **«Ver caja»**.
2. La caja se abre en la pestaña **«Zona y clientes»** con ese cliente resaltado.
3. Para regresar, usa el botón **«Volver a la ficha del cliente»**.

### Descargar o imprimir el diagrama
1. En la ventana de la caja, abre la pestaña **Diagrama** (es la que aparece primero).
2. Da clic a **Descargar SVG** o a **Imprimir o guardar PDF**.

El plano se genera en el momento y lleva su fecha.

### Agregar una charola
1. En la ventana de la caja, da clic al botón **«+»** de las pestañas de charola.

### Las pestañas, en orden
1. **Diagrama:** el plano de cada charola.
2. **Información:** ficha y datos de la caja.
3. **Zona y clientes:** quién cuelga de cada salida, con servicio, estado de la ONU y potencia (Rx). Siempre muestra la hora de la última lectura. Si la OLT no responde, la pantalla lo dice pero no declara caída.
4. **Charola 1, 2, …:** fusiones, buffers y splitters de esa charola.
5. **Presupuesto:** el presupuesto óptico.

En pantalla chica, las pestañas se deslizan de lado.

### Charolas, hilos y fusiones
- Una charola es de 12 o 24 fusiones. Si se llena, el sistema no deja asignar más y avisa el motivo.
- Un buffer puede repartirse entre dos charolas (por ejemplo, h1–6 en una y h7–12 en otra).
- Cada hilo se muestra con uno de estos estados:
  - **De línea:** pasa derecho, 0 dB.
  - **Fusionado:** con su pérdida en dB.
  - **Corte:** sin continuidad, no entrega señal. Se ve en la caja y como tramo roto en la troncal del mapa.
- Un hilo o una salida ocupados no se pueden asignar otra vez. El sistema avisa «destino ocupado».

### Splitters, cascada y potencias
- Cada splitter resta su pérdida: 1:2 = 3.7 dB, 1:4 = 7.2 dB, 1:8 = 10.5 dB, 1:16 = 13.8 dB, 1:32 = 17.1 dB.
- En cascada, las pérdidas se suman.
- La potencia esperada de cada salida sale de esas pérdidas. La potencia leída viene de la OLT.
- Se genera una **alerta** cuando:
  - una ONU está por debajo de −27 dBm;
  - hay una desviación mayor de 3 dB;
  - un servicio activo tiene la ONU fuera de línea.
- La **caída completa** solo se avisa cuando todas las ONU activas de la caja están fuera de línea y la lectura de la OLT fue buena. Si la OLT no responde, no se declara nada.

### Encender
- **«Encender»** registra la orden de activación del servicio y la ONU.
- En el ambiente de desarrollo solo queda anotada: nunca escribe en la OLT, el MikroTik ni SmartOLT.

## Quién lo usa
Quien trabaja con la red en el mapa. Cada botón depende de un permiso del rol: si un botón no aparece, falta ese permiso. Los permisos se limitan por rol desde la pantalla de **Roles**.

## Con JARVIS
Por ahora JARVIS te explica cómo hacerlo. Todavía no puede abrir ni modificar cajas por ti.
