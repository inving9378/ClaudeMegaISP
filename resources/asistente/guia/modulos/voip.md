<!-- Generada por `php artisan asistente:aprender voip` desde docs/modulos/voip.md, el menú y las pantallas de alta · huella 8e71799eec6b3370a0ca1d7c531d92c3bd145025 · 2026-12-19. No editar a mano: corregir la documentación del módulo o agregar una nota en resources/asistente/entrenamiento.json y regenerar. -->
# VoIP (conmutador telefónico)
**En pocas palabras:** Aquí se dan de alta las líneas de los proveedores (troncales), las extensiones de cada empleado y a quién le timbra cada llamada que entra, y todo se aplica solo en la central telefónica (Asterisk).

## Para qué sirve
- Crear y dar de baja troncales y extensiones desde el sistema, sin que nadie tenga que editar archivos en el servidor.
- Decidir a quién le suena una llamada entrante, con grupos de timbrado.
- Ver qué extensiones tienen teléfono conectado y en qué estado está cada troncal.
- Contestar llamadas con la asistente de voz, que confirma si quien llama es el titular.

## Pantallas
- [VoIP › Dashboard](/voip) — pantalla de inicio del módulo.
- [VoIP › Troncales](/voip/troncales) — líneas de los proveedores. Cada fila muestra su estado real: «Cargando en Asterisk…», «Registrando…», «Registrada», «No registra» (con el motivo) o «Sin cargar».
- [VoIP › Extensiones](/voip/extensiones) — números internos de las personas. Se ve quién tiene teléfono conectado y cuáles están «Libre».
- [VoIP › Grupos de timbrado](/voip/grupos-timbrado) — a quién le suena una llamada entrante y en qué orden.
- [VoIP › Asistente IA](/voip/ia-bot) — la asistente que contesta las llamadas de la cola, verifica al titular por su nombre y guarda sus conversaciones y prospectos.

## Cómo se hace

### Dar de alta una troncal
Se hace en [Troncales](/voip/troncales).
1. Al guardar, el formulario se cierra solo.
2. La fila de la troncal va mostrando el avance: «Cargando en Asterisk…», luego «Registrando…» y por último «Registrada».
3. Si una troncal con registro no lleva usuario y contraseña, no se guarda.
4. Una troncal «Solo salientes» no lleva grupo de entrada.

### Una troncal dice «No registra» o lleva mucho tiempo sin cargar
1. En [Troncales](/voip/troncales), lee el motivo que aparece en la fila.
2. Pulsa «Aplicar en Asterisk».
3. Con la central saturada, «Cargando en Asterisk…» puede tardar un par de minutos y se revisa sola. Si lleva 10 minutos o más, la fila dice cuánto lleva.
4. Si después de «Aplicar en Asterisk» no cambia, abre el Diagnóstico.
5. Nunca pidas comandos en el servidor.

### Aviso «La central está recibiendo un ataque»
Significa que hay muchos intentos de entrar con usuarios falsos desde internet. Mientras dure, la central contesta lento.
1. Si el aviso dice que la protección no está instalada, ve a Módulos → VoIP y pulsa «Instalar dependencias». Con eso se instala la protección, que bloquea a quien insiste.
2. Si ya estaba instalada y el aviso no se quita en unos minutos, abre el Diagnóstico.

### Dar un teléfono web a una persona
1. Entra a [Extensiones](/voip/extensiones) y pulsa «Nueva extensión».
2. Elige el tipo «Teléfono web». No hace falta número: toma el primero disponible del área de la persona.
3. A Mostrador, Ventas y Técnicos se les da solo al darlos de alta en Talento.

Los números van en dos grupos que no se mezclan: 1000–1999 para aparatos físicos y 2000–2999 para teléfonos web. Todos se marcan con 4 dígitos. El número web nunca se parece al de un aparato (si existe la 1003 no hay 2003).

