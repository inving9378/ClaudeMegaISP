<!-- Generada por `php artisan asistente:aprender cobranzablaster` desde docs/modulos/cobranzablaster.md, el menú y las pantallas de alta · huella 06903d1e43ca26f95d3c3d2d800eb175ce6ee687 · 2026-12-17. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# Campañas/Blaster (antes Cobranza)
**En pocas palabras:** llama por teléfono, en automático y con voz generada, a los clientes que deben dinero para recordarles que paguen.

## Para qué sirve
- Se arma una campaña, el sistema carga a los clientes con saldo vencido, servicio activo y teléfono, y los llama en el horario configurado. Si no contestan, reintenta.
- Registra cómo terminó cada llamada: contestada, ocupado, no contestó, fallida o pagada.
- **No suspende el servicio.** Al agotar los intentos, la llamada solo queda como «no contestó», «ocupado» o «fallida». El corte por adeudo sigue siendo el de facturación.
- También sirve para avisos y anuncios, y tiene la configuración de la línea de llamadas que usa Blaster.

## Pantallas
- [Campañas](/cobranza/campanas) — lista de campañas: crearlas, activarlas, pausarlas, eliminarlas y abrir cada una con la acción **Ver** (el ojo), que se abre en otra pestaña.
- [Dashboard](/cobranza/dashboard) — estadísticas de las campañas: llamadas realizadas, contestadas, clientes, saldo consumido, gráficas por día y por hora, y escuchar grabaciones.
- [Sandbox](/cobranza/sandbox) — probar una campaña con clientes de prueba antes de lanzarla.
- [Config. VoIP](/cobranza/voip) — datos de la línea de llamadas y costo de las llamadas.

## Cómo se hace
### Crear, activar o pausar una campaña
Se hace en [Campañas](/cobranza/campanas).
- La campaña puede ser **temporal** o **fija**.
  - **Temporal:** el sistema arma cada día la lista con quien cumpla las condiciones (estado del cliente, zona, caja, «solo los que deben»).
  - **Fija:** tú eliges a los clientes uno por uno, sin importar su estado. Se buscan por nombre, número de cliente o teléfono, o se pega una columna de números de cliente. Con más de un día, se elige **«Una vez»** (a cada cliente una vez en todo el periodo) o **«Cada día»** (toda la lista cada día).
- El periodo puede ser **Un día**, **Rango** (el «hasta» es obligatorio) o **Diario** (sin fin, hasta pausarla).
- «Color en el Dashboard» se elige al crearla o editarla.
- Al revisar la lista antes de llamar se elige si se llama al **Teléfono**, al **Teléfono 2** o a **Los dos**, para toda la lista o cliente por cliente. Por omisión se llama al Teléfono.

### Eliminar una campaña
Se hace en [Campañas](/cobranza/campanas). Solo se puede eliminar una campaña que no esté activa (en pausa, borrador o terminada). Sale de la lista y del Dashboard, pero sus llamadas y grabaciones se conservan. Si hay una llamada en curso, hay que esperar.

### Ver cómo van las campañas
1. Entra a [Dashboard](/cobranza/dashboard).
2. Elige el rango de fechas: Hoy, 7 días, 30 días, Este mes, Mes pasado o fechas a mano.
3. Elige una o varias campañas, o «Todas».

### Probar una campaña
1. Entra a [Sandbox](/cobranza/sandbox).
2. Elige la campaña (también sirven los borradores) y hasta 10 clientes de prueba.
3. Se les llama de inmediato, con el mensaje y la voz de la campaña y un solo intento.

Los clientes de prueba son inventados: no son clientes reales ni se registran en Clientes. Sus llamadas no cuentan en la campaña ni en el Dashboard. La lista muestra cómo le fue a cada llamada. Si una llamada no sale, el motivo dice qué falta; sin voz no se marca.

### Poner el costo de las llamadas
1. Entra a [Config. VoIP](/cobranza/voip).
2. En «Costo de las llamadas» captura los pesos por minuto y cómo cobra el proveedor: por minuto completo, cada 30 s, cada 6 s o por segundo.

Se guarda sola. Sin tarifa, el costo sale «—». Es un cálculo con la tarifa de hoy; lo que cobra el proveedor está en su estado de cuenta.

### Configurar la línea de llamadas
Se hace en [Config. VoIP](/cobranza/voip).
- La línea puede ser **«Por IP, sin contraseña»** (el proveedor la reconoce por la IP desde la que sale) o **«Con usuario y contraseña»**.
- **«Proxy de salida»** se llena solo si el proveedor lo pide.
- **«Salir por»** permite elegir «IP privada» o «IP pública». El proveedor tiene que tener autorizada la IP elegida.
- **«Probar conexión»** revisa que el proveedor conteste y acepte la línea. El resultado «Conexión correcta» no asegura que las llamadas lleguen a los teléfonos: eso solo lo confirma una llamada de prueba en el Sandbox.

## Qué datos pide
### Alta de campaña (dentro de Campañas)
- **Obligatorios:** la pantalla no marca qué es obligatorio.
- **Opcionales:** ninguno.
- **Se llenan solos:** ninguno.

### Línea de llamadas (dentro de Config. VoIP)
- **Obligatorios:** Sip host, Sip username
- **Opcionales:** ninguno

## Quién lo usa
Cobranza y administración. Para ver las pantallas se necesita el permiso de ver; para crear y probar campañas, el de administrar; para la configuración de la línea y el costo, el de configurar. Escuchar grabaciones requiere además un permiso aparte.

## Con JARVIS
JARVIS te explica cómo hacerlo y te da el enlace a la pantalla. Además puede consultar el saldo, los pagos y las facturas de un cliente. No crea, activa ni pausa campañas.

**Importante:** a un cliente o número que ya está en una llamada (de esa campaña, de otra o de una prueba) no se le marca. Espera a que cuelgue y sale en otra pasada. Por eso, con dos campañas activas que comparten clientes, la segunda puede tardar en llamarles.
