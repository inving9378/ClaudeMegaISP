<!-- Generada por `php artisan asistente:aprender voip` desde docs/modulos/voip.md, el menú y las pantallas de alta · huella 0a0808c673732a2802e97032fb97a39a5c35483b · 2026-12-04. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# VoIP (telefonía)
**En pocas palabras:** Aquí se administran las líneas telefónicas de los proveedores, los números internos de cada empleado y a quién le suena cada llamada que entra.

## Para qué sirve
- Dar de alta, cambiar y borrar troncales (las líneas de los proveedores) y extensiones (los números internos) sin tocar nada en el servidor de telefonía. Los cambios se aplican solos.
- Decidir a quién le suena una llamada entrante: se asocia la troncal a un grupo de timbrado, que puede sonarle a todos a la vez o en orden.
- Liberar la extensión de quien se bloquea, se desactiva o se elimina, para poder asignársela a otra persona. En la lista de Extensiones aparece como «Libre». Si la persona se reactiva, no recupera su extensión.
- Mantener separados los números: **1000–1999** son aparatos físicos y **2000–2999** son teléfonos web (el teléfono del navegador). Todos se marcan con 4 dígitos. El número web nunca se parece al de un aparato: si existe la 1003, no habrá 2003.

## Pantallas
- [VoIP › Dashboard](/voip) — entrada al módulo.
- [VoIP › Troncales](/voip/troncales) — alta y revisión de las líneas de los proveedores, con su estado real.
- [VoIP › Extensiones](/voip/extensiones) — números internos del personal: aparatos físicos y teléfonos web.
- [VoIP › Grupos de timbrado](/voip/grupos-timbrado) — grupos que definen a quién le suena una llamada entrante.
- [VoIP › Asistente IA](/voip/ia-bot) — asistente telefónico con inteligencia artificial, todavía en construcción.

## Cómo se hace
### Dar de alta una troncal
Se hace en [Troncales](/voip/troncales). Al guardar, el formulario se cierra y la fila de la troncal va mostrando su estado.

### Revisar el estado de una troncal
En [Troncales](/voip/troncales), la fila de cada troncal dice su estado real:
- «Cargando en Asterisk…»: recién guardada. Con la central saturada puede tardar un par de minutos y se revisa sola.
- «Registrando…» y «Registrada»: es el camino normal hasta quedar lista.
- «No registra»: muestra el motivo y el botón «Aplicar en Asterisk».
- «Sin cargar».

Si lleva 10 minutos o más sin cargarse, la fila dice cuánto lleva. Pulsa «Aplicar en Asterisk» y, si no cambia, abre el Diagnóstico.

### Dar de alta un teléfono web
1. Entra a [Extensiones](/voip/extensiones).
2. Pulsa «Nueva extensión».
3. En tipo, elige «Teléfono web».
4. Deja el número vacío: toma el primero disponible del área de la persona.

A Mostrador, Ventas y Técnicos el teléfono web se les da solo al darlos de alta en Talento.

### Asignar una extensión libre a otra persona
Se hace en [Extensiones](/voip/extensiones). Al asignarla, se da de alta sola.

### Si sale «La central está recibiendo un ataque»
Este aviso sale arriba en Troncales. Significa que hay muchos intentos de entrar con usuarios falsos desde internet. Mientras dure, la central contesta lento.
1. Si el aviso dice que la protección no está instalada, entra a Módulos → VoIP y pulsa «Instalar dependencias». Eso instala la protección, que bloquea a quien insiste.
2. Si ya está instalada y el aviso no se quita en unos minutos, abre el Diagnóstico.

Nunca hay que pedir ni usar comandos en el servidor.

## Qué datos pide
### Alta de troncal (se hace dentro de Troncales)
- **Obligatorios:** Nombre, Tipo, Direccion, Host
- **Opcionales:** ninguno

### Alta de extensión (se hace dentro de Extensiones)
- **Obligatorios:** Numero, Nombre
- **Opcionales:** ninguno

### Alta de grupo de timbrado (se hace dentro de Grupos de timbrado)
- **Obligatorios:** Nombre
- **Opcionales:** ninguno

## Quién lo usa
Lo usan principalmente quienes administran la telefonía. Cobranza y Talento también dependen de él, porque comparten la misma central.

## Con JARVIS
Por ahora JARVIS te explica cómo hacerlo y te da el enlace a la pantalla.
