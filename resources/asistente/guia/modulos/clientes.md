<!-- Generada por `php artisan asistente:aprender clientes` desde docs/modulos/clientes.md, el menú y las pantallas de alta · huella b2073c96708de32be1343e39bcf82b965c6416e7 · 2026-12-30. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# Clientes
**En pocas palabras:** Es la ficha de cada cliente de Meganet, donde se ven sus datos, servicios, pagos, facturas y estado.

## Para qué sirve
- Dar de alta a un cliente nuevo y buscarlo después para abrir su ficha.
- Ver su saldo (cuánto debe o cuánto tiene a favor) y su estado: Activo, Bloqueado (servicio suspendido), Inactivo o Cancelado.
- Consultar y gestionar sus servicios (internet, voz, paquetes y servicios personalizados), promociones y documentos o contratos.
- Revisar sus pagos, facturas y estadísticas de consumo y conexión.

## Pantallas
- [Clientes › Dashboard](/cliente) — indicadores generales de clientes.
- [Clientes › Listar](/cliente/listar) — buscar clientes y abrir su ficha.
- [Clientes › Crear](/cliente/crear) — dar de alta un cliente nuevo.
- [Clientes › Nomenclatura ONU](/cliente/nomenclatura-onu) — pantalla de nomenclatura ONU de los clientes.

## Cómo se hace
### Buscar un cliente
1. Entra a [Clientes › Listar](/cliente/listar).
2. Busca por nombre, número de cliente, teléfono, correo o número de serie del equipo.
3. Abre la ficha desde la lista.

### Crear un cliente
1. Entra a [Clientes › Crear](/cliente/crear).
2. Llena lo que pide la pantalla. El plazo del contrato puede ser de 6, 12, 18, 24 o 36 meses.
3. El usuario y la contraseña del portal se generan solos.
4. El cliente entra como "Nuevo". Sus servicios se agregan después desde su ficha.
5. Si ya hay alguien con el mismo nombre completo o el mismo correo, la pantalla avisa. Puedes registrarlo de todos modos si confirmas que es otra persona.

### Ver la ficha de un cliente
La ficha se abre desde la lista y tiene estas pestañas:
- **Información:** nombre, teléfonos, correo, dirección, estado, vendedor, y usuario y contraseña del portal de clientes.
- **Documentos:** contratos y documentos generados o subidos.
- **Servicios:** lo que tiene contratado, con su precio y estado.
- **Facturación:** pagos, facturas y movimientos del saldo.
- **Estadísticas:** consumo de internet y conexión.
- **Promociones:** promociones aplicadas.

En el encabezado se ve el saldo y la referencia MEG, con un botón para copiarla.

### Registrar un pago
Se hace desde la pestaña **Facturación** de la ficha del cliente.

### Portal de clientes
El cliente entra con su usuario o correo y su "Contraseña WEB" (está en la pestaña Información). Ahí ve sus facturas, pagos y tickets, y puede pagar en línea.

### Prospectos (posibles clientes)
Si alguien pide informes y todavía no contrata, se registra como prospecto en el módulo de CRM, no aquí. Pide nombre y apellidos, teléfono y colonia; el correo es opcional.

## Qué datos pide
### Alta de cliente ([Clientes › Crear](/cliente/crear))
- **Obligatorios:** Nombre, Apellido Paterno, Apellido Materno, Correo, NIF / Pasaporte, Colonia, Duración del Contrato
- **Opcionales:** Teléfono, Teléfono 2, Calle, Número exterior, Número interior, Código Zip, Comentario, Medio de venta, entre otros
- **Se llenan solos:** Tipo de Conexión (olt), Tipo de cliente (Residencial), Usuario, Contraseña, Tipo de facturación, Ift, Estado (Nuevo, todavía no conectado), Fecha de Activación (hoy), Fecha de alta (hoy), Vendedor (quien lo captura), Costo de Activación (299), Pago el Costo de Activación ? (no)

