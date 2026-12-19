## 2026-12-19 — Listado de Extensiones: mismo problema que Grupos de timbrado

**Pedido.** Revisar si el listado de VoIP → Extensiones tenía el mismo problema que Grupos de timbrado.

**Qué se encontró.**
- **«Desconectada» con el teléfono conectado.** Sí lo tenía, por la misma causa (`conexiones()` entregaba los
  números como enteros y la pantalla los compara como texto): todas salían «Desconectada», aunque la columna
  «Equipo» sí mostraba el modelo. Lo corrigió el cambio del 18-dic (85eb96e48), que es el mismo servicio. La
  V1.140 todavía trae el error; se quita al publicar.
- **Sin respuesta contaba como «Desconectada».** Antes de la primera respuesta, o si la consulta fallaba, la
  pantalla decía «Desconectada» (o dejaba lo último que supo) sin avisar. En Grupos ya se avisaba.
- **Orden.** El número es una columna de texto: con números de distinto largo, «990» salía después de «8810».
  Igual en la lista para elegir miembros al editar un grupo.
- **«Verificar»** mostraba «offline» en verde y en inglés, y se quedaba junto a «Conectada» hasta recargar.

**Cambio.**
- `ExtensionController::data()` y `GrupoTimbradoController::extensionesDisponibles()` ordenan con
  `sortBy('numero', SORT_NATURAL)`.
- `VoipExtensiones.vue`: «Consultando…» hasta la primera respuesta; si la consulta falla, «Sin dato» en cada
  fila y un aviso arriba de la tabla.
- «Verificar» dice «Verificada: conectada», «Verificada: desconectada», «No responde», «No existe en Asterisk» o
  «No se pudo verificar», con su color.

**Revisión independiente.** Encontró que lo de «Verificar» seguía pudiendo contradecir a la lista o quedarse
pegado. La lista lee el registro vigente (`ps_contacts`) y «Verificar» le pregunta a Asterisk si alcanza al
teléfono: con uno recién desenchufado no coinciden. Corregido:
- Registro vigente sin alcance dice «No responde», con la explicación al pasar el cursor.
- El resultado recuerda el número y lo que decía la lista; se quita a los 30 s, si la fila cambia o al volver a
  cargar la lista (provisionar, sincronizar, editar).
- La consulta de cada 10 s y la de «Verificar» pueden ir a la vez: una respuesta vieja ya no pisa a la nueva.

**Límite.** Si Asterisk se detiene y la base sigue viva, la lista deja a los teléfonos en «Conectada» hasta que
vence su registro, porque no le pregunta a Asterisk. «Verificar» sí lo nota.

**Aparte (rama `fix/voip-equipo-telefono-web`).** El teléfono web conectado salía en «Equipo» como
«Desconocido»: se identifica como «JsSIP …», que `clasificarEquipo()` no conocía. Ahora dice «Navegador».

**Pruebas.** `tests/Feature/VoIP/ExtensionesPorNumeroTest.php` (2) y `tests/Unit/VoIP/ListadoExtensionesJsTest.php`
(8, dibuja en Node la pantalla real con sus propios métodos). Números sintéticos.

**En dev** no había ningún teléfono registrado al momento: la pantalla con teléfonos conectados se probó con las
pruebas de arriba. Aparte, 13 extensiones activas de dev no existen en Asterisk y el listado lo dice bien («No
está en Asterisk»); no se sincronizó nada.
