<!-- Generada por `php artisan asistente:aprender voip` desde docs/modulos/voip.md, el menú y las pantallas de alta · huella 4fdf1d9844ab4a9c4ad14df1a02120701712339a · 2026-12-14. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# VoIP (conmutador telefónico)
**En pocas palabras:** Aquí das de alta las líneas de los proveedores, las extensiones de cada empleado y a quién le suena cada llamada entrante, sin tocar nada en el servidor de telefonía.

## Para qué sirve
- Dar de alta y de baja troncales (las líneas de los proveedores) y extensiones directamente desde la pantalla.
- Decidir a quién le suena una llamada que entra, con grupos de timbrado.
- Mantener ordenadas las extensiones de los empleados: cuando alguien se bloquea, se desactiva o se elimina, su extensión queda libre para dársela a otra persona.
- Administrar el asistente IA que contesta llamadas de la cola, verifica al titular por su nombre y guarda conversaciones y leads.

## Pantallas
- [Dashboard](/voip) — pantalla de inicio del módulo VoIP.
- [Troncales](/voip/troncales) — alta, edición y baja de troncales, y el estado real de cada una.
- [Extensiones](/voip/extensiones) — extensiones de los empleados. Las que quedaron sin dueño salen como «Libre».
- [Grupos de timbrado](/voip/grupos-timbrado) — define a quién le suena una llamada entrante.
- [Asistente IA](/voip/ia-bot) — configuración del asistente telefónico, sus conversaciones, leads y base de conocimiento.

## Cómo se hace
### Dar de alta una troncal
Se hace en [Troncales](/voip/troncales).
1. Crea la troncal desde esa pantalla y llena el formulario. Si la troncal es de tipo registro, pide usuario y contraseña.
2. Al guardar, el formulario se cierra y la fila de la troncal muestra qué va pasando.
3. Si la troncal va a recibir llamadas, asócialo a un grupo de timbrado **activo**. Una troncal «Solo salientes» no lleva grupo de entrada.

### Leer el estado de una troncal
En [Troncales](/voip/troncales), la fila de cada una dice su estado real:
- **«Cargando en Asterisk…»**: recién guardada. Con la central saturada puede tardar un par de minutos y se revisa sola.
- **«Registrando…»** y **«Registrada»**: avanza bien y ya quedó lista.
- **«No registra»**: la fila da el motivo y el botón «Aplicar en Asterisk».
- **«Sin cargar»**: la troncal aún no está cargada en la central.

Si lleva 10 minutos o más sin cargarse, la fila dice cuánto lleva. Pulsa «Aplicar en Asterisk» y, si no cambia, abre el Diagnóstico.

### Cuando sale «La central está recibiendo un ataque»
Significa que hay muchos intentos de entrar con usuarios falsos desde internet. Mientras dure, la central contesta lento.
- Si el aviso dice que la protección no está instalada, ve a Módulos → VoIP y pulsa «Instalar dependencias». Eso instala la protección, que bloquea a quien insiste.
- Si ya está instalada y el aviso no se quita en unos minutos, abre el Diagnóstico.
- Nunca pidas comandos en el servidor.

### Dar un teléfono web a alguien
Se hace en [Extensiones](/voip/extensiones).
1. Pulsa «Nueva extensión».
2. Elige el tipo «Teléfono web». No hace falta número: toma el primero disponible del área de la persona.

A Mostrador, Ventas y Técnicos el teléfono web se les da solo al darlos de alta en Talento.

### Reasignar la extensión de alguien que se fue
Al bloquear, desactivar o eliminar a un usuario, su extensión queda libre automáticamente. Reactivarlo **no** se la devuelve. Para dársela a otra persona, se asigna en [Extensiones](/voip/extensiones).

### Números de extensión
- **1000–1999:** aparatos físicos (teléfono IP, softphone), un número por aparato.
- **2000–2999:** teléfonos web (el del navegador), uno por persona y en la misma área que su aparato (2100 atención, 2200 técnicos…).
- Todos se marcan con 4 dígitos y cada número timbra solo su línea.
- El número web nunca se parece al de un aparato: si existe la 1003, no puede haber 2003. El formulario no deja dar de alta un par parecido.

### Grupos de timbrado
Se hacen en [Grupos de timbrado](/voip/grupos-timbrado).
- El grupo puede timbrar a todos a la vez o uno por uno, en orden.
- Si nadie contesta, el grupo puede colgar, dejar mensaje o volver a timbrar. Al volver a timbrar da como mucho 3 vueltas más y luego avisa que nadie está libre.
- Con «Dejar mensaje», la persona graba hasta 2 minutos. El tablero de llamadas la muestra como «Dejó mensaje» y tiene el filtro «Solo con mensaje».
- No se puede borrar ni apagar un grupo que recibe las llamadas de una troncal, ni el de la línea de Campañas. El sistema avisa con el nombre de la troncal.

### «Mi teléfono»: la ficha de quien llama
- Quien tiene permiso de ver clientes ve siempre la ficha de quien llama.
- Sin ese permiso, solo ve la ficha del número con el que está en llamada en ese momento en su propio teléfono.
- **«Verificado»**: el asistente confirmó, en esa misma llamada, que quien llama es el titular (dijo su nombre y apellidos).
- **«Sin verificar»**: el asistente no pudo confirmarlo.
- **«Sin asistente»**: la llamada no pasó por el asistente, aunque ese número se haya verificado antes.
- Las cuentas a nombre de empresa («SA de CV», «AC», etc.) no se verifican por voz. Tras 6 intentos fallidos con el nombre del titular en 24 horas, esa cuenta tampoco se verifica por voz.

## Qué datos pide
### Alta de troncal (dentro de Troncales)
- **Obligatorios:** Nombre, Tipo, Dirección, Host
- **Opcionales:** ninguno

### Alta de extensión (dentro de Extensiones)
- **Obligatorios:** Numero, Nombre
- **Opcionales:** ninguno

### Alta de grupo de timbrado (dentro de Grupos de timbrado)
- **Obligatorios:** Nombre
- **Opcionales:** ninguno

## Quién lo usa
Los administradores de telefonía. Cobranza y Talento también usan la misma central. Mostrador, Ventas y Técnicos reciben su teléfono web al darlos de alta en Talento.

## Con JARVIS
Por ahora JARVIS te explica cómo hacerlo y te da el enlace a la pantalla.