### Alta de documento (dentro de la ficha)
- **Obligatorios:** Titulo, Descripcion
- **Opcionales:** Visible, File

### Alta de servicio tipo paquete (dentro de la ficha)
- **Obligatorios:** la pantalla no marca cuáles son.
- **Campos:** Teléfono, Usuario, Servicio, Descripción, Renovacion Automatica, Dispositivo de Voz, Precio, Dirección, entre otros
- **Se llenan solos:** Inicio de Contrato (hoy), Contraseña, Estado (Pendiente), Período de Pago (Periodo 1)

### Alta de servicio de internet (dentro de la ficha)
- **Obligatorios:** Router, Internet, Ipv4 assignment
- **Opcionales:** Descripción, Precio, Fecha en que termina, Descuento, Usuario, Tipo de pago, Costo de activacion, Costo de Instalación, entre otros
- **Se llenan solos:** Cantidad (1), Unidad (1), Período de Pago (Periodo 1), Fecha de Inicio (hoy), Estado (Pendiente), Contraseña

### Alta de servicio de voz (dentro de la ficha)
- **Obligatorios:** Teléfono, Dispositivo de Voz (Ninguno / VoIP), Dirección (Salientes / Entrantes)
- **Opcionales:** Descripción, Precio, Fecha en que termina, Descuento, Costo de Instalación
- **Se llenan solos:** Cantidad (1), Unidad (1), Período de Pago (Periodo 1), Fecha de Inicio (hoy), Estado (Activado), Contraseña

### Alta de servicio personalizado (dentro de la ficha)
- **Obligatorios:** Tipo de pago (Pago recurrente / Pago unico / Pago diferido / Garantia)
- **Opcionales:** Descripción, Precio, Descuento, Usuario, Contraseña, Mac(s), Número de Serie, Ancho de Banda, entre otros
- **Se llenan solos:** Cantidad (1), Unidad (1), Período de Pago (Periodo 1), Fecha de Inicio (hoy), Estado (Pendiente)

### Alta con Tipo y Meses (dentro de la ficha)
- **Obligatorios:** Tipo, Meses
- **Opcionales:** ninguno

### Registro de pago (dentro de la ficha)
- **Obligatorios:** Cantidad, Periodo de pago
- **Opcionales:** Comentario, Ticket, Enviar Recibo después del Pago, Promesa de Pago
- **Se llenan solos:** Metodo de pago (la opción de siempre), # de Recibo (ya viene puesto), Fecha de Pago (ya viene puesta)

### Alta con Type, Descripción, Cantidad y Precio (dentro de la ficha)
- **Obligatorios:** Type, Descripción, Cantidad, Precio
- **Opcionales:** ninguno

### Alta de factura (dentro de la ficha)
- **Obligatorios:** Number, Fecha, Total, Payment date, Estado, Client
- **Opcionales:** ninguno

### Alta con perfiles de velocidad (dentro de la ficha)
- **Obligatorios:** Client, Current upload profile, Current download profile, End at
- **Opcionales:** ninguno

## Quién lo usa
Mostrador, ventas, técnicos, cobranza y administración. Es el módulo que más se consulta, porque casi todo lo demás parte de la ficha del cliente.

## Con JARVIS
JARVIS puede:
- buscar y listar clientes;
- dar de alta un cliente (te dice qué datos faltan; si solo hay datos de contacto, ofrece registrarlo como prospecto);
- consultar la ficha de un cliente: estado, contacto, dirección, saldo, fechas de pago y corte, referencia MEG, servicios, equipo y tickets abiertos;
- consultar sus pagos, facturas y tickets;
- cambiar el teléfono o el correo de un cliente;
- crear un ticket de soporte para un cliente;
- registrar un prospecto.

Los cambios los prepara JARVIS y tú los confirmas antes de que se apliquen. Basta con decirle el nombre, el teléfono o el número del cliente.
