<!-- Generada por `php artisan asistente:aprender cobranzablaster` desde docs/modulos/cobranzablaster.md, el menú y las pantallas de alta · huella d6a6a568a633bfab771683ea486afa4a135c3e12 · 2026-12-18. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# Campañas/Blaster (llamadas automáticas de cobranza)
**En pocas palabras:** llama por teléfono, en automático y con voz generada, a los clientes que deben dinero para recordarles que paguen.

## Para qué sirve
- Evita marcar cliente por cliente: el sistema carga a los clientes con saldo vencido, los llama en el horario de la campaña y reintenta si no contestan.
- Guarda el resultado de cada intento: contestada, ocupado, no contestó, fallida o pagada.
- **No suspende el servicio.** Si se acaban los intentos, la llamada solo queda como «no contestó», «ocupado» o «fallida». El corte por adeudo sigue siendo el de facturación.
- Muestra estadísticas de las campañas y tiene la pantalla donde se configura la línea de llamadas.

## Pantallas
- [Campañas](/cobranza/campanas) — lista de campañas: crearlas, activarlas, pausarlas, eliminarlas y ver su avance de hoy.
- [Dashboard](/cobranza/dashboard) — estadísticas de las campañas: cifras, gráficas, clientes y llamadas.
- [Sandbox](/cobranza/sandbox) — clientes de prueba inventados (no son clientes reales ni se registran en Clientes) y llamadas de prueba.
- [Config. VoIP](/cobranza/voip) — configuración de la línea de llamadas y el costo por minuto.

## Cómo se hace
### Crear, activar o pausar una campaña
Se hace en [Campañas](/cobranza/campanas).

Al crearla se elige el tipo y el periodo:
- **Temporal:** a quién se llama depende de condiciones: estado del cliente, lugar (distrito, luego zona, luego caja) y deuda («Todos», «Los que deben» o «Los que no deben»). Cada día arma su lista con quien cumpla las condiciones. Una campaña nueva abre sin filtros.
- **Fija:** los clientes se eligen uno por uno, sin importar su estado (también cancelados). Se buscan por nombre, número de cliente o teléfono, o se pega una columna de números de cliente. Con más de un día se elige «Una vez» (a cada cliente una vez en todo el periodo) o «Cada día» (toda la lista cada día).
- **Periodo:** «Un día», «Rango» (el «hasta» es obligatorio) o «Diario» (todos los días hasta pausarla).
- **Color en el Dashboard:** la campaña toma un color solo y se puede cambiar al crearla o editarla.

### Eliminar una campaña
Se hace en [Campañas](/cobranza/campanas). Solo se puede eliminar una campaña que no está activa (en pausa, borrador o terminada). Sale de la lista y del Dashboard, pero sus llamadas se conservan. Si tiene una llamada en curso, pide esperar.

### Ver estadísticas
1. Entra a Campañas/Blaster → Dashboard (o usa el botón «Dashboard» en la página de Campañas).
2. Elige el rango: Hoy, 7 días, 30 días, Este mes, Mes pasado, o fechas a mano (hasta un año).
3. Elige una o varias campañas, o «Todas».

Ahí se ven llamadas realizadas, contestadas, no contestadas, clientes que contestaron, saldo consumido, gráficas por día y por hora, el detalle por campaña, los clientes y cada llamada, con filtros y reproductor de grabación.

### Ver una sola campaña
En la lista de [Campañas](/cobranza/campanas), usa la acción **Ver** (el ojo). Se abre en otra pestaña el mismo tablero de esa campaña, por omisión «Toda la campaña».

### Poner el costo de las llamadas
1. Entra a [Config. VoIP](/cobranza/voip).
2. En «Costo de las llamadas» escribe los pesos por minuto y elige cómo cobra el proveedor: por minuto completo, cada 30 s, cada 6 s o por segundo.

Se guarda sola. Sin tarifa, el costo sale «—». Es un cálculo con la tarifa de hoy: lo que cobra el proveedor está en su estado de cuenta.

### Configurar y probar la línea
Se hace en [Config. VoIP](/cobranza/voip). Ahí se elige cómo se conecta la línea:
- **«Por IP, sin contraseña»:** el proveedor reconoce la línea por la IP desde la que sale. El usuario es opcional y la contraseña guardada se borra.
- **«Con usuario y contraseña».** Para volver a esta opción hay que escribir la contraseña.
- **«Proxy de salida»:** se llena solo si el proveedor pide que las llamadas salgan por un proxy.
- **«Salir por»:** «IP privada» o «IP pública». La IP elegida debe estar autorizada por el proveedor. Si no hay IP pública disponible, esa opción sale desactivada.

Con «Probar conexión» el resultado correcto es «Conexión correcta». Eso no garantiza que las llamadas lleguen a los teléfonos: eso solo lo confirma una llamada de prueba en [Sandbox](/cobranza/sandbox).

## Qué datos pide
### Alta de campaña (se hace dentro de Campañas)
- **Obligatorios:** la pantalla no marca qué es obligatorio.
- **Opcionales:** ninguno en la lista.
- **Se llenan solos:** ninguno en la lista.

### Configuración de la línea (se hace dentro de Config. VoIP)
- **Obligatorios:** Sip host, Sip username
- **Opcionales:** ninguno en la lista.
- **Se llenan solos:** ninguno en la lista.

## Importante
- A un cliente o a un número que ya está en una llamada (de esa campaña, de otra o de una prueba) no se le marca: espera a que cuelgue y sale en otra pasada. Con dos campañas activas que comparten clientes, la segunda puede tardar en llamarles.
- Al revisar la lista antes de llamar se elige si se llama al Teléfono, al Teléfono 2 o a Los dos, para toda la lista o cliente por cliente. Por omisión se llama al Teléfono.

## Quién lo usa
Cobranza y administración. Ver el Dashboard pide permiso de consulta del módulo; escuchar grabaciones, el Sandbox y la configuración de la línea piden cada uno su propio permiso.

## Con JARVIS
Por ahora JARVIS te explica cómo hacerlo y te da el enlace a la pantalla. También puede consultar el saldo, los pagos y las facturas de un cliente al que se le llamó.
