<!-- Generada por `php artisan asistente:aprender voip` desde docs/modulos/voip.md, el menú y las pantallas de alta · huella 4859e3824f452e113c9f386cb2badc3c382bf1e7 · 2026-12-06. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# VoIP (telefonía)
**En pocas palabras:** Es el conmutador telefónico del sistema: aquí se dan de alta las líneas de los proveedores, los internos de cada empleado y a quién le timbra cada llamada entrante.

## Para qué sirve
- Dar de alta, cambiar o quitar troncales (las líneas de los proveedores) y extensiones sin tocar la central telefónica a mano.
- Definir a quién le suena una llamada entrante mediante grupos de timbrado. Suenan todos a la vez o uno tras otro, y si nadie contesta se cuelga, pasa al buzón de voz o se vuelve a timbrar.
- Manejar dos tipos de número que no se mezclan: **1000–1999** para aparatos físicos y **2000–2999** para teléfonos web (el teléfono del navegador, uno por persona). Todos se marcan con 4 dígitos. El número web nunca se parece al de un aparato: si existe la 1003, no hay 2003.
- Liberar solas las extensiones de quien se bloquea, se desactiva o se elimina.

## Pantallas
- [VoIP › Dashboard](/voip) — entrada al módulo.
- [VoIP › Troncales](/voip/troncales) — líneas de los proveedores y su estado real.
- [VoIP › Extensiones](/voip/extensiones) — internos de las personas.
- [VoIP › Grupos de timbrado](/voip/grupos-timbrado) — a quién le suena cada llamada entrante.
- [VoIP › Asistente IA](/voip/ia-bot) — asistente telefónico con IA, todavía en construcción. Ahí están su configuración, conversaciones, posibles clientes y base de conocimiento.

## Cómo se hace
### Crear una troncal
Se hace en [Troncales](/voip/troncales). Al guardar, el formulario se cierra y la fila de la troncal va mostrando en qué va. Si el servidor tarda en responder, la pantalla vuelve a leer la lista antes de dejarte reintentar, para no duplicar la troncal.

### Entender el estado de una troncal
La fila de cada troncal dice su estado real:
- **«Cargando en Asterisk…»**: recién guardada. Con la central saturada tarda un par de minutos y se revisa sola.
- **«Registrando…»** y **«Registrada»**: ya está en camino o funcionando.
- **«No registra»**: sale con el motivo y el botón «Aplicar en Asterisk».
- **«Sin cargar»**: todavía no se ha cargado en la central.

Si lleva 10 minutos o más sin cargarse, la fila dice cuánto lleva. Pulsa «Aplicar en Asterisk» y, si no cambia, abre el Diagnóstico.

### Si sale «La central está recibiendo un ataque»
Significa que hay muchos intentos de entrar con usuarios falsos desde internet. Mientras dure, la central contesta lento.
1. Si el aviso dice que la protección no está instalada, ve a Módulos → VoIP y pulsa «Instalar dependencias». Eso instala la protección, que bloquea a quien insiste.
2. Si la protección ya está instalada y el aviso no se quita en unos minutos, abre el Diagnóstico.

Nunca pidas comandos en el servidor.

### Dar un teléfono web nuevo
1. Entra a [Extensiones](/voip/extensiones).
2. Pulsa «Nueva extensión».
3. En tipo elige «Teléfono web».
4. Déjalo sin número: toma el primero disponible del área de la persona.

A Mostrador, Ventas y Técnicos el teléfono web se les da solo al darlos de alta en Talento.

### Extensión de alguien que se fue o se bloqueó
Se libera sola: queda sin dueño y en la lista de Extensiones aparece como «Libre». Si el usuario se reactiva, no recupera la extensión. Para dársela a otra persona, se hace en [Extensiones](/voip/extensiones).

## Qué datos pide
### Alta de troncal (se hace dentro de Troncales)
- **Obligatorios:** Nombre, Tipo, Dirección, Host
- **Opcionales:** ninguno

### Alta de extensión (se hace dentro de Extensiones)
- **Obligatorios:** Número, Nombre
- **Opcionales:** ninguno

### Alta de grupo de timbrado (se hace dentro de Grupos de timbrado)
- **Obligatorios:** Nombre
- **Opcionales:** ninguno

## Quién lo usa
Los administradores de telefonía. Cobranza y Talento también usan la misma telefonía de forma indirecta.

## Con JARVIS
Por ahora JARVIS te explica cómo hacerlo y te da el enlace a la pantalla.
