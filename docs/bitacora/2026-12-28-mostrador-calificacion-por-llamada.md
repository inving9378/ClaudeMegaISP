# 2026-12-28 — Rendimiento de Mostrador: la calificación de cada llamada

Pedido de Romelio: ver ahí mismo el historial completo de las llamadas de una persona, con la calificación que
obtuvo en cada una según la campaña «Calificación de atención», y «aún no calificada» en las que no tengan.

- `GET /talento/api/mostrador/{userId}`: cada llamada trae `calificacion` {estado, valor, intentos}. Estados:
  `calificada`, `por_llamar`, `sin_respuesta`, `sin_calificar`, `no_aplica`. `cuales=calificadas` deja solo las que
  tienen nota.
- `no_aplica` se lee «No se califica» (hechas, perdidas, números que no son de un cliente, directo a la extensión):
  la campaña solo pregunta por las que recibe Mostrador (decisión del 25-dic), y «aún no» prometería una nota que
  nunca va a llegar.
- Pantalla: columna «Calificación» y filtro «Calificadas» en «Sus llamadas». Con la columna nueva la tabla ya no cabe a
  media pantalla: hasta 1600 px va debajo de «Día por día», a todo lo ancho.
- Sin migraciones ni permisos nuevos.

Pruebas: `RendimientoMostradorTest::test_cada_llamada_con_la_calificacion_del_cliente` y
`tests/js/mostradorCalificacion.test.mjs`.

Primera llamada real de la campaña (Sandbox de dev, sin proxy de salida): 12:54, contestada, 28 s, «Calificó 3 de 5».
