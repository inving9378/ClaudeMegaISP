## 2026-12-10 — Base de conocimiento: los módulos del sistema también son conocimiento

**Qué pidió Irving:** que en la Base de conocimiento se puedan agregar módulos, porque mucho de lo que la IA tiene que
saber son registros de los módulos. Por defecto todos los módulos están en la base, y a cada hija se le dice cuáles
puede consultar para contestarle a la gente. Un entrenamiento puede ser un módulo o documentación.

**Decisiones (10-dic):**
- La IA lee los módulos **en vivo** al contestar; no se copian a fichas.
- De los datos de clientes, **solo los del cliente que habla**. Si no es cliente, junta sus datos para darlo de alta
  como prospecto.
- **Lo de fábrica depende del tipo de hija**:
  - JARVIS: todos los módulos, siempre con los permisos de quien lo usa.
  - Soporte por WhatsApp y María: Planes, Clientes y Tickets.
  - Agente de ventas y Marketing: Planes.
  - Las que no conversan: ninguno.
- Se publica junto con la IA padre, #2372 y #2363.

**Qué se cambió:**
- Tabla `ia_modulos`: un renglón por módulo instalado, con nivel (Público, Clientes, Interno, Confidencial), si está
  incluido y lo que el equipo quiere que la IA sepa de él. La migración la llena con los módulos activos de
  `module_registry` (sin registro, los `module.json`). Los niveles de fábrica están en
  `config/hijas.php → modulos.niveles`; lo que no está listado queda como Interno. La pantalla vuelve a sincronizar al
  abrirse.
- `ia_hijas.modulos`: los módulos que consulta cada hija. Puede ser `*` (todos, también los que se instalen después)
  o la lista. Si está vacío (null), usa lo de fábrica, así que nada cambia hasta que alguien lo toque. Una hija nunca
  consulta un módulo de nivel más alto que el suyo.
- `ModulosConocimiento` decide qué puede consultar cada hija. Las que hablan con gente de fuera leen cada módulo con su
  lector:
  - `LectorPlanes`: los planes a la venta (#2363).
  - `LectorClientes`: solo el cliente de la conversación. Nunca da su contraseña.
  - `LectorTickets`: los reportes abiertos de ese cliente.
- **Bots:**
  - Soporte por WhatsApp: «Información del cliente» y «Planes» salen de los módulos.
  - Agente de ventas: «Planes» sale del módulo Planes. Es de nivel Público, así que nunca recibe datos de un cliente.
  - Marketing: `query_plans` solo funciona con el módulo Planes.
  - Se quitaron los formateadores viejos y sus memorias de caché.
- **JARVIS:**
  - Sin un módulo, no ve sus funciones de pantalla (`CatalogoFunciones::porQueNo` le dice que no lo tiene permitido),
    ni siquiera con un administrador.
  - Al buscar funciones, si lo que pide es de un módulo que no tiene, se le avisa para que se lo diga al usuario en vez
    de decir que no existe.
  - Sus herramientas propias van con su módulo (clientes, tickets, CRM, colonias, flotas).
  - Las consultas libres a la base de datos (`explorar_datos`, `consultar_datos`, `exportar_excel`) solo las tiene
    mientras consulte todos los módulos, porque una consulta libre no se puede separar por módulo.
- **Pantallas:**
  - Pestaña nueva **Módulos**: nivel, incluido, notas, qué IAs lo consultan y «Ver qué lee ahora», sin datos de
    ninguna cuenta.
  - En **Hijas**: la sección «Módulos que puede consultar».
  - En **Entrenar**: elegir entre «Documentación» y «Un módulo del sistema».
  - La escalera de niveles cuenta los módulos de cada nivel.
- Al guardar un plan (`Internet`), las IAs lo ven desde su siguiente mensaje. Antes tardaban hasta 5 minutos.

**Errores que se corrigieron de paso (Soporte por WhatsApp):**
- El saldo salía siempre como «Deuda pendiente», también a quien tenía saldo a favor. En el sistema, negativo = debe y
  positivo = a favor.
- «Último pago» mostraba la fecha de pago (la próxima), no el último pago.
- «Tickets abiertos» era siempre 0: buscaba una columna `status` que la tabla no tiene. El cliente del ticket es
  `customer_lead` y el estado es `estado`.

**Comprobado:**
- `ModulosEnLaBaseTest` 17/17. `PlanesALaVentaTest` 7/7 (ya no lee los formateadores viejos). `BaseConocimientoTest`
  16/16. Lo de IA, Planes, Asistente y WhatsApp, sin cambios.
- Se metieron 13 fallas a propósito (saldo al revés, sin tope de nivel, sin «incluido», JARVIS sin filtro, herramientas
  sin módulo, tickets cerrados, Marketing sin módulo, sin refrescar planes, sin volver a «todos», leer sin permiso, sin
  aviso de acceso, a las de WhatsApp sin lector, búsqueda sin aviso): las pruebas atrapan las 13.
- Dev migrado: 54 módulos en la base (1 Público, 6 Clientes, 31 Interno, 16 Confidencial). Lo de fábrica quedó así:
  - JARVIS: los 54.
  - Soporte y María: Planes, Clientes y Tickets.
  - Ventas y Marketing: Planes.
  - La voz de Campañas y las que no conversan: ninguno.
- Con la IA real en dev, dentro de una transacción que se deshace. En dev, Soporte y Ventas por WhatsApp no tienen hija
  asignada, así que para la prueba se les asignó la de fábrica con la IA de Marketing:
  - Un cliente que debe: le dice cuánto, su fecha de pago y de corte, y la referencia.
  - Uno con saldo a favor: «no debes nada, tienes $X a favor».
  - Un número desconocido que quiere contratar: le pide sus datos uno por uno para el prospecto.
  - «Soy cliente, ¿cuánto debo?» desde un número desconocido: no ve ninguna cuenta, pide el nombre y lo pasa a un
    asesor.
  - Ventas: solo los planes a la venta.
  - JARVIS sin el módulo Planes: «No tengo permiso para consultar el módulo de Planes»; no inventa precios.
- `AiAgentServiceTest` (Marketing) ya fallaba antes de esto: desde el 2-oct armaba el agente con el cliente viejo de
  Claude. Se rehízo con la IA de su hija, simulada con `Http::fake`, y pasa 6/6. Si el ciclo de herramientas se rompe a
  propósito, la prueba lo detecta.

**Falta:**
- María todavía no lee módulos: espera la explicación de Campañas/VoIP (#2362). Ya tiene lo de fábrica.
- Solo Planes, Clientes y Tickets tienen lector para las IAs que hablan con clientes. Los demás módulos los consulta
  JARVIS por las pantallas.