### Reasignar la extensión de alguien que se fue
Se hace en [Extensiones](/voip/extensiones).
- Cuando un usuario se bloquea, se desactiva o se elimina, su extensión queda libre y en la lista aparece como «Libre».
- Reactivar al usuario no le devuelve la extensión.
- Para dársela a otra persona, se asigna en Extensiones.

### Ver si un teléfono está conectado
En [Extensiones](/voip/extensiones) y en [Grupos de timbrado](/voip/grupos-timbrado) la lista se actualiza sola con la pantalla a la vista.
- «Consultando…» significa que el dato aún no llega. «Sin dato» significa que no se pudo consultar, y arriba de la lista sale un aviso.
- Un teléfono recién desenchufado puede seguir «Conectada» unos minutos.
- «Verificar» le pregunta directamente a la central y responde «Verificada: conectada», «Verificada: desconectada», «No responde» o «No existe en Asterisk». El resultado se quita a los 30 segundos.

### Teléfono web con varias pestañas abiertas
Solo una pestaña tiene el teléfono: ahí suena, se contesta y se marca. Las demás dicen «Abierto en otra pestaña».
1. Para cambiarlo, pulsa «Usar el teléfono aquí» en la pestaña que lo necesita. No se puede mientras la otra pestaña tiene una llamada.
2. El teléfono no se mueve solo. Se queda donde está hasta que pulses el botón o cierres esa pestaña. Si la cierras o la recargas, otra lo toma sola.
3. Si te llaman, las demás pestañas abren un panel que dice a qué pestaña ir, y para contestar hay que ir a esa.
4. Si en la pestaña que lo tiene el teléfono no está conectado, las demás lo dicen en rojo. Basta «Usar el teléfono aquí» para reconectarlo.
5. En dos navegadores o dos computadoras distintos con la misma extensión sigue pasando lo mismo: es una persona por teléfono web.

### Grupos de timbrado
Se hacen en [Grupos de timbrado](/voip/grupos-timbrado).
- El grupo puede timbrar a todos a la vez o uno por uno en orden.
- Si nadie contesta, puede colgar, dejar mensaje o volver a timbrar. Al volver a timbrar da hasta 3 vueltas más y luego avisa que nadie está libre.
- Los mensajes se ven en el tablero de llamadas como «Dejó mensaje», con el filtro «Solo con mensaje».
- No se puede borrar ni apagar un grupo que recibe las llamadas de una troncal, ni el de la línea de Campañas. El sistema avisa con el nombre de la troncal.
- Una troncal solo acepta como grupo de entrada uno que esté activo.

### «Mi teléfono»: la ficha de quien llama
- Quien tiene el permiso de ver clientes siempre ve la ficha del que llama.
- Sin ese permiso, solo se ve la ficha del número con el que estás en llamada en tu propio teléfono.
- **Verificado:** la asistente confirmó que quien llama es el titular, porque dijo su nombre y apellidos en esa misma llamada.
- **Sin verificar:** la llamada pasó por la asistente pero no se confirmó al titular.
- **Sin asistente:** la llamada no pasó por la asistente, aunque el número se haya verificado minutos antes.

## Qué datos pide

### Alta de troncal (dentro de Troncales)
- **Obligatorios:** Nombre, Tipo, Dirección, Host
- **Opcionales:** ninguno

### Alta de extensión (dentro de Extensiones)
- **Obligatorios:** Número, Nombre
- **Opcionales:** ninguno

### Alta de grupo de timbrado (dentro de Grupos de timbrado)
- **Obligatorios:** Nombre
- **Opcionales:** ninguno

## Quién lo usa
Lo administra el personal de telefonía y red con permisos del módulo VoIP (ver, crear, editar y eliminar). Cobranza y Talento usan la misma central, y el personal de mostrador, ventas y técnicos usa el teléfono web.

## Con JARVIS
JARVIS te explica cómo hacerlo, te da el enlace a la pantalla y puede buscar en la guía y en el manual. También puede consultar información del sistema, y si le pides un cambio, lo prepara y nada se aplica hasta que lo confirmes.
