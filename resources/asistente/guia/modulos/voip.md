<!-- Generada por `php artisan asistente:aprender voip` desde docs/modulos/voip.md, el menú y las pantallas de alta · huella 12b34cb4f694adda3f2c68ed37f370402f1f9dd4 · 2026-12-19. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# VoIP (conmutador telefónico)
**En pocas palabras:** Aquí se dan de alta las líneas de los proveedores (troncales), las extensiones de cada persona y a quién le timbra cada llamada entrante, y todo se aplica en la central telefónica sin tocar nada en el servidor.

## Para qué sirve
- Dar de alta, editar y quitar troncales (las líneas que vienen de los proveedores) y extensiones (los números internos de cada persona).
- Decidir a quién le suena una llamada entrante: cada troncal se asocia a un grupo de timbrado, que puede sonar a todos a la vez o en orden. Si nadie contesta, el grupo puede colgar, pedir que dejen un mensaje o volver a timbrar.
- Usar el teléfono web (el teléfono dentro del navegador) y ver quién tiene teléfono conectado.
- Configurar el asistente de IA telefónico, que contesta en vivo las llamadas de la cola, verifica al titular por su nombre y guarda sus conversaciones y prospectos.

## Pantallas
- [VoIP › Dashboard](/voip) — pantalla inicial del módulo.
- [VoIP › Troncales](/voip/troncales) — alta y revisión de las líneas de los proveedores, con el estado real de cada una.
- [VoIP › Extensiones](/voip/extensiones) — números internos, quién los tiene y si el teléfono está conectado.
- [VoIP › Grupos de timbrado](/voip/grupos-timbrado) — a quién le suena cada llamada entrante y en qué orden.
- [VoIP › Asistente IA](/voip/ia-bot) — el asistente telefónico de IA.

## Cómo se hace
### Dar de alta una troncal
1. Entra a [Troncales](/voip/troncales) y crea la troncal.
2. Si la troncal es con registro, hay que capturar usuario y contraseña.
3. Al guardar, el formulario se cierra y la fila de la troncal va contando su estado: «Cargando en Asterisk…», luego «Registrando…» y por último «Registrada».
4. Si la troncal es «Solo salientes», no lleva grupo de entrada. Una troncal que recibe llamadas solo acepta un grupo de timbrado activo.

### Entender el estado de una troncal
- «Cargando en Asterisk…»: recién guardada. Con la central saturada tarda un par de minutos y se revisa sola.
- «Registrando…» y «Registrada»: va bien o ya quedó.
- «No registra»: la fila dice el motivo y trae el botón «Aplicar en Asterisk».
- «Sin cargar»: la troncal aún no está cargada en la central.
- Si lleva 10 minutos o más sin cargarse, la fila dice cuánto lleva. Pulsa «Aplicar en Asterisk» y, si no cambia, abre el Diagnóstico.
- Si arriba sale «La central está recibiendo un ataque», alguien está intentando entrar con usuarios falsos desde internet y la central contesta lento mientras dure. Si el aviso dice que la protección no está instalada, ve a Módulos → VoIP y pulsa «Instalar dependencias», que instala la protección. Si ya está instalada y el aviso no se quita en unos minutos, abre el Diagnóstico.
- Nunca pidas comandos en el servidor.

### Dar un teléfono web a alguien
1. Entra a [Extensiones](/voip/extensiones) y elige «Nueva extensión».
2. Escoge el tipo «Teléfono web». No hace falta número: toma el primero disponible del área de la persona.
3. A Mostrador, Ventas y Técnicos el teléfono web se les da solo al darlos de alta en Talento.

### Números de extensión
- 1000–1999 son aparatos físicos (teléfono IP, softphone), un número por aparato.
- 2000–2999 son teléfonos web, uno por persona y en la misma área que el físico (2100 atención, 2200 técnicos…).
- Todos se marcan con 4 dígitos y cada número timbra solo su línea.
- El número web nunca se parece al de un aparato: si existe la 1003, no hay 2003. El formulario no deja dar de alta un par parecido.

### Ver quién tiene teléfono conectado
1. Abre [Extensiones](/voip/extensiones) o [Grupos de timbrado](/voip/grupos-timbrado). La lista se actualiza sola cada 10 segundos mientras la pantalla está a la vista.
2. Mientras llega el estado dice «Consultando…». Si no se pudo consultar, dice «Sin dato» y sale un aviso arriba.
3. Un teléfono recién desenchufado sigue «Conectada» hasta que su registro vence.
4. Para confirmar uno en concreto, pulsa «Verificar». Puede decir «Verificada: conectada», «Verificada: desconectada», «No responde» o «No existe en Asterisk». El resultado se quita a los 30 segundos.

### Teléfono web con varias pestañas abiertas
1. El teléfono web vive en una sola pestaña, y ahí suena, se contesta y se marca. Las demás dicen «Abierto en otra pestaña».
2. Para pasarlo a otra pestaña, pulsa «Usar el teléfono aquí». No se puede mientras la otra pestaña tiene una llamada.
3. El teléfono no se mueve solo: se queda donde está hasta que pulses ese botón o cierres la pestaña. Si se cierra o se recarga, otra pestaña lo toma sola en un momento.
4. Si te llaman, las demás pestañas abren un panel que dice a qué pestaña ir. Para contestar hay que ir a la que tiene el teléfono. Al contestar o colgar allá, el panel se cierra solo.
5. Si en la pestaña que lo tiene el teléfono no está conectado, las demás lo dicen en rojo. Basta con pulsar «Usar el teléfono aquí» para reconectarlo.
6. Con la misma extensión en dos navegadores o dos computadoras sigue sin funcionar: es una persona por teléfono web.

### Reasignar la extensión de alguien que se fue
1. Al bloquear, desactivar o eliminar a un usuario, su extensión queda libre. En la lista de [Extensiones](/voip/extensiones) aparece como «Libre».
2. Reactivar al usuario no le devuelve la extensión.
3. Para dársela a otra persona, se asigna en [Extensiones](/voip/extensiones). Al asignarla se da de alta sola.

### Leer la ficha de quien llama en «Mi teléfono»
- Quien tiene permiso para ver clientes siempre ve la ficha. Sin ese permiso, solo ve la del número con el que está en una llamada en su propio teléfono.
- «Verificado» significa que la asistente confirmó, en esa misma llamada, que quien llama es el titular (dijo su nombre y apellidos).
- «Sin verificar» significa que no se confirmó.
- «Sin asistente» significa que la llamada no pasó por la asistente, aunque ese número se hubiera verificado minutos antes.
- Los nombres de empresa no se verifican por voz. Tras 6 intentos fallidos con el nombre del titular en 24 horas, esa cuenta tampoco se verifica por voz.

### Grupos de timbrado
- No se puede borrar ni apagar un grupo que recibe las llamadas de una troncal, ni el de la línea de Campañas. El sistema avisa con el nombre de la troncal.
- Si el grupo está en «volver a timbrar», da como máximo 3 vueltas más por llamada y luego avisa que nadie está libre.
- «Dejar mensaje» graba hasta 2 minutos. El tablero de llamadas lo muestra como «Dejó mensaje» y tiene el filtro «Solo con mensaje».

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
Lo usan principalmente los administradores de telefonía. Cobranza y Talento usan la misma central para sus llamadas.

## Con JARVIS
Por ahora JARVIS te explica cómo hacerlo y te da el enlace a la pantalla.
