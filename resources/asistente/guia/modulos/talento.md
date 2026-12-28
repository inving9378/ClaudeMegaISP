<!-- Generada por `php artisan asistente:aprender talento` desde docs/modulos/talento.md, el menú y las pantallas de alta · huella 7210816078bca4e16608778d8339c0c437103b4f · 2026-12-28. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# Talento
**En pocas palabras:** Aquí se administra el personal de campo y de mostrador: sus órdenes de trabajo, asistencia, pago semanal, penalizaciones, cursos y desempeño.

## Para qué sirve
- Dar de alta colaboradores, asignarles órdenes de trabajo y revisar su evidencia, la lectura de potencia y la firma del cliente.
- Calcular el pago semanal de cada persona, con sus bonos, préstamos y fondo de ahorro. La semana de pago va de sábado 18:00 a sábado 18:00.
- Controlar la asistencia, las penalizaciones (con apelación), las credenciales, los cursos y el escalafón.
- Medir el rendimiento de Mostrador (llamadas, pagos y tickets) contra su regla de desempeño.
- El puesto de cada persona es su rol en Administración. Si cambia el rol, cambia el puesto.

## Pantallas
- [Talento › Colaboradores](/talento) — lista y fichas del personal.
- [Talento › Órdenes de trabajo](/talento/ordenes) — órdenes en vista Lista o Agenda.
- [Talento › Rendimiento de Mostrador](/talento/mostrador) — qué hizo cada persona de Mostrador y cómo va contra su regla.
- [Talento › Recorridos](/talento/recorridos) — recorridos de planta externa con sus fotos y hallazgos.
- [Talento › Plantillas de orden](/talento/plantillas-orden) — plantillas de órdenes.
- [Talento › Equipos](/talento/equipos) — equipos de trabajo.
- [Talento › Liquidaciones](/talento/liquidaciones) — cierre del pago semanal.
- [Talento › Academia](/talento/academia) — cursos, exámenes y certificaciones.
- [Talento › Credenciales](/talento/credenciales) — credenciales del personal y avisos de vencimiento.
- [Talento › Penalizaciones](/talento/penalizaciones) — penalizaciones con evidencia y apelación.
- [Talento › Reglas de desempeño](/talento/reglas-desempeno) — reglas por puesto y campaña de «Calificación de atención».
- [Talento › Potencia de cajas](/talento/cajas) — cajas y su potencia de referencia.
- [Talento › Documentos pendientes](/talento/documentos-pendientes) — documentos que faltan.
- [Talento › Paquetes de documentos](/talento/expediente/paquetes) — paquetes por puesto y documentos para firmar.
- [Talento › Configuración de evidencias](/talento/config/evidencias) — evidencia que pide cada tipo de orden.
- [Talento › Escalafón](/talento/escalafon) — posiciones por puntaje.
- [Talento › Mapa en vivo](/talento/mapa-en-vivo) — dónde está el personal.
- [Talento › Sitios de checada](/talento/sitios) — lugares donde se marca entrada, y la red de cada sitio.

## Cómo se hace
### Ver tu día (cada colaborador)
1. Entra a Talento: caes en tu propia ficha, en la pestaña «Mi día».
2. Ahí ves lo registrado en el día y tus órdenes de hoy: iniciarlas, capturar evidencia con la cámara, firmas del técnico y del cliente, completar y aceptar.
3. La entrada y la salida (con tu ubicación) se registran en tu pestaña «Asistencia», no en «Mi día».
4. El menú de usuario tiene el atajo «Mi día».

### Ver tu dinero y tu equipo
- «Mi dinero» muestra tu cuenta, el desglose, el fondo y los préstamos de la semana de pago.
- «Mis prospectos» sale si vendes. «Mi equipo» sale si tienes gente a tu cargo: cómo va cada quien y las penalizaciones por confirmar.

### Revisar o mover órdenes
1. Entra a [Talento › Órdenes de trabajo](/talento/ordenes).
2. Elige la vista Lista o Agenda. Puedes filtrar por persona o dejar solo las atrasadas.
3. Quien gestiona órdenes puede arrastrar una orden a otro día en la Agenda.
4. Una orden atrasada (pendiente o en curso, de un día ya pasado) sale arriba y en rojo en «Mi día». Sigue así hasta que se termine o se reprograme. Reprogramar pide un día de hoy en adelante y un motivo obligatorio, que queda en el historial de la orden.

### Ver el rendimiento de Mostrador
1. Entra a [Talento › Rendimiento de Mostrador](/talento/mostrador).
2. Elige el periodo: hoy, semana de pago, semana anterior, 30 días o un rango de hasta 93 días.
3. Toca a una persona en «Cada persona» para ver su trabajo día por día y sus llamadas. En «Sus llamadas» aparece la calificación del cliente, si la hubo.
4. Si la central no contesta, las llamadas salen como «—», no en cero.
5. Para ver este reporte hace falta un permiso. Se da en Roles y permisos.

### Registrar la red de un sitio de checada
Se hace en [Talento › Sitios de checada](/talento/sitios) con el botón «Usar la red en la que estoy». Solo lo ven y lo cambian super-administrator, Super Administrador y DESARROLLADOR.

### Importar un recorrido
Se hace en [Talento › Recorridos](/talento/recorridos).

## Qué datos pide
### Alta de colaborador
- **Obligatorios:** User, Type, Status
- **Opcionales:** (ninguno)

### Nueva orden de trabajo
- **Obligatorios:** Colaborador, Type, Scheduled at
- **Opcionales:** (ninguno)

### Alta de sitio de checada
- **Obligatorios:** Nombre, Type, Latitude, Longitude, Radius m
- **Opcionales:** (ninguno)

### Alta de caja
- **Obligatorios:** Caja ref, Baseline power dbm
- **Opcionales:** (ninguno)

## Quién lo usa
RH, supervisión y administración gestionan el módulo. Técnicos, vendedores y personal de Mostrador usan su propia ficha. La asistencia de todos la ve solo quien la gestiona; los demás ven la suya y la de su equipo directo.

## Con JARVIS
Por ahora JARVIS te explica cómo hacerlo y te da el enlace a la pantalla.
