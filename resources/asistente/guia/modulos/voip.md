<!-- Generada por `php artisan asistente:aprender voip` desde docs/modulos/voip.md, el menú y las pantallas de alta · huella bbe79437640d7eb8803be34062c333ef03e49bc8 · 2026-12-24. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# VoIP (conmutador telefónico)
**En pocas palabras:** Aquí se administran las líneas con los proveedores (troncales), los teléfonos internos de cada empleado (extensiones) y a quién le timbra cada llamada que entra (grupos de timbrado), sin tocar nada en el servidor.

## Para qué sirve
- Dar de alta, cambiar o quitar troncales y extensiones desde la pantalla. El sistema los aplica solo en Asterisk, la central telefónica.
- Decidir a quién timbra una llamada entrante: a todos a la vez o uno por uno en orden. Si nadie contesta, el grupo puede colgar, dejar mensaje o volver a timbrar.
- Ver qué extensiones tienen teléfono conectado y el estado real de cada troncal.
- Configurar el asistente de IA que contesta llamadas de la cola.

## Pantallas
- [Dashboard](/voip) — pantalla de inicio del módulo.
- [Troncales](/voip/troncales) — líneas con los proveedores y su estado real.
- [Extensiones](/voip/extensiones) — teléfonos internos de las personas.
- [Grupos de timbrado](/voip/grupos-timbrado) — a quién le suena cada llamada entrante.
- [Asistente IA](/voip/ia-bot) — asistente telefónico que contesta en vivo, verifica al titular por su nombre y guarda conversaciones y prospectos.

## Cómo se hace
### Dar de alta una troncal
Se hace en [Troncales](/voip/troncales). Al guardar, el formulario se cierra y la fila de la troncal muestra su estado:
- «Cargando en Asterisk…»: recién guardada. Con la central saturada tarda un par de minutos y se revisa sola.
- «Registrando…»
- «Registrada»: ya funciona.
- «No registra»: la fila dice el motivo y trae el botón «Aplicar en Asterisk».
- «Sin cargar».

Si lleva 10 minutos o más sin cargarse, la fila dice cuánto lleva. Pulsa «Aplicar en Asterisk» y, si no cambia, abre el Diagnóstico.

Una troncal «Solo salientes» no guarda grupo de entrada. Una troncal con registro exige usuario y contraseña. Una troncal solo acepta como grupo de entrada uno que esté activo.

### Dar un teléfono web a una persona
1. Entra a [Extensiones](/voip/extensiones).
2. Pulsa «Nueva extensión».
3. En tipo elige «Teléfono web». Sin número, toma el primero disponible del área de la persona.

A Mostrador, Ventas y Técnicos el teléfono web se les da solo al darlos de alta en Talento.

Los números se dividen en dos grupos que no se mezclan:
- **1000–1999:** aparatos físicos (teléfono IP o softphone).
- **2000–2999:** teléfonos web, uno por persona.

Si existe la 1003, no puede existir la 2003.

### Reasignar la extensión de alguien que se fue
Al bloquear, desactivar o eliminar a un usuario, su extensión queda libre y en la lista sale como «Libre». Reactivar al usuario no se la devuelve. Para dársela a otra persona, se asigna en [Extensiones](/voip/extensiones); al asignarla se da de alta sola en Asterisk. Si era teléfono web, se le pone contraseña nueva.

### Buscar y filtrar extensiones
En [Extensiones](/voip/extensiones) puedes buscar por número, nombre, agente o equipo, también por el número anterior. Los filtros combinables son:
- tipo (teléfono web, teléfono IP, softphone);
- conexión (conectadas o desconectadas);
- agente (con agente o libres);
- estado (activas, desactivadas, no están en Asterisk, sin provisionar).

«Quitar filtros» los limpia. La lista va de 25 en 25, y puedes elegir 10, 25, 50 o 100.

### Ver quién está conectado
- La lista se actualiza sola cada 10 segundos mientras la pantalla está a la vista. Mientras llega el dato dice «Consultando…», y si no se pudo consultar dice «Sin dato».
- Un teléfono recién desenchufado sigue «Conectada» hasta que su registro vence.
- El botón «Verificar» sí le pregunta a Asterisk. Puede responder «Verificada: conectada», «Verificada: desconectada», «No responde» o «No existe en Asterisk». El resultado se quita a los 30 segundos.

### Teléfono web con varias pestañas abiertas
- Solo una pestaña tiene el teléfono; en las demás sale «Abierto en otra pestaña».
- El teléfono no se mueve solo. Para usarlo en otra pestaña pulsa «Usar el teléfono aquí» (no se puede mientras la otra pestaña tiene una llamada).
- Si cierras o recargas la pestaña que lo tiene, otra lo toma sola.
- Si te llaman, las demás pestañas abren un panel que dice a cuál ir. Para contestar hay que ir a la que tiene el teléfono.
- Si en esa pestaña el teléfono no está conectado, las demás lo dicen en rojo. Basta «Usar el teléfono aquí» para reconectarlo.
- Con dos navegadores o dos computadoras distintos con la misma extensión sigue habiendo problema: es una persona por teléfono web.

### Si sale «La central está recibiendo un ataque»
Significa que hay muchos intentos de entrar con usuarios falsos desde internet. Mientras dure, Asterisk contesta lento.
- Si el aviso dice que la protección no está instalada, ve a Módulos → VoIP y pulsa «Instalar dependencias».
- Si ya está instalada y el aviso no se quita en unos minutos, abre el Diagnóstico.
- Nunca pidas comandos en el servidor.

### Grupos de timbrado: lo que hay que saber
- No se puede borrar ni apagar un grupo que recibe las llamadas de una troncal, ni el de la línea de Campañas.
- Los avisos de guardar, activar, eliminar o sincronizar salen en verde (listo), ámbar (se hizo, pero Asterisk no tomó el cambio) o rojo (no se pudo). El rojo se queda hasta cerrarlo.

### Ficha de quien llama («Mi teléfono»)
Quien tiene permiso de ver clientes siempre ve la ficha de quien llama. Sin ese permiso, solo ve la del número con el que está en llamada en su propio teléfono. «Verificado» significa que la asistente confirmó al titular en esa misma llamada.

## Qué datos pide
### Alta de troncal (dentro de Troncales)
- **Obligatorios:** Nombre, Tipo, Direccion, Host
- **Opcionales:** (ninguno)

### Alta de extensión (dentro de Extensiones)
- **Obligatorios:** Numero, Nombre
- **Opcionales:** (ninguno)

### Alta de grupo de timbrado (dentro de Grupos de timbrado)
- **Obligatorios:** Nombre
- **Opcionales:** (ninguno)

## Quién lo usa
Lo usan principalmente los administradores de telefonía. Cobranza y Talento también dependen de él, porque comparten la misma central.

## Con JARVIS
Por ahora JARVIS te explica cómo hacerlo y te da el enlace a la pantalla.
