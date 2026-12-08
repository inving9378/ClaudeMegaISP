<!-- Generada por `php artisan asistente:aprender cobranzablaster` desde docs/modulos/cobranzablaster.md, el menú y las pantallas de alta · huella be2eac12fb2e43eded5057e4d57d5ffed717f2a8 · 2026-12-06. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# Campañas/Blaster (antes Cobranza)
**En pocas palabras:** Hace llamadas telefónicas automáticas, con voz generada, a clientes que deben dinero (o a quien tú elijas) para recordarles que paguen o darles un aviso.

## Para qué sirve
- Evita marcar a mano a cada cliente moroso: creas una campaña, el sistema arma la lista, llama en el horario que configures y reintenta si no contestan.
- Sirve también para avisos y anuncios, y puede ofrecer un menú de teclas (conmutador) para pasar con un asesor o escuchar promociones.
- **No suspende el servicio.** Si se agotan los intentos, la llamada solo queda como «no contestó», «ocupado» o «fallida». El corte por adeudo lo sigue haciendo Facturación.
- Muestra estadísticas de las campañas y cuánto cuestan las llamadas.

## Pantallas
- [Campañas](/cobranza/campanas) — lista de campañas: crear, activar, pausar, ver, editar y eliminar.
- [Dashboard](/cobranza/dashboard) — estadísticas de las campañas: llamadas, contestadas, clientes, gráficas y saldo consumido.
- [Sandbox](/cobranza/sandbox) — clientes de prueba y llamadas de prueba.
- [Config. VoIP](/cobranza/voip) — datos de la línea con la que se llama y costo de las llamadas.

## Cómo se hace
### Crear, activar o pausar una campaña
Se hace en [Campañas](/cobranza/campanas).

### Elegir el tipo de campaña y el periodo
Se elige al crear la campaña en [Campañas](/cobranza/campanas).
- **Temporal:** la lista sale de condiciones (estado del cliente, zona, caja, «solo los que deben»). Cada día arma la lista con quien las cumpla.
- **Fija:** tú eliges a los clientes uno por uno, sin importar su estado. Se buscan por nombre, número de cliente o teléfono, o se pega una columna de números de cliente. Si dura más de un día, eliges «Una vez» (a cada cliente una vez en todo el periodo) o «Cada día» (toda la lista cada día).
- **Periodo:** «Un día», «Rango» (del día al día; el «hasta» es obligatorio) o «Diario» (todos los días hasta que la pauses).

### Elegir a qué número se llama
Al revisar la lista antes de llamar:
1. Arriba elige «Teléfono», «Teléfono 2» o «Los dos» para toda la lista (aparece si alguien tiene los dos).
2. En cada renglón puedes cambiar el número cliente por cliente con su casilla.

Por omisión se llama al Teléfono. Si falta el número elegido, se llama al otro. Con «Los dos», el segundo número suena hasta que termina el primero.

### Agregar un menú de teclas (conmutador)
1. Al crear o editar la campaña (también si ya está activa), abre la sección «Conmutador».
2. Escribe lo que dice cada opción. Cada tecla (0 a 9, sin repetir) puede pasar a un grupo de timbrado, pasar a una extensión, escuchar promociones o colgar.
3. Usa «Escuchar» para oír cómo queda el texto con la voz de la campaña.

Si el cliente no marca, las opciones se repiten hasta tres veces y se despide. Quien contesta ve el número y el nombre del cliente.

### Ver las estadísticas
1. Entra a [Dashboard](/cobranza/dashboard).
2. Elige el rango: Hoy, 7 días, 30 días, Este mes, Mes pasado, o fechas a mano (hasta un año).
3. Elige una o varias campañas, o «Todas».

Abajo verás cifras, gráficas, el resumen por campaña, las llamadas y los clientes. Puedes filtrar por Contestaron, No contestaron, Ocupado o Fallaron, o buscar por cliente o teléfono.

### Ver una sola campaña
En [Campañas](/cobranza/campanas), usa la acción **Ver** (el ojo). Se abre en otra pestaña con el tablero de esa campaña, por omisión «Toda la campaña».

### Cambiar el color de una campaña en el Dashboard
En «Color en el Dashboard», al crearla o editarla. Una campaña nueva toma el color que menos usan las demás.

### Poner el costo de las llamadas
1. Entra a [Config. VoIP](/cobranza/voip).
2. En «Costo de las llamadas» captura los pesos por minuto y cómo cobra el proveedor (minuto completo, cada 30 s, cada 6 s o por segundo).

Se guarda sola. Sin tarifa, el costo aparece como «—». Es un cálculo con la tarifa de hoy; lo que cobra el proveedor está en su estado de cuenta.

### Probar una campaña sin llamar a clientes reales
1. Entra a [Sandbox](/cobranza/sandbox).
2. Crea clientes de prueba (nombre, teléfono, número de cliente y saldo inventados; no son clientes del sistema).
3. Elige cualquier campaña (también borradores) y hasta 10 clientes de prueba.
4. Se les llama de inmediato, con el mensaje y la voz de la campaña y un solo intento.

La lista muestra cómo le fue a cada llamada. Las pruebas no cuentan en el resumen ni en el Dashboard. Si no sale la llamada, el motivo te dice qué falta.

### Eliminar una campaña
Se puede eliminar cualquier campaña que **no esté activa** (en pausa, borrador o terminada). Desaparece de la lista y del Dashboard, pero sus llamadas y grabaciones se conservan. Si tiene una llamada en curso, hay que esperar.

## Qué datos pide
### Alta de campaña
- **Obligatorios:** la pantalla no marca qué es obligatorio.

### Datos de la línea (Config. VoIP)
- **Obligatorios:** Sip host, Sip username, Sip secret

## Quién lo usa
Cobranza y administración. Cada persona entra según su permiso: ver, administrar o configurar. El Sandbox pide permiso de administrar y escuchar grabaciones pide uno adicional.

## Con JARVIS
Por ahora JARVIS te explica cómo hacerlo y te da el enlace a la pantalla.
