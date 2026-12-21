<!-- Generada por `php artisan asistente:aprender cobranzablaster` desde docs/modulos/cobranzablaster.md, el menú y las pantallas de alta · huella 4a68eb0dc783af83a4cb2aecae2f6d213ee9ecee · 2026-12-21. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# Campañas/Blaster (antes «Cobranza»)
**En pocas palabras:** llama por teléfono, en automático y con voz generada, a los clientes que deben dinero para recordarles que paguen.

## Para qué sirve
- Arma campañas de llamadas de cobranza, avisos y anuncios sin marcar cliente por cliente.
- Llama en el horario configurado y reintenta si no contestan.
- Registra el resultado de cada llamada: contestada, ocupado, no contestó, fallida o pagada.
- **No suspende el servicio.** Si se agotan los intentos, la llamada solo queda como «no contestó», «ocupado» o «fallida». El corte por adeudo sigue siendo el de facturación.

## Pantallas
- [Campañas](/cobranza/campanas) — lista de campañas; ahí se crean, activan, pausan y eliminan.
- [Dashboard](/cobranza/dashboard) — estadísticas de las campañas.
- [Sandbox](/cobranza/sandbox) — llamadas de prueba.
- [Config. VoIP](/cobranza/voip) — línea del proveedor y costo de las llamadas.

## Cómo se hace
### Crear y activar una campaña
1. Entra a [Campañas](/cobranza/campanas) y crea la campaña.
2. Actívala. El sistema carga a los clientes y empieza a llamar dentro del horario de la campaña.

Antes de llamar, al revisar la lista se elige si se llama al Teléfono, al Teléfono 2 o a Los dos, para toda la lista o cliente por cliente. Por omisión se llama al Teléfono.

### Tipos de campaña y periodo
- **Temporal:** a quién se llama sale de condiciones (estado del cliente, distrito, zona, caja y deuda). Cada día arma su lista con quien las cumpla.
- **Fija:** clientes elegidos uno por uno, sin importar su estado. Se buscan por nombre, número de cliente o teléfono, o se pega una columna de números de cliente.
- **Periodo:** un día, un rango de fechas o diario (sin fin, hasta que se pause).

### Pausar o eliminar
Se hace en [Campañas](/cobranza/campanas). Se puede eliminar toda campaña que no esté activa (en pausa, borrador o terminada). Sale de la lista y del Dashboard, pero sus llamadas y grabaciones se conservan. Si tiene una llamada en curso, hay que esperar.

### Ver cómo va una campaña
1. En [Campañas](/cobranza/campanas) usa la acción **Ver** (el ojo) y se abre en otra pestaña con el tablero de esa campaña.
2. O entra al [Dashboard](/cobranza/dashboard) y elige el rango de fechas (Hoy, 7 días, 30 días, Este mes, Mes pasado o fechas a mano).
3. Arriba elige una, varias o todas las campañas.

El tablero muestra llamadas realizadas, contestadas, no contestaron, clientes que contestaron, saldo consumido, gráficas por día y por hora, y la lista de llamadas con su grabación.

### Configurar la línea de llamadas
Se hace en [Config. VoIP](/cobranza/voip).
- Elige cómo se conecta la línea: «Por IP, sin contraseña» o «Con usuario y contraseña».
- Si el proveedor lo pide, llena «Proxy de salida».
- «Salir por» define por qué IP sale la línea: IP privada o IP pública. El proveedor debe tener autorizada la IP elegida.
- «Probar conexión» revisa la línea. «Conexión correcta» no garantiza que las llamadas lleguen a los teléfonos. Eso solo lo confirma una llamada de prueba en el [Sandbox](/cobranza/sandbox).
- En «Costo de las llamadas» pon los pesos por minuto y cómo cobra el proveedor. Con eso el Dashboard calcula el saldo consumido. Sin tarifa, el costo sale «—».

### Si una llamada del Sandbox falla
Abre su botón **«Registro»**: dice por qué falló y trae la conversación con el proveedor. Usa «Copiar todo» para mandarlo a soporte o al proveedor.

## Qué datos pide
### Alta de campaña (dentro de [Campañas](/cobranza/campanas))
La pantalla no marca qué es obligatorio y no hay lista de campos.

### Alta de la línea (dentro de Config. VoIP)
- **Obligatorios:** Sip host, Sip username
- **Opcionales:** (ninguno)

## Importante
A un cliente o a un número que ya está en una llamada (de esa campaña, de otra o de una prueba) no se le marca. Espera a que cuelgue y sale en otra pasada. Por eso, con dos campañas activas que comparten clientes, la segunda puede tardar en llamarles.

## Quién lo usa
Cobranza y administración. Para ver las campañas se necesita el permiso de ver. Configurar la línea y el costo requiere el permiso de configurar.

## Con JARVIS
Por ahora JARVIS te explica cómo hacerlo y te da el enlace a la pantalla.
