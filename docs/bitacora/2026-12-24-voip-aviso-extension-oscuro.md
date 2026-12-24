## 2026-12-24 — VoIP: el aviso al provisionar una extensión salía negro y no se leía

**Qué se reportó:** al registrar a mano una extensión en Asterisk, el aviso de la esquina sale todo oscuro y no se lee.

**Qué era:** dos cosas juntas.
- `toastr` (la otra librería de avisos) pinta de negro (`#030303`) todo lo que tenga la clase `toast`, y el aviso de Bootstrap se llama igual.
- El verde y el rojo dependían de `text-bg-success` / `text-bg-danger`, que llegaron en Bootstrap 5.2; el tema carga el 5.0.2, así que nunca
  existieron.

En claro quedaba negro con letra casi negra, y en oscuro gris con letra gris. Además tapaba los botones redondos de la esquina. Grupos de
timbrado usa el mismo aviso: mismo defecto.

**Qué se hizo** (`fix/voip-aviso-extension-oscuro`):
1. Un aviso propio para las dos pantallas (`AvisoVoip.vue`): verde, ámbar o rojo con letra blanca, icono, qué pasó y por qué. El rojo se queda
   hasta cerrarlo. Va arriba de los botones redondos y, en celular, arriba del botón de buscar.
2. Las acciones ya no se quedan calladas si no hay conexión o el servidor contesta algo que no se puede leer (provisionar, guardar, eliminar).
3. Al activar una extensión que Asterisk no tomó salían dos avisos encimados; ahora es uno, en ámbar, con las dos cosas.
4. De paso, con la misma causa: la etiqueta de categoría en Evaluaciones de vendedores (`text-bg-info`) salía blanca sobre blanco.

**Encontrado al revisar qué texto llega al aviso** (`fix/voip-falla-asterisk-sin-contrasena`): si la base de datos de Asterisk no aceptaba el
cambio, el mensaje traía la consulta SQL con sus valores, y en el alta de una extensión (y de la línea de Campañas) uno es la contraseña SIP.
Llegaba a la pantalla y al log. Ahora dice «No se pudo escribir en la base de datos de Asterisk (código …)».

**Cómo se probó:** la pantalla real en un navegador, antes y después, en claro, oscuro y celular, con la respuesta de «provisionar» simulada
(nada llegó a Asterisk); `tests/js/avisoVoip.test.mjs` y `tests/Feature/VoIP/FallaAsteriskSinContrasenaTest.php`, que sin el arreglo falla
mostrando una contraseña inventada.

**Pendiente:** sin publicar. Va en la siguiente versión.
