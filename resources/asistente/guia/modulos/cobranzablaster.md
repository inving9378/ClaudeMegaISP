<!-- Generada por `php artisan asistente:aprender cobranzablaster` desde docs/modulos/cobranzablaster.md, el menú y las pantallas de alta · huella d9672dcdd78426361cea05e7d89b059bc70236e9 · 2026-12-25. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# Campañas/Blaster (antes «Cobranza»)
**En pocas palabras:** llama por teléfono en automático, con voz generada, a los clientes para recordarles que paguen, avisarles algo o pedirles una calificación.

## Para qué sirve
- Llamar a clientes con saldo vencido sin marcar uno por uno: el sistema los llama en el horario de la campaña y reintenta si no contestan.
- Hacer avisos, anuncios y campañas de calificación de atención (el cliente califica del 1 al 5 a quien lo atendió en Mostrador; la nota cuenta en el bono de «Atención al cliente» de Talento).
- Ver estadísticas: cuántos contestaron, a qué hora, cuánto escucharon y cuánto costó cada llamada.
- **No corta el servicio.** Si se agotan los intentos, la llamada solo queda como «no contestó», «ocupado» o «fallida». El corte por adeudo sigue siendo el de facturación.

## Pantallas
- [Campañas/Blaster › Campañas](/cobranza/campanas) — crear campañas y ver la lista.
- [Campañas/Blaster › Dashboard](/cobranza/dashboard) — estadísticas de las campañas.
- [Campañas/Blaster › Sandbox](/cobranza/sandbox) — llamadas de prueba.
- [Campañas/Blaster › Config. VoIP](/cobranza/voip) — la línea con la que se hacen las llamadas y el costo por minuto.

## Cómo se hace
### Crear una campaña
1. Entra a [Campañas](/cobranza/campanas) y pulsa «Nueva campaña».
2. Pon el nombre, el motivo, el mensaje, cuándo llamar y a quién.
3. Pulsa «Siguiente: revisar…». Esto guarda la campaña y te enseña la lista de clientes.
4. Desde ahí empieza a llamar, o déjala con «Guardar como borrador».

Al revisar la lista eliges si se llama al Teléfono, al Teléfono 2 o a Los dos. Puedes elegirlo para toda la lista o cliente por cliente. Por omisión se llama al Teléfono.

### A quién se llama
- **Temporal:** se arma cada día con las condiciones que pongas: estado del cliente, distrito, zona, caja y deuda. Una campaña nueva abre sin filtros.
- **Fija:** son clientes elegidos uno por uno, sin importar su estado. Se buscan por nombre, número de cliente o teléfono, o se pega una columna de números de cliente.
- El lugar va en cascada: distrito, luego zona y luego caja. La zona solo se elige dentro de un distrito y la caja dentro de una zona. Los clientes que solo tienen la nomenclatura vieja no aparecen al filtrar por lugar.
- La deuda puede ser «Todos», «Los que deben» o «Los que no deben».

### Calificación de atención
1. En [Campañas](/cobranza/campanas) pulsa «Nueva campaña».
2. Elige el motivo «Calificación de atención».
3. Indica cuántas horas después de la atención se llama.
4. Revisa el mensaje y pulsa «Guardar y activar».

No hay lista de clientes que revisar.

### Pausar, reanudar, editar, duplicar o eliminar
En la lista de [Campañas](/cobranza/campanas), cada campaña tiene estas acciones. Se elimina cualquiera que no esté activa. Sale de la lista y del Dashboard, pero sus llamadas y grabaciones se conservan.

### Ver una sola campaña
En la lista de Campañas, usa la acción «Ver» (el ojo). Se abre en otra pestaña el tablero de esa campaña, por omisión de toda la campaña.

### Ver estadísticas
En el [Dashboard](/cobranza/dashboard) elige el rango: Hoy, 7 días, 30 días, Este mes, Mes pasado o fechas a mano. Elige una o varias campañas, o «Todas». Verás las cifras, las gráficas, una fila por campaña, los clientes y cada llamada. Las llamadas se filtran por Contestaron, No contestaron, Ocupado o Fallaron, y por «Marcaron 1» o «Solo con grabación». Cada campaña tiene su color.

### Probar la línea
Se hace en [Config. VoIP](/cobranza/voip) con «Probar conexión». Que las llamadas lleguen a los teléfonos solo lo confirma una llamada de prueba en el [Sandbox](/cobranza/sandbox).

### Saber por qué falló una llamada del Sandbox
En el [Sandbox](/cobranza/sandbox), pulsa «Registro» en esa llamada. Ahí dice por qué falló, y «Copiar todo» sirve para mandarlo a soporte o al proveedor.

### Poner el costo de las llamadas
En [Config. VoIP](/cobranza/voip), en «Costo de las llamadas», pon los pesos por minuto y cómo cobra el proveedor: por minuto completo, cada 30 s, cada 6 s o por segundo. Se guarda sola y solo la puede cambiar quien tenga permiso de configuración. Sin tarifa, el costo sale «—». El cálculo usa la tarifa de hoy; lo que cobra el proveedor está en su estado de cuenta.

## Qué datos pide
### Nueva campaña (dentro de Campañas)
- **Obligatorios:** la pantalla no marca qué es obligatorio.
- **Opcionales:** (ninguno)

### Configuración de la línea (dentro de Config. VoIP)
- **Obligatorios:** Sip host, Sip username
- **Opcionales:** (ninguno)

## Quién lo usa
Cobranza y administración. Ver las pantallas, configurar la línea y escuchar grabaciones dependen de los permisos de cada persona.

## Con JARVIS
Por ahora JARVIS te explica cómo hacerlo y te da el enlace a la pantalla.

## Cosas que conviene saber
- A un cliente o número que ya está en una llamada (de esa campaña, de otra o de una prueba) no se le marca. Espera a que cuelgue y sale en otra pasada. Con dos campañas activas que comparten clientes, la segunda puede tardar en llamarles.
