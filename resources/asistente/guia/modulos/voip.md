<!-- Generada por `php artisan asistente:aprender voip` desde docs/modulos/voip.md, el menú y las pantallas de alta · huella 92200e0a55789c597ff40bd21649b0cb52492fa6 · 2026-12-29. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# VoIP (telefonía)
**En pocas palabras:** Aquí se administran las líneas del proveedor, las extensiones de cada persona y a quién le timbra cada llamada entrante, sin tocar nada en el servidor.

## Para qué sirve
- Dar de alta y de baja troncales (las líneas del proveedor de telefonía) y extensiones (los internos del personal).
- Decidir a quién le suena una llamada que entra, con grupos de timbrado.
- Ver si cada troncal está registrada con el proveedor y quién tiene el teléfono conectado.
- Dar a cada persona su teléfono web, que funciona desde el navegador del sistema.

## Pantallas
- [Dashboard](/voip) — Pantalla de inicio del módulo.
- [Troncales](/voip/troncales) — Altas, cambios y estado de las líneas del proveedor.
- [Extensiones](/voip/extensiones) — Internos del personal: alta, búsqueda, filtros, «Verificar» y asignación.
- [Grupos de timbrado](/voip/grupos-timbrado) — Grupos que reciben las llamadas entrantes y sus miembros.
- [Asistente IA](/voip/ia-bot) — Asistente de inteligencia artificial que contesta en vivo las llamadas de la cola, verifica al titular por su nombre y guarda sus conversaciones y prospectos.

## Cómo se hace

### Dar un teléfono web nuevo
1. Entra a [Extensiones](/voip/extensiones).
2. Pulsa «Nueva extensión».
3. En tipo, elige «Teléfono web». No hace falta número: toma el primero disponible del área de la persona.

A Mostrador, Ventas y Técnicos el teléfono web se les da solo al darlos de alta en Talento.

### Saber qué dice una troncal
En [Troncales](/voip/troncales) cada fila muestra su estado real:
- **«Cargando en Asterisk…»**: recién guardada. Con la central saturada tarda un par de minutos y se revisa sola.
- **«Registrando…»**: la central está intentando registrarse con el proveedor.
- **«Registrada»**: todo bien.
- **«No registra»**: trae el motivo (por ejemplo, una contraseña mal escrita) y el botón «Aplicar en Asterisk».
- **«Sin cargar»**: la troncal todavía no se carga en la central.

Si lleva 10 minutos o más sin cargarse, la fila dice cuánto lleva. Pulsa «Aplicar en Asterisk» y, si no cambia, abre el Diagnóstico.

Al guardar cambios de servidor, usuario o contraseña, el resultado aparece en un par de segundos. Cambiar solo el nombre o el grupo que recibe las llamadas no toca el registro.

### Si sale el aviso «La central está recibiendo un ataque»
Significa que hay muchos intentos de entrar con usuarios falsos desde internet. Mientras dure, la central contesta lento.
1. Si el aviso dice que la protección no está instalada, ve a Módulos → VoIP y pulsa «Instalar dependencias».
2. Si ya está instalada y el aviso no se quita en unos minutos, abre el Diagnóstico.

Nunca pidas comandos en el servidor.

### Revisar quién tiene teléfono conectado
En [Extensiones](/voip/extensiones) y [Grupos de timbrado](/voip/grupos-timbrado) el estado se actualiza solo cada 10 segundos con la pantalla a la vista. Mientras llega el dato dice «Consultando…»; si no se pudo consultar, «Sin dato».

Un teléfono recién desenchufado puede seguir «Conectada» un rato. Para confirmar, pulsa «Verificar» en la fila. Puede responder:
- «Verificada: conectada»
- «Verificada: desconectada»
- «No responde»
- «No existe en Asterisk»

El resultado se quita a los 30 segundos.

