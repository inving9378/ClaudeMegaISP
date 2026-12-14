<!-- Generada por `php artisan asistente:aprender cobranzablaster` desde docs/modulos/cobranzablaster.md, el menú y las pantallas de alta · huella 7d911b560783e15fee48b5a96f942e5c6dce2122 · 2026-12-14. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# Campañas/Blaster (antes «Cobranza»)
**En pocas palabras:** llama por teléfono, en automático y con voz generada, a los clientes que deben dinero para recordarles que paguen, y también sirve para avisos y anuncios.

## Para qué sirve
- Arma campañas de llamadas automáticas con los clientes con saldo vencido, servicio activo y teléfono. Las llama en el horario de la campaña y reintenta si no contestan.
- Registra cómo terminó cada llamada: contestada, ocupado, no contestó, fallida o pagada.
- **No suspende el servicio.** Al agotar los intentos, la llamada solo queda como «no contestó», «ocupado» o «fallida». El corte por adeudo sigue siendo el de facturación.
- Muestra estadísticas de las campañas y guarda la configuración de la línea telefónica con la que se llama.

## Pantallas
- [Dashboard](/cobranza/dashboard) — estadísticas de las campañas: llamadas realizadas, contestadas, clientes, saldo consumido y gráficas.
- [Campañas](/cobranza/campanas) — crear, activar, pausar, ver y eliminar campañas.
- [Sandbox](/cobranza/sandbox) — probar una campaña con clientes de prueba antes de lanzarla.
- [Config. VoIP](/cobranza/voip) — datos de la línea del proveedor y costo de las llamadas.

## Cómo se hace
### Crear, activar o pausar una campaña
Se hace en [Campañas](/cobranza/campanas). Al crearla se define:
- **Tipo:** *Temporal* (a quién llamar sale de condiciones como estado del cliente, zona, caja o «solo los que deben») o *Fija* (clientes elegidos uno por uno, aunque estén cancelados).
- **Periodo:** *Un día*, *Rango* (el «hasta» es obligatorio) o *Diario* (sin fin, hasta pausarla).
- **Color en el Dashboard** y, si se quiere, un **Conmutador** (opciones que el cliente marca con el teléfono).

Una campaña fija de más de un día puede llamar a cada cliente «Una vez» en todo el periodo o «Cada día».

### Revisar a qué teléfono se llama
Al revisar la lista antes de llamar se elige si se llama al Teléfono, al Teléfono 2 o a Los dos. Se puede elegir para toda la lista o cliente por cliente. Por omisión se llama al Teléfono.

### Probar una campaña
1. Entra a [Sandbox](/cobranza/sandbox) y da de alta clientes de prueba. No son clientes reales y no se registran en Clientes.
2. Elige cualquier campaña, también un borrador, y hasta 10 clientes de prueba.
3. Se les llama de inmediato, con un solo intento, con el mensaje y la voz de la campaña.
4. La lista muestra cómo le fue a cada llamada. Las pruebas no cuentan en el Dashboard de la campaña.

### Ver estadísticas
1. Entra a [Dashboard](/cobranza/dashboard).
2. Elige el rango: Hoy, 7 días, 30 días, Este mes, Mes pasado, o fechas a mano (hasta un año).
3. Elige una o varias campañas, o «Todas».

Para ver una sola campaña, en [Campañas](/cobranza/campanas) usa la acción **Ver** (el ojo). Se abre en otra pestaña con el tablero de esa campaña, por omisión desde que se creó.

### Poner el costo de las llamadas
1. Entra a [Config. VoIP](/cobranza/voip).
2. En «Costo de las llamadas» captura los pesos por minuto y cómo cobra el proveedor (por minuto completo, cada 30 s, cada 6 s o por segundo).
3. Se guarda sola. Sin tarifa, el saldo consumido sale «—». Es un cálculo con la tarifa de hoy; lo que cobra el proveedor está en su estado de cuenta.

### Conectar la línea
Se hace en [Config. VoIP](/cobranza/voip). Ahí se elige «Por IP, sin contraseña» o «Con usuario y contraseña». Con «Probar conexión» se revisa el servidor y la línea. En la opción por IP, que el proveedor acepte la IP solo se confirma con una llamada de prueba en el [Sandbox](/cobranza/sandbox).

### Eliminar una campaña
Se hace en [Campañas](/cobranza/campanas). Solo se puede eliminar una campaña que no esté activa (en pausa, borrador o terminada). Sale de la lista y del Dashboard, pero sus llamadas se conservan. Si hay una llamada en curso, hay que esperar.

## Qué datos pide
### Alta dentro de una pantalla del módulo
- **Obligatorios:** la pantalla no marca cuáles son.
- **Opcionales:** (ninguno)
- **Se llenan solos:** (ninguno)

### Datos de la línea del proveedor (dentro de Config. VoIP)
- **Obligatorios:** Sip host, Sip username
- **Opcionales:** (ninguno)

## Quién lo usa
Cobranza y administración. Para entrar al Sandbox y a Config. VoIP se necesitan permisos aparte de los de ver campañas.

## Con JARVIS
Por ahora JARVIS te explica cómo hacerlo y te da el enlace a la pantalla.

**Ojo:** a un cliente o número que ya está en una llamada (de esa campaña, de otra o de una prueba) no se le marca. Espera a que cuelgue y sale en otra pasada. Con dos campañas activas que comparten clientes, la segunda puede tardar en llamarles.