### Buscar y filtrar extensiones
En [Extensiones](/voip/extensiones) puedes buscar por número, nombre, agente o equipo. Los filtros son tipo (teléfono web, teléfono IP, softphone), conexión, agente (con agente o libres) y estado (activas, desactivadas, no están en Asterisk, sin provisionar). Se combinan entre sí y «Quitar filtros» los limpia. La lista va de 25 en 25 y puedes elegir 10, 25, 50 o 100.

### Reasignar la extensión de alguien que se fue
Al bloquear, desactivar o eliminar a un usuario, su extensión queda libre y aparece como «Libre». Reactivarlo no se la devuelve. Para dársela a otra persona, se asigna en [Extensiones](/voip/extensiones).

### Teléfono web con varias pestañas abiertas
- El teléfono vive en una sola pestaña: ahí suena, ahí se contesta y desde ahí se marca. Las demás dicen «Abierto en otra pestaña».
- Para pasarlo a otra pestaña, pulsa «Usar el teléfono aquí». No se puede mientras la otra pestaña tiene una llamada.
- El teléfono no se mueve solo. Si cierras o recargas la pestaña que lo tiene, otra lo toma sola en un momento.
- Si te llaman, las demás pestañas abren un panel que dice a qué pestaña ir. Para contestar, ve a la que tiene el teléfono.
- Si en esa pestaña el teléfono no está conectado, las demás lo dicen en rojo. Basta pulsar «Usar el teléfono aquí» para reconectarlo.
- En dos navegadores o dos computadoras distintos con la misma extensión sigue pasando lo mismo: es una persona por teléfono web.

### Avisos al guardar
Al provisionar, guardar, activar, eliminar o sincronizar en Extensiones y Grupos de timbrado sale un aviso:
- **Verde**: listo. Se quita a los 5 segundos.
- **Ámbar**: se hizo, pero la central no tomó el cambio. Se quita a los 9 segundos.
- **Rojo**: no se pudo. Se queda hasta que lo cierres.

Siempre trae el motivo debajo.

## Qué datos pide

### Alta de troncal (se hace dentro de la pantalla de Troncales)
- **Obligatorios:** Nombre, Tipo, Direccion, Host
- **Opcionales:** (ninguno)

### Alta de extensión (se hace dentro de la pantalla de Extensiones)
- **Obligatorios:** Numero, Nombre
- **Opcionales:** (ninguno)

### Alta de grupo de timbrado (se hace dentro de la pantalla de Grupos de timbrado)
- **Obligatorios:** Nombre
- **Opcionales:** (ninguno)

## Reglas que conviene saber
- Los números de extensión no se mezclan. De 1000 a 1999 son aparatos físicos (teléfono IP, softphone), uno por aparato. De 2000 a 2999 son teléfonos web, uno por persona.
- Un número web nunca se parece al de un aparato: si existe la 1003, no habrá 2003.
- Un grupo de timbrado puede sonar a todos a la vez o uno por uno en orden. Si nadie contesta, puede colgar, dejar mensaje o volver a timbrar. Al volver a timbrar da como máximo 3 vueltas más y luego avisa que nadie está libre.
- No se puede borrar ni apagar un grupo que recibe las llamadas de una troncal, ni el de la línea de Campañas. El sistema avisa con el nombre de la troncal.
- Una troncal «Solo salientes» no guarda grupo de entrada.

## Mi teléfono: la ficha de quien llama
- Con permiso de ver clientes, siempre ves la ficha de quien llama.
- Sin ese permiso, solo ves la ficha del número con el que estás en llamada en tu propio teléfono.
- **«Verificado»** significa que la asistente confirmó al titular en esa misma llamada.
- También puede aparecer «Sin verificar» o «sin asistente».

## Quién lo usa
Lo usan sobre todo los administradores de telefonía. Cobranza y Talento aprovechan la misma central. Mostrador, Ventas y Técnicos usan su teléfono web.

## Con JARVIS
Por ahora JARVIS te explica cómo hacerlo y te da el enlace a la pantalla.
